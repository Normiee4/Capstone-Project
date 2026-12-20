<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Tests drop every table, and a cached config would point them at the real database. */
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $database = $app['db']->connection()->getDatabaseName();

        if ($database !== 'testing') {
            throw new RuntimeException("Tests must use the 'testing' database, not '{$database}'. Run: php artisan config:clear");
        }

        return $app;
    }
}
