<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('total_amount', 12, 2)->change();
            $table->decimal('subtotal', 12, 2)->nullable();
            $table->decimal('delivery_fee', 12, 2)->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('product_name', 255)->nullable();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('total_amount', 12, 2)->change();
            $table->timestamp('payment_submitted_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn([
                'payment_submitted_at',
                'refunded_at',
            ]);

            $table->decimal('total_amount', 10, 2)->change();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('product_name');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'subtotal',
                'delivery_fee',
            ]);

            $table->decimal('total_amount', 8, 2)->change();
        });
    }
};