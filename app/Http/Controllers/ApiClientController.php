<?php

namespace App\Http\Controllers;

use App\Models\OrgUnit;
use App\Support\AdminAudit;
use App\Support\ApiClients;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admin -> API clients (super admin): tokens for other PCG systems to read the
 * HRMIS through the read-only API (docs/API.md). The token is shown once.
 */
class ApiClientController extends Controller
{
    public function index()
    {
        abort_unless(ApiClients::ready(), 503, 'Run the migrations first.');

        return view('admin.api-clients.index', [
            'clients' => DB::table('api_clients as c')->leftJoin('org_units as u', 'u.id', '=', 'c.org_unit_id')
                ->orderByRaw('c.revoked_at is null desc')->orderBy('c.name')->get(['c.*', 'u.code as unit_code']),
            'units' => OrgUnit::flatTree()->where('is_active', true)->values(),
            'newToken' => session('api_token'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'purpose' => 'required|string|max:500',
            'scopes' => 'required|array|min:1',
            'scopes.*' => [Rule::in(array_keys(ApiClients::SCOPES))],
            'org_unit_id' => ['nullable', 'integer', Rule::exists('org_units', 'id')],
            'allowed_ips' => ['nullable', 'string', 'max:1000', function ($attr, $value, $fail) {
                foreach (explode(',', (string) ApiClients::normalizeIps($value)) as $ip) {
                    if ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP)) {
                        $fail('"' . $ip . '" is not an IP address.');
                    }
                }
            }],
            'expires_on' => 'nullable|date|after:today',
        ], ['purpose.required' => 'Say which system uses this token and why (kept with the client).']);

        [$id, $token] = ApiClients::create($data, session('admin_user_id'));
        AdminAudit::record('api_clients.created', $data['name'], ['client_id' => $id, 'scopes' => $data['scopes'], 'org_unit_id' => $data['org_unit_id'] ?? null]);

        // flashed once, never logged or stored in plain text
        return redirect()->route('admin.api-clients.index')->with('api_token', ['id' => $id, 'name' => $data['name'], 'token' => $token]);
    }

    public function revoke(Request $request, int $client)
    {
        $row = DB::table('api_clients')->where('id', $client)->first();
        abort_unless($row, 404);
        $data = $request->validate(['revoke_reason' => 'required|string|max:500']);
        if (!$row->revoked_at) {
            DB::table('api_clients')->where('id', $client)->update(['revoked_at' => now(), 'revoked_by' => session('admin_user_id'),
                'revoke_reason' => $data['revoke_reason'], 'updated_at' => now()]);
            AdminAudit::record('api_clients.revoked', $row->name, ['client_id' => $client, 'reason' => $data['revoke_reason']]);
        }

        return redirect()->route('admin.api-clients.index')->with('success', 'Token revoked. The system using it can no longer read the API.');
    }
}
