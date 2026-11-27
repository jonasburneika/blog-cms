<?php

namespace BlogCms\Tests\Feature;

use BlogCms\Tests\Feature\Concerns\CreatesContent;
use BlogCms\Tests\TestCase;

class SlugStabilityTest extends TestCase
{
    use CreatesContent;

    public function test_slug_is_generated_on_create(): void
    {
        $post = $this->makePost(['title' => ['en' => 'Hello World', 'lt' => 'Labas pasauli']]);

        $this->assertSame('hello-world', $post->getTranslation('slug', 'en'));
        $this->assertSame('labas-pasauli', $post->getTranslation('slug', 'lt'));
    }

    public function test_title_edit_never_changes_existing_slugs(): void
    {
        $post = $this->makePost(['title' => ['en' => 'Hello World', 'lt' => 'Labas pasauli']]);

        $post->setTranslation('title', 'en', 'A completely new title');
        $post->setTranslation('title', 'lt', 'Visai naujas pavadinimas');
        $post->save();

        $post->refresh();
        $this->assertSame('hello-world', $post->getTranslation('slug', 'en'));
        $this->assertSame('labas-pasauli', $post->getTranslation('slug', 'lt'));
    }

    public function test_blanked_slug_on_update_is_restored_not_regenerated(): void
    {
        $post = $this->makePost();

        // e.g. the API's update() with {"title": "...", "slug": null}
        app()->setLocale('en');
        $post->update(['title' => 'Renamed post', 'slug' => null]);

        $this->assertSame('hello-world', $post->fresh()->getTranslation('slug', 'en'));
    }

    public function test_whole_slug_array_wiped_on_update_keeps_every_locale(): void
    {
        $post = $this->makePost(['title' => ['en' => 'Hello World', 'lt' => 'Labas pasauli']]);

        $post->slug = [];
        $post->setTranslation('title', 'en', 'Other');
        $post->save();

        $fresh = $post->fresh();
        $this->assertSame('hello-world', $fresh->getTranslation('slug', 'en'));
        $this->assertSame('labas-pasauli', $fresh->getTranslation('slug', 'lt'));
    }

    public function test_new_locale_gets_a_slug_on_update(): void
    {
        $post = $this->makePost();

        $post->setTranslation('title', 'lt', 'Labas pasauli');
        $post->save();

        $fresh = $post->fresh();
        $this->assertSame('hello-world', $fresh->getTranslation('slug', 'en'));
        $this->assertSame('labas-pasauli', $fresh->getTranslation('slug', 'lt'));
    }

    public function test_explicit_slug_change_is_still_allowed(): void
    {
        $post = $this->makePost();

        $post->setTranslation('slug', 'en', 'custom-url');
        $post->save();

        $this->assertSame('custom-url', $post->fresh()->getTranslation('slug', 'en'));
    }

    public function test_category_slugs_are_stable_too(): void
    {
        $category = $this->makeCategory(['title' => ['en' => 'Hops']]);

        $category->setTranslation('title', 'en', 'Hop varieties');
        $category->save();

        $this->assertSame('hops', $category->fresh()->getTranslation('slug', 'en'));
    }
}
