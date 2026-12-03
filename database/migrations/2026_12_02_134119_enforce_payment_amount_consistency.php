
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Validate existing payment records.
        DB::unprepared(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (
                    SELECT 1
                    FROM payments p
                    JOIN orders o ON o.id = p.order_id
                    WHERE p.total_amount IS DISTINCT FROM o.total_amount
                ) THEN
                    RAISE EXCEPTION
                        'Existing payment amounts do not match order totals.';
                END IF;
            END;
            $$;
        SQL);

        // Validate payment amounts against their orders.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION validate_payment_amount()
            RETURNS TRIGGER AS $$
            DECLARE
                expected_amount NUMERIC(12, 2);
            BEGIN
                SELECT total_amount
                INTO expected_amount
                FROM orders
                WHERE id = NEW.order_id
                FOR UPDATE;

                IF NOT FOUND THEN
                    RAISE EXCEPTION
                        'Associated order does not exist.'
                        USING ERRCODE = '23503';
                END IF;

                IF NEW.total_amount IS DISTINCT FROM expected_amount THEN
                    RAISE EXCEPTION
                        'Payment amount must match the order total.'
                        USING ERRCODE = '23514';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER payments_validate_amount_trigger
            BEFORE INSERT OR UPDATE OF total_amount, order_id
            ON payments
            FOR EACH ROW
            EXECUTE FUNCTION validate_payment_amount();
        SQL);

        // Protect historical order financial amounts.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_order_financial_amounts()
            RETURNS TRIGGER AS $$
            BEGIN
                IF (
                    NEW.subtotal IS DISTINCT FROM OLD.subtotal
                    OR NEW.delivery_fee IS DISTINCT FROM OLD.delivery_fee
                    OR NEW.total_amount IS DISTINCT FROM OLD.total_amount
                ) AND EXISTS (
                    SELECT 1
                    FROM payments
                    WHERE order_id = OLD.id
                ) THEN
                    RAISE EXCEPTION
                        'Order financial amounts cannot change after payment creation.'
                        USING ERRCODE = '23514';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER orders_protect_financial_amounts_trigger
            BEFORE UPDATE OF subtotal, delivery_fee, total_amount
            ON orders
            FOR EACH ROW
            EXECUTE FUNCTION protect_order_financial_amounts();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS
                orders_protect_financial_amounts_trigger ON orders;

            DROP FUNCTION IF EXISTS
                protect_order_financial_amounts();

            DROP TRIGGER IF EXISTS
                payments_validate_amount_trigger ON payments;

            DROP FUNCTION IF EXISTS
                validate_payment_amount();
        SQL);
    }
};
