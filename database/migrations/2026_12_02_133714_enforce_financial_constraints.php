
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Require financial amounts and historical snapshots.
        DB::statement("
            ALTER TABLE orders
                ALTER COLUMN subtotal SET NOT NULL,
                ALTER COLUMN delivery_fee SET NOT NULL
        ");

        DB::statement("
            ALTER TABLE order_items
                ALTER COLUMN product_name SET NOT NULL
        ");

        // Validate order subtotal.
        DB::statement("
            ALTER TABLE orders
            ADD CONSTRAINT orders_subtotal_check
            CHECK (
                subtotal >= 0
                AND subtotal <> 'NaN'::numeric
            )
        ");

        // Validate delivery fee.
        DB::statement("
            ALTER TABLE orders
            ADD CONSTRAINT orders_delivery_fee_check
            CHECK (
                delivery_fee >= 0
                AND delivery_fee <> 'NaN'::numeric
            )
        ");

        // Ensure order total matches its components.
        DB::statement("
            ALTER TABLE orders
            ADD CONSTRAINT orders_total_calculation_check
            CHECK (total_amount = subtotal + delivery_fee)
        ");

        // Prevent empty historical product names.
        DB::statement("
            ALTER TABLE order_items
            ADD CONSTRAINT order_items_product_name_check
            CHECK (LENGTH(TRIM(product_name)) > 0)
        ");

        // Extend supported payment statuses.
        DB::statement("
            ALTER TABLE payments
            DROP CONSTRAINT payments_payment_status_check
        ");

        DB::statement("
            ALTER TABLE payments
            ADD CONSTRAINT payments_payment_status_check
            CHECK (
                payment_status IN (
                    'pending',
                    'paid',
                    'failed',
                    'cancelled',
                    'refunded'
                )
            )
        ");

        // Ensure payment timestamps match payment status.
        DB::statement("
            ALTER TABLE payments
            ADD CONSTRAINT payments_status_timestamps_check
            CHECK (
                (
                    payment_status IN (
                        'pending', 'failed', 'cancelled'
                    )
                    AND paid_at IS NULL
                    AND refunded_at IS NULL
                )
                OR
                (
                    payment_status = 'paid'
                    AND paid_at IS NOT NULL
                    AND refunded_at IS NULL
                )
                OR
                (
                    payment_status = 'refunded'
                    AND paid_at IS NOT NULL
                    AND refunded_at IS NOT NULL
                    AND refunded_at >= paid_at
                )
            )
        ");

        // Only QR payments support payment submission.
        DB::statement("
            ALTER TABLE payments
            ADD CONSTRAINT payments_submission_method_check
            CHECK (
                payment_submitted_at IS NULL
                OR payment_method = 'qr'
            )
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE payments
            DROP CONSTRAINT payments_submission_method_check,
            DROP CONSTRAINT payments_status_timestamps_check,
            DROP CONSTRAINT payments_payment_status_check
        ");

        DB::statement("
            ALTER TABLE payments
            ADD CONSTRAINT payments_payment_status_check
            CHECK (
                payment_status IN ('pending', 'paid', 'failed')
            )
        ");

        DB::statement("
            ALTER TABLE order_items
            DROP CONSTRAINT order_items_product_name_check,
            ALTER COLUMN product_name DROP NOT NULL
        ");

        DB::statement("
            ALTER TABLE orders
            DROP CONSTRAINT orders_total_calculation_check,
            DROP CONSTRAINT orders_delivery_fee_check,
            DROP CONSTRAINT orders_subtotal_check,
            ALTER COLUMN subtotal DROP NOT NULL,
            ALTER COLUMN delivery_fee DROP NOT NULL
        ");
    }
};
