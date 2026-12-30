<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserBusinessController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rows = DB::table('business_user as membership')
            ->join(
                'businesses as business',
                'business.id',
                '=',
                'membership.business_id'
            )
            ->join('roles as role', function (JoinClause $join): void {
                $join->on('role.business_id', '=', 'membership.business_id')
                    ->on('role.id', '=', 'membership.role_id');
            })
            ->leftJoin('role_permissions as role_permission', function (JoinClause $join): void {
                $join->on('role_permission.business_id', '=', 'membership.business_id')
                    ->on('role_permission.role_id', '=', 'membership.role_id');
            })
            ->leftJoin(
                'permissions as permission',
                'permission.id',
                '=',
                'role_permission.permission_id'
            )
            ->where('membership.user_id', $request->user()->getAuthIdentifier())
            ->where('membership.status', 'active')
            ->where('business.status', 'active')
            ->whereNull('business.deleted_at')
            ->select([
                'business.id as business_id',
                'business.name as business_name',
                'business.slug as business_slug',
                'business.industry as business_industry',
                'business.email as business_email',
                'business.phone as business_phone',
                'business.currency as business_currency',
                'business.timezone as business_timezone',
                'business.status as business_status',
                'membership.status as membership_status',
                'membership.joined_at as membership_joined_at',
                'role.id as role_id',
                'role.name as role_name',
                'role.slug as role_slug',
                'permission.code as permission_code',
            ])
            ->orderBy('business.name')
            ->orderBy('permission.code')
            ->get();

        $businesses = $rows
            ->groupBy('business_id')
            ->map(function ($membershipRows): array {
                $business = $membershipRows->first();

                return [
                    'id' => (int) $business->business_id,
                    'name' => $business->business_name,
                    'slug' => $business->business_slug,
                    'industry' => $business->business_industry,
                    'email' => $business->business_email,
                    'phone' => $business->business_phone,
                    'currency' => $business->business_currency,
                    'timezone' => $business->business_timezone,
                    'status' => $business->business_status,
                    'membership' => [
                        'status' => $business->membership_status,
                        'joined_at' => $business->membership_joined_at,
                        'role' => [
                            'id' => (int) $business->role_id,
                            'name' => $business->role_name,
                            'slug' => $business->role_slug,
                        ],
                    ],
                    'permissions' => $membershipRows
                        ->pluck('permission_code')
                        ->filter()
                        ->unique()
                        ->values()
                        ->all(),
                ];
            })
            ->values();

        return response()->json([
            'message' => 'Businesses retrieved successfully.',
            'data' => [
                'businesses' => $businesses,
            ],
        ]);
    }
}
