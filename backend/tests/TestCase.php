<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");
        if ($database !== ':memory:' && ! str_ends_with((string) $database, '_testing')) {
            throw new \RuntimeException('Tests require an in-memory database or a database ending in _testing.');
        }

        return $app;
    }
}
