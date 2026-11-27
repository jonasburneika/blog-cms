<?php

namespace BlogCms\Mcp;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * Who may connect Claude to the blog: anyone who can log in (the same rule as
 * the package's /admin), unless blog-cms.mcp.ability names a Gate ability the
 * user must pass.
 */
class McpAccess
{
    public static function allows(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        $ability = config('blog-cms.mcp.ability');

        return ! $ability || Gate::forUser($user)->allows($ability);
    }
}
