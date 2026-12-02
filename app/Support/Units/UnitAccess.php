<?php

namespace App\Support\Units;

use App\Models\OrgUnit;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who may do what in the functional service units (HRPC, CMC, PMC, GAD, RBAS).
 *
 * Three separate things, never merged:
 *  - functional permission: the person's unit roles (functional_unit_members.roles);
 *  - record scope: the unit's own cases, optionally limited to personnel of one
 *    org subtree (scope_org_unit_id), plus handoffs addressed to the unit;
 *  - sensitive access: restricted cases and sensitive attachments only for
 *    designated sensitive handlers (assigned by a super admin).
 * A system role is never legal authority: "approver" and "recorder" only allow
 * recording a decision of the competent authority, with its reference.
 *
 * Super admins administer units, staff and policies and may read non-restricted
 * cases for oversight; they act on cases only if they are also unit members.
 */
class UnitAccess
{
    /** head covers processing and review; everyone with a role can read. Approver, recorder and sensitive handler are never implied. */
    private const IMPLIED = [
        'head' => ['processor', 'reviewer', 'viewer'],
        'processor' => ['viewer'],
        'reviewer' => ['viewer'],
        'approver' => ['viewer'],
        'recorder' => ['viewer'],
        'sensitive_handler' => ['viewer'],
    ];

    public static function ready(): bool
    {
        return Schema::hasTable('functional_units') && Schema::hasTable('functional_unit_members');
    }

    public static function unit(string $code): ?object
    {
        return self::ready() ? DB::table('functional_units')->where('code', strtoupper($code))->first() : null;
    }

    public static function isSuper(): bool
    {
        return session('admin_role') === 'super_admin';
    }

    /** @return Collection<string, object> unit code => membership row (roles as array) for active memberships */
    public static function memberships(?int $adminId): Collection
    {
        if (!$adminId || !self::ready()) {
            return collect();
        }

        return DB::table('functional_unit_members as m')->join('functional_units as u', 'u.id', '=', 'm.functional_unit_id')
            ->where('m.admin_user_id', $adminId)->where('m.is_active', true)->where('u.is_active', true)
            ->get(['m.*', 'u.code'])
            ->mapWithKeys(fn ($m) => [$m->code => (object) ((array) $m + ['role_list' => self::expand(explode(',', (string) $m->roles))])]);
    }

    private static function expand(array $roles): array
    {
        $roles = array_values(array_filter(array_map('trim', $roles)));
        foreach ($roles as $r) {
            $roles = array_merge($roles, self::IMPLIED[$r] ?? []);
        }

        return array_values(array_unique($roles));
    }

    public static function roles(?int $adminId, string $code): array
    {
        return self::memberships($adminId)->get(strtoupper($code))?->role_list ?? [];
    }

    public static function has(?int $adminId, string $code, string $role): bool
    {
        return in_array($role, self::roles($adminId, $code), true);
    }

    public static function isMember(?int $adminId, string $code): bool
    {
        return self::memberships($adminId)->has(strtoupper($code));
    }

    /** May open the unit's pages at all (members, and super admins for oversight). */
    public static function canOpenUnit(?int $adminId, string $code): bool
    {
        return self::isMember($adminId, $code) || (self::isSuper() && self::unit($code));
    }

    /** Org subtree a member is limited to (null = the unit's whole case load). */
    public static function scopeIds(?int $adminId, string $code): ?array
    {
        $m = self::memberships($adminId)->get(strtoupper($code));
        if (!$m || !$m->scope_org_unit_id) {
            return null;
        }
        $unit = OrgUnit::find($m->scope_org_unit_id);

        return $unit ? $unit->subtreeIds() : [0];
    }

    public static function isHandler(?int $adminId, string $code): bool
    {
        return self::has($adminId, $code, 'sensitive_handler');
    }

    /**
     * Cases of $code this admin may see, as a query on unit_cases (alias c).
     * Every list, count, search, report and export starts from this.
     */
    public static function caseQuery(?int $adminId, string $code): Builder
    {
        $unit = self::unit($code);
        $q = DB::table('unit_cases as c')->where('c.functional_unit_id', $unit?->id ?? 0);
        $member = self::isMember($adminId, $code);
        if (!$member && !self::isSuper()) {
            return $q->whereRaw('1 = 0');
        }
        $handler = $member && self::isHandler($adminId, $code);
        $handlersOnly = collect(config('pcg_units.case_types'))->filter(fn ($t) => !empty($t['handlers_only']))->keys()->all();

        if (!$handler) {
            // restricted cases: only designated handlers, or the person the case is assigned to
            $q->where(function ($w) use ($adminId, $member) {
                $w->where('c.restricted', false);
                if ($member && $adminId) {
                    $w->orWhere('c.assigned_to', $adminId);
                }
            });
            if ($handlersOnly) {
                $q->whereNotIn('c.case_type', $handlersOnly);
            }
        }
        if ($member && ($ids = self::scopeIds($adminId, $code)) !== null) {
            $q->where(fn ($w) => $w->whereNull('c.subject_org_unit_id')->orWhereIn('c.subject_org_unit_id', $ids));
        }

        return $q;
    }

