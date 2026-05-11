import { ApiError, request } from './client';
import { getApiBase } from '@/lib/runtime';
import type {
  Paginated,
  RunDetailPayload,
  RunDiffPayload,
  RunRecordFull,
  RunRecordSummary,
} from './types';

export const listHistory = (perPage = 50) =>
  request<Paginated<RunRecordSummary>>(`/history?per_page=${perPage}`);

// v0.5.8 — same endpoint, filtered to a single request id. The diff
// picker lists the most recent N runs of the same logical request so the
// user can pick a counterpart to compare against.
export const listHistoryForRequest = (requestId: string, perPage = 10) =>
  request<Paginated<RunRecordSummary>>(
    `/history?per_page=${perPage}&request_id=${encodeURIComponent(requestId)}`,
  );

export const showRun = (id: number) => request<RunRecordFull>(`/runs/${id}`);
export const deleteRun = (id: number) => request<{ ok: true }>(`/runs/${id}`, { method: 'DELETE' });

// v0.5.2 — enriched read-only detail used by the permalink view.
export const showRunDetail = (id: number) => request<RunDetailPayload>(`/runs/${id}/detail`);

// v0.5.8 — structural diff between two stored runs.
export const showRunDiff = (a: number, b: number) =>
  request<RunDiffPayload>(`/runs/diff?a=${a}&b=${b}`);

/**
 * v0.5.4 — POST `/api/runs/{id}/bundle/export` returns a JSON file as an
 * `attachment`. We need the raw bytes (not parsed JSON) plus the filename
 * out of `Content-Disposition` so the browser can save it under the same
 * name the backend chose. The package's `request()` helper assumes a JSON
 * response, so this bypasses it.
 */
export async function exportRunBundle(id: number): Promise<{ blob: Blob; filename: string }> {
  const xsrf = readXsrfCookie();
  const res = await fetch(`${getApiBase()}/runs/${id}/bundle/export`, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
    },
  });
  if (!res.ok) {
    const payload = await res.json().catch(() => null);
    throw new ApiError(res.status, payload);
  }
  const blob = await res.blob();
  const filename = parseFilename(res.headers.get('Content-Disposition')) ?? `run-${id}-bundle.json`;
  return { blob, filename };
}

/**
 * v0.5.5 — POST `/api/bundles/import` accepts a multipart upload of the
 * bundle JSON file. Returns the new collection id, the rewritten request
 * ids, the synthetic Run id, and the bundle's env block (informational).
 *
 * Multipart-uploads can't go through the JSON `request()` helper either —
 * we want the browser to set the boundary header automatically.
 */
export type BundleImportResult = {
  collection_id: string;
  request_ids: string[];
  run_id: number;
  env: {
    id: string;
    variables: Array<{ name: string; value: string; is_secret: boolean }>;
  } | null;
};

export async function importRunBundle(
  bundle: Blob | File,
  targetCollectionId: string | null = null,
): Promise<BundleImportResult> {
  const xsrf = readXsrfCookie();
  const form = new FormData();
  form.append('bundle', bundle, (bundle as File).name ?? 'bundle.json');
  if (targetCollectionId) {
    form.append('target_collection_id', targetCollectionId);
  }
  const res = await fetch(`${getApiBase()}/bundles/import`, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
    },
    body: form,
  });
  const payload = await res.json().catch(() => null);
  if (!res.ok) {
    throw new ApiError(res.status, payload);
  }
  return payload as BundleImportResult;
}

function readXsrfCookie(): string | null {
  if (typeof document === 'undefined') return null;
  const cookies = document.cookie ? document.cookie.split('; ') : [];
  for (const c of cookies) {
    const eq = c.indexOf('=');
    if (eq === -1) continue;
    if (decodeURIComponent(c.slice(0, eq)) === 'XSRF-TOKEN') {
      return decodeURIComponent(c.slice(eq + 1));
    }
  }
  return null;
}

function parseFilename(header: string | null): string | null {
  if (!header) return null;
  // Match RFC 6266 `filename="…"`; we don't need the encoded `filename*` form
  // because the backend always picks an ASCII run-{id}-bundle.json name.
  const m = /filename="([^"]+)"/i.exec(header);
  return m ? m[1] : null;
}
