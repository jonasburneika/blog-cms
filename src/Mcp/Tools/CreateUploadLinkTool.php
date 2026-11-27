<?php

namespace BlogCms\Mcp\Tools;

use BlogCms\Mcp\McpToolException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\URL;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_upload_link')]
#[Description('A link where the user uploads image files from their own device into a post, category or author collection — use it when the user has an image in the chat or on their computer (no public URL), instead of base64 or a local path such as /mnt/data/…. Give the user the link, say what it is for and that it works for 30 minutes; when they say they are done, call get_record to see the new images (and their urls, e.g. to place a "content" image in the post).')]
class CreateUploadLinkTool extends BlogTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'resource' => $schema->string()->enum(array_keys($this->registry()->withMedia()))->required(),
            'id' => $schema->integer()->description('Id of the post / category / author.')->required(),
            'collection' => $schema->string()->description('Media collection, e.g. cover_desktop, cover_mobile, gallery, content, avatar.')->required(),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $def = $this->resource($request);
        $collection = (string) $request->get('collection');
        $spec = $def['media'][$collection] ?? null;

        if ($spec === null || ! empty($spec['read_only'])) {
            $writable = array_keys(array_filter($def['media'], fn ($m) => empty($m['read_only'])));
            throw new McpToolException("{$def['name']} has no writable \"{$collection}\" collection. ".($writable ? 'Collections: '.implode(', ', $writable).'.' : 'Its images cannot be changed here.'));
        }

        $record = $this->records()->find($def, $this->id($request), false);
        $expires = now()->addMinutes(30);

        return Response::structured([
            'upload_url' => URL::temporarySignedRoute('blog-cms.mcp.upload', $expires, [
                'resource' => $def['name'],
                'id' => $record->getKey(),
                'collection' => $collection,
            ]),
            'expires_at' => $expires->toIso8601String(),
            'resource' => $def['name'],
            'id' => $record->getKey(),
            'collection' => $collection,
            'accepts' => ($spec['single'] ? 'one image (replaces the current one)' : 'one or more images').'; JPEG, PNG, GIF, WebP or AVIF up to '.round(config('blog-cms.media.max_image_bytes', 15 * 1024 * 1024) / 1048576).' MB each',
        ]);
    }
}
