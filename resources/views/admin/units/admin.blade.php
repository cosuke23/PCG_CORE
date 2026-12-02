@extends('layouts.admin')

@section('title', 'Units, staff and policies')

@section('content')
    @php $inactive = $rules->where('status', '!=', 'active')->unique('rule_key')->count(); @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $units->count() }} functional units, {{ $members->where('is_active', true)->count() }} staff memberships, {{ $inactive }} policy {{ $inactive === 1 ? 'rule waits' : 'rules wait' }} for confirmation</h2>
                <p>Parent office and jurisdiction are settings, not a reorganization. Unit roles decide what staff may do; sensitive handlers are designated here only. A rule becomes active only with a verified source, an effective date, an owner, and a super admin other than its drafter.</p>
            </div>
            <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.index') }}">Functional units</a>
        </div>
        @include('auth.partials.alerts')

        @php $notReady = $readiness->reject(fn ($r) => $r['ready'] && (!$r['needs_handlers'] || $r['handlers']))->count(); @endphp
        <section class="pcg-card" aria-labelledby="sr-h">
            <div class="pcg-card__header"><h3 id="sr-h">{{ $notReady ? $notReady . ' of ' . $readiness->count() . ' units ' . ($notReady === 1 ? 'needs' : 'need') . ' more staff before every step can run' : 'Every unit can run every step' }}</h3></div>
            <div class="pcg-card__body">
                <p class="pcg-help">Separation of duties: the person who prepared a case never approves or records it, and whoever recorded a recommendation does not approve it. Restricted cases (PMC absence, GAD referrals) are worked only by sensitive handlers. Nobody is given a role automatically.</p>
                <div class="pcg-table-wrap"><table class="pcg-table">
                    <thead><tr><th scope="col">Unit</th><th scope="col">Staff</th><th scope="col">Sensitive handlers</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach ($readiness as $rc => $r)
                            @php $issues = array_merge($r['missing'], $r['same_person']); @endphp
                            <tr>
                                <td>{{ $rc }}</td>
                                <td class="pcg-num">{{ $r['staff'] }}</td>
                                <td class="pcg-num">{{ $r['needs_handlers'] ? $r['handlers'] : '—' }}</td>
                                <td>
                                    @if (!$issues)
                                        <span class="pcg-badge pcg-badge--success">Ready</span>
                                    @else
                                        <details class="pcg-disclosure">
                                            <summary><span class="pcg-badge pcg-badge--warning">{{ count($issues) }} {{ count($issues) === 1 ? 'step blocked' : 'steps blocked' }}</span></summary>
                                            <ul class="pcg-list">@foreach ($issues as $i)<li>{{ $i }}</li>@endforeach</ul>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </div>
        </section>

        <section class="pcg-card pcg-mt" aria-labelledby="u-h">
            <div class="pcg-card__header"><h3 id="u-h">Units</h3></div>
            @foreach ($units as $u)
                <form method="POST" action="{{ route('admin.units-admin.unit', $u->code) }}" class="pcg-card__body pcg-form-grid">
                    @csrf
                    <div class="pcg-field"><span class="pcg-label">{{ $u->code }}</span><strong>{{ $u->name }}</strong></div>
                    <div class="pcg-field"><label class="pcg-label" for="on-{{ $u->id }}">Official name / alias</label><input class="pcg-input" id="on-{{ $u->id }}" name="official_name" value="{{ $u->official_name }}" maxlength="200"></div>
                    <div class="pcg-field"><label class="pcg-label" for="pa-{{ $u->id }}">Organizational parent</label>
                        <select class="pcg-input" id="pa-{{ $u->id }}" name="parent_org_unit_id"><option value="">Not set</option>
                            @foreach ($orgUnits as $o)<option value="{{ $o->id }}" @selected((int) $u->parent_org_unit_id === (int) $o->id)>{{ str_repeat('— ', $o->depth ?? 0) }}{{ $o->code ?? '' }} {{ $o->name }}</option>@endforeach</select></div>
                    <div class="pcg-field"><label class="pcg-label" for="ju-{{ $u->id }}">Service jurisdiction</label><input class="pcg-input" id="ju-{{ $u->id }}" name="jurisdiction" value="{{ $u->jurisdiction }}" maxlength="2000"></div>
                    <label class="pcg-check"><input type="checkbox" name="is_active" value="1" @checked($u->is_active)> Active</label>
                    <div class="pcg-field"><button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit">Save {{ $u->code }}</button></div>
                </form>
            @endforeach
        </section>

        <section class="pcg-card pcg-mt" aria-labelledby="m-h">
            <div class="pcg-card__header"><h3 id="m-h">Staff and unit roles</h3></div>
            @if ($members->isEmpty())
                <p class="pcg-empty">No staff yet. Run the provisioning command or add staff below.</p>
            @else
                <div class="pcg-table-wrap"><table class="pcg-table">
                    <thead><tr><th scope="col">Unit</th><th scope="col">Account</th><th scope="col">Roles</th><th scope="col">Scope</th><th scope="col"><span class="pcg-visually-hidden">End</span></th></tr></thead>
                    <tbody>
                        @foreach ($members as $m)
                            <tr>
                                <td>{{ $m->code }}</td>
                                <td>{{ $m->name }}<span class="pcg-table__muted">{{ $m->email }} · {{ $m->account_role }}</span></td>
                                <td>{{ str_replace(',', ', ', $m->roles) }} @unless ($m->is_active)<span class="pcg-badge">ended</span>@endunless</td>
                                <td>{{ $m->scope_org_unit_id ? optional($orgUnits->firstWhere('id', $m->scope_org_unit_id))->name : 'Unit case load' }}</td>
                                <td>@if ($m->is_active)
                                    <form method="POST" action="{{ route('admin.units-admin.member.deactivate', $m->id) }}">@csrf
                                        <button class="pcg-btn pcg-btn--ghost pcg-btn--sm" type="submit" data-pcg-confirm="End {{ $m->email }}'s staff membership in {{ $m->code }}?" data-pcg-confirm-title="End membership" data-pcg-confirm-ok="End">End</button></form>
                                @endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
            <form method="POST" action="{{ route('admin.units-admin.member') }}" class="pcg-card__body">
                @csrf
                <div class="pcg-form-grid">
                    <div class="pcg-field"><label class="pcg-label" for="m-unit">Unit</label><select class="pcg-input" id="m-unit" name="unit" required>@foreach ($units as $u)<option value="{{ $u->code }}">{{ $u->code }}</option>@endforeach</select></div>
                    <div class="pcg-field"><label class="pcg-label" for="m-email">Admin account email</label><input class="pcg-input" type="email" id="m-email" name="email" required maxlength="190"></div>
                    <div class="pcg-field"><label class="pcg-label" for="m-scope">Limit to personnel of</label>
                        <select class="pcg-input" id="m-scope" name="scope_org_unit_id"><option value="">The unit's whole case load</option>
                            @foreach ($orgUnits as $o)<option value="{{ $o->id }}">{{ str_repeat('— ', $o->depth ?? 0) }}{{ $o->name }}</option>@endforeach</select></div>
                </div>
                <fieldset class="pcg-fieldset"><legend class="pcg-label">Roles in the unit</legend>
                    @foreach ($roles as $k => $l)<label class="pcg-check"><input type="checkbox" name="roles[]" value="{{ $k }}"> <strong>{{ $k }}</strong> · {{ $l }}</label>@endforeach
                </fieldset>
                <p class="pcg-help">Saving an existing membership replaces its roles. Every account keeps its own audit trail.</p>
                <button class="pcg-btn pcg-btn--secondary" type="submit">Save staff member</button>
            </form>
        </section>

        <section class="pcg-card pcg-mt" aria-labelledby="r-h">
            <div class="pcg-card__header"><h3 id="r-h">Policy register</h3></div>
            <div class="pcg-table-wrap"><table class="pcg-table">
                <thead><tr><th scope="col">Rule</th><th scope="col">Version</th><th scope="col">Status</th><th scope="col">Source</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                    @foreach ($rules as $r)
                        <tr>
                            <td><strong>{{ $r->title }}</strong><span class="pcg-table__muted pcg-mono">{{ $r->unit_code }} · {{ $r->rule_key }} · {{ $r->category }}</span>
                                @if ($r->body)<span class="pcg-table__muted">{{ \Illuminate\Support\Str::limit($r->body, 160) }}</span>@endif</td>
                            <td class="pcg-num">v{{ $r->version }}</td>
                            <td><span class="pcg-badge pcg-badge--{{ $r->status === 'active' ? 'success' : ($r->status === 'retired' ? 'info' : 'warning') }}">{{ $r->status }}</span>
                                <span class="pcg-table__muted">{{ $r->status === 'active' ? 'from ' . $r->effective_from . ' · owner ' . $r->owner . ' · by ' . $r->activated_by : $r->missing }}</span></td>
                            <td>{{ $r->source_code ?? '—' }} @if ($r->source_code)<span class="pcg-table__muted">{{ str_replace('_', ' ', $r->verification) }}</span>@endif</td>
                            <td>
                                @if ($r->status === 'inactive' && $r->drafted_by !== 'system (pcg:units-provision)')
                                    <form method="POST" action="{{ route('admin.units-admin.rule.activate', $r->id) }}">@csrf
                                        <button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit" data-pcg-confirm="Activate {{ $r->rule_key }} v{{ $r->version }}? Decisions from {{ $r->effective_from }} will record this version." data-pcg-confirm-title="Activate policy rule" data-pcg-confirm-ok="Activate">Activate</button></form>
                                @elseif ($r->status === 'active')
                                    <form method="POST" action="{{ route('admin.units-admin.rule.retire', $r->id) }}">@csrf
                                        <button class="pcg-btn pcg-btn--ghost pcg-btn--sm" type="submit" data-pcg-confirm="Retire {{ $r->rule_key }} v{{ $r->version }}?" data-pcg-confirm-title="Retire policy rule" data-pcg-confirm-ok="Retire">Retire</button></form>
                                @endif
                                <details class="pcg-disclosure"><summary>New version</summary>
                                    <form method="POST" action="{{ route('admin.units-admin.rule.version', $r->id) }}">@csrf
                                        <div class="pcg-field"><label class="pcg-label" for="rb-{{ $r->id }}">Rule text / parameters</label><textarea class="pcg-input" id="rb-{{ $r->id }}" name="body" rows="3" required maxlength="5000"></textarea></div>
                                        <div class="pcg-field"><label class="pcg-label" for="rs-{{ $r->id }}">Source</label><select class="pcg-input" id="rs-{{ $r->id }}" name="source_id" required>@foreach ($sources as $s)<option value="{{ $s->id }}">{{ $s->code }} · {{ $s->doc_no }}</option>@endforeach</select></div>
                                        <div class="pcg-field"><label class="pcg-label" for="rsec-{{ $r->id }}">Page / section</label><input class="pcg-input" id="rsec-{{ $r->id }}" name="source_section" required maxlength="300"></div>
                                        <div class="pcg-field"><label class="pcg-label" for="ref-{{ $r->id }}">Effective from</label><input class="pcg-input" type="date" id="ref-{{ $r->id }}" name="effective_from" required></div>
                                        <div class="pcg-field"><label class="pcg-label" for="row-{{ $r->id }}">Authorized owner</label><input class="pcg-input" id="row-{{ $r->id }}" name="owner" required maxlength="200"></div>
                                        <button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit">Save as inactive version</button>
                                    </form>
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        </section>

        <section class="pcg-card pcg-mt" aria-labelledby="s-h">
            <div class="pcg-card__header"><h3 id="s-h">Source register</h3></div>
            <div class="pcg-table-wrap"><table class="pcg-table">
                <thead><tr><th scope="col">Source</th><th scope="col">Issuer · document · date</th><th scope="col">Section and use</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @foreach ($sources as $s)
                        <tr>
                            <td class="pcg-mono">{{ $s->code }}</td>
                            <td><strong>{{ $s->title }}</strong><span class="pcg-table__muted">{{ $s->issuer }} · {{ $s->doc_no }} · {{ $s->doc_date ?? 'date to confirm' }}</span><span class="pcg-table__muted">{{ $s->url }}</span></td>
                            <td>{{ $s->section }}<span class="pcg-table__muted">{{ $s->supports }}</span></td>
                            <td>
                                <form method="POST" action="{{ route('admin.units-admin.source', $s->id) }}" class="pcg-stack">@csrf
                                    <select class="pcg-input pcg-input--sm" name="verification" aria-label="Status of {{ $s->code }}">
                                        @foreach (['not_retrieved' => 'Not retrieved', 'retrieved' => 'Retrieved (full text)', 'verified' => 'Verified'] as $k => $l)<option value="{{ $k }}" @selected($s->verification === $k)>{{ $l }}</option>@endforeach
                                    </select>
                                    <input class="pcg-input pcg-input--sm" name="amendment_status" value="{{ $s->amendment_status }}" placeholder="Amendment status" maxlength="200" aria-label="Amendment status">
                                    <input class="pcg-input pcg-input--sm" name="notes" value="{{ $s->notes }}" maxlength="3000" aria-label="Notes">
                                    <button class="pcg-btn pcg-btn--ghost pcg-btn--sm" type="submit">Save</button>
                                </form>
                                @if ($s->verified_by)<span class="pcg-table__muted">verified by {{ $s->verified_by }}</span>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        </section>
    </div>
@endsection
