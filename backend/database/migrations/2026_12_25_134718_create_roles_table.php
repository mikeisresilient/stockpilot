
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained('businesses')
                ->cascadeOnDelete();

            $table->string('name', 100);
            $table->string('slug', 100);

            $table->text('description')->nullable();

            $table->boolean('is_system')->default(false);
            $table->boolean('is_default')->default(false);

            $table->timestamps();

            // Role names must be unique within a business.
            $table->unique(['business_id', 'slug']);

            // Required as the target of composite foreign keys.
            $table->unique(['business_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
