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
 */
class SseReporter implements ReporterInterface
{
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
        $this->emit('close', []);
        return '';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function emit(string $type, array $payload): void
    {
        $frame = 'event: ' . $type . "\n"
            . 'data: ' . json_encode($payload, JSON_UNESCAPED_SLASHES) . "\n\n";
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
