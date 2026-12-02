<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\OrgUnit;
use App\Support\AdminAudit;
use App\Support\Units\UnitPolicies;
use Illuminate\Http\Request;
use App\Support\Units\UnitAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Administration of the functional units (capability units.manage = super admin):
 * unit parent office and jurisdiction, unit staff and their roles, the policy
 * register (versioned rules, activation) and the source register.
 */
class UnitAdminController extends Controller
{
    public function index()
    {
        return view('admin.units.admin', [
            'units' => DB::table('functional_units')->orderBy('code')->get(),
            'members' => DB::table('functional_unit_members as m')->join('admin_users as a', 'a.id', '=', 'm.admin_user_id')
                ->join('functional_units as u', 'u.id', '=', 'm.functional_unit_id')
                ->orderBy('u.code')->orderBy('a.email')->get(['m.*', 'a.email', 'a.name', 'a.role as account_role', 'a.is_active as account_active', 'u.code']),
            'rules' => DB::table('policy_rules as r')->leftJoin('policy_sources as s', 's.id', '=', 'r.source_id')
                ->orderBy('r.unit_code')->orderBy('r.rule_key')->orderByDesc('r.version')->get(['r.*', 's.code as source_code', 's.verification']),
            'sources' => DB::table('policy_sources')->orderBy('code')->get(),
            'orgUnits' => OrgUnit::flatTree(),
            'roles' => config('pcg_units.roles'),
            'readiness' => DB::table('functional_units')->orderBy('code')->pluck('code')->mapWithKeys(fn ($c) => [$c => UnitAccess::readiness($c)]),
        ]);
    }

    public function updateUnit(Request $request, string $code)
    {
        $unit = DB::table('functional_units')->where('code', strtoupper($code))->first();
        abort_unless($unit, 404);
        $d = $request->validate(['official_name' => 'nullable|string|max:200', 'parent_org_unit_id' => 'nullable|exists:org_units,id',
            'jurisdiction' => 'nullable|string|max:2000', 'is_active' => 'nullable|boolean']);
        DB::table('functional_units')->where('id', $unit->id)->update([
            'official_name' => $d['official_name'] ?? $unit->official_name, 'parent_org_unit_id' => $d['parent_org_unit_id'] ?? null,
            'jurisdiction' => $d['jurisdiction'] ?? null, 'is_active' => $request->boolean('is_active'), 'updated_at' => now(),
        ]);
        AdminAudit::record('units.unit_updated', $unit->code);

        return back()->with('success', $unit->code . ' settings saved.');
    }

    /** Add or change a unit staff member (an existing admin account). */
    public function saveMember(Request $request)
    {
        $d = $request->validate([
            'unit' => ['required', Rule::exists('functional_units', 'code')],
            'email' => 'required|email|max:190',
            'roles' => 'required|array|min:1', 'roles.*' => ['string', Rule::in(array_keys(config('pcg_units.roles')))],
            'scope_org_unit_id' => 'nullable|exists:org_units,id',
        ]);
        $account = AdminUser::where('email', strtolower($d['email']))->first();
        if (!$account) {
            throw ValidationException::withMessages(['email' => 'No admin account has that email. Create it first under Admin accounts (role: functional unit staff).']);
        }
        if (!in_array($account->role, [AdminUser::ROLE_SERVICE_UNIT, AdminUser::ROLE_SUPER], true)) {
            throw ValidationException::withMessages(['email' => 'That account has the role "' . $account->role . '". Give it the functional unit staff role first, so its other powers are not mixed with unit work.']);
        }
        $unitId = DB::table('functional_units')->where('code', $d['unit'])->value('id');
        $roles = implode(',', array_unique($d['roles']));
        DB::table('functional_unit_members')->updateOrInsert(
            ['functional_unit_id' => $unitId, 'admin_user_id' => $account->id],
            ['roles' => $roles, 'scope_org_unit_id' => $d['scope_org_unit_id'] ?? null, 'is_active' => true,
                'created_by' => (string) session('admin_email'), 'updated_at' => now(), 'created_at' => now()]
        );
        AdminAudit::record('units.member_saved', $d['unit'], ['admin_user_id' => $account->id, 'roles' => $d['roles'], 'scope' => $d['scope_org_unit_id'] ?? null]);

        return back()->with('success', $account->email . ' now works in ' . $d['unit'] . ' as ' . $roles . '.');
    }

