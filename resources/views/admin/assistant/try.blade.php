@extends('layouts.admin')

@section('title', 'Try the assistant')

@section('styles')
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/ai.css') }}">
@endsection

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $result ? 'This is how the assistant answers' : 'Ask a question the way a member would' }}</h2>
                <p>Shows the answer and the articles it considered, with their scores, so you can see when an article needs other phrasings. Personal questions are not answered here: they need a member's own record.</p>
            </div>
            <div class="pcg-actions"><a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.assistant.articles') }}">Articles</a></div>
        </div>

        <section class="pcg-card pcg-mb">
            <div class="pcg-card__body">
                <form method="POST" action="{{ route('admin.assistant.try.ask') }}" class="ai-ask">
                    @csrf
                    <label class="pcg-label" for="t-q">Question</label>
                    <textarea class="pcg-input" id="t-q" name="question" maxlength="500" required>{{ $question }}</textarea>
                    <label class="pcg-label" for="t-aud">Answer as for</label>
                    <select class="pcg-input" id="t-aud" name="audience">
                        <option value="members" @selected($audience === 'members')>A member</option>
                        <option value="admins" @selected($audience === 'admins')>HR and admins</option>
                    </select>
                    <div><button class="pcg-btn pcg-btn--cta" type="submit">Ask</button></div>
                </form>
            </div>
        </section>

        @if ($result)
            <section class="pcg-card pcg-mb">
                <div class="pcg-card__header"><h3>Answer ({{ $result['kind'] }}{{ $result['generated'] ? ', worded by the PCG-hosted model' : '' }})</h3></div>
                <div class="pcg-card__body">
                    <div class="ai-msg__a"><p class="ai-msg__text">{{ $result['text'] }}</p></div>
                </div>
            </section>
            <section class="pcg-card">
                <div class="pcg-card__header"><h3>What it considered</h3></div>
                @if (empty($hits))
                    <div class="pcg-card__body"><p class="pcg-empty">No article or guide shares a word with the question.</p></div>
                @else
                    <table class="pcg-table">
                        <thead><tr><th scope="col">Article or guide</th><th scope="col">Score</th><th scope="col">Words matched</th><th scope="col">Good enough?</th></tr></thead>
                        <tbody>
                            @foreach ($hits as $h)
                                <tr>
                                    <td>{{ $h['doc']['title'] }}<br><span class="pcg-table__muted">{{ $h['doc']['type'] === 'guide' ? 'HRMIS guide' : $h['doc']['source'] }}</span></td>
                                    <td class="pcg-num">{{ $h['score'] }}</td>
                                    <td class="pcg-num">{{ $h['matched'] }}/{{ $h['terms'] }}</td>
                                    <td>{{ \App\Support\Assistant\Knowledge::confident($h) ? 'Yes' : 'No (needs ' . $minScore . ')' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        @endif
    </div>
@endsection
