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
 * Positions, holders and the manpower complement (TOR V5 1.3 / 1.7, owner request 2026-12-07).
 */
class PositionsTest extends TestCase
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

    private function person(string $serial, ?OrgUnit $unit, string $name = 'Juan Dela Cruz', string $start = '2024-01-01'): Personnel
    {
        $p = Personnel::create(['serial_number' => $serial, 'full_name' => $name, 'rank_id' => Rank::where('code', 'PO2')->value('id'), 'classification' => 'non_officer']);
        if ($unit) {
            PersonnelAssignment::create(['personnel_id' => $p->id, 'org_unit_id' => $unit->id, 'start_date' => $start]);
        }

        return $p;
    }

    private function position(OrgUnit $unit, string $title = 'Operations Officer'): int
    {
        return DB::table('positions')->insertGetId([
            'org_unit_id' => $unit->id, 'title' => $title, 'source_reference' => 'T/O 2026', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_hr_adds_a_position_with_its_authorizing_reference()
    {
        $this->withSession($this->hr())->post('/admin/positions', [
            'org_unit_id' => $this->meplef->id, 'title' => 'Operations Officer', 'rank_id' => Rank::where('code', 'LT')->value('id'),
        ])->assertSessionHasErrors('source_reference');

        $this->withSession($this->hr())->post('/admin/positions', [
            'org_unit_id' => $this->meplef->id, 'title' => 'Operations Officer', 'rank_id' => Rank::where('code', 'LT')->value('id'), 'source_reference' => 'T/O 2026',
        ])->assertRedirect();

        $row = DB::table('positions')->first();
        $this->assertSame('officer', $row->classification); // taken from the rank
        $this->assertTrue(DB::table('admin_audit_logs')->where('action', 'positions.created')->exists());
    }

    public function test_complement_counts_authorized_filled_vacant_and_strength()
    {
        $a = $this->position($this->meplef, 'Operations Officer');
        $this->position($this->meplef, 'Logistics Officer');
        $p = $this->person('MEP-1', $this->meplef);
        $this->person('MEP-2', $this->meplef);
        $this->person('MEP-3', $this->meplef);
        Positions::fill($a, $p->id, '2025-01-01', null, 1);

        $c = Positions::complement(null);
        $row = collect($c['rows'])->firstWhere('code', 'MEPLEF');
        $this->assertSame([2, 1, 1, 3, 1], [$row['authorized'], $row['filled'], $row['vacant'], $row['strength'], $row['difference']]);

        $this->withSession($this->hr())->get('/admin/positions')->assertOk()
            ->assertSee('1 of 2 positions is vacant')->assertSee('+1 over');
    }

    public function test_a_holder_must_be_assigned_to_the_unit_and_one_position_each()
    {
        $a = $this->position($this->meplef);
        $b = $this->position($this->meplef, 'Second');
        $outsider = $this->person('MSS-1', $this->mssc);
        $p = $this->person('MEP-1', $this->meplef);

        $this->withSession($this->hr())->post("/admin/positions/{$a}/fill", ['personnel_id' => $outsider->id, 'start_date' => '2025-01-01'])
            ->assertSessionHasErrors('personnel_id');
        $this->withSession($this->hr())->post("/admin/positions/{$a}/fill", ['personnel_id' => $p->id, 'start_date' => '2023-01-01'])
            ->assertSessionHasErrors('start_date'); // before joining the unit
        $this->withSession($this->hr())->post("/admin/positions/{$a}/fill", ['personnel_id' => $p->id, 'start_date' => '2025-01-01'])
            ->assertSessionHasNoErrors();
        $this->withSession($this->hr())->post("/admin/positions/{$b}/fill", ['personnel_id' => $p->id, 'start_date' => '2025-01-01'])
            ->assertSessionHasErrors('personnel_id'); // already holds one

        $this->assertSame(1, DB::table('position_holders')->count());
    }

    public function test_vacating_keeps_the_history_and_frees_the_position()
    {
        $a = $this->position($this->meplef);
        $p = $this->person('MEP-1', $this->meplef);
        $q = $this->person('MEP-2', $this->meplef);
        Positions::fill($a, $p->id, '2025-01-01', null, 1);

        $this->withSession($this->hr())->post("/admin/positions/{$a}/vacate", ['end_date' => '2025-06-30'])->assertSessionHasErrors('end_reason');
        $this->withSession($this->hr())->post("/admin/positions/{$a}/vacate", ['end_date' => '2025-06-30', 'end_reason' => 'Relieved'])->assertSessionHasNoErrors();
        $this->withSession($this->hr())->post("/admin/positions/{$a}/fill", ['personnel_id' => $q->id, 'start_date' => '2025-06-30'])
            ->assertSessionHasErrors('start_date'); // overlaps the previous holder
        $this->withSession($this->hr())->post("/admin/positions/{$a}/fill", ['personnel_id' => $q->id, 'start_date' => '2025-07-01'])->assertSessionHasNoErrors();

        $this->assertSame(2, DB::table('position_holders')->where('position_id', $a)->count());
        $this->assertSame('2025-06-30', DB::table('position_holders')->where('personnel_id', $p->id)->value('end_date'));
    }

    public function test_a_transfer_out_of_the_unit_ends_the_holding()
    {
        $a = $this->position($this->meplef);
        $p = $this->person('MEP-1', $this->meplef);
        Positions::fill($a, $p->id, '2025-01-01', null, 1);

        $this->withSession($this->hr())->post("/admin/personnel/{$p->id}/assignments", ['org_unit_id' => $this->mssc->id, 'start_date' => '2025-09-01'])
            ->assertSessionHasNoErrors();

        $h = DB::table('position_holders')->first();
        $this->assertSame('2025-08-31', $h->end_date);
        $this->assertSame('Transferred', $h->end_reason);
    }

    public function test_a_deactivated_position_needs_to_be_vacant_first()
    {
        $a = $this->position($this->meplef);
        $p = $this->person('MEP-1', $this->meplef);
        Positions::fill($a, $p->id, '2025-01-01', null, 1);

        $this->withSession($this->hr())->post("/admin/positions/{$a}", ['title' => 'Operations Officer', 'source_reference' => 'T/O 2026'])
            ->assertSessionHasErrors('is_active');
        $this->assertSame(1, (int) DB::table('positions')->where('id', $a)->value('is_active'));
    }

    public function test_scoped_admin_sees_and_changes_only_their_units()
    {
        $ours = $this->position($this->meplef, 'Ours Officer');
        $theirs = $this->position($this->mssc, 'Theirs Officer');

        $this->withSession($this->hr($this->mepcom))->get('/admin/positions')->assertOk()
            ->assertSee('Ours Officer')->assertDontSee('Theirs Officer');
        $this->withSession($this->hr($this->mepcom))->get('/admin/positions?unit=' . $this->mssc->id)->assertNotFound();
        $this->withSession($this->hr($this->mepcom))->post("/admin/positions/{$theirs}/vacate", ['end_date' => '2025-01-01', 'end_reason' => 'x'])->assertNotFound();
        $this->withSession($this->hr($this->mepcom))->post('/admin/positions', ['org_unit_id' => $this->mssc->id, 'title' => 'X', 'source_reference' => 'T/O'])->assertNotFound();
        $this->assertSame(2, DB::table('positions')->count());
    }

    public function test_viewers_without_personnel_edit_cannot_change_positions()
    {
        $this->position($this->meplef, 'Ours Officer');

        $this->withSession($this->hr(null, 'auditor'))->get('/admin/positions')->assertOk()->assertSee('Ours Officer')->assertDontSee('Add a position');
        $this->withSession($this->hr(null, 'auditor'))->post('/admin/positions', ['org_unit_id' => $this->meplef->id, 'title' => 'X', 'source_reference' => 'T/O'])
            ->assertForbidden();
    }

    public function test_positions_migration_refuses_to_drop_records()
    {
        $this->position($this->meplef);
        $migration = require base_path('database/migrations/2026_12_07_000002_create_positions_tables.php');

        $this->expectException(\RuntimeException::class);
        $migration->down();
    }
}
