import { useEffect, useState } from 'react';
import { getRunSession } from '@/api/run-sessions';
import type { RunSessionDetail, RunSessionItem } from '@/api/run-sessions';
import { AssertionsPanel } from '@/components/response-viewer/assertions-panel';
import type { EvaluationResult } from '@/api/types';
import { TimingHistogram } from './timing-histogram';
import { methodTextClass } from '@/lib/method-style';

/**
 * v0.4.2 — workspace-tab report for a completed RunSession.
 *
 * Layout:
 *   - Summary card (totals + duration)
 *   - Timing histogram (p50/p95/p99 markers)
 *   - Failed-only filter toggle
 *   - Per-request expandable rows (full request + response + outcomes)
 *
 * The component does its own fetch via `getRunSession(sessionId)`; the
 * workspace tab only needs to render `<RunReport sessionId={...} />`.
 * Accepts an optional `initial` prop so tests can render synchronously
 * without an API mock.
 */
export function RunReport({ sessionId, initial }: { sessionId: number; initial?: RunSessionDetail }) {
  const [data, setData] = useState<RunSessionDetail | null>(initial ?? null);
  const [error, setError] = useState<string | null>(null);
  const [failedOnly, setFailedOnly] = useState(false);

  useEffect(() => {
    let cancelled = false;
    if (initial) return;
    getRunSession(sessionId)
      .then((d) => {
        if (!cancelled) setData(d);
      })
      .catch((e: Error) => {
        if (!cancelled) setError(e.message ?? 'Failed to load run report');
      });
    return () => {
      cancelled = true;
    };
  }, [sessionId, initial]);

  if (error) {
    return <div className="p-4 text-status-error text-sm">{error}</div>;
  }
  if (data === null) {
    return <div className="p-4 text-fg-subtle text-sm">Loading run report…</div>;
  }

  const items = failedOnly ? data.items.filter((i) => !i.ok) : data.items;
  const timings = data.items
    .map((i) => i.timing_ms)
    .filter((t): t is number => typeof t === 'number' && t >= 0);

  const durationMs =
    data.started_at && data.ended_at
      ? Math.max(0, new Date(data.ended_at).getTime() - new Date(data.started_at).getTime())
      : null;

  return (
    <div className="flex-1 overflow-y-auto p-4 space-y-4" data-testid="run-report">
      <SummaryCard data={data} durationMs={durationMs} />

      <section className="border border-line-subtle rounded bg-surface p-3">
        <h3 className="text-xs uppercase tracking-wide text-fg-subtle mb-2">Timing distribution</h3>
        <TimingHistogram timings={timings} />
      </section>

      <section className="border border-line-subtle rounded bg-surface">
        <header className="flex items-center justify-between px-3 py-2 border-b border-line-subtle">
          <h3 className="text-xs uppercase tracking-wide text-fg-subtle">
            Requests <span className="text-fg-muted normal-case">({items.length})</span>
          </h3>
          <label className="flex items-center gap-1.5 text-xs text-fg-muted cursor-pointer">
            <input
              type="checkbox"
              checked={failedOnly}
              onChange={(e) => setFailedOnly(e.target.checked)}
              data-testid="failed-only-toggle"
            />
            Failed only
          </label>
        </header>
        <ul>
          {items.map((item) => (
            <RequestRow key={item.run_id} item={item} />
          ))}
          {items.length === 0 ? (
            <li className="px-3 py-2 text-xs text-fg-subtle">No matching requests.</li>
          ) : null}
        </ul>
      </section>
    </div>
  );
}

function SummaryCard({ data, durationMs }: { data: RunSessionDetail; durationMs: number | null }) {
  return (
    <section
      className="border border-line-subtle rounded bg-surface p-3 flex items-center gap-6"
      data-testid="summary-card"
    >
      <StatusBadge status={data.status} />
      <Stat label="Total" value={data.total} />
      <Stat label="Passed" value={data.passed} accent="text-status-success" />
      <Stat label="Failed" value={data.failed} accent="text-status-error" />
      {data.skipped > 0 ? <Stat label="Skipped" value={data.skipped} accent="text-fg-muted" /> : null}
      {durationMs !== null ? <Stat label="Duration" value={`${durationMs}ms`} /> : null}
      {data.environment_id ? <Stat label="Env" value={data.environment_id} /> : null}
    </section>
  );
}

