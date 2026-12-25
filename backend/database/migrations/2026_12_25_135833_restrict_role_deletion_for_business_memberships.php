<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite cannot perform this named foreign-key alteration.
        // PostgreSQL applies the production constraint.
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('business_user', function (Blueprint $table) {
            $table->dropForeign(
                'business_user_business_id_role_id_foreign'
            );

            $table->foreign(
                ['business_id', 'role_id'],
                'business_user_business_id_role_id_foreign'
            )
                ->references(['business_id', 'id'])
                ->on('roles')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('business_user', function (Blueprint $table) {
            $table->dropForeign(
                'business_user_business_id_role_id_foreign'
            );

            $table->foreign(
                ['business_id', 'role_id'],
                'business_user_business_id_role_id_foreign'
            )
                ->references(['business_id', 'id'])
                ->cascadeOnDelete();
        });
    }
};