import { useEffect, useState } from 'react';
import {
  assertionsFromSample,
  evaluateAssertions,
  type SampleResult,
} from '@/api/assertions';
import { useTabsStore } from '@/stores/tabs-store';
import type { Assertion } from '@/api/types';

type Strictness = 'strict' | 'loose' | 'required-only';

const STRICTNESS_OPTIONS: { value: Strictness; label: string; help: string }[] = [
  {
    value: 'strict',
    label: 'Strict',
    help: 'Every top-level key required; exact types. Loud regressions.',
  },
  {
    value: 'required-only',
    label: 'Required-only',
    help: 'Keys must be present, but values may be null. Presence guard.',
  },
  {
    value: 'loose',
    label: 'Loose',
    help: 'No required keys; nullable types. Shape sanity check only.',
  },
];

/**
 * Modal triggered from the response viewer after a successful run.
 *
 * Flow:
 *   1. Open with a strictness default of 'strict' and fetch the schema
 *      preview from `POST /api/assertions/from-sample`.
 *   2. The user can swap strictness; the preview re-fetches.
 *   3. Confirm appends a `body.schema` matcher (operator='schema',
 *      expected=<inline JSON string of the schema>) plus the two default
 *      matchers (status, response_time_ms) to `tab.assertions`. Because
 *      those rows were synthesised from the response sitting in
 *      `tab.lastResult`, they evaluate to PASS immediately — the user
 *      sees a green strip the next time the panel renders.
 *
 * Pattern matches `curl-import-dialog.tsx`: Escape to close, backdrop
 * click closes, body is a single column with a sticky footer.
 */
