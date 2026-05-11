import { useEffect, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { exportRunBundle, listHistoryForRequest, showRunDetail } from '@/api/history';
import { useTabsStore } from '@/stores/tabs-store';
import { AssertionsPanel } from '@/components/response-viewer/assertions-panel';
import { methodTextClass } from '@/lib/method-style';
import type {
  AssertionOutcome,
  EvaluationResult,
  RunDetailPayload,
  RunRecordSummary,
} from '@/api/types';

/**
 * v0.5.2 — read-only permalink view for a stored Run.
 *
 * Mounted at `/runs/:id`. Fetches the enriched payload via
 * `GET /api/runs/{id}/detail` and renders the request + response + assertion
 * outcomes inline. No editing, no Send. A "Replay" button funnels the
 * captured request shape back into a fresh editable tab and navigates to
 * the main workspace.
 *
 * `initial` lets vitest render synchronously without faking fetch.
 */
export function RunDetailView({ initial }: { initial?: RunDetailPayload } = {}) {
  const { id } = useParams<{ id: string }>();
  const navigate = useNavigate();
  const [data, setData] = useState<RunDetailPayload | null>(initial ?? null);
  const [error, setError] = useState<string | null>(null);
  const [bundleError, setBundleError] = useState<string | null>(null);
  const [bundleBusy, setBundleBusy] = useState(false);
  const [compareOpen, setCompareOpen] = useState(false);
  const [compareCandidates, setCompareCandidates] = useState<RunRecordSummary[] | null>(null);
  const [compareError, setCompareError] = useState<string | null>(null);
  const compareRef = useRef<HTMLDivElement | null>(null);
  const openRequestTab = useTabsStore((s) => s.openRequestTab);

  useEffect(() => {
    if (initial) return;
    if (!id) return;
    let cancelled = false;
    showRunDetail(Number(id))
      .then((d) => {
        if (!cancelled) setData(d);
      })
      .catch((e: Error) => {
        if (!cancelled) setError(e.message ?? 'Failed to load run');
      });
    return () => {
      cancelled = true;
    };
  }, [id, initial]);

  if (error) {
    return (
      <div className="p-6 text-sm text-status-error" data-testid="run-detail-error">
        {error}
      </div>
    );
  }

  if (!data) {
    return (
      <div className="p-6 text-sm text-fg-subtle" data-testid="run-detail-loading">
        Loading run…
      </div>
    );
  }

  const { run, session, collection_name, request_name } = data;

  const onExportBundle = async () => {
    if (!run.id || bundleBusy) return;
    setBundleBusy(true);
    setBundleError(null);
    try {
      const { blob, filename } = await exportRunBundle(run.id);
      // Synthesise an <a download> click. The Blob URL is revoked
      // immediately after to keep the object out of the page's memory.
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = filename;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      URL.revokeObjectURL(url);
    } catch (e) {
      setBundleError(e instanceof Error ? e.message : 'Export failed');
    } finally {
      setBundleBusy(false);
    }
  };

  const onOpenCompare = async () => {
    setCompareOpen((v) => !v);
    if (compareCandidates !== null || !data.run.request_id) return;
    setCompareError(null);
    try {
      const page = await listHistoryForRequest(data.run.request_id, 10);
      // Filter out the current run — comparing a run to itself is a no-op.
      setCompareCandidates(page.data.filter((r) => r.id !== data.run.id));
    } catch (e) {
      setCompareError(e instanceof Error ? e.message : 'Failed to load history');
    }
  };

  const onReplay = () => {
    const payload = (run.request_payload_json ?? {}) as {
      headers?: Array<{ key: string; value: string; disabled?: boolean }>;
      params?: Array<{ key: string; value: string; disabled?: boolean }>;
      body_mode?: string | null;
      body?: unknown;
    };
    openRequestTab({
      collectionId: run.collection_id,
      requestId: run.request_id,
      name: request_name ?? run.request_name ?? `${run.method} ${run.url_raw}`,
      method: run.method,
      url: run.url_raw,
      headers: payload.headers ?? [],
      params: payload.params ?? [],
      bodyMode: payload.body_mode ?? null,
      body: payload.body ?? null,
    });
    navigate('/');
  };

  // The assertions panel reuses the v0.3 component, which expects an
  // `EvaluationResult`. Imported runs save the raw outcomes array on
  // `assertions_json`; rebuild a minimal evaluation around them so the
  // same table renders pass/fail rows here as in the live run view.
  const evaluation: EvaluationResult | null =
    Array.isArray(run.assertions_json) && run.assertions_json.length > 0
      ? {
          passed: run.assertions_json.every((o) => o.ok),
          outcomes: run.assertions_json as AssertionOutcome[],
          extracted: (run.extracted_json as Record<string, unknown> | null) ?? {},
        }
      : null;

  const headers = (run.response_headers_json ?? {}) as Record<string, string[]>;
  const headerRows = Object.entries(headers);

  return (
    <div className="h-full flex flex-col overflow-y-auto bg-app text-fg" data-testid="run-detail-view">
      <header className="px-4 py-3 border-b border-line-subtle bg-surface flex items-center gap-3">
        <span className={`text-xs font-bold ${methodTextClass(run.method)}`}>{run.method}</span>
        <span className="text-sm font-mono truncate flex-1" data-testid="run-detail-url">
          {run.url_resolved}
        </span>
        <StatusBadge status={run.response_status} errorKind={run.error_kind} />
        {run.timing_ms != null ? (
          <span className="text-xs text-fg-subtle">{run.timing_ms}ms</span>
        ) : null}
        <button
          type="button"
          onClick={onExportBundle}
          disabled={bundleBusy}
          className="px-3 py-1 text-xs border border-line rounded hover:bg-surface-hover disabled:opacity-50"
          data-testid="run-detail-export-bundle"
          title="Download a shareable JSON bundle (collection slice + env without secrets + run output)"
        >
          {bundleBusy ? 'Exporting…' : 'Export bundle'}
        </button>
        {run.request_id ? (
          <div className="relative" ref={compareRef}>
            <button
              type="button"
              onClick={onOpenCompare}
              className="px-3 py-1 text-xs border border-line rounded hover:bg-surface-hover"
              data-testid="run-detail-compare"
              title="Compare this run with another run of the same request"
            >
              Compare with…
            </button>
            {compareOpen ? (
              <div
                className="absolute right-0 top-full mt-1 z-10 w-80 bg-surface border border-line rounded shadow-lg max-h-80 overflow-y-auto"
                data-testid="run-detail-compare-menu"
              >
                {compareError ? (
                  <div className="px-3 py-2 text-xs text-status-error">{compareError}</div>
                ) : compareCandidates === null ? (
                  <div className="px-3 py-2 text-xs text-fg-subtle">Loading…</div>
                ) : compareCandidates.length === 0 ? (
                  <div className="px-3 py-2 text-xs text-fg-subtle">
                    No other runs found for this request.
                  </div>
                ) : (
                  <ul>
                    {compareCandidates.map((c) => (
                      <li key={c.id}>
                        <button
                          type="button"
                          className="w-full text-left px-3 py-1.5 text-xs hover:bg-surface-hover flex justify-between gap-2"
                          data-testid={`run-detail-compare-option-${c.id}`}
                          onClick={() => {
                            setCompareOpen(false);
                            navigate(`/runs/${run.id}/diff/${c.id}`);
                          }}
                        >
                          <span className="font-mono truncate">#{c.id}</span>
                          <span className="text-fg-subtle">
                            {c.response_status ?? c.error_kind ?? '—'}
                            {c.timing_ms != null ? ` · ${c.timing_ms}ms` : ''}
                          </span>
                        </button>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            ) : null}
          </div>
        ) : null}
        <button
          type="button"
          onClick={onReplay}
          className="px-3 py-1 text-xs border border-line rounded hover:bg-surface-hover"
          data-testid="run-detail-replay"
        >
          Replay
        </button>
      </header>
      {bundleError ? (
        <div
          className="px-4 py-2 text-xs text-status-error bg-status-error/5 border-b border-line-subtle"
          data-testid="run-detail-export-error"
        >
          {bundleError}
        </div>
      ) : null}

      <section className="px-4 py-2 border-b border-line-subtle text-xs text-fg-subtle flex gap-4 flex-wrap">
        {request_name ? <span>Request: <span className="text-fg">{request_name}</span></span> : null}
        {collection_name ? <span>Collection: <span className="text-fg">{collection_name}</span></span> : null}
        {run.environment_id ? <span>Env: <span className="text-fg">{run.environment_id}</span></span> : null}
        {session ? (
          <span>
            Session: <span className="text-fg">#{session.id}</span> ({session.status})
          </span>
        ) : null}
        {run.created_at ? <span>{run.created_at}</span> : null}
      </section>

      <Panel title="Request">
        <RequestDetails run={run} />
      </Panel>

      <Panel title="Response headers">
        {headerRows.length === 0 ? (
          <div className="px-3 py-2 text-xs text-fg-subtle">No headers captured.</div>
        ) : (
          <table className="w-full text-xs">
            <tbody>
              {headerRows.map(([name, values]) => (
                <tr key={name} className="border-t border-line-subtle">
                  <td className="px-3 py-1.5 font-mono text-fg-muted w-1/3 align-top">{name}</td>
                  <td className="px-3 py-1.5 font-mono text-fg break-all">{values.join(', ')}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Panel>

      <Panel title="Response body">
        {run.response_body == null || run.response_body === '' ? (
          <div className="px-3 py-2 text-xs text-fg-subtle">No body captured.</div>
        ) : (
          <pre className="px-3 py-2 text-xs font-mono whitespace-pre-wrap break-all text-fg">
            {run.response_body}
            {run.response_body_truncated ? (
              <span className="block mt-2 text-fg-subtle">(truncated)</span>
            ) : null}
          </pre>
        )}
      </Panel>

      <Panel title="Assertions">
        <AssertionsPanel evaluation={evaluation} />
      </Panel>
    </div>
  );
}

function Panel({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section className="border-b border-line-subtle">
      <h3 className="px-4 py-2 text-[10px] uppercase tracking-wide text-fg-subtle bg-surface-2">
        {title}
      </h3>
      <div className="bg-surface">{children}</div>
    </section>
  );
}

function RequestDetails({ run }: { run: RunDetailPayload['run'] }) {
  const payload = (run.request_payload_json ?? {}) as {
    headers?: Array<{ key: string; value: string }>;
    params?: Array<{ key: string; value: string }>;
    body_mode?: string | null;
    body?: unknown;
  };
  const headers = payload.headers ?? [];
  const params = payload.params ?? [];

  return (
    <div className="text-xs space-y-3 px-3 py-2">
      <div>
        <div className="text-[10px] uppercase tracking-wide text-fg-subtle mb-1">URL (raw)</div>
        <div className="font-mono break-all text-fg">{run.url_raw}</div>
      </div>
      {headers.length > 0 ? (
        <div>
          <div className="text-[10px] uppercase tracking-wide text-fg-subtle mb-1">Headers</div>
          <table className="w-full">
            <tbody>
              {headers.map((h, i) => (
                <tr key={i} className="border-t border-line-subtle">
                  <td className="px-2 py-1 font-mono text-fg-muted w-1/3 align-top">{h.key}</td>
                  <td className="px-2 py-1 font-mono text-fg break-all">{h.value}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : null}
      {params.length > 0 ? (
        <div>
          <div className="text-[10px] uppercase tracking-wide text-fg-subtle mb-1">Query params</div>
          <table className="w-full">
            <tbody>
              {params.map((p, i) => (
                <tr key={i} className="border-t border-line-subtle">
                  <td className="px-2 py-1 font-mono text-fg-muted w-1/3 align-top">{p.key}</td>
                  <td className="px-2 py-1 font-mono text-fg break-all">{p.value}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : null}
      {payload.body != null ? (
        <div>
          <div className="text-[10px] uppercase tracking-wide text-fg-subtle mb-1">
            Body{payload.body_mode ? ` (${payload.body_mode})` : ''}
          </div>
          <pre className="font-mono whitespace-pre-wrap break-all text-fg">
            {typeof payload.body === 'string' ? payload.body : JSON.stringify(payload.body, null, 2)}
          </pre>
        </div>
      ) : null}
    </div>
  );
}

function StatusBadge({ status, errorKind }: { status: number | null; errorKind: string | null }) {
  if (status == null) {
    return (
      <span className="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-status-error/20 text-status-error">
        {errorKind ?? 'error'}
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
    <span className={`px-2 py-0.5 rounded text-[10px] font-bold uppercase ${tone}`}>{status}</span>
  );
}
