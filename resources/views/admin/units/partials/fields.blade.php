{{-- Form fields of a case type ($def['fields']); $values = current values; $locked = fields fixed after creation --}}
@php $locked = $locked ?? []; @endphp
<div class="pcg-form-grid">
    @foreach ($def['fields'] as $fd)
        @php
            $name = $fd['name']; $val = old($name, $values[$name] ?? '');
            $id = 'f-' . $name; $isLocked = in_array($name, $locked, true);
        @endphp
        <div class="pcg-field {{ $fd['type'] === 'textarea' ? 'pcg-field--wide' : '' }}">
            <label class="pcg-label" for="{{ $id }}">{{ $fd['label'] }}@if (!empty($fd['required'])) <span aria-hidden="true">*</span>@endif</label>
            @if ($fd['type'] === 'textarea')
                <textarea class="pcg-input" id="{{ $id }}" name="{{ $name }}" rows="3" maxlength="5000" @disabled($isLocked)>{{ $val }}</textarea>
            @elseif ($fd['type'] === 'select')
                <select class="pcg-input" id="{{ $id }}" name="{{ $name }}" @required(!empty($fd['required'])) @disabled($isLocked)>
                    <option value="">Choose…</option>
                    @foreach (\App\Support\Units\UnitCases::options($fd['options']) as $k => $l)
                        <option value="{{ $k }}" @selected((string) $val === (string) $k)>{{ $l }}</option>
                    @endforeach
                </select>
            @elseif ($fd['type'] === 'rank')
                <select class="pcg-input" id="{{ $id }}" name="{{ $name }}" @required(!empty($fd['required'])) @disabled($isLocked)>
                    <option value="">Choose…</option>
                    @foreach ($ranks as $r)<option value="{{ $r->id }}" @selected((int) $val === $r->id)>{{ $r->code }} – {{ $r->name }}</option>@endforeach
                </select>
            @elseif ($fd['type'] === 'cycle')
                <select class="pcg-input" id="{{ $id }}" name="{{ $name }}" @disabled($isLocked)>
                    <option value="">None</option>
                    @foreach ($cycles as $cy)<option value="{{ $cy->id }}" @selected((int) $val === $cy->id)>{{ $cy->code }} – {{ $cy->name }}</option>@endforeach
                </select>
            @else
                <input class="pcg-input" id="{{ $id }}" name="{{ $name }}" value="{{ $val }}"
                    type="{{ ['date' => 'date', 'datetime' => 'datetime-local', 'number' => 'number'][$fd['type']] ?? 'text' }}"
                    @if ($fd['type'] === 'number') step="0.01" @endif maxlength="300" @required(!empty($fd['required'])) @disabled($isLocked)>
            @endif
            @error($name)<p class="pcg-error">{{ $message }}</p>@enderror
        </div>
    @endforeach
</div>
