<?php

namespace BlogCms\Models\Concerns;

use BlogCms\Support\MediaConversions;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Cover image URLs that never point at a conversion file which wasn't generated.
 *
 * getFirstMediaUrl($collection, $conversion) returns the conversion URL even
 * when that file doesn't exist (e.g. a queued conversion without a queue
 * worker), which renders as a broken image. These helpers fall back to the
 * original upload instead. Use on any HasMedia model with cover collections.
 */
trait HasCoverImage
{
    /** URL of the cover (optionally a conversion of it), '' when there is no cover. */
    public function coverUrl(?string $conversion = null, string $collection = 'cover_desktop'): string
    {
        $media = $this->getFirstMedia($collection);

        if (! $media) {
            return '';
        }

        if ($conversion && $media->hasGeneratedConversion($conversion)) {
            return $media->getUrl($conversion);
        }

        return $media->getUrl();
    }

    /**
     * srcset of every generated cover conversion plus the original, for a
     * responsive <img>. '' when there is no cover.
     */
    public function coverSrcset(string $collection = 'cover_desktop'): string
    {
        $media = $this->getFirstMedia($collection);

        if (! $media) {
            return '';
        }

        $sources = [];
        foreach (MediaConversions::coverWidths() as $conversion => $width) {
            if ($width > 0 && $media->hasGeneratedConversion($conversion)) {
                $sources[] = $media->getUrl($conversion).' '.$width.'w';
            }
        }

        $sources[] = $media->getUrl().' '.$this->coverOriginalWidth($media).'w';

        return implode(', ', $sources);
    }

    /** Pixel width of the original upload (cached per media revision). */
    protected function coverOriginalWidth($media): int
    {
        $fallback = (int) config('blog-cms.media.cover_fallback_width', 1600);
        $stored = (int) ($media->getCustomProperty('width') ?? 0);
        if ($stored > 0) {
            return $stored;
        }

        return (int) Cache::rememberForever(
            "blog-cms:media-width:{$media->getKey()}:".($media->updated_at?->timestamp ?? 0),
            function () use ($media, $fallback) {
                try {
                    $path = $media->getPath();
                    $size = is_file($path) ? @getimagesize($path) : false;
                } catch (Throwable) {
                    $size = false; // remote disk without a local path
                }

                return (int) (($size[0] ?? 0) ?: $fallback);
            }
        );
    }
}
