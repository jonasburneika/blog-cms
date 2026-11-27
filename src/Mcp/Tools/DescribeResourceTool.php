<?php

namespace BlogCms\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('describe_resource')]
#[Description('The fields of one resource: type, whether required on create, allowed values, whether translatable (per locale), and notes. Also its filters, search fields, media collections and child records. Call it before creating or updating a resource you have not used yet.')]
#[IsReadOnly]
class DescribeResourceTool extends BlogTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'resource' => $schema->string()->enum($this->resourceNames())->required(),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $def = $this->resource($request);

        $fields = [];
        foreach ($def['fields'] as $name => $field) {
            $fields[$name] = array_filter([
                'type' => $field['type'],
                'required_on_create' => ! empty($field['required']) && ! array_key_exists('default', $field),
                'translatable' => in_array($name, $def['translatable'], true),
                'enum' => $field['enum'] ?? null,
                'default' => $field['default'] ?? null,
                'create_only' => ! empty($field['create_only']),
                'max_length' => $this->maxLength($field),
                'description' => $field['description'] ?? null,
            ], fn ($v) => $v !== null && $v !== false);
        }

        return Response::structured([
            'resource' => $def['name'],
            'label' => $def['label'],
            'operations' => $def['operations'],
            'soft_deletes' => $def['soft_deletes'],
            'parent_field' => $def['parent'] ?? null,
            'fields' => $fields,
            'filters' => $def['filters'],
            'search_fields' => $def['search'],
            'media_collections' => array_map(fn ($m) => ($m['single'] ? 'single image' : 'many images').' — '.$m['description'], $def['media']),
            'children_in_get_record' => array_map(fn ($c) => $c[1], $def['children'] ?? []),
            'translatable_input' => $def['translatable']
                ? 'Send a plain value to write it in the call\'s locale (other locales untouched), or {"en": "…", "lt": "…"} to write several locales. null or "" removes that locale\'s value.'
                : null,
        ]);
    }

    protected function maxLength(array $field): ?int
    {
        foreach (is_array($field['rules'] ?? null) ? $field['rules'] : [] as $rule) {
            if (is_string($rule) && str_starts_with($rule, 'max:') && in_array($field['type'], ['string', 'text', 'html'], true)) {
                return (int) substr($rule, 4);
            }
        }

        return null;
    }
}
