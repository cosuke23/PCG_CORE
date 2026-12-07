{{-- What the verifier found in each signature ($sigs from App\Support\Signing\SignatureVerifier). --}}
@php
    $badge = ['valid' => ['success', 'Valid'], 'untrusted' => ['warning', 'Not confirmed as PNPKI'], 'invalid' => ['danger', 'Not valid']];
    $rev = ['good' => 'Not revoked', 'revoked' => 'Revoked', 'unknown' => 'Revocation not checked', 'not_checked' => 'Revocation not checked'];
    $ph = fn ($t) => $t ? \Illuminate\Support\Carbon::createFromTimestampUTC($t)->setTimezone('Asia/Manila')->format('M j, Y g:i A') : '—';
@endphp
<ol class="pcg-stack sg-sigs">
    @foreach ($sigs as $i => $s)
        @php [$tone, $label] = $badge[$s['state']] ?? ['info', $s['state']]; @endphp
        <li class="pcg-card">
            <div class="pcg-card__body">
                <p><strong>Signature {{ $i + 1 }}</strong> <span class="pcg-badge pcg-badge--{{ $tone }}">{{ $label }}</span>
                    @if (!empty($s['covers_whole_file']))<span class="pcg-badge pcg-badge--info">Covers the whole file</span>@endif</p>
                <dl class="pcg-dl">
                    <div><dt>Signer</dt><dd>{{ $s['signer'] ?: 'Unknown' }}@if (!empty($s['organization'])) · {{ $s['organization'] }}@endif</dd></div>
                    <div><dt>Issued by</dt><dd>{{ $s['issuer'] ?? '—' }}</dd></div>
                    <div><dt>Signed</dt><dd class="pcg-num">{{ $ph($s['signed_at'] ?? null) }}</dd></div>
                    @if (!empty($s['serial']))<div><dt>Certificate serial</dt><dd class="pcg-mono">{{ $s['serial'] }}</dd></div>@endif
                    @if (!empty($s['chain']))<div><dt>Certificate chain</dt><dd>{{ implode(' → ', $s['chain']) }}</dd></div>@endif
                    <div><dt>Revocation</dt><dd>{{ $rev[$s['revocation'] ?? 'not_checked'] ?? '—' }}</dd></div>
                </dl>
                @if (!empty($s['notes']))
                    <ul class="pcg-table__muted">@foreach ($s['notes'] as $n)<li>{{ $n }}</li>@endforeach</ul>
                @endif
            </div>
        </li>
    @endforeach
</ol>
