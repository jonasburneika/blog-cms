<?php

namespace BlogCms\Tests;

use BlogCms\BlogCmsServiceProvider;
use BlogCms\Support\LocaleManager;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;
use Spatie\Translatable\TranslatableServiceProvider;

abstract class TestCase extends Orchestra
{
    /** Content locales configured before migrating (override per test class). */
    protected array $locales = ['en', 'lt'];

    protected string $defaultLocale = 'en';

    protected function setUp(): void
    {
        LocaleManager::flush();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        LocaleManager::flush();
        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [
            MediaLibraryServiceProvider::class,
            TranslatableServiceProvider::class,
            BlogCmsServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);
        $app['config']->set('blog-cms.models.user', User::class);
        $app['config']->set('blog-cms.locales', $this->locales);
        $app['config']->set('blog-cms.default_locale', $this->defaultLocale);
        $app['config']->set('blog-cms.media.ingest_content_images', false);
        $app['config']->set('filesystems.disks.public', [
            'driver' => 'local',
            'root' => sys_get_temp_dir().'/blog-cms-tests',
            'url' => '/storage',
        ]);
        $app['config']->set('media-library.disk_name', 'public');
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadLaravelMigrations();
        // Package migrations are loaded by the service provider.
        $this->artisan('migrate')->run();
    }

    protected function makeUser(): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => 'Author',
            'email' => uniqid().'@example.test',
            'password' => 'x',
        ]);
    }
}
