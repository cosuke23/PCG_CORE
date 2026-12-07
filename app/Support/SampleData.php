<?php

namespace App\Support;

/**
 * Where sample data may be written: a local *_dev database, or the staging copy
 * on the server (APP_ENV=staging and a database ending in _staging, deploy/README.md).
 * Never the real database (TOR V5: no real personnel data outside production, and
 * no sample data inside it).
 */
class SampleData
{
    public static function allowed(string $database): bool
    {
        return (app()->environment('local') && str_ends_with($database, '_dev'))
            || (app()->environment('staging') && str_ends_with($database, '_staging'));
    }

    /** Staging is reachable on the tailnet: no published passwords or authenticator keys there. */
    public static function isStaging(): bool
    {
        return app()->environment('staging');
    }
}
