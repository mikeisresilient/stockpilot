
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained('businesses')
                ->cascadeOnDelete();

            $table->foreignId('role_id');

            $table->foreignId('permission_id')
                ->constrained('permissions')
                ->cascadeOnDelete();

            $table->timestamps();

            // Prevent duplicate permission assignments.
            $table->unique(
                ['business_id', 'role_id', 'permission_id'],
                'role_permissions_assignment_unique'
            );

            // Ensure the role belongs to the specified business.
            $table->foreign(['business_id', 'role_id'])
                ->references(['business_id', 'id'])
                ->on('roles')
                ->cascadeOnDelete();

            $table->index('permission_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
    }
};
