<?php

namespace BlogCms\Http\Controllers\Api\Concerns;

use BlogCms\Models\BlogPost;
use BlogCms\Support\PageUrl;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One rule set + writer for posts in the token API (REST posts endpoints and
 * the gateway), so create and update accept every post field: translatable
 * texts (in the request locale), author/reviewer, social titles, canonical,
 * counters, and the child lists. On update only the sent fields change; a
 * sent child list (faqs, howto_steps, citations, topics, based_on) replaces
 * that list, an omitted one is kept.
 */
trait WritesPosts
{
    /** Child list input keys => post relation. */
    protected array $postChildLists = [
        'faqs' => 'faqs',
        'howto_steps' => 'howToSteps',
        'citations' => 'citations',
        'topics' => 'topics',
        'based_on' => 'basedOn',
    ];

    /** @return array<string, mixed> */
    protected function postRules(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes|required';
        $userTable = (new (config('blog-cms.models.user')))->getTable();

        return [
            'title' => "{$required}|string|max:255",
            'slug' => 'nullable|string|max:255',
            'blog_category_id' => "{$required}|exists:blog_categories,id",
            'status' => "{$required}|in:0,1,2",
            'locale' => 'nullable|string|max:10',
            'user_id' => "nullable|integer|exists:{$userTable},id",
            'reviewed_by' => "nullable|integer|exists:{$userTable},id",
            'excerpt' => 'nullable|string',
            'content' => 'nullable|string',
            'featured_image' => 'nullable|string|max:2048',
            'is_featured' => 'nullable|boolean',
            'published_at' => 'nullable|date',
            'views_count' => 'nullable|integer|min:0',
            'likes_count' => 'nullable|integer|min:0',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string|max:500',
            'og_title' => 'nullable|string|max:255',
            'twitter_title' => 'nullable|string|max:255',
            'howto_title' => 'nullable|string|max:255',
            'howto_description' => 'nullable|string',
            'faq_title' => 'nullable|string|max:255',
            'toc_enabled' => 'nullable|boolean',
            'canonical' => 'nullable|string|max:50',
            'faqs' => 'nullable|array',
            'faqs.*.question' => 'required_with:faqs|string|max:500',
            'faqs.*.answer' => 'required_with:faqs|string',
            'faqs.*.sort_order' => 'nullable|integer',
            'howto_steps' => 'nullable|array',
            'howto_steps.*.title' => 'required_with:howto_steps|string|max:500',
            'howto_steps.*.content' => 'nullable|string',
            'howto_steps.*.image' => 'nullable|string|max:500',
            'howto_steps.*.tip' => 'nullable|string',
            'howto_steps.*.sort_order' => 'nullable|integer',
            'citations' => 'nullable|array',
            'citations.*.name' => 'required_with:citations|string|max:255',
            'citations.*.url' => 'required_with:citations|url|max:2048',
            'citations.*.type' => 'nullable|string|max:100',
            'citations.*.sort_order' => 'nullable|integer',
            'topics' => 'nullable|array',
            'topics.*.name' => 'required_with:topics|string|max:255',
            'topics.*.same_as' => 'nullable|url|max:2048',
            'topics.*.type' => 'nullable|string|max:100',
            'topics.*.sort_order' => 'nullable|integer',
            'based_on' => 'nullable|array',
            'based_on.*' => 'required_with:based_on|url|max:2048',
        ];
    }

    /**
     * Create ($post null) or update a post from validated input, children
     * included, in one transaction.
     *
     * @param  array<string, mixed>  $validated
     */
    protected function writePost(?BlogPost $post, array $validated): BlogPost
    {
        $creating = $post === null;
        $postData = collect($validated)->except([...array_keys($this->postChildLists), 'canonical'])->toArray();

        if (array_key_exists('canonical', $validated)) {
            $canonical = PageUrl::parse($validated['canonical']);
            if ($validated['canonical'] && (! $canonical || ! PageUrl::model($canonical['type'], $canonical['id']))) {
                throw ValidationException::withMessages(['canonical' => 'canonical must be an existing page as "post:ID", "category:ID" or "page:ID" (empty = self).']);
            }
            $postData['canonical_type'] = $canonical['type'] ?? null;
            $postData['canonical_id'] = $canonical['id'] ?? null;
        }

        if ($creating && empty($postData['user_id'])) {
            $postData['user_id'] = config('blog-cms.api.default_author_id');
        }
        foreach (['user_id', 'views_count', 'likes_count'] as $notNull) {
            if (array_key_exists($notNull, $postData) && $postData[$notNull] === null) {
                unset($postData[$notNull]); // never blank a NOT NULL column
            }
        }

        return DB::transaction(function () use ($post, $postData, $validated, $creating) {
            $postClass = config('blog-cms.models.post');
            $creating ? $post = $postClass::create($postData) : $post->update($postData);

            foreach ($this->postChildLists as $key => $relation) {
                if (! array_key_exists($key, $validated)) {
                    continue;
                }
                if (! $creating) {
                    $post->{$relation}()->delete();
                }
                foreach (array_values($validated[$key] ?? []) as $position => $child) {
                    $child = $key === 'based_on' ? ['url' => $child] : $child;
                    $child['sort_order'] ??= $position;
                    $post->{$relation}()->create($child);
                }
            }

            return $post;
        });
    }

    /** Relations shown in the API response after a write. */
    protected function postResponseRelations(): array
    {
        return ['category:id,title,slug', 'faqs', 'howToSteps', 'citations', 'topics', 'basedOn'];
    }
}
