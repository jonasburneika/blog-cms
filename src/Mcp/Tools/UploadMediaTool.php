<?php

namespace BlogCms\Mcp\Tools;

use BlogCms\Mcp\McpToolException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('upload_media')]
#[Description('Add an image to a post (cover_desktop, cover_mobile, gallery, content), category (cover_desktop, cover_mobile) or author (avatar), from a public image URL or base64 data (JPEG, PNG, GIF, WebP, AVIF). Cover and avatar collections hold one image, so a new one replaces the old. For an image inside the article, upload to "content" and put the returned url in an <img> in the post content (or in a HowTo step\'s image). Give alt text when you can.')]
class UploadMediaTool extends BlogTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'resource' => $schema->string()->enum(array_keys($this->registry()->withMedia()))->required(),
            'id' => $schema->integer()->description('Id of the post / category / author.')->required(),
            'collection' => $schema->string()->description('Media collection, e.g. cover_desktop, cover_mobile, gallery, content, avatar.')->required(),
            'url' => $schema->string()->description('Public http(s) URL of the image (redirects are not followed). Use this or base64.'),
            'base64' => $schema->string()->description('Image bytes as base64 or a data: URI. Use this or url.'),
            'file_name' => $schema->string()->description('File name to store it under (extension is set from the real type).'),
            'alt' => $schema->string()->description('Alt text.'),
            'replace' => $schema->boolean()->description('Remove the images already in this collection first (gallery/content).'),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $def = $this->resource($request);
        $collection = (string) $request->get('collection');

        if (! isset($def['media'][$collection])) {
            throw new McpToolException("{$def['name']} has no \"{$collection}\" collection. Collections: ".implode(', ', array_keys($def['media'])).'.');
        }

        $record = $this->records()->find($def, $this->id($request), false);
        $media = $this->media()->upload(
            $record,
            $collection,
            $def['media'][$collection],
            $request->get('url') ?: null,
            $request->get('base64') ?: null,
            $request->get('file_name') ?: null,
            $request->get('alt') ?: null,
            (bool) $request->get('replace', false),
        );

        return Response::structured([
            'uploaded' => true,
            'resource' => $def['name'],
            'id' => $record->getKey(),
            'media' => $this->media()->present($media),
        ]);
    }
}
