<div class="pcg-field"><label class="pcg-label" for="{{ $prefix }}-code">Code</label><input class="pcg-input pcg-mono" id="{{ $prefix }}-code" name="code" required maxlength="40" value="{{ $d->code ?? old('code') }}" placeholder="MEPCOM-HQ-1"></div>
<div class="pcg-field"><label class="pcg-label" for="{{ $prefix }}-name">Name</label><input class="pcg-input" id="{{ $prefix }}-name" name="name" required maxlength="150" value="{{ $d->name ?? old('name') }}"></div>
<div class="pcg-field"><label class="pcg-label" for="{{ $prefix }}-loc">Place</label><input class="pcg-input" id="{{ $prefix }}-loc" name="location" maxlength="150" value="{{ $d->location ?? old('location') }}"></div>
<div class="pcg-field"><label class="pcg-label" for="{{ $prefix }}-unit">Unit</label>
    <select class="pcg-input" id="{{ $prefix }}-unit" name="org_unit_id"><option value="">—</option>
        @foreach ($units as $u)<option value="{{ $u->id }}" @selected((int) ($d->org_unit_id ?? old('org_unit_id')) === $u->id)>{{ str_repeat('· ', $u->depth ?? 0) }}{{ $u->code }}</option>@endforeach
    </select></div>
<div class="pcg-field"><label class="pcg-label" for="{{ $prefix }}-kind">Kind</label>
    <select class="pcg-input" id="{{ $prefix }}-kind" name="kind">
        @foreach (['biometric' => 'Biometric time clock', 'kiosk' => 'Kiosk', 'other' => 'Other'] as $k => $label)<option value="{{ $k }}" @selected(($d->kind ?? old('kind', 'biometric')) === $k)>{{ $label }}</option>@endforeach
    </select></div>
<div class="pcg-field"><label class="pcg-label" for="{{ $prefix }}-client">Sends through API client</label>
    <select class="pcg-input" id="{{ $prefix }}-client" name="api_client_id"><option value="">None (file import only)</option>
        @foreach ($clients as $c)<option value="{{ $c->id }}" @selected((int) ($d->api_client_id ?? old('api_client_id')) === $c->id)>{{ $c->name }}</option>@endforeach
    </select></div>
