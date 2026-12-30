<?php

namespace App\Http\Controllers;

use App\Mail\BusinessInvitationMail;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\User;
use App\Services\Business\BusinessInvitationAcceptanceService;
use App\Services\Business\BusinessInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class BusinessInvitationController extends Controller
{
    /**
     * List invitations belonging to the selected business.
     */
    public function index(
        Request $request,
        Business $business,
        BusinessInvitationService $invitationService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'in:pending,accepted,revoked,expired'],
        ]);

        $invitations = $invitationService->listForBusiness(
            $actor,
            $business,
            (int) ($validated['per_page'] ?? 20),
            $validated['status'] ?? null
        );

        return response()->json([
            'data' => $invitations->items(),
            'meta' => [
                'current_page' => $invitations->currentPage(),
                'last_page' => $invitations->lastPage(),
                'per_page' => $invitations->perPage(),
                'total' => $invitations->total(),
            ],
        ]);
    }
    /**
     * Invite an employee to a business.
     */
    public function store(
        Request $request,
        Business $business,
        BusinessInvitationService $invitationService
    ): JsonResponse {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role_id' => ['required', 'integer', 'min:1'],
        ]);

        $inviter = $request->user();

        abort_unless($inviter instanceof User, 401);

        // The service performs membership, permission and tenant checks.
        $result = $invitationService->invite(
            $inviter,
            $business,
            $validated['email'],
            (int) $validated['role_id']
        );

        $invitation = $result['invitation'];
        $plainToken = $result['plain_token'];

        $role = $invitation->role;

        // This is a provisional app-facing URL. We'll connect it to
        // the Flutter deep-link destination when the mobile app exists.
        $acceptUrl = rtrim(config('app.url'), '/')
            . '/invitations/accept?token='
            . rawurlencode($plainToken);

        $expiresAtLabel = $invitation->expires_at
            ->timezone($business->timezone)
            ->format('F j, Y \a\t g:i A T');

        try {
            Mail::to($invitation->email)->send(
                new BusinessInvitationMail(
                    businessName: $business->name,
                    roleName: $role->name,
                    inviterName: $inviter->name,
                    acceptUrl: $acceptUrl,
                    expiresAtLabel: $expiresAtLabel,
                )
            );
        } catch (Throwable) {
            // Invalidate the invitation if delivery fails.
            // Do not log or expose the raw token.
            DB::connection($business->getConnectionName())
                ->table('business_invitations')
                ->where('business_id', $business->id)
                ->where('id', $invitation->id)
                ->where('status', BusinessInvitation::STATUS_PENDING)
                ->update([
                    'status' => BusinessInvitation::STATUS_REVOKED,
                    'revoked_at' => now(),
                    'updated_at' => now(),
                ]);

            return response()->json([
                'message' => 'The invitation could not be delivered. Please try again.',
            ], 503);
        }

        return response()->json([
            'message' => 'Invitation sent successfully.',
            'data' => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'role' => [
                    'id' => $role->id,
                    'name' => $role->name,
                ],
                'status' => $invitation->status,
                'expires_at' => $invitation->expires_at->toISOString(),
            ],
        ], 201);
    }

    /**
     * Revoke a pending invitation.
     */
    public function destroy(
        Request $request,
        Business $business,
        int $invitation,
        BusinessInvitationService $invitationService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $revoked = $invitationService->revoke(
            $actor,
            $business,
            $invitation
        );

        return response()->json([
            'message' => 'Invitation revoked successfully.',
            'data' => [
                'id' => $revoked->id,
                'status' => $revoked->status,
                'revoked_at' => $revoked->revoked_at?->toISOString(),
            ],
        ]);
    }

    /**
     * Accept an invitation as the authenticated, verified user.
     */
    public function accept(
        Request $request,
        BusinessInvitationAcceptanceService $acceptanceService
    ): JsonResponse {
        $validated = $request->validate([
            'token' => [
                'required',
                'string',
                'size:64',
                'regex:/^[a-f0-9]{64}$/i',
            ],
        ]);

        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $invitation = $acceptanceService->accept(
            $user,
            $validated['token']
        );

        $invitation->load(['business', 'role']);

        return response()->json([
            'message' => 'Invitation accepted successfully.',
            'data' => [
                'business' => [
                    'id' => $invitation->business->id,
                    'name' => $invitation->business->name,
                ],
                'role' => [
                    'id' => $invitation->role->id,
                    'name' => $invitation->role->name,
                    'slug' => $invitation->role->slug,
                ],
                'membership_status' => 'active',
                'accepted_at' => $invitation->accepted_at->toISOString(),
            ],
        ]);
    }
}