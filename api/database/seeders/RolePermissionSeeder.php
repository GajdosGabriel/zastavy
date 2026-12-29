<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'orders.viewAny', 'orders.view', 'orders.create', 'orders.update', 'orders.delete', 'orders.storno',
            'orderProducts.manage', 'shippings.manage',
            'products.viewAny', 'products.view', 'products.create', 'products.update', 'products.delete',
            'customers.viewAny', 'customers.view', 'customers.create', 'customers.update', 'customers.delete',
            'users.viewAny', 'users.view', 'users.update',
            'stocks.viewAny', 'stocks.view', 'stocks.create', 'stocks.update', 'stocks.delete',
            'categories.manage', 'announcements.manage', 'settings.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $superAdmin = Role::findOrCreate('super-admin', 'web');
        $admin = Role::findOrCreate('admin', 'web');
        $manager = Role::findOrCreate('manager', 'web');
        $sales = Role::findOrCreate('sales', 'web');
        $warehouse = Role::findOrCreate('warehouse', 'web');
        Role::findOrCreate('customer', 'web');

        $superAdmin->givePermissionTo(Permission::all());
        $admin->givePermissionTo([
            'orders.viewAny', 'orders.view', 'orders.create', 'orders.update', 'orders.storno',
            'orderProducts.manage', 'shippings.manage',
        ]);
        $manager->givePermissionTo([
            'orders.viewAny', 'orders.view', 'orders.create', 'orders.update', 'orders.storno',
            'orderProducts.manage', 'shippings.manage',
        ]);
        $sales->givePermissionTo([
            'orders.viewAny', 'orders.view', 'orders.create', 'orders.update', 'orders.storno',
            'orderProducts.manage',
        ]);
        $warehouse->givePermissionTo([
            'orders.viewAny', 'orders.view', 'shippings.manage',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
