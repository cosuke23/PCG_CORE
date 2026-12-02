@extends('layouts.admin')

@section('title', 'Functional units')

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $units->count() === 1 ? '1 functional unit' : $units->count() . ' functional units' }} {{ \App\Support\Units\UnitAccess::isSuper() ? 'in the HRMIS' : 'you work in' }}</h2>
                <p>Service units that process cases (recruitment, careers, personnel, GAD, retirement and benefits). They are software units: their parent office and jurisdiction are set by a super admin and do not change the PCG organization.</p>
            </div>
            @if (\App\Support\AdminPermissions::can('units.manage'))
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.units-admin.index') }}"><i class="fa-solid fa-sliders" aria-hidden="true"></i> Units, staff and policies</a>
            @endif
        </div>

        @if ($units->isEmpty())
            <section class="pcg-card"><p class="pcg-empty">No functional unit is set up yet. A super admin runs <code>php artisan pcg:units-provision --apply</code>.</p></section>
        @else
            <ul class="pcg-tiles" role="list">
                @foreach ($units as $u)
                    <li>
                        <a class="pcg-tile" href="{{ route('admin.units.dashboard', $u->code) }}">
                            <i class="fa-solid fa-{{ config('pcg_units.units.' . $u->code . '.icon', 'building') }}" aria-hidden="true"></i>
                            <strong>{{ $u->code }} · {{ $u->name }}</strong>
                            @if ($u->official_name && $u->official_name !== $u->name)<span class="pcg-table__muted">{{ $u->official_name }}</span>@endif
                            <span>{{ $u->responsibility }}</span>
                            @if ($mine->has($u->code))
                                <span class="pcg-badge pcg-badge--info">Your roles: {{ $mine[$u->code]->roles }}</span>
                            @else
                                <span class="pcg-badge">Oversight (read-only)</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
