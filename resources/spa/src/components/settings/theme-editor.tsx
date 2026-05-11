import { useEffect, useMemo, useRef, useState } from 'react';
import { getTheme, resetTheme, saveTheme, type ThemePayload } from '@/api/theme';
import { getRuntime } from '@/lib/runtime';
import { useUiStore } from '@/stores/ui-store';

/**
 * v0.7.7 — settings drawer for the editable `--pc-*` design tokens.
 *
 * The drawer renders one `<input type="color">` per token returned by
 * `GET /api/theme`. Every change writes immediately to
 * `document.documentElement.style` so the SPA re-paints with the new
 * colour even before the user clicks Save (live preview). Save persists
 * the full token map to `storage/postman-clone/theme.local.json` via
 * `PUT /api/theme`; Reset wipes the override file via `DELETE` and
 * re-applies the config defaults to the document root.
 *
 * The Blade shell already inlines the merged tokens on first paint so
 * the user never sees a flash of the bare config defaults on reload —
 * this drawer only mutates them at runtime.
 */
export function ThemeEditor() {
  const open = useUiStore((s) => s.settingsPanelOpen);
  const close = useUiStore((s) => s.toggleSettingsPanel);

  if (!open) return null;

  return (
    <>
      <div
        className="fixed inset-0 bg-black/60 z-40"
        onClick={close}
        aria-hidden
      />
      <aside
        className="fixed right-0 top-0 bottom-0 w-[28rem] bg-surface z-50 border-l border-line flex flex-col shadow-2xl text-fg"
        role="dialog"
        aria-label="Theme settings"
      >
        <header className="px-4 h-12 border-b border-line-subtle flex items-center justify-between">
          <h2 className="font-semibold text-fg">Theme</h2>
          <button
            onClick={close}
            className="text-fg-muted hover:text-fg w-7 h-7 rounded hover:bg-surface-hover flex items-center justify-center text-xl leading-none"
            aria-label="Close panel"
          >
            ×
          </button>
        </header>
        <ThemeEditorBody />
      </aside>
    </>
  );
}

