<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

trait CreatesApplication
{
    /**
     * Creates the application.
     */
    public function createApplication(): Application
    {
        // Ignore a cached config (php artisan config:cache), which would hide phpunit.xml's test settings.
        $missingConfigCache = sys_get_temp_dir().'/axis-no-config-cache.php';
        putenv('APP_CONFIG_CACHE='.$missingConfigCache);
        $_ENV['APP_CONFIG_CACHE'] = $_SERVER['APP_CONFIG_CACHE'] = $missingConfigCache;

        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        $this->useIsolatedTestDatabase($app);

        return $app;
    }

    /**
     * Tests rebuild the database, so they may only ever run on a throwaway in-memory SQLite database.
     * A cached config (php artisan config:cache) ignores phpunit.xml, so the connection is set here and checked
     * before anything can touch the real database.
     */
    private function useIsolatedTestDatabase(Application $app): void
    {
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('database.connections.sqlite.url', null);

        // A cached config may already have made the database manager use the real connection.
        $app['db']->setDefaultConnection('sqlite');
        $app['db']->purge('sqlite');

        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new \RuntimeException('Refusing to run tests: they must use the in-memory SQLite database, never the real one.');
        }
    }
}
