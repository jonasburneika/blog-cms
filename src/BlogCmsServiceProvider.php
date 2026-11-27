<?php

namespace BlogCms;

use BlogCms\Http\Controllers\McpUploadController;
use BlogCms\Http\Middleware\AddRobotsHeader;
use BlogCms\Http\Middleware\AuthenticateApiKey;
use BlogCms\Http\Middleware\EnsureBlogMcpAccess;
use BlogCms\Http\Middleware\HandleRedirects;
use BlogCms\Http\Middleware\SecurityHeaders;
use BlogCms\Models\BlogRedirect;
use BlogCms\Models\BlogUrlHistory;
use BlogCms\Observers\BlogPostTocObserver;
use BlogCms\Observers\ContentImageObserver;
use BlogCms\Observers\PostContentSanitizeObserver;
use BlogCms\Mcp\MediaService;
use BlogCms\Mcp\RecordService;
use BlogCms\Mcp\ResourceRegistry;
use BlogCms\Mcp\Servers\BlogServer;
use BlogCms\Services\UrlHistoryRecorder;
use BlogCms\Support\BlogModels;
use BlogCms\Support\LocaleManager;
use BlogCms\Support\PageUrl;
use BlogCms\Translation\DatabaseLoader;
use Carbon\CarbonInterval;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Contracts\AuthorizationViewResponse;
use Laravel\Passport\Passport;

class BlogCmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/blog-cms.php', 'blog-cms');

        // DB-backed translation loader: file translations first, admin overrides on top.
        // Same paths as Laravel's own loader: the framework's bundled lang files
        // (validation, auth, pagination messages) + the app's lang/ — without the
        // first, apps that never published lang/ show "validation.required".
        $this->app->extend('translation.loader', function ($loader, $app) {
            $frameworkLang = dirname((new \ReflectionClass(\Illuminate\Translation\TranslationServiceProvider::class))->getFileName()).'/lang';

            return new DatabaseLoader($app['files'], [$frameworkLang, $app['path.lang']]);
        });

        $this->app->scoped(ResourceRegistry::class);
        $this->app->scoped(MediaService::class);
        $this->app->scoped(RecordService::class);

        $this->registerMcpGuard();
    }

    /**
     * The Passport token guard the MCP endpoint authenticates with, added to
     * the app's auth config unless the app already defines a guard by that
     * name — so the app needs no auth.php change.
     */
    protected function registerMcpGuard(): void
    {
        if (! config('blog-cms.mcp.enabled')) {
            // Passport comes with the package but registers /oauth/* routes on
            // its own. An app with the connector off whose users cannot hold
            // Passport tokens does not use Passport at all, so keep those
            // routes out of it.
            $userModel = config('blog-cms.models.user');
            if (class_exists($userModel) && ! in_array(\Laravel\Passport\HasApiTokens::class, class_uses_recursive($userModel), true)) {
                Passport::ignoreRoutes();
            }

            return;
        }

        $guard = config('blog-cms.mcp.guard', 'blog-mcp');

        if (! config("auth.guards.{$guard}")) {
            config(["auth.guards.{$guard}" => [
                'driver' => 'passport',
                'provider' => config('blog-cms.mcp.user_provider', 'users'),
            ]]);
        }
    }

    public function boot(): void
    {
        // Polymorphic aliases (blog_post, blog_category, …) — opt-in, see config.
        BlogModels::registerMorphMap();
        if ($this->app->runningInConsole()) {
            $this->commands([\BlogCms\Console\MorphMapCommand::class]);
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'blog');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'blog');

        $this->registerMiddleware();
        $this->registerRoutes();
        $this->registerModelObservers();
        $this->shareLocales();
        $this->registerComponents();
        $this->registerPublishing();
        $this->registerCommands();
        $this->registerSchedule();
        $this->registerMcp();
    }

    /**
     * The blog MCP server (Claude connector), when blog-cms.mcp.enabled:
     *  - HTTP at /{blog-cms.mcp.path}, behind a Passport token (OAuth sign-in
     *    with the app's own login + a consent screen);
     *  - the OAuth discovery + dynamic client registration routes Claude uses
     *    to find Passport and register itself (laravel/mcp);
     *  - locally over stdio: `php artisan mcp:start blog-cms`.
     */
    protected function registerMcp(): void
    {
        if (! config('blog-cms.mcp.enabled')) {
            return;
        }

        Mcp::local('blog-cms', BlogServer::class);

        if ($minutes = config('blog-cms.mcp.access_token_ttl_minutes')) {
            Passport::tokensExpireIn(CarbonInterval::minutes((int) $minutes));
        }
        if ($days = config('blog-cms.mcp.refresh_token_ttl_days')) {
            Passport::refreshTokensExpireIn(CarbonInterval::days((int) $days));
        }

        // The package's consent screen, unless the app set its own.
        if (config('blog-cms.mcp.authorization_view', true) && ! $this->app->bound(AuthorizationViewResponse::class)) {
            Passport::authorizationView('blog::mcp.authorize');
        }

        $middleware = ['auth:'.config('blog-cms.mcp.guard', 'blog-mcp'), EnsureBlogMcpAccess::class];

        if ($perMinute = config('blog-cms.mcp.rate_limit')) {
            RateLimiter::for('blog-mcp', fn (Request $request) => Limit::perMinute((int) $perMinute)
                ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
            $middleware[] = 'throttle:blog-mcp';
        }

        if (config('blog-cms.mcp.register_oauth_routes', true)) {
            Mcp::oauthRoutes();
        }

        $path = '/'.trim((string) config('blog-cms.mcp.path', 'mcp/blog'), '/');

        Mcp::web($path, BlogServer::class)
            ->middleware($middleware)
            ->name('blog-cms.mcp');

        // Signed upload page behind the create_upload_link tool.
        Route::middleware(['web', 'signed', 'throttle:30,1'])->group(function () use ($path) {
            $uri = $path.'/upload/{resource}/{id}/{collection}';
            Route::get($uri, [McpUploadController::class, 'show'])->whereNumber('id')->name('blog-cms.mcp.upload');
            Route::post($uri, [McpUploadController::class, 'store'])->whereNumber('id');
        });
    }

    /** Register the package's artisan commands (console only). */
    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                \BlogCms\Console\AutoSeoSyncCommand::class,
                \BlogCms\Console\CleanPostContentCommand::class,
                \BlogCms\Console\McpInstallCommand::class,
            ]);
        }
    }

    /**
     * Schedule the AutoSEO sync when blog-cms.autoseo.sync_schedule is set —
     * either a preset (daily, hourly, twiceDaily, …) or a five-part cron
     * expression. Runs the command (not the queued job) so no queue worker is
     * required; the host app only needs the standard Laravel scheduler.
     */
    protected function registerSchedule(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $expression = trim((string) config('blog-cms.autoseo.sync_schedule', ''));
            if ($expression === '') {
                return;
            }

            $event = $schedule->command('blog-cms:autoseo-sync')
                ->withoutOverlapping()
                ->runInBackground();

            $presets = [
                'everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'everyTwoHours',
                'everyThreeHours', 'everyFourHours', 'everySixHours', 'daily',
                'twiceDaily', 'weekly', 'monthly',
            ];

            if (str_contains($expression, ' ')) {
                $event->cron($expression);
            } elseif (in_array($expression, $presets, true)) {
                $event->{$expression}();
            } else {
                $event->daily();
            }
        });
    }

    /** Expose the package's anonymous Blade components as <x-blog::name>. */
    protected function registerComponents(): void
    {
        Blade::anonymousComponentNamespace('blog::components', 'blog');
    }

    /** Expose the enabled/default content locales to every admin view. */
    protected function shareLocales(): void
    {
        View::share('blogLocales', LocaleManager::all());
        View::share('blogDefaultLocale', LocaleManager::default());
    }

    protected function registerMiddleware(): void
    {
        /** @var Router $router */
        $router = $this->app['router'];
        $router->aliasMiddleware('blog.apikey', AuthenticateApiKey::class);
        // Serve redirect rules before the app's own routes resolve.
        $router->prependMiddlewareToGroup('web', HandleRedirects::class);
        // X-Robots-Tag on every web response (noindex,nofollow for admin/auth paths).
        $router->pushMiddlewareToGroup('web', AddRobotsHeader::class);
        // Baseline security headers (HSTS, X-Frame-Options, nosniff, …).
        $router->pushMiddlewareToGroup('web', SecurityHeaders::class);
    }

    /** Drop redirects that point at (or come from) a deleted page. */
    protected function registerModelObservers(): void
    {
        $postClass = BlogModels::post();
        $categoryClass = BlogModels::category();
        $pageClass = BlogModels::page();

        $postClass::deleted(function (Model $post) {
            BlogRedirect::purgeReferences(PageUrl::TYPE_POST, $post->getKey());
            BlogUrlHistory::purgeTarget(PageUrl::TYPE_POST, $post->getKey());
        });
        $categoryClass::deleted(function (Model $category) {
            BlogRedirect::purgeReferences(PageUrl::TYPE_CATEGORY, $category->getKey());
            BlogUrlHistory::purgeTarget(PageUrl::TYPE_CATEGORY, $category->getKey());
        });
        $pageClass::deleted(function (Model $page) {
            BlogRedirect::purgeReferences(PageUrl::TYPE_PAGE, $page->getKey());
            BlogUrlHistory::purgeTarget(PageUrl::TYPE_PAGE, $page->getKey());
        });

        // Record old URLs automatically when a published slug changes.
        $postClass::saved(fn (Model $post) => app(UrlHistoryRecorder::class)->recordPostChange($post));
        $categoryClass::saved(fn (Model $category) => app(UrlHistoryRecorder::class)->recordCategoryChange($category));
        $pageClass::saved(fn (Model $page) => app(UrlHistoryRecorder::class)->recordPageChange($page));

        // Strip pipeline leftovers (CDATA, embedded JSON-LD, duplicate H1) first,
        // so the TOC and image ingestion below work on clean HTML.
        $postClass::observe(PostContentSanitizeObserver::class);

        // Regenerate the per-locale table of contents when content changes.
        $postClass::observe(BlogPostTocObserver::class);

        // Pull inline content images into MediaLibrary after save.
        $postClass::observe(ContentImageObserver::class);
    }

    protected function registerRoutes(): void
    {
        // Admin needs the full web stack (session, csrf, auth). The admin.php file
        // keeps its own ->prefix('admin')->middleware('auth')->name('admin.') wrapper.
        Route::middleware('web')->group(function () {
            $this->loadRoutesFrom(__DIR__.'/../routes/admin.php');
        });

        // Public front-end routes (search). The file no-ops when the search route
        // is disabled via config('blog-cms.search.route').
        Route::middleware('web')->group(function () {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        // Stateless JSON API under /api. The api.php file applies the api-key
        // middleware (blog.apikey) around its route group.
        Route::middleware('api')->prefix('api')->group(function () {
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        });
    }

    protected function registerPublishing(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/blog-cms.php' => config_path('blog-cms.php'),
        ], 'blog-config');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/blog'),
        ], 'blog-views');

        $this->publishes([
            __DIR__.'/../resources/dist' => public_path('vendor/blog'),
        ], 'blog-assets');

        // Example 404 into the app's error views (Laravel resolves errors.404
        // from the app namespace, so it must live outside the blog:: namespace).
        $this->publishes([
            __DIR__.'/../resources/views/errors/404.blade.php' => resource_path('views/errors/404.blade.php'),
        ], 'blog-frontend');
    }
}
