@extends('layouts.admin')

@section('title', 'Attendance enrolment and time clocks')

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $enrollments->count() === 1 ? '1 person is' : $enrollments->count() . ' people are' }} enrolled for attendance on {{ $devices->count() === 1 ? '1 time clock' : $devices->count() . ' time clocks' }}</h2>
                <p>Enrol each Non-Uniformed Personnel with the user number the office time clock knows them by (the "AC-No." or "User ID" on the device). Punches are matched by that number, or by the serial number when a file has one. Absences count only from the day a person is enrolled.</p>
            </div>
            <div class="pcg-actions">
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.attendance.import') }}"><i class="fa-solid fa-file-import" aria-hidden="true"></i> Import time clock log</a>
                <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.attendance.index') }}">Today's attendance</a>
            </div>
        </div>

        <section class="pcg-card pcg-mb" aria-labelledby="as-enrol">
            <div class="pcg-card__header"><h3 id="as-enrol">Enrol a person</h3></div>
            <div class="pcg-card__body">
                <form method="POST" action="{{ route('admin.attendance.enroll') }}" class="pcg-form-grid">
                    @csrf
                    <div class="pcg-field"><label class="pcg-label" for="as-serial">Serial number</label><input class="pcg-input pcg-mono" id="as-serial" name="serial_number" required maxlength="100" value="{{ old('serial_number') }}"></div>
                    <div class="pcg-field"><label class="pcg-label" for="as-dev">User number on the time clock</label><input class="pcg-input pcg-mono" id="as-dev" name="device_user_id" maxlength="40" value="{{ old('device_user_id') }}"></div>
                    <div class="pcg-field"><label class="pcg-label" for="as-start">Own start time (optional)</label><input class="pcg-input" type="time" id="as-start" name="work_start" value="{{ old('work_start') }}" placeholder="{{ $hours[0] }}"></div>
                    <div class="pcg-field"><label class="pcg-label" for="as-end">Own end time (optional)</label><input class="pcg-input" type="time" id="as-end" name="work_end" value="{{ old('work_end') }}" placeholder="{{ $hours[1] }}"></div>
                    <div><button type="submit" class="pcg-btn pcg-btn--cta">Enrol</button></div>
                </form>
                <p class="pcg-table__muted">Leave the times empty to use the office hours ({{ $hours[0] }}–{{ $hours[1] }}). The person must already be in the personnel records (Registrations).</p>
            </div>
        </section>

        <section class="pcg-card pcg-mb" aria-labelledby="as-list">
            <div class="pcg-card__header"><h3 id="as-list">Enrolled</h3></div>
            @if ($enrollments->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">Nobody enrolled yet.</p></div>
            @else
                <table class="pcg-table">
                    <thead><tr><th scope="col">Name</th><th scope="col">Unit</th><th scope="col">User number</th><th scope="col">Hours</th><th scope="col">Since</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($enrollments as $r)
                            <tr>
                                <td><a href="{{ route('admin.attendance.person', $r->person->id) }}"><strong>{{ $r->person->full_name }}</strong></a><br><span class="pcg-mono">{{ $r->person->serial_number }}</span></td>
                                <td>{{ $r->person->currentAssignment?->orgUnit?->code ?? '—' }}</td>
                                <td class="pcg-mono">{{ $r->e->device_user_id ?? '—' }}</td>
                                <td>{{ ($r->e->work_start || $r->e->work_end) ? ($r->e->work_start ?: $hours[0]) . '–' . ($r->e->work_end ?: $hours[1]) : 'Office hours' }}</td>
                                <td>{{ \Illuminate\Support\Carbon::parse($r->e->created_at)->timezone('Asia/Manila')->format('M j, Y') }}</td>
                                <td>
                                    <details class="pcg-disclosure">
                                        <summary class="pcg-btn pcg-btn--ghost pcg-btn--sm">Stop tracking</summary>
                                        <form method="POST" action="{{ route('admin.attendance.unenroll', $r->e->id) }}" class="pcg-stack">
                                            @csrf
                                            <label class="pcg-label" for="un-{{ $r->e->id }}">Reason</label>
                                            <input class="pcg-input" id="un-{{ $r->e->id }}" name="reason" required maxlength="500">
                                            <button type="submit" class="pcg-btn pcg-btn--secondary pcg-btn--sm" data-pcg-confirm="Their punches stay on record; new punches for their user number will be refused." data-pcg-confirm-ok="Stop tracking">Stop tracking</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section class="pcg-card" aria-labelledby="as-dev-h">
            <div class="pcg-card__header"><h3 id="as-dev-h">Time clocks</h3></div>
            <div class="pcg-card__body">
                <p class="pcg-table__muted">Register each office time clock. A clock that sends punches by itself (or through a small program on an office PC) needs an API client with the "attendance.write" scope (Security, API clients); only that client may send for it. Clocks you read with a USB stick or their own software need no client: export the log and import it here.</p>
            </div>
            @if ($devices->isNotEmpty())
                <table class="pcg-table">
                    <thead><tr><th scope="col">Code</th><th scope="col">Name and place</th><th scope="col">Unit</th><th scope="col">Sends through</th><th scope="col">Last punches</th><th scope="col">State</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($devices as $d)
                            <tr>
                                <td class="pcg-mono">{{ $d->code }}</td>
                                <td>{{ $d->name }}@if ($d->location)<br><span class="pcg-table__muted">{{ $d->location }}</span>@endif</td>
                                <td>{{ $d->unit_code ?? '—' }}</td>
                                <td>{{ $d->client_name ?? 'File import only' }}</td>
                                <td>{{ $d->last_seen_at ? \Illuminate\Support\Carbon::parse($d->last_seen_at)->timezone('Asia/Manila')->format('M j, g:i A') : 'Never' }}</td>
                                <td>@if ($d->is_active)<span class="pcg-badge pcg-badge--success">Active</span>@else<span class="pcg-badge">Off</span>@endif</td>
                                <td>
                                    <details class="pcg-disclosure">
                                        <summary class="pcg-btn pcg-btn--ghost pcg-btn--sm">Edit</summary>
                                        <form method="POST" action="{{ route('admin.attendance.devices.update', $d->id) }}" class="pcg-stack">
                                            @csrf
                                            @include('admin.attendance.partials.device-fields', ['d' => $d, 'prefix' => 'd' . $d->id])
                                            <label class="pcg-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($d->is_active)> Active</label>
                                            <button type="submit" class="pcg-btn pcg-btn--secondary pcg-btn--sm">Save</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            <div class="pcg-card__body">
                <details class="pcg-disclosure">
                    <summary class="pcg-btn pcg-btn--secondary">Add a time clock</summary>
                    <form method="POST" action="{{ route('admin.attendance.devices.store') }}" class="pcg-form-grid">
                        @csrf
                        @include('admin.attendance.partials.device-fields', ['d' => null, 'prefix' => 'new'])
                        <div><button type="submit" class="pcg-btn pcg-btn--secondary">Add time clock</button></div>
                    </form>
                </details>
            </div>
        </section>
    </div>
@endsection
