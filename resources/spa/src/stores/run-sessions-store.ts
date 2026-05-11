import { create } from 'zustand';
import type {
  RequestFinishedPayload,
  RequestStartedPayload,
  RunSessionEvent,
  RunSessionResponse,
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

type State = {
  activeId: number | null;
  status: 'idle' | 'running' | 'passed' | 'failed' | 'aborted';
  totals: { total: number; passed: number; failed: number; skipped: number };
  rows: RunRow[];
  source: EventSource | null;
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

export const useRunSessionsStore = create<State>((set, get) => ({
  activeId: null,
  status: 'idle',
  totals: { ...initialTotals },
  rows: [],
  source: null,

  async start(input) {
    get().reset();
    const created = await createRunSession(input);
    const source = streamRunSession(created.id, {
      bail: input.bail ?? false,
      filter: input.filter ?? null,
      iterations: input.iterations ?? 1,
      onEvent: (event) => handleEvent(event, set),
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
    set({ status: 'aborted', source: null });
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
}));

function handleEvent(event: RunSessionEvent, set: (partial: Partial<State> | ((s: State) => Partial<State>)) => void): void {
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
      set({
        status: payload.status === 'passed' ? 'passed' : payload.status === 'aborted' ? 'aborted' : 'failed',
        totals: {
          total: payload.total,
          passed: payload.passed,
          failed: payload.failed,
          skipped: payload.skipped,
        },
      });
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
