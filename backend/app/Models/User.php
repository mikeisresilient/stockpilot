<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function createdBusinesses(): HasMany
    {
        return $this->hasMany(Business::class, 'created_by');
    }

    public function businesses(): BelongsToMany
    {
        return $this->belongsToMany(
            Business::class,
            'business_user'
        )
            ->withPivot([
                'role_id',
                'status',
                'invited_by',
                'joined_at',
            ])
            ->withTimestamps();
    }

    public function businessRoles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            'business_user',
            'user_id',
            'role_id'
        )
            ->withPivot([
                'business_id',
                'status',
                'invited_by',
                'joined_at',
            ])
            ->withTimestamps();
    }

    public function createdCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'created_by');
    }

    public function createdSuppliers(): HasMany
    {
        return $this->hasMany(Supplier::class, 'created_by');
    }

    public function createdSales(): HasMany
    {
        return $this->hasMany(Sale::class, 'created_by');
    }

    public function voidedSales(): HasMany
    {
        return $this->hasMany(Sale::class, 'voided_by');
    }

    public function recordedSalePayments(): HasMany
    {
        return $this->hasMany(SalePayment::class, 'recorded_by');
    }

    public function createdPurchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'created_by');
    }

    public function receivedPurchaseReceipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class, 'received_by');
    }

    public function recordedPurchasePayments(): HasMany
    {
        return $this->hasMany(PurchasePayment::class, 'recorded_by');
    }
}
