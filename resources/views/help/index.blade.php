@extends($layout)

@section('title', 'User manuals')

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ count($manuals) }} user manuals for your role</h2>
                <p>Step-by-step instructions for each part of the HRMIS. If something does not work as described, file a support ticket.</p>
            </div>
        </div>
        <div class="pcg-tiles">
            @foreach ($manuals as $key => $m)
                @if (in_array($key, $available, true))
                    <a class="pcg-tile" href="{{ route($prefix . '.show', $key) }}"><i class="fa-solid fa-{{ $m['icon'] }}" aria-hidden="true"></i><strong>{{ $m['title'] }}</strong><span>{{ $m['for'] }}</span></a>
                @endif
            @endforeach
        </div>
    </div>
@endsection
