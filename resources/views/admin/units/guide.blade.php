@extends('layouts.admin')

@section('title', 'How ' . $code . ' works')

@section('content')
    @php $issues = array_merge($readiness['missing'], $readiness['same_person']); @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $code }} handles {{ count($types) }} {{ count($types) === 1 ? 'kind of case' : 'kinds of case' }}, each step taken by a named role</h2>
                <p>{{ $about }}</p>
                <p class="pcg-help">Your roles here: {{ $roles ? implode(', ', $roles) : 'none (oversight, read-only)' }}. This page is built from the same settings the system checks, so it always matches what each step allows.</p>
            </div>
            <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.dashboard', $code) }}">Dashboard</a>
        </div>

        <section class="pcg-card" aria-labelledby="sep-h" id="separation">
            <div class="pcg-card__header"><h3 id="sep-h">Why some steps need a second person</h3></div>
            <div class="pcg-card__body">
                <ul class="pcg-list">
                    <li>The person who prepared or submitted a case never approves it or records its decision, order or outcome, even when they hold the approver or recorder role.</li>
                    <li>Some steps also exclude whoever took an earlier step (for example, whoever recorded a board recommendation does not record the approval).</li>
                    <li>Approver and recorder only record a decision the competent authority made, with its reference. The system never decides on its own and never gives anyone a role automatically.</li>
                    <li>Restricted cases are opened and worked only by sensitive handlers (or the person the case is assigned to). A super admin designates handlers.</li>
                    <li>Two people saving the same case at once: the second save is refused and asks to reload, so nothing is overwritten.</li>
                </ul>
                @if ($issues)
                    <div class="pcg-alert pcg-alert--warning" role="status">
                        <strong>With the current staff, {{ count($issues) }} {{ count($issues) === 1 ? 'step cannot' : 'steps cannot' }} be taken in {{ $code }}:</strong>
                        <ul class="pcg-list">@foreach ($issues as $i)<li>{{ $i }}</li>@endforeach</ul>
                        A super admin adds staff and roles on Units, staff and policies.
                    </div>
                @else
                    <p class="pcg-alert pcg-alert--success" role="status">Every step in {{ $code }} has someone who can take it.</p>
                @endif
            </div>
        </section>

        @foreach ($types as $type => $def)
            <section class="pcg-card pcg-mt" aria-labelledby="t-{{ $type }}">
                <div class="pcg-card__header">
                    <h3 id="t-{{ $type }}">{{ $def['label'] }}</h3>
                    @if (!empty($def['handlers_only']))<span class="pcg-badge pcg-badge--danger">Sensitive handlers only</span>
                    @elseif (!empty($def['restricted']))<span class="pcg-badge pcg-badge--warning">Restricted</span>@endif
                </div>
                <div class="pcg-card__body">
                    <p class="pcg-help">A processor{{ !empty($def['handlers_only']) || !empty($def['restricted']) ? ' who is a sensitive handler' : '' }} files it; it starts as <strong>{{ reset($def['statuses']) }}</strong>. Stages: {{ implode(' · ', $def['statuses']) }}.</p>
                    <div class="pcg-table-wrap"><table class="pcg-table">
                        <thead><tr><th scope="col">Step</th><th scope="col">When the case is</th><th scope="col">It becomes</th><th scope="col">Who</th><th scope="col">What it needs</th><th scope="col">Never by</th></tr></thead>
                        <tbody>
                            @foreach ($steps[$type] as $s)
                                <tr>
                                    <td><strong>{{ $s['label'] }}</strong></td>
                                    <td>{{ implode(', ', $s['from']) }}</td>
                                    <td>{{ $s['to'] }}</td>
                                    <td><span class="pcg-badge {{ in_array($s['role'], $roles, true) ? 'pcg-badge--success' : '' }}" title="{{ $roleNames[$s['role']] ?? '' }}">{{ str_replace('_', ' ', $s['role']) }}</span></td>
                                    <td>{{ $s['needs'] ? ucfirst(implode(', ', $s['needs'])) : '—' }}</td>
                                    <td>{{ $s['not_by'] ? ucfirst(implode('; ', $s['not_by'])) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                    @if ($code === 'RBAS')<p class="pcg-help">Approval is not payment. "Paid" is recorded only from the responsible office's outcome, with the document attached.</p>@endif
                    @if ($type === 'pmc_absence')<p class="pcg-help">An absence is never AWOL by itself. AWOL is recorded only from the official order, with the order attached.</p>@endif
                    @if ($type === 'cmc_promotion')<p class="pcg-help">The rank of record changes only when the Promotion Order is recorded, on its date, and the promotion history is kept.</p>@endif
                </div>
            </section>
        @endforeach

        <section class="pcg-card pcg-mt" aria-labelledby="roles-h">
            <div class="pcg-card__header"><h3 id="roles-h">Roles</h3></div>
            <div class="pcg-card__body">
                <ul class="pcg-list">@foreach ($roleNames as $k => $l)<li>{{ $l }}@if (in_array($k, $roles, true)) <span class="pcg-badge pcg-badge--success">yours</span>@endif</li>@endforeach</ul>
                <p class="pcg-help">A unit head also prepares and reviews; approver, recorder and sensitive handler are never implied by another role.</p>
            </div>
        </section>
    </div>
@endsection
