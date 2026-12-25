<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\User;
use App\Services\Business\BusinessMembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessMembershipController extends Controller
{
    /**
     * List staff members belonging to a business.
     */
    public function index(
        Request $request,
        Business $business,
        BusinessMembershipService $membershipService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $members = $membershipService->listMembers(
            $actor,
            $business,
            (int) ($validated['per_page'] ?? 20)
        );

        return response()->json([
            'data' => $members->items(),
            'meta' => [
                'current_page' => $members->currentPage(),
                'last_page' => $members->lastPage(),
                'per_page' => $members->perPage(),
                'total' => $members->total(),
            ],
        ]);
    }

    /**
     * Change a staff member's role.
     */
    public function updateRole(
        Request $request,
        Business $business,
        int $user,
        BusinessMembershipService $membershipService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'role_id' => ['required', 'integer', 'min:1'],
        ]);

        $membership = $membershipService->changeRole(
            $actor,
            $business,
            $user,
            (int) $validated['role_id']
        );

        return response()->json([
            'message' => 'Staff role updated successfully.',
            'data' => $membership,
        ]);
    }

    /**
     * Activate or suspend a staff member.
     */
    public function updateStatus(
        Request $request,
        Business $business,
        int $user,
        BusinessMembershipService $membershipService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'status' => ['required', 'in:active,suspended'],
        ]);

        $membership = $membershipService->changeStatus(
            $actor,
            $business,
            $user,
            $validated['status']
        );

        return response()->json([
            'message' => 'Staff membership status updated successfully.',
            'data' => $membership,
        ]);
    }

    /**
     * Remove a staff member from a business.
     */
    public function destroy(
        Request $request,
        Business $business,
        int $user,
        BusinessMembershipService $membershipService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $membershipService->removeMember(
            $actor,
            $business,
            $user
        );

        return response()->json([
            'message' => 'Staff member removed successfully.',
        ]);
    }
}