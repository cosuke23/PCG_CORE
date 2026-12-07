@extends('layouts.admin')

@section('title', 'AI oversight')

@section('styles')
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/ai.css') }}">
@endsection

@section('content')
    @php
        $open = $feedback->where('status', 'open')->count();
        $total = $kinds->sum();
        $kindLabel = ['personal' => 'From the member\'s record', 'guide' => 'From the HRMIS guide', 'article' => 'From an approved article', 'unknown' => 'Could not answer', 'refused' => 'Refused (another person\'s record)'];
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $open === 0 ? 'No reported AI outputs are' : ($open === 1 ? '1 reported AI output is' : $open . ' reported AI outputs are') }} waiting for review</h2>
                <p>Human oversight of the workforce insights and the HR assistant: reports from users, how the assistant answered in the last 30 days, the questions it could not answer, and what runs where.</p>
            </div>
        </div>

        <section class="pcg-card pcg-mb" aria-labelledby="fb-h">
            <div class="pcg-card__header"><h3 id="fb-h">Reported outputs</h3></div>
            @if ($feedback->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">Nothing reported.</p></div>
            @else
                <div class="pcg-card__body">
                    @foreach ($feedback as $f)
                        @php $msg = $f->source === 'assistant' ? ($messages[(int) $f->reference] ?? null) : null; @endphp
                        <div class="pcg-mb">
                            <p class="ai-note"><span class="pcg-badge pcg-badge--{{ $f->status === 'open' ? 'warning' : 'success' }}">{{ $f->status === 'open' ? 'Open' : 'Reviewed' }}</span>
                                {{ $f->source === 'insights' ? 'Insights card ' . $f->reference : 'Assistant answer #' . $f->reference }} · reported by {{ $f->reporter }} · {{ \Illuminate\Support\Carbon::parse($f->created_at)->timezone('Asia/Manila')->format('M j, Y g:i A') }}</p>
                            <p><strong>Reason:</strong> {{ $f->reason }}</p>
                            @if ($msg)
                                <div class="ai-msg__q">{{ $msg->question }}</div>
                                <div class="ai-msg__a pcg-mt"><div class="ai-msg__kind">{{ $kindLabel[$msg->kind] ?? $msg->kind }}{{ $msg->generated ? ' · worded by the model' : '' }}</div><p class="ai-msg__text">{{ $msg->answer }}</p></div>
                            @elseif ($f->source === 'assistant')
                                <p class="ai-note">The conversation was deleted after the retention period.</p>
                            @endif
                            @if ($f->status === 'open')
                                <form method="POST" action="{{ route('admin.assistant.review', $f->id) }}" class="pcg-mt">
                                    @csrf
                                    <label class="pcg-label" for="rv{{ $f->id }}">Review note (what was found and done)</label>
                                    <textarea class="pcg-input" id="rv{{ $f->id }}" name="review_note" maxlength="1000" required></textarea>
                                    <div class="pcg-mt"><button class="pcg-btn pcg-btn--secondary" type="submit">Mark reviewed</button></div>
                                </form>
                            @else
                                <p class="ai-note"><strong>Review:</strong> {{ $f->review_note }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="pcg-card pcg-mb" aria-labelledby="q-h">
            <div class="pcg-card__header"><h3 id="q-h">Assistant answers, last 30 days ({{ $total }})</h3></div>
            <div class="pcg-card__body">
                @if ($total === 0)
                    <p class="pcg-empty">No questions in the last 30 days.</p>
                @else
                    <table class="pcg-table">
                        <thead><tr><th scope="col">Kind</th><th scope="col">Answers</th><th scope="col">Share</th></tr></thead>
                        <tbody>
                            @foreach ($kindLabel as $k => $l)
                                <tr><td>{{ $l }}</td><td class="pcg-num">{{ (int) ($kinds[$k] ?? 0) }}</td><td class="pcg-num">{{ round(((int) ($kinds[$k] ?? 0)) / $total * 100) }}%</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($unknown->isNotEmpty())
                        <h4 class="pcg-mt">Questions it could not answer (newest first)</h4>
                        <p class="ai-note">A growing share of these is the drift signal: write or rephrase articles for the common ones.</p>
                        <ul class="pcg-list">@foreach ($unknown as $q)<li>{{ $q }}</li>@endforeach</ul>
                    @endif
                @endif
            </div>
        </section>

        <section class="pcg-card" aria-labelledby="d-h">
            <div class="pcg-card__header"><h3 id="d-h">Disclosure</h3></div>
            <div class="pcg-card__body">
                <table class="pcg-table">
                    <thead><tr><th scope="col">Model</th><th scope="col">Version</th><th scope="col">Purpose</th><th scope="col">Method</th></tr></thead>
                    <tbody>
                        @foreach ($models as $m)
                            <tr><td class="pcg-mono">{{ $m['name'] }}</td><td>{{ $m['version'] }}</td><td>{{ $m['purpose'] }}</td><td>{{ $m['method'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <dl class="pcg-dl pcg-mt">
                    <dt>Language model</dt><dd>{{ $generator['reason'] }}</dd>
                    <dt>Location</dt><dd>The MEPCOM HRMIS server (and, when set, the PCG-hosted language model named above). No public AI service; no subprocessors; no usage charges.</dd>
                    <dt>Retention</dt><dd>Assistant conversations {{ $retention }} days (php artisan pcg:assistant-purge), oldest kept now: {{ $oldest ?? 'none' }}. Questions sent to HR and reports stay with the HR record.</dd>
                    <dt>Change approval</dt><dd>A new model, version or generator setting is a change: test it on the try page and with the test suite, record it in docs/AI_ANALYTICS_AND_ASSISTANT.md and have it approved before deploying.</dd>
                </dl>
            </div>
        </section>
    </div>
@endsection
