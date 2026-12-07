<?php

namespace App\Http\Controllers;

use App\Models\Personnel;
use App\Services\OrgScope;
use App\Support\AdminAudit;
use App\Support\AdminPermissions;
use App\Support\Separations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Retirement and separation records (TOR V5 1.2, owner request 2026-12-07).
 * Viewing: personnel.view; recording and reversing: personnel.edit; scope: OrgScope.
 */
class SeparationController extends Controller
{
    public function __construct(private OrgScope $scope)
    {
    }

    public function index(Request $request)
    {
        abort_unless(Separations::ready(), 503, 'Separation records are not set up yet: run php artisan migrate.');
        $filters = $request->validate([
            'year' => 'nullable|integer|min:1950|max:2100',
            'type' => ['nullable', Rule::in(array_keys(Separations::TYPES))],
            'reversed' => 'nullable|boolean',
        ]);
        $unitIds = $this->scope->unitIds();

        return view('admin.separations.index', [
            'records' => Separations::list($unitIds, $filters),
            'attrition' => Separations::attrition($unitIds),
            'upcoming' => Separations::upcomingRetirements($this->scope->personnelQuery()),
            'retirementAge' => config('pcg.retirement.compulsory_age'),
            'monthsAhead' => (int) config('pcg.retirement.months_ahead', 12),
            'filters' => $filters + ['year' => null, 'type' => null, 'reversed' => false],
            'canEdit' => AdminPermissions::can('personnel.edit'),
        ]);
    }

    public function store(Request $request, Personnel $personnel)
    {
        abort_unless(Separations::ready() && $this->scope->canSee($personnel), 404);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Separations::TYPES))],
            'effective_date' => 'required|date|before_or_equal:' . now('Asia/Manila')->toDateString(),
            'order_reference' => 'required|string|max:255',
            'remarks' => 'nullable|string|max:2000',
        ], [
            'effective_date.before_or_equal' => 'Record a separation once it takes effect (today or earlier).',
            'order_reference.required' => 'Name the order or document that authorizes the separation.',
        ]);

        $id = Separations::record($personnel, $data, session('admin_user_id'));
        AdminAudit::record('personnel.separated', $personnel->serial_number, ['separation_id' => $id, 'type' => $data['type']]);

        return redirect()->route('admin.personnel.show', $personnel->id)
            ->with('success', Separations::TYPES[$data['type']] . ' recorded. The current assignment and any position ended on ' . \Illuminate\Support\Carbon::parse($data['effective_date'])->format('d M Y') . '.');
    }

    public function reverse(Request $request, int $separation)
    {
        $row = DB::table('personnel_separations')->where('id', $separation)->first();
        abort_unless($row, 404);
        $person = Personnel::findOrFail($row->personnel_id);
        // the person has no current assignment any more: the unit they left decides the scope
        abort_unless($this->scope->isOrgWide() || ($row->org_unit_id && $this->scope->canUseUnit((int) $row->org_unit_id)), 404);

        $data = $request->validate(['reverse_reason' => 'required|string|max:500']);
        Separations::reverse($separation, $data['reverse_reason'], session('admin_user_id'));
        AdminAudit::record('personnel.separation_reversed', $person->serial_number, ['separation_id' => $separation, 'reason' => $data['reverse_reason']]);

        return redirect()->route('admin.personnel.show', $person->id)
            ->with('success', 'Separation reversed; the person is active again. Their ended assignment stays in the history: record a new assignment if they return to a unit.');
    }
}
