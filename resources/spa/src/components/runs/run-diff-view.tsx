import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { showRunDiff } from '@/api/history';
import { methodTextClass } from '@/lib/method-style';
import type {
  RunDiffEntry,
  RunDiffHeaderEntry,
  RunDiffPayload,
  RunDiffSide,
} from '@/api/types';

/**
 * v0.5.8 — side-by-side diff view between two stored runs.
 *
 * Mounted at `/runs/:a/diff/:b`. Fetches `GET /api/runs/diff?a=…&b=…`
 * and renders four blocks: a status row (two pills with an arrow between),
 * a header-change table, a structural JSON body diff, and the raw bodies
 * side-by-side when the body wasn't valid JSON.
 *
 * `initial` lets vitest render synchronously without faking fetch.
 */
export function RunDiffView({ initial }: { initial?: RunDiffPayload } = {}) {
  const { a, b } = useParams<{ a: string; b: string }>();
  const [data, setData] = useState<RunDiffPayload | null>(initial ?? null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (initial) return;
    if (!a || !b) return;
    let cancelled = false;
    showRunDiff(Number(a), Number(b))
      .then((d) => {
        if (!cancelled) setData(d);
      })
      .catch((e: Error) => {
        if (!cancelled) setError(e.message ?? 'Failed to load diff');
      });
    return () => {
      cancelled = true;
    };
  }, [a, b, initial]);

  if (error) {
    return (
      <div className="p-6 text-sm text-status-error" data-testid="run-diff-error">
        {error}
      </div>
    );
  }

  if (!data) {
    return (
      <div className="p-6 text-sm text-fg-subtle" data-testid="run-diff-loading">
        Loading diff…
      </div>
    );
  }

  return (
    <div
      className="h-full flex flex-col overflow-y-auto bg-app text-fg"
      data-testid="run-diff-view"
    >
      <StatusHeader payload={data} />

      <SidePanels left={data.left} right={data.right} />

      <Section title="Header diff">
        <HeaderDiffTable entries={data.header_diff} />
      </Section>

      <Section title="Body diff">
        {data.body_diff ? (
          <BodyDiffTable entries={data.body_diff} />
        ) : (
          <RawBodiesSideBySide left={data.left.body} right={data.right.body} />
        )}
      </Section>
    </div>
  );
}

function StatusHeader({ payload }: { payload: RunDiffPayload }) {
  const { left, right, status_diff } = payload;
  return (
    <header className="px-4 py-3 border-b border-line-subtle bg-surface grid grid-cols-[1fr_auto_1fr] items-center gap-3">
      <div className="flex items-center gap-2 min-w-0" data-testid="run-diff-left-header">
        <span className={`text-xs font-bold ${methodTextClass(left.method)}`}>{left.method}</span>
        <StatusPill status={status_diff.left} />
        <span className="text-xs font-mono truncate text-fg-muted">#{left.run_id}</span>
        <span className="text-xs font-mono truncate text-fg" title={left.url_resolved}>
          {left.url_resolved}
        </span>
      </div>

      <div className="text-fg-subtle text-lg leading-none" aria-hidden="true">
        →
      </div>

      <div className="flex items-center gap-2 min-w-0" data-testid="run-diff-right-header">
        <span className={`text-xs font-bold ${methodTextClass(right.method)}`}>{right.method}</span>
        <StatusPill status={status_diff.right} />
        <span className="text-xs font-mono truncate text-fg-muted">#{right.run_id}</span>
        <span className="text-xs font-mono truncate text-fg" title={right.url_resolved}>
          {right.url_resolved}
        </span>
      </div>
    </header>
  );
}

function StatusPill({ status }: { status: number | null }) {
  if (status == null) {
    return (
      <span
        className="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-status-error/20 text-status-error"
        data-testid="run-diff-status-pill"
      >
        error
      </span>
    );
  }
  const tone =
    status >= 500
      ? 'bg-status-error/20 text-status-error'
      : status >= 400
        ? 'bg-status-warn/20 text-status-warn'
        : 'bg-status-success/20 text-status-success';
  return (
    <span
      className={`px-2 py-0.5 rounded text-[10px] font-bold uppercase ${tone}`}
      data-testid="run-diff-status-pill"
    >
      {status}
    </span>
  );
}

function SidePanels({ left, right }: { left: RunDiffSide; right: RunDiffSide }) {
  return (
    <section className="grid grid-cols-2 border-b border-line-subtle text-xs text-fg-subtle">
      <SidePanel side={left} label="Left" />
      <div className="border-l border-line-subtle">
        <SidePanel side={right} label="Right" />
      </div>
    </section>
  );
}

