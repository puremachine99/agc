<?php

use App\Models\User;

test('new users start on the default theme', function () {
    $user = User::factory()->create();

    expect($user->fresh()->theme)->toBe('default');
});

test('a user can pick a theme for their profile', function (string $theme) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('appearance.edit'))
        ->patch(route('theme.update'), ['theme' => $theme])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('appearance.edit'));

    expect($user->fresh()->theme)->toBe($theme);
})->with(['default', 'tech', 'lux', 'professional']);

test('an unknown theme is rejected', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('theme.update'), ['theme' => 'neon'])
        ->assertSessionHasErrors('theme');

    expect($user->fresh()->theme)->toBe('default');
});

test('the chosen theme is rendered on the html element', function () {
    $user = User::factory()->create(['theme' => 'lux']);

    $this->actingAs($user)
        ->get(route('appearance.edit'))
        ->assertOk()
        ->assertSee('data-theme="lux"', false);
});

test('guests cannot change a theme', function () {
    $this->patch(route('theme.update'), ['theme' => 'tech'])
        ->assertRedirect(route('login'));
});
