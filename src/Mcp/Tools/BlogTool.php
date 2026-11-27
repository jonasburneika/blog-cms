<?php

namespace BlogCms\Mcp\Tools;

use BlogCms\Mcp\MediaService;
use BlogCms\Mcp\McpToolException;
use BlogCms\Mcp\RecordService;
use BlogCms\Mcp\ResourceRegistry;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/**
 * Base for the blog tools: turns refusals and validation failures into tool
 * errors Claude can read and correct, instead of protocol errors.
 */
abstract class BlogTool extends Tool
{
    abstract protected function run(Request $request): Response|ResponseFactory;

    public function handle(Request $request): Response|ResponseFactory
    {
        try {
            return $this->run($request);
        } catch (ValidationException $e) {
            $lines = [];
            foreach ($e->errors() as $field => $messages) {
                $lines[] = "- {$field}: ".implode(' ', $messages);
            }

            return Response::error("Validation failed:\n".implode("\n", $lines));
        } catch (McpToolException $e) {
            return Response::error($e->getMessage());
        } catch (ModelNotFoundException $e) {
            return Response::error('Record not found.');
        } catch (QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) { // integrity constraint
                return Response::error('The database refused this: other records still depend on it, or it would duplicate one (e.g. a category that still has posts cannot be deleted for good — move or delete its posts first).');
            }

            throw $e;
        }
    }

    protected function registry(): ResourceRegistry
    {
        return app(ResourceRegistry::class);
    }

    protected function records(): RecordService
    {
        return app(RecordService::class);
    }

    protected function media(): MediaService
    {
        return app(MediaService::class);
    }

    /** @return array<string, mixed> */
    protected function resource(Request $request, ?string $operation = null): array
    {
        $name = (string) $request->get('resource', '');
        $def = $this->registry()->get($name);

        if ($operation && ! in_array($operation, $def['operations'], true)) {
            throw new McpToolException("{$name} does not support {$operation}. Allowed: ".implode(', ', $def['operations']).'.');
        }

        return $def;
    }

    protected function id(Request $request, string $key = 'id'): int
    {
        $id = $request->get($key);

        if (! is_numeric($id) || (int) $id < 1) {
            throw new McpToolException("{$key} must be a positive integer.");
        }

        return (int) $id;
    }

    /** @return array<string, mixed> */
    protected function data(Request $request): array
    {
        $data = $request->get('data', []);

        if (is_string($data)) {
            $decoded = json_decode($data, true);
            $data = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($data) || (array_is_list($data) && $data !== [])) {
            throw new McpToolException('data must be an object of field => value.');
        }

        return $data;
    }

    /** @return list<string> */
    protected function resourceNames(?string $operation = null): array
    {
        $names = [];
        foreach ($this->registry()->all() as $name => $def) {
            if (! $operation || in_array($operation, $def['operations'], true)) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
