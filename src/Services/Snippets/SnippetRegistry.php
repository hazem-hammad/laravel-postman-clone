<?php

namespace HazemHammad\PostmanClone\Services\Snippets;

use InvalidArgumentException;

/**
 * v0.5.6 — central lookup for snippet generators. New languages plug in by
 * appending one entry to the constructor list — the controller and SPA
 * dropdown both iterate `all()` so they pick up additions automatically.
 */
class SnippetRegistry
{
    /** @var array<string, SnippetGeneratorInterface> */
    private array $generators = [];

    /**
     * @param array<int, SnippetGeneratorInterface>|null $generators Override
     *   for tests. Defaults to the three v0.5.6 languages.
     */
    public function __construct(?array $generators = null)
    {
        $list = $generators ?? [
            new PhpGuzzleGenerator(),
            new JsFetchGenerator(),
            new PythonRequestsGenerator(),
        ];
        foreach ($list as $g) {
            $this->generators[$g->id()] = $g;
        }
    }

    /**
     * @return array<int, SnippetGeneratorInterface>
     */
    public function all(): array
    {
        return array_values($this->generators);
    }

    public function find(string $id): SnippetGeneratorInterface
    {
        if (!isset($this->generators[$id])) {
            throw new InvalidArgumentException("Unknown snippet language: {$id}");
        }
        return $this->generators[$id];
    }

    /**
     * @return array<int, string>
     */
    public function ids(): array
    {
        return array_keys($this->generators);
    }
}
