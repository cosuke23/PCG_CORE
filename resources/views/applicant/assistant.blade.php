@extends('layouts.personnel')

@section('title', 'HR assistant')

@section('styles')
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/ai.css') }}">
@endsection

@section('content')
    @php
        $kindLabel = ['personal' => 'From your record', 'guide' => 'From the HRMIS guide', 'article' => 'From an HR-approved source', 'unknown' => 'No approved answer', 'refused' => 'Not allowed'];
        $open = $escalations->where('status', 'open')->count();
        $answered = $escalations->where('status', 'answered');
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $answered->isNotEmpty() ? 'HR answered ' . ($answered->count() === 1 ? '1 of your questions' : $answered->count() . ' of your questions') : 'Ask about your leave, documents, SOI and HR procedures' }}</h2>
                <p>Answers come only from HR-approved sources, the HRMIS guide and your own record. The assistant shows status and guides you; it never submits, approves or changes anything. If it cannot answer, send the question to HR.</p>
            </div>
        </div>

        @if ($answered->isNotEmpty() || $open)
            <section class="pcg-card pcg-mb" aria-labelledby="hr-h">
                <div class="pcg-card__header"><h3 id="hr-h">Questions you sent to HR</h3></div>
                <div class="pcg-card__body">
                    <ul class="ai-chat">
                        @foreach ($escalations as $e)
                            <li class="ai-msg">
                                <div class="ai-msg__q">{{ $e->question }}@if ($e->note)<br><small>{{ $e->note }}</small>@endif</div>
                                <div class="ai-msg__a">
                                    @if ($e->status === 'answered')
                                        <div class="ai-msg__kind"><i class="fa-solid fa-user-tie" aria-hidden="true"></i> HR answered · {{ \Illuminate\Support\Carbon::parse($e->answered_at)->timezone('Asia/Manila')->format('M j, Y g:i A') }}</div>
                                        <p class="ai-msg__text">{{ $e->reply }}</p>
                                    @else
                                        <div class="ai-msg__kind"><i class="fa-regular fa-clock" aria-hidden="true"></i> Waiting for HR</div>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

        <section class="pcg-card pcg-mb" aria-labelledby="chat-h">
            <div class="pcg-card__header"><h3 id="chat-h">Conversation</h3></div>
            <div class="pcg-card__body">
                @if ($messages->isEmpty())
                    <p class="pcg-empty">No questions yet. Try one of these:</p>
                @else
                    <ol class="ai-chat" aria-live="polite">
                        @foreach ($messages as $m)
                            @php
                                $sources = \App\Http\Controllers\AssistantController::sourceDetails($m);
                                $isLast = ($last['id'] ?? null) === $m->id;
                            @endphp
                            <li class="ai-msg" id="m{{ $m->id }}">
                                <div class="ai-msg__q">{{ $m->question }}</div>
                                <div class="ai-msg__a" @if ($isLast) tabindex="-1" @endif>
                                    <div class="ai-msg__kind">
                                        <span>{{ $kindLabel[$m->kind] ?? $m->kind }}</span>
                                        @if ($m->generated)<span title="Worded by the PCG-hosted language model from the sources below">· worded by the PCG-hosted model</span>@endif
                                    </div>
                                    <p class="ai-msg__text">{{ $m->answer }}</p>

                                    @if ($sources)
                                        <ul class="ai-sources" aria-label="Sources">
                                            @foreach ($sources as $s)
                                                <li><i class="fa-solid fa-book" aria-hidden="true"></i>
                                                    <strong>{{ $s['title'] }}</strong> — {{ $s['source'] }}@if ($s['section']), {{ $s['section'] }}@endif · effective {{ $s['effective'] }}@if (!empty($s['retired'])) · <em>since retired by HR</em>@endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif

                                    @if ($isLast && (!empty($last['links']) || !empty($last['related'])))
                                        <div class="ai-links">
                                            @foreach ($last['links'] ?? [] as [$label, $url])
                                                <a class="pcg-btn pcg-btn--action" href="{{ $url }}">{{ $label }}</a>
                                            @endforeach
                                        </div>
                                        @if (!empty($last['related']))
                                            <p class="ai-note">Related: {{ implode(' · ', $last['related']) }}</p>
                                        @endif
                                    @endif

                                    @if ($m->kind !== 'refused')
                                        @if (isset($escalated[$m->id]))
                                            <p class="ai-note"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Sent to HR.</p>
                                        @else
                                            <details @if ($m->kind === 'unknown' && $isLast) open @endif>
                                                <summary><i class="fa-solid fa-user-tie" aria-hidden="true"></i> Ask an HR officer</summary>
                                                <form method="POST" action="{{ route('assistant.escalate', $m->id) }}">
                                                    @csrf
                                                    <label class="pcg-label" for="note{{ $m->id }}">Anything HR should know (optional)</label>
                                                    <textarea class="pcg-input" id="note{{ $m->id }}" name="note" maxlength="1000"></textarea>
                                                    <div><button class="pcg-btn pcg-btn--secondary" type="submit">Send to HR</button></div>
                                                </form>
                                            </details>
                                        @endif
                                    @endif
                                    @if (isset($reported[(string) $m->id]))
                                        <p class="ai-note"><i class="fa-solid fa-flag" aria-hidden="true"></i> Reported for review.</p>
                                    @else
                                        <details>
                                            <summary><i class="fa-regular fa-flag" aria-hidden="true"></i> Report this answer</summary>
                                            <form method="POST" action="{{ route('assistant.report', $m->id) }}">
                                                @csrf
                                                <label class="pcg-label" for="rep{{ $m->id }}">What is wrong with it?</label>
                                                <textarea class="pcg-input" id="rep{{ $m->id }}" name="reason" maxlength="1000" required></textarea>
                                                <div><button class="pcg-btn pcg-btn--secondary" type="submit">Report</button></div>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif

                <ul class="ai-suggest pcg-mb" aria-label="Suggested questions">
                    @foreach ($suggestions as $s)
                        <li>
                            <form method="POST" action="{{ route('assistant.ask') }}">
                                @csrf
                                <input type="hidden" name="question" value="{{ $s }}">
                                <button class="pcg-btn pcg-btn--secondary" type="submit" data-pcg-no-busy>{{ $s }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>

                <form method="POST" action="{{ route('assistant.ask') }}" class="ai-ask">
                    @csrf
                    <label class="pcg-label" for="ai-q">Your question</label>
                    <textarea class="pcg-input" id="ai-q" name="question" maxlength="500" required placeholder="e.g. Why can't I upload my NBI clearance?">{{ old('question') }}</textarea>
                    @error('question')<p class="pcg-field__error">{{ $message }}</p>@enderror
                    <div><button class="pcg-btn pcg-btn--cta" type="submit"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Ask</button></div>
                </form>
            </div>
        </section>

        <section class="pcg-card" aria-labelledby="about-h">
            <div class="pcg-card__header"><h3 id="about-h">About this assistant</h3></div>
            <div class="pcg-card__body ai-disclosure">
                <dl>
                    <dt>What it answers from</dt><dd>Articles HR approved (each shows its source document, section and effective date), the HRMIS user guide, and your own HRMIS record. Nothing from the internet.</dd>
                    <dt>Your privacy</dt><dd>It reads only your own record. It will not answer about anyone else. Do not type passwords or other people's details.</dd>
                    <dt>Where it runs</dt><dd>On the MEPCOM HRMIS server.@if ($generator['enabled']) Some answers are worded by a language model hosted by PCG on its own network ({{ $generator['model'] }}); it sees only the approved text, never your record.@else No language model or outside AI service is used.@endif</dd>
                    <dt>Kept for</dt><dd>Your questions and the answers are kept {{ $retention }} days, then deleted. HR sees a question only when you send it to them; reported answers are reviewed by the AI oversight officers.</dd>
                    <dt>It cannot</dt><dd>File, submit, approve or change anything. It shows status and links to the right page.</dd>
                    @if ($hrContact)<dt>HR contact</dt><dd>{{ $hrContact }}</dd>@endif
                </dl>
            </div>
        </section>
    </div>
@endsection
