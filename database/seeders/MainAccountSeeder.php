<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class MainAccountSeeder extends Seeder
{
    /**
     * The main accounts, in creation order (the developer account comes first).
     *
     * @var list<array{name: string, email: string, phone: string, password: string, roles: list<string>}>
     */
    public const ACCOUNTS = [
        [
            'name' => 'Developer',
            'email' => 'dev@stbnet.test',
            'phone' => '081100000000',
            'password' => 'qQ123!@#',
            'roles' => ['admin'],
        ],
        [
            'name' => 'Admin',
            'email' => 'admin@stbnet.test',
            'phone' => '081100000001',
            'password' => 'StbNet2026!',
            'roles' => ['admin'],
        ],
    ];

    /**
     * Seed the main developer and admin accounts.
     */
    public function run(): void
    {
        foreach (self::ACCOUNTS as $account) {
            $user = User::firstOrNew(['email' => $account['email']]);

            $user->forceFill([
                'name' => $account['name'],
                'phone' => $account['phone'],
                'roles' => $account['roles'],
                'password' => $account['password'],
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
        }
    }
}
