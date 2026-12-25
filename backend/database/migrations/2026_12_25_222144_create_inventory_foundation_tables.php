<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Required for tenant-safe composite foreign keys.
        Schema::table('products', function (Blueprint $table) {
            $table->unique(
                ['business_id', 'id'],
                'products_business_id_id_unique'
            );
        });

        Schema::create('stock_locations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('name', 120);
            $table->string('code', 50)->nullable();
            $table->text('address')->nullable();

            $table->boolean('is_default')->default(false);

            $table->string('status', 20)->default('active');

            $table->timestamps();
            $table->softDeletes();

            $table->unique(
                ['business_id', 'id'],
                'stock_locations_business_id_id_unique'
            );

            $table->unique(
                ['business_id', 'name'],
                'stock_locations_business_name_unique'
            );

            $table->unique(
                ['business_id', 'code'],
                'stock_locations_business_code_unique'
            );

            $table->index(
                ['business_id', 'status'],
                'stock_locations_business_status_index'
            );

            $table->index(
                ['business_id', 'is_default'],
                'stock_locations_business_default_index'
            );
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->unsignedBigInteger('location_id');
            $table->unsignedBigInteger('product_id');

            $table->decimal('quantity', 14, 3)->default(0);
            $table->decimal('reorder_level', 14, 3)->default(0);

            $table->timestamps();

            $table->unique(
                ['business_id', 'location_id', 'product_id'],
                'stock_balances_business_location_product_unique'
            );

            $table->index(
                ['business_id', 'product_id'],
                'stock_balances_business_product_index'
            );

            $table->foreign(
                ['business_id', 'location_id'],
                'stock_balances_business_location_fk'
            )
                ->references(['business_id', 'id'])
                ->on('stock_locations')
                ->restrictOnDelete();

            $table->foreign(
                ['business_id', 'product_id'],
                'stock_balances_business_product_fk'
            )
                ->references(['business_id', 'id'])
                ->on('products')
                ->restrictOnDelete();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->unsignedBigInteger('location_id');
            $table->unsignedBigInteger('product_id');

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Examples: opening, receipt, adjustment_in, adjustment_out,
            // transfer_in, transfer_out, sale and sale_return.
            $table->string('type', 30);

            // Movement quantity is stored as a positive amount.
            $table->decimal('quantity', 14, 3);

            // Snapshot of stock immediately before and after the movement.
            $table->decimal('quantity_before', 14, 3);
            $table->decimal('quantity_after', 14, 3);

            // Shared UUID connects the outgoing and incoming sides of a transfer.
            $table->uuid('transfer_id')->nullable();

            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['business_id', 'product_id', 'created_at'],
                'stock_movements_business_product_date_index'
            );

            $table->index(
                ['business_id', 'location_id', 'created_at'],
                'stock_movements_business_location_date_index'
            );

            $table->index(
                'transfer_id',
                'stock_movements_transfer_index'
            );

            $table->foreign(
                ['business_id', 'location_id'],
                'stock_movements_business_location_fk'
            )
                ->references(['business_id', 'id'])
                ->on('stock_locations')
                ->restrictOnDelete();

            $table->foreign(
                ['business_id', 'product_id'],
                'stock_movements_business_product_fk'
            )
                ->references(['business_id', 'id'])
                ->on('products')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('stock_locations');

        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_business_id_id_unique');
        });
    }
};