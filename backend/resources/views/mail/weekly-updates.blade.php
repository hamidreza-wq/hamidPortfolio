Hamid Bayat portfolio: weekly software updates

@if ($result['updates'] === [])
Everything is up to date: all {!! $result['checked'] !!} packages the site uses directly are on their newest version.
@else
{!! count($result['updates']) !!} of the {!! $result['checked'] !!} packages the site uses directly have a newer version.
Nothing is broken: this is a list of updates to apply when convenient.
@endif

@foreach ($groups as $group)
{!! $group['title'] !!}
@foreach ($group['updates'] as $update)
- {!! $update['name'] !!} {!! $update['installed'] !!} → {!! $update['latest'] !!}{!! $update['ecosystem'] === 'npm' ? ' (build tools)' : ' (server)' !!}{!! $update['dev'] ? ', development only' : '' !!}
@endforeach

@endforeach
@if ($result['failed'] !== [])
Could not be checked this week: {!! implode(', ', $result['failed']) !!}

@endif
Security problems are not left for this email: the nightly check emails you as soon as one is found. Software updates in the dashboard: {!! $updatesUrl !!}

You receive this because the "Weekly software updates email" is switched on in the dashboard. Change it under Notifications: {!! $preferencesUrl !!}
