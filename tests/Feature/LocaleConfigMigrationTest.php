<?php

namespace BlogCms\Tests\Feature;

use BlogCms\Models\Setting;
use BlogCms\Support\LocaleManager;
use BlogCms\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class LocaleConfigMigrationTest extends TestCase
{
    /** A consumer that published config with lt/lt before migrating. */
    protected array $locales = ['lt'];

    protected string $defaultLocale = 'lt';

    public function test_language_settings_are_seeded_from_published_config(): void
    {
        LocaleManager::flush();

        $this->assertSame('lt', Setting::get('default_locale'));
        $this->assertSame(['lt'], Setting::get('locales'));
        $this->assertSame('lt', LocaleManager::default());
        $this->assertSame('', LocaleManager::prefix('lt')); // no /lt/ prefix
    }

    public function test_legacy_scalar_posts_are_wrapped_under_a_configured_locale(): void
    {
        $migration = require __DIR__.'/../../database/migrations/2026_07_06_000002_make_blog_posts_translatable.php';
        $migration->down(); // back to scalar columns

        DB::table('blog_categories')->insert(['id' => 1, 'title' => json_encode(['lt' => 'K']), 'slug' => json_encode(['lt' => 'k'])]);
        DB::table('users')->insert(['id' => 1, 'name' => 'a', 'email' => 'a@a.test', 'password' => 'x']);
        $base = ['blog_category_id' => 1, 'user_id' => 1, 'status' => 1];
        DB::table('blog_posts')->insert($base + ['id' => 1, 'title' => 'Alus', 'slug' => 'alus', 'locale' => 'en']); // not enabled
        DB::table('blog_posts')->insert($base + ['id' => 2, 'title' => 'Midus', 'slug' => 'midus', 'locale' => 'lt']);

        $migration->up();

        $this->assertSame(['lt' => 'Alus'], json_decode(DB::table('blog_posts')->where('id', 1)->value('title'), true));
        $this->assertSame(['lt' => 'midus'], json_decode(DB::table('blog_posts')->where('id', 2)->value('slug'), true));
    }

    public function test_new_posts_default_their_locale_column_to_the_configured_default(): void
    {
        DB::table('blog_categories')->insert(['id' => 1, 'title' => json_encode(['lt' => 'K']), 'slug' => json_encode(['lt' => 'k'])]);
        DB::table('users')->insert(['id' => 1, 'name' => 'a', 'email' => 'a@a.test', 'password' => 'x']);
        DB::table('blog_posts')->insert(['id' => 1, 'blog_category_id' => 1, 'user_id' => 1, 'title' => '{"lt":"x"}', 'slug' => '{"lt":"x"}']);

        $this->assertSame('lt', DB::table('blog_posts')->where('id', 1)->value('locale'));
    }
}
