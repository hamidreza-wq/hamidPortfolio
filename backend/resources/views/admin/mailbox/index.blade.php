@extends('admin.layout')
@section('title', 'Mailbox')
@section('breadcrumb', 'Mailbox')
@section('content')
@include('admin.mailbox._styles')
<div class="page-head">
  <div><p class="eyebrow">YOUR EMAIL / {{ strtoupper($address) }}</p><h1>Mailbox</h1><p>Read, answer and send email from {{ $address }} without leaving the dashboard. New mail is checked every minute.</p></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <button class="button" type="button" data-mailbox-notify hidden>🔔 Turn on desktop alerts</button>
  </div>
</div>
@if($error)
  <section class="panel" role="alert">
    <div class="panel-head"><h2>The mailbox is not available</h2><span class="status-pill off">Offline</span></div>
    <p style="margin:0;color:#c3bfce;font-size:10px;line-height:1.7">{{ $error }}</p>
  </section>
@else
<div class="mail-layout">
  @include('admin.mailbox._folders')
  <section class="panel">
    <form method="get" action="{{ route('admin.mailbox.index') }}" role="search" class="form-inline" style="align-items:end;margin-bottom:12px">
      <input type="hidden" name="folder" value="{{ $folder['path'] }}">
      <div class="field" style="flex:1"><label for="mail-search">Search {{ $folder['label'] }}</label><input id="mail-search" name="q" type="search" value="{{ $term }}" maxlength="100" placeholder="Sender, subject or words in the message"></div>
      <button class="button" type="submit">Search</button>
      @if($term)<a class="button" href="{{ route('admin.mailbox.index', ['folder' => $folder['path']]) }}">Clear</a>@endif
    </form>
    <div class="panel-head"><h2>{{ $folder['label'] }}@if($term) · results for “{{ $term }}”@endif</h2><span class="status-pill">{{ $messages->total() }} {{ Str::plural('message', $messages->total()) }}</span></div>
    @if($messages->isEmpty())
      <div class="activity-row"><div class="activity-copy"><strong>{{ $term ? 'Nothing matches that search' : 'No messages here' }}</strong><p>{{ $term ? 'Try fewer or different words.' : 'Messages in this folder will appear here.' }}</p></div></div>
    @else
      <div class="table-wrap">
        <table class="mail-list">
          <tbody>
          @foreach($messages as $mail)
            @php($url = route('admin.mailbox.show', ['folder' => $folder['path'], 'uid' => $mail['uid']]))
            @php($outgoing = in_array($folder['role'], ['sent', 'drafts'], true))
            @php($who = $outgoing ? ($mail['to'][0] ?? ['name' => '', 'email' => '']) : $mail['from'])
            <tr class="{{ $mail['seen'] ? '' : 'unread' }}">
              <td class="mail-dot"><span class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">{{ $mail['seen'] ? '' : 'Unread' }}</span></td>
              <td class="mail-from"><a href="{{ $url }}">{{ $outgoing ? 'To: ' : '' }}{{ $who['name'] ?: ($who['email'] ?: '(unknown)') }}</a></td>
              <td class="mail-subject"><a href="{{ $url }}">{{ $mail['subject'] !== '' ? $mail['subject'] : '(no subject)' }} @if($mail['has_attachments'])<small aria-label="has attachments">📎</small>@endif</a></td>
              <td class="mail-date"><a href="{{ $url }}">{{ $mail['date'] ? ($mail['date']->isToday() ? $mail['date']->setTimezone(config('app.timezone'))->format('H:i') : $mail['date']->setTimezone(config('app.timezone'))->format('j M Y')) : '' }}</a></td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
      {{ $messages->links() }}
    @endif
  </section>
</div>
@endif
@endsection
