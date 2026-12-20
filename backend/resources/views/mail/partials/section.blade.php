{{-- One report section: $title, $attention, $lines (strings, see EmailLine), $link, optional $linkLabel. --}}
@php $flagged = $attention > 0; @endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px; border:1px solid {{ $flagged ? '#f1c9cc' : '#ebe7f5' }}; border-radius:12px; border-collapse:separate;">
  <tr><td style="padding:14px 18px 12px; background:{{ $flagged ? '#fff7f7' : '#faf9fd' }}; border-radius:12px 12px 0 0; border-bottom:1px solid {{ $flagged ? '#f6dadc' : '#f0edf7' }};">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
      <td style="font-size:13px; font-weight:700; letter-spacing:0.8px; text-transform:uppercase; color:{{ $flagged ? '#b4232a' : '#3d3560' }};">{{ $title }}</td>
      <td align="right" style="white-space:nowrap;">
        @if ($flagged)
          <span style="display:inline-block; padding:3px 10px; border-radius:999px; background:#fdecee; color:#b4232a; font-size:12px; font-weight:600;">Needs a look</span>
        @else
          <span style="display:inline-block; padding:3px 10px; border-radius:999px; background:#e3f5ec; color:#13774c; font-size:12px; font-weight:600;">OK</span>
        @endif
      </td>
    </tr></table>
  </td></tr>
  <tr><td style="padding:6px 18px 8px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
      @foreach ($lines as $i => $raw)
        @php $line = \App\Support\EmailLine::parse($raw); [$fg, $bg] = \App\Support\EmailLine::TONES[$line['tone'] ?? 'info']; @endphp
        <tr>
          @if ($line['time'])
            <td class="stack time" valign="top" style="width:118px; padding:10px 12px 10px 0; {{ $i ? 'border-top:1px solid #f2eff8;' : '' }} font-size:12.5px; line-height:1.55; color:#8a84a3; white-space:nowrap; font-variant-numeric:tabular-nums;">{{ $line['time'] }}</td>
          @endif
          <td class="stack{{ $line['time'] ? ' after-time' : '' }}" valign="top" @if (! $line['time']) colspan="2" @endif style="padding:10px 0; {{ $i ? 'border-top:1px solid #f2eff8;' : '' }} font-size:14px; line-height:1.6; color:#2a2442; word-break:break-word;">
            @if ($line['badge'])<span style="display:inline-block; margin:0 6px 2px 0; padding:1px 8px; border-radius:6px; background:{{ $bg }}; color:{{ $fg }}; font-size:11.5px; font-weight:700; letter-spacing:0.3px; vertical-align:1px;">{{ $line['badge'] }}</span>@elseif ($line['tone'])<span style="display:inline-block; width:7px; height:7px; margin:0 8px 1px 0; border-radius:50%; background:{{ $fg }};"></span>@endif{{ $line['text'] }}
          </td>
        </tr>
      @endforeach
    </table>
  </td></tr>
  @if ($link)
    <tr><td style="padding:0 18px 14px;"><a href="{{ $link }}" style="font-size:13px; font-weight:600; color:#5b3fd0; text-decoration:none;">{{ $linkLabel ?? 'Open in the dashboard' }} &rarr;</a></td></tr>
  @endif
</table>
