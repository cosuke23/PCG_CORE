<?php

namespace App\Support;

use App\Models\Personnel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Full service history of one person (TOR V5 1.2, owner request 2026-12-07): everything the HRMIS
 * holds about their career, read from the records of origin and put in one chronological report.
 * Read-only; nothing is stored. Left out on purpose: disciplinary records (restricted), leave reasons
 * and the type of sensitive leave, contact details and the SOI's personal sections.
 */
class ServiceRecord
{
    /** @return array<string, mixed> */
    public static function for(Personnel $p): array
    {
        $p->loadMissing(['rank', 'assignments.orgUnit.parent', 'promotions.fromRank', 'promotions.toRank', 'trainings']);
        $serial = Personnel::normalizeSerial($p->serial_number);
        $bySerial = fn (string $table) => DB::table($table)->whereRaw('UPPER(TRIM(serial_number)) = ?', [$serial]);
        $has = fn (string $t) => Schema::hasTable($t);

        $assignments = $p->assignments->sortBy('start_date')->values();
        $promotions = $p->promotions->sortBy('effective_date')->values();
        $trainings = $p->trainings->sortBy('start_date')->values();

        $positions = $has('position_holders') && $has('positions')
            ? DB::table('position_holders as h')->join('positions as ps', 'ps.id', '=', 'h.position_id')
                ->leftJoin('org_units as u', 'u.id', '=', 'ps.org_unit_id')->where('h.personnel_id', $p->id)
                ->orderBy('h.start_date')->get(['ps.title', 'u.code as unit_code', 'h.start_date', 'h.end_date', 'h.order_reference', 'h.end_reason'])
            : collect();
        $deployments = $has('personnel_deployments')
            ? $bySerial('personnel_deployments')->orderBy('start_date')->get(['kind', 'assignment', 'unit_name', 'start_date', 'end_date'])
            : collect();
        $lms = $has('course_students')
            ? DB::table('course_students as s')->leftJoin('training_courses as t', 't.id', '=', 's.course_id')
                ->whereRaw('UPPER(TRIM(s.serial_number)) = ?', [$serial])->whereNotNull('s.date_ended')
                ->orderBy('s.date_ended')->get(['t.course_name', 's.date_attended', 's.date_ended'])
            : collect();
        $awards = collect();
        foreach (['reinlist_cg_awards_decorations' => 'Coast Guard', 'reinlist_awards' => 'Other', 'reinlist_civilian_awards' => 'Civilian'] as $t => $label) {
            if ($has($t) && Schema::hasColumn($t, 'serial_number')) {
                foreach ($bySerial($t)->whereNotNull('type')->where('type', '<>', '')->orderBy('id')->get(['type', 'authority']) as $a) {
                    $awards->push((object) ['group' => $label, 'type' => $a->type, 'authority' => $a->authority ?? null]);
                }
            }
        }
        $separations = $has('personnel_separations')
            ? DB::table('personnel_separations as s')->leftJoin('org_units as u', 'u.id', '=', 's.org_unit_id')->where('s.personnel_id', $p->id)
                ->orderBy('s.effective_date')->get(['s.type', 's.effective_date', 's.order_reference', 'u.code as unit_code', 's.reversed_at', 's.reverse_reason'])
            : collect();
        // leave: approved days per year only (no reasons, no types, so sensitive leave stays private)
        $leave = $has('leave_requests')
            ? $bySerial('leave_requests')->whereRaw('LOWER(status) = ?', ['approved'])->get(['start_date', 'days'])
                ->groupBy(fn ($r) => substr((string) $r->start_date, 0, 4))
                ->map(fn ($g, $y) => (object) ['year' => $y, 'requests' => $g->count(), 'days' => round((float) $g->sum('days'), 1)])
                ->sortKeys()->values()
            : collect();
        $certificates = $has('service_certificates')
            ? $bySerial('service_certificates')->where('status', 'issued')->orderBy('decided_at')->get(['kind', 'code', 'decided_at'])
            : collect();

        $sepTypes = Separations::TYPES;
        $d = fn ($v) => $v ? Carbon::parse($v)->toDateString() : null;
        $timeline = collect();
        if ($p->date_entered_service) {
            $timeline->push(['date' => $d($p->date_entered_service), 'kind' => 'Entered service', 'text' => 'Entered the service', 'ref' => null]);
        }
        foreach ($assignments as $a) {
            $timeline->push(['date' => $d($a->start_date), 'kind' => 'Assignment', 'text' => 'Assigned to ' . ($a->orgUnit->code ?? '?') . ($a->position ? ' as ' . $a->position : ''), 'ref' => $a->order_reference]);
        }
        foreach ($promotions as $pr) {
            $timeline->push(['date' => $d($pr->effective_date), 'kind' => 'Promotion', 'text' => 'Promoted ' . ($pr->fromRank?->code ? 'from ' . $pr->fromRank->code . ' ' : '') . 'to ' . ($pr->toRank?->code ?? '?'), 'ref' => $pr->order_reference]);
        }
        foreach ($positions as $h) {
            $timeline->push(['date' => $d($h->start_date), 'kind' => 'Position', 'text' => 'Holds the position ' . $h->title . ($h->unit_code ? ' (' . $h->unit_code . ')' : ''), 'ref' => $h->order_reference]);
        }
        foreach ($deployments as $dp) {
            $timeline->push(['date' => $d($dp->start_date), 'kind' => 'Deployment', 'text' => (Deployments::KINDS[$dp->kind] ?? ucfirst(str_replace('_', ' ', (string) $dp->kind))) . ': ' . $dp->assignment . ($dp->end_date ? ' until ' . $d($dp->end_date) : ' (ongoing)'), 'ref' => null]);
        }
        foreach ($trainings as $t) {
            $timeline->push(['date' => $d($t->end_date ?? $t->start_date), 'kind' => 'Training', 'text' => $t->title . ($t->provider ? ' (' . $t->provider . ')' : ''), 'ref' => $t->certificate_number]);
        }
        foreach ($lms as $c) {
            $timeline->push(['date' => $d($c->date_ended), 'kind' => 'Training', 'text' => ($c->course_name ?? 'MEPTDI course') . ' (MEPTDI)', 'ref' => null]);
        }
        foreach ($separations as $s) {
            $timeline->push(['date' => $d($s->effective_date), 'kind' => 'Separation', 'text' => ($sepTypes[$s->type] ?? ucfirst(str_replace('_', ' ', (string) $s->type))) . ($s->reversed_at ? ' (reversed: ' . $s->reverse_reason . ')' : ''), 'ref' => $s->order_reference]);
        }
        $timeline = $timeline->filter(fn ($e) => $e['date'])->sortBy([['date', 'asc'], ['kind', 'asc']])->values();

        $current = $assignments->firstWhere('end_date', null);
        $years = $p->date_entered_service ? Carbon::parse($p->date_entered_service)->diffInYears(now('Asia/Manila')) : null;

        return [
            'person' => $p,
            'current' => $current,
            'years_in_service' => $years === null ? null : (int) floor($years),
            'assignments' => $assignments,
            'promotions' => $promotions,
            'positions' => $positions,
            'deployments' => $deployments,
            'trainings' => $trainings,
            'lms' => $lms,
            'awards' => $awards,
            'separations' => $separations,
            'leave' => $leave,
            'certificates' => $certificates,
            'timeline' => $timeline,
            'generated_at' => now('Asia/Manila'),
        ];
    }

    /** Rows for the CSV export: the timeline only. */
    public static function csvRows(array $r): Collection
    {
        return $r['timeline']->map(fn ($e) => [$e['date'], $e['kind'], $e['text'], $e['ref'] ?? '']);
    }
}
