import { useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import Fuse from 'fuse.js';
import { useUiStore } from '@/stores/ui-store';
import { useTabsStore } from '@/stores/tabs-store';
import { useChainsStore } from '@/stores/chains-store';
import { useCollectionsStore } from '@/stores/collections-store';
import { _hotkeyActions } from '@/lib/use-global-hotkeys';

/**
 * v0.7.5 — Command palette. Centered modal, opened via Cmd-K (or by the
 * "Open command palette" affordance the help overlay surfaces). Every
 * command here is also reachable from regular UI — the palette is purely
 * a keyboard-first accelerator, not a hiding spot for power-user features.
 *
 * Architecture: a flat `Command[]` list is generated from the current
 * store snapshots (tabs, chains, collections). Fuse drives the fuzzy
 * filter; up/down arrows move the highlighted row; Enter runs the
 * command's `action`; Esc closes the palette.
 */
type Command = {
  id: string;
  label: string;
  /** Optional short hint shown right-aligned, e.g. "tab" or "chain". */
  hint?: string;
  action: () => void;
};

export function CommandPalette() {
  const open = useUiStore((s) => s.commandPaletteOpen);
  const setOpen = useUiStore((s) => s.setCommandPaletteOpen);
  const toggleEnv = useUiStore((s) => s.toggleEnvPanel);
  const toggleSettings = useUiStore((s) => s.toggleSettingsPanel);
  const setHelpOpen = useUiStore((s) => s.setHelpOverlayOpen);

  const tabs = useTabsStore((s) => s.tabs);
  const setActiveTab = useTabsStore((s) => s.setActive);
  const openRequestTab = useTabsStore((s) => s.openRequestTab);

  const chains = useChainsStore((s) => s.chains);
  const collections = useCollectionsStore((s) => s.entries);
  const navigate = useNavigate();

  const [query, setQuery] = useState('');
  const [highlight, setHighlight] = useState(0);
  const inputRef = useRef<HTMLInputElement>(null);

  // Reset query/highlight whenever the palette opens — a stale filter from
  // the previous invocation is more annoying than the cost of retyping.
  useEffect(() => {
    if (open) {
      setQuery('');
      setHighlight(0);
      // Focus on the next tick so the input is actually mounted.
      queueMicrotask(() => inputRef.current?.focus());
    }
  }, [open]);

  const commands: Command[] = useMemo(() => {
    const list: Command[] = [];

    list.push({
      id: 'new-tab',
      label: 'New tab',
      action: () => {
        openRequestTab({
          collectionId: null,
          requestId: null,
          name: 'Untitled',
          method: 'GET',
          url: '',
          headers: [],
          params: [],
          bodyMode: null,
          body: null,
        });
      },
    });

    list.push({
      id: 'send-request',
      label: 'Send request',
      hint: 'Cmd-Enter',
      // Routes through the same module-level registry the hotkey hook
      // uses so the workspace's `send()` (which closes over the active
      // tab's live state) stays the single source of truth. No-op when
      // no request tab is currently active.
      action: () => _hotkeyActions.sendActiveRequest(),
    });

    list.push({
      id: 'open-env-overrides',
      label: 'Open environment overrides',
      action: () => toggleEnv(),
    });
    list.push({
      id: 'open-settings',
      label: 'Open settings',
      action: () => toggleSettings(),
    });
    list.push({
      id: 'toggle-theme',
      label: 'Toggle theme',
      action: () => toggleDataTheme(),
    });
    list.push({
      id: 'open-help',
      label: 'Open help',
      hint: 'Cmd-/',
      action: () => setHelpOpen(true),
    });

    // "Open request…" — every existing tab is offered as a quick-switch
    // entry. Most recent first (tabs are stored in append order, so we
    // reverse to put the latest near the top).
    for (let i = tabs.length - 1; i >= 0; i--) {
      const t = tabs[i];
      list.push({
        id: `tab:${t.id}`,
        label: `Switch to tab: ${t.name || t.url || '(untitled)'}`,
        hint: 'tab',
        action: () => setActiveTab(t.id),
      });
    }

    // "Run chain…"
    for (const c of chains) {
      list.push({
        id: `chain:${c.id}`,
        label: `Run chain: ${c.name}`,
        hint: 'chain',
        action: () => navigate(`/chains/${c.id}`),
      });
    }

    // "Run folder…" — collection-level entry points. The user picks the
    // collection here; the runner UI in the sidebar handles drill-down.
    for (const c of collections) {
      list.push({
        id: `run-collection:${c.id}`,
        label: `Run collection: ${c.name}`,
        hint: 'run',
        action: () => {
          window.dispatchEvent(
            new CustomEvent('postman-clone:open-run-modal', {
              detail: { collectionId: c.id, label: `Run collection: ${c.name}` },
            }),
          );
        },
      });
    }

    return list;
  }, [
    tabs,
    chains,
    collections,
    setActiveTab,
    openRequestTab,
    navigate,
    toggleEnv,
    toggleSettings,
    setHelpOpen,
  ]);

  const filtered = useMemo(() => {
    const q = query.trim();
    if (q === '') return commands;
    const fuse = new Fuse(commands, {
      keys: [{ name: 'label', weight: 1 }],
      threshold: 0.4,
      ignoreLocation: true,
    });
    return fuse.search(q).map((r) => r.item);
  }, [query, commands]);

  // Clamp the highlighted index whenever the filter changes — a stale
  // highlight past the end of the new list would render an invisible
  // selection and confuse the Enter handler.
  useEffect(() => {
    if (highlight >= filtered.length) setHighlight(0);
  }, [filtered, highlight]);

  if (!open) return null;

  const runHighlighted = () => {
    const cmd = filtered[highlight];
    if (!cmd) return;
    setOpen(false);
    // Defer so the close transition / focus return runs before any
    // navigation or panel toggles. queueMicrotask is enough — Enter
    // shouldn't feel laggy.
    queueMicrotask(() => cmd.action());
  };

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Command palette"
      className="fixed inset-0 z-50 flex items-start justify-center pt-[15vh] bg-black/40"
      onClick={() => setOpen(false)}
    >
      <div
        className="w-full max-w-xl mx-4 bg-surface border border-line rounded-lg shadow-xl overflow-hidden"
        onClick={(e) => e.stopPropagation()}
      >
        <input
          ref={inputRef}
          value={query}
          onChange={(e) => {
            setQuery(e.target.value);
            setHighlight(0);
          }}
          onKeyDown={(e) => {
            if (e.key === 'Escape') {
              e.preventDefault();
              setOpen(false);
              return;
            }
            if (e.key === 'ArrowDown') {
              e.preventDefault();
              setHighlight((h) => Math.min(h + 1, Math.max(filtered.length - 1, 0)));
              return;
            }
            if (e.key === 'ArrowUp') {
              e.preventDefault();
              setHighlight((h) => Math.max(h - 1, 0));
              return;
            }
            if (e.key === 'Enter') {
              e.preventDefault();
              runHighlighted();
              return;
            }
          }}
          placeholder="Type a command…"
          className="w-full px-4 py-3 bg-transparent text-fg placeholder:text-fg-subtle outline-none border-b border-line-subtle text-sm"
        />
        <ul
          role="listbox"
          aria-label="Commands"
          className="max-h-[50vh] overflow-y-auto"
        >
          {filtered.length === 0 ? (
            <li className="px-4 py-3 text-sm text-fg-subtle">No commands match.</li>
          ) : (
            filtered.map((cmd, i) => (
              <li
                key={cmd.id}
                role="option"
                aria-selected={i === highlight}
                onMouseEnter={() => setHighlight(i)}
                onClick={() => {
                  setHighlight(i);
                  runHighlighted();
                }}
                className={`flex items-center justify-between px-4 py-2 text-sm cursor-pointer ${
                  i === highlight
                    ? 'bg-surface-hover text-fg'
                    : 'text-fg hover:bg-surface-hover'
                }`}
              >
                <span className="truncate">{cmd.label}</span>
                {cmd.hint ? (
                  <span className="ml-3 shrink-0 text-[11px] text-fg-subtle font-mono">
                    {cmd.hint}
                  </span>
                ) : null}
              </li>
            ))
          )}
        </ul>
      </div>
    </div>
  );
}

/**
 * Toggle the document's data-theme attribute between 'light' and 'dark'.
 * Styled selectors in `styles/index.css` already cover both modes; flipping
 * the attribute is enough to repaint. Defaults to 'light' if the current
 * value is unset or unrecognised (matches the CSS fallback).
 */
function toggleDataTheme() {
  if (typeof document === 'undefined') return;
  const root = document.documentElement;
  const current = root.getAttribute('data-theme');
  const next = current === 'light' ? 'dark' : 'light';
  root.setAttribute('data-theme', next);
}
