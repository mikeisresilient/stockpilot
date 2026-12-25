<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('category_id')
                ->nullable();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('name', 150);
            $table->string('sku', 80);
            $table->string('barcode', 100)->nullable();

            $table->text('description')->nullable();

            $table->string('unit', 30)->default('piece');

            // Monetary values must never use floating-point storage.
            $table->decimal('cost_price', 14, 2)->default(0);
            $table->decimal('selling_price', 14, 2)->default(0);

            // Stores the relative path of the product image.
            $table->string('image_path')->nullable();

            $table->string('status', 20)
                ->default('active');

            $table->timestamps();
            $table->softDeletes();

            // A product SKU must be unique within its business.
            $table->unique(
                ['business_id', 'sku'],
                'products_business_sku_unique'
            );

            // Barcodes are optional but unique within each business.
            $table->unique(
                ['business_id', 'barcode'],
                'products_business_barcode_unique'
            );

            $table->index(
                ['business_id', 'status'],
                'products_business_status_index'
            );

            $table->index(
                ['business_id', 'category_id'],
                'products_business_category_index'
            );

            // Ensure the selected category belongs to the same business.
            $table->foreign(
                ['business_id', 'category_id'],
                'products_business_category_foreign'
            )
                ->references(['business_id', 'id'])
                ->on('categories')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};