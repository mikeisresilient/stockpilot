<?php

use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessInvitationController;
use App\Http\Controllers\BusinessMembershipController;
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
});