    public static function canSeeCase(?int $adminId, object $case): bool
    {
        $code = DB::table('functional_units')->where('id', $case->functional_unit_id)->value('code');

        return $code && self::caseQuery($adminId, $code)->where('c.id', $case->id)->exists();
    }

    /** May act with $role on $case: a member with that role who can see the case. Super admin alone is not enough. */
    public static function canAct(?int $adminId, object $case, string $role): bool
    {
        $code = DB::table('functional_units')->where('id', $case->functional_unit_id)->value('code');

        return $code && self::has($adminId, $code, $role) && self::canSeeCase($adminId, $case);
    }

    /**
     * Roles that have nobody to fill them in a unit, other than $exceptAdmin
     * (used to show a blocked step instead of inventing an approver).
     */
    public static function unfilledRole(string $code, string $role, array $excludeAdminIds = []): bool
    {
        $unit = self::unit($code);
        if (!$unit) {
            return true;
        }
        $members = DB::table('functional_unit_members')->where('functional_unit_id', $unit->id)->where('is_active', true)
            ->whereNotIn('admin_user_id', array_filter($excludeAdminIds))->get(['roles']);
        foreach ($members as $m) {
            if (in_array($role, self::expand(explode(',', (string) $m->roles)), true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Staffing readiness of a unit, from the workflows in config('pcg_units.case_types'):
     * steps nobody can take (no active member holds the role; restricted case types need
     * sensitive handlers), and steps only the same person could take, which separation of
     * duties refuses (not the preparer, not whoever recorded the earlier step). With $viewer,
     * only the case types that account may see (as on its unit pages). Nothing is
     * filled in automatically; this only says what a super admin still has to assign.
     *
     * @return array{staff: int, handlers: int, needs_handlers: bool, missing: list<string>, same_person: list<string>, ready: bool}
     */
    public static function readiness(string $code, ?int $viewer = null): array
    {
        $unit = self::unit($code);
        $holders = [];
        $staff = [];
        if ($unit) {
            foreach (DB::table('functional_unit_members')->where('functional_unit_id', $unit->id)->where('is_active', true)->get(['admin_user_id', 'roles']) as $m) {
                $staff[(int) $m->admin_user_id] = true;
                foreach (self::expand(explode(',', (string) $m->roles)) as $r) {
                    $holders[$r][] = (int) $m->admin_user_id;
                }
            }
        }
        $handlers = array_values(array_unique($holders['sensitive_handler'] ?? []));
        $missing = [];
        $samePerson = [];
        $needsHandlers = false;
        // a viewer (unit page) hears only about the case types they may see; handlers-only types stay hidden
        $types = $viewer !== null ? UnitCases::typesFor($code, $viewer) : config('pcg_units.case_types');
        foreach ($types as $t) {
            if ($t['unit'] !== strtoupper($code)) {
                continue;
            }
            $restricted = !empty($t['restricted']) || !empty($t['handlers_only']);
            $needsHandlers = $needsHandlers || $restricted;
            $who = fn (string $role) => array_values(array_unique($restricted ? array_intersect($holders[$role] ?? [], $handlers) : ($holders[$role] ?? [])));
            $suffix = $restricted ? ' (who is also a sensitive handler)' : '';
            if (!$who('processor')) {
                $missing[] = $t['label'] . ': filing a case needs a processor' . $suffix;
            }
            foreach ($t['transitions'] as $tr) {
                $by = $who($tr['role']);
                if (!$by) {
                    $missing[] = $t['label'] . ': "' . $tr['label'] . '" needs a ' . str_replace('_', ' ', $tr['role']) . $suffix;
                    continue;
                }
                $others = [];
                if (!empty($tr['not_preparer'])) {
                    $others[] = $who('processor');
                }
                foreach ($tr['not_actor_of'] ?? [] as $k) {
                    $others[] = $who($t['transitions'][$k]['role'] ?? '-');
                }
                foreach ($others as $o) {
                    // someone in $by must differ from someone in $o; one shared person cannot do both
                    if ($o && count(array_unique(array_merge($by, $o))) === 1) {
                        $samePerson[] = $t['label'] . ': "' . $tr['label'] . '" needs a second person';
                        break;
                    }
                }
            }
        }

        return ['staff' => count($staff), 'handlers' => count($handlers), 'needs_handlers' => $needsHandlers,
            'missing' => array_values(array_unique($missing)), 'same_person' => array_values(array_unique($samePerson)),
            'ready' => !$missing && !$samePerson];
    }
}