function SidePanel({ side, label }: { side: RunDiffSide; label: string }) {
  return (
    <div className="px-3 py-2 flex flex-wrap gap-x-4 gap-y-1">
      <span>
        <span className="uppercase tracking-wide text-[10px]">{label}</span>{' '}
        <span className="text-fg">#{side.run_id}</span>
      </span>
      {side.timing_ms != null ? <span>{side.timing_ms}ms</span> : null}
      {side.request_name ? <span>{side.request_name}</span> : null}
      {side.created_at ? <span>{side.created_at}</span> : null}
    </div>
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section className="border-b border-line-subtle">
      <h3 className="px-4 py-2 text-[10px] uppercase tracking-wide text-fg-subtle bg-surface-2">
        {title}
      </h3>
      <div className="bg-surface">{children}</div>
    </section>
  );
}

const kindClass = (kind: RunDiffEntry['kind'] | RunDiffHeaderEntry['kind']): string => {
  switch (kind) {
    case 'added':
      return 'bg-status-success/10 text-status-success';
    case 'removed':
      return 'bg-status-error/10 text-status-error';
    case 'changed':
      return 'bg-status-warn/10 text-status-warn';
    case 'type_changed':
      return 'bg-status-info/10 text-status-info';
  }
};

function HeaderDiffTable({ entries }: { entries: RunDiffHeaderEntry[] }) {
  if (entries.length === 0) {
    return <div className="px-3 py-2 text-xs text-fg-subtle">No header differences.</div>;
  }
  return (
    <table className="w-full text-xs" data-testid="run-diff-header-table">
      <thead>
        <tr className="text-fg-subtle">
          <th className="px-3 py-1 text-left font-medium w-1/4">Header</th>
          <th className="px-3 py-1 text-left font-medium w-1/3">Left</th>
          <th className="px-3 py-1 text-left font-medium w-1/3">Right</th>
          <th className="px-3 py-1 text-left font-medium w-16">Kind</th>
        </tr>
      </thead>
      <tbody>
        {entries.map((e, i) => (
          <tr
            key={`${e.key}-${i}`}
            className={`border-t border-line-subtle ${kindClass(e.kind)}`}
            data-testid={`run-diff-header-row-${e.kind}`}
          >
            <td className="px-3 py-1 font-mono align-top">{e.key}</td>
            <td className="px-3 py-1 font-mono break-all align-top">{e.left ?? ''}</td>
            <td className="px-3 py-1 font-mono break-all align-top">{e.right ?? ''}</td>
            <td className="px-3 py-1 align-top">{e.kind}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

function BodyDiffTable({ entries }: { entries: RunDiffEntry[] }) {
  if (entries.length === 0) {
    return <div className="px-3 py-2 text-xs text-fg-subtle">Bodies are structurally identical.</div>;
  }
  return (
    <table className="w-full text-xs" data-testid="run-diff-body-table">
      <thead>
        <tr className="text-fg-subtle">
          <th className="px-3 py-1 text-left font-medium w-1/4">Path</th>
          <th className="px-3 py-1 text-left font-medium w-1/3">Left</th>
          <th className="px-3 py-1 text-left font-medium w-1/3">Right</th>
          <th className="px-3 py-1 text-left font-medium w-24">Kind</th>
        </tr>
      </thead>
      <tbody>
        {entries.map((e, i) => (
          <tr
            key={`${e.path}-${i}`}
            className={`border-t border-line-subtle ${kindClass(e.kind)}`}
            data-testid={`run-diff-body-row-${e.kind}`}
          >
            <td className="px-3 py-1 font-mono align-top">{e.path}</td>
            <td className="px-3 py-1 font-mono break-all align-top">{renderValue(e.left)}</td>
            <td className="px-3 py-1 font-mono break-all align-top">{renderValue(e.right)}</td>
            <td className="px-3 py-1 align-top">{e.kind}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

function renderValue(v: unknown): string {
  if (v === undefined) return '';
  if (v === null) return 'null';
  if (typeof v === 'string') return v;
  try {
    return JSON.stringify(v);
  } catch {
    return String(v);
  }
}

function RawBodiesSideBySide({ left, right }: { left: string | null; right: string | null }) {
  return (
    <div className="grid grid-cols-2" data-testid="run-diff-raw-bodies">
      <pre className="px-3 py-2 text-xs font-mono whitespace-pre-wrap break-all text-fg border-r border-line-subtle">
        {left ?? ''}
      </pre>
      <pre className="px-3 py-2 text-xs font-mono whitespace-pre-wrap break-all text-fg">
        {right ?? ''}
      </pre>
    </div>
  );
}
