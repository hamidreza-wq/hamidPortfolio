@extends('admin.layout')
@section('title', 'SEO · Redirects')
@section('breadcrumb', 'SEO / Redirects')
@section('content')
<div class="page-head"><div><p class="eyebrow">SEARCH / REDIRECTS</p><h1>Redirects</h1><p>Send an old address to its new home, for example after renaming a page. A redirect only applies to an address that no longer exists, so it can never hide a live page. Renamed projects already redirect on their own.</p></div></div>
@include('admin.seo.tabs')
@if(session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="error-box" role="alert">@foreach($errors->all() as $error){{ $error }} @endforeach</div>@endif
<section class="panel" style="margin-bottom:14px">
  <div class="panel-head"><h2>Add or change a redirect</h2></div>
  <form method="post" action="{{ route('admin.seo.redirects.store') }}" class="project-form">
    @csrf
    <div class="field-grid">
      <div class="field"><label for="from_path">Old address</label><input id="from_path" name="from_path" value="{{ old('from_path') }}" placeholder="/old-page" maxlength="191" required></div>
      <div class="field"><label for="to_path">New address</label><input id="to_path" name="to_path" value="{{ old('to_path') }}" placeholder="/new-page or https://…" maxlength="255"></div>
      <div class="field"><label for="status_code">Type</label><select id="status_code" name="status_code">@foreach(\App\Models\SeoRedirect::STATUS_CODES as $code => $label)<option value="{{ $code }}" @selected((int) old('status_code', 301) === $code)>{{ $label }}</option>@endforeach</select><span class="field-hint">Permanent for moved pages. "Gone" tells search engines a removed page won't come back (no new address needed).</span></div>
      <div class="field"><label for="note">Note (optional)</label><input id="note" name="note" value="{{ old('note') }}" maxlength="191"></div>
    </div>
    <div><button class="button button-primary" type="submit">Save redirect</button></div>
  </form>
</section>
<section class="panel">
  <div class="panel-head"><h2>{{ $redirects->total() }} redirects</h2></div>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>OLD ADDRESS</th><th>NEW ADDRESS</th><th>TYPE</th><th>USED</th><th></th></tr></thead>
    <tbody>
    @forelse($redirects as $redirect)
      <tr>
        <td><code>{{ $redirect->from_path }}</code>@if($redirect->note)<small>{{ $redirect->note }}</small>@endif</td>
        <td style="word-break:break-all">{{ $redirect->to_path ?: '—' }}</td>
        <td>{{ \App\Models\SeoRedirect::STATUS_CODES[$redirect->status_code] ?? $redirect->status_code }}</td>
        <td>{{ $redirect->hits }}@if($redirect->last_hit_at)<small>last {{ $redirect->last_hit_at->diffForHumans() }}</small>@endif</td>
        <td><form method="post" action="{{ route('admin.seo.redirects.destroy', $redirect) }}" data-confirm="Remove this redirect?">@csrf @method('DELETE')<button class="button button-danger" type="submit">Remove</button></form></td>
      </tr>
    @empty
      <tr><td colspan="5">No redirects yet.</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $redirects->links() }}
</section>
@endsection
