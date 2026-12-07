<?php

namespace App\Support;

use App\Models\Personnel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data reconciliation after a migration or import (TOR IV data migration, docs/DATA_MIGRATION.md).
 * Read-only: compares the personnel master with the member accounts, the SOI and the org tree and
 * counts what does not agree. Each check names the tool that fixes it; nothing is changed here.
 * Lists hold serial numbers only (no names).
 */
class Reconciliation
{
    /**
     * @return list<array{key:string, label:string, level:string, count:int, serials:list<string>, fix:string}>
     *   level: error (records disagree and must be fixed), warning (to review), info (expected, for the record)
     */
    public static function run(): array
    {
        $checks = [];
        $add = function (string $key, string $label, string $level, iterable $serials, string $fix) use (&$checks) {
            $list = collect($serials)->map(fn ($s) => (string) $s)->filter()->unique()->sort()->values();
            $checks[] = ['key' => $key, 'label' => $label, 'level' => $level, 'count' => $list->count(), 'serials' => $list->all(), 'fix' => $fix];
        };
        $has = fn (string ...$tables) => collect($tables)->every(fn ($t) => Schema::hasTable($t));
        if (!$has('personnel', 'personnel_assignments', 'users')) {
            return [];
        }
        $norm = fn ($s) => Personnel::normalizeSerial($s);

        $approved = DB::table('users')->whereNotNull('serial_number')->where('serial_number', '<>', '')
            ->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['approved'])->pluck('serial_number')->map($norm);
        $master = Personnel::query()->get(['id', 'serial_number', 'service_status', 'rank_id']);
        $masterSerials = $master->map(fn ($p) => $norm($p->serial_number));

        // 1. duplicates
        $add('duplicate_accounts', 'Serial numbers held by more than one approved account', 'error',
            $approved->countBy()->filter(fn ($n) => $n > 1)->keys(), 'Keep one account per serial (User::serialTaken); deactivate the others after checking with HR');
        $add('duplicate_personnel', 'Serial numbers with more than one personnel record (after trimming and upper-casing)', 'error',
            $masterSerials->countBy()->filter(fn ($n) => $n > 1)->keys(), 'Merge by hand: the serial number is the join key');

        // 2. accounts vs master
        $add('accounts_without_personnel', 'Approved accounts with no personnel record', 'error',
            $approved->diff($masterSerials), 'php artisan pcg:personnel-sync (dry run, then --apply)');
        $add('personnel_without_account', 'Personnel records with no approved account', 'info',
            $masterSerials->diff($approved), 'Expected for people who have not registered yet');

        // 3. assignments
        $open = DB::table('personnel_assignments')->whereNull('end_date')->get(['personnel_id', 'org_unit_id']);
        $openCount = $open->countBy('personnel_id');
        $byId = $master->keyBy('id');
        $serialOf = fn ($id) => isset($byId[$id]) ? $norm($byId[$id]->serial_number) : '#' . $id;
        $active = fn ($p) => !in_array(strtolower((string) $p->service_status), ['retired', 'separated'], true);
        $add('active_without_assignment', 'Active personnel with no current assignment', 'warning',
            $master->filter(fn ($p) => $active($p) && !isset($openCount[$p->id]))->map(fn ($p) => $norm($p->serial_number)),
            'Record an assignment on the personnel page (or /admin/unit-check)');
        $add('several_open_assignments', 'Personnel with more than one current assignment', 'error',
            $openCount->filter(fn ($n) => $n > 1)->keys()->map($serialOf), 'End the wrong one with a transfer; history is never edited');
        if (Schema::hasTable('org_units')) {
            $units = DB::table('org_units')->get(['id', 'is_active'])->keyBy('id');
            $add('assignment_unknown_unit', 'Current assignments to a unit that does not exist', 'error',
                $open->filter(fn ($a) => !isset($units[$a->org_unit_id]))->pluck('personnel_id')->map($serialOf), 'Import the missing unit (pcg:import-org-units) or transfer the person');
            $add('assignment_inactive_unit', 'Current assignments to an inactive unit', 'warning',
                $open->filter(fn ($a) => isset($units[$a->org_unit_id]) && !$units[$a->org_unit_id]->is_active)->pluck('personnel_id')->map($serialOf), 'Transfer the person to an active unit');
        }

        // 4. ranks and sign-up units
        if (Schema::hasTable('ranks')) {
            $add('rank_differs', 'Account or SOI rank differs from the personnel master', 'warning',
                RankSync::differences()->pluck('serial_number')->map($norm), 'php artisan pcg:rank-sync (dry run, then --apply)');
            $add('personnel_without_rank', 'Personnel records with no rank', 'warning',
                $master->filter(fn ($p) => $p->rank_id === null)->map(fn ($p) => $norm($p->serial_number)),
                'Record the rank with a promotion entry (rank changes only through promotions)');
        }
        if (Schema::hasTable('org_units')) {
            $mm = UnitMismatch::rows(null);
            $add('unit_mismatch', 'Sign-up unit (users.mother_unit) differs from the current assignment', 'warning',
                $mm->whereIn('state', ['mismatch', 'unknown_unit', 'no_mother_unit'])->pluck('serial_number')->map($norm), '/admin/unit-check');
        }

        // 5. status vs separation records
        if (Schema::hasTable('personnel_separations')) {
            $sep = DB::table('personnel_separations')->whereNull('reversed_at')->pluck('personnel_id')->flip();
            $add('separated_without_record', 'Retired or separated status with no separation record', 'warning',
                $master->filter(fn ($p) => !$active($p) && !isset($sep[$p->id]))->map(fn ($p) => $norm($p->serial_number)),
                'Record the separation with its order on the personnel page');
            $add('record_but_active', 'Separation recorded but the status is still active', 'error',
                $master->filter(fn ($p) => $active($p) && isset($sep[$p->id]))->map(fn ($p) => $norm($p->serial_number)),
                'Reverse the separation if it was a mistake, or check the status');
        }

        // 6. member records with no account (orphans left by deleted or renamed accounts)
        $accountSerials = DB::table('users')->whereNotNull('serial_number')->pluck('serial_number')->map($norm)->flip();
        foreach (['reinlist_basic_info' => 'SOI basic information', 'personnel_data' => 'Required documents', 'personnel_201_files' => '201 files'] as $t => $label) {
            if (Schema::hasTable($t) && Schema::hasColumn($t, 'serial_number')) {
                $add('orphan_' . $t, $label . ' rows whose serial number has no account', 'warning',
                    DB::table($t)->whereNotNull('serial_number')->where('serial_number', '<>', '')->pluck('serial_number')->map($norm)->reject(fn ($s) => isset($accountSerials[$s])),
                    'Check the serial number with the member; pcg:rename-person or correct the account');
            }
        }

        return $checks;
    }
}
