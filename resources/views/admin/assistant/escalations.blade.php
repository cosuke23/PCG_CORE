@extends('layouts.admin')

@section('title', 'Questions for HR')

@section('styles')
    <link rel="stylesheet" href="{{ \App\Support\Asset::v('css/ai.css') }}">
@endsection

@section('content')
    @php $open = $list->where('status', 'open')->count(); @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $open === 0 ? 'No member questions are' : ($open === 1 ? '1 member question is' : $open . ' member questions are') }} waiting for an HR answer</h2>
                <p>Questions members sent from the HR assistant, limited to the members in your scope. Your answer appears on their assistant page and in their notifications. If the same question keeps coming, write an article for it.</p>
            </div>
        </div>

        @if ($list->isEmpty())
            <section class="pcg-card"><div class="pcg-card__body"><p class="pcg-empty">No questions yet.</p></div></section>
        @endif

        @foreach ($list as $e)
            @php $u = $users[$e->user_id] ?? null; @endphp
            <section class="pcg-card pcg-mb">
                <div class="pcg-card__body">
                    <p class="ai-note">{{ $u ? trim(($u->rank ?? '') . ' ' . $u->name) : 'Member #' . $e->user_id }} · <span class="pcg-mono">{{ $e->serial_number }}</span>@if ($u && $u->mother_unit) · {{ $u->mother_unit }}@endif · {{ \Illuminate\Support\Carbon::parse($e->created_at)->timezone('Asia/Manila')->format('M j, Y g:i A') }}</p>
                    <div class="ai-msg__q">{{ $e->question }}@if ($e->note)<br><small>{{ $e->note }}</small>@endif</div>
                    @if ($e->status === 'answered')
                        <div class="ai-msg__a pcg-mt"><div class="ai-msg__kind">Answered {{ \Illuminate\Support\Carbon::parse($e->answered_at)->timezone('Asia/Manila')->format('M j, Y g:i A') }}</div><p class="ai-msg__text">{{ $e->reply }}</p></div>
                    @else
                        <form method="POST" action="{{ route('admin.assistant.reply', $e->id) }}" class="pcg-mt">
                            @csrf
                            <label class="pcg-label" for="re{{ $e->id }}">Answer</label>
                            <textarea class="pcg-input" id="re{{ $e->id }}" name="reply" maxlength="3000" rows="4" required></textarea>
                            <div class="pcg-mt"><button class="pcg-btn pcg-btn--cta" type="submit">Send answer</button></div>
                        </form>
                    @endif
                </div>
            </section>
        @endforeach
    </div>
@endsection
