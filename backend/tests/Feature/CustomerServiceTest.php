<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Services\Business\CustomerService;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CustomerServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_create_a_customer(): void
    {
        [$business, $owner] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            [
                'name' => '  Ada Lovelace  ',
                'phone' => '08012345678',
                'email' => 'ada@example.com',
                'address' => 'Lagos, Nigeria',
                'notes' => 'Regular customer.',
            ]
        );

        $this->assertSame('Ada Lovelace', $customer->name);
        $this->assertSame('08012345678', $customer->phone);
        $this->assertSame('ada@example.com', $customer->email);
        $this->assertSame('Lagos, Nigeria', $customer->address);
        $this->assertSame('Regular customer.', $customer->notes);
        $this->assertSame($business->id, $customer->business_id);
        $this->assertSame($owner->id, $customer->created_by);
        $this->assertSame(Customer::STATUS_ACTIVE, $customer->status);

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'status' => 'active',
        ]);
    }

    public function test_optional_customer_fields_are_normalized(): void
    {
        [$business, $owner] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            [
                'name' => 'John Doe',
                'phone' => '  ',
                'email' => null,
                'address' => '',
                'notes' => null,
            ]
        );

        $this->assertNull($customer->phone);
        $this->assertNull($customer->email);
        $this->assertNull($customer->address);
        $this->assertNull($customer->notes);
    }

    public function test_customer_phone_and_email_do_not_have_to_be_unique(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CustomerService::class);

        $first = $service->createCustomer($owner, $business, [
            'name' => 'First Customer',
            'phone' => '08012345678',
            'email' => 'shared@example.com',
        ]);

        $second = $service->createCustomer($owner, $business, [
            'name' => 'Second Customer',
            'phone' => '08012345678',
            'email' => 'shared@example.com',
        ]);

        $this->assertNotSame($first->id, $second->id);
        $this->assertDatabaseCount('customers', 2);
    }

    public function test_owner_can_list_customers_with_pagination_and_status_filtering(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CustomerService::class);

        $service->createCustomer($owner, $business, [
            'name' => 'Alpha Customer',
        ]);

        $service->createCustomer($owner, $business, [
            'name' => 'Beta Customer',
        ]);

        $inactive = $service->createCustomer($owner, $business, [
            'name' => 'Gamma Customer',
        ]);

        $service->changeStatus(
            $owner,
            $business,
            $inactive->id,
            Customer::STATUS_INACTIVE
        );

        $active = $service->listCustomers(
            $owner,
            $business,
            1,
            Customer::STATUS_ACTIVE
        );

        $this->assertSame(2, $active->total());
        $this->assertCount(1, $active->items());
        $this->assertSame(1, $active->perPage());

        $inactiveResults = $service->listCustomers(
            $owner,
            $business,
            20,
            Customer::STATUS_INACTIVE
        );

        $this->assertSame(1, $inactiveResults->total());
        $this->assertSame(
            'Gamma Customer',
            $inactiveResults->items()[0]->name
        );
    }

    public function test_customer_listing_can_search_by_name_phone_and_email(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CustomerService::class);

        $service->createCustomer($owner, $business, [
            'name' => 'Ada Lovelace',
            'phone' => '08011112222',
            'email' => 'ada@example.com',
        ]);

        $service->createCustomer($owner, $business, [
            'name' => 'Grace Hopper',
            'phone' => '08033334444',
            'email' => 'grace@example.com',
        ]);

        $byName = $service->listCustomers(
            $owner,
            $business,
            20,
            null,
            'Ada'
        );

        $byPhone = $service->listCustomers(
            $owner,
            $business,
            20,
            null,
            '08033334444'
        );

        $byEmail = $service->listCustomers(
            $owner,
            $business,
            20,
            null,
            'grace@example.com'
        );

        $caseInsensitiveName = $service->listCustomers(
            $owner,
            $business,
            20,
            null,
            'aDA'
        );

        $caseInsensitiveEmail = $service->listCustomers(
            $owner,
            $business,
            20,
            null,
            'GRACE@EXAMPLE.COM'
        );
        $this->assertSame('Ada Lovelace', $byName->items()[0]->name);
        $this->assertSame('Grace Hopper', $byPhone->items()[0]->name);
        $this->assertSame('Grace Hopper', $byEmail->items()[0]->name);
        $this->assertSame(
            'Ada Lovelace',
            $caseInsensitiveName->items()[0]->name
        );
        $this->assertSame(
            'Grace Hopper',
            $caseInsensitiveEmail->items()[0]->name
        );
    }

    public function test_customer_listing_is_scoped_to_the_business(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');
        [$businessTwo, $ownerTwo] = $this->createBusiness('business-two');

        $service = app(CustomerService::class);

        $service->createCustomer($ownerOne, $businessOne, [
            'name' => 'First Business Customer',
        ]);

        $service->createCustomer($ownerTwo, $businessTwo, [
            'name' => 'Second Business Customer',
        ]);

        $customers = $service->listCustomers($ownerOne, $businessOne);

        $this->assertSame(1, $customers->total());
        $this->assertSame(
            'First Business Customer',
            $customers->items()[0]->name
        );
    }

    public function test_owner_can_retrieve_a_customer(): void
    {
        [$business, $owner] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            ['name' => 'Ada Lovelace']
        );

        $retrieved = app(CustomerService::class)->getCustomer(
            $owner,
            $business,
            $customer->id
        );

        $this->assertSame($customer->id, $retrieved->id);
        $this->assertTrue($retrieved->relationLoaded('creator'));
    }

    public function test_owner_can_update_customer_details_without_changing_omitted_fields(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CustomerService::class);

        $customer = $service->createCustomer($owner, $business, [
            'name' => 'Ada Lovelace',
            'phone' => '08012345678',
            'email' => 'ada@example.com',
            'address' => 'Lagos',
            'notes' => 'Original notes',
        ]);

        $updated = $service->updateCustomer(
            $owner,
            $business,
            $customer->id,
            ['phone' => '08099998888']
        );

        $this->assertSame('Ada Lovelace', $updated->name);
        $this->assertSame('08099998888', $updated->phone);
        $this->assertSame('ada@example.com', $updated->email);
        $this->assertSame('Lagos', $updated->address);
        $this->assertSame('Original notes', $updated->notes);
    }

    public function test_owner_can_clear_optional_customer_fields(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CustomerService::class);

        $customer = $service->createCustomer($owner, $business, [
            'name' => 'Ada Lovelace',
            'phone' => '08012345678',
            'email' => 'ada@example.com',
        ]);

        $updated = $service->updateCustomer(
            $owner,
            $business,
            $customer->id,
            [
                'phone' => null,
                'email' => null,
            ]
        );

        $this->assertNull($updated->phone);
        $this->assertNull($updated->email);
    }

    public function test_owner_can_deactivate_and_reactivate_a_customer(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CustomerService::class);

        $customer = $service->createCustomer(
            $owner,
            $business,
            ['name' => 'Ada Lovelace']
        );

        $inactive = $service->changeStatus(
            $owner,
            $business,
            $customer->id,
            Customer::STATUS_INACTIVE
        );

        $this->assertSame(Customer::STATUS_INACTIVE, $inactive->status);

        $active = $service->changeStatus(
            $owner,
            $business,
            $customer->id,
            Customer::STATUS_ACTIVE
        );

        $this->assertSame(Customer::STATUS_ACTIVE, $active->status);
    }

    public function test_owner_can_archive_a_customer_without_permanently_deleting_it(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CustomerService::class);

        $customer = $service->createCustomer(
            $owner,
            $business,
            ['name' => 'Ada Lovelace']
        );

        $service->archiveCustomer($owner, $business, $customer->id);

        $this->assertSoftDeleted('customers', [
            'id' => $customer->id,
        ]);

        $this->expectException(ModelNotFoundException::class);

        $service->getCustomer($owner, $business, $customer->id);
    }

    public function test_customer_from_another_business_cannot_be_retrieved_or_updated(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');
        [$businessTwo, $ownerTwo] = $this->createBusiness('business-two');

        $customer = app(CustomerService::class)->createCustomer(
            $ownerTwo,
            $businessTwo,
            ['name' => 'Foreign Customer']
        );

        $this->expectException(ModelNotFoundException::class);

        app(CustomerService::class)->updateCustomer(
            $ownerOne,
            $businessOne,
            $customer->id,
            ['name' => 'Attempted Update']
        );
    }

    public function test_non_member_cannot_manage_customers(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        app(CustomerService::class)->listCustomers(
            $outsider,
            $business
        );
    }

    public function test_suspended_member_cannot_manage_customers(): void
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

        app(CustomerService::class)->createCustomer(
            $staff,
            $business,
            ['name' => 'Unauthorized Customer']
        );
    }

    public function test_cashier_can_view_and_create_customers_but_cannot_update_or_archive_them(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        $service = app(CustomerService::class);

        $customer = $service->createCustomer(
            $cashier,
            $business,
            ['name' => 'Cashier Created Customer']
        );

        $this->assertSame(1, $service->listCustomers(
            $cashier,
            $business
        )->total());

        try {
            $service->updateCustomer(
                $cashier,
                $business,
                $customer->id,
                ['name' => 'Unauthorized Update']
            );

            $this->fail('Cashier unexpectedly updated a customer.');
        } catch (AuthorizationException) {
            $this->assertSame('Cashier Created Customer', $customer->fresh()->name);
        }

        $this->expectException(AuthorizationException::class);

        $service->archiveCustomer(
            $cashier,
            $business,
            $customer->id
        );
    }

    public function test_manager_can_archive_customers(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $manager = User::factory()->create();

        $this->attachMember(
            $business,
            $manager,
            $roles['manager']
        );

        $service = app(CustomerService::class);

        $customer = $service->createCustomer(
            $manager,
            $business,
            ['name' => 'Manager Customer']
        );

        $service->archiveCustomer(
            $manager,
            $business,
            $customer->id
        );

        $this->assertSoftDeleted('customers', [
            'id' => $customer->id,
        ]);
    }

    public function test_invalid_customer_attributes_are_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        $this->expectException(ValidationException::class);

        app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            [
                'name' => 'Invalid Customer',
                'email' => 'not-an-email',
            ]
        );
    }

    public function test_empty_customer_update_is_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            ['name' => 'Ada Lovelace']
        );

        $this->expectException(ValidationException::class);

        app(CustomerService::class)->updateCustomer(
            $owner,
            $business,
            $customer->id,
            []
        );
    }

    public function test_invalid_customer_status_is_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            ['name' => 'Ada Lovelace']
        );

        $this->expectException(ValidationException::class);

        app(CustomerService::class)->changeStatus(
            $owner,
            $business,
            $customer->id,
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