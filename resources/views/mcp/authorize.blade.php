{{--
    Passport consent screen for the blog MCP connector (Claude). Shown after the
    user has logged in with their normal account of this app. The client name
    is whatever the app called itself when it registered, so the screen also
    names the host the user is sent back to (from the checked redirect URI).
    Override with Passport::authorizationView() in the app, or publish the
    package views (blog-views) and edit vendor/blog/mcp/authorize.blade.php.
--}}
@php
    $siteName = \BlogCms\Mcp\Servers\BlogServer::siteName();
    $allowed = \BlogCms\Mcp\McpAccess::allows($user);
    $redirect = $request->query('redirect_uri') ?: ($client->redirect_uris[0] ?? '');
    $returnHost = parse_url($redirect, PHP_URL_HOST) ?: $redirect;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Connect :app', ['app' => $client->name]) }} · {{ $siteName }}</title>
    <style>
        :root { color-scheme: light dark; --bg:#f6f5f2; --card:#fff; --text:#1c1917; --muted:#78716c; --line:#e7e5e4; --accent:#d97706; --accent-text:#fff; }
        @media (prefers-color-scheme: dark) { :root { --bg:#171717; --card:#262626; --text:#f5f5f4; --muted:#a8a29e; --line:#404040; } }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px; background:var(--bg); color:var(--text); font:15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .card { width:100%; max-width:440px; background:var(--card); border:1px solid var(--line); border-radius:14px; padding:28px; }
        .site { font-size:13px; color:var(--muted); margin:0 0 6px; }
        h1 { font-size:20px; margin:0 0 10px; }
        p { margin:0 0 16px; }
        .muted { color:var(--muted); font-size:13px; }
        .box { border:1px solid var(--line); border-radius:10px; padding:12px 14px; margin:0 0 16px; }
        .box dt { font-size:12px; color:var(--muted); }
        .box dd { margin:0 0 8px; font-weight:500; word-break:break-all; }
        .box dd:last-child { margin-bottom:0; }
        .actions { display:flex; gap:12px; }
        .actions form { flex:1; margin:0; }
        button { width:100%; padding:10px 14px; border-radius:8px; font:inherit; font-weight:600; cursor:pointer; border:1px solid var(--line); background:transparent; color:var(--text); }
        button.primary { background:var(--accent); border-color:var(--accent); color:var(--accent-text); }
    </style>
</head>
<body>
<main class="card">
    <p class="site">{{ $siteName }}</p>

    @if ($allowed)
        <h1>{{ __('Connect :app to the blog?', ['app' => $client->name]) }}</h1>
        <p>{{ __('It will be able to read, create, change and delete blog content here — posts, categories, pages, authors, FAQ, HowTo steps, images and site settings — in your name.') }}</p>

        <dl class="box">
            <dt>{{ __('Signed in as') }}</dt>
            <dd>{{ $user->email ?? $user->name ?? $user->getAuthIdentifier() }}</dd>
            <dt>{{ __('After you allow it, you return to') }}</dt>
            <dd>{{ $returnHost }}</dd>
        </dl>
        <p class="muted">{{ __('Only allow this if you started connecting it yourself just now.') }}</p>

        <div class="actions">
            <form method="POST" action="{{ route('passport.authorizations.deny') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit">{{ __('Cancel') }}</button>
            </form>
            <form method="POST" action="{{ route('passport.authorizations.approve') }}">
                @csrf
                <input type="hidden" name="state" value="">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit" class="primary">{{ __('Allow') }}</button>
            </form>
        </div>
    @else
        <h1>{{ __('This account cannot connect the blog') }}</h1>
        <p>{{ __('You are signed in as :user, which is not allowed to manage the blog from Claude. Ask an administrator, or sign in with another account.', ['user' => $user->email ?? $user->name ?? '']) }}</p>
        <form method="POST" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="state" value="">
            <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit">{{ __('Back') }}</button>
        </form>
    @endif
</main>
</body>
</html>
