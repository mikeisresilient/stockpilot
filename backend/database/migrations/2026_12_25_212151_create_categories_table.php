<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('name', 120);
            $table->string('slug', 140);
            $table->text('description')->nullable();

            $table->string('status', 20)
                ->default('active')
                ->index();

            $table->timestamps();
            $table->softDeletes();

            // Category names and slugs are unique within each business.
            $table->unique(
                ['business_id', 'name'],
                'categories_business_name_unique'
            );

            $table->unique(
                ['business_id', 'slug'],
                'categories_business_slug_unique'
            );

            $table->index(
                ['business_id', 'status'],
                'categories_business_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};