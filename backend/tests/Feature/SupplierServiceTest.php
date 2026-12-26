<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use App\Services\Business\SupplierService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SupplierServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_create_a_supplier(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            [
                'name' => '  Acme Industrial Supplies  ',
                'contact_person' => 'Jane Doe',
                'phone' => '08012345678',
                'email' => 'sales@acme.example',
                'address' => 'Lagos, Nigeria',
                'tax_id' => 'RC-123456',
                'notes' => 'Primary stock supplier.',
            ]
        );

        $this->assertSame('Acme Industrial Supplies', $supplier->name);
        $this->assertSame('Jane Doe', $supplier->contact_person);
        $this->assertSame('08012345678', $supplier->phone);
        $this->assertSame('sales@acme.example', $supplier->email);
        $this->assertSame('Lagos, Nigeria', $supplier->address);
        $this->assertSame('RC-123456', $supplier->tax_id);
        $this->assertSame('Primary stock supplier.', $supplier->notes);
        $this->assertSame($business->id, $supplier->business_id);
        $this->assertSame($owner->id, $supplier->created_by);
        $this->assertSame(Supplier::STATUS_ACTIVE, $supplier->status);

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'name' => 'Acme Industrial Supplies',
            'tax_id' => 'RC-123456',
            'status' => 'active',
        ]);
    }

    public function test_optional_supplier_fields_are_normalized(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            [
                'name' => 'Local Supplier',
                'contact_person' => '  ',
                'phone' => '  ',
                'email' => null,
                'address' => '',
                'tax_id' => '  ',
                'notes' => null,
            ]
        );

        $this->assertNull($supplier->contact_person);
        $this->assertNull($supplier->phone);
        $this->assertNull($supplier->email);
        $this->assertNull($supplier->address);
        $this->assertNull($supplier->tax_id);
        $this->assertNull($supplier->notes);
    }

    public function test_supplier_contact_details_and_tax_ids_do_not_have_to_be_unique(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(SupplierService::class);

        $first = $service->createSupplier($owner, $business, [
            'name' => 'First Supplier',
            'phone' => '08012345678',
            'email' => 'shared@example.com',
            'tax_id' => 'RC-123456',
        ]);

        $second = $service->createSupplier($owner, $business, [
            'name' => 'Second Supplier',
            'phone' => '08012345678',
            'email' => 'shared@example.com',
            'tax_id' => 'RC-123456',
        ]);

        $this->assertNotSame($first->id, $second->id);
        $this->assertDatabaseCount('suppliers', 2);
    }

    public function test_owner_can_list_suppliers_with_pagination_and_status_filtering(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(SupplierService::class);

        $service->createSupplier($owner, $business, [
            'name' => 'Alpha Supplier',
        ]);

        $service->createSupplier($owner, $business, [
            'name' => 'Beta Supplier',
        ]);

        $inactive = $service->createSupplier($owner, $business, [
            'name' => 'Gamma Supplier',
        ]);

        $service->changeStatus(
            $owner,
            $business,
            $inactive->id,
            Supplier::STATUS_INACTIVE
        );

        $active = $service->listSuppliers(
            $owner,
            $business,
            1,
            Supplier::STATUS_ACTIVE
        );

        $this->assertSame(2, $active->total());
        $this->assertCount(1, $active->items());
        $this->assertSame(1, $active->perPage());

        $inactiveResults = $service->listSuppliers(
            $owner,
            $business,
            20,
            Supplier::STATUS_INACTIVE
        );

        $this->assertSame(1, $inactiveResults->total());
        $this->assertSame(
            'Gamma Supplier',
            $inactiveResults->items()[0]->name
        );
    }

    public function test_supplier_listing_can_search_all_fields_case_insensitively(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(SupplierService::class);

        $service->createSupplier($owner, $business, [
            'name' => 'Acme Industrial Supplies',
            'contact_person' => 'Jane Supplier',
            'phone' => '08011112222',
            'email' => 'sales@acme.example',
            'tax_id' => 'RC-123456',
        ]);

        $service->createSupplier($owner, $business, [
            'name' => 'Global Wholesale',
            'contact_person' => 'Grace Contact',
            'phone' => '08033334444',
            'email' => 'grace@global.example',
            'tax_id' => 'BN-987654',
        ]);

        $searches = [
            'acme' => 'Acme Industrial Supplies',
            'jANE' => 'Acme Industrial Supplies',
            '08011112222' => 'Acme Industrial Supplies',
            'SALES@ACME.EXAMPLE' => 'Acme Industrial Supplies',
            'rc-123' => 'Acme Industrial Supplies',
        ];

        foreach ($searches as $term => $expectedName) {
            $results = $service->listSuppliers(
                $owner,
                $business,
                20,
                null,
                $term
            );

            $this->assertSame(1, $results->total());
            $this->assertSame(
                $expectedName,
                $results->items()[0]->name,
                "Supplier search failed for {$term}."
            );
        }
    }

    public function test_supplier_listing_is_scoped_to_the_business(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');
        [$businessTwo, $ownerTwo] = $this->createBusiness('business-two');

        $service = app(SupplierService::class);

        $service->createSupplier($ownerOne, $businessOne, [
            'name' => 'First Business Supplier',
        ]);

        $service->createSupplier($ownerTwo, $businessTwo, [
            'name' => 'Second Business Supplier',
        ]);

        $suppliers = $service->listSuppliers($ownerOne, $businessOne);

        $this->assertSame(1, $suppliers->total());
        $this->assertSame(
            'First Business Supplier',
            $suppliers->items()[0]->name
        );
    }

    public function test_owner_can_retrieve_a_supplier(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            ['name' => 'Acme Supplies']
        );

        $retrieved = app(SupplierService::class)->getSupplier(
            $owner,
            $business,
            $supplier->id
        );

        $this->assertSame($supplier->id, $retrieved->id);
        $this->assertTrue($retrieved->relationLoaded('creator'));
    }

    public function test_owner_can_update_supplier_details_without_changing_omitted_fields(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(SupplierService::class);

        $supplier = $service->createSupplier($owner, $business, [
            'name' => 'Acme Supplies',
            'contact_person' => 'Jane Doe',
            'phone' => '08012345678',
            'email' => 'sales@acme.example',
            'tax_id' => 'RC-123456',
            'address' => 'Lagos',
            'notes' => 'Original notes',
        ]);

        $updated = $service->updateSupplier(
            $owner,
            $business,
            $supplier->id,
            ['phone' => '08099998888']
        );

        $this->assertSame('Acme Supplies', $updated->name);
        $this->assertSame('Jane Doe', $updated->contact_person);
        $this->assertSame('08099998888', $updated->phone);
        $this->assertSame('sales@acme.example', $updated->email);
        $this->assertSame('RC-123456', $updated->tax_id);
        $this->assertSame('Lagos', $updated->address);
        $this->assertSame('Original notes', $updated->notes);
    }

    public function test_owner_can_clear_optional_supplier_fields(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(SupplierService::class);

        $supplier = $service->createSupplier($owner, $business, [
            'name' => 'Acme Supplies',
            'contact_person' => 'Jane Doe',
            'phone' => '08012345678',
            'email' => 'sales@acme.example',
            'tax_id' => 'RC-123456',
        ]);

        $updated = $service->updateSupplier(
            $owner,
            $business,
            $supplier->id,
            [
                'contact_person' => null,
                'phone' => null,
                'email' => null,
                'tax_id' => null,
            ]
        );

        $this->assertNull($updated->contact_person);
        $this->assertNull($updated->phone);
        $this->assertNull($updated->email);
        $this->assertNull($updated->tax_id);
    }

    public function test_owner_can_deactivate_and_reactivate_a_supplier(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(SupplierService::class);

        $supplier = $service->createSupplier(
            $owner,
            $business,
            ['name' => 'Acme Supplies']
        );

        $inactive = $service->changeStatus(
            $owner,
            $business,
            $supplier->id,
            Supplier::STATUS_INACTIVE
        );

        $this->assertSame(Supplier::STATUS_INACTIVE, $inactive->status);

        $active = $service->changeStatus(
            $owner,
            $business,
            $supplier->id,
            Supplier::STATUS_ACTIVE
        );

        $this->assertSame(Supplier::STATUS_ACTIVE, $active->status);
    }

    public function test_owner_can_archive_a_supplier_without_permanently_deleting_it(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(SupplierService::class);

        $supplier = $service->createSupplier(
            $owner,
            $business,
            ['name' => 'Acme Supplies']
        );

        $service->archiveSupplier($owner, $business, $supplier->id);

        $this->assertSoftDeleted('suppliers', [
            'id' => $supplier->id,
        ]);

        $this->expectException(ModelNotFoundException::class);

        $service->getSupplier($owner, $business, $supplier->id);
    }

    public function test_supplier_from_another_business_cannot_be_retrieved_or_updated(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');
        [$businessTwo, $ownerTwo] = $this->createBusiness('business-two');

        $supplier = app(SupplierService::class)->createSupplier(
            $ownerTwo,
            $businessTwo,
            ['name' => 'Foreign Supplier']
        );

        $this->expectException(ModelNotFoundException::class);

        app(SupplierService::class)->updateSupplier(
            $ownerOne,
            $businessOne,
            $supplier->id,
            ['name' => 'Attempted Update']
        );
    }

    public function test_non_member_cannot_manage_suppliers(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        app(SupplierService::class)->listSuppliers(
            $outsider,
            $business
        );
    }

    public function test_suspended_member_cannot_manage_suppliers(): void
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

        app(SupplierService::class)->createSupplier(
            $staff,
            $business,
            ['name' => 'Unauthorized Supplier']
        );
    }

    public function test_cashier_cannot_access_supplier_management(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        $this->expectException(AuthorizationException::class);

        app(SupplierService::class)->listSuppliers(
            $cashier,
            $business
        );
    }

    public function test_inventory_manager_can_manage_suppliers_but_cannot_archive_them(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $inventoryManager = User::factory()->create();

        $this->attachMember(
            $business,
            $inventoryManager,
            $roles['inventory-manager']
        );

        $service = app(SupplierService::class);

        $supplier = $service->createSupplier(
            $inventoryManager,
            $business,
            ['name' => 'Inventory Manager Supplier']
        );

        $this->assertSame(1, $service->listSuppliers(
            $inventoryManager,
            $business
        )->total());

        $updated = $service->updateSupplier(
            $inventoryManager,
            $business,
            $supplier->id,
            ['name' => 'Updated Inventory Supplier']
        );

        $this->assertSame('Updated Inventory Supplier', $updated->name);

        try {
            $service->archiveSupplier(
                $inventoryManager,
                $business,
                $supplier->id
            );

            $this->fail('Inventory Manager unexpectedly archived a supplier.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('suppliers', [
                'id' => $supplier->id,
                'deleted_at' => null,
            ]);
        }
    }

    public function test_manager_can_archive_suppliers(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $manager = User::factory()->create();

        $this->attachMember(
            $business,
            $manager,
            $roles['manager']
        );

        $service = app(SupplierService::class);

        $supplier = $service->createSupplier(
            $manager,
            $business,
            ['name' => 'Manager Supplier']
        );

        $service->archiveSupplier(
            $manager,
            $business,
            $supplier->id
        );

        $this->assertSoftDeleted('suppliers', [
            'id' => $supplier->id,
        ]);
    }

    public function test_invalid_supplier_attributes_are_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        $this->expectException(ValidationException::class);

        app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            [
                'name' => 'Invalid Supplier',
                'email' => 'not-an-email',
            ]
        );
    }

    public function test_empty_supplier_update_is_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            ['name' => 'Acme Supplies']
        );

        $this->expectException(ValidationException::class);

        app(SupplierService::class)->updateSupplier(
            $owner,
            $business,
            $supplier->id,
            []
        );
    }

    public function test_invalid_supplier_status_is_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            ['name' => 'Acme Supplies']
        );

        $this->expectException(ValidationException::class);

        app(SupplierService::class)->changeStatus(
            $owner,
            $business,
            $supplier->id,
            'deleted'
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