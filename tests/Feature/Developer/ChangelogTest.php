<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('non-admin users cannot open the changelog', function () {
    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->get(route('developer.changelog.index'))
        ->assertForbidden();
});

test('admin sees the months newest first and the latest month rendered', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('developer.changelog.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('developer/Changelog')
            ->where('months.0.key', '2026nov')
            ->where('months.0.label', 'November 2026')
            ->where('months.1.key', '2026okt')
            ->where('selected', '2026nov')
            ->where('html', fn (string $html) => str_contains($html, '<h1>Changelog &amp; Laporan — November 2026</h1>')
                && str_contains($html, '<table>'))
        );
});

test('admin can open a specific month and unknown months fall back to the latest', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($admin)
        ->get(route('developer.changelog.index', ['month' => '2026jul']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selected', '2026jul')
            ->where('html', fn (string $html) => str_contains($html, 'Juli 2026'))
        );

    $this->actingAs($admin)
        ->get(route('developer.changelog.index', ['month' => '../../.env']))
        ->assertInertia(fn (Assert $page) => $page->where('selected', '2026nov'));
});
