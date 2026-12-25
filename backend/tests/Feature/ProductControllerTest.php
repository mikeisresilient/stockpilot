<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\Business\CategoryService;
use App\Services\Business\DefaultRoleProvisioner;
use App\Services\Business\ProductService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_list_products_with_search_and_pagination(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $service = app(ProductService::class);

        $service->createProduct($owner, $business, [
            'name' => 'Wireless Mouse',
            'sku' => 'MOUSE-001',
            'category_id' => $category->id,
        ]);

        $service->createProduct($owner, $business, [
            'name' => 'Wireless Keyboard',
            'sku' => 'KEYBOARD-001',
            'category_id' => $category->id,
        ]);

        $service->createProduct($owner, $business, [
            'name' => 'Office Chair',
            'sku' => 'CHAIR-001',
        ]);

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/products?search=mouse&per_page=1"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('data.0.name', 'Wireless Mouse');
    }

    public function test_owner_can_filter_products_by_category_and_status(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $product = app(ProductService::class)->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'category_id' => $category->id,
            ]
        );

        app(ProductService::class)->changeStatus(
            $owner,
            $business,
            $product->id,
            'inactive'
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/products?category_id={$category->id}&status=inactive"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Wireless Mouse')
            ->assertJsonPath('data.0.status', 'inactive');
    }

    public function test_owner_can_create_product_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/products",
            [
                'name' => 'Wireless Mouse',
                'category_id' => $category->id,
                'cost_price' => '1250.50',
                'selling_price' => '1999.99',
            ]
        )
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Product created successfully.'
            )
            ->assertJsonPath('data.name', 'Wireless Mouse')
            ->assertJsonPath('data.sku', "PRD-{$business->id}-WIRELESS-MOUSE")
            ->assertJsonPath('data.cost_price', '1250.50')
            ->assertJsonPath('data.selling_price', '1999.99')
            ->assertJsonPath('data.category.name', 'Electronics');
    }

    public function test_owner_can_create_product_with_manual_sku_and_barcode(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/products",
            [
                'name' => 'USB Cable',
                'sku' => 'cable_001',
                'barcode' => '0001234567890',
            ]
        )
            ->assertCreated()
            ->assertJsonPath('data.sku', 'CABLE_001')
            ->assertJsonPath('data.barcode', '0001234567890');
    }

    public function test_owner_can_update_product_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $product = app(ProductService::class)->createProduct(
            $owner,
            $business,
            ['name' => 'Wireless Mouse']
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/products/{$product->id}",
            [
                'name' => 'Gaming Mouse',
                'sku' => 'GAMING-MOUSE-001',
                'cost_price' => '1500.75',
                'selling_price' => '2500.50',
            ]
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Product updated successfully.'
            )
            ->assertJsonPath('data.name', 'Gaming Mouse')
            ->assertJsonPath('data.sku', 'GAMING-MOUSE-001')
            ->assertJsonPath('data.cost_price', '1500.75')
            ->assertJsonPath('data.selling_price', '2500.50');
    }

    public function test_owner_can_update_product_category_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $product = app(ProductService::class)->createProduct(
            $owner,
            $business,
            ['name' => 'Wireless Mouse']
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/products/{$product->id}",
            ['category_id' => $category->id]
        )
            ->assertOk()
            ->assertJsonPath('data.category_id', $category->id)
            ->assertJsonPath('data.category.name', 'Electronics');
    }

    public function test_owner_can_remove_product_category_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $product = app(ProductService::class)->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'category_id' => $category->id,
            ]
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/products/{$product->id}",
            ['category_id' => null]
        )
            ->assertOk()
            ->assertJsonPath('data.category_id', null)
            ->assertJsonPath('data.category', null);
    }

    public function test_owner_can_change_product_status_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $product = app(ProductService::class)->createProduct(
            $owner,
            $business,
            ['name' => 'Wireless Mouse']
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/products/{$product->id}/status",
            ['status' => 'inactive']
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Product status updated successfully.'
            )
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_owner_can_archive_product_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $product = app(ProductService::class)->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'sku' => 'MOUSE-001',
            ]
        );

        Sanctum::actingAs($owner);

        $this->deleteJson(
            "/api/businesses/{$business->id}/products/{$product->id}"
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Product archived successfully.'
            );

        $this->assertSoftDeleted('products', [
            'id' => $product->id,
            'business_id' => $business->id,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'sku' => 'MOUSE-001',
        ]);
    }

    public function test_products_from_another_business_are_not_listed(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');

        [$businessTwo, $ownerTwo] = $this->createBusiness('business-two');

        app(ProductService::class)->createProduct(
            $ownerOne,
            $businessOne,
            ['name' => 'Business One Product']
        );

        app(ProductService::class)->createProduct(
            $ownerTwo,
            $businessTwo,
            ['name' => 'Business Two Product']
        );

        Sanctum::actingAs($ownerOne);

        $this->getJson(
            "/api/businesses/{$businessOne->id}/products"
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Business One Product');
    }

    public function test_product_from_another_business_cannot_be_updated_through_api(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');

        [$businessTwo, $ownerTwo] = $this->createBusiness('business-two');

        $product = app(ProductService::class)->createProduct(
            $ownerTwo,
            $businessTwo,
            ['name' => 'Business Two Product']
        );

        Sanctum::actingAs($ownerOne);

        $this->patchJson(
            "/api/businesses/{$businessOne->id}/products/{$product->id}",
            ['name' => 'Unauthorized Update']
        )->assertNotFound();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'business_id' => $businessTwo->id,
            'name' => 'Business Two Product',
        ]);
    }

    public function test_category_from_another_business_cannot_be_assigned_through_api(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');

        [$businessTwo, $ownerTwo] = $this->createBusiness('business-two');

        $category = app(CategoryService::class)->createCategory(
            $ownerTwo,
            $businessTwo,
            'Electronics'
        );

        Sanctum::actingAs($ownerOne);

        $this->postJson(
            "/api/businesses/{$businessOne->id}/products",
            [
                'name' => 'Wireless Mouse',
                'category_id' => $category->id,
            ]
        )
            ->assertUnprocessable()
            ->assertInvalid('category_id');
    }

    public function test_user_without_product_permissions_cannot_manage_products(): void
    {
        [$business] = $this->createBusiness();

        $restrictedUser = User::factory()->create();

        $restrictedRole = $business->roles()->create([
            'name' => 'Restricted Staff',
            'slug' => 'restricted-staff',
            'description' => 'No product permissions.',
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
            "/api/businesses/{$business->id}/products"
        )->assertForbidden();

        $this->postJson(
            "/api/businesses/{$business->id}/products",
            ['name' => 'Unauthorized Product']
        )->assertForbidden();
    }

    public function test_non_members_cannot_manage_products_through_api(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        Sanctum::actingAs($outsider);

        $this->getJson(
            "/api/businesses/{$business->id}/products"
        )->assertForbidden();

        $this->postJson(
            "/api/businesses/{$business->id}/products",
            ['name' => 'Unauthorized Product']
        )->assertForbidden();
    }

    public function test_unauthenticated_users_cannot_manage_products(): void
    {
        [$business, $owner] = $this->createBusiness();

        $product = app(ProductService::class)->createProduct(
            $owner,
            $business,
            ['name' => 'Wireless Mouse']
        );

        $baseUrl = "/api/businesses/{$business->id}/products";

        $this->getJson($baseUrl)->assertUnauthorized();

        $this->postJson($baseUrl, [
            'name' => 'Unauthorized Product',
        ])->assertUnauthorized();

        $this->patchJson("{$baseUrl}/{$product->id}", [
            'name' => 'Unauthorized Update',
        ])->assertUnauthorized();

        $this->patchJson("{$baseUrl}/{$product->id}/status", [
            'status' => 'inactive',
        ])->assertUnauthorized();

        $this->deleteJson("{$baseUrl}/{$product->id}")
            ->assertUnauthorized();
    }

    public function test_invalid_product_inputs_are_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $url = "/api/businesses/{$business->id}/products";

        $this->postJson($url, [
            'name' => '',
        ])
            ->assertUnprocessable()
            ->assertInvalid('name');

        $this->postJson($url, [
            'name' => 'Invalid Price Product',
            'cost_price' => '-100.00',
        ])
            ->assertUnprocessable()
            ->assertInvalid('cost_price');

        $this->postJson($url, [
            'name' => 'Invalid Precision Product',
            'selling_price' => '1999.999',
        ])
            ->assertUnprocessable()
            ->assertInvalid('selling_price');

        $this->postJson($url, [
            'name' => 'Invalid SKU Product',
            'sku' => 'INVALID SKU!',
        ])
            ->assertUnprocessable()
            ->assertInvalid('sku');

        $this->patchJson(
            "{$url}/1/status",
            ['status' => 'deleted']
        )
            ->assertUnprocessable()
            ->assertInvalid('status');
    }

    public function test_duplicate_sku_and_barcode_are_rejected_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $url = "/api/businesses/{$business->id}/products";

        $this->postJson($url, [
            'name' => 'Wireless Mouse',
            'sku' => 'MOUSE-001',
            'barcode' => '0001234567890',
        ])->assertCreated();

        $this->postJson($url, [
            'name' => 'Gaming Mouse',
            'sku' => 'mouse-001',
        ])
            ->assertUnprocessable()
            ->assertInvalid('sku');

        $this->postJson($url, [
            'name' => 'Another Mouse',
            'barcode' => '0001234567890',
        ])
            ->assertUnprocessable()
            ->assertInvalid('barcode');
    }

    public function test_numeric_price_values_are_rejected_in_favour_of_decimal_strings(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/products",
            [
                'name' => 'Wireless Mouse',
                'cost_price' => 1250.50,
                'selling_price' => 1999.99,
            ]
        )
            ->assertUnprocessable()
            ->assertInvalid([
                'cost_price',
                'selling_price',
            ]);
    }

    public function test_product_cannot_be_assigned_to_an_inactive_category(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        app(CategoryService::class)->changeStatus(
            $owner,
            $business,
            $category->id,
            'inactive'
        );

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/products",
            [
                'name' => 'Wireless Mouse',
                'category_id' => $category->id,
            ]
        )
            ->assertUnprocessable()
            ->assertInvalid('category_id');
    }

    /**
     * Create a business with default roles and an active Owner.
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