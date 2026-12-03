<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('
            CREATE UNIQUE INDEX addresses_one_default_per_user
            ON addresses (user_id)
            WHERE is_default = true
        ');
    }

    public function down(): void
    {
        DB::statement('
            DROP INDEX IF EXISTS addresses_one_default_per_user
        ');
    }
};
