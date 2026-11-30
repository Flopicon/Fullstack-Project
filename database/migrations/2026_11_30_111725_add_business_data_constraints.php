<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE products
            ADD CONSTRAINT products_price_check
                CHECK (price >= 0 AND price <> 'NaN'::numeric),
            ADD CONSTRAINT products_stock_check
                CHECK (stock >= 0)
        ");

        DB::statement("
            ALTER TABLE cart_items
            ADD CONSTRAINT cart_items_quantity_check
                CHECK (quantity > 0)
        ");

        DB::statement("
            ALTER TABLE order_items
            ADD CONSTRAINT order_items_quantity_check
                CHECK (quantity > 0),
            ADD CONSTRAINT order_items_price_check
                CHECK (price >= 0 AND price <> 'NaN'::numeric)
        ");

        DB::statement("
            ALTER TABLE orders
            ADD CONSTRAINT orders_total_amount_check
                CHECK (total_amount >= 0
                    AND total_amount <> 'NaN'::numeric)
        ");

        DB::statement("
            ALTER TABLE payments
            ADD CONSTRAINT payments_total_amount_check
                CHECK (total_amount >= 0
                    AND total_amount <> 'NaN'::numeric),
            ADD CONSTRAINT payments_payment_status_check
                CHECK (payment_status IN (
                    'pending', 'paid', 'failed'
                )),
            ADD CONSTRAINT payments_payment_method_check
                CHECK (payment_method IN ('qr', 'cod'))
        ");

        DB::statement("
            ALTER TABLE users
            ADD CONSTRAINT users_role_check
                CHECK (role IN ('admin', 'customer'))
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE products
            DROP CONSTRAINT products_price_check,
            DROP CONSTRAINT products_stock_check
        ");

        DB::statement("
            ALTER TABLE cart_items
            DROP CONSTRAINT cart_items_quantity_check
        ");

        DB::statement("
            ALTER TABLE order_items
            DROP CONSTRAINT order_items_quantity_check,
            DROP CONSTRAINT order_items_price_check
        ");

        DB::statement("
            ALTER TABLE orders
            DROP CONSTRAINT orders_total_amount_check
        ");

        DB::statement("
            ALTER TABLE payments
            DROP CONSTRAINT payments_total_amount_check,
            DROP CONSTRAINT payments_payment_status_check,
            DROP CONSTRAINT payments_payment_method_check
        ");

        DB::statement("
            ALTER TABLE users
            DROP CONSTRAINT users_role_check
        ");
    }
};