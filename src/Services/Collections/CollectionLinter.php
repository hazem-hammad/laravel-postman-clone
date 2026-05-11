<?php

namespace HazemHammad\PostmanClone\Services\Collections;

use HazemHammad\PostmanClone\Services\Collections\Dto\Collection;
use HazemHammad\PostmanClone\Services\Collections\Dto\Folder;
use HazemHammad\PostmanClone\Services\Collections\Dto\Request;

/**
 * v0.7.9 — Soft validation pass over a parsed collection.
 *
 * The linter is *advisory*. It emits warnings the SPA surfaces in a
 * non-modal banner above the request editor when a collection opens.
 * None of the rules block opening, sending, or running — they exist to
 * flag organisational sloppiness (a flat 1k-request dump, duplicate
 * names that the runner reports ambiguously, env vars that were defined
 * but never wired up) that users typically only catch in production.
 *
 * Each rule has its own public method so tests can exercise them in
 * isolation; {@see lint()} composes the three.
 */
class CollectionLinter
{
    /**
     * Run every rule and return the merged warning list.
     *
     * The optional `$environmentVariables` is the resolved name=>value
     * map from {@see EnvironmentResolver::resolve()}. When supplied, the
     * "unused environment variable" rule reports any declared name that
     * isn't referenced via `{{name}}` anywhere in the collection. When
     * null/empty, that rule is silently skipped — there's nothing to
     * lint without an environment in play.
     *
     * @param array<string, array{value:string,is_secret:bool,source:string}>|null $environmentVariables
     * @return array<int, array{rule:string, severity:'warn'|'info', message:string, context?:array<string, mixed>}>
     */
    public function lint(Collection $collection, ?array $environmentVariables = null): array
    {
        $warnings = [];

        if ($w = $this->checkFlatStructure($collection)) {
            $warnings[] = $w;
        }
        foreach ($this->checkDuplicateRequestNames($collection) as $w) {
            $warnings[] = $w;
        }
        if ($environmentVariables !== null) {
            foreach ($this->checkUnusedEnvironmentVariables($collection, $environmentVariables) as $w) {
                $warnings[] = $w;
            }
        }

        return $warnings;
    }

    /**
     * Rule 1: >1000 requests directly under the collection root with zero
     * folders is almost certainly an import accident or a missing
     * organisational pass. A flat list at that scale is unsearchable in
     * the sidebar and unrunnable as a folder-scoped suite.
     *
     * @return array{rule:string, severity:'warn', message:string, context:array{request_count:int}}|null
     */
    public function checkFlatStructure(Collection $collection): ?array
    {
        $folderCount = 0;
        $rootRequestCount = 0;
        foreach ($collection->items as $item) {
            if ($item instanceof Folder) {
                $folderCount++;
            } else {
                $rootRequestCount++;
            }
        }

        if ($folderCount > 0 || $rootRequestCount <= 1000) {
            return null;
        }

        return [
            'rule' => 'flat_structure',
            'severity' => 'warn',
            'message' => sprintf(
                'Collection has %d requests at the root with no folders. Consider grouping related requests into folders for easier navigation and folder-scoped runs.',
                $rootRequestCount,
            ),
            'context' => ['request_count' => $rootRequestCount],
        ];
    }

    /**
     * Rule 2: Two sibling requests with the same name inside the same
     * folder (or both at the collection root) are ambiguous for the
     * runner and for chain step references — the second one effectively
     * shadows the first by display path. We surface every clashing
     * group once.
     *
     * @return array<int, array{rule:string, severity:'warn', message:string, context:array{folder_path:string,name:string,count:int}}>
     */
    public function checkDuplicateRequestNames(Collection $collection): array
    {
        $warnings = [];
        $this->collectDuplicatesInFolder($collection->items, '/', $warnings);
        return $warnings;
    }

