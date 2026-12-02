@extends('layouts.admin')

@section('title', 'Career profiles')

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>Open a career profile by serial number</h2>
                <p>Rank history, assignments, schooling and verified MEPTDI completions of one person within your scope.</p>
            </div>
            <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.dashboard', $unit->code) }}">Back</a>
        </div>
        @include('auth.partials.alerts')
        <form method="GET" action="{{ route('admin.units.career.search', $unit->code) }}" class="pcg-card pcg-card__body pcg-inline-form" data-pcg-no-busy>
            <label class="pcg-label" for="career-serial">Serial number</label>
            <input class="pcg-input pcg-mono" id="career-serial" name="serial_number" value="{{ old('serial_number') }}" maxlength="100" required autofocus>
            <button class="pcg-btn pcg-btn--cta" type="submit">Open career profile</button>
        </form>
    </div>
@endsection
