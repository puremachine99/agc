<?php

use App\Models\Package;

test('a guest can view the landing page', function () {
    $this->get(route('landing'))->assertOk();
});

test('the landing page only lists active packages', function () {
    $active = Package::create(['name' => 'Aktif', 'speed_mbps' => 20, 'price' => 100000, 'is_active' => true]);
    Package::create(['name' => 'Nonaktif', 'price' => 150000, 'is_active' => false]);

    $response = $this->get(route('landing'));

    $response->assertInertia(fn ($page) => $page
        ->component('landing/Home')
        ->has('packages', 1)
        ->where('packages.0.id', $active->id)
        ->where('packages.0.speed_mbps', 20)
    );
});
