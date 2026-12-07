<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Daily time record · {{ $person->full_name }} · {{ $month->format('F Y') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/inter/inter.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/leave-print.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/attendance-dtr.css') }}">
</head>
<body>
    <div class="lp-tools">
        <a href="{{ $back }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back</a>
        <button type="button" data-on-click="pcg.print"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>
    </div>

    <main class="lp-sheet dtr-sheet">
        <header class="dtr-head">
            <p>Philippine Coast Guard</p>
            <h1>Daily time record</h1>
            <p class="dtr-name">{{ $person->full_name }}</p>
            <p>{{ $person->serial_number }} · {{ $person->currentAssignment?->orgUnit?->name ?? '' }}</p>
            <p>For the month of <strong>{{ $month->format('F Y') }}</strong> · Official hours {{ $hours[0] }}–{{ $hours[1] }}, {{ collect(config('pcg.attendance.work_days'))->sort()->map(fn ($d) => \Illuminate\Support\Carbon::create(2024, 1, $d)->format('l'))->implode(', ') }}</p>
        </header>

        <table class="dtr-table">
            <thead>
                <tr><th rowspan="2" scope="col">Day</th><th colspan="2" scope="colgroup">Morning</th><th colspan="2" scope="colgroup">Afternoon</th><th colspan="2" scope="colgroup">Late / undertime</th></tr>
                <tr><th scope="col">Arrival</th><th scope="col">Departure</th><th scope="col">Arrival</th><th scope="col">Departure</th><th scope="col">Hours</th><th scope="col">Minutes</th></tr>
            </thead>
            <tbody>
                @foreach ($days as $d)
                    @php
                        $ins = collect($d->punches)->map(fn ($p) => substr($p->punched_at, 11, 5));
                        // four boxes like the paper form: first punch, the punches around noon, last punch
                        $am = $d->in; $pmOut = $d->out;
                        $mid = $ins->filter(fn ($t) => $t !== $am && $t !== $pmOut)->values();
                        $amOut = $mid[0] ?? ''; $pmIn = $mid[1] ?? '';
                        $short = $d->late + $d->undertime;
                        $label = in_array($d->status, ['on_leave', 'holiday', 'rest_day'], true) && !$d->in ? \App\Support\Attendance::STATUSES[$d->status] : null;
                    @endphp
                    <tr class="{{ $d->working_day ? '' : 'is-off' }}">
                        <td>{{ (int) substr($d->date, 8, 2) }}</td>
                        @if ($label)
                            <td colspan="4" class="dtr-label">{{ $label }}</td>
                        @else
                            <td>{{ $am }}</td><td>{{ $amOut }}</td><td>{{ $pmIn }}</td><td>{{ $pmOut }}</td>
                        @endif
                        <td>{{ $short ? intdiv($short, 60) : '' }}</td><td>{{ $short ? $short % 60 : '' }}</td>
                    </tr>
                @endforeach
                <tr class="dtr-total"><td colspan="5">Total</td>
                    @php($all = $totals['late_minutes'] + $totals['undertime_minutes'])
                    <td>{{ intdiv($all, 60) }}</td><td>{{ $all % 60 }}</td></tr>
            </tbody>
        </table>

        <p class="dtr-cert">I certify on my honor that the above is a true and correct report of the hours of work performed, record of which was made daily at the time of arrival and departure from office.</p>
        <section class="lp-signs">
            <div><span class="lp-line"></span>{{ $person->full_name }}<small>Employee</small></div>
            <div><span class="lp-line"></span>&nbsp;<small>In charge (verified as to the prescribed office hours)</small></div>
        </section>
        <footer class="lp-foot">Printed {{ $printedAt->format('F j, Y g:i A') }} from PCG HRMIS. Times are from the office time clock and HR entries; voided punches are not shown.</footer>
    </main>
    <script src="{{ \App\Support\Asset::v('js/pcg-ui.js') }}" nonce="{{ $cspNonce ?? '' }}"></script>
</body>
</html>
