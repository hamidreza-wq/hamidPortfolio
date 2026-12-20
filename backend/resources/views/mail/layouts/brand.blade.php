{{--
    Shared HTML layout for every email the site sends, in the website's colours: the deep "night"
    header with the violet wordmark, then a white card for easy reading in any mail app (Gmail,
    Outlook, Apple Mail; light or dark mode). Tables and inline styles only: mail apps ignore most CSS.
    Sections: preheader (inbox preview text), eyebrow, heading, intro, content, footer.
--}}
@php
    $font = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif";
@endphp
<!doctype html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light only">
<meta name="supported-color-schemes" content="light only">
<title>@yield('heading')</title>
<style>
  body { margin: 0; padding: 0; }
  a { color: #5b3fd0; }
  @media (max-width: 680px) {
    .shell { width: 100% !important; }
    .pad { padding-left: 22px !important; padding-right: 22px !important; }
    .stack { display: block !important; width: 100% !important; text-align: left !important; }
    .time { padding-bottom: 2px !important; }
    .after-time { border-top: 0 !important; padding-top: 0 !important; }
  }
</style>
</head>
<body style="margin:0; padding:0; background:#f3f1f8; -webkit-text-size-adjust:100%;">
<div style="display:none; max-height:0; overflow:hidden; opacity:0; color:transparent; mso-hide:all;">@yield('preheader')&#8203;&nbsp;&#8203;&nbsp;&#8203;&nbsp;&#8203;&nbsp;&#8203;&nbsp;&#8203;&nbsp;&#8203;&nbsp;&#8203;&nbsp;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f3f1f8;">
<tr><td align="center" style="padding:32px 12px 40px;">

  <table role="presentation" class="shell" width="640" cellpadding="0" cellspacing="0" border="0" style="width:640px; max-width:640px;">

    {{-- Header: the site's night background with the violet wordmark. --}}
    <tr><td class="pad" style="background:#070811; background-image:linear-gradient(135deg,#0d0b1f 0%,#070811 55%,#0b1420 100%); border-radius:16px 16px 0 0; padding:28px 36px 26px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
        <td style="font-family:{!! $font !!}; vertical-align:middle;">
          <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
            <td style="width:38px; height:38px; background:#ad91ff; background-image:linear-gradient(135deg,#c4b1ff 0%,#ad91ff 55%,#92d8ee 100%); border-radius:10px; text-align:center; vertical-align:middle; font-family:{!! $font !!}; font-size:16px; font-weight:800; color:#070811; letter-spacing:-0.5px;">HB</td>
            <td style="padding-left:12px; font-family:{!! $font !!};">
              <div style="font-size:16px; font-weight:700; color:#f3f1f8; letter-spacing:0.2px;">Hamid Bayat</div>
              <div style="font-size:12px; color:#a99fc7; letter-spacing:0.4px;">Portfolio studio</div>
            </td>
          </tr></table>
        </td>
        <td align="right" style="font-family:{!! $font !!}; font-size:12px; color:#92d8ee; letter-spacing:1.2px; text-transform:uppercase; vertical-align:middle;">@yield('eyebrow')</td>
      </tr></table>
    </td></tr>
    <tr><td style="height:3px; line-height:3px; font-size:0; background:#ad91ff; background-image:linear-gradient(90deg,#ad91ff 0%,#c4b1ff 50%,#92d8ee 100%);">&nbsp;</td></tr>

    {{-- Card --}}
    <tr><td class="pad" style="background:#ffffff; padding:34px 36px 12px; font-family:{!! $font !!}; color:#1b1830;">
      <h1 style="margin:0 0 8px; font-size:24px; line-height:1.3; font-weight:700; color:#140f2b; letter-spacing:-0.3px;">@yield('heading')</h1>
      @hasSection('intro')
        <div style="margin:0 0 22px; font-size:15px; line-height:1.6; color:#5d5778;">@yield('intro')</div>
      @endif
      @yield('content')
    </td></tr>

    <tr><td class="pad" style="background:#ffffff; border-radius:0 0 16px 16px; padding:6px 36px 30px; font-family:{!! $font !!};">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-top:1px solid #ebe7f5; padding-top:18px; font-size:12.5px; line-height:1.6; color:#8a84a3;">
        @yield('footer')
      </td></tr></table>
    </td></tr>

    <tr><td align="center" style="padding:20px 12px 0; font-family:{!! $font !!}; font-size:12px; line-height:1.6; color:#9a94b2;">
      Sent by <a href="{{ url('/') }}" style="color:#6e5bbf; text-decoration:none;">hamidbayat.co.uk</a> · Glasgow, Scotland
    </td></tr>

  </table>

</td></tr>
</table>
</body>
</html>
