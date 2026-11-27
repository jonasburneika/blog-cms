<?php

namespace BlogCms\Mcp\Tools;

use BlogCms\Models\BlogPost;
use BlogCms\Models\Setting;
use BlogCms\Support\LocaleManager;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('site_info')]
#[Description('Start here. The site this server manages (name, URL, locales), who you are connected as, every resource you can work on with what it supports and its media collections, and how many records each holds.')]
#[IsReadOnly]
class SiteInfoTool extends BlogTool
{
    protected function run(Request $request): Response|ResponseFactory
    {
        $resources = [];
        foreach ($this->registry()->all() as $name => $def) {
            $resources[$name] = [
                'label' => $def['label'],
                'operations' => array_values(array_merge($def['operations'], $def['soft_deletes'] ? ['restore'] : [], $def['sortable'] ? ['reorder'] : [])),
                'parent' => $def['parent'] ?? null,
                'media_collections' => array_keys($def['media']),
                'count' => (new $def['model'])->newQuery()->count(),
            ];
        }

        $user = $request->user();

        return Response::structured([
            'site' => [
                'name' => Setting::get('site_name') ?: config('app.name'),
                'url' => url('/'),
                'admin_url' => url('/'.trim((string) config('blog-cms.admin.path', 'admin'), '/')),
                'locales' => LocaleManager::all(),
                'default_locale' => LocaleManager::default(),
            ],
            'connected_as' => $user ? ['id' => $user->getAuthIdentifier(), 'name' => $user->name ?? null, 'email' => $user->email ?? null] : 'local (stdio)',
            'post_statuses' => BlogPost::STATUSES,
            'resources' => $resources,
        ]);
    }
}
