{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
<title>{{ 'Blog — '.$settings->name }}</title>
<link>{{ $baseUrl }}/blog</link>
<atom:link href="{{ $baseUrl }}/blog/feed.xml" rel="self" type="application/rss+xml"/>
<description>{{ 'Articles and notes by '.$settings->name.'.' }}</description>
<language>{{ $settings->language }}</language>
@if($posts->isNotEmpty())
<lastBuildDate>{{ $posts->max('updated_at')->toRssString() }}</lastBuildDate>
@endif
@foreach($posts as $post)
<item>
<title>{{ $post->title }}</title>
<link>{{ $baseUrl }}/blog/{{ $post->slug }}</link>
<guid isPermaLink="true">{{ $baseUrl }}/blog/{{ $post->slug }}</guid>
<pubDate>{{ $post->published_at->toRssString() }}</pubDate>
@foreach($post->tagList() as $tag)
<category>{{ $tag }}</category>
@endforeach
<description>{{ str_replace('src="/media/', 'src="'.$baseUrl.'/media/', $content->render($post->body)) }}</description>
</item>
@endforeach
</channel>
</rss>
