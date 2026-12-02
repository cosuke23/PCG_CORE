@extends('layouts.admin')

@section('title', 'Recruitment cycles')

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $cycles->count() === 1 ? '1 recruitment cycle' : $cycles->count() . ' recruitment cycles' }}</h2>
                <p>A cycle belongs to one category and one entry scheme. Applications can be filed only for category and scheme pairs whose policy rule is active.</p>
            </div>
            <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.dashboard', 'HRPC') }}">HRPC dashboard</a>
        </div>
        @include('auth.partials.alerts')
        <section class="pcg-card">
            @if ($cycles->isEmpty())
                <p class="pcg-empty">No cycle yet.</p>
            @else
                <div class="pcg-table-wrap"><table class="pcg-table">
                    <thead><tr><th scope="col">Code</th><th scope="col">Name</th><th scope="col">Category · scheme</th><th scope="col">Dates</th><th scope="col">Status</th></tr></thead>
                    <tbody>@foreach ($cycles as $c)
                        <tr><td class="pcg-mono"><a href="{{ route('admin.units.cases', ['HRPC', 'type' => 'hrpc_application', 'cycle' => $c->id]) }}">{{ $c->code }}</a></td><td>{{ $c->name }}</td>
                            <td>{{ config('pcg_units.categories.' . $c->category) }} · {{ config('pcg_units.schemes.' . $c->scheme) }}</td><td>{{ $c->opens_on }} – {{ $c->closes_on }}</td><td><span class="pcg-badge">{{ $c->status }}</span></td></tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </section>
        @if ($canEdit)
            <form method="POST" action="{{ route('admin.units.cycles.store', 'HRPC') }}" class="pcg-card pcg-mt">
                @csrf
                <div class="pcg-card__header"><h3>New cycle</h3></div>
                <div class="pcg-card__body pcg-form-grid">
                    <div class="pcg-field"><label class="pcg-label" for="c-code">Code</label><input class="pcg-input" id="c-code" name="code" required maxlength="50"></div>
                    <div class="pcg-field"><label class="pcg-label" for="c-name">Name</label><input class="pcg-input" id="c-name" name="name" required maxlength="200"></div>
                    <div class="pcg-field"><label class="pcg-label" for="c-cat">Category</label><select class="pcg-input" id="c-cat" name="category" required>@foreach (config('pcg_units.categories') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                    <div class="pcg-field"><label class="pcg-label" for="c-sch">Entry scheme</label><select class="pcg-input" id="c-sch" name="scheme" required>@foreach (config('pcg_units.schemes') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                    <div class="pcg-field"><label class="pcg-label" for="c-open">Opens</label><input class="pcg-input" type="date" id="c-open" name="opens_on"></div>
                    <div class="pcg-field"><label class="pcg-label" for="c-close">Closes</label><input class="pcg-input" type="date" id="c-close" name="closes_on"></div>
                    <div class="pcg-field"><label class="pcg-label" for="c-st">Status</label><select class="pcg-input" id="c-st" name="status"><option value="planned">Planned</option><option value="open">Open</option><option value="closed">Closed</option></select></div>
                </div>
                <div class="pcg-card__body"><button class="pcg-btn pcg-btn--primary" type="submit">Save cycle</button></div>
            </form>
        @endif
    </div>
@endsection
