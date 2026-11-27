<?php

namespace BlogCms\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_record')]
#[Description('Delete a record. Posts, categories, pages and hook templates go to the trash first (restore_record brings them back); force=true deletes for good, with their images. Deleting a post also deletes its FAQs, steps, citations, topics and hooks; a category that still has posts cannot be deleted for good. Always confirm with the user before calling.')]
#[IsDestructive]
class DeleteRecordTool extends BlogTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'resource' => $schema->string()->enum($this->resourceNames('delete'))->required(),
            'id' => $schema->integer()->required(),
            'force' => $schema->boolean()->description('Delete permanently instead of moving to the trash.'),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $def = $this->resource($request, 'delete');
        $force = (bool) $request->get('force', false);
        $record = $this->records()->find($def, $this->id($request), $force);
        $result = $this->records()->delete($def, $record, $force);

        return Response::structured([
            'deleted' => true,
            'resource' => $def['name'],
            'id' => $record->getKey(),
            'result' => $result,
        ]);
    }
}
