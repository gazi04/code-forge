<?php

use App\Events\ProgressRegistered;
use App\Listeners\EvaluateAchievements;
use App\Models\Achievement;
use App\Models\BlockSubmission;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\ThemePack;
use App\Models\User;
use App\Models\World;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Inertia\Testing\AssertableInertia;

/**
 * @param  list<string>  $titles
 */
function createLessonWithQuizzes(array $titles): Lesson
{
    $theme = ThemePack::create(['name' => 'T', 'identifier' => 'theme_'.uniqid(), 'config' => []]);
    $world = World::create(['name' => 'W', 'slug' => 'w-'.uniqid(), 'theme_pack_id' => $theme->id, 'is_published' => true]);
    $course = Course::create([
        'world_id' => $world->id,
        'name' => 'C',
        'slug' => 'c-'.uniqid(),
        'age_tier' => 'junior',
        'difficulty' => 1,
        'estimated_duration' => 30,
        'min_level_requirement' => 1,
        'is_published' => true,
    ]);

    return Lesson::create([
        'course_id' => $course->id,
        'name' => 'L',
        'slug' => 'l-'.uniqid(),
        'xp_reward' => 10,
        'coin_reward' => 5,
        'estimated_duration' => 5,
        'blocks' => array_map(quizBlock(...), $titles),
    ]);
}

/**
 * @return array{type: string, data: array<string, mixed>}
 */
function quizBlock(string $title): array
{
    return ['type' => 'quiz', 'data' => [
        'game_title' => $title,
        'is_required' => true,
        'answers' => [
            ['text' => "{$title} wrong", 'is_correct' => false],
            ['text' => "{$title} right", 'is_correct' => true],
        ],
    ]];
}

function claimUrl(Lesson $lesson, int $position): string
{
    return "/lessons/{$lesson->slug}/blocks/{$lesson->blockIds()[$position]}/claim";
}

beforeEach(function () {
    Redis::shouldReceive('zincrby')->andReturn(0);
    $this->user = User::factory()->create();
});

it('gives every block a unique ID that later saves keep', function () {
    $lesson = createLessonWithQuizzes(['A', 'B']);
    $ids = $lesson->fresh()->blockIds();

    $lesson->update(['name' => 'Renamed', 'blocks' => [...$lesson->blocks, quizBlock('C')]]);

    expect(array_unique($ids))->toHaveCount(2)
        ->and(array_slice($lesson->fresh()->blockIds(), 0, 2))->toBe($ids)
        ->and(array_filter(array_unique($lesson->fresh()->blockIds())))->toHaveCount(3);
});

it('gives the later block a new ID when two blocks share one', function () {
    $lesson = createLessonWithQuizzes(['A']);
    [$original] = $lesson->blocks;

    $lesson->update(['blocks' => [$original, $original]]);

    expect($lesson->blockIds()[0])->toBe($original['data']['block_id'])
        ->and($lesson->blockIds()[1])->not->toBe($original['data']['block_id']);
});

