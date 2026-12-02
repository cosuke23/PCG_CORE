<?php

namespace App\Support\Units;

use App\Models\Personnel;
use App\Models\Rank;
use App\Support\AdminAudit;
use App\Support\LeaveCredits;
use App\Support\Promotions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The case engine behind every functional unit: create, edit and move a case
 * through the stages configured in config/pcg_units.php, with:
 *  - the role check and record scope of UnitAccess on every action;
 *  - separation of duties (not the preparer / submitter; not who did an earlier step);
 *  - required reason, reference, date and evidence per step;
 *  - optimistic locking (lock_version) inside a transaction, so two people
 *    acting at once cannot both move the same case;
 *  - an append-only event history, in-app notifications without sensitive
 *    details, and the admin audit log (ids and codes only).
 * Hooks do the step's real effect (link an applicant, record a promotion order,
 * post a leave correction, record a finance outcome).
 */
class UnitCases
{
    public static function type(string $type): array
    {
        $def = config("pcg_units.case_types.$type");
        abort_unless(is_array($def), 404);

        return $def;
    }

    /** Case types of a unit the admin may create or see (handler-only types for handlers). */
    public static function typesFor(string $code, ?int $adminId): array
    {
        return collect(config('pcg_units.case_types'))
            ->filter(fn ($t) => $t['unit'] === strtoupper($code))
            ->filter(fn ($t) => empty($t['handlers_only']) || UnitAccess::isHandler($adminId, $code))
            ->all();
    }

    public static function find(int $id): ?object
    {
        return DB::table('unit_cases')->where('id', $id)->first();
    }

    public static function data(object $case): array
    {
        return json_decode((string) $case->data, true) ?: [];
    }

    public static function options(string|array $source): array
    {
        if (is_array($source)) {
            return $source;
        }

        return match ($source) {
            'categories' => config('pcg_units.categories'),
            'schemes' => config('pcg_units.schemes'),
            'leave_pools' => collect(LeaveCredits::POOLS)->map(fn ($p) => $p['label'])->all(),
            default => [],
        };
    }

    // ------------------------------------------------------------------ create / edit

    /** Validation rules for a type's form fields. */
    public static function rules(array $def, bool $creating): array
    {
        $rules = [];
        foreach ($def['fields'] as $f) {
            $r = [!empty($f['required']) ? 'required' : 'nullable'];
            $r[] = match ($f['type']) {
                'date' => 'date', 'datetime' => 'date', 'number' => 'numeric',
                'textarea' => 'string', 'cycle' => 'integer', 'rank' => 'integer',
                default => 'string',
            };
            if (in_array($f['type'], ['text', 'textarea'], true)) {
                $r[] = $f['type'] === 'text' ? 'max:300' : 'max:5000';
            }
            if ($f['type'] === 'select') {
                $r[] = 'in:' . implode(',', array_keys(self::options($f['options'])));
            }
            if ($f['type'] === 'rank') {
                $r[] = 'exists:ranks,id';
            }
            $rules[$f['name']] = $r;
        }
        if ($creating && !empty($def['personnel'])) {
            $rules['serial_number'] = ['required', 'string', 'max:100'];
        }
        if ($creating && !empty($def['applicant'])) {
            $rules += [
                'last_name' => ['required', 'string', 'max:100'], 'first_name' => ['required', 'string', 'max:100'],
                'middle_name' => ['nullable', 'string', 'max:100'], 'suffix' => ['nullable', 'string', 'max:20'],
                'birth_date' => ['required', 'date', 'before:today'], 'email' => ['nullable', 'email', 'max:190'],
                'contact_number' => ['nullable', 'string', 'max:50'],
            ];
        }

        return $rules;
    }

    /** Split validated input into mapped columns and the JSON data. */
    private static function split(array $def, array $input): array
    {
        $cols = [];
        $data = [];
        foreach ($def['fields'] as $f) {
            if (!array_key_exists($f['name'], $input)) {
                continue;
            }
            if (!empty($f['column'])) {
                $cols[$f['name']] = $input[$f['name']] === '' ? null : $input[$f['name']];
            } else {
                $data[$f['name']] = $input[$f['name']];
            }
        }

        return [$cols, $data];
    }

