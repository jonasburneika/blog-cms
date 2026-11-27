<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Back-office path
    |--------------------------------------------------------------------------
    | URL prefix of the admin back-office (default "admin"). Set a long random
    | value (BLOG_CMS_ADMIN_PATH) to keep it out of reach of bots. All package
    | routes, views and AJAX calls follow it via BlogCms\Support\AdminPath.
    */
    'admin' => [
        'path' => env('BLOG_CMS_ADMIN_PATH', 'admin'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Model bindings
    |--------------------------------------------------------------------------
    | The consuming app owns authentication, so `user` points at the app's User
    | model (the blog author). Post/category are swappable so an app can extend
    | them (e.g. add a plants() relation) without forking core. Core code must
    | resolve these via config(), never reference the classes directly.
    */
    'models' => [
        'user'     => \App\Models\User::class,
        'post'     => \BlogCms\Models\BlogPost::class,
        'category' => \BlogCms\Models\BlogCategory::class,
        'page'     => \BlogCms\Models\BlogPage::class,
        'author_profile' => \BlogCms\Models\BlogAuthorProfile::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Morph map (polymorphic aliases)
    |--------------------------------------------------------------------------
    | When enabled, the package registers Relation::morphMap() aliases for its
    | models (blog_post, blog_category, blog_page, blog_author_profile → the
    | classes above), so media.model_type & co. store a stable alias instead of
    | a namespace. Existing rows still hold class names: after enabling, run
    | `php artisan blog-cms:morph-map` (see --dry-run / --revert) to rewrite
    | them. Off by default so existing installs keep working untouched.
    |
    | `legacy` lists old class names from before the package (or from a
    | renamed model) to rewrite as well: 'App\Models\BlogPost' => 'blog_post'.
    | The package's own BlogCms\Models\* names and the configured classes are
    | always included. `columns` (table => type column) defaults to the
    | MediaLibrary table's model_type and blog_autoseo_map.local_type.
    */
    'morph_map' => [
        'enabled' => (bool) env('BLOG_CMS_MORPH_MAP', false),
        'legacy' => [
            // 'App\Models\BlogPost' => 'blog_post',
            // 'App\Models\BlogCategory' => 'blog_category',
        ],
        'columns' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    | Rename package tables whose default name may already be taken in the
    | consuming app (e.g. spatie/laravel-settings also uses "settings").
    | Must be set before the package migrations run.
    */
    'tables' => [
        'settings' => 'settings',
    ],

    /*
    |--------------------------------------------------------------------------
    | API
    |--------------------------------------------------------------------------
    | Posts created through the token-authenticated API aren't tied to a logged-in
    | user (the API key authenticates the request, not a person). This is the
    | author (users.id) that API-created posts are attributed to. Set it per app.
    */
    'api' => [
        'default_author_id' => env('BLOG_CMS_API_AUTHOR_ID', 1),
    ],

    /*
    |--------------------------------------------------------------------------
    | Locales
    |--------------------------------------------------------------------------
    | Seed/fallback list of content locales and the default locale. These are
    | only the initial values — the admin "Settings → Languages" page persists
    | overrides in the settings table, which BlogCms\Support\LocaleManager reads
    | first. Content (posts/categories) is stored per-locale via
    | spatie/laravel-translatable.
    */
    'locales' => ['en'],

    'default_locale' => 'en',

    /*
    |--------------------------------------------------------------------------
    | Locale URLs
    |--------------------------------------------------------------------------
    | Non-default locales are served under a path prefix (/lt/…, /de/…). Set
    | prefix_default to true to also prefix the default locale (/en/…). Slugs
    | themselves are translated per locale.
    */
    'locale_url' => [
        'prefix_default' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Author pages
    |--------------------------------------------------------------------------
    | Path prefix for author profile pages (the app owns the actual route/view).
    | e.g. prefix "author" → /author/{slug}.
    */
    'author_url' => [
        'prefix' => 'author',
    ],

    /*
    |--------------------------------------------------------------------------
    | Front-end (search + error pages)
    |--------------------------------------------------------------------------
    | The package ships a search results page and an example 404 page. They are
    | headless-friendly: point `layout` at your app's Blade layout and `section`
    | at the content section it yields, and the pages inherit your header/footer
    | so visitors never lose navigation. Leave `layout` null to use the package's
    | minimal standalone skeleton.
    |
    | `search.route` is the public search URL (set to null to not register the
    | package route — e.g. if the app handles `/?q=` on its own home route and
    | just calls BlogCms\Services\SearchService directly).
    */
    'frontend' => [
        'layout' => null,        // e.g. 'layouts.app'
        'section' => 'content',  // the @yield/@section name in that layout
    ],

    'search' => [
        'route' => 'search',     // GET /search?q=… ; null disables the route
        'per_page' => 12,
        'query_param' => 'q',
    ],

    'tags' => [
        // "Tags" are backed by post topics (BlogPostTopic). How many to surface
        // in the "top tags" widget (404 page, search sidebar).
        'top_count' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Social / Open Graph defaults
    |--------------------------------------------------------------------------
    | Fallbacks for the <x-blog::seo-meta> component's Open Graph + Twitter card
    | tags. Per-page values (passed as props) win; these fill the gaps. Site
    | name / descriptions also fall back to the matching rows in the settings
    | table (site_name, site_description, homepage_meta_*).
    */
    'social' => [
        'twitter_site' => env('BLOG_CMS_TWITTER_SITE'), // e.g. "@yoursite"
        'twitter_card' => 'summary_large_image',
        'og_image' => env('BLOG_CMS_OG_IMAGE'),         // absolute URL fallback
    ],

    /*
    |--------------------------------------------------------------------------
    | Security headers
    |--------------------------------------------------------------------------
    | Sent on every web response by BlogCms\Http\Middleware\SecurityHeaders.
    | Set any value to null to skip that header. HSTS is only emitted over HTTPS.
    | CSP is null by default (a wrong policy silently breaks a site) — set a
    | string to enable it, or use the report-only key to trial one first.
    */
    'security_headers' => [
        'enabled' => true,
        'x_frame_options' => 'SAMEORIGIN',
        'x_content_type_options' => 'nosniff',
        'referrer_policy' => 'strict-origin-when-cross-origin',
        'permissions_policy' => 'geolocation=(), camera=(), microphone=()',
        'hsts' => 'max-age=31536000; includeSubDomains', // add "; preload" once stable
        'content_security_policy' => null,
        'content_security_policy_report_only' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Media conversions
    |--------------------------------------------------------------------------
    | Sizes generated by Spatie MediaLibrary for post imagery.
    */
    'media' => [
        // Cover/gallery conversions on posts and categories (thumb + preview).
        'conversions' => [
            'thumb'   => ['width' => 400, 'height' => 300],
            'preview' => ['width' => 800, 'height' => 600],
        ],

        // Cover/avatar conversions run synchronously (nonQueued) by default: a
        // queued conversion with no queue worker is never generated and its URL
        // 404s. Set true to queue them (needs a running queue worker).
        'queue_conversions' => (bool) env('BLOG_CMS_QUEUE_CONVERSIONS', false),

        // Width descriptor used for the original in HasCoverImage::coverSrcset()
        // when the file's real width can't be read (e.g. remote disks).
        'cover_fallback_width' => 1600,

        // On save, inline <img> in post content are pulled into MediaLibrary
        // (this collection) and their src rewritten to the stored URL. Set to
        // false to leave content images untouched.
        'ingest_content_images' => true,
        'content_collection' => 'content',

        // SSRF guard for fetching remote content images. Remote hosts must
        // resolve to public IPs; optionally restrict to an explicit allowlist
        // (empty = any public host). Fetches disable redirects and are bounded
        // by size + timeout.
        'allowed_image_hosts' => [],
        'max_image_bytes' => 15 * 1024 * 1024,
        'fetch_timeout' => 15,

        // Responsive content images. On save, each stored content <img> gets a
        // srcset built from these width buckets (only those <= the original's
        // width, never upscaled) + a sizes attribute, so browsers download a
        // right-sized image instead of the full upload. src stays the original
        // (fallback). width/height come from the admin's set size when present,
        // else the natural ratio capped at max_width. Buckets are generated as
        // MediaLibrary conversions (see BlogPost::registerMediaConversions).
        'content_image' => [
            'max_width' => 1600,
            'srcset_widths' => [480, 768, 1024, 1600],
            'sizes' => '(max-width: 768px) 100vw, 768px',

            // Modern output formats served via <picture><source> (original stays
            // the <img> fallback). The conversion is done by ShortPixel (its
            // `convertto`), so it needs ShortPixel enabled + a queue worker; no
            // local imagick/AVIF support is required. The admin "Image
            // Optimization" tab overrides this. Supported: 'webp', 'avif'.
            'formats' => [],
        ],

        // ShortPixel image optimization (https://shortpixel.com). When enabled,
        // saving a post queues a job per stored content image that sends its
        // public URL to the ShortPixel reducer API, then writes the optimized
        // bytes back (same format, in place) and regenerates the srcset
        // conversions. Best-effort: needs a queue worker, an API key, and content
        // media publicly reachable by ShortPixel's servers.
        //
        // The API key, enable toggle and compression are managed from the admin
        // Settings → Image Optimization tab (stored in the settings table, key
        // encrypted). The env values below are only fallbacks for headless setups.
        'shortpixel' => [
            'enabled' => (bool) env('BLOG_CMS_SHORTPIXEL_ENABLED', false),
            'api_key' => env('SHORTPIXEL_API_KEY'),
            'compression' => env('BLOG_CMS_SHORTPIXEL_COMPRESSION', 'lossy'), // lossy|glossy|lossless
            'keep_exif' => (bool) env('BLOG_CMS_SHORTPIXEL_KEEP_EXIF', false),
            // Keep a pristine copy of each original before optimizing, so we can
            // always re-optimize from the source (not a re-compressed file) and
            // fall back if an optimization goes wrong. Stored beside the media on
            // the same disk; removed automatically when the media is deleted.
            'keep_backup' => (bool) env('BLOG_CMS_SHORTPIXEL_KEEP_BACKUP', true),
            'queue' => env('BLOG_CMS_SHORTPIXEL_QUEUE'),   // null = default queue
            'wait' => 30,          // seconds the API waits before returning "pending" (0-30)
            'max_poll_attempts' => 6,
            'poll_delay' => 20,    // seconds between re-checks while pending
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sitemap extension point
    |--------------------------------------------------------------------------
    | Classes (resolved from the container) that add app-owned URLs to the
    | sitemaps built by BlogCms\Support\SitemapBuilder::make() and
    | ::makeMultilingual(). Each implements BlogCms\Contracts\SitemapContributor
    | or is invokable as fn (Sitemap $sitemap, bool $multilingual); it may add
    | tags itself or return an iterable of URL strings / Url tags. Closures can
    | be registered at runtime with SitemapBuilder::extend() (config:cache safe).
    */
    'sitemap' => [
        'contributors' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Guest blogging
    |--------------------------------------------------------------------------
    | Two-step public guest blogging: a visitor pitches an article; an editor
    | approves the pitch, which emails the guest a tokenized link to submit the
    | full article; the submission creates a DRAFT post attributed to a guest
    | author for the editor to review + publish. Guests never touch /admin.
    */
    'guest_blogging' => [
        'enabled' => (bool) env('BLOG_CMS_GUEST_BLOGGING', false),

        // Public route prefix. Pitch: /{prefix}; submit: /{prefix}/submit/{token}.
        'route_prefix' => 'guest-blog',

        // Rate limit for the public pitch/submit endpoints ("max,minutes").
        'throttle' => '5,1',

        // Status the created post lands in (draft, so the editor reviews it).
        'default_status' => \BlogCms\Models\BlogPost::STATUS_DRAFT,

        // Resolve/create a locked guest-author user + BlogAuthorProfile (reused
        // by email). When false, or if user creation fails, posts fall back to
        // the API default author (blog-cms.api.default_author_id).
        'auto_create_author' => true,

        // Send the config-gated approval/rejection mailables (events always fire).
        'notify' => true,

        // Fallback category for the draft when the pitch's category_preference
        // doesn't match one (null = first category).
        'default_category_id' => null,

        // Allowlist of HTML tags kept when sanitizing guest-submitted content
        // before it is ever rendered. Everything else is unwrapped/stripped;
        // scripts, event handlers and javascript: URLs are always removed.
        'allowed_html' => [
            'p', 'br', 'strong', 'b', 'em', 'i', 'u', 'a', 'ul', 'ol', 'li',
            'blockquote', 'h2', 'h3', 'h4', 'figure', 'figcaption', 'img',
            'pre', 'code', 'table', 'thead', 'tbody', 'tr', 'th', 'td',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Social sharing (<x-blog::share-buttons>)
    |--------------------------------------------------------------------------
    | Post share buttons that append UTM parameters to the shared URL. Pick the
    | networks (any of: twitter, facebook, linkedin, whatsapp, reddit, email,
    | copy) and the campaign tag. Buttons are theme-neutral (style the emitted
    | .blog-share* classes).
    */
    'sharing' => [
        'networks' => ['twitter', 'facebook', 'copy'],
        'campaign' => 'share',
        'label' => 'Share:',
        'labels' => [
            'twitter' => 'X / Twitter',
            'facebook' => 'Facebook',
            'linkedin' => 'LinkedIn',
            'whatsapp' => 'WhatsApp',
            'reddit' => 'Reddit',
            'email' => 'Email',
            'copy' => 'Copy link',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | robots.txt
    |--------------------------------------------------------------------------
    | When enabled the package serves GET /robots.txt (unless the app ships a
    | static public/robots.txt, which always wins). Disallows admin/auth/guest
    | submit paths and points at the sitemap. Set extra lines or a full custom
    | body as needed.
    */
    'robots_txt' => [
        'enabled' => true,
        'sitemap_url' => null, // null = url('/sitemap.xml')
        'disallow' => ['/admin', '/login', '/register', '/guest-blog/submit'],

        // Query parameters whose URLs should not be crawled. Rendered as
        // `Disallow: /*?param=` + `Disallow: /*&param=` (matches the param first
        // or later in the query string). `q` covers both site search (?q=…) and
        // tag browsing, since tag links point at the search with the tag as `q`.
        'disallow_query_params' => ['q'],

        // Paths still crawlable (so the Sitemap: line works) but served with
        // `X-Robots-Tag: noindex` so they never show up as a search result. The
        // sitemap is referenced in robots.txt for bots but not "public". Supports
        // wildcards (Str::is / Request::is patterns).
        'noindex_paths' => ['sitemap*.xml'],

        'extra' => [],         // additional raw lines appended to the body
    ],

    /*
    |--------------------------------------------------------------------------
    | RSS feed
    |--------------------------------------------------------------------------
    | Serves an RSS 2.0 feed of the newest published posts at GET /{route} so
    | readers can subscribe. <x-blog::seo-meta> advertises it via a
    | <link rel="alternate" type="application/rss+xml"> autodiscovery tag.
    */
    'rss' => [
        'enabled' => true,
        'route' => 'feed', // GET /feed ; null disables the route
        'limit' => 20,
        'title' => null,       // null → site_name setting
        'description' => null, // null → site_description setting
    ],

    /*
    |--------------------------------------------------------------------------
    | AutoSEO importer
    |--------------------------------------------------------------------------
    | Connection + behaviour for pulling blog content (categories, authors,
    | posts, citations, media) from the external AutoSEO REST API
    | (Bearer token, endpoints /api/v1/sites/{site}/…).
    |
    | base_url / api_token / site_id can each be overridden at runtime via the
    | settings table (keys `autoseo_base_url`, `autoseo_api_token`,
    | `autoseo_site_id`) — the settings row wins over the env/config value here,
    | so an app can be re-pointed without a deploy.
    */
    'autoseo' => [
        'base_url' => env('AUTOSEO_BASE_URL'),
        'api_token' => env('AUTOSEO_API_TOKEN'),
        'site_id' => env('AUTOSEO_SITE_ID'),
        'timeout' => (int) env('AUTOSEO_TIMEOUT', 30),
        'download_media' => (bool) env('AUTOSEO_DOWNLOAD_MEDIA', true),
        'author_email_domain' => env('AUTOSEO_AUTHOR_EMAIL_DOMAIN', 'autoseo.import'),
        // Built-in scheduling: a preset (daily, hourly, twiceDaily, weekly, …)
        // or a five-part cron expression (e.g. '0 4 * * *'). Empty disables.
        // The host app's Laravel scheduler must be running (schedule:run cron
        // or schedule:work); no queue worker is needed.
        'sync_schedule' => env('AUTOSEO_SYNC_SCHEDULE'),
        // AutoSEO post status → blog-cms status int (0 draft, 1 published, 2 archived)
        'status_map' => ['draft' => 0, 'review' => 0, 'published' => 1],
    ],

    /*
    |--------------------------------------------------------------------------
    | Blog URL prefix
    |--------------------------------------------------------------------------
    | Path segment that posts and categories live under: '' (default) →
    | /{category}/{post}; 'blog' → /blog/{category}/{post}. Use it when the host
    | app owns other two-segment URLs (e.g. /{product-line}/{product}). May be a
    | per-locale array, like pages.url_prefix. The app's routes must match.
    */
    'blog' => [
        'url_prefix' => env('BLOG_CMS_URL_PREFIX', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Post content cleanup
    |--------------------------------------------------------------------------
    | Content from pipelines (API, AutoSEO, MCP, pasted drafts) sometimes
    | carries a <![CDATA[ wrapper (which makes browsers print the following
    | JSON-LD as page text), an embedded <script type="application/ld+json">
    | duplicating the schema the package builds, or an <h1> repeating the title.
    | When enabled these are stripped on save and at render time
    | (BlogPost::renderedContent()). `php artisan blog-cms:clean-content`
    | cleans rows stored before this existed.
    |
    | import_schema_faqs: questions from an embedded FAQPage block become the
    | post's FAQ rows when it has none, so the FAQ schema is not lost.
    */
    'content' => [
        'sanitize' => (bool) env('BLOG_CMS_SANITIZE_CONTENT', true),
        'import_schema_faqs' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP server (Claude connector)
    |--------------------------------------------------------------------------
    | Exposes the blog content of THIS app (posts, categories, pages, authors,
    | FAQ, HowTo steps, citations, topics, media, link lists, redirects, …) as an
    | MCP server, so Claude can create, read, update and delete it.
    |
    | Remote (HTTP) connections sign in with Laravel Passport: Claude registers
    | itself as an OAuth client, the user logs in with their normal account of
    | this app and approves the connection on a consent screen, and every MCP
    | call then carries that user's Passport token. Local connections (stdio,
    | `php artisan mcp:start blog-cms`) need shell access to the app instead.
    |
    | Off by default; `php artisan blog-cms:mcp-install` checks the Passport
    | setup and prints how to connect.
    */
    'mcp' => [
        'enabled' => (bool) env('BLOG_CMS_MCP_ENABLED', false),

        // HTTP endpoint path: https://your-app.test/{path}
        'path' => env('BLOG_CMS_MCP_PATH', 'mcp/blog'),

        // Server name shown in Claude. null → "<site name> Blog" (Settings →
        // General → site name, else config('app.name')).
        'name' => env('BLOG_CMS_MCP_NAME'),

        // Extra text appended to the server instructions (house style, rules
        // for this site, …).
        'instructions' => env('BLOG_CMS_MCP_INSTRUCTIONS'),

        // Auth guard the endpoint uses. The package registers it with the
        // `passport` driver if the app has not defined it.
        'guard' => 'blog-mcp',
        'user_provider' => 'users',

        // Optional Gate ability a user must pass to connect (checked on the
        // consent screen and on every call). null = any user who can log in —
        // the same rule as the package's /admin.
        'ability' => env('BLOG_CMS_MCP_ABILITY'),

        // Register Passport's /oauth routes + the MCP OAuth discovery and
        // client-registration routes. Turn off if the app registers them itself.
        'register_oauth_routes' => true,

        // Use the package's consent screen. Turn off if the app sets its own
        // Passport::authorizationView().
        'authorization_view' => true,

        // Passport token lifetimes. Passport's defaults are a year, far too long
        // for a connector; these apply app-wide, so set them to null if the app
        // configures Passport itself.
        'access_token_ttl_minutes' => 60,
        'refresh_token_ttl_days' => 30,

        // Requests per minute per user (null = no limit).
        'rate_limit' => 120,

        // Largest page a list tool returns.
        'max_per_page' => 100,
    ],

    /*
    |--------------------------------------------------------------------------
    | Simple pages
    |--------------------------------------------------------------------------
    | Standalone content pages (Terms, Privacy, Cookie Policy, …). The app owns
    | the public route; `url_prefix` only shapes BlogPage::pagePath()/pageUrl()
    | (e.g. '' → /{slug}, 'page' → /page/{slug}).
    */
    'pages' => [
        // Path segment pages live under, e.g. 'page' → /page/{slug}. Keeps pages
        // in their own namespace so they never collide with root categories. Set
        // to '' for root-level page URLs (/{slug}) — but then a page and a
        // category can't share a slug.
        //
        // May be a single string (all locales) OR a per-locale array to translate
        // the prefix, e.g. ['en' => 'page', 'lt' => 'puslapis', 'de' => 'seite'].
        // Missing locales fall back to the default locale's value.
        'url_prefix' => 'page',
    ],

];
