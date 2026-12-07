<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * MariaDB data-at-rest encryption for the HRMIS tables (TOR V5 IV, docs/DB_ENCRYPTION.md).
 * The server loads the file_key_management plugin (deploy/db-encryption.sh, a shared
 * change the server owner approves); this class encrypts this database's tables with
 * its own key id (live and staging use different keys) and reports what is left.
 */
class DbEncryption
{
    public static function keyId(): ?int
    {
        $id = config('pcg.db_encryption_key_id');

        return $id ? (int) $id : null;
    }

    public static function supported(): bool
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return false;
        }
        try {
            return DB::table('information_schema.plugins')->where('plugin_name', 'file_key_management')
                ->where('plugin_status', 'ACTIVE')->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** @return array<int, array{table:string, encrypted:bool, key_id:?int, engine:?string}> */
    public static function tables(): array
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return [];
        }
        $db = DB::connection()->getDatabaseName();
        $rows = DB::table('information_schema.tables')->where('table_schema', $db)->where('table_type', 'BASE TABLE')
            ->orderBy('table_name')->get(['table_name as name', 'engine', 'create_options as options']);

        return $rows->map(function ($r) {
            $opts = (string) $r->options;
            preg_match('/`?encryption_key_id`?=(\d+)/i', $opts, $m);

            return ['table' => $r->name, 'engine' => $r->engine,
                'encrypted' => (bool) preg_match('/`?encrypted`?=.?yes/i', $opts), 'key_id' => isset($m[1]) ? (int) $m[1] : null];
        })->all();
    }

    /** Tables not yet encrypted with this instance's key. */
    public static function pending(): array
    {
        $key = self::keyId();

        return array_values(array_filter(self::tables(), fn ($t) => strtolower((string) $t['engine']) === 'innodb'
            && (!$t['encrypted'] || $t['key_id'] !== $key)));
    }

    /** Rebuilds one table encrypted with this instance's key (locks the table while it runs). */
    public static function encrypt(string $table): void
    {
        $key = self::keyId();
        if (!$key || !preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            throw new \InvalidArgumentException('No key id configured or invalid table name.');
        }
        DB::statement("ALTER TABLE `{$table}` ENCRYPTED=YES ENCRYPTION_KEY_ID={$key}");
    }
}
