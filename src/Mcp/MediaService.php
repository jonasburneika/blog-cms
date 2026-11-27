<?php

namespace BlogCms\Mcp;

use BlogCms\Support\ImageUrlGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Images on posts (covers, gallery, content), categories (covers) and authors
 * (avatar), added from a public URL or base64 data. Remote fetches go through
 * the same SSRF guard as content-image ingestion (public hosts only, no
 * redirects, size + type bounded). Only raster images are accepted — no SVG,
 * which could carry script.
 */
class MediaService
{
    protected const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
    ];

    /** @return list<array<string, mixed>> */
    public function list(HasMedia $model, ?string $collection = null): array
    {
        $media = $collection ? $model->getMedia($collection) : $model->media()->orderBy('collection_name')->orderBy('order_column')->get();

        return $media->map(fn (Media $m) => $this->present($m))->values()->all();
    }

    /** @return array<string, mixed> */
    public function present(Media $media): array
    {
        $conversions = [];
        foreach (array_keys($media->generated_conversions ?? []) as $name) {
            if ($media->hasGeneratedConversion($name)) {
                $conversions[$name] = $media->getFullUrl($name);
            }
        }

        return [
            'id' => $media->id,
            'collection' => $media->collection_name,
            'url' => $media->getFullUrl(),
            'file_name' => $media->file_name,
            'mime_type' => $media->mime_type,
            'size' => $media->size,
            'alt' => $media->getCustomProperty('alt'),
            'conversions' => $conversions,
            'order' => $media->order_column,
            'created_at' => $media->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array{single?: bool, read_only?: bool}  $spec
     */
    public function upload(HasMedia&Model $model, string $collection, array $spec, ?string $url, ?string $base64, ?string $fileName, ?string $alt, bool $replace): Media
    {
        if (! empty($spec['read_only'])) {
            throw new McpToolException("The {$collection} collection is read-only here.");
        }
        if (! $url === ! $base64) {
            throw new McpToolException('Send exactly one of url or base64.');
        }

        [$bytes, $mime, $source] = $url ? $this->fetch($url) : $this->decode($base64);

        return $this->store($model, $collection, $spec, $bytes, $mime, $source, $fileName, $alt, $replace);
    }

    /** Store an uploaded file (the upload-link page). */
    public function uploadFile(HasMedia&Model $model, string $collection, array $spec, \Illuminate\Http\UploadedFile $file, ?string $alt, bool $replace = false): Media
    {
        if (! empty($spec['read_only'])) {
            throw new McpToolException("The {$collection} collection is read-only here.");
        }

        $bytes = (string) file_get_contents($file->getRealPath());
        $this->checkSize($bytes);

        return $this->store($model, $collection, $spec, $bytes, $this->mime($bytes), null, $file->getClientOriginalName(), $alt, $replace);
    }

    protected function store(HasMedia&Model $model, string $collection, array $spec, string $bytes, string $mime, ?string $source, ?string $fileName, ?string $alt, bool $replace): Media
    {
        $extension = self::MIME_EXTENSIONS[$mime];
        $name = $fileName ? Str::slug(pathinfo($fileName, PATHINFO_FILENAME)) : '';
        $name = ($name !== '' ? $name : Str::random(16)).'.'.$extension;

        $tmp = tempnam(sys_get_temp_dir(), 'bcmcp');
        file_put_contents($tmp, $bytes);

        try {
            if ($replace && empty($spec['single'])) {
                $model->clearMediaCollection($collection);
            }

            $properties = array_filter(['alt' => $alt, 'source_url' => $source]);

            return $model->addMedia($tmp)
                ->usingFileName($name)
                ->usingName(pathinfo($name, PATHINFO_FILENAME))
                ->withCustomProperties($properties)
                ->toMediaCollection($collection);
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    public function updateAlt(Media $media, ?string $alt): Media
    {
        $alt === null || $alt === ''
            ? $media->forgetCustomProperty('alt')
            : $media->setCustomProperty('alt', $alt);
        $media->save();

        return $media;
    }

    /** @return array{0: string, 1: string, 2: string} bytes, mime, source url */
    protected function fetch(string $url): array
    {
        if ($reason = ImageUrlGuard::blockReason($url)) {
            throw new McpToolException("That URL cannot be fetched: {$reason}");
        }

        try {
            $response = Http::withOptions(['allow_redirects' => false])
                ->timeout((int) config('blog-cms.media.fetch_timeout', 15))
                ->accept('image/*')
                ->get($url);
        } catch (Throwable $e) {
            throw new McpToolException('Downloading the image failed: '.$e->getMessage());
        }

        if (! $response->ok()) {
            throw new McpToolException("Downloading the image failed: HTTP {$response->status()}".($response->redirect() ? ' (redirects are not followed — use the final URL)' : '').'.');
        }

        $bytes = $response->body();
        $this->checkSize($bytes);

        return [$bytes, $this->mime($bytes), $url];
    }

    /** @return array{0: string, 1: string, 2: null} */
    protected function decode(string $base64): array
    {
        if (str_starts_with($base64, 'data:')) {
            $base64 = substr($base64, strpos($base64, ',') + 1);
        }

        if (strlen($base64) > (int) ($this->maxBytes() * 1.4)) {
            throw new McpToolException('The image is larger than '.round($this->maxBytes() / 1048576).' MB.');
        }

        $bytes = base64_decode(preg_replace('/\s+/', '', $base64), true);
        if ($bytes === false || $bytes === '') {
            throw new McpToolException('base64 is not valid base64 data.');
        }
        $this->checkSize($bytes);

        return [$bytes, $this->mime($bytes), null];
    }

    /** The real type from the bytes, never the claimed one. */
    protected function mime(string $bytes): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';

        if (! isset(self::MIME_EXTENSIONS[$mime])) {
            throw new McpToolException("Unsupported image type \"{$mime}\". Allowed: ".implode(', ', array_keys(self::MIME_EXTENSIONS)).'.');
        }

        return $mime;
    }

    protected function checkSize(string $bytes): void
    {
        if ($bytes === '') {
            throw new McpToolException('The image is empty.');
        }
        if (strlen($bytes) > $this->maxBytes()) {
            throw new McpToolException('The image is larger than '.round($this->maxBytes() / 1048576).' MB.');
        }
    }

    protected function maxBytes(): int
    {
        return (int) config('blog-cms.media.max_image_bytes', 15 * 1024 * 1024);
    }
}
