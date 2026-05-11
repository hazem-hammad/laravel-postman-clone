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
        // v0.4.7 — when non-empty, each row drives one iteration and is
        // injected as transient env overrides for that iteration only. The
        // `iterations` field is ignored while `dataRows` is non-empty (the
        // row count IS the iteration count).
        /** @var array<int, array<string, mixed>> */
        public readonly array $dataRows = [],
        // Back-compat alias retained briefly while callers migrate to
        // `dataRows`. Set automatically below when only the legacy field
        // is passed.
        /** @var array<int, array<string, string>> */
        public readonly array $iterationData = [],
    ) {
    }
}
