<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_invitations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained('businesses')
                ->cascadeOnDelete();

            // The composite foreign key below ensures this role
            // belongs to the same business as the invitation.
            $table->unsignedBigInteger('role_id');

            $table->foreignId('invited_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('accepted_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('email', 255);

            // Store only the SHA-256 hash of the invitation token.
            $table->string('token_hash', 64)->unique();

            $table->string('status', 20)->default('pending');

            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();

            $table->timestamps();

            $table->foreign(
                ['business_id', 'role_id'],
                'business_invitations_business_id_role_id_foreign'
            )
                ->references(['business_id', 'id'])
                ->on('roles')
                ->restrictOnDelete();

            $table->index(
                ['business_id', 'email', 'status'],
                'business_invitations_lookup_index'
            );

            $table->index(
                ['status', 'expires_at'],
                'business_invitations_expiry_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_invitations');
    }
};