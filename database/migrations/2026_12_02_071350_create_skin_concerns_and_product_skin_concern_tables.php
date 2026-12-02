<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skin_concerns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 100)->unique();
        });

        Schema::create('product_skin_concern', function (Blueprint $table) {
            $table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();

            $table->foreignId('skin_concern_id')
                ->constrained('skin_concerns')
                ->restrictOnDelete();

            $table->primary(['product_id', 'skin_concern_id']);
            $table->index('skin_concern_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_skin_concern');
        Schema::dropIfExists('skin_concerns');
    }
};