<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_receipts', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('location_id');

            $table->foreignId('received_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('receipt_number', 60);

            $table->string('supplier_delivery_reference', 100)->nullable();

            $table->text('notes')->nullable();

            $table->timestamp('received_at')->useCurrent();

            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                ['business_id', 'id'],
                'purchase_receipts_business_id_id_unique'
            );

            $table->unique(
                ['business_id', 'purchase_id', 'id'],
                'purchase_receipts_business_purchase_id_unique'
            );

            $table->unique(
                ['business_id', 'receipt_number'],
                'purchase_receipts_business_number_unique'
            );

            $table->foreign(
                ['business_id', 'purchase_id'],
                'purchase_receipts_business_purchase_fk'
            )
                ->references(['business_id', 'id'])
                ->on('purchases')
                ->restrictOnDelete();

            $table->foreign(
                ['business_id', 'location_id'],
                'purchase_receipts_business_location_fk'
            )
                ->references(['business_id', 'id'])
                ->on('stock_locations')
                ->restrictOnDelete();

            $table->index(
                ['business_id', 'purchase_id', 'received_at'],
                'purchase_receipts_business_purchase_date_index'
            );

            $table->index(
                ['business_id', 'location_id', 'received_at'],
                'purchase_receipts_business_location_date_index'
            );
        });

        Schema::create('purchase_receipt_items', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('purchase_receipt_id');
            $table->unsignedBigInteger('purchase_item_id');

            $table->decimal('quantity_received', 14, 3);

            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                [
                    'business_id',
                    'purchase_receipt_id',
                    'purchase_item_id',
                ],
                'purchase_receipt_items_receipt_item_unique'
            );

            $table->foreign(
                [
                    'business_id',
                    'purchase_id',
                    'purchase_receipt_id',
                ],
                'purchase_receipt_items_receipt_fk'
            )
                ->references(['business_id', 'purchase_id', 'id'])
                ->on('purchase_receipts')
                ->restrictOnDelete();

            $table->foreign(
                [
                    'business_id',
                    'purchase_id',
                    'purchase_item_id',
                ],
                'purchase_receipt_items_purchase_item_fk'
            )
                ->references(['business_id', 'purchase_id', 'id'])
                ->on('purchase_items')
                ->restrictOnDelete();

            $table->index(
                ['business_id', 'purchase_id'],
                'purchase_receipt_items_business_purchase_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_receipt_items');
        Schema::dropIfExists('purchase_receipts');
    }
};
