<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')
                ->nullable()
                ->after('business_id');

            $table->index(
                ['business_id', 'customer_id'],
                'sales_business_customer_index'
            );

            // A sale can only reference a customer from the same business.
            $table->foreign(
                ['business_id', 'customer_id'],
                'sales_business_customer_fk'
            )
                ->references(['business_id', 'id'])
                ->on('customers')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign('sales_business_customer_fk');
            $table->dropIndex('sales_business_customer_index');
            $table->dropColumn('customer_id');
        });
    }
};