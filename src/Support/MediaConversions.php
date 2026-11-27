<?php

namespace BlogCms\Support;

use Spatie\MediaLibrary\Conversions\Conversion;

/**
 * Shared settings for the package's cover/preview image conversions.
 *
 * Conversions are generated synchronously by default (nonQueued): a queued
 * conversion on a host without a running queue worker never gets generated,
 * and getFirstMediaUrl($collection, $conversion) then points at a 404. Set
 * config('blog-cms.media.queue_conversions') to true to hand them to the
 * queue (MediaLibrary's own queue_conversions_by_default then applies).
 */
class MediaConversions
{
    public static function queued(): bool
    {
        return (bool) config('blog-cms.media.queue_conversions', false);
    }

    /** Make the conversion synchronous unless queueing is enabled. */
    public static function apply(Conversion $conversion): Conversion
    {
        return static::queued() ? $conversion : $conversion->nonQueued();
    }

    /** [width, height] for a named conversion from config('blog-cms.media.conversions'). */
    public static function size(string $name, int $width, int $height): array
    {
        $config = (array) config('blog-cms.media.conversions.'.$name, []);

        return [(int) ($config['width'] ?? $width), (int) ($config['height'] ?? $height)];
    }

    /** name → width of the cover conversions, for srcset building. */
    public static function coverWidths(): array
    {
        $widths = [];
        foreach (['thumb' => 400, 'preview' => 800] as $name => $default) {
            $widths[$name] = static::size($name, $default, 0)[0];
        }

        return $widths;
    }
}
