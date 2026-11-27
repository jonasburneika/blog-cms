<?php

namespace BlogCms\Console;

use BlogCms\Mcp\Servers\BlogServer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\Passport;
use Throwable;

/**
 * Checks what the blog MCP connector needs in THIS app (enabled flag,
 * Passport tables + keys, a User model that can hold Passport tokens), offers
 * to fix the parts it can, and prints how to connect Claude to this app's
 * blog — the URL and name are this app's own.
 */
class McpInstallCommand extends Command
{
    protected $signature = 'blog-cms:mcp-install
        {--project : Also add this server to the app\'s .mcp.json (Claude Code project config)}
        {--check : Only report; never run migrations or generate keys}';

    protected $description = 'Check the Passport setup for the blog MCP connector and print how to connect Claude';

    public function handle(): int
    {
        $ok = true;
        $fix = ! $this->option('check') && $this->input->isInteractive();

        $this->components->info('Blog MCP connector — '.BlogServer::siteName());

        // 1. Enabled
        if (config('blog-cms.mcp.enabled')) {
            $this->components->twoColumnDetail('Enabled (BLOG_CMS_MCP_ENABLED)', '<fg=green>yes</>');
        } else {
            $ok = false;
            $this->components->twoColumnDetail('Enabled (BLOG_CMS_MCP_ENABLED)', '<fg=red>no</>');
            $this->components->warn('Set BLOG_CMS_MCP_ENABLED=true in .env, then run this command again.');
        }

        // 2. User model can hold Passport tokens
        $userModel = config('blog-cms.models.user');
        $usesTrait = in_array(HasApiTokens::class, class_uses_recursive($userModel), true);
        $implements = is_subclass_of($userModel, OAuthenticatable::class);
        if ($usesTrait && $implements) {
            $this->components->twoColumnDetail("User model ({$userModel})", '<fg=green>Passport-ready</>');
        } else {
            $ok = false;
            $this->components->twoColumnDetail("User model ({$userModel})", '<fg=red>needs HasApiTokens</>');
            $this->line('    Add to the User model:');
            $this->line('      use Laravel\Passport\Contracts\OAuthenticatable;');
            $this->line('      use Laravel\Passport\HasApiTokens;');
            $this->line('      class User extends Authenticatable implements OAuthenticatable { use HasApiTokens, …; }');
        }

        // 3. Passport tables
        if ($this->hasOauthTables()) {
            $this->components->twoColumnDetail('Passport tables (oauth_*)', '<fg=green>present</>');
        } elseif ($fix && $this->confirm('Passport tables are missing. Publish Passport\'s migrations and migrate now?', true)) {
            $this->call('vendor:publish', ['--tag' => 'passport-migrations']);
            $this->call('migrate');
            $ok = $this->hasOauthTables() && $ok;
        } else {
            $ok = false;
            $this->components->twoColumnDetail('Passport tables (oauth_*)', '<fg=red>missing</>');
            $this->line('    php artisan vendor:publish --tag=passport-migrations && php artisan migrate');
        }

        // 4. Passport keys
        if ($this->hasKeys()) {
            $this->components->twoColumnDetail('Passport keys', '<fg=green>present</>');
        } elseif ($fix && $this->confirm('Passport encryption keys are missing. Generate them now (php artisan passport:keys)?', true)) {
            $this->call('passport:keys');
        } else {
            $ok = false;
            $this->components->twoColumnDetail('Passport keys', '<fg=red>missing</>');
            $this->line('    php artisan passport:keys   (or set PASSPORT_PRIVATE_KEY / PASSPORT_PUBLIC_KEY)');
        }

        // 5. A login page for the OAuth sign-in
        if (! app('router')->has('login')) {
            $this->components->warn('No route named "login": Passport sends signed-out users there during sign-in. Make sure the app has a login page.');
        }

        $this->newLine();
        $this->printConnectionInfo();

        if ($this->option('project')) {
            $this->writeProjectConfig();
        }

        if (! $ok) {
            $this->newLine();
            $this->components->error('Fix the items marked red, then run this command again.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    protected function printConnectionInfo(): void
    {
        $url = $this->endpoint();
        $name = $this->serverHandle();

        $this->components->info('Connect');
        $this->components->twoColumnDetail('MCP URL', $url);
        $this->line('');
        $this->line('  <options=bold>Claude Code</> (signs in through the browser with your account of this app):');
        $this->line("    claude mcp add --transport http {$name} {$url}");
        $this->line('    then run /mcp in Claude Code and choose Authenticate.');
        $this->line('');
        $this->line('  <options=bold>Claude app / claude.ai</>: Settings → Connectors → Add custom connector → '.$url);
        $this->line('');
        $this->line('  <options=bold>Local, no sign-in</> (needs shell access to this app):');
        $this->line("    claude mcp add {$name} -- php ".base_path('artisan').' mcp:start blog-cms');

        if (! str_starts_with($url, 'https://') && ! Str::contains($url, ['localhost', '127.0.0.1', '.test'])) {
            $this->newLine();
            $this->components->warn('APP_URL is not https — OAuth sign-in from Claude needs the app on https.');
        }
    }

    /** Add (or update) this server in the app's .mcp.json for Claude Code. */
    protected function writeProjectConfig(): void
    {
        $path = base_path('.mcp.json');
        $config = File::exists($path) ? json_decode(File::get($path), true) : [];

        if (! is_array($config)) {
            $this->components->error('.mcp.json exists but is not valid JSON; not changed.');

            return;
        }

        $config['mcpServers'][$this->serverHandle()] = [
            'type' => 'http',
            'url' => $this->endpoint(),
        ];

        File::put($path, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
        $this->components->info('Added "'.$this->serverHandle().'" to '.$path.' — Claude Code started in this folder offers it and asks you to sign in.');
    }

    protected function endpoint(): string
    {
        return url('/'.trim((string) config('blog-cms.mcp.path', 'mcp/blog'), '/'));
    }

    protected function serverHandle(): string
    {
        return Str::slug(config('blog-cms.mcp.name') ?: BlogServer::siteName().' blog') ?: 'blog';
    }

    protected function hasOauthTables(): bool
    {
        try {
            return Schema::hasTable('oauth_clients') && Schema::hasTable('oauth_access_tokens');
        } catch (Throwable) {
            return false;
        }
    }

    protected function hasKeys(): bool
    {
        if (config('passport.private_key') && config('passport.public_key')) {
            return true;
        }

        return File::exists(Passport::keyPath('oauth-private.key')) && File::exists(Passport::keyPath('oauth-public.key'));
    }
}
