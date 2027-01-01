<?php

use App\Filament\Resources\Lessons\Pages\EditLesson;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\ThemePack;
use App\Models\User;
use App\Models\World;
use Filament\Actions\Testing\TestAction;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $theme = ThemePack::create(['name' => 'T', 'identifier' => 'theme_builder', 'config' => []]);
    $world = World::create(['name' => 'W', 'slug' => 'w', 'theme_pack_id' => $theme->id]);
    $course = Course::create(['world_id' => $world->id, 'name' => 'C', 'slug' => 'c', 'age_tier' => 'junior', 'difficulty' => 1, 'estimated_duration' => 30, 'min_level_requirement' => 1]);

    $this->lesson = Lesson::create([
        'course_id' => $course->id,
        'name' => 'L',
        'slug' => 'l',
        'xp_reward' => 10,
        'coin_reward' => 5,
        'estimated_duration' => 5,
        'blocks' => [
            ['type' => 'text_content', 'data' => ['content' => 'First']],
            ['type' => 'text_content', 'data' => ['content' => 'Second']],
        ],
    ]);
    $this->ids = $this->lesson->blockIds();

    $this->editor = Livewire::actingAs(User::factory()->create(['role' => 'admin']))
        ->test(EditLesson::class, ['record' => $this->lesson->getRouteKey()]);
});

function runBlockAction(Testable $editor, string $name, array $arguments): Testable
{
    return $editor->callAction(TestAction::make($name)->schemaComponent('blocks')->arguments($arguments));
}

it('keeps each block ID when an admin reorders and saves', function () {
    $keys = array_keys($this->editor->get('data.blocks'));

    runBlockAction($this->editor, 'reorder', ['items' => array_reverse($keys)])
        ->call('save')
        ->assertHasNoFormErrors();

    $lesson = $this->lesson->fresh();
    expect($lesson->blockIds())->toBe(array_reverse($this->ids))
        ->and($lesson->blocks[0]['data']['content'])->toBe('Second');
});

it('gives a cloned block its own ID and leaves the original alone', function () {
    $firstKey = array_key_first($this->editor->get('data.blocks'));

    runBlockAction($this->editor, 'clone', ['item' => $firstKey]);
    $keys = array_keys($this->editor->get('data.blocks'));

    // Drag the copy above the original: the original must still own its ID.
    runBlockAction($this->editor, 'reorder', ['items' => array_reverse($keys)])
        ->call('save')
        ->assertHasNoFormErrors();

    $savedIds = $this->lesson->fresh()->blockIds();
    expect($savedIds)->toHaveCount(3)
        ->and(array_slice($savedIds, 1))->toBe(array_reverse($this->ids))
        ->and($this->ids)->not->toContain($savedIds[0]);
});

it('keeps a new block ID stable across two saves on the same page', function () {
    runBlockAction($this->editor, 'add', ['block' => 'text_content']);
    $newKey = array_key_last($this->editor->get('data.blocks'));

    $this->editor->set("data.blocks.{$newKey}.data.content", 'Third')->call('save')->assertHasNoFormErrors();
    $afterFirstSave = $this->lesson->fresh()->blockIds();
    $this->editor->call('save')->assertHasNoFormErrors();

    expect($afterFirstSave)->toHaveCount(3)
        ->and($this->lesson->fresh()->blockIds())->toBe($afterFirstSave);
});
