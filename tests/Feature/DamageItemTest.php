<?php

use App\Models\DamageItem;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('admin can view the damage item list', function () {
    DamageItem::factory()->create(['name' => 'Ganti adaptor']);

    $this->actingAs(User::factory()->create())
        ->get(route('damage-items.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('damage-items/Index')
            ->has('damageItems', 1)
            ->where('damageItems.0.name', 'Ganti adaptor'),
        );
});

test('admin can create, update, and delete a damage item', function () {
    $admin = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('damage-items.store'), ['name' => 'Ganti adaptor', 'cost' => 75000, 'is_active' => true])
        ->assertRedirect(route('damage-items.index'));

    $damageItem = DamageItem::query()->sole();

    expect($damageItem->name)->toBe('Ganti adaptor')
        ->and($damageItem->cost)->toBe(75000.0);

    $this->actingAs($admin)
        ->put(route('damage-items.update', $damageItem), ['name' => 'Ganti adaptor 12V', 'cost' => 80000, 'is_active' => false])
        ->assertRedirect(route('damage-items.index'));

    expect($damageItem->fresh())
        ->name->toBe('Ganti adaptor 12V')
        ->is_active->toBeFalse();

    $this->actingAs($admin)
        ->delete(route('damage-items.destroy', $damageItem))
        ->assertRedirect(route('damage-items.index'));

    expect(DamageItem::query()->count())->toBe(0);
});

test('damage items require a name and a non-negative cost', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('damage-items.store'), ['name' => '', 'cost' => -1, 'is_active' => true])
        ->assertSessionHasErrors(['name', 'cost']);
});

test('validation messages are shown in indonesian with on-screen field names', function () {
    app()->setLocale('id');

    $this->actingAs(User::factory()->create())
        ->post(route('damage-items.store'), ['name' => '', 'cost' => 1, 'is_active' => true])
        ->assertSessionHasErrors(['name' => 'Nama wajib diisi.']);
});

test('non-admins cannot manage damage items', function () {
    $teknisi = User::factory()->create(['roles' => ['teknisi']]);

    $this->actingAs($teknisi)->get(route('damage-items.index'))->assertForbidden();
    $this->actingAs($teknisi)
        ->post(route('damage-items.store'), ['name' => 'X', 'cost' => 1, 'is_active' => true])
        ->assertForbidden();
});
