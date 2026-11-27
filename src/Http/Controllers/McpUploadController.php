<?php

namespace BlogCms\Http\Controllers;

use BlogCms\Mcp\MediaService;
use BlogCms\Mcp\McpToolException;
use BlogCms\Mcp\RecordService;
use BlogCms\Mcp\ResourceRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The page behind create_upload_link: a signed, 30-minute URL bound to one
 * record and media collection, where the user uploads images from their own
 * device (e.g. a photo attached in a Claude chat, which has no public URL).
 * The signature is the authorization — it was issued to a signed-in MCP
 * user — and it only ever allows adding images to that one collection.
 */
class McpUploadController extends Controller
{
    public function __construct(
        protected ResourceRegistry $registry,
        protected RecordService $records,
        protected MediaService $media,
    ) {}

    public function show(Request $request, string $resource, int $id, string $collection)
    {
        [$def, $record, $spec] = $this->target($resource, $id, $collection);

        return view('blog::mcp.upload', $this->viewData($request, $def, $record, $collection, $spec));
    }

    public function store(Request $request, string $resource, int $id, string $collection)
    {
        [$def, $record, $spec] = $this->target($resource, $id, $collection);
        $maxKb = (int) ceil(config('blog-cms.media.max_image_bytes', 15 * 1024 * 1024) / 1024);

        $request->validate([
            'images' => ['required', 'array', 'min:1', $spec['single'] ? 'max:1' : 'max:20'],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,gif,webp,avif', "max:{$maxKb}"],
            'alt' => ['nullable', 'string', 'max:255'],
        ]);

        $uploaded = [];
        try {
            foreach ($request->file('images') as $file) {
                $uploaded[] = $this->media->present($this->media->uploadFile($record, $collection, $spec, $file, $request->input('alt')));
            }
        } catch (McpToolException $e) {
            throw ValidationException::withMessages(['images' => $e->getMessage()]);
        }

        return view('blog::mcp.upload', ['uploaded' => $uploaded] + $this->viewData($request, $def, $record, $collection, $spec));
    }

    /** @return array{0: array<string, mixed>, 1: Model, 2: array<string, mixed>} */
    protected function target(string $resource, int $id, string $collection): array
    {
        abort_unless($this->registry->has($resource), 404);
        $def = $this->registry->get($resource);
        $spec = $def['media'][$collection] ?? null;
        abort_if($spec === null || ! empty($spec['read_only']), 404);

        try {
            $record = $this->records->find($def, $id, false);
        } catch (McpToolException) {
            abort(404);
        }

        return [$def, $record, $spec];
    }

    protected function viewData(Request $request, array $def, Model $record, string $collection, array $spec): array
    {
        $title = in_array('title', $def['translatable'], true)
            ? $record->getTranslation('title', app()->getLocale(), true)
            : ($record->display_name ?? $record->title ?? $record->name ?? '#'.$record->getKey());

        return [
            'action' => $request->fullUrl(),
            'label' => $def['name'],
            'recordTitle' => $title,
            'collection' => $collection,
            'description' => $spec['description'] ?? $collection,
            'single' => (bool) $spec['single'],
            'uploaded' => [],
        ];
    }
}
