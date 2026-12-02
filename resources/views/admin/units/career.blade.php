@extends('layouts.admin')

@section('title', 'Career profile')

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ trim(optional($person->rank)->code . ' ' . $person->full_name) }}: career profile</h2>
                <p class="pcg-mono">{{ $person->serial_number }}</p>
            </div>
            <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.dashboard', 'CMC') }}">CMC dashboard</a>
        </div>

        <div class="pcg-alert pcg-alert--{{ $requirementsActive ? 'info' : 'warning' }}" role="note">
            @if ($requirementsActive)
                Qualification checks use “{{ $requirementsActive->title }}” v{{ $requirementsActive->version }} (from {{ $requirementsActive->effective_from }}). They only flag missing information; selection and promotion stay with the authorized board and approving authority.
            @else
                Promotion requirements are not configured: policy confirmation required. {{ optional($requirements)->missing }} No qualification gap is computed until an authorized rule is active.
            @endif
        </div>

        <div class="pcg-grid pcg-grid--even">
            <section class="pcg-card" aria-labelledby="rk-h">
                <div class="pcg-card__header"><h3 id="rk-h">Rank history</h3></div>
                @if ($person->promotions->isEmpty())
                    <p class="pcg-empty">No promotion recorded. Current rank: {{ optional($person->rank)->code ?? 'not set' }}{{ $person->rank_date ? ' since ' . $person->rank_date->format('M j, Y') : '' }}.</p>
                @else
                    <ol class="pcg-timeline pcg-card__body">
                        @foreach ($person->promotions->sortBy('effective_date') as $p)
                            <li><strong>{{ optional($p->fromRank)->code ?? '—' }} → {{ optional($p->toRank)->code }}</strong>
                                <span class="pcg-table__muted">effective {{ optional($p->effective_date)->format('M j, Y') }}{{ $p->order_reference ? ' · order ' . $p->order_reference : '' }}</span></li>
                        @endforeach
                    </ol>
                @endif
            </section>
            <section class="pcg-card" aria-labelledby="as-h">
                <div class="pcg-card__header"><h3 id="as-h">Assignment history</h3></div>
                @if ($person->assignments->isEmpty())
                    <p class="pcg-empty">No assignment recorded.</p>
                @else
                    <ol class="pcg-timeline pcg-card__body">
                        @foreach ($person->assignments->sortBy('start_date') as $a)
                            <li><strong>{{ optional($a->orgUnit)->name }}</strong><span class="pcg-table__muted">{{ $a->start_date }} – {{ $a->end_date ?? 'present' }}</span></li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>

        <div class="pcg-grid pcg-grid--even pcg-mt">
            <section class="pcg-card" aria-labelledby="tr-h">
                <div class="pcg-card__header"><h3 id="tr-h">Qualifications, courses and certifications</h3></div>
                @if ($person->trainings->isEmpty() && $lms->isEmpty())
                    <p class="pcg-empty">None recorded.</p>
                @else
                    <ul class="pcg-list pcg-card__body">
                        @foreach ($person->trainings as $t)
                            <li>{{ $t->title }} <span class="pcg-table__muted">{{ $t->kind }}{{ $t->end_date ? ' · ' . $t->end_date->format('M j, Y') : '' }}{{ $t->valid_until ? ' · valid until ' . $t->valid_until->format('M j, Y') : '' }}</span></li>
                        @endforeach
                        @foreach ($lms as $l)
                            <li>{{ $l->course_name }} <span class="pcg-badge pcg-badge--success">MEPTDI LMS completion</span> <span class="pcg-table__muted">{{ $l->date_attended }} – {{ $l->date_ended }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </section>
            <section class="pcg-card" aria-labelledby="ds-h">
                <div class="pcg-card__header"><h3 id="ds-h">Promotion dossiers</h3></div>
                @if ($dossiers->isEmpty())
                    <p class="pcg-empty">No dossier for this person.</p>
                @else
                    <ul class="pcg-list pcg-card__body">
                        @foreach ($dossiers as $d)
                            <li><a class="pcg-mono" href="{{ route('admin.units.case', ['CMC', $d->id]) }}">{{ $d->reference_no }}</a> {{ config("pcg_units.case_types.{$d->case_type}.statuses.{$d->status}", $d->status) }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
@endsection
