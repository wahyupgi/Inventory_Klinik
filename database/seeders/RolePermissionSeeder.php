<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Granular permissions covering all 18 planned modules.
     *
     * @var array<int, string>
     */
    private array $permissions = [
        // Dashboard & Analytics
        'dashboard.view',
        'analytics.view',

        // Master Data
        'items.view',
        'items.create',
        'items.update',
        'items.deactivate',
        'items.force_delete',
        'categories.view',
        'categories.manage',
        'units.view',
        'units.manage',
        'suppliers.view',
        'suppliers.manage',
        'warehouses.view',
        'warehouses.manage',

        // Inventory Transactions
        'goods_receipts.view',
        'goods_receipts.create',
        'goods_receipts.post',
        'goods_receipts.reverse',
        'goods_issues.view',
        'goods_issues.create',
        'goods_issues.post',
        'goods_issues.reverse',
        'goods_issues.dispose_expired',

        // Stock, Batch, Expiry, Opname & PR
        'stocks.view',
        'batches.view',
        'batches.quarantine',
        'expiry.view',
        'first_aid_kits.view',
        'first_aid_kits.manage',
        'first_aid_kits.inspect',
        'first_aid_kits.refill',
        'patient_visits.view',
        'patient_visits.manage',
        'stock_opnames.view',
        'stock_opnames.create',
        'stock_opnames.count',
        'stock_opnames.post',
        'stock_opnames.approve',
        'stock_movements.view',
        'purchase_requests.view',
        'purchase_requests.create',
        'purchase_requests.submit',
        'purchase_requests.approve',

        // Reporting, Audit & Settings
        'reports.view',
        'reports.export',
        'audit_logs.view',
        'settings.view',
        'settings.manage',
        'users.manage',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->permissions as $permission) {
            Permission::query()->firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        // V1 Active Role: Perawat
        $perawatPermissions = [
            'dashboard.view',
            'analytics.view',
            'items.view',
            'items.create',
            'items.update',
            'items.deactivate',
            'items.force_delete',
            'categories.view',
            'categories.manage',
            'units.view',
            'units.manage',
            'suppliers.view',
            'suppliers.manage',
            'warehouses.view',
            'warehouses.manage',
            'goods_receipts.view',
            'goods_receipts.create',
            'goods_receipts.post',
            'goods_receipts.reverse',
            'goods_issues.view',
            'goods_issues.create',
            'goods_issues.post',
            'goods_issues.reverse',
            'goods_issues.dispose_expired',
            'stocks.view',
            'batches.view',
            'batches.quarantine',
            'expiry.view',
            'first_aid_kits.view',
            'first_aid_kits.manage',
            'first_aid_kits.inspect',
            'first_aid_kits.refill',
            'patient_visits.view',
            'patient_visits.manage',
            'stock_opnames.view',
            'stock_opnames.create',
            'stock_opnames.count',
            'stock_opnames.post',
            'stock_movements.view',
            'purchase_requests.view',
            'purchase_requests.create',
            'purchase_requests.submit',
            'reports.view',
            'reports.export',
            'audit_logs.view',
            'settings.view',
            'settings.manage',
        ];

        $perawat = Role::query()->firstOrCreate(['name' => 'perawat', 'guard_name' => 'web']);
        $perawat->syncPermissions($perawatPermissions);

        // Future roles prepared cleanly (multi-role ready)
        $admin = Role::query()->firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin->syncPermissions($this->permissions);

        $apoteker = Role::query()->firstOrCreate(['name' => 'apoteker', 'guard_name' => 'web']);
        $apoteker->syncPermissions([
            'dashboard.view', 'analytics.view', 'items.view', 'items.create', 'items.update',
            'categories.view', 'units.view', 'suppliers.view', 'warehouses.view',
            'goods_receipts.view', 'goods_receipts.create', 'goods_receipts.post', 'goods_receipts.reverse',
            'goods_issues.view', 'goods_issues.create', 'goods_issues.post', 'goods_issues.dispose_expired',
            'stocks.view', 'batches.view', 'batches.quarantine', 'expiry.view',
            'first_aid_kits.view', 'first_aid_kits.manage', 'first_aid_kits.inspect', 'first_aid_kits.refill',
            'patient_visits.view', 'patient_visits.manage',
            'stock_opnames.view', 'stock_opnames.create', 'stock_opnames.count', 'stock_opnames.approve', 'stock_opnames.post',
            'stock_movements.view', 'purchase_requests.view', 'purchase_requests.create', 'purchase_requests.submit',
            'reports.view', 'reports.export',
        ]);

        $dokter = Role::query()->firstOrCreate(['name' => 'dokter', 'guard_name' => 'web']);
        $dokter->syncPermissions([
            'dashboard.view', 'items.view', 'stocks.view', 'batches.view', 'expiry.view', 'first_aid_kits.view',
            'patient_visits.view', 'patient_visits.manage',
            'goods_issues.view', 'purchase_requests.view', 'purchase_requests.create', 'reports.view',
        ]);

        $purchasing = Role::query()->firstOrCreate(['name' => 'purchasing', 'guard_name' => 'web']);
        $purchasing->syncPermissions([
            'dashboard.view', 'items.view', 'suppliers.view', 'suppliers.manage',
            'goods_receipts.view', 'purchase_requests.view', 'purchase_requests.approve',
            'reports.view', 'reports.export',
        ]);

        $manager = Role::query()->firstOrCreate(['name' => 'manager', 'guard_name' => 'web']);
        $manager->syncPermissions([
            'dashboard.view', 'analytics.view', 'items.view', 'suppliers.view', 'warehouses.view',
            'stocks.view', 'batches.view', 'expiry.view', 'first_aid_kits.view', 'patient_visits.view', 'stock_opnames.view', 'stock_opnames.approve',
            'stock_movements.view', 'purchase_requests.view', 'purchase_requests.approve',
            'reports.view', 'reports.export', 'audit_logs.view',
        ]);

        $auditor = Role::query()->firstOrCreate(['name' => 'auditor', 'guard_name' => 'web']);
        $auditor->syncPermissions([
            'dashboard.view', 'analytics.view', 'items.view', 'categories.view', 'units.view',
            'suppliers.view', 'warehouses.view', 'goods_receipts.view', 'goods_issues.view',
            'stocks.view', 'batches.view', 'expiry.view', 'first_aid_kits.view', 'patient_visits.view', 'stock_opnames.view',
            'stock_movements.view', 'purchase_requests.view', 'reports.view', 'reports.export',
            'audit_logs.view',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
