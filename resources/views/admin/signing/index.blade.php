@extends('layouts.admin')

@section('title', 'Signed documents')

@section('content')
    @php
        $waiting = (int) ($counts['in_progress'] ?? 0);
        $statusLabel = ['in_progress' => ['warning', 'Waiting for signatures'], 'completed' => ['success', 'Signed by all'], 'cancelled' => ['danger', 'Cancelled']];
    @endphp
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ $waiting === 0 ? 'No documents are' : ($waiting === 1 ? '1 document is' : $waiting . ' documents are') }} waiting for PNPKI signatures</h2>
                <p>Each signatory signs on their own computer with their PNPKI certificate from DICT (Adobe Acrobat, Foxit or PhilSign). Upload each signed file here: the HRMIS checks the signature, the certificate and that nothing else changed, and keeps every version.</p>
            </div>
            <div class="pcg-actions">
                @if (\App\Support\AdminPermissions::can('signing.manage'))
                    <a class="pcg-btn pcg-btn--cta" href="{{ route('admin.signing.create') }}"><i class="fa-solid fa-plus" aria-hidden="true"></i> New document</a>
                @endif
                <a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.signing.verify') }}"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Check a signed file</a>
            </div>
        </div>

        @unless ($trustInstalled)
            <div class="pcg-alert pcg-alert--warning" role="status"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> No PNPKI root certificate is installed on this server yet, so no signature can be confirmed as PNPKI. The server owner installs DICT's root and intermediate certificates (docs/DIGITAL_SIGNATURES.md).</div>
        @endunless

        <form method="GET" class="pcg-filters" action="{{ route('admin.signing.index') }}">
            <div class="pcg-field">
                <label class="pcg-label" for="sg-status">Show</label>
                <select class="pcg-input" id="sg-status" name="status">
                    <option value="">All ({{ $counts->sum() }})</option>
                    @foreach ($statusLabel as $k => [$t, $l])
                        <option value="{{ $k }}" @selected($status === $k)>{{ $l }} ({{ (int) ($counts[$k] ?? 0) }})</option>
                    @endforeach
                </select>
            </div>
            <div><button class="pcg-btn pcg-btn--secondary" type="submit">Show</button></div>
        </form>

        <section class="pcg-card">
            @if ($docs->isEmpty())
                <div class="pcg-card__body"><p class="pcg-empty">No documents here yet.</p></div>
            @else
                <table class="pcg-table">
                    <thead><tr><th scope="col">Document</th><th scope="col">Unit</th><th scope="col">Signatories</th><th scope="col">Status</th><th scope="col">Added</th></tr></thead>
                    <tbody>
                        @foreach ($docs as $d)
                            @php
                                $ds = $steps[$d->id] ?? collect();
                                $done = $ds->where('status', 'signed')->count();
                                [$tone, $label] = $statusLabel[$d->status] ?? ['info', $d->status];
                            @endphp
                            <tr>
                                <td><a href="{{ route('admin.signing.show', $d->id) }}">{{ $d->title }}</a>@if ($d->reference)<br><span class="pcg-table__muted">{{ $d->reference }}</span>@endif</td>
                                <td>{{ $units[$d->org_unit_id] ?? '—' }}</td>
                                <td><span class="pcg-num">{{ $done }}/{{ $ds->count() }}</span> <span class="pcg-table__muted">{{ $ds->pluck('name')->implode(', ') }}</span></td>
                                <td><span class="pcg-badge pcg-badge--{{ $tone }}">{{ $label }}</span></td>
                                <td class="pcg-num">{{ \Illuminate\Support\Carbon::parse($d->created_at)->format('M j, Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
@endsection
