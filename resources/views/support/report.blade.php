@extends($layout)

@section('title', 'Support SLA report')

@section('content')
    @php
        $rows = $r['rows'];
        $breached = collect($rows)->sum(fn ($x) => $x['response_breached'] + $x['resolution_breached']);
        $sla = \App\Support\SupportTickets::sla();
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $breached === 0 ? 'No SLA targets missed' : ($breached === 1 ? '1 SLA target missed' : $breached . ' SLA targets missed') }} from {{ $from->format('M j, Y') }} to {{ $to->format('M j, Y') }}</h2>
                <p>Tickets filed in the period, by severity. A ticket still waiting past its due time counts as missed. The target hours are set in the HRMIS settings (PCG_SLA_*) and stay proposals until the support agreement fixes them.</p>
            </div>
            <div class="pcg-actions"><a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.support.index') }}">Tickets</a></div>
        </div>

        <form method="GET" class="pcg-filters" action="{{ route('admin.support.report') }}">
            <div class="pcg-field"><label class="pcg-label" for="r-from">From</label><input class="pcg-input" type="date" id="r-from" name="from" value="{{ $from->toDateString() }}"></div>
            <div class="pcg-field"><label class="pcg-label" for="r-to">To</label><input class="pcg-input" type="date" id="r-to" name="to" value="{{ $to->toDateString() }}"></div>
            <div class="pcg-actions">
                <button class="pcg-btn pcg-btn--secondary" type="submit">Show</button>
                <button class="pcg-btn pcg-btn--secondary" type="submit" name="format" value="csv" data-pcg-no-busy>Download CSV</button>
            </div>
        </form>

        <section class="pcg-card pcg-mb">
            <table class="pcg-table">
                <thead><tr><th scope="col">Severity</th><th scope="col">Targets (hours)</th><th scope="col">Filed</th><th scope="col">Still open</th><th scope="col">Response met / missed</th><th scope="col">Resolution met / missed</th><th scope="col">Average hours to resolve</th></tr></thead>
                <tbody>
                    @foreach ($rows as $sev => $x)
                        <tr>
                            <td>{{ ucfirst($sev) }}</td>
                            <td class="pcg-num">{{ $sla[$sev]['response_hours'] }} / {{ $sla[$sev]['resolution_hours'] }}</td>
                            <td class="pcg-num">{{ $x['filed'] }}</td>
                            <td class="pcg-num">{{ $x['open'] }}</td>
                            <td class="pcg-num">{{ $x['response_met'] }} / {{ $x['response_breached'] }}</td>
                            <td class="pcg-num">{{ $x['resolution_met'] }} / {{ $x['resolution_breached'] }}</td>
                            <td class="pcg-num">{{ $x['avg_resolution_hours'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="pcg-card">
            <div class="pcg-card__header"><h3>By category</h3></div>
            <div class="pcg-card__body">
                @if ($r['by_category']->isEmpty())
                    <p class="pcg-empty">No tickets in the period.</p>
                @else
                    <ul class="pcg-list">
                        @foreach ($r['by_category'] as $cat => $n)<li>{{ \App\Support\SupportTickets::CATEGORIES[$cat] ?? $cat }}: <span class="pcg-num">{{ $n }}</span></li>@endforeach
                    </ul>
                @endif
            </div>
        </section>
    </div>
@endsection
