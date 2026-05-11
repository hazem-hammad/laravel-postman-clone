<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Services\Theme\ThemeOverrideReader;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

class AppController extends Controller
{
    public function __construct(
        private readonly ThemeOverrideReader $themeReader,
    ) {
    }

    public function show(): Response
    {
        $theme = (array) config('postman-clone.theme');
        // v0.7.7 — overlay the per-developer overrides on top of the
        // config-level token defaults so the very first paint already
        // reflects the developer's saved theme (no flash).
        $theme['tokens'] = $this->themeReader->merged();

        return response()->view('postman-clone::app', [
            'theme' => $theme,
            'route_prefix' => config('postman-clone.route.prefix'),
            'editor_config' => [
                'experimental_legacy_textarea' => (bool) config(
                    'postman-clone.editor.experimental_legacy_textarea',
                    false,
                ),
            ],
            'manifest' => $this->loadManifest(),
        ]);
    }

    /**
     * @return array{js: string|null, css: array<int,string>}
     */
    protected function loadManifest(): array
    {
        $path = __DIR__ . '/../../../resources/dist/manifest.json';
        if (! is_file($path)) {
            return ['js' => null, 'css' => []];
        }
        $manifest = json_decode(file_get_contents($path), associative: true) ?: [];
        $entry = $manifest['src/main.tsx'] ?? null;
        if (! is_array($entry)) {
            return ['js' => null, 'css' => []];
        }
        return [
            'js' => $entry['file'] ?? null,
            'css' => $entry['css'] ?? [],
        ];
    }
}
