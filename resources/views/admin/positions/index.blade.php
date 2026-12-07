@extends('layouts.admin')

@section('title', 'Positions and vacancies')

@section('content')
    @php
        $t = $complement['totals'];
        $scopeName = $selectedUnit ? $selectedUnit->code : 'your scope';
        $today = now('Asia/Manila')->toDateString();
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                @if ($t['authorized'] === 0)
                    <h2>No positions are recorded yet</h2>
                    <p>Add each authorized position from the approved table of organization. The system counts vacancies and the manpower complement from what HR enters; it never assumes a number.</p>
                @else
                    <h2>{{ $t['vacant'] }} of {{ $t['authorized'] }} {{ \Illuminate\Support\Str::plural('position', $t['authorized']) }} {{ $t['vacant'] === 1 ? 'is' : 'are' }} vacant</h2>
                    <p>Authorized positions come from the table of organization entered by HR. A holder must be assigned to the position's unit; leaving the unit or the service ends the holding, and every holder stays in the history.</p>
                @endif
            </div>
        </div>

        <div class="pcg-stats pcg-mb">
            <div class="pcg-stat">
                <span class="pcg-stat__label">Authorized</span>
                <span class="pcg-stat__value">{{ number_format($t['authorized']) }}</span>
                <span class="pcg-stat__hint">active positions</span>
            </div>
            <div class="pcg-stat pcg-stat--success">
                <span class="pcg-stat__label">Filled</span>
                <span class="pcg-stat__value">{{ number_format($t['filled']) }}</span>
                <span class="pcg-stat__hint">{{ $t['fill_percent'] !== null ? $t['fill_percent'] . '% of authorized' : 'no positions yet' }}</span>
            </div>
            <div class="pcg-stat {{ $t['vacant'] > 0 ? 'pcg-stat--warning' : '' }}">
                <span class="pcg-stat__label">Vacant</span>
                <span class="pcg-stat__value">{{ number_format($t['vacant']) }}</span>
                <span class="pcg-stat__hint">positions without a holder</span>
            </div>
            <div class="pcg-stat">
                <span class="pcg-stat__label">Actual strength</span>
                <span class="pcg-stat__value">{{ number_format($t['strength']) }}</span>
                <span class="pcg-stat__hint">active personnel assigned</span>
            </div>
        </div>

        <section class="pcg-card pcg-mb" aria-labelledby="complement-heading">
            <div class="pcg-card__header"><h3 id="complement-heading">Manpower complement by unit</h3></div>
            @if (empty($complement['rows']))
                <div class="pcg-card__body"><p class="pcg-empty">No unit has positions or assigned personnel yet.</p></div>
            @else
                <table class="pcg-table">
                    <thead><tr><th scope="col">Unit</th><th scope="col" class="pcg-num">Authorized</th><th scope="col" class="pcg-num">Filled</th><th scope="col" class="pcg-num">Vacant</th><th scope="col" class="pcg-num">Actual strength</th><th scope="col" class="pcg-num">Over or under</th></tr></thead>
                    <tbody>
                        @foreach ($complement['rows'] as $r)
                            <tr>
                                <td><a href="{{ route('admin.positions.index', ['unit' => $r['id']]) }}"><strong>{{ $r['code'] }}</strong></a><br><span class="pcg-table__muted">{{ $r['name'] }}</span></td>
                                <td class="pcg-num">{{ $r['authorized'] ?: '—' }}</td>
                                <td class="pcg-num">{{ $r['authorized'] ? $r['filled'] : '—' }}</td>
                                <td class="pcg-num">@if ($r['vacant'] > 0)<a href="{{ route('admin.positions.index', ['unit' => $r['id'], 'show' => 'vacant']) }}">{{ $r['vacant'] }}</a>@else{{ $r['authorized'] ? 0 : '—' }}@endif</td>
                                <td class="pcg-num">{{ $r['strength'] }}</td>
                                <td class="pcg-num">
                                    @if ($r['difference'] === null)
                                        <span class="pcg-table__muted">No positions recorded</span>
                                    @elseif ($r['difference'] === 0)
                                        At strength
                                    @else
                                        <span class="pcg-badge {{ $r['difference'] < 0 ? 'pcg-badge--warning' : '' }}">{{ $r['difference'] > 0 ? '+' . $r['difference'] . ' over' : abs($r['difference']) . ' under' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <form method="GET" action="{{ route('admin.positions.index') }}" class="pcg-filters pcg-mb" role="search" data-pcg-no-busy>
            <div class="pcg-field"><label class="pcg-label" for="po-unit">Unit</label>
                <select class="pcg-input" id="po-unit" name="unit">
                    <option value="">All units</option>
                    @foreach ($units as $u)
                        <option value="{{ $u->id }}" @selected((int) $filters['unit'] === $u->id)>{{ str_repeat('· ', $u->depth ?? 0) }}{{ $u->code }}</option>
                    @endforeach
                </select></div>
            <div class="pcg-field"><label class="pcg-label" for="po-show">Show</label>
                <select class="pcg-input" id="po-show" name="show">
                    @foreach (['all' => 'All active', 'vacant' => 'Vacant', 'filled' => 'Filled', 'inactive' => 'Deactivated'] as $k => $label)
                        <option value="{{ $k }}" @selected(($filters['show'] ?? 'all') === $k)>{{ $label }}</option>
                    @endforeach
                </select></div>
            <div class="pcg-filters__actions"><button type="submit" class="pcg-btn pcg-btn--secondary">Show</button></div>
        </form>

        <section class="pcg-card pcg-mb" aria-labelledby="positions-heading">
            <div class="pcg-card__header">
                <h3 id="positions-heading">Positions{{ $selectedUnit ? ' in ' . $selectedUnit->code : '' }}</h3>
                <span class="pcg-table__muted">{{ $positions->count() }} shown</span>
            </div>
            @if ($positions->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">No positions match.</p></div>
            @else
                <table class="pcg-table">
                    <thead><tr><th scope="col">Position</th><th scope="col">Unit</th><th scope="col">Holder</th>@if ($canEdit)<th scope="col">Actions</th>@endif</tr></thead>
                    <tbody>
                        @foreach ($positions as $p)
                            <tr>
                                <td>
                                    <strong>{{ $p->title }}</strong>
                                    <br><span class="pcg-table__muted">{{ $p->rank_code ?: ($p->classification === 'officer' ? 'Officer' : ($p->classification === 'non_officer' ? 'Non-officer' : 'Any rank')) }} · {{ $p->source_reference ?: 'no reference' }}</span>
                                </td>
                                <td>{{ $p->unit_code }}</td>
                                <td>
                                    @if (!$p->is_active)
                                        <span class="pcg-badge">Deactivated</span>
                                    @elseif ($p->holder_id)
                                        <a href="{{ route('admin.personnel.show', $p->personnel_id) }}">{{ trim(($p->holder_rank ?? '') . ' ' . $p->full_name) }}</a>
                                        <br><span class="pcg-mono">{{ $p->serial_number }}</span> <span class="pcg-table__muted">since {{ $p->held_since_label }}</span>
                                    @else
                                        <span class="pcg-badge pcg-badge--warning">Vacant</span>
                                    @endif
                                </td>
                                @if ($canEdit)
                                    <td>
                                        @if ($p->is_active && $p->holder_id)
                                            <details class="pcg-disclosure">
                                                <summary class="pcg-btn pcg-btn--secondary pcg-btn--sm">Vacate</summary>
                                                <form method="POST" action="{{ route('admin.positions.vacate', $p->id) }}" class="pcg-stack">
                                                    @csrf
                                                    <div class="pcg-field"><label class="pcg-label" for="v-end-{{ $p->id }}">Last day</label>
                                                        <input class="pcg-input" type="date" id="v-end-{{ $p->id }}" name="end_date" value="{{ $today }}" required></div>
                                                    <div class="pcg-field"><label class="pcg-label" for="v-why-{{ $p->id }}">Reason</label>
                                                        <input class="pcg-input" id="v-why-{{ $p->id }}" name="end_reason" maxlength="255" required placeholder="e.g. Relieved per order no."></div>
                                                    <button type="submit" class="pcg-btn pcg-btn--secondary pcg-btn--sm" data-pcg-confirm="Vacate {{ $p->title }}? The holder stays in its history." data-pcg-confirm-ok="Vacate">Vacate position</button>
                                                </form>
                                            </details>
                                        @elseif ($p->is_active)
                                            @if ($selectedUnit && $selectedUnit->id === (int) $p->org_unit_id)
                                                @if ($candidates->isEmpty())
                                                    <span class="pcg-table__muted">Nobody assigned to {{ $p->unit_code }} is free to fill it.</span>
                                                @else
                                                    <details class="pcg-disclosure">
                                                        <summary class="pcg-btn pcg-btn--secondary pcg-btn--sm">Fill</summary>
                                                        <form method="POST" action="{{ route('admin.positions.fill', $p->id) }}" class="pcg-stack">
                                                            @csrf
                                                            <div class="pcg-field"><label class="pcg-label" for="f-who-{{ $p->id }}">Person</label>
                                                                <select class="pcg-input" id="f-who-{{ $p->id }}" name="personnel_id" required>
                                                                    <option value="">Choose</option>
                                                                    @foreach ($candidates as $c)
                                                                        <option value="{{ $c->id }}">{{ trim(($c->rank_code ?? '') . ' ' . $c->full_name) }} ({{ $c->serial_number }})</option>
                                                                    @endforeach
                                                                </select></div>
                                                            <div class="pcg-field"><label class="pcg-label" for="f-start-{{ $p->id }}">From</label>
                                                                <input class="pcg-input" type="date" id="f-start-{{ $p->id }}" name="start_date" value="{{ $today }}" required></div>
                                                            <div class="pcg-field"><label class="pcg-label" for="f-ref-{{ $p->id }}">Order reference</label>
                                                                <input class="pcg-input" id="f-ref-{{ $p->id }}" name="order_reference" maxlength="255"></div>
                                                            <button type="submit" class="pcg-btn pcg-btn--primary pcg-btn--sm">Fill position</button>
                                                        </form>
                                                    </details>
                                                @endif
                                            @else
                                                <a class="pcg-btn pcg-btn--ghost pcg-btn--sm" href="{{ route('admin.positions.index', ['unit' => $p->org_unit_id, 'show' => 'vacant']) }}">Fill in {{ $p->unit_code }}</a>
                                            @endif
                                        @endif
                                        <details class="pcg-disclosure">
                                            <summary class="pcg-btn pcg-btn--ghost pcg-btn--sm">Edit</summary>
                                            <form method="POST" action="{{ route('admin.positions.update', $p->id) }}" class="pcg-stack">
                                                @csrf
                                                <div class="pcg-field"><label class="pcg-label" for="e-title-{{ $p->id }}">Title</label>
                                                    <input class="pcg-input" id="e-title-{{ $p->id }}" name="title" value="{{ $p->title }}" maxlength="150" required></div>
                                                <div class="pcg-field"><label class="pcg-label" for="e-rank-{{ $p->id }}">Rank</label>
                                                    <select class="pcg-input" id="e-rank-{{ $p->id }}" name="rank_id">
                                                        <option value="">Any rank</option>
                                                        @foreach ($ranks as $r)
                                                            <option value="{{ $r->id }}" @selected((int) $p->rank_id === $r->id)>{{ $r->code }}</option>
                                                        @endforeach
                                                    </select></div>
                                                <div class="pcg-field"><label class="pcg-label" for="e-src-{{ $p->id }}">Authorized by</label>
                                                    <input class="pcg-input" id="e-src-{{ $p->id }}" name="source_reference" value="{{ $p->source_reference }}" maxlength="255" required></div>
                                                <label class="pcg-check"><input type="checkbox" name="is_active" value="1" @checked($p->is_active)> Active</label>
                                                <button type="submit" class="pcg-btn pcg-btn--secondary pcg-btn--sm">Save</button>
                                            </form>
                                        </details>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        @if ($canEdit)
            <section class="pcg-card" aria-labelledby="new-heading">
                <div class="pcg-card__header"><h3 id="new-heading">Add a position</h3></div>
                <div class="pcg-card__body">
                    <form method="POST" action="{{ route('admin.positions.store') }}" class="pcg-form-grid">
                        @csrf
                        <div class="pcg-field"><label class="pcg-label" for="n-unit">Unit</label>
                            <select class="pcg-input" id="n-unit" name="org_unit_id" required>
                                <option value="">Choose</option>
                                @foreach ($units as $u)
                                    <option value="{{ $u->id }}" @selected((int) old('org_unit_id', $filters['unit']) === $u->id)>{{ str_repeat('· ', $u->depth ?? 0) }}{{ $u->code }} · {{ $u->name }}</option>
                                @endforeach
                            </select></div>
                        <div class="pcg-field"><label class="pcg-label" for="n-title">Title</label>
                            <input class="pcg-input" id="n-title" name="title" value="{{ old('title') }}" maxlength="150" required placeholder="e.g. Operations Officer"></div>
                        <div class="pcg-field"><label class="pcg-label" for="n-rank">Rank</label>
                            <select class="pcg-input" id="n-rank" name="rank_id">
                                <option value="">Any rank</option>
                                @foreach ($ranks as $r)
                                    <option value="{{ $r->id }}" @selected((int) old('rank_id') === $r->id)>{{ $r->code }} ({{ $r->classification === 'officer' ? 'officer' : 'non-officer' }})</option>
                                @endforeach
                            </select></div>
                        <div class="pcg-field"><label class="pcg-label" for="n-src">Authorized by</label>
                            <input class="pcg-input" id="n-src" name="source_reference" value="{{ old('source_reference') }}" maxlength="255" required placeholder="Table of organization or order no.">
                            <span class="pcg-help">Required: the document that authorizes this position.</span></div>
                        <div class="pcg-field"><label class="pcg-label" for="n-rem">Remarks</label>
                            <input class="pcg-input" id="n-rem" name="remarks" value="{{ old('remarks') }}" maxlength="2000"></div>
                        <div><button type="submit" class="pcg-btn pcg-btn--cta">Add position</button></div>
                    </form>
                </div>
            </section>
        @endif
    </div>
@endsection
