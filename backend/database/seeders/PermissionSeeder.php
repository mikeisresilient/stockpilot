<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // Dashboard
            ['dashboard.view', 'View dashboard', 'dashboard'],

            // Business
            ['business.view', 'View business details', 'business'],
            ['business.update', 'Update business details', 'business'],
            ['business.delete', 'Delete business', 'business'],

            // Staff
            ['staff.view', 'View staff members', 'staff'],
            ['staff.invite', 'Invite staff members', 'staff'],
            ['staff.change_role', 'Change staff roles', 'staff'],
            ['staff.change_status', 'Activate or deactivate staff', 'staff'],
            ['staff.remove', 'Remove staff members', 'staff'],

            // Roles and permissions
            ['roles.view', 'View roles', 'roles'],
            ['roles.create', 'Create roles', 'roles'],
            ['roles.update', 'Update roles', 'roles'],
            ['roles.delete', 'Delete roles', 'roles'],
            ['roles.assign_permissions', 'Assign permissions to roles', 'roles'],

            // Products
            ['products.view', 'View products', 'products'],
            ['products.create', 'Create products', 'products'],
            ['products.update', 'Update products', 'products'],
            ['products.archive', 'Archive products', 'products'],

            // Categories
            ['categories.view', 'View product categories', 'categories'],
            ['categories.create', 'Create categories', 'categories'],
            ['categories.update', 'Update categories', 'categories'],
            ['categories.archive', 'Archive categories', 'categories'],

            // Inventory
            ['inventory.view', 'View inventory levels', 'inventory'],
            ['inventory.adjust', 'Adjust inventory quantities', 'inventory'],
            ['inventory.transfer', 'Transfer stock between locations', 'inventory'],

            // Sales
            ['sales.view_own', 'View own sales', 'sales'],
            ['sales.view_all', 'View all business sales', 'sales'],
            ['sales.create', 'Create sales', 'sales'],
            ['sales.void', 'Void sales', 'sales'],
            ['sales.refund', 'Process refunds', 'sales'],
            ['sales.discount', 'Apply sale discounts', 'sales'],

            // Customers
            ['customers.view', 'View customers', 'customers'],
            ['customers.create', 'Create customers', 'customers'],
            ['customers.update', 'Update customers', 'customers'],
            ['customers.archive', 'Archive customers', 'customers'],

            // Suppliers
            ['suppliers.view', 'View suppliers', 'suppliers'],
            ['suppliers.create', 'Create suppliers', 'suppliers'],
            ['suppliers.update', 'Update suppliers', 'suppliers'],
            ['suppliers.archive', 'Archive suppliers', 'suppliers'],

            // Purchases
            ['purchases.view', 'View purchase orders', 'purchases'],
            ['purchases.create', 'Create purchase orders', 'purchases'],
            ['purchases.receive', 'Receive purchased stock', 'purchases'],
            ['purchases.cancel', 'Cancel purchase orders', 'purchases'],

            // Reports
            ['reports.view', 'View business reports', 'reports'],
            ['reports.export', 'Export business reports', 'reports'],

            // Settings
            ['settings.view', 'View business settings', 'settings'],
            ['settings.update', 'Update business settings', 'settings'],

            // Notifications
            ['notifications.view', 'View notifications', 'notifications'],
        ];

        foreach ($permissions as [$code, $name, $module]) {
            Permission::updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'module' => $module,
                    'description' => $name . '.',
                ]
            );
        }
    }
}