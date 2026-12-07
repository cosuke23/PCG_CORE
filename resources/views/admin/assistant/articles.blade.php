@extends('layouts.admin')

@section('title', 'Assistant knowledge')

@section('styles')
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/ai.css') }}">
@endsection

@section('content')
    @php
        $drafts = $list->where('status', 'draft')->count();
        $tone = ['draft' => ['warning', 'Draft: not used yet'], 'approved' => ['success', 'Approved: in use'], 'retired' => ['danger', 'Retired']];
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $drafts === 0 ? 'No articles are' : ($drafts === 1 ? '1 article is' : $drafts . ' articles are') }} waiting for a second HR officer's approval</h2>
                <p>The assistant answers members only from approved articles, the built-in guide on using the HRMIS, and the member's own record. Write each article from a PCG-approved policy, FAQ or directive and name its source, section and effective date. Another officer checks it against the source and approves it. To change an approved article, write a replacement.</p>
            </div>
            <div class="pcg-actions">
                <a class="pcg-btn pcg-btn--cta" href="{{ route('admin.assistant.create') }}"><i class="fa-solid fa-plus" aria-hidden="true"></i> New article</a>
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.assistant.try') }}"><i class="fa-solid fa-comments" aria-hidden="true"></i> Try a question</a>
            </div>
        </div>

        <section class="pcg-card pcg-mb">
            @if ($list->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">No articles yet. Until HR adds some, the assistant answers only from the HRMIS guide and members' own records, and sends every policy question to HR.</p></div>
            @else
                <table class="pcg-table">
                    <thead><tr><th scope="col">Article</th><th scope="col">Source</th><th scope="col">Effective</th><th scope="col">For</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach ($list as $a)
                            @php [$t, $l] = $tone[$a->status] ?? ['info', $a->status]; @endphp
                            <tr>
                                <td><a href="{{ route('admin.assistant.show', $a->id) }}">{{ $a->title }}</a></td>
                                <td>{{ $a->source_document }}@if ($a->section)<br><span class="pcg-table__muted">{{ $a->section }}</span>@endif</td>
                                <td class="pcg-num">{{ $a->effective_date }}</td>
                                <td>{{ ucfirst($a->audience) }}</td>
                                <td><span class="pcg-badge pcg-badge--{{ $t }}">{{ $l }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section class="pcg-card" aria-labelledby="g-h">
            <div class="pcg-card__header"><h3 id="g-h">Built-in guide on using the HRMIS ({{ count($guides) }} topics)</h3></div>
            <div class="pcg-card__body">
                <p class="ai-note">These describe the system only (where to click, what locks when), never entitlements or rules. They change with the software (config/pcg_assistant.php).</p>
                <ul class="pcg-list">
                    @foreach ($guides as $g)<li><strong>{{ $g['title'] }}</strong> — {{ $g['section'] }}</li>@endforeach
                </ul>
            </div>
        </section>
    </div>
@endsection
