@extends('admin.layout')
@section('title', $message['subject'] !== '' ? Str::limit($message['subject'], 60) : 'Message')
@section('breadcrumb', 'Mailbox')
@section('content')
@include('admin.mailbox._styles')
@php($format = fn ($list) => collect($list)->map(fn ($a) => $a['name'] !== '' ? $a['name'].' <'.$a['email'].'>' : $a['email'])->implode(', '))
@php($at = ['folder' => $folder['path'], 'uid' => $message['uid']])
<div class="mail-layout">
  @include('admin.mailbox._folders')
  <article class="panel">
    <p style="margin:0 0 12px"><a href="{{ route('admin.mailbox.index', ['folder' => $folder['path']]) }}" style="color:#b69bff;font-size:9px">← Back to {{ $folder['label'] }}</a></p>
    <header class="mail-head">
      <h1>{{ $message['subject'] !== '' ? $message['subject'] : '(no subject)' }}</h1>
      <div class="mail-meta">
        <div><strong>From</strong> {{ $format($message['from']) ?: '(unknown sender)' }}</div>
        @if($message['to'])<div><strong>To</strong> {{ $format($message['to']) }}</div>@endif
        @if($message['cc'])<div><strong>Cc</strong> {{ $format($message['cc']) }}</div>@endif
        @if($message['reply_to'])<div><strong>Reply to</strong> {{ $format($message['reply_to']) }}</div>@endif
        @php($fromEmails = collect($message['from'])->pluck('email')->map(fn ($e) => strtolower($e))->all())
        @if(collect($message['reply_to'])->contains(fn ($a) => ! in_array(strtolower($a['email']), $fromEmails, true)))
          <div class="status-pill warn" style="justify-self:start;margin-top:4px">Replies go to a different address than the sender's. Check it before you answer.</div>
        @endif
        @if($message['date'])<div><strong>Date</strong> {{ $message['date']->setTimezone(config('app.timezone'))->format('l j F Y, H:i') }}</div>@endif
      </div>
    </header>
    <div class="mail-actions">
      <a class="button button-primary" href="{{ route('admin.mailbox.compose', ['mode' => 'reply'] + $at) }}">↩ Reply</a>
      <a class="button" href="{{ route('admin.mailbox.compose', ['mode' => 'reply-all'] + $at) }}">↩ Reply all</a>
      <a class="button" href="{{ route('admin.mailbox.compose', ['mode' => 'forward'] + $at) }}">↪ Forward</a>
      <form method="post" action="{{ route('admin.mailbox.seen') }}">@csrf @method('patch')<input type="hidden" name="folder" value="{{ $folder['path'] }}"><input type="hidden" name="uid" value="{{ $message['uid'] }}"><input type="hidden" name="seen" value="0"><button class="button" type="submit">Mark as unread</button></form>
      @if($folder['role'] === 'spam' || $folder['role'] === 'trash')
        <form method="post" action="{{ route('admin.mailbox.move') }}">@csrf<input type="hidden" name="folder" value="{{ $folder['path'] }}"><input type="hidden" name="uid" value="{{ $message['uid'] }}"><input type="hidden" name="to" value="inbox"><button class="button" type="submit">Move to Inbox</button></form>
      @endif
      @if($folder['role'] !== 'spam' && $folder['role'] !== 'trash')
        <form method="post" action="{{ route('admin.mailbox.move') }}">@csrf<input type="hidden" name="folder" value="{{ $folder['path'] }}"><input type="hidden" name="uid" value="{{ $message['uid'] }}"><input type="hidden" name="to" value="spam"><button class="button" type="submit">Move to Spam</button></form>
      @endif
      @if($folder['role'] === 'trash')
        <form method="post" action="{{ route('admin.mailbox.destroy') }}" data-confirm="Delete this message for good? It cannot be recovered.">@csrf @method('delete')<input type="hidden" name="folder" value="{{ $folder['path'] }}"><input type="hidden" name="uid" value="{{ $message['uid'] }}"><button class="button button-danger" type="submit">Delete for good</button></form>
      @else
        <form method="post" action="{{ route('admin.mailbox.move') }}">@csrf<input type="hidden" name="folder" value="{{ $folder['path'] }}"><input type="hidden" name="uid" value="{{ $message['uid'] }}"><input type="hidden" name="to" value="trash"><button class="button button-danger" type="submit">Move to Trash</button></form>
      @endif
    </div>

    @if($hasHtml)
      @if($hasRemote)
        <div class="mail-images" id="mail-images"><span>Pictures from the internet are hidden, so the sender cannot tell you opened this email.</span><button class="button" type="button" id="mail-load-images">Load pictures</button></div>
      @endif
      <iframe class="mail-frame" id="mail-frame" title="Message content" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" loading="lazy" src="{{ route('admin.mailbox.body', $at) }}" data-images-src="{{ route('admin.mailbox.body', $at + ['images' => 1]) }}"></iframe>
      @if($message['text'] !== '')
        <details style="margin-top:10px"><summary style="color:#a6a2b3;font-size:9px;cursor:pointer">Show the plain-text version</summary><pre class="mail-text" style="margin-top:8px">{{ $message['text'] }}</pre></details>
      @endif
    @else
      <pre class="mail-text">{{ $message['text'] !== '' ? $message['text'] : '(This message has no text.)' }}</pre>
    @endif

    @if($message['attachments'])
      <h2 style="margin:18px 0 0;font-size:11px;font-weight:600">Attachments</h2>
      <div class="mail-attachments">
        @foreach($message['attachments'] as $attachment)
          <a class="mail-attachment" href="{{ route('admin.mailbox.attachment', $at + ['part' => $attachment['index']]) }}" download>⬇ {{ $attachment['name'] }} <small>{{ $attachment['size'] >= 1048576 ? number_format($attachment['size'] / 1048576, 1).' MB' : max(1, (int) round($attachment['size'] / 1024)).' KB' }}</small></a>
        @endforeach
      </div>
      <p class="field-hint" style="margin-top:8px">Attachments always download to your computer and are never opened in the dashboard. Only open files you expect.</p>
    @endif
  </article>
</div>
@endsection
@push('scripts')
<script>
  (() => {
    const button = document.querySelector('#mail-load-images');
    const frame = document.querySelector('#mail-frame');
    button?.addEventListener('click', () => {
      frame.src = frame.dataset.imagesSrc;
      document.querySelector('#mail-images')?.remove();
    });
    @if(! $message['seen'])
    // Opening a message marks it read: a PATCH with the CSRF token, never a GET.
    fetch(@json(route('admin.mailbox.seen')), {
      method: 'PATCH',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
      body: JSON.stringify({ folder: @json($folder['path']), uid: @json($message['uid']), seen: true }),
    }).then((response) => { if (response.ok) window.dispatchEvent(new Event('mailbox:changed')); }).catch(() => {});
    @endif
  })();
</script>
@endpush
