<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('name', 150);
            $table->string('contact_person', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 255)->nullable();
            $table->text('address')->nullable();
            $table->string('tax_id', 100)->nullable();
            $table->text('notes')->nullable();

            $table->string('status', 20)->default('active');

            $table->timestamps();
            $table->softDeletes();

            // Supports tenant-safe relationships from future purchases.
            $table->unique(
                ['business_id', 'id'],
                'suppliers_business_id_id_unique'
            );

            $table->index(
                ['business_id', 'status', 'name'],
                'suppliers_business_status_name_index'
            );

            $table->index(
                ['business_id', 'phone'],
                'suppliers_business_phone_index'
            );

            $table->index(
                ['business_id', 'email'],
                'suppliers_business_email_index'
            );

            $table->index(
                ['business_id', 'tax_id'],
                'suppliers_business_tax_id_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};