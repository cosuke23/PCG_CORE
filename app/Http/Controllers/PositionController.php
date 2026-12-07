<?php

namespace App\Http\Controllers;

use App\Models\OrgUnit;
use App\Models\Rank;
use App\Services\OrgScope;
use App\Support\AdminAudit;
use App\Support\AdminPermissions;
use App\Support\Positions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Positions, holders and the manpower complement (TOR V5 1.3 / 1.7, owner request 2026-12-07).
 * Viewing: org.view; changes: personnel.edit. Every unit and person goes through OrgScope.
 */
class PositionController extends Controller
{
    public function __construct(private OrgScope $scope)
    {
    }

    public function index(Request $request)
    {
        abort_unless(Positions::ready(), 503, 'Positions are not set up yet: run php artisan migrate.');

        $filters = $request->validate([
            'unit' => 'nullable|integer',
            'show' => ['nullable', Rule::in(['all', 'vacant', 'filled', 'inactive'])],
        ]);
        if (!empty($filters['unit']) && !$this->scope->canUseUnit((int) $filters['unit'])) {
            abort(404);
        }

        $unitIds = $this->scope->unitIds();
        $units = $this->unitOptions();
        $selectedUnit = !empty($filters['unit']) ? $units->firstWhere('id', (int) $filters['unit']) : null;

        return view('admin.positions.index', [
            'complement' => Positions::complement($unitIds),
            'positions' => Positions::list($unitIds, $filters),
            'units' => $units,
            'ranks' => Rank::where('is_active', true)->orderBy('classification')->orderByDesc('seniority')->get(['id', 'code', 'classification']),
            'filters' => $filters + ['unit' => null, 'show' => 'all'],
            'selectedUnit' => $selectedUnit,
            'candidates' => $selectedUnit ? Positions::candidates($selectedUnit->id) : collect(),
            'canEdit' => AdminPermissions::can('personnel.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validatePosition($request);
        $id = DB::table('positions')->insertGetId($data + [
            'is_active' => true, 'created_by' => session('admin_user_id'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        AdminAudit::record('positions.created', 'position:' . $id, ['org_unit_id' => $data['org_unit_id']]);

        return redirect()->route('admin.positions.index', ['unit' => $data['org_unit_id']])
            ->with('success', 'Position "' . $data['title'] . '" added. It shows as vacant until someone fills it.');
    }

    public function update(Request $request, int $position)
    {
        $row = $this->position($position);
        $data = $this->validatePosition($request, (int) $row->org_unit_id);
        $data['is_active'] = $request->boolean('is_active');
        if (!$data['is_active'] && DB::table('position_holders')->where('position_id', $position)->whereNull('end_date')->exists()) {
            return back()->withErrors(['is_active' => 'Vacate the position before deactivating it.']);
        }
        DB::table('positions')->where('id', $position)->update($data + ['updated_by' => session('admin_user_id'), 'updated_at' => now()]);
        AdminAudit::record('positions.updated', 'position:' . $position, ['active' => $data['is_active']]);

        return redirect()->route('admin.positions.index', ['unit' => $row->org_unit_id])->with('success', 'Position updated.');
    }

    public function fill(Request $request, int $position)
    {
        $row = $this->position($position);
        $data = $request->validate([
            'personnel_id' => 'required|integer|exists:personnel,id',
            'start_date' => 'required|date|before_or_equal:' . now('Asia/Manila')->addYear()->toDateString(),
            'order_reference' => 'nullable|string|max:255',
        ]);
        abort_unless($this->scope->canSee(\App\Models\Personnel::findOrFail($data['personnel_id'])), 404);

        Positions::fill($position, (int) $data['personnel_id'], $data['start_date'], $data['order_reference'] ?? null, session('admin_user_id'));
        AdminAudit::record('positions.filled', 'position:' . $position, ['personnel_id' => (int) $data['personnel_id']]);

        return redirect()->route('admin.positions.index', ['unit' => $row->org_unit_id])->with('success', 'Position "' . $row->title . '" filled.');
    }

    public function vacate(Request $request, int $position)
    {
        $row = $this->position($position);
        $data = $request->validate([
            'end_date' => 'required|date',
            'end_reason' => 'required|string|max:255',
        ]);

        Positions::vacate($position, $data['end_date'], $data['end_reason'], session('admin_user_id'));
        AdminAudit::record('positions.vacated', 'position:' . $position);

        return redirect()->route('admin.positions.index', ['unit' => $row->org_unit_id])
            ->with('success', 'Position "' . $row->title . '" is now vacant. The holder stays in its history.');
    }

    private function position(int $id): object
    {
        $row = DB::table('positions')->where('id', $id)->first();
        abort_unless($row && $this->scope->canUseUnit((int) $row->org_unit_id), 404);

        return $row;
    }

    private function validatePosition(Request $request, ?int $fixedUnit = null): array
    {
        $data = $request->validate([
            'org_unit_id' => [$fixedUnit ? 'nullable' : 'required', 'integer', Rule::exists('org_units', 'id')->where('is_active', true)],
            'title' => 'required|string|max:150',
            'classification' => ['nullable', Rule::in(['officer', 'non_officer'])],
            'rank_id' => ['nullable', 'integer', Rule::exists('ranks', 'id')],
            'source_reference' => 'required|string|max:255',
            'remarks' => 'nullable|string|max:2000',
        ], [
            'source_reference.required' => 'Name the table of organization or order that authorizes this position.',
        ]);
        $data['org_unit_id'] = $fixedUnit ?? (int) $data['org_unit_id'];
        if (!$this->scope->canUseUnit($data['org_unit_id'])) {
            abort(404);
        }
        if (!empty($data['rank_id'])) {
            $data['classification'] = Rank::whereKey($data['rank_id'])->value('classification');
        }

        return $data;
    }

    private function unitOptions()
    {
        return OrgUnit::flatTree()->filter(fn ($u) => $u->is_active && $this->scope->canUseUnit($u->id))->values();
    }
}
