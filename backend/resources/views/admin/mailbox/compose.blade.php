@extends('admin.layout')
@section('title', 'Write an email')
@section('breadcrumb', 'Mailbox')
@section('content')
@include('admin.mailbox._styles')
@php($titles = ['new' => 'Write an email', 'reply' => 'Reply', 'reply-all' => 'Reply to all', 'forward' => 'Forward'])
<div class="page-head">
  <div><p class="eyebrow">MAILBOX / {{ strtoupper($titles[$draft['mode']]) }}</p><h1>{{ $titles[$draft['mode']] }}</h1><p>Sent from {{ $address }}. A copy is saved in your Sent folder.</p></div>
  <a class="button" href="{{ route('admin.mailbox.index') }}">Cancel</a>
</div>
<form method="post" action="{{ route('admin.mailbox.send') }}" enctype="multipart/form-data" class="editor-card editor-form" data-unsaved>
  @csrf
  <input type="hidden" name="mode" value="{{ $draft['mode'] }}">
  <input type="hidden" name="send_token" value="{{ $sendToken }}">
  @if($draft['mode'] !== 'new')
    <input type="hidden" name="folder" value="{{ $draft['folder'] }}">
    <input type="hidden" name="uid" value="{{ $draft['uid'] }}">
  @endif
  <div class="field"><label for="mail-to">To</label><input id="mail-to" name="to" value="{{ old('to', $draft['to']) }}" maxlength="5000" required autocomplete="email" placeholder="name@example.com, Another Person <another@example.com>"></div>
  <div class="field-grid">
    <div class="field"><label for="mail-cc">Cc</label><input id="mail-cc" name="cc" value="{{ old('cc', $draft['cc']) }}" maxlength="5000"></div>
    <div class="field"><label for="mail-bcc">Bcc</label><input id="mail-bcc" name="bcc" value="{{ old('bcc', $draft['bcc'] ?? '') }}" maxlength="5000"></div>
  </div>
  <div class="field"><label for="mail-subject">Subject</label><input id="mail-subject" name="subject" value="{{ old('subject', $draft['subject']) }}" maxlength="300"></div>
  <div class="field"><label for="mail-body">Message</label><textarea id="mail-body" name="body" rows="16" maxlength="200000" style="min-height:300px">{{ old('body', $draft['body']) }}</textarea><span class="field-hint">Sent as plain text.</span></div>
  @if($draft['mode'] === 'forward' && $draft['attachments'])
    <label class="checkbox-row"><input type="checkbox" name="forward_attachments" value="1" @checked($forwardChecked)> Include the original attachments ({{ collect($draft['attachments'])->pluck('name')->implode(', ') }})</label>
  @endif
  <div class="field"><label for="mail-files">Attach files</label><input id="mail-files" name="attachments[]" type="file" multiple><span class="field-hint">Up to {{ $limits['files'] }} files, {{ round($limits['file_kb'] / 1024) }} MB each and {{ round($limits['total_kb'] / 1024) }} MB in total.</span></div>
  <div class="editor-actions"><a class="button" href="{{ route('admin.mailbox.index') }}">Discard</a><button class="button button-primary" type="submit">Send email</button></div>
</form>
@endsection
