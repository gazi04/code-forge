<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shares accessibility mode as disabled when the user has not set it', function () {
    $user = User::factory()->create(['preferences' => null]);

    $response = $this->actingAs($user)->get(route('student.profile'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.accessibility_mode', false)
    );
});

it('shares accessibility mode as enabled when the user turned it on', function () {
    $user = User::factory()->create([
        'preferences' => ['accessibility_mode' => true],
    ]);

    $response = $this->actingAs($user)->get(route('student.profile'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.accessibility_mode', true)
    );
});
