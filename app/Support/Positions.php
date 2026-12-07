<?php

namespace App\Support;

use App\Models\OrgUnit;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Positions (billets), who holds them, and the manpower complement per unit
 * (TOR V5 1.3 and 1.7, owner request 2026-12-07).
 *
 * Billets come from the approved table of organization and are entered by HR; the
 * system never makes up an authorized strength. A holder must be currently assigned
 * to the billet's unit. Holder rows are closed, never edited or deleted.
 */
class Positions
{
    public static function ready(): bool
    {
        return Schema::hasTable('positions') && Schema::hasTable('position_holders');
    }

    /**
     * Billets of the given units with their current holder.
     *
     * @param  int[]|null  $unitIds  null = all units
     */
    public static function list(?array $unitIds, array $filters = []): Collection
    {
        $today = Carbon::today('Asia/Manila')->toDateString();

        return DB::table('positions as p')
            ->join('org_units as u', 'u.id', '=', 'p.org_unit_id')
            ->leftJoin('ranks as r', 'r.id', '=', 'p.rank_id')
            ->leftJoin('position_holders as h', function ($j) {
                $j->on('h.position_id', '=', 'p.id')->whereNull('h.end_date');
            })
            ->leftJoin('personnel as pe', 'pe.id', '=', 'h.personnel_id')
            ->leftJoin('ranks as pr', 'pr.id', '=', 'pe.rank_id')
            ->when($unitIds !== null, fn ($q) => $q->whereIn('p.org_unit_id', $unitIds ?: [0]))
            ->when(!empty($filters['unit']), fn ($q) => $q->where('p.org_unit_id', (int) $filters['unit']))
            ->when(($filters['show'] ?? '') === 'vacant', fn ($q) => $q->where('p.is_active', true)->whereNull('h.id'))
            ->when(($filters['show'] ?? '') === 'filled', fn ($q) => $q->whereNotNull('h.id'))
            ->when(($filters['show'] ?? '') === 'inactive', fn ($q) => $q->where('p.is_active', false))
            ->when(!in_array($filters['show'] ?? '', ['inactive'], true), fn ($q) => $q->where('p.is_active', true))
            ->orderBy('u.code')->orderBy('p.title')->orderBy('p.id')
            ->select(
                'p.id', 'p.org_unit_id', 'p.title', 'p.classification', 'p.rank_id', 'p.source_reference', 'p.is_active', 'p.remarks',
                'u.code as unit_code', 'u.name as unit_name',
                'r.code as rank_code',
                'h.id as holder_id', 'h.start_date as held_since', 'h.order_reference as holder_order',
                'pe.id as personnel_id', 'pe.serial_number', 'pe.full_name', 'pr.code as holder_rank'
            )
            ->get()
            ->map(function ($row) use ($today) {
                $row->vacant = $row->is_active && !$row->holder_id;
                $row->held_since_label = $row->held_since ? Carbon::parse($row->held_since)->format('d M Y') : null;
                return $row;
            });
    }

    /**
     * Manpower complement per unit: authorized billets, filled, vacant, and the actual
     * strength (people currently assigned), so over- and under-strength show.
     *
     * @param  int[]|null  $unitIds
     */
    public static function complement(?array $unitIds): array
    {
        $units = OrgUnit::query()
            ->when($unitIds !== null, fn ($q) => $q->whereIn('id', $unitIds ?: [0]))
            ->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);

        $authorized = DB::table('positions')->where('is_active', true)
            ->selectRaw('org_unit_id, count(*) as n')->groupBy('org_unit_id')->pluck('n', 'org_unit_id');
        $filled = DB::table('positions as p')
            ->join('position_holders as h', fn ($j) => $j->on('h.position_id', '=', 'p.id')->whereNull('h.end_date'))
            ->where('p.is_active', true)
            ->selectRaw('p.org_unit_id, count(*) as n')->groupBy('p.org_unit_id')->pluck('n', 'org_unit_id');
        $strength = DB::table('personnel_assignments as a')
            ->join('personnel as pe', 'pe.id', '=', 'a.personnel_id')
            ->whereNull('a.end_date')->whereRaw('lower(pe.service_status) = ?', ['active'])
            ->selectRaw('a.org_unit_id, count(*) as n')->groupBy('a.org_unit_id')->pluck('n', 'org_unit_id');

        $rows = [];
        $totals = ['authorized' => 0, 'filled' => 0, 'vacant' => 0, 'strength' => 0];
        foreach ($units as $u) {
            $a = (int) ($authorized[$u->id] ?? 0);
            $f = (int) ($filled[$u->id] ?? 0);
            $s = (int) ($strength[$u->id] ?? 0);
            if ($a === 0 && $s === 0) {
                continue;
            }
            $row = ['id' => $u->id, 'code' => $u->code, 'name' => $u->name, 'authorized' => $a, 'filled' => $f,
                'vacant' => $a - $f, 'strength' => $s, 'difference' => $a ? $s - $a : null,
                'fill_percent' => $a ? (int) round($f * 100 / $a) : null];
            $rows[] = $row;
            foreach (['authorized', 'filled', 'vacant', 'strength'] as $k) {
                $totals[$k] += $row[$k];
            }
        }
        $totals['fill_percent'] = $totals['authorized'] ? (int) round($totals['filled'] * 100 / $totals['authorized']) : null;

