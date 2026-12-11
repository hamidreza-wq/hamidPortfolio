<nav class="mail-folders" aria-label="Mail folders">
  <a class="button button-primary mail-compose" href="{{ route('admin.mailbox.compose') }}">✎ Write an email</a>
  @foreach($folders as $item)
    <a class="mail-folder {{ ($folder['path'] ?? null) === $item['path'] ? 'active' : '' }}" href="{{ route('admin.mailbox.index', ['folder' => $item['path']]) }}" @if(($folder['path'] ?? null) === $item['path']) aria-current="page" @endif>
      <span>{{ $item['label'] }}</span>
      @if($item['unseen'] > 0)<span class="mail-count" aria-label="{{ $item['unseen'] }} unread">{{ $item['unseen'] }}</span>@endif
    </a>
  @endforeach
</nav>