    /**
     * @param array<int, Folder|Request> $items
     * @param array<int, array{rule:string, severity:'warn', message:string, context:array{folder_path:string,name:string,count:int}}> $warnings
     */
    private function collectDuplicatesInFolder(array $items, string $folderPath, array &$warnings): void
    {
        $counts = [];
        foreach ($items as $item) {
            if ($item instanceof Request) {
                $counts[$item->name] = ($counts[$item->name] ?? 0) + 1;
                continue;
            }
            $childPath = $folderPath === '/' ? '/' . $item->name : $folderPath . '/' . $item->name;
            $this->collectDuplicatesInFolder($item->items, $childPath, $warnings);
        }

        foreach ($counts as $name => $count) {
            if ($count < 2) {
                continue;
            }
            $warnings[] = [
                'rule' => 'duplicate_request_name',
                'severity' => 'warn',
                'message' => sprintf(
                    'Folder "%s" has %d requests named "%s". Rename them to keep run reports and chain references unambiguous.',
                    $folderPath,
                    $count,
                    $name,
                ),
                'context' => [
                    'folder_path' => $folderPath,
                    'name' => $name,
                    'count' => $count,
                ],
            ];
        }
    }

    /**
     * Rule 3: An environment variable declared in the active environment
     * but never referenced as `{{name}}` anywhere in the collection's
     * requests (url / headers / params / body string). Catches typos
     * (`{{base_rul}}` vs the declared `base_url`) and stale env entries
     * left behind after a refactor.
     *
     * Collection-level variables are *implicitly used* (they exist to
     * satisfy `{{name}}` references in the same collection); we only
     * lint variables that come from the environment, not from the
     * collection's own `variable[]` block. Variables marked `is_secret`
     * are still linted — a secret you never reference is just dead
     * config that should be removed.
     *
     * @param array<string, array{value:string,is_secret:bool,source:string}> $environmentVariables
     * @return array<int, array{rule:string, severity:'warn', message:string, context:array{name:string}}>
     */
    public function checkUnusedEnvironmentVariables(Collection $collection, array $environmentVariables): array
    {
        $candidates = [];
        foreach ($environmentVariables as $name => $row) {
            // Skip names that originated from the collection itself —
            // those are linted by Postman editors, not by us, and
            // typically exist precisely to be overridden.
            if ($row['source'] === 'collection') {
                continue;
            }
            $candidates[$name] = true;
        }
        if ($candidates === []) {
            return [];
        }

        $haystack = $this->collectRequestText($collection->items);

        $warnings = [];
        foreach (array_keys($candidates) as $name) {
            // Postman accepts whitespace around the var name inside the
            // braces (e.g. `{{ token }}`), so allow optional inner
            // whitespace when matching.
            $pattern = '/\{\{\s*' . preg_quote((string) $name, '/') . '\s*\}\}/';
            if (preg_match($pattern, $haystack) === 1) {
                continue;
            }
            $warnings[] = [
                'rule' => 'unused_environment_variable',
                'severity' => 'warn',
                'message' => sprintf(
                    'Environment variable "%s" is declared but never referenced as {{%s}} in any request.',
                    $name,
                    $name,
                ),
                'context' => ['name' => (string) $name],
            ];
        }

        return $warnings;
    }

    /**
     * Flatten every request's text-y surfaces into a single string the
     * unused-variable rule can scan once. We deliberately serialise
     * structured bodies (arrays/objects) to JSON so `{{token}}` inside
     * a urlencoded row value or form-data field is still discoverable.
     *
     * @param array<int, Folder|Request> $items
     */
    private function collectRequestText(array $items): string
    {
        $buf = '';
        foreach ($items as $item) {
            if ($item instanceof Folder) {
                $buf .= $this->collectRequestText($item->items);
                continue;
            }
            $buf .= $item->url . "\n";
            foreach ($item->headers as $row) {
                $buf .= $row['key'] . '=' . $row['value'] . "\n";
            }
            foreach ($item->params as $row) {
                $buf .= $row['key'] . '=' . $row['value'] . "\n";
            }
            if ($item->body !== null) {
                $buf .= is_string($item->body)
                    ? $item->body
                    : (string) json_encode($item->body);
                $buf .= "\n";
            }
            if ($item->auth !== null) {
                $buf .= (string) json_encode($item->auth) . "\n";
            }
        }
        return $buf;
    }
}
