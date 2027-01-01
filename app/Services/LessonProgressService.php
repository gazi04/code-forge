<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\ProgressRegistered;
use App\Events\WorldCompleted;
use App\Models\BlockSubmission;
use App\Models\Lesson;
use App\Models\LessonSubmission;
use App\Models\User;
use App\Models\World;
use App\Support\BlockResult;
use App\Support\LessonResult;
use Illuminate\Support\Facades\DB;

class LessonProgressService
{
    public function __construct(
        protected ProgressionService $progressionService,
        protected BlockValidator $blockValidator,
    ) {}

    /**
     * Lookups backing the lesson view: cleared blocks, sibling navigation, completion state.
     *
     * @return array{cleared_block_indices: list<int>, previous_lesson_slug: ?string, next_lesson_slug: ?string, is_completed: bool}
     */
    public function getLessonViewData(User $user, Lesson $lesson): array
    {
        $course = $lesson->course;

        $clearedBlockIds = BlockSubmission::query()->where('user_id', $user->id)
            ->where('lesson_id', $lesson->id)
            ->pluck('block_id')
            ->all();

        // Progress is stored per block ID; the page works with current positions.
        $clearedBlockIndices = array_keys(array_intersect($lesson->blockIds(), $clearedBlockIds));

        $previousLesson = Lesson::query()->where('course_id', $course->id)
            ->where('sort_order', '<', $lesson->sort_order)
            ->orderBy('sort_order', 'desc')
            ->first();

        $nextLesson = Lesson::query()->where('course_id', $course->id)
            ->where('sort_order', '>', $lesson->sort_order)
            ->orderBy('sort_order', 'asc')
            ->first();

        $isCompleted = LessonSubmission::query()->where('user_id', $user->id)
            ->where('lesson_id', $lesson->id)
            ->exists();

        return [
            'cleared_block_indices' => $clearedBlockIndices,
            'previous_lesson_slug' => $previousLesson?->slug,
            'next_lesson_slug' => $nextLesson?->slug,
            'is_completed' => $isCompleted,
        ];
    }

    /**
     * Award a lesson completion. Enforces the required-block gate and the atomic
     * anti-double-reward unique index. Owns the business events: dispatches
     * ProgressRegistered, completes the world when finished, and reconciles the
     * final level after any synchronous world-completion bonus.
     */
    public function submitLesson(User $user, Lesson $lesson): LessonResult
    {
        $requiredBlockIds = collect($lesson->blocks ?? [])
            ->filter(fn (array $block): bool => ($block['data']['is_required'] ?? false) === true)
            ->pluck('data.block_id');

        if ($requiredBlockIds->isNotEmpty()) {
            $clearedBlockIds = BlockSubmission::query()->where('user_id', $user->id)
                ->where('lesson_id', $lesson->id)
                ->pluck('block_id');

            if ($requiredBlockIds->diff($clearedBlockIds)->isNotEmpty()) {
                return new LessonResult('requirements_not_met');
            }
        }

        // Atomic anti-double-reward gate: the unique (user_id, lesson_id) index is the
        // single source of truth. `createOrFirst` inserts the row in its own transaction
        // and, on a concurrent unique-constraint violation, returns the existing row —
        // so only the request that actually inserts proceeds to award XP.
        $submission = LessonSubmission::query()->createOrFirst(['user_id' => $user->id, 'lesson_id' => $lesson->id], ['course_id' => $lesson->course_id, 'xp_rewarded' => 0, 'coins_rewarded' => 0]);

        if (! $submission->wasRecentlyCreated) {
            return new LessonResult('already_completed', [
                'status' => 'already_completed',
                'base_xp' => 0,
                'total_xp_earned' => 0,
                'coins_earned' => 0,
                'leveled_up' => false,
                'new_level' => $user->level,
                'streak_count' => $user->streak_count,
            ]);
        }

        $levelBefore = $user->level;

        $result = DB::transaction(function () use ($user, $lesson, $submission): array {
            $result = $this->progressionService->processVictory(
                $user,
                $lesson->xp_reward,
                $lesson->coin_reward
            );

            $submission->update([
                'xp_rewarded' => $result['total_xp_earned'],
                'coins_rewarded' => $result['coins_earned'],
            ]);

            return $result;
        });

        event(new ProgressRegistered($user, 'lesson'));

        if (($world = $this->findWorldToComplete($user, $lesson)) instanceof World) {
            event(new WorldCompleted($user, $world));
        }

        // The synchronous world-completion bonus (HandleWorldCompletion) may award XP
        // after the lesson result was computed, crossing a level boundary the lesson
        // reward alone didn't. Re-read the final level so a bonus-driven level-up still
        // fires the level-up modal/confetti (which the layout keys off game_result).
        $user->refresh();
        $result['leveled_up'] = $user->level > $levelBefore;
        $result['new_level'] = $user->level;

        return new LessonResult('success', $result, $levelBefore);
    }

