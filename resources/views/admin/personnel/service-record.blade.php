<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Service record · {{ $person->serial_number }} · PCG HRMIS</title>
    <link rel="stylesheet" href="{{ asset('vendor/inter/inter.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/leave-print.css') }}">
</head>
<body>
    @php($fmt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('M j, Y') : '—')
    <div class="lp-tools">
        <a href="{{ route('admin.personnel.show', $person->id) }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back</a>
        <span>
            <a href="{{ route('admin.personnel.service-record', [$person->id, 'format' => 'csv']) }}"><i class="fa-solid fa-file-csv" aria-hidden="true"></i> CSV</a>
            <button type="button" data-on-click="pcg.print"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>
        </span>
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
        <h2 class="lp-title">Service record</h2>
        <p class="lp-ref">From the HRMIS records as of {{ $generated_at->format('F j, Y g:i A') }} (Manila). Not an official certificate.</p>
        <section class="lp-grid">
            <div><span>Name</span><strong>{{ $person->rank?->code }} {{ $person->full_name }}</strong></div>
            <div><span>Serial number</span><strong>{{ $person->serial_number }}</strong></div>
            <div><span>Present rank</span><strong>{{ $person->rank?->name ?? $person->rank?->code ?? '—' }}@if ($person->rank_date) (since {{ $fmt($person->rank_date) }})@endif</strong></div>
            <div><span>Status</span><strong>{{ \App\Models\Personnel::statusLabel($person->service_status) }}</strong></div>
            <div><span>Entered the service</span><strong>{{ $fmt($person->date_entered_service) }}@if ($years_in_service !== null) ({{ $years_in_service }} {{ $years_in_service === 1 ? 'year' : 'years' }})@endif</strong></div>
            <div><span>Present unit</span><strong>{{ $current ? $current->orgUnit->code . ($current->position ? ' — ' . $current->position : '') : 'None' }}</strong></div>
        </section>

        <h3 class="lp-sub">Chronology</h3>
        <table class="lp-table lp-table--record lp-table--dates">
            <thead><tr><th>Date</th><th>Event</th><th>Details</th><th>Order / reference</th></tr></thead>
            <tbody>
                @forelse ($timeline as $e)
                    <tr><td>{{ $fmt($e['date']) }}</td><td>{{ $e['kind'] }}</td><td>{{ $e['text'] }}</td><td>{{ $e['ref'] ?? '' }}</td></tr>
                @empty
                    <tr><td colspan="4">No dated events are recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>

        <h3 class="lp-sub">Assignments</h3>
        <table class="lp-table lp-table--record">
            <thead><tr><th>Unit</th><th>Position</th><th>From</th><th>To</th><th>Order</th></tr></thead>
            <tbody>
                @forelse ($assignments as $a)
                    <tr><td>{{ $a->orgUnit->code ?? '?' }}@if ($a->orgUnit?->parent) <small>({{ $a->orgUnit->parent->code }})</small>@endif</td><td>{{ $a->position ?? '' }}</td><td>{{ $fmt($a->start_date) }}</td><td>{{ $a->end_date ? $fmt($a->end_date) : 'Present' }}</td><td>{{ $a->order_reference ?? '' }}</td></tr>
                @empty
                    <tr><td colspan="5">None recorded.</td></tr>
                @endforelse
            </tbody>
        </table>

        <h3 class="lp-sub">Rank history</h3>
        <table class="lp-table lp-table--record lp-table--dates">
            <thead><tr><th>Effective</th><th>From</th><th>To</th><th>Order</th></tr></thead>
            <tbody>
                @forelse ($promotions as $pr)
                    <tr><td>{{ $fmt($pr->effective_date) }}</td><td>{{ $pr->fromRank?->code ?? '—' }}</td><td>{{ $pr->toRank?->code ?? '?' }}</td><td>{{ $pr->order_reference ?? '' }}</td></tr>
                @empty
                    <tr><td colspan="4">No promotion recorded in the HRMIS.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if ($positions->isNotEmpty())
            <h3 class="lp-sub">Positions held</h3>
            <table class="lp-table lp-table--record">
                <thead><tr><th>Position</th><th>Unit</th><th>From</th><th>To</th><th>Order</th></tr></thead>
                <tbody>
                    @foreach ($positions as $h)
                        <tr><td>{{ $h->title }}</td><td>{{ $h->unit_code }}</td><td>{{ $fmt($h->start_date) }}</td><td>{{ $h->end_date ? $fmt($h->end_date) : 'Present' }}</td><td>{{ $h->order_reference ?? '' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($deployments->isNotEmpty())
            <h3 class="lp-sub">Sea duty and deployments</h3>
            <table class="lp-table lp-table--record">
                <thead><tr><th>Kind</th><th>Vessel, station or mission</th><th>From</th><th>To</th></tr></thead>
                <tbody>
                    @foreach ($deployments as $dp)
                        <tr><td>{{ \App\Support\Deployments::KINDS[$dp->kind] ?? $dp->kind }}</td><td>{{ $dp->assignment }}</td><td>{{ $fmt($dp->start_date) }}</td><td>{{ $dp->end_date ? $fmt($dp->end_date) : 'Ongoing' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h3 class="lp-sub">Training and schooling</h3>
        <table class="lp-table lp-table--record">
            <thead><tr><th>Course</th><th>Provider</th><th>Completed</th><th>Certificate / valid until</th></tr></thead>
            <tbody>
                @foreach ($trainings as $t)
                    <tr><td>{{ $t->title }}</td><td>{{ $t->provider ?? '' }}</td><td>{{ $fmt($t->end_date ?? $t->start_date) }}</td><td>{{ collect([$t->certificate_number, $t->valid_until ? 'until ' . $fmt($t->valid_until) : null])->filter()->implode(' · ') }}</td></tr>
                @endforeach
                @foreach ($lms as $c)
                    <tr><td>{{ $c->course_name ?? 'MEPTDI course' }}</td><td>MEPTDI</td><td>{{ $fmt($c->date_ended) }}</td><td></td></tr>
                @endforeach
                @if ($trainings->isEmpty() && $lms->isEmpty())
                    <tr><td colspan="4">None recorded.</td></tr>
                @endif
            </tbody>
        </table>

        @if ($awards->isNotEmpty())
            <h3 class="lp-sub">Awards and decorations</h3>
            <table class="lp-table lp-table--record">
                <thead><tr><th>Group</th><th>Award</th><th>Authority</th></tr></thead>
                <tbody>
                    @foreach ($awards as $a)
                        <tr><td>{{ $a->group }}</td><td>{{ $a->type }}</td><td>{{ $a->authority ?? '' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($leave->isNotEmpty())
            <h3 class="lp-sub">Approved leave by year</h3>
            <table class="lp-table lp-table--record">
                <thead><tr><th>Year</th><th>Requests</th><th>Days</th></tr></thead>
                <tbody>
                    @foreach ($leave as $l)
                        <tr><td>{{ $l->year }}</td><td>{{ $l->requests }}</td><td>{{ rtrim(rtrim(number_format($l->days, 1), '0'), '.') }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($separations->isNotEmpty())
            <h3 class="lp-sub">Retirement and separation</h3>
            <table class="lp-table lp-table--record">
                <thead><tr><th>Type</th><th>Effective</th><th>Unit left</th><th>Order</th><th>Note</th></tr></thead>
                <tbody>
                    @foreach ($separations as $s)
                        <tr><td>{{ \App\Support\Separations::TYPES[$s->type] ?? $s->type }}</td><td>{{ $fmt($s->effective_date) }}</td><td>{{ $s->unit_code ?? '' }}</td><td>{{ $s->order_reference }}</td><td>{{ $s->reversed_at ? 'Reversed: ' . $s->reverse_reason : '' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($certificates->isNotEmpty())
            <h3 class="lp-sub">Service certificates issued</h3>
            <table class="lp-table lp-table--record">
                <thead><tr><th>Kind</th><th>Issued</th><th>Verification code</th></tr></thead>
                <tbody>
                    @foreach ($certificates as $c)
                        <tr><td>{{ ucfirst($c->kind) }}</td><td>{{ $fmt($c->decided_at) }}</td><td>{{ $c->code }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p class="lp-ref">Not shown: disciplinary records (restricted), leave reasons and types, contact details and the personal sections of the SOI. Awards are listed without dates because the SOI records none.</p>
        <section class="lp-signs">
            <div><span>______________________________</span><small>Prepared by</small></div>
            <div><span>______________________________</span><small>Certified correct</small></div>
        </section>
    </main>
    <script src="{{ \App\Support\Asset::v('js/pcg-ui.js') }}" nonce="{{ $cspNonce ?? '' }}"></script>
</body>
</html>
