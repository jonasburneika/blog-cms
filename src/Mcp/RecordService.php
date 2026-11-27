<?php

namespace BlogCms\Mcp;

use BlogCms\Support\LocaleManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Spatie\MediaLibrary\HasMedia;

/**
 * Generic create/read/update/delete over the resources in ResourceRegistry.
 *
 * Translatable fields accept either a plain value (stored under the request's
 * locale, other locales untouched) or a {locale: value} map to write several
 * locales at once; null/"" removes that locale's value. Writes go through
 * Eloquent, so the package's observers (slugs, TOC, URL history, content
 * image ingestion, redirect cleanup) run exactly as they do from /admin.
 */
class RecordService
{
    public function __construct(
        protected ResourceRegistry $registry,
        protected MediaService $media,
    ) {}

    // ─── Read ─────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function list(array $def, array $args): array
    {
        $locale = $this->locale($args['locale'] ?? null);
        $query = $this->query($def, $args['trashed'] ?? null)->with($def['with']);

        foreach ((array) ($args['filters'] ?? []) as $field => $value) {
            if (! in_array($field, $def['filters'], true)) {
                throw new McpToolException("Cannot filter {$def['name']} by \"{$field}\". Filters: ".($def['filters'] ? implode(', ', $def['filters']) : 'none').'.');
            }
            match (true) {
                $value === null => $query->whereNull($field),
                is_array($value) => $query->whereIn($field, $value),
                is_bool($value) => $query->where($field, $value ? 1 : 0),
                default => $query->where($field, $value),
            };
        }

        if (($search = trim((string) ($args['search'] ?? ''))) !== '' && $def['search']) {
            $query->where(function (Builder $q) use ($def, $search) {
                foreach ($def['search'] as $field) {
                    if (in_array($field, $def['translatable'], true)) {
                        foreach (LocaleManager::all() as $loc) {
                            $q->orWhereLike("{$field}->{$loc}", "%{$search}%");
                        }
                    } else {
                        $q->orWhereLike($field, "%{$search}%");
                    }
                }
            });
        }

        [$sortField, $direction] = $this->sort($def, $args['sort'] ?? null);
        $query->orderBy($sortField, $direction)->orderBy($query->getModel()->getKeyName());

        $max = (int) config('blog-cms.mcp.max_per_page', 100);
        $perPage = max(1, min($max, (int) ($args['per_page'] ?? 20)));
        $page = max(1, (int) ($args['page'] ?? 1));
        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'resource' => $def['name'],
            'locale' => $locale,
            'data' => $paginator->getCollection()->map(fn (Model $m) => $this->present($def, $m, $locale, true))->all(),
            'meta' => [
                'total' => $paginator->total(),
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    public function find(array $def, int|string $id, bool $withTrashed = true): Model
    {
        $record = $this->query($def, $withTrashed ? 'with' : null)->find($id);

        if (! $record) {
            throw new McpToolException("No {$def['name']} with id {$id}.");
        }

        return $record;
    }

    /**
     * One record as Claude sees it. In list mode heavy fields are left out and
     * translatable fields are flattened to one locale; otherwise translatable
     * fields are flattened only when a locale is asked for, else returned as
     * {locale: value} maps.
     *
     * @return array<string, mixed>
     */
    public function present(array $def, Model $record, ?string $locale = null, bool $list = false): array
    {
        $flatLocale = $list ? ($locale ?? LocaleManager::default()) : $locale;
        $attributes = $record->attributesToArray();
        $data = [];

        foreach (array_keys($record->getAttributes()) as $attr) {
            if (in_array($attr, $def['hidden'], true) || ($list && in_array($attr, $def['list_exclude'], true))) {
                continue;
            }

            $data[$attr] = in_array($attr, $def['translatable'], true)
                ? ($flatLocale ? $record->getTranslation($attr, $flatLocale, false) : $record->getTranslations($attr))
                : ($attributes[$attr] ?? null);
        }

        foreach ($record->getRelations() as $relation => $related) {
            if ($related instanceof Model) {
                $data[$relation] = $this->compact($related, $locale);
            }
        }

        if (isset($def['present'])) {
            $data = array_merge($data, ($def['present'])($record, $locale ?? LocaleManager::default()));
        }

        if (! $list) {
            if ($def['media'] && $record instanceof HasMedia) {
                $data['media'] = $this->media->list($record);
            }

            foreach ($def['children'] ?? [] as $key => [$relation, $childName]) {
                $childDef = $this->registry->get($childName);
                $data[$key] = $record->{$relation}()->get()
                    ->map(fn (Model $child) => $this->present($childDef, $child, $locale, true))->all();
            }
        }

        return $data;
    }

    // ─── Write ────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $data */
    public function create(array $def, array $data, ?string $locale = null): Model
    {
        $this->allow($def, 'create');

        foreach ($def['fields'] as $name => $field) {
            if (! array_key_exists($name, $data) && array_key_exists('default', $field)) {
                $data[$name] = $field['default'];
            }
        }
        foreach (isset($def['defaults']) ? ($def['defaults'])() : [] as $name => $value) {
            if (! array_key_exists($name, $data) && $value !== null) {
                $data[$name] = $value;
            }
        }

        return $this->save($def, new $def['model'], $data, $this->locale($locale), true);
    }

    /** @param  array<string, mixed>  $data */
    public function update(array $def, Model $record, array $data, ?string $locale = null): Model
    {
        $this->allow($def, 'update');

        if ($data === []) {
            throw new McpToolException('Nothing to update: data is empty.');
        }

        return $this->save($def, $record, $data, $this->locale($locale), false);
    }

    public function delete(array $def, Model $record, bool $force = false): string
    {
        $this->allow($def, 'delete');

        if ($force && $def['soft_deletes']) {
            $record->forceDelete();

            return 'permanently deleted';
        }

        if ($def['soft_deletes'] && $record->trashed()) {
            throw new McpToolException("This {$def['name']} is already in the trash. Pass force=true to delete it permanently, or restore_record to bring it back.");
        }

        $record->delete();

        return $def['soft_deletes'] ? 'moved to trash (restore_record can bring it back)' : 'deleted';
    }

    public function restore(array $def, Model $record): Model
    {
        if (! $def['soft_deletes']) {
            throw new McpToolException("{$def['name']} records are not soft-deleted, so there is nothing to restore.");
        }
        if (! $record->trashed()) {
            throw new McpToolException("This {$def['name']} is not in the trash.");
        }

        $record->restore();

        return $record;
    }

    /**
     * Set sort_order to the position of each id in $ids (0, 1, 2, …).
     *
     * @param  list<int>  $ids
     */
    public function reorder(array $def, array $ids): int
    {
        if (! $def['sortable']) {
            throw new McpToolException("{$def['name']} has no sort_order.");
        }

        $model = new $def['model'];
        $found = $model->newQuery()->whereKey($ids)->pluck($model->getKeyName())->map(fn ($id) => (int) $id)->all();
        if ($missing = array_diff(array_map('intval', $ids), $found)) {
            throw new McpToolException("No {$def['name']} with id ".implode(', ', $missing).'.');
        }

        if (! empty($def['parent'])) {
            $parents = $model->newQuery()->whereKey($ids)->distinct()->pluck($def['parent']);
            if ($parents->count() > 1) {
                throw new McpToolException("Reorder one parent at a time: these ids belong to different {$def['parent']} values.");
            }
        }

        DB::transaction(function () use ($model, $ids) {
            foreach (array_values($ids) as $position => $id) {
                $model->newQuery()->whereKey($id)->update(['sort_order' => $position]);
            }
        });

        return count($ids);
    }

    // ─── Internals ────────────────────────────────────────────────

    protected function save(array $def, Model $record, array $data, string $locale, bool $creating): Model
    {
        $data = $this->normalize($def, $data, $locale, $creating);
        $this->validate($def, $record, $data, $creating);

        return DB::transaction(function () use ($def, $record, $data, $locale, $creating) {
            foreach ($data as $name => $value) {
                $field = $def['fields'][$name] ?? null;
                if (! $field || ! empty($field['virtual'])) {
                    continue;
                }

                if (in_array($name, $def['translatable'], true)) {
                    foreach ($value as $loc => $text) {
                        if ($text === null || $text === '') {
                            $record->forgetTranslation($name, $loc);
                        } else {
                            if ($name === 'slug' && method_exists($record, 'uniqueSlugFor')) {
                                $text = $record->uniqueSlugFor($text, $loc);
                            }
                            $record->setTranslation($name, $loc, $text);
                        }
                    }
                } else {
                    $record->{$name} = $value;
                }
            }

            if (isset($def['apply'])) {
                ($def['apply'])($record, $data, $creating, $locale);
            }

            LocaleManager::withLocale($locale, fn () => $record->save());

            foreach ($def['nested'] as $key => [$relation, $childName]) {
                if (! array_key_exists($key, $data)) {
                    continue;
                }
                $record->{$relation}()->delete();
                foreach (array_values($data[$key] ?? []) as $position => $child) {
                    $child['sort_order'] ??= $position;
                    $record->{$relation}()->create($child);
                }
            }

            if (isset($def['after'])) {
                ($def['after'])($record, $data, $creating);
            }

            return $record->refresh();
        });
    }

    /** Reject unknown keys; translatable values → {locale: value} maps. */
    protected function normalize(array $def, array $data, string $locale, bool $creating): array
    {
        $unknown = array_diff(array_keys($data), array_keys($def['fields']));
        if ($unknown) {
            throw new McpToolException(sprintf(
                'Unknown field(s) for %s: %s. Writable fields: %s. (describe_resource shows them all.)',
                $def['name'], implode(', ', $unknown), implode(', ', array_keys($def['fields'])) ?: 'none',
            ));
        }

        foreach ($data as $name => $value) {
            if (! $creating && ! empty($def['fields'][$name]['create_only'])) {
                throw new McpToolException("{$name} can only be set when the {$def['name']} is created.");
            }

            if (in_array($name, $def['translatable'], true)) {
                if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                    $bad = array_diff(array_keys($value), LocaleManager::all());
                    if ($bad) {
                        throw new McpToolException("{$name}: locale(s) ".implode(', ', $bad).' are not enabled. Enabled: '.implode(', ', LocaleManager::all()).'.');
                    }
                    continue;
                }
                $data[$name] = [$locale => $value];
            }
        }

        foreach ($def['nested'] as $key => [, $childName]) {
            if ($childName === 'based_on' && is_array($data[$key] ?? null)) {
                $data[$key] = array_map(fn ($item) => is_string($item) ? ['url' => $item] : $item, $data[$key]);
            }
        }

        return $data;
    }

    protected function validate(array $def, ?Model $record, array $data, bool $creating): void
    {
        $rules = [];

        foreach ($def['fields'] as $name => $field) {
            if (! $creating && ! array_key_exists($name, $data)) {
                continue;
            }

            $presence = ! empty($field['required'])
                ? ($creating ? ['required'] : ['sometimes', 'required'])
                : ['nullable'];
            $typeRules = $this->fieldRules($field, $creating ? null : $record);

            if (in_array($name, $def['translatable'], true)) {
                $rules[$name] = [...$presence, 'array'];
                $rules[$name.'.*'] = [! empty($field['required']) && $creating ? 'required' : 'nullable', ...$typeRules];
            } else {
                $rules[$name] = [...$presence, ...$typeRules];
            }
        }

        foreach ($def['nested'] as $key => [, $childName]) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $childDef = $this->registry->get($childName);
            foreach ($childDef['fields'] as $name => $field) {
                if ($name === ($childDef['parent'] ?? null)) {
                    continue;
                }
                $rules["{$key}.*.{$name}"] = [! empty($field['required']) ? 'required' : 'nullable', ...$this->fieldRules($field, null)];
            }
            $rules["{$key}.*"] = ['array:'.implode(',', array_diff(array_keys($childDef['fields']), [$childDef['parent'] ?? '']))];
        }

        foreach ($def['extra_rules'] ?? [] as $key => $extra) {
            if ($creating || Arr::has($data, strtok($key, '.'))) {
                $rules[$key] = $extra;
            }
        }

        Validator::make($data, $rules, $def['messages'] ?? [])->validate();
    }

