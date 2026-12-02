<?php

namespace App\Console\Commands;

use App\Models\AdminUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Functional units HRPC, CMC, PMC, GAD and RBAS (owner request 2026-12-01):
 * creates the units, the source register and the inactive policy rules, and,
 * with --accounts, one unit account per unit. Dry run by default.
 *
 * Idempotent: running it again creates nothing twice, never resets a password,
 * never changes another role, and never takes over an existing account. An
 * email already used by an account that is not this unit's staff is reported
 * as a conflict and left alone.
 *
 * The initial password comes only from the environment variable
 * PCG_UNIT_INITIAL_PASSWORD (never a file in git); it is hashed, never logged,
 * and the account must choose its own password at first sign-in (after the
 * normal second step).
 *
 *   PCG_UNIT_INITIAL_PASSWORD='…' php artisan pcg:units-provision --accounts
 *   PCG_UNIT_INITIAL_PASSWORD='…' php artisan pcg:units-provision --accounts --apply
 */
class UnitsProvision extends Command
{
    protected $signature = 'pcg:units-provision
        {--accounts : Also create the five unit accounts (password from PCG_UNIT_INITIAL_PASSWORD)}
        {--apply : Make the changes (without it nothing is changed)}';

    protected $description = 'Create the HRPC, CMC, PMC, GAD and RBAS units, source register, inactive policy rules and (with --accounts) their accounts (dry run by default)';

    /** The requested unit accounts (owner request 2026-12-01). */
    public const ACCOUNTS = [
        'HRPC' => 'colminasjulius+hrpc@gmail.com',
        'CMC' => 'colminasjulius+cmc@gmail.com',
        'PMC' => 'colminasjulius+pmc@gmail.com',
        'GAD' => 'colminasjulius+gad@gmail.com',
        'RBAS' => 'colminasjulius+rbas@gmail.com',
    ];

    /** Unit-scoped administrator: runs the unit's cases; approving or recording still never on their own preparation. */
    public const HEAD_ROLES = 'head,processor,reviewer,approver,recorder';

    public function handle(): int
    {
        foreach (['functional_units', 'functional_unit_members', 'policy_rules', 'policy_sources', 'admin_users'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->error("Table $t is missing: run php artisan migrate first (after a backup).");
                return self::FAILURE;
            }
        }
        $apply = (bool) $this->option('apply');
        $plan = [];

        // units
        foreach (config('pcg_units.units') as $code => $u) {
            $exists = DB::table('functional_units')->where('code', $code)->exists();
            $plan[] = ['Unit', $code, $exists ? 'exists, unchanged' : 'create'];
            if (!$exists && $apply) {
                DB::table('functional_units')->insert(['code' => $code, 'name' => $u['name'], 'official_name' => $u['official_name'],
                    'responsibility' => $u['responsibility'], 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        // source register
        foreach (config('pcg_units.source_seeds') as $s) {
            $exists = DB::table('policy_sources')->where('code', $s['code'])->exists();
            $plan[] = ['Source', $s['code'], $exists ? 'exists, unchanged' : 'create (not retrieved)'];
            if (!$exists && $apply) {
                DB::table('policy_sources')->insert($s + ['verification' => 'not_retrieved',
                    'notes' => 'Not retrieved: on 2026-12-01 the site refused automated access from the build environment. Retrieve the full document and verify before relying on it.',
                    'created_at' => now(), 'updated_at' => now()]);
            }
        }

        // inactive policy rules (version 1)
        foreach (config('pcg_units.policy_seeds') as $r) {
            $exists = DB::table('policy_rules')->where('rule_key', $r['key'])->exists();
            $plan[] = ['Policy rule', $r['key'], $exists ? 'exists, unchanged' : 'create (inactive)'];
            if (!$exists && $apply) {
                DB::table('policy_rules')->insert([
                    'rule_key' => $r['key'], 'version' => 1, 'unit_code' => $r['unit'], 'category' => $r['category'], 'title' => $r['title'],
                    'status' => 'inactive', 'source_id' => $r['source'] ? DB::table('policy_sources')->where('code', $r['source'])->value('id') : null,
                    'missing' => $r['missing'], 'drafted_by' => 'system (pcg:units-provision)', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        // accounts
        $conflicts = 0;
        if ($this->option('accounts')) {
            $password = (string) getenv('PCG_UNIT_INITIAL_PASSWORD');
            if ($password === '' && $apply) {
                $this->error('Set PCG_UNIT_INITIAL_PASSWORD for this command (it is never stored in a file or shown).');
                return self::FAILURE;
            }
            foreach (self::ACCOUNTS as $code => $email) {
                $email = strtolower($email);
                $unitId = DB::table('functional_units')->where('code', $code)->value('id');
                $account = AdminUser::where('email', $email)->first();
                if ($account) {
                    $member = $unitId && DB::table('functional_unit_members')->where('functional_unit_id', $unitId)->where('admin_user_id', $account->id)->exists();
                    if ($account->role === AdminUser::ROLE_SERVICE_UNIT && $member) {
                        $plan[] = ['Account', $email, 'exists, unchanged (password not reset)'];
                    } elseif ($account->role === AdminUser::ROLE_SERVICE_UNIT && $unitId) {
                        $plan[] = ['Account', $email, 'exists; add as ' . $code . ' staff (' . self::HEAD_ROLES . ')'];
                        if ($apply) {
                            $this->member($unitId, $account->id);
                        }
                    } else {
                        $conflicts++;
                        $plan[] = ['Account', $email, 'CONFLICT: already used by an account with role "' . $account->role . '"; left unchanged'];
                    }
                    continue;
                }
                $plan[] = ['Account', $email, 'create (' . $code . ' unit account, must change password at first sign-in)'];
                if ($apply) {
                    $new = AdminUser::create([
                        'name' => $code . ' – ' . config("pcg_units.units.$code.name"),
                        'email' => $email, 'password' => Hash::make($password), 'role' => AdminUser::ROLE_SERVICE_UNIT,
                        'org_unit_id' => null, 'is_active' => true,
                    ]);
                    $new->forceFill(['must_change_password' => true])->save();
                    $this->member($unitId, $new->id);
                    // the account and its scope, never the password
                    Log::channel('audit')->info('units.account_provisioned', ['admin_user_id' => $new->id, 'unit' => $code, 'roles' => self::HEAD_ROLES]);
                }
            }
        }

        $this->table(['What', 'Key', 'Action'], $plan);
        if ($conflicts) {
            $this->warn("$conflicts conflicting account(s) left unchanged. Resolve them by hand.");
        }
        $this->line($apply ? 'Done.' : 'Dry run: nothing was changed. Run again with --apply.');

        return self::SUCCESS;
    }

    private function member(?int $unitId, int $adminId): void
    {
        if (!$unitId || DB::table('functional_unit_members')->where('functional_unit_id', $unitId)->where('admin_user_id', $adminId)->exists()) {
            return;
        }
        DB::table('functional_unit_members')->insert(['functional_unit_id' => $unitId, 'admin_user_id' => $adminId, 'roles' => self::HEAD_ROLES,
            'scope_org_unit_id' => null, 'is_active' => true, 'created_by' => 'pcg:units-provision', 'created_at' => now(), 'updated_at' => now()]);
    }
}
