@extends('mail.layouts.brand')

@php
    $tones = ['high' => ['#b4232a', '#fdecee', 'High'], 'medium' => ['#8a5300', '#fff3dc', 'Medium'], 'low' => ['#5b3fd0', '#efeaff', 'Low']];
@endphp

@section('preheader')
{{ count($items) }} {{ \Illuminate\Support\Str::plural('notification', count($items)) }} to review
@endsection
@section('eyebrow')
Digest
@endsection
@section('heading')
Notifications to review
@endsection
@section('intro')
Technical review reminders from your dashboard. They are not confirmations of deployment, indexing or search rankings.
@endsection

@section('content')
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px; border:1px solid #ebe7f5; border-radius:12px; border-collapse:separate;">
      @foreach ($items as $i => $item)
        @php [$fg, $bg, $tag] = $tones[$item['priority']] ?? $tones['low']; @endphp
        <tr><td style="padding:14px 18px; {{ $i ? 'border-top:1px solid #f2eff8;' : '' }}">
          <span style="display:inline-block; padding:1px 8px; border-radius:6px; background:{{ $bg }}; color:{{ $fg }}; font-size:11.5px; font-weight:700;">{{ $tag }}</span>
          <span style="font-size:15px; font-weight:600; color:#140f2b; padding-left:4px;">{{ $item['title'] }}</span>
          <div style="margin-top:5px; font-size:14px; line-height:1.6; color:#4a4463;">{{ $item['message'] }}</div>
        </td></tr>
      @endforeach
    </table>

    @include('mail.partials.button', ['url' => route('admin.platform.notifications'), 'label' => 'Open the notification centre'])
@endsection

@section('footer')
    Change how often you get this digest in the <a href="{{ route('admin.platform.notifications') }}" style="color:#6e5bbf;">notification centre</a>.
@endsection
