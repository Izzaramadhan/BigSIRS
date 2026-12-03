<?php

namespace Tests;

use App\Support\LegacyAccess;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\EloquentGuardableColumnsReset;

abstract class TestCase extends BaseTestCase
{
    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            LegacyAccess::clearCache();
            EloquentGuardableColumnsReset::reset();
        }
    }

    protected function setUpTraits()
    {
        $this->ensureSafeTestingEnvironment();

        return parent::setUpTraits();
    }

    protected function ensureSafeTestingEnvironment(): void
    {
        if (app()->environment() !== 'testing') {
            throw new \Exception('Refusing to run tests outside testing environment.');
        }

        $defaultConn = (string) config('database.default');
        $primaryDb = (string) config("database.connections.{$defaultConn}.database");
        $primaryHost = strtolower((string) config("database.connections.{$defaultConn}.host", ''));

        $isIsolatedSqlite = $defaultConn === 'sqlite' && $primaryDb === ':memory:';
        $isIsolatedLocalMysql = $defaultConn === 'mysql'
            && preg_match('/^[a-zA-Z0-9_]+_(test|cek)$/', $primaryDb) === 1
            && ! in_array($primaryDb, ['bigsirs_dev', 'simrs_legacy', 'simrs_legacy_full', 'simrs_legacy_restored', 'mysql', 'information_schema', 'performance_schema', 'sys'], true)
            && in_array($primaryHost, ['127.0.0.1', 'localhost', '::1', 'mysql57'], true);

        if (! $isIsolatedSqlite && ! $isIsolatedLocalMysql) {
            throw new \Exception(
                "Refusing to run tests against non-isolated primary database [{$defaultConn}:{$primaryDb}@{$primaryHost}]."
            );
        }

        $legacyConn = (string) config('database.connections.legacy.driver', config('database.default'));
        $legacyDb = (string) config('database.connections.legacy.database');
        $legacyHost = strtolower((string) config('database.connections.legacy.host', ''));

        if ($legacyDb === 'simrs_legacy_full' || $legacyDb === 'simrs_legacy_restored' || $legacyDb === 'simrs_legacy' || $legacyDb === 'bigsirs_dev') {
            throw new \Exception("Refusing to run tests against production-like legacy database {$legacyDb}.");
        }

        $isSafeLegacyMysql = $legacyConn === 'mysql'
            && $legacyDb !== $primaryDb
            && preg_match('/^[a-zA-Z0-9_]+_(test|cek)$/', $legacyDb) === 1
            && in_array($legacyHost, ['127.0.0.1', 'localhost', '::1', 'mysql57'], true);

        if ($legacyDb !== 'simrs_legacy_test' && $legacyDb !== ':memory:' && ! $isSafeLegacyMysql) {
            throw new \Exception('Refusing destructive legacy test outside simrs_legacy_test or :memory:.');
        }
    }
}