it('keeps progress on the same block when the lesson is edited', function (Closure $edit, array $expectedCleared) {
    $lesson = createLessonWithQuizzes(['A', 'B']);
    $this->actingAs($this->user)->post(claimUrl($lesson, 0), ['answer' => [1]])
        ->assertSessionHas('game_result.status', 'success');

    $lesson->update(['blocks' => $edit($lesson->blocks)]);

    $this->get("/lessons/{$lesson->slug}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('cleared_block_indices', $expectedCleared));
})->with([
    'reordered' => [fn (array $blocks): array => array_reverse($blocks), [1]],
    'block inserted before' => [fn (array $blocks): array => [quizBlock('New'), ...$blocks], [1]],
    'other block deleted' => [fn (array $blocks): array => [$blocks[0]], [0]],
    'cleared block deleted' => [fn (array $blocks): array => [$blocks[1]], []],
]);

it('does not pay out again for a cleared block that moved', function () {
    $lesson = createLessonWithQuizzes(['A', 'B']);
    $this->actingAs($this->user)->post(claimUrl($lesson, 0), ['answer' => [1]]);
    $xp = $this->user->fresh()->xp;

    $lesson->update(['blocks' => array_reverse($lesson->blocks)]);

    $this->post(claimUrl($lesson, 1), ['answer' => [1]])
        ->assertSessionHas('game_result.status', 'already_completed');
    expect($this->user->fresh()->xp)->toBe($xp);
});

it('still rewards a different block that moved into a cleared position', function () {
    $lesson = createLessonWithQuizzes(['A', 'B']);
    $this->actingAs($this->user)->post(claimUrl($lesson, 0), ['answer' => [1]]);

    $lesson->update(['blocks' => array_reverse($lesson->blocks)]);

    $this->post(claimUrl($lesson, 0), ['answer' => [1]])
        ->assertSessionHas('game_result.status', 'success');
});

it('claims the block the student answered when the lesson changed after the page loaded', function () {
    $lesson = createLessonWithQuizzes(['A', 'B']);
    $urlFromStalePage = claimUrl($lesson, 0);

    $lesson->update(['blocks' => array_reverse($lesson->blocks)]);
    $this->actingAs($this->user)->post($urlFromStalePage, ['answer' => [1]]);

    expect(BlockSubmission::sole()->block_title)->toBe('A');
});

it('requires a newly added required block before finishing the lesson', function () {
    $lesson = createLessonWithQuizzes(['A']);
    $this->actingAs($this->user)->post(claimUrl($lesson, 0), ['answer' => [1]]);

    $lesson->update(['blocks' => [quizBlock('New'), ...$lesson->blocks]]);
    $this->post("/lessons/{$lesson->slug}/submit")->assertSessionHasErrors('error');

    $this->post(claimUrl($lesson, 0), ['answer' => [1]]);
    $this->post("/lessons/{$lesson->slug}/submit")->assertSessionHas('game_result.status', 'success');
});

it('counts block-type achievements by the block that was cleared, not its old position', function () {
    $lesson = createLessonWithQuizzes(['A']);
    $this->actingAs($this->user)->post(claimUrl($lesson, 0), ['answer' => [1]]);
    $lesson->update(['blocks' => [['type' => 'code_challenge', 'data' => []], ...$lesson->blocks]]);

    $quiz = Achievement::create(['name' => 'Quizzer', 'metric_type' => 'specific_block_type_completed', 'target_id' => 'quiz', 'threshold' => 1]);
    $code = Achievement::create(['name' => 'Coder', 'metric_type' => 'specific_block_type_completed', 'target_id' => 'code_challenge', 'threshold' => 1]);
    (new EvaluateAchievements)->handle(new ProgressRegistered($this->user, 'block'));

    expect($this->user->fresh()->achievements()->pluck('achievement_id')->all())->toBe([$quiz->id]);
});

it('converts existing progress when migrating and restores positions on rollback', function () {
    $migration = require glob(database_path('migrations/*_add_block_id_to_block_submissions_table.php'))[0];
    $lesson = createLessonWithQuizzes(['A', 'B']);
    $migration->down();

    DB::table('lessons')->update(['blocks' => json_encode([quizBlock('A'), quizBlock('B')])]);
    foreach ([1, 7] as $position) {
        DB::table('block_submissions')->insert(['user_id' => $this->user->id, 'lesson_id' => $lesson->id, 'block_index' => $position]);
    }

    $migration->up();

    $ids = $lesson->fresh()->blockIds();
    expect(array_filter(array_unique($ids)))->toHaveCount(2)
        ->and(BlockSubmission::orderBy('block_index')->pluck('block_id')->all())->toBe([$ids[1], 'deleted-7']);

    $lesson->refresh()->update(['blocks' => array_reverse($lesson->blocks)]);
    $migration->down();

    // B now sits at 0; the orphan is parked after the last live block.
    expect(DB::table('block_submissions')->orderBy('id')->pluck('block_index')->all())->toBe([0, 2]);
});
