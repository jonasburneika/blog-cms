<?php

namespace BlogCms\Mcp;

use BlogCms\Models\BlogAuthorProfile;
use BlogCms\Models\BlogContentBlock;
use BlogCms\Models\BlogLink;
use BlogCms\Models\BlogLinkList;
use BlogCms\Models\BlogPost;
use BlogCms\Models\BlogPostBasedOn;
use BlogCms\Models\BlogPostCitation;
use BlogCms\Models\BlogPostFaq;
use BlogCms\Models\BlogPostHook;
use BlogCms\Models\BlogPostHowToStep;
use BlogCms\Models\BlogPostTopic;
use BlogCms\Models\BlogRedirect;
use BlogCms\Models\BlogUrlHistory;
use BlogCms\Models\GuestBlogRequest;
use BlogCms\Models\HookTemplate;
use BlogCms\Models\Translation;
use BlogCms\Support\PageUrl;
use BlogCms\Translation\DatabaseLoader;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Every blog object the MCP server can work on, described once: model, fields
 * (type, validation, translatable or not), the parent a child belongs to, its
 * media collections, which operations are allowed, and any special handling.
 * The generic tools (list/get/create/update/delete/…) are driven by this.
 *
 * Field keys:
 *  - type        string|text|html|integer|boolean|datetime|array|object
 *  - required    required on create (update only validates what is sent)
 *  - rules       extra Laravel rules, or fn (?Model $record) => [...]
 *  - enum        allowed values
 *  - default     value used on create when the field is not sent
 *  - create_only may only be sent on create
 *  - virtual     not a column: handled by the resource's `apply` hook
 *  - description shown to Claude in describe_resource
 * Translatable fields are detected from the model's $translatable.
 */
