@extends('layouts.admin')

@section('title', $case->reference_no)

@section('content')
    @php
        $status = $def['statuses'][$case->status] ?? $case->status;
        $code = $unit->code;
        $data = \App\Support\Units\UnitCases::data($case);
        $isHead = in_array('head', $roles, true);
        $canProcess = in_array('processor', $roles, true);
        $balances = null;
        if ($case->case_type === 'pmc_leave_check' && $person) {
            $memberId = \Illuminate\Support\Facades\DB::table('users')->whereRaw('UPPER(TRIM(serial_number)) = ?', [\App\Models\Personnel::normalizeSerial($person->serial_number)])->whereRaw('LOWER(TRIM(status)) = ?', ['approved'])->value('id');
            $balances = $memberId ? \App\Support\LeaveCredits::balances((int) $memberId) : [];
        }
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <p class="pcg-mono pcg-help">{{ $case->reference_no }}</p>
                <h2>{{ $case->title }} is “{{ $status }}”</h2>
                <p>{{ $def['label'] }} · {{ $code }}
                    @if ($case->restricted)<span class="pcg-badge pcg-badge--danger">Restricted</span>@endif
                    @if ($case->legal_hold)<span class="pcg-badge pcg-badge--warning">Legal hold</span>@endif</p>
            </div>
            <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.cases', [$code, 'type' => $case->case_type]) }}">Back to the list</a>
        </div>

        @include('auth.partials.alerts')
        @if ($case->case_type === 'pmc_absence')
            <div class="pcg-alert pcg-alert--info" role="note">An absence pending verification is <strong>not</strong> AWOL. The HRMIS never declares misconduct, stops salary or imposes a penalty; formal AWOL status is recorded only from the official order.</div>
        @elseif (in_array($case->case_type, ['rbas_retirement', 'rbas_claim'], true))
            <div class="pcg-alert pcg-alert--info" role="note">Approval here is not payment. A benefit counts as paid only when the responsible office's evidenced outcome is recorded. Eligibility and benefit formulas stay inactive until verified.</div>
        @elseif ($case->case_type === 'cmc_promotion')
            <div class="pcg-alert pcg-alert--info" role="note">CMC prepares and records; it does not decide. Recommendation, approval and the order come from the authorized board and approving authority, and the rank changes only with the recorded order and its effective date.</div>
        @endif

        <div class="pcg-grid pcg-grid--even">
            <section class="pcg-card" aria-labelledby="sum-h">
                <div class="pcg-card__header"><h3 id="sum-h">Summary</h3></div>
                <dl class="pcg-dl pcg-card__body">
                    <dt>Stage</dt><dd>{{ $status }}</dd>
                    @if ($case->category)<dt>Category</dt><dd>{{ config('pcg_units.categories.' . $case->category) }}</dd>@endif
                    @if ($case->scheme)<dt>Entry scheme</dt><dd>{{ config('pcg_units.schemes.' . $case->scheme) }}</dd>@endif
                    @if ($applicant)
                        <dt>Applicant</dt><dd>{{ trim($applicant->first_name . ' ' . $applicant->middle_name . ' ' . $applicant->last_name . ' ' . $applicant->suffix) }}</dd>
                        <dt>Contact</dt><dd>{{ $applicant->email ?: '—' }}{{ $applicant->contact_number ? ' · ' . $applicant->contact_number : '' }}</dd>
                        @if ($applicant->personnel_id)<dt>Personnel record</dt><dd>Linked {{ \Illuminate\Support\Carbon::parse($applicant->linked_at)->timezone('Asia/Manila')->format('M j, Y') }}</dd>@endif
                        @if ($otherApplications->isNotEmpty())<dt>Other applications</dt><dd>@foreach ($otherApplications as $o)<span class="pcg-mono">{{ $o->reference_no }}</span> ({{ $def['statuses'][$o->status] ?? $o->status }}) @endforeach</dd>@endif
                    @endif
                    @if ($person)
                        <dt>Person</dt><dd>{{ trim(optional($person->rank)->code . ' ' . $person->full_name) }} <span class="pcg-mono">{{ $person->serial_number }}</span></dd>
                        <dt>Operational unit</dt><dd>{{ optional(optional($person->currentAssignment)->orgUnit)->name ?? '—' }}</dd>
                        @if ($code === 'CMC')<dt>Career</dt><dd><a href="{{ route('admin.units.career', ['CMC', $person->id]) }}">Open career profile</a></dd>@endif
                    @endif
                    @if ($case->decision_reference)<dt>Decision / order reference</dt><dd>{{ $case->decision_reference }}</dd>@endif
                    @if ($case->decision_date)<dt>Decision date</dt><dd>{{ $case->decision_date }}</dd>@endif
                    @if ($case->effective_date)<dt>Effective date</dt><dd>{{ $case->effective_date }}</dd>@endif
                    @if (!empty($data['finance_outcome']))
                        <dt>Finance outcome</dt><dd>{{ ucfirst(str_replace('_', ' ', $data['finance_outcome']['result'])) }} · ref {{ $data['finance_outcome']['reference'] }} · {{ $data['finance_outcome']['date'] }}</dd>
                    @endif
                    @if ($case->policy_refs)<dt>Policy versions used</dt><dd class="pcg-mono">{{ collect(json_decode($case->policy_refs, true))->map(fn ($v, $k) => "$k v$v")->implode(', ') ?: 'none active (decision recorded from the authority\'s reference only)' }}</dd>@endif
                    @if ($balances !== null)
                        <dt>Leave balances now</dt><dd>@forelse ($balances as $b){{ $b['short'] }}: {{ $b['set'] ? \App\Support\LeaveCredits::fmt($b['balance']) : 'not set' }}{{ $b['held'] ? ' (' . \App\Support\LeaveCredits::fmt($b['held']) . ' held)' : '' }}; @empty No member account, so no leave ledger. @endforelse</dd>
                    @endif
                </dl>
            </section>

            <section class="pcg-card" aria-labelledby="act-h">
                <div class="pcg-card__header"><h3 id="act-h">Next steps</h3></div>
                <div class="pcg-card__body pcg-stack">
                    @forelse ($actions as $key => $a)
                        @php $t = $a['def']; @endphp
                        <details class="pcg-disclosure" @if ($a['allowed'] && $loop->first) open @endif>
                            <summary><strong>{{ $t['label'] }}</strong>
                                @if (!$a['allowed'])<span class="pcg-table__muted"> · {{ $a['problem'] }}</span>@endif</summary>
                            @if ($a['blocked'])<p class="pcg-alert pcg-alert--warning">{{ $a['blocked'] }}</p>@endif
                            @if ($a['allowed'])
                                <form method="POST" action="{{ route('admin.units.act', [$code, $case->id, $key]) }}">
                                    @csrf
                                    <input type="hidden" name="lock_version" value="{{ $case->lock_version }}">
                                    @if (!empty($t['reference']))
                                        <div class="pcg-field"><label class="pcg-label" for="ref-{{ $key }}">Order, decision or document reference</label>
                                            <input class="pcg-input" id="ref-{{ $key }}" name="reference" maxlength="200" required></div>
                                    @endif
                                    @if (!empty($t['date']))
                                        <div class="pcg-field"><label class="pcg-label" for="date-{{ $key }}">{{ in_array($t['hook'] ?? '', ['hrpc_appoint', 'cmc_order'], true) ? 'Effective date' : 'Date' }}</label>
                                            <input class="pcg-input" type="date" id="date-{{ $key }}" name="date" required></div>
                                    @endif
                                    @if (($t['hook'] ?? '') === 'hrpc_appoint')
                                        <div class="pcg-field"><label class="pcg-label" for="sn-{{ $key }}">Serial number in the order</label>
                                            <input class="pcg-input pcg-mono" id="sn-{{ $key }}" name="serial_number" maxlength="100" required>
                                            <p class="pcg-help">An existing personnel record with this serial is linked, never overwritten; otherwise one is created.</p></div>
                                        <div class="pcg-field"><label class="pcg-label" for="rk-{{ $key }}">Rank in the order (if any)</label>
                                            <select class="pcg-input" id="rk-{{ $key }}" name="rank_id"><option value="">None</option>
                                                @foreach ($ranks as $r)<option value="{{ $r->id }}">{{ $r->code }} – {{ $r->name }}</option>@endforeach</select></div>
                                    @endif
                                    @if (($t['hook'] ?? '') === 'rbas_outcome')
                                        <div class="pcg-field"><label class="pcg-label" for="oc-{{ $key }}">Outcome reported by the responsible office</label>
                                            <select class="pcg-input" id="oc-{{ $key }}" name="outcome" required><option value="">Choose…</option>
                                                <option value="paid">Paid (per finance record)</option><option value="released">Document / certificate released</option>
                                                <option value="not_paid">Not paid / not granted</option><option value="other">Other (state in the reason)</option></select></div>
                                    @endif
                                    <div class="pcg-field"><label class="pcg-label" for="rs-{{ $key }}">Reason or note{{ !empty($t['reason']) ? '' : ' (optional)' }}</label>
                                        <textarea class="pcg-input" id="rs-{{ $key }}" name="reason" rows="2" maxlength="2000" @required(!empty($t['reason']))></textarea></div>
                                    @if (!empty($t['evidence']))<p class="pcg-help">Needs the supporting order or document attached below first.</p>@endif
                                    <button type="submit" class="pcg-btn pcg-btn--primary"
                                        data-pcg-confirm="{{ $t['label'] }} for {{ $case->reference_no }}? This is recorded in the case history and the audit log." data-pcg-confirm-title="{{ $t['label'] }}" data-pcg-confirm-ok="{{ $t['label'] }}">{{ $t['label'] }}</button>
                                </form>
                            @endif
                        </details>
                    @empty
                        <p class="pcg-empty">No further step at this stage.</p>
                    @endforelse

                    @if ($isHead)
                        <form method="POST" action="{{ route('admin.units.assign', [$code, $case->id]) }}" class="pcg-inline-form">
                            @csrf
                            <label class="pcg-label" for="assign">Assign to</label>
                            <select class="pcg-input pcg-input--sm" id="assign" name="assigned_to">
                                @foreach ($staff as $s)<option value="{{ $s->id }}" @selected((int) $case->assigned_to === (int) $s->id)>{{ $s->name }}</option>@endforeach
                            </select>
                            <button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit">Assign</button>
                        </form>
                        <form method="POST" action="{{ route('admin.units.legal-hold', [$code, $case->id]) }}" class="pcg-inline-form">
                            @csrf
                            <input type="hidden" name="legal_hold" value="{{ $case->legal_hold ? 0 : 1 }}">
                            <label class="pcg-visually-hidden" for="lh-reason">Reason</label>
                            <input class="pcg-input pcg-input--sm" id="lh-reason" name="reason" required maxlength="2000" placeholder="Reason (required)">
                            <button class="pcg-btn pcg-btn--ghost pcg-btn--sm" type="submit">{{ $case->legal_hold ? 'Lift legal hold' : 'Place legal hold' }}</button>
                        </form>
                    @endif
                </div>
            </section>
        </div>

        @if ($editable)
            <section class="pcg-card pcg-mt" aria-labelledby="edit-h">
                <div class="pcg-card__header"><h3 id="edit-h">Details</h3></div>
                <form method="POST" action="{{ route('admin.units.update', [$code, $case->id]) }}" class="pcg-card__body">
                    @csrf
                    <input type="hidden" name="lock_version" value="{{ $case->lock_version }}">
                    @include('admin.units.partials.fields', ['values' => $values, 'locked' => ['category', 'scheme', 'cycle_id']])
                    <button type="submit" class="pcg-btn pcg-btn--secondary">Save details</button>
                </form>
            </section>
        @else
            <section class="pcg-card pcg-mt" aria-labelledby="det-h">
                <div class="pcg-card__header"><h3 id="det-h">Details</h3></div>
                <dl class="pcg-dl pcg-card__body">
                    @foreach ($def['fields'] as $fd)
                        @php $v = $values[$fd['name']] ?? null; @endphp
                        @if ($v !== null && $v !== '')
                            <dt>{{ $fd['label'] }}</dt>
                            <dd>{{ $fd['type'] === 'select' ? (\App\Support\Units\UnitCases::options($fd['options'])[$v] ?? $v) : ($fd['type'] === 'rank' ? optional($ranks->firstWhere('id', (int) $v))->code : $v) }}</dd>
                        @endif
                    @endforeach
                </dl>
            </section>
        @endif

        @if (!empty($def['items']))
            <section class="pcg-card pcg-mt" aria-labelledby="items-h">
                <div class="pcg-card__header"><h3 id="items-h">Programs, activities and projects</h3></div>
                @if ($items->isEmpty())
                    <p class="pcg-empty">No line yet.</p>
                @else
                    <div class="pcg-table-wrap"><table class="pcg-table">
                        <thead><tr><th scope="col">Issue / objective</th><th scope="col">Activity</th><th scope="col">Target / indicator</th><th scope="col">Office / schedule</th><th scope="col" class="pcg-nowrap">Budget</th><th scope="col" class="pcg-nowrap">Spent</th><th scope="col">Participants (F / M / other)</th></tr></thead>
                        <tbody>
                            @foreach ($items as $it)
                                <tr><td>{{ $it->issue }}<span class="pcg-table__muted">{{ $it->objective }}</span></td><td>{{ $it->activity }}<span class="pcg-table__muted">{{ $it->accomplishment }}</span></td>
                                    <td>{{ $it->target }}<span class="pcg-table__muted">{{ $it->indicator }}</span></td><td>{{ $it->responsible_office }}<span class="pcg-table__muted">{{ $it->schedule_from }} – {{ $it->schedule_to }}</span></td>
                                    <td class="pcg-num">{{ number_format($it->budget, 2) }}</td><td class="pcg-num">{{ number_format($it->expenditure, 2) }}</td>
                                    <td class="pcg-num">{{ $it->participants_female }} / {{ $it->participants_male }} / {{ $it->participants_other }}</td></tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
                @if ($editable && $canProcess)
                    <form method="POST" action="{{ route('admin.units.items', [$code, $case->id]) }}" class="pcg-card__body">
                        @csrf
                        <div class="pcg-form-grid">
                            @foreach (['issue' => 'Gender issue', 'objective' => 'Objective', 'activity' => 'Program / activity / project *', 'target' => 'Target', 'indicator' => 'Indicator', 'responsible_office' => 'Responsible office', 'accomplishment' => 'Accomplishment'] as $n => $l)
                                <div class="pcg-field"><label class="pcg-label" for="i-{{ $n }}">{{ $l }}</label><input class="pcg-input" id="i-{{ $n }}" name="{{ $n }}" maxlength="2000" @required($n === 'activity')></div>
                            @endforeach
                            @foreach (['schedule_from' => 'From', 'schedule_to' => 'To'] as $n => $l)
                                <div class="pcg-field"><label class="pcg-label" for="i-{{ $n }}">{{ $l }}</label><input class="pcg-input" type="date" id="i-{{ $n }}" name="{{ $n }}"></div>
                            @endforeach
                            @foreach (['budget' => 'Approved budget', 'expenditure' => 'Expenditure', 'participants_female' => 'Female participants', 'participants_male' => 'Male participants', 'participants_other' => 'Other / not stated'] as $n => $l)
                                <div class="pcg-field"><label class="pcg-label" for="i-{{ $n }}">{{ $l }}</label><input class="pcg-input" type="number" min="0" step="{{ str_starts_with($n, 'participants') ? 1 : '0.01' }}" id="i-{{ $n }}" name="{{ $n }}"></div>
                            @endforeach
                        </div>
                        <p class="pcg-help">Only counts are collected for participation, never names.</p>
                        <button class="pcg-btn pcg-btn--secondary" type="submit">Add line</button>
                    </form>
                @endif
            </section>
        @endif

        @if (!empty($def['beneficiaries']))
            <section class="pcg-card pcg-mt" aria-labelledby="ben-h">
                <div class="pcg-card__header"><h3 id="ben-h">Beneficiaries</h3></div>
                @if ($beneficiaries->isEmpty())
                    <p class="pcg-empty">No beneficiary declared.</p>
                @else
                    <div class="pcg-table-wrap"><table class="pcg-table">
                        <thead><tr><th scope="col">Name</th><th scope="col">Relationship</th><th scope="col">Status</th><th scope="col"><span class="pcg-visually-hidden">Verify</span></th></tr></thead>
                        <tbody>
                            @foreach ($beneficiaries as $b)
                                <tr><td>{{ $b->name }}</td><td>{{ $b->relationship }}</td>
                                    <td><span class="pcg-badge pcg-badge--{{ $b->status === 'verified' ? 'success' : ($b->status === 'declared' ? 'info' : 'danger') }}">{{ ['declared' => 'Declared (not verified)', 'verified' => 'Entitlement verified', 'not_verified' => 'Not verified'][$b->status] }}</span>
                                        @if ($b->verification_reference)<span class="pcg-table__muted">ref {{ $b->verification_reference }}</span>@endif</td>
                                    <td>
                                        @if (in_array('recorder', $roles, true) && $b->status === 'declared')
                                            <form method="POST" action="{{ route('admin.units.beneficiary.verify', [$code, $case->id, $b->id]) }}" class="pcg-inline-form">
                                                @csrf
                                                <select class="pcg-input pcg-input--sm" name="status" aria-label="Result"><option value="verified">Verified</option><option value="not_verified">Not verified</option></select>
                                                <input class="pcg-input pcg-input--sm" name="reference" placeholder="Authority's reference" required maxlength="200" aria-label="Authority's reference">
                                                <button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit">Record</button>
                                            </form>
                                        @endif
                                    </td></tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
                @if ($canProcess)
                    <form method="POST" action="{{ route('admin.units.beneficiaries', [$code, $case->id]) }}" class="pcg-card__body pcg-inline-form">
                        @csrf
                        <input class="pcg-input pcg-input--sm" name="name" placeholder="Name" required maxlength="200" aria-label="Beneficiary name">
                        <input class="pcg-input pcg-input--sm" name="relationship" placeholder="Relationship" required maxlength="100" aria-label="Relationship">
                        <input class="pcg-input pcg-input--sm" type="date" name="declared_on" aria-label="Declared on">
                        <button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit">Add declared beneficiary</button>
                    </form>
                @endif
            </section>
        @endif

        <section class="pcg-card pcg-mt" aria-labelledby="att-h">
            <div class="pcg-card__header"><h3 id="att-h">Attachments</h3></div>
            @if ($attachments->isEmpty())
                <p class="pcg-empty">No attachment{{ $hiddenSensitive ? '' : ' yet' }}.</p>
            @else
                <ul class="pcg-list pcg-card__body">
                    @foreach ($attachments as $a)
                        <li><a href="{{ route('admin.units.download', [$code, $a->id]) }}">{{ $a->label }}</a> @if ($a->sensitive)<span class="pcg-badge pcg-badge--danger">Sensitive</span>@endif
                            <span class="pcg-table__muted">{{ \Illuminate\Support\Carbon::parse($a->created_at)->timezone('Asia/Manila')->format('M j, Y') }}</span></li>
                    @endforeach
                </ul>
            @endif
            @if ($hiddenSensitive)<p class="pcg-help pcg-card__body">{{ $hiddenSensitive }} sensitive {{ $hiddenSensitive === 1 ? 'attachment is' : 'attachments are' }} only visible to designated handlers; this case shows the clearance status instead.</p>@endif
            @if (array_intersect($roles, ['processor', 'reviewer', 'recorder', 'sensitive_handler']))
                <form method="POST" action="{{ route('admin.units.upload', [$code, $case->id]) }}" enctype="multipart/form-data" class="pcg-card__body pcg-inline-form">
                    @csrf
                    <input class="pcg-input pcg-input--sm" name="label" placeholder="What is it (e.g. appointment order)" required maxlength="200" aria-label="Attachment label">
                    <input class="pcg-input pcg-input--sm" type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required aria-label="File">
                    @if ($handler)<label class="pcg-check"><input type="checkbox" name="sensitive" value="1"> Sensitive (handlers only)</label>@endif
                    <button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit">Attach</button>
                </form>
                <p class="pcg-help pcg-card__body">PDF, JPG or PNG, up to {{ (int) (config('pcg_units.attachment_max_kb') / 1024) }} MB. Every file is encrypted (AES-256-GCM) and opened only after an access check.</p>
            @endif
        </section>

        <section class="pcg-card pcg-mt" aria-labelledby="hand-h">
            <div class="pcg-card__header"><h3 id="hand-h">Handoffs</h3></div>
            @if ($handoffs->isEmpty())
                <p class="pcg-empty">No handoff from this case.</p>
            @else
                <ul class="pcg-list pcg-card__body">
                    @foreach ($handoffs as $h)
                        <li>To <strong>{{ $h->to_unit }}</strong>: {{ \App\Support\Units\UnitHandoffs::PURPOSES[$h->purpose] ?? $h->purpose }} · <span class="pcg-badge">{{ $h->status }}</span>
                            @if ($h->response)<details class="pcg-disclosure"><summary>Response</summary><pre class="pcg-code">{{ $h->response }}</pre></details>@endif</li>
                    @endforeach
                </ul>
            @endif
            @if ($canProcess && $code === 'RBAS' && $case->personnel_id)
                <form method="POST" action="{{ route('admin.units.handoff', [$code, $case->id]) }}" class="pcg-card__body pcg-inline-form">
                    @csrf
                    <input type="hidden" name="purpose" value="service_history">
                    <label class="pcg-label" for="to-unit">Ask for service-history verification from</label>
                    <select class="pcg-input pcg-input--sm" id="to-unit" name="to_unit"><option value="PMC">PMC</option><option value="CMC">CMC</option></select>
                    <button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit">Forward for verification</button>
                </form>
            @endif
            @if ($canProcess && $code !== 'GAD')
                <form method="POST" action="{{ route('admin.units.handoff', [$code, $case->id]) }}" class="pcg-card__body pcg-inline-form">
                    @csrf
                    <input type="hidden" name="purpose" value="gad_submission">
                    <input class="pcg-input pcg-input--sm" name="title" placeholder="Activity for GAD reporting" maxlength="200" aria-label="Activity">
                    <input class="pcg-input pcg-input--sm" type="number" min="0" name="female" placeholder="Female" aria-label="Female participants">
                    <input class="pcg-input pcg-input--sm" type="number" min="0" name="male" placeholder="Male" aria-label="Male participants">
                    <input class="pcg-input pcg-input--sm" type="number" min="0" name="other" placeholder="Other" aria-label="Other / not stated">
                    <button class="pcg-btn pcg-btn--ghost pcg-btn--sm" type="submit">Submit counts to GAD</button>
                </form>
            @endif
        </section>

        <section class="pcg-card pcg-mt" aria-labelledby="hist-h">
            <div class="pcg-card__header"><h3 id="hist-h">History</h3></div>
            <ol class="pcg-timeline pcg-card__body">
                @foreach ($events as $e)
                    <li>
                        <strong>{{ $e->description }}</strong>
                        <span class="pcg-table__muted">{{ \Illuminate\Support\Carbon::parse($e->created_at)->timezone('Asia/Manila')->format('M j, Y g:i A') }} · {{ $e->actor_name ?? 'system' }}
                            @if ($e->to_status) · {{ $def['statuses'][$e->to_status] ?? $e->to_status }}@endif</span>
                        @if ($e->reference)<p>Reference: {{ $e->reference }}{{ $e->event_date ? ' · ' . $e->event_date : '' }}</p>@endif
                        @if ($e->reason)<p>{{ $e->reason }}</p>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
@endsection
