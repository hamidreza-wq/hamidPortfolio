@extends('admin.layout')
@section('title', $post->exists ? 'Edit '.$post->title : 'New post')
@section('breadcrumb', 'Blog / '.($post->exists ? $post->title : 'New post'))
@section('content')
@php($value = fn (string $field, $default = null) => old($field, $post->{$field} ?? $default))
<div class="page-head">
  <div><p class="eyebrow"><a href="{{ route('admin.posts.index') }}" style="color:inherit">BLOG</a> / {{ $post->exists ? 'EDIT' : 'NEW' }}</p><h1>{{ $post->exists ? $post->title : 'New post' }}</h1>@if($post->exists)<p><span class="status-pill {{ $post->isLive() ? '' : 'warn' }}">{{ $post->stateLabel() }}</span> @if($post->isLive())<a href="{{ $post->url() }}" target="_blank" rel="noopener" style="color:#b69bff">{{ $post->url() }} ↗</a>@endif</p>@endif</div>
  @if($post->exists)<a class="button" href="{{ route('admin.posts.preview', $post) }}" target="_blank" rel="noopener">Preview ↗</a>@endif
</div>

<form method="post" action="{{ $post->exists ? route('admin.posts.update', $post) : route('admin.posts.store') }}" class="editor-layout" style="grid-template-columns:minmax(0,1fr) minmax(280px,.45fr)">
  @csrf
  @if($post->exists) @method('put') @endif
  <div class="editor-form">
    <section class="editor-card">
      <div class="field-grid">
        <div class="field full"><label for="post-title">Title</label><input id="post-title" name="title" value="{{ $value('title') }}" maxlength="120" required></div>
        <div class="field full"><label for="post-slug">Address</label><div class="form-inline" style="align-items:center"><span class="field-hint" style="white-space:nowrap">{{ rtrim(url('/'), '/') }}/blog/</span><input id="post-slug" name="slug" value="{{ $value('slug') }}" maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="made from the title"></div><span class="field-hint">Lowercase letters, numbers and hyphens. Changing it after publishing breaks links people already have.</span></div>
        <div class="field full"><label for="post-summary">Summary (optional)</label><textarea id="post-summary" name="summary" rows="2" maxlength="320">{{ $value('summary') }}</textarea><span class="field-hint">Shown in the blog list and under the title, and used for search results unless you set a description below.</span></div>
        <div class="field full"><label for="post-body">Content</label><textarea id="post-body" name="body" rows="24" required style="font-family:var(--mono);font-size:11px;line-height:1.7">{{ $value('body') }}</textarea>
          <span class="field-hint">Write in Markdown: <code>## Heading</code>, <code>**bold**</code>, <code>- list item</code>, <code>[link text](https://…)</code>, <code>`code`</code>. Images: copy an image's URL from the <a href="{{ route('admin.media.index') }}">media library</a> and write <code>![what it shows](that URL)</code>. HTML and images from other sites aren't allowed.</span></div>
        <div class="field full"><label for="post-tags">Tags (optional)</label><input id="post-tags" name="tags" value="{{ old('tags', implode(', ', $post->tagList())) }}" maxlength="400" placeholder="Laravel, Accessibility, Career"><span class="field-hint">Separate with commas. Up to {{ \App\Models\Post::MAX_TAGS }}. Readers can click a tag to see every post with it.</span></div>
      </div>
    </section>
  </div>

  <aside class="editor-form">
    <section class="editor-card">
      <h2>Publishing</h2>
      <div class="field"><label for="post-status">Status</label><select id="post-status" name="status">@foreach(\App\Models\Post::STATUSES as $key => $label)<option value="{{ $key }}" @selected($value('status', 'draft') === $key)>{{ $label }}</option>@endforeach</select></div>
      <div class="field" style="margin-top:10px"><label for="post-published-at">Publish date (optional, UTC)</label><input id="post-published-at" name="published_at" type="datetime-local" value="{{ old('published_at', $post->published_at?->format('Y-m-d\TH:i')) }}"><span class="field-hint">The date shown on the post. Leave empty to publish now. A future date schedules it.</span></div>
      <div style="margin-top:12px"><button class="button button-primary" type="submit">{{ $post->exists ? 'Save post' : 'Create post' }}</button></div>
    </section>

    <section class="editor-card">
      <h2>Search &amp; sharing</h2>
      <div class="field"><label for="post-seo-title">Search title (optional)</label><input id="post-seo-title" name="seo_title" value="{{ $value('seo_title') }}" maxlength="120"></div>
      <div class="field" style="margin-top:8px"><label for="post-seo-description">Search description (optional)</label><textarea id="post-seo-description" name="seo_description" rows="3" maxlength="320">{{ $value('seo_description') }}</textarea></div>
      <div style="margin-top:8px">@include('admin.partials.media-select', ['id' => 'post-image', 'name' => 'media_asset_id', 'value' => $value('media_asset_id'), 'label' => 'Featured and sharing image'])</div>
      <label class="checkbox-row" style="margin-top:8px"><input type="checkbox" name="noindex" value="1" @checked($value('noindex', false))> Ask search engines not to list this post</label>
    </section>

    <section class="editor-card">
      <h2>Linking to the blog</h2>
      <p class="card-help" style="margin:0">To put a <strong>Blog</strong> link in the header or footer, add it on <a href="{{ route('admin.menus.index') }}">Menus</a> as a site page. It shows once a post is live.</p>
    </section>
  </aside>
</form>

@if($post->exists)
  <section class="panel" style="margin-top:14px">
    <div class="form-inline" style="flex-wrap:wrap;align-items:center">
      <form method="post" action="{{ route('admin.posts.duplicate', $post) }}">@csrf<button class="button" type="submit">Duplicate</button></form>
      <a class="button" href="{{ route('admin.revisions.index') }}">Earlier versions</a>
      <form method="post" action="{{ route('admin.posts.destroy', $post) }}" data-confirm="Move &quot;{{ $post->title }}&quot; to the trash? It stops showing straight away and can be restored.">@csrf @method('delete')<button class="button button-danger" type="submit">Move to trash</button></form>
    </div>
  </section>
@endif
@endsection
