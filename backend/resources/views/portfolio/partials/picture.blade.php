{{-- A library image: WebP first when available, the original otherwise. Width and height
     reserve its space (no layout shift); the page's main image loads first, others lazily. --}}
@php
  $sized = ! empty($image['width']) && ! empty($image['height']);
  $attributes = array_filter([
      'class' => $class ?? null,
      'src' => $image['url'],
      'alt' => $image['alt'] ?? '',
      'width' => $sized ? $image['width'] : null,
      'height' => $sized ? $image['height'] : null,
      'style' => 'height:auto',
      'fetchpriority' => ($eager ?? false) ? 'high' : null,
      'loading' => ($eager ?? false) ? null : 'lazy',
      'decoding' => 'async',
  ], fn ($value) => $value !== null);
  $html = implode(' ', array_map(fn ($name, $value) => $name.'="'.e($value).'"', array_keys($attributes), $attributes));
@endphp
<picture>@if(!empty($image['webp']))<source srcset="{{ $image['webp'] }}" type="image/webp">@endif<img {!! $html !!}></picture>