        return ['rows' => $rows, 'totals' => $totals];
    }

    /** People currently assigned to the unit who hold no billet there (to fill a billet with). */
    public static function candidates(int $unitId): Collection
    {
        return DB::table('personnel_assignments as a')
            ->join('personnel as pe', 'pe.id', '=', 'a.personnel_id')
            ->leftJoin('ranks as r', 'r.id', '=', 'pe.rank_id')
            ->whereNull('a.end_date')->where('a.org_unit_id', $unitId)
            ->whereRaw('lower(pe.service_status) = ?', ['active'])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('position_holders as h')
                ->whereColumn('h.personnel_id', 'pe.id')->whereNull('h.end_date'))
            ->orderBy('pe.full_name')
            ->get(['pe.id', 'pe.serial_number', 'pe.full_name', 'r.code as rank_code']);
    }

    /** Puts a person in a vacant billet. */
    public static function fill(int $positionId, int $personnelId, string $startDate, ?string $orderReference, ?int $adminId): int
    {
        return DB::transaction(function () use ($positionId, $personnelId, $startDate, $orderReference, $adminId) {
            $position = DB::table('positions')->where('id', $positionId)->lockForUpdate()->first();
            if (!$position || !$position->is_active) {
                throw ValidationException::withMessages(['position' => 'That position is not active.']);
            }
            if (DB::table('position_holders')->where('position_id', $positionId)->whereNull('end_date')->exists()) {
                throw ValidationException::withMessages(['position' => 'That position is already filled. Vacate it first.']);
            }
            if (DB::table('position_holders')->where('personnel_id', $personnelId)->whereNull('end_date')->exists()) {
                throw ValidationException::withMessages(['personnel_id' => 'That person already holds a position. Vacate it first.']);
            }
            $assignment = DB::table('personnel_assignments')->where('personnel_id', $personnelId)->whereNull('end_date')->first();
            if (!$assignment || (int) $assignment->org_unit_id !== (int) $position->org_unit_id) {
                throw ValidationException::withMessages(['personnel_id' => 'The person must be assigned to this unit first (Personnel, Record an assignment).']);
            }
            $start = Carbon::parse($startDate)->startOfDay();
            if ($start->lt(Carbon::parse($assignment->start_date))) {
                throw ValidationException::withMessages(['start_date' => 'The start date cannot be before the person joined the unit (' . Carbon::parse($assignment->start_date)->format('d M Y') . ').']);
            }
            $lastEnd = DB::table('position_holders')->where('position_id', $positionId)->max('end_date');
            if ($lastEnd && $start->lte(Carbon::parse($lastEnd))) {
                throw ValidationException::withMessages(['start_date' => 'The start date must be after the previous holder left (' . Carbon::parse($lastEnd)->format('d M Y') . ').']);
            }

            return DB::table('position_holders')->insertGetId([
                'position_id' => $positionId, 'personnel_id' => $personnelId, 'start_date' => $start->toDateString(),
                'order_reference' => $orderReference, 'created_by' => $adminId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    /** Ends the current holder of a billet (the history row is kept). */
    public static function vacate(int $positionId, string $endDate, ?string $reason, ?int $adminId): void
    {
        DB::transaction(function () use ($positionId, $endDate, $reason, $adminId) {
            $holder = DB::table('position_holders')->where('position_id', $positionId)->whereNull('end_date')->lockForUpdate()->first();
            if (!$holder) {
                throw ValidationException::withMessages(['position' => 'That position is already vacant.']);
            }
            $end = Carbon::parse($endDate)->startOfDay();
            if ($end->lt(Carbon::parse($holder->start_date))) {
                throw ValidationException::withMessages(['end_date' => 'The end date cannot be before the holder started (' . Carbon::parse($holder->start_date)->format('d M Y') . ').']);
            }
            DB::table('position_holders')->where('id', $holder->id)->update([
                'end_date' => $end->toDateString(), 'end_reason' => $reason, 'ended_by' => $adminId, 'updated_at' => now(),
            ]);
        });
    }

    /**
     * A person who leaves the billet's unit (transfer) or the service no longer holds a billet:
     * their open holder rows end on $endDate. Called by PersonnelAssignments and Separations.
     */
    public static function endFor(int $personnelId, string $endDate, string $reason, ?int $adminId, ?int $keepUnitId = null): int
    {
        if (!self::ready()) {
            return 0;
        }
        $q = DB::table('position_holders as h')->join('positions as p', 'p.id', '=', 'h.position_id')
            ->where('h.personnel_id', $personnelId)->whereNull('h.end_date')
            ->when($keepUnitId !== null, fn ($q) => $q->where('p.org_unit_id', '<>', $keepUnitId));
        $ids = $q->pluck('h.id');
        foreach ($ids as $id) {
            $start = DB::table('position_holders')->where('id', $id)->value('start_date');
            $end = max(Carbon::parse($endDate)->toDateString(), Carbon::parse($start)->toDateString());
            DB::table('position_holders')->where('id', $id)->update([
                'end_date' => $end, 'end_reason' => $reason, 'ended_by' => $adminId, 'updated_at' => now(),
            ]);
        }

        return $ids->count();
    }
}
