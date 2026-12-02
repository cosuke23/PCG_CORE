@extends('layouts.admin')

@section('title', \App\Support\Units\UnitCases::newLabel($def['label']))

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ \App\Support\Units\UnitCases::newLabel($def['label']) }} in {{ $unit->code }}</h2>
                <p>It starts as a draft. Nothing is decided until the workflow steps are recorded by the people authorized for them.</p>
            </div>
            <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.dashboard', $unit->code) }}">Back</a>
        </div>

        @if ($schemeState)
            <section class="pcg-card pcg-mb" aria-labelledby="schemes-h">
                <div class="pcg-card__header"><h3 id="schemes-h">Which category and entry scheme can be filed</h3></div>
                <ul class="pcg-list pcg-card__body">
                    @foreach ($schemeState as $s)
                        <li><span class="pcg-badge pcg-badge--{{ $s['open'] ? 'success' : 'warning' }}">{{ $s['open'] ? 'Open' : 'Not open' }}</span> {{ $s['label'] }}
                            @unless ($s['open'])<span class="pcg-table__muted">Policy confirmation required: {{ $s['missing'] }}</span>@endunless</li>
                    @endforeach
                </ul>
            </section>
        @endif

        @include('auth.partials.alerts')

        <form method="POST" action="{{ route('admin.units.store', $unit->code) }}" class="pcg-card">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <div class="pcg-card__body">
                @if (!empty($def['applicant']))
                    <h3>Applicant</h3>
                    <p class="pcg-help">The same person (name and birth date) is never created twice: a repeat application links to the existing applicant.</p>
                    <div class="pcg-form-grid">
                        @foreach (['last_name' => 'Last name', 'first_name' => 'First name', 'middle_name' => 'Middle name', 'suffix' => 'Suffix', 'birth_date' => 'Birth date', 'email' => 'Email', 'contact_number' => 'Contact number'] as $n => $l)
                            <div class="pcg-field">
                                <label class="pcg-label" for="a-{{ $n }}">{{ $l }}@if (in_array($n, ['last_name', 'first_name', 'birth_date'], true)) <span aria-hidden="true">*</span>@endif</label>
                                <input class="pcg-input" id="a-{{ $n }}" name="{{ $n }}" value="{{ old($n) }}" type="{{ $n === 'birth_date' ? 'date' : ($n === 'email' ? 'email' : 'text') }}"
                                    @required(in_array($n, ['last_name', 'first_name', 'birth_date'], true)) maxlength="190">
                                @error($n)<p class="pcg-error">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                    <h3 class="pcg-mt">Application</h3>
                @endif
                @if (!empty($def['personnel']))
                    <div class="pcg-field">
                        <label class="pcg-label" for="serial_number">Serial number of the person <span aria-hidden="true">*</span></label>
                        <input class="pcg-input pcg-mono" id="serial_number" name="serial_number" value="{{ old('serial_number') }}" maxlength="100" required>
                        <p class="pcg-help">Only people within your authorized scope can be linked.</p>
                        @error('serial_number')<p class="pcg-error">{{ $message }}</p>@enderror
                    </div>
                @endif
                @include('admin.units.partials.fields', ['values' => []])
            </div>
            <div class="pcg-card__body pcg-actions">
                <button type="submit" class="pcg-btn pcg-btn--primary">Save draft</button>
            </div>
        </form>
    </div>
@endsection
