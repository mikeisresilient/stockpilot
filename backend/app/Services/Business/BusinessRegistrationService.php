<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BusinessRegistrationService
{
    public function __construct(
        private readonly DefaultRoleProvisioner $roleProvisioner
    ) {}

    public function register(User $owner, array $data): Business
    {
        return DB::transaction(function () use ($owner, $data) {
            $business = $owner->createdBusinesses()->create([
                'name' => $data['name'],
                'slug' => $this->generateUniqueSlug($data['name']),
                'industry' => $data['industry'] ?? null,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'currency' => $data['currency'] ?? 'NGN',
                'timezone' => $data['timezone'] ?? 'Africa/Lagos',
                'status' => 'active',
                'settings' => [],
            ]);

            $roles = $this->roleProvisioner->provisionFor($business);

            $business->users()->attach($owner->getKey(), [
                'role_id' => $roles['owner']->getKey(),
                'status' => 'active',
                'invited_by' => null,
                'joined_at' => now(),
            ]);

            // Every new business starts with a default stock location.
            $business->stockLocations()->create([
                'created_by' => $owner->getKey(),
                'name' => 'Main Store',
                'code' => 'MAIN',
                'is_default' => true,
                'status' => 'active',
            ]);

            return $business;
        });
    }

    private function generateUniqueSlug(string $name): string
    {
        $baseSlug = Str::slug($name) ?: 'business';
        $slug = $baseSlug;
        $suffix = 2;

        while (Business::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}