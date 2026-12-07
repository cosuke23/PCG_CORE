@extends('layouts.admin')

@section('title', 'Check the time clock log')

@section('content')
    @php($shown = collect($rows)->sortBy(fn ($r) => [['error' => 0, 'ok' => 1, 'duplicate' => 2][$r['state']], $r['line']])->take(300))
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>{{ number_format($ok) }} new {{ $ok === 1 ? 'punch' : 'punches' }} ready to save</h2>
                <p>{{ number_format(count($rows)) }} lines read ({{ $format === 'csv' ? 'CSV' : 'time clock log' }}): {{ number_format($duplicates) }} already on record or repeated, {{ number_format($errorCount) }} with a problem (not saved). Lines with a problem are listed first.</p>
            </div>
        </div>
        @if ($ok > 0)
            <form method="POST" action="{{ route('admin.attendance.import.confirm') }}" class="pcg-mb">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <button type="submit" class="pcg-btn pcg-btn--cta">Save {{ number_format($ok) }} {{ $ok === 1 ? 'punch' : 'punches' }}</button>
                <a class="pcg-btn pcg-btn--ghost" href="{{ route('admin.attendance.import') }}">Cancel</a>
            </form>
        @else
            <p class="pcg-mb"><a class="pcg-btn pcg-btn--secondary" href="{{ route('admin.attendance.import') }}">Upload another file</a></p>
        @endif
        <section class="pcg-card">
            <table class="pcg-table">
                <thead><tr><th scope="col" class="pcg-num">Line</th><th scope="col">User / serial</th><th scope="col">Person</th><th scope="col">Time</th><th scope="col">In/out</th><th scope="col">Result</th></tr></thead>
                <tbody>
                    @foreach ($shown as $r)
                        <tr>
                            <td class="pcg-num">{{ $r['line'] }}</td>
                            <td class="pcg-mono">{{ $r['id'] }}</td>
                            <td>{{ $r['personnel_id'] ? ($names[$r['personnel_id']] ?? '') : '—' }}</td>
                            <td>{{ $r['time'] ?? '—' }}</td>
                            <td>{{ $r['direction'] ?? '—' }}</td>
                            <td>
                                @if ($r['state'] === 'error')<span class="pcg-badge pcg-badge--danger">{{ $r['error'] }}</span>
                                @elseif ($r['state'] === 'duplicate')<span class="pcg-table__muted">Already on record</span>
                                @else<span class="pcg-badge pcg-badge--success">New</span>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if (count($rows) > 300)<div class="pcg-card__body"><p class="pcg-table__muted">The first 300 lines are shown; all {{ number_format(count($rows)) }} were checked.</p></div>@endif
        </section>
    </div>
@endsection
