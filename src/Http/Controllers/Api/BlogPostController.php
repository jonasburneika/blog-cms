<?php

namespace BlogCms\Http\Controllers\Api;

use BlogCms\Support\BlogModels;
use BlogCms\Http\Controllers\Api\Concerns\HandlesApiLocale;
use BlogCms\Http\Controllers\Api\Concerns\WritesPosts;
use BlogCms\Http\Controllers\Controller;
use BlogCms\Models\BlogCategory;
use BlogCms\Models\BlogPost;
use Illuminate\Http\Request;

class BlogPostController extends Controller
{
    use HandlesApiLocale, WritesPosts;

    public function index(Request $request)
    {
        $locale = $this->apiLocale($request);

        $posts = BlogModels::post()::with(['category:id,title,slug', 'faqs', 'howToSteps'])
            ->when($request->status, fn ($q, $status) => $q->where('status', $status))
            ->when($request->category_id, fn ($q, $id) => $q->where('blog_category_id', $id))
            ->when($request->category, function ($q, $category) use ($locale) {
                $q->whereHas('category', fn ($cq) => $cq->where("slug->{$locale}", $category)->orWhere("title->{$locale}", $category));
            })
            // Only posts that actually have a translation in the requested locale.
            ->when($request->locale, fn ($q, $l) => $q->whereNotNull("title->{$l}"))
            ->latest()
            ->paginate($request->integer('per_page', 15));

        $posts->getCollection()->transform(function ($post) use ($locale) {
            return array_merge($this->presentInLocale($post, $locale), [
                'cover_desktop_url' => $post->getFirstMediaUrl('cover_desktop'),
                'cover_mobile_url' => $post->getFirstMediaUrl('cover_mobile'),
            ]);
        });

        return response()->json($posts);
    }

    public function show(Request $request, BlogPost $post)
    {
        $locale = $this->apiLocale($request);
        $post->load(['category:id,title,slug', 'faqs', 'howToSteps', 'media']);

        return response()->json([
            'data' => array_merge($this->presentInLocale($post, $locale), [
                'cover_desktop_url' => $post->getFirstMediaUrl('cover_desktop'),
                'cover_mobile_url' => $post->getFirstMediaUrl('cover_mobile'),
            ]),
            'url' => $this->presentInLocale($post, $locale)['url'],
        ]);
    }

    public function store(Request $request)
    {
        $locale = $this->apiLocale($request);
        $request->merge(['locale' => $locale]);
        $this->resolveCategory($request, $locale);

        // Scalar translatable fields are written under the requested locale.
        app()->setLocale($locale);

        $validated = $request->validate($this->postRules(true));
        $post = $this->writePost(null, $validated);

        $post->load($this->postResponseRelations());

        $presented = $this->presentInLocale($post, $locale);

        return response()->json([
            'data' => $presented,
            'url' => $presented['url'],
        ], 201);
    }

    public function update(Request $request, BlogPost $post)
    {
        $locale = $this->apiLocale($request);
        $this->resolveCategory($request, $locale);

        // Merge only the requested locale's translations, preserving the others.
        app()->setLocale($locale);

        $validated = $request->validate($this->postRules(false));
        $post = $this->writePost($post, $validated);

        $post->load($this->postResponseRelations());

        $presented = $this->presentInLocale($post, $locale);

        return response()->json([
            'data' => $presented,
            'url' => $presented['url'],
        ]);
    }

    public function destroy(BlogPost $post)
    {
        $post->delete();

        return response()->json(['message' => 'Post deleted.']);
    }

    /**
     * If "category" is sent (title or slug), resolve it to blog_category_id in
     * the given locale (falling back to the default locale).
     */
    private function resolveCategory(Request $request, string $locale): void
    {
        if ($request->filled('category') && ! $request->filled('blog_category_id')) {
            if ($category = $this->findCategoryByRef($request->category, $locale)) {
                $request->merge(['blog_category_id' => $category->id]);
            }
        }
    }
}
