<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\OrgUnit;
use App\Models\Personnel;
use App\Models\PersonnelAssignment;
use App\Models\Rank;
use App\Support\LeaveActions;
use App\Support\LeaveCredits;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Functional units HRPC, CMC, PMC, GAD and RBAS (owner request 2026-12-01):
 * provisioning, access and isolation, workflows with separation of duties,
 * applicant linking, promotion orders, leave ledger safety, restricted GAD
 * referrals, RBAS approval vs payment, and policy activation.
 */
class FunctionalUnitsTest extends TestCase
{
    use RefreshDatabase;

    private OrgUnit $mepcom;
    private OrgUnit $mssc;
    private string $docRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $t) {
                $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->string('rank')->nullable();
                $t->string('serial_number')->nullable(); $t->string('status')->nullable(); $t->string('mother_unit')->nullable();
                $t->rememberToken(); $t->timestamps();
            });
        }
        $this->mepcom = OrgUnit::where('code', 'MEPCOM')->firstOrFail();
        $this->mssc = OrgUnit::where('code', 'MSSC')->firstOrFail();
        $this->docRoot = sys_get_temp_dir() . '/pcg-units-' . uniqid();
        config(['pcg.document_root' => $this->docRoot]);
        Artisan::call('pcg:units-provision', ['--apply' => true]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->docRoot);
        putenv('PCG_UNIT_INITIAL_PASSWORD');
        parent::tearDown();
    }

    // ------------------------------------------------------------------ helpers

    private function account(string $role = AdminUser::ROLE_SERVICE_UNIT, ?string $email = null): AdminUser
    {
        return AdminUser::create(['name' => 'Staff ' . uniqid(), 'email' => $email ?? uniqid('u') . '@example.test',
            'password' => Hash::make('x'), 'role' => $role, 'org_unit_id' => null]);
    }

    /** A unit staff account with the given roles (optionally limited to an org subtree). */
    private function staff(string $code, string $roles, ?OrgUnit $scope = null): AdminUser
    {
        $a = $this->account();
        DB::table('functional_unit_members')->insert(['functional_unit_id' => DB::table('functional_units')->where('code', $code)->value('id'),
            'admin_user_id' => $a->id, 'roles' => $roles, 'scope_org_unit_id' => $scope?->id, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $a;
    }

    private function sess(AdminUser $a): array
    {
        $this->flushSession();

        return ['admin_logged_in' => true, 'admin_role' => $a->role, 'admin_user_id' => $a->id, 'admin_email' => $a->email, 'admin_org_unit_id' => $a->org_unit_id];
    }

    private function person(string $serial, OrgUnit $unit, string $rank = 'PO2'): Personnel
    {
        $p = Personnel::create(['serial_number' => $serial, 'full_name' => "Person {$serial}", 'last_name' => 'Person',
            'rank_id' => Rank::where('code', $rank)->value('id'), 'classification' => 'non_officer']);
        PersonnelAssignment::create(['personnel_id' => $p->id, 'org_unit_id' => $unit->id, 'start_date' => '2024-01-01']);

        return $p;
    }

    private function case(int $id): object
    {
        return DB::table('unit_cases')->where('id', $id)->first();
    }

    private function act(AdminUser $a, string $code, int $id, string $action, array $extra = [])
    {
        return $this->withSession($this->sess($a))->post("/admin/units/{$code}/cases/{$id}/act/{$action}",
            $extra + ['lock_version' => $this->case($id)->lock_version]);
    }

    private function create(AdminUser $a, string $code, array $input): int
    {
        $this->withSession($this->sess($a))->post("/admin/units/{$code}/cases", $input)->assertRedirect()->assertSessionHasNoErrors();

        return (int) DB::table('unit_cases')->max('id');
    }

    private function evidence(AdminUser $a, string $code, int $id, bool $sensitive = false)
    {
        return $this->withSession($this->sess($a))->post("/admin/units/{$code}/cases/{$id}/attachments", [
            'label' => 'Order', 'file' => UploadedFile::fake()->create('order.pdf', 20, 'application/pdf'), 'sensitive' => $sensitive ? '1' : null,
        ]);
    }

    /** Verify a source and activate a rule (drafted by one super admin, activated by another). */
    private function activate(string $key): void
    {
        $src = DB::table('policy_sources')->where('code', 'S1')->value('id');
        DB::table('policy_sources')->where('id', $src)->update(['verification' => 'verified']);
        $drafter = $this->account(AdminUser::ROLE_SUPER);
        $rule = DB::table('policy_rules')->where('rule_key', $key)->first();
        $this->withSession($this->sess($drafter))->post("/admin/units-admin/rules/{$rule->id}/version", [
            'body' => 'As issued', 'source_id' => $src, 'source_section' => 'p. 1', 'effective_from' => '2026-01-01', 'owner' => 'CG-1',
        ])->assertSessionHas('success');
        $v2 = DB::table('policy_rules')->where('rule_key', $key)->where('version', 2)->first();
        // the drafter cannot activate their own version
        $this->withSession($this->sess($drafter))->post("/admin/units-admin/rules/{$v2->id}/activate")->assertSessionHas('error');
        $this->withSession($this->sess($this->account(AdminUser::ROLE_SUPER)))->post("/admin/units-admin/rules/{$v2->id}/activate")->assertSessionHas('success');
        $this->assertSame('active', DB::table('policy_rules')->where('id', $v2->id)->value('status'));
    }

    // ------------------------------------------------------------------ 1-2 accounts and provisioning

    public function test_provisioning_creates_five_distinct_accounts_idempotently_without_reset_or_takeover()
    {
        $this->account(AdminUser::ROLE_HR, 'colminasjulius+gad@gmail.com');   // an existing account must never be taken over
        putenv('PCG_UNIT_INITIAL_PASSWORD=Initial-Secret-123');

        $this->assertSame(0, Artisan::call('pcg:units-provision', ['--accounts' => true, '--apply' => true]));
        $out = Artisan::output();
        $this->assertStringNotContainsString('Initial-Secret-123', $out);
        $this->assertStringContainsString('CONFLICT', $out);

        $accounts = AdminUser::where('email', 'like', 'colminasjulius+%')->where('role', AdminUser::ROLE_SERVICE_UNIT)->get();
        $this->assertCount(4, $accounts);
        foreach ($accounts as $a) {
            $this->assertTrue((bool) $a->must_change_password);
            $this->assertTrue(Hash::check('Initial-Secret-123', $a->password));
            $this->assertSame(1, DB::table('functional_unit_members')->where('admin_user_id', $a->id)->count());
        }
        $gad = AdminUser::where('email', 'colminasjulius+gad@gmail.com')->first();
        $this->assertSame(AdminUser::ROLE_HR, $gad->role);
        $this->assertSame(0, DB::table('functional_unit_members')->where('admin_user_id', $gad->id)->count());

        // a second run creates nothing and never resets a changed password
        $hrpc = AdminUser::where('email', 'colminasjulius+hrpc@gmail.com')->first();
        $hrpc->forceFill(['password' => Hash::make('Chosen-Own-Pass-1'), 'must_change_password' => false])->save();
        putenv('PCG_UNIT_INITIAL_PASSWORD=Something-Else-9');
        Artisan::call('pcg:units-provision', ['--accounts' => true, '--apply' => true]);
        $this->assertSame(5, AdminUser::where('email', 'like', 'colminasjulius+%')->count());
        $this->assertTrue(Hash::check('Chosen-Own-Pass-1', $hrpc->fresh()->password));
        $this->assertFalse((bool) $hrpc->fresh()->must_change_password);
        $this->assertSame(5, DB::table('functional_units')->count());
        $this->assertSame(15, DB::table('policy_rules')->count());
        $this->assertSame(0, DB::table('policy_rules')->where('status', 'active')->count());

        // without the variable, --apply refuses
        putenv('PCG_UNIT_INITIAL_PASSWORD');
        $this->assertSame(1, Artisan::call('pcg:units-provision', ['--accounts' => true, '--apply' => true]));
    }

    public function test_unit_account_lands_on_its_own_unit_is_refused_elsewhere_and_must_change_password_first()
    {
        $this->assertSame('admin.units.index', \App\Http\Controllers\AdminLoginController::homeRoute('service_unit'));
        $hrpc = $this->staff('HRPC', 'head,processor,reviewer,approver,recorder');
        $s = $this->sess($hrpc);
        $this->withSession($s)->get('/admin/units')->assertRedirect(route('admin.units.dashboard', 'HRPC'));
        $this->withSession($s)->get('/admin/units/HRPC')->assertOk()->assertSee('HRPC');
        $this->withSession($s)->get('/admin/units/CMC')->assertNotFound();
        $this->withSession($s)->get('/admin/units-admin')->assertForbidden();
        $this->withSession($s)->get('/admin/personnel')->assertForbidden();
        $this->withSession($s)->get('/admin/leave')->assertForbidden();

        $hrpc->forceFill(['must_change_password' => true])->save();
        $this->withSession($this->sess($hrpc))->get('/admin/units/HRPC')->assertRedirect(route('admin.password.edit'));
    }

    // ------------------------------------------------------------------ 4-5 HRPC workflow and applicant linking

    public function test_hrpc_application_full_workflow_with_return_separation_of_duties_and_single_link()
    {
        $p = $this->staff('HRPC', 'processor');
        $r = $this->staff('HRPC', 'reviewer');
        $ap = $this->staff('HRPC', 'approver');
        $rec = $this->staff('HRPC', 'recorder,processor');
        $input = ['type' => 'hrpc_application', 'category' => 'non_officer', 'scheme' => 'regular',
            'last_name' => 'Dela Cruz', 'first_name' => 'Juan', 'birth_date' => '2000-01-01'];

        // closed until the policy rule is active
        $this->withSession($this->sess($p))->post('/admin/units/HRPC/cases', $input)->assertSessionHasErrors('scheme');
        $this->activate('hrpc.scheme.non_officer.regular');

        $id = $this->create($p, 'HRPC', $input);
        $this->assertSame('draft', $this->case($id)->status);
        $this->act($p, 'HRPC', $id, 'submit')->assertSessionHasNoErrors();
        $this->act($p, 'HRPC', $id, 'review')->assertForbidden();                 // the processor is not a reviewer
        $this->act($r, 'HRPC', $id, 'review')->assertSessionHasNoErrors();
        $this->act($r, 'HRPC', $id, 'return')->assertSessionHasErrors('reason');
        $this->act($r, 'HRPC', $id, 'return', ['reason' => 'Birth certificate missing'])->assertSessionHasNoErrors();
        $this->assertSame('returned', $this->case($id)->status);
        $this->act($p, 'HRPC', $id, 'submit')->assertSessionHasNoErrors();
        foreach (['review', 'screen', 'forward'] as $step) {
            $this->act($r, 'HRPC', $id, $step)->assertSessionHasNoErrors();
        }
        $this->act($ap, 'HRPC', $id, 'approve')->assertSessionHasErrors('reference');
        $this->act($ap, 'HRPC', $id, 'approve', ['reference' => 'Board Res 1'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->case($id)->status);
        $this->assertSame(0, Personnel::count());                                   // approval links nobody

        // stale lock version is refused
        $this->withSession($this->sess($rec))->post("/admin/units/HRPC/cases/{$id}/act/appoint",
            ['lock_version' => 0, 'reference' => 'EO 1', 'date' => '2026-12-01', 'serial_number' => 'NEW-1'])->assertSessionHasErrors();
        $this->act($rec, 'HRPC', $id, 'appoint', ['reference' => 'EO 1', 'date' => '2026-12-01', 'serial_number' => 'NEW-1'])
            ->assertSessionHasErrors('action');                                      // no evidence yet
        $this->evidence($rec, 'HRPC', $id)->assertSessionHasNoErrors();
        $this->act($rec, 'HRPC', $id, 'appoint', ['reference' => 'EO 1', 'date' => '2026-12-01', 'serial_number' => 'new-1'])->assertSessionHasNoErrors();

        $case = $this->case($id);
        $this->assertSame('appointed', $case->status);
        $this->assertSame('2026-12-01', substr((string) $case->effective_date, 0, 10));
        $person = Personnel::where('serial_number', 'NEW-1')->firstOrFail();
        $this->assertSame($person->id, (int) $case->personnel_id);
        $this->assertSame($person->id, (int) DB::table('hrpc_applicants')->value('personnel_id'));
        $this->assertSame(['CMC', 'PMC'], DB::table('unit_handoffs')->orderBy('to_unit')->pluck('to_unit')->all());

        // the same applicant again: one applicant record, and no second link
        $id2 = $this->create($p, 'HRPC', $input);
        $this->assertSame(1, DB::table('hrpc_applicants')->count());
        $this->act($p, 'HRPC', $id2, 'submit');
        foreach (['review', 'screen', 'forward'] as $step) {
            $this->act($r, 'HRPC', $id2, $step);
        }
        $this->act($ap, 'HRPC', $id2, 'approve', ['reference' => 'Board Res 2']);
        $this->evidence($rec, 'HRPC', $id2);
        $this->act($rec, 'HRPC', $id2, 'appoint', ['reference' => 'EO 2', 'date' => '2026-12-02', 'serial_number' => 'NEW-2'])->assertSessionHasErrors('action');
        $this->assertSame(1, Personnel::count());
        $this->assertGreaterThan(5, DB::table('unit_case_events')->where('case_id', $id)->count());
    }

    public function test_preparer_cannot_approve_and_missing_role_shows_blocked()
    {
        $this->activate('hrpc.scheme.officer.regular');
        $all = $this->staff('HRPC', 'head,processor,reviewer,approver,recorder');
        $id = $this->create($all, 'HRPC', ['type' => 'hrpc_application', 'category' => 'officer', 'scheme' => 'regular',
            'last_name' => 'Santos', 'first_name' => 'Ana', 'birth_date' => '1999-02-02']);
        $this->act($all, 'HRPC', $id, 'submit');
        foreach (['review', 'screen', 'forward'] as $step) {
            $this->act($all, 'HRPC', $id, $step)->assertSessionHasNoErrors();
        }
        $this->act($all, 'HRPC', $id, 'approve', ['reference' => 'R1'])->assertSessionHasErrors('action');
        $this->assertSame('for_decision', $this->case($id)->status);
        $this->withSession($this->sess($all))->get("/admin/units/HRPC/cases/{$id}")->assertOk()->assertSee('Blocked');
    }

    // ------------------------------------------------------------------ CMC promotion via order

    public function test_cmc_promotion_changes_rank_only_through_the_recorded_order_with_history()
    {
        $person = $this->person('SN-9', $this->mepcom, 'PO2');
        $po1 = Rank::where('code', 'PO1')->value('id');
        $p = $this->staff('CMC', 'processor');
        $rec = $this->staff('CMC', 'recorder,approver');
        $ap = $this->staff('CMC', 'approver');
        $id = $this->create($p, 'CMC', ['type' => 'cmc_promotion', 'serial_number' => 'sn-9', 'category' => 'non_officer', 'target_rank_id' => $po1]);
        $this->act($p, 'CMC', $id, 'submit');
        $this->act($rec, 'CMC', $id, 'recommend', ['reference' => 'Board 1'])->assertSessionHasNoErrors();
        $this->act($rec, 'CMC', $id, 'approve', ['reference' => 'Appr 1', 'date' => '2026-11-30'])->assertSessionHasErrors('action');  // same person recommended
        $this->act($ap, 'CMC', $id, 'approve', ['reference' => 'Appr 1', 'date' => '2026-11-30'])->assertSessionHasNoErrors();
        $this->assertNotSame($po1, (int) $person->fresh()->rank_id);                  // approval is not the order
        $this->evidence($rec, 'CMC', $id);
        $this->act($rec, 'CMC', $id, 'order', ['reference' => 'PO 123', 'date' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->assertSame($po1, (int) $person->fresh()->rank_id);
        $this->assertSame(1, DB::table('promotions')->where('personnel_id', $person->id)->count());
        $this->assertSame('effective', $this->case($id)->status);
    }

    // ------------------------------------------------------------------ 3 scope and isolation

    public function test_scoped_member_cannot_reach_cases_outside_scope_by_url_list_or_export()
    {
        $this->person('IN-1', $this->mssc);
        $this->person('OUT-1', $this->mepcom);
        $all = $this->staff('CMC', 'processor');
        $scoped = $this->staff('CMC', 'processor,reviewer', $this->mssc);
        $po1 = Rank::where('code', 'PO1')->value('id');
        $out = $this->create($all, 'CMC', ['type' => 'cmc_promotion', 'serial_number' => 'OUT-1', 'category' => 'non_officer', 'target_rank_id' => $po1]);
        $in = $this->create($all, 'CMC', ['type' => 'cmc_promotion', 'serial_number' => 'IN-1', 'category' => 'non_officer', 'target_rank_id' => $po1]);

        $s = $this->sess($scoped);
        $this->withSession($s)->get("/admin/units/CMC/cases/{$out}")->assertNotFound();
        $this->withSession($s)->get("/admin/units/CMC/cases/{$in}")->assertOk();
        $csv = $this->withSession($s)->get('/admin/units/CMC/export')->assertOk()->streamedContent();
        $this->assertStringContainsString($this->case($in)->reference_no, $csv);
        $this->assertStringNotContainsString($this->case($out)->reference_no, $csv);
        $this->withSession($s)->post('/admin/units/CMC/cases', ['type' => 'cmc_promotion', 'serial_number' => 'OUT-1', 'category' => 'non_officer', 'target_rank_id' => $po1])
            ->assertSessionHasErrors('serial_number');

        // another unit's staff cannot open CMC cases at all
        $gad = $this->staff('GAD', 'head');
        $this->withSession($this->sess($gad))->get("/admin/units/CMC/cases/{$in}")->assertNotFound();
        $this->withSession($this->sess($gad))->get("/admin/units/GAD/cases/{$in}")->assertNotFound();
    }

    // ------------------------------------------------------------------ 7 PMC absence, never automatic AWOL

    public function test_absence_starts_pending_verification_and_awol_needs_an_evidenced_order()
    {
        $this->person('AB-1', $this->mepcom);
        $h = $this->staff('PMC', 'processor,reviewer,sensitive_handler');
        $rec = $this->staff('PMC', 'recorder,sensitive_handler');
        $plain = $this->staff('PMC', 'processor,reviewer');
        $id = $this->create($h, 'PMC', ['type' => 'pmc_absence', 'serial_number' => 'AB-1', 'absence_from' => '2026-11-28']);
        $case = $this->case($id);
        $this->assertSame('pending_verification', $case->status);
        $this->assertTrue((bool) $case->restricted);
        $this->withSession($this->sess($plain))->get("/admin/units/PMC/cases/{$id}")->assertNotFound();   // restricted

        $this->act($h, 'PMC', $id, 'review');
        $this->act($rec, 'PMC', $id, 'record_awol', ['reference' => 'X', 'date' => '2026-12-01'])->assertSessionHasErrors('action'); // not for_decision yet
        $this->act($h, 'PMC', $id, 'forward');
        $this->act($rec, 'PMC', $id, 'record_awol', ['reference' => 'Order 7', 'date' => '2026-12-01'])->assertSessionHasErrors('action'); // no evidence
        $this->assertSame('for_decision', $this->case($id)->status);
        $this->evidence($rec, 'PMC', $id, true)->assertSessionHasNoErrors();
        $this->act($rec, 'PMC', $id, 'record_awol', ['reference' => 'Order 7', 'date' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->assertSame('awol_recorded', $this->case($id)->status);
    }

    // ------------------------------------------------------------------ 8 GAD referrals and RBAS

    public function test_gad_referrals_and_sensitive_files_are_handlers_only()
    {
        $handler = $this->staff('GAD', 'processor,sensitive_handler');
        $ordinary = $this->staff('GAD', 'head');
        $id = $this->create($handler, 'GAD', ['type' => 'gad_referral', 'designated_body' => 'codi', 'received_on' => '2026-11-30']);
        $this->evidence($handler, 'GAD', $id, true)->assertSessionHasNoErrors();
        $att = DB::table('unit_case_attachments')->value('id');

        $s = $this->sess($ordinary);
        $this->withSession($s)->get("/admin/units/GAD/cases/{$id}")->assertNotFound();
        $this->withSession($s)->get("/admin/units/GAD/attachments/{$att}")->assertNotFound();
        $this->withSession($s)->get('/admin/units/GAD/cases')->assertOk()->assertDontSee($this->case($id)->reference_no);
        $this->assertStringNotContainsString($this->case($id)->reference_no, $this->withSession($s)->get('/admin/units/GAD/export')->streamedContent());
        $this->withSession($s)->post('/admin/units/GAD/cases', ['type' => 'gad_referral'])->assertNotFound();
        // a super admin who is not a handler sees the unit but not the referral
        $this->withSession($this->sess($this->account(AdminUser::ROLE_SUPER)))->get("/admin/units/GAD/cases/{$id}")->assertNotFound();
    }

    public function test_gad_line_with_blank_amounts_is_saved_with_zeros()
    {
        $p = $this->staff('GAD', 'processor');
        $id = $this->create($p, 'GAD', ['type' => 'gad_plan', 'year' => '2026', 'office' => 'MEPCOM']);
        $this->withSession($this->sess($p))->post("/admin/units/GAD/cases/{$id}/items", [
            'activity' => 'Gender sensitivity training', 'budget' => '50000', 'expenditure' => '', 'participants_female' => '3', 'participants_male' => '12',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $item = DB::table('unit_case_items')->where('case_id', $id)->first();
        $this->assertNotNull($item);
        $this->assertSame(0.0, (float) $item->expenditure);
        $this->assertSame(0, (int) $item->participants_other);
        $this->assertSame(12, (int) $item->participants_male);
        // the sidebar and forms keep a leading acronym
        $this->assertSame('New GAD plan and budget', \App\Support\Units\UnitCases::newLabel('GAD Plan and Budget'));
        $this->assertSame('New promotion dossier', \App\Support\Units\UnitCases::newLabel('Promotion dossier'));
    }

    public function test_staffing_readiness_shows_steps_one_person_cannot_take()
    {
        // as provisioned on Hermes: one account per unit holding every non-sensitive role
        $only = $this->staff('CMC', 'head,processor,reviewer,approver,recorder');
        $r = \App\Support\Units\UnitAccess::readiness('CMC');
        $this->assertFalse($r['ready']);
        $this->assertSame([], $r['missing']);
        $this->assertContains('Promotion dossier: "Record approval by the approving authority" needs a second person', $r['same_person']);
        $this->assertContains('Promotion dossier: "Record Promotion Order" needs a second person', $r['same_person']);
        $this->withSession($this->sess($only))->get('/admin/units/CMC')->assertOk()->assertSee('a second staff member in CMC');

        // a second reviewer/recorder is not enough: only the preparer could still approve
        $this->staff('CMC', 'reviewer,recorder');
        $this->assertSame(['Promotion dossier: "Record approval by the approving authority" needs a second person'], \App\Support\Units\UnitAccess::readiness('CMC')['same_person']);
        // a second approver who did not prepare it: every step can run
        $this->staff('CMC', 'approver');
        $r = \App\Support\Units\UnitAccess::readiness('CMC');
        $this->assertSame([], $r['same_person']);
        $this->assertTrue($r['ready']);

        // PMC: restricted absence cases need sensitive handlers for every step
        $this->staff('PMC', 'head,processor,reviewer,approver,recorder');
        $r = \App\Support\Units\UnitAccess::readiness('PMC');
        $this->assertTrue($r['needs_handlers']);
        $this->assertSame(0, $r['handlers']);
        $this->assertContains('Absence case: filing a case needs a processor (who is also a sensitive handler)', $r['missing']);

        $this->withSession($this->sess($this->account(AdminUser::ROLE_SUPER)))->get('/admin/units-admin')->assertOk()
            ->assertSee('need more staff before every step can run')->assertSee('Absence case: filing a case needs a processor');
    }

    public function test_unit_guide_lists_steps_and_hides_handlers_only_types()
    {
        $cmc = $this->staff('CMC', 'head,processor,reviewer,approver,recorder');
        $this->withSession($this->sess($cmc))->get('/admin/units/CMC/guide')->assertOk()
            ->assertSee('Record Promotion Order')->assertSee('Whoever prepared or submitted the case')
            ->assertSee('whoever took &quot;Record board recommendation&quot;', false)
            ->assertSee('the document attached to the case first')
            ->assertSee('Record approval by the approving authority&quot; needs a second person', false);
        $this->withSession($this->sess($cmc))->get('/admin/units/CMC')->assertSee('/admin/units/CMC/guide#separation', false);

        $ordinary = $this->staff('GAD', 'head');
        $handler = $this->staff('GAD', 'processor,sensitive_handler');
        $this->withSession($this->sess($ordinary))->get('/admin/units/GAD/guide')->assertOk()
            ->assertSee('GAD Plan and Budget')->assertDontSee('Restricted referral');
        $this->withSession($this->sess($handler))->get('/admin/units/GAD/guide')->assertOk()->assertSee('Restricted referral');
        // another unit's guide is not open to unit staff
        $this->withSession($this->sess($cmc))->get('/admin/units/GAD/guide')->assertNotFound();
    }

    public function test_rbas_approval_is_not_payment()
    {
        $this->person('RT-1', $this->mepcom);
        $p = $this->staff('RBAS', 'processor');
        $r = $this->staff('RBAS', 'reviewer');
        $ap = $this->staff('RBAS', 'approver');
        $rec = $this->staff('RBAS', 'recorder');
        $id = $this->create($p, 'RBAS', ['type' => 'rbas_claim', 'serial_number' => 'RT-1', 'claim_type' => 'benefit_claim']);
        $this->act($p, 'RBAS', $id, 'submit');
        $this->act($r, 'RBAS', $id, 'to_clearance');
        $this->act($r, 'RBAS', $id, 'forward_review');
        $this->act($ap, 'RBAS', $id, 'approve', ['reference' => 'Appr 9'])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('finance_outcome', json_decode($this->case($id)->data, true));
        $this->act($p, 'RBAS', $id, 'forward_office', ['reference' => 'Tx 1']);
        $this->evidence($rec, 'RBAS', $id);
        $this->act($rec, 'RBAS', $id, 'record_outcome', ['reference' => 'DV 1', 'date' => '2026-12-01'])->assertSessionHasErrors('outcome');
        $this->act($rec, 'RBAS', $id, 'record_outcome', ['reference' => 'DV 1', 'date' => '2026-12-01', 'outcome' => 'paid'])->assertSessionHasNoErrors();
        $this->assertSame('paid', json_decode($this->case($id)->data, true)['finance_outcome']['result']);
    }

    // ------------------------------------------------------------------ 6 leave ledger

    public function test_leave_is_never_deducted_twice_when_two_people_approve_the_same_request()
    {
        $uid = DB::table('users')->insertGetId(['name' => 'Ana', 'email' => 'a@x.test', 'password' => 'x', 'serial_number' => 'LV-1', 'status' => 'Approved', 'mother_unit' => 'X']);
        LeaveCredits::post($uid, 'LV-1', 'annual', 'opening', 20, '2026-01-01', 'Opening', null, ['type' => 'admin', 'id' => 1, 'name' => 'HR']);
        $id = DB::table('leave_requests')->insertGetId(['user_id' => $uid, 'serial_number' => 'LV-1', 'leave_type' => 'ordinary',
            'start_date' => now()->addDays(10)->toDateString(), 'end_date' => now()->addDays(12)->toDateString(), 'days' => 3, 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now()]);
        // both reviewers loaded the request while it was pending
        $stale = DB::table('leave_requests')->where('id', $id)->first();
        $stale->name = 'Ana';
        $by = ['type' => 'admin', 'id' => 1, 'name' => 'HR'];
        $this->assertTrue(LeaveActions::decide($stale, 'approve', null, $by)[0]);
        $this->assertFalse(LeaveActions::decide($stale, 'approve', null, $by)[0]);
        $this->assertFalse(LeaveActions::decide($stale, 'decline', 'late', $by)[0]);
        $this->assertSame(1, DB::table('leave_credit_entries')->where('leave_request_id', $id)->where('kind', 'used')->count());
        $this->assertSame('approved', DB::table('leave_requests')->where('id', $id)->value('status'));
    }

    // ------------------------------------------------------------------ 9 policy activation

    public function test_policy_rule_cannot_activate_without_verified_source_or_by_its_drafter()
    {
        $super = $this->account(AdminUser::ROLE_SUPER);
        $rule = DB::table('policy_rules')->where('rule_key', 'pmc.awol.threshold')->first();
        $this->assertSame('inactive', $rule->status);
        // seed version: no effective date, source not verified
        $this->withSession($this->sess($super))->post("/admin/units-admin/rules/{$rule->id}/activate")->assertSessionHas('error');
        $this->assertSame('inactive', DB::table('policy_rules')->where('id', $rule->id)->value('status'));
        $this->withSession($this->sess($this->staff('PMC', 'head')))->post("/admin/units-admin/rules/{$rule->id}/activate")->assertForbidden();
        $this->activate('pmc.awol.threshold');
        $this->withSession($this->sess($super))->get('/admin/units-admin')->assertOk()->assertSee('pmc.awol.threshold');
    }

    // ------------------------------------------------------------------ every page renders

    public function test_every_unit_page_renders_for_its_head()
    {
        $person = $this->person('PG-1', $this->mepcom);
        $this->activate('hrpc.scheme.officer.regular');
        foreach (['HRPC', 'CMC', 'PMC', 'GAD', 'RBAS'] as $code) {
            $head = $this->staff($code, 'head,processor,reviewer,approver,recorder,sensitive_handler');
            $s = $this->sess($head);
            $this->withSession($s)->get("/admin/units/{$code}")->assertOk();
            $this->withSession($s)->get("/admin/units/{$code}/cases")->assertOk();
            $this->withSession($s)->get("/admin/units/{$code}/handoffs")->assertOk();
            foreach (\App\Support\Units\UnitCases::typesFor($code, $head->id) as $type => $def) {
                $this->withSession($s)->get("/admin/units/{$code}/cases/new?type={$type}")->assertOk()->assertSee(\App\Support\Units\UnitCases::newLabel($def['label']));
            }
        }
        $cmc = DB::table('functional_unit_members')->where('functional_unit_id', DB::table('functional_units')->where('code', 'CMC')->value('id'))->value('admin_user_id');
        $this->withSession($this->sess(AdminUser::find($cmc)))->get("/admin/units/CMC/career/{$person->id}")->assertOk()->assertSee('PG-1');
        $pmc = DB::table('functional_unit_members')->where('functional_unit_id', DB::table('functional_units')->where('code', 'PMC')->value('id'))->value('admin_user_id');
        $this->withSession($this->sess(AdminUser::find($pmc)))->get('/admin/units/PMC/leave')->assertOk();
        $gad = DB::table('functional_unit_members')->where('functional_unit_id', DB::table('functional_units')->where('code', 'GAD')->value('id'))->value('admin_user_id');
        $this->withSession($this->sess(AdminUser::find($gad)))->get('/admin/units/GAD/report')->assertOk();
        $hrpc = DB::table('functional_unit_members')->where('functional_unit_id', DB::table('functional_units')->where('code', 'HRPC')->value('id'))->value('admin_user_id');
        $this->withSession($this->sess(AdminUser::find($hrpc)))->get('/admin/units/HRPC/cycles')->assertOk();
        $super = $this->sess($this->account(AdminUser::ROLE_SUPER));
        $this->withSession($super)->get('/admin/units')->assertOk()->assertSee('RBAS');
        $this->withSession($super)->get('/admin/units-admin')->assertOk()->assertSee('Coast Guard Retirement and Benefits Administration Service');
    }

    public function test_sidebar_shows_only_the_accounts_own_unit_pages()
    {
        $hrpc = $this->staff('HRPC', 'head,processor,reviewer,approver,recorder');
        $html = $this->withSession($this->sess($hrpc))->get('/admin/units/HRPC')->assertOk()->getContent();
        $nav = substr($html, strpos($html, '<nav class="pcg-nav">'), 6000);
        $nav = substr($nav, 0, strpos($nav, '</nav>'));
        foreach (['HRPC · Human Resource Procurement Center', 'All cases', 'New application', 'Recruitment cycles', 'Handoffs', '/admin/units/HRPC/cases'] as $want) {
            $this->assertStringContainsString($want, $nav);
        }
        foreach (['CMC', 'PMC', 'GAD', 'RBAS', 'Units, staff and policies', 'Personnel'] as $not) {
            $this->assertStringNotContainsString($not, $nav);
        }
        $this->withSession($this->sess($hrpc))->get('/admin/units/HRPC/cycles')->assertOk();

        $cmc = $this->staff('CMC', 'head,processor');
        $this->withSession($this->sess($cmc))->get('/admin/units/CMC/career')->assertOk()->assertSee('Career profiles');
        $this->withSession($this->sess($cmc))->get('/admin/units/CMC/career?serial_number=NOPE')->assertRedirect(route('admin.units.career.search', 'CMC'));

        $super = $this->withSession($this->sess($this->account(AdminUser::ROLE_SUPER)))->get('/admin/units')->assertOk()->getContent();
        $this->assertStringContainsString('All units', $super);
        $this->assertStringContainsString('Units, staff and policies', $super);
    }

    public function test_career_profile_lists_awards_with_their_source()
    {
        $person = $this->person('AW-1', $this->mepcom);
        foreach (['reinlist_cg_awards_decorations' => true, 'reinlist_awards' => false, 'reinlist_civilian_awards' => false] as $table => $adj) {
            Schema::create($table, function (Blueprint $t) use ($adj, $table) {
                $t->id(); $t->string('serial_number')->nullable(); $t->unsignedBigInteger('applicant_id')->nullable();
                if ($table === 'reinlist_awards') { $t->string('category')->nullable(); }
                $t->string('type')->nullable(); $t->string('authority')->nullable();
                if ($adj) { $t->unsignedBigInteger('added_by')->nullable(); }
                $t->timestamps();
            });
        }
        DB::table('reinlist_cg_awards_decorations')->insert([
            ['serial_number' => 'aw-1', 'type' => 'Coast Guard Bronze Cross Medal', 'authority' => 'GO 12', 'added_by' => 1],
            ['serial_number' => 'AW-1', 'type' => 'Coast Guard Commendation Ribbon', 'authority' => null, 'added_by' => null],
            ['serial_number' => 'OTHER', 'type' => 'Not this person', 'authority' => null, 'added_by' => 1],
        ]);
        DB::table('reinlist_awards')->insert(['serial_number' => 'AW-1', 'category' => 'Military', 'type' => 'AFP Medal', 'authority' => 'GHQ']);
        DB::table('reinlist_civilian_awards')->insert(['serial_number' => 'AW-1', 'type' => 'Outstanding Volunteer', 'authority' => 'LGU']);

        $cmc = $this->staff('CMC', 'viewer');
        $this->withSession($this->sess($cmc))->get("/admin/units/CMC/career/{$person->id}")->assertOk()
            ->assertSee('4 awards and decorations')->assertSee('Coast Guard Bronze Cross Medal')->assertSee('Recorded by the Adjutant')
            ->assertSee('Coast Guard Commendation Ribbon')->assertSee('Declared in the SOI')->assertSee('AFP Medal')->assertSee('Outstanding Volunteer')
            ->assertDontSee('Not this person')->assertDontSee('00:00:00');
    }

    public function test_handoffs_respect_scope_and_are_not_recorded_twice_and_beneficiary_needs_another_verifier()
    {
        $this->person('HS-IN', $this->mssc);
        $this->person('HS-OUT', $this->mepcom);
        $p = $this->staff('RBAS', 'processor,recorder');
        $in = $this->create($p, 'RBAS', ['type' => 'rbas_claim', 'serial_number' => 'HS-IN', 'claim_type' => 'benefit_claim']);
        $out = $this->create($p, 'RBAS', ['type' => 'rbas_claim', 'serial_number' => 'HS-OUT', 'claim_type' => 'benefit_claim']);
        foreach ([$in, $out] as $id) {
            $this->withSession($this->sess($p))->post("/admin/units/RBAS/cases/{$id}/handoff", ['purpose' => 'service_history', 'to_unit' => 'PMC'])->assertSessionHas('success');
        }
        $hIn = DB::table('unit_handoffs')->where('case_id', $in)->value('id');
        $hOut = DB::table('unit_handoffs')->where('case_id', $out)->value('id');

        $scoped = $this->staff('PMC', 'processor', $this->mssc);
        $s = $this->sess($scoped);
        $this->withSession($s)->get('/admin/units/PMC/handoffs')->assertOk()->assertSee('HS-IN')->assertDontSee('HS-OUT');
        $this->withSession($s)->get('/admin/units/PMC')->assertOk();
        $this->withSession($s)->post("/admin/units/PMC/handoffs/{$hOut}/acknowledge")->assertNotFound();
        $this->withSession($s)->post("/admin/units/PMC/handoffs/{$hIn}/acknowledge")->assertSessionHas('success');
        $this->withSession($s)->post("/admin/units/PMC/handoffs/{$hIn}/acknowledge")->assertSessionHas('error');
        $this->assertSame(1, DB::table('unit_case_events')->where('case_id', $in)->where('code', 'handoff.acknowledged')->count());
        $this->withSession($s)->post("/admin/units/PMC/handoffs/{$hIn}/complete", ['attach_history' => 1])->assertSessionHas('success');
        $this->withSession($s)->post("/admin/units/PMC/handoffs/{$hIn}/complete")->assertSessionHas('error');
        $this->assertStringContainsString('HS-IN', (string) DB::table('unit_handoffs')->where('id', $hIn)->value('response'));

        // the preparer cannot verify a beneficiary of their own case; another recorder can
        $this->withSession($this->sess($p))->post("/admin/units/RBAS/cases/{$in}/beneficiaries", ['name' => 'Maria', 'relationship' => 'Spouse'])->assertSessionHas('success');
        $ben = DB::table('unit_case_beneficiaries')->value('id');
        $this->withSession($this->sess($p))->post("/admin/units/RBAS/cases/{$in}/beneficiaries/{$ben}", ['status' => 'verified', 'reference' => 'Cert 1'])->assertSessionHasErrors('status');
        $this->withSession($this->sess($this->staff('RBAS', 'recorder')))->post("/admin/units/RBAS/cases/{$in}/beneficiaries/{$ben}", ['status' => 'verified', 'reference' => 'Cert 1'])->assertSessionHas('success');
        $this->assertSame('verified', DB::table('unit_case_beneficiaries')->where('id', $ben)->value('status'));

        // legal hold needs a reason
        $head = $this->staff('RBAS', 'head');
        $this->withSession($this->sess($head))->post("/admin/units/RBAS/cases/{$in}/legal-hold", ['legal_hold' => 1])->assertSessionHasErrors('reason');
        $this->withSession($this->sess($head))->post("/admin/units/RBAS/cases/{$in}/legal-hold", ['legal_hold' => 1, 'reason' => 'Pending claim dispute'])->assertSessionHas('success');
        $this->assertTrue((bool) DB::table('unit_cases')->where('id', $in)->value('legal_hold'));
    }

    public function test_hrpc_applicants_have_their_own_table_and_the_legacy_applicants_name_is_left_alone()
    {
        $this->assertTrue(Schema::hasTable('hrpc_applicants'));
        $this->assertFalse(Schema::hasTable('applicants'));   // the units migrations never create or change "applicants"
        $migration = require base_path('database/migrations/2026_12_02_000001_create_hrpc_applicants_table.php');
        $migration->up();                                      // idempotent
        $this->assertTrue(Schema::hasColumn('hrpc_applicants', 'match_key'));
    }
}
