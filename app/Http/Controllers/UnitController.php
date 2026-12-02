<?php

namespace App\Http\Controllers;

use App\Models\Personnel;
use App\Models\Rank;
use App\Support\AdminAudit;
use App\Support\LeaveCredits;
use App\Support\SecureFiles;
use App\Support\Units\UnitAccess;
use App\Support\Units\UnitCases;
use App\Support\Units\UnitHandoffs;
use App\Support\Units\UnitPolicies;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Functional service units HRPC, CMC, PMC, GAD and RBAS (owner request 2026-12-01).
 * Every page and action re-checks the unit role and record scope on the server
 * (UnitAccess); lists, counts, search, reports and exports all start from
 * UnitAccess::caseQuery, so they show the same records as the screens.
 */
class UnitController extends Controller
{
    private function admin(): ?int
    {
        return session('admin_user_id') ? (int) session('admin_user_id') : null;
    }

    private function unitOr404(string $code): object
    {
        $unit = UnitAccess::unit($code);
        abort_unless($unit && UnitAccess::canOpenUnit($this->admin(), $code), 404);

        return $unit;
    }

    /** A case of this unit that this admin may see (404 otherwise: no hint that it exists). */
    private function caseOr404(string $code, int $id): object
    {
        $this->unitOr404($code);
        $case = UnitCases::find($id);
        abort_unless($case && UnitCases::unitCode($case) === strtoupper($code) && UnitAccess::canSeeCase($this->admin(), $case), 404);

        return $case;
    }

    // ------------------------------------------------------------------ units home

    public function index()
    {
        $admin = $this->admin();
        $units = UnitAccess::ready() ? DB::table('functional_units')->orderBy('code')->get() : collect();
        $mine = UnitAccess::memberships($admin);
        $visible = $units->filter(fn ($u) => $mine->has($u->code) || UnitAccess::isSuper());
        if ($visible->count() === 1 && !UnitAccess::isSuper()) {
            return redirect()->route('admin.units.dashboard', $visible->first()->code);
        }

        return view('admin.units.index', ['units' => $visible, 'mine' => $mine]);
    }

    public function dashboard(string $code)
    {
        $unit = $this->unitOr404($code);
        $admin = $this->admin();
        $roles = UnitAccess::roles($admin, $code);
        $base = fn () => UnitAccess::caseQuery($admin, $code);
        $terminal = config('pcg_units.terminal');
        $aging = now()->subDays(config('pcg_units.aging_days'));

        // work waiting for the roles this person holds
        $waiting = [];
        foreach (UnitCases::typesFor($code, $admin) as $type => $def) {
            foreach ($def['transitions'] as $t) {
                if (in_array($t['role'], $roles, true)) {
                    $waiting[$type] = array_unique(array_merge($waiting[$type] ?? [], $t['from']));
                }
            }
        }
        $pending = $base()->where(function ($q) use ($waiting) {
            $q->whereRaw('1 = 0');
            foreach ($waiting as $type => $statuses) {
                $q->orWhere(fn ($w) => $w->where('c.case_type', $type)->whereIn('c.status', $statuses));
            }
        })->orderBy('c.updated_at')->limit(15)->get();

        return view('admin.units.dashboard', [
            'unit' => $unit, 'roles' => $roles, 'types' => UnitCases::typesFor($code, $admin),
            'counts' => [
                'open' => $base()->whereNotIn('c.status', $terminal)->count(),
                'returned' => $base()->where('c.status', 'returned')->count(),
                'aging' => $base()->whereNotIn('c.status', $terminal)->where('c.updated_at', '<', $aging)->count(),
                'mine' => $base()->whereNotIn('c.status', $terminal)->where('c.assigned_to', $admin)->count(),
            ],
            'byStatus' => $base()->select('c.case_type', 'c.status', DB::raw('COUNT(*) as n'))->groupBy('c.case_type', 'c.status')->get(),
            'pending' => $pending,
            'scheduled' => $this->scheduled($base(), $code),
            'incoming' => UnitAccess::isMember($admin, $code) ? UnitHandoffs::incoming($code, UnitAccess::scopeIds($admin, $code))->whereIn('h.status', ['sent', 'acknowledged'])->limit(10)->get() : collect(),
            'notifications' => DB::table('unit_notifications')->where('functional_unit_id', $unit->id)
                ->where(fn ($q) => $q->whereNull('role')->orWhereIn('role', $roles ?: ['-']))->orderByDesc('id')->limit(8)->get(),
            'policies' => UnitPolicies::ready() ? DB::table('policy_rules')->where('unit_code', $unit->code)->orderBy('rule_key')->orderByDesc('version')->get()->unique('rule_key') : collect(),
            'blocked' => $this->blockedRoles($code),
            'samePerson' => UnitAccess::readiness($code, $admin)['same_person'],
        ]);
    }

