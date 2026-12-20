{{-- Call-to-action button: $url, $label, optional $quiet for the outlined style. --}}
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 22px;"><tr>
  <td style="border-radius:10px; background:{{ ($quiet ?? false) ? '#ffffff' : '#5b3fd0' }}; {{ ($quiet ?? false) ? 'border:1px solid #d9d0f5;' : 'background-image:linear-gradient(135deg,#6d4fe0 0%,#5b3fd0 100%);' }}">
    <a href="{{ $url }}" style="display:inline-block; padding:12px 22px; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; font-size:14px; font-weight:600; color:{{ ($quiet ?? false) ? '#5b3fd0' : '#ffffff' }}; text-decoration:none; border-radius:10px;">{{ $label }} &rarr;</a>
  </td>
</tr></table>
