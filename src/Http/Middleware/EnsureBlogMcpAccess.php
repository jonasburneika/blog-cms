<?php

namespace BlogCms\Http\Middleware;

use BlogCms\Mcp\McpAccess;
use Closure;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Registrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * In front of the MCP endpoint, on every call (not only at sign-in): the
 * Passport token must carry the MCP scope and its user must still be allowed
 * to manage the blog, so taking access away works on the next request.
 */
class EnsureBlogMcpAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! method_exists($user, 'tokenCan') || ! $user->tokenCan(Registrar::OAUTH_SCOPE)) {
            return response()->json([
                'error' => 'insufficient_scope',
                'error_description' => 'This token was not issued for the MCP connector. Connect again from Claude.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (! McpAccess::allows($user)) {
            return response()->json([
                'error' => 'access_denied',
                'error_description' => 'This account may not manage the blog from Claude.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
