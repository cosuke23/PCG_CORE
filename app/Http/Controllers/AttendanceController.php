<?php

namespace App\Http\Controllers;

use App\Models\OrgUnit;
use App\Models\Personnel;
use App\Services\OrgScope;
use App\Support\AdminAudit;
use App\Support\AdminPermissions;
use App\Support\Attendance;
use App\Support\LeaveReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * NUP attendance (TOR V5 1.6, owner request 2026-12-08, docs/NUP_ATTENDANCE.md).
 * Viewing: attendance.view; enrolment, devices, imports and corrections: attendance.manage.
 * Every person goes through OrgScope; punches are voided with a reason, never edited.
 */
class AttendanceController extends Controller
{
    private const MAX_RANGE_DAYS = 93;

    public function __construct(private OrgScope $scope)
    {
    }

    private function ready(): void
    {
        abort_unless(Attendance::ready(), 503, 'Attendance is not set up yet: run php artisan migrate.');
    }

    private function unitOptions()
    {
        return OrgUnit::flatTree()->filter(fn ($u) => $u->is_active && $this->scope->canUseUnit($u->id))->values();
    }

    private function unitFilter(Request $request): ?int
    {
        $unit = $request->validate(['unit' => 'nullable|integer'])['unit'] ?? null;
        abort_if($unit && !$this->scope->canUseUnit((int) $unit), 404);

        return $unit ? (int) $unit : null;
    }

    private function guard(Personnel $personnel): void
    {
        abort_unless($this->scope->canSee($personnel), 404);
    }

    /** Visible enrolled personnel ids (for imports and API-style checks). */
    private function visibleIds(): array
    {
        return Attendance::people($this->scope->unitIds())->pluck('id')->flip()->all();
    }

    public function index(Request $request)
    {
        $this->ready();
        $date = $request->validate(['date' => 'nullable|date_format:Y-m-d'])['date'] ?? Attendance::now()->toDateString();
        $unit = $this->unitFilter($request);
        $people = Attendance::people($this->scope->unitIds(), $unit);
        $days = Attendance::days($people, $date, $date);
        $rows = $people->map(fn ($p) => (object) ['person' => $p, 'day' => $days[$p->id][$date]]);
        $counts = $rows->countBy(fn ($r) => $r->day->status);

        return view('admin.attendance.index', [
            'date' => Carbon::parse($date, Attendance::TZ), 'rows' => $rows, 'counts' => $counts,
            'units' => $this->unitOptions(), 'unit' => $unit,
            'enrolledTotal' => DB::table('attendance_enrollments')->where('is_active', true)->count(),
            'canManage' => AdminPermissions::can('attendance.manage'),
            'hours' => Attendance::hours(null),
        ]);
    }

    private function range(Request $request): array
    {
        $f = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $today = Attendance::now();
        $from = Carbon::parse($f['from'] ?? $today->copy()->startOfMonth()->toDateString(), Attendance::TZ);
        $to = Carbon::parse($f['to'] ?? $today->toDateString(), Attendance::TZ);
        if ($from->diffInDays($to) >= self::MAX_RANGE_DAYS) {
            $to = $from->copy()->addDays(self::MAX_RANGE_DAYS - 1);
        }

        return [$from, $to];
    }

    private function reportRows(Request $request): array
    {
        $this->ready();
        [$from, $to] = $this->range($request);
        $unit = $this->unitFilter($request);
        $people = Attendance::people($this->scope->unitIds(), $unit);
        $days = Attendance::days($people, $from->toDateString(), $to->toDateString());
        $rows = $people->map(fn ($p) => (object) ['person' => $p, 't' => Attendance::totals($days[$p->id])]);

        return compact('from', 'to', 'unit', 'rows');
    }

    public function report(Request $request)
    {
        return view('admin.attendance.report', $this->reportRows($request) + [
            'units' => $this->unitOptions(), 'maxDays' => self::MAX_RANGE_DAYS,
        ]);
    }

