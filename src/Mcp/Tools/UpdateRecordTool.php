<?php

namespace BlogCms\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update_record')]
#[Description('Change a record: only the fields in data change. Plain translatable values change only the given locale (default: site default) — so this is also how you add a translation, e.g. locale "lt" + {"title": "…", "content": "…"}. For a post, sending faqs / howto_steps / citations / topics / based_on REPLACES that whole list; to change one item use update_record on resource faq, howto_step, … instead. Publishing = status 1 (+ published_at). Say back the change and get a yes before calling.')]
#[IsIdempotent]
class UpdateRecordTool extends BlogTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'resource' => $schema->string()->enum($this->resourceNames('update'))->required(),
            'id' => $schema->integer()->required(),
            'data' => $schema->object()->description('Field => new value.')->required(),
            'locale' => $schema->string()->description('Locale for plain translatable values (default: site default).'),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $def = $this->resource($request, 'update');
        $locale = $request->get('locale');
        $record = $this->records()->find($def, $this->id($request), false);
        $record = $this->records()->update($def, $record, $this->data($request), $locale);
        $record->loadMissing($def['with']);

        return Response::structured([
            'updated' => true,
            'resource' => $def['name'],
            'id' => $record->getKey(),
            'data' => $this->records()->present($def, $record, $locale ? $this->records()->locale($locale) : null),
        ]);
    }
}
