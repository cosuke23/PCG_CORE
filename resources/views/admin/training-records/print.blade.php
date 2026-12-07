<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Attendance sheet · {{ $s->title }} · PCG HRMIS</title>
    <link rel="stylesheet" href="{{ asset('vendor/inter/inter.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/leave-print.css') }}">
</head>
<body>
    <div class="lp-tools">
        <a href="{{ route('admin.training-records.show', $s->id) }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back</a>
        <button type="button" data-on-click="pcg.print"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>
    </div>
    <main class="lp-sheet">
        <header class="lp-head">
            <img src="{{ asset('images/brand/pcg-logo.webp') }}" alt="" width="64" height="64">
            <div>
                <p>Republic of the Philippines · Department of Transportation</p>
                <h1>Philippine Coast Guard</h1>
                <p>Marine Environmental Protection Command</p>
            </div>
            <img src="{{ asset('images/brand/mepcom-logo.webp') }}" alt="" width="64" height="64">
        </header>
        <h2 class="lp-title">HRMIS training attendance sheet</h2>
        <p class="lp-ref">{{ $s->title }} · {{ \Illuminate\Support\Carbon::parse($s->session_date)->format('F j, Y') }}@if ($s->start_time) · {{ $s->start_time }}@if ($s->end_time)–{{ $s->end_time }}@endif @endif</p>
        <section class="lp-grid">
            <div><span>Audience</span><strong>{{ \App\Support\SystemTraining::AUDIENCES[$s->audience] ?? $s->audience }}</strong></div>
            <div><span>Unit</span><strong>{{ $unit?->code ?? 'All units' }}</strong></div>
            <div><span>Venue</span><strong>{{ $s->venue ?: '—' }}</strong></div>
            <div><span>Trainer</span><strong>{{ $s->trainer ?: '—' }}</strong></div>
        </section>
        <table class="lp-table">
            <thead><tr><th>#</th><th>Rank and name</th><th>Serial number</th><th>Unit</th><th>Signature</th></tr></thead>
            <tbody>
                @foreach ($people as $i => $p)
                    <tr><td>{{ $i + 1 }}</td><td>{{ trim(($p->rank ?? '') . ' ' . $p->participant_name) }}</td><td>{{ $p->serial_number ?? '' }}</td><td>{{ $p->unit ?? '' }}</td><td class="lp-sign"></td></tr>
                @endforeach
                @for ($i = $people->count(); $i < max(15, $people->count() + 5); $i++)
                    <tr><td>{{ $i + 1 }}</td><td></td><td></td><td></td><td class="lp-sign"></td></tr>
                @endfor
            </tbody>
        </table>
        <p class="lp-ref">Trainer's signature: ______________________ &nbsp; Date: ______________</p>
    </main>
    <script src="{{ \App\Support\Asset::v('js/pcg-ui.js') }}" nonce="{{ $cspNonce ?? '' }}"></script>
</body>
</html>
