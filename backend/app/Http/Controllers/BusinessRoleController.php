<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\User;
use App\Services\Business\BusinessRoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessRoleController extends Controller
{
    /**
     * List roles belonging to a business.
     */
    public function index(
        Request $request,
        Business $business,
        BusinessRoleService $roleService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $roles = $roleService->listRoles($actor, $business);

        return response()->json([
            'data' => $roles,
        ]);
    }

    /**
     * List the available permission catalogue.
     */
    public function permissions(
        Request $request,
        Business $business,
        BusinessRoleService $roleService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $permissions = $roleService->listPermissions(
            $actor,
            $business
        );

        return response()->json([
            'data' => $permissions,
        ]);
    }

    /**
     * Create a custom business role.
     */
    public function store(
        Request $request,
        Business $business,
        BusinessRoleService $roleService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $role = $roleService->createRole(
            $actor,
            $business,
            $validated['name'],
            $validated['description'] ?? null
        );

        return response()->json([
            'message' => 'Role created successfully.',
            'data' => $role,
        ], 201);
    }

    /**
     * Update a custom business role.
     */
    public function update(
        Request $request,
        Business $business,
        int $role,
        BusinessRoleService $roleService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        // Preserve the existing description when it is not supplied.
        $description = array_key_exists('description', $validated)
            ? $validated['description']
            : $business->roles()->whereKey($role)->value('description');

        $updatedRole = $roleService->updateRole(
            $actor,
            $business,
            $role,
            $validated['name'],
            $description
        );

        return response()->json([
            'message' => 'Role updated successfully.',
            'data' => $updatedRole,
        ]);
    }

    /**
     * Replace the permissions assigned to a custom role.
     */
    public function updatePermissions(
        Request $request,
        Business $business,
        int $role,
        BusinessRoleService $roleService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => [
                'required',
                'string',
                'distinct',
                'max:100',
            ],
        ]);

        $updatedRole = $roleService->assignPermissions(
            $actor,
            $business,
            $role,
            $validated['permissions']
        );

        return response()->json([
            'message' => 'Role permissions updated successfully.',
            'data' => $updatedRole,
        ]);
    }

    /**
     * Delete an unused custom role.
     */
    public function destroy(
        Request $request,
        Business $business,
        int $role,
        BusinessRoleService $roleService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $roleService->deleteRole(
            $actor,
            $business,
            $role
        );

        return response()->json([
            'message' => 'Role deleted successfully.',
        ]);
    }
}