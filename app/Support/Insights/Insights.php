<?php

namespace App\Support\Insights;

use App\Models\OrgUnit;
use App\Models\Personnel;
use App\Support\PromotionEligibility;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AI-assisted workforce analytics (TOR V5 1.9, docs/AI_ANALYTICS_AND_ASSISTANT.md).
 *
 * Every card is built from aggregated counts inside the viewer's OrgScope units and carries what the
 * TOR asks for: data period, sources, filters, freshness, assumptions, uncertainty, limitations and the
 * material factors. Breakdown cells below config('pcg.ai.insights.min_cell') are suppressed. Nothing
 * here ranks, scores or decides anything about a person: the cards are advisory and name no one.
 */
class Insights
{
    /** @param int[]|null $unitIds null = organization-wide */
    public function __construct(private ?array $unitIds, private string $scopeLabel)
    {
    }

    public static function today(): Carbon
    {
        return Carbon::today('Asia/Manila');
    }

    public static function minCell(): int
    {
        return max(1, (int) config('pcg.ai.insights.min_cell', 5));
    }

    /** A breakdown count for display: small counts are suppressed. */
    public static function cell(int $n): string
    {
        $k = self::minCell();

        return $n > 0 && $n < $k ? "fewer than {$k}" : (string) $n;
    }

    /** @return array<int, array> */
    public function cards(): array
    {
        return array_values(array_filter([
            $this->distribution(),
            $this->vacancyTrend(),
            $this->attrition(),
            $this->retirement(),
            $this->training(),
        ]));
    }

    // ------------------------------------------------------------------ helpers

    private function months(int $count, ?Carbon $end = null): array
    {
        $end = ($end ?? self::today())->copy()->startOfMonth();
        $out = [];
        for ($i = $count - 1; $i >= 0; $i--) {
            $out[] = $end->copy()->subMonths($i)->format('Y-m');
        }

        return $out;
    }

    private function bucket(iterable $dates, array $months): array
    {
        $counts = array_fill_keys($months, 0);
        foreach ($dates as $d) {
            $m = substr((string) $d, 0, 7);
            if (isset($counts[$m])) {
                $counts[$m]++;
            }
        }

        return $counts;
    }

    private function unitNames(array $ids): array
    {
        return OrgUnit::whereIn('id', $ids ?: [0])->pluck('code', 'id')->all();
    }

    private function scopeFilter(): string
    {
        return $this->unitIds === null ? 'All units (organization-wide)' : 'Your units: ' . $this->scopeLabel;
    }

    private function meta(array $m): array
    {
        return $m + ['filters' => $this->scopeFilter(), 'computed' => now('Asia/Manila')->format('M j, Y g:i A')];
    }

    private function people()
    {
        return Personnel::query()->when($this->unitIds !== null, fn ($q) => $q->whereHas('openAssignment', fn ($a) => $a->whereIn('org_unit_id', $this->unitIds ?: [0])));
    }

