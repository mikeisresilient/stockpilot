<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBusinessPermission
{
    public function handle(
        Request $request,
        Closure $next,
        string $permission
    ): Response {
        $user = $request->user();

        if (!$user instanceof User) {
            abort(401, 'Authentication is required.');
        }

        // All protected business routes must contain {business}.
        $routeBusiness = $request->route('business');

        if ($routeBusiness === null) {
            abort(404, 'Business not found.');
        }

        // Support both an already-bound Business model and a route ID.
        $business = $routeBusiness instanceof Business
            ? $routeBusiness
            : Business::query()->findOrFail($routeBusiness);

        $connection = $business->getConnection();

        // Require an active membership in this exact business.
        $membership = $connection->table('business_user')
            ->where('business_id', $business->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->first();

        if (!$membership) {
            throw new AuthorizationException(
                'You are not an active member of this business.'
            );
        }

        // Resolve the permission through the role assigned in this business.
        $hasPermission = $connection->table('role_permissions')
            ->join(
                'permissions',
                'permissions.id',
                '=',
                'role_permissions.permission_id'
            )
            ->where(
                'role_permissions.business_id',
                $business->getKey()
            )
            ->where(
                'role_permissions.role_id',
                $membership->role_id
            )
            ->where('permissions.code', $permission)
            ->exists();

        if (!$hasPermission) {
            throw new AuthorizationException(
                'You do not have the required business permission.'
            );
        }

        return $next($request);
    }
}