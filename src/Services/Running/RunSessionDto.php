<?php

namespace HazemHammad\PostmanClone\Services\Running;

/**
 * Input to `CollectionRunner::run`. Captures the user's intent for a single
 * session: which collection (+ optional folder subtree), which environment,
 * and the run-time switches (`bail`, `filter`, `iterations`).
 *
 * Plain DTO — no validation; the controller / artisan command already
 * validates inputs before constructing this.
 */
class RunSessionDto
{
    public function __construct(
        public readonly string $collectionId,
        public readonly ?string $folderId = null,
        public readonly ?string $environmentId = null,
        public readonly bool $bail = false,
        public readonly ?string $filter = null,
        public readonly int $iterations = 1,
        // Future hook for v0.4.7 (CSV/JSON iteration data) — Task 2 ships
        // the field but the runner just ignores it for now.
        /** @var array<int, array<string, string>> */
        public readonly array $iterationData = [],
    ) {
    }
}
