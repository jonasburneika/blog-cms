<?php

namespace BlogCms\Mcp\Tools;

use BlogCms\Mcp\Concerns\FindsOwnMedia;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update_media')]
#[Description('Change an image\'s alt text. The media_id comes from get_record (media list) or upload_media. To swap the image itself, upload a new one (and delete_media the old one if it is not a single-image collection).')]
#[IsIdempotent]
class UpdateMediaTool extends BlogTool
{
    use FindsOwnMedia;

    public function schema(JsonSchema $schema): array
    {
        return [
            'media_id' => $schema->integer()->required(),
            'alt' => $schema->string()->description('New alt text; empty removes it.')->required(),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        [$media] = $this->ownMedia($this->id($request, 'media_id'), write: true);

        return Response::structured([
            'updated' => true,
            'media' => $this->media()->present($this->media()->updateAlt($media, (string) $request->get('alt', ''))),
        ]);
    }
}
