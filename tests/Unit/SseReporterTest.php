<?php

use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Reporting\SseReporter;

/**
 * Captures the bytes written by SseReporter so we can assert the 1 MB cap
 * and `lag` recovery frames without sending real SSE traffic.
 *
 * SseReporter calls `ob_flush()` after every frame, which would push our
 * captured bytes up into Pest's outer buffer. We work around that by
 * stacking two nested buffers — the inner one absorbs each `ob_flush`
 * cycle while the outer one keeps the cumulative bytes for assertion.
 *
 * @return array{0: SseReporter, 1: callable():string}
 */
function captureSseBody(): array
{
    ob_start(); // outer capture
    ob_start(); // inner buffer that `@ob_flush` inside SseReporter drains
    $reporter = new SseReporter();
    $flush = function (): string {
        // Drain whatever is still pending in the inner buffer, then return
        // everything that has accumulated in the outer buffer.
        if (ob_get_level() > 1) {
            ob_end_flush();
        }
        return ob_get_clean();
    };
    return [$reporter, $flush];
}

it('caps total SSE output at 1 MB and emits periodic lag frames when full', function (): void {
    $session = new RunSession(['id' => 1]);
    [$reporter, $flush] = captureSseBody();

    $reporter->open($session);

    // Each frame carries ~1 KB of payload (10x100-char strings), so ~1.1 KB
    // per frame. 1500 frames * ~1.1 KB ≈ 1.6 MB — well past the 1 MB cap.
    $bigPayload = ['data' => str_repeat('x', 1000)];
    for ($i = 0; $i < 1500; $i++) {
        $reporter->event('request.finished', $bigPayload + ['i' => $i]);
    }
    $reporter->close();

    $body = $flush();

    // Bound check: stream stays roughly within the cap. We allow a small
    // overhead for the final `close` frame and any `lag` recovery frames.
    expect(strlen($body))->toBeLessThan(1_050_000);

    // Recovery signal must appear at least once so the SPA knows to fall
    // back to the summary endpoint after the connection closes.
    expect($body)->toContain('event: lag');
    expect($body)->toContain('"dropped":');

    // Terminator is mandatory even when dropping.
    expect($body)->toContain('event: close');
});

it('passes traffic straight through under the cap with no lag frames', function (): void {
    $session = new RunSession(['id' => 2]);
    [$reporter, $flush] = captureSseBody();

    $reporter->open($session);
    for ($i = 0; $i < 5; $i++) {
        $reporter->event('request.finished', ['i' => $i]);
    }
    $reporter->close();

    $body = $flush();

    expect($body)->toContain('event: open');
    expect($body)->toContain('event: request.finished');
    expect($body)->toContain('event: close');
    expect($body)->not->toContain('event: lag');
});
