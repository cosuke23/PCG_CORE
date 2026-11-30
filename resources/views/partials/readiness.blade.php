{{-- Manpower readiness table and the people away (App\Support\Readiness).
     Params: $units, $people, $everyone, $totals, $day, $unit, $units list ($unitList), $action, $showUnitFilter,
     $show (null|all|available|leave|deployed|training), $unitLocked, $personnelIds (admin: serial => personnel id).
     Every tile and unit-row number opens the list of those people (owner request 2026-11-30). --}}
@php
    $isToday = $day->isSameDay(\App\Support\LeaveCalendar::today());
    $show = $show ?? null;
    $everyone = $everyone ?? $people;
    $personnelIds = $personnelIds ?? [];
    $rdLink = function (string $state, ?string $forUnit = null) use ($action, $day, $unit, $unitLocked) {
        $u = ($unitLocked ?? false) ? null : ($forUnit ?? ($unit !== '' ? $unit : null));
        return $action . '?' . http_build_query(array_filter(['date' => $day->toDateString(), 'unit' => $u, 'show' => $state])) . '#rd-list';
    };
    $stateLabel = ['all' => 'in the strength', 'available' => 'available', 'leave' => 'on leave', 'deployed' => 'deployed', 'training' => 'in training'];
    $badge = ['available' => ['success', 'Available'], 'leave' => ['warning', 'Leave'], 'deployed' => ['info', 'Deployed'], 'training' => ['info', 'Training']];
@endphp
<form method="GET" action="{{ $action }}" class="lc-filter pcg-mb" data-pcg-no-busy>
    <label class="pcg-label" for="rd-date">Day</label>
    <input class="pcg-input pcg-input--sm" type="date" id="rd-date" name="date" value="{{ $day->toDateString() }}">
    @if ($showUnitFilter)
        <label class="pcg-label" for="rd-unit">Unit</label>
        <select class="pcg-input pcg-input--sm" id="rd-unit" name="unit">
            <option value="">All units</option>
            @foreach ($unitList as $u)
                <option value="{{ $u }}" @selected(strcasecmp($unit, $u) === 0)>{{ $u }}</option>
            @endforeach
        </select>
    @endif
    <button type="submit" class="pcg-btn pcg-btn--secondary pcg-btn--sm">Show</button>
</form>

<ul class="lcr-cards pcg-mb">
    @foreach ([
        ['all', 'Strength', number_format($totals['strength']), 'approved members'],
        ['available', 'Available', number_format($totals['available']), $totals['percent'] . '% of strength'],
        ['leave', 'On leave', number_format($totals['leave']), 'approved leave'],
        ['deployed', 'Deployed', number_format($totals['deployed'] ?? 0), 'sea duty and deployments'],
        ['training', 'In training', number_format($totals['training']), 'MEPTDI classes'],
    ] as [$key, $label, $value, $unitText])
        <li>
            <a class="lcr-card lcr-card--link {{ $show === $key ? 'is-current' : '' }}" href="{{ $rdLink($key) }}" @if ($show === $key) aria-current="true" @endif>
                <span class="lcr-card__label">{{ $label }}</span><strong class="lcr-card__value">{{ $value }}</strong><span class="lcr-card__unit">{{ $unitText }}</span>
                <span class="lcr-card__more">See who <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
            </a>
        </li>
    @endforeach
</ul>

<section class="pcg-card pcg-mb" aria-labelledby="rd-units">
    <div class="pcg-card__header"><h3 id="rd-units">By unit, {{ $isToday ? 'today' : $day->format('F j, Y') }}</h3></div>
    @if ($units->isEmpty())
        <p class="pcg-empty">No approved members found.</p>
    @else
        <table class="pcg-table">
            <thead><tr><th scope="col">Unit</th><th scope="col" class="lcr-num">Strength</th><th scope="col" class="lcr-num">Deployed</th><th scope="col" class="lcr-num">On leave</th><th scope="col" class="lcr-num">In training</th><th scope="col" class="lcr-num">Available</th><th scope="col">Readiness</th></tr></thead>
            <tbody>
                @foreach ($units as $r)
                    <tr>
                        <td><a class="rd-link" href="{{ $rdLink('all', $r->unit) }}"><strong>{{ $r->unit }}</strong></a></td>
                        <td class="lcr-num"><a class="rd-link" href="{{ $rdLink('all', $r->unit) }}" aria-label="{{ $r->strength }} in {{ $r->unit }}: see who">{{ $r->strength }}</a></td>
                        <td class="lcr-num"><a class="rd-link" href="{{ $rdLink('deployed', $r->unit) }}" aria-label="{{ $r->deployed ?? 0 }} deployed in {{ $r->unit }}: see who">{{ $r->deployed ?? 0 }}</a></td>
                        <td class="lcr-num"><a class="rd-link" href="{{ $rdLink('leave', $r->unit) }}" aria-label="{{ $r->leave }} on leave in {{ $r->unit }}: see who">{{ $r->leave }}</a></td>
                        <td class="lcr-num"><a class="rd-link" href="{{ $rdLink('training', $r->unit) }}" aria-label="{{ $r->training }} in training in {{ $r->unit }}: see who">{{ $r->training }}</a></td>
                        <td class="lcr-num"><a class="rd-link" href="{{ $rdLink('available', $r->unit) }}" aria-label="{{ $r->available }} available in {{ $r->unit }}: see who"><strong>{{ $r->available }}</strong></a></td>
                        <td><span class="rd-bar {{ $r->percent < 70 ? 'is-low' : '' }}" style="--rd: {{ $r->percent }}%"><span>{{ $r->percent }}%</span></span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>

