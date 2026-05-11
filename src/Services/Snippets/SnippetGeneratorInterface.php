<?php

namespace HazemHammad\PostmanClone\Services\Snippets;

/**
 * v0.5.6 — render a fully resolved request as runnable code in a target
 * language. Mirrors the contract `CurlRenderer::renderFromArray` exposes, so
 * `SnippetController` can hand the same request-draft array off to either
 * the curl renderer or any of the snippet generators with zero shape munging.
 *
 * Implementations must produce code that compiles/runs without modification
 * (modulo a `composer install` / `npm install` / `pip install`).
 */
interface SnippetGeneratorInterface
{
    /**
     * Stable string id used by `SnippetRegistry::find()` and the SPA's
     * language dropdown. Lower-case, hyphen-separated.
     */
    public function id(): string;

    /**
     * Human-readable label shown in the SPA dropdown, e.g.
     * `PHP (Guzzle)`.
     */
    public function label(): string;

    /**
     * @param array{
     *   method: string,
     *   url: string,
     *   headers?: array<int, array{key: string, value?: ?string, disabled?: bool}>,
     *   params?: array<int, array{key: string, value?: ?string, disabled?: bool}>,
     *   body_mode?: ?string,
     *   body?: mixed,
     *   auth?: array<string, mixed>|null,
     *   run_id?: int|null,
     * } $request
     * @param array<int, string> $secrets
     */
    public function render(array $request, array $secrets, bool $includeSecrets): string;
}