    private static function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1), '0'), '.');
    }

    // ------------------------------------------------------------------ 1. manpower distribution

    private function distribution(): ?array
    {
        if (!Schema::hasTable('positions')) {
            return null;
        }
        $c = \App\Support\Positions::complement($this->unitIds);
        $t = $c['totals'];
        $rows = collect($c['rows']);
        $short = $rows->filter(fn ($r) => $r['authorized'] > 0)->sortByDesc('vacant')->take(3)
            ->filter(fn ($r) => $r['vacant'] > 0)->map(fn ($r) => "{$r['code']}: {$r['vacant']} of {$r['authorized']} billets vacant")->values()->all();
        $noBillets = $rows->where('authorized', 0)->count();
        $headline = $t['authorized']
            ? "{$t['strength']} people on strength against {$t['authorized']} authorized billets ({$t['fill_percent']}% filled)"
            : "{$t['strength']} people on strength; no authorized billets recorded yet";

        return [
            'key' => 'distribution', 'title' => 'Manpower distribution', 'headline' => $headline,
            'summary' => [
                $t['authorized'] ? "{$t['vacant']} billets are vacant across " . $rows->where('vacant', '>', 0)->count() . ' units.' : 'Record the table of organization under Positions to compare strength with authorized billets.',
                $noBillets ? "{$noBillets} units have people on strength but no billets recorded, so they cannot be compared." : null,
            ],
            'table' => ['columns' => ['Unit', 'Authorized', 'Filled', 'Vacant', 'On strength'],
                'rows' => $rows->map(fn ($r) => [$r['code'], $r['authorized'], $r['filled'], $r['vacant'], $r['strength']])->values()->all()],
            'meta' => $this->meta([
                'period' => 'As of today', 'sources' => 'positions, position_holders, personnel_assignments, personnel (active service status)',
                'freshness' => 'Live: read when this page opened',
                'assumptions' => ['On strength = active personnel with an open assignment to the unit.', 'Filled = a billet with a current holder.'],
                'uncertainty' => 'Exact counts (no estimate).',
                'limitations' => ['Only as complete as the positions recorded from the table of organization.'],
                'factors' => $short ?: ['No unit has vacant billets.'],
            ]),
            'inspect' => [['Positions and vacancies', route('admin.positions.index')]],
        ];
    }

    // ------------------------------------------------------------------ 2. vacancy trend

    private function vacancyTrend(): ?array
    {
        if (!Schema::hasTable('positions') || !Schema::hasTable('position_holders')) {
            return null;
        }
        $months = $this->months(12);
        $positions = DB::table('positions')->where('is_active', true)
            ->when($this->unitIds !== null, fn ($q) => $q->whereIn('org_unit_id', $this->unitIds ?: [0]))->get(['id', 'created_at']);
        if ($positions->isEmpty()) {
            return null;
        }
        $holders = DB::table('position_holders')->whereIn('position_id', $positions->pluck('id')->all())->get(['position_id', 'start_date', 'end_date']);
        $series = [];
        foreach ($months as $m) {
            $end = Carbon::parse($m . '-01')->endOfMonth()->toDateString();
            $auth = $positions->filter(fn ($p) => substr((string) $p->created_at, 0, 10) <= $end)->pluck('id')->flip();
            $filled = $holders->filter(fn ($h) => isset($auth[$h->position_id]) && $h->start_date <= $end && (!$h->end_date || $h->end_date > $end))
                ->pluck('position_id')->unique()->count();
            $series[$m] = $auth->count() ? round(100 * ($auth->count() - $filled) / $auth->count(), 1) : null;
        }
        $known = array_filter($series, fn ($v) => $v !== null);
        $f = Forecast::linear(array_values($known), 3);
        $first = reset($known);
        $last = end($known);
        $dir = abs($f['slope']) < 0.2 ? 'steady' : ($f['slope'] > 0 ? 'rising' : 'falling');

        return [
            'key' => 'vacancy', 'title' => 'Vacancy trend', 'headline' => "Vacancy rate {$last}% now, {$dir} over the last " . (count($known) === 1 ? 'month' : count($known) . ' months'),
            'summary' => ["It was {$first}% at the start of the period. The trend line moves " . self::fmt($f['slope']) . ' points a month.',
                "If the trend holds, in 3 months it would be about {$f['forecast'][2]['point']}% (80% range {$f['forecast'][2]['low']}–{$f['forecast'][2]['high']}%)."],
            'series' => ['labels' => array_keys($series), 'values' => array_values($series), 'unit' => '%', 'forecast' => $f['forecast']],
            'meta' => $this->meta([
                'period' => reset($months) . ' to ' . end($months) . ' (month-ends)', 'sources' => 'positions (created date), position_holders (start and end dates)',
                'freshness' => 'Live', 'assumptions' => ['A billet counts from the month it was recorded.', 'Vacancy rate = vacant billets / authorized billets at each month-end.'],
                'uncertainty' => "Forecast confidence: {$f['confidence']} ({$f['confidence_reason']}). 80% prediction interval shown.",
                'limitations' => ['Billets deactivated later are left out of every month (their end date is not kept).', 'Billets recorded late make the early months look emptier or fuller than they were.'],
                'factors' => ['Trend slope ' . self::fmt($f['slope']) . ' points a month' . ($f['r2'] !== null ? ', fit R² ' . $f['r2'] : '') . '.'],
            ]),
            'model' => $f, 'inspect' => [['Positions and vacancies', route('admin.positions.index')]],
        ];
    }

    // ------------------------------------------------------------------ 3. attrition and recruitment

    private function attrition(): ?array
    {
        if (!Schema::hasTable('personnel_separations')) {
            return null;
        }
        $hist = max(12, (int) config('pcg.ai.insights.history_months', 24));
        $horizon = max(1, (int) config('pcg.ai.insights.forecast_months', 6));
        $months = $this->months($hist);
        $from = reset($months) . '-01';
        $seps = DB::table('personnel_separations')->whereNull('reversed_at')->where('effective_date', '>=', $from)
            ->when($this->unitIds !== null, fn ($q) => $q->whereIn('org_unit_id', $this->unitIds ?: [0]))
            ->get(['type', 'effective_date', 'org_unit_id']);
        $joinIds = DB::table('personnel_assignments')->when($this->unitIds !== null, fn ($q) => $q->whereIn('org_unit_id', $this->unitIds ?: [0]))
            ->distinct()->pluck('personnel_id');
        $joins = DB::table('personnel')->whereIn('id', $joinIds->all() ?: [0])->where('date_entered_service', '>=', $from)->pluck('date_entered_service');

        $losses = $this->bucket($seps->pluck('effective_date'), $months);
        $gains = $this->bucket($joins, $months);
        $f = Forecast::linear(array_values($losses), $horizon);
        $last12 = array_slice($losses, -12, null, true);
        $gain12 = array_sum(array_slice($gains, -12));
        $loss12 = array_sum($last12);
        $strength = $this->people()->where('service_status', 'active')->count();
        $rate = $strength ? round(100 * $loss12 / ($strength + $loss12 / 2), 1) : null;

        $recent = $seps->filter(fn ($s) => $s->effective_date >= array_key_first($last12) . '-01');
        $types = \App\Support\Separations::TYPES;
        $byType = $recent->groupBy('type')->map->count()->sortDesc();
        $byUnit = $recent->groupBy('org_unit_id')->map->count()->sortDesc()->take(3);
        $names = $this->unitNames($byUnit->keys()->all());
        $factors = [];
        foreach ($byType as $type => $n) {
            $factors[] = ($types[$type] ?? $type) . ': ' . self::cell($n) . ' in the last 12 months';
        }
        foreach ($byUnit as $u => $n) {
            if ($n >= self::minCell()) {
                $factors[] = 'Most separations in the last 12 months: ' . ($names[$u] ?? 'unit ' . $u) . " ({$n})";
            }
        }

        return [
            'key' => 'attrition', 'title' => 'Attrition and recruitment',
            'headline' => "{$loss12} separations and {$gain12} entries into the service in the last 12 months",
            'summary' => [
                $rate !== null ? "Annual attrition rate about {$rate}% of average strength." : null,
                "Separations averaged " . self::fmt($f['mean']) . " a month over {$f['n']} months; the trend moves " . self::fmt($f['slope']) . ' a month.',
                "If the trend holds, the next {$horizon} months would see about {$f['total']['point']} separations (80% range {$f['total']['low']}–{$f['total']['high']}).",
            ],
            'series' => ['labels' => array_keys($losses), 'values' => array_values($losses), 'second' => array_values($gains),
                'labels_legend' => ['Separations', 'Entered service'], 'unit' => '', 'forecast' => $f['forecast']],
            'meta' => $this->meta([
                'period' => reset($months) . ' to ' . end($months), 'sources' => 'personnel_separations (not reversed), personnel.date_entered_service, personnel_assignments',
                'freshness' => 'Live; separations count from their effective date',
                'assumptions' => ['Entries = people who entered the service in the month and were ever assigned to these units.', 'Attrition rate = separations in 12 months / (strength today + half of them).'],
                'uncertainty' => "Forecast confidence: {$f['confidence']} ({$f['confidence_reason']}). Back-test on the last {$f['backtest']['months']} months: average error "
                    . ($f['backtest']['mae'] ?? '—') . ' a month (plain average: ' . ($f['backtest']['naive_mae'] ?? '—') . ').',
                'limitations' => ['Separations recorded in the HRMIS only (since it started keeping them); older ones are missing, so early months read low.',
                    'People without a date entered service are not counted as entries.', 'A linear trend cannot foresee policy changes or one-off events.'],
                'factors' => $factors ?: ['No separations in the last 12 months.'],
            ]),
            'model' => $f,
            'inspect' => [['Retirement and separation', route('admin.separations.index')], ['Attrition report', route('admin.reports.index', ['type' => 'attrition'])]],
        ];
    }

    // ------------------------------------------------------------------ 4. retirement planning

    private function retirement(): ?array
    {
        $age = (int) config('pcg.retirement.compulsory_age');
        $today = self::today();
        $years = [];
        $limitations = [];
        if ($age > 0) {
            $dobs = $this->people()->where('service_status', 'active')->whereNotNull('date_of_birth')
                ->where('date_of_birth', '<=', $today->copy()->addYears(5)->endOfYear()->subYears($age)->toDateString())->pluck('date_of_birth');
            for ($y = (int) $today->year; $y <= $today->year + 4; $y++) {
                $years[$y] = 0;
            }
            $overdue = 0;
            foreach ($dobs as $d) {
                $ret = Carbon::parse($d)->addYears($age);
                if ($ret->lt($today)) {
                    $overdue++;
                } elseif (isset($years[$ret->year])) {
                    $years[$ret->year]++;
                }
            }
            $noDob = $this->people()->where('service_status', 'active')->whereNull('date_of_birth')->count();
            if ($noDob) {
                $limitations[] = "{$noDob} active personnel have no date of birth recorded and are not counted.";
            }
        } else {
            $limitations[] = 'Compulsory retirement is not counted: PCG_RETIREMENT_AGE is not set (it must come from the directive).';
        }

        $ete = [];
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'ete')) {
            $serials = $this->people()->where('service_status', 'active')->pluck('serial_number');
            $months = [];
            for ($i = 0; $i < 12; $i++) {
                $months[] = $today->copy()->startOfMonth()->addMonths($i)->format('Y-m');
            }
            $dates = DB::table('users')->whereIn('serial_number', $serials->all() ?: ['-'])->where('registration_type', 'non_officer')
                ->whereNotNull('ete')->where('ete', '>=', $today->toDateString())->where('ete', '<=', $today->copy()->addMonths(12)->toDateString())->pluck('ete');
            $ete = $this->bucket($dates, $months);
        }
        if (!$years && !array_sum($ete)) {
            return [
                'key' => 'retirement', 'title' => 'Retirement and re-enlistment planning', 'headline' => 'Nothing to plan from yet',
                'summary' => ['No compulsory retirements can be counted and no non-officer terms of enlistment end in the next 12 months.'],
                'meta' => $this->meta(['period' => 'Next 12 months to 5 years', 'sources' => 'personnel.date_of_birth, users.ete', 'freshness' => 'Live',
                    'assumptions' => [], 'uncertainty' => 'Exact counts from recorded dates.', 'limitations' => $limitations, 'factors' => []]),
                'inspect' => [['Re-enlistment', route('admin.reenlistment.index')]],
            ];
        }
        $next12 = array_sum($ete);
        $summary = [];
        if ($years) {
            $summary[] = 'Compulsory retirements at age ' . $age . ': ' . implode(', ', array_map(fn ($y, $n) => "{$y}: " . self::cell($n), array_keys($years), $years)) . '.';
            if (!empty($overdue)) {
                $summary[] = self::cell($overdue) . ' active personnel are already past the age: check their records.';
            }
        }
        $summary[] = "{$next12} non-officer terms of enlistment end in the next 12 months.";
        $busiest = $ete ? array_keys($ete, max($ete))[0] : null;

        return [
            'key' => 'retirement', 'title' => 'Retirement and re-enlistment planning',
            'headline' => ($years ? array_sum($years) . ' compulsory retirements in the next 5 years; ' : '') . "{$next12} enlistment terms end within 12 months",
            'summary' => $summary,
            'series' => $ete ? ['labels' => array_keys($ete), 'values' => array_values($ete), 'unit' => ''] : null,
            'meta' => $this->meta([
                'period' => 'Next 12 months (terms) and the next 5 calendar years (retirement)', 'sources' => 'personnel.date_of_birth, users.ete (non-officers)',
                'freshness' => 'Live', 'assumptions' => $age ? ["Retirement on the birthday at age {$age} (PCG_RETIREMENT_AGE)."] : [],
                'uncertainty' => 'Exact counts from recorded dates; early retirement and re-enlistment are not predicted.',
                'limitations' => array_merge($limitations, ['ETE comes from the member\'s account; members without an account are not counted.']),
                'factors' => $busiest && $ete[$busiest] ? ["Busiest month for ending terms: {$busiest} (" . self::cell($ete[$busiest]) . ')'] : [],
            ]),
            'inspect' => [['Re-enlistment', route('admin.reenlistment.index')], ['Retirement and separation', route('admin.separations.index')]],
        ];
    }

    // ------------------------------------------------------------------ 5. training gaps and qualification coverage

    private function training(): ?array
    {
        if (!config('pcg.promotion.ranks')) {
            return [
                'key' => 'training', 'title' => 'Qualification coverage and training gaps', 'headline' => 'Not measured yet',
                'summary' => ['The courses required for each rank are not configured (PCG_PROMOTION_RANKS, from the directive), so coverage cannot be measured.'],
                'meta' => $this->meta(['period' => 'As of today', 'sources' => 'personnel_trainings, ranks', 'freshness' => 'Live', 'assumptions' => [],
                    'uncertainty' => '—', 'limitations' => ['Needs the required courses per rank.'], 'factors' => []]),
                'inspect' => [['Promotions', route('admin.promotions')]],
            ];
        }
        $rows = PromotionEligibility::rows($this->people(), self::today())->filter(fn ($r) => $r->next);
        $total = $rows->count();
        $gaps = $rows->filter(fn ($r) => $r->missing);
        $courses = [];
        foreach ($gaps as $r) {
            foreach ($r->missing as $c) {
                $courses[$c] = ($courses[$c] ?? 0) + 1;
            }
        }
        arsort($courses);
        $byUnit = $gaps->groupBy(fn ($r) => $r->unit ?: '—')->map->count()->sortDesc();
        $covered = $total ? round(100 * ($total - $gaps->count()) / $total) : null;

        return [
            'key' => 'training', 'title' => 'Qualification coverage and training gaps',
            'headline' => $total ? "{$covered}% of personnel have every course their next rank requires" : 'No personnel with a next rank to measure',
            'summary' => [$gaps->count() . " of {$total} personnel are missing at least one required course."],
            'table' => ['columns' => ['Course', 'People missing it'], 'rows' => collect($courses)->take(8)->map(fn ($n, $c) => [$c, self::cell($n)])->values()->all()],
            'meta' => $this->meta([
                'period' => 'As of today', 'sources' => 'personnel_trainings, ranks, PCG_PROMOTION_RANKS', 'freshness' => 'Live',
                'assumptions' => ['A course counts when a recorded training title contains its name.'],
                'uncertainty' => 'Exact counts; depends on trainings being recorded.',
                'limitations' => ['Trainings taken but not recorded show as gaps.', 'This measures coverage only; it does not rank anyone for promotion.'],
                'factors' => $byUnit->take(3)->map(fn ($n, $u) => "{$u}: " . self::cell($n) . ' with gaps')->values()->all(),
            ]),
            'inspect' => [['Training gaps report', route('admin.reports.index', ['type' => 'training_gaps'])]],
        ];
    }
}
