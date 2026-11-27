<?php

namespace BlogCms\Tests\Feature;

use BlogCms\Models\BlogCategory;
use BlogCms\Models\BlogPost;
use BlogCms\Support\BlogModels;
use BlogCms\Tests\Feature\Concerns\CreatesContent;
use BlogCms\Tests\TestCase;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\Attributes\DefineEnvironment;

class MorphMapTest extends TestCase
{
    use CreatesContent;

    protected function tearDown(): void
    {
        Relation::morphMap([], false);
        parent::tearDown();
    }

    protected function enableMorphMap($app): void
    {
        $app['config']->set('blog-cms.morph_map.enabled', true);
        $app['config']->set('blog-cms.morph_map.legacy', [
            'App\\Models\\BlogPost' => 'blog_post',
            '\\App\\Models\\BlogCategory' => 'category', // model key is accepted too
        ]);
    }

    public function test_disabled_by_default_keeps_class_names(): void
    {
        Relation::morphMap([], false);
        $this->assertSame(BlogPost::class, (new BlogPost)->getMorphClass());
    }

    #[DefineEnvironment('enableMorphMap')]
    public function test_enabled_registers_aliases(): void
    {
        $this->assertSame('blog_post', (new BlogPost)->getMorphClass());
        $this->assertSame('blog_category', (new BlogCategory)->getMorphClass());
        $this->assertSame(BlogPost::class, Relation::getMorphedModel('blog_post'));
    }

    #[DefineEnvironment('enableMorphMap')]
    public function test_command_rewrites_legacy_and_package_class_names(): void
    {
        $post = $this->makePost();
        $this->insertMedia('App\\Models\\BlogPost', $post->id);
        $this->insertMedia(BlogPost::class, $post->id);
        $this->insertMedia('App\\Models\\BlogCategory', $post->blog_category_id);
        $this->insertMedia('App\\Models\\Unrelated', 1);

        $this->artisan('blog-cms:morph-map', ['--dry-run' => true])
            ->expectsOutputToContain('Would rewrite 3 row(s).')
            ->assertSuccessful();
        $this->assertSame(0, DB::table('media')->where('model_type', 'blog_post')->count());

        $this->artisan('blog-cms:morph-map')->assertSuccessful();

        $this->assertSame(2, DB::table('media')->where('model_type', 'blog_post')->count());
        $this->assertSame(1, DB::table('media')->where('model_type', 'blog_category')->count());
        $this->assertSame(1, DB::table('media')->where('model_type', 'App\\Models\\Unrelated')->count());
        $this->assertCount(2, $post->fresh()->media);

        $this->artisan('blog-cms:morph-map', ['--revert' => true])->assertSuccessful();
        $this->assertSame(2, DB::table('media')->where('model_type', BlogPost::class)->count());
    }

    public function test_command_refuses_while_disabled(): void
    {
        $this->artisan('blog-cms:morph-map')->assertFailed();
    }

    public function test_models_resolve_from_config(): void
    {
        config(['blog-cms.models.post' => CustomPost::class]);

        $category = $this->makeCategory();
        DB::table('blog_posts')->insert([
            'blog_category_id' => $category->id,
            'user_id' => $this->makeUser(),
            'title' => json_encode(['en' => 'X']),
            'slug' => json_encode(['en' => 'x']),
            'status' => 1,
        ]);

        $this->assertInstanceOf(CustomPost::class, BlogModels::query('post')->first());
        $this->assertInstanceOf(CustomPost::class, $category->posts()->first());
    }

    private function insertMedia(string $type, int $id): void
    {
        DB::table('media')->insert([
            'model_type' => $type,
            'model_id' => $id,
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'collection_name' => 'cover_desktop',
            'name' => 'x',
            'file_name' => 'x.jpg',
            'disk' => 'public',
            'size' => 1,
            'manipulations' => '[]',
            'custom_properties' => '[]',
            'generated_conversions' => '[]',
            'responsive_images' => '[]',
        ]);
    }
}

class CustomPost extends BlogPost
{
    protected $table = 'blog_posts';
}
