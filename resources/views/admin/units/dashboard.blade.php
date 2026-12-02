@extends('layouts.admin')

@section('title', $unit->code . ' dashboard')

@section('content')
    @php
        $label = fn ($type, $status) => config("pcg_units.case_types.$type.statuses.$status", $status);
        $canProcess = in_array('processor', $roles, true);
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $counts['open'] === 1 ? '1 open case' : number_format($counts['open']) . ' open cases' }} in {{ $unit->code }}{{ $pending->count() ? ', ' . $pending->count() . ' waiting for you' : '' }}</h2>
                <p>{{ $unit->name }}{{ $unit->official_name && $unit->official_name !== $unit->name ? ' (' . $unit->official_name . ')' : '' }}. {{ $unit->responsibility }}</p>
                <p class="pcg-help">Your roles here: {{ $roles ? implode(', ', $roles) : 'none (oversight, read-only)' }}.</p>
            </div>
            <div class="pcg-actions">
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.units.cases', $unit->code) }}">All cases</a>
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.units.handoffs', $unit->code) }}">Handoffs</a>
                <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.guide', $unit->code) }}"><i class="fa-solid fa-circle-question" aria-hidden="true"></i> How this unit works</a>
            </div>
        </div>

        @if ($samePerson)
            <div class="pcg-alert pcg-alert--warning" role="status">
                <strong>{{ count($samePerson) }} {{ count($samePerson) === 1 ? 'step needs' : 'steps need' }} a second staff member in {{ $unit->code }}.</strong> The person who prepares a case cannot also approve or record it, so with the current staff these steps stay blocked: {{ implode('; ', array_slice($samePerson, 0, 4)) }}{{ count($samePerson) > 4 ? '; and ' . (count($samePerson) - 4) . ' more' : '' }}. A super admin adds staff on Units, staff and policies. <a href="{{ route('admin.units.guide', $unit->code) }}#separation">Why?</a>
            </div>
        @endif
        @if ($blocked)
            <div class="pcg-alert pcg-alert--warning" role="status">
                <strong>Configuration needed:</strong> no staff member holds {{ implode(', ', $blocked) }} in {{ $unit->code }}. Steps that need these roles are blocked until a super admin assigns them; nobody is given approval authority automatically.
            </div>
        @endif

        <div class="pcg-stats">
            <div class="pcg-stat"><span class="pcg-stat__label">Open</span><span class="pcg-stat__value">{{ number_format($counts['open']) }}</span><span class="pcg-stat__hint">not yet closed or decided</span></div>
            <div class="pcg-stat {{ $pending->count() ? 'pcg-stat--warning' : '' }}"><span class="pcg-stat__label">Waiting for you</span><span class="pcg-stat__value">{{ number_format($pending->count()) }}</span><span class="pcg-stat__hint">steps your roles can take</span></div>
            <div class="pcg-stat {{ $counts['returned'] ? 'pcg-stat--warning' : '' }}"><span class="pcg-stat__label">Returned</span><span class="pcg-stat__value">{{ number_format($counts['returned']) }}</span><span class="pcg-stat__hint">returned for completion</span></div>
            <div class="pcg-stat {{ $counts['aging'] ? 'pcg-stat--danger' : '' }}"><span class="pcg-stat__label">Aging</span><span class="pcg-stat__value">{{ number_format($counts['aging']) }}</span><span class="pcg-stat__hint">no change for {{ config('pcg_units.aging_days') }}+ days</span></div>
            <div class="pcg-stat"><span class="pcg-stat__label">Assigned to you</span><span class="pcg-stat__value">{{ number_format($counts['mine']) }}</span><span class="pcg-stat__hint">open cases</span></div>
        </div>

        @if ($canProcess && $types)
            <section class="pcg-card pcg-mt" aria-labelledby="new-h">
                <div class="pcg-card__header"><h3 id="new-h">Start a case</h3></div>
                <div class="pcg-card__body pcg-actions">
                    @foreach ($types as $key => $t)
                        <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.units.create', [$unit->code, 'type' => $key]) }}"><i class="fa-solid fa-plus" aria-hidden="true"></i> {{ \App\Support\Units\UnitCases::newLabel($t['label']) }}</a>
                    @endforeach
                    @if ($unit->code === 'HRPC')
                        <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.cycles', 'HRPC') }}">Recruitment cycles</a>
                    @elseif ($unit->code === 'PMC')
                        <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.leave', 'PMC') }}">Leave monitoring</a>
                    @elseif ($unit->code === 'GAD')
                        <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.report', 'GAD') }}">Aggregate report</a>
                    @endif
                </div>
                @if ($unit->code === 'CMC')
                    <form method="GET" action="{{ route('admin.units.career.search', 'CMC') }}" class="pcg-card__body pcg-inline-form" data-pcg-no-busy>
                        <label class="pcg-label" for="cmc-serial">Career profile by serial number</label>
                        <input class="pcg-input pcg-input--sm" id="cmc-serial" name="serial_number" maxlength="100" required>
                        <button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit">Open career profile</button>
                    </form>
                @endif
            </section>
        @endif

        @if ($unit->code === 'HRPC')
            <nav class="pcg-tabs pcg-mt" aria-label="Recruitment views">
                <a href="{{ route('admin.units.cases', ['HRPC', 'type' => 'hrpc_application', 'category' => 'officer']) }}">Officer Recruitment</a>
                <a href="{{ route('admin.units.cases', ['HRPC', 'type' => 'hrpc_application', 'category' => 'non_officer']) }}">Non-Officer Recruitment</a>
                <a href="{{ route('admin.units.cases', ['HRPC', 'type' => 'hrpc_application', 'scheme' => 'special_enlistment']) }}">Special Enlistment</a>
                <a href="{{ route('admin.units.cases', ['HRPC', 'type' => 'hrpc_application', 'scheme' => 'lateral_entry']) }}">Lateral Entry</a>
            </nav>
        @endif

        <div class="pcg-grid pcg-grid--even pcg-mt">
            <section class="pcg-card" aria-labelledby="wait-h">
                <div class="pcg-card__header"><h3 id="wait-h">Waiting for your action</h3></div>
                @if ($pending->isEmpty())
                    <p class="pcg-empty">Nothing waits for your roles right now.</p>
                @else
                    <ul class="pcg-list">
                        @foreach ($pending as $c)
                            <li><a href="{{ route('admin.units.case', [$unit->code, $c->id]) }}"><strong class="pcg-mono">{{ $c->reference_no }}</strong></a>
                                {{ $c->restricted ? 'Restricted case' : $c->title }} · <span class="pcg-badge">{{ $label($c->case_type, $c->status) }}</span>
                                <span class="pcg-table__muted">since {{ \Illuminate\Support\Carbon::parse($c->updated_at)->timezone('Asia/Manila')->format('M j, Y') }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="pcg-card" aria-labelledby="sched-h">
                <div class="pcg-card__header"><h3 id="sched-h">Scheduled in the next 30 days</h3></div>
                @if ($scheduled->isEmpty())
                    <p class="pcg-empty">No screening, deadline or planned date in the next 30 days.</p>
                @else
                    <ul class="pcg-list">
                        @foreach ($scheduled as $s)
                            <li><a href="{{ route('admin.units.case', [$unit->code, $s->id]) }}" class="pcg-mono">{{ $s->reference_no }}</a> · {{ $s->when->timezone('Asia/Manila')->format('M j, Y') }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <div class="pcg-grid pcg-grid--even pcg-mt">
            <section class="pcg-card" aria-labelledby="status-h">
                <div class="pcg-card__header"><h3 id="status-h">Cases by stage</h3></div>
                @if ($byStatus->isEmpty())
                    <p class="pcg-empty">No case yet.</p>
                @else
                    <div class="pcg-table-wrap"><table class="pcg-table">
                        <thead><tr><th scope="col">Type</th><th scope="col">Stage</th><th scope="col" class="pcg-nowrap">Cases</th></tr></thead>
                        <tbody>
                            @foreach ($byStatus as $r)
                                <tr><td>{{ config("pcg_units.case_types.{$r->case_type}.label", $r->case_type) }}</td>
                                    <td><a href="{{ route('admin.units.cases', [$unit->code, 'type' => $r->case_type, 'status' => $r->status]) }}">{{ $label($r->case_type, $r->status) }}</a></td>
                                    <td class="pcg-num">{{ number_format($r->n) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </section>

            <section class="pcg-card" aria-labelledby="notes-h">
                <div class="pcg-card__header"><h3 id="notes-h">Notifications and handoffs</h3></div>
                @if ($notifications->isEmpty() && $incoming->isEmpty())
                    <p class="pcg-empty">Nothing new.</p>
                @else
                    <ul class="pcg-list">
                        @foreach ($incoming as $h)
                            <li><span class="pcg-badge pcg-badge--info">Handoff</span> from {{ $h->from_unit }}: {{ \App\Support\Units\UnitHandoffs::PURPOSES[$h->purpose] ?? $h->purpose }} ({{ $h->status }})</li>
                        @endforeach
                        @foreach ($notifications as $n)
                            <li>{{ $n->message }} <span class="pcg-table__muted">{{ \Illuminate\Support\Carbon::parse($n->created_at)->timezone('Asia/Manila')->format('M j, g:i A') }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <section class="pcg-card pcg-mt" aria-labelledby="pol-h">
            <div class="pcg-card__header"><h3 id="pol-h">Policy rules for {{ $unit->code }}</h3></div>
            @if ($policies->isEmpty())
                <p class="pcg-empty">No rule is registered yet.</p>
            @else
                <div class="pcg-table-wrap"><table class="pcg-table">
                    <thead><tr><th scope="col">Rule</th><th scope="col">Status</th><th scope="col">What is missing</th></tr></thead>
                    <tbody>
                        @foreach ($policies as $p)
                            <tr><td><strong>{{ $p->title }}</strong><span class="pcg-table__muted pcg-mono">{{ $p->rule_key }} v{{ $p->version }}</span></td>
                                <td><span class="pcg-badge pcg-badge--{{ $p->status === 'active' ? 'success' : 'warning' }}">{{ $p->status === 'active' ? 'Active from ' . $p->effective_from : 'Inactive: policy confirmation required' }}</span></td>
                                <td>{{ $p->status === 'active' ? 'Owner: ' . $p->owner : $p->missing }}</td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
    </div>
@endsection
