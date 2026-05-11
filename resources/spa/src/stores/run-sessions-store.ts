import { create } from 'zustand';
import { persist, createJSONStorage } from 'zustand/middleware';
import type {
  RequestFinishedPayload,
  RequestStartedPayload,
  RunSessionEvent,
  RunSessionResponse,
  RunSessionSummary,
  SessionFinishedPayload,
} from '@/api/run-sessions';
import {
  abortRunSession,
  createRunSession,
  streamRunSession,
} from '@/api/run-sessions';

/**
 * v0.4.1 — drives the in-flight runner modal. One active session at a time
 * (the modal blocks the user from kicking off a second mid-flight run);
 * progress is appended as SSE events arrive, then a `session.finished`
 * flips `status` to its terminal value.
 */

export type RunRow = {
  index: number;
  request_id: string;
  request_name: string;
  method: string;
  url: string;
  status: 'pending' | 'running' | 'passed' | 'failed' | 'skipped';
  response_status?: number | null;
  timing_ms?: number;
  error_kind?: string | null;
  error_message?: string | null;
};

/**
 * v0.4.2 — recent sessions list (sidebar). Persisted locally so closing
 * the modal/reload doesn't blank the sidebar entry; trimmed to the most
 * recent 50 to keep localStorage size bounded.
 */
export type RecentRunSession = Pick<
  RunSessionSummary,
  'id' | 'collection_id' | 'folder_id' | 'environment_id' | 'status' | 'total' | 'passed' | 'failed' | 'skipped'
> & {
  started_at: string;
  ended_at: string | null;
};

type State = {
  activeId: number | null;
  status: 'idle' | 'running' | 'passed' | 'failed' | 'aborted';
  totals: { total: number; passed: number; failed: number; skipped: number };
  rows: RunRow[];
  source: EventSource | null;
  recent: RecentRunSession[];
  start: (input: {
    collection_id: string;
    folder_id?: string | null;
    environment_id?: string | null;
    bail?: boolean;
    filter?: string | null;
    iterations?: number;
  }) => Promise<RunSessionResponse>;
  abort: () => Promise<void>;
  reset: () => void;
};

const initialTotals = { total: 0, passed: 0, failed: 0, skipped: 0 };

export const useRunSessionsStore = create<State>()(
  persist(
    (set, get) => ({
      activeId: null,
      status: 'idle',
      totals: { ...initialTotals },
      rows: [],
      source: null,
      recent: [],

      async start(input) {
        // Preserve the persisted `recent` list across reset — only the
        // transient in-flight slice should clear when we kick off a new
        // run.
        const recent = get().recent;
        get().reset();
        set({ recent });
        const created = await createRunSession(input);
        const startedAt = new Date().toISOString();
        // Insert a placeholder row so the sidebar reflects the in-flight
        // session immediately; the `session.finished` handler updates it
        // in place with the terminal totals.
        set({
          recent: addRecent(recent, {
            id: created.id,
            collection_id: input.collection_id,
            folder_id: input.folder_id ?? null,
            environment_id: input.environment_id ?? null,
            status: 'running',
            total: 0,
            passed: 0,
            failed: 0,
            skipped: 0,
            started_at: startedAt,
            ended_at: null,
          }),
        });
        const source = streamRunSession(created.id, {
          bail: input.bail ?? false,
          filter: input.filter ?? null,
          iterations: input.iterations ?? 1,
          onEvent: (event) => handleEvent(event, set, get),
          onError: () => {
            // The browser will retry on its own; if the run has already
            // finished, the server-side stream is gone — close the source
            // so the UI doesn't spam reconnect attempts indefinitely.
            const s = get();
            if (s.status !== 'running') {
              s.source?.close();
              set({ source: null });
            }
          },
        });
        set({ activeId: created.id, status: 'running', source });
        return created;
      },

      async abort() {
        const id = get().activeId;
        if (id === null) return;
        await abortRunSession(id);
        get().source?.close();
        set((s) => ({
          status: 'aborted',
          source: null,
          recent: s.recent.map((r) =>
            r.id === id ? { ...r, status: 'aborted' as const, ended_at: new Date().toISOString() } : r,
          ),
        }));
      },

      reset() {
        get().source?.close();
        set({
          activeId: null,
          status: 'idle',
          totals: { ...initialTotals },
          rows: [],
          source: null,
        });
      },
    }),
    {
      name: 'postman-clone-run-sessions',
      version: 1,
      storage: createJSONStorage(() => localStorage),
      // Don't persist transient runtime state — only the `recent` list
      // feeds the sidebar across reloads.
      partialize: (s) => ({ recent: s.recent }),
    }
  )
);

