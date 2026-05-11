<?php

namespace HazemHammad\PostmanClone\Services\Reporting;

use HazemHammad\PostmanClone\Models\RunSession;

/**
 * Streaming reporter contract used by `CollectionRunner`. Implementations
 * receive lifecycle events while the runner walks the request list:
 *
 *   - `session.started`   — fires once when the run begins.
 *   - `request.started`   — fires before each request leaves the executor.
 *   - `request.finished`  — fires after each request, with full outcome.
 *   - `session.finished`  — fires once after the last request.
 *
 * Two concrete implementations land in Task 4 (`JunitXmlReporter`) and
 * Task 5 (`JsonReporter`). Task 2 ships only this contract plus the
 * inline `SseReporter` used by the live-progress controller.
 */
interface ReporterInterface
{
    public function open(RunSession $session): void;

    /**
     * @param array<string, mixed> $payload
     */
    public function event(string $type, array $payload): void;

    /**
     * Finalise and return whatever the reporter produces — for file-based
     * reporters that's a path or rendered string; for the SSE reporter
     * it's an empty string since output already streamed.
     */
    public function close(): string;
}