    public function export(Request $request)
    {
        $d = $this->reportRows($request);
        AdminAudit::record('attendance.exported', 'attendance report', ['from' => $d['from']->toDateString(), 'to' => $d['to']->toDateString(),
            'unit' => $d['unit'], 'rows' => $d['rows']->count()]);
        $rows = $d['rows'];

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Serial number', 'Name', 'Unit', 'Working days', 'Present', 'Late (times)', 'Late (minutes)', 'Undertime (minutes)',
                'One punch only', 'Absent', 'On leave', 'Hours worked'], ',', '"', '');
            foreach ($rows as $r) {
                $t = $r->t;
                fputcsv($out, array_map([LeaveReport::class, 'cell'], [$r->person->serial_number, $r->person->full_name,
                    $r->person->currentAssignment?->orgUnit?->code, $t['working_days'], $t['present'], $t['late'], $t['late_minutes'],
                    $t['undertime_minutes'], $t['incomplete'], $t['absent'], $t['on_leave'], round($t['worked_minutes'] / 60, 2)]), ',', '"', '');
            }
            fclose($out);
        }, 'nup-attendance-' . $d['from']->toDateString() . '-to-' . $d['to']->toDateString() . '.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private function monthData(Request $request, Personnel $personnel): array
    {
        $this->ready();
        $this->guard($personnel);
        $m = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? Attendance::now()->format('Y-m');
        $month = Carbon::parse($m . '-01', Attendance::TZ);
        $days = Attendance::days(collect([$personnel]), $month->toDateString(), $month->copy()->endOfMonth()->toDateString())[$personnel->id];

        return ['person' => $personnel->loadMissing(['rank', 'currentAssignment.orgUnit']), 'month' => $month, 'days' => $days,
            'totals' => Attendance::totals($days), 'enrollment' => Attendance::enrollments([$personnel->id])->first()];
    }

    public function person(Request $request, Personnel $personnel)
    {
        $d = $this->monthData($request, $personnel);
        $d['voided'] = DB::table('attendance_punches')->where('personnel_id', $personnel->id)->whereNotNull('voided_at')
            ->whereBetween('punched_at', [$d['month']->toDateString() . ' 00:00:00', $d['month']->copy()->endOfMonth()->toDateString() . ' 23:59:59'])
            ->orderBy('punched_at')->get();

        return view('admin.attendance.person', $d + ['canManage' => AdminPermissions::can('attendance.manage'),
            'devices' => DB::table('attendance_devices')->pluck('name', 'id')]);
    }

    public function dtr(Request $request, Personnel $personnel)
    {
        $d = $this->monthData($request, $personnel);
        AdminAudit::record('attendance.dtr_printed', $personnel->serial_number, ['month' => $d['month']->format('Y-m')]);

        return view('admin.attendance.dtr', $d + ['printedAt' => Attendance::now(), 'hours' => Attendance::hours($d['enrollment']),
            'back' => route('admin.attendance.person', ['personnel' => $personnel->id, 'month' => $d['month']->format('Y-m')])]);
    }

    // ------------------------------------------------------------------ setup

    public function setup()
    {
        $this->ready();
        $unitIds = $this->scope->unitIds();
        $people = Attendance::people($unitIds)->keyBy('id');
        $enrollments = DB::table('attendance_enrollments')->where('is_active', true)->whereIn('personnel_id', $people->keys()->all() ?: [0])
            ->orderBy('device_user_id')->get()->map(fn ($e) => (object) ['e' => $e, 'person' => $people[$e->personnel_id]]);
        $devices = DB::table('attendance_devices as d')->leftJoin('org_units as u', 'u.id', '=', 'd.org_unit_id')
            ->leftJoin('api_clients as c', 'c.id', '=', 'd.api_client_id')
            ->when($unitIds !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('d.org_unit_id', $unitIds ?: [0])->orWhereNull('d.org_unit_id')))
            ->orderBy('d.code')->get(['d.*', 'u.code as unit_code', 'c.name as client_name']);
        $clients = \App\Support\ApiClients::ready()
            ? DB::table('api_clients')->whereNull('revoked_at')->orderBy('name')->get(['id', 'name', 'scopes'])
                ->filter(fn ($c) => in_array('attendance.write', json_decode((string) $c->scopes, true) ?: [], true))->values()
            : collect();

        return view('admin.attendance.setup', ['enrollments' => $enrollments, 'devices' => $devices, 'clients' => $clients,
            'units' => $this->unitOptions(), 'hours' => Attendance::hours(null)]);
    }

    public function enroll(Request $request)
    {
        $this->ready();
        $data = $request->validate([
            'serial_number' => 'required|string|max:100',
            'device_user_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'work_start' => ['nullable', 'date_format:H:i'],
            'work_end' => ['nullable', 'date_format:H:i', 'after:work_start'],
        ], ['device_user_id.regex' => 'The user number may use letters, numbers, dots, dashes and underscores only.']);
        $person = Personnel::whereRaw('UPPER(TRIM(serial_number)) = ?', [Personnel::normalizeSerial($data['serial_number'])])->first();
        if (!$person || !$this->scope->canSee($person)) {
            return back()->withInput()->withErrors(['serial_number' => 'No personnel record with this serial number in your unit or command.']);
        }
        if (in_array(strtolower((string) $person->service_status), ['retired', 'separated'], true)) {
            return back()->withInput()->withErrors(['serial_number' => 'This person has left the service.']);
        }
        $devId = isset($data['device_user_id']) ? strtoupper(trim($data['device_user_id'])) : null;
        if ($devId && DB::table('attendance_enrollments')->where('device_user_id', $devId)->where('personnel_id', '<>', $person->id)->exists()) {
            return back()->withInput()->withErrors(['device_user_id' => 'Another person already has this user number.']);
        }
        $existing = DB::table('attendance_enrollments')->where('personnel_id', $person->id)->first();
        if ($existing && $existing->is_active) {
            return back()->withInput()->withErrors(['serial_number' => 'Already enrolled.']);
        }
        $row = ['device_user_id' => $devId, 'work_start' => $data['work_start'] ?? null, 'work_end' => $data['work_end'] ?? null,
            'category' => 'nup', 'is_active' => true, 'enrolled_by' => session('admin_user_id'), 'ended_at' => null, 'ended_by' => null,
            'end_reason' => null, 'updated_at' => now()];
        if ($existing) {
            // enrolled again: counted from today, as for a new enrolment
            DB::table('attendance_enrollments')->where('id', $existing->id)->update($row + ['created_at' => now()]);
        } else {
            DB::table('attendance_enrollments')->insert($row + ['personnel_id' => $person->id, 'created_at' => now()]);
        }
        AdminAudit::record('attendance.enrolled', $person->serial_number, ['device_user_id' => $devId]);

        return redirect()->route('admin.attendance.setup')->with('success', $person->full_name . ' is enrolled for attendance from today.');
    }

    public function unenroll(Request $request, int $enrollment)
    {
        $this->ready();
        $data = $request->validate(['reason' => 'required|string|max:500']);
        $e = DB::table('attendance_enrollments')->where('id', $enrollment)->where('is_active', true)->first();
        abort_unless($e, 404);
        $person = Personnel::findOrFail($e->personnel_id);
        $this->guard($person);
        DB::table('attendance_enrollments')->where('id', $e->id)->update(['is_active' => false, 'ended_at' => now(), 'ended_by' => session('admin_user_id'),
            'end_reason' => $data['reason'], 'device_user_id' => null, 'updated_at' => now()]);
        AdminAudit::record('attendance.unenrolled', $person->serial_number, ['device_user_id' => $e->device_user_id, 'reason' => $data['reason']]);

        return redirect()->route('admin.attendance.setup')->with('success', $person->full_name . ' is no longer tracked. Their punches stay on record.');
    }

    private function deviceData(Request $request, ?int $ignore = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_.-]+$/', Rule::unique('attendance_devices', 'code')->ignore($ignore)],
            'name' => 'required|string|max:150',
            'location' => 'nullable|string|max:150',
            'org_unit_id' => 'nullable|integer|exists:org_units,id',
            'kind' => ['required', Rule::in(['biometric', 'kiosk', 'other'])],
            'api_client_id' => 'nullable|integer|exists:api_clients,id',
            'is_active' => 'nullable|boolean',
        ], ['code.regex' => 'The code may use letters, numbers, dots, dashes and underscores only.']);
        abort_if(!empty($data['org_unit_id']) && !$this->scope->canUseUnit((int) $data['org_unit_id']), 422, 'That unit is outside your command.');
        $data['code'] = strtoupper($data['code']);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }

    public function storeDevice(Request $request)
    {
        $this->ready();
        $data = $this->deviceData($request);
        $id = DB::table('attendance_devices')->insertGetId($data + ['created_by' => session('admin_user_id'), 'created_at' => now(), 'updated_at' => now()]);
        AdminAudit::record('attendance.device_added', 'device:' . $id, ['code' => $data['code'], 'api_client_id' => $data['api_client_id'] ?? null]);

        return redirect()->route('admin.attendance.setup')->with('success', 'Time clock ' . $data['code'] . ' added.');
    }

    public function updateDevice(Request $request, int $device)
    {
        $this->ready();
        $row = DB::table('attendance_devices')->where('id', $device)->first();
        abort_unless($row, 404);
        abort_if($row->org_unit_id && !$this->scope->canUseUnit((int) $row->org_unit_id), 404);
        $data = $this->deviceData($request, $device);
        DB::table('attendance_devices')->where('id', $device)->update($data + ['updated_at' => now()]);
        AdminAudit::record('attendance.device_updated', 'device:' . $device, ['code' => $data['code'], 'is_active' => $data['is_active'],
            'api_client_id' => $data['api_client_id'] ?? null]);

        return redirect()->route('admin.attendance.setup')->with('success', 'Time clock ' . $data['code'] . ' saved.');
    }

    // ------------------------------------------------------------------ import

    public function importForm()
    {
        $this->ready();

        return view('admin.attendance.import', ['devices' => DB::table('attendance_devices')->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])]);
    }

    public function importPreview(Request $request)
    {
        $this->ready();
        $request->validate([
            'file' => 'required|file|extensions:csv,txt,dat|mimetypes:text/plain,text/csv,application/csv,text/x-csv,application/octet-stream|max:5120',
            'device_id' => 'nullable|integer|exists:attendance_devices,id',
        ], ['file.extensions' => 'Upload the time clock\'s log (.dat or .txt) or a CSV file.', 'file.mimetypes' => 'Upload the time clock\'s log (.dat or .txt) or a CSV file.']);
        $parsed = Attendance::parseFile((string) file_get_contents($request->file('file')->getRealPath()));
        if (count($parsed['rows']) > 20000) {
            return back()->withErrors(['file' => 'The file has more than 20,000 punches; export a shorter period.']);
        }
        $visible = $this->visibleIds();
        $result = Attendance::check($parsed['rows'], fn ($pid) => isset($visible[$pid]));
        $token = Str::random(32);
        $request->session()->put('attendance_import', ['token' => $token, 'rows' => array_values(array_filter($result['rows'], fn ($r) => $r['state'] === 'ok')),
            'device_id' => $request->input('device_id')]);

        return view('admin.attendance.import-preview', ['rows' => $result['rows'], 'ok' => $result['ok'], 'duplicates' => $result['duplicates'],
            'errorCount' => $result['errors'], 'token' => $token, 'format' => $parsed['format'],
            'names' => Personnel::whereIn('id', collect($result['rows'])->pluck('personnel_id')->filter()->unique()->all())->pluck('full_name', 'id')]);
    }

    public function importConfirm(Request $request)
    {
        $this->ready();
        $request->validate(['token' => 'required|string']);
        $saved = $request->session()->pull('attendance_import');
        if (!$saved || !hash_equals($saved['token'], (string) $request->input('token'))) {
            return redirect()->route('admin.attendance.import')->withErrors(['file' => 'The preview has expired. Upload the file again.']);
        }
        // check again: someone may have been unenrolled, or the same punches saved, since the preview
        $visible = $this->visibleIds();
        $raw = array_map(fn ($r) => ['line' => $r['line'], 'id' => $r['id'], 'time' => $r['time'], 'direction' => $r['direction']], $saved['rows']);
        $result = Attendance::check($raw, fn ($pid) => isset($visible[$pid]));
        $n = Attendance::save($result['rows'], 'import', $saved['device_id'] ? (int) $saved['device_id'] : null, session('admin_user_id'));
        if ($saved['device_id']) {
            DB::table('attendance_devices')->where('id', $saved['device_id'])->update(['last_seen_at' => now()]);
        }
        AdminAudit::record('attendance.imported', 'attendance', ['saved' => $n, 'device_id' => $saved['device_id'], 'skipped' => count($raw) - $n]);

        return redirect()->route('admin.attendance.index')->with('success', $n === 1 ? '1 punch saved.' : number_format($n) . ' punches saved.');
    }

    // ------------------------------------------------------------------ corrections

    public function punch(Request $request, Personnel $personnel)
    {
        $this->ready();
        $this->guard($personnel);
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'time' => 'required|date_format:H:i',
            'direction' => ['required', Rule::in(['in', 'out'])],
            'reason' => 'required|string|max:500',
        ], ['reason.required' => 'Say why the punch is added (for example: time clock down, official business), kept on the record.']);
        $result = Attendance::check([['line' => 1, 'id' => $personnel->serial_number, 'time' => $data['date'] . ' ' . $data['time'], 'direction' => $data['direction']]],
            fn ($pid) => $pid === $personnel->id);
        $row = $result['rows'][0];
        if ($row['state'] !== 'ok') {
            return back()->withInput()->withErrors(['time' => $row['state'] === 'duplicate' ? 'There is already a punch at this time.' : $row['error']]);
        }
        $row['device_user_id'] = null;
        Attendance::save([$row], 'manual', null, session('admin_user_id'));
        DB::table('attendance_punches')->where('fingerprint', Attendance::fingerprint($personnel->id, $row['time']))->update(['note' => $data['reason']]);
        AdminAudit::record('attendance.punch_added', $personnel->serial_number, ['time' => $row['time'], 'direction' => $data['direction'], 'reason' => $data['reason']]);

        return redirect()->route('admin.attendance.person', ['personnel' => $personnel->id, 'month' => substr($data['date'], 0, 7)])
            ->with('success', 'Punch added.');
    }

    public function void(Request $request, int $punch)
    {
        $this->ready();
        $data = $request->validate(['reason' => 'required|string|max:500']);
        $p = DB::table('attendance_punches')->where('id', $punch)->whereNull('voided_at')->first();
        abort_unless($p, 404);
        $person = Personnel::findOrFail($p->personnel_id);
        $this->guard($person);
        DB::table('attendance_punches')->where('id', $p->id)->update(['voided_at' => now(), 'voided_by' => session('admin_user_id'), 'void_reason' => $data['reason']]);
        AdminAudit::record('attendance.punch_voided', $person->serial_number, ['punch_id' => $p->id, 'time' => $p->punched_at, 'reason' => $data['reason']]);

        return redirect()->route('admin.attendance.person', ['personnel' => $person->id, 'month' => substr($p->punched_at, 0, 7)])
            ->with('success', 'Punch voided. It stays on the record, crossed out.');
    }
}
