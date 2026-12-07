<?php

namespace Tests\Feature;

use App\Models\OrgUnit;
use App\Models\Personnel;
use App\Models\PersonnelAssignment;
use App\Models\Rank;
use App\Support\Positions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Retirement and separation records (TOR V5 1.2, owner request 2026-12-07).
 */
class SeparationsTest extends TestCase
{
    use RefreshDatabase;

    private OrgUnit $mepcom;
    private OrgUnit $mssc;
    private OrgUnit $meplef;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $t) {
                $t->id(); $t->string('name'); $t->string('email'); $t->string('password');
                $t->string('rank')->nullable(); $t->string('serial_number')->nullable(); $t->string('registration_type')->nullable();
                $t->string('mother_unit')->nullable(); $t->string('status')->nullable(); $t->timestamps();
            });
        }

        $this->mepcom = OrgUnit::where('code', 'MEPCOM')->first();
        $this->mssc = OrgUnit::where('code', 'MSSC')->first();
        $this->meplef = OrgUnit::create(['parent_id' => $this->mepcom->id, 'code' => 'MEPLEF', 'name' => 'MEPLEF', 'type' => 'unit']);
    }

    private function hr(?OrgUnit $scope = null, string $role = 'hr_admin'): array
    {
        return ['admin_logged_in' => true, 'admin_role' => $role] + ($scope ? ['admin_org_unit_id' => $scope->id] : []);
    }

    private function person(string $serial, OrgUnit $unit, string $name = 'Juan Dela Cruz', ?string $dob = null): Personnel
    {
        $p = Personnel::create(['serial_number' => $serial, 'full_name' => $name, 'rank_id' => Rank::where('code', 'PO2')->value('id'),
            'classification' => 'non_officer', 'date_of_birth' => $dob]);
        PersonnelAssignment::create(['personnel_id' => $p->id, 'org_unit_id' => $unit->id, 'start_date' => '2020-01-01']);

        return $p;
    }

    private function separate(Personnel $p, array $overrides = [], ?OrgUnit $scope = null)
    {
        return $this->withSession($this->hr($scope))->post("/admin/personnel/{$p->id}/separation", $overrides + [
            'type' => 'retirement', 'effective_date' => '2026-06-30', 'order_reference' => 'GO 123',
        ]);
    }

    public function test_recording_a_retirement_ends_the_assignment_and_position_and_sets_the_status()
    {
        $p = $this->person('MEP-1', $this->meplef);
        $pos = DB::table('positions')->insertGetId(['org_unit_id' => $this->meplef->id, 'title' => 'Ops', 'source_reference' => 'T/O', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        Positions::fill($pos, $p->id, '2021-01-01', null, null);

        $this->separate($p)->assertSessionHasNoErrors()->assertRedirect("/admin/personnel/{$p->id}");

        $p->refresh();
        $this->assertSame('retired', $p->service_status);
        $this->assertSame('2026-06-30', PersonnelAssignment::where('personnel_id', $p->id)->first()->end_date->toDateString());
        $this->assertSame('2026-06-30', DB::table('position_holders')->value('end_date'));
        $row = DB::table('personnel_separations')->first();
        $this->assertSame($this->meplef->id, (int) $row->org_unit_id);
        $this->assertTrue(DB::table('admin_audit_logs')->where('action', 'personnel.separated')->exists());
    }

    public function test_a_separation_needs_an_order_and_a_date_that_has_come()
    {
        $p = $this->person('MEP-1', $this->meplef);

        $this->separate($p, ['order_reference' => ''])->assertSessionHasErrors('order_reference');
        $this->separate($p, ['effective_date' => now('Asia/Manila')->addDay()->toDateString()])->assertSessionHasErrors('effective_date');
        $this->separate($p, ['effective_date' => '2019-12-31'])->assertSessionHasErrors('effective_date'); // before the assignment
        $this->separate($p, ['type' => 'promotion'])->assertSessionHasErrors('type');

        $this->assertSame(0, DB::table('personnel_separations')->count());
        $this->assertSame('active', $p->fresh()->service_status);
    }

    public function test_only_one_open_separation_and_reversal_reactivates()
    {
        $p = $this->person('MEP-1', $this->meplef);
        $this->separate($p, ['type' => 'resignation'])->assertSessionHasNoErrors();
        $this->assertSame('separated', $p->fresh()->service_status);
        $this->separate($p)->assertSessionHasErrors('type');

        $id = DB::table('personnel_separations')->value('id');
        $this->withSession($this->hr())->post("/admin/separations/{$id}/reverse", [])->assertSessionHasErrors('reverse_reason');
        $this->withSession($this->hr())->post("/admin/separations/{$id}/reverse", ['reverse_reason' => 'Wrong person'])->assertSessionHasNoErrors();

        $this->assertSame('active', $p->fresh()->service_status);
        $this->assertNotNull(DB::table('personnel_separations')->value('reversed_at')); // kept, not deleted
        $this->assertSame(1, DB::table('personnel_separations')->count());
    }

    public function test_the_status_cannot_be_edited_away_from_retired()
    {
        $p = $this->person('MEP-1', $this->meplef);
        $this->separate($p)->assertSessionHasNoErrors();

        $this->withSession($this->hr())->post("/admin/personnel/{$p->id}", [
            'last_name' => 'Dela Cruz', 'first_name' => 'Juan', 'service_status' => 'active', 'change_reason' => 'test',
        ])->assertSessionHasErrors('service_status');
        $this->assertSame('retired', $p->fresh()->service_status);
    }

    public function test_attrition_and_records_follow_the_admin_scope()
    {
        $ours = $this->person('MEP-1', $this->meplef, 'Ana Ours');
        $theirs = $this->person('MSS-1', $this->mssc, 'Ben Theirs');
        $this->separate($ours)->assertSessionHasNoErrors();
        $this->separate($theirs, ['type' => 'discharge'])->assertSessionHasNoErrors();

        $this->withSession($this->hr($this->mepcom))->get('/admin/separations?year=2026')->assertOk()
            ->assertSee('Ana Ours')->assertDontSee('Ben Theirs');
        $theirsId = DB::table('personnel_separations')->where('personnel_id', $theirs->id)->value('id');
        $this->withSession($this->hr($this->mepcom))->post("/admin/separations/{$theirsId}/reverse", ['reverse_reason' => 'x'])->assertNotFound();
        // a scoped admin cannot separate someone outside their scope
        $other = $this->person('MSS-2', $this->mssc);
        $this->separate($other, [], $this->mepcom)->assertNotFound();

        $this->flushSession();
        $this->withSession($this->hr())->get('/admin/separations')->assertOk()->assertSee('Ana Ours')->assertSee('Ben Theirs');
    }

    public function test_upcoming_retirements_need_the_configured_age()
    {
        $this->person('MEP-1', $this->meplef, 'Old Timer', now('Asia/Manila')->subYears(56)->addMonths(3)->toDateString());

        $this->withSession($this->hr())->get('/admin/separations')->assertOk()->assertSee('PCG_RETIREMENT_AGE')->assertDontSee('Old Timer');

        config(['pcg.retirement.compulsory_age' => 56]);
        $this->withSession($this->hr())->get('/admin/separations')->assertOk()->assertSee('Old Timer');
    }

    public function test_viewers_without_personnel_edit_cannot_record()
    {
        $p = $this->person('MEP-1', $this->meplef);
        $this->withSession($this->hr(null, 'auditor'))->post("/admin/personnel/{$p->id}/separation", [
            'type' => 'retirement', 'effective_date' => '2026-06-30', 'order_reference' => 'GO 1',
        ])->assertForbidden();
        $this->withSession($this->hr(null, 'auditor'))->get('/admin/separations')->assertOk();
    }
}
