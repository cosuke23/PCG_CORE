<?php

namespace App\Support\Units;

use App\Models\Personnel;
use App\Support\AdminAudit;
use Illuminate\Support\Facades\DB;

/**
 * Documented handoffs between units: only the minimum data in `payload` goes to
 * the receiving unit, never the originating case file. The recipient
 * acknowledges, then completes with a response; every step is in the case
 * history and the audit log.
 *
 *   hrpc_appointment  HRPC -> PMC and CMC after a recorded appointment / enlistment
 *   service_history   RBAS -> PMC or CMC asks for service-history verification; the reply carries it
 *   gad_submission    any unit -> GAD: aggregate figures for approved GAD reporting
 */
class UnitHandoffs
{
    public const PURPOSES = [
        'hrpc_appointment' => 'New personnel after appointment / enlistment',
        'service_history' => 'Service-history verification',
        'gad_submission' => 'Submission for GAD reporting',
    ];

    public static function send(object $case, string $toUnit, string $purpose, array $payload, int $adminId): int
    {
        $from = UnitCases::unitCode($case);
        $id = DB::table('unit_handoffs')->insertGetId([
            'case_id' => $case->id, 'from_unit' => $from, 'to_unit' => strtoupper($toUnit), 'purpose' => $purpose,
            'payload' => json_encode($payload), 'status' => 'sent', 'sent_by' => $adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        UnitCases::event($case->id, 'handoff.sent', 'Handed over to ' . strtoupper($toUnit) . ': ' . (self::PURPOSES[$purpose] ?? $purpose), null, null, $adminId);
        $unitId = DB::table('functional_units')->where('code', strtoupper($toUnit))->value('id');
        if ($unitId) {
            DB::table('unit_notifications')->insert(['functional_unit_id' => $unitId, 'role' => null, 'case_id' => null,
                'message' => 'New handoff from ' . $from . ': ' . (self::PURPOSES[$purpose] ?? $purpose) . '.', 'created_at' => now()]);
        }
        AdminAudit::record('unit_handoff.sent', 'handoff #' . $id, ['from' => $from, 'to' => strtoupper($toUnit), 'purpose' => $purpose, 'case_id' => $case->id]);

        return $id;
    }

    /** Handoffs addressed to $code (what the receiving unit sees: payload only). */
    /**
     * Handoffs received by a unit. A member limited to part of the organization sees only
     * handoffs whose originating case is about someone in that part (or about no one).
     */
    public static function incoming(string $code, ?array $scopeIds = null)
    {
        $q = DB::table('unit_handoffs as h')->where('h.to_unit', strtoupper($code))->orderByDesc('h.id')->select('h.*');
        if ($scopeIds !== null) {
            $q->join('unit_cases as sc', 'sc.id', '=', 'h.case_id')
                ->where(fn ($w) => $w->whereNull('sc.subject_org_unit_id')->orWhereIn('sc.subject_org_unit_id', $scopeIds ?: [0]));
        }

        return $q;
    }

    /** Service history as minimum data: rank history and assignments with dates, no other personal details. */
    public static function serviceHistory(int $personnelId): array
    {
        $person = Personnel::with(['rank', 'promotions.toRank', 'assignments.orgUnit'])->find($personnelId);
        if (!$person) {
            return [];
        }

        return [
            'serial_number' => $person->serial_number,
            'date_entered_service' => optional($person->date_entered_service)->format('Y-m-d') ?? (string) $person->date_entered_service,
            'current_rank' => optional($person->rank)->code,
            'rank_history' => $person->promotions->sortBy('effective_date')->map(fn ($p) => [
                'rank' => optional($p->toRank)->code, 'effective_date' => optional($p->effective_date)->format('Y-m-d'), 'order_reference' => $p->order_reference,
            ])->values()->all(),
            'assignments' => $person->assignments->sortBy('start_date')->map(fn ($a) => [
                'unit' => optional($a->orgUnit)->name, 'from' => (string) $a->start_date, 'to' => $a->end_date ? (string) $a->end_date : null,
            ])->values()->all(),
        ];
    }

    /** False when it was already acknowledged or completed (nothing is written twice). */
    public static function acknowledge(object $handoff, int $adminId): bool
    {
        $done = DB::table('unit_handoffs')->where('id', $handoff->id)->where('status', 'sent')
            ->update(['status' => 'acknowledged', 'acknowledged_by' => $adminId, 'acknowledged_at' => now(), 'updated_at' => now()]);
        if (!$done) {
            return false;
        }
        UnitCases::event($handoff->case_id, 'handoff.acknowledged', $handoff->to_unit . ' acknowledged the handoff', null, null, $adminId);
        AdminAudit::record('unit_handoff.acknowledged', 'handoff #' . $handoff->id, ['to' => $handoff->to_unit]);

        return true;
    }

    /** False when it was already completed. */
    public static function complete(object $handoff, string $response, int $adminId): bool
    {
        $done = DB::table('unit_handoffs')->where('id', $handoff->id)->whereIn('status', ['sent', 'acknowledged'])
            ->update(['status' => 'completed', 'response' => $response, 'completed_by' => $adminId, 'completed_at' => now(),
                'acknowledged_by' => $handoff->acknowledged_by ?? $adminId, 'acknowledged_at' => $handoff->acknowledged_at ?? now(), 'updated_at' => now()]);
        if (!$done) {
            return false;
        }
        UnitCases::event($handoff->case_id, 'handoff.completed', $handoff->to_unit . ' completed the handoff', null, null, $adminId);
        AdminAudit::record('unit_handoff.completed', 'handoff #' . $handoff->id, ['to' => $handoff->to_unit]);

        return true;
    }
}
