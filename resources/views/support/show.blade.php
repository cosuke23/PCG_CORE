@extends($layout)

@section('title', 'Support ticket ' . $t->reference)

@section('styles')
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/ai.css') }}">
@endsection

@section('content')
    @php
        $fmt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->timezone('Asia/Manila')->format('M j, Y g:i A') : '—';
        $slaLabel = ['met' => 'met', 'breached' => 'overdue', 'running' => 'running', 'none' => '—'];
        $mine = $t->requester_type === $who['type'] && (int) $t->requester_id === (int) $who['id'];
        $statusLabels = \App\Support\SupportTickets::STATUSES;
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $t->reference }}: {{ $statusLabels[$t->status] ?? $t->status }}</h2>
                <p>{{ $t->subject }}</p>
            </div>
            <div class="pcg-actions"><a class="pcg-btn pcg-btn--secondary" href="{{ route($prefix . '.index') }}">All tickets</a></div>
        </div>

        <section class="pcg-card pcg-mb">
            <div class="pcg-card__body">
                <dl class="pcg-dl">
                    <div><dt>Filed by</dt><dd>{{ $t->requester_name }} ({{ ['member' => 'member', 'unit' => 'unit checker', 'admin' => 'admin'][$t->requester_type] ?? $t->requester_type }}) · {{ $fmt($t->created_at) }}</dd></div>
                    <div><dt>About</dt><dd>{{ \App\Support\SupportTickets::CATEGORIES[$t->category] ?? $t->category }}</dd></div>
                    <div><dt>Severity</dt><dd>{{ ucfirst($t->severity) }}</dd></div>
                    @if ($t->page_url)<div><dt>Page</dt><dd class="pcg-mono">{{ $t->page_url }}</dd></div>@endif
                    <div><dt>Response</dt><dd>due {{ $fmt($t->response_due_at) }} · {{ $slaLabel[$sla['response']] }}@if ($t->responded_at) ({{ $fmt($t->responded_at) }})@endif</dd></div>
                    <div><dt>Resolution</dt><dd>due {{ $fmt($t->resolution_due_at) }} · {{ $slaLabel[$sla['resolution']] }}@if ($t->resolved_at) ({{ $fmt($t->resolved_at) }})@endif</dd></div>
                    @if ($manager)<div><dt>Assigned to</dt><dd>{{ $assignee ?? 'Nobody yet' }}</dd></div>@endif
                    @if ($t->reopened_count)<div><dt>Reopened</dt><dd>{{ $t->reopened_count }} time(s)</dd></div>@endif
                </dl>
            </div>
        </section>

        <section class="pcg-card pcg-mb" aria-labelledby="conv-h">
            <div class="pcg-card__header"><h3 id="conv-h">Conversation</h3></div>
            <div class="pcg-card__body">
                <ol class="ai-chat">
                    <li class="ai-msg"><div class="ai-msg__q"><p class="ai-msg__text">{{ $t->description }}</p></div></li>
                    @foreach ($events as $e)
                        @if ($e->kind === 'reply' || $e->kind === 'note')
                            @php $fromRequester = $e->actor_type === $t->requester_type && (int) $e->actor_id === (int) $t->requester_id; @endphp
                            <li class="ai-msg">
                                <div class="{{ $fromRequester ? 'ai-msg__q' : 'ai-msg__a' }}">
                                    <div class="ai-msg__kind">{{ $e->internal ? 'Internal note · ' : '' }}{{ $fromRequester ? $t->requester_name : 'Support (' . $e->actor_name . ')' }} · {{ $fmt($e->created_at) }}</div>
                                    <p class="ai-msg__text">{{ $e->body }}</p>
                                </div>
                            </li>
                        @elseif ($e->kind === 'status')
                            <li class="ai-note"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i> {{ $statusLabels[$e->to_status] ?? $e->to_status }} · {{ $e->actor_name }} · {{ $fmt($e->created_at) }}@if ($e->body)<br>{{ $e->body }}@endif</li>
                        @elseif ($manager)
                            <li class="ai-note"><i class="fa-solid fa-user-tag" aria-hidden="true"></i> {{ $e->body }} · {{ $e->actor_name }} · {{ $fmt($e->created_at) }}</li>
                        @endif
                    @endforeach
                </ol>

                @if ($t->status !== 'closed' || $manager)
                    <form method="POST" action="{{ route($prefix . '.reply', $t->id) }}" class="ai-ask">
                        @csrf
                        <label class="pcg-label" for="r-body">{{ $mine ? ($t->status === 'resolved' ? 'Still not working? Write here and the ticket opens again' : 'Add information') : 'Reply' }}</label>
                        <textarea class="pcg-input" id="r-body" name="body" maxlength="5000" rows="4"></textarea>
                        @error('body')<p class="pcg-field__error">{{ $message }}</p>@enderror
                        @if ($manager && !$mine)
                            <label><input type="checkbox" name="internal" value="1"> Internal note (the person who filed it does not see it)</label>
                        @endif
                        <div class="pcg-actions">
                            <button class="pcg-btn pcg-btn--cta" type="submit" name="action" value="reply">Send</button>
                            @if ($mine && $t->status === 'resolved')
                                <button class="pcg-btn pcg-btn--secondary" type="submit" name="action" value="close">It is solved: close the ticket</button>
                            @endif
                        </div>
                    </form>
                @else
                    <p class="ai-note">This ticket is closed. File a new ticket if the problem came back.</p>
                @endif
            </div>
        </section>

        @if ($manager)
            <section class="pcg-card pcg-mb" aria-labelledby="st-h">
                <div class="pcg-card__header"><h3 id="st-h">Status</h3></div>
                <div class="pcg-card__body">
                    @if (empty(\App\Support\SupportTickets::NEXT[$t->status]))
                        <p class="pcg-empty">No further status.</p>
                    @else
                        <form method="POST" action="{{ route('admin.support.status', $t->id) }}" class="pcg-form">
                            @csrf
                            <div class="pcg-field">
                                <label class="pcg-label" for="s-to">Change to</label>
                                <select class="pcg-input" id="s-to" name="status">
                                    @foreach (\App\Support\SupportTickets::NEXT[$t->status] as $k)
                                        <option value="{{ $k }}">{{ $statusLabels[$k] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="pcg-field">
                                <label class="pcg-label" for="s-note">Note to the person who filed it (required when resolving)</label>
                                <textarea class="pcg-input" id="s-note" name="note" maxlength="2000" rows="3"></textarea>
                                @error('note')<p class="pcg-field__error">{{ $message }}</p>@enderror
                            </div>
                            <button class="pcg-btn pcg-btn--secondary" type="submit">Change status</button>
                        </form>
                    @endif
                </div>
            </section>
            <section class="pcg-card" aria-labelledby="as-h">
                <div class="pcg-card__header"><h3 id="as-h">Assign</h3></div>
                <div class="pcg-card__body">
                    <form method="POST" action="{{ route('admin.support.assign', $t->id) }}" class="pcg-filters">
                        @csrf
                        <div class="pcg-field">
                            <label class="pcg-label" for="a-to">Support officer</label>
                            <select class="pcg-input" id="a-to" name="assigned_to">
                                <option value="">Nobody</option>
                                @foreach ($staff as $s)
                                    <option value="{{ $s->id }}" @selected((int) $t->assigned_to === (int) $s->id)>{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div><button class="pcg-btn pcg-btn--secondary" type="submit">Save</button></div>
                    </form>
                </div>
            </section>
        @endif
    </div>
@endsection
