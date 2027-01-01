<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Key block progress by a permanent block ID instead of the block's position,
     * so reordering, inserting or deleting blocks no longer moves student progress.
     * `block_index` stays as a record of where the block was when it was cleared.
     */
    public function up(): void
    {
        Schema::table('block_submissions', function (Blueprint $table): void {
            $table->string('block_id', 36)->nullable()->after('lesson_id');
        });

        DB::table('lessons')->select(['id', 'blocks'])->orderBy('id')->each(function (object $lesson): void {
            $blocks = json_decode((string) $lesson->blocks, true) ?: [];

            foreach ($blocks as $index => $block) {
                $blockId = $block['data']['block_id'] ?? (string) Str::uuid();
                $blocks[$index]['data']['block_id'] = $blockId;

                $this->submissionsAt($lesson->id, $index)->update(['block_id' => $blockId]);
            }

            if ($blocks !== []) {
                DB::table('lessons')->where('id', $lesson->id)->update(['blocks' => json_encode($blocks)]);
            }
        });

        // Progress on blocks that were already deleted: keep the row (it is part of
        // the student's XP history) under an ID that can never match a live block.
        DB::table('block_submissions')->whereNull('block_id')->distinct()->pluck('block_index')
            ->each(fn (int $index): int => DB::table('block_submissions')
                ->whereNull('block_id')
                ->where('block_index', $index)
                ->update(['block_id' => "deleted-{$index}"]));

        // The new unique index comes first: MySQL needs one leading with user_id
        // for the foreign key before the old index can go.
        Schema::table('block_submissions', function (Blueprint $table): void {
            $table->string('block_id', 36)->nullable(false)->change();
            $table->unique(['user_id', 'lesson_id', 'block_id']);
        });

        Schema::table('block_submissions', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'lesson_id', 'block_index']);
        });
    }

    /**
     * Point `block_index` back at each block's current position. Progress on deleted
     * blocks moves past the end of the lesson so it cannot clash with a live block.
     */
    public function down(): void
    {
        DB::table('lessons')->select(['id', 'blocks'])->orderBy('id')->each(function (object $lesson): void {
            $liveIds = array_map(
                static fn (array $block): ?string => $block['data']['block_id'] ?? null,
                json_decode((string) $lesson->blocks, true) ?: [],
            );

            $deletedIds = DB::table('block_submissions')->where('lesson_id', $lesson->id)
                ->whereNotIn('block_id', array_filter($liveIds))
                ->distinct()
                ->pluck('block_id')
                ->all();

            foreach ([...$liveIds, ...$deletedIds] as $index => $blockId) {
                DB::table('block_submissions')->where('lesson_id', $lesson->id)
                    ->where('block_id', $blockId)
                    ->update(['block_index' => $index]);
            }
        });

        Schema::table('block_submissions', function (Blueprint $table): void {
            $table->unique(['user_id', 'lesson_id', 'block_index']);
        });

        Schema::table('block_submissions', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'lesson_id', 'block_id']);
            $table->dropColumn('block_id');
        });
    }

    private function submissionsAt(int $lessonId, int $index): Builder
    {
        return DB::table('block_submissions')->where('lesson_id', $lessonId)->where('block_index', $index);
    }
};
