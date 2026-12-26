<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->unsignedBigInteger('supplier_id');

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('purchase_number', 60);

            $table->string('status', 30)->default('ordered');

            $table->string('payment_status', 20)->default('unpaid');

            $table->date('order_date');

            $table->date('expected_delivery_date')->nullable();

            $table->string('currency', 3);

            $table->decimal('subtotal', 14, 2)->default(0);

            $table->decimal('total_amount', 14, 2)->default(0);

            $table->decimal('amount_paid', 14, 2)->default(0);

            $table->text('notes')->nullable();

            $table->timestamp('ordered_at')->useCurrent();

            $table->timestamps();

            $table->unique(
                ['business_id', 'id'],
                'purchases_business_id_id_unique'
            );

            $table->unique(
                ['business_id', 'purchase_number'],
                'purchases_business_number_unique'
            );

            $table->foreign(
                ['business_id', 'supplier_id'],
                'purchases_business_supplier_fk'
            )
                ->references(['business_id', 'id'])
                ->on('suppliers')
                ->restrictOnDelete();

            $table->index(
                ['business_id', 'status', 'order_date'],
                'purchases_business_status_date_index'
            );

            $table->index(
                ['business_id', 'supplier_id', 'order_date'],
                'purchases_business_supplier_date_index'
            );

            $table->index(
                ['business_id', 'payment_status'],
                'purchases_business_payment_status_index'
            );
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('product_id');

            // Historical product details at order creation.
            $table->string('product_name', 150);
            $table->string('product_sku', 80);
            $table->string('unit', 30);

            $table->decimal('quantity_ordered', 14, 3);

            $table->decimal('quantity_received', 14, 3)->default(0);

            // Historical supplier purchase price.
            $table->decimal('unit_cost', 14, 2);

            $table->decimal('line_total', 14, 2);

            $table->timestamps();

            $table->unique(
                ['business_id', 'purchase_id', 'id'],
                'purchase_items_business_purchase_id_unique'
            );

            $table->unique(
                ['business_id', 'purchase_id', 'product_id'],
                'purchase_items_business_product_unique'
            );

            $table->foreign(
                ['business_id', 'purchase_id'],
                'purchase_items_business_purchase_fk'
            )
                ->references(['business_id', 'id'])
                ->on('purchases')
                ->cascadeOnDelete();

            $table->foreign(
                ['business_id', 'product_id'],
                'purchase_items_business_product_fk'
            )
                ->references(['business_id', 'id'])
                ->on('products')
                ->restrictOnDelete();

            $table->index(
                ['business_id', 'product_id'],
                'purchase_items_business_product_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
    }
};
