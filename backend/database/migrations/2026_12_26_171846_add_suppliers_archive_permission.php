<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection($this->getConnection());

        $now = now();

        $permission = $connection->table('permissions')
            ->where('code', 'suppliers.archive')
            ->first();

        if ($permission) {
            $permissionId = (int) $permission->id;
        } else {
            $permissionId = (int) $connection
                ->table('permissions')
                ->insertGetId([
                    'code' => 'suppliers.archive',
                    'name' => 'Archive suppliers',
                    'module' => 'suppliers',
                    'description' => 'Archive suppliers from the business supplier directory.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
        }

        $roles = $connection->table('roles')
            ->whereIn('slug', ['owner', 'admin', 'manager'])
            ->get(['id', 'business_id']);

        $assignments = [];

        foreach ($roles as $role) {
            $assignments[] = [
                'business_id' => $role->business_id,
                'role_id' => $role->id,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($assignments !== []) {
            $connection->table('role_permissions')
                ->insertOrIgnore($assignments);
        }
    }

    public function down(): void
    {
        $connection = DB::connection($this->getConnection());

        $permission = $connection->table('permissions')
            ->where('code', 'suppliers.archive')
            ->first();

        if (! $permission) {
            return;
        }

        $systemRoleIds = $connection->table('roles')
            ->whereIn('slug', ['owner', 'admin', 'manager'])
            ->pluck('id');

        if ($systemRoleIds->isNotEmpty()) {
            $connection->table('role_permissions')
                ->where('permission_id', $permission->id)
                ->whereIn('role_id', $systemRoleIds)
                ->delete();
        }

        // Keep the permission catalogue entry. PermissionSeeder owns
        // this definition, and custom roles may still use it.
    }
};