@extends('layouts.admin')

@section('title', $unit->code . ' handoffs')

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $incoming->total() === 1 ? '1 handoff' : number_format($incoming->total()) . ' handoffs' }} sent to {{ $unit->code }}</h2>
                <p>A handoff carries only the minimum data shown here, never the originating case file. Acknowledge it, then complete it with your response.</p>
            </div>
            <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.dashboard', $unit->code) }}">Dashboard</a>
        </div>
        @include('auth.partials.alerts')

        <section class="pcg-card" aria-labelledby="in-h">
            <div class="pcg-card__header"><h3 id="in-h">Received</h3></div>
            @if ($incoming->isEmpty())
                <p class="pcg-empty">Nothing was handed over to {{ $unit->code }} yet.</p>
            @else
                <ul class="pcg-list pcg-card__body">
                    @foreach ($incoming as $h)
                        @php $p = json_decode($h->payload, true) ?: []; @endphp
                        <li>
                            <strong>From {{ $h->from_unit }}: {{ \App\Support\Units\UnitHandoffs::PURPOSES[$h->purpose] ?? $h->purpose }}</strong>
                            <span class="pcg-badge">{{ $h->status }}</span>
                            <span class="pcg-table__muted">{{ \Illuminate\Support\Carbon::parse($h->created_at)->timezone('Asia/Manila')->format('M j, Y g:i A') }}</span>
                            <dl class="pcg-dl">
                                @foreach ($p as $k => $v)
                                    <dt>{{ ucfirst(str_replace('_', ' ', $k)) }}</dt><dd>{{ is_array($v) ? collect($v)->map(fn ($n, $kk) => "$kk: $n")->implode(', ') : $v }}</dd>
                                @endforeach
                            </dl>
                            @if ($canWork && $h->status !== 'completed')
                                <div class="pcg-actions">
                                    @if ($h->status === 'sent')
                                        <form method="POST" action="{{ route('admin.units.handoff.act', [$unit->code, $h->id, 'acknowledge']) }}">@csrf
                                            <button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit">Acknowledge</button></form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.units.handoff.act', [$unit->code, $h->id, 'complete']) }}" class="pcg-inline-form">@csrf
                                        <input class="pcg-input pcg-input--sm" name="response" maxlength="3000" placeholder="Response" aria-label="Response">
                                        @if ($h->purpose === 'service_history')
                                            <label class="pcg-check"><input type="checkbox" name="attach_history" value="1" checked> Attach the service history (ranks and assignments with dates only)</label>
                                        @endif
                                        <button class="pcg-btn pcg-btn--primary pcg-btn--sm" type="submit">Complete</button></form>
                                </div>
                            @elseif ($h->response)
                                <details class="pcg-disclosure"><summary>Response sent</summary><pre class="pcg-code">{{ $h->response }}</pre></details>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="pcg-card__body">{{ $incoming->links() }}</div>
            @endif
        </section>

        <section class="pcg-card pcg-mt" aria-labelledby="out-h">
            <div class="pcg-card__header"><h3 id="out-h">Sent by {{ $unit->code }}</h3></div>
            @if ($outgoing->isEmpty())
                <p class="pcg-empty">{{ $unit->code }} has not handed anything over yet.</p>
            @else
                <div class="pcg-table-wrap"><table class="pcg-table">
                    <thead><tr><th scope="col">Case</th><th scope="col">To</th><th scope="col">Purpose</th><th scope="col">Status</th></tr></thead>
                    <tbody>@foreach ($outgoing as $h)<tr><td class="pcg-mono">{{ $h->reference_no }}</td><td>{{ $h->to_unit }}</td><td>{{ \App\Support\Units\UnitHandoffs::PURPOSES[$h->purpose] ?? $h->purpose }}</td><td><span class="pcg-badge">{{ $h->status }}</span></td></tr>@endforeach</tbody>
                </table></div>
                <div class="pcg-card__body">{{ $outgoing->links() }}</div>
            @endif
        </section>
    </div>
@endsection
