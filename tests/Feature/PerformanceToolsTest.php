<?php

namespace Tests\Feature;

use App\Models\OrgUnit;
use App\Models\Personnel;
use App\Models\PersonnelAssignment;
use App\Models\Rank;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** docs/PERFORMANCE.md tools and the openAssignment filter (fix for the quadratic latestOfMany subquery). */
class PerformanceToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_perf_db_runs_and_leaves_no_table_behind()
    {
        $this->artisan('pcg:perf-db', ['--transactions' => 10, '--reads' => 5])
            ->expectsOutputToContain('Write transaction')->assertSuccessful();
        $this->assertFalse(Schema::hasTable('perf_probe'));
    }

    public function test_open_assignment_filters_the_same_people_as_current_assignment()
    {
        $mepcom = OrgUnit::where('code', 'MEPCOM')->first();
        $mssc = OrgUnit::where('code', 'MSSC')->first();
        $rank = Rank::where('code', 'PO2')->value('id');
        $mk = fn ($s) => Personnel::create(['serial_number' => $s, 'full_name' => $s, 'rank_id' => $rank, 'classification' => 'non_officer']);

        $moved = $mk('MOVED');      // MEPCOM, then MSSC now
        PersonnelAssignment::create(['personnel_id' => $moved->id, 'org_unit_id' => $mepcom->id, 'start_date' => '2020-01-01', 'end_date' => '2023-12-31']);
        PersonnelAssignment::create(['personnel_id' => $moved->id, 'org_unit_id' => $mssc->id, 'start_date' => '2024-01-01']);
        $stayed = $mk('STAYED');
        PersonnelAssignment::create(['personnel_id' => $stayed->id, 'org_unit_id' => $mepcom->id, 'start_date' => '2021-01-01']);
        $left = $mk('LEFT');        // assignment ended, none open
        PersonnelAssignment::create(['personnel_id' => $left->id, 'org_unit_id' => $mepcom->id, 'start_date' => '2019-01-01', 'end_date' => '2022-01-01']);
        $mk('NEVER');

        foreach ([[$mepcom->id], [$mssc->id], [$mepcom->id, $mssc->id]] as $units) {
            $old = Personnel::whereHas('currentAssignment', fn ($a) => $a->whereIn('org_unit_id', $units))->orderBy('serial_number')->pluck('serial_number')->all();
            $new = Personnel::whereHas('openAssignment', fn ($a) => $a->whereIn('org_unit_id', $units))->orderBy('serial_number')->pluck('serial_number')->all();
            $this->assertSame($old, $new);
        }
        $this->assertSame(['STAYED'], Personnel::whereHas('openAssignment', fn ($a) => $a->where('org_unit_id', $mepcom->id))->pluck('serial_number')->all());
        $this->assertSame(['LEFT', 'NEVER'], Personnel::whereDoesntHave('openAssignment')->orderBy('serial_number')->pluck('serial_number')->all());
    }

    public function test_db_encryption_reports_not_ready_off_mariadb()
    {
        $this->assertFalse(\App\Support\DbEncryption::supported());
        $this->artisan('pcg:db-encryption', ['action' => 'apply', '--apply' => true, '--if-enabled' => true])->assertSuccessful();
        $this->artisan('pcg:db-encryption', ['action' => 'apply', '--apply' => true])->assertFailed();
    }
}