@if ($show)
    @php $list = $show === 'all' ? $everyone : $everyone->where('state', $show)->values(); @endphp
    <section class="pcg-card" id="rd-list" aria-labelledby="rd-list-title">
        <div class="pcg-card__header rd-list-head">
            <h3 id="rd-list-title">{{ $list->count() === 1 ? '1 member is' : $list->count() . ' members are' }} {{ $stateLabel[$show] }}{{ $unit !== '' ? ' in ' . $unit : '' }} {{ $isToday ? 'today' : 'on ' . $day->format('F j') }}</h3>
            <a class="pcg-btn pcg-btn--secondary pcg-btn--sm" href="{{ $action . '?' . http_build_query(array_filter(['date' => $day->toDateString(), 'unit' => ($unitLocked ?? false) ? null : ($unit !== '' ? $unit : null)])) }}">Show who is away</a>
        </div>
        @if ($list->isEmpty())
            <p class="pcg-empty">Nobody {{ $stateLabel[$show] }} on this day.</p>
        @else
            <table class="pcg-table">
                <thead><tr><th scope="col">Member</th><th scope="col">Unit</th><th scope="col">Status</th><th scope="col">Until</th></tr></thead>
                <tbody>
                    @foreach ($list as $p)
                        @php $pid = $personnelIds[\App\Models\Personnel::normalizeSerial($p->serial)] ?? null; @endphp
                        <tr>
                            <td>
                                @if ($pid)
                                    <a class="rd-link" href="{{ route('admin.personnel.show', $pid) }}"><strong>{{ trim(($p->rank ?? '') . ' ' . $p->name) }}</strong></a>
                                @else
                                    <strong>{{ trim(($p->rank ?? '') . ' ' . $p->name) }}</strong>
                                @endif
                                <span class="lc-muted pcg-mono">{{ $p->serial }}</span>
                            </td>
                            <td>{{ $p->unit }}</td>
                            <td><span class="pcg-badge pcg-badge--{{ $badge[$p->state][0] }}">{{ $badge[$p->state][1] }}</span> {{ $p->detail }}</td>
                            <td class="lcr-nowrap">{{ $p->until ? \Illuminate\Support\Carbon::parse($p->until)->format('M j, Y') : ($p->state === 'deployed' ? 'ongoing' : '—') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@else
<section class="pcg-card" id="rd-list" aria-labelledby="rd-away">
    <div class="pcg-card__header"><h3 id="rd-away">{{ $people->count() === 1 ? '1 member is' : $people->count() . ' members are' }} away {{ $isToday ? 'today' : 'on ' . $day->format('F j') }}</h3></div>
    @if ($people->isEmpty())
        <p class="pcg-empty">Everyone is available. Select a number above to see who.</p>
    @else
        <table class="pcg-table">
            <thead><tr><th scope="col">Member</th><th scope="col">Unit</th><th scope="col">Away for</th><th scope="col">Until</th></tr></thead>
            <tbody>
                @foreach ($people as $p)
                    @php $pid = $personnelIds[\App\Models\Personnel::normalizeSerial($p->serial)] ?? null; @endphp
                    <tr>
                        <td>
                            @if ($pid)
                                <a class="rd-link" href="{{ route('admin.personnel.show', $pid) }}"><strong>{{ trim(($p->rank ?? '') . ' ' . $p->name) }}</strong></a>
                            @else
                                <strong>{{ trim(($p->rank ?? '') . ' ' . $p->name) }}</strong>
                            @endif
                            <span class="lc-muted pcg-mono">{{ $p->serial }}</span>
                        </td>
                        <td>{{ $p->unit }}</td>
                        <td><span class="pcg-badge pcg-badge--{{ ['leave' => 'warning', 'deployed' => 'success'][$p->state] ?? 'info' }}">{{ ['leave' => 'Leave', 'deployed' => 'Deployed'][$p->state] ?? 'Training' }}</span> {{ $p->detail }}</td>
                        <td class="lcr-nowrap">{{ $p->until ? \Illuminate\Support\Carbon::parse($p->until)->format('M j, Y') : ($p->state === 'deployed' ? 'ongoing' : '—') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
@endif
