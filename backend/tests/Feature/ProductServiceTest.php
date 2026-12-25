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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProductServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_create_product_with_generated_sku_and_decimal_prices(): void
    {
        [$business, $owner] = $this->createBusiness();

        $product = app(ProductService::class)->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'cost_price' => '1250.5',
                'selling_price' => '1999.99',
            ]
        );

        $this->assertSame('Wireless Mouse', $product->name);
        $this->assertSame(
            'PRD-' . $business->id . '-WIRELESS-MOUSE',
            $product->sku
        );
        $this->assertSame('1250.50', $product->cost_price);
        $this->assertSame('1999.99', $product->selling_price);
        $this->assertSame('piece', $product->unit);
        $this->assertSame('active', $product->status);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'sku' => $product->sku,
        ]);
    }

    public function test_manual_sku_is_normalized_and_barcode_preserves_leading_zeroes(): void
    {
        [$business, $owner] = $this->createBusiness();

        $product = app(ProductService::class)->createProduct(
            $owner,
            $business,
            [
                'name' => 'USB Cable',
                'sku' => ' cable_001 ',
                'barcode' => '0001234567890',
            ]
        );

        $this->assertSame('CABLE_001', $product->sku);
        $this->assertSame('0001234567890', $product->barcode);
    }

    public function test_generated_sku_collision_receives_unique_suffix(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(ProductService::class);

        $first = $service->createProduct(
            $owner,
            $business,
            ['name' => 'Wireless Mouse']
        );

        $second = $service->createProduct(
            $owner,
            $business,
            ['name' => 'Wireless Mouse']
        );

        $this->assertSame(
            'PRD-' . $business->id . '-WIRELESS-MOUSE',
            $first->sku
        );

        $this->assertSame(
            'PRD-' . $business->id . '-WIRELESS-MOUSE-2',
            $second->sku
        );
    }

    public function test_duplicate_sku_is_rejected_within_a_business(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(ProductService::class);

        $service->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'sku' => 'MOUSE-001',
            ]
        );

        $this->expectException(ValidationException::class);

        $service->createProduct(
            $owner,
            $business,
            [
                'name' => 'Gaming Mouse',
                'sku' => 'mouse-001',
            ]
        );
    }

    public function test_duplicate_barcode_is_rejected_within_a_business(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(ProductService::class);

        $service->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'barcode' => '0001234567890',
            ]
        );

        $this->expectException(ValidationException::class);

        $service->createProduct(
            $owner,
            $business,
            [
                'name' => 'Gaming Mouse',
                'barcode' => '0001234567890',
            ]
        );
    }

    public function test_different_businesses_can_use_the_same_sku_and_barcode(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');
        [$businessTwo, $ownerTwo] = $this->createBusiness('business-two');

        $service = app(ProductService::class);

        $first = $service->createProduct(
            $ownerOne,
            $businessOne,
            [
                'name' => 'Wireless Mouse',
                'sku' => 'MOUSE-001',
                'barcode' => '0001234567890',
            ]
        );

        $second = $service->createProduct(
            $ownerTwo,
            $businessTwo,
            [
                'name' => 'Wireless Mouse',
                'sku' => 'MOUSE-001',
                'barcode' => '0001234567890',
            ]
        );

        $this->assertSame('MOUSE-001', $first->sku);
        $this->assertSame('MOUSE-001', $second->sku);

        $this->assertNotSame(
            $first->business_id,
            $second->business_id
        );
    }

    public function test_product_can_be_assigned_to_its_business_category(): void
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

        $this->assertSame($category->id, $product->category_id);
        $this->assertSame('Electronics', $product->category->name);
    }

    public function test_category_from_another_business_cannot_be_assigned(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');
        [$businessTwo, $ownerTwo] = $this->createBusiness('business-two');

        $category = app(CategoryService::class)->createCategory(
            $ownerTwo,
            $businessTwo,
            'Electronics'
        );

        $this->expectException(ValidationException::class);

        app(ProductService::class)->createProduct(
            $ownerOne,
            $businessOne,
            [
                'name' => 'Wireless Mouse',
                'category_id' => $category->id,
            ]
        );
    }

    public function test_inactive_category_cannot_be_assigned_to_a_product(): void
    {
        [$business, $owner] = $this->createBusiness();

        $categoryService = app(CategoryService::class);

        $category = $categoryService->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $categoryService->changeStatus(
            $owner,
            $business,
            $category->id,
            'inactive'
        );

        $this->expectException(ValidationException::class);

        app(ProductService::class)->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'category_id' => $category->id,
            ]
        );
    }

    public function test_owner_can_list_products_with_filters_and_search(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $service = app(ProductService::class);

        $service->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'category_id' => $category->id,
                'sku' => 'MOUSE-001',
            ]
        );

        $service->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Keyboard',
                'category_id' => $category->id,
                'sku' => 'KEYBOARD-001',
            ]
        );

        $results = $service->listProducts(
            $owner,
            $business,
            10,
            'active',
            $category->id,
            'mouse'
        );

        $this->assertSame(1, $results->total());
        $this->assertSame('Wireless Mouse', $results->items()[0]->name);
    }

    public function test_owner_can_update_product_details_and_prices(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(ProductService::class);

        $product = $service->createProduct(
            $owner,
            $business,
            ['name' => 'Wireless Mouse']
        );

        $updated = $service->updateProduct(
            $owner,
            $business,
            $product->id,
            [
                'name' => 'Gaming Mouse',
                'sku' => 'GAMING-MOUSE-001',
                'cost_price' => '1500.75',
                'selling_price' => '2500.50',
                'unit' => 'piece',
            ]
        );

        $this->assertSame('Gaming Mouse', $updated->name);
        $this->assertSame('GAMING-MOUSE-001', $updated->sku);
        $this->assertSame('1500.75', $updated->cost_price);
        $this->assertSame('2500.50', $updated->selling_price);
    }

    public function test_owner_can_remove_category_from_a_product(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $service = app(ProductService::class);

        $product = $service->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'category_id' => $category->id,
            ]
        );

        $updated = $service->updateProduct(
            $owner,
            $business,
            $product->id,
            ['category_id' => null]
        );

        $this->assertNull($updated->category_id);
    }

    public function test_duplicate_sku_is_rejected_when_updating_a_product(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(ProductService::class);

        $first = $service->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'sku' => 'MOUSE-001',
            ]
        );

        $second = $service->createProduct(
            $owner,
            $business,
            [
                'name' => 'Gaming Mouse',
                'sku' => 'MOUSE-002',
            ]
        );

        $this->expectException(ValidationException::class);

        $service->updateProduct(
            $owner,
            $business,
            $second->id,
            ['sku' => $first->sku]
        );
    }

    public function test_invalid_prices_are_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        $this->expectException(ValidationException::class);

        app(ProductService::class)->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'cost_price' => '-100.00',
            ]
        );
    }

    public function test_prices_with_more_than_two_decimal_places_are_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        $this->expectException(ValidationException::class);

        app(ProductService::class)->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'selling_price' => '1999.999',
            ]
        );
    }

    public function test_owner_can_change_product_status(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(ProductService::class);

        $product = $service->createProduct(
            $owner,
            $business,
            ['name' => 'Wireless Mouse']
        );

        $updated = $service->changeStatus(
            $owner,
            $business,
            $product->id,
            Product::STATUS_INACTIVE
        );

        $this->assertSame('inactive', $updated->status);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'status' => 'inactive',
        ]);
    }

    public function test_owner_can_archive_product_without_permanently_deleting_it(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(ProductService::class);

        $product = $service->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'sku' => 'MOUSE-001',
            ]
        );

        $service->archiveProduct(
            $owner,
            $business,
            $product->id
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

    public function test_archived_product_sku_remains_reserved(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(ProductService::class);

        $product = $service->createProduct(
            $owner,
            $business,
            [
                'name' => 'Wireless Mouse',
                'sku' => 'MOUSE-001',
            ]
        );

        $service->archiveProduct(
            $owner,
            $business,
            $product->id
        );

        $this->expectException(ValidationException::class);

        $service->createProduct(
            $owner,
            $business,
            [
                'name' => 'Replacement Mouse',
                'sku' => 'MOUSE-001',
            ]
        );
    }

    public function test_product_from_another_business_cannot_be_updated(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');
        [$businessTwo, $ownerTwo] = $this->createBusiness('business-two');

        $product = app(ProductService::class)->createProduct(
            $ownerTwo,
            $businessTwo,
            ['name' => 'Wireless Mouse']
        );

        $this->expectException(ModelNotFoundException::class);

        app(ProductService::class)->updateProduct(
            $ownerOne,
            $businessOne,
            $product->id,
            ['name' => 'Foreign Product']
        );
    }

    public function test_non_members_cannot_create_products(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        app(ProductService::class)->createProduct(
            $outsider,
            $business,
            ['name' => 'Unauthorized Product']
        );
    }

    public function test_suspended_members_cannot_create_products(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $staff = User::factory()->create();

        $this->attachMember(
            $business,
            $staff,
            $roles['owner'],
            'suspended'
        );

        $this->expectException(AuthorizationException::class);

        app(ProductService::class)->createProduct(
            $staff,
            $business,
            ['name' => 'Unauthorized Product']
        );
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
        Role $role,
        string $status = 'active'
    ): void {
        $business->users()->attach($user->id, [
            'role_id' => $role->id,
            'status' => $status,
            'joined_at' => now(),
        ]);
    }
}