<?php

namespace App\Console\Commands;

use App\Support\DbEncryption;
use Illuminate\Console\Command;

/**
 * Encrypts the HRMIS database tables at rest (docs/DB_ENCRYPTION.md).
 *   php artisan pcg:db-encryption status
 *   php artisan pcg:db-encryption apply            # dry run: lists the tables
 *   php artisan pcg:db-encryption apply --apply    # back up first; tables are rebuilt and locked while it runs
 *   php artisan pcg:db-encryption apply --apply --if-enabled   # releases: quietly does nothing until it is set up
 * Never decrypts, never drops anything. Needs the MariaDB key plugin (deploy/db-encryption.sh)
 * and PCG_DB_ENCRYPTION_KEY_ID in .env (2 for live, 3 for staging).
 */
class DbEncryptionCommand extends Command
{
    protected $signature = 'pcg:db-encryption {action=status : status|apply} {--apply : Really encrypt (otherwise a dry run)} {--if-enabled : Do nothing, successfully, until the key id and plugin are set up}';

    protected $description = 'Encrypt the HRMIS tables at rest with this instance\'s MariaDB key (dry run by default)';

    public function handle()
    {
        $key = DbEncryption::keyId();
        $supported = DbEncryption::supported();

        if ($this->option('if-enabled') && (!$key || !$supported)) {
            return self::SUCCESS;
        }

        $this->line('Database: ' . \DB::connection()->getDatabaseName() . ' | key plugin: ' . ($supported ? 'active' : 'NOT loaded')
            . ' | key id: ' . ($key ?? 'not set (PCG_DB_ENCRYPTION_KEY_ID)'));
        $tables = DbEncryption::tables();
        $pending = $key ? DbEncryption::pending() : array_filter($tables, fn ($t) => !$t['encrypted']);
        $this->line(count($tables) - count($pending) . ' of ' . count($tables) . ' tables encrypted' . ($key ? " with key $key" : '') . '.');

        if ($this->argument('action') === 'status') {
            foreach ($pending as $t) {
                $this->line('  not encrypted' . ($t['encrypted'] ? ' with this key (key ' . $t['key_id'] . ')' : '') . ': ' . $t['table'] . ($t['engine'] !== 'InnoDB' ? ' (' . $t['engine'] . ', cannot be encrypted)' : ''));
            }

            return $pending ? self::FAILURE : self::SUCCESS;
        }

        if ($this->argument('action') !== 'apply') {
            $this->error('Unknown action. Use status or apply.');

            return self::INVALID;
        }
        if (!$supported || !$key) {
            $this->error('Not ready: load the MariaDB key plugin (deploy/db-encryption.sh) and set PCG_DB_ENCRYPTION_KEY_ID first. Nothing was changed.');

            return self::FAILURE;
        }
        if (!$pending) {
            $this->info('Nothing to do.');

            return self::SUCCESS;
        }
        if (!$this->option('apply')) {
            foreach ($pending as $t) {
                $this->line('  would encrypt: ' . $t['table']);
            }
            $this->comment('Dry run. Back up first, then run again with --apply (each table is locked while it is rebuilt).');

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($pending as $t) {
            try {
                $s = microtime(true);
                DbEncryption::encrypt($t['table']);
                $this->line(sprintf('  encrypted %s (%.1fs)', $t['table'], microtime(true) - $s));
            } catch (\Throwable $e) {
                $failed++;
                $this->error('  ' . $t['table'] . ': ' . ($e instanceof \Illuminate\Database\QueryException ? \App\Support\DbError::reason($e) : class_basename($e)));
            }
        }
        \Log::channel('audit')->info('db_encryption.applied', ['tables' => count($pending) - $failed, 'failed' => $failed, 'key_id' => $key]);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
