<?php

namespace BlogCms\Mcp\Tools;

use BlogCms\Mcp\SettingsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_settings')]
#[Description('Site settings (site name, homepage meta, social links, languages, …) and which of them update_settings can change. Secrets such as API keys are never shown.')]
#[IsReadOnly]
class GetSettingsTool extends BlogTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'group' => $schema->string()->description('Only this group, e.g. general, languages.'),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        return Response::structured(app(SettingsService::class)->all($request->get('group') ?: null));
    }
}
