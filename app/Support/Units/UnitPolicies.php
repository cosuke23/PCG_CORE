<?php

namespace App\Support\Units;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Versioned policy rules (policy_rules) and the source register (policy_sources).
 *
 * Every rule starts INACTIVE with the reason it is not yet usable. Activating a
 * version needs: a source in the register marked "verified", an effective date,
 * an authorized owner, a super admin, and someone other than the person who
 * drafted that version. Activating retires the version that was active. Each
 * decision stores the rule versions it used (unit_cases.policy_refs).
 */
class UnitPolicies
{
    public static function ready(): bool
    {
        return Schema::hasTable('policy_rules');
    }

    /** The active version of a rule key on $date (Asia/Manila today by default), or null. */
    public static function active(string $key, ?string $date = null): ?object
    {
        if (!self::ready()) {
            return null;
        }
        $date ??= now('Asia/Manila')->toDateString();

        return DB::table('policy_rules')->where('rule_key', $key)->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', $date))
            ->orderByDesc('version')->first();
    }

    /** Latest version of a rule key (any status), for showing why it is inactive. */
    public static function latest(string $key): ?object
    {
        return self::ready() ? DB::table('policy_rules')->where('rule_key', $key)->orderByDesc('version')->first() : null;
    }

    /** Category x scheme combinations open for HRPC applications. */
    public static function schemeOpen(string $category, string $scheme): bool
    {
        return self::active("hrpc.scheme.{$category}.{$scheme}") !== null;
    }

    /**
     * Why $ruleId cannot be activated by $adminEmail, or null if it can.
     */
    public static function activationProblem(object $rule, ?string $adminEmail): ?string
    {
        if (session('admin_role') !== 'super_admin') {
            return 'Only a super admin can activate a policy rule.';
        }
        if ($rule->status === 'active') {
            return 'This version is already active.';
        }
        if (!$rule->source_id) {
            return 'Add the source (from the source register) first.';
        }
        $source = DB::table('policy_sources')->where('id', $rule->source_id)->first();
        if (!$source || $source->verification !== 'verified') {
            return 'Policy confirmation required: the source ' . ($source->code ?? '') . ' is not marked verified in the source register.';
        }
        if (!$rule->effective_from) {
            return 'Set the effective date first.';
        }
        if (trim((string) $rule->owner) === '') {
            return 'Name the authorized owner of the rule first.';
        }
        if ($adminEmail && strcasecmp((string) $rule->drafted_by, $adminEmail) === 0) {
            return 'Someone other than the person who drafted this version must activate it.';
        }

        return null;
    }

    public static function activate(object $rule, string $adminEmail): void
    {
        DB::transaction(function () use ($rule, $adminEmail) {
            DB::table('policy_rules')->where('rule_key', $rule->rule_key)->where('status', 'active')
                ->update(['status' => 'retired', 'updated_at' => now()]);
            DB::table('policy_rules')->where('id', $rule->id)
                ->update(['status' => 'active', 'activated_by' => $adminEmail, 'activated_at' => now(), 'updated_at' => now()]);
        });
    }
}
