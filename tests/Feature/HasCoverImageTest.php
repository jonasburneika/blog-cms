<?php

namespace BlogCms\Tests\Feature;

use BlogCms\Tests\Feature\Concerns\CreatesContent;
use BlogCms\Tests\TestCase;

class HasCoverImageTest extends TestCase
{
    use CreatesContent;

    private function jpeg(int $width = 1200, int $height = 900): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cover').'.jpg';
        $img = imagecreatetruecolor($width, $height);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 120, 40));
        imagejpeg($img, $path);
        imagedestroy($img);

        return $path;
    }

    public function test_no_cover_returns_empty_strings(): void
    {
        $post = $this->makePost();

        $this->assertSame('', $post->coverUrl('preview'));
        $this->assertSame('', $post->coverSrcset());
    }

    public function test_conversions_are_generated_synchronously_and_used(): void
    {
        $post = $this->makePost();
        $media = $post->addMedia($this->jpeg())->toMediaCollection('cover_desktop');

        $this->assertTrue($media->fresh()->hasGeneratedConversion('preview'));
        $this->assertStringContainsString('-preview.jpg', $post->fresh()->coverUrl('preview'));

        $srcset = $post->fresh()->coverSrcset();
        $this->assertStringContainsString('-thumb.jpg 400w', $srcset);
        $this->assertStringContainsString('-preview.jpg 800w', $srcset);
        $this->assertStringEndsWith('.jpg 1200w', $srcset);
    }

    public function test_missing_conversion_falls_back_to_the_original(): void
    {
        $category = $this->makeCategory();
        $media = $category->addMedia($this->jpeg())->toMediaCollection('cover_desktop');
        $media->markAsConversionNotGenerated('preview');
        $media->markAsConversionNotGenerated('thumb');
        $media->save();

        $fresh = $category->fresh();
        $this->assertSame($media->getUrl(), $fresh->coverUrl('preview'));
        $this->assertSame($media->getUrl().' 1200w', $fresh->coverSrcset());
    }
}
