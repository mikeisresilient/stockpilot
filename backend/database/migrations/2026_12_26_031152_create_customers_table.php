<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('name', 150);
            $table->string('phone', 30)->nullable();
            $table->string('email', 255)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();

            $table->string('status', 20)->default('active');

            $table->timestamps();
            $table->softDeletes();

            // Supports tenant-safe relationships from sales.
            $table->unique(
                ['business_id', 'id'],
                'customers_business_id_id_unique'
            );

            $table->index(
                ['business_id', 'status', 'name'],
                'customers_business_status_name_index'
            );

            $table->index(
                ['business_id', 'phone'],
                'customers_business_phone_index'
            );

            $table->index(
                ['business_id', 'email'],
                'customers_business_email_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};