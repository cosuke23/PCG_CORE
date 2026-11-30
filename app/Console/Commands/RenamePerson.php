<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Change one person's name everywhere it is kept for their serial number: the
 * personnel master, HR's registration record, the member account, the SOI (basic
 * information) and the MEPTDI student list (owner request 2026-11-30). Dependents'
 * names and issued service certificates are not touched. Dry run by default.
 *
 *   php artisan pcg:rename-person 070805 --first=Juan --last="Dela Cruz"
 *   php artisan pcg:rename-person 070805 --first=Juan --last="Dela Cruz" --apply
 */
class RenamePerson extends Command
{
    protected $signature = 'pcg:rename-person
        {serial : Serial number of the person}
        {--first= : First name}
        {--last= : Last name}
        {--middle= : Middle name (left out = no middle name)}
        {--suffix= : Suffix such as Jr. (left out = none)}
        {--reason= : Why (kept in the audit log)}
        {--apply : Make the change (without it nothing is changed)}';

    protected $description = 'Change one person\'s name in the personnel master, registration, account, SOI and student list (dry run by default)';

    public function handle(): int
    {
        $serial = trim((string) $this->argument('serial'));
        $first = trim((string) $this->option('first'));
        $last = trim((string) $this->option('last'));
        if ($serial === '' || $first === '' || $last === '') {
            $this->error('Give the serial number, --first and --last.');
            return self::FAILURE;
        }
        $middle = trim((string) $this->option('middle')) ?: null;
        $suffix = trim((string) $this->option('suffix')) ?: null;
        $full = trim(preg_replace('/\s+/', ' ', implode(' ', [$first, $middle, $last, $suffix])));

        // table => [column => new value]
        $targets = [
            'personnel' => ['first_name' => $first, 'middle_name' => $middle, 'last_name' => $last, 'suffix' => $suffix, 'full_name' => $full],
            'personnel_registrations' => ['first_name' => $first, 'middle_name' => $middle, 'last_name' => $last, 'suffix' => $suffix],
            'users' => ['name' => $full],
            'reinlist_basic_info' => ['first_name' => $first, 'middle_name' => $middle, 'last_name' => $last, 'extension_name' => $suffix],
            'course_students' => ['full_name' => $full],
        ];

        $plan = [];
        foreach ($targets as $table => $values) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'serial_number')) {
                continue;
            }
            $values = array_filter($values, fn ($v, $col) => Schema::hasColumn($table, $col), ARRAY_FILTER_USE_BOTH);
            $rows = DB::table($table)->where('serial_number', $serial)->get(array_merge(['id'], array_keys($values)));
            foreach ($rows as $row) {
                $now = implode(' / ', array_map(fn ($c) => $row->$c ?? '-', array_keys($values)));
                $plan[] = [$table, $row->id, $now, implode(' / ', array_map(fn ($v) => $v ?? '-', $values))];
            }
            $targets[$table] = $values;
        }

        if (!$plan) {
            $this->warn("No record has serial number {$serial}.");
            return self::FAILURE;
        }
        $this->table(['Table', 'Row', 'Now', 'After'], $plan);

        if (!$this->option('apply')) {
            $this->line('Dry run: nothing was changed. Run again with --apply to rename these ' . count($plan) . ' rows.');
            return self::SUCCESS;
        }

        $changed = [];
        DB::transaction(function () use ($targets, $serial, &$changed) {
            foreach ($targets as $table => $values) {
                if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'serial_number')) {
                    continue;
                }
                if (Schema::hasColumn($table, 'updated_at')) {
                    $values['updated_at'] = now();
                }
                $changed[$table] = DB::table($table)->where('serial_number', $serial)->update($values);
            }
        });
        // ids and counts only, no names (CLAUDE.md: no personal details in logs)
        Log::channel('audit')->info('pcg:rename-person applied', ['serial_number' => $serial, 'rows' => $changed, 'reason' => (string) $this->option('reason')]);
        $this->info('Renamed in ' . array_sum($changed) . ' rows.');
        return self::SUCCESS;
    }
}
