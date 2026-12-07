<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Database transaction timing for the performance targets (docs/PERFORMANCE.md).
 * Writes go only to a TEMPORARY table that exists for this connection and is
 * gone when the command ends; real tables are only read (counts and the
 * queries behind the busiest pages), never changed. Safe on production.
 */
class PerfDb extends Command
{
    protected $signature = 'pcg:perf-db {--transactions=500 : Write transactions to time} {--reads=50 : Times each read query runs}';

    protected $description = 'Time database transactions (temporary table only) and the main read queries';

    public function handle()
    {
        $n = max(10, (int) $this->option('transactions'));
        $reads = max(5, (int) $this->option('reads'));
        $driver = DB::connection()->getDriverName();

        // a transaction like a typical save: insert a row, update it, read it back by key
        DB::statement($driver === 'sqlite'
            ? 'CREATE TEMPORARY TABLE perf_probe (id INTEGER PRIMARY KEY AUTOINCREMENT, serial_number VARCHAR(30), status VARCHAR(20), payload TEXT, created_at DATETIME)'
            : 'CREATE TEMPORARY TABLE perf_probe (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, serial_number VARCHAR(30), status VARCHAR(20), payload TEXT, created_at DATETIME, INDEX (serial_number)) ENGINE=InnoDB');
        $times = [];
        $t0 = microtime(true);
        for ($i = 0; $i < $n; $i++) {
            $s = microtime(true);
            DB::transaction(function () use ($i) {
                $id = DB::table('perf_probe')->insertGetId(['serial_number' => 'PERF-' . $i, 'status' => 'pending', 'payload' => str_repeat('x', 500), 'created_at' => now()]);
                DB::table('perf_probe')->where('id', $id)->update(['status' => 'approved']);
                DB::table('perf_probe')->where('serial_number', 'PERF-' . $i)->first();
            });
            $times[] = (microtime(true) - $s) * 1000;
        }
        $wall = microtime(true) - $t0;
        DB::statement($driver === 'sqlite' ? 'DROP TABLE IF EXISTS temp.perf_probe' : 'DROP TEMPORARY TABLE IF EXISTS perf_probe');

        $rows = [['Write transaction (insert, update, read back)', $n, ...$this->stats($times), round($n / $wall, 1)]];

        foreach ($this->readQueries() as $label => $query) {
            $t = [];
            for ($i = 0; $i < $reads; $i++) {
                $s = microtime(true);
                $query();
                $t[] = (microtime(true) - $s) * 1000;
            }
            $rows[] = [$label, $reads, ...$this->stats($t), null];
        }

        $this->line('Database: ' . DB::connection()->getDatabaseName() . ' (' . $driver . '), ' . now()->toDateTimeString());
        $this->table(['Operation', 'Runs', 'p50 ms', 'p95 ms', 'max ms', 'Per second'], $rows);

        return self::SUCCESS;
    }

    /** @return array<string, callable> read-only queries behind the busiest pages */
    private function readQueries(): array
    {
        $q = [];
        if (Schema::hasTable('personnel') && Schema::hasTable('personnel_assignments')) {
            $q['Personnel list page (25 with rank and unit)'] = fn () => \App\Models\Personnel::with(['rank', 'currentAssignment.orgUnit'])->orderBy('full_name')->limit(25)->get();
            $q['Strength by unit (all active)'] = fn () => DB::table('personnel_assignments as a')->join('personnel as p', 'p.id', '=', 'a.personnel_id')
                ->whereNull('a.end_date')->selectRaw('a.org_unit_id, count(*) as n')->groupBy('a.org_unit_id')->get();
        }
        if (\App\Support\Positions::ready()) {
            $q['Manpower complement'] = fn () => \App\Support\Positions::complement(null);
        }
        if (Schema::hasTable('admin_audit_logs')) {
            $q['Audit log, latest 50'] = fn () => DB::table('admin_audit_logs')->orderByDesc('id')->limit(50)->get();
        }
        if (Schema::hasTable('users')) {
            $q['Member account by serial number'] = fn () => DB::table('users')->where('serial_number', 'PERF-NONE')->first();
        }

        return $q;
    }

    private function stats(array $t): array
    {
        sort($t);
        $p = fn ($x) => round($t[min(count($t) - 1, (int) ceil($x / 100 * count($t)) - 1)], 1);

        return [$p(50), $p(95), round(end($t), 1)];
    }
}