    /**
     * How this unit works: the steps of each case type, who takes them and what each needs,
     * built from config('pcg_units.case_types') so it always matches what the system enforces.
     * Handlers-only types are listed only for sensitive handlers, as everywhere else.
     */
    public function guide(string $code)
    {
        $unit = $this->unitOr404($code);
        $admin = $this->admin();
        $types = UnitCases::typesFor($code, $admin);
        $steps = [];
        foreach ($types as $type => $def) {
            foreach ($def['transitions'] as $key => $t) {
                $needs = array_keys(array_filter([
                    'a reason' => !empty($t['reason']), 'the reference of the decision or order' => !empty($t['reference']),
                    'its date' => !empty($t['date']), 'the document attached to the case first' => !empty($t['evidence']),
                ]));
                $notBy = [];
                if (!empty($t['not_preparer'])) {
                    $notBy[] = 'whoever prepared or submitted the case';
                }
                foreach ($t['not_actor_of'] ?? [] as $k) {
                    $notBy[] = 'whoever took "' . ($def['transitions'][$k]['label'] ?? $k) . '"';
                }
                $steps[$type][$key] = [
                    'label' => $t['label'], 'role' => $t['role'],
                    'from' => array_map(fn ($st) => $def['statuses'][$st] ?? $st, (array) $t['from']),
                    'to' => $def['statuses'][$t['to']] ?? $t['to'],
                    'needs' => $needs, 'not_by' => $notBy,
                ];
            }
        }

        return view('admin.units.guide', [
            'unit' => $unit, 'code' => strtoupper($code), 'types' => $types, 'steps' => $steps,
            'roles' => UnitAccess::roles($admin, $code), 'roleNames' => config('pcg_units.roles'),
            'about' => config('pcg_units.units.' . strtoupper($code) . '.responsibility'),
            'readiness' => UnitAccess::readiness($code, $admin),
        ]);
    }

    /** Scheduled activities: HRPC screening dates and GAD plan deadlines in the next 30 days. */
    private function scheduled($query, string $code)
    {
        return $query->whereNotIn('c.status', config('pcg_units.terminal'))->get(['c.id', 'c.reference_no', 'c.title', 'c.data', 'c.due_at'])
            ->map(function ($c) {
                $d = json_decode((string) $c->data, true) ?: [];
                $when = $d['screening_schedule'] ?? $d['deadline'] ?? $d['planned_date'] ?? $c->due_at;
                return $when ? (object) ['id' => $c->id, 'reference_no' => $c->reference_no, 'title' => $c->title, 'when' => Carbon::parse($when)] : null;
            })->filter(fn ($c) => $c && $c->when->between(now()->subDay(), now()->addDays(30)))->sortBy('when')->take(8)->values();
    }

    /** Roles the unit's workflows need that nobody holds (shown as configuration issues, never filled automatically). */
    private function blockedRoles(string $code): array
    {
        $needed = collect(UnitCases::typesFor($code, null))->flatMap(fn ($t) => collect($t['transitions'])->pluck('role'))->unique();

        return $needed->filter(fn ($r) => UnitAccess::unfilledRole($code, $r))->values()->all();
    }

    // ------------------------------------------------------------------ lists and search

    public function cases(Request $request, string $code)
    {
        $unit = $this->unitOr404($code);
        $admin = $this->admin();
        $types = UnitCases::typesFor($code, $admin);
        $f = $request->validate([
            'type' => 'nullable|string|max:40', 'status' => 'nullable|string|max:40', 'q' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:20', 'scheme' => 'nullable|string|max:30', 'cycle' => 'nullable|integer',
        ]);
        $q = $this->filtered(UnitAccess::caseQuery($admin, $code), $f, $types);

        return view('admin.units.cases', [
            'unit' => $unit, 'types' => $types, 'f' => $f,
            'cases' => $q->orderByDesc('c.updated_at')->select('c.*')->paginate(25)->withQueryString(),
            'cycles' => $code === 'HRPC' ? DB::table('recruitment_cycles')->orderByDesc('id')->get() : collect(),
        ]);
    }

