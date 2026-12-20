{{-- Summary banner: $tone (danger|warning|success|info), $title, optional $text. --}}
@php [$fg, $bg] = \App\Support\EmailLine::TONES[$tone] ?? \App\Support\EmailLine::TONES['info']; @endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 26px;"><tr>
  <td style="background:{{ $bg }}; border-left:4px solid {{ $fg }}; border-radius:10px; padding:16px 18px;">
    <div style="font-size:15px; font-weight:700; color:{{ $fg }};">{{ $title }}</div>
    @isset($text)<div style="margin-top:4px; font-size:14px; line-height:1.55; color:#4a4463;">{{ $text }}</div>@endisset
  </td>
</tr></table>
