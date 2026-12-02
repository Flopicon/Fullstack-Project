<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE products
            ALTER COLUMN brand_id SET NOT NULL
        ");

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('skin_type');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('skin_type')->nullable();
        });

        // Reconstruct legacy skin types where possible.
        DB::statement("
            UPDATE products AS p
            SET skin_type = CASE
                WHEN s.type_count = 5 THEN 'All Skin Type'
                WHEN s.type_count = 1 THEN s.type_name || ' Skin'
                ELSE NULL
            END
            FROM (
                SELECT
                    pst.product_id,
                    COUNT(*) AS type_count,
                    MIN(st.name) AS type_name
                FROM product_skin_type AS pst
                JOIN skin_types AS st
                    ON pst.skin_type_id = st.id
                GROUP BY pst.product_id
            ) AS s
            WHERE p.id = s.product_id
        ");

        DB::statement("
            UPDATE products AS p
            SET skin_type = 'Dehydrated Skin'
            WHERE p.skin_type IS NULL
            AND EXISTS (
                SELECT 1
                FROM product_skin_concern AS psc
                JOIN skin_concerns AS sc
                    ON psc.skin_concern_id = sc.id
                WHERE psc.product_id = p.id
                AND sc.slug = 'dehydration'
            )
        ");

        DB::statement("
            ALTER TABLE products
            ALTER COLUMN brand_id DROP NOT NULL
        ");
    }
};