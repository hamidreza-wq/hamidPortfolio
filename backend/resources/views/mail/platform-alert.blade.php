@extends('mail.layouts.brand')

@php
    $count = count($items);
    $categories = ['security' => 'Security', 'health' => 'Site health', 'updates' => 'Updates', 'seo' => 'SEO', 'backups' => 'Backups', 'content' => 'Content', 'analytics' => 'Analytics'];
@endphp

@section('preheader')
{{ $count === 1 ? $items[0]['title'] : $count.' things need attention' }}
@endsection
@section('eyebrow')
Alert
@endsection
@section('heading')
{{ $count === 1 ? 'Something needs your attention' : $count.' things need your attention' }}
@endsection
@section('intro')
Important alerts are emailed straight away. Similar alerts are grouped, so you get at most one email every {{ \App\Console\Commands\SendPlatformAlerts::BATCH_MINUTES }} minutes.
@endsection

@section('content')
    @foreach ($items as $item)
        @php $security = ($item['category'] ?? '') === 'security'; @endphp
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 14px;"><tr>
          <td style="border:1px solid #ebe7f5; border-left:4px solid {{ $security ? '#b4232a' : '#ad91ff' }}; border-radius:10px; padding:16px 18px;">
            <div style="font-size:11.5px; font-weight:700; letter-spacing:0.8px; text-transform:uppercase; color:{{ $security ? '#b4232a' : '#5b3fd0' }}; margin-bottom:4px;">{{ $categories[$item['category'] ?? ''] ?? ucfirst((string) ($item['category'] ?? 'Notice')) }}</div>
            <div style="font-size:16px; font-weight:700; color:#140f2b; line-height:1.4;">{{ $item['title'] }}</div>
            <div style="margin-top:6px; font-size:14px; line-height:1.6; color:#4a4463;">{{ $item['message'] }}</div>
          </td>
        </tr></table>
    @endforeach

    @include('mail.partials.button', ['url' => route('admin.platform.notifications'), 'label' => 'Open the notification centre'])
@endsection

@section('footer')
    You can switch alert emails off, or choose which kinds you get, in the <a href="{{ route('admin.platform.notifications') }}" style="color:#6e5bbf;">notification centre</a>.
@endsection