function ThemeEditorBody() {
  // Seed the form from the bootstrap tokens map (which the Blade shell
  // already inlined into `window.__POSTMAN_CLONE__`). We refresh from
  // GET /api/theme on mount so the "defaults" map is available for the
  // per-token Reset affordance below.
  const seed = useMemo<Record<string, string>>(() => {
    const t = getRuntime().theme.tokens ?? {};
    return { ...t };
  }, []);

  const [tokens, setTokens] = useState<Record<string, string>>(seed);
  const [defaults, setDefaults] = useState<Record<string, string>>(seed);
  const [status, setStatus] = useState<'idle' | 'saving' | 'saved' | 'error'>('idle');
  const [error, setError] = useState<string | null>(null);
  const savedTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  // Refresh from the server on mount so the "defaults" map is populated
  // (the bootstrap blob only carries the merged tokens, not the bare
  // defaults). Best-effort; if the call fails we keep the seeded values.
  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        const payload = await getTheme();
        if (cancelled) return;
        setTokens(payload.tokens);
        setDefaults(payload.defaults ?? payload.tokens);
      } catch {
        // Keep the bootstrap-seeded values; the editor is still usable.
      }
    })();
    return () => {
      cancelled = true;
    };
  }, []);

  useEffect(() => {
    return () => {
      if (savedTimer.current) clearTimeout(savedTimer.current);
    };
  }, []);

  const setToken = (name: string, value: string) => {
    setTokens((t) => ({ ...t, [name]: value }));
    // Live preview — write straight to the document root so the rest of
    // the SPA repaints immediately.
    if (typeof document !== 'undefined') {
      document.documentElement.style.setProperty(name, value);
    }
  };

  const applyToDocument = (next: Record<string, string>) => {
    if (typeof document === 'undefined') return;
    for (const [name, value] of Object.entries(next)) {
      document.documentElement.style.setProperty(name, value);
    }
  };

  const flashSaved = () => {
    setStatus('saved');
    if (savedTimer.current) clearTimeout(savedTimer.current);
    savedTimer.current = setTimeout(() => setStatus('idle'), 1800);
  };

  const handleSave = async () => {
    setStatus('saving');
    setError(null);
    try {
      const payload: ThemePayload = await saveTheme(tokens);
      setTokens(payload.tokens);
      applyToDocument(payload.tokens);
      flashSaved();
    } catch (e) {
      setStatus('error');
      setError(e instanceof Error ? e.message : 'Could not save theme');
    }
  };

  const handleReset = async () => {
    setStatus('saving');
    setError(null);
    try {
      const payload: ThemePayload = await resetTheme();
      setTokens(payload.tokens);
      // Clear the inline runtime overrides so the document root falls
      // back to the freshly-rendered defaults from the server.
      if (typeof document !== 'undefined') {
        for (const name of Object.keys(tokens)) {
          document.documentElement.style.removeProperty(name);
        }
      }
      applyToDocument(payload.tokens);
      flashSaved();
    } catch (e) {
      setStatus('error');
      setError(e instanceof Error ? e.message : 'Could not reset theme');
    }
  };

  const entries = Object.entries(tokens);

  return (
    <div className="flex-1 overflow-auto p-4 flex flex-col gap-4">
      <div className="text-xs text-fg-muted leading-relaxed">
        Per-developer overrides for the <code className="font-mono text-fg">--pc-*</code> design
        tokens. Stored in{' '}
        <code className="px-1.5 py-0.5 bg-surface-2 border border-line-subtle rounded text-fg">
          storage/postman-clone/theme.local.json
        </code>{' '}
        (gitignored). Changes preview live; click Save to persist.
      </div>

      {entries.length === 0 ? (
        <div className="text-sm text-fg-muted">No theme tokens configured.</div>
      ) : (
        <ul className="flex flex-col gap-2">
          {entries.map(([name, value]) => (
            <li
              key={name}
              className="flex items-center gap-3 px-2 py-1.5 rounded border border-line-subtle bg-surface-2"
            >
              <code className="font-mono text-xs text-fg flex-1 truncate" title={name}>
                {name}
              </code>
              <input
                type="color"
                aria-label={name}
                value={normaliseColorForPicker(value)}
                onChange={(e) => setToken(name, e.target.value)}
                className="w-8 h-8 rounded border border-line bg-transparent cursor-pointer"
              />
              <input
                type="text"
                aria-label={`${name} value`}
                value={value}
                onChange={(e) => setToken(name, e.target.value)}
                className="w-24 bg-surface border border-line-subtle rounded px-2 py-1 text-xs font-mono text-fg focus:border-line outline-none"
              />
              {defaults[name] !== undefined && defaults[name] !== value ? (
                <button
                  onClick={() => setToken(name, defaults[name])}
                  className="text-fg-subtle hover:text-fg text-xs"
                  title="Reset this token to its default"
                >
                  ↺
                </button>
              ) : null}
            </li>
          ))}
        </ul>
      )}

      <div className="flex items-center gap-2 pt-2 border-t border-line-subtle">
        <button
          onClick={handleSave}
          disabled={status === 'saving'}
          className="text-xs px-3 py-1.5 rounded-md bg-primary text-primary-text font-medium hover:opacity-90 disabled:opacity-50"
        >
          {status === 'saving' ? 'Saving…' : 'Save'}
        </button>
        <button
          onClick={handleReset}
          disabled={status === 'saving'}
          className="text-xs px-3 py-1.5 rounded-md border border-line-subtle bg-surface-2 text-fg hover:bg-surface-hover disabled:opacity-50"
        >
          Reset to defaults
        </button>
        {status === 'saved' ? (
          <span
            role="status"
            className="text-[11px] px-2 py-1 rounded bg-status-success-bg text-status-success font-medium transition-opacity"
          >
            Saved
          </span>
        ) : null}
        {status === 'error' && error ? (
          <span
            role="alert"
            className="text-[11px] px-2 py-1 rounded bg-status-error-bg text-status-error font-medium"
          >
            {error}
          </span>
        ) : null}
      </div>
    </div>
  );
}

// `<input type="color">` only renders `#rrggbb`. Tokens stored in the
// theme file may be any CSS colour string — short hex, named colours,
// `rgb()`, etc. We expand short hex to its 6-char form so the picker
// shows the right swatch, and fall back to a neutral black for shapes
// the picker can't represent (the adjacent text input is still editable).
function normaliseColorForPicker(value: string): string {
  const v = value.trim();
  if (/^#[0-9a-fA-F]{6}$/.test(v)) return v.toLowerCase();
  if (/^#[0-9a-fA-F]{3}$/.test(v)) {
    const hex = v.slice(1);
    return (
      '#' +
      hex
        .split('')
        .map((c) => c + c)
        .join('')
    ).toLowerCase();
  }
  return '#000000';
}
