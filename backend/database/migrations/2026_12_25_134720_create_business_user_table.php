
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_user', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained('businesses')
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('role_id');

            $table->string('status', 20)->default('active');

            $table->foreignId('invited_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('joined_at')->nullable();

            $table->timestamps();

            // A user can only have one membership per business.
            $table->unique(['business_id', 'user_id']);

            // Prevent assigning a role from another business.
            $table->foreign(['business_id', 'role_id'])
                ->references(['business_id', 'id'])
                ->on('roles')
                ->cascadeOnDelete();

            $table->index(['business_id', 'status']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_user');
    }
};
