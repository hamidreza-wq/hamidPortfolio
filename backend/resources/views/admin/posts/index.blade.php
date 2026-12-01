@extends('admin.layout')
@section('title', 'Blog')
@section('breadcrumb', 'Blog')
@section('content')
<div class="page-head">
  <div><p class="eyebrow">PORTFOLIO / BLOG</p><h1>Blog</h1><p>Articles listed newest first at <a href="{{ url('/blog') }}" target="_blank" rel="noopener" style="color:#b69bff">{{ url('/blog') }} ↗</a>, each at its own address, with tags and an RSS feed.</p></div>
  <a class="button button-primary" href="{{ route('admin.posts.create') }}">New post</a>
</div>

<nav class="form-inline" aria-label="Post status" style="flex-wrap:wrap;margin-bottom:12px">
  @foreach($views as $key => $label)
    <a class="button {{ $view === $key ? 'button-primary' : '' }}" href="{{ route('admin.posts.index', ['view' => $key]) }}" @if($view === $key) aria-current="page" @endif>{{ $label }} · {{ $counts[$key] }}</a>
  @endforeach
</nav>
<form method="get" action="{{ route('admin.posts.index') }}" class="form-inline" style="align-items:end;margin-bottom:14px" role="search">
  <input type="hidden" name="view" value="{{ $view }}">
  <div class="field" style="flex:1"><label for="posts-search">Search titles, addresses, tags and text</label><input id="posts-search" name="q" type="search" value="{{ $query }}" maxlength="100"></div>
  <button class="button" type="submit">Search</button>
</form>

@if($posts->isEmpty())
  <section class="panel"><p class="card-help" style="margin:0">{{ $view === 'trash' ? 'The trash is empty.' : ($query ? 'No posts match.' : 'No posts yet. Press "New post" to write your first one.') }}</p></section>
@else
  <section class="panel">
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th scope="col">POST</th><th scope="col">STATUS</th><th scope="col">DATE</th><th scope="col">ACTIONS</th></tr></thead>
      <tbody>
        @foreach($posts as $post)
          <tr>
            <td><strong style="color:#dcd8e6">{{ $post->title }}</strong><small>/blog/{{ $post->slug }}@if($post->tagList()) · {{ implode(', ', $post->tagList()) }}@endif</small></td>
            <td><span class="status-pill {{ $post->isLive() ? '' : ($post->trashed() ? 'off' : 'warn') }}">{{ $post->stateLabel() }}</span></td>
            <td>{{ $post->published_at?->format('j M Y') ?? '—' }}<small>Edited {{ $post->updated_at->diffForHumans() }}{{ $post->editor ? ' by '.$post->editor->name : '' }}</small></td>
            <td>
              <div class="form-inline" style="flex-wrap:wrap">
                @if($post->trashed())
                  <form method="post" action="{{ route('admin.posts.restore', $post->id) }}">@csrf<button class="button button-primary" type="submit">Restore</button></form>
                  <form method="post" action="{{ route('admin.posts.force-destroy', $post->id) }}" class="form-inline" style="align-items:center">@csrf @method('delete')<label class="checkbox-row"><input type="checkbox" name="confirm" value="1" required> Permanently</label><button class="button button-danger" type="submit">Delete</button></form>
                @else
                  <a class="button" href="{{ route('admin.posts.edit', $post) }}">Edit</a>
                  @if($post->isLive())<a class="button" href="{{ $post->url() }}" target="_blank" rel="noopener">View ↗</a>@else<a class="button" href="{{ route('admin.posts.preview', $post) }}" target="_blank" rel="noopener">Preview ↗</a>@endif
                  <form method="post" action="{{ route('admin.posts.duplicate', $post) }}">@csrf<button class="button" type="submit">Duplicate</button></form>
                @endif
              </div>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table></div>
    @if($posts->hasPages())<div class="pagination">{{ $posts->links() }}</div>@endif
  </section>
@endif
@endsection
