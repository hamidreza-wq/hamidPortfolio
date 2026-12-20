@extends('mail.layouts.brand')

@php
    $count = $report['attention'];
    $labels = [
        'Health checks' => 'Open health checks',
        'Security advisories (vulnerabilities)' => 'Open software updates',
        'Backups' => 'Open backups',
        'Dashboard alerts' => 'Open notifications',
        'Activity log' => 'Open the security log',
        'Waiting for you' => 'Open the inbox',
    ];
    $flagged = array_values(array_filter($report['sections'], fn ($s) => $s['attention'] > 0));
    $calm = array_values(array_filter($report['sections'], fn ($s) => $s['attention'] === 0));
@endphp

@section('preheader')
{{ $count > 0 ? $count.' '.\Illuminate\Support\Str::plural('thing', $count).' may need a look' : 'All clear: nothing needs your attention' }} · {{ $from }} – {{ $to }}
@endsection
@section('eyebrow')
Daily report
@endsection
@section('heading')
Your daily report
@endsection
@section('intro')
{{ $from }} – {{ $to }} (UK time)
@endsection

@section('content')
    @if ($count > 0)
        @include('mail.partials.status', ['tone' => 'warning', 'title' => $count.' '.\Illuminate\Support\Str::plural('thing', $count).' may need a look', 'text' => 'They are listed first, marked "Needs a look". Everything else ran normally.'])
    @else
        @include('mail.partials.status', ['tone' => 'success', 'title' => 'All clear', 'text' => 'Nothing needs your attention today. The summary is below for your records.'])
    @endif

    @foreach (array_merge($flagged, $calm) as $section)
        @include('mail.partials.section', $section + ['linkLabel' => $labels[$section['title']] ?? 'Open in the dashboard'])
    @endforeach

    @include('mail.partials.button', ['url' => route('admin.health'), 'label' => 'Open the dashboard'])
@endsection

@section('footer')
    Full error details are in the daily log files on the server (storage/logs).<br>
    You receive this because the “Daily report email” is switched on. <a href="{{ $preferencesUrl }}" style="color:#6e5bbf;">Change your email preferences</a>.
@endsection
