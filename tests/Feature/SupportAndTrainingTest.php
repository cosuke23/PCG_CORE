<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\OrgUnit;
use App\Models\Personnel;
use App\Models\PersonnelAssignment;
use App\Models\Rank;
use App\Models\User;
use App\Support\SupportTickets;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Support tickets with SLA, in-app user manuals and HRMIS training records (TOR deliverables). */
class SupportAndTrainingTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;
    private User $bob;
    private array $super;
    private array $hr;
    private array $hrMssc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Mail::fake();
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->string('rank')->nullable();
            $t->string('serial_number')->nullable(); $t->string('status')->nullable(); $t->string('mother_unit')->nullable();
            $t->rememberToken(); $t->timestamps();
        });
        $this->ana = User::forceCreate(['name' => 'Ana Reyes', 'email' => 'ana@x.test', 'password' => bcrypt('x'), 'rank' => 'PO2', 'serial_number' => 'S-1', 'status' => 'Approved']);
        $this->bob = User::forceCreate(['name' => 'Bob Cruz', 'email' => 'bob@x.test', 'password' => bcrypt('x'), 'serial_number' => 'S-2', 'status' => 'Approved']);
        $mssc = OrgUnit::where('code', 'MSSC')->first();
        $s = AdminUser::create(['name' => 'Support Officer', 'email' => 'sup@x.test', 'password' => 'x', 'role' => 'super_admin', 'is_active' => true]);
        $h = AdminUser::create(['name' => 'HR One', 'email' => 'hr@x.test', 'password' => 'x', 'role' => 'hr_admin', 'is_active' => true]);
        $m = AdminUser::create(['name' => 'HR MSSC', 'email' => 'hrm@x.test', 'password' => 'x', 'role' => 'hr_admin', 'org_unit_id' => $mssc->id, 'is_active' => true]);
        $sess = fn ($u) => ['admin_logged_in' => true, 'admin_role' => $u->role, 'admin_user_id' => $u->id, 'admin_email' => $u->email, 'admin_name' => $u->name]
            + ($u->org_unit_id ? ['admin_org_unit_id' => $u->org_unit_id] : []);
        $this->super = $sess($s);
        $this->hr = $sess($h);
        $this->hrMssc = $sess($m);
    }

    private function as(User $u): static
    {
        $this->flushSession();
        auth()->forgetGuards();

        return $this->actingAs($u);
    }

    private function admin(array $session): static
    {
        $this->flushSession();
        auth()->forgetGuards();

        return $this->withSession($session);
    }

    private function file(array $over = []): array
    {
        return $over + ['category' => 'error', 'severity' => 'normal', 'subject' => 'Upload button does nothing', 'description' => 'On Upload documents the button does nothing.'];
    }

    // ------------------------------------------------------------------ tickets

    public function test_member_files_a_ticket_with_sla_due_times_and_sees_only_their_own()
    {
        $this->freezeTime();
        $this->as($this->ana)->post('/support', $this->file())->assertRedirect();
        $t = DB::table('support_tickets')->first();
        $this->assertMatchesRegularExpression('/^HD-\d{4}-00001$/', $t->reference);
        $this->assertSame('member', $t->requester_type);
        $this->assertSame('PO2 Ana Reyes', $t->requester_name);
        $this->assertSame(now()->addHours(8)->format('Y-m-d H:i:s'), \Illuminate\Support\Carbon::parse($t->response_due_at)->format('Y-m-d H:i:s'));
        $this->assertSame(now()->addHours(72)->format('Y-m-d H:i:s'), \Illuminate\Support\Carbon::parse($t->resolution_due_at)->format('Y-m-d H:i:s'));
        $this->assertTrue(DB::table('admin_audit_logs')->where('action', 'support.ticket_filed')->exists());

        $this->get('/support')->assertOk()->assertSee('1 ticket is waiting')->assertSee($t->reference);
        $this->get("/support/{$t->id}")->assertOk()->assertSee('Upload button does nothing');

        $this->as($this->bob)->get("/support/{$t->id}")->assertNotFound();
        $this->get('/support')->assertOk()->assertDontSee($t->reference);
        $this->post("/support/{$t->id}/reply", ['body' => 'me too'])->assertNotFound();

        $this->post('/support', ['category' => 'error', 'severity' => 'urgent', 'subject' => 'x', 'description' => 'y'])->assertSessionHasErrors('severity');
    }

    public function test_support_works_the_ticket_through_its_statuses_and_the_member_is_notified()
    {
        $this->as($this->ana)->post('/support', $this->file());
        $t = DB::table('support_tickets')->first();

        // other admins see only their own tickets and cannot change status
        $this->admin($this->hr)->get('/admin/support')->assertOk()->assertDontSee($t->reference);
        $this->get("/admin/support/{$t->id}")->assertNotFound();
        $this->post("/admin/support/{$t->id}/status", ['status' => 'resolved', 'note' => 'x'])->assertForbidden();

        $this->admin($this->super)->get('/admin/support')->assertOk()->assertSee($t->reference)->assertSee('PO2 Ana Reyes');
        $this->post("/admin/support/{$t->id}/reply", ['body' => 'Checking the logs.', 'internal' => '1']);
        $this->post("/admin/support/{$t->id}/reply", ['body' => 'Please try again after clearing the page.']);
        $t = SupportTickets::find($t->id);
        $this->assertSame('acknowledged', $t->status);
        $this->assertNotNull($t->responded_at);
        $this->assertDatabaseHas('member_notifications', ['user_id' => $this->ana->id, 'kind' => 'support']);

        $this->post("/admin/support/{$t->id}/status", ['status' => 'closed'])->assertSessionHas('error');        // not allowed from acknowledged
        $this->post("/admin/support/{$t->id}/status", ['status' => 'resolved'])->assertSessionHasErrors('note');  // say what was done
        $this->post("/admin/support/{$t->id}/status", ['status' => 'resolved', 'note' => 'Fixed in release 1.2.'])->assertSessionHas('success');
        $this->post("/admin/support/{$t->id}/assign", ['assigned_to' => $this->super['admin_user_id']])->assertSessionHas('success');

        // the member does not see the internal note; replying reopens; closing ends it
        $this->as($this->ana)->get("/support/{$t->id}")->assertOk()->assertSee('Please try again')->assertSee('Fixed in release 1.2.')->assertDontSee('Checking the logs.');
        $this->post("/support/{$t->id}/reply", ['body' => 'Still broken on my phone.']);
        $t = SupportTickets::find($t->id);
        $this->assertSame('in_progress', $t->status);
        $this->assertSame(1, (int) $t->reopened_count);
        $this->post("/support/{$t->id}/reply", ['action' => 'close'])->assertForbidden();                  // not resolved yet

        $this->admin($this->super)->post("/admin/support/{$t->id}/status", ['status' => 'resolved', 'note' => 'Phone layout fixed.']);
        $this->as($this->ana)->post("/support/{$t->id}/reply", ['action' => 'close'])->assertSessionHas('success');
        $this->assertSame('closed', SupportTickets::find($t->id)->status);
        $this->post("/support/{$t->id}/reply", ['body' => 'again'])->assertSessionHas('error');
        $this->assertGreaterThanOrEqual(8, DB::table('support_ticket_events')->where('ticket_id', $t->id)->count());
    }

    public function test_unit_checkers_and_admins_file_their_own_tickets()
    {
        $this->admin($this->hr)->post('/admin/support', $this->file(['subject' => 'Report export is empty']))->assertRedirect();
        $this->assertDatabaseHas('support_tickets', ['requester_type' => 'admin', 'requester_id' => $this->hr['admin_user_id'], 'requester_name' => 'HR One']);
        $this->get('/admin/support')->assertSee('Report export is empty');
        $this->admin($this->hrMssc)->get('/admin/support')->assertDontSee('Report export is empty');

        Schema::create('unit_users', function (Blueprint $t) {
            $t->id(); $t->string('full_name')->nullable(); $t->string('email'); $t->string('password')->nullable();
            $t->string('role')->nullable(); $t->string('unit_name')->nullable(); $t->boolean('is_active')->default(true);
            $t->boolean('must_change_password')->default(false); $t->timestamps();
        });
        $uid = DB::table('unit_users')->insertGetId(['full_name' => 'Checker One', 'email' => 'c1@x.test', 'password' => bcrypt('x'), 'unit_name' => 'MEPLEF',
            'role' => \App\Models\UnitUser::ROLE_UNIT, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->flushSession();
        $unit = ['unit_logged_in' => true, 'unit_user_id' => $uid, 'unit_full_name' => 'Checker One', 'unit_email' => 'c1@x.test', 'unit_role' => \App\Models\UnitUser::ROLE_UNIT, 'unit_name' => 'MEPLEF'];
        $this->withSession($unit)->post('/unit/support', $this->file(['subject' => 'Queue does not load']))->assertRedirect();
        $this->assertDatabaseHas('support_tickets', ['requester_type' => 'unit', 'requester_id' => $uid]);
        $this->withSession($unit)->get('/unit/support')->assertOk()->assertSee('Queue does not load')->assertDontSee('Report export is empty');
    }

    public function test_critical_tickets_alert_support_and_the_sla_report_counts_breaches()
    {
        $this->as($this->ana)->post('/support', $this->file(['severity' => 'critical', 'subject' => 'Nobody can sign in']));
        Mail::assertSent(\App\Mail\SystemAlert::class);

        $this->travel(3)->hours();   // past the 2-hour critical response target, nobody answered
        $this->admin($this->super)->get('/admin/support')->assertSee('Overdue');
        $this->get('/admin/support/report')->assertOk()->assertSee('1 SLA target missed');
        $csv = $this->get('/admin/support/report?format=csv')->streamedContent();
        $this->assertStringContainsString('critical', $csv);
        $this->assertStringContainsString('breached', $csv);
        $this->assertStringNotContainsString('Nobody can sign in', $csv);   // subjects stay out of exports
        $this->admin($this->hr)->get('/admin/support/report')->assertForbidden();
    }

    public function test_sla_state()
    {
        $t = (object) ['responded_at' => '2026-01-01 09:00:00', 'response_due_at' => '2026-01-01 10:00:00', 'resolved_at' => null, 'status' => 'in_progress',
            'closed_at' => null, 'resolution_due_at' => '2026-01-02 10:00:00'];
        $this->assertSame(['response' => 'met', 'resolution' => 'running'], SupportTickets::slaState($t, \Illuminate\Support\Carbon::parse('2026-01-01 12:00:00')));
        $this->assertSame('breached', SupportTickets::slaState($t, \Illuminate\Support\Carbon::parse('2026-01-03 00:00:00'))['resolution']);
        $t->responded_at = '2026-01-01 11:00:00';
        $this->assertSame('breached', SupportTickets::slaState($t)['response']);
    }

    // ------------------------------------------------------------------ manuals

    public function test_manuals_are_shown_by_audience()
    {
        $this->as($this->ana)->get('/help')->assertOk()->assertSee('Member manual');
        $this->get('/help/hr-admin')->assertNotFound();
        $this->admin($this->hr)->get('/admin/help')->assertOk()->assertSee('HR administrator manual');
        $this->get('/admin/help/super-admin')->assertNotFound();
        $this->admin($this->super)->get('/admin/help')->assertOk()->assertSee('HR administrator manual')->assertSee('Unit and M1 checker manual');
        $this->get('/admin/help/../../.env')->assertNotFound();
    }

    public function test_manual_html_is_stripped()
    {
        $html = \Illuminate\Support\Str::markdown("# T\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1))", ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_manual_is_grouped_into_topics()
    {
        [$intro, $sections] = \App\Http\Controllers\HelpController::sections(\Illuminate\Support\Str::markdown("# T\n\nHi\n\n## Contents\n\n1. A\n\n## 1. A\n\nBody A\n\n### Sub\n\nx\n\n## 2. B\n\nBody B"));
        $this->assertStringContainsString('<h1>T</h1>', $intro);
        $this->assertSame(['1. A', '2. B'], array_column($sections, 'title'));
        $this->assertStringContainsString('<h3>Sub</h3>', $sections[0]['body']);
        $this->as($this->ana)->get('/help')->assertOk()->assertSee('pcg-manual__section', false);
    }

    // ------------------------------------------------------------------ training records

    public function test_training_sessions_attendance_print_and_csv_within_scope()
    {
        $mepcom = OrgUnit::where('code', 'MEPCOM')->first();
        $mssc = OrgUnit::where('code', 'MSSC')->first();
        $p = Personnel::create(['serial_number' => 'S-1', 'full_name' => 'Ana Reyes', 'rank_id' => Rank::where('code', 'PO2')->value('id')]);
        PersonnelAssignment::create(['personnel_id' => $p->id, 'org_unit_id' => $mepcom->id, 'start_date' => '2024-01-01']);

        $this->admin($this->hr)->post('/admin/training-records', ['title' => 'HRMIS for unit checkers', 'audience' => 'unit_checker', 'session_date' => '2026-12-15',
            'start_time' => '09:00', 'end_time' => '12:00', 'venue' => 'MEPCOM conference room', 'agenda' => "Review queue\nLeave approval", 'org_unit_id' => $mepcom->id])->assertRedirect();
        $id = DB::table('system_trainings')->value('id');
        $this->post("/admin/training-records/$id/people", ['serial_number' => 'S-1', 'role' => 'Unit checker'])->assertSessionHas('success');
        $this->post("/admin/training-records/$id/people", ['serial_number' => 'S-1'])->assertSessionHas('error');               // already listed
        $this->post("/admin/training-records/$id/people", ['serial_number' => 'NOPE'])->assertSessionHasErrors('serial_number');
        $this->post("/admin/training-records/$id/people", ['participant_name' => 'Guest from CGHRMC', 'unit' => 'CGHRMC']);
        $row = DB::table('system_training_attendance')->where('serial_number', 'S-1')->first();
        $this->assertSame('PO2', $row->rank);
        $this->assertSame('MEPCOM', $row->unit);

        $this->post("/admin/training-records/$id/status", ['status' => 'held']);
        $this->post("/admin/training-records/$id/attendance", ['present' => [$row->id], 'remarks' => [$row->id => 'Passed the exercise']])->assertSessionHas('success');
        $this->post("/admin/training-records/$id/people/{$row->id}/remove")->assertSessionHas('error');                       // a held session's list is a record
        $this->get("/admin/training-records/$id")->assertOk()->assertSee('1 of 2 attended')->assertSee('Unit and M1 checker manual');
        $this->get("/admin/training-records/$id/print")->assertOk()->assertSee('HRMIS training attendance sheet')->assertSee('PO2 Ana Reyes');
        $csv = $this->get('/admin/training-records/export')->streamedContent();
        $this->assertStringContainsString('Ana Reyes', $csv);
        $this->assertStringContainsString('Passed the exercise', $csv);
        $this->get('/admin/training-records')->assertOk()->assertSee('HRMIS for unit checkers');

        // another command's HR does not see it; the auditor sees but cannot change
        $this->admin($this->hrMssc)->get("/admin/training-records/$id")->assertNotFound();
        $this->post('/admin/training-records', ['title' => 'x', 'audience' => 'member', 'session_date' => '2026-12-20', 'org_unit_id' => $mepcom->id])->assertSessionHasErrors('org_unit_id');
        $this->admin(['admin_logged_in' => true, 'admin_role' => 'auditor'])->get("/admin/training-records/$id")->assertOk();
        $this->post("/admin/training-records/$id/status", ['status' => 'cancelled', 'cancel_reason' => 'x'])->assertForbidden();
        $this->assertTrue(DB::table('admin_audit_logs')->where('action', 'training_records.attendance_saved')->exists());
        $this->assertNotNull($mssc);
    }

    public function test_access_follows_the_roles()
    {
        $this->get('/support')->assertRedirect();
        $this->get('/unit/support')->assertRedirect();
        foreach (['records_reviewer', 'lms_admin', 'adjutant', 'reenlistment_admin'] as $role) {
            $this->admin(['admin_logged_in' => true, 'admin_role' => $role])->get('/admin/training-records')->assertForbidden();
        }
        $this->admin(['admin_logged_in' => true, 'admin_role' => 'adjutant'])->get('/admin/support')->assertOk();
    }
}
