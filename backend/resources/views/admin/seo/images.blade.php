@extends('admin.layout')
@section('title', 'SEO · Image alt text')
@section('breadcrumb', 'SEO / Image alt text')
@section('content')
<div class="page-head"><div><p class="eyebrow">SEARCH / IMAGES</p><h1>Image alternative text</h1><p>Alternative text is read aloud by screen readers and tells search engines what an image shows. Describe what is in the picture in a short sentence; don't stuff keywords. Images without text are listed first.</p></div></div>
@include('admin.seo.tabs')
@if(session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="error-box" role="alert">{{ $errors->first() }} Angle brackets are not accepted.</div>@endif
<section class="panel">
  <div class="panel-head"><h2>{{ $assets->total() }} images</h2><span class="status-pill {{ $missing ? 'warn' : '' }}">{{ $missing }} without alt text</span></div>
  <form method="post" action="{{ route('admin.seo.images.update') }}">
    @csrf @method('PUT')
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th style="width:110px">IMAGE</th><th>LABEL / FILE</th><th style="width:55%">ALTERNATIVE TEXT</th></tr></thead>
      <tbody>
      @foreach($assets as $asset)
        <tr>
          <td><img src="{{ $asset->publicUrl() }}" alt="" width="96" height="54" loading="lazy" style="width:96px;height:54px;object-fit:cover;border-radius:5px;background:#171625"></td>
          <td>{{ $asset->label }}<small>{{ $asset->original_name }} · {{ $asset->width }}×{{ $asset->height }} · {{ number_format($asset->size_bytes / 1024) }} KB</small></td>
          <td><div class="field"><input name="alt[{{ $asset->id }}]" value="{{ old('alt.'.$asset->id, $asset->alt_text) }}" maxlength="255" aria-label="Alternative text for {{ $asset->label }}" placeholder="Describe what the image shows"></div></td>
        </tr>
      @endforeach
      </tbody>
    </table></div>
    @if($assets->isNotEmpty())<div class="editor-actions" style="margin-top:12px"><button class="button button-primary" type="submit">Save alternative text</button></div>@endif
  </form>
  {{ $assets->links() }}
</section>
@endsection
