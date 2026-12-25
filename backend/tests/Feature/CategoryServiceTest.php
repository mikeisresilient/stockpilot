<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Category;
use App\Models\Role;
use App\Models\User;
use App\Services\Business\CategoryService;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CategoryServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_list_business_categories(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CategoryService::class);

        $service->createCategory($owner, $business, 'Electronics');
        $service->createCategory($owner, $business, 'Groceries');
        $service->createCategory($owner, $business, 'Furniture');

        $categories = $service->listCategories(
            $owner,
            $business
        );

        $this->assertCount(3, $categories->items());
        $this->assertSame(3, $categories->total());
    }

    public function test_category_listing_supports_pagination_and_status_filtering(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CategoryService::class);

        $service->createCategory($owner, $business, 'Electronics');
        $service->createCategory($owner, $business, 'Groceries');

        $furniture = $service->createCategory(
            $owner,
            $business,
            'Furniture'
        );

        $service->changeStatus(
            $owner,
            $business,
            $furniture->id,
            Category::STATUS_INACTIVE
        );

        $active = $service->listCategories(
            $owner,
            $business,
            1,
            Category::STATUS_ACTIVE
        );

        $this->assertSame(2, $active->total());
        $this->assertCount(1, $active->items());
        $this->assertSame(1, $active->perPage());

        $inactive = $service->listCategories(
            $owner,
            $business,
            20,
            Category::STATUS_INACTIVE
        );

        $this->assertSame(1, $inactive->total());
        $this->assertSame('Furniture', $inactive->items()[0]->name);
    }

    public function test_owner_can_create_a_category(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics',
            'Electronic devices and accessories.'
        );

        $this->assertSame('Electronics', $category->name);
        $this->assertSame('electronics', $category->slug);
        $this->assertSame(
            'Electronic devices and accessories.',
            $category->description
        );
        $this->assertSame($business->id, $category->business_id);
        $this->assertSame($owner->id, $category->created_by);
        $this->assertSame(Category::STATUS_ACTIVE, $category->status);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'name' => 'Electronics',
            'slug' => 'electronics',
            'status' => 'active',
        ]);
    }

    public function test_slug_collisions_receive_unique_business_scoped_slugs(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CategoryService::class);

        $first = $service->createCategory(
            $owner,
            $business,
            'Home & Garden'
        );

        $second = $service->createCategory(
            $owner,
            $business,
            'Home Garden'
        );

        $this->assertSame('home-garden', $first->slug);
        $this->assertSame('home-garden-2', $second->slug);
    }

    public function test_category_names_must_be_unique_within_a_business(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CategoryService::class);

        $service->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $this->expectException(ValidationException::class);

        $service->createCategory(
            $owner,
            $business,
            'Electronics'
        );
    }

    public function test_different_businesses_can_use_the_same_category_name(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness(
            'business-one'
        );

        [$businessTwo, $ownerTwo] = $this->createBusiness(
            'business-two'
        );

        $service = app(CategoryService::class);

        $first = $service->createCategory(
            $ownerOne,
            $businessOne,
            'Electronics'
        );

        $second = $service->createCategory(
            $ownerTwo,
            $businessTwo,
            'Electronics'
        );

        $this->assertSame('electronics', $first->slug);
        $this->assertSame('electronics', $second->slug);

        $this->assertNotSame(
            $first->business_id,
            $second->business_id
        );
    }

    public function test_owner_can_update_a_category(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CategoryService::class);

        $category = $service->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $updated = $service->updateCategory(
            $owner,
            $business,
            $category->id,
            'Electronic Accessories',
            'Chargers, cables and related products.'
        );

        $this->assertSame(
            'Electronic Accessories',
            $updated->name
        );

        $this->assertSame(
            'electronic-accessories',
            $updated->slug
        );

        $this->assertSame(
            'Chargers, cables and related products.',
            $updated->description
        );
    }

    public function test_category_update_rejects_duplicate_names(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CategoryService::class);

        $service->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $second = $service->createCategory(
            $owner,
            $business,
            'Furniture'
        );

        $this->expectException(ValidationException::class);

        $service->updateCategory(
            $owner,
            $business,
            $second->id,
            'Electronics'
        );
    }

    public function test_owner_can_deactivate_and_reactivate_a_category(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CategoryService::class);

        $category = $service->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $inactive = $service->changeStatus(
            $owner,
            $business,
            $category->id,
            Category::STATUS_INACTIVE
        );

        $this->assertSame(
            Category::STATUS_INACTIVE,
            $inactive->status
        );

        $active = $service->changeStatus(
            $owner,
            $business,
            $category->id,
            Category::STATUS_ACTIVE
        );

        $this->assertSame(
            Category::STATUS_ACTIVE,
            $active->status
        );
    }

    public function test_invalid_category_status_is_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        $category = app(CategoryService::class)->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $this->expectException(ValidationException::class);

        app(CategoryService::class)->changeStatus(
            $owner,
            $business,
            $category->id,
            'deleted'
        );
    }

    public function test_owner_can_archive_a_category_without_permanently_deleting_it(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CategoryService::class);

        $category = $service->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $service->archiveCategory(
            $owner,
            $business,
            $category->id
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

    public function test_archived_category_name_remains_reserved(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CategoryService::class);

        $category = $service->createCategory(
            $owner,
            $business,
            'Electronics'
        );

        $service->archiveCategory(
            $owner,
            $business,
            $category->id
        );

        $this->expectException(ValidationException::class);

        $service->createCategory(
            $owner,
            $business,
            'Electronics'
        );
    }

    public function test_category_from_another_business_cannot_be_updated(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness(
            'business-one'
        );

        [$businessTwo, $ownerTwo] = $this->createBusiness(
            'business-two'
        );

        $category = app(CategoryService::class)->createCategory(
            $ownerTwo,
            $businessTwo,
            'Electronics'
        );

        $this->expectException(ModelNotFoundException::class);

        app(CategoryService::class)->updateCategory(
            $ownerOne,
            $businessOne,
            $category->id,
            'Foreign Category'
        );
    }

    public function test_non_members_cannot_manage_categories(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        app(CategoryService::class)->createCategory(
            $outsider,
            $business,
            'Unauthorized Category'
        );
    }

    public function test_suspended_members_cannot_manage_categories(): void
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

        app(CategoryService::class)->createCategory(
            $staff,
            $business,
            'Unauthorized Category'
        );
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