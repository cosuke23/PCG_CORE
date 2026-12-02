@extends('layouts.admin')

@section('title', 'PMC leave monitoring')

@section('content')
    @php $issues = $noDebit->count() + $doubleDebit->count() + $overlaps->count(); @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $issues === 0 ? 'No leave-ledger discrepancy found' : ($issues === 1 ? '1 leave-ledger discrepancy to check' : $issues . ' leave-ledger discrepancies to check') }}, {{ $pendingAging->count() }} pending {{ $pendingAging->count() === 1 ? 'request' : 'requests' }}</h2>
                <p>Monitoring only. PMC verifies completeness, reconciles balances and records authorized corrections; approving leave stays with the unit / command chain. As of {{ now('Asia/Manila')->format('M j, Y g:i A') }} (Asia/Manila).</p>
            </div>
            <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.dashboard', 'PMC') }}">PMC dashboard</a>
        </div>

        @if ($policy && $policy->status !== 'active')
            <div class="pcg-alert pcg-alert--warning" role="note">Leave counting rules: policy confirmation required. {{ $policy->missing }}</div>
        @endif

        <section class="pcg-card" aria-labelledby="disc-h">
            <div class="pcg-card__header"><h3 id="disc-h">Ledger discrepancies</h3></div>
            <div class="pcg-card__body">
                <p class="pcg-help">Found from the ledger itself, without any entitlement rule. Open a “Leave balance verification” case for the member to record the review and any authorized correction.</p>
                <ul class="pcg-list">
                    @foreach ($noDebit as $l)<li><span class="pcg-badge pcg-badge--warning">Approved, not deducted</span> leave #{{ $l->id }} · <span class="pcg-mono">{{ $l->serial_number }}</span> · {{ $l->start_date }} – {{ $l->end_date }}</li>@endforeach
                    @foreach ($doubleDebit as $d)<li><span class="pcg-badge pcg-badge--danger">Deducted {{ $d->n }} times</span> leave #{{ $d->leave_request_id }} · <span class="pcg-mono">{{ $d->serial_number }}</span></li>@endforeach
                    @foreach ($overlaps as $o)<li><span class="pcg-badge pcg-badge--warning">Overlapping approved leave</span> #{{ $o->a_id }} and #{{ $o->b_id }} · <span class="pcg-mono">{{ $o->serial_number }}</span></li>@endforeach
                    @if ($issues === 0)<li>Nothing to check.</li>@endif
                </ul>
                <a class="pcg-btn pcg-btn--secondary pcg-mt" href="{{ route('admin.units.create', ['PMC', 'type' => 'pmc_leave_check']) }}">Verify Leave Balance</a>
            </div>
        </section>

        <section class="pcg-card pcg-mt" aria-labelledby="pend-h">
            <div class="pcg-card__header"><h3 id="pend-h">Pending requests, oldest first</h3></div>
            @if ($pendingAging->isEmpty())
                <p class="pcg-empty">No leave request is waiting.</p>
            @else
                <div class="pcg-table-wrap"><table class="pcg-table">
                    <thead><tr><th scope="col">Request</th><th scope="col">Unit</th><th scope="col">Dates</th><th scope="col" class="pcg-nowrap">Waiting</th></tr></thead>
                    <tbody>
                        @foreach ($pendingAging as $l)
                            <tr><td>#{{ $l->id }} · {{ \App\Support\LeaveTypes::label($l->leave_type) }} <span class="pcg-table__muted pcg-mono">{{ $l->serial_number }}</span></td>
                                <td>{{ $l->mother_unit }}</td><td>{{ $l->start_date }} – {{ $l->end_date }} ({{ $l->days }} d)</td>
                                <td class="pcg-num">{{ \Illuminate\Support\Carbon::parse($l->created_at)->diffInDays(now()) }} days</td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
    </div>
@endsection
