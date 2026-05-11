import { useEffect } from 'react';
import { useUiStore } from '@/stores/ui-store';

/**
 * v0.7.5 — Help overlay listing every global hotkey, grouped by intent.
 * Reached via Cmd-/ (or the "Open help" command in the palette).
 * Esc closes it. Single source of truth for the hotkey table — when a
 * new binding lands in `useGlobalHotkeys`, the matching row goes here
 * so the overlay never lies.
 */
type HotkeyRow = { keys: string; description: string };
type HotkeyGroup = { title: string; rows: HotkeyRow[] };

export const HOTKEY_GROUPS: HotkeyGroup[] = [
  {
    title: 'Navigation',
    rows: [
      { keys: 'Cmd-K', description: 'Open command palette' },
      { keys: 'Cmd-Shift-K', description: 'Quick tab switcher (recent first)' },
      { keys: 'Cmd-/', description: 'Open this help overlay' },
    ],
  },
  {
    title: 'Requests',
    rows: [
      { keys: 'Cmd-Enter', description: 'Send the active request' },
    ],
  },
];

export function HelpOverlay() {
  const open = useUiStore((s) => s.helpOverlayOpen);
  const setOpen = useUiStore((s) => s.setHelpOverlayOpen);

  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        setOpen(false);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [open, setOpen]);

  if (!open) return null;

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Keyboard shortcuts"
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/40"
      onClick={() => setOpen(false)}
    >
      <div
        className="w-full max-w-md mx-4 bg-surface border border-line rounded-lg shadow-xl overflow-hidden"
        onClick={(e) => e.stopPropagation()}
      >
        <header className="px-4 py-3 border-b border-line-subtle flex items-center justify-between">
          <h2 className="text-sm font-semibold text-fg">Keyboard shortcuts</h2>
          <button
            type="button"
            onClick={() => setOpen(false)}
            aria-label="Close help overlay"
            className="text-fg-subtle hover:text-fg text-xs"
          >
            Esc
          </button>
        </header>
        <div className="max-h-[60vh] overflow-y-auto p-4 space-y-4">
          {HOTKEY_GROUPS.map((group) => (
            <section key={group.title}>
              <h3 className="text-[11px] uppercase tracking-wide text-fg-subtle mb-2">
                {group.title}
              </h3>
              <ul className="space-y-1">
                {group.rows.map((row) => (
                  <li
                    key={row.keys}
                    className="flex items-center justify-between text-sm text-fg"
                  >
                    <span>{row.description}</span>
                    <kbd className="ml-3 shrink-0 px-2 py-0.5 rounded border border-line-subtle bg-surface-2 font-mono text-[11px] text-fg">
                      {row.keys}
                    </kbd>
                  </li>
                ))}
              </ul>
            </section>
          ))}
        </div>
      </div>
    </div>
  );
}
