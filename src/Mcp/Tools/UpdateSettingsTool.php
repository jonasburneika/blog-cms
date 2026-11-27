<?php

namespace BlogCms\Mcp\Tools;

use BlogCms\Mcp\SettingsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update_settings')]
#[Description('Change site settings: site_name, site_description, homepage_meta_title, homepage_meta_description, blog_posts_per_page, social_media_links, locales, default_locale. Changing locales changes which languages the whole site serves — confirm with the user first.')]
#[IsIdempotent]
class UpdateSettingsTool extends BlogTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'values' => $schema->object()->description('Setting key => new value.')->required(),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $service = app(SettingsService::class);
        $changed = $service->update((array) $request->get('values', []));

        return Response::structured([
            'updated' => $changed,
            'settings' => $service->all()['settings'],
        ]);
    }
}
