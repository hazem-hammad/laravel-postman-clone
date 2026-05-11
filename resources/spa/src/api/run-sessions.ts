import { request } from './client';
import { getApiBase } from '@/lib/runtime';

/**
 * v0.4.1 — REST + SSE client for the collection-runner endpoints.
 * `createRunSession` returns the new session id plus an absolute stream
 * URL; the caller subscribes to that URL via `EventSource`.
 */

export type RunSessionInput = {
  collection_id: string;
  folder_id?: string | null;
  environment_id?: string | null;
  bail?: boolean;
  filter?: string | null;
  iterations?: number;
};

export type RunSessionResponse = {
  id: number;
  stream_url: string;
  options: {
    bail: boolean;
    filter: string | null;
    iterations: number;
  };
};

export type RunSessionSummary = {
  id: number;
  collection_id: string;
  folder_id: string | null;
  environment_id: string | null;
  status: 'pending' | 'running' | 'passed' | 'failed' | 'aborted';
  total: number;
  passed: number;
  failed: number;
  skipped: number;
  started_at: string | null;
  ended_at: string | null;
  created_at?: string | null;
  updated_at?: string | null;
};

/**
 * v0.4.2 — per-request row embedded in the `show` payload so the report
 * UI renders without an N+1 round trip. `outcomes` mirrors the saved
 * `assertions_json` blob produced by the executor; the report's row
 * expander feeds it straight into the existing AssertionsPanel.
 */
export type RunSessionItem = {
  run_id: number;
  request_id: string | null;
  request_name: string | null;
  method: string;
  url_raw: string;
  url_resolved: string;
  response_status: number | null;
  response_headers: Record<string, string[]> | null;
  response_body: string | null;
  response_body_truncated: boolean;
  request_payload: Record<string, unknown> | null;
  timing_ms: number | null;
  error_kind: string | null;
  error_message: string | null;
  ok: boolean;
  outcomes: Array<{
    id?: string;
    matcher: string;
    operator: string;
    expected: unknown;
    actual: unknown;
    ok: boolean;
    reason: string | null;
  }>;
  created_at: string | null;
};

export type RunSessionDetail = RunSessionSummary & {
  items: RunSessionItem[];
};

export type RunSessionEvent =
  | { type: 'open'; payload: { session_id: number } }
  | { type: 'session.started'; payload: Record<string, unknown> }
  | { type: 'request.started'; payload: RequestStartedPayload }
  | { type: 'request.finished'; payload: RequestFinishedPayload }
  | { type: 'request.skipped'; payload: { index: number; request_id: string; request_name: string } }
  | { type: 'session.finished'; payload: SessionFinishedPayload }
  | { type: 'close'; payload: Record<string, unknown> };

export type RequestStartedPayload = {
  index: number;
  iteration: number;
  request_id: string;
  request_name: string;
  method: string;
  url: string;
};

export type RequestFinishedPayload = {
  index: number;
  iteration: number;
  request_id: string;
  request_name: string;
  run_id?: number;
  ok: boolean;
  response_status?: number | null;
  timing_ms?: number;
  error_kind?: string | null;
  error_message?: string;
  evaluation?: unknown;
};

export type SessionFinishedPayload = {
  session_id: number;
  status: RunSessionSummary['status'];
  total: number;
  passed: number;
  failed: number;
  skipped: number;
};

export const createRunSession = (input: RunSessionInput) =>
  request<RunSessionResponse>('/run-sessions', { method: 'POST', body: input });

export const abortRunSession = (id: number) =>
  request<{ status: string }>(`/run-sessions/${id}`, { method: 'DELETE' });

export const getRunSession = (id: number) =>
  request<RunSessionDetail>(`/run-sessions/${id}`);

/**
 * List recent sessions for the sidebar "Runs" section. The backend only
 * exposes `show/store/stream/destroy` today (see routes/web.php — list is
 * not yet wired), so the SPA piggybacks on the local zustand store for
 * the list. This helper exists so future work can swap to a real
 * `GET /run-sessions` without touching call sites.
 */
export const listRunSessions = async (): Promise<RunSessionSummary[]> => {
  return [];
};

/**
 * Subscribe to a session's SSE stream. Returns the underlying EventSource
 * so callers can `.close()` when the user dismisses the modal or aborts.
 * Each named event is dispatched to `onEvent`; unrecognised event names
 * are dropped silently.
 */
export function streamRunSession(
  id: number,
  options: {
    bail?: boolean;
    filter?: string | null;
    iterations?: number;
    onEvent: (event: RunSessionEvent) => void;
    onError?: (err: Event) => void;
  },
): EventSource {
  const params = new URLSearchParams();
  if (options.bail) params.set('bail', '1');
  if (options.filter) params.set('filter', options.filter);
  if (options.iterations && options.iterations > 1) {
    params.set('iterations', String(options.iterations));
  }
  const qs = params.toString();
  const url = `${getApiBase()}/run-sessions/${id}/stream${qs ? `?${qs}` : ''}`;

  const es = new EventSource(url, { withCredentials: true });
  const handlers: RunSessionEvent['type'][] = [
    'open',
    'session.started',
    'request.started',
    'request.finished',
    'request.skipped',
    'session.finished',
    'close',
  ];
  for (const name of handlers) {
    es.addEventListener(name, (raw) => {
      try {
        const payload = JSON.parse((raw as MessageEvent).data) as Record<string, unknown>;
        options.onEvent({ type: name, payload } as RunSessionEvent);
      } catch {
        // Bad frame — drop it; the server only ever emits JSON.
      }
    });
  }
  if (options.onError) {
    es.onerror = options.onError;
  }
  return es;
}
