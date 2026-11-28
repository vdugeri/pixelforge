<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * PHPUnit sets environment variables in $_ENV/putenv, but Dotenv's
     * ServerConst adapter reads $_SERVER first, so the container's DB_DATABASE
     * would otherwise win. Set the test environment in $_SERVER before the
     * application boots so tests can never touch the development database.
     */
    public function createApplication(): Application
    {
        $this->forceTestEnvironment();

        return parent::createApplication();
    }

    private function forceTestEnvironment(): void
    {
        $databaseHost = getenv('TEST_DB_HOST');

        if ($databaseHost === false || $databaseHost === '') {
            $databaseHost = file_exists('/.dockerenv') ? 'pgsql' : '127.0.0.1';
        }

        $variables = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => $databaseHost,
            'DB_PORT' => '5432',
            'DB_DATABASE' => 'prompt_edit_test',
            'DB_USERNAME' => 'sail',
            'DB_PASSWORD' => 'password',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'database',
            'LOG_CHANNEL' => 'null',
        ];

        foreach ($variables as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}
