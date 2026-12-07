@extends('layouts.admin')

@section('title', 'HRMIS training records')

@section('content')
    @php
        $planned = $list->where('status', 'planned')->count();
        $tone = ['planned' => 'info', 'held' => 'success', 'cancelled' => 'danger'];
        $aud = \App\Support\SystemTraining::AUDIENCES;
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $planned === 0 ? 'No HRMIS training sessions are' : ($planned === 1 ? '1 HRMIS training session is' : $planned . ' HRMIS training sessions are') }} planned</h2>
                <p>The training program for HRMIS users and who attended each session. Each audience trains on its user manual. Print the attendance sheet for signatures and record who was present.</p>
            </div>
            <div class="pcg-actions">
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.training-records.export') }}" data-pcg-no-busy><i class="fa-solid fa-file-csv" aria-hidden="true"></i> Attendance CSV</a>
            </div>
        </div>

        <section class="pcg-card pcg-mb" aria-labelledby="cov-h">
            <div class="pcg-card__header"><h3 id="cov-h">People trained, by audience (held sessions)</h3></div>
            <div class="pcg-card__body">
                <table class="pcg-table">
                    <thead><tr><th scope="col">Audience</th><th scope="col">People trained</th></tr></thead>
                    <tbody>
                        @foreach ($aud as $k => $l)
                            <tr><td>{{ $l }}</td><td class="pcg-num">{{ (int) ($byAudience[$k] ?? 0) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <form method="GET" class="pcg-filters" action="{{ route('admin.training-records.index') }}">
            <div class="pcg-field">
                <label class="pcg-label" for="f-st">Status</label>
                <select class="pcg-input" id="f-st" name="status">
                    <option value="">All</option>
                    @foreach (\App\Support\SystemTraining::STATUSES as $k => $l)<option value="{{ $k }}" @selected(($f['status'] ?? null) === $k)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="pcg-field">
                <label class="pcg-label" for="f-aud">Audience</label>
                <select class="pcg-input" id="f-aud" name="audience">
                    <option value="">All</option>
                    @foreach ($aud as $k => $l)<option value="{{ $k }}" @selected(($f['audience'] ?? null) === $k)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div><button class="pcg-btn pcg-btn--secondary" type="submit">Show</button></div>
        </form>

        <section class="pcg-card pcg-mb">
            @if ($list->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">No sessions yet.</p></div>
            @else
                <table class="pcg-table">
                    <thead><tr><th scope="col">Date</th><th scope="col">Session</th><th scope="col">Audience</th><th scope="col">Unit</th><th scope="col">Present / listed</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach ($list as $s)
                            @php $a = $att[$s->id] ?? null; @endphp
                            <tr>
                                <td class="pcg-num">{{ \Illuminate\Support\Carbon::parse($s->session_date)->format('M j, Y') }}</td>
                                <td><a href="{{ route('admin.training-records.show', $s->id) }}">{{ $s->title }}</a>@if ($s->venue)<br><span class="pcg-table__muted">{{ $s->venue }}</span>@endif</td>
                                <td>{{ $aud[$s->audience] ?? $s->audience }}</td>
                                <td>{{ $s->org_unit_id ? ($unitNames[$s->org_unit_id] ?? '—') : 'All units' }}</td>
                                <td class="pcg-num">{{ (int) ($a->present ?? 0) }} / {{ (int) ($a->listed ?? 0) }}</td>
                                <td><span class="pcg-badge pcg-badge--{{ $tone[$s->status] ?? 'info' }}">{{ \App\Support\SystemTraining::STATUSES[$s->status] ?? $s->status }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        @if ($canManage)
            <section class="pcg-card" aria-labelledby="new-h">
                <div class="pcg-card__header"><h3 id="new-h">Plan a session</h3></div>
                <div class="pcg-card__body">
                    <form method="POST" action="{{ route('admin.training-records.store') }}" class="pcg-form">
                        @csrf
                        <div class="pcg-field"><label class="pcg-label" for="n-title">Title</label><input class="pcg-input" id="n-title" name="title" maxlength="200" required value="{{ old('title') }}" placeholder="e.g. HRMIS for unit checkers: document and leave review"></div>
                        <div class="pcg-field">
                            <label class="pcg-label" for="n-aud">Audience</label>
                            <select class="pcg-input" id="n-aud" name="audience" required>
                                @foreach ($aud as $k => $l)<option value="{{ $k }}" @selected(old('audience') === $k)>{{ $l }}</option>@endforeach
                            </select>
                        </div>
                        <div class="pcg-field"><label class="pcg-label" for="n-date">Date</label><input class="pcg-input" type="date" id="n-date" name="session_date" required value="{{ old('session_date') }}"></div>
                        <div class="pcg-field"><label class="pcg-label" for="n-start">Starts</label><input class="pcg-input" type="time" id="n-start" name="start_time" value="{{ old('start_time') }}"></div>
                        <div class="pcg-field"><label class="pcg-label" for="n-end">Ends</label><input class="pcg-input" type="time" id="n-end" name="end_time" value="{{ old('end_time') }}"></div>
                        <div class="pcg-field"><label class="pcg-label" for="n-venue">Venue</label><input class="pcg-input" id="n-venue" name="venue" maxlength="200" value="{{ old('venue') }}"></div>
                        <div class="pcg-field"><label class="pcg-label" for="n-trainer">Trainer</label><input class="pcg-input" id="n-trainer" name="trainer" maxlength="200" value="{{ old('trainer') }}"></div>
                        <div class="pcg-field">
                            <label class="pcg-label" for="n-unit">Unit holding it</label>
                            <select class="pcg-input" id="n-unit" name="org_unit_id" @required(!$orgWide)>
                                @if ($orgWide)<option value="">All units</option>@endif
                                @foreach ($units as $u)<option value="{{ $u->id }}" @selected((int) old('org_unit_id') === (int) $u->id)>{{ str_repeat('— ', (int) ($u->depth ?? 0)) }}{{ $u->code }}</option>@endforeach
                            </select>
                        </div>
                        <div class="pcg-field"><label class="pcg-label" for="n-agenda">Agenda (one topic per line)</label><textarea class="pcg-input" id="n-agenda" name="agenda" maxlength="5000" rows="5">{{ old('agenda') }}</textarea></div>
                        <button class="pcg-btn pcg-btn--cta" type="submit">Add session</button>
                    </form>
                </div>
            </section>
        @endif
    </div>
@endsection
