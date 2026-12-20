@extends('mail.layouts.brand')

@section('preheader')
{{ $contactMessage->name }}: {{ \Illuminate\Support\Str::limit($contactMessage->message, 90) }}
@endsection
@section('eyebrow')
New message
@endsection
@section('heading')
New contact message
@endsection
@section('intro')
Someone wrote to you through the contact form on hamidbayat.co.uk.
@endsection

@section('content')
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px; border:1px solid #ebe7f5; border-radius:12px; border-collapse:separate; background:#faf9fd;">
      @foreach (['From' => $contactMessage->name, 'Email' => $contactMessage->email, 'Subject' => $contactMessage->subject] as $label => $value)
        <tr>
          <td style="width:90px; padding:11px 0 11px 18px; {{ $loop->first ? '' : 'border-top:1px solid #f0edf7;' }} font-size:12.5px; font-weight:600; letter-spacing:0.5px; text-transform:uppercase; color:#8a84a3;">{{ $label }}</td>
          <td style="padding:11px 18px 11px 8px; {{ $loop->first ? '' : 'border-top:1px solid #f0edf7;' }} font-size:14.5px; color:#140f2b; word-break:break-word;">
            @if ($label === 'Email')<a href="mailto:{{ $value }}" style="color:#5b3fd0; text-decoration:none;">{{ $value }}</a>@else{{ $value }}@endif
          </td>
        </tr>
      @endforeach
    </table>

    <div style="margin:0 0 24px; padding:18px 20px; border-left:4px solid #ad91ff; background:#ffffff; border-radius:0 10px 10px 0; box-shadow:0 0 0 1px #ebe7f5; font-size:15px; line-height:1.7; color:#2a2442; white-space:pre-wrap; word-break:break-word;">{{ $contactMessage->message }}</div>

    @include('mail.partials.button', ['url' => url('/admin/inbox'), 'label' => 'Open the website inbox'])
@endsection

@section('footer')
    Reply to this email to answer {{ $contactMessage->name }} directly. A copy is also saved in your <a href="{{ url('/admin/inbox') }}" style="color:#6e5bbf;">private website inbox</a>.
@endsection
