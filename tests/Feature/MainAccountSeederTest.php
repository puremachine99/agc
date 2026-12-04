<?php

use App\Models\User;
use Database\Seeders\MainAccountSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

test('main account seeder creates the developer account first and the admin account', function () {
    (new MainAccountSeeder)->run();

    $developer = User::where('email', 'dev@stbnet.test')->firstOrFail();
    $admin = User::where('email', 'admin@stbnet.test')->firstOrFail();

    expect($developer->id)->toBeLessThan($admin->id)
        ->and(Hash::check('qQ123!@#', $developer->password))->toBeTrue()
        ->and(Hash::check('StbNet2026!', $admin->password))->toBeTrue()
        ->and($developer->hasRole('admin'))->toBeTrue()
        ->and($admin->hasRole('admin'))->toBeTrue()
        ->and($developer->email_verified_at)->not->toBeNull();
});

test('main account seeder is idempotent', function () {
    (new MainAccountSeeder)->run();
    (new MainAccountSeeder)->run();

    expect(User::whereIn('email', ['dev@stbnet.test', 'admin@stbnet.test'])->count())->toBe(2);
});

test('main accounts can log in with their seeded passwords', function (string $email, string $password) {
    (new MainAccountSeeder)->run();

    $this->post(route('login.store'), [
        'login' => $email,
        'password' => $password,
    ]);

    $this->assertAuthenticated();
})->with([
    'developer' => ['dev@stbnet.test', 'qQ123!@#'],
    'admin' => ['admin@stbnet.test', 'StbNet2026!'],
]);

test('database seeder only seeds the main accounts and region master data', function () {
    $this->seed();

    expect(User::orderBy('id')->pluck('email')->all())->toBe(['dev@stbnet.test', 'admin@stbnet.test'])
        ->and(DB::table('provinces')->count())->toBe(34)
        ->and(DB::table('districts')->count())->toBe(7215);

    foreach (['packages', 'sales', 'teknisi', 'clients', 'invoices', 'payments', 'olts', 'odcs', 'odps'] as $table) {
        expect(DB::table($table)->count())->toBe(0, "{$table} should be empty");
    }
});
