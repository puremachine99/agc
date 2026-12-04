<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `users.roles` keeps holding role slugs; this table gives each slug a
     * name and a permission set. The built-in roles are inserted with the
     * access they had before permissions existed, so nothing changes for
     * existing users until an admin edits a role.
     */
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('permissions');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_super_admin')->default(false);
            $table->timestamps();
        });

        $collectorPermissions = ['complaints.view', 'collector.view', 'collector.recap', 'collector.collect_cash'];

        $roles = [
            [
                'slug' => 'admin',
                'name' => 'Admin',
                'description' => 'Akses penuh ke seluruh fitur, termasuk fitur yang ditambahkan di masa depan. Tidak bisa diubah.',
                'permissions' => [],
                'is_super_admin' => true,
            ],
            [
                'slug' => 'sales',
                'name' => 'Sales',
                'description' => 'Mendaftarkan client, mengelola tim dan pricelist sendiri. User dengan role ini otomatis punya profil sales.',
                'permissions' => [
                    ...$collectorPermissions,
                    'my_clients.view', 'my_clients.create', 'my_clients.update',
                    'my_team.view', 'my_team.create',
                    'packages.view', 'packages.create', 'packages.update', 'packages.delete',
                    'commission_rules.view', 'commission_rules.update',
                    'commissions.view',
                ],
                'is_super_admin' => false,
            ],
            [
                'slug' => 'teknisi',
                'name' => 'Teknisi',
                'description' => 'Mengerjakan work order dan mengelola jaringan. User dengan role ini otomatis punya profil teknisi.',
                'permissions' => [
                    ...$collectorPermissions,
                    'work_orders.view', 'work_orders.update',
                    'teknisi.view',
                    'network_clients.view', 'network_clients.update',
                    'network.view', 'network.create', 'network.update', 'network.delete',
                ],
                'is_super_admin' => false,
            ],
            [
                'slug' => 'collector',
                'name' => 'Collector',
                'description' => 'Menagih client dari list penagihan yang ditugaskan.',
                'permissions' => $collectorPermissions,
                'is_super_admin' => false,
            ],
        ];

        foreach ($roles as $role) {
            DB::table('roles')->insert([
                ...$role,
                'permissions' => json_encode($role['permissions']),
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
