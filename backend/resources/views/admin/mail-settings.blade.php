@extends('admin.layout')
@section('title', 'Email settings')
@section('breadcrumb', 'Email settings')
@section('content')
@php($hint = fn ($key) => $server[$key] !== '' ? 'Server setting: '.$server[$key] : 'No server setting')
<div class="page-head">
  <div><p class="eyebrow">STUDIO / EMAIL</p><h1>Email settings</h1><p>The email account the site sends mail through (alerts, reports, contact notifications and the Mailbox) and the server the Mailbox reads. Leave a field empty to use the server's own setting. Only the owner can see this page.</p></div>
</div>

<section class="panel" style="margin-bottom:14px" aria-labelledby="in-use-heading">
  <div class="panel-head"><h2 id="in-use-heading">In use right now</h2><span class="status-pill {{ $effective['delivers'] ? '' : 'warn' }}">{{ $effective['delivers'] ? 'Sends real email' : 'Not sending: "'.$effective['mailer'].'" mailer' }}</span></div>
  <div class="table-wrap"><table class="data-table"><tbody>
    <tr><th scope="row">SENDING</th><td>{{ $effective['host'] ?: '—' }}:{{ $effective['port'] ?: '—' }} as {{ $effective['username'] ?: '—' }}</td></tr>
    <tr><th scope="row">FROM</th><td>{{ $effective['from_name'] }} &lt;{{ $effective['from'] }}&gt;</td></tr>
    <tr><th scope="row">MAILBOX</th><td>{{ $effective['imap_host'] ?: '—' }}:{{ $effective['imap_port'] ?: '—' }} as {{ $effective['imap_username'] ?: '—' }}</td></tr>
  </tbody></table></div>
  <div class="form-inline" style="margin-top:12px;flex-wrap:wrap">
    <form method="post" action="{{ route('admin.mail-settings.test-send') }}">@csrf<button class="button" type="submit">Send a test email to {{ auth()->user()->email }}</button></form>
    <form method="post" action="{{ route('admin.mail-settings.test-mailbox') }}">@csrf<button class="button" type="submit">Test the Mailbox sign-in</button></form>
  </div>
</section>

