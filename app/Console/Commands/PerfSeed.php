<?php

namespace App\Console\Commands;

use App\Models\OrgUnit;
use App\Models\Rank;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Synthetic volume for load tests (docs/PERFORMANCE.md): personnel, assignments,
 * promotions, member accounts and audit rows, all with serials starting "PERF-".
 * Refuses unless APP_ENV=local and the database name ends in "_dev", like pcg:dev-seed.
 */
class PerfSeed extends Command
{
    protected $signature = 'pcg:perf-seed {--personnel=30000} {--audit=200000}';

    protected $description = 'Add synthetic volume to a *_dev database for load tests (never the real pcg_core)';

    public function handle()
    {
        $database = DB::connection()->getDatabaseName();
        if (!\App\Support\SampleData::allowed($database)) {
            $this->error("Refusing to seed '$database': requires APP_ENV=local and a database name ending in _dev (or APP_ENV=staging and _staging).");

            return self::FAILURE;
        }

        $n = (int) $this->option('personnel');
        $units = OrgUnit::where('is_active', true)->pluck('id')->all();
        $ranks = Rank::query()->get(['id', 'classification'])->groupBy('classification');
        $first = ['Juan', 'Maria', 'Jose', 'Ana', 'Pedro', 'Rosa', 'Mark', 'Joy', 'Paolo', 'Liza'];
        $last = ['Santos', 'Reyes', 'Cruz', 'Bautista', 'Garcia', 'Mendoza', 'Torres', 'Flores', 'Ramos', 'Aquino'];
        $now = now();
        $start = (int) DB::table('personnel')->where('serial_number', 'like', 'PERF-%')->count();

        $bar = $this->output->createProgressBar($n);
        for ($i = $start; $i < $start + $n; $i += 1000) {
            $batch = [];
            for ($j = $i; $j < min($i + 1000, $start + $n); $j++) {
                $cls = $j % 10 === 0 ? 'officer' : 'non_officer';
                $f = $first[$j % 10];
                $l = $last[intdiv($j, 10) % 10];
                $batch[] = ['serial_number' => sprintf('PERF-%06d', $j), 'first_name' => $f, 'last_name' => $l, 'full_name' => "$f $l",
                    'classification' => $cls, 'rank_id' => $ranks[$cls]->random()->id, 'rank_date' => '2022-01-01',
                    'date_of_birth' => sprintf('19%02d-%02d-15', 70 + $j % 30, 1 + $j % 12), 'date_entered_service' => '2015-06-01',
                    'service_status' => 'active', 'source' => 'perf-seed', 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('personnel')->insert($batch);
            $ids = DB::table('personnel')->whereIn('serial_number', array_column($batch, 'serial_number'))->pluck('id', 'serial_number');
            $assign = $promo = $users = [];
            foreach ($ids as $serial => $id) {
                $assign[] = ['personnel_id' => $id, 'org_unit_id' => $units[$id % count($units)], 'start_date' => '2020-01-01', 'end_date' => '2023-12-31', 'created_at' => $now, 'updated_at' => $now];
                $assign[] = ['personnel_id' => $id, 'org_unit_id' => $units[($id * 7) % count($units)], 'start_date' => '2024-01-01', 'end_date' => null, 'created_at' => $now, 'updated_at' => $now];
                $promo[] = ['personnel_id' => $id, 'to_rank_id' => $ranks['non_officer']->random()->id, 'effective_date' => '2022-01-01', 'created_at' => $now, 'updated_at' => $now];
                $users[] = ['name' => 'Perf ' . $serial, 'email' => strtolower($serial) . '@perf.invalid', 'password' => '!', 'serial_number' => $serial,
                    'status' => 'Approved', 'registration_type' => 'non_officer', 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('personnel_assignments')->insert($assign);
            DB::table('promotions')->insert($promo);
            $keep = array_flip(array_keys(\App\Support\TableColumns::fit('users', $users[0], true)));
            DB::table('users')->insert(array_map(fn ($u) => array_intersect_key($u, $keep), $users));
            $bar->advance(count($batch));
        }
        $bar->finish();
        $this->newLine();

        $audit = (int) $this->option('audit');
        for ($i = 0; $i < $audit; $i += 5000) {
            $rows = [];
            for ($j = 0; $j < min(5000, $audit - $i); $j++) {
                $rows[] = ['admin_email' => 'perf@perf.invalid', 'action' => 'perf.view', 'method' => 'GET', 'subject' => 'PERF', 'status' => 200, 'created_at' => $now];
            }
            DB::table('admin_audit_logs')->insert($rows);
        }

        $this->info("Added $n personnel (two assignments and a promotion each, plus a member account) and $audit audit rows to $database.");

        return self::SUCCESS;
    }
}
