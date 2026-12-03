<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');

        $config = $app['config']->get(
            "database.connections.{$connection}"
        );

        if (
            !$app->environment('testing') ||
            $connection !== 'pgsql' ||
            ($config['database'] ?? null) !== 'prettier_test' ||
            ($config['host'] ?? null) !== 'postgres' ||
            !empty($config['url'])
        ) {
            throw new RuntimeException(
                'Unsafe testing database configuration. Tests aborted.'
            );
        }

        $database = $app['db']->connection()->selectOne(
            'SELECT current_database() AS database_name'
        );

        if ($database->database_name !== 'prettier_test') {
            throw new RuntimeException(
                'Connected to an unsafe database. Tests aborted.'
            );
        }

        return $app;
    }
}