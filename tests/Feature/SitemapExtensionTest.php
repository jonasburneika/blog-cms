<?php

namespace BlogCms\Tests\Feature;

use BlogCms\Contracts\SitemapContributor;
use BlogCms\Support\SitemapBuilder;
use BlogCms\Tests\Feature\Concerns\CreatesContent;
use BlogCms\Tests\TestCase;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\Tags\Url;

class SitemapExtensionTest extends TestCase
{
    use CreatesContent;

    protected function tearDown(): void
    {
        SitemapBuilder::flushExtensions();
        parent::tearDown();
    }

    private function urls(Sitemap $sitemap): array
    {
        return array_map(fn (Url $tag) => $tag->url, $sitemap->getTags());
    }

    public function test_config_contributors_and_runtime_callbacks_add_urls(): void
    {
        config(['blog-cms.sitemap.contributors' => [ToolsContributor::class]]);
        SitemapBuilder::extend(fn (Sitemap $s, bool $multilingual) => $s->add(Url::create('https://x.test/runtime')));
        SitemapBuilder::extend(fn () => ['https://x.test/returned']);

        $this->makePost();
        $urls = $this->urls(SitemapBuilder::make(fn ($p) => 'https://x.test/post', fn ($c) => 'https://x.test/cat'));

        $this->assertContains('https://x.test/post', $urls);
        $this->assertContains('https://x.test/tools/abv?ml=0', $urls);
        $this->assertContains('https://x.test/runtime', $urls);
        $this->assertContains('https://x.test/returned', $urls);
    }

    public function test_multilingual_builder_runs_extensions_with_flag(): void
    {
        $seen = null;
        SitemapBuilder::extend(function (Sitemap $s, bool $multilingual) use (&$seen) {
            $seen = $multilingual;
        });

        SitemapBuilder::makeMultilingual();

        $this->assertTrue($seen);
    }

    public function test_blog_url_prefix_applies_to_blog_urls_not_contributor_urls(): void
    {
        config(['blog-cms.blog.url_prefix' => 'blog', 'blog-cms.sitemap.contributors' => [ToolsContributor::class]]);
        $post = $this->makePost();

        $urls = $this->urls(SitemapBuilder::makeMultilingual());

        $this->assertContains(url('blog/brewing/hello-world'), $urls);
        $this->assertContains(url('blog/brewing'), $urls);
        $this->assertContains('https://x.test/tools/abv?ml=1', $urls);
        $this->assertNotContains(url('brewing/hello-world'), $urls);
    }

    public function test_invalid_contributor_is_rejected(): void
    {
        config(['blog-cms.sitemap.contributors' => [\stdClass::class]]);

        $this->expectException(\InvalidArgumentException::class);
        SitemapBuilder::makeMultilingual();
    }
}

class ToolsContributor implements SitemapContributor
{
    public function contribute(Sitemap $sitemap, bool $multilingual): ?iterable
    {
        return [Url::create('https://x.test/tools/abv?ml='.(int) $multilingual)];
    }
}