class ResourceRegistry
{
    /** @var array<string, array<string, mixed>>|null */
    protected ?array $definitions = null;

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->all());
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->all());
    }

    /** @return array<string, mixed> */
    public function get(string $name): array
    {
        $all = $this->all();

        if (! isset($all[$name])) {
            throw new McpToolException("Unknown resource \"{$name}\". Available: ".implode(', ', array_keys($all)).'.');
        }

        return $all[$name];
    }

    /** Resources that can hold media, and their collections. */
    public function withMedia(): array
    {
        return array_filter($this->all(), fn ($def) => ! empty($def['media']));
    }

    /** Resource name for a model instance (used to validate media ownership). */
    public function nameFor(Model $model): ?string
    {
        foreach ($this->all() as $name => $def) {
            if ($model instanceof $def['model']) {
                return $name;
            }
        }

        return null;
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $definitions = $this->definitions();

        foreach ($definitions as $name => &$def) {
            $def['name'] = $name;
            $def['operations'] ??= ['list', 'get', 'create', 'update', 'delete'];
            $def['media'] ??= [];
            $def['search'] ??= [];
            $def['filters'] ??= [];
            $def['with'] ??= [];
            $def['list_exclude'] ??= [];
            $def['hidden'] ??= [];
            $def['nested'] ??= [];
            $instance = new $def['model'];
            $def['translatable'] = property_exists($instance, 'translatable') ? (array) $instance->translatable : [];
            $def['soft_deletes'] = method_exists($instance, 'trashed');
            $def['sortable'] = array_key_exists('sort_order', $def['fields']);
        }

        return $this->definitions = $definitions;
    }

    /** @return array<string, array<string, mixed>> */
    protected function definitions(): array
    {
        $postModel = config('blog-cms.models.post', BlogPost::class);
        $categoryModel = config('blog-cms.models.category');
        $pageModel = config('blog-cms.models.page');
        $userModel = config('blog-cms.models.user');

        $canonical = [
            'type' => 'string', 'virtual' => true,
            'description' => 'Canonical page as "post:ID", "category:ID" or "page:ID"; empty string = the page itself.',
        ];
        $sortOrder = ['type' => 'integer', 'default' => 0];
        $postId = ['type' => 'integer', 'required' => true, 'create_only' => true, 'rules' => [Rule::exists((new $postModel)->getTable(), 'id')], 'description' => 'The post (id) this belongs to.'];

        return [
            // ─── Posts ───────────────────────────────────────────────
            'post' => [
                'model' => $postModel,
                'label' => 'Blog post (article). Translatable texts are stored per locale.',
                'search' => ['title'],
                'filters' => ['status', 'blog_category_id', 'user_id', 'is_featured'],
                'order' => ['created_at', 'desc'],
                'with' => ['category:id,title,slug'],
                'list_exclude' => ['content', 'howto_description'],
                'hidden' => ['toc_items', 'content_rendered', 'toc_hash', 'toc_generated_at', 'locale'],
                'media' => [
                    'cover_desktop' => ['single' => true, 'description' => 'Desktop cover image'],
                    'cover_mobile' => ['single' => true, 'description' => 'Mobile cover image'],
                    'gallery' => ['single' => false, 'description' => 'Gallery images'],
                    config('blog-cms.media.content_collection', 'content') => ['single' => false, 'description' => 'Images used inside the post content (upload, then put the returned url in an <img> in content)'],
                ],
                // output key => [relation, child resource] (shown by get_record)
                'children' => [
                    'faqs' => ['faqs', 'faq'],
                    'howto_steps' => ['howToSteps', 'howto_step'],
                    'citations' => ['citations', 'citation'],
                    'topics' => ['topics', 'topic'],
                    'based_on' => ['basedOn', 'based_on'],
                    'hooks' => ['hooks', 'post_hook'],
                ],
                'nested' => [
                    // input key => [relation, child resource]
                    'faqs' => ['faqs', 'faq'],
                    'howto_steps' => ['howToSteps', 'howto_step'],
                    'citations' => ['citations', 'citation'],
                    'topics' => ['topics', 'topic'],
                    'based_on' => ['basedOn', 'based_on'],
                ],
                'fields' => [
                    'title' => ['type' => 'string', 'required' => true, 'rules' => ['max:255']],
                    'slug' => ['type' => 'string', 'rules' => ['max:255'], 'description' => 'URL slug; generated from the title when empty.'],
                    'blog_category_id' => ['type' => 'integer', 'required' => true, 'rules' => [Rule::exists((new $categoryModel)->getTable(), 'id')], 'description' => 'Category id (list_records resource=category).'],
                    'user_id' => ['type' => 'integer', 'rules' => [Rule::exists((new $userModel)->getTable(), 'id')], 'description' => 'Author user id. Default: the connected user, else blog-cms.api.default_author_id. See resource=author.'],
                    'reviewed_by' => ['type' => 'integer', 'rules' => [Rule::exists((new $userModel)->getTable(), 'id')], 'description' => 'Reviewer user id (E-E-A-T).'],
                    'status' => ['type' => 'integer', 'enum' => [0, 1, 2], 'default' => BlogPost::STATUS_DRAFT, 'description' => '0 draft, 1 published, 2 archived.'],
                    'published_at' => ['type' => 'datetime', 'description' => 'ISO 8601 date/time.'],
                    'is_featured' => ['type' => 'boolean'],
                    'excerpt' => ['type' => 'text'],
                    'content' => ['type' => 'html', 'description' => 'Article body (HTML). Remote <img> are pulled into the media library on save.'],
                    'meta_title' => ['type' => 'string', 'rules' => ['max:255']],
                    'meta_description' => ['type' => 'string', 'rules' => ['max:500']],
                    'og_title' => ['type' => 'string', 'rules' => ['max:255']],
                    'twitter_title' => ['type' => 'string', 'rules' => ['max:255']],
                    'faq_title' => ['type' => 'string', 'rules' => ['max:255']],
                    'howto_title' => ['type' => 'string', 'rules' => ['max:255']],
                    'howto_description' => ['type' => 'text'],
                    'toc_enabled' => ['type' => 'boolean'],
                    'featured_image' => ['type' => 'string', 'rules' => ['max:2048'], 'description' => 'Legacy plain image URL, used for schema/OG only when the post has no cover_desktop image. Prefer cover_desktop.'],
                    'views_count' => ['type' => 'integer', 'rules' => ['min:0']],
                    'likes_count' => ['type' => 'integer', 'rules' => ['min:0']],
                    'canonical' => $canonical,
                    'cover_desktop' => ['type' => 'string', 'virtual' => true, 'description' => 'Set the desktop cover from a public image URL or base64 / data: URI (replaces the current one). Same as upload_media.'],
                    'cover_mobile' => ['type' => 'string', 'virtual' => true, 'description' => 'Set the mobile cover from a public image URL or base64 / data: URI (replaces the current one).'],
                    'faqs' => ['type' => 'array', 'virtual' => true, 'description' => 'Replaces ALL FAQs: [{question, answer, sort_order?}]. Omit to keep them.'],
                    'howto_steps' => ['type' => 'array', 'virtual' => true, 'description' => 'Replaces ALL HowTo steps: [{title, content?, image?, tip?, sort_order?}]. Omit to keep them.'],
                    'citations' => ['type' => 'array', 'virtual' => true, 'description' => 'Replaces ALL citations: [{name, url, type?, sort_order?}]. Omit to keep them.'],
                    'topics' => ['type' => 'array', 'virtual' => true, 'description' => 'Replaces ALL topics/tags: [{name, same_as?, type?, sort_order?}]. Omit to keep them.'],
                    'based_on' => ['type' => 'array', 'virtual' => true, 'description' => 'Replaces ALL "based on" source URLs: ["https://…"] or [{url}]. Omit to keep them.'],
                ],
                'defaults' => fn () => ['user_id' => auth()->id() ?? config('blog-cms.api.default_author_id')],
                'apply' => fn (Model $record, array $data) => $this->applyCanonical($record, $data),
                'after' => fn (Model $record, array $data) => $this->applyCovers($record, $data, ['cover_desktop', 'cover_mobile']),
                'present' => fn (Model $record, ?string $locale) => [
                    'status_label' => BlogPost::STATUSES[$record->status] ?? null,
                    'url' => PageUrl::urlFor($record, $locale),
                    'alternates' => PageUrl::alternates($record),
                ],
            ],

            // ─── Categories ──────────────────────────────────────────
            'category' => [
                'model' => $categoryModel,
                'label' => 'Blog category (tree via parent_id).',
                'search' => ['title'],
                'filters' => ['status', 'parent_id'],
                'order' => ['sort_order', 'asc'],
                'list_exclude' => ['description'],
                'media' => [
                    'cover_desktop' => ['single' => true, 'description' => 'Desktop cover image'],
                    'cover_mobile' => ['single' => true, 'description' => 'Mobile cover image'],
                ],
                'fields' => [
                    'title' => ['type' => 'string', 'required' => true, 'rules' => ['max:255']],
                    'menu_title' => ['type' => 'string', 'rules' => ['max:255']],
                    'slug' => ['type' => 'string', 'rules' => ['max:255'], 'description' => 'Generated from the title when empty.'],
                    'parent_id' => ['type' => 'integer', 'rules' => fn (?Model $record) => array_filter([
                        Rule::exists((new $categoryModel)->getTable(), 'id'),
                        $record && method_exists($record, 'subtreeIds') ? Rule::notIn($record->subtreeIds()) : null,
                    ]), 'description' => 'Parent category id; null for a root category. Cannot be the category itself or one of its descendants.'],
                    'description' => ['type' => 'html'],
                    'meta_title' => ['type' => 'string', 'rules' => ['max:255']],
                    'og_title' => ['type' => 'string', 'rules' => ['max:255']],
                    'twitter_title' => ['type' => 'string', 'rules' => ['max:255']],
                    'status' => ['type' => 'string', 'enum' => ['active', 'inactive'], 'default' => 'active'],
                    'sort_order' => $sortOrder,
                    'canonical' => $canonical,
                    'cover_desktop' => ['type' => 'string', 'virtual' => true, 'description' => 'Set the desktop cover from a public image URL or base64 / data: URI (replaces the current one).'],
                    'cover_mobile' => ['type' => 'string', 'virtual' => true, 'description' => 'Set the mobile cover from a public image URL or base64 / data: URI (replaces the current one).'],
                ],
                'messages' => ['parent_id.not_in' => 'parent_id cannot be the category itself or one of its subcategories.'],
                'apply' => fn (Model $record, array $data) => $this->applyCanonical($record, $data),
                'after' => fn (Model $record, array $data) => $this->applyCovers($record, $data, ['cover_desktop', 'cover_mobile']),
                'present' => fn (Model $record, ?string $locale) => [
                    'url' => PageUrl::urlFor($record, $locale),
                    'alternates' => PageUrl::alternates($record),
                    'posts_count' => $record->posts()->count(),
                ],
            ],

            // ─── Post children ───────────────────────────────────────
            'faq' => [
                'model' => BlogPostFaq::class,
                'label' => 'FAQ entry of a post (schema.org FAQPage).',
                'parent' => 'blog_post_id',
                'search' => ['question'],
                'filters' => ['blog_post_id'],
                'order' => ['sort_order', 'asc'],
                'fields' => [
                    'blog_post_id' => $postId,
                    'question' => ['type' => 'string', 'required' => true, 'rules' => ['max:500']],
                    'answer' => ['type' => 'html', 'required' => true],
                    'sort_order' => $sortOrder,
                ],
            ],
            'howto_step' => [
                'model' => BlogPostHowToStep::class,
                'label' => 'HowTo step of a post (schema.org HowTo). The post\'s howto_title/howto_description introduce the steps.',
                'parent' => 'blog_post_id',
                'search' => ['title'],
                'filters' => ['blog_post_id'],
                'order' => ['sort_order', 'asc'],
                'fields' => [
                    'blog_post_id' => $postId,
                    'title' => ['type' => 'string', 'required' => true, 'rules' => ['max:500']],
                    'content' => ['type' => 'html'],
                    'image' => ['type' => 'string', 'rules' => ['max:500'], 'description' => 'Image URL (e.g. from upload_media on the post, collection "content").'],
                    'tip' => ['type' => 'text'],
                    'sort_order' => $sortOrder,
                ],
            ],
            'citation' => [
                'model' => BlogPostCitation::class,
                'label' => 'Citation / reference of a post (schema.org citation).',
                'parent' => 'blog_post_id',
                'search' => ['name', 'url'],
                'filters' => ['blog_post_id', 'type'],
                'order' => ['sort_order', 'asc'],
                'fields' => [
                    'blog_post_id' => $postId,
                    'name' => ['type' => 'string', 'required' => true, 'rules' => ['max:255']],
                    'url' => ['type' => 'string', 'required' => true, 'rules' => ['url', 'max:2048']],
                    'type' => ['type' => 'string', 'rules' => ['max:100'], 'description' => 'e.g. ScholarlyArticle, WebPage, Book.'],
                    'sort_order' => $sortOrder,
                ],
            ],
            'topic' => [
                'model' => BlogPostTopic::class,
                'label' => 'Topic / tag of a post (schema.org about/mentions).',
                'parent' => 'blog_post_id',
                'search' => ['name'],
                'filters' => ['blog_post_id', 'type'],
                'order' => ['sort_order', 'asc'],
                'fields' => [
                    'blog_post_id' => $postId,
                    'name' => ['type' => 'string', 'required' => true, 'rules' => ['max:255']],
                    'same_as' => ['type' => 'string', 'rules' => ['url', 'max:2048'], 'description' => 'Wikipedia/Wikidata URL for the entity.'],
                    'type' => ['type' => 'string', 'rules' => ['max:100']],
                    'sort_order' => $sortOrder,
                ],
            ],
            'based_on' => [
                'model' => BlogPostBasedOn::class,
                'label' => 'Source URL a post is based on (schema.org isBasedOn).',
                'parent' => 'blog_post_id',
                'search' => ['url'],
                'filters' => ['blog_post_id'],
                'order' => ['sort_order', 'asc'],
                'fields' => [
                    'blog_post_id' => $postId,
                    'url' => ['type' => 'string', 'required' => true, 'rules' => ['url', 'max:2048']],
                    'sort_order' => $sortOrder,
                ],
            ],
            'post_hook' => [
                'model' => BlogPostHook::class,
                'label' => 'HTML block injected into a post at a paragraph position (CTA, ad, newsletter…), optionally from a hook_template.',
                'parent' => 'blog_post_id',
                'search' => ['name'],
                'filters' => ['blog_post_id', 'hook_template_id', 'is_active'],
                'order' => ['sort_order', 'asc'],
                'fields' => [
                    'blog_post_id' => $postId,
                    'hook_template_id' => ['type' => 'integer', 'rules' => [Rule::exists('hook_templates', 'id')]],
                    'name' => ['type' => 'string', 'required' => true, 'rules' => ['max:255']],
                    'position' => ['type' => 'integer', 'required' => true, 'rules' => ['min:0'], 'description' => 'Insert after this paragraph (0 = top).'],
                    'html_content' => ['type' => 'html', 'description' => 'Overrides the template HTML when set.'],
                    'config' => ['type' => 'object'],
                    'is_active' => ['type' => 'boolean', 'default' => true],
                    'sort_order' => $sortOrder,
                ],
            ],
            'hook_template' => [
                'model' => HookTemplate::class,
                'label' => 'Reusable HTML block template for post hooks.',
                'search' => ['name'],
                'filters' => ['type', 'is_active'],
                'order' => ['name', 'asc'],
                'fields' => [
                    'name' => ['type' => 'string', 'required' => true, 'rules' => ['max:255']],
                    'type' => ['type' => 'string', 'required' => true, 'enum' => ['related_posts', 'ad', 'newsletter', 'cta', 'custom_html', 'divider']],
                    'description' => ['type' => 'text'],
                    'html_content' => ['type' => 'html', 'required' => true],
                    'css_class' => ['type' => 'string', 'rules' => ['max:255']],
                    'icon' => ['type' => 'string', 'rules' => ['max:100']],
                    'is_active' => ['type' => 'boolean', 'default' => true],
                ],
            ],

            // ─── Authors ─────────────────────────────────────────────
            'author' => [
                'model' => BlogAuthorProfile::class,
                'label' => 'Author profile (E-E-A-T) linked to a user of this app. Posts point at the user (post.user_id = author.user_id).',
                'search' => ['display_name', 'slug'],
                'filters' => ['is_indexable', 'is_guest', 'user_id'],
                'order' => ['display_name', 'asc'],
                'with' => ['user:id,name,email'],
                'media' => ['avatar' => ['single' => true, 'description' => 'Author photo']],
                'fields' => [
                    'user_id' => ['type' => 'integer', 'create_only' => true, 'rules' => [Rule::exists((new $userModel)->getTable(), 'id'), Rule::unique('blog_author_profiles', 'user_id')], 'description' => 'Existing user id. Or send "user" to create the user.'],
                    'user' => ['type' => 'object', 'virtual' => true, 'create_only' => true, 'description' => 'Create (or reuse by email) the user for this author: {name, email}. Used when user_id is not sent.'],
                    'display_name' => ['type' => 'string', 'rules' => ['max:255']],
                    'slug' => ['type' => 'string', 'rules' => ['max:255', 'alpha_dash'], 'description' => 'Profile URL slug; generated from display_name when empty.'],
                    'role' => ['type' => 'string', 'rules' => ['max:255'], 'description' => 'Job title, e.g. "Agronomist".'],
                    'bio' => ['type' => 'html'],
                    'social_links' => ['type' => 'array', 'rules' => ['max:30'], 'description' => '[{label, url}] — profile links (schema.org sameAs).'],
                    'knows_about' => ['type' => 'array', 'rules' => ['max:50'], 'description' => 'Topics of expertise: ["Soil health", …].'],
                    'credentials' => ['type' => 'array', 'rules' => ['max:30'], 'description' => '[{name, category}] — degrees, certificates.'],
                    'is_indexable' => ['type' => 'boolean', 'default' => true],
                    'is_guest' => ['type' => 'boolean', 'default' => false],
                ],
                'extra_rules' => [
                    'user' => ['required_without:user_id', 'array'],
                    'user.name' => ['required_with:user', 'string', 'max:255'],
                    'user.email' => ['required_with:user', 'email', 'max:255'],
                    'social_links.*.label' => ['nullable', 'string', 'max:100'],
                    'social_links.*.url' => ['required', 'url', 'max:2048'],
                    'knows_about.*' => ['string', 'max:255'],
                    'credentials.*.name' => ['required', 'string', 'max:255'],
                    'credentials.*.category' => ['nullable', 'string', 'max:100'],
                ],
                'apply' => function (Model $record, array $data, bool $creating) use ($userModel) {
                    if ($creating && empty($record->user_id) && ! empty($data['user'])) {
                        $user = $userModel::where('email', $data['user']['email'])->first();
                        if (! $user) {
                            $user = new $userModel;
                            $user->forceFill([
                                'name' => $data['user']['name'],
                                'email' => $data['user']['email'],
                                'password' => Hash::make(Str::random(40)),
                            ])->save();
                        } elseif (BlogAuthorProfile::where('user_id', $user->getKey())->exists()) {
                            throw ValidationException::withMessages(['user.email' => 'That user already has an author profile.']);
                        }
                        $record->user_id = $user->getKey();
                    }

                    if (! $record->slug || ($creating && array_key_exists('display_name', $data) && ! array_key_exists('slug', $data))) {
                        $base = Str::slug($record->display_name ?: ($userModel::find($record->user_id)?->name ?? 'author')) ?: 'author';
                        $slug = $base;
                        for ($i = 2; BlogAuthorProfile::where('slug', $slug)->whereKeyNot($record->getKey())->exists(); $i++) {
                            $slug = $base.'-'.$i;
                        }
                        $record->slug = $slug;
                    }
                },
                'present' => fn (Model $record) => ['url' => $record->slug ? $record->pageUrl() : null],
            ],

            // ─── Pages, blocks, links ────────────────────────────────
            'page' => [
                'model' => $pageModel,
                'label' => 'Simple standalone page (Terms, Privacy, About…).',
                'search' => ['title'],
                'filters' => ['status', 'is_indexable'],
                'order' => ['sort_order', 'asc'],
                'list_exclude' => ['content'],
                'fields' => [
                    'title' => ['type' => 'string', 'required' => true, 'rules' => ['max:255']],
                    'slug' => ['type' => 'string', 'rules' => ['max:255'], 'description' => 'Generated from the title when empty.'],
                    'content' => ['type' => 'html'],
                    'meta_title' => ['type' => 'string', 'rules' => ['max:255']],
                    'meta_description' => ['type' => 'string', 'rules' => ['max:255']],
                    'status' => ['type' => 'string', 'enum' => ['draft', 'published'], 'default' => 'draft'],
                    'is_indexable' => ['type' => 'boolean', 'default' => true],
                    'sort_order' => $sortOrder,
                ],
                'present' => fn (Model $record, ?string $locale) => [
                    'url' => PageUrl::urlFor($record, $locale),
                    'alternates' => PageUrl::alternates($record),
                ],
            ],
            'content_block' => [
                'model' => BlogContentBlock::class,
                'label' => 'WYSIWYG content block rendered by the theme by key (e.g. homepage before/after featured).',
                'search' => ['name', 'key'],
                'filters' => ['key', 'is_active'],
                'order' => ['sort_order', 'asc'],
                'fields' => [
                    'name' => ['type' => 'string', 'required' => true, 'rules' => ['max:255']],
                    'key' => ['type' => 'string', 'rules' => fn (?Model $record) => ['max:255', 'regex:/^[a-z0-9_-]+$/', Rule::unique('blog_content_blocks', 'key')->ignore($record?->getKey())], 'description' => 'Key the theme renders it by (a-z, 0-9, _ and -).'],
                    'title' => ['type' => 'string', 'rules' => ['max:255']],
                    'content' => ['type' => 'html'],
                    'is_active' => ['type' => 'boolean', 'default' => true],
                    'sort_order' => $sortOrder,
                ],
            ],
            'link_list' => [
                'model' => BlogLinkList::class,
                'label' => 'Managed list of links (footer menus etc.), rendered by key. Its links are resource=link.',
                'search' => ['name', 'key'],
                'order' => ['sort_order', 'asc'],
                'children' => ['links' => ['links', 'link']],
                'fields' => [
                    'name' => ['type' => 'string', 'required' => true, 'rules' => ['max:255']],
                    'key' => ['type' => 'string', 'rules' => fn (?Model $record) => ['max:255', 'regex:/^[a-z0-9-]+$/', Rule::unique('blog_link_lists', 'key')->ignore($record?->getKey())]],
                    'sort_order' => $sortOrder,
                ],
                'apply' => function (Model $record) {
                    if (! $record->key) {
                        $record->key = Str::slug($record->name);
                    }
                },
            ],
            'link' => [
                'model' => BlogLink::class,
                'label' => 'One link of a link_list: an internal page ("page") or an external "url".',
                'parent' => 'blog_link_list_id',
                'search' => ['label', 'url'],
                'filters' => ['blog_link_list_id', 'is_active'],
                'order' => ['sort_order', 'asc'],
                'fields' => [
                    'blog_link_list_id' => ['type' => 'integer', 'required' => true, 'create_only' => true, 'rules' => [Rule::exists('blog_link_lists', 'id')]],
                    'label' => ['type' => 'string', 'required' => true, 'rules' => ['max:255']],
                    'page' => ['type' => 'string', 'virtual' => true, 'description' => 'Internal target as "post:ID", "category:ID" or "page:ID" (follows slug changes). Use this or url.'],
                    'url' => ['type' => 'string', 'rules' => ['url', 'max:2048'], 'description' => 'External URL. Use this or page.'],
                    'target' => ['type' => 'string', 'enum' => BlogLink::TARGETS, 'default' => '_self'],
                    'rel' => ['type' => 'string', 'rules' => ['max:255']],
                    'is_active' => ['type' => 'boolean', 'default' => true],
                    'sort_order' => $sortOrder,
                ],
                'apply' => function (Model $record, array $data) {
                    if (array_key_exists('page', $data)) {
                        $target = $this->parsePage($data['page'], 'page');
                        $record->link_type = $target['type'] ?? null;
                        $record->link_id = $target['id'] ?? null;
                        if ($target) {
                            $record->url = null;
                        }
                    } elseif (array_key_exists('url', $data) && $data['url']) {
                        $record->link_type = null;
                        $record->link_id = null;
                    }

                    if (! $record->link_type && ! $record->url) {
                        throw ValidationException::withMessages(['page' => 'A link needs a page ("post:ID", …) or a url.']);
                    }
                },
                'present' => fn (Model $record, ?string $locale) => [
                    'page' => $record->link_type ? $record->link_type.':'.$record->link_id : null,
                    'href' => $record->href($locale),
                ],
            ],

            // ─── Redirects / URL history ─────────────────────────────
            'redirect' => [
                'model' => BlogRedirect::class,
                'label' => 'Redirect from one live page to another; the target URL is resolved live.',
                'filters' => ['source_type', 'target_type', 'status_code'],
                'order' => ['created_at', 'desc'],
                'fields' => [
                    'source' => ['type' => 'string', 'virtual' => true, 'required' => true, 'description' => 'Page that redirects: "post:ID", "category:ID" or "page:ID".'],
                    'target' => ['type' => 'string', 'virtual' => true, 'required' => true, 'description' => 'Page it redirects to: "post:ID", "category:ID" or "page:ID".'],
                    'status_code' => ['type' => 'integer', 'enum' => array_keys(BlogRedirect::STATUSES), 'default' => BlogRedirect::STATUS_PERMANENT],
                ],
                'apply' => function (Model $record, array $data) {
                    foreach (['source', 'target'] as $side) {
                        if (array_key_exists($side, $data)) {
                            $page = $this->parsePage($data[$side], $side);
                            if (! $page) {
                                throw ValidationException::withMessages([$side => "{$side} is required."]);
                            }
                            $record->{$side.'_type'} = $page['type'];
                            $record->{$side.'_id'} = $page['id'];
                        }
                    }

                    if ($record->source_type === $record->target_type && (int) $record->source_id === (int) $record->target_id) {
                        throw ValidationException::withMessages(['target' => 'A page cannot redirect to itself.']);
                    }

                    $taken = BlogRedirect::where('source_type', $record->source_type)
                        ->where('source_id', $record->source_id)
                        ->whereKeyNot($record->getKey())
                        ->exists();
                    if ($taken) {
                        throw ValidationException::withMessages(['source' => 'That page already has a redirect.']);
                    }
                },
                'present' => fn (Model $record, ?string $locale) => [
                    'source' => $record->source_type.':'.$record->source_id,
                    'target' => $record->target_type.':'.$record->target_id,
                    'source_label' => $record->sourceLabel(),
                    'target_label' => $record->targetLabel(),
                    'target_url' => $record->targetUrl($locale),
                ],
            ],
            'url_history' => [
                'model' => BlogUrlHistory::class,
                'label' => 'Old URLs recorded automatically when a published slug changed (they 301 to the current URL). Read or delete only.',
                'operations' => ['list', 'get', 'delete'],
                'search' => ['old_path'],
                'filters' => ['target_type', 'target_id', 'locale'],
                'order' => ['created_at', 'desc'],
                'fields' => [],
            ],

            // ─── Guest blogging ──────────────────────────────────────
            'guest_request' => [
                'model' => GuestBlogRequest::class,
                'label' => 'Guest blogging pitch/submission. Read, add admin_notes, or delete; approve/reject in /admin (it sends the guest emails).',
                'operations' => ['list', 'get', 'update', 'delete'],
                'search' => ['name', 'email', 'proposed_topic', 'title'],
                'filters' => ['status', 'email'],
                'order' => ['created_at', 'desc'],
                'list_exclude' => ['content', 'message'],
                'hidden' => ['submit_token'],
                'media' => ['cover' => ['single' => true, 'description' => 'Cover sent by the guest', 'read_only' => true]],
                'fields' => [
                    'admin_notes' => ['type' => 'text'],
                ],
            ],

            // ─── UI strings ──────────────────────────────────────────
            'translation' => [
                'model' => Translation::class,
                'label' => 'DB override of a UI string (Laravel translation key) per locale.',
                'search' => ['key', 'value'],
                'filters' => ['locale', 'group'],
                'order' => ['key', 'asc'],
                'fields' => [
                    'locale' => ['type' => 'string', 'required' => true, 'rules' => ['max:10']],
                    'group' => ['type' => 'string', 'required' => true, 'rules' => ['max:100'], 'description' => 'Translation file/group, e.g. "blog" or "*" for JSON strings.'],
                    'key' => ['type' => 'string', 'required' => true, 'rules' => ['max:255']],
                    'value' => ['type' => 'text'],
                ],
                'apply' => function (Model $record) {
                    $duplicate = Translation::where('locale', $record->locale)->where('group', $record->group)
                        ->where('key', $record->key)->whereKeyNot($record->getKey())->exists();
                    if ($duplicate) {
                        throw ValidationException::withMessages(['key' => 'This locale/group/key already exists; update that record instead.']);
                    }
                },
                'after' => fn (Model $record) => DatabaseLoader::clearCache($record->locale, $record->group),
            ],
        ];
    }

    /**
     * Cover images sent inline with a record (URL or base64 / data: URI):
     * stored after the record is saved, inside the same transaction, so a
     * bad image rolls the whole write back.
     */
    protected function applyCovers(Model $record, array $data, array $collections): void
    {
        $spec = $this->get($this->nameFor($record))['media'];

        foreach ($collections as $collection) {
            $value = $data[$collection] ?? null;
            if (! is_string($value) || trim($value) === '') {
                continue;
            }
            $isUrl = (bool) preg_match('#^https?://#i', trim($value));
            app(MediaService::class)->upload(
                $record, $collection, $spec[$collection],
                $isUrl ? trim($value) : null, $isUrl ? null : $value,
                null, null, false,
            );
        }
    }

    /** Set canonical_type/id from a "type:id" value ('' / null = self). */
    protected function applyCanonical(Model $record, array $data): void
    {
        if (! array_key_exists('canonical', $data)) {
            return;
        }

        $page = $this->parsePage($data['canonical'], 'canonical');

        if ($page && PageUrl::typeOf($record) === $page['type'] && (int) $record->getKey() === $page['id']) {
            $page = null; // pointing at itself = no custom canonical
        }

        $record->canonical_type = $page['type'] ?? null;
        $record->canonical_id = $page['id'] ?? null;
    }

    /**
     * "post:12" → ['type' => 'post', 'id' => 12] for a page that exists;
     * null/'' → null; anything else → validation error.
     *
     * @return array{type: string, id: int}|null
     */
    protected function parsePage(mixed $value, string $field): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        $page = is_string($value) ? PageUrl::parse($value) : null;

        if (! $page || ! PageUrl::model($page['type'], $page['id'])) {
            throw ValidationException::withMessages([
                $field => "{$field} must be an existing page as \"post:ID\", \"category:ID\" or \"page:ID\".",
            ]);
        }

        return ['type' => $page['type'], 'id' => (int) $page['id']];
    }
}
