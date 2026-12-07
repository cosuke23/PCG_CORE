@extends('layouts.admin')

@section('title', 'NUP attendance')

@section('content')
    @php
        $isToday = $date->toDateString() === \App\Support\Attendance::now()->toDateString();
        $present = ($counts['present'] ?? 0) + ($counts['late'] ?? 0);
        $badge = ['present' => 'pcg-badge--success', 'late' => 'pcg-badge--warning', 'incomplete' => 'pcg-badge--warning', 'absent' => 'pcg-badge--danger', 'on_leave' => 'pcg-badge--info'];
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                @if ($enrolledTotal === 0)
                    <h2>Nobody is enrolled for attendance yet</h2>
                    <p>Enrol the Non-Uniformed Personnel (NUP) with the user number each has on the office time clock, then import the time clock's log or let it send punches through the API.</p>
                @else
                    <h2>{{ $present }} of {{ $rows->count() }} NUP {{ $isToday ? 'have timed in today' : 'were present on ' . $date->format('F j, Y') }}</h2>
                    <p>Office hours {{ $hours[0] }}–{{ $hours[1] }} (defaults until the PCG directive is supplied). Days on approved leave, rest days and holidays are not counted as absences.</p>
                @endif
            </div>
            <div class="pcg-actions">
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.attendance.report') }}"><i class="fa-solid fa-table" aria-hidden="true"></i> Attendance report</a>
                @if ($canManage)
                    <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.attendance.import') }}"><i class="fa-solid fa-file-import" aria-hidden="true"></i> Import time clock log</a>
                    <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.attendance.setup') }}"><i class="fa-solid fa-gear" aria-hidden="true"></i> Enrolment and time clocks</a>
                @endif
            </div>
        </div>

        <form method="GET" action="{{ route('admin.attendance.index') }}" class="pcg-filters pcg-mb" role="search" data-pcg-no-busy>
            <div class="pcg-field"><label class="pcg-label" for="at-date">Day</label>
                <input class="pcg-input" type="date" id="at-date" name="date" value="{{ $date->toDateString() }}"></div>
            <div class="pcg-field"><label class="pcg-label" for="at-unit">Unit</label>
                <select class="pcg-input" id="at-unit" name="unit">
                    <option value="">All in my scope</option>
                    @foreach ($units as $u)<option value="{{ $u->id }}" @selected($unit === $u->id)>{{ str_repeat('· ', $u->depth ?? 0) }}{{ $u->code }}</option>@endforeach
                </select></div>
            <div class="pcg-filters__actions"><button type="submit" class="pcg-btn pcg-btn--secondary">Show</button></div>
        </form>

        <div class="pcg-stats pcg-mb">
            <div class="pcg-stat pcg-stat--success"><span class="pcg-stat__label">Present</span><span class="pcg-stat__value">{{ $present }}</span><span class="pcg-stat__hint">{{ $counts['late'] ?? 0 }} late</span></div>
            <div class="pcg-stat {{ ($counts['absent'] ?? 0) ? 'pcg-stat--warning' : '' }}"><span class="pcg-stat__label">Absent</span><span class="pcg-stat__value">{{ $counts['absent'] ?? 0 }}</span><span class="pcg-stat__hint">no punch, no leave</span></div>
            <div class="pcg-stat"><span class="pcg-stat__label">On leave</span><span class="pcg-stat__value">{{ $counts['on_leave'] ?? 0 }}</span><span class="pcg-stat__hint">approved leave</span></div>
            <div class="pcg-stat"><span class="pcg-stat__label">One punch only</span><span class="pcg-stat__value">{{ $counts['incomplete'] ?? 0 }}</span><span class="pcg-stat__hint">time in without time out</span></div>
        </div>

        <section class="pcg-card" aria-labelledby="at-list">
            <div class="pcg-card__header"><h3 id="at-list">{{ $date->format('l, F j, Y') }}</h3></div>
            @if ($rows->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">Nobody enrolled in this unit.</p></div>
            @else
                <table class="pcg-table">
                    <thead><tr><th scope="col">Name</th><th scope="col">Unit</th><th scope="col" class="pcg-num">Time in</th><th scope="col" class="pcg-num">Time out</th><th scope="col" class="pcg-num">Late</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $r)
                            <tr>
                                <td><a href="{{ route('admin.attendance.person', ['personnel' => $r->person->id, 'month' => $date->format('Y-m')]) }}"><strong>{{ $r->person->full_name }}</strong></a><br><span class="pcg-mono">{{ $r->person->serial_number }}</span></td>
                                <td>{{ $r->person->currentAssignment?->orgUnit?->code ?? '—' }}</td>
                                <td class="pcg-num">{{ $r->day->in ?? '—' }}</td>
                                <td class="pcg-num">{{ $r->day->out ?? '—' }}</td>
                                <td class="pcg-num">{{ $r->day->late ? $r->day->late . ' min' : '—' }}</td>
                                <td><span class="pcg-badge {{ $badge[$r->day->status] ?? '' }}">{{ \App\Support\Attendance::STATUSES[$r->day->status] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
@endsection
