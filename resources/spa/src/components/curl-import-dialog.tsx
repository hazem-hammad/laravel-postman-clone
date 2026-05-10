import { useEffect, useMemo } from 'react';
import { parseCurl } from '@/lib/parse-curl';
import { useTabsStore } from '@/stores/tabs-store';
import { methodTextClass } from '@/lib/method-style';

/**
 * Modal that previews the result of `parseCurl(text)` so the user can
 * confirm they want to overwrite the active tab. We intentionally show
 * the parsed shape (method/url/headers/params/body summary/auth) plus
 * the warnings list so a paste of `curl ... -k -L` doesn't silently
 * lose flags — the user sees them in the preview.
 *
 * Confirm dispatches a single `updateTab` patch so the existing tab
 * dirty-tracking and Save/Restore wiring picks it up automatically.
 * Cancel does nothing — the URL bar's existing value is untouched.
 */
export function CurlImportDialog({
  tabId,
  text,
  onClose,
}: {
  tabId: string;
  text: string;
  onClose: () => void;
}) {
  const updateTab = useTabsStore((s) => s.updateTab);
  // Parsing is pure and cheap — but text won't change while the dialog
  // is open, so memo just to skip the body-summary stringify.
  const parsed = useMemo(() => parseCurl(text), [text]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);

  const onConfirm = () => {
    updateTab(tabId, {
      method: parsed.method,
      url: parsed.url,
      headers: parsed.headers,
      params: parsed.params,
      bodyMode: parsed.body_mode,
      body: parsed.body,
      // Auth: only patch if the parser actually produced a scheme.
      // `parseCurl` only knows how to emit basic auth today; widen
      // the conditional when more schemes ship.
      ...(parsed.auth?.type === 'basic'
        ? {
            auth: {
              type: 'basic' as const,
              username: String(parsed.auth.username ?? ''),
              password: String(parsed.auth.password ?? ''),
            },
          }
        : {}),
    });
    onClose();
  };

  const bodySummary = describeBody(parsed.body_mode, parsed.body);

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Import cURL command"
      className="fixed inset-0 z-50 flex items-start justify-center bg-black/50 p-6 pt-[10vh]"
      onClick={onClose}
    >
      <div
        className="w-full max-w-2xl bg-surface border border-line rounded-lg shadow-2xl flex flex-col max-h-[80vh] overflow-hidden"
        onClick={(e) => e.stopPropagation()}
      >
        <header className="px-4 py-3 border-b border-line-subtle">
          <div className="text-sm font-semibold text-fg">Import cURL command</div>
          <div className="text-[11px] text-fg-subtle mt-0.5">
            Confirm to replace the current request in this tab. Cancel to keep editing.
          </div>
        </header>

        <div className="flex-1 overflow-auto px-4 py-3 text-xs text-fg space-y-3">
          <Row label="Method">
            <span className={`font-bold ${methodTextClass(parsed.method)}`}>{parsed.method}</span>
          </Row>
          <Row label="URL">
            <span className="font-mono break-all">{parsed.url || <em className="text-fg-subtle">(empty)</em>}</span>
          </Row>
          <Row label="Headers">
            {parsed.headers.length === 0 ? (
              <em className="text-fg-subtle">none</em>
            ) : (
              <ul className="list-none m-0 p-0 space-y-0.5">
                {parsed.headers.map((h, i) => (
                  <li key={i} className="font-mono">
                    <span className="text-fg-muted">{h.key}:</span> {h.value}
                  </li>
                ))}
              </ul>
            )}
          </Row>
          <Row label="Query params">
            {parsed.params.length === 0 ? (
              <em className="text-fg-subtle">none</em>
            ) : (
              <ul className="list-none m-0 p-0 space-y-0.5">
                {parsed.params.map((p, i) => (
                  <li key={i} className="font-mono">
                    <span className="text-fg-muted">{p.key}=</span>{p.value}
                  </li>
                ))}
              </ul>
            )}
          </Row>
          <Row label="Body">
            <span className="font-mono whitespace-pre-wrap break-all">{bodySummary}</span>
          </Row>
          <Row label="Auth">
            {parsed.auth ? (
              <span className="font-mono">{parsed.auth.type}</span>
            ) : (
              <em className="text-fg-subtle">none</em>
            )}
          </Row>
          {parsed.warnings.length > 0 ? (
            <div className="rounded-md border border-line-subtle bg-surface-2 p-2">
              <div className="text-[11px] font-semibold text-fg-muted mb-1">Warnings</div>
              <ul className="list-disc list-inside m-0 p-0 space-y-0.5 text-[11px] text-fg-muted">
                {parsed.warnings.map((w, i) => (
                  <li key={i}>{w}</li>
                ))}
              </ul>
            </div>
          ) : null}
        </div>

        <footer className="px-4 py-3 border-t border-line-subtle flex items-center justify-end gap-2 bg-surface-2">
          <button
            type="button"
            onClick={onClose}
            className="px-3 py-1.5 rounded-md text-xs font-medium border border-line-subtle bg-surface hover:bg-surface-hover text-fg"
          >
            Cancel
          </button>
          <button
            type="button"
            onClick={onConfirm}
            disabled={!parsed.url}
            className="px-3 py-1.5 rounded-md text-xs font-semibold bg-accent hover:bg-accent-hover text-accent-text disabled:opacity-50 disabled:cursor-not-allowed"
          >
            Import
          </button>
        </footer>
      </div>
    </div>
  );
}

function Row({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="grid grid-cols-[7rem_1fr] gap-3 items-start">
      <div className="text-fg-muted text-[11px] uppercase tracking-wide pt-0.5">{label}</div>
      <div className="min-w-0">{children}</div>
    </div>
  );
}

/**
 * Render the body in a one-glance summary that matches the body editor's
 * shape: a string for raw/binary, a row count for urlencoded/form-data.
 * The full body surfaces in the body tab once the user confirms.
 */
function describeBody(mode: ReturnType<typeof parseCurl>['body_mode'], body: unknown): string {
  if (mode === null) return '(none)';
  if (mode === 'raw') {
    const s = typeof body === 'string' ? body : '';
    if (!s) return '(empty raw body)';
    if (s.length > 500) return s.slice(0, 500) + '…';
    return s;
  }
  if (mode === 'binary') {
    const path = typeof body === 'string' ? body : '';
    return path ? `binary @ ${path}` : '(binary, no path)';
  }
  if (mode === 'urlencoded' || mode === 'form-data') {
    const rows = Array.isArray(body) ? body : [];
    return `${mode} — ${rows.length} ${rows.length === 1 ? 'row' : 'rows'}`;
  }
  return '';
}
