@extends('layouts.admin')

@section('title', 'New document for signing')

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>Send a document round its signatories</h2>
                <p>Upload the final PDF and choose who signs, in order. Every signatory must have a registered PNPKI certificate. After this, the PDF itself is never edited: each signatory only adds a signature.</p>
            </div>
            <div class="pcg-actions"><a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.signing.index') }}">Back to signed documents</a></div>
        </div>

        @if ($certificates->isEmpty())
            <div class="pcg-alert pcg-alert--warning" role="status"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> No signatory certificate is registered yet. A super admin registers them at
                @if (\App\Support\AdminPermissions::can('signing.certificates'))<a href="{{ route('admin.signing.certificates') }}">Signatory certificates</a>@else Signatory certificates @endif</div>
        @endif

        <section class="pcg-card">
            <div class="pcg-card__body">
                <form method="POST" action="{{ route('admin.signing.store') }}" enctype="multipart/form-data" class="pcg-stack">
                    @csrf
                    <div class="pcg-form-grid">
                        <div class="pcg-field"><label class="pcg-label" for="sg-title">Title</label><input class="pcg-input" id="sg-title" name="title" required maxlength="200" value="{{ old('title') }}" placeholder="Special Order: designation of ..."></div>
                        <div class="pcg-field"><label class="pcg-label" for="sg-ref">Reference number (optional)</label><input class="pcg-input pcg-mono" id="sg-ref" name="reference" maxlength="100" value="{{ old('reference') }}"></div>
                        <div class="pcg-field">
                            <label class="pcg-label" for="sg-unit">Unit</label>
                            <select class="pcg-input" id="sg-unit" name="org_unit_id" required>
                                @foreach ($units as $u)
                                    <option value="{{ $u->id }}" @selected((int) old('org_unit_id') === $u->id)>{{ str_repeat('— ', $u->depth) }}{{ $u->code }} · {{ $u->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pcg-field"><label class="pcg-label" for="sg-file">PDF (up to {{ intdiv($maxKb, 1024) }} MB)</label><input class="pcg-input" type="file" id="sg-file" name="file" accept="application/pdf,.pdf" required></div>
                    </div>

                    <fieldset class="pcg-stack">
                        <legend class="pcg-label">Signatories, in signing order</legend>
                        @for ($i = 0; $i < 5; $i++)
                            <div class="pcg-form-grid">
                                <div class="pcg-field">
                                    <label class="pcg-label" for="sg-s{{ $i }}">{{ $i + 1 }}. Signatory</label>
                                    <select class="pcg-input" id="sg-s{{ $i }}" name="signatory[{{ $i }}]" @if ($i === 0) required @endif>
                                        <option value="">{{ $i === 0 ? 'Choose' : 'None' }}</option>
                                        @foreach ($certificates as $c)
                                            <option value="{{ $c->id }}" @selected((int) old('signatory.' . $i) === $c->id)>{{ $c->name }}@if ($c->position_title) · {{ $c->position_title }}@endif</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="pcg-field"><label class="pcg-label" for="sg-r{{ $i }}">Signs as (optional)</label><input class="pcg-input" id="sg-r{{ $i }}" name="role[{{ $i }}]" maxlength="150" value="{{ old('role.' . $i) }}" placeholder="{{ $i === 0 ? 'Prepared by' : ($i === 1 ? 'Recommending approval' : 'Approved by') }}"></div>
                            </div>
                        @endfor
                    </fieldset>
                    <div><button type="submit" class="pcg-btn pcg-btn--cta">Add document</button></div>
                </form>
            </div>
        </section>
    </div>
@endsection
