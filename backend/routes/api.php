<?php

use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessInvitationController;
use App\Http\Controllers\BusinessMembershipController;
use App\Http\Controllers\BusinessRoleController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ProductController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Business registration
    Route::post('/businesses', [
        BusinessController::class,
        'store',
    ])->name('businesses.store');

    // Staff invitations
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
});