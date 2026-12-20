{!! count($items) === 1 ? 'Something on your portfolio needs attention' : count($items).' things on your portfolio need attention' !!}

@foreach ($items as $item)
{!! $item['title'] !!}
{!! $item['message'] !!}

@endforeach
Important alerts are emailed straight away. Similar alerts are grouped, and you get at most one email every {!! \App\Console\Commands\SendPlatformAlerts::BATCH_MINUTES !!} minutes.

Open the notification centre (you can turn these emails off there): {!! route('admin.platform.notifications') !!}
