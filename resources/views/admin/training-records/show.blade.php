@extends('layouts.admin')

@section('title', 'Training session')

@section('content')
    @php
        $present = $people->where('attended', true)->count();
        $aud = \App\Support\SystemTraining::AUDIENCES;
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $s->status === 'held' ? $present . ' of ' . $people->count() . ' attended' : ($s->status === 'cancelled' ? 'Cancelled' : $people->count() . ' listed for this session') }}</h2>
                <p>{{ $s->title }} · {{ \Illuminate\Support\Carbon::parse($s->session_date)->format('F j, Y') }}@if ($s->start_time) · {{ $s->start_time }}@if ($s->end_time)–{{ $s->end_time }}@endif @endif</p>
            </div>
            <div class="pcg-actions">
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.training-records.print', $s->id) }}"><i class="fa-solid fa-print" aria-hidden="true"></i> Attendance sheet</a>
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.training-records.index') }}">All sessions</a>
            </div>
        </div>

        <section class="pcg-card pcg-mb">
            <div class="pcg-card__body">
                <dl class="pcg-dl">
                    <div><dt>Audience</dt><dd>{{ $aud[$s->audience] ?? $s->audience }}</dd></div>
                    <div><dt>Unit</dt><dd>{{ $unit?->code ?? 'All units' }}</dd></div>
                    <div><dt>Venue</dt><dd>{{ $s->venue ?: '—' }}</dd></div>
                    <div><dt>Trainer</dt><dd>{{ $s->trainer ?: '—' }}</dd></div>
                    <div><dt>Status</dt><dd>{{ \App\Support\SystemTraining::STATUSES[$s->status] }}@if ($s->cancel_reason) · {{ $s->cancel_reason }}@endif</dd></div>
                    @if ($manual)<div><dt>Manual</dt><dd><a href="{{ route('admin.help.show', $manual) }}">{{ \App\Http\Controllers\HelpController::MANUALS[$manual]['title'] }}</a></dd></div>@endif
                    @if ($s->agenda)<div><dt>Agenda</dt><dd style="white-space: pre-line">{{ $s->agenda }}</dd></div>@endif
                </dl>
            </div>
        </section>

        <section class="pcg-card pcg-mb" aria-labelledby="att-h">
            <div class="pcg-card__header"><h3 id="att-h">Participants</h3></div>
            @if ($people->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">Nobody listed yet.</p></div>
            @else
                <form method="POST" action="{{ route('admin.training-records.attendance', $s->id) }}">
                    @csrf
                    <table class="pcg-table">
                        <thead><tr><th scope="col">Present</th><th scope="col">Name</th><th scope="col">Serial number</th><th scope="col">Unit</th><th scope="col">Role</th><th scope="col">Remarks</th>@if ($canManage && $s->status === 'planned')<th scope="col"></th>@endif</tr></thead>
                        <tbody>
                            @foreach ($people as $p)
                                <tr>
                                    <td><input type="checkbox" name="present[]" value="{{ $p->id }}" aria-label="{{ $p->participant_name }} was present" @checked($p->attended) @disabled(!$canManage || $s->status === 'cancelled')></td>
                                    <td>{{ trim(($p->rank ?? '') . ' ' . $p->participant_name) }}</td>
                                    <td class="pcg-mono">{{ $p->serial_number ?? 'Guest' }}</td>
                                    <td>{{ $p->unit ?? '—' }}</td>
                                    <td>{{ $p->role ?? '—' }}</td>
                                    <td>@if ($canManage && $s->status !== 'cancelled')<input class="pcg-input" name="remarks[{{ $p->id }}]" maxlength="255" value="{{ $p->remarks }}" aria-label="Remarks for {{ $p->participant_name }}">@else{{ $p->remarks }}@endif</td>
                                    @if ($canManage && $s->status === 'planned')
                                        <td><button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit" form="rm{{ $p->id }}">Remove</button></td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($canManage && $s->status !== 'cancelled')
                        <div class="pcg-card__body"><button class="pcg-btn pcg-btn--cta" type="submit">Save attendance</button></div>
                    @endif
                </form>
                @if ($canManage && $s->status === 'planned')
                    @foreach ($people as $p)
                        <form id="rm{{ $p->id }}" method="POST" action="{{ route('admin.training-records.remove', [$s->id, $p->id]) }}">@csrf</form>
                    @endforeach
                @endif
            @endif
        </section>

        @if ($canManage && $s->status !== 'cancelled')
            <section class="pcg-card pcg-mb" aria-labelledby="add-h">
                <div class="pcg-card__header"><h3 id="add-h">Add a participant</h3></div>
                <div class="pcg-card__body">
                    <form method="POST" action="{{ route('admin.training-records.add', $s->id) }}" class="pcg-form">
                        @csrf
                        <div class="pcg-field"><label class="pcg-label" for="p-serial">Serial number (fills in name, rank and unit)</label><input class="pcg-input" id="p-serial" name="serial_number" maxlength="50" value="{{ old('serial_number') }}">@error('serial_number')<p class="pcg-field__error">{{ $message }}</p>@enderror</div>
                        <div class="pcg-field"><label class="pcg-label" for="p-name">Or the name of a guest</label><input class="pcg-input" id="p-name" name="participant_name" maxlength="150" value="{{ old('participant_name') }}"></div>
                        <div class="pcg-field"><label class="pcg-label" for="p-unit">Guest's office or unit</label><input class="pcg-input" id="p-unit" name="unit" maxlength="100" value="{{ old('unit') }}"></div>
                        <div class="pcg-field"><label class="pcg-label" for="p-role">Uses the HRMIS as</label><input class="pcg-input" id="p-role" name="role" maxlength="50" value="{{ old('role') }}" placeholder="e.g. Unit checker"></div>
                        <button class="pcg-btn pcg-btn--secondary" type="submit">Add</button>
                    </form>
                </div>
            </section>

            <section class="pcg-card" aria-labelledby="st-h">
                <div class="pcg-card__header"><h3 id="st-h">Session status</h3></div>
                <div class="pcg-card__body">
                    <form method="POST" action="{{ route('admin.training-records.status', $s->id) }}" class="pcg-form">
                        @csrf
                        <div class="pcg-field">
                            <label class="pcg-label" for="s-st">Mark as</label>
                            <select class="pcg-input" id="s-st" name="status">
                                @foreach (\App\Support\SystemTraining::STATUSES as $k => $l)@if ($k !== $s->status)<option value="{{ $k }}">{{ $l }}</option>@endif @endforeach
                            </select>
                        </div>
                        <div class="pcg-field"><label class="pcg-label" for="s-reason">Reason (when cancelling)</label><input class="pcg-input" id="s-reason" name="cancel_reason" maxlength="500">@error('cancel_reason')<p class="pcg-field__error">{{ $message }}</p>@enderror</div>
                        <button class="pcg-btn pcg-btn--secondary" type="submit">Save status</button>
                    </form>
                </div>
            </section>
        @endif
    </div>
@endsection
