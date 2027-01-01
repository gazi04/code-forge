<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\EloquentSortable\Sortable;
use Spatie\EloquentSortable\SortableTrait;

#[Table('lessons')]
#[Fillable(['course_id', 'name', 'slug', 'xp_reward', 'coin_reward', 'estimated_duration', 'is_boss', 'blocks'])]
class Lesson extends Model implements Sortable
{
    use HasFactory;
    use SortableTrait;

    protected $sortable = [
        'order_column_name' => 'sort_order',
        'sort_when_creating' => true,
    ];

    protected $casts = [
        'is_boss' => 'boolean',
        'xp_reward' => 'integer',
        'coin_reward' => 'integer',
        'estimated_duration' => 'integer',
        'blocks' => 'array',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (Lesson $lesson): void {
            $lesson->ensureBlockIds();
        });
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function blockSubmissions(): HasMany
    {
        return $this->hasMany(BlockSubmission::class);
    }

    /**
     * IDs of the lesson's blocks, keyed by their current position.
     *
     * @return array<int, string>
     */
    public function blockIds(): array
    {
        return array_map(
            static fn (array $block): string => $block['data']['block_id'] ?? '',
            array_values($this->blocks ?? []),
        );
    }

    /**
     * Give every block a permanent, unique `data.block_id`. Student progress is
     * stored against it, so an existing ID must never change.
     */
    private function ensureBlockIds(): void
    {
        $blocks = $this->blocks ?? [];
        $seenIds = [];

        foreach ($blocks as $index => $block) {
            $blockId = $block['data']['block_id'] ?? null;

            if (blank($blockId) || in_array($blockId, $seenIds, true)) {
                $blockId = (string) Str::uuid();
                $blocks[$index]['data']['block_id'] = $blockId;
            }

            $seenIds[] = $blockId;
        }

        if ($blocks !== ($this->blocks ?? [])) {
            $this->blocks = $blocks;
        }
    }
}
