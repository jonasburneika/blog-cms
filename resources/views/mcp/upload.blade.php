{{-- Upload page behind the MCP create_upload_link tool (signed, 30-minute URL). --}}
@php $siteName = \BlogCms\Mcp\Servers\BlogServer::siteName(); @endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Upload images') }} · {{ $siteName }}</title>
    <style>
        :root { color-scheme: light dark; --bg:#f6f5f2; --card:#fff; --text:#1c1917; --muted:#78716c; --line:#e7e5e4; --accent:#d97706; --ok:#15803d; --err:#b91c1c; }
        @media (prefers-color-scheme: dark) { :root { --bg:#171717; --card:#262626; --text:#f5f5f4; --muted:#a8a29e; --line:#404040; --ok:#4ade80; --err:#f87171; } }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px; background:var(--bg); color:var(--text); font:15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .card { width:100%; max-width:480px; background:var(--card); border:1px solid var(--line); border-radius:14px; padding:28px; }
        .site { font-size:13px; color:var(--muted); margin:0 0 6px; }
        h1 { font-size:20px; margin:0 0 6px; }
        p { margin:0 0 16px; }
        .muted { color:var(--muted); font-size:13px; }
        label { display:block; font-size:13px; font-weight:600; margin:0 0 6px; }
        input[type=file], input[type=text] { width:100%; margin:0 0 16px; padding:10px; border:1px dashed var(--line); border-radius:8px; background:transparent; color:inherit; font:inherit; }
        input[type=text] { border-style:solid; }
        button { width:100%; padding:10px 14px; border-radius:8px; font:inherit; font-weight:600; cursor:pointer; border:1px solid var(--accent); background:var(--accent); color:#fff; }
        .ok { color:var(--ok); font-weight:600; } .err { color:var(--err); }
        ul.done { list-style:none; padding:0; margin:0 0 16px; display:flex; flex-wrap:wrap; gap:8px; }
        ul.done img { width:96px; height:72px; object-fit:cover; border-radius:6px; border:1px solid var(--line); }
    </style>
</head>
<body>
<main class="card">
    <p class="site">{{ $siteName }}</p>
    <h1>{{ __('Upload images') }}</h1>
    <p class="muted">{{ $label }} “{{ $recordTitle }}” → {{ $description }}</p>

    @if ($uploaded)
        <p class="ok">{{ trans_choice('{1} :count image uploaded. You can go back to Claude and say it is done.|[2,*] :count images uploaded. You can go back to Claude and say they are done.', count($uploaded), ['count' => count($uploaded)]) }}</p>
        <ul class="done">
            @foreach ($uploaded as $m)
                <li><img src="{{ $m['url'] }}" alt="{{ $m['alt'] }}"></li>
            @endforeach
        </ul>
    @endif

    @if ($errors->any())
        <p class="err">{{ $errors->first() }}</p>
    @endif

    <form method="POST" action="{{ $action }}" enctype="multipart/form-data">
        @csrf
        <label for="images">{{ $single ? __('Image (replaces the current one)') : __('Images') }}</label>
        <input id="images" type="file" name="images[]" accept="image/jpeg,image/png,image/gif,image/webp,image/avif" {{ $single ? '' : 'multiple' }} required>
        <label for="alt">{{ __('Alt text (optional)') }}</label>
        <input id="alt" type="text" name="alt" maxlength="255">
        <button type="submit">{{ __('Upload') }}</button>
    </form>
    <p class="muted" style="margin-top:16px">{{ __('This link works for 30 minutes.') }}</p>
</main>
</body>
</html>
