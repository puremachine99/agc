<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot open the guide', function () {
    $this->get(route('guide.index'))->assertRedirect(route('login'));
});

test('every staff role can open the guide', function () {
    foreach (['admin', 'sales', 'teknisi', 'collector'] as $role) {
        $this->actingAs(User::factory()->create(['roles' => [$role]]))
            ->get(route('guide.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('guide/Index')
                ->where('auth.user.roles', [$role]),
            );
    }
});
