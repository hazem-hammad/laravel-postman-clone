<?php

namespace HazemHammad\PostmanClone\Services\Reporting;

use HazemHammad\PostmanClone\Models\RunSession;

/**
 * Server-Sent Events reporter. Writes each lifecycle event as one SSE frame
 * to PHP's output buffer and flushes immediately, so the SPA's `EventSource`
 * sees per-request progress without waiting for the run to finish.
 *
 * Output buffering must already be disabled by the controller (Herd/Valet
 * default to having buffers on); we still call `ob_flush()` defensively in
 * case the host app stacked a buffer of its own.
 *
 * Slow-consumer guard: we cap the total bytes written in a session at
 * {@see SseReporter::MAX_BYTES} (1 MB). Once the cap is hit we flip into
 * "dropping" mode and stop emitting frames; periodically (every 10th drop)
 * we surface a single `lag` frame so the SPA knows to stop trusting the
 * stream and fall back to the `GET /run-sessions/{id}` summary endpoint
 * once the connection closes.
 *
 * Note on "drops oldest": PHP's output buffer is forward-only once flushed —
 * we cannot rewrite or replay what already went over the wire. The closest
 * stream-safe interpretation of the v0.4.1 acceptance criterion is to
 * preserve everything up to the cap and drop everything after, with a
 * single signal frame so the client can recover via the summary endpoint.
 */
class SseReporter implements ReporterInterface
{
    /** Hard cap on bytes emitted before we flip into drop-only mode. */
    private const MAX_BYTES = 1_000_000;

    private int $bytesBuffered = 0;
    private bool $dropping = false;
    private int $droppedCount = 0;

    public function open(RunSession $session): void
    {
        $this->emit('open', ['session_id' => $session->id]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function event(string $type, array $payload): void
    {
        $this->emit($type, $payload);
    }

    public function close(): string
    {
        // Final summary always goes out, even while dropping — the SPA needs
        // a definitive terminator so it can stop listening and re-fetch the
        // run report from the show endpoint.
        $this->forceEmit('close', []);
        return '';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function emit(string $type, array $payload): void
    {
        $frame = $this->buildFrame($type, $payload);
        $size = strlen($frame);

        if ($this->dropping || $this->bytesBuffered + $size > self::MAX_BYTES) {
            $this->dropping = true;
            $this->droppedCount++;
            // Surface a single `lag` frame every 10 drops so the client gets
            // a clear "stream is degraded, refetch summary on close" signal
            // without ballooning the byte count we're trying to cap.
            if ($this->droppedCount % 10 === 1) {
                $this->forceEmit('lag', ['dropped' => $this->droppedCount]);
            }
            return;
        }

        $this->bytesBuffered += $size;
        $this->write($frame);
    }

    /**
     * Emit a frame regardless of the byte cap. Used for `close` (terminator)
     * and `lag` (recovery hint) — small fixed-size frames whose total cost
     * is bounded by the run's request count.
     *
     * @param array<string, mixed> $payload
     */
    private function forceEmit(string $type, array $payload): void
    {
        $this->write($this->buildFrame($type, $payload));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function buildFrame(string $type, array $payload): string
    {
        return 'event: ' . $type . "\n"
            . 'data: ' . json_encode($payload, JSON_UNESCAPED_SLASHES) . "\n\n";
    }

    private function write(string $frame): void
    {
        echo $frame;
        // Best-effort: flush any active output buffers so the byte stream
        // reaches the SPA right away. `@ob_flush()` is silenced because it
        // raises a notice when no buffer is active — that's the happy path
        // when the controller has already called `ob_end_flush()`.
        if (function_exists('ob_get_level') && ob_get_level() > 0) {
            @ob_flush();
        }
        @flush();
    }
}
