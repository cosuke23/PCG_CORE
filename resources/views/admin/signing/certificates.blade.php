@extends('layouts.admin')

@section('title', 'Signatory certificates')

@section('content')
    @php $active = $list->where('is_active', true)->count(); @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $active === 1 ? '1 signatory has' : $active . ' signatories have' }} a registered PNPKI certificate</h2>
                <p>Register the <strong>public</strong> certificate (.cer) of each person who signs documents. The HRMIS accepts a signature for a step only when it was made with the certificate registered for that signatory. Never upload a .p12 file or a private key: the private key stays with its owner.</p>
            </div>
            <div class="pcg-actions"><a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.signing.index') }}">Signed documents</a></div>
        </div>

        <section class="pcg-card pcg-mb" aria-labelledby="sc-trust">
            <div class="pcg-card__header"><h3 id="sc-trust">PNPKI certificates trusted by this server</h3></div>
            <div class="pcg-card__body">
                @if (!$trustInstalled)
                    <p class="pcg-alert pcg-alert--warning">None installed. The server owner downloads DICT's PNPKI root and intermediate certificates, checks their fingerprints with DICT, and saves them as one PEM file at the path in <span class="pcg-mono">PCG_PNPKI_CA_BUNDLE</span> (docs/DIGITAL_SIGNATURES.md).</p>
                @else
                    <ul>
                        @foreach ($trust as $t)
                            <li>{{ $t['name'] }} <span class="pcg-table__muted">valid to {{ $t['valid_to'] ? gmdate('Y-m-d', $t['valid_to']) : '—' }}</span> <span class="pcg-mono">{{ substr($t['fingerprint'], 0, 23) }}…</span></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>

        <section class="pcg-card pcg-mb" aria-labelledby="sc-add">
            <div class="pcg-card__header"><h3 id="sc-add">Register a certificate</h3></div>
            <div class="pcg-card__body">
                <form method="POST" action="{{ route('admin.signing.certificates.store') }}" enctype="multipart/form-data" class="pcg-form-grid">
                    @csrf
                    <div class="pcg-field"><label class="pcg-label" for="sc-name">Name as shown</label><input class="pcg-input" id="sc-name" name="name" required maxlength="150" value="{{ old('name') }}"></div>
                    <div class="pcg-field"><label class="pcg-label" for="sc-title">Position (optional)</label><input class="pcg-input" id="sc-title" name="position_title" maxlength="150" value="{{ old('position_title') }}" placeholder="Commander, MEPCOM"></div>
                    <div class="pcg-field"><label class="pcg-label" for="sc-serial">Serial number (optional)</label><input class="pcg-input pcg-mono" id="sc-serial" name="serial_number" maxlength="100" value="{{ old('serial_number') }}"></div>
                    <div class="pcg-field"><label class="pcg-label" for="sc-file">Public certificate (.cer, .crt, .pem)</label><input class="pcg-input" type="file" id="sc-file" name="certificate" accept=".cer,.crt,.pem,.der" required></div>
                    <div><button type="submit" class="pcg-btn pcg-btn--cta">Register</button></div>
                </form>
                <p class="pcg-table__muted">To get the .cer: in Adobe Acrobat, Preferences › Signatures › Identities &amp; Trusted Certificates › Digital IDs › choose the PNPKI ID › Export; or ask the signatory to export it from PhilSign or the Windows certificate store (no private key).</p>
            </div>
        </section>

        <section class="pcg-card" aria-labelledby="sc-list">
            <div class="pcg-card__header"><h3 id="sc-list">Registered</h3></div>
            @if ($list->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">No certificates yet.</p></div>
            @else
                <table class="pcg-table">
                    <thead><tr><th scope="col">Signatory</th><th scope="col">Certificate</th><th scope="col">Valid</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($list as $c)
                            <tr>
                                <td>{{ $c->name }}@if ($c->position_title)<br><span class="pcg-table__muted">{{ $c->position_title }}</span>@endif</td>
                                <td><span class="pcg-mono">{{ $c->serial }}</span><br><span class="pcg-table__muted">{{ $c->issuer }}</span></td>
                                <td class="pcg-num">{{ $c->valid_from ? substr($c->valid_from, 0, 10) : '—' }} to {{ $c->valid_to ? substr($c->valid_to, 0, 10) : '—' }}</td>
                                <td>
                                    @if ($c->is_active)<span class="pcg-badge pcg-badge--success">Active</span>@else<span class="pcg-badge pcg-badge--danger">Deactivated</span><br><span class="pcg-table__muted">{{ $c->deactivation_reason }}</span>@endif
                                    @unless ($c->chain_trusted)<br><span class="pcg-badge pcg-badge--warning">Not confirmed as PNPKI</span>@endunless
                                </td>
                                <td>
                                    @if ($c->is_active)
                                        <details class="pcg-disclosure">
                                            <summary>Deactivate</summary>
                                            <form method="POST" action="{{ route('admin.signing.certificates.deactivate', $c->id) }}" class="pcg-stack">
                                                @csrf
                                                <label class="pcg-label" for="sc-why{{ $c->id }}">Reason</label>
                                                <input class="pcg-input" id="sc-why{{ $c->id }}" name="reason" required maxlength="500" placeholder="Replaced by a new certificate">
                                                <button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit" data-pcg-confirm="Deactivate this certificate? It can no longer be chosen for new signatures." data-pcg-confirm-danger="1">Deactivate</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
@endsection
