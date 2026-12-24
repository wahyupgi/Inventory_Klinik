<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's baseline reference data safely and idempotently.
     * No user accounts or hardcoded passwords are created here.
     * Use `php artisan clinic:create-user` to create the initial nurse account.
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            DefaultWarehouseSeeder::class,
            SystemSettingSeeder::class,
            InitialMasterReferenceSeeder::class,
        ]);
    }
}
