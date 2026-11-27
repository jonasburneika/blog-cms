<?php

namespace BlogCms\Mcp\Concerns;

use BlogCms\Mcp\McpToolException;
use BlogCms\Mcp\ResourceRegistry;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Media lookup limited to the blog's own records: the media table is shared
 * with the host app, so an id that belongs to anything else is "not found".
 */
trait FindsOwnMedia
{
    /** @return array{0: Media, 1: string} media + owning resource name */
    protected function ownMedia(int $id, bool $write = false): array
    {
        $mediaClass = config('media-library.media_model', Media::class);
        $media = $mediaClass::find($id);
        $registry = app(ResourceRegistry::class);
        $owner = $media?->model;
        $resource = $owner ? $registry->nameFor($owner) : null;
        $spec = $resource ? ($registry->get($resource)['media'][$media->collection_name] ?? null) : null;

        if (! $media || $spec === null) {
            throw new McpToolException("No blog image with media_id {$id}.");
        }
        if ($write && ! empty($spec['read_only'])) {
            throw new McpToolException("Images in {$resource} \"{$media->collection_name}\" cannot be changed here.");
        }

        return [$media, $resource];
    }
}
