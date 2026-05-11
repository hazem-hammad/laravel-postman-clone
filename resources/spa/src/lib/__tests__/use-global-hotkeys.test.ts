import { describe, it, expect, beforeEach, vi } from 'vitest';
import { renderHook } from '@testing-library/react';
import {
  useGlobalHotkeys,
  registerActiveRequestSender,
} from '@/lib/use-global-hotkeys';
import { useUiStore } from '@/stores/ui-store';

/**
 * Each test mounts the hook once, then dispatches a real keydown on
 * window. happy-dom's KeyboardEvent honours metaKey/shiftKey via init —
 * we assert against the store (or the sender registry for Cmd-Enter)
 * to verify the side effect the hook is documented to produce.
 */
beforeEach(() => {
  useUiStore.setState({ commandPaletteOpen: false, helpOverlayOpen: false });
  registerActiveRequestSender(null);
});

function dispatch(init: KeyboardEventInit) {
  window.dispatchEvent(new KeyboardEvent('keydown', { ...init, bubbles: true }));
}

describe('useGlobalHotkeys', () => {
  it('Cmd-K toggles the command palette via the store', () => {
    renderHook(() => useGlobalHotkeys());

    dispatch({ key: 'k', metaKey: true });
    expect(useUiStore.getState().commandPaletteOpen).toBe(true);

    dispatch({ key: 'k', metaKey: true });
    expect(useUiStore.getState().commandPaletteOpen).toBe(false);
  });

  it('Cmd-Shift-K opens the palette (tab switcher entrypoint)', () => {
    renderHook(() => useGlobalHotkeys());

    dispatch({ key: 'K', metaKey: true, shiftKey: true });
    expect(useUiStore.getState().commandPaletteOpen).toBe(true);
  });

  it('Cmd-Enter calls the registered active-request sender', () => {
    const sender = vi.fn();
    registerActiveRequestSender(sender);
    renderHook(() => useGlobalHotkeys());

    dispatch({ key: 'Enter', metaKey: true });

    expect(sender).toHaveBeenCalledTimes(1);
  });

  it('Cmd-/ toggles the help overlay via the store', () => {
    renderHook(() => useGlobalHotkeys());

    dispatch({ key: '/', metaKey: true });
    expect(useUiStore.getState().helpOverlayOpen).toBe(true);

    dispatch({ key: '/', metaKey: true });
    expect(useUiStore.getState().helpOverlayOpen).toBe(false);
  });
});