    private function filtered($q, array $f, array $types)
    {
        if (!empty($f['type']) && isset($types[$f['type']])) {
            $q->where('c.case_type', $f['type']);
        }
        foreach (['status' => 'c.status', 'category' => 'c.category', 'scheme' => 'c.scheme', 'cycle' => 'c.cycle_id'] as $k => $col) {
            if (!empty($f[$k])) {
                $q->where($col, $f[$k]);
            }
        }
        if (!empty($f['q'])) {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], trim($f['q'])) . '%';
            $q->where(fn ($w) => $w->where('c.reference_no', 'like', $like)->orWhere('c.title', 'like', $like));
        }

        return $q;
    }

    // ------------------------------------------------------------------ create, show, edit

    public function create(Request $request, string $code)
    {
        $unit = $this->unitOr404($code);
        $type = (string) $request->query('type', '');
        $types = UnitCases::typesFor($code, $this->admin());
        abort_unless(isset($types[$type]) && UnitAccess::has($this->admin(), $code, 'processor'), 404);

        return view('admin.units.form', $this->formData($unit, $type, $types[$type]));
    }

    private function formData(object $unit, string $type, array $def, ?object $case = null): array
    {
        $schemeState = [];
        if ($type === 'hrpc_application') {
            foreach (config('pcg_units.categories') as $cat => $catLabel) {
                foreach (config('pcg_units.schemes') as $sch => $schLabel) {
                    $rule = UnitPolicies::latest("hrpc.scheme.$cat.$sch");
                    if ($rule) {
                        $schemeState[] = ['label' => $catLabel . ' · ' . $schLabel, 'open' => UnitPolicies::schemeOpen($cat, $sch), 'missing' => $rule->missing];
                    }
                }
            }
        }

        return [
            'unit' => $unit, 'type' => $type, 'def' => $def, 'case' => $case, 'values' => $case ? UnitCases::data($case) + (array) $case : [],
            'ranks' => Rank::query()->where('is_active', true)->orderBy('seniority')->get(['id', 'code', 'name']),
            'cycles' => DB::table('recruitment_cycles')->orderByDesc('id')->get(),
            'schemeState' => $schemeState,
        ];
    }

    public function store(Request $request, string $code)
    {
        $this->unitOr404($code);
        $type = (string) $request->input('type');
        $types = UnitCases::typesFor($code, $this->admin());
        abort_unless(isset($types[$type]), 404);
        $input = $request->validate(UnitCases::rules($types[$type], true) + ['type' => 'required|string']);
        $id = UnitCases::create($code, $type, $input, $this->admin());

        return redirect()->route('admin.units.case', [$code, $id])->with('success', $types[$type]['label'] . ' created as a draft.');
    }

    public function show(string $code, int $id)
    {
        $case = $this->caseOr404($code, $id);
        $admin = $this->admin();
        $def = UnitCases::type($case->case_type);
        $handler = UnitAccess::isHandler($admin, $code);

        return view('admin.units.show', $this->formData(UnitAccess::unit($code), $case->case_type, $def, $case) + [
            'actions' => UnitCases::actions($case, $admin),
            'events' => DB::table('unit_case_events')->where('case_id', $case->id)->orderBy('id')->get(),
            'attachments' => DB::table('unit_case_attachments')->where('case_id', $case->id)
                ->when(!$handler, fn ($q) => $q->where('sensitive', false))->orderBy('id')->get(),
            'hiddenSensitive' => $handler ? 0 : DB::table('unit_case_attachments')->where('case_id', $case->id)->where('sensitive', true)->count(),
            'items' => DB::table('unit_case_items')->where('case_id', $case->id)->orderBy('id')->get(),
            'beneficiaries' => DB::table('unit_case_beneficiaries')->where('case_id', $case->id)->orderBy('id')->get(),
            'handoffs' => DB::table('unit_handoffs')->where('case_id', $case->id)->orderBy('id')->get(),
            'person' => $case->personnel_id ? Personnel::with(['rank', 'currentAssignment.orgUnit'])->find($case->personnel_id) : null,
            'applicant' => $case->applicant_id ? DB::table('hrpc_applicants')->find($case->applicant_id) : null,
            'otherApplications' => $case->applicant_id ? DB::table('unit_cases')->where('applicant_id', $case->applicant_id)->where('id', '<>', $case->id)->get(['id', 'reference_no', 'status']) : collect(),
            'editable' => UnitCases::editable($def, $case) && (UnitAccess::canAct($admin, $case, 'processor') || UnitAccess::canAct($admin, $case, 'reviewer')),
            'roles' => UnitAccess::roles($admin, $code),
            'handler' => $handler,
            'staff' => DB::table('functional_unit_members as m')->join('admin_users as a', 'a.id', '=', 'm.admin_user_id')
                ->where('m.functional_unit_id', $case->functional_unit_id)->where('m.is_active', true)->get(['a.id', 'a.name']),
        ]);
    }

    public function update(Request $request, string $code, int $id)
    {
        $case = $this->caseOr404($code, $id);
        $def = UnitCases::type($case->case_type);
        $input = $request->validate(UnitCases::rules($def, false) + ['lock_version' => 'required|integer']);
        UnitCases::update($case, $input, $this->admin(), (int) $input['lock_version']);

        return redirect()->route('admin.units.case', [$code, $id])->with('success', 'Details saved.');
    }

    public function act(Request $request, string $code, int $id, string $action)
    {
        $case = $this->caseOr404($code, $id);
        $input = $request->validate([
            'reason' => 'nullable|string|max:2000', 'reference' => 'nullable|string|max:200', 'date' => 'nullable|date',
            'lock_version' => 'required|integer', 'serial_number' => 'nullable|string|max:100', 'rank_id' => 'nullable|integer',
            'outcome' => 'nullable|string|max:20',
        ]);
        $message = UnitCases::act($case, $action, $input, $this->admin());

        return redirect()->route('admin.units.case', [$code, $id])->with('success', $message);
    }

    public function assign(Request $request, string $code, int $id)
    {
        $case = $this->caseOr404($code, $id);
        abort_unless(UnitAccess::canAct($this->admin(), $case, 'head'), 403);
        $to = (int) $request->validate(['assigned_to' => 'required|integer'])['assigned_to'];
        abort_unless(DB::table('functional_unit_members')->where('functional_unit_id', $case->functional_unit_id)
            ->where('admin_user_id', $to)->where('is_active', true)->exists(), 422);
        DB::table('unit_cases')->where('id', $id)->update(['assigned_to' => $to, 'updated_at' => now()]);
        UnitCases::event($id, 'case.assigned', 'Case assigned', null, null, $this->admin());
        AdminAudit::record('unit_case.assigned', 'case #' . $id, ['to_admin' => $to]);

        return back()->with('success', 'Case assigned.');
    }

    public function legalHold(Request $request, string $code, int $id)
    {
        $case = $this->caseOr404($code, $id);
        abort_unless(UnitAccess::canAct($this->admin(), $case, 'head'), 403);
        $request->validate(['reason' => 'required|string|max:2000']);
        $on = $request->boolean('legal_hold');
        DB::table('unit_cases')->where('id', $id)->update(['legal_hold' => $on, 'updated_at' => now()]);
        UnitCases::event($id, $on ? 'case.legal_hold_on' : 'case.legal_hold_off', $on ? 'Legal hold placed' : 'Legal hold lifted', null, null, $this->admin(), $request->input('reason'));
        AdminAudit::record('unit_case.legal_hold', 'case #' . $id, ['on' => $on]);

        return back()->with('success', $on ? 'Legal hold placed: the case is kept regardless of retention.' : 'Legal hold lifted.');
    }

    // ------------------------------------------------------------------ attachments (encrypted)

    public function upload(Request $request, string $code, int $id)
    {
        $case = $this->caseOr404($code, $id);
        $admin = $this->admin();
        abort_unless(UnitAccess::canAct($admin, $case, 'processor') || UnitAccess::canAct($admin, $case, 'reviewer')
            || UnitAccess::canAct($admin, $case, 'recorder') || UnitAccess::canAct($admin, $case, 'sensitive_handler'), 403);
        $data = $request->validate([
            'label' => 'required|string|max:200',
            'file' => 'required|file|mimes:' . config('pcg_units.attachment_mimes') . '|max:' . config('pcg_units.attachment_max_kb'),
            'sensitive' => 'nullable|boolean',
        ]);
        $sensitive = $request->boolean('sensitive');
        if ($sensitive && !UnitAccess::isHandler($admin, $code)) {
            throw ValidationException::withMessages(['sensitive' => 'Only a designated sensitive handler can add a sensitive attachment (for example medical evidence).']);
        }
        $name = SecureFiles::storedName($data['file']);
        $dir = rtrim((string) config('pcg.document_root'), '/\\') . '/unit-cases/' . $case->id;
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir, 0750);
        $mime = $data['file']->getMimeType();
        $size = (int) $data['file']->getSize();
        SecureFiles::store($data['file'], $dir, $name, 'personnel-documents/unit-cases/' . $case->id . '/' . $name);
        $attId = DB::table('unit_case_attachments')->insertGetId([
            'case_id' => $case->id, 'label' => $data['label'], 'sensitive' => $sensitive, 'stored_name' => $name,
            'mime' => $mime, 'size' => $size, 'uploaded_by' => $admin, 'created_at' => now(),
        ]);
        UnitCases::event($case->id, 'attachment.added', 'Attachment added' . ($sensitive ? ' (sensitive)' : ''), null, null, $admin);
        AdminAudit::record('unit_case.attachment', 'case #' . $case->id, ['attachment_id' => $attId, 'sensitive' => $sensitive]);

        return back()->with('success', 'Attachment added and encrypted.');
    }

    public function download(string $code, int $att)
    {
        $this->unitOr404($code);
        $a = DB::table('unit_case_attachments')->where('id', $att)->first();
        abort_unless($a, 404);
        $case = $this->caseOr404($code, (int) $a->case_id);
        abort_if($a->sensitive && !UnitAccess::isHandler($this->admin(), $code), 404);
        $path = rtrim((string) config('pcg.document_root'), '/\\') . '/unit-cases/' . $case->id . '/' . $a->stored_name;
        abort_unless(is_file($path), 404);

        return SecureFiles::respond($path, 'personnel-documents/unit-cases/' . $case->id . '/' . $a->stored_name, $a->label . '.' . pathinfo($a->stored_name, PATHINFO_EXTENSION),
            false, $a->mime, ['unit' => strtoupper($code), 'case_id' => $case->id]);
    }

    // ------------------------------------------------------------------ GAD lines, RBAS beneficiaries

    public function addItem(Request $request, string $code, int $id)
    {
        $case = $this->caseOr404($code, $id);
        $def = UnitCases::type($case->case_type);
        abort_unless(!empty($def['items']) && UnitAccess::canAct($this->admin(), $case, 'processor'), 403);
        if (!UnitCases::editable($def, $case)) {
            throw ValidationException::withMessages(['activity' => 'Lines can no longer change at this stage.']);
        }
        $d = $request->validate([
            'issue' => 'nullable|string|max:2000', 'objective' => 'nullable|string|max:2000', 'activity' => 'required|string|max:2000',
            'target' => 'nullable|string|max:300', 'indicator' => 'nullable|string|max:300', 'responsible_office' => 'nullable|string|max:200',
            'schedule_from' => 'nullable|date', 'schedule_to' => 'nullable|date|after_or_equal:schedule_from',
            'budget' => 'nullable|numeric|min:0|max:999999999999', 'expenditure' => 'nullable|numeric|min:0|max:999999999999',
            'participants_female' => 'nullable|integer|min:0', 'participants_male' => 'nullable|integer|min:0', 'participants_other' => 'nullable|integer|min:0',
            'accomplishment' => 'nullable|string|max:2000',
        ]);
        // amounts and counts left blank are stored as 0 (the columns are NOT NULL)
        foreach (['budget', 'expenditure', 'participants_female', 'participants_male', 'participants_other'] as $n) {
            $d[$n] = $d[$n] ?? 0;
        }
        DB::table('unit_case_items')->insert($d + ['case_id' => $case->id, 'created_at' => now(), 'updated_at' => now()]);
        UnitCases::event($case->id, 'item.added', 'Line added', null, null, $this->admin());

        return back()->with('success', 'Line added.');
    }

    public function addBeneficiary(Request $request, string $code, int $id)
    {
        $case = $this->caseOr404($code, $id);
        abort_unless(!empty(UnitCases::type($case->case_type)['beneficiaries']) && UnitAccess::canAct($this->admin(), $case, 'processor'), 403);
        $d = $request->validate(['name' => 'required|string|max:200', 'relationship' => 'required|string|max:100', 'declared_on' => 'nullable|date']);
        DB::table('unit_case_beneficiaries')->insert($d + ['case_id' => $case->id, 'status' => 'declared', 'created_at' => now(), 'updated_at' => now()]);
        UnitCases::event($case->id, 'beneficiary.declared', 'Declared beneficiary added', null, null, $this->admin());

        return back()->with('success', 'Declared beneficiary added. It is not verified until the responsible authority verifies it.');
    }

    public function verifyBeneficiary(Request $request, string $code, int $id, int $ben)
    {
        $case = $this->caseOr404($code, $id);
        abort_unless(UnitAccess::canAct($this->admin(), $case, 'recorder'), 403);
        if (in_array((int) $this->admin(), array_map('intval', array_filter([$case->created_by, $case->submitted_by])), true)) {
            throw ValidationException::withMessages(['status' => 'Separation of duties: you prepared or submitted this case, so someone else records the verification.']);
        }
        $d = $request->validate(['status' => 'required|in:verified,not_verified', 'reference' => 'required|string|max:200']);
        $done = DB::table('unit_case_beneficiaries')->where('id', $ben)->where('case_id', $case->id)->update([
            'status' => $d['status'], 'verification_reference' => $d['reference'],
            'verified_by' => (string) session('admin_email'), 'verified_at' => now(), 'updated_at' => now(),
        ]);
        abort_unless($done, 404);
        UnitCases::event($case->id, 'beneficiary.' . $d['status'], 'Beneficiary entitlement ' . str_replace('_', ' ', $d['status']) . ' by the responsible authority', null, null, $this->admin(), null, $d['reference']);
        AdminAudit::record('unit_case.beneficiary_' . $d['status'], 'case #' . $case->id, ['beneficiary_id' => $ben]);

        return back()->with('success', 'Beneficiary status recorded with the authority\'s reference.');
    }

    // ------------------------------------------------------------------ handoffs

    /** Send a handoff from a case: RBAS asks PMC/CMC for service history; any unit submits figures to GAD. */
    public function sendHandoff(Request $request, string $code, int $id)
    {
        $case = $this->caseOr404($code, $id);
        abort_unless(UnitAccess::canAct($this->admin(), $case, 'processor'), 403);
        $d = $request->validate(['purpose' => 'required|in:service_history,gad_submission', 'to_unit' => 'nullable|in:PMC,CMC',
            'title' => 'nullable|string|max:200', 'female' => 'nullable|integer|min:0', 'male' => 'nullable|integer|min:0', 'other' => 'nullable|integer|min:0']);
        if ($d['purpose'] === 'service_history') {
            abort_unless(strtoupper($code) === 'RBAS' && $case->personnel_id && !empty($d['to_unit']), 422);
            $person = Personnel::find($case->personnel_id);
            UnitHandoffs::send($case, $d['to_unit'], 'service_history', ['personnel_id' => $case->personnel_id, 'serial_number' => $person?->serial_number,
                'name' => $person?->full_name, 'requested_for' => $case->reference_no], $this->admin());
        } else {
            abort_if(strtoupper($code) === 'GAD', 422);
            UnitHandoffs::send($case, 'GAD', 'gad_submission', ['title' => $d['title'] ?? $case->reference_no,
                'participants' => ['female' => (int) ($d['female'] ?? 0), 'male' => (int) ($d['male'] ?? 0), 'other' => (int) ($d['other'] ?? 0)]], $this->admin());
        }

        return back()->with('success', 'Handoff sent. The receiving unit sees only the data shown in the handoff.');
    }

    public function handoffs(string $code)
    {
        $unit = $this->unitOr404($code);
        abort_unless(UnitAccess::isMember($this->admin(), $code) || UnitAccess::isSuper(), 404);

        return view('admin.units.handoffs', [
            'unit' => $unit,
            'incoming' => UnitHandoffs::incoming($code, UnitAccess::isMember($this->admin(), $code) ? UnitAccess::scopeIds($this->admin(), $code) : null)->paginate(25, ['h.*'], 'in'),
            'outgoing' => DB::table('unit_handoffs as h')->join('unit_cases as c', 'c.id', '=', 'h.case_id')
                ->where('h.from_unit', $unit->code)->whereIn('h.case_id', UnitAccess::caseQuery($this->admin(), $code)->select('c.id'))
                ->orderByDesc('h.id')->select('h.*', 'c.reference_no')->paginate(25, ['*'], 'out'),
            'canWork' => UnitAccess::has($this->admin(), $code, 'processor') || UnitAccess::has($this->admin(), $code, 'reviewer'),
        ]);
    }

    public function handoffAct(Request $request, string $code, int $handoff, string $step)
    {
        $this->unitOr404($code);
        $h = UnitHandoffs::incoming($code, UnitAccess::scopeIds($this->admin(), $code))->where('h.id', $handoff)->first();
        abort_unless($h && (UnitAccess::has($this->admin(), $code, 'processor') || UnitAccess::has($this->admin(), $code, 'reviewer')), 404);
        if ($step === 'acknowledge') {
            return UnitHandoffs::acknowledge($h, $this->admin())
                ? back()->with('success', 'Handoff acknowledged.')
                : back()->with('error', 'This handoff was already acknowledged or completed.');
        }
        abort_unless($step === 'complete', 404);
        $d = $request->validate(['response' => 'nullable|string|max:3000', 'attach_history' => 'nullable|boolean']);
        $response = trim((string) ($d['response'] ?? ''));
        if ($h->purpose === 'service_history' && $request->boolean('attach_history')) {
            $p = json_decode($h->payload, true) ?: [];
            $response = json_encode(['note' => $response, 'service_history' => UnitHandoffs::serviceHistory((int) ($p['personnel_id'] ?? 0))]);
        }
        if (!UnitHandoffs::complete($h, $response, $this->admin())) {
            return back()->with('error', 'This handoff was already completed.');
        }

        return back()->with('success', 'Handoff completed.');
    }

    // ------------------------------------------------------------------ reports and exports

    public function export(Request $request, string $code)
    {
        $unit = $this->unitOr404($code);
        $admin = $this->admin();
        $types = UnitCases::typesFor($code, $admin);
        $f = $request->validate(['type' => 'nullable|string|max:40', 'status' => 'nullable|string|max:40', 'q' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:20', 'scheme' => 'nullable|string|max:30', 'cycle' => 'nullable|integer']);
        $rows = $this->filtered(UnitAccess::caseQuery($admin, $code), $f, $types)->orderBy('c.id')->get(['c.reference_no', 'c.case_type', 'c.status', 'c.category', 'c.scheme', 'c.decision_reference', 'c.effective_date', 'c.created_at', 'c.updated_at', 'c.restricted']);
        AdminAudit::record('unit_cases.exported', $unit->code, ['rows' => $rows->count(), 'filters' => array_filter($f)]);
        $cell = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;   // no spreadsheet formulas
        $asOf = now('Asia/Manila')->format('Y-m-d H:i');

        return response()->streamDownload(function () use ($rows, $f, $asOf, $cell, $unit, $types) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [$unit->code . ' cases', 'As of ' . $asOf . ' (Asia/Manila)', 'Filters: ' . (json_encode(array_filter($f)) ?: 'none')], ',', '"', '');
            fputcsv($out, ['Reference', 'Type', 'Status', 'Category', 'Scheme', 'Decision / order reference', 'Effective date', 'Created', 'Updated'], ',', '"', '');
            foreach ($rows as $r) {
                $def = $types[$r->case_type] ?? null;
                fputcsv($out, array_map($cell, [$r->reference_no, $def['label'] ?? $r->case_type, $def['statuses'][$r->status] ?? $r->status,
                    $r->category, $r->scheme, $r->restricted ? '(restricted)' : $r->decision_reference, $r->effective_date, $r->created_at, $r->updated_at]), ',', '"', '');
            }
            fclose($out);
        }, strtolower($unit->code) . '-cases-' . now('Asia/Manila')->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** GAD aggregate report: budgets and sex-disaggregated participation, small groups suppressed. */
    public function report(Request $request, string $code)
    {
        $unit = $this->unitOr404($code);
        abort_unless(strtoupper($code) === 'GAD', 404);
        $year = (int) $request->query('year', now('Asia/Manila')->year);
        $cases = UnitAccess::caseQuery($this->admin(), 'GAD')->whereIn('c.case_type', ['gad_plan', 'gad_report'])->get(['c.id', 'c.case_type', 'c.status', 'c.data', 'c.reference_no']);
        $cases = $cases->filter(fn ($c) => (int) (json_decode((string) $c->data, true)['year'] ?? 0) === $year);
        $items = DB::table('unit_case_items')->whereIn('case_id', $cases->pluck('id')->all() ?: [0])->get();
        $small = (int) config('pcg_units.small_cell');
        $mask = fn (int $n) => $n > 0 && $n < $small ? 'fewer than ' . $small : number_format($n);

        return view('admin.units.report', [
            'unit' => $unit, 'year' => $year, 'asOf' => now('Asia/Manila'), 'small' => $small, 'mask' => $mask,
            'plans' => $cases->where('case_type', 'gad_plan')->count(), 'reports' => $cases->where('case_type', 'gad_report')->count(),
            'budget' => (float) $items->whereIn('case_id', $cases->where('case_type', 'gad_plan')->pluck('id'))->sum('budget'),
            'expenditure' => (float) $items->sum('expenditure'),
            'female' => (int) $items->sum('participants_female'), 'male' => (int) $items->sum('participants_male'), 'other' => (int) $items->sum('participants_other'),
            'submissions' => DB::table('unit_handoffs')->where('to_unit', 'GAD')->where('purpose', 'gad_submission')->whereYear('created_at', $year)->count(),
        ]);
    }

    // ------------------------------------------------------------------ CMC career profile, PMC leave monitoring, HRPC cycles

    public function career(string $code, int $personnel)
    {
        $unit = $this->unitOr404($code);
        abort_unless(strtoupper($code) === 'CMC' && UnitAccess::isMember($this->admin(), 'CMC'), 404);
        $person = Personnel::with(['rank', 'promotions.fromRank', 'promotions.toRank', 'assignments.orgUnit', 'trainings', 'currentAssignment'])->findOrFail($personnel);
        if (($ids = UnitAccess::scopeIds($this->admin(), 'CMC')) !== null) {
            abort_unless(in_array((int) optional($person->currentAssignment)->org_unit_id, array_map('intval', $ids), true), 404);
        }
        // verified completions from the MEPTDI learning module (course_students), when present
        $lms = \Illuminate\Support\Facades\Schema::hasTable('course_students')
            ? DB::table('course_students as s')->leftJoin('training_courses as t', 't.id', '=', 's.course_id')
                ->whereRaw('UPPER(TRIM(s.serial_number)) = ?', [Personnel::normalizeSerial($person->serial_number)])
                ->whereNotNull('s.date_ended')->get(['t.course_name', 's.date_attended', 's.date_ended'])
            : collect();
        // awards and decorations from the SOI (CG awards recorded by the Adjutant or declared by the member)
        $serial = Personnel::normalizeSerial($person->serial_number);
        $awardsFrom = function (string $table, array $cols) use ($serial) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($table)) {
                return collect();
            }
            $cols = array_values(array_filter($cols, fn ($c) => \Illuminate\Support\Facades\Schema::hasColumn($table, $c)));

            return DB::table($table)->whereRaw('UPPER(TRIM(serial_number)) = ?', [$serial])
                ->whereNotNull('type')->where('type', '<>', '')->orderBy('id')->get(array_merge(['id', 'type', 'authority'], $cols));
        };
        $awards = [
            'cg' => $awardsFrom('reinlist_cg_awards_decorations', ['added_by']),
            'other' => $awardsFrom('reinlist_awards', ['category']),
            'civilian' => $awardsFrom('reinlist_civilian_awards', []),
        ];
        AdminAudit::record('cmc.career_viewed', 'personnel #' . $person->id);

        return view('admin.units.career', [
            'unit' => $unit, 'person' => $person, 'lms' => $lms, 'awards' => $awards,
            'dossiers' => UnitAccess::caseQuery($this->admin(), 'CMC')->where('c.personnel_id', $person->id)->orderByDesc('c.id')->get(['c.id', 'c.reference_no', 'c.status', 'c.case_type']),
            'requirements' => UnitPolicies::latest('cmc.promotion.requirements'),
            'requirementsActive' => UnitPolicies::active('cmc.promotion.requirements'),
        ]);
    }

    public function careerSearch(Request $request, string $code)
    {
        $unit = $this->unitOr404($code);
        abort_unless(strtoupper($code) === 'CMC' && UnitAccess::isMember($this->admin(), 'CMC'), 404);
        if (!$request->filled('serial_number')) {
            return view('admin.units.career-search', ['unit' => $unit]);
        }
        $serial = Personnel::normalizeSerial((string) $request->validate(['serial_number' => 'required|string|max:100'])['serial_number']);
        $person = Personnel::query()->whereRaw('UPPER(TRIM(serial_number)) = ?', [$serial])->first();
        if (!$person) {
            return redirect()->route('admin.units.career.search', 'CMC')->withErrors(['serial_number' => 'No personnel record has that serial number.'])->withInput();
        }

        return redirect()->route('admin.units.career', ['CMC', $person->id]);
    }

    public function leave(Request $request, string $code)
    {
        $unit = $this->unitOr404($code);
        abort_unless(strtoupper($code) === 'PMC' && UnitAccess::isMember($this->admin(), 'PMC'), 404);
        $today = now('Asia/Manila')->toDateString();
        // a member limited to part of the organization sees only serials currently assigned there
        $scope = UnitAccess::scopeIds($this->admin(), 'PMC');
        $serials = $scope === null ? null : DB::table('personnel as p')->join('personnel_assignments as a', 'a.personnel_id', '=', 'p.id')
            ->whereNull('a.end_date')->whereIn('a.org_unit_id', $scope)->pluck('p.serial_number')
            ->map(fn ($s) => Personnel::normalizeSerial((string) $s))->all();
        $inScope = function ($q, string $col) use ($serials) {
            if ($serials !== null) {
                $q->whereIn(DB::raw('UPPER(TRIM(' . $col . '))'), $serials ?: ['']);
            }

            return $q;
        };
        // monitoring only: PMC sees the queue and the discrepancies; approval stays with the unit/command chain
        $pendingAging = $inScope(DB::table('leave_requests as l')->join('users as u', 'u.id', '=', 'l.user_id'), 'l.serial_number')
            ->whereRaw('LOWER(l.status) = ?', ['pending'])->orderBy('l.created_at')->limit(50)
            ->get(['l.id', 'l.leave_type', 'l.start_date', 'l.end_date', 'l.days', 'l.created_at', 'u.mother_unit', 'u.serial_number']);
        // discrepancies the ledger can show without any rule: approved leave with no deduction, more than one deduction, overlaps
        $noDebit = $inScope(DB::table('leave_requests as l'), 'l.serial_number')->whereRaw('LOWER(l.status) = ?', ['approved'])
            ->whereNotExists(fn ($q) => $q->from('leave_credit_entries as e')->whereColumn('e.leave_request_id', 'l.id')->where('e.kind', 'used'))
            ->get(['l.id', 'l.serial_number', 'l.leave_type', 'l.start_date', 'l.end_date']);
        $noDebit = $noDebit->filter(fn ($l) => LeaveCredits::poolFor($l->leave_type) !== null)->values();
        $doubleDebit = $inScope(DB::table('leave_credit_entries'), 'serial_number')->where('kind', 'used')->whereNotNull('leave_request_id')
            ->select('leave_request_id', 'serial_number', DB::raw('COUNT(*) as n'))->groupBy('leave_request_id', 'serial_number')->having('n', '>', 1)->get();
        $overlaps = DB::table('leave_requests as a')->join('leave_requests as b', function ($j) {
            $j->on('a.user_id', '=', 'b.user_id')->whereColumn('a.id', '<', 'b.id')
                ->whereColumn('a.start_date', '<=', 'b.end_date')->whereColumn('b.start_date', '<=', 'a.end_date');
        });
        $overlaps = $inScope($overlaps, 'a.serial_number')->whereRaw('LOWER(a.status) = ?', ['approved'])->whereRaw('LOWER(b.status) = ?', ['approved'])
            ->get(['a.id as a_id', 'b.id as b_id', 'a.serial_number']);

        return view('admin.units.leave', compact('unit', 'pendingAging', 'noDebit', 'doubleDebit', 'overlaps', 'today') + [
            'policy' => UnitPolicies::latest('pmc.leave.counting'),
        ]);
    }

    public function cycles(string $code)
    {
        $unit = $this->unitOr404($code);
        abort_unless(strtoupper($code) === 'HRPC', 404);

        return view('admin.units.cycles', ['unit' => $unit, 'cycles' => DB::table('recruitment_cycles')->orderByDesc('id')->get(),
            'canEdit' => UnitAccess::has($this->admin(), 'HRPC', 'head')]);
    }

    public function storeCycle(Request $request, string $code)
    {
        $this->unitOr404($code);
        abort_unless(strtoupper($code) === 'HRPC' && UnitAccess::has($this->admin(), 'HRPC', 'head'), 403);
        $d = $request->validate([
            'code' => 'required|string|max:50|unique:recruitment_cycles,code', 'name' => 'required|string|max:200',
            'category' => 'required|in:' . implode(',', array_keys(config('pcg_units.categories'))),
            'scheme' => 'required|in:' . implode(',', array_keys(config('pcg_units.schemes'))),
            'opens_on' => 'nullable|date', 'closes_on' => 'nullable|date|after_or_equal:opens_on', 'status' => 'required|in:planned,open,closed',
        ]);
        DB::table('recruitment_cycles')->insert($d + ['created_at' => now(), 'updated_at' => now()]);
        AdminAudit::record('hrpc.cycle_created', $d['code']);

        return back()->with('success', 'Recruitment cycle saved.');
    }
}
