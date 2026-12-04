<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to run against anything but the in-memory test database. With a
     * cached config (php artisan config:cache / optimize) the tests would read
     * the live database settings and RefreshDatabase would drop every table of
     * production — which is what happened on 2026-11-28.
     *
     * Checked here, right after the app boots and before any trait (such as
     * RefreshDatabase) runs. Not in beforeRefreshingDatabase(): RefreshDatabase
     * defines that hook itself, and a trait's method replaces an inherited one.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");

        if (! $app->environment('testing') || $connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(sprintf(
                'Tests stopped before touching the database: expected the in-memory sqlite test database, got [%s] "%s" in the [%s] environment. '
                .'Run "php artisan config:clear" first (a cached config makes tests use the real database).',
                $connection,
                $database,
                $app->environment(),
            ));
        }

        return $app;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
