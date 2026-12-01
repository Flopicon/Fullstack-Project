<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->jsonb('delivery_address')->nullable();
        });

        DB::statement("
            UPDATE orders AS o
            SET delivery_address = jsonb_build_object(
                'recipient_name', a.recipient_name,
                'phone', a.phone,
                'address_line', a.address_line,
                'city', a.city,
                'province', a.province,
                'postal_code', a.postal_code
            )
            FROM addresses AS a
            WHERE o.address_id = a.id
              AND o.user_id = a.user_id
        ");

        DB::statement("
            ALTER TABLE orders
            ALTER COLUMN delivery_address SET NOT NULL
        ");

        DB::statement("
            ALTER TABLE orders
            ADD CONSTRAINT orders_delivery_address_check
            CHECK (
                jsonb_typeof(delivery_address) = 'object'
                AND jsonb_exists_all(
                    delivery_address,
                    ARRAY[
                        'recipient_name',
                        'phone',
                        'address_line',
                        'city',
                        'province',
                        'postal_code'
                    ]
                )
            )
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE orders
            DROP CONSTRAINT orders_delivery_address_check
        ");

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('delivery_address');
        });
    }
};