function addRecent(list: RecentRunSession[], row: RecentRunSession): RecentRunSession[] {
  const filtered = list.filter((r) => r.id !== row.id);
  return [row, ...filtered].slice(0, 50);
}

function handleEvent(
  event: RunSessionEvent,
  set: (partial: Partial<State> | ((s: State) => Partial<State>)) => void,
  get: () => State,
): void {
  switch (event.type) {
    case 'request.started': {
      const payload = event.payload as RequestStartedPayload;
      set((s) => ({
        rows: upsertRow(s.rows, {
          index: payload.index,
          request_id: payload.request_id,
          request_name: payload.request_name,
          method: payload.method,
          url: payload.url,
          status: 'running',
        }),
      }));
      break;
    }
    case 'request.finished': {
      const payload = event.payload as RequestFinishedPayload;
      set((s) => ({
        rows: upsertRow(s.rows, {
          index: payload.index,
          request_id: payload.request_id,
          request_name: payload.request_name,
          method: '',
          url: '',
          status: payload.ok ? 'passed' : 'failed',
          response_status: payload.response_status ?? null,
          timing_ms: payload.timing_ms,
          error_kind: payload.error_kind ?? null,
          error_message: payload.error_message ?? null,
        }, true),
      }));
      break;
    }
    case 'request.skipped': {
      const payload = event.payload as { index: number; request_id: string; request_name: string };
      set((s) => ({
        rows: upsertRow(s.rows, {
          index: payload.index,
          request_id: payload.request_id,
          request_name: payload.request_name,
          method: '',
          url: '',
          status: 'skipped',
        }, true),
      }));
      break;
    }
    case 'session.finished': {
      const payload = event.payload as SessionFinishedPayload;
      const terminal = payload.status === 'passed'
        ? 'passed'
        : payload.status === 'aborted'
        ? 'aborted'
        : 'failed';
      set({
        status: terminal,
        totals: {
          total: payload.total,
          passed: payload.passed,
          failed: payload.failed,
          skipped: payload.skipped,
        },
      });
      // Mirror the terminal totals into the persisted recent-sessions
      // list so the sidebar pass/fail badge reflects this run after the
      // modal closes / a reload happens.
      const id = get().activeId;
      if (id !== null) {
        set((s) => ({
          recent: s.recent.map((r) =>
            r.id === id
              ? {
                  ...r,
                  status: terminal,
                  total: payload.total,
                  passed: payload.passed,
                  failed: payload.failed,
                  skipped: payload.skipped,
                  ended_at: new Date().toISOString(),
                }
              : r,
          ),
        }));
      }
      break;
    }
    default:
      break;
  }
}

function upsertRow(rows: RunRow[], row: RunRow, mergeKeepIdentity = false): RunRow[] {
  const idx = rows.findIndex((r) => r.index === row.index && r.request_id === row.request_id);
  if (idx === -1) return [...rows, row];
  const next = rows.slice();
  // `finished` events repeat the same index/id; keep the original
  // method/url/name strings (the `started` frame is authoritative)
  // and just layer status+timing+errors on top.
  if (mergeKeepIdentity) {
    next[idx] = {
      ...next[idx],
      status: row.status,
      response_status: row.response_status,
      timing_ms: row.timing_ms,
      error_kind: row.error_kind,
      error_message: row.error_message,
    };
  } else {
    next[idx] = row;
  }
  return next;
}
