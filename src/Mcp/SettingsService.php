<?php

namespace BlogCms\Mcp;

use BlogCms\Models\Setting;
use BlogCms\Support\LocaleManager;
use Illuminate\Support\Facades\Validator;

/**
 * Site settings Claude may read and change. Secrets (API keys, tokens,
 * service-account credentials — every `encrypted` setting) are never returned
 * and cannot be written here; they stay in /admin → Settings.
 */
class SettingsService
{
    /** key => [group, type, rules, description] */
    public const WRITABLE = [
        'site_name' => ['general', 'string', ['nullable', 'string', 'max:255'], 'Site name (titles, schema.org publisher, RSS).'],
        'site_description' => ['general', 'string', ['nullable', 'string', 'max:500'], 'Site description.'],
        'homepage_meta_title' => ['general', 'string', ['nullable', 'string', 'max:70'], 'Homepage <title>.'],
        'homepage_meta_description' => ['general', 'string', ['nullable', 'string', 'max:200'], 'Homepage meta description.'],
        'blog_posts_per_page' => ['general', 'string', ['nullable', 'integer', 'min:1', 'max:100'], 'Posts per listing page.'],
        'social_media_links' => ['general', 'json', ['nullable', 'array'], 'Site social profiles: [{"label": "Facebook", "url": "https://…"}].'],
        'locales' => ['languages', 'json', ['array', 'min:1'], 'Enabled content locales, e.g. ["en", "lt"].'],
        'default_locale' => ['languages', 'string', ['string', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'], 'Default locale; must be one of locales.'],
    ];

    /** @return array<string, mixed> */
    public function all(?string $group = null): array
    {
        $rows = Setting::query()->when($group, fn ($q) => $q->where('group', $group))->orderBy('group')->orderBy('key')->get();

        $out = [];
        foreach ($rows as $row) {
            $secret = $row->type === 'encrypted' || $this->looksSecret($row->key);
            $out[$row->group][$row->key] = $secret
                ? ($row->value ? '(set — secret, manage it in /admin)' : '(not set)')
                : Setting::get($row->key);
        }

        return [
            'settings' => $out,
            'writable' => array_map(fn ($spec) => $spec[3], self::WRITABLE),
            'locales' => ['enabled' => LocaleManager::all(), 'default' => LocaleManager::default()],
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<string> keys changed
     */
    public function update(array $values): array
    {
        if ($values === []) {
            throw new McpToolException('values is empty.');
        }

        $unknown = array_diff(array_keys($values), array_keys(self::WRITABLE));
        if ($unknown) {
            throw new McpToolException('These settings cannot be changed here: '.implode(', ', $unknown).'. Writable: '.implode(', ', array_keys(self::WRITABLE)).'.');
        }

        $rules = array_map(fn ($spec) => $spec[2], array_intersect_key(self::WRITABLE, $values));
        if (array_key_exists('social_media_links', $values)) {
            $rules['social_media_links.*.label'] = ['nullable', 'string', 'max:100'];
            $rules['social_media_links.*.url'] = ['required', 'url', 'max:2048'];
        }
        if (isset($values['locales'])) {
            $rules['locales.*'] = ['string', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'];
        }
        Validator::make($values, $rules)->validate();

        $locales = $values['locales'] ?? LocaleManager::all();
        $default = $values['default_locale'] ?? LocaleManager::default();
        if ((isset($values['locales']) || isset($values['default_locale'])) && ! in_array($default, $locales, true)) {
            throw new McpToolException("default_locale \"{$default}\" must be one of the enabled locales: ".implode(', ', $locales).'.');
        }

        foreach ($values as $key => $value) {
            [$group, $type] = self::WRITABLE[$key];
            if ($key === 'locales') {
                $value = array_values(array_unique($value));
            }
            Setting::set($key, $value, $group, $type);
        }

        LocaleManager::flush();

        return array_keys($values);
    }

    protected function looksSecret(string $key): bool
    {
        return (bool) preg_match('/(api_key|token|secret|password|credentials)/i', $key);
    }
}
