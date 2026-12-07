@extends('layouts.auth')

@section('title', 'Check a signed PCG document')
@section('eyebrow', 'Document check')
@section('headline', 'Documents signed with PNPKI')
@section('intro', 'Check a document that MEPCOM signed digitally with PNPKI certificates issued by DICT. Enter the code from the transmittal, then upload your copy to confirm it is the signed file.')

@section('content')
    <span class="pcg-auth__role">Signed document</span>
    @if ($doc)
        @php
            $ph = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d, 'UTC')->setTimezone('Asia/Manila')->format('F j, Y g:i A') : '—';
            $signed = $steps->where('status', 'signed')->count();
        @endphp
        @if ($doc->status === 'completed')
            <div class="pcg-alert pcg-alert--success" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Signed by all {{ $steps->count() }} {{ $steps->count() === 1 ? 'signatory' : 'signatories' }}.</div>
        @else
            <div class="pcg-alert pcg-alert--warning" role="status"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> Still being signed: {{ $signed }} of {{ $steps->count() }} signatures so far.</div>
        @endif
        <dl class="pcg-dl">
            <div><dt>Document</dt><dd>{{ $doc->title }}</dd></div>
            @if ($doc->reference)<div><dt>Reference</dt><dd class="pcg-mono">{{ $doc->reference }}</dd></div>@endif
            @foreach ($steps as $s)
                <div><dt>{{ $s->role_label ?: 'Signatory ' . $s->position }}</dt><dd>{{ $s->name }}@if ($s->position_title), {{ $s->position_title }}@endif · {{ $s->status === 'signed' ? 'signed ' . $ph($s->signed_at) : 'not signed yet' }}</dd></div>
            @endforeach
        </dl>

        @if ($check)
            @if ($check['match'] && $check['match'] === $check['latest'] && $doc->status === 'completed')
                <div class="pcg-alert pcg-alert--success" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Your copy is exactly the final signed document.</div>
            @elseif ($check['match'])
                <div class="pcg-alert pcg-alert--warning" role="status">Your copy is version {{ $check['match'] }} of this document{{ $check['match'] === 1 ? ' (before any signature)' : '' }}, not the {{ $doc->status === 'completed' ? 'final signed' : 'latest' }} version.</div>
            @else
                <div class="pcg-alert pcg-alert--danger" role="alert"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i> Your copy is not a version of this document. It may have been changed or it is a different file.</div>
            @endif
            <p class="pcg-help">Signatures found in your copy: {{ $check['summary']['headline'] }}</p>
            @if ($check['sigs'])
                <ul class="pcg-help">
                    @foreach ($check['sigs'] as $s)
                        <li>{{ $s['signer'] ?: 'Unknown signer' }}: {{ ['valid' => 'valid', 'untrusted' => 'intact, certificate not confirmed as PNPKI', 'invalid' => 'not valid'][$s['state']] ?? $s['state'] }}</li>
                    @endforeach
                </ul>
            @endif
        @endif

        <form method="POST" action="{{ route('signing.verify.check', $doc->code) }}" enctype="multipart/form-data">
            @csrf
            <div class="pcg-field">
                <label class="pcg-label" for="vd-file">Check your copy (PDF; checked, never kept)</label>
                <input class="pcg-input" type="file" id="vd-file" name="file" accept="application/pdf,.pdf" required>
            </div>
            <button type="submit" class="pcg-btn pcg-btn--primary pcg-btn--block">Check my copy</button>
        </form>
        <p class="pcg-help">Adobe Acrobat Reader also shows the signatures in its Signatures panel once DICT's PNPKI root certificate is trusted on your computer.</p>
    @else
        <h2>Check a signed document</h2>
        @if ($code !== '')
            <div class="pcg-alert pcg-alert--danger" role="alert" id="form-errors">No signed document has the code <strong>{{ $code }}</strong>. Check it and try again.</div>
        @endif
        <form method="GET" action="{{ route('signing.verify') }}">
            <div class="pcg-field">
                <label class="pcg-label" for="code">Document code</label>
                <input class="pcg-input pcg-mono" type="text" id="code" name="code" value="{{ $code }}" placeholder="XXXX-XXXX-XXXX"
                    autocomplete="off" spellcheck="false" required autofocus maxlength="14" @if ($code !== '') aria-invalid="true" aria-describedby="form-errors" @endif>
            </div>
            <button type="submit" class="pcg-btn pcg-btn--primary pcg-btn--block">Check</button>
        </form>
    @endif
@endsection
