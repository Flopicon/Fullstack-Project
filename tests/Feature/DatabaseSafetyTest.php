<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSafetyTest extends TestCase
{
    public function test_testing_database_is_isolated(): void
    {
        $this->assertTrue(app()->environment('testing'));

        $this->assertSame(
            'pgsql',
            DB::connection()->getDriverName()
        );

        $result = DB::selectOne(
            'SELECT current_database() AS database_name'
        );

        $this->assertSame(
            'prettier_test',
            $result->database_name
        );
    }
}