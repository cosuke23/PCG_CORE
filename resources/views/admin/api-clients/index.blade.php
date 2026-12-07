@extends('layouts.admin')

@section('title', 'API clients')

@section('content')
    @php
        $active = $clients->whereNull('revoked_at');
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $active->count() === 1 ? '1 system can' : $active->count() . ' systems can' }} read the HRMIS through the API</h2>
                <p>Each connected PCG system gets its own token with only the scopes it needs, and optionally one unit and fixed addresses. The API is read-only and never returns birth dates, contact details, documents or SOI details. Every call is in the audit log as "api: &lt;name&gt;". See <code>docs/API.md</code> and <code>docs/api/openapi.yaml</code>.</p>
            </div>
        </div>

        @if ($newToken)
            <div class="pcg-alert pcg-alert--success pcg-mb" role="status">
                <p><strong>Token for {{ $newToken['name'] }}.</strong> Copy it now and give it to that system's administrator through a secure channel. It is shown only once; the HRMIS keeps only a fingerprint of it.</p>
                <p class="pcg-mono" style="word-break:break-all">{{ $newToken['token'] }}</p>
            </div>
        @endif

        <section class="pcg-card pcg-mb" aria-labelledby="list-heading">
            <div class="pcg-card__header"><h3 id="list-heading">Clients</h3><span class="pcg-table__muted">{{ $clients->count() }} recorded</span></div>
            @if ($clients->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">No system has a token yet.</p></div>
            @else
                <table class="pcg-table">
                    <thead><tr><th scope="col">System</th><th scope="col">Scopes</th><th scope="col">Limited to</th><th scope="col">Last used</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach ($clients as $c)
                            <tr>
                                <td><strong>{{ $c->name }}</strong><br><span class="pcg-mono">{{ $c->token_prefix }}…</span>
                                    @if ($c->purpose)<br><span class="pcg-table__muted">{{ $c->purpose }}</span>@endif</td>
                                <td>{{ collect(json_decode($c->scopes, true))->implode(', ') }}</td>
                                <td>{{ $c->unit_code ?? 'All units' }}@if ($c->allowed_ips)<br><span class="pcg-table__muted">{{ str_replace(',', ', ', $c->allowed_ips) }}</span>@endif</td>
                                <td class="lcr-nowrap">{{ $c->last_used_at ? \Illuminate\Support\Carbon::parse($c->last_used_at)->timezone('Asia/Manila')->format('d M Y H:i') : 'Never' }}</td>
                                <td>
                                    @if ($c->revoked_at)
                                        <span class="pcg-badge">Revoked</span> <span class="pcg-table__muted">{{ $c->revoke_reason }}</span>
                                    @elseif ($c->expires_on && $c->expires_on < now('Asia/Manila')->toDateString())
                                        <span class="pcg-badge">Expired {{ \Illuminate\Support\Carbon::parse($c->expires_on)->format('d M Y') }}</span>
                                    @else
                                        <span class="pcg-badge pcg-badge--success">Active</span>@if ($c->expires_on) <span class="pcg-table__muted">until {{ \Illuminate\Support\Carbon::parse($c->expires_on)->format('d M Y') }}</span>@endif
                                        <details class="pcg-disclosure">
                                            <summary class="pcg-btn pcg-btn--ghost pcg-btn--sm">Revoke</summary>
                                            <form method="POST" action="{{ route('admin.api-clients.revoke', $c->id) }}" class="pcg-stack">
                                                @csrf
                                                <div class="pcg-field"><label class="pcg-label" for="rv-{{ $c->id }}">Reason</label>
                                                    <input class="pcg-input" id="rv-{{ $c->id }}" name="revoke_reason" maxlength="500" required></div>
                                                <button type="submit" class="pcg-btn pcg-btn--secondary pcg-btn--sm" data-pcg-confirm="Revoke this token? The system using it stops reading the HRMIS at once." data-pcg-confirm-ok="Revoke" data-pcg-confirm-danger="1">Revoke token</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section class="pcg-card" aria-labelledby="new-heading">
            <div class="pcg-card__header"><h3 id="new-heading">Give a system a token</h3></div>
            <div class="pcg-card__body">
                <form method="POST" action="{{ route('admin.api-clients.store') }}" class="pcg-form-grid">
                    @csrf
                    <div class="pcg-field"><label class="pcg-label" for="c-name">System</label>
                        <input class="pcg-input" id="c-name" name="name" value="{{ old('name') }}" maxlength="150" required placeholder="e.g. PCG asset management"></div>
                    <div class="pcg-field"><label class="pcg-label" for="c-purpose">Purpose</label>
                        <input class="pcg-input" id="c-purpose" name="purpose" value="{{ old('purpose') }}" maxlength="500" required placeholder="What it reads and why"></div>
                    <fieldset class="pcg-field"><legend class="pcg-label">Scopes</legend>
                        @foreach (\App\Support\ApiClients::SCOPES as $key => $label)
                            <label class="pcg-check"><input type="checkbox" name="scopes[]" value="{{ $key }}" @checked(in_array($key, old('scopes', []), true))> <span><span class="pcg-mono">{{ $key }}</span> · {{ $label }}</span></label>
                        @endforeach
                    </fieldset>
                    <div class="pcg-field"><label class="pcg-label" for="c-unit">Limited to unit</label>
                        <select class="pcg-input" id="c-unit" name="org_unit_id">
                            <option value="">All units</option>
                            @foreach ($units as $u)
                                <option value="{{ $u->id }}" @selected((int) old('org_unit_id') === $u->id)>{{ str_repeat('· ', $u->depth ?? 0) }}{{ $u->code }} · {{ $u->name }}</option>
                            @endforeach
                        </select>
                        <span class="pcg-help">The unit and the units under it.</span></div>
                    <div class="pcg-field"><label class="pcg-label" for="c-ips">Allowed addresses</label>
                        <input class="pcg-input" id="c-ips" name="allowed_ips" value="{{ old('allowed_ips') }}" maxlength="1000" placeholder="e.g. 100.64.0.12, 100.64.0.13">
                        <span class="pcg-help">Optional. Leave blank to allow any address.</span></div>
                    <div class="pcg-field"><label class="pcg-label" for="c-exp">Expires on</label>
                        <input class="pcg-input" type="date" id="c-exp" name="expires_on" value="{{ old('expires_on') }}">
                        <span class="pcg-help">Optional. Recommended: one year.</span></div>
                    <div><button type="submit" class="pcg-btn pcg-btn--cta">Create token</button></div>
                </form>
            </div>
        </section>
    </div>
@endsection
