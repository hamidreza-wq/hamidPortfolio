Hamid Bayat portfolio: daily report
{!! $from !!} – {!! $to !!} (UK time)

@if ($report['attention'] > 0)
{!! $report['attention'] !!} thing(s) may need a look. They are marked with "!" below.
@else
All clear: nothing needs your attention.
@endif

@foreach ($report['sections'] as $section)
{!! $section['attention'] > 0 ? '! ' : '' !!}{!! strtoupper($section['title']) !!}
@foreach ($section['lines'] as $line)
- {!! $line !!}
@endforeach
@if ($section['link'])
  Open: {!! $section['link'] !!}
@endif

@endforeach
Server log details are in storage/logs/laravel.log on the server.

You receive this because the "Daily report email" is switched on in the dashboard. Change it under Notifications: {!! $preferencesUrl !!}
