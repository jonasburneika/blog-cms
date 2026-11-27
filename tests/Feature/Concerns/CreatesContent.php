<?php

namespace BlogCms\Tests\Feature\Concerns;

use BlogCms\Models\BlogCategory;
use BlogCms\Models\BlogPost;

trait CreatesContent
{
    protected function makeCategory(array $attributes = []): BlogCategory
    {
        return BlogCategory::create(array_merge([
            'title' => ['en' => 'Brewing'],
            'status' => 'active',
        ], $attributes));
    }

    protected function makePost(array $attributes = []): BlogPost
    {
        return BlogPost::create(array_merge([
            'blog_category_id' => $this->makeCategory()->id,
            'user_id' => $this->makeUser(),
            'title' => ['en' => 'Hello World'],
            'content' => ['en' => '<p>Body</p>'],
            'status' => BlogPost::STATUS_PUBLISHED,
            'published_at' => now()->subDay(),
        ], $attributes));
    }
}
