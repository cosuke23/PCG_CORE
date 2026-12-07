@extends('layouts.admin')

@section('title', 'Workforce insights')

@section('styles')
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/ai.css') }}">
@endsection

@section('content')
    @php
        $low = collect($cards)->filter(fn ($c) => ($c['model']['confidence'] ?? null) === 'low')->count();
        $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 1), '0'), '.');
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ count($cards) === 1 ? '1 workforce analysis' : count($cards) . ' workforce analyses' }} for {{ $unit ? 'the chosen unit' : 'your scope' }}{{ $low ? ', ' . $low . ' with low forecast confidence' : '' }}</h2>
                <p>Counts and trends worked out from the HRMIS records you are allowed to see. Each card says where its numbers come from, how sure the trend is and what it leaves out. Groups smaller than {{ $minCell }} people show as "fewer than {{ $minCell }}".</p>
            </div>
            <span class="ai-badge-advisory"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Advisory only: no decision is made here</span>
        </div>

        <form method="GET" class="pcg-filters" action="{{ route('admin.insights') }}">
            <div class="pcg-field">
                <label class="pcg-label" for="in-unit">Unit</label>
                <select class="pcg-input" id="in-unit" name="unit">
                    <option value="">Everything in my scope</option>
                    @foreach ($units as $u)
                        <option value="{{ $u->id }}" @selected((int) $unit === (int) $u->id)>{{ str_repeat('— ', (int) ($u->depth ?? 0)) }}{{ $u->code }} {{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div><button class="pcg-btn pcg-btn--secondary" type="submit">Show</button></div>
        </form>

        @if (empty($cards))
            <section class="pcg-card"><div class="pcg-card__body"><p class="pcg-empty">Nothing to analyse yet: add positions, assignments and separations first.</p></div></section>
        @endif

        <div class="ai-cards">
            @foreach ($cards as $c)
                @php
                    $s = $c['series'] ?? null;
                    $max = 0;
                    if ($s) {
                        $max = max(array_merge([1], $s['values'], $s['second'] ?? [], array_map(fn ($f) => $f['high'], $s['forecast'] ?? [])));
                    }
                    $pct = fn ($v) => $max > 0 ? max(0, min(100, round($v / $max * 100, 1))) : 0;
                @endphp
                <section class="pcg-card ai-card" id="card-{{ $c['key'] }}" aria-labelledby="h-{{ $c['key'] }}">
                    <div class="pcg-card__body">
                        <h3 id="h-{{ $c['key'] }}">{{ $c['title'] }}</h3>
                        <p class="ai-headline">{{ $c['headline'] }}</p>
                        @if (array_filter($c['summary'] ?? []))
                            <ul class="ai-summary">
                                @foreach (array_filter($c['summary']) as $line)<li>{{ $line }}</li>@endforeach
                            </ul>
                        @endif

                        @if ($s && count($s['values']))
                            <div class="ai-legend" aria-hidden="true">
                                <span><i></i>{{ $s['labels_legend'][0] ?? 'Recorded' }}</span>
                                @if (!empty($s['second']))<span><i class="ai-legend--second"></i>{{ $s['labels_legend'][1] ?? 'Second series' }}</span>@endif
                                @if (!empty($s['forecast']))<span><i class="ai-legend--forecast"></i>Trend if it holds (line = 80% range)</span>@endif
                            </div>
                            <div class="ai-bars" role="img" aria-label="{{ $c['title'] }}: chart, the table below has the same numbers">
                                @foreach ($s['values'] as $i => $v)
                                    <div class="ai-bar" title="{{ $s['labels'][$i] }}: {{ $fmt($v) }}{{ $s['unit'] }}{{ isset($s['second'][$i]) ? ' / ' . $fmt($s['second'][$i]) : '' }}">
                                        @if (isset($s['second']))
                                            <div class="ai-bar-pair">
                                                <div class="ai-bar__fill" style="height: {{ $pct($v) }}%"></div>
                                                <div class="ai-bar__fill ai-bar__fill--second" style="height: {{ $pct($s['second'][$i] ?? 0) }}%"></div>
                                            </div>
                                        @else
                                            <div class="ai-bar__fill" style="height: {{ $pct($v) }}%"></div>
                                        @endif
                                    </div>
                                @endforeach
                                @foreach ($s['forecast'] ?? [] as $j => $f)
                                    <div class="ai-bar ai-bar--forecast" title="Trend, month +{{ $j + 1 }}: {{ $fmt($f['point']) }}{{ $s['unit'] }} (80% range {{ $fmt($f['low']) }}–{{ $fmt($f['high']) }})">
                                        <span class="ai-bar__range" style="bottom: {{ $pct($f['low']) }}%; height: {{ max(1, $pct($f['high']) - $pct($f['low'])) }}%"></span>
                                        <div class="ai-bar__fill" style="height: {{ $pct($f['point']) }}%"></div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="ai-axis"><span>{{ $s['labels'][0] ?? '' }}</span><span>{{ end($s['labels']) }}{{ !empty($s['forecast']) ? ' → +' . count($s['forecast']) . ' months' : '' }}</span></div>
                            <details class="pcg-mt">
                                <summary>Show as a table</summary>
                                <table class="pcg-table">
                                    <thead><tr><th scope="col">Month</th><th scope="col">{{ $s['labels_legend'][0] ?? 'Value' }}</th>@if (!empty($s['second']))<th scope="col">{{ $s['labels_legend'][1] ?? 'Second' }}</th>@endif</tr></thead>
                                    <tbody>
                                        @foreach ($s['values'] as $i => $v)
                                            <tr><td>{{ $s['labels'][$i] }}</td><td class="pcg-num">{{ $fmt($v) }}{{ $s['unit'] }}</td>@if (!empty($s['second']))<td class="pcg-num">{{ $fmt($s['second'][$i] ?? 0) }}</td>@endif</tr>
                                        @endforeach
                                        @foreach ($s['forecast'] ?? [] as $j => $f)
                                            <tr><td>Trend +{{ $j + 1 }}</td><td class="pcg-num">{{ $fmt($f['point']) }}{{ $s['unit'] }} ({{ $fmt($f['low']) }}–{{ $fmt($f['high']) }})</td>@if (!empty($s['second']))<td></td>@endif</tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </details>
                        @endif

                        @if (!empty($c['table']['rows']))
                            <table class="pcg-table pcg-mt">
                                <thead><tr>@foreach ($c['table']['columns'] as $col)<th scope="col">{{ $col }}</th>@endforeach</tr></thead>
                                <tbody>
                                    @foreach ($c['table']['rows'] as $row)
                                        <tr>@foreach ($row as $k => $cell)<td @class(['pcg-num' => $k > 0])>{{ $cell }}</td>@endforeach</tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif

                        @php $m = $c['meta']; @endphp
                        <details class="ai-meta">
                            <summary>Where these numbers come from</summary>
                            <dl>
                                <dt>Period</dt><dd>{{ $m['period'] ?? '—' }}</dd>
                                <dt>Filters</dt><dd>{{ $m['filters'] ?? '—' }}</dd>
                                <dt>Sources</dt><dd>{{ $m['sources'] ?? '—' }}</dd>
                                <dt>Freshness</dt><dd>{{ $m['freshness'] ?? '—' }} · worked out {{ $m['computed'] ?? '' }}</dd>
                                @if (!empty($m['assumptions']))<dt>Assumptions</dt><dd><ul>@foreach ($m['assumptions'] as $x)<li>{{ $x }}</li>@endforeach</ul></dd>@endif
                                @if (!empty($m['uncertainty']))<dt>Uncertainty</dt><dd>{{ $m['uncertainty'] }}</dd>@endif
                                @if (!empty($m['factors']))<dt>Main factors</dt><dd><ul>@foreach ($m['factors'] as $x)<li>{{ $x }}</li>@endforeach</ul></dd>@endif
                                @if (!empty($m['limitations']))<dt>Limitations</dt><dd><ul>@foreach ($m['limitations'] as $x)<li>{{ $x }}</li>@endforeach</ul></dd>@endif
                                @if (!empty($c['model']))<dt>Method</dt><dd>{{ $model['name'] }} {{ $model['version'] }}: straight-line trend over {{ $c['model']['n'] }} months, R² {{ $fmt($c['model']['r2']) }}, confidence {{ $c['model']['confidence'] }}.</dd>@endif
                            </dl>
                        </details>

                        <div class="ai-actions">
                            @foreach ($c['inspect'] ?? [] as [$label, $url])
                                <a class="pcg-btn pcg-btn--secondary" href="{{ $url }}"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Check the records: {{ $label }}</a>
                            @endforeach
                        </div>
                        <details class="ai-meta ai-report">
                            <summary><i class="fa-regular fa-flag" aria-hidden="true"></i> Report a questionable result</summary>
                            <form method="POST" action="{{ route('admin.insights.report') }}" class="pcg-mt">
                                @csrf
                                <input type="hidden" name="reference" value="{{ $c['key'] }}{{ $unit ? ':unit ' . $unit : '' }}">
                                <label class="pcg-label" for="rep-{{ $c['key'] }}">What looks wrong?</label>
                                <textarea class="pcg-input" id="rep-{{ $c['key'] }}" name="reason" maxlength="1000" required></textarea>
                                <div class="pcg-mt"><button class="pcg-btn pcg-btn--secondary" type="submit">Send report</button></div>
                            </form>
                        </details>
                    </div>
                </section>
            @endforeach
        </div>

        <section class="pcg-card pcg-mt" aria-labelledby="disc-h">
            <div class="pcg-card__header"><h3 id="disc-h">About these analyses</h3></div>
            <div class="pcg-card__body ai-disclosure">
                <dl>
                    <dt>Model</dt><dd>{{ $model['name'] }} version {{ $model['version'] }}: ordinary least-squares trend with an 80% prediction interval, back-tested on the last months against a plain average. Written in this system; no outside AI service, no machine-learning library.</dd>
                    <dt>Runs on</dt><dd>The MEPCOM HRMIS server, at request time. No data leaves it; nothing is sent to public AI services; no subprocessors; no charges.</dd>
                    <dt>Data</dt><dd>Aggregated counts within your organization scope only; no names, birth dates or contact details are shown. Small groups are hidden.</dd>
                    <dt>Use</dt><dd>Advisory. It does not approve leave, rank people or make personnel decisions. Check the records before acting on a number; correct a wrong record on its own page and the analysis follows.</dd>
                    <dt>Language model</dt><dd>{{ $generator['reason'] }}</dd>
                    <dt>Documentation</dt><dd>Purpose, validation, bias checks, drift monitoring and change approval: docs/AI_ANALYTICS_AND_ASSISTANT.md.</dd>
                </dl>
            </div>
        </section>
    </div>
@endsection
