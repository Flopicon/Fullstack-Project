<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skin_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('slug', 50)->unique();
        });

        Schema::create('product_skin_type', function (Blueprint $table) {
            $table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();

            $table->foreignId('skin_type_id')
                ->constrained('skin_types')
                ->restrictOnDelete();

            $table->primary(['product_id', 'skin_type_id']);
            $table->index('skin_type_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_skin_type');
        Schema::dropIfExists('skin_types');
    }
};