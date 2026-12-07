<?php

namespace Tests\Feature;

use App\Models\OrgUnit;
use App\Models\Personnel;
use App\Models\PersonnelAssignment;
use App\Support\ApiClients;
use App\Support\Attendance;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** NUP attendance (TOR V5 1.6, owner request 2026-12-08). Today is Wednesday 2026-12-09, noon in Manila. */
class AttendanceTest extends TestCase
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
        $this->travelTo(Carbon::parse('2026-12-09 12:00:00', 'Asia/Manila'));
        config(['pcg.leave.holidays' => ['2026-12-02']]);
        $this->mepcom = OrgUnit::where('code', 'MEPCOM')->first();
        $this->mssc = OrgUnit::where('code', 'MSSC')->first();
    }

    private function hr(?OrgUnit $scope = null, string $role = 'hr_admin'): array
    {
        return ['admin_logged_in' => true, 'admin_role' => $role] + ($scope ? ['admin_org_unit_id' => $scope->id] : []);
    }

    private function nup(string $serial, OrgUnit $unit, ?string $deviceId, string $name = 'Ana Reyes'): Personnel
    {
        $p = Personnel::create(['serial_number' => $serial, 'full_name' => $name, 'last_name' => explode(' ', $name)[1] ?? $name, 'first_name' => explode(' ', $name)[0]]);
        PersonnelAssignment::create(['personnel_id' => $p->id, 'org_unit_id' => $unit->id, 'start_date' => '2020-01-01']);
        DB::table('attendance_enrollments')->insert(['personnel_id' => $p->id, 'device_user_id' => $deviceId, 'category' => 'nup', 'is_active' => true,
            'created_at' => '2026-11-30 00:00:00', 'updated_at' => now()]);

        return $p;
    }

    private function punch(Personnel $p, string $time, ?string $dir = null): void
    {
        DB::table('attendance_punches')->insert(['personnel_id' => $p->id, 'punched_at' => $time, 'direction' => $dir, 'source' => 'import',
            'fingerprint' => Attendance::fingerprint($p->id, $time), 'created_at' => now()]);
    }

    public function test_days_are_worked_out_from_punches_leave_holidays_and_office_hours()
    {
        $p = $this->nup('NUP-1', $this->mepcom, '17');
        $this->punch($p, '2026-12-01 08:00:00');                             // Tue: one punch only
        $this->punch($p, '2026-12-07 08:10:00', 'in');                       // Mon: 10 minutes late
        $this->punch($p, '2026-12-07 17:00:00', 'out');
        $this->punch($p, '2026-12-08 07:55:00');                             // Tue: left 30 minutes early
        $this->punch($p, '2026-12-08 12:05:00');
        $this->punch($p, '2026-12-08 16:30:00');
        DB::table('leave_requests')->insert(['user_id' => 1, 'serial_number' => 'NUP-1', 'leave_type' => 'ordinary', 'start_date' => '2026-12-03',
            'end_date' => '2026-12-03', 'days' => 1, 'status' => 'Approved', 'created_at' => now(), 'updated_at' => now()]);

        $days = Attendance::days(collect([$p]), '2026-11-27', '2026-12-09')[$p->id];
        $s = fn ($d) => $days[$d]->status;
        $this->assertSame('not_enrolled', $s('2026-11-27'));
        $this->assertSame('incomplete', $s('2026-12-01'));
        $this->assertSame('holiday', $s('2026-12-02'));
        $this->assertSame('on_leave', $s('2026-12-03'));
        $this->assertSame('absent', $s('2026-12-04'));
        $this->assertSame('rest_day', $s('2026-12-05'));
        $this->assertSame('late', $s('2026-12-07'));
        $this->assertSame(10, $days['2026-12-07']->late);
        $this->assertSame(470, $days['2026-12-07']->worked);                 // 08:10-17:00 minus the lunch hour
        $this->assertSame('present', $s('2026-12-08'));
        $this->assertSame(['07:55', '16:30', 30, 0], [$days['2026-12-08']->in, $days['2026-12-08']->out, $days['2026-12-08']->undertime, $days['2026-12-08']->late]);
        $this->assertSame('pending', $s('2026-12-09'));                      // today, before the end of office hours

        $t = Attendance::totals($days);   // Mon Nov 30 (enrolled, no punch) is the second absence; today is not counted yet
        $this->assertSame([6, 2, 1, 2, 1, 1], [$t['working_days'], $t['present'], $t['late'], $t['absent'], $t['incomplete'], $t['on_leave']]);
    }

    public function test_a_time_clock_log_is_checked_then_saved_once()
    {
        $p = $this->nup('NUP-1', $this->mepcom, '17');
        $log = "   17\t2026-12-07 07:58:12\t1\t0\t1\t0\n   17\t2026-12-07 17:02:40\t1\t1\t1\t0\n   99\t2026-12-07 08:00:00\t1\t0\n   17\t2026-12-10 08:00:00\t1\t0\ngarbage\n";
        $file = fn () => UploadedFile::fake()->createWithContent('1_attlog.dat', $log);

        $this->withSession($this->hr())->post('/admin/attendance/import', ['file' => $file()])->assertOk()
            ->assertSee('2 new punches ready to save')->assertSee('Nobody enrolled for attendance has this user number')->assertSee('in the future');
        $this->assertSame(0, DB::table('attendance_punches')->count());
        $token = session('attendance_import')['token'];
        $this->post('/admin/attendance/import/confirm', ['token' => $token])->assertRedirect('/admin/attendance');
        $this->assertSame(['in', 'out'], DB::table('attendance_punches')->orderBy('punched_at')->pluck('direction')->all());

        $this->flushSession();
        $this->withSession($this->hr())->post('/admin/attendance/import', ['file' => $file()])->assertOk()->assertSee('0 new punches');
        $this->assertSame(2, DB::table('attendance_punches')->count());
        $this->assertTrue(DB::table('admin_audit_logs')->where('action', 'attendance.imported')->exists());
    }

    public function test_csv_with_date_and_time_columns_and_serials_and_scope()
    {
        $this->nup('NUP-1', $this->mepcom, null);
        $this->nup('NUP-2', $this->mssc, null, 'Ben Cruz');
        $csv = "Serial,Name,Date,Time,In/Out\nNUP-1,Ana,12/07/2026,8:01 AM,C/In\nNUP-2,Ben,2026-12-07,08:03,in\n";
        $mssc = $this->hr($this->mssc);
        $this->withSession($mssc)->post('/admin/attendance/import', ['file' => UploadedFile::fake()->createWithContent('log.csv', $csv)])
            ->assertOk()->assertSee('1 new punch ready to save')->assertSee('not in your unit or command');
        $rows = session('attendance_import')['rows'];
        $this->assertCount(1, $rows);
        $this->assertSame('2026-12-07 08:03:00', $rows[0]['time']);

        $parsed = Attendance::parseFile($csv);
        $this->assertSame('12/07/2026 8:01 AM', $parsed['rows'][0]['time']);
        $this->assertSame('2026-12-07 08:01:00', Attendance::parseTime('12/07/2026 8:01 AM')->format('Y-m-d H:i:s'));
        $this->assertSame('in', Attendance::direction('C/In'));
        $this->assertSame('2026-12-07 08:00:00', Attendance::parseTime('2026-12-07T00:00:00Z')->format('Y-m-d H:i:s'));
    }

    public function test_hr_adds_and_voids_punches_with_a_reason()
    {
        $p = $this->nup('NUP-1', $this->mepcom, '17');
        $this->withSession($this->hr())->post("/admin/attendance/person/{$p->id}/punch", ['date' => '2026-12-07', 'time' => '08:00', 'direction' => 'in'])
            ->assertSessionHasErrors('reason');
        $this->withSession($this->hr())->post("/admin/attendance/person/{$p->id}/punch", ['date' => '2026-12-07', 'time' => '08:00', 'direction' => 'in', 'reason' => 'Time clock down'])
            ->assertSessionHasNoErrors();
        $punch = DB::table('attendance_punches')->first();
        $this->assertSame(['manual', 'Time clock down'], [$punch->source, $punch->note]);

        $this->withSession($this->hr())->post("/admin/attendance/punches/{$punch->id}/void", [])->assertSessionHasErrors('reason');
        $this->withSession($this->hr())->post("/admin/attendance/punches/{$punch->id}/void", ['reason' => 'Wrong person'])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('attendance_punches')->count());   // kept, crossed out
        $this->assertSame('absent', Attendance::days(collect([$p]), '2026-12-07', '2026-12-07')[$p->id]['2026-12-07']->status);

        // someone outside the scoped admin's command is not theirs to change
        $other = $this->nup('NUP-2', $this->mssc, '18', 'Ben Cruz');
        $this->flushSession();
        $this->withSession($this->hr($this->mepcom))->post("/admin/attendance/person/{$other->id}/punch", ['date' => '2026-12-07', 'time' => '08:00', 'direction' => 'in', 'reason' => 'x'])
            ->assertNotFound();
    }

    public function test_time_clocks_push_through_their_own_api_client_only()
    {
        $p = $this->nup('NUP-1', $this->mepcom, '17');
        [$clientId, $token] = ApiClients::create(['name' => 'HQ time clock', 'scopes' => ['attendance.write']], null);
        [, $otherToken] = ApiClients::create(['name' => 'Other', 'scopes' => ['attendance.write']], null);
        [, $readToken] = ApiClients::create(['name' => 'Reader', 'scopes' => ['personnel.read']], null);
        DB::table('attendance_devices')->insert(['code' => 'HQ-1', 'name' => 'HQ lobby', 'kind' => 'biometric', 'api_client_id' => $clientId,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $body = ['device' => 'hq-1', 'punches' => [['user' => '17', 'time' => '2026-12-09 07:59:30', 'direction' => '0'], ['user' => '404', 'time' => '2026-12-09 08:00:00']]];

        $this->withToken($token)->postJson('/api/v1/attendance/punches', $body)->assertOk()
            ->assertJsonPath('accepted', 1)->assertJsonPath('rejected.0.index', 1);
        $this->withToken($token)->postJson('/api/v1/attendance/punches', $body)->assertOk()->assertJsonPath('accepted', 0)->assertJsonPath('duplicates', 1);
        $this->withToken($otherToken)->postJson('/api/v1/attendance/punches', $body)->assertStatus(422)->assertJsonPath('error', 'unknown_device');
        $this->withToken($readToken)->postJson('/api/v1/attendance/punches', $body)->assertStatus(403);

        $this->assertSame(1, DB::table('attendance_punches')->where('source', 'api')->count());
        $this->assertNotNull(DB::table('attendance_devices')->value('last_seen_at'));
        $this->assertTrue(DB::table('admin_audit_logs')->where('action', 'api.write')->where('admin_email', 'api: HQ time clock')->exists());
        $this->assertSame('present', Attendance::days(collect([$p]), '2026-12-09', '2026-12-09')[$p->id]['2026-12-09']->status);
    }

    public function test_enrolment_pages_reports_and_roles()
    {
        $p = Personnel::create(['serial_number' => 'NUP-9', 'full_name' => 'Cora Lim', 'last_name' => 'Lim', 'first_name' => 'Cora']);
        PersonnelAssignment::create(['personnel_id' => $p->id, 'org_unit_id' => $this->mepcom->id, 'start_date' => '2020-01-01']);
        $this->nup('NUP-1', $this->mepcom, '17');

        $this->withSession($this->hr())->post('/admin/attendance/enrollments', ['serial_number' => 'nup-9', 'device_user_id' => '17'])->assertSessionHasErrors('device_user_id');
        $this->withSession($this->hr())->post('/admin/attendance/enrollments', ['serial_number' => 'nup-9', 'device_user_id' => '21'])->assertSessionHasNoErrors();
        $this->assertSame('21', DB::table('attendance_enrollments')->where('personnel_id', $p->id)->value('device_user_id'));

        $hr = $this->hr();
        $this->withSession($hr)->get('/admin/attendance')->assertOk()->assertSee('Cora Lim');
        $this->withSession($hr)->get('/admin/attendance/report?from=2026-12-01&to=2026-12-09')->assertOk()->assertSee('absences');
        $this->withSession($hr)->get('/admin/attendance/report/export?from=2026-12-01&to=2026-12-09')->assertOk();
        $this->assertTrue(DB::table('admin_audit_logs')->where('action', 'attendance.exported')->exists());
        $this->withSession($hr)->get("/admin/attendance/person/{$p->id}?month=2026-12")->assertOk()->assertSee('December 2026');
        $this->withSession($hr)->get("/admin/attendance/person/{$p->id}/dtr?month=2026-12")->assertOk()->assertSee('Daily time record');
        $this->withSession($hr)->get('/admin/attendance/setup')->assertOk()->assertSee('NUP-9');

        $this->flushSession();
        $auditor = $this->hr(null, 'auditor');
        $this->withSession($auditor)->get('/admin/attendance')->assertOk();
        $this->withSession($auditor)->get('/admin/attendance/setup')->assertForbidden();

        $e = DB::table('attendance_enrollments')->where('personnel_id', $p->id)->value('id');
        $this->flushSession();
        $this->withSession($hr)->post("/admin/attendance/enrollments/{$e}/end", ['reason' => 'Transferred'])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('attendance_enrollments')->where('id', $e)->value('device_user_id'));
        $this->assertFalse((bool) DB::table('attendance_enrollments')->where('id', $e)->value('is_active'));
    }
}
