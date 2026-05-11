<!DOCTYPE html>
@php
    // v0.7.7 — inline the merged --pc-* tokens so the first paint already
    // reflects per-developer overrides. The SPA can still mutate the same
    // variables at runtime via document.documentElement.style for live
    // preview. Defensive: tokens may be unset on old configs.
    $rootTokens = [
        '--pc-primary' => $theme['primary_color'] ?? null,
        '--pc-primary-text' => $theme['primary_text'] ?? null,
    ];
    foreach (($theme['tokens'] ?? []) as $name => $value) {
        if (is_string($name) && str_starts_with($name, '--pc-') && is_string($value)) {
            $rootTokens[$name] = $value;
        }
    }
    $styleParts = [];
    foreach ($rootTokens as $name => $value) {
        if (! is_string($value) || $value === '') continue;
        // Whitelist: only allow safe CSS-value chars to prevent injection
        // (commas/parentheses/hex/decimals/spaces/etc — no `<`, `>`, `"`).
        if (! preg_match('/^[#A-Za-z0-9\s,.()%\-\/]+$/', $value)) continue;
        $styleParts[] = $name . ': ' . $value;
    }
    $rootStyle = implode('; ', $styleParts);
@endphp
<html lang="en" style="{{ $rootStyle }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $theme['app_name'] }}</title>
    @if($theme['favicon_url'])<link rel="icon" href="{{ $theme['favicon_url'] }}">@endif
    @foreach($manifest['css'] as $css)
        <link rel="stylesheet" href="/{{ $route_prefix }}/dist/{{ $css }}">
    @endforeach
</head>
<body>
    <div id="app">
        @if(! $manifest['js'])
            <div style="padding:2rem;font-family:system-ui;color:#666">
                SPA bundle not built. Run <code>npm run build</code> in <code>resources/spa/</code>.
            </div>
        @endif
    </div>
    @php
        // The `theme` blob already carries the merged tokens map populated
        // by AppController, so the SPA settings drawer can render pickers
        // pre-filled with the developer's saved values.
        $bootstrap = [
            'theme' => $theme,
            'route_prefix' => $route_prefix,
            'config' => [
                'editor' => $editor_config ?? ['experimental_legacy_textarea' => false],
            ],
        ];
    @endphp
    <script>
        window.__POSTMAN_CLONE__ = {!! json_encode($bootstrap, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!};
    </script>
    @if($manifest['js'])
        <script type="module" src="/{{ $route_prefix }}/dist/{{ $manifest['js'] }}"></script>
    @endif
</body>
</html>
