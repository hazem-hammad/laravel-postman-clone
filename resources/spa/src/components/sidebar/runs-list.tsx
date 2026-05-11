import { useEffect, useState } from 'react';
import { useRunSessionsStore } from '@/stores/run-sessions-store';
import { useTabsStore } from '@/stores/tabs-store';
import { formatAbsoluteTime, formatRelativeTime } from '@/lib/format-time';

/**
 * v0.4.2 — sidebar "Runs" section. Mirrors `HistoryList` in shape so the
 * keyboard/visual rhythm matches; each entry shows the session's
 * collection/folder label, a relative timestamp, and a pass/fail badge.
 * Clicking opens the run report in a new workspace tab.
 */
function useTick(intervalMs: number) {
  const [, setTick] = useState(0);
  useEffect(() => {
    const id = setInterval(() => setTick((t) => t + 1), intervalMs);
    return () => clearInterval(id);
  }, [intervalMs]);
}

export function RunsList() {
  const recent = useRunSessionsStore((s) => s.recent);
  const openRunReportTab = useTabsStore((s) => s.openRunReportTab);
  useTick(30_000);

  if (recent.length === 0) {
    return <div className="text-xs text-fg-subtle px-3 py-1">No runs yet.</div>;
  }

  return (
    <ul>
      {recent.map((r) => {
        const label = r.folder_id
          ? `${r.collection_id.split('/').pop()}/${r.folder_id}`
          : (r.collection_id.split('/').pop() ?? r.collection_id);
        return (
          <li key={r.id}>
            <button
              onClick={() => openRunReportTab({ runSessionId: r.id, name: `Run #${r.id}` })}
              title={formatAbsoluteTime(r.started_at)}
              className="w-full text-left px-3 py-1.5 text-sm hover:bg-surface-hover flex flex-col gap-0.5"
              data-testid="runs-list-item"
              data-session-id={r.id}
            >
              <div className="flex items-center gap-2 min-w-0 w-full">
                <Badge status={r.status} />
                <span className="text-fg truncate flex-1">{label}</span>
                <span className="text-[10px] text-fg-subtle">
                  {r.passed}/{r.total}
                </span>
              </div>
              <span className="text-[10px] text-fg-subtle">
                {formatRelativeTime(r.started_at)}
              </span>
            </button>
          </li>
        );
      })}
    </ul>
  );
}

function Badge({ status }: { status: string }) {
  const map: Record<string, string> = {
    running: 'bg-accent/20 text-accent',
    passed: 'bg-status-success/20 text-status-success',
    failed: 'bg-status-error/20 text-status-error',
    aborted: 'bg-fg-muted/20 text-fg-muted',
    pending: 'bg-fg-muted/20 text-fg-muted',
  };
  return (
    <span
      data-testid="runs-list-badge"
      className={`px-1.5 py-0 rounded text-[9px] font-bold uppercase ${
        map[status] ?? 'bg-fg-muted/20 text-fg-muted'
      }`}
    >
      {status}
    </span>
  );
}