    /**
     * Returns the World this submission just finished (and that the user has not
     * already completed), or null. Pure query — submitLesson dispatches the event.
     */
    public function findWorldToComplete(User $user, Lesson $lesson): ?World
    {
        $lesson->loadMissing('course.world');
        $world = $lesson->course->world;

        if ($user->worldCompletions()->where('world_id', $world->id)->exists()) {
            return null;
        }

        $lessonIds = Lesson::query()->whereHas('course', fn ($q) => $q->where('world_id', $world->id))
            ->pluck('id');

        if ($lessonIds->isEmpty()) {
            return null;
        }

        $completedCount = LessonSubmission::query()->where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->count();

        return $completedCount >= $lessonIds->count() ? $world : null;
    }

    /**
     * Validate and award a single block claim. Returns a typed status and
     * dispatches ProgressRegistered on a genuine first claim.
     */
    public function claimBlock(User $user, Lesson $lesson, string $blockId, mixed $answer): BlockResult
    {
        $blockIndex = array_search($blockId, $lesson->blockIds(), true);

        if ($blockId === '' || $blockIndex === false) {
            return new BlockResult('block_not_found');
        }

        $block = array_values($lesson->blocks)[$blockIndex];

        // 1. Anti-Cheat: Did they already get the reward for this specific quiz/challenge?
        $alreadySubmitted = BlockSubmission::query()->where('user_id', $user->id)
            ->where('lesson_id', $lesson->id)
            ->where('block_id', $blockId)
            ->exists();

        if ($alreadySubmitted) {
            // Return silently with an already_completed status so the frontend knows to unlock the next step without giving double XP
            return new BlockResult('already_completed', [
                'status' => 'already_completed',
                'leveled_up' => false,
            ]);
        }

        // 2. Anti-Cheat: Verify the submitted answer server-side before awarding.
        // Answer keys are stripped from the client payload, so correctness can only
        // be confirmed here against the authoritative block data.
        if (! $this->blockValidator->isCorrect($block, $answer)) {
            return new BlockResult('incorrect', [
                'status' => 'incorrect',
                'leveled_up' => false,
                'feedback' => $this->blockValidator->feedbackFor($block, $answer, isCorrect: false),
            ]);
        }

        // 3. Dynamic Rewards: Extract how much this specific block is worth.
        $reward = $this->resolveBlockReward($block);

        // 4. Atomic anti-double-reward gate: the unique (user_id, lesson_id, block_id)
        // index is the source of truth. `createOrFirst` returns the existing row on a
        // concurrent insert, so only the genuine first claim awards XP/coins.
        $submission = BlockSubmission::query()->createOrFirst(['user_id' => $user->id, 'lesson_id' => $lesson->id, 'block_id' => $blockId], ['block_index' => $blockIndex, 'block_title' => $reward['title'], 'xp_rewarded' => 0, 'coins_rewarded' => 0]);

        if (! $submission->wasRecentlyCreated) {
            return new BlockResult('already_completed', [
                'status' => 'already_completed',
                'leveled_up' => false,
            ]);
        }

        // 5. Engine Processing: run the math and persist the rewards on the gate row.
        $result = DB::transaction(function () use ($user, $reward, $submission): array {
            $result = $this->progressionService->processVictory(
                $user,
                $reward['xp'],
                $reward['coins']
            );

            $submission->update([
                'xp_rewarded' => $result['total_xp_earned'],
                'coins_rewarded' => $result['coins_earned'],
            ]);

            return $result;
        });

        event(new ProgressRegistered($user, 'block'));

        return new BlockResult('success', [
            ...$result,
            'feedback' => $this->blockValidator->feedbackFor($block, $answer, isCorrect: true),
        ]);
    }

    /**
     * Reward defaults for a block: explicit JSON values, else a standard micro-reward.
     *
     * @param  array<string, mixed>  $block
     * @return array{xp: int, coins: int, title: ?string}
     */
    private function resolveBlockReward(array $block): array
    {
        $data = $block['data'] ?? [];

        return [
            'xp' => $data['xp_reward'] ?? 15,    // 15 XP default for mini-tasks
            'coins' => $data['coin_reward'] ?? 5, // 5 Coins default
            'title' => $data['game_title'] ?? null,
        ];
    }
}
