import { useState } from 'react';
import { useEnvironmentsStore } from '@/stores/environments-store';
import { useRunSessionsStore } from '@/stores/run-sessions-store';

/**
 * v0.4.1 — pre-flight modal for a CollectionRunner invocation. The user
 * picks an environment, optional iteration count, and an optional filter
 * expression (`tag:smoke`, `name:auth/login`, or a bare substring); the
 * Run button kicks off the session and switches the modal body to a
 * live progress list driven by SSE.
 */
export type RunModalTarget = {
  collectionId: string;
  folderId?: string | null;
  // When set, the modal pre-populates the filter as `id:<requestId>` so a
  // single request runs without name-collision risk. The user can still
  // edit / clear the filter to broaden the run.
  requestId?: string | null;
  // Display-only label — e.g. "Run collection: Auth" or "Run folder: Auth/login"
  label: string;
};

export function RunModal({ target, onClose }: { target: RunModalTarget; onClose: () => void }) {
  const environments = useEnvironmentsStore((s) => s.environments);
  const activeEnvId = useEnvironmentsStore((s) => s.activeId);

  const [envId, setEnvId] = useState<string | null>(activeEnvId ?? null);
  const [iterations, setIterations] = useState<number>(1);
  const [filter, setFilter] = useState<string>(
    target.requestId ? `id:${target.requestId}` : '',
  );
  const [bail, setBail] = useState<boolean>(false);
  const [error, setError] = useState<string | null>(null);

  const status = useRunSessionsStore((s) => s.status);
  const totals = useRunSessionsStore((s) => s.totals);
  const rows = useRunSessionsStore((s) => s.rows);
  const start = useRunSessionsStore((s) => s.start);
  const abort = useRunSessionsStore((s) => s.abort);
  const reset = useRunSessionsStore((s) => s.reset);

  const onRun = async () => {
    setError(null);
    try {
      await start({
        collection_id: target.collectionId,
        folder_id: target.folderId ?? null,
        environment_id: envId,
        iterations,
        filter: filter.trim() || null,
        bail,
      });
    } catch (e) {
      setError((e as Error).message ?? 'Failed to start run');
    }
  };

  const onCloseClick = () => {
    reset();
    onClose();
  };

  const isFinished = status === 'passed' || status === 'failed' || status === 'aborted';

  return (
    <div
      role="dialog"
      aria-label="Run collection or folder"
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/40"
      onClick={onCloseClick}
    >
      <div
        className="bg-surface text-fg rounded-lg shadow-xl w-[640px] max-w-[90vw] max-h-[80vh] overflow-hidden flex flex-col border border-line-subtle"
        onClick={(e) => e.stopPropagation()}
      >
        <header className="flex items-center justify-between px-4 py-3 border-b border-line-subtle">
          <h2 className="text-sm font-semibold">{target.label}</h2>
          <button
            onClick={onCloseClick}
            aria-label="Close"
            className="text-fg-subtle hover:text-fg text-lg leading-none"
          >
            ×
          </button>
        </header>

        {status === 'idle' ? (
          <div className="p-4 flex flex-col gap-3 text-sm">
            <label className="flex flex-col gap-1">
              <span className="text-xs text-fg-muted">Environment</span>
              <select
                value={envId ?? ''}
                onChange={(e) => setEnvId(e.target.value === '' ? null : e.target.value)}
                className="bg-surface-2 border border-line-subtle rounded px-2 py-1"
              >
                <option value="">(none)</option>
                {environments.map((env) => (
                  <option key={env.id} value={env.id}>
                    {env.id}
                  </option>
                ))}
              </select>
            </label>
            <label className="flex flex-col gap-1">
              <span className="text-xs text-fg-muted">Iterations</span>
              <input
                type="number"
                min={1}
                value={iterations}
                onChange={(e) => setIterations(Math.max(1, Number(e.target.value) || 1))}
                className="bg-surface-2 border border-line-subtle rounded px-2 py-1 w-24"
              />
            </label>
            <label className="flex flex-col gap-1">
              <span className="text-xs text-fg-muted">Filter (optional)</span>
              <input
                type="text"
                value={filter}
                onChange={(e) => setFilter(e.target.value)}
                placeholder="name:auth  or  tag:smoke"
                className="bg-surface-2 border border-line-subtle rounded px-2 py-1"
              />
            </label>
            <label className="flex items-center gap-2">
              <input type="checkbox" checked={bail} onChange={(e) => setBail(e.target.checked)} />
              <span className="text-xs">Stop on first failure (bail)</span>
            </label>
            {error ? <div className="text-status-error text-xs">{error}</div> : null}
            <div className="flex justify-end gap-2 pt-2">
              <button
                onClick={onCloseClick}
                className="px-3 py-1.5 rounded border border-line-subtle text-fg-muted hover:text-fg"
              >
                Cancel
              </button>
              <button
                onClick={onRun}
                className="px-3 py-1.5 rounded bg-accent text-on-accent text-xs font-medium"
              >
                Run
              </button>
            </div>
          </div>
        ) : (
          <div
            className="flex flex-col flex-1 overflow-hidden"
            role="region"
            aria-label="Run progress"
            aria-live="polite"
            aria-atomic="false"
          >
            <div className="px-4 py-2 border-b border-line-subtle text-xs flex items-center gap-3">
              <Badge status={status} />
              <span>
                {totals.total} total · <span className="text-status-success">{totals.passed} passed</span>
                {' · '}
                <span className="text-status-error">{totals.failed} failed</span>
                {totals.skipped > 0 ? ` · ${totals.skipped} skipped` : ''}
              </span>
            </div>
            <ul className="flex-1 overflow-y-auto text-xs">
              {rows.map((row) => (
                <li
                  key={`${row.index}-${row.request_id}`}
                  className="px-4 py-1.5 border-b border-line-subtle flex items-center gap-2"
                >
                  <StatusDot status={row.status} />
                  <span className="font-mono text-[10px] text-fg-muted w-12">{row.method}</span>
                  <span className="flex-1 truncate">{row.request_name}</span>
                  {row.response_status != null ? (
                    <span className="text-fg-muted">{row.response_status}</span>
                  ) : null}
                  {row.timing_ms != null ? (
                    <span className="text-fg-subtle w-12 text-right">{row.timing_ms}ms</span>
                  ) : null}
                </li>
              ))}
            </ul>
            <div className="px-4 py-2 border-t border-line-subtle flex justify-end gap-2">
              {status === 'running' ? (
                <button
                  onClick={() => abort()}
                  className="px-3 py-1.5 rounded border border-status-error text-status-error text-xs"
                >
                  Abort
                </button>
              ) : null}
              {isFinished ? (
                <button
                  onClick={onCloseClick}
                  className="px-3 py-1.5 rounded bg-accent text-on-accent text-xs"
                >
                  Done
                </button>
              ) : null}
            </div>
          </div>
        )}
      </div>
    </div>
  );
}

function Badge({ status }: { status: string }) {
  const map: Record<string, string> = {
    running: 'bg-accent/20 text-accent',
    passed: 'bg-status-success/20 text-status-success',
    failed: 'bg-status-error/20 text-status-error',
    aborted: 'bg-fg-muted/20 text-fg-muted',
  };
  return (
    <span className={`px-2 py-0.5 rounded text-[10px] font-bold uppercase ${map[status] ?? 'bg-fg-muted/20 text-fg-muted'}`}>
      {status}
    </span>
  );
}

function StatusDot({ status }: { status: string }) {
  const cls = status === 'passed' ? 'bg-status-success'
    : status === 'failed' ? 'bg-status-error'
    : status === 'skipped' ? 'bg-fg-subtle'
    : status === 'running' ? 'bg-accent animate-pulse'
    : 'bg-fg-muted';
  return <span className={`w-2 h-2 rounded-full ${cls}`} aria-hidden />;
}
