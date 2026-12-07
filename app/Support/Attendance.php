<?php

namespace App\Support;

use App\Models\Personnel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NUP attendance (TOR V5 1.6, docs/NUP_ATTENDANCE.md).
 *
 * Punches come from time clocks (file import or API push) or are added by HR with a
 * reason; they are append-only (void with a reason). Days are worked out on read
 * from the punches, approved leave and the office hours in config('pcg.attendance')
 * (defaults until the directive), so a rule change applies to every day at once.
 * Times are Asia/Manila wall-clock times.
 */
class Attendance
{
    public const TZ = 'Asia/Manila';

    public const STATUSES = [
        'present' => 'Present',
        'late' => 'Late',
        'incomplete' => 'One punch only',
        'absent' => 'Absent',
        'on_leave' => 'On leave',
        'rest_day' => 'Rest day',
        'holiday' => 'Holiday',
        'pending' => 'Not yet',
        'not_enrolled' => 'Not enrolled',
    ];

    public static function ready(): bool
    {
        return Schema::hasTable('attendance_punches') && Schema::hasTable('attendance_enrollments') && Schema::hasTable('attendance_devices');
    }

    public static function now(): Carbon
    {
        return Carbon::now(self::TZ);
    }

    public static function cfg(string $key)
    {
        return config('pcg.attendance.' . $key);
    }

    /** Active enrolments of the people in $personnelIds (or all), keyed by personnel id. */
    public static function enrollments(?array $personnelIds = null): Collection
    {
        return DB::table('attendance_enrollments')->where('is_active', true)
            ->when($personnelIds !== null, fn ($q) => $q->whereIn('personnel_id', $personnelIds ?: [0]))
            ->get()->keyBy('personnel_id');
    }

    /** Enrolled personnel inside the given unit ids (null = everywhere), with rank and unit loaded. */
    public static function people(?array $unitIds, ?int $unitFilter = null): Collection
    {
        $ids = DB::table('attendance_enrollments')->where('is_active', true)->pluck('personnel_id')->all();

        return Personnel::query()->with(['rank', 'currentAssignment.orgUnit'])->whereIn('id', $ids ?: [0])
            ->when($unitIds !== null, fn ($q) => $q->whereHas('openAssignment', fn ($a) => $a->whereIn('org_unit_id', $unitIds ?: [0])))
            ->when($unitFilter, fn ($q) => $q->whereHas('openAssignment', fn ($a) => $a->whereIn('org_unit_id', \App\Models\OrgUnit::find($unitFilter)?->subtreeIds() ?: [0])))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('full_name')->get();
    }

    // ------------------------------------------------------------------ days

    /**
     * personnel id => date => day row, for every date from $from to $to.
     *
     * @param  Collection<int, Personnel>  $people
     */
    public static function days(Collection $people, string $from, string $to): array
    {
        $from = Carbon::parse($from, self::TZ)->startOfDay();
        $to = Carbon::parse($to, self::TZ)->startOfDay();
        $ids = $people->pluck('id')->all();
        $enrol = self::enrollments($ids);

        $punches = DB::table('attendance_punches')->whereIn('personnel_id', $ids ?: [0])->whereNull('voided_at')
            ->whereBetween('punched_at', [$from->toDateTimeString(), $to->copy()->endOfDay()->toDateTimeString()])
            ->orderBy('punched_at')->get(['id', 'personnel_id', 'punched_at', 'direction', 'source']);
        $byDay = [];
        foreach ($punches as $p) {
            $byDay[$p->personnel_id][substr($p->punched_at, 0, 10)][] = $p;
        }
        $leave = self::leaveDays($people, $from, $to);
        $holidays = array_flip(LeaveCalendar::holidays());
        $workDays = array_flip(self::cfg('work_days') ?: [1, 2, 3, 4, 5]);
        $now = self::now();

        $out = [];
        foreach ($people as $person) {
            $e = $enrol[$person->id] ?? null;
            $since = $e ? Carbon::parse($e->created_at, 'UTC')->setTimezone(self::TZ)->startOfDay() : null;
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $date = $d->toDateString();
                $out[$person->id][$date] = self::day($d, $byDay[$person->id][$date] ?? [], $e, $since,
                    isset($leave[$person->id][$date]), isset($holidays[$date]), !isset($workDays[$d->isoWeekday()]), $now);
            }
        }