export function SaveAsExpectedDialog({
  tabId,
  responseBody,
  responseStatus,
  timingMs,
  onClose,
}: {
  tabId: string;
  responseBody: string;
  responseStatus: number;
  timingMs: number;
  onClose: () => void;
}) {
  const [strictness, setStrictness] = useState<Strictness>('strict');
  const [preview, setPreview] = useState<SampleResult | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);

  // Fetch the preview on open and whenever strictness changes. Cancelled
  // by a stale-flag closure if the user toggles strictness mid-flight —
  // the older request's setState calls become no-ops.
  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    setError(null);
    assertionsFromSample({
      response_body: responseBody,
      response_status: responseStatus,
      timing_ms: timingMs,
      strictness,
    })
      .then((r) => {
        if (cancelled) return;
        setPreview(r);
        setLoading(false);
      })
      .catch((e: unknown) => {
        if (cancelled) return;
        setError(e instanceof Error ? e.message : 'Failed to generate schema');
        setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [strictness, responseBody, responseStatus, timingMs]);

  const onConfirm = () => {
    if (!preview) return;
    const tab = useTabsStore.getState().tabs.find((t) => t.id === tabId);
    if (!tab) return;

    // The schema matcher carries the inline JSON in `expected` per the
    // Task 4 contract — the backend's JsonSchemaEvaluator decodes it.
    const schemaRow: Assertion = {
      id: makeId(),
      matcher: 'body.schema',
      operator: 'schema',
      expected: JSON.stringify(preview.schema),
    };

    const defaultRows: Assertion[] = preview.matchers.map((m) => ({
      id: makeId(),
      matcher: m.matcher as Assertion['matcher'],
      operator: m.operator,
      expected: m.expected,
      ...(m.target_meta ? { target_meta: m.target_meta as Assertion['target_meta'] } : {}),
    }));

    const nextAssertions = [...tab.assertions, schemaRow, ...defaultRows];
    useTabsStore.getState().updateTab(tabId, { assertions: nextAssertions });

    // Fire-and-forget server-side dry-run so the response viewer's
    // pass/fail strip flips green against the response that generated
    // the matchers — without waiting for the next /runs round-trip.
    // Errors are swallowed: the rows are already appended; the strip
    // simply keeps its previous state.
    const last = tab.lastResult;
    if (last && last.status !== null) {
      void evaluateAssertions({
        response_status: last.status,
        response_headers: last.headers,
        response_body: last.body,
        timing_ms: last.timing_ms,
        assertions: nextAssertions,
      })
        .then((r) => {
          const current = useTabsStore.getState().tabs.find((t) => t.id === tabId);
          if (!current || !current.lastResult) return;
          useTabsStore.getState().setResult(tabId, {
            ...current.lastResult,
            evaluation: r.evaluation,
          });
        })
        .catch(() => {
          // Intentionally swallowed — see comment above.
        });
    }

    onClose();
  };

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Save response as expected sample"
      className="fixed inset-0 z-50 flex items-start justify-center bg-black/50 p-6 pt-[10vh]"
      onClick={onClose}
    >
      <div
        className="w-full max-w-3xl bg-surface border border-line rounded-lg shadow-2xl flex flex-col max-h-[80vh] overflow-hidden"
        onClick={(e) => e.stopPropagation()}
      >
        <header className="px-4 py-3 border-b border-line-subtle">
          <div className="text-sm font-semibold text-fg">
            Save current response as expected sample
          </div>
          <div className="text-[11px] text-fg-subtle mt-0.5">
            Generates a JSON Schema + default matchers from this response and
            appends them to the request's Tests tab.
          </div>
        </header>

        <div className="flex-1 overflow-auto px-4 py-3 text-xs text-fg space-y-3">
          <fieldset className="space-y-1">
            <legend className="text-fg-muted text-[11px] uppercase tracking-wide mb-1">
              Strictness
            </legend>
            <div className="grid grid-cols-3 gap-2">
              {STRICTNESS_OPTIONS.map((opt) => {
                const active = strictness === opt.value;
                return (
                  <label
                    key={opt.value}
                    className={`flex flex-col gap-0.5 px-3 py-2 rounded-md cursor-pointer border ${
                      active
                        ? 'border-accent bg-surface-2 text-fg'
                        : 'border-line-subtle bg-surface hover:bg-surface-hover text-fg-muted'
                    }`}
                  >
                    <input
                      type="radio"
                      name="strictness"
                      value={opt.value}
                      checked={active}
                      onChange={() => setStrictness(opt.value)}
                      className="sr-only"
                    />
                    <span className="font-medium text-fg">{opt.label}</span>
                    <span className="text-[10px] text-fg-subtle leading-snug">
                      {opt.help}
                    </span>
                  </label>
                );
              })}
            </div>
          </fieldset>

          <div>
            <div className="text-fg-muted text-[11px] uppercase tracking-wide mb-1">
              Schema preview
            </div>
            {loading ? (
              <div className="text-fg-subtle italic">Generating…</div>
            ) : error ? (
              <div
                className="rounded-md border border-line-subtle p-2"
                style={{ color: 'var(--pc-status-error)' }}
              >
                {error}
              </div>
            ) : preview ? (
              <pre
                data-testid="schema-preview"
                className="font-mono text-[11px] leading-relaxed bg-surface-2 border border-line-subtle rounded-md p-2 overflow-auto max-h-72 whitespace-pre-wrap break-all"
              >
                {JSON.stringify(preview.schema, null, 2)}
              </pre>
            ) : null}
          </div>

          <div>
            <div className="text-fg-muted text-[11px] uppercase tracking-wide mb-1">
              Default matchers
            </div>
            {preview ? (
              <ul className="space-y-1">
                {preview.matchers.map((m, i) => (
                  <li
                    key={i}
                    className="font-mono text-[11px] bg-surface-2 border border-line-subtle rounded-md px-2 py-1"
                  >
                    <span className="text-fg">{m.matcher}</span>{' '}
                    <span className="text-fg-muted">{m.operator}</span>{' '}
                    <span className="text-fg">{JSON.stringify(m.expected)}</span>
                  </li>
                ))}
              </ul>
            ) : null}
          </div>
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
            disabled={!preview || loading}
            className="px-3 py-1.5 rounded-md text-xs font-semibold bg-accent hover:bg-accent-hover text-accent-text disabled:opacity-50 disabled:cursor-not-allowed"
          >
            Append to tests
          </button>
        </footer>
      </div>
    </div>
  );
}

// crypto.randomUUID is the source of truth for assertion IDs elsewhere
// in the SPA, but it's not available in older jsdom envs. Fall back to
// a Math.random-based ID so vitest stays portable.
function makeId(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  return `a-${Math.random().toString(36).slice(2)}-${Date.now().toString(36)}`;
}