    /**
     * Create a case. Returns the new case id.
     *
     * @throws ValidationException
     */
    public static function create(string $code, string $type, array $input, int $adminId): int
    {
        $def = self::type($type);
        abort_unless($def['unit'] === strtoupper($code), 404);
        $unit = UnitAccess::unit($code);
        abort_unless($unit && UnitAccess::has($adminId, $code, 'processor')
            && (empty($def['handlers_only']) || UnitAccess::isHandler($adminId, $code)), 403);

        [$cols, $data] = self::split($def, $input);
        $title = $def['label'];
        $personnelId = null;
        $subjectUnit = null;
        $applicantId = null;

        if (!empty($def['personnel'])) {
            $person = Personnel::query()->whereRaw('UPPER(TRIM(serial_number)) = ?', [Personnel::normalizeSerial($input['serial_number'] ?? '')])->first();
            if (!$person) {
                throw ValidationException::withMessages(['serial_number' => 'No personnel record has that serial number.']);
            }
            $subjectUnit = optional($person->currentAssignment)->org_unit_id;
            if (($ids = UnitAccess::scopeIds($adminId, $code)) !== null && !in_array((int) $subjectUnit, array_map('intval', $ids), true)) {
                throw ValidationException::withMessages(['serial_number' => 'That person is outside your authorized scope.']);
            }
            $personnelId = $person->id;
            $title .= ': ' . trim($person->full_name ?: ($person->first_name . ' ' . $person->last_name));
        }

        if ($type === 'hrpc_application') {
            if (!UnitPolicies::schemeOpen($cols['category'] ?? '', $cols['scheme'] ?? '')) {
                $rule = UnitPolicies::latest('hrpc.scheme.' . ($cols['category'] ?? '') . '.' . ($cols['scheme'] ?? ''));
                throw ValidationException::withMessages(['scheme' => 'This category and entry scheme is not open. Policy confirmation required'
                    . ($rule ? ': ' . $rule->missing : '.')]);
            }
            if (!empty($cols['cycle_id'])) {
                $cycle = DB::table('recruitment_cycles')->where('id', $cols['cycle_id'])->first();
                if (!$cycle || $cycle->category !== $cols['category'] || $cycle->scheme !== $cols['scheme']) {
                    throw ValidationException::withMessages(['cycle_id' => 'Choose a cycle of the same category and entry scheme.']);
                }
            }
            $applicantId = self::applicant($input);
            $title .= ': ' . trim($input['first_name'] . ' ' . $input['last_name']);
        }

        return DB::transaction(function () use ($unit, $def, $type, $cols, $data, $title, $personnelId, $subjectUnit, $applicantId, $adminId) {
            $first = array_key_first($def['statuses']);
            $id = DB::table('unit_cases')->insertGetId($cols + [
                'functional_unit_id' => $unit->id, 'case_type' => $type, 'reference_no' => 'TMP-' . bin2hex(random_bytes(8)),
                'title' => mb_substr($title, 0, 250), 'status' => $first, 'personnel_id' => $personnelId, 'applicant_id' => $applicantId,
                'subject_org_unit_id' => $subjectUnit, 'restricted' => !empty($def['restricted']),
                'data' => json_encode($data), 'created_by' => $adminId, 'assigned_to' => $adminId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $ref = $def['prefix'] . '-' . now('Asia/Manila')->format('Y') . '-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
            DB::table('unit_cases')->where('id', $id)->update(['reference_no' => $ref]);
            self::event($id, 'case.created', $def['label'] . ' created', null, $first, $adminId);
            AdminAudit::record('unit_case.created', 'case #' . $id, ['unit' => $unit->code, 'type' => $type]);

            return $id;
        });
    }

    /** Find or create the applicant person (no duplicates for the same name and birth date). */
    private static function applicant(array $in): int
    {
        $key = mb_strtolower(preg_replace('/[^a-z0-9]/i', '', $in['last_name'] . '|' . $in['first_name'] . '|' . ($in['middle_name'] ?? ''))) . '|' . $in['birth_date'];
        $existing = DB::table('hrpc_applicants')->where('match_key', $key)->first();
        if ($existing) {
            DB::table('hrpc_applicants')->where('id', $existing->id)->update(array_filter([
                'email' => $in['email'] ?? null, 'contact_number' => $in['contact_number'] ?? null,
            ]) + ['updated_at' => now()]);

            return $existing->id;
        }

        return DB::table('hrpc_applicants')->insertGetId([
            'last_name' => $in['last_name'], 'first_name' => $in['first_name'], 'middle_name' => $in['middle_name'] ?? null,
            'suffix' => $in['suffix'] ?? null, 'birth_date' => $in['birth_date'], 'email' => $in['email'] ?? null,
            'contact_number' => $in['contact_number'] ?? null, 'match_key' => $key, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Statuses in which the form may still change. */
    /** "New promotion dossier", "New GAD plan and budget": lower case, but a leading acronym stays as written. */
    public static function newLabel(string $label): string
    {
        $words = explode(' ', $label);
        $first = array_shift($words);
        $first = preg_match('/^[A-Z]{2,}$/', $first) ? $first : mb_strtolower($first);

        return trim('New ' . $first . ' ' . mb_strtolower(implode(' ', $words)));
    }

    public static function editable(array $def, object $case): bool
    {
        $first = array_key_first($def['statuses']);

        return in_array($case->status, [$first, 'returned', 'completeness_review', 'screening', 'documents_review', 'clearance',
            'pending_verification', 'under_review', 'open', 'received', 'in_progress'], true);
    }

    public static function update(object $case, array $input, int $adminId, int $lockVersion): void
    {
        $def = self::type($case->case_type);
        $code = self::unitCode($case);
        abort_unless(UnitAccess::canAct($adminId, $case, 'processor') || UnitAccess::canAct($adminId, $case, 'reviewer'), 403);
        if (!self::editable($def, $case)) {
            throw ValidationException::withMessages(['case' => 'This case can no longer be edited in its current stage.']);
        }
        [$cols, $data] = self::split($def, $input);
        unset($cols['category'], $cols['scheme'], $cols['cycle_id']);   // fixed once created (they decide the policy check)
        $merged = array_merge(self::data($case), $data);
        $done = DB::table('unit_cases')->where('id', $case->id)->where('lock_version', $lockVersion)
            ->update($cols + ['data' => json_encode($merged), 'lock_version' => $lockVersion + 1, 'updated_at' => now()]);
        if (!$done) {
            throw ValidationException::withMessages(['case' => 'Someone else changed this case a moment ago. Reload it and try again.']);
        }
        self::event($case->id, 'case.edited', 'Details updated', null, null, $adminId);
        AdminAudit::record('unit_case.edited', 'case #' . $case->id, ['unit' => $code, 'fields' => array_keys($data + $cols)]);
    }

    // ------------------------------------------------------------------ transitions

    /**
     * Actions shown on a case: what this admin can do now, and steps that are
     * blocked because nobody holds the needed role (no invented approver).
     *
     * @return array<string, array{def: array, allowed: bool, blocked: ?string}>
     */
    public static function actions(object $case, ?int $adminId): array
    {
        $def = self::type($case->case_type);
        $code = self::unitCode($case);
        $out = [];
        foreach ($def['transitions'] as $key => $t) {
            if (!in_array($case->status, $t['from'], true)) {
                continue;
            }
            $problem = self::problem($case, $key, $t, $adminId, $code);
            $blocked = null;
            $exclude = !empty($t['not_preparer']) ? [$case->created_by, $case->submitted_by] : [];
            if (UnitAccess::unfilledRole($code, $t['role'], $exclude)) {
                $blocked = 'Blocked: no unit member holds the "' . $t['role'] . '" role'
                    . ($exclude ? ' apart from the person who prepared or submitted this case' : '') . '. An administrator must assign one.';
            }
            $out[$key] = ['def' => $t, 'allowed' => $problem === null, 'problem' => $problem, 'blocked' => $blocked];
        }

        return $out;
    }

    /** Why $adminId cannot do $action now (null = allowed). */
    private static function problem(object $case, string $action, array $t, ?int $adminId, string $code): ?string
    {
        if (!UnitAccess::canAct($adminId, $case, $t['role'])) {
            return 'Needs the "' . $t['role'] . '" role in ' . $code . '.';
        }
        if (!empty($t['not_preparer']) && in_array((int) $adminId, array_map('intval', array_filter([$case->created_by, $case->submitted_by])), true)) {
            return 'Separation of duties: you prepared or submitted this case.';
        }
        foreach ($t['not_actor_of'] ?? [] as $earlier) {
            if (DB::table('unit_case_events')->where('case_id', $case->id)->where('code', 'action.' . $earlier)->where('actor_id', $adminId)->exists()) {
                return 'Separation of duties: you recorded an earlier step of this decision.';
            }
        }
        if (!empty($t['evidence']) && !DB::table('unit_case_attachments')->where('case_id', $case->id)->exists()) {
            return 'Attach the supporting evidence (order or document) first.';
        }

        return null;
    }

    /**
     * Move a case. $input: reason, reference, date, lock_version, plus hook fields.
     *
     * @throws ValidationException
     */
    public static function act(object $case, string $action, array $input, int $adminId): string
    {
        $def = self::type($case->case_type);
        $code = self::unitCode($case);
        $t = $def['transitions'][$action] ?? null;
        abort_unless($t !== null, 404);
        if (!in_array($case->status, $t['from'], true)) {
            throw ValidationException::withMessages(['action' => 'This step is not possible in the current stage.']);
        }
        if ($p = self::problem($case, $action, $t, $adminId, $code)) {
            abort_if(str_starts_with($p, 'Needs the'), 403, $p);
            throw ValidationException::withMessages(['action' => $p]);
        }
        $errors = [];
        if (!empty($t['reason']) && trim((string) ($input['reason'] ?? '')) === '') {
            $errors['reason'] = 'Give the reason.';
        }
        if (!empty($t['reference']) && trim((string) ($input['reference'] ?? '')) === '') {
            $errors['reference'] = 'Give the order, decision or document reference.';
        }
        if (!empty($t['date']) && !strtotime((string) ($input['date'] ?? ''))) {
            $errors['date'] = 'Give the effective or decision date.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $to = $t['to'] === '@previous' ? ($case->previous_status ?: array_key_first($def['statuses'])) : $t['to'];
        $lock = (int) ($input['lock_version'] ?? $case->lock_version);

        DB::transaction(function () use ($case, $action, $t, $input, $adminId, $to, $lock, $code) {
            $fresh = DB::table('unit_cases')->where('id', $case->id)->lockForUpdate()->first();
            if ((int) $fresh->lock_version !== $lock || $fresh->status !== $case->status) {
                throw ValidationException::withMessages(['action' => 'Someone else changed this case a moment ago. Reload it and try again.']);
            }
            $extra = [];
            if (!empty($t['hook'])) {
                $extra = self::{'hook_' . $t['hook']}($fresh, $input, $adminId) ?? [];
            }
            $update = $extra + [
                'status' => $to,
                'previous_status' => $to === 'on_hold' ? $fresh->status : $fresh->previous_status,
                'lock_version' => $lock + 1, 'updated_at' => now(),
            ];
            if ($action === 'submit') {
                $update['submitted_by'] = $adminId;
            }
            if (!empty($t['reference'])) {
                $update['decision_reference'] = mb_substr(trim((string) $input['reference']), 0, 200);
            }
            if (!empty($t['date'])) {
                // orders that change a person's record take effect on their date; other dates are decision dates
                $dateColumn = in_array($t['hook'] ?? null, ['hrpc_appoint', 'cmc_order'], true) || $action === 'return_to_duty' ? 'effective_date' : 'decision_date';
                $update[$dateColumn] = date('Y-m-d', strtotime((string) $input['date']));
            }
            DB::table('unit_cases')->where('id', $case->id)->update($update);
            self::event($case->id, 'action.' . $action, $t['label'], $fresh->status, $to, $adminId,
                $input['reason'] ?? null, $input['reference'] ?? null, !empty($t['date']) ? date('Y-m-d', strtotime((string) $input['date'])) : null);
            self::notifyNext($case, $to, $code);
            AdminAudit::record('unit_case.' . $action, 'case #' . $case->id, ['unit' => $code, 'type' => $case->case_type, 'from' => $fresh->status, 'to' => $to]);
        });

        return $t['label'] . ': done. The case is now "' . ($def['statuses'][$to] ?? $to) . '".';
    }

    // ------------------------------------------------------------------ hooks

    /** HRPC: link the applicant to a personnel record (existing or new) only with the recorded appointment, then hand over to PMC and CMC. */
    private static function hook_hrpc_appoint(object $case, array $in, int $adminId): array
    {
        $serial = Personnel::normalizeSerial($in['serial_number'] ?? '');
        if ($serial === '') {
            throw ValidationException::withMessages(['serial_number' => 'Give the serial number assigned in the appointment / enlistment order.']);
        }
        $rankId = !empty($in['rank_id']) ? (int) $in['rank_id'] : null;
        if ($rankId && !Rank::whereKey($rankId)->exists()) {
            throw ValidationException::withMessages(['rank_id' => 'Choose a valid rank.']);
        }
        $applicant = DB::table('hrpc_applicants')->where('id', $case->applicant_id)->lockForUpdate()->first();
        if (!$applicant) {
            throw ValidationException::withMessages(['action' => 'The applicant record is missing.']);
        }
        if ($applicant->personnel_id) {
            throw ValidationException::withMessages(['action' => 'This applicant is already linked to a personnel record (case ' . $applicant->linked_case_id . ').']);
        }
        $effective = date('Y-m-d', strtotime((string) $in['date']));
        $person = Personnel::query()->whereRaw('UPPER(TRIM(serial_number)) = ?', [$serial])->lockForUpdate()->first();
        if ($person) {
            // an existing person: link only, never overwrite their record
            if (strcasecmp(trim($person->last_name ?? ''), trim($applicant->last_name)) !== 0 && $person->last_name) {
                throw ValidationException::withMessages(['serial_number' => 'That serial number belongs to a different person. Check the order.']);
            }
        } else {
            $person = Personnel::create([
                'serial_number' => $serial, 'last_name' => $applicant->last_name, 'first_name' => $applicant->first_name,
                'middle_name' => $applicant->middle_name, 'suffix' => $applicant->suffix,
                'full_name' => trim(preg_replace('/\s+/', ' ', implode(' ', [$applicant->first_name, $applicant->middle_name, $applicant->last_name, $applicant->suffix]))),
                'date_of_birth' => $applicant->birth_date, 'email' => $applicant->email, 'contact_number' => $applicant->contact_number,
                'classification' => in_array($case->category, ['officer', 'non_officer'], true) ? $case->category : null,
                'rank_id' => $rankId, 'rank_date' => $rankId ? $effective : null, 'date_entered_service' => $effective,
                'service_status' => 'active', 'source' => 'hrpc', 'created_by' => $adminId,
            ]);
        }
        DB::table('hrpc_applicants')->where('id', $applicant->id)->update(['personnel_id' => $person->id, 'linked_at' => now(), 'linked_case_id' => $case->id, 'updated_at' => now()]);
        $payload = ['personnel_id' => $person->id, 'name' => $person->full_name, 'serial_number' => $person->serial_number,
            'category' => $case->category, 'effective_date' => $effective, 'order_reference' => trim((string) $in['reference'])];
        UnitHandoffs::send($case, 'PMC', 'hrpc_appointment', $payload, $adminId);
        UnitHandoffs::send($case, 'CMC', 'hrpc_appointment', $payload, $adminId);

        return ['personnel_id' => $person->id, 'policy_refs' => json_encode(self::policyRefs($case))];
    }

    /** CMC: the authorized promotion order changes the rank of record (with history) on its effective date. */
    private static function hook_cmc_order(object $case, array $in, int $adminId): array
    {
        $rankId = (int) (self::data($case)['target_rank_id'] ?? 0);
        if (!$case->personnel_id || !$rankId) {
            throw ValidationException::withMessages(['action' => 'The dossier needs the person and the rank considered for.']);
        }
        Promotions::record((int) $case->personnel_id, $rankId, date('Y-m-d', strtotime((string) $in['date'])),
            trim((string) $in['reference']), 'Recorded by CMC, dossier ' . $case->reference_no, $adminId);

        return ['policy_refs' => json_encode(self::policyRefs($case))];
    }

    /** PMC: an authorized correction to the leave ledger, as its own entry with the reason and reference. */
    private static function hook_pmc_correct(object $case, array $in, int $adminId): array
    {
        $data = self::data($case);
        $days = round((float) ($data['correction_days'] ?? 0), 2);
        if (abs($days) < 0.01) {
            throw ValidationException::withMessages(['action' => 'Enter the correction in days (+ or −) in the case details first.']);
        }
        $person = Personnel::find($case->personnel_id);
        $member = $person ? DB::table('users')->whereRaw('UPPER(TRIM(serial_number)) = ?', [Personnel::normalizeSerial($person->serial_number)])
            ->whereRaw('LOWER(TRIM(status)) = ?', ['approved'])->first(['id', 'serial_number']) : null;
        if (!$member) {
            throw ValidationException::withMessages(['action' => 'This person has no approved member account, so there is no leave ledger to correct.']);
        }
        $name = (string) DB::table('admin_users')->where('id', $adminId)->value('name');
        LeaveCredits::post((int) $member->id, (string) $member->serial_number, (string) ($data['pool'] ?? 'annual'), 'adjustment', $days,
            now('Asia/Manila')->toDateString(), 'PMC correction ' . trim((string) $in['reference']) . ': ' . trim((string) $in['reason']), null,
            ['type' => 'admin', 'id' => $adminId, 'name' => $name . ' (PMC)']);

        return ['policy_refs' => json_encode(self::policyRefs($case))];
    }

    /** RBAS: the responsible office's outcome. "Paid" only from this evidenced outcome, never from approval. */
    private static function hook_rbas_outcome(object $case, array $in, int $adminId): array
    {
        $result = (string) ($in['outcome'] ?? '');
        if (!in_array($result, ['paid', 'not_paid', 'released', 'other'], true)) {
            throw ValidationException::withMessages(['outcome' => 'Choose the outcome reported by the responsible office.']);
        }
        $data = self::data($case);
        $data['finance_outcome'] = ['result' => $result, 'reference' => trim((string) $in['reference']), 'date' => date('Y-m-d', strtotime((string) $in['date'])),
            'recorded_by' => $adminId, 'recorded_at' => now()->toIso8601String()];

        return ['data' => json_encode($data), 'policy_refs' => json_encode(self::policyRefs($case))];
    }

    /** Rule versions in force for this case's unit at the time of the decision (stored with the decision). */
    private static function policyRefs(object $case): array
    {
        $code = self::unitCode($case);

        return DB::table('policy_rules')->where('unit_code', $code)->where('status', 'active')->pluck('version', 'rule_key')->all();
    }

    // ------------------------------------------------------------------ history and notifications

    public static function event(int $caseId, string $code, string $description, ?string $from, ?string $to, ?int $adminId,
                                 ?string $reason = null, ?string $reference = null, ?string $date = null): void
    {
        DB::table('unit_case_events')->insert([
            'case_id' => $caseId, 'code' => $code, 'description' => mb_substr($description, 0, 300), 'from_status' => $from, 'to_status' => $to,
            'reason' => $reason !== null ? mb_substr($reason, 0, 2000) : null, 'reference' => $reference !== null ? mb_substr($reference, 0, 200) : null,
            'event_date' => $date, 'actor_id' => $adminId,
            'actor_name' => $adminId ? DB::table('admin_users')->where('id', $adminId)->value('name') : 'system',
            'created_at' => now(),
        ]);
    }

    /** Tell the role who acts next that a case waits, without any personal or sensitive detail. */
    private static function notifyNext(object $case, string $status, string $code): void
    {
        $def = self::type($case->case_type);
        foreach ($def['transitions'] as $t) {
            if (in_array($status, $t['from'], true)) {
                DB::table('unit_notifications')->insert([
                    'functional_unit_id' => $case->functional_unit_id, 'role' => $t['role'], 'case_id' => $case->id,
                    'message' => $case->reference_no . ' is waiting: ' . $t['label'] . '.', 'created_at' => now(),
                ]);

                return;
            }
        }
    }

    public static function unitCode(object $case): string
    {
        return (string) DB::table('functional_units')->where('id', $case->functional_unit_id)->value('code');
    }
}
