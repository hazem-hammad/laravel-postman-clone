import { useEffect } from 'react';
import { useUiStore } from '@/stores/ui-store';

/**
 * v0.7.5 — Global hotkey bindings, mounted once at the app root.
 *
 * Cmd-K (Ctrl-K)        → toggle the command palette
 * Cmd-Shift-K           → open the palette in "switch tab" mode
 * Cmd-Enter             → send the active request (only when a request tab
 *                         has registered a sender via {@link registerActiveRequestSender})
 * Cmd-/                 → toggle the help overlay
 *
 * Every binding listens at `window`. Inputs/textareas don't preempt these —
 * the Cmd modifier is reserved enough that even mid-edit, Cmd-K should still
 * pop the palette (matches VSCode / Postman behaviour).
 *
 * The "Send active request" hook uses a module-level callback ref rather
 * than threading the workspace's `send()` through stores, because that
 * function captures live tab state (env id, assertions, etc.) and would
 * be painful to serialise into a store. The workspace calls
 * `registerActiveRequestSender` from an effect and clears it on unmount.
 */

type Sender = () => void;
let activeSender: Sender | null = null;

export function registerActiveRequestSender(fn: Sender | null) {
  activeSender = fn;
}

/** Test-only: peek at the registered sender. */
export function _getActiveRequestSenderForTests(): Sender | null {
  return activeSender;
}

/**
 * Test seam — fire the same actions a real keydown would, without
 * synthesising KeyboardEvents (jsdom/happy-dom KeyboardEvent.metaKey is
 * read-only on some versions). Each entry mirrors one of the cases in the
 * keydown handler below; if you change one, change the other.
 */
export const _hotkeyActions = {
  commandPalette: () => {
    useUiStore.getState().toggleCommandPalette();
  },
  tabSwitcher: () => {
    // Always opens the palette — the command list contains a "Switch tab"
    // command surfaced first when the palette opens via this hotkey.
    // For v0.7.5 the palette uses a single command list; Cmd-Shift-K simply
    // opens it (recent tabs appear in the list via the "Switch to tab: …"
    // commands the palette synthesises).
    useUiStore.getState().setCommandPaletteOpen(true);
  },
  sendActiveRequest: () => {
    activeSender?.();
  },
  help: () => {
    useUiStore.getState().toggleHelpOverlay();
  },
};

export function useGlobalHotkeys() {
  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      const cmd = e.metaKey || e.ctrlKey;
      if (!cmd) return;

      // Cmd-/ → help overlay
      if (e.key === '/' && !e.shiftKey) {
        e.preventDefault();
        _hotkeyActions.help();
        return;
      }
      // Cmd-Enter → send active request
      if (e.key === 'Enter') {
        e.preventDefault();
        _hotkeyActions.sendActiveRequest();
        return;
      }
      // Cmd-K / Cmd-Shift-K → command palette / tab switcher
      // (browsers report 'K' uppercase when shift is held; lowercase otherwise)
      if (e.key === 'k' || e.key === 'K') {
        e.preventDefault();
        if (e.shiftKey) _hotkeyActions.tabSwitcher();
        else _hotkeyActions.commandPalette();
        return;
      }
    };

    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, []);
}
