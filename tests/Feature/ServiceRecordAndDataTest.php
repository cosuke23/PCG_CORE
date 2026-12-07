<?php

namespace Tests\Feature;

use App\Models\OrgUnit;
use App\Models\Personnel;
use App\Models\PersonnelAssignment;
use App\Models\Promotion;
use App\Models\Rank;
use App\Support\Archiver;
use App\Support\FileCrypto;
use App\Support\Reconciliation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Remaining TOR partials (owner request 2026-12-07): full service record (1.2), data reconciliation
 * after a migration (pcg:reconcile) and retention archiving (pcg:archive).
 */
class ServiceRecordAndDataTest extends TestCase
{
    use RefreshDatabase;

    private OrgUnit $mepcom;
    private OrgUnit $mssc;
    private OrgUnit $meplef;
    private string $root;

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
        $this->root = storage_path('framework/testing/archives');
        File::deleteDirectory($this->root);
        config(['pcg.archive.root' => $this->root]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function hr(?OrgUnit $scope = null): array
    {
        return ['admin_logged_in' => true, 'admin_role' => 'hr_admin', 'admin_email' => 'hr@test'] + ($scope ? ['admin_org_unit_id' => $scope->id] : []);
    }

    private function person(string $serial, OrgUnit $unit, string $rank = 'PO2'): Personnel
    {
        $p = Personnel::create(['serial_number' => $serial, 'full_name' => 'Juan Dela Cruz', 'rank_id' => Rank::where('code', $rank)->value('id'),
            'classification' => 'non_officer', 'date_entered_service' => '2012-03-01']);
        PersonnelAssignment::create(['personnel_id' => $p->id, 'org_unit_id' => $unit->id, 'start_date' => '2020-01-01', 'position' => 'Operations NCO', 'order_reference' => 'GO 20-01']);

        return $p;
    }

    public function test_service_record_puts_the_career_in_order_and_is_scoped_and_audited()
    {
        $p = $this->person('MEP-1', $this->meplef);
        PersonnelAssignment::create(['personnel_id' => $p->id, 'org_unit_id' => $this->mssc->id, 'start_date' => '2015-01-01', 'end_date' => '2019-12-31', 'order_reference' => 'GO 15-07']);
        Promotion::create(['personnel_id' => $p->id, 'from_rank_id' => Rank::where('code', 'PO3')->value('id'), 'to_rank_id' => Rank::where('code', 'PO2')->value('id'), 'effective_date' => '2021-05-01', 'order_reference' => 'PO 21-3']);
        DB::table('leave_requests')->insert(['user_id' => 1, 'serial_number' => 'MEP-1', 'leave_type' => 'ordinary', 'start_date' => '2024-04-01', 'end_date' => '2024-04-05', 'days' => 5, 'reason' => 'private matter', 'status' => 'Approved', 'created_at' => now(), 'updated_at' => now()]);

        $res = $this->withSession($this->hr())->get("/admin/personnel/{$p->id}/service-record")->assertOk();
        $res->assertSeeInOrder(['Entered the service', 'Assigned to MSSC', 'Assigned to MEPLEF as Operations NCO', 'Promoted from PO3 to PO2']);
        $res->assertSee('GO 15-07')->assertSee('PO 21-3')->assertSee('2024')->assertDontSee('private matter');
        $res->assertSee('nonce=', false);
        $this->assertTrue(DB::table('admin_audit_logs')->where('action', 'personnel.service_record_viewed')->exists());

        $csv = $this->withSession($this->hr())->get("/admin/personnel/{$p->id}/service-record?format=csv")->assertOk();
        $body = $csv->streamedContent();
        $this->assertStringContainsString('Date,Event,Details', $body);
        $this->assertStringContainsString('Promoted from PO3 to PO2', $body);
        $this->assertTrue(DB::table('admin_audit_logs')->where('action', 'personnel.service_record_exported')->exists());

        // an admin scoped to MSSC cannot open a MEPLEF member's record
        $this->withSession($this->hr($this->mssc))->get("/admin/personnel/{$p->id}/service-record")->assertNotFound();
        $this->flushSession();
        $this->get("/admin/personnel/{$p->id}/service-record")->assertRedirect();
        // the personnel page links to it
        $this->withSession($this->hr())->get("/admin/personnel/{$p->id}")->assertSee("/admin/personnel/{$p->id}/service-record", false);
    }

    public function test_reconciliation_finds_disagreements_and_names_the_fix()
    {
        $ok = $this->person('MEP-1', $this->meplef);
        DB::table('users')->insert(['name' => 'A', 'email' => 'a@x', 'password' => 'x', 'serial_number' => 'MEP-1', 'rank' => 'PO2', 'mother_unit' => 'MEPLEF', 'status' => 'Approved']);
        DB::table('users')->insert(['name' => 'B', 'email' => 'b@x', 'password' => 'x', 'serial_number' => 'MEP-2', 'rank' => 'PO1', 'mother_unit' => 'MEPLEF', 'status' => 'approved']); // no personnel record
        $twice = $this->person('MEP-3', $this->meplef);
        PersonnelAssignment::create(['personnel_id' => $twice->id, 'org_unit_id' => $this->mssc->id, 'start_date' => '2021-01-01']); // second open assignment
        DB::table('users')->insert(['name' => 'C', 'email' => 'c@x', 'password' => 'x', 'serial_number' => 'MEP-3', 'rank' => 'PO3', 'mother_unit' => 'MEPLEF', 'status' => 'Approved']); // rank differs

        $checks = collect(Reconciliation::run())->keyBy('key');
        $this->assertSame(['MEP-2'], $checks['accounts_without_personnel']['serials']);
        $this->assertSame(['MEP-3'], $checks['several_open_assignments']['serials']);
        $this->assertContains('MEP-3', $checks['rank_differs']['serials']);
        $this->assertSame(0, $checks['duplicate_accounts']['count']);
        $this->assertStringContainsString('pcg:personnel-sync', $checks['accounts_without_personnel']['fix']);

        $this->artisan('pcg:reconcile --details')->expectsOutputToContain('MEP-2')->assertExitCode(0);
        $this->artisan('pcg:reconcile --fail-on-error')->assertExitCode(1);
        $this->assertSame(0, DB::table('personnel_assignments')->where('personnel_id', $ok->id)->whereNotNull('end_date')->count(), 'read-only');
    }

    public function test_archiving_copies_encrypted_and_removal_needs_approval_and_deletes_only_what_was_archived()
    {
        config(['pcg.privacy.retention.contact_message_days' => 365]);
        $old = [];
        for ($i = 1; $i <= 3; $i++) {
            $old[] = DB::table('contact_messages')->insertGetId(['name' => 'Old ' . $i, 'email' => "o{$i}@x", 'subject' => 's', 'message' => 'secret text ' . $i, 'created_at' => now()->subDays(400), 'updated_at' => now()->subDays(400)]);
        }
        $new = DB::table('contact_messages')->insertGetId(['name' => 'New', 'email' => 'n@x', 'subject' => 's', 'message' => 'recent', 'created_at' => now()->subDays(10), 'updated_at' => now()]);

        $this->artisan('pcg:archive copy contact_messages')->expectsOutputToContain('Dry run: 3')->assertExitCode(0);
        $this->assertDirectoryDoesNotExist($this->root);

        $m = Archiver::archive('contact_messages', 'test');
        $this->assertSame(3, $m['rows']);
        $part = $this->root . '/' . $m['archive'] . '/' . $m['parts'][0]['file'];
        $this->assertTrue(FileCrypto::isEncrypted($part));
        $this->assertStringNotContainsString('secret text', (string) file_get_contents($part));
        $this->assertStringNotContainsString('Old 1', (string) file_get_contents($this->root . '/' . $m['archive'] . '/manifest.json'));
        $this->assertSame($old, Archiver::verify($m['archive']));
        $this->assertSame(4, DB::table('contact_messages')->count(), 'copying never changes the database');

        // removal: refused without approval, dry run without --apply
        $this->artisan('pcg:archive remove ' . $m['archive'] . ' --apply')->assertExitCode(1);
        $this->artisan('pcg:archive remove ' . $m['archive'])->expectsOutputToContain('Dry run')->assertExitCode(0);
        $this->assertSame(4, DB::table('contact_messages')->count());

        // a row made recent again after archiving is not deleted
        DB::table('contact_messages')->where('id', $old[2])->update(['created_at' => now()]);
        $this->artisan('pcg:archive remove ' . $m['archive'] . ' --approval="DPO memo 2026-12" --apply')->expectsOutputToContain('Removed 2')->assertExitCode(0);
        $this->assertEqualsCanonicalizing([$old[2], $new], DB::table('contact_messages')->pluck('id')->all());
        $this->assertTrue(DB::table('admin_audit_logs')->where('action', 'data.archive_removed')->exists());
        $this->artisan('pcg:archive remove ' . $m['archive'] . ' --approval="x" --apply')->expectsOutputToContain('already removed')->assertExitCode(1);
        $this->artisan('pcg:archive list')->expectsOutputToContain($m['archive'])->assertExitCode(0);
    }

    public function test_a_damaged_archive_is_detected()
    {
        DB::table('contact_messages')->insert(['name' => 'Old', 'email' => 'o@x', 'subject' => 's', 'message' => 'm', 'created_at' => now()->subDays(800), 'updated_at' => now()->subDays(800)]);
        $m = Archiver::archive('contact_messages');
        $f = $this->root . '/' . $m['archive'] . '/' . $m['parts'][0]['file'];
        $bytes = file_get_contents($f);
        file_put_contents($f, substr($bytes, 0, -5));
        $this->artisan('pcg:archive verify ' . $m['archive'])->assertExitCode(1);
        $this->artisan('pcg:archive remove ' . $m['archive'] . ' --approval="x" --apply')->assertExitCode(1);
        $this->assertSame(1, DB::table('contact_messages')->count());
        $this->artisan('pcg:archive verify ../etc')->assertExitCode(1);
    }
}