    public function deactivateMember(int $member)
    {
        $m = DB::table('functional_unit_members')->where('id', $member)->first();
        abort_unless($m, 404);
        DB::table('functional_unit_members')->where('id', $member)->update(['is_active' => false, 'updated_at' => now()]);
        AdminAudit::record('units.member_deactivated', 'member #' . $member, ['admin_user_id' => $m->admin_user_id]);

        return back()->with('success', 'Staff membership ended. Their past actions stay in the case histories.');
    }

    /** A new (inactive) version of a rule. Activating it is a separate step by someone else. */
    public function newRuleVersion(Request $request, int $rule)
    {
        $r = DB::table('policy_rules')->where('id', $rule)->first();
        abort_unless($r, 404);
        $d = $request->validate([
            'body' => 'required|string|max:5000', 'source_id' => 'required|exists:policy_sources,id', 'source_section' => 'required|string|max:300',
            'effective_from' => 'required|date', 'owner' => 'required|string|max:200',
        ]);
        $version = (int) DB::table('policy_rules')->where('rule_key', $r->rule_key)->max('version') + 1;
        DB::table('policy_rules')->insert($d + [
            'rule_key' => $r->rule_key, 'version' => $version, 'unit_code' => $r->unit_code, 'category' => $r->category, 'title' => $r->title,
            'status' => 'inactive', 'missing' => 'Waiting for activation by an authorized person other than the drafter.',
            'drafted_by' => (string) session('admin_email'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        AdminAudit::record('policy.version_drafted', $r->rule_key, ['version' => $version]);

        return back()->with('success', 'Version ' . $version . ' of ' . $r->rule_key . ' saved as inactive.');
    }

    public function activateRule(int $rule)
    {
        $r = DB::table('policy_rules')->where('id', $rule)->first();
        abort_unless($r, 404);
        if ($problem = UnitPolicies::activationProblem($r, (string) session('admin_email'))) {
            return back()->with('error', $problem);
        }
        UnitPolicies::activate($r, (string) session('admin_email'));
        AdminAudit::record('policy.activated', $r->rule_key, ['version' => $r->version]);

        return back()->with('success', $r->rule_key . ' version ' . $r->version . ' is active from ' . $r->effective_from . '.');
    }

    public function retireRule(int $rule)
    {
        $r = DB::table('policy_rules')->where('id', $rule)->first();
        abort_unless($r && $r->status === 'active', 404);
        DB::table('policy_rules')->where('id', $rule)->update(['status' => 'retired', 'updated_at' => now()]);
        AdminAudit::record('policy.retired', $r->rule_key, ['version' => $r->version]);

        return back()->with('success', $r->rule_key . ' version ' . $r->version . ' retired.');
    }

    public function updateSource(Request $request, int $source)
    {
        $s = DB::table('policy_sources')->where('id', $source)->first();
        abort_unless($s, 404);
        $d = $request->validate([
            'verification' => 'required|in:not_retrieved,retrieved,verified', 'doc_no' => 'nullable|string|max:150', 'doc_date' => 'nullable|date',
            'section' => 'nullable|string|max:300', 'amendment_status' => 'nullable|string|max:200', 'notes' => 'nullable|string|max:3000',
        ]);
        DB::table('policy_sources')->where('id', $source)->update($d + [
            'verified_by' => $d['verification'] === 'verified' ? (string) session('admin_email') : $s->verified_by,
            'verified_at' => $d['verification'] === 'verified' ? now() : $s->verified_at, 'updated_at' => now(),
        ]);
        AdminAudit::record('policy.source_updated', $s->code, ['verification' => $d['verification']]);

        return back()->with('success', $s->code . ' updated.');
    }
}
