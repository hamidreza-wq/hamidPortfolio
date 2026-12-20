Portfolio studio: notifications to review

These are technical review reminders, not confirmations of deployment, indexing or search rankings.

@foreach ($items as $item)
[{!! ucfirst($item['priority']) !!}] {!! $item['title'] !!}
{!! $item['message'] !!}

@endforeach
Open the notification centre: {!! route('admin.platform.notifications') !!}
