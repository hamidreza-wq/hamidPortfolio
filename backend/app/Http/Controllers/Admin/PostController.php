<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicBlogController;
use App\Models\AuditLog;
use App\Models\Post;
use App\Services\ContentHistory;
use App\Services\MediaLibrary;
use App\Services\PageContent;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PostController extends Controller
{
    public const VIEWS = ['all' => 'All', 'published' => 'Published', 'scheduled' => 'Scheduled', 'draft' => 'Drafts', 'trash' => 'Trash'];

    public function index(Request $request)
    {
        $filters = $request->validate(['view' => ['nullable', Rule::in(array_keys(self::VIEWS))], 'q' => ['nullable', 'string', 'max:100']]);
        $view = $filters['view'] ?? 'all';
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q'] ?? '').'%';
        $posts = Post::query()
            ->when($view === 'trash', fn ($q) => $q->onlyTrashed())
            ->when($view === 'published', fn ($q) => $q->live())
            ->when($view === 'scheduled', fn ($q) => $q->scheduled())
            ->when($view === 'draft', fn ($q) => $q->where('status', 'draft'))
            ->when($filters['q'] ?? null, fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('slug', 'like', $like)
                ->orWhere('body', 'like', $like)->orWhere('tags', 'like', $like)))
            ->with('editor')->orderByRaw('published_at is null desc')->orderByDesc('published_at')->orderByDesc('updated_at')
            ->paginate(20)->withQueryString();

        return view('admin.posts.index', [
            'posts' => $posts, 'view' => $view, 'views' => self::VIEWS, 'query' => $filters['q'] ?? '',
            'counts' => [
                'all' => Post::count(), 'published' => Post::live()->count(), 'scheduled' => Post::scheduled()->count(),
                'draft' => Post::where('status', 'draft')->count(), 'trash' => Post::onlyTrashed()->count(),
            ],
        ]);
    }

    public function create()
    {
        return view('admin.posts.edit', ['post' => new Post(['status' => 'draft'])]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $post = DB::transaction(function () use ($request, $data) {
            $post = Post::create($data + ['created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);
            $this->audit($request, 'post.created', $post);

            return $post;
        });

        return redirect()->route('admin.posts.edit', $post)->with('status', $post->isLive() ? 'Post published at '.$post->url().'.' : 'Post saved: '.Str::lower($post->stateLabel()).'.');
    }

    public function edit(Post $post)
    {
        return view('admin.posts.edit', ['post' => $post]);
    }

    public function update(Request $request, Post $post)
    {
        $data = $this->validated($request, $post);
        DB::transaction(function () use ($request, $post, $data) {
            app(ContentHistory::class)->post($post, 'Before post update: '.$post->title, $request->user()->id);
            $post->update($data + ['updated_by' => $request->user()->id]);
            $this->audit($request, 'post.updated', $post);
        });

        return back()->with('status', 'Post saved. The previous version is in Content history.');
    }

    public function duplicate(Request $request, Post $post)
    {
        $base = Str::limit($post->slug, 70, '').'-copy';
        $slug = $base;
        for ($i = 2; Post::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }
        $copy = Post::create(['title' => Str::limit($post->title.' (copy)', 120, ''), 'slug' => $slug, 'status' => 'draft', 'published_at' => null]
            + $post->only(['summary', 'body', 'tags', 'seo_title', 'seo_description', 'media_asset_id', 'noindex'])
            + ['created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);
        $this->audit($request, 'post.duplicated', $copy);

        return redirect()->route('admin.posts.edit', $copy)->with('status', 'Copy created as a draft.');
    }

    /** Moves a post to the trash. It stops showing at once, and can be restored. */
    public function destroy(Request $request, Post $post)
    {
        app(ContentHistory::class)->post($post, 'Before moving to the trash: '.$post->title, $request->user()->id);
        $post->delete();
        $this->audit($request, 'post.trashed', $post);

        return redirect()->route('admin.posts.index')->with('status', "\"{$post->title}\" moved to the trash. Restore it from the Trash tab.");
    }

    public function restore(Request $request, int $post)
    {
        $post = Post::onlyTrashed()->findOrFail($post);
        if (Post::where('slug', $post->slug)->exists()) {
            return back()->withErrors(['slug' => 'Another post now uses /blog/'.$post->slug.'. Change that post\'s address first.']);
        }
        $post->restore();
        $this->audit($request, 'post.restored', $post);

        return redirect()->route('admin.posts.edit', $post)->with('status', 'Post restored with its previous status.');
    }

    public function forceDestroy(Request $request, int $post)
    {
        $request->validate(['confirm' => ['accepted']]);
        $post = Post::onlyTrashed()->findOrFail($post);
        $this->audit($request, 'post.deleted', $post);
        $post->forceDelete();

        return back()->with('status', "\"{$post->title}\" deleted permanently. Earlier versions remain in Content history.");
    }

    /** Admin-only preview, including drafts and scheduled posts. */
    public function preview(Post $post, PageContent $content)
    {
        return app(PublicBlogController::class)->render($post, $content, preview: true);
    }

    private function validated(Request $request, ?Post $post = null): array
    {
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('title')))]);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(['feed']),
                Rule::unique('posts', 'slug')->ignore($post?->id)],
            'summary' => ['nullable', 'string', 'max:320'],
            'body' => ['required', 'string', 'max:100000'],
            'tags' => ['nullable', 'string', 'max:400'],
            'status' => ['required', Rule::in(array_keys(Post::STATUSES))],
            'published_at' => ['nullable', 'date'],
            'seo_title' => ['nullable', 'string', 'max:120'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'media_asset_id' => app(MediaLibrary::class)->selectionRules(),
        ], ['slug.not_in' => 'That address is used by the blog itself. Choose a different one.']);

        $tags = Post::parseTags($data['tags'] ?? null);
        if (count($tags) > Post::MAX_TAGS || collect($tags)->contains(fn ($tag) => mb_strlen($tag) > 30 || Post::tagSlug($tag) === '')) {
            throw ValidationException::withMessages(['tags' => 'Use up to '.Post::MAX_TAGS.' tags, each up to 30 characters with at least one letter or number.']);
        }
        $data['tags'] = $tags ?: null;
        $data['noindex'] = $request->boolean('noindex');

        // The date readers see. Publishing without one keeps the original date, or uses now.
        $given = ! empty($data['published_at']) ? Carbon::parse($data['published_at']) : null;
        $data['published_at'] = $data['status'] === 'published' ? ($given ?? $post?->published_at ?? now()) : $given;

        return $data;
    }

    private function audit(Request $request, string $action, Post $post): void
    {
        AuditLog::create(['user_id' => $request->user()->id, 'action' => $action, 'subject_type' => Post::class,
            'subject_id' => $post->id, 'details' => ['name' => $post->title]]);
    }
}
