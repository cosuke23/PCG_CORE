@extends('layouts.admin')

@section('title', $doc->title)

@section('content')
    @php
        $ph = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d, 'UTC')->setTimezone('Asia/Manila')->format('M j, Y g:i A') : '—';
        $signed = $steps->where('status', 'signed')->count();
        $headline = match ($doc->status) {
            'completed' => 'Signed by all ' . $steps->count() . ($steps->count() === 1 ? ' signatory' : ' signatories'),
            'cancelled' => 'This document was cancelled',
            default => $next ? 'Waiting for ' . $next->name . ' to sign (' . ($signed + 1) . ' of ' . $steps->count() . ')' : 'Waiting for signatures',
        };
        $manage = \App\Support\AdminPermissions::can('signing.manage');
        $tone = ['valid' => 'success', 'untrusted' => 'warning', 'invalid' => 'danger', 'none' => 'info'];
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $headline }}</h2>
                <p>{{ $doc->title }}@if ($doc->reference) · <span class="pcg-mono">{{ $doc->reference }}</span>@endif @if ($unit) · {{ $unit->code }}@endif</p>
            </div>
            <div class="pcg-actions">
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.signing.download', [$doc->id, $doc->current_version]) }}"><i class="fa-solid fa-download" aria-hidden="true"></i> Download current version (v{{ $doc->current_version }})</a>
                <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.signing.index') }}">All documents</a>
            </div>
        </div>

        @if ($summary)
            <div class="pcg-alert pcg-alert--{{ $tone[$summary['state']] ?? 'info' }}" role="status">{{ $summary['headline'] }}</div>
        @else
            <div class="pcg-alert pcg-alert--danger" role="alert">The stored file could not be read or does not match its recorded fingerprint. Tell the system administrator.</div>
        @endif

        @if ($manage && $doc->status === 'in_progress' && $next)
            <section class="pcg-card pcg-mb" aria-labelledby="sg-next">
                <div class="pcg-card__header"><h3 id="sg-next">Next: {{ $next->name }}@if ($next->role_label) ({{ $next->role_label }})@endif</h3></div>
                <div class="pcg-card__body pcg-stack">
                    <ol>
                        <li>Download the current version (v{{ $doc->current_version }}) and give it to {{ $next->name }}.</li>
                        <li>They open it in Adobe Acrobat Reader, Foxit or PhilSign, sign with their PNPKI certificate (serial <span class="pcg-mono">{{ $next->serial }}</span>) and save. Nothing else may change.</li>
                        <li>Upload the signed file here.</li>
                    </ol>
                    <form method="POST" action="{{ route('admin.signing.upload', $doc->id) }}" enctype="multipart/form-data" class="pcg-form-grid">
                        @csrf
                        <div class="pcg-field"><label class="pcg-label" for="sg-up">Signed PDF</label><input class="pcg-input" type="file" id="sg-up" name="file" accept="application/pdf,.pdf" required></div>
                        <div><button type="submit" class="pcg-btn pcg-btn--cta"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> Check and accept the signature</button></div>
                    </form>
                </div>
            </section>
        @endif

        <section class="pcg-card pcg-mb" aria-labelledby="sg-steps">
            <div class="pcg-card__header"><h3 id="sg-steps">Signatories</h3></div>
            <table class="pcg-table">
                <thead><tr><th scope="col">#</th><th scope="col">Signatory</th><th scope="col">Signs as</th><th scope="col">Certificate</th><th scope="col">Status</th><th scope="col">Signed</th></tr></thead>
                <tbody>
                    @foreach ($steps as $s)
                        <tr>
                            <td class="pcg-num">{{ $s->position }}</td>
                            <td>{{ $s->name }}@if ($s->position_title)<br><span class="pcg-table__muted">{{ $s->position_title }}</span>@endif</td>
                            <td>{{ $s->role_label ?: '—' }}</td>
                            <td><span class="pcg-mono">{{ $s->serial }}</span><br><span class="pcg-table__muted">{{ $s->issuer }}</span></td>
                            <td>@if ($s->status === 'signed')<span class="pcg-badge pcg-badge--success">Signed</span>@else<span class="pcg-badge pcg-badge--warning">Waiting</span>@endif</td>
                            <td class="pcg-num">{{ $ph($s->signed_at) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        @if ($sigs)
            <section class="pcg-mb" aria-labelledby="sg-found">
                <h3 id="sg-found">Signatures in the current version</h3>
                @include('admin.signing.partials.signatures', ['sigs' => $sigs])
            </section>
        @endif

        <section class="pcg-card pcg-mb" aria-labelledby="sg-versions">
            <div class="pcg-card__header"><h3 id="sg-versions">Versions</h3></div>
            <table class="pcg-table">
                <thead><tr><th scope="col">Version</th><th scope="col">Added</th><th scope="col">SHA-256</th><th scope="col">Size</th><th scope="col"><span class="sr-only">Download</span></th></tr></thead>
                <tbody>
                    @foreach ($versions as $v)
                        <tr>
                            <td>v{{ $v->version_no }} {{ $v->step_id ? '(signature added)' : '(original)' }}</td>
                            <td class="pcg-num">{{ $ph($v->created_at) }}</td>
                            <td class="pcg-mono">{{ substr($v->sha256, 0, 16) }}…</td>
                            <td class="pcg-num">{{ number_format($v->size / 1024, 1) }} KB</td>
                            <td><a class="pcg-btn pcg-btn--ghost pcg-btn--sm" href="{{ route('admin.signing.download', [$doc->id, $v->version_no]) }}">Download</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="pcg-card pcg-mb" aria-labelledby="sg-public">
            <div class="pcg-card__header"><h3 id="sg-public">Public check</h3></div>
            <div class="pcg-card__body">
                <p>Anyone who receives the signed PDF can check it at <a href="{{ $verifyUrl }}">{{ $verifyUrl }}</a> with the code <span class="pcg-mono">{{ $doc->code }}</span>. Put the code in the transmittal or the email that carries the file.</p>
            </div>
        </section>

        @if ($manage && $doc->status === 'in_progress')
            <details class="pcg-disclosure">
                <summary>Cancel this document</summary>
                <form method="POST" action="{{ route('admin.signing.cancel', $doc->id) }}" class="pcg-form-grid">
                    @csrf
                    <div class="pcg-field"><label class="pcg-label" for="sg-cr">Reason</label><input class="pcg-input" id="sg-cr" name="reason" required maxlength="500"></div>
                    <div><button type="submit" class="pcg-btn pcg-btn--secondary" data-pcg-confirm="Cancel this document? Its versions stay on record, but no more signatures can be added." data-pcg-confirm-danger="1">Cancel document</button></div>
                </form>
            </details>
        @elseif ($doc->status === 'cancelled')
            <p class="pcg-table__muted">Cancelled {{ $ph($doc->cancelled_at) }}: {{ $doc->cancel_reason }}</p>
        @endif
    </div>
@endsection
