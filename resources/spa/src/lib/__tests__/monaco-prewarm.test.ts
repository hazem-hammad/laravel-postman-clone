import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

// Track dynamic-import calls. The factory must reference the spy via a
// hoisted alias because vi.mock is hoisted above top-level imports.
const importSpy = vi.hoisted(() => vi.fn());
vi.mock('@monaco-editor/react', () => {
  importSpy();
  return {
    loader: { init: vi.fn().mockResolvedValue(undefined) },
    Editor: () => null,
  };
});

import { schedulePrewarm } from '../monaco-prewarm';

describe('schedulePrewarm', () => {
  const originalRic = (window as { requestIdleCallback?: unknown })
    .requestIdleCallback;

  beforeEach(() => {
    importSpy.mockClear();
  });

  afterEach(() => {
    // Restore whatever the test setup left in place.
    (window as { requestIdleCallback?: unknown }).requestIdleCallback =
      originalRic;
  });

  it('is a no-op when requestIdleCallback is undefined', () => {
    delete (window as { requestIdleCallback?: unknown }).requestIdleCallback;
    expect(() => schedulePrewarm()).not.toThrow();
    expect(importSpy).not.toHaveBeenCalled();
  });

  it('calls requestIdleCallback exactly once', () => {
    const ric = vi.fn();
    (window as unknown as { requestIdleCallback: typeof ric }).requestIdleCallback = ric;
    schedulePrewarm();
    expect(ric).toHaveBeenCalledTimes(1);
  });

  it('awaits the dynamic import of @monaco-editor/react when idle time permits', async () => {
    // Capture the callback so we can invoke it synchronously and await it.
    let captured: ((d: IdleDeadline) => void | Promise<void>) | null = null;
    (window as unknown as {
      requestIdleCallback: (cb: (d: IdleDeadline) => void | Promise<void>) => void;
    }).requestIdleCallback = (cb) => {
      captured = cb;
    };

    schedulePrewarm();
    expect(captured).not.toBeNull();

    // Invoke with a generous deadline so the prewarm body runs.
    const deadline = {
      didTimeout: false,
      timeRemaining: () => 50,
    } as IdleDeadline;
    await captured!(deadline);

    expect(importSpy).toHaveBeenCalledTimes(1);
  });
});
