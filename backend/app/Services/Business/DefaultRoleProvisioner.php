<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class DefaultRoleProvisioner
{
    /**
     * Create the default roles for a business.
     *
     * Existing roles and their customized permissions are preserved.
     *
     * @return array<string, Role>
     */
    public function provisionFor(Business $business): array
    {
        if (! $business->exists || ! $business->getKey()) {
            throw new InvalidArgumentException(
                'Default roles can only be provisioned for a saved business.'
            );
        }

        $permissionIdsByCode = Permission::query()
            ->orderBy('code')
            ->pluck('id', 'code');

        $allPermissionCodes = $permissionIdsByCode->keys()->all();

        $definitions = $this->roleDefinitions($allPermissionCodes);

        // Ensure every permission referenced by the role definitions exists.
        $requiredCodes = collect($definitions)
            ->flatMap(
                fn (array $definition) => $definition['permissions']
            )
            ->unique()
            ->values()
            ->all();

        $availableCodes = $permissionIdsByCode->keys()->all();

        $missingCodes = array_values(
            array_diff($requiredCodes, $availableCodes)
        );

        if ($missingCodes !== []) {
            throw new LogicException(
                'Missing permissions: ' . implode(', ', $missingCodes)
            );
        }

        return DB::connection($business->getConnectionName())->transaction(
            function () use (
                $business,
                $definitions,
                $permissionIdsByCode
            ): array {
                $createdRoles = [];

                foreach ($definitions as $slug => $definition) {
                    $role = $business->roles()->firstOrCreate(
                        ['slug' => $slug],
                        [
                            'name' => $definition['name'],
                            'description' => $definition['description'],
                            'is_system' => true,
                            'is_default' => true,
                        ]
                    );

                    // Only assign the initial permissions when the role
                    // is created. Never overwrite customized permissions.
                    if ($role->wasRecentlyCreated) {
                        $permissionIds = collect(
                            $definition['permissions']
                        )
                            ->map(
                                fn (string $code): int =>
                                    (int) $permissionIdsByCode->get($code)
                            )
                            ->all();

                        $role->permissions()->syncWithPivotValues(
                            $permissionIds,
                            ['business_id' => $business->getKey()]
                        );
                    }

                    $createdRoles[$slug] = $role;
                }

                return $createdRoles;
            }
        );
    }

    /**
     * Define the permissions assigned to each default role.
     *
     * @return array<string, array{
     *     name: string,
     *     description: string,
     *     permissions: array<int, string>
     * }>
     */
    private function roleDefinitions(array $allPermissionCodes): array
    {
        return [
            // Full business access.
            'owner' => [
                'name' => 'Owner',
                'description' => 'Full control over the business.',
                'permissions' => $allPermissionCodes,
            ],

            // All permissions except business deletion.
            'admin' => [
                'name' => 'Admin',
                'description' => 'Manages business operations and staff.',
                'permissions' => array_values(
                    array_diff($allPermissionCodes, [
                        'business.delete',
                    ])
                ),
            ],

            // Manages daily business operations.
            'manager' => [
                'name' => 'Manager',
                'description' => 'Manages sales, inventory and operations.',
                'permissions' => [
                    'dashboard.view',
                    'business.view',
                    'staff.view',

                    'products.view',
                    'products.create',
                    'products.update',
                    'products.archive',

                    'categories.view',
                    'categories.create',
                    'categories.update',
                    'categories.archive',

                    'inventory.view',
                    'inventory.adjust',
                    'inventory.transfer',

                    'sales.view_all',
                    'sales.create',
                    'sales.void',
                    'sales.refund',
                    'sales.discount',

                    'customers.view',
                    'customers.create',
                    'customers.update',
                    'customers.archive',

                    'suppliers.view',
                    'suppliers.create',
                    'suppliers.update',
                    'suppliers.archive',

                    'purchases.view',
                    'purchases.create',
                    'purchases.receive',
                    'purchases.cancel',

                    'reports.view',
                    'reports.export',
                    'settings.view',
                    'notifications.view',
                ],
            ],

            // Handles point-of-sale activities.
            'cashier' => [
                'name' => 'Cashier',
                'description' => 'Processes sales and serves customers.',
                'permissions' => [
                    'dashboard.view',
                    'products.view',
                    'categories.view',
                    'inventory.view',
                    'sales.view_own',
                    'sales.create',
                    'customers.view',
                    'customers.create',
                    'notifications.view',
                ],
            ],

            // Manages stock, products and suppliers.
            'inventory-manager' => [
                'name' => 'Inventory Manager',
                'description' => 'Manages products, stock and purchasing.',
                'permissions' => [
                    'dashboard.view',

                    'products.view',
                    'products.create',
                    'products.update',

                    'categories.view',
                    'categories.create',
                    'categories.update',

                    'inventory.view',
                    'inventory.adjust',
                    'inventory.transfer',

                    'suppliers.view',
                    'suppliers.create',
                    'suppliers.update',

                    'purchases.view',
                    'purchases.create',
                    'purchases.receive',
                    'purchases.cancel',

                    'reports.view',
                    'notifications.view',
                ],
            ],
        ];
    }
}