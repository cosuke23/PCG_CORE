<?php

namespace Tests\Feature;

use App\Models\OrgUnit;
use App\Models\Personnel;
use App\Models\PersonnelAssignment;
use App\Models\Rank;
use App\Support\Insights\Forecast;
use App\Support\Insights\Insights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Workforce insights (TOR V5 1.9): the trend model, scope, small-cell suppression, disclosure and reporting. */
class InsightsTest extends TestCase
{
    use RefreshDatabase;

    private OrgUnit $mepcom;
    private OrgUnit $mssc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->mepcom = OrgUnit::where('code', 'MEPCOM')->first();
        $this->mssc = OrgUnit::where('code', 'MSSC')->first();
    }

    private function separated(string $serial, OrgUnit $unit, string $date, string $type = 'retirement'): void
    {
        $p = Personnel::create(['serial_number' => $serial, 'full_name' => 'Person ' . $serial, 'rank_id' => Rank::where('code', 'PO2')->value('id'), 'service_status' => 'retired']);
        PersonnelAssignment::create(['personnel_id' => $p->id, 'org_unit_id' => $unit->id, 'start_date' => '2020-01-01', 'end_date' => $date]);
        DB::table('personnel_separations')->insert(['personnel_id' => $p->id, 'type' => $type, 'effective_date' => $date, 'order_reference' => 'GO 1',
            'org_unit_id' => $unit->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_linear_trend_and_back_test()
    {
        $f = Forecast::linear(range(1, 24), 3);
        $this->assertSame(1.0, $f['slope']);
        $this->assertSame(1.0, $f['r2']);
        $this->assertSame([25.0, 26.0, 27.0], array_column($f['forecast'], 'point'));
        $this->assertSame(0.0, $f['backtest']['mae']);               // a perfect line predicts the held-out months exactly
        $this->assertGreaterThan(0, $f['backtest']['naive_mae']);     // the plain average does not
        $this->assertSame('moderate', $f['confidence']);

        $flat = Forecast::linear(array_fill(0, 24, 2), 6);
        $this->assertSame(0.0, $flat['slope']);
        $this->assertSame(2.0, $flat['forecast'][0]['point']);
        $this->assertSame(2.0, $flat['forecast'][0]['low']);           // no scatter, no range

        $short = Forecast::linear([0, 1, 0, 2], 6);
        $this->assertSame('low', $short['confidence']);
        foreach ($short['forecast'] as $p) {
            $this->assertGreaterThanOrEqual(0, $p['low']);             // never below zero people
            $this->assertGreaterThanOrEqual($p['low'], $p['point']);
            $this->assertGreaterThanOrEqual($p['point'], $p['high']);
        }
    }

    public function test_cards_stay_inside_the_scope_and_suppress_small_groups()
    {
        $this->separated('A1', $this->mepcom, now()->subMonths(2)->toDateString());
        $this->separated('A2', $this->mepcom, now()->subMonths(3)->toDateString());
        $this->separated('B1', $this->mssc, now()->subMonths(1)->toDateString(), 'resignation');

        $all = collect((new Insights(null, 'all'))->cards())->keyBy('key');
        $this->assertStringContainsString('3 separations', $all['attrition']['headline']);
        $this->assertContains('Retirement: fewer than 5 in the last 12 months', $all['attrition']['meta']['factors']);
        $this->assertSame('All units (organization-wide)', $all['attrition']['meta']['filters']);
        foreach (['period', 'sources', 'freshness', 'assumptions', 'uncertainty', 'limitations', 'factors', 'computed'] as $k) {
            $this->assertArrayHasKey($k, $all['attrition']['meta'], $k);
        }

        $mssc = collect((new Insights($this->mssc->subtreeIds(), 'MSSC'))->cards())->keyBy('key');
        $this->assertStringContainsString('1 separations', $mssc['attrition']['headline']);
        $this->assertStringNotContainsString('Retirement', implode(' ', $mssc['attrition']['meta']['factors']));
    }

    public function test_page_shows_disclosure_and_scope_and_takes_reports()
    {
        $this->separated('A1', $this->mepcom, now()->subMonths(2)->toDateString());
        $hr = ['admin_logged_in' => true, 'admin_role' => 'hr_admin'];
        $this->withSession($hr)->get('/admin/insights')->assertOk()
            ->assertSee('Attrition and recruitment')->assertSee('Advisory only')->assertSee('insights-trend version 1.0')
            ->assertSee('Where these numbers come from')->assertSee('Report a questionable result')->assertDontSee('Person A1');
        $this->assertTrue(DB::table('admin_audit_logs')->where('action', 'insights.viewed')->exists());

        $this->post('/admin/insights/report', ['reference' => 'attrition', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post('/admin/insights/report', ['reference' => 'attrition', 'reason' => 'Count looks too low'])->assertSessionHas('success');
        $this->assertDatabaseHas('ai_feedback', ['source' => 'insights', 'reference' => 'attrition', 'status' => 'open']);

        // a unit outside the admin's scope cannot be chosen
        $this->flushSession();
        $scoped = ['admin_logged_in' => true, 'admin_role' => 'hr_admin', 'admin_org_unit_id' => $this->mssc->id];
        $this->withSession($scoped)->get('/admin/insights?unit=' . $this->mepcom->id)->assertNotFound();
        $this->withSession($scoped)->get('/admin/insights?unit=' . $this->mssc->id)->assertOk();
    }

    public function test_only_the_analytics_roles_open_it()
    {
        foreach (['super_admin' => 200, 'hr_admin' => 200, 'records_approver' => 200, 'auditor' => 200, 'records_reviewer' => 403, 'lms_admin' => 403, 'adjutant' => 403, 'reenlistment_admin' => 403] as $role => $code) {
            $this->flushSession();
            $this->withSession(['admin_logged_in' => true, 'admin_role' => $role])->get('/admin/insights')->assertStatus($code);
        }
    }
}
