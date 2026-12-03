<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable();
        });

        DB::statement("
            UPDATE payments AS p
            SET expires_at = o.ordered_at + INTERVAL '30 minutes'
            FROM orders AS o
            WHERE p.order_id = o.id
              AND p.payment_method = 'qr'
              AND p.payment_status IN ('pending', 'failed')
              AND o.status = 'pending'
              AND p.payment_submitted_at IS NULL
        ");

        DB::statement("
            ALTER TABLE payments
            ADD CONSTRAINT payments_expiration_check
            CHECK (
                expires_at IS NULL
                OR payment_method = 'qr'
            )
        ");

        DB::statement("
            CREATE INDEX payments_expiration_idx
            ON payments (expires_at)
            WHERE payment_method = 'qr'
              AND payment_status IN ('pending', 'failed')
              AND payment_submitted_at IS NULL
              AND expires_at IS NOT NULL
        ");
    }

    public function down(): void
    {
        DB::statement("
            DROP INDEX IF EXISTS payments_expiration_idx
        ");

        DB::statement("
            ALTER TABLE payments
            DROP CONSTRAINT IF EXISTS payments_expiration_check
        ");

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('expires_at');
        });
    }
};