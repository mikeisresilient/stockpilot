<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_payments', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('purchase_id');

            $table->foreignId('recorded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('method', 30);

            $table->decimal('amount', 14, 2);

            $table->string('reference', 100)->nullable();

            $table->text('notes')->nullable();

            $table->timestamp('paid_at')->useCurrent();

            // Payment records are historical and immutable.
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(
                ['business_id', 'purchase_id'],
                'purchase_payments_business_purchase_fk'
            )
                ->references(['business_id', 'id'])
                ->on('purchases')
                ->restrictOnDelete();

            $table->index(
                ['business_id', 'purchase_id', 'paid_at'],
                'purchase_payments_business_purchase_date_index'
            );

            $table->index(
                ['business_id', 'method', 'paid_at'],
                'purchase_payments_business_method_date_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_payments');
    }
};
