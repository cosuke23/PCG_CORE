@extends($layout)

@section('title', 'Support tickets')

@section('content')
    @php
        $active = (int) $counts->sum();
        $sevTone = ['critical' => 'danger', 'high' => 'warning', 'normal' => 'info', 'low' => 'info'];
        $stTone = ['open' => 'warning', 'acknowledged' => 'info', 'in_progress' => 'info', 'resolved' => 'success', 'closed' => 'success'];
        $fmt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->timezone('Asia/Manila')->format('M j, Y g:i A') : '—';
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $active === 0 ? 'No tickets are' : ($active === 1 ? '1 ticket is' : $active . ' tickets are') }} waiting{{ $queue ? ' in the support queue' : ' for support' }}</h2>
                <p>{{ $queue ? 'Every ticket from members, unit checkers and admins, most severe first. Response and resolution times follow the support agreement (SLA).' : 'Tell support what went wrong or what you need. You can follow the answer here.' }}</p>
            </div>
            @if ($manager)
                <div class="pcg-actions">
                    <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.support.report') }}"><i class="fa-solid fa-gauge-high" aria-hidden="true"></i> SLA report</a>
                </div>
            @endif
        </div>

        <form method="GET" class="pcg-filters" action="{{ route($prefix . '.index') }}">
            @if ($manager)
                <div class="pcg-field">
                    <label class="pcg-label" for="st-scope">Tickets</label>
                    <select class="pcg-input" id="st-scope" name="scope">
                        <option value="queue" @selected($queue)>Everyone's (queue)</option>
                        <option value="mine" @selected(!$queue)>Filed by me</option>
                    </select>
                </div>
            @endif
            <div class="pcg-field">
                <label class="pcg-label" for="st-status">Status</label>
                <select class="pcg-input" id="st-status" name="status">
                    <option value="active" @selected($status === 'active')>Not resolved yet</option>
                    @foreach (\App\Support\SupportTickets::STATUSES as $k => $l)
                        <option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>
                    @endforeach
                    <option value="all" @selected($status === 'all')>All</option>
                </select>
            </div>
            <div class="pcg-field">
                <label class="pcg-label" for="st-sev">Severity</label>
                <select class="pcg-input" id="st-sev" name="severity">
                    <option value="">All</option>
                    @foreach (\App\Support\SupportTickets::sla() as $k => $s)
                        <option value="{{ $k }}" @selected($severity === $k)>{{ ucfirst($k) }} ({{ (int) ($counts[$k] ?? 0) }} waiting)</option>
                    @endforeach
                </select>
            </div>
            <div><button class="pcg-btn pcg-btn--secondary" type="submit">Show</button></div>
        </form>

        <section class="pcg-card pcg-mb">
            @if ($list->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">No tickets here.</p></div>
            @else
                <table class="pcg-table">
                    <thead><tr><th scope="col">Ticket</th>@if ($queue)<th scope="col">From</th>@endif<th scope="col">Severity</th><th scope="col">Status</th><th scope="col">SLA</th><th scope="col">Filed</th></tr></thead>
                    <tbody>
                        @foreach ($list as $t)
                            @php $s = \App\Support\SupportTickets::slaState($t); @endphp
                            <tr>
                                <td><a href="{{ route($prefix . '.show', $t->id) }}"><span class="pcg-mono">{{ $t->reference }}</span></a><br>{{ $t->subject }}</td>
                                @if ($queue)<td>{{ $t->requester_name }}<br><span class="pcg-table__muted">{{ ['member' => 'Member', 'unit' => 'Unit checker', 'admin' => 'Admin'][$t->requester_type] ?? $t->requester_type }}</span></td>@endif
                                <td><span class="pcg-badge pcg-badge--{{ $sevTone[$t->severity] ?? 'info' }}">{{ ucfirst($t->severity) }}</span></td>
                                <td><span class="pcg-badge pcg-badge--{{ $stTone[$t->status] ?? 'info' }}">{{ \App\Support\SupportTickets::STATUSES[$t->status] ?? $t->status }}</span></td>
                                <td>
                                    @if (in_array('breached', $s, true))
                                        <span class="pcg-badge pcg-badge--danger">Overdue</span>
                                    @elseif ($s['resolution'] === 'running')
                                        <span class="pcg-table__muted">due {{ $fmt($t->resolution_due_at) }}</span>
                                    @else
                                        <span class="pcg-table__muted">met</span>
                                    @endif
                                </td>
                                <td class="pcg-num">{{ $fmt($t->created_at) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section class="pcg-card" aria-labelledby="new-h">
            <div class="pcg-card__header"><h3 id="new-h">File a new ticket</h3></div>
            <div class="pcg-card__body">
                <form method="POST" action="{{ route($prefix . '.store') }}" class="pcg-form">
                    @csrf
                    <div class="pcg-field">
                        <label class="pcg-label" for="t-cat">What is it about?</label>
                        <select class="pcg-input" id="t-cat" name="category" required>
                            @foreach (\App\Support\SupportTickets::CATEGORIES as $k => $l)
                                <option value="{{ $k }}" @selected(old('category') === $k)>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="pcg-field">
                        <label class="pcg-label" for="t-sev">How serious is it?</label>
                        <select class="pcg-input" id="t-sev" name="severity" required>
                            @foreach (\App\Support\SupportTickets::sla() as $k => $s)
                                <option value="{{ $k }}" @selected(old('severity', 'normal') === $k)>{{ $s['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="pcg-field">
                        <label class="pcg-label" for="t-sub">Subject</label>
                        <input class="pcg-input" id="t-sub" name="subject" maxlength="200" required value="{{ old('subject') }}" placeholder="e.g. The Save and upload button does nothing">
                    </div>
                    <div class="pcg-field">
                        <label class="pcg-label" for="t-desc">What happened, and what did you expect?</label>
                        <textarea class="pcg-input" id="t-desc" name="description" maxlength="5000" rows="5" required>{{ old('description') }}</textarea>
                        <p class="pcg-field__hint">Never write a password. Write which page you were on and what you clicked.</p>
                    </div>
                    <div class="pcg-field">
                        <label class="pcg-label" for="t-url">Page address (optional)</label>
                        <input class="pcg-input" id="t-url" name="page_url" maxlength="500" value="{{ old('page_url') }}" placeholder="e.g. /leave">
                    </div>
                    <button class="pcg-btn pcg-btn--cta" type="submit">File ticket</button>
                </form>
            </div>
        </section>
    </div>
@endsection
