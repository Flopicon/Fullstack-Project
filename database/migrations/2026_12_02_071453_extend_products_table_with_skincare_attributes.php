<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('brand_id')
                ->nullable()
                ->constrained('brands')
                ->restrictOnDelete();

            $table->index('brand_id');

            $table->decimal('size_value', 8, 2)->nullable();
            $table->string('size_unit', 10)->nullable();

            $table->text('ingredients')->nullable();
            $table->text('how_to_use')->nullable();

            $table->boolean('is_active')->default(true);

            $table->text('description')->nullable()->change();
        });

        DB::statement("
            ALTER TABLE products
            ADD CONSTRAINT products_size_check
            CHECK (
                (size_value IS NULL AND size_unit IS NULL)
                OR
                (
                    size_value IS NOT NULL
                    AND size_unit IS NOT NULL
                    AND size_value > 0
                    AND size_value <> 'NaN'::numeric
                    AND size_unit IN ('ml', 'g', 'pcs')
                    AND (
                        size_unit <> 'pcs'
                        OR size_value = TRUNC(size_value)
                    )
                )
            )
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE products
            DROP CONSTRAINT products_size_check
        ");

        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['brand_id']);
            $table->dropIndex(['brand_id']);

            $table->dropColumn([
                'brand_id',
                'size_value',
                'size_unit',
                'ingredients',
                'how_to_use',
                'is_active',
            ]);

            $table->string('description', 255)
                ->nullable()
                ->change();
        });
    }
};