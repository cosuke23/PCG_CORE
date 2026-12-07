<?php

namespace App\Console\Commands;

use App\Support\Reconciliation;
use Illuminate\Console\Command;

/**
 * Read-only reconciliation report (docs/DATA_MIGRATION.md): run it before and after every import or
 * migration step and keep the output with the migration record. Exit code 1 with --fail-on-error when
 * any "error" check finds records, so a script can stop.
 */
class Reconcile extends Command
{
    protected $signature = 'pcg:reconcile {--details : list the serial numbers (up to 25 per check)} {--json : machine-readable output} {--fail-on-error : exit 1 when an error-level check finds records}';

    protected $description = 'Compare the personnel master with accounts, SOI and units after a migration (read-only, serial numbers only)';

    public function handle(): int
    {
        $checks = Reconciliation::run();
        if ($checks === []) {
            $this->error('The personnel tables are not there yet: run php artisan migrate first.');

            return self::FAILURE;
        }
        $errors = collect($checks)->where('level', 'error')->sum('count');
        if ($this->option('json')) {
            $this->line(json_encode(['generated_at' => now('Asia/Manila')->toIso8601String(), 'checks' => array_map(function ($c) {
                $c['serials'] = $this->option('details') ? $c['serials'] : [];

                return $c;
            }, $checks)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->table(['Check', 'Level', 'Found', 'How to fix'], array_map(fn ($c) => [$c['label'], $c['level'], $c['count'], $c['fix']], $checks));
            if ($this->option('details')) {
                foreach ($checks as $c) {
                    if ($c['count'] > 0 && $c['level'] !== 'info') {
                        $this->line($c['label'] . ': ' . implode(', ', array_slice($c['serials'], 0, 25)) . ($c['count'] > 25 ? ' … (' . ($c['count'] - 25) . ' more)' : ''));
                    }
                }
            }
            $this->line('Read-only: nothing was changed. ' . ($errors ? $errors . ' record(s) in error-level checks need fixing.' : 'No error-level differences.'));
        }

        return $this->option('fail-on-error') && $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