function Stat({
  label,
  value,
  accent,
}: {
  label: string;
  value: string | number;
  accent?: string;
}) {
  return (
    <div className="flex flex-col">
      <span className="text-[10px] uppercase tracking-wide text-fg-subtle">{label}</span>
      <span className={`text-lg font-semibold ${accent ?? 'text-fg'}`}>{value}</span>
    </div>
  );
}

function StatusBadge({ status }: { status: string }) {
  const map: Record<string, string> = {
    running: 'bg-accent/20 text-accent',
    passed: 'bg-status-success/20 text-status-success',
    failed: 'bg-status-error/20 text-status-error',
    aborted: 'bg-fg-muted/20 text-fg-muted',
    pending: 'bg-fg-muted/20 text-fg-muted',
  };
  return (
    <span
      data-testid="status-badge"
      className={`px-2 py-0.5 rounded text-[10px] font-bold uppercase ${
        map[status] ?? 'bg-fg-muted/20 text-fg-muted'
      }`}
    >
      {status}
    </span>
  );
}

function RequestRow({ item }: { item: RunSessionItem }) {
  const [open, setOpen] = useState(false);
  // Reuse the v0.3 AssertionsPanel by reconstituting an EvaluationResult
  // from the saved outcomes — saves the user from a second component
  // shape to learn.
  const evaluation: EvaluationResult | null =
    item.outcomes.length > 0
      ? {
          passed: item.ok,
          outcomes: item.outcomes.map((o, idx) => ({
            id: o.id ?? `outcome-${idx}`,
            matcher: o.matcher as EvaluationResult['outcomes'][number]['matcher'],
            operator: o.operator,
            expected: o.expected,
            actual: o.actual,
            ok: o.ok,
            reason: o.reason,
          })),
          extracted: {},
        }
      : null;

  return (
    <li className="border-b border-line-subtle last:border-b-0" data-testid="request-row" data-ok={item.ok ? '1' : '0'}>
      <button
        onClick={() => setOpen((v) => !v)}
        className="w-full text-left px-3 py-2 flex items-center gap-2 hover:bg-surface-hover"
      >
        <span
          className={`w-2 h-2 rounded-full ${item.ok ? 'bg-status-success' : 'bg-status-error'}`}
          aria-hidden
        />
        <span className={`text-[10px] font-bold w-12 shrink-0 ${methodTextClass(item.method)}`}>
          {item.method}
        </span>
        <span className="text-xs flex-1 truncate text-fg">{item.request_name ?? item.url_raw}</span>
        {item.response_status != null ? (
          <span className="text-xs font-mono text-fg-muted">{item.response_status}</span>
        ) : item.error_kind ? (
          <span className="text-xs font-mono text-status-error">{item.error_kind}</span>
        ) : null}
        {item.timing_ms != null ? (
          <span className="text-xs text-fg-subtle w-14 text-right">{item.timing_ms}ms</span>
        ) : null}
        <span className="text-fg-subtle text-xs w-3 text-right">{open ? '▾' : '▸'}</span>
      </button>
      {open ? (
        <div className="px-3 pb-3 pt-1 space-y-2 text-xs">
          <div>
            <div className="text-[10px] uppercase tracking-wide text-fg-subtle">URL</div>
            <div className="font-mono break-all">{item.url_resolved}</div>
          </div>
          {item.error_message ? (
            <div className="text-status-error font-mono break-all">{item.error_message}</div>
          ) : null}
          {item.response_body ? (
            <div>
              <div className="text-[10px] uppercase tracking-wide text-fg-subtle">Response body</div>
              <pre className="bg-surface-2 rounded p-2 overflow-x-auto max-h-48 font-mono text-[11px]">
                {item.response_body}
              </pre>
            </div>
          ) : null}
          {evaluation ? (
            <div>
              <div className="text-[10px] uppercase tracking-wide text-fg-subtle mb-1">Assertions</div>
              <AssertionsPanel evaluation={evaluation} />
            </div>
          ) : null}
        </div>
      ) : null}
    </li>
  );
}
