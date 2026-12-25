<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Category;
use App\Models\Role;
use App\Models\User;
use App\Services\Business\CategoryService;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CategoryControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_list_categories_with_pagination(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CategoryService::class);

        $service->createCategory($owner, $business, 'Electronics');
        $service->createCategory($owner, $business, 'Furniture');
        $service->createCategory($owner, $business, 'Groceries');

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/categories?per_page=2"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonCount(2, 'data');
    }

    public function test_owner_can_filter_categories_by_status(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CategoryService::class);

        $service->createCategory($owner, $business, 'Electronics');

        $furniture = $service->createCategory(
            $owner,
            $business,
            'Furniture'
        );

        $service->changeStatus(
            $owner,
            $business,
            $furniture->id,
            'inactive'
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/categories?status=inactive"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Furniture');
    }

    public function test_owner_can_create_category_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $response = $this->postJson(
            "/api/businesses/{$business->id}/categories",
            [
                'name' => 'Electronics',
                'description' => 'Electronic devices and accessories.',
            ]
        );

        $response->assertCreated()
            ->assertJsonPath(
                'message',
                'Category created successfully.'
            )
            ->assertJsonPath('data.name', 'Electronics')
            ->assertJsonPath('data.slug', 'electronics')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.business_id', $business->id)
            ->assertJsonPath('data.created_by', $owner->id);

        $this->assertDatabaseHas('categories', [
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);
    }

    public function test_owner_can_update_category_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics',
            'Original description.'
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/categories/{$category->id}",
            [
                'name' => 'Electronic Accessories',
            ]
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Category updated successfully.'
            )
            ->assertJsonPath('data.name', 'Electronic Accessories')
            ->assertJsonPath('data.slug', 'electronic-accessories')
            ->assertJsonPath('data.description', 'Original description.');
    }

    public function test_owner_can_update_category_description_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/categories/{$category->id}",
            [
                'name' => 'Electronics',
                'description' => 'Phones, computers and accessories.',
            ]
        )
            ->assertOk()
            ->assertJsonPath(
                'data.description',
                'Phones, computers and accessories.'
            );
    }

    public function test_owner_can_deactivate_and_reactivate_category_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        Sanctum::actingAs($owner);

        $url = "/api/businesses/{$business->id}/categories/{$category->id}/status";

        $this->patchJson($url, [
            'status' => 'inactive',
        ])
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Category status updated successfully.'
            )
            ->assertJsonPath('data.status', 'inactive');

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'business_id' => $business->id,
            'status' => 'inactive',
        ]);

        $this->patchJson($url, [
            'status' => 'active',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');
    }

    public function test_owner_can_archive_category_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        Sanctum::actingAs($owner);

        $this->deleteJson(
            "/api/businesses/{$business->id}/categories/{$category->id}"
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Category archived successfully.'
            );

        $this->assertSoftDeleted('categories', [
            'id' => $category->id,
            'business_id' => $business->id,
        ]);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Electronics',
        ]);
    }

    public function test_categories_from_another_business_are_not_listed(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness(
            'business-one'
        );

        [$businessTwo, $ownerTwo] = $this->createBusiness(
            'business-two'
        );

        app(CategoryService::class)->createCategory(
            $ownerOne,
            $businessOne,
            'Electronics'
        );

        app(CategoryService::class)->createCategory(
            $ownerTwo,
            $businessTwo,
            'Furniture'
        );

        Sanctum::actingAs($ownerOne);

        $this->getJson(
            "/api/businesses/{$businessOne->id}/categories"
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Electronics');
    }

    public function test_category_from_another_business_cannot_be_updated_through_api(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness(
            'business-one'
        );

        [$businessTwo, $ownerTwo] = $this->createBusiness(
            'business-two'
        );

        $foreignCategory = app(CategoryService::class)->createCategory(
            $ownerTwo,
            $businessTwo,
            'Electronics'
        );

        Sanctum::actingAs($ownerOne);

        $this->patchJson(
            "/api/businesses/{$businessOne->id}/categories/{$foreignCategory->id}",
            [
                'name' => 'Foreign Category',
            ]
        )->assertNotFound();

        $this->assertDatabaseHas('categories', [
            'id' => $foreignCategory->id,
            'business_id' => $businessTwo->id,
            'name' => 'Electronics',
        ]);
    }

    public function test_user_without_category_permissions_cannot_manage_categories(): void
    {
        [$business, $owner] = $this->createBusiness();

        $restrictedUser = User::factory()->create();

        $restrictedRole =
            $business->roles()->create([
                'name' => 'Restricted Staff',
                'slug' => 'restricted-staff',
                'description' => 'No category permissions.',
                'is_system' => false,
                'is_default' => false,
            ]);

        $this->attachMember(
            $business,
            $restrictedUser,
            $restrictedRole
        );

        Sanctum::actingAs($restrictedUser);

        $this->getJson(
            "/api/businesses/{$business->id}/categories"
        )->assertForbidden();

        $this->postJson(
            "/api/businesses/{$business->id}/categories",
            ['name' => 'Unauthorized Category']
        )->assertForbidden();
    }

    public function test_non_members_cannot_manage_categories_through_api(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        Sanctum::actingAs($outsider);

        $this->getJson(
            "/api/businesses/{$business->id}/categories"
        )->assertForbidden();

        $this->postJson(
            "/api/businesses/{$business->id}/categories",
            ['name' => 'Unauthorized Category']
        )->assertForbidden();
    }

    public function test_unauthenticated_users_cannot_manage_categories(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $baseUrl = "/api/businesses/{$business->id}/categories";

        $this->getJson($baseUrl)
            ->assertUnauthorized();

        $this->postJson($baseUrl, [
            'name' => 'Unauthorized Category',
        ])->assertUnauthorized();

        $this->patchJson("{$baseUrl}/{$category->id}", [
            'name' => 'Updated Category',
        ])->assertUnauthorized();

        $this->deleteJson("{$baseUrl}/{$category->id}")
            ->assertUnauthorized();
    }

    public function test_invalid_category_inputs_are_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $baseUrl = "/api/businesses/{$business->id}/categories";

        $this->postJson($baseUrl, [
            'name' => '',
        ])
            ->assertUnprocessable()
            ->assertInvalid('name');

        $this->postJson($baseUrl, [
            'name' => 'Electronics',
        ])->assertCreated();

        $this->postJson($baseUrl, [
            'name' => 'Electronics',
        ])
            ->assertUnprocessable()
            ->assertInvalid('name');

        $this->getJson("{$baseUrl}?status=deleted")
            ->assertUnprocessable()
            ->assertInvalid('status');

        $this->patchJson("{$baseUrl}/1/status", [
            'status' => 'deleted',
        ])
            ->assertUnprocessable()
            ->assertInvalid('status');
    }

    public function test_archived_category_cannot_be_updated_or_archived_again(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        Sanctum::actingAs($owner);

        $baseUrl = "/api/businesses/{$business->id}/categories/{$category->id}";

        $this->deleteJson($baseUrl)->assertOk();

        $this->patchJson($baseUrl, [
            'name' => 'Updated Electronics',
        ])->assertNotFound();

        $this->deleteJson($baseUrl)->assertNotFound();
    }

    /**
     * Create a business with its default roles and an active Owner.
     *
     * @return array{0: Business, 1: User, 2: array<string, Role>}
     */
    private function createBusiness(
        string $slug = 'test-business'
    ): array {
        $owner = User::factory()->create();

        $business = $owner->createdBusinesses()->create([
            'name' => 'Store ' . $slug,
            'slug' => $slug,
            'industry' => 'retail',
            'currency' => 'NGN',
            'timezone' => 'Africa/Lagos',
            'status' => 'active',
            'settings' => [],
        ]);

        $roles = app(DefaultRoleProvisioner::class)
            ->provisionFor($business);

        $this->attachMember(
            $business,
            $owner,
            $roles['owner']
        );

        return [$business, $owner, $roles];
    }

    private function attachMember(
        Business $business,
        User $user,
        Role $role
    ): void {
        $business->users()->attach($user->id, [
            'role_id' => $role->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
    }
}