<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessInvitationController;
use App\Http\Controllers\BusinessMembershipController;
use App\Http\Controllers\BusinessRoleController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserBusinessController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:auth-register')->post('/auth/register', [
    AuthController::class,
    'register',
])->name('auth.register');

Route::middleware('throttle:auth-login')->post('/auth/login', [
    AuthController::class,
    'login',
])->name('auth.login');
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [
        AuthController::class,
        'logout',
    ])->name('auth.logout');

    Route::get('/businesses', [
        UserBusinessController::class,
        'index',
    ])->name('businesses.index');

    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Dashboard summary
    Route::get('/businesses/{business}/dashboard', [
        DashboardController::class,
        'show',
    ])->whereNumber('business')
        ->middleware('business.permission:dashboard.view')
        ->name('businesses.dashboard.show');
    // Business reports
    Route::get('/businesses/{business}/reports', [
        ReportsController::class,
        'show',
    ])->whereNumber('business')
        ->middleware('business.permission:reports.view')
        ->name('businesses.reports.show');

    Route::get('/businesses/{business}/reports/export', [
        ReportsController::class,
        'export',
    ])->whereNumber('business')
        ->middleware('business.permission:reports.export')
        ->name('businesses.reports.export');
    // Business registration
    Route::post('/businesses', [
        BusinessController::class,
        'store',
    ])->name('businesses.store');

    // Staff invitations
    Route::get('/businesses/{business}/invitations', [
        BusinessInvitationController::class,
        'index',
    ])->whereNumber('business')
        ->middleware('business.permission:staff.invite')
        ->name('businesses.invitations.index');
    Route::post('/businesses/{business}/invitations', [
        BusinessInvitationController::class,
        'store',
    ])->whereNumber('business')
        ->middleware('business.permission:staff.invite')
        ->name('businesses.invitations.store');

    Route::delete('/businesses/{business}/invitations/{invitation}', [
        BusinessInvitationController::class,
        'destroy',
    ])->whereNumber('business')
        ->whereNumber('invitation')
        ->middleware('business.permission:staff.invite')
        ->name('businesses.invitations.destroy');

    // Invitation acceptance
    Route::post('/invitations/accept', [
        BusinessInvitationController::class,
        'accept',
    ])->name('invitations.accept');

    // Staff membership management
    Route::get('/businesses/{business}/members', [
        BusinessMembershipController::class,
        'index',
    ])->whereNumber('business')
        ->middleware('business.permission:staff.view')
        ->name('businesses.members.index');

    Route::patch('/businesses/{business}/members/{user}/role', [
        BusinessMembershipController::class,
        'updateRole',
    ])->whereNumber('business')
        ->whereNumber('user')
        ->middleware('business.permission:staff.change_role')
        ->name('businesses.members.role');

    Route::patch('/businesses/{business}/members/{user}/status', [
        BusinessMembershipController::class,
        'updateStatus',
    ])->whereNumber('business')
        ->whereNumber('user')
        ->middleware('business.permission:staff.change_status')
        ->name('businesses.members.status');

    Route::delete('/businesses/{business}/members/{user}', [
        BusinessMembershipController::class,
        'destroy',
    ])->whereNumber('business')
        ->whereNumber('user')
        ->middleware('business.permission:staff.remove')
        ->name('businesses.members.destroy');

    // Business role and permission management
    Route::get('/businesses/{business}/roles', [
        BusinessRoleController::class,
        'index',
    ])->whereNumber('business')
        ->middleware('business.permission:roles.view')
        ->name('businesses.roles.index');

    Route::get('/businesses/{business}/permissions', [
        BusinessRoleController::class,
        'permissions',
    ])->whereNumber('business')
        ->middleware('business.permission:roles.view')
        ->name('businesses.permissions.index');

    Route::post('/businesses/{business}/roles', [
        BusinessRoleController::class,
        'store',
    ])->whereNumber('business')
        ->middleware('business.permission:roles.create')
        ->name('businesses.roles.store');

    Route::patch('/businesses/{business}/roles/{role}', [
        BusinessRoleController::class,
        'update',
    ])->whereNumber('business')
        ->whereNumber('role')
        ->middleware('business.permission:roles.update')
        ->name('businesses.roles.update');

    Route::put('/businesses/{business}/roles/{role}/permissions', [
        BusinessRoleController::class,
        'updatePermissions',
    ])->whereNumber('business')
        ->whereNumber('role')
        ->middleware('business.permission:roles.assign_permissions')
        ->name('businesses.roles.permissions.update');

    Route::delete('/businesses/{business}/roles/{role}', [
        BusinessRoleController::class,
        'destroy',
    ])->whereNumber('business')
        ->whereNumber('role')
        ->middleware('business.permission:roles.delete')
        ->name('businesses.roles.destroy');

    // Product category management
    Route::get('/businesses/{business}/categories', [
        CategoryController::class,
        'index',
    ])->whereNumber('business')
        ->middleware('business.permission:categories.view')
        ->name('businesses.categories.index');

    Route::post('/businesses/{business}/categories', [
        CategoryController::class,
        'store',
    ])->whereNumber('business')
        ->middleware('business.permission:categories.create')
        ->name('businesses.categories.store');

    Route::patch('/businesses/{business}/categories/{category}', [
        CategoryController::class,
        'update',
    ])->whereNumber('business')
        ->whereNumber('category')
        ->middleware('business.permission:categories.update')
        ->name('businesses.categories.update');

    Route::patch('/businesses/{business}/categories/{category}/status', [
        CategoryController::class,
        'updateStatus',
    ])->whereNumber('business')
        ->whereNumber('category')
        ->middleware('business.permission:categories.update')
        ->name('businesses.categories.status');

    Route::delete('/businesses/{business}/categories/{category}', [
        CategoryController::class,
        'destroy',
    ])->whereNumber('business')
        ->whereNumber('category')
        ->middleware('business.permission:categories.archive')
        ->name('businesses.categories.destroy');

    // Customer management
    Route::get('/businesses/{business}/customers', [
        CustomerController::class,
        'index',
    ])->whereNumber('business')
        ->middleware('business.permission:customers.view')
        ->name('businesses.customers.index');

    Route::post('/businesses/{business}/customers', [
        CustomerController::class,
        'store',
    ])->whereNumber('business')
        ->middleware('business.permission:customers.create')
        ->name('businesses.customers.store');

    Route::get('/businesses/{business}/customers/{customer}', [
        CustomerController::class,
        'show',
    ])->whereNumber('business')
        ->whereNumber('customer')
        ->middleware('business.permission:customers.view')
        ->name('businesses.customers.show');

    Route::patch('/businesses/{business}/customers/{customer}', [
        CustomerController::class,
        'update',
    ])->whereNumber('business')
        ->whereNumber('customer')
        ->middleware('business.permission:customers.update')
        ->name('businesses.customers.update');

    Route::patch('/businesses/{business}/customers/{customer}/status', [
        CustomerController::class,
        'updateStatus',
    ])->whereNumber('business')
        ->whereNumber('customer')
        ->middleware('business.permission:customers.update')
        ->name('businesses.customers.status');

    Route::delete('/businesses/{business}/customers/{customer}', [
        CustomerController::class,
        'destroy',
    ])->whereNumber('business')
        ->whereNumber('customer')
        ->middleware('business.permission:customers.archive')
        ->name('businesses.customers.destroy');
    // Supplier management
    Route::get('/businesses/{business}/suppliers', [
        SupplierController::class,
        'index',
    ])->whereNumber('business')
        ->middleware('business.permission:suppliers.view')
        ->name('businesses.suppliers.index');

    Route::post('/businesses/{business}/suppliers', [
        SupplierController::class,
        'store',
    ])->whereNumber('business')
        ->middleware('business.permission:suppliers.create')
        ->name('businesses.suppliers.store');

    Route::get('/businesses/{business}/suppliers/{supplier}', [
        SupplierController::class,
        'show',
    ])->whereNumber('business')
        ->whereNumber('supplier')
        ->middleware('business.permission:suppliers.view')
        ->name('businesses.suppliers.show');

    Route::patch('/businesses/{business}/suppliers/{supplier}', [
        SupplierController::class,
        'update',
    ])->whereNumber('business')
        ->whereNumber('supplier')
        ->middleware('business.permission:suppliers.update')
        ->name('businesses.suppliers.update');

    Route::patch('/businesses/{business}/suppliers/{supplier}/status', [
        SupplierController::class,
        'updateStatus',
    ])->whereNumber('business')
        ->whereNumber('supplier')
        ->middleware('business.permission:suppliers.update')
        ->name('businesses.suppliers.status');

    Route::delete('/businesses/{business}/suppliers/{supplier}', [
        SupplierController::class,
        'destroy',
    ])->whereNumber('business')
        ->whereNumber('supplier')
        ->middleware('business.permission:suppliers.archive')
        ->name('businesses.suppliers.destroy');

    // Product management
    Route::get('/businesses/{business}/products', [
        ProductController::class,
        'index',
    ])->whereNumber('business')
        ->middleware('business.permission:products.view')
        ->name('businesses.products.index');

    Route::post('/businesses/{business}/products', [
        ProductController::class,
        'store',
    ])->whereNumber('business')
        ->middleware('business.permission:products.create')
        ->name('businesses.products.store');

    Route::patch('/businesses/{business}/products/{product}', [
        ProductController::class,
        'update',
    ])->whereNumber('business')
        ->whereNumber('product')
        ->middleware('business.permission:products.update')
        ->name('businesses.products.update');

    Route::patch('/businesses/{business}/products/{product}/status', [
        ProductController::class,
        'updateStatus',
    ])->whereNumber('business')
        ->whereNumber('product')
        ->middleware('business.permission:products.update')
        ->name('businesses.products.status');

    Route::delete('/businesses/{business}/products/{product}', [
        ProductController::class,
        'destroy',
    ])->whereNumber('business')
        ->whereNumber('product')
        ->middleware('business.permission:products.archive')
        ->name('businesses.products.destroy');
    // Inventory location management
    Route::get('/businesses/{business}/inventory/locations', [
        InventoryController::class,
        'indexLocations',
    ])->whereNumber('business')
        ->middleware('business.permission:inventory.view')
        ->name('businesses.inventory.locations.index');

    Route::post('/businesses/{business}/inventory/locations', [
        InventoryController::class,
        'storeLocation',
    ])->whereNumber('business')
        ->middleware('business.permission:inventory.adjust')
        ->name('businesses.inventory.locations.store');

    // Stock balance and movement queries
    Route::get('/businesses/{business}/inventory/balances', [
        InventoryController::class,
        'indexBalances',
    ])->whereNumber('business')
        ->middleware('business.permission:inventory.view')
        ->name('businesses.inventory.balances.index');

    Route::get('/businesses/{business}/inventory/movements', [
        InventoryController::class,
        'indexMovements',
    ])->whereNumber('business')
        ->middleware('business.permission:inventory.view')
        ->name('businesses.inventory.movements.index');

    // Stock receipts and adjustments
    Route::post('/businesses/{business}/inventory/products/{product}/receive', [
        InventoryController::class,
        'receive',
    ])->whereNumber('business')
        ->whereNumber('product')
        ->middleware('business.permission:inventory.adjust')
        ->name('businesses.inventory.products.receive');

    Route::post('/businesses/{business}/inventory/products/{product}/adjust', [
        InventoryController::class,
        'adjust',
    ])->whereNumber('business')
        ->whereNumber('product')
        ->middleware('business.permission:inventory.adjust')
        ->name('businesses.inventory.products.adjust');

    // Transfer stock between locations
    Route::post('/businesses/{business}/inventory/products/{product}/transfer', [
        InventoryController::class,
        'transfer',
    ])->whereNumber('business')
        ->whereNumber('product')
        ->middleware('business.permission:inventory.transfer')
        ->name('businesses.inventory.products.transfer');

    // Low-stock threshold management
    Route::patch('/businesses/{business}/inventory/products/{product}/locations/{location}/reorder-level', [
        InventoryController::class,
        'updateReorderLevel',
    ])->whereNumber('business')
        ->whereNumber('product')
        ->whereNumber('location')
        ->middleware('business.permission:inventory.adjust')
        ->name('businesses.inventory.products.reorder-level');

    // Purchase management
    Route::get('/businesses/{business}/purchases', [
        PurchaseController::class,
        'index',
    ])->whereNumber('business')
        ->middleware('business.permission:purchases.view')
        ->name('businesses.purchases.index');

    Route::post('/businesses/{business}/purchases', [
        PurchaseController::class,
        'store',
    ])->whereNumber('business')
        ->middleware('business.permission:purchases.create')
        ->name('businesses.purchases.store');

    Route::get('/businesses/{business}/purchases/{purchase}', [
        PurchaseController::class,
        'show',
    ])->whereNumber('business')
        ->whereNumber('purchase')
        ->middleware('business.permission:purchases.view')
        ->name('businesses.purchases.show');

    Route::patch('/businesses/{business}/purchases/{purchase}/cancel', [
        PurchaseController::class,
        'cancel',
    ])->whereNumber('business')
        ->whereNumber('purchase')
        ->middleware('business.permission:purchases.cancel')
        ->name('businesses.purchases.cancel');

    Route::post('/businesses/{business}/purchases/{purchase}/payments', [
        PurchaseController::class,
        'storePayment',
    ])->whereNumber('business')
        ->whereNumber('purchase')
        ->middleware('business.permission:purchases.create')
        ->name('businesses.purchases.payments.store');

    Route::post('/businesses/{business}/purchases/{purchase}/receipts', [
        PurchaseController::class,
        'storeReceipt',
    ])->whereNumber('business')
        ->whereNumber('purchase')
        ->middleware('business.permission:purchases.receive')
        ->name('businesses.purchases.receipts.store');
    // Sales management
    // Read access is authorized in SalesService so sales.view_own
    // and sales.view_all can share these endpoints.
    Route::get('/businesses/{business}/sales', [
        SalesController::class,
        'index',
    ])->whereNumber('business')
        ->name('businesses.sales.index');

    Route::post('/businesses/{business}/sales', [
        SalesController::class,
        'store',
    ])->whereNumber('business')
        ->middleware('business.permission:sales.create')
        ->name('businesses.sales.store');

    Route::get('/businesses/{business}/sales/{sale}', [
        SalesController::class,
        'show',
    ])->whereNumber('business')
        ->whereNumber('sale')
        ->name('businesses.sales.show');

    Route::post('/businesses/{business}/sales/{sale}/payments', [
        SalesController::class,
        'storePayment',
    ])->whereNumber('business')
        ->whereNumber('sale')
        ->middleware('business.permission:sales.create')
        ->name('businesses.sales.payments.store');
});
