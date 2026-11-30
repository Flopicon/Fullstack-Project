<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('status', 30)->default('pending');
        });

        DB::statement("
            ALTER TABLE orders
            ADD CONSTRAINT orders_status_check
            CHECK (status IN (
                'pending',
                'confirmed',
                'processing',
                'out_for_delivery',
                'delivered',
                'cancelled'
            ))
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE orders
            DROP CONSTRAINT orders_status_check
        ");

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};