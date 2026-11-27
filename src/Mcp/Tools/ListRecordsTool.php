<?php

namespace BlogCms\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_records')]
#[Description('List or search records of a resource, paginated. Texts are shown in one locale (default: the site default). Long fields such as post content are left out — use get_record for a full record. Children are listed by their parent, e.g. resource=faq with filters {"blog_post_id": 12}.')]
#[IsReadOnly]
class ListRecordsTool extends BlogTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'resource' => $schema->string()->enum($this->resourceNames('list'))->required(),
            'search' => $schema->string()->description('Text to look for in the resource\'s search fields (any locale).'),
            'filters' => $schema->object()->description('Exact-match filters, e.g. {"status": 1, "blog_category_id": 3}. A list matches any of its values; null matches empty. describe_resource lists the filterable fields.'),
            'locale' => $schema->string()->description('Locale to show texts in.'),
            'sort' => $schema->string()->description('Field to sort by; prefix with - for descending, e.g. "-published_at".'),
            'trashed' => $schema->string()->enum(['with', 'only'])->description('Include ("with") or show only ("only") records in the trash (soft-deleted resources).'),
            'page' => $schema->integer()->description('Page number, from 1.'),
            'per_page' => $schema->integer()->description('Records per page (default 20, max '.config('blog-cms.mcp.max_per_page', 100).').'),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $def = $this->resource($request, 'list');

        return Response::structured($this->records()->list($def, $request->all()));
    }
}
