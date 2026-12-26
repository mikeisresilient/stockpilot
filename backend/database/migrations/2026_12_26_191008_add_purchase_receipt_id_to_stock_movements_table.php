<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('purchase_receipt_id')
                ->nullable()
                ->after('created_by');

            $table->foreign(
                ['business_id', 'purchase_receipt_id'],
                'stock_movements_business_purchase_receipt_fk'
            )
                ->references(['business_id', 'id'])
                ->on('purchase_receipts')
                ->restrictOnDelete();

            $table->index(
                ['business_id', 'purchase_receipt_id'],
                'stock_movements_business_purchase_receipt_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropForeign(
                'stock_movements_business_purchase_receipt_fk'
            );

            $table->dropIndex(
                'stock_movements_business_purchase_receipt_index'
            );

            $table->dropColumn('purchase_receipt_id');
        });
    }
};
