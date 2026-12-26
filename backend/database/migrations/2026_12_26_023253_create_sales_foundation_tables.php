<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->unsignedBigInteger('location_id');

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('sale_number', 64);

            $table->string('status', 20)->default('completed');
            $table->string('payment_status', 20)->default('unpaid');

            // Customer details are stored as snapshots for the receipt.
            $table->string('customer_name', 150)->nullable();
            $table->string('customer_phone', 30)->nullable();
            $table->string('customer_email', 255)->nullable();

            // Currency is captured when the sale is created.
            $table->string('currency', 3);

            // All monetary amounts use fixed-precision decimal storage.
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->decimal('amount_paid', 14, 2)->default(0);

            $table->text('notes')->nullable();

            $table->timestamp('sold_at')->useCurrent();

            $table->foreignId('voided_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();

            $table->timestamps();

            $table->unique(
                ['business_id', 'id'],
                'sales_business_id_id_unique'
            );

            $table->unique(
                ['business_id', 'sale_number'],
                'sales_business_number_unique'
            );

            $table->index(
                ['business_id', 'status', 'sold_at'],
                'sales_business_status_date_index'
            );

            $table->index(
                ['business_id', 'payment_status', 'sold_at'],
                'sales_business_payment_date_index'
            );

            $table->index(
                ['business_id', 'created_by', 'sold_at'],
                'sales_business_cashier_date_index'
            );

            // The sale location must belong to the same business.
            $table->foreign(
                ['business_id', 'location_id'],
                'sales_business_location_fk'
            )
                ->references(['business_id', 'id'])
                ->on('stock_locations')
                ->restrictOnDelete();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');

            // Historical snapshots: product changes must not rewrite receipts.
            $table->string('product_name', 150);
            $table->string('product_sku', 80);
            $table->string('product_unit', 30);

            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('unit_cost', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2);

            $table->timestamps();

            $table->index(
                ['business_id', 'product_id'],
                'sale_items_business_product_index'
            );

            // The sale and product must belong to the same business.
            $table->foreign(
                ['business_id', 'sale_id'],
                'sale_items_business_sale_fk'
            )
                ->references(['business_id', 'id'])
                ->on('sales')
                ->restrictOnDelete();

            $table->foreign(
                ['business_id', 'product_id'],
                'sale_items_business_product_fk'
            )
                ->references(['business_id', 'id'])
                ->on('products')
                ->restrictOnDelete();
        });

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('sale_id');

            $table->foreignId('recorded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('method', 30);

            // Amount applied to the sale, amount tendered, and change returned.
            $table->decimal('amount', 14, 2);
            $table->decimal('tendered_amount', 14, 2);
            $table->decimal('change_amount', 14, 2)->default(0);

            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();

            $table->timestamp('paid_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['business_id', 'sale_id', 'paid_at'],
                'sale_payments_business_sale_date_index'
            );

            $table->index(
                ['business_id', 'method', 'paid_at'],
                'sale_payments_business_method_date_index'
            );

            $table->foreign(
                ['business_id', 'sale_id'],
                'sale_payments_business_sale_fk'
            )
                ->references(['business_id', 'id'])
                ->on('sales')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};