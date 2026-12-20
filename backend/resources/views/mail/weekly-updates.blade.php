@extends('mail.layouts.brand')

@php
    $count = count($result['updates']);
    $tones = ['major' => ['#8a5300', '#fff3dc', 'Major'], 'minor' => ['#5b3fd0', '#efeaff', 'Minor'], 'patch' => ['#13774c', '#e3f5ec', 'Patch']];
@endphp

@section('preheader')
{{ $count === 0 ? 'Everything is up to date' : $count.' '.\Illuminate\Support\Str::plural('update', $count).' available' }} · {{ $result['checked'] }} packages checked
@endsection
@section('eyebrow')
Software updates
@endsection
@section('heading')
Software updates
@endsection
@section('intro')
Daily check of the {{ $result['checked'] }} packages the site uses directly.
@endsection

@section('content')
    @if ($count === 0)
        @include('mail.partials.status', ['tone' => 'success', 'title' => 'Everything is up to date', 'text' => 'All '.$result['checked'].' packages are on their newest version.'])
    @else
        @include('mail.partials.status', ['tone' => 'info', 'title' => $count.' of '.$result['checked'].' packages have a newer version', 'text' => 'Nothing is broken: these are updates to apply when convenient.'])
    @endif

    @foreach ($groups as $kind => $group)
        @php [$fg, $bg, $tag] = $tones[$kind]; @endphp
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px; border:1px solid #ebe7f5; border-radius:12px; border-collapse:separate;">
          <tr><td style="padding:14px 18px 12px; background:#faf9fd; border-radius:12px 12px 0 0; border-bottom:1px solid #f0edf7;">
            <span style="display:inline-block; padding:2px 9px; border-radius:999px; background:{{ $bg }}; color:{{ $fg }}; font-size:12px; font-weight:700;">{{ $tag }}</span>
            <span style="font-size:13.5px; color:#4a4463; padding-left:6px;">{{ $group['note'] }}</span>
          </td></tr>
          <tr><td style="padding:4px 18px 8px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
              @foreach ($group['updates'] as $i => $update)
                <tr>
                  <td class="stack" style="padding:10px 0; {{ $i ? 'border-top:1px solid #f2eff8;' : '' }} font-size:14px; color:#2a2442;">
                    <span style="font-family:'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace; font-size:13.5px; font-weight:600;">{{ $update['name'] }}</span>
                    <span style="font-size:12px; color:#8a84a3; padding-left:6px;">{{ $update['ecosystem'] === 'npm' ? 'build tools' : 'server' }}{{ $update['dev'] ? ' · development only' : '' }}</span>
                  </td>
                  <td class="stack" align="right" style="padding:10px 0; {{ $i ? 'border-top:1px solid #f2eff8;' : '' }} white-space:nowrap; font-family:'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace; font-size:13px; color:#5d5778;">
                    {{ $update['installed'] }} <span style="color:#ad91ff;">&rarr;</span> <strong style="color:{{ $fg }};">{{ $update['latest'] }}</strong>
                  </td>
                </tr>
              @endforeach
            </table>
          </td></tr>
        </table>
      @endforeach

    @if ($result['failed'] !== [])
        @include('mail.partials.status', ['tone' => 'warning', 'title' => 'Could not be checked this time', 'text' => implode(', ', $result['failed'])])
    @endif

    @include('mail.partials.button', ['url' => $updatesUrl, 'label' => 'Open software updates'])
@endsection

@section('footer')
    Security problems are not left for this email: the nightly vulnerability check emails you as soon as one is found.<br>
    You receive this because the “Daily software updates email” is switched on. <a href="{{ $preferencesUrl }}" style="color:#6e5bbf;">Change your email preferences</a>.
@endsection
