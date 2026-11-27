<?php

namespace BlogCms\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('reorder_records')]
#[Description('Put records in a new order: sort_order becomes each id\'s position in ids. Use it for a post\'s FAQs, HowTo steps, citations or topics (ids of one post), links of one list, categories, pages, content blocks…')]
#[IsIdempotent]
class ReorderRecordsTool extends BlogTool
{
    public function schema(JsonSchema $schema): array
    {
        $names = array_keys(array_filter($this->registry()->all(), fn ($def) => $def['sortable'] && in_array('update', $def['operations'], true)));

        return [
            'resource' => $schema->string()->enum($names)->required(),
            'ids' => $schema->array()->items($schema->integer())->description('Ids in the new order, first first.')->required(),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $def = $this->resource($request, 'update');
        $ids = array_values(array_unique(array_map('intval', (array) $request->get('ids', []))));

        if ($ids === []) {
            return Response::error('ids is empty.');
        }

        return Response::structured([
            'reordered' => $this->records()->reorder($def, $ids),
            'resource' => $def['name'],
            'order' => $ids,
        ]);
    }
}
