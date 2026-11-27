<?php

namespace BlogCms\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_record')]
#[Description('Create a record. data holds the fields (describe_resource lists them). Translatable texts go in the given locale (default: site default), or send {"en": "…", "lt": "…"} for several. A post can carry its faqs, howto_steps, citations, topics and based_on in the same call. Slugs are generated from titles when not given. Posts are created as drafts (status 0) unless status is set. Add images afterwards with upload_media. Say back what will be created and get a yes before calling.')]
class CreateRecordTool extends BlogTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'resource' => $schema->string()->enum($this->resourceNames('create'))->required(),
            'data' => $schema->object()->description('Field => value.')->required(),
            'locale' => $schema->string()->description('Locale for plain translatable values (default: site default).'),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $def = $this->resource($request, 'create');
        $locale = $request->get('locale');
        $record = $this->records()->create($def, $this->data($request), $locale);
        $record->loadMissing($def['with']);

        return Response::structured([
            'created' => true,
            'resource' => $def['name'],
            'id' => $record->getKey(),
            'data' => $this->records()->present($def, $record, $locale ? $this->records()->locale($locale) : null),
        ]);
    }
}
