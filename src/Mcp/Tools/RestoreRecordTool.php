<?php

namespace BlogCms\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('restore_record')]
#[Description('Bring a record back from the trash (posts, categories, pages, hook templates, guest requests). list_records with trashed="only" shows what is in the trash.')]
class RestoreRecordTool extends BlogTool
{
    public function schema(JsonSchema $schema): array
    {
        $names = array_keys(array_filter($this->registry()->all(), fn ($def) => $def['soft_deletes']));

        return [
            'resource' => $schema->string()->enum($names)->required(),
            'id' => $schema->integer()->required(),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $def = $this->resource($request);
        $record = $this->records()->restore($def, $this->records()->find($def, $this->id($request)));

        return Response::structured([
            'restored' => true,
            'resource' => $def['name'],
            'id' => $record->getKey(),
        ]);
    }
}
