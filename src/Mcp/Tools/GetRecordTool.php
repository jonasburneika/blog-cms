<?php

namespace BlogCms\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_record')]
#[Description('One full record by id, with its media (images and their ids) and child records — for a post: faqs, howto_steps, citations, topics, based_on and hooks. Without locale, translatable fields come back as {locale: value}; with locale, as plain values in that locale. Also finds records in the trash.')]
#[IsReadOnly]
class GetRecordTool extends BlogTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'resource' => $schema->string()->enum($this->resourceNames('get'))->required(),
            'id' => $schema->integer()->required(),
            'locale' => $schema->string()->description('Show texts in this locale only.'),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $def = $this->resource($request, 'get');
        $locale = $request->get('locale') ? $this->records()->locale($request->get('locale')) : null;
        $record = $this->records()->find($def, $this->id($request));
        $record->loadMissing($def['with']);

        return Response::structured([
            'resource' => $def['name'],
            'data' => $this->records()->present($def, $record, $locale),
        ]);
    }
}
