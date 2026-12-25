<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Business\BusinessRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessController extends Controller
{
    public function store(
        Request $request,
        BusinessRegistrationService $registrationService
    ): JsonResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'industry' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'currency' => [
                'sometimes',
                'string',
                'size:3',
                'regex:/^[A-Z]{3}$/',
            ],
            'timezone' => ['sometimes', 'string', 'timezone'],
        ]);

        $owner = $request->user();

        abort_unless($owner instanceof User, 401);

        $business = $registrationService->register(
            $owner,
            $validated
        );

        return response()->json([
            'message' => 'Business created successfully.',
            'data' => [
                'business' => [
                    'id' => $business->id,
                    'name' => $business->name,
                    'slug' => $business->slug,
                    'industry' => $business->industry,
                    'email' => $business->email,
                    'phone' => $business->phone,
                    'currency' => $business->currency,
                    'timezone' => $business->timezone,
                    'status' => $business->status,
                ],
                'membership' => [
                    'role' => 'owner',
                    'status' => 'active',
                ],
            ],
        ], 201);
    }
}