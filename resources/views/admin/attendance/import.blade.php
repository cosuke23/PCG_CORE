@extends('layouts.admin')

@section('title', 'Import a time clock log')

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>Import punches from a time clock</h2>
                <p>Export the attendance log from the time clock (USB download or the device software) and upload it here. You see every line checked before anything is saved; the file itself is never stored. Punches already on record are skipped, so the same file can be uploaded again safely.</p>
            </div>
        </div>
        <section class="pcg-card pcg-mb">
            <div class="pcg-card__body">
                <form method="POST" action="{{ route('admin.attendance.import.preview') }}" enctype="multipart/form-data" class="pcg-form-grid">
                    @csrf
                    <div class="pcg-field"><label class="pcg-label" for="ai-file">Log file (.dat, .txt or .csv, up to 5 MB)</label><input class="pcg-input" type="file" id="ai-file" name="file" required accept=".dat,.txt,.csv"></div>
                    <div class="pcg-field"><label class="pcg-label" for="ai-dev">From time clock (optional)</label>
                        <select class="pcg-input" id="ai-dev" name="device_id"><option value="">Not recorded</option>
                            @foreach ($devices as $d)<option value="{{ $d->id }}">{{ $d->code }} · {{ $d->name }}</option>@endforeach
                        </select></div>
                    <div><button type="submit" class="pcg-btn pcg-btn--cta">Check the file</button></div>
                </form>
            </div>
        </section>
        <section class="pcg-card">
            <div class="pcg-card__header"><h3>Files it reads</h3></div>
            <div class="pcg-card__body">
                <ul>
                    <li><strong>Attendance log of ZKTeco-type time clocks</strong> (<span class="pcg-mono">attlog.dat</span>, <span class="pcg-mono">1_attlog.dat</span>): one punch a line, <span class="pcg-mono">user-number  YYYY-MM-DD HH:MM:SS  verify  state</span>. State 0 is time in, 1 is time out.</li>
                    <li><strong>CSV with a header row</strong> from the device software or a spreadsheet: a column for the user number or serial number (<em>User ID</em>, <em>AC-No.</em>, <em>Serial</em>), the time (<em>Date/Time</em>, or <em>Date</em> and <em>Time</em>), and optionally <em>In/Out</em> or <em>State</em>. Dates as YYYY-MM-DD or MM/DD/YYYY.</li>
                </ul>
                <p class="pcg-table__muted">Times are taken as Philippine time, as the clock shows them. Check the time clock's own clock: punches in the future are refused.</p>
            </div>
        </section>
    </div>
@endsection