    /** @return list<mixed> */
    protected function fieldRules(array $field, ?Model $record): array
    {
        $type = match ($field['type']) {
            'integer' => ['integer'],
            'boolean' => ['boolean'],
            'datetime' => ['date'],
            'array', 'object' => ['array'],
            default => ['string'],
        };

        $extra = $field['rules'] ?? [];
        if ($extra instanceof \Closure) {
            $extra = $extra($record);
        }

        $enum = isset($field['enum']) ? ['in:'.implode(',', $field['enum'])] : [];

        return [...$type, ...$enum, ...(array) $extra];
    }

    protected function query(array $def, ?string $trashed): Builder
    {
        $query = (new $def['model'])->newQuery();

        if ($def['soft_deletes']) {
            match ($trashed) {
                'with' => $query->withTrashed(),
                'only' => $query->onlyTrashed(),
                default => null,
            };
        }

        return $query;
    }

    /** @return array{0: string, 1: string} */
    protected function sort(array $def, ?string $sort): array
    {
        if (! $sort) {
            return [$def['order'][0] ?? 'id', $def['order'][1] ?? 'asc'];
        }

        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $field = ltrim($sort, '-');
        $allowed = ['id', 'created_at', 'updated_at'];
        foreach ($def['fields'] as $name => $spec) {
            if (empty($spec['virtual']) && ! in_array($name, $def['translatable'], true) && ! in_array($spec['type'], ['array', 'object'], true)) {
                $allowed[] = $name;
            }
        }
        $allowed = [...$allowed, ...$def['filters']];
        if ($def['name'] === 'post') {
            $allowed[] = 'views_count';
            $allowed[] = 'likes_count';
        }

        if (! in_array($field, $allowed, true)) {
            throw new McpToolException("Cannot sort {$def['name']} by \"{$field}\". Sortable: ".implode(', ', array_unique($allowed)).'.');
        }

        return [$field, $direction];
    }

    protected function allow(array $def, string $operation): void
    {
        if (! in_array($operation, $def['operations'], true)) {
            throw new McpToolException("{$def['name']} does not support {$operation}. Allowed: ".implode(', ', $def['operations']).'.');
        }
    }

    public function locale(?string $locale): string
    {
        if ($locale === null || $locale === '') {
            return LocaleManager::default();
        }
        if (! LocaleManager::isEnabled($locale)) {
            throw new McpToolException("Locale \"{$locale}\" is not enabled. Enabled: ".implode(', ', LocaleManager::all()).'.');
        }

        return $locale;
    }

    /** Small summary of an eager-loaded related model. */
    protected function compact(Model $related, ?string $locale): array
    {
        $out = ['id' => $related->getKey()];
        $translatable = property_exists($related, 'translatable') ? (array) $related->translatable : [];

        foreach (Arr::except($related->getAttributes(), [$related->getKeyName()]) as $attr => $_) {
            $out[$attr] = in_array($attr, $translatable, true)
                ? $related->getTranslation($attr, $locale ?? LocaleManager::default(), true)
                : $related->getAttributeValue($attr);
        }

        return $out;
    }
}
