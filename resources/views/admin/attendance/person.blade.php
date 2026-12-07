@extends('layouts.admin')

@section('title', 'Attendance · ' . $person->full_name)

@section('content')
    @php
        $prev = $month->copy()->subMonth()->format('Y-m');
        $next = $month->copy()->addMonth()->format('Y-m');
        $badge = ['present' => 'pcg-badge--success', 'late' => 'pcg-badge--warning', 'incomplete' => 'pcg-badge--warning', 'absent' => 'pcg-badge--danger', 'on_leave' => 'pcg-badge--info'];
        $t = $totals;
        $sources = ['import' => 'Time clock file', 'api' => 'Time clock', 'manual' => 'Added by HR'];
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $person->full_name }}: {{ $t['present'] }} of {{ $t['working_days'] }} working days present in {{ $month->format('F Y') }}</h2>
                <p><span class="pcg-mono">{{ $person->serial_number }}</span> · {{ $person->currentAssignment?->orgUnit?->code ?? 'No unit' }}
                    · @if ($enrollment) user number {{ $enrollment->device_user_id ?? 'not set' }} @else <strong>not enrolled</strong> @endif
                    · {{ $t['absent'] }} absent, {{ $t['late'] }} late ({{ \App\Support\Attendance::minutes($t['late_minutes']) }}), undertime {{ \App\Support\Attendance::minutes($t['undertime_minutes']) }}</p>
            </div>
            <div class="pcg-actions">
                <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.attendance.person', ['personnel' => $person->id, 'month' => $prev]) }}"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> {{ $month->copy()->subMonth()->format('M') }}</a>
                <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.attendance.person', ['personnel' => $person->id, 'month' => $next]) }}">{{ $month->copy()->addMonth()->format('M') }} <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.attendance.dtr', ['personnel' => $person->id, 'month' => $month->format('Y-m')]) }}"><i class="fa-solid fa-print" aria-hidden="true"></i> Daily time record</a>
            </div>
        </div>

        <section class="pcg-card pcg-mb" aria-labelledby="ap-days">
            <div class="pcg-card__header"><h3 id="ap-days">{{ $month->format('F Y') }}</h3></div>
            <table class="pcg-table">
                <thead><tr><th scope="col">Day</th><th scope="col" class="pcg-num">Time in</th><th scope="col" class="pcg-num">Time out</th><th scope="col" class="pcg-num">Late</th><th scope="col" class="pcg-num">Undertime</th><th scope="col" class="pcg-num">Worked</th><th scope="col">Status</th><th scope="col">Punches</th></tr></thead>
                <tbody>
                    @foreach ($days as $d)
                        <tr>
                            <td class="lcr-nowrap">{{ \Illuminate\Support\Carbon::parse($d->date)->format('D j') }}</td>
                            <td class="pcg-num">{{ $d->in ?? '—' }}</td>
                            <td class="pcg-num">{{ $d->out ?? '—' }}</td>
                            <td class="pcg-num">{{ $d->late ? $d->late . ' min' : '—' }}</td>
                            <td class="pcg-num">{{ $d->undertime ? $d->undertime . ' min' : '—' }}</td>
                            <td class="pcg-num">{{ \App\Support\Attendance::minutes($d->worked) }}</td>
                            <td>@if (!in_array($d->status, ['rest_day', 'pending', 'not_enrolled'], true))<span class="pcg-badge {{ $badge[$d->status] ?? '' }}">{{ \App\Support\Attendance::STATUSES[$d->status] }}</span>@else<span class="pcg-table__muted">{{ \App\Support\Attendance::STATUSES[$d->status] }}</span>@endif</td>
                            <td>
                                @foreach ($d->punches as $p)
                                    <span class="pcg-badge" title="{{ $sources[$p->source] ?? $p->source }}">{{ substr($p->punched_at, 11, 5) }}{{ $p->direction ? ' ' . $p->direction : '' }}</span>
                                    @if ($canManage)
                                        <details class="pcg-disclosure">
                                            <summary class="pcg-btn pcg-btn--ghost pcg-btn--sm" aria-label="Void the punch at {{ substr($p->punched_at, 11, 5) }}">Void</summary>
                                            <form method="POST" action="{{ route('admin.attendance.void', $p->id) }}" class="pcg-stack">
                                                @csrf
                                                <label class="pcg-label" for="void-{{ $p->id }}">Why is this punch wrong?</label>
                                                <input class="pcg-input" id="void-{{ $p->id }}" name="reason" required maxlength="500">
                                                <button type="submit" class="pcg-btn pcg-btn--secondary pcg-btn--sm" data-pcg-confirm="The punch stays on the record, crossed out, and is no longer counted." data-pcg-confirm-ok="Void punch">Void punch</button>
                                            </form>
                                        </details>
                                    @endif
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        @if ($voided->isNotEmpty())
            <section class="pcg-card pcg-mb" aria-labelledby="ap-void">
                <div class="pcg-card__header"><h3 id="ap-void">Voided punches</h3></div>
                <table class="pcg-table">
                    <thead><tr><th scope="col">Punch</th><th scope="col">From</th><th scope="col">Voided</th><th scope="col">Reason</th></tr></thead>
                    <tbody>
                        @foreach ($voided as $v)
                            <tr><td><s>{{ \Illuminate\Support\Carbon::parse($v->punched_at)->format('M j, H:i') }}</s></td><td>{{ $sources[$v->source] ?? $v->source }}</td>
                                <td>{{ \Illuminate\Support\Carbon::parse($v->voided_at)->timezone('Asia/Manila')->format('M j, g:i A') }}</td><td>{{ $v->void_reason }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif

        @if ($canManage && $enrollment)
            <section class="pcg-card" aria-labelledby="ap-add">
                <div class="pcg-card__header"><h3 id="ap-add">Add a missing punch</h3></div>
                <div class="pcg-card__body">
                    <p class="pcg-table__muted">For a time clock that was down, or official business away from the office. The reason stays on the record and in the audit log.</p>
                    <form method="POST" action="{{ route('admin.attendance.punch', $person->id) }}" class="pcg-form-grid">
                        @csrf
                        <div class="pcg-field"><label class="pcg-label" for="ap-date">Date</label><input class="pcg-input" type="date" id="ap-date" name="date" required value="{{ old('date') }}" max="{{ \App\Support\Attendance::now()->toDateString() }}"></div>
                        <div class="pcg-field"><label class="pcg-label" for="ap-time">Time</label><input class="pcg-input" type="time" id="ap-time" name="time" required value="{{ old('time') }}"></div>
                        <div class="pcg-field"><label class="pcg-label" for="ap-dir">Time in or out</label>
                            <select class="pcg-input" id="ap-dir" name="direction"><option value="in" @selected(old('direction') === 'in')>Time in</option><option value="out" @selected(old('direction') === 'out')>Time out</option></select></div>
                        <div class="pcg-field"><label class="pcg-label" for="ap-reason">Reason</label><input class="pcg-input" id="ap-reason" name="reason" required maxlength="500" value="{{ old('reason') }}"></div>
                        <div><button type="submit" class="pcg-btn pcg-btn--cta">Add punch</button></div>
                    </form>
                </div>
            </section>
        @endif
    </div>
@endsection
