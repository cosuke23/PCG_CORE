@extends('layouts.admin')

@section('title', 'Check a signed file')

@section('content')
    @php $tone = ['valid' => 'success', 'untrusted' => 'warning', 'invalid' => 'danger', 'none' => 'info']; @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $result ? $result['summary']['headline'] : 'Check any signed file' }}</h2>
                <p>Checks PDF signatures, and detached signatures (.p7s) for other files: who signed, whether the certificate leads to PNPKI, was valid and is not revoked, and whether the file changed after signing. The file is checked and discarded, never stored.</p>
            </div>
            <div class="pcg-actions"><a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.signing.index') }}">Signed documents</a></div>
        </div>

        @unless ($trustInstalled)
            <div class="pcg-alert pcg-alert--warning" role="status"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> No PNPKI root certificate is installed on this server yet, so no signer can be confirmed as PNPKI.</div>
        @endunless

        <section class="pcg-card pcg-mb">
            <div class="pcg-card__body">
                <form method="POST" action="{{ route('admin.signing.verify.check') }}" enctype="multipart/form-data" class="pcg-form-grid">
                    @csrf
                    <div class="pcg-field"><label class="pcg-label" for="sv-file">Signed file (PDF, or any file with its .p7s)</label><input class="pcg-input" type="file" id="sv-file" name="file" required></div>
                    <div class="pcg-field"><label class="pcg-label" for="sv-sig">Detached signature (.p7s), for files other than PDF</label><input class="pcg-input" type="file" id="sv-sig" name="signature" accept=".p7s,.p7m,.sig"></div>
                    <div><button type="submit" class="pcg-btn pcg-btn--cta"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Check</button></div>
                </form>
            </div>
        </section>

        @if ($result)
            <div class="pcg-alert pcg-alert--{{ $tone[$result['summary']['state']] ?? 'info' }}" role="status">{{ $result['summary']['headline'] }}
                @if ($result['kind'] === 'other') Add its .p7s file to check a detached signature.@endif</div>
            <p class="pcg-table__muted">SHA-256 of the file: <span class="pcg-mono">{{ $result['sha256'] }}</span></p>
            @if ($result['sigs'])
                @include('admin.signing.partials.signatures', ['sigs' => $result['sigs']])
            @endif
        @endif
    </div>
@endsection
