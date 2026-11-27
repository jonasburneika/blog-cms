<?php

namespace BlogCms\Mcp\Tools;

use BlogCms\Mcp\Concerns\FindsOwnMedia;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_media')]
#[Description('Delete an image (file and all its sizes) by media_id from get_record / upload_media. An image still used in post content will then show as broken there, so remove the <img> from the content too. Confirm with the user first.')]
#[IsDestructive]
class DeleteMediaTool extends BlogTool
{
    use FindsOwnMedia;

    public function schema(JsonSchema $schema): array
    {
        return [
            'media_id' => $schema->integer()->required(),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        [$media, $resource] = $this->ownMedia($this->id($request, 'media_id'), write: true);
        $summary = $this->media()->present($media);
        $media->delete();

        return Response::structured([
            'deleted' => true,
            'resource' => $resource,
            'record_id' => $media->model_id,
            'media' => $summary,
        ]);
    }
}