        return $out;
    }

    /** One day of one person. */
    public static function day(Carbon $d, array $punches, ?object $enrol, ?Carbon $since, bool $onLeave, bool $holiday, bool $restDay, Carbon $now): object
    {
        $date = $d->toDateString();
        [$start, $end] = self::hours($enrol);
        $startAt = Carbon::parse("$date $start", self::TZ);
        $endAt = Carbon::parse("$date $end", self::TZ);

        $in = collect($punches)->firstWhere('direction', 'in') ?? ($punches[0] ?? null);
        $outs = array_values(array_filter($punches, fn ($p) => $p->direction === 'out' && (!$in || $p->punched_at > $in->punched_at)));
        $out = $outs ? end($outs) : (count($punches) > 1 ? end($punches) : null);
        if ($out && $in && $out->id === $in->id) {
            $out = null;
        }
        $inAt = $in ? Carbon::parse($in->punched_at, self::TZ) : null;
        $outAt = $out ? Carbon::parse($out->punched_at, self::TZ) : null;

        $late = $inAt ? max(0, (int) floor(($inAt->getTimestamp() - $startAt->copy()->addMinutes((int) self::cfg('grace_minutes'))->getTimestamp()) / 60)) : 0;
        $under = $outAt ? max(0, (int) floor(($endAt->getTimestamp() - $outAt->getTimestamp()) / 60)) : 0;
        $worked = ($inAt && $outAt) ? self::workedMinutes($date, $inAt, $outAt) : 0;
        $workingDay = !$holiday && !$restDay;

        $status = match (true) {
            !$enrol || ($since && $d->lt($since)) => 'not_enrolled',
            $onLeave => 'on_leave',
            $holiday && !$punches => 'holiday',
            $restDay && !$punches => 'rest_day',
            $inAt && !$outAt && ($d->lt($now->copy()->startOfDay()) || $now->gt($endAt)) => 'incomplete',
            $inAt && $late > 0 && $workingDay => 'late',
            (bool) $inAt => 'present',
            $d->lt($now->copy()->startOfDay()) || $now->gt($endAt) => 'absent',
            default => 'pending',
        };
        if (!$workingDay || in_array($status, ['on_leave', 'not_enrolled'], true)) {
            $late = 0;
            $under = 0;
        }

        return (object) [
            'date' => $date, 'status' => $status, 'working_day' => $workingDay, 'holiday' => $holiday,
            'in' => $inAt?->format('H:i'), 'out' => $outAt?->format('H:i'), 'punches' => $punches,
            'late' => $late, 'undertime' => $under, 'worked' => $worked,
        ];
    }

    /** [start, end] HH:MM for this enrolment. */
    public static function hours(?object $enrol): array
    {
        return [$enrol->work_start ?? null ?: self::cfg('work_start'), $enrol->work_end ?? null ?: self::cfg('work_end')];
    }

    private static function workedMinutes(string $date, Carbon $in, Carbon $out): int
    {
        $secs = max(0, $out->getTimestamp() - $in->getTimestamp());
        $bs = Carbon::parse($date . ' ' . self::cfg('break_start'), self::TZ)->getTimestamp();
        $be = Carbon::parse($date . ' ' . self::cfg('break_end'), self::TZ)->getTimestamp();
        $overlap = max(0, min($out->getTimestamp(), $be) - max($in->getTimestamp(), $bs));

        return (int) floor(($secs - $overlap) / 60);
    }

    /** personnel id => [date => true] for approved leave. */
    private static function leaveDays(Collection $people, Carbon $from, Carbon $to): array
    {
        if (!Schema::hasTable('leave_requests') || $people->isEmpty()) {
            return [];
        }
        $bySerial = $people->mapWithKeys(fn ($p) => [Personnel::normalizeSerial($p->serial_number) => $p->id]);
        $rows = DB::table('leave_requests')->whereRaw('lower(status) = ?', ['approved'])
            ->whereIn('serial_number', $people->pluck('serial_number')->all())
            ->where('start_date', '<=', $to->toDateString())->where('end_date', '>=', $from->toDateString())
            ->get(['serial_number', 'start_date', 'end_date']);
        $out = [];
        foreach ($rows as $r) {
            $pid = $bySerial[Personnel::normalizeSerial($r->serial_number)] ?? null;
            if (!$pid) {
                continue;
            }
            $d = Carbon::parse(max($r->start_date, $from->toDateString()), self::TZ);
            $last = min(substr($r->end_date, 0, 10), $to->toDateString());
            for (; $d->toDateString() <= $last; $d->addDay()) {
                $out[$pid][$d->toDateString()] = true;
            }
        }

        return $out;
    }

    /** Totals of a person's day rows. */
    public static function totals(array $days): array
    {
        $t = ['working_days' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'incomplete' => 0, 'on_leave' => 0,
            'late_minutes' => 0, 'undertime_minutes' => 0, 'worked_minutes' => 0];
        foreach ($days as $d) {
            if ($d->working_day && !in_array($d->status, ['not_enrolled', 'pending'], true)) {   // days still to come do not count
                $t['working_days']++;
            }
            match ($d->status) {
                'present' => $t['present']++,
                'late' => [$t['present']++, $t['late']++],
                'absent' => $t['absent']++,
                'incomplete' => $t['incomplete']++,
                'on_leave' => $d->working_day ? $t['on_leave']++ : null,
                default => null,
            };
            $t['late_minutes'] += $d->late;
            $t['undertime_minutes'] += $d->undertime;
            $t['worked_minutes'] += $d->worked;
        }

        return $t;
    }

    public static function minutes(int $m): string
    {
        return $m ? intdiv($m, 60) . ':' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT) : '—';
    }

    // ------------------------------------------------------------------ recording

    /**
     * Resolves raw punch rows to people and checks them. Each row: ['id' => device user
     * number or serial, 'time' => string, 'direction' => ?string, 'line' => int].
     * $inScope(personnel id): bool limits the people the caller may record for.
     *
     * @return array{rows: array<int, array>, ok: int, duplicates: int, errors: int}
     */
    public static function check(array $raw, callable $inScope): array
    {
        $enrolByDevice = DB::table('attendance_enrollments')->where('is_active', true)->whereNotNull('device_user_id')
            ->pluck('personnel_id', 'device_user_id')->mapWithKeys(fn ($pid, $k) => [strtoupper(trim((string) $k)) => $pid]);
        $enrolled = DB::table('attendance_enrollments')->where('is_active', true)->pluck('personnel_id')->flip();
        $serials = [];
        $now = self::now();
        $oldest = $now->copy()->subDays(max(1, (int) self::cfg('max_age_days')));
        $rows = [];
        $seen = [];
        $ok = $dup = $err = 0;
        foreach ($raw as $r) {
            $id = strtoupper(trim((string) ($r['id'] ?? '')));
            $row = ['line' => $r['line'] ?? null, 'id' => $id, 'time' => null, 'direction' => self::direction($r['direction'] ?? null),
                'personnel_id' => null, 'device_user_id' => null, 'state' => 'ok', 'error' => null];
            $time = self::parseTime((string) ($r['time'] ?? ''));
            $pid = $enrolByDevice[$id] ?? null;
            if ($pid) {
                $row['device_user_id'] = $id;
            } elseif ($id !== '') {
                $serials[$id] ??= Personnel::whereRaw('UPPER(TRIM(serial_number)) = ?', [Personnel::normalizeSerial($id)])->value('id');
                $pid = $serials[$id] && isset($enrolled[$serials[$id]]) ? $serials[$id] : null;
            }
            if ($id === '') {
                $row['error'] = 'No user number or serial number.';
            } elseif (!$time) {
                $row['error'] = 'The time is not a date and time (use YYYY-MM-DD HH:MM).';
            } elseif ($time->gt($now->copy()->addMinutes(5))) {
                $row['error'] = 'The time is in the future (check the time clock\'s clock).';
            } elseif ($time->lt($oldest)) {
                $row['error'] = 'Older than ' . self::cfg('max_age_days') . ' days.';
            } elseif (!$pid) {
                $row['error'] = 'Nobody enrolled for attendance has this user number or serial number.';
            } elseif (!$inScope($pid)) {
                $row['error'] = 'This person is not in your unit or command.';
            }
            if ($time) {
                $row['time'] = $time->format('Y-m-d H:i:s');
            }
            $row['personnel_id'] = $pid;
            if (!$row['error']) {
                $fp = self::fingerprint($pid, $row['time']);
                if (isset($seen[$fp])) {
                    $row['state'] = 'duplicate';
                } else {
                    $seen[$fp] = true;
                }
            }
            $rows[] = $row;
        }
        // already recorded earlier
        $fps = collect($rows)->filter(fn ($r) => !$r['error'] && $r['state'] === 'ok')->map(fn ($r) => self::fingerprint($r['personnel_id'], $r['time']));
        $known = $fps->isEmpty() ? [] : array_flip(DB::table('attendance_punches')->whereIn('fingerprint', $fps->values()->all())->pluck('fingerprint')->all());
        foreach ($rows as &$r) {
            if ($r['error']) {
                $r['state'] = 'error';
                $err++;
            } elseif ($r['state'] === 'duplicate' || isset($known[self::fingerprint($r['personnel_id'], $r['time'])])) {
                $r['state'] = 'duplicate';
                $dup++;
            } else {
                $ok++;
            }
        }

        return ['rows' => $rows, 'ok' => $ok, 'duplicates' => $dup, 'errors' => $err];
    }

    /** Saves the 'ok' rows of a check(). Returns how many were new. */
    public static function save(array $rows, string $source, ?int $deviceId, ?int $adminId): int
    {
        $n = 0;
        foreach ($rows as $r) {
            if (($r['state'] ?? '') !== 'ok') {
                continue;
            }
            $n += DB::table('attendance_punches')->insertOrIgnore([
                'personnel_id' => $r['personnel_id'], 'punched_at' => $r['time'], 'direction' => $r['direction'], 'source' => $source,
                'device_id' => $deviceId, 'device_user_id' => $r['device_user_id'], 'fingerprint' => self::fingerprint($r['personnel_id'], $r['time']),
                'recorded_by' => $adminId, 'created_at' => now(),
            ]);
        }

        return $n;
    }

    public static function fingerprint(int $personnelId, string $time): string
    {
        return hash('sha256', $personnelId . '|' . substr($time, 0, 19));
    }

    public static function direction($v): ?string
    {
        $v = strtolower(trim((string) $v));

        return match (true) {
            in_array($v, ['in', 'i', '0', '4', 'check-in', 'checkin', 'check in', 'time in', 'timein', 'c/in'], true) => 'in',
            in_array($v, ['out', 'o', '1', '5', 'check-out', 'checkout', 'check out', 'time out', 'timeout', 'c/out'], true) => 'out',
            default => null,
        };
    }

    /** Asia/Manila time from the formats time clocks and spreadsheets write. */
    public static function parseTime(string $v): ?Carbon
    {
        $v = trim(preg_replace('/\s+/', ' ', $v));
        if ($v === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})$/', $v)) {
            try {
                return Carbon::parse($v)->setTimezone(self::TZ);
            } catch (\Throwable $e) {
                return null;
            }
        }
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i', 'm/d/Y H:i:s', 'm/d/Y H:i', 'm/d/Y h:i:s A', 'm/d/Y h:i A', 'Y/m/d H:i:s', 'Y/m/d H:i'] as $f) {
            try {
                $c = Carbon::createFromFormat('!' . $f, $v, self::TZ);
                $errors = \DateTime::getLastErrors();
                if ($c && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                    return $c;
                }
            } catch (\Throwable $e) {
            }
        }

        return null;
    }

    /**
     * Raw rows from a time clock file: ZKTeco-style attendance logs (attlog.dat:
     * user, date time, verify, state ...) or a CSV with a header row naming the
     * user / serial, the time (or date and time) and optionally the direction.
     *
     * @return array{rows: array<int, array>, format: string}
     */
    public static function parseFile(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split('/\r\n|\r|\n/', trim($content)) ?: [];
        $first = $lines[0] ?? '';
        $rows = [];
        if (str_contains($first, ',') && preg_match('/[a-z]{3,}/i', $first)) {
            $head = array_map(fn ($h) => strtolower(trim($h)), str_getcsv($first));
            $col = fn (array $names) => collect($head)->search(fn ($h) => collect($names)->contains(fn ($n) => str_contains($h, $n)));
            $id = $col(['serial', 'user', 'badge', 'enroll', 'employee', 'ac-no', 'ac no', 'id']);
            $date = $col(['date']);
            $time = $col(['datetime', 'timestamp', 'time']);
            $dir = $col(['direction', 'state', 'type', 'status', 'in/out']);
            if ($date !== false && $time === $date) {
                $time = false;
            }
            foreach (array_slice($lines, 1) as $i => $line) {
                if (trim($line) === '') {
                    continue;
                }
                $c = array_map('trim', str_getcsv($line));
                $t = $time !== false ? ($c[$time] ?? '') : '';
                if ($date !== false && !preg_match('/\d{1,4}[-\/]\d{1,2}[-\/]\d{1,4}/', $t)) {
                    $t = trim(($c[$date] ?? '') . ' ' . $t);
                }
                $rows[] = ['line' => $i + 2, 'id' => $id !== false ? ($c[$id] ?? '') : '', 'time' => $t, 'direction' => $dir !== false ? ($c[$dir] ?? null) : null];
            }

            return ['rows' => $rows, 'format' => 'csv'];
        }
        foreach ($lines as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            if (preg_match('/^\s*(\S+)\s+(\d{4}-\d{2}-\d{2})\s+(\d{1,2}:\d{2}(?::\d{2})?)(?:\s+(\d+))?(?:\s+(\d+))?/', $line, $m)) {
                $rows[] = ['line' => $i + 1, 'id' => $m[1], 'time' => $m[2] . ' ' . preg_replace('/^(\d):/', '0$1:', $m[3]), 'direction' => $m[5] ?? null];
            } else {
                $rows[] = ['line' => $i + 1, 'id' => '', 'time' => '', 'direction' => null];
            }
        }

        return ['rows' => $rows, 'format' => 'attlog'];
    }
}
