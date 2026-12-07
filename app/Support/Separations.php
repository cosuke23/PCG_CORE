<?php

namespace App\Support;

use App\Models\Personnel;
use App\Models\PersonnelAssignment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Retirement and separation records (TOR V5 1.2, owner request 2026-12-07).
 *
 * Recording one ends the person's current assignment and any position on the effective
 * date and sets their service status (retired / separated). The member's sign-in account
 * is not touched. A record made by mistake is reversed with a reason; the ended assignment
 * stays in the history and HR assigns the person again if needed.
 *
 * Upcoming compulsory retirements are listed only when pcg.retirement.compulsory_age is set
 * from the PCG directive (never assumed).
 */
class Separations
{
    public const TYPES = [
        'retirement' => 'Retirement',
        'resignation' => 'Resignation',
        'discharge' => 'Discharge',
        'end_of_enlistment' => 'End of enlistment (not re-enlisted)',
        'death' => 'Death',
        'other' => 'Other',
    ];

    public static function ready(): bool
    {
        return Schema::hasTable('personnel_separations');
    }

    public static function statusFor(string $type): string
    {
        return $type === 'retirement' ? 'retired' : 'separated';
    }

    public static function current(int $personnelId): ?object
    {
        if (!self::ready()) {
            return null;
        }

        return DB::table('personnel_separations')->where('personnel_id', $personnelId)->whereNull('reversed_at')
            ->orderByDesc('effective_date')->orderByDesc('id')->first();
    }

    public static function record(Personnel $person, array $data, ?int $adminId): int
    {
        return DB::transaction(function () use ($person, $data, $adminId) {
            $person = Personnel::whereKey($person->id)->lockForUpdate()->firstOrFail();
            if (self::current($person->id)) {
                throw ValidationException::withMessages(['type' => 'A separation is already recorded for this person. Reverse it first if it was a mistake.']);
            }
            $effective = Carbon::parse($data['effective_date'])->startOfDay();
            $current = PersonnelAssignment::where('personnel_id', $person->id)->whereNull('end_date')->lockForUpdate()->first();
            if ($current && $effective->lt($current->start_date)) {
                throw ValidationException::withMessages(['effective_date' => 'The effective date cannot be before the current assignment started (' . $current->start_date->format('d M Y') . ').']);
            }

            if ($current) {
                $current->update(['end_date' => $effective, 'ended_by' => $adminId]);
            }
            Positions::endFor($person->id, $effective->toDateString(), self::TYPES[$data['type']], $adminId);

            $id = DB::table('personnel_separations')->insertGetId([
                'personnel_id' => $person->id,
                'type' => $data['type'],
                'effective_date' => $effective->toDateString(),
                'order_reference' => $data['order_reference'],
                'org_unit_id' => $current?->org_unit_id,
                'remarks' => $data['remarks'] ?? null,
                'recorded_by' => $adminId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $person->update(['service_status' => self::statusFor($data['type']), 'updated_by' => $adminId]);

            return $id;
        });
    }

    public static function reverse(int $separationId, string $reason, ?int $adminId): object
    {
        return DB::transaction(function () use ($separationId, $reason, $adminId) {
            $row = DB::table('personnel_separations')->where('id', $separationId)->lockForUpdate()->first();
            if (!$row || $row->reversed_at) {
                throw ValidationException::withMessages(['reverse_reason' => 'That record is already reversed.']);
            }
            DB::table('personnel_separations')->where('id', $separationId)->update([
                'reversed_at' => now(), 'reversed_by' => $adminId, 'reverse_reason' => $reason, 'updated_at' => now(),
            ]);
            Personnel::whereKey($row->personnel_id)->update(['service_status' => 'active', 'updated_by' => $adminId, 'updated_at' => now()]);

            return $row;
        });
    }

    /**
     * Separation records in scope: org-wide admins see all; a scoped admin sees the
     * records of people who left one of their units.
     *
     * @param  int[]|null  $unitIds
     */
    public static function list(?array $unitIds, array $filters = []): Collection
    {
        return DB::table('personnel_separations as s')
            ->join('personnel as p', 'p.id', '=', 's.personnel_id')
            ->leftJoin('ranks as r', 'r.id', '=', 'p.rank_id')
            ->leftJoin('org_units as u', 'u.id', '=', 's.org_unit_id')
            ->when($unitIds !== null, fn ($q) => $q->whereIn('s.org_unit_id', $unitIds ?: [0]))
            ->when(!empty($filters['year']), fn ($q) => $q->whereYear('s.effective_date', (int) $filters['year']))
            ->when(!empty($filters['type']), fn ($q) => $q->where('s.type', $filters['type']))
            ->when(empty($filters['reversed']), fn ($q) => $q->whereNull('s.reversed_at'))
            ->orderByDesc('s.effective_date')->orderByDesc('s.id')
            ->get(['s.*', 'p.serial_number', 'p.full_name', 'r.code as rank_code', 'u.code as unit_code']);
    }

    /**
     * Attrition by year and type (reversed records left out).
     *
     * @param  int[]|null  $unitIds
     * @return array{years: int[], types: array<string,string>, counts: array<int, array<string,int>>, totals: array<int,int>}
     */
    public static function attrition(?array $unitIds, int $years = 5): array
    {
        $from = Carbon::today('Asia/Manila')->subYears($years - 1)->startOfYear();
        $rows = DB::table('personnel_separations')
            ->whereNull('reversed_at')->where('effective_date', '>=', $from->toDateString())
            ->when($unitIds !== null, fn ($q) => $q->whereIn('org_unit_id', $unitIds ?: [0]))
            ->get(['type', 'effective_date']);

        $yearList = range((int) $from->year, (int) Carbon::today('Asia/Manila')->year);
        $counts = [];
        $totals = array_fill_keys($yearList, 0);
        foreach ($yearList as $y) {
            $counts[$y] = array_fill_keys(array_keys(self::TYPES), 0);
        }
        foreach ($rows as $r) {
            $y = (int) substr((string) $r->effective_date, 0, 4);
            if (isset($counts[$y][$r->type])) {
                $counts[$y][$r->type]++;
                $totals[$y]++;
            }
        }

        return ['years' => $yearList, 'types' => self::TYPES, 'counts' => $counts, 'totals' => $totals];
    }

    /**
     * Active personnel who reach the compulsory retirement age within the next months,
     * or null when the age is not configured.
     */
    public static function upcomingRetirements(\Illuminate\Database\Eloquent\Builder $personnel): ?Collection
    {
        $age = config('pcg.retirement.compulsory_age');
        if (!$age) {
            return null;
        }
        $months = (int) config('pcg.retirement.months_ahead', 12);
        $today = Carbon::today('Asia/Manila');

        return $personnel->where('service_status', 'active')->whereNotNull('date_of_birth')
            ->where('date_of_birth', '<=', $today->copy()->addMonths($months)->subYears((int) $age)->toDateString())
            ->with(['rank', 'currentAssignment.orgUnit'])->orderBy('date_of_birth')->get()
            ->map(function ($p) use ($age, $today) {
                $p->retires_on = $p->date_of_birth->copy()->addYears((int) $age);
                $p->overdue = $p->retires_on->lt($today);
                return $p;
            });
    }
}
