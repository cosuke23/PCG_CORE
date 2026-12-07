<?php

namespace App\Http\Controllers;

use App\Models\OrgUnit;
use App\Services\OrgScope;
use App\Support\AdminAudit;
use App\Support\AdminPermissions;
use App\Support\SystemTraining;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * HRMIS user training program and attendance records (docs/SUPPORT_AND_TRAINING.md): sessions per audience
 * with their agenda, who attended, a printable attendance sheet and CSV. Sessions belong to a unit and are
 * limited by OrgScope; organization-wide sessions (no unit) are for organization-wide admins.
 */
class TrainingRecordsController extends Controller
{
    public function __construct(private OrgScope $scope)
    {
    }

    private function ready(): void
    {
        abort_unless(SystemTraining::ready(), 503, 'Training records are not set up yet: run php artisan migrate.');
    }

    private function query()
    {
        $q = DB::table('system_trainings');
        $ids = $this->scope->unitIds();

        return $ids === null ? $q : $q->whereIn('org_unit_id', $ids ?: [0]);
    }

    private function session(int $id): object
    {
        $this->ready();
        $s = $this->query()->where('id', $id)->first();
        abort_unless($s, 404);

        return $s;
    }

    private function units()
    {
        return OrgUnit::flatTree()->filter(fn ($u) => $u->is_active && $this->scope->canUseUnit($u->id))->values();
    }

    private function me(): ?int
    {
        return session('admin_user_id') ? (int) session('admin_user_id') : null;
    }

    public function index(Request $request)
    {
        $this->ready();
        $f = $request->validate(['status' => 'nullable|in:' . implode(',', array_keys(SystemTraining::STATUSES)), 'audience' => 'nullable|in:' . implode(',', array_keys(SystemTraining::AUDIENCES))]);
        $list = $this->query()->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->when($f['audience'] ?? null, fn ($q, $v) => $q->where('audience', $v))
            ->orderByDesc('session_date')->limit(300)->get();
        $att = DB::table('system_training_attendance')->whereIn('training_id', $list->pluck('id')->all() ?: [0])
            ->selectRaw('training_id, count(*) as listed, sum(case when attended then 1 else 0 end) as present')->groupBy('training_id')->get()->keyBy('training_id');
        $byAudience = DB::table('system_training_attendance as a')->join('system_trainings as t', 't.id', '=', 'a.training_id')
            ->whereIn('t.id', $this->query()->pluck('id')->all() ?: [0])->where('a.attended', true)->where('t.status', 'held')
            ->selectRaw('t.audience, count(distinct coalesce(a.serial_number, a.participant_name)) as people')->groupBy('t.audience')->pluck('people', 'audience');

        return view('admin.training-records.index', ['list' => $list, 'att' => $att, 'byAudience' => $byAudience, 'f' => $f, 'units' => $this->units(),
            'unitNames' => OrgUnit::pluck('code', 'id'), 'canManage' => AdminPermissions::can('training_records.manage'), 'orgWide' => $this->scope->unitIds() === null]);
    }

    public function store(Request $request)
    {
        $this->ready();
        $data = $request->validate([
            'title' => 'required|string|max:200',
            'audience' => 'required|in:' . implode(',', array_keys(SystemTraining::AUDIENCES)),
            'session_date' => 'required|date',
            'start_time' => 'nullable|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i|after:start_time',
            'venue' => 'nullable|string|max:200',
            'trainer' => 'nullable|string|max:200',
            'agenda' => 'nullable|string|max:5000',
            'org_unit_id' => ($this->scope->unitIds() === null ? 'nullable' : 'required') . '|integer',
        ]);
        if (!empty($data['org_unit_id']) && !$this->scope->canUseUnit((int) $data['org_unit_id'])) {
            return back()->withInput()->withErrors(['org_unit_id' => 'Choose a unit within your scope.']);
        }
        $id = DB::table('system_trainings')->insertGetId($data + ['status' => 'planned', 'created_by' => $this->me(), 'created_at' => now(), 'updated_at' => now()]);
        AdminAudit::record('training_records.session_added', 'system_training:' . $id);

        return redirect()->route('admin.training-records.show', $id)->with('success', 'Session added. Now list the participants.');
    }

    public function show(int $training)
    {
        $s = $this->session($training);
        $people = DB::table('system_training_attendance')->where('training_id', $s->id)->orderBy('participant_name')->get();

        return view('admin.training-records.show', ['s' => $s, 'people' => $people, 'canManage' => AdminPermissions::can('training_records.manage'),
            'unit' => $s->org_unit_id ? OrgUnit::find($s->org_unit_id) : null, 'manual' => SystemTraining::MANUAL[$s->audience] ?? null]);
    }

    public function status(Request $request, int $training)
    {
        $s = $this->session($training);
        $data = $request->validate(['status' => 'required|in:held,cancelled,planned', 'cancel_reason' => 'nullable|required_if:status,cancelled|string|max:500']);
        DB::table('system_trainings')->where('id', $s->id)->update(['status' => $data['status'], 'cancel_reason' => $data['status'] === 'cancelled' ? $data['cancel_reason'] : null, 'updated_at' => now()]);
        AdminAudit::record('training_records.session_' . $data['status'], 'system_training:' . $s->id);

        return back()->with('success', 'Session marked ' . strtolower(SystemTraining::STATUSES[$data['status']]) . '.');
    }

