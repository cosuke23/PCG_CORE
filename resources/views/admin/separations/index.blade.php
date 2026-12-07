@extends('layouts.admin')

@section('title', 'Retirement and separation')

@section('content')
    @php
        $thisYear = (int) now('Asia/Manila')->year;
        $yearCount = $attrition['totals'][$thisYear] ?? 0;
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $yearCount === 1 ? '1 person' : $yearCount . ' people' }} left the service in {{ $thisYear }}</h2>
                <p>Retirements and separations are recorded on each person's record (Personnel, open the person, Record a separation) with the order that authorizes them. Recording one ends the current assignment and any position; a record made by mistake is reversed with a reason, never deleted.</p>
            </div>
        </div>

        <section class="pcg-card pcg-mb" aria-labelledby="attr-heading">
            <div class="pcg-card__header"><h3 id="attr-heading">Attrition by year and type</h3></div>
            <div class="pcg-table-wrap">
                <table class="pcg-table">
                    <thead><tr><th scope="col">Type</th>@foreach ($attrition['years'] as $y)<th scope="col" class="pcg-num">{{ $y }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($attrition['types'] as $key => $label)
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                @foreach ($attrition['years'] as $y)
                                    <td class="pcg-num">@if ($attrition['counts'][$y][$key])<a href="{{ route('admin.separations.index', ['year' => $y, 'type' => $key]) }}">{{ $attrition['counts'][$y][$key] }}</a>@else<span class="pcg-table__muted">0</span>@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                        <tr>
                            <th scope="row">Total</th>
                            @foreach ($attrition['years'] as $y)
                                <td class="pcg-num"><strong>{{ $attrition['totals'][$y] }}</strong></td>
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="pcg-card pcg-mb" aria-labelledby="up-heading">
            <div class="pcg-card__header"><h3 id="up-heading">Upcoming compulsory retirements</h3></div>
            <div class="pcg-card__body">
                @if ($upcoming === null)
                    <p class="pcg-empty">Not configured. Set <code>PCG_RETIREMENT_AGE</code> from the PCG directive to list the active personnel who reach the compulsory retirement age within {{ $monthsAhead }} months. The system does not assume an age.</p>
                @elseif ($upcoming->isEmpty())
                    <p class="pcg-empty">Nobody reaches the compulsory retirement age ({{ $retirementAge }}) within {{ $monthsAhead }} months.</p>
                @else
                    <p class="pcg-table__muted">Active personnel who reach age {{ $retirementAge }} within {{ $monthsAhead }} months, from the date of birth on their record.</p>
                @endif
            </div>
            @if ($upcoming && $upcoming->isNotEmpty())
                <table class="pcg-table">
                    <thead><tr><th scope="col">Member</th><th scope="col">Unit</th><th scope="col">Reaches {{ $retirementAge }} on</th></tr></thead>
                    <tbody>
                        @foreach ($upcoming as $p)
                            <tr>
                                <td><a href="{{ route('admin.personnel.show', $p->id) }}"><strong>{{ trim(($p->rank?->code ?? '') . ' ' . $p->full_name) }}</strong></a><br><span class="pcg-mono">{{ $p->serial_number }}</span></td>
                                <td>{{ $p->currentAssignment?->orgUnit?->code ?? '—' }}</td>
                                <td>{{ $p->retires_on->format('d M Y') }} @if ($p->overdue)<span class="pcg-badge pcg-badge--danger">Past</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <form method="GET" action="{{ route('admin.separations.index') }}" class="pcg-filters pcg-mb" role="search" data-pcg-no-busy>
            <div class="pcg-field"><label class="pcg-label" for="se-year">Year</label>
                <select class="pcg-input" id="se-year" name="year">
                    <option value="">All years</option>
                    @foreach (array_reverse($attrition['years']) as $y)
                        <option value="{{ $y }}" @selected((int) $filters['year'] === $y)>{{ $y }}</option>
                    @endforeach
                </select></div>
            <div class="pcg-field"><label class="pcg-label" for="se-type">Type</label>
                <select class="pcg-input" id="se-type" name="type">
                    <option value="">All types</option>
                    @foreach (\App\Support\Separations::TYPES as $k => $label)
                        <option value="{{ $k }}" @selected($filters['type'] === $k)>{{ $label }}</option>
                    @endforeach
                </select></div>
            <label class="pcg-check"><input type="checkbox" name="reversed" value="1" @checked($filters['reversed'])> Include reversed records</label>
            <div class="pcg-filters__actions"><button type="submit" class="pcg-btn pcg-btn--secondary">Show</button></div>
        </form>

        <section class="pcg-card" aria-labelledby="list-heading">
            <div class="pcg-card__header"><h3 id="list-heading">Records</h3><span class="pcg-table__muted">{{ $records->count() }} shown</span></div>
            @if ($records->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">No retirement or separation records match.</p></div>
            @else
                <table class="pcg-table">
                    <thead><tr><th scope="col">Member</th><th scope="col">Type</th><th scope="col">Effective</th><th scope="col">Unit left</th><th scope="col">Order</th>@if ($canEdit)<th scope="col">Correction</th>@endif</tr></thead>
                    <tbody>
                        @foreach ($records as $r)
                            <tr>
                                <td><a href="{{ route('admin.personnel.show', $r->personnel_id) }}"><strong>{{ trim(($r->rank_code ?? '') . ' ' . $r->full_name) }}</strong></a><br><span class="pcg-mono">{{ $r->serial_number }}</span></td>
                                <td>{{ \App\Support\Separations::TYPES[$r->type] ?? $r->type }}
                                    @if ($r->reversed_at)<br><span class="pcg-badge">Reversed</span> <span class="pcg-table__muted">{{ $r->reverse_reason }}</span>@endif</td>
                                <td class="lcr-nowrap">{{ \Illuminate\Support\Carbon::parse($r->effective_date)->format('d M Y') }}</td>
                                <td>{{ $r->unit_code ?? '—' }}</td>
                                <td>{{ $r->order_reference }}@if ($r->remarks)<span class="pcg-table__muted">{{ $r->remarks }}</span>@endif</td>
                                @if ($canEdit)
                                    <td>
                                        @unless ($r->reversed_at)
                                            <details class="pcg-disclosure">
                                                <summary class="pcg-btn pcg-btn--ghost pcg-btn--sm">Reverse</summary>
                                                <form method="POST" action="{{ route('admin.separations.reverse', $r->id) }}" class="pcg-stack">
                                                    @csrf
                                                    <div class="pcg-field"><label class="pcg-label" for="rv-{{ $r->id }}">Why it was a mistake</label>
                                                        <input class="pcg-input" id="rv-{{ $r->id }}" name="reverse_reason" maxlength="500" required></div>
                                                    <button type="submit" class="pcg-btn pcg-btn--secondary pcg-btn--sm" data-pcg-confirm="Reverse this record? The person becomes active again; their ended assignment stays in the history." data-pcg-confirm-ok="Reverse">Reverse record</button>
                                                </form>
                                            </details>
                                        @endunless
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
@endsection
