<?php

namespace App\Support\Insights;

/**
 * The forecasting model of the insights page (TOR V5 1.9, docs/AI_ANALYTICS_AND_ASSISTANT.md):
 * an ordinary least squares trend over monthly counts, with an 80% prediction interval and a
 * hold-out back-test. Deliberately simple, so every number can be explained and re-computed by hand.
 */
class Forecast
{
    public const MODEL = 'insights-trend';
    public const VERSION = '1.0';
    private const Z80 = 1.2816;

    /**
     * @param  float[]  $y  monthly values, oldest first
     * @return array{n:int, mean:float, slope:float, intercept:float, sd:float, r2:float|null,
     *               forecast: array<int, array{point:float, low:float, high:float}>, total: array{point:float, low:float, high:float},
     *               backtest: array{months:int, mae:float|null, naive_mae:float|null}, confidence: string, confidence_reason: string}
     */
    public static function linear(array $y, int $horizon = 6): array
    {
        $y = array_values(array_map('floatval', $y));
        $n = count($y);
        $fit = self::fit($y);
        $forecast = [];
        $sumPoint = 0.0;
        $sumVar = 0.0;
        for ($h = 1; $h <= $horizon; $h++) {
            $x = $n - 1 + $h;
            $point = max(0.0, $fit['intercept'] + $fit['slope'] * $x);
            $se = $fit['sd'] * sqrt(1 + ($n ? 1 / $n : 0) + ($fit['sxx'] > 0 ? (($x - $fit['xbar']) ** 2) / $fit['sxx'] : 0));
            $forecast[] = ['point' => round($point, 1), 'low' => round(max(0.0, $point - self::Z80 * $se), 1), 'high' => round($point + self::Z80 * $se, 1)];
            $sumPoint += $point;
            $sumVar += $se ** 2;
        }
        $sd = sqrt($sumVar);
        $back = self::backtest($y, min($horizon, max(0, intdiv($n, 4))));
        [$conf, $why] = self::confidence($n, $fit, $back);

        return [
            'n' => $n, 'mean' => $n ? round(array_sum($y) / $n, 2) : 0.0, 'slope' => round($fit['slope'], 3), 'intercept' => round($fit['intercept'], 3),
            'sd' => round($fit['sd'], 2), 'r2' => $fit['r2'] === null ? null : round($fit['r2'], 2),
            'forecast' => $forecast,
            'total' => ['point' => round($sumPoint), 'low' => (float) max(0, round($sumPoint - self::Z80 * $sd)), 'high' => round($sumPoint + self::Z80 * $sd)],
            'backtest' => $back, 'confidence' => $conf, 'confidence_reason' => $why,
        ];
    }

    private static function fit(array $y): array
    {
        $n = count($y);
        if ($n === 0) {
            return ['slope' => 0.0, 'intercept' => 0.0, 'sd' => 0.0, 'r2' => null, 'sxx' => 0.0, 'xbar' => 0.0];
        }
        $xbar = ($n - 1) / 2;
        $ybar = array_sum($y) / $n;
        $sxx = $sxy = 0.0;
        foreach ($y as $x => $v) {
            $sxx += ($x - $xbar) ** 2;
            $sxy += ($x - $xbar) * ($v - $ybar);
        }
        $slope = $sxx > 0 ? $sxy / $sxx : 0.0;
        $intercept = $ybar - $slope * $xbar;
        $sse = $sst = 0.0;
        foreach ($y as $x => $v) {
            $sse += ($v - ($intercept + $slope * $x)) ** 2;
            $sst += ($v - $ybar) ** 2;
        }

        return ['slope' => $slope, 'intercept' => $intercept, 'sd' => $n > 2 ? sqrt($sse / ($n - 2)) : 0.0,
            'r2' => $sst > 0 ? 1 - $sse / $sst : null, 'sxx' => $sxx, 'xbar' => $xbar];
    }

    /** Fit on all but the last $h months, compare with what happened; also against "same as the average". */
    public static function backtest(array $y, int $h): array
    {
        $n = count($y);
        if ($h < 1 || $n - $h < 6) {
            return ['months' => 0, 'mae' => null, 'naive_mae' => null];
        }
        $train = array_slice($y, 0, $n - $h);
        $fit = self::fit($train);
        $avg = array_sum($train) / count($train);
        $err = $naive = 0.0;
        for ($i = 0; $i < $h; $i++) {
            $x = $n - $h + $i;
            $err += abs(max(0.0, $fit['intercept'] + $fit['slope'] * $x) - $y[$x]);
            $naive += abs($avg - $y[$x]);
        }

        return ['months' => $h, 'mae' => round($err / $h, 2), 'naive_mae' => round($naive / $h, 2)];
    }

    private static function confidence(int $n, array $fit, array $back): array
    {
        $total = $fit['intercept'] * $n + $fit['slope'] * $n * ($n - 1) / 2;   // ≈ sum of values
        if ($n < 12) {
            return ['low', "only {$n} months of history"];
        }
        if ($total < 12) {
            return ['low', 'few events in the period, so one more or less changes the picture'];
        }
        if ($back['mae'] !== null && $back['naive_mae'] !== null && $back['mae'] > $back['naive_mae']) {
            return ['low', 'the trend did worse than a plain average when tested on the latest months'];
        }
        if ($n >= 24 && $back['mae'] !== null) {
            return ['moderate', 'two years of history and the trend beat a plain average in the back-test'];
        }

        return ['moderate', "{$n} months of history"];
    }
}