    public function addPerson(Request $request, int $training)
    {
        $s = $this->session($training);
        abort_if($s->status === 'cancelled', 422, 'The session was cancelled.');
        $data = $request->validate([
            'serial_number' => 'nullable|string|max:50',
            'participant_name' => 'nullable|required_without:serial_number|string|max:150',
            'rank' => 'nullable|string|max:30', 'unit' => 'nullable|string|max:100', 'role' => 'nullable|string|max:50',
        ]);
        $row = ['participant_name' => $data['participant_name'] ?? null, 'rank' => $data['rank'] ?? null, 'unit' => $data['unit'] ?? null, 'serial_number' => null];
        if (!empty($data['serial_number'])) {
            $p = $this->scope->personnelQuery()->with(['rank', 'openAssignment.orgUnit'])->where('serial_number', trim($data['serial_number']))->first();
            if (!$p) {
                return back()->withInput()->withErrors(['serial_number' => 'No one with that serial number in your scope. Leave it blank and type the name for a guest.']);
            }
            $row = ['serial_number' => $p->serial_number, 'participant_name' => $p->full_name, 'rank' => $p->rank?->code, 'unit' => $p->openAssignment?->orgUnit?->code];
        }
        if ($row['serial_number'] && DB::table('system_training_attendance')->where('training_id', $s->id)->where('serial_number', $row['serial_number'])->exists()) {
            return back()->with('error', 'Already on the list.');
        }
        DB::table('system_training_attendance')->insert($row + ['training_id' => $s->id, 'role' => $data['role'] ?? null, 'attended' => $s->status === 'held',
            'recorded_by' => $this->me(), 'created_at' => now(), 'updated_at' => now()]);
        AdminAudit::record('training_records.participant_added', 'system_training:' . $s->id);

        return back()->with('success', 'Added ' . $row['participant_name'] . '.');
    }

    public function attendance(Request $request, int $training)
    {
        $s = $this->session($training);
        $data = $request->validate(['present' => 'nullable|array', 'present.*' => 'integer', 'remarks' => 'nullable|array', 'remarks.*' => 'nullable|string|max:255']);
        $present = array_map('intval', $data['present'] ?? []);
        foreach (DB::table('system_training_attendance')->where('training_id', $s->id)->get() as $p) {
            DB::table('system_training_attendance')->where('id', $p->id)->update([
                'attended' => in_array((int) $p->id, $present, true), 'remarks' => $data['remarks'][$p->id] ?? $p->remarks, 'recorded_by' => $this->me(), 'updated_at' => now(),
            ]);
        }
        AdminAudit::record('training_records.attendance_saved', 'system_training:' . $s->id, ['present' => count($present)]);

        return back()->with('success', 'Attendance saved: ' . count($present) . ' present.');
    }

    public function removePerson(int $training, int $person)
    {
        $s = $this->session($training);
        if ($s->status !== 'planned') {
            return back()->with('error', 'The list of a held or cancelled session is a record: mark the person absent instead.');
        }
        DB::table('system_training_attendance')->where('training_id', $s->id)->where('id', $person)->delete();
        AdminAudit::record('training_records.participant_removed', 'system_training:' . $s->id);

        return back()->with('success', 'Removed from the list.');
    }

    public function print(int $training)
    {
        $s = $this->session($training);
        AdminAudit::record('training_records.sheet_printed', 'system_training:' . $s->id);

        return view('admin.training-records.print', ['s' => $s, 'people' => DB::table('system_training_attendance')->where('training_id', $s->id)->orderBy('participant_name')->get(),
            'unit' => $s->org_unit_id ? OrgUnit::find($s->org_unit_id) : null]);
    }

    public function export(Request $request)
    {
        $this->ready();
        $rows = DB::table('system_training_attendance as a')->join('system_trainings as t', 't.id', '=', 'a.training_id')
            ->whereIn('t.id', $this->query()->pluck('id')->all() ?: [0])
            ->orderBy('t.session_date')->orderBy('a.participant_name')
            ->get(['t.session_date', 't.title', 't.audience', 't.status', 't.venue', 't.trainer', 'a.serial_number', 'a.participant_name', 'a.rank', 'a.unit', 'a.role', 'a.attended', 'a.remarks']);
        AdminAudit::record('training_records.exported', null, ['rows' => $rows->count()]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Session', 'Audience', 'Session status', 'Venue', 'Trainer', 'Serial number', 'Name', 'Rank', 'Unit', 'Role', 'Attended', 'Remarks']);
            foreach ($rows as $r) {
                fputcsv($out, [$r->session_date, $r->title, SystemTraining::AUDIENCES[$r->audience] ?? $r->audience, $r->status, $r->venue, $r->trainer,
                    $r->serial_number, $r->participant_name, $r->rank, $r->unit, $r->role, $r->attended ? 'Yes' : 'No', $r->remarks]);
            }
            fclose($out);
        }, 'hrmis-training-attendance-' . now('Asia/Manila')->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
