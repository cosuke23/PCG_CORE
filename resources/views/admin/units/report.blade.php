@extends('layouts.admin')

@section('title', 'GAD aggregate report')

@section('content')
    <div class="pcg-page">
        <div class="pcg-page__header">
            <div>
                <h2>GAD {{ $year }}: {{ $plans === 1 ? '1 plan' : $plans . ' plans' }}, {{ $reports === 1 ? '1 accomplishment report' : $reports . ' accomplishment reports' }}</h2>
                <p>Aggregate figures only. Groups smaller than {{ $small }} show as “fewer than {{ $small }}” so nobody can be identified. As of {{ $asOf->format('M j, Y g:i A') }} (Asia/Manila); filters: year {{ $year }}, cases you are authorized to see.</p>
            </div>
            <form method="GET" class="pcg-inline-form" data-pcg-no-busy>
                <label class="pcg-label" for="year">Year</label>
                <input class="pcg-input pcg-input--sm" type="number" id="year" name="year" value="{{ $year }}" min="2000" max="2100">
                <button class="pcg-btn pcg-btn--secondary pcg-btn--sm" type="submit">Show</button>
            </form>
        </div>
        <div class="pcg-stats">
            <div class="pcg-stat"><span class="pcg-stat__label">Approved budget (plans)</span><span class="pcg-stat__value">{{ number_format($budget, 2) }}</span></div>
            <div class="pcg-stat"><span class="pcg-stat__label">Expenditure recorded</span><span class="pcg-stat__value">{{ number_format($expenditure, 2) }}</span></div>
            <div class="pcg-stat"><span class="pcg-stat__label">Female participants</span><span class="pcg-stat__value">{{ $mask($female) }}</span></div>
            <div class="pcg-stat"><span class="pcg-stat__label">Male participants</span><span class="pcg-stat__value">{{ $mask($male) }}</span></div>
            <div class="pcg-stat"><span class="pcg-stat__label">Other / not stated</span><span class="pcg-stat__value">{{ $mask($other) }}</span></div>
            <div class="pcg-stat"><span class="pcg-stat__label">Unit submissions received</span><span class="pcg-stat__value">{{ number_format($submissions) }}</span></div>
        </div>
        <p class="pcg-help pcg-mt">Restricted referrals are never counted or shown here.</p>
    </div>
@endsection
