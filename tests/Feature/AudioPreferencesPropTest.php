<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shares audio preferences as enabled when the user has not set them', function () {
    $user = User::factory()->create(['preferences' => null]);

    $response = $this->actingAs($user)->get(route('student.profile'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.sound_effects', true)
        ->where('auth.user.background_audio', true)
    );
});

it('shares audio preferences as disabled when the user turned them off', function () {
    $user = User::factory()->create([
        'preferences' => ['sound_effects' => false, 'background_audio' => false],
    ]);

    $response = $this->actingAs($user)->get(route('student.profile'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.sound_effects', false)
        ->where('auth.user.background_audio', false)
    );
});
