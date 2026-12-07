@extends('layouts.admin')

@section('title', $replaces ? 'Replace an article' : 'New article')

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $replaces ? 'Write the replacement for “' . $replaces->title . '”' : 'Write an article from a PCG-approved source' }}</h2>
                <p>Copy the rule as the source states it; do not add numbers, limits or deadlines the source does not give. It is saved as a draft; another HR officer approves it{{ $replaces ? ', and the old article is retired at the same moment' : '' }}.</p>
            </div>
        </div>
        <section class="pcg-card">
            <div class="pcg-card__body">
                <form method="POST" action="{{ route('admin.assistant.store') }}" class="pcg-form">
                    @csrf
                    @if ($replaces)<input type="hidden" name="replaces_id" value="{{ $replaces->id }}">@endif
                    <div class="pcg-field">
                        <label class="pcg-label" for="a-title">Title (the question it answers)</label>
                        <input class="pcg-input" id="a-title" name="title" maxlength="200" required value="{{ old('title', $replaces->title ?? '') }}" placeholder="e.g. Who approves a leave of absence abroad?">
                    </div>
                    <div class="pcg-field">
                        <label class="pcg-label" for="a-hints">Other ways members ask it (one per line, optional)</label>
                        <textarea class="pcg-input" id="a-hints" name="question_hints" maxlength="2000" rows="3">{{ old('question_hints', $replaces->question_hints ?? '') }}</textarea>
                    </div>
                    <div class="pcg-field">
                        <label class="pcg-label" for="a-body">Answer</label>
                        <textarea class="pcg-input" id="a-body" name="body" maxlength="6000" rows="8" required>{{ old('body', $replaces->body ?? '') }}</textarea>
                    </div>
                    <div class="pcg-field">
                        <label class="pcg-label" for="a-src">Source document</label>
                        <input class="pcg-input" id="a-src" name="source_document" maxlength="255" required value="{{ old('source_document', $replaces->source_document ?? '') }}" placeholder="e.g. HPCG Circular No. ..., series of ...">
                    </div>
                    <div class="pcg-field">
                        <label class="pcg-label" for="a-sec">Section or paragraph</label>
                        <input class="pcg-input" id="a-sec" name="section" maxlength="100" value="{{ old('section', $replaces->section ?? '') }}">
                    </div>
                    <div class="pcg-field">
                        <label class="pcg-label" for="a-eff">Effective date</label>
                        <input class="pcg-input" id="a-eff" type="date" name="effective_date" required value="{{ old('effective_date', $replaces->effective_date ?? '') }}">
                    </div>
                    <div class="pcg-field">
                        <label class="pcg-label" for="a-aud">Who may see it</label>
                        <select class="pcg-input" id="a-aud" name="audience">
                            @foreach (['members' => 'Members (and HR)', 'all' => 'Everyone', 'admins' => 'HR and admins only'] as $k => $l)
                                <option value="{{ $k }}" @selected(old('audience', $replaces->audience ?? 'members') === $k)>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="pcg-actions">
                        <button class="pcg-btn pcg-btn--cta" type="submit">Save draft</button>
                        <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.assistant.articles') }}">Cancel</a>
                    </div>
                </form>
            </div>
        </section>
    </div>
@endsection
