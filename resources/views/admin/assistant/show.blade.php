@extends('layouts.admin')

@section('title', 'Assistant article')

@section('styles')
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/ai.css') }}">
@endsection

@section('content')
    @php
        $mine = $me && (int) $a->drafted_by === $me;
        $name = fn ($id) => $id ? ($names[$id] ?? 'Admin #' . $id) : '—';
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ ['draft' => 'Draft waiting for approval', 'approved' => 'Approved: the assistant answers from it', 'retired' => 'Retired: no longer used'][$a->status] ?? $a->status }}</h2>
                <p>{{ $a->title }}</p>
            </div>
            <div class="pcg-actions"><a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.assistant.articles') }}">All articles</a></div>
        </div>

        <section class="pcg-card pcg-mb">
            <div class="pcg-card__body">
                <p class="ai-msg__text">{{ $a->body }}</p>
                <dl class="pcg-dl pcg-mt">
                    <dt>Source</dt><dd>{{ $a->source_document }}@if ($a->section), {{ $a->section }}@endif</dd>
                    <dt>Effective</dt><dd>{{ $a->effective_date }}</dd>
                    <dt>For</dt><dd>{{ ucfirst($a->audience) }}</dd>
                    @if ($a->question_hints)<dt>Other phrasings</dt><dd class="ai-msg__text">{{ $a->question_hints }}</dd>@endif
                    <dt>Drafted by</dt><dd>{{ $name($a->drafted_by) }} · {{ $a->created_at }}</dd>
                    @if ($a->approved_by)<dt>Approved by</dt><dd>{{ $name($a->approved_by) }} · {{ $a->approved_at }}</dd>@endif
                    @if ($a->retired_by)<dt>Retired by</dt><dd>{{ $name($a->retired_by) }} · {{ $a->retired_at }} · {{ $a->retire_reason }}</dd>@endif
                    @if ($replaces)<dt>Replaces</dt><dd><a href="{{ route('admin.assistant.show', $replaces->id) }}">{{ $replaces->title }}</a> ({{ $replaces->status }})</dd>@endif
                </dl>
            </div>
        </section>

        <div class="pcg-actions">
            @if ($a->status === 'draft')
                @if ($mine || !$me)
                    <p class="pcg-alert pcg-alert--info">{{ $me ? 'You drafted this article, so another HR officer must approve it.' : 'Sign in with a named admin account to approve articles.' }}</p>
                @else
                    <form method="POST" action="{{ route('admin.assistant.approve', $a->id) }}">
                        @csrf
                        <button class="pcg-btn pcg-btn--cta" type="submit" data-pcg-confirm="I checked the text against the source document, section and effective date." data-pcg-confirm-title="Approve this article?" data-pcg-confirm-ok="Approve">Approve</button>
                    </form>
                @endif
            @endif
            @if ($a->status === 'approved')
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.assistant.create', ['replaces' => $a->id]) }}"><i class="fa-solid fa-pen" aria-hidden="true"></i> Write a replacement</a>
            @endif
        </div>

        @if ($a->status !== 'retired')
            <section class="pcg-card pcg-mt">
                <div class="pcg-card__header"><h3>Retire</h3></div>
                <div class="pcg-card__body">
                    <form method="POST" action="{{ route('admin.assistant.retire', $a->id) }}">
                        @csrf
                        <label class="pcg-label" for="r-reason">Reason (e.g. superseded by a new circular)</label>
                        <input class="pcg-input" id="r-reason" name="reason" maxlength="500" required>
                        <div class="pcg-mt"><button class="pcg-btn pcg-btn--secondary" type="submit" data-pcg-confirm="The assistant stops using it at once." data-pcg-confirm-danger="1" data-pcg-confirm-ok="Retire">Retire</button></div>
                    </form>
                </div>
            </section>
        @endif
    </div>
@endsection
