<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SyncSequencesSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $tables = [
            'users',
            'addresses',
            'categories',
            'products',
            'carts',
            'cart_items',
            'orders',
            'order_items',
            'payments',
            'brands',
            'skin_types',
            'skin_concerns',
        ];

        foreach ($tables as $table) {
            DB::statement("
                SELECT setval(
                    '{$table}_id_seq',
                    GREATEST(
                        COALESCE((SELECT MAX(id) FROM {$table}), 1),
                        (SELECT last_value FROM {$table}_id_seq)
                    ),
                    true
                )
            ");
        }
    }
}
