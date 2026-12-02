@extends('layouts.admin')

@section('title', $unit->code . ' cases')

@section('content')
    @php
        $typeDef = !empty($f['type']) ? ($types[$f['type']] ?? null) : null;
        $statusLabel = fn ($c) => config("pcg_units.case_types.{$c->case_type}.statuses.{$c->status}", $c->status);
        $applied = array_filter($f);
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ number_format($cases->total()) }} {{ $cases->total() === 1 ? 'case' : 'cases' }} in {{ $unit->code }}{{ $applied ? ' match the filters' : '' }}</h2>
                <p>Only cases you are authorized to see are listed and counted. Restricted cases appear only for designated handlers.</p>
            </div>
            <div class="pcg-actions">
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.units.export', [$unit->code] + $applied) }}"><i class="fa-solid fa-file-csv" aria-hidden="true"></i> Export CSV</a>
                <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.dashboard', $unit->code) }}">Dashboard</a>
            </div>
        </div>

        <section class="pcg-card">
            <form method="GET" action="{{ route('admin.units.cases', $unit->code) }}" class="pcg-card__body pcg-filters" role="search" data-pcg-no-busy>
                <div class="pcg-field">
                    <label class="pcg-label" for="q">Name or reference number</label>
                    <input class="pcg-input" type="search" id="q" name="q" value="{{ $f['q'] ?? '' }}" maxlength="100">
                </div>
                <div class="pcg-field">
                    <label class="pcg-label" for="type">Type</label>
                    <select class="pcg-input" id="type" name="type">
                        <option value="">All</option>
                        @foreach ($types as $k => $t)<option value="{{ $k }}" @selected(($f['type'] ?? '') === $k)>{{ $t['label'] }}</option>@endforeach
                    </select>
                </div>
                @if ($typeDef)
                    <div class="pcg-field">
                        <label class="pcg-label" for="status">Stage</label>
                        <select class="pcg-input" id="status" name="status">
                            <option value="">All</option>
                            @foreach ($typeDef['statuses'] as $k => $l)<option value="{{ $k }}" @selected(($f['status'] ?? '') === $k)>{{ $l }}</option>@endforeach
                        </select>
                    </div>
                @endif
                @if ($unit->code === 'HRPC')
                    <div class="pcg-field">
                        <label class="pcg-label" for="category">Category</label>
                        <select class="pcg-input" id="category" name="category"><option value="">All</option>
                            @foreach (config('pcg_units.categories') as $k => $l)<option value="{{ $k }}" @selected(($f['category'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
                    </div>
                    <div class="pcg-field">
                        <label class="pcg-label" for="scheme">Entry scheme</label>
                        <select class="pcg-input" id="scheme" name="scheme"><option value="">All</option>
                            @foreach (config('pcg_units.schemes') as $k => $l)<option value="{{ $k }}" @selected(($f['scheme'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
                    </div>
                    <div class="pcg-field">
                        <label class="pcg-label" for="cycle">Cycle</label>
                        <select class="pcg-input" id="cycle" name="cycle"><option value="">All</option>
                            @foreach ($cycles as $cy)<option value="{{ $cy->id }}" @selected((int) ($f['cycle'] ?? 0) === $cy->id)>{{ $cy->code }}</option>@endforeach</select>
                    </div>
                @endif
                <div class="pcg-filters__actions">
                    <button type="submit" class="pcg-btn pcg-btn--secondary">Show</button>
                    @if ($applied)<a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.units.cases', $unit->code) }}">Clear</a>@endif
                </div>
            </form>
        </section>

        <section class="pcg-card pcg-mt">
            @if ($cases->isEmpty())
                <p class="pcg-empty">No case matches. {{ $applied ? 'Clear the filters to see all your cases.' : '' }}</p>
            @else
                <div class="pcg-table-wrap"><table class="pcg-table">
                    <thead><tr><th scope="col">Reference</th><th scope="col">Case</th><th scope="col">Stage</th><th scope="col">Updated</th></tr></thead>
                    <tbody>
                        @foreach ($cases as $c)
                            <tr>
                                <td><a class="pcg-mono" href="{{ route('admin.units.case', [$unit->code, $c->id]) }}">{{ $c->reference_no }}</a></td>
                                <td>{{ $c->title }} @if ($c->restricted)<span class="pcg-badge pcg-badge--danger">Restricted</span>@endif
                                    @if ($c->category)<span class="pcg-table__muted">{{ config('pcg_units.categories.' . $c->category) }}{{ $c->scheme ? ' · ' . config('pcg_units.schemes.' . $c->scheme) : '' }}</span>@endif</td>
                                <td><span class="pcg-badge">{{ $statusLabel($c) }}</span></td>
                                <td class="pcg-nowrap">{{ \Illuminate\Support\Carbon::parse($c->updated_at)->timezone('Asia/Manila')->format('M j, Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
                <div class="pcg-card__body">{{ $cases->links() }}</div>
            @endif
        </section>
    </div>
@endsection
