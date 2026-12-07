<?php

namespace Tests\Feature;

use App\Models\OrgUnit;
use App\Models\Personnel;
use App\Models\PersonnelAssignment;
use App\Models\Rank;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Promotion, attrition and training gap reports (TOR V5 1.6, owner request 2026-12-07).
 */
class GapReportsTest extends TestCase
{
    use RefreshDatabase;

    private OrgUnit $mepcom;
    private OrgUnit $mssc;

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
    }

    private function hr(?OrgUnit $scope = null): array
    {
        return ['admin_logged_in' => true, 'admin_role' => 'hr_admin'] + ($scope ? ['admin_org_unit_id' => $scope->id] : []);
    }

    private function person(string $serial, OrgUnit $unit, string $name, string $rank = 'PO2'): Personnel
    {
        $p = Personnel::create(['serial_number' => $serial, 'full_name' => $name, 'rank_id' => Rank::where('code', $rank)->value('id'),
            'classification' => 'non_officer', 'rank_date' => '2020-01-01']);
        PersonnelAssignment::create(['personnel_id' => $p->id, 'org_unit_id' => $unit->id, 'start_date' => '2020-01-01']);

        return $p;
    }

    public function test_promotions_are_summarised_by_year_and_rank()
    {
        $p = $this->person('A-1', $this->mepcom, 'Ana One');
        $q = $this->person('A-2', $this->mepcom, 'Ben Two');
        foreach ([$p, $q] as $x) {
            DB::table('promotions')->insert(['personnel_id' => $x->id, 'from_rank_id' => Rank::where('code', 'PO3')->value('id'),
                'to_rank_id' => Rank::where('code', 'PO2')->value('id'), 'effective_date' => '2026-03-01', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->withSession($this->hr())->get('/admin/reports?type=promotions_summary&from=2026-01-01&to=2026-12-31')->assertOk()
            ->assertSee('<td>2026</td>', false)->assertSee('<td>PO2</td>', false)->assertSee('<td>2</td>', false);
    }

    public function test_attrition_report_follows_the_unit_left()
    {
        $ours = $this->person('A-1', $this->mepcom, 'Ana Ours');
        $theirs = $this->person('B-1', $this->mssc, 'Ben Theirs');
        foreach ([[$ours, $this->mepcom], [$theirs, $this->mssc]] as [$x, $u]) {
            DB::table('personnel_separations')->insert(['personnel_id' => $x->id, 'type' => 'resignation', 'effective_date' => '2026-05-01',
                'order_reference' => 'GO 1', 'org_unit_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->withSession($this->hr($this->mepcom))->get('/admin/reports?type=attrition&from=2026-01-01&to=2026-12-31')->assertOk()
            ->assertSee('Ana Ours')->assertDontSee('Ben Theirs');
    }

    public function test_training_gaps_use_only_the_configured_courses()
    {
        $this->person('A-1', $this->mepcom, 'Ana Gap');
        $done = $this->person('A-2', $this->mepcom, 'Ben Done');
        DB::table('personnel_trainings')->insert(['personnel_id' => $done->id, 'title' => 'Basic Leadership Course', 'kind' => 'course', 'created_at' => now(), 'updated_at' => now()]);

        $this->withSession($this->hr())->get('/admin/reports?type=training_gaps')->assertOk()
            ->assertSee('None are set yet')->assertDontSee('Ana Gap');

        config(['pcg.promotion.ranks' => ['PO2' => ['courses' => ['Leadership']]]]);
        $this->withSession($this->hr())->get('/admin/reports?type=training_gaps')->assertOk()
            ->assertSee('Ana Gap')->assertSee('Leadership')->assertDontSee('Ben Done');
    }
}
