<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Services\Theme\ThemeOverrideReader;
use HazemHammad\PostmanClone\Services\Theme\ThemeOverrideWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * v0.7.7 — REST surface for the settings drawer's Theme section.
 *
 * Endpoints:
 *   GET    /api/theme   → merged tokens (config defaults + override layer)
 *   PUT    /api/theme   → replace the override map (sent as `{ tokens: {...} }`)
 *   DELETE /api/theme   → reset to defaults (delete override file)
 */
class ThemeController extends Controller
{
    public function __construct(
        private readonly ThemeOverrideReader $reader,
        private readonly ThemeOverrideWriter $writer,
    ) {
    }

    public function show(): JsonResponse
    {
        return response()->json([
            'tokens' => $this->reader->merged(),
            'overrides' => $this->reader->overrides(),
            'defaults' => (array) config('postman-clone.theme.tokens', []),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tokens' => ['required', 'array'],
            'tokens.*' => ['string'],
        ]);

        /** @var array<string,string> $tokens */
        $tokens = $validated['tokens'];
        $this->writer->replace($tokens);

        return response()->json([
            'tokens' => $this->reader->merged(),
            'overrides' => $this->reader->overrides(),
        ]);
    }

    public function destroy(): JsonResponse
    {
        $this->writer->reset();

        return response()->json([
            'tokens' => $this->reader->merged(),
            'overrides' => $this->reader->overrides(),
        ]);
    }
}