<form method="post" action="{{ route('admin.mail-settings.update') }}" class="editor-form">
  @csrf @method('put')
  <section class="editor-card" aria-labelledby="smtp-heading">
    <h2 id="smtp-heading">Sending (SMTP)</h2>
    <p class="card-help">Hostinger: smtp.hostinger.com, port 465, SSL, with the full email address as the username.</p>
    <div class="field-grid">
      <div class="field"><label for="mail_host">{{ $labels['mail_host'] }}</label><input id="mail_host" name="mail_host" value="{{ old('mail_host', $values['mail_host']) }}" placeholder="{{ $server['mail_host'] }}" autocomplete="off"><span class="field-hint">{{ $hint('mail_host') }}</span></div>
      <div class="field"><label for="mail_port">{{ $labels['mail_port'] }}</label><input id="mail_port" name="mail_port" inputmode="numeric" value="{{ old('mail_port', $values['mail_port']) }}" placeholder="{{ $server['mail_port'] }}"><span class="field-hint">{{ $hint('mail_port') }}</span></div>
      <div class="field"><label for="mail_encryption">{{ $labels['mail_encryption'] }}</label><select id="mail_encryption" name="mail_encryption"><option value="">Server setting ({{ $server['mail_encryption'] }})</option>@foreach($encryptions as $value => $label)<option value="{{ $value }}" @selected(old('mail_encryption', $values['mail_encryption']) === $value)>{{ $label }}</option>@endforeach</select></div>
      <div class="field"><label for="mail_username">{{ $labels['mail_username'] }}</label><input id="mail_username" name="mail_username" value="{{ old('mail_username', $values['mail_username']) }}" placeholder="{{ $server['mail_username'] }}" autocomplete="off"><span class="field-hint">{{ $hint('mail_username') }}</span></div>
      <div class="field"><label for="mail_password">{{ $labels['mail_password'] }}</label><input id="mail_password" name="mail_password" type="password" autocomplete="new-password" placeholder="{{ $savedPasswords['mail_password'] ? 'Saved here; leave empty to keep it' : ($server['has_mail_password'] ? 'Using the server setting' : 'Not set') }}">@if($savedPasswords['mail_password'])<label class="checkbox-row"><input type="checkbox" name="clear_passwords[]" value="mail_password"> Remove the saved password (use the server setting)</label>@endif</div>
      <div class="field"><label for="mail_from_address">{{ $labels['mail_from_address'] }}</label><input id="mail_from_address" name="mail_from_address" type="email" value="{{ old('mail_from_address', $values['mail_from_address']) }}" placeholder="{{ $server['mail_from_address'] }}"><span class="field-hint">{{ $hint('mail_from_address') }}. Usually the same as the username.</span></div>
      <div class="field"><label for="mail_from_name">{{ $labels['mail_from_name'] }}</label><input id="mail_from_name" name="mail_from_name" value="{{ old('mail_from_name', $values['mail_from_name']) }}" placeholder="{{ $server['mail_from_name'] }}"><span class="field-hint">{{ $hint('mail_from_name') }}</span></div>
    </div>
  </section>

  <section class="editor-card" aria-labelledby="imap-heading">
    <h2 id="imap-heading">Mailbox (IMAP)</h2>
    <p class="card-help">Empty fields follow the sending settings: smtp.example.com becomes imap.example.com, and the same username and password are used. Hostinger: imap.hostinger.com, port 993, SSL.</p>
    <div class="field-grid">
      <div class="field"><label for="imap_host">{{ $labels['imap_host'] }}</label><input id="imap_host" name="imap_host" value="{{ old('imap_host', $values['imap_host']) }}" placeholder="{{ $server['imap_host'] }}" autocomplete="off"><span class="field-hint">{{ $hint('imap_host') }}</span></div>
      <div class="field"><label for="imap_port">{{ $labels['imap_port'] }}</label><input id="imap_port" name="imap_port" inputmode="numeric" value="{{ old('imap_port', $values['imap_port']) }}" placeholder="{{ $server['imap_port'] }}"><span class="field-hint">{{ $hint('imap_port') }}</span></div>
      <div class="field"><label for="imap_encryption">{{ $labels['imap_encryption'] }}</label><select id="imap_encryption" name="imap_encryption"><option value="">Server setting ({{ $server['imap_encryption'] }})</option>@foreach($encryptions as $value => $label)<option value="{{ $value }}" @selected(old('imap_encryption', $values['imap_encryption']) === $value)>{{ $label }}</option>@endforeach</select></div>
      <div class="field"><label for="imap_username">{{ $labels['imap_username'] }}</label><input id="imap_username" name="imap_username" value="{{ old('imap_username', $values['imap_username']) }}" placeholder="{{ $server['imap_username'] }}" autocomplete="off"><span class="field-hint">{{ $hint('imap_username') }}</span></div>
      <div class="field"><label for="imap_password">{{ $labels['imap_password'] }}</label><input id="imap_password" name="imap_password" type="password" autocomplete="new-password" placeholder="{{ $savedPasswords['imap_password'] ? 'Saved here; leave empty to keep it' : ($server['has_imap_password'] ? 'Using the server setting' : 'Same as the sending password') }}">@if($savedPasswords['imap_password'])<label class="checkbox-row"><input type="checkbox" name="clear_passwords[]" value="imap_password"> Remove the saved password</label>@endif</div>
    </div>
  </section>

  <section class="editor-card" aria-labelledby="confirm-heading">
    <h2 id="confirm-heading">Confirm and save</h2>
    <p class="card-help">Saving emails every administrator straight away, through the current account, before the new settings are used. Passwords are stored encrypted and never shown again.</p>
    <div class="field-grid">
      <div class="field"><label for="current_password">Your dashboard password</label><input id="current_password" name="current_password" type="password" required autocomplete="current-password"></div>
    </div>
  </section>
  <div class="editor-actions"><button class="button button-primary" type="submit">Save email settings</button></div>
</form>
@endsection
