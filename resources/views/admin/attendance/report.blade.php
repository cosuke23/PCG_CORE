@extends('layouts.admin')

@section('title', 'NUP attendance report')

@section('content')
    @php
        $absent = $rows->sum(fn ($r) => $r->t['absent']);
        $late = $rows->sum(fn ($r) => $r->t['late']);
        $query = array_filter(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'unit' => $unit]);
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $absent === 1 ? '1 absence' : number_format($absent) . ' absences' }} and {{ $late === 1 ? '1 late arrival' : number_format($late) . ' late arrivals' }} from {{ $from->format('M j') }} to {{ $to->format('M j, Y') }}</h2>
                <p>Working days exclude rest days, holidays and days before each person was enrolled. Late and undertime use the office hours in the settings (defaults until the PCG directive). Up to {{ $maxDays }} days at a time.</p>
            </div>
            <div class="pcg-actions">
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.attendance.export', $query) }}"><i class="fa-solid fa-file-csv" aria-hidden="true"></i> Download CSV</a>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.attendance.report') }}" class="pcg-filters pcg-mb" role="search" data-pcg-no-busy>
            <div class="pcg-field"><label class="pcg-label" for="ar-from">From</label><input class="pcg-input" type="date" id="ar-from" name="from" value="{{ $from->toDateString() }}"></div>
            <div class="pcg-field"><label class="pcg-label" for="ar-to">To</label><input class="pcg-input" type="date" id="ar-to" name="to" value="{{ $to->toDateString() }}"></div>
            <div class="pcg-field"><label class="pcg-label" for="ar-unit">Unit</label>
                <select class="pcg-input" id="ar-unit" name="unit">
                    <option value="">All in my scope</option>
                    @foreach ($units as $u)<option value="{{ $u->id }}" @selected($unit === $u->id)>{{ str_repeat('· ', $u->depth ?? 0) }}{{ $u->code }}</option>@endforeach
                </select></div>
            <div class="pcg-filters__actions"><button type="submit" class="pcg-btn pcg-btn--secondary">Show</button></div>
        </form>

        <section class="pcg-card" aria-labelledby="ar-list">
            <div class="pcg-card__header"><h3 id="ar-list">Absence and attendance by person</h3></div>
            @if ($rows->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">Nobody enrolled in this unit.</p></div>
            @else
                <table class="pcg-table">
                    <thead><tr><th scope="col">Name</th><th scope="col">Unit</th><th scope="col" class="pcg-num">Working days</th><th scope="col" class="pcg-num">Present</th><th scope="col" class="pcg-num">Absent</th><th scope="col" class="pcg-num">On leave</th><th scope="col" class="pcg-num">Late</th><th scope="col" class="pcg-num">Undertime</th><th scope="col" class="pcg-num">One punch</th><th scope="col" class="pcg-num">Hours worked</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $r)
                            @php($t = $r->t)
                            <tr>
                                <td><a href="{{ route('admin.attendance.person', ['personnel' => $r->person->id, 'month' => $from->format('Y-m')]) }}"><strong>{{ $r->person->full_name }}</strong></a><br><span class="pcg-mono">{{ $r->person->serial_number }}</span></td>
                                <td>{{ $r->person->currentAssignment?->orgUnit?->code ?? '—' }}</td>
                                <td class="pcg-num">{{ $t['working_days'] }}</td>
                                <td class="pcg-num">{{ $t['present'] }}</td>
                                <td class="pcg-num">@if ($t['absent'])<span class="pcg-badge pcg-badge--danger">{{ $t['absent'] }}</span>@else 0 @endif</td>
                                <td class="pcg-num">{{ $t['on_leave'] }}</td>
                                <td class="pcg-num">{{ $t['late'] ? $t['late'] . '× · ' . \App\Support\Attendance::minutes($t['late_minutes']) : '—' }}</td>
                                <td class="pcg-num">{{ \App\Support\Attendance::minutes($t['undertime_minutes']) }}</td>
                                <td class="pcg-num">{{ $t['incomplete'] ?: '—' }}</td>
                                <td class="pcg-num">{{ \App\Support\Attendance::minutes($t['worked_minutes']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
@endsection
