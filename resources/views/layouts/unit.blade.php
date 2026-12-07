{{--
    Unit checker app shell (own-unit and M1 checkers): sidebar + top bar on the
    pcg-ui design system, like layouts/personnel. Sections: title, styles, content, scripts.
--}}
@php
    $isM1 = session('unit_role') === \App\Models\UnitUser::ROLE_M1;
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Document review') · MEPCOM HRMIS</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('vendor/inter/inter.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/pcg-ui.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/unit-checker.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/leave-calendar.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/pcg-glass.css') }}">
    <meta name="theme-color" content="#070b18">
    <script nonce="{{ $cspNonce ?? '' }}" src="{{ \App\Support\Asset::v('js/pcg-ui.js') }}" defer></script>
    @yield('styles')
</head>

<body class="pcg pcg-glass">
    <a class="pcg-skip-link" href="#content">Skip to content</a>

    <div class="pcg-console" data-nav-open="false">
        <aside class="pcg-sidebar" id="sidebar" aria-label="Unit checker navigation">
            <a class="pcg-sidebar__brand" href="{{ $isM1 ? route('unit.dashboard.m1') : route('unit.dashboard') }}">
                <img src="{{ asset('images/brand/mepcom-logo.webp') }}" alt="" width="40" height="40">
                <div>
                    <span>MEPCOM HRMIS</span>
                    <strong>{{ $isM1 ? 'M1 checker' : 'Unit checker' }}</strong>
                </div>
            </a>

            <nav class="pcg-nav">
                <div class="pcg-nav__section">{{ $isM1 ? 'All units' : session('unit_name') }}</div>
                @if ($isM1)
                    @include('layouts.partials.nav-link', ['href' => route('unit.dashboard.m1'), 'icon' => 'clipboard-check', 'label' => 'Document review', 'active' => request()->routeIs('unit.dashboard.m1')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.201files'), 'icon' => 'folder-open', 'label' => '201 file review', 'active' => request()->routeIs('unit.201files')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.leave'), 'icon' => 'calendar-days', 'label' => 'Leave approval', 'active' => request()->routeIs('unit.leave', 'unit.leave.review'), 'navBadge' => \App\Support\UnitLeaveSummary::get()['pending'] ?? null])
                    @include('layouts.partials.nav-link', ['href' => route('unit.leave.credits'), 'icon' => 'scale-balanced', 'label' => 'Leave credits', 'active' => request()->routeIs('unit.leave.credits*')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.leave.readiness'), 'icon' => 'people-group', 'label' => 'Readiness', 'active' => request()->routeIs('unit.leave.readiness')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.leave.summary'), 'icon' => 'chart-column', 'label' => 'Leave summary', 'active' => request()->routeIs('unit.leave.summary')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.deployments'), 'icon' => 'ship', 'label' => 'Deployments', 'active' => request()->routeIs('unit.deployments*')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.roster'), 'icon' => 'clipboard-user', 'label' => 'Duty roster', 'active' => request()->routeIs('unit.roster*')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.recall'), 'icon' => 'bullhorn', 'label' => 'Recall', 'active' => request()->routeIs('unit.recall*')])
                @else
                    @include('layouts.partials.nav-link', ['href' => route('unit.dashboard'), 'icon' => 'clipboard-check', 'label' => 'Document review', 'active' => request()->routeIs('unit.dashboard')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.201files'), 'icon' => 'folder-open', 'label' => '201 file review', 'active' => request()->routeIs('unit.201files')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.leave'), 'icon' => 'calendar-days', 'label' => 'Leave approval', 'active' => request()->routeIs('unit.leave', 'unit.leave.review'), 'navBadge' => \App\Support\UnitLeaveSummary::get()['pending'] ?? null])
                    @include('layouts.partials.nav-link', ['href' => route('unit.leave.credits'), 'icon' => 'scale-balanced', 'label' => 'Leave credits', 'active' => request()->routeIs('unit.leave.credits*')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.leave.readiness'), 'icon' => 'people-group', 'label' => 'Readiness', 'active' => request()->routeIs('unit.leave.readiness')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.leave.summary'), 'icon' => 'chart-column', 'label' => 'Leave summary', 'active' => request()->routeIs('unit.leave.summary')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.deployments'), 'icon' => 'ship', 'label' => 'Deployments', 'active' => request()->routeIs('unit.deployments*')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.roster'), 'icon' => 'clipboard-user', 'label' => 'Duty roster', 'active' => request()->routeIs('unit.roster*')])
                    @include('layouts.partials.nav-link', ['href' => route('unit.recall'), 'icon' => 'bullhorn', 'label' => 'Recall', 'active' => request()->routeIs('unit.recall*')])
                @endif

                <div class="pcg-nav__section">Help</div>
                @include('layouts.partials.nav-link', ['href' => route('unit.help'), 'icon' => 'book-open-reader', 'label' => 'User manual', 'active' => request()->routeIs('unit.help*')])
                @include('layouts.partials.nav-link', ['href' => route('unit.support.index'), 'icon' => 'life-ring', 'label' => 'Support tickets', 'active' => request()->routeIs('unit.support.*')])
            </nav>
        </aside>
        <div class="pcg-backdrop" data-pcg-nav-close></div>

        <div class="pcg-console__main">
            <header class="pcg-topbar">
                <button type="button" class="pcg-btn pcg-btn--secondary pcg-btn--sm pcg-topbar__menu" data-pcg-nav-toggle
                    aria-controls="sidebar" aria-expanded="false" aria-label="Open navigation">
                    <i class="fa-solid fa-bars" aria-hidden="true"></i>
                </button>
                <h1 class="pcg-topbar__title">@yield('title', 'Document review')</h1>
                <div class="pcg-topbar__user">
                    @php($pcgInitials = collect(preg_split('/\s+/', trim((string) session('unit_full_name'))))->filter()->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode(''))
                    <span class="pcg-avatar" aria-hidden="true">{{ mb_strtoupper($pcgInitials) }}</span>
                    <span><strong>{{ session('unit_full_name') }}</strong> · {{ $isM1 ? 'M1, all units' : session('unit_name') }}</span>
                    <form action="{{ route('unit.logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="pcg-btn pcg-btn--secondary pcg-btn--sm">
                            <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Sign out
                        </button>
                    </form>
                </div>
            </header>

            @include('layouts.partials.flash')

            <main class="pcg-console__content" id="content">
                @yield('content')
            </main>
        </div>
    </div>

    @yield('scripts')
</body>

</html>
