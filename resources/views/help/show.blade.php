@extends($layout)

@section('title', $meta['title'])

@section('styles')
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/manual.css') }}">
@endsection

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $meta['title'] }}</h2>
                <p>For {{ strtolower($meta['for']) }}.@if ($updated) Updated {{ $updated }}.@endif Can't find the answer? File a support ticket.</p>
            </div>
            <div class="pcg-actions">
                @if ($several)<a class="pcg-btn pcg-btn--secondary" href="{{ route($prefix) }}">All manuals</a>@endif
                <button class="pcg-btn pcg-btn--secondary" type="button" data-on-click="pcg.print"><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button>
            </div>
        </div>
        <article class="pcg-card"><div class="pcg-card__body pcg-manual">
            @if ($html)
                {{-- Rendered from docs/manuals/*.md in the code (not user input), raw HTML stripped by Str::markdown --}}
                {!! $html !!}
            @else
                <p class="pcg-empty">This manual is not available yet.</p>
            @endif
        </div></article>
    </div>
@endsection

