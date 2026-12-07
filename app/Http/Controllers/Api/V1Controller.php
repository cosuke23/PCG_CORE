<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrgUnit;
use App\Models\Personnel;
use App\Models\Rank;
use App\Support\ApiClients;
use App\Support\Positions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Read-only API v1 for other PCG systems (TOR V5 1.11, docs/API.md, docs/api/openapi.yaml).
 * Every list is limited to the client's unit (and below) when the client has one.
 * Never returned: birth date, email, contact number, addresses, documents, SOI details.
 */
class V1Controller extends Controller
{
    private function client(Request $request): object
    {
        return $request->attributes->get('api_client');
    }

    private function unitIds(Request $request): ?array
    {
        return ApiClients::unitIds($this->client($request));
    }

    /** Unit id for a ?unit=CODE filter inside the client's scope, or a 404 response. */
    private function unitFilter(Request $request, ?string $code): ?array
    {
        if (!$code) {
            return $this->unitIds($request);
        }
        $unit = OrgUnit::where('code', $code)->first();
        $scope = $this->unitIds($request);
        abort_if(!$unit || ($scope !== null && !in_array($unit->id, $scope, true)), 404, 'Unknown unit.');

        return $unit->subtreeIds();
    }

    public function orgUnits(Request $request)
    {
        $scope = $this->unitIds($request);
        $all = OrgUnit::query()->get(['id', 'parent_id', 'code', 'name', 'type', 'is_active'])->keyBy('id');
        $rows = $all->filter(fn ($u) => $scope === null || in_array($u->id, $scope, true))->sortBy('code')->values()
            ->map(fn ($u) => ['code' => $u->code, 'name' => $u->name, 'type' => $u->type,
                'parent_code' => $u->parent_id ? ($all[$u->parent_id]->code ?? null) : null, 'is_active' => (bool) $u->is_active]);

        return response()->json(['data' => $rows]);
    }

    public function personnel(Request $request)
    {
        $f = $request->validate([
            'unit' => 'nullable|string|max:50',
            'status' => 'nullable|string|max:30',
            'classification' => ['nullable', Rule::in(array_keys(Rank::CLASSIFICATIONS))],
            'updated_since' => 'nullable|date',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:200',
        ]);
        $unitIds = $this->unitFilter($request, $f['unit'] ?? null);

        $q = Personnel::query()->with(['rank', 'currentAssignment.orgUnit'])
            ->when($unitIds !== null, fn ($q) => $q->whereHas('currentAssignment', fn ($a) => $a->whereIn('org_unit_id', $unitIds ?: [0])))
            ->when(!empty($f['status']), fn ($q) => $q->whereRaw('lower(service_status) = ?', [strtolower($f['status'])]))
            ->when(!empty($f['classification']), fn ($q) => $q->where('classification', $f['classification']))
            ->when(!empty($f['updated_since']), fn ($q) => $q->where('updated_at', '>=', $f['updated_since']))
            ->orderBy('serial_number');

        $page = $q->paginate((int) ($f['per_page'] ?? 100));

        return response()->json([
            'data' => collect($page->items())->map(fn ($p) => $this->personSummary($p)),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function person(Request $request, string $serial)
    {
        $p = Personnel::with(['rank', 'currentAssignment.orgUnit', 'assignments.orgUnit', 'promotions.fromRank', 'promotions.toRank'])
            ->where('serial_number', $serial)->first();
        $scope = $this->unitIds($request);
        abort_if(!$p || ($scope !== null && !in_array($p->currentAssignment?->org_unit_id, $scope, true)), 404, 'Unknown serial number.');

        $d = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->toDateString() : null;
        $out = $this->personSummary($p) + [
            'assignments' => $p->assignments->sortByDesc('start_date')->values()->map(fn ($a) => [
                'unit_code' => $a->orgUnit?->code, 'start_date' => $d($a->start_date), 'end_date' => $d($a->end_date), 'order_reference' => $a->order_reference]),
            'promotions' => $p->promotions->sortByDesc('effective_date')->values()->map(fn ($r) => [
                'from_rank' => $r->fromRank?->code, 'to_rank' => $r->toRank?->code, 'effective_date' => $d($r->effective_date), 'order_reference' => $r->order_reference]),
            'positions' => Positions::ready() ? DB::table('position_holders as h')->join('positions as po', 'po.id', '=', 'h.position_id')
                ->join('org_units as u', 'u.id', '=', 'po.org_unit_id')->where('h.personnel_id', $p->id)->orderByDesc('h.start_date')
                ->get(['po.title', 'u.code as unit_code', 'h.start_date', 'h.end_date'])
                ->map(fn ($h) => ['title' => $h->title, 'unit_code' => $h->unit_code, 'start_date' => $d($h->start_date), 'end_date' => $d($h->end_date)]) : [],
            'separation' => ($s = \App\Support\Separations::current($p->id))
                ? ['type' => $s->type, 'effective_date' => $d($s->effective_date), 'order_reference' => $s->order_reference] : null,
        ];

        return response()->json(['data' => $out]);
    }

    public function positions(Request $request)
    {
        $f = $request->validate(['unit' => 'nullable|string|max:50', 'show' => 'nullable|in:all,vacant,filled']);
        $unitIds = $this->unitFilter($request, $f['unit'] ?? null);
        if (!Positions::ready()) {
            return response()->json(['data' => []]);
        }
        $rows = Positions::list($unitIds, ['show' => $f['show'] ?? 'all'])->map(fn ($r) => [
            'id' => $r->id, 'unit_code' => $r->unit_code, 'title' => $r->title, 'rank' => $r->rank_code, 'classification' => $r->classification,
            'source_reference' => $r->source_reference, 'vacant' => (bool) $r->vacant,
            'holder' => $r->holder_id ? ['serial_number' => $r->serial_number, 'full_name' => $r->full_name, 'rank' => $r->holder_rank, 'since' => $r->held_since] : null,
        ])->values();

        return response()->json(['data' => $rows]);
    }

    public function complement(Request $request)
    {
        $c = Positions::ready() ? Positions::complement($this->unitIds($request)) : ['rows' => [], 'totals' => []];

        return response()->json(['data' => collect($c['rows'])->map(fn ($r) => collect($r)->except('id')->all())->values(), 'totals' => $c['totals']]);
    }

    private function personSummary(Personnel $p): array
    {
        return [
            'serial_number' => $p->serial_number,
            'full_name' => $p->full_name,
            'last_name' => $p->last_name,
            'first_name' => $p->first_name,
            'middle_name' => $p->middle_name,
            'suffix' => $p->suffix,
            'rank' => $p->rank ? ['code' => $p->rank->code, 'name' => $p->rank->name] : null,
            'classification' => $p->classification,
            'service_status' => $p->service_status,
            'unit' => $p->currentAssignment?->orgUnit ? ['code' => $p->currentAssignment->orgUnit->code, 'name' => $p->currentAssignment->orgUnit->name] : null,
            'assigned_since' => $p->currentAssignment?->start_date?->toDateString(),
            'updated_at' => $p->updated_at?->toIso8601String(),
        ];
    }
}
