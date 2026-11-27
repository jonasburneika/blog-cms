<?php

namespace BlogCms\Mcp\Servers;

use BlogCms\Mcp\Tools;
use BlogCms\Models\Setting;
use BlogCms\Support\LocaleManager;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Contracts\Transport;
use Throwable;

/**
 * The blog of the app this package is installed in, as Claude sees it. Name
 * and instructions come from that app (site name, URL, locales), so every
 * project shows up in Claude as its own connector.
 */
class BlogServer extends Server
{
    protected string $version = '1.0.0';

    protected array $tools = [
        Tools\SiteInfoTool::class,
        Tools\DescribeResourceTool::class,
        Tools\ListRecordsTool::class,
        Tools\GetRecordTool::class,
        Tools\CreateRecordTool::class,
        Tools\UpdateRecordTool::class,
        Tools\DeleteRecordTool::class,
        Tools\RestoreRecordTool::class,
        Tools\ReorderRecordsTool::class,
        Tools\UploadMediaTool::class,
        Tools\CreateUploadLinkTool::class,
        Tools\UpdateMediaTool::class,
        Tools\DeleteMediaTool::class,
        Tools\GetSettingsTool::class,
        Tools\UpdateSettingsTool::class,
    ];

    public int $maxPaginationLength = 50;

    public int $defaultPaginationLength = 50;

    public function __construct(Transport $transport)
    {
        parent::__construct($transport);

        $site = static::siteName();
        $this->name = config('blog-cms.mcp.name') ?: $site.' Blog';
        $this->instructions = $this->buildInstructions($site);
    }

    public static function siteName(): string
    {
        try {
            $name = Setting::get('site_name');
        } catch (Throwable) {
            $name = null; // settings table not migrated yet
        }

        return (string) ($name ?: config('app.name', 'Laravel'));
    }

    protected function buildInstructions(string $site): string
    {
        $url = url('/');
        $locales = implode(', ', LocaleManager::all());
        $default = LocaleManager::default();

        $text = <<<MARKDOWN
            This server manages the blog of {$site} ({$url}): posts with their FAQ, HowTo steps,
            citations, topics and images, categories, authors, simple pages, content blocks,
            link lists, redirects, hook templates, UI translations and site settings.

            - Call site_info first, and describe_resource before writing a resource you have not used.
            - Every resource works through the same tools: list_records, get_record, create_record,
              update_record, delete_record (+ restore_record, reorder_records). Images: upload_media
              (public URL or base64), create_upload_link (the user uploads from their device — use it for
              images attached in the chat; never pass a local path such as /mnt/data/…), update_media,
              delete_media. Posts and categories also take cover_desktop / cover_mobile in create/update.
            - Content locales: {$locales} (default {$default}). Texts are stored per locale: pass
              locale to read or write one language; other languages stay as they are.
            - Find records with list_records and pass their ids on; never guess an id.
            - Posts are created as drafts (status 0). Only publish (status 1) when the user asks.
            - Before anything that changes or deletes content, say what will change and wait for a yes.
            - Content fields are HTML. Write semantic HTML (p, h2, h3, ul, ol, a, strong, em,
              blockquote, table, img), no inline styles or scripts.
            MARKDOWN;

        if ($extra = trim((string) config('blog-cms.mcp.instructions'))) {
            $text .= "\n\nSite rules:\n".$extra;
        }

        return $text;
    }
}
