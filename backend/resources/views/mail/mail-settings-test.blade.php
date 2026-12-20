@extends('mail.layouts.brand')

@section('preheader')
If you can read this, your website can send email.
@endsection
@section('eyebrow')
Test email
@endsection
@section('heading')
Your email settings work
@endsection
@section('intro')
This is a test email from the {{ config('app.name') }} dashboard. If you can read it, the site can send email with the settings on Email settings.
@endsection

@section('content')
    @include('mail.partials.status', ['tone' => 'success', 'title' => 'Delivered', 'text' => 'Sent '.now()->timezone('Europe/London')->format('j M Y, H:i').' UK time through '.config('mail.mailers.smtp.host').'.'])
    @include('mail.partials.button', ['url' => route('admin.mail-settings.show'), 'label' => 'Open email settings'])
@endsection

@section('footer')
    You asked for this email from Email settings in the dashboard. No action is needed.
@endsection
