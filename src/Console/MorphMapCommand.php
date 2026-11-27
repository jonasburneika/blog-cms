<?php

namespace BlogCms\Console;

use BlogCms\Support\BlogModels;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rewrites stored polymorphic type columns (media.model_type, …) from class
 * names to the package's morph aliases (blog_post, blog_category, …).
 *
 * Sources per alias: the package default class (BlogCms\Models\BlogPost), the
 * configured class (config blog-cms.models.*) and any legacy app classes listed
 * in config('blog-cms.morph_map.legacy') — e.g. App\Models\BlogPost from a
 * pre-package install. --revert writes the configured class names back.
 */
class MorphMapCommand extends Command
{
    protected $signature = 'blog-cms:morph-map
        {--dry-run : Show how many rows would change without writing}
        {--revert : Rewrite aliases back to the configured class names}
        {--force : Run even when blog-cms.morph_map.enabled is false}';

    protected $description = 'Rewrite polymorphic *_type columns to the blog-cms morph aliases (blog_post, blog_category, …)';

    public function handle(): int
    {
        if (! BlogModels::morphMapEnabled() && ! $this->option('force') && ! $this->option('revert')) {
            $this->error('blog-cms.morph_map.enabled is false: rewriting now would hide existing media from the models.');
            $this->line('Enable it first (BLOG_CMS_MORPH_MAP=true), or pass --force.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $revert = (bool) $this->option('revert');
        $total = 0;

        foreach ($this->columns() as $table => $column) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                $this->line("<comment>skip</comment> {$table}.{$column} (missing)");

                continue;
            }

            foreach (BlogModels::rewriteSources() as $alias => $classes) {
                [$from, $to] = $revert
                    ? [[$alias], BlogModels::resolve(BlogModels::ALIASES[$alias])]
                    : [$classes, $alias];

                $query = DB::table($table)->whereIn($column, $from);
                $count = $query->count();
                if ($count === 0) {
                    continue;
                }

                $total += $count;
                $this->line(sprintf('%s.%s: %d row(s) %s → %s', $table, $column, $count, implode(', ', $from), $to));

                if (! $dry) {
                    $query->update([$column => $to]);
                }
            }
        }

        $this->info(($dry ? 'Would rewrite ' : 'Rewrote ').$total.' row(s).');

        return self::SUCCESS;
    }

    /** @return array<string, string> table → type column */
    protected function columns(): array
    {
        $columns = (array) config('blog-cms.morph_map.columns', []);

        if ($columns === []) {
            $mediaModel = config('media-library.media_model', \Spatie\MediaLibrary\MediaCollections\Models\Media::class);
            $columns = [
                (new $mediaModel)->getTable() => 'model_type',
                'blog_autoseo_map' => 'local_type',
            ];
        }

        return $columns;
    }
}
