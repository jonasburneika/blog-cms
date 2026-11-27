<?php

namespace BlogCms\Tests\Feature;

use BlogCms\Models\BlogAuthorProfile;
use BlogCms\Models\BlogCategory;
use BlogCms\Models\BlogPost;
use BlogCms\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;

class MediaConversionsTest extends TestCase
{
    private function conversions(Model $model): array
    {
        $model->registerMediaConversions();

        return collect($model->mediaConversions)->keyBy(fn ($c) => $c->getName())->all();
    }

    public function test_cover_conversions_are_non_queued_by_default(): void
    {
        foreach ([new BlogPost, new BlogCategory] as $model) {
            $conversions = $this->conversions($model);
            $this->assertFalse($conversions['thumb']->shouldBeQueued(), get_class($model).' thumb');
            $this->assertFalse($conversions['preview']->shouldBeQueued(), get_class($model).' preview');
        }

        $this->assertFalse($this->conversions(new BlogAuthorProfile)['thumb']->shouldBeQueued());
    }

    public function test_queueing_can_be_turned_back_on(): void
    {
        config(['blog-cms.media.queue_conversions' => true, 'media-library.queue_conversions_by_default' => true]);

        $this->assertTrue($this->conversions(new BlogPost)['thumb']->shouldBeQueued());
        $this->assertTrue($this->conversions(new BlogCategory)['preview']->shouldBeQueued());
    }

    public function test_sizes_come_from_config(): void
    {
        config(['blog-cms.media.conversions.thumb' => ['width' => 320, 'height' => 240]]);

        $manipulations = $this->conversions(new BlogPost)['thumb']->getManipulations()->toArray();
        $this->assertSame([320], $manipulations['width'] ?? null);
        $this->assertSame([240], $manipulations['height'] ?? null);
    }
}
