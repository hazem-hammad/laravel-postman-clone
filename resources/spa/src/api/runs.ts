import { ApiError, request } from './client';
import type { Assertion, AuthScheme, FormDataRow, KeyValue, PreviewResult, RunBodyChunk, RunResult } from './types';
import { getApiBase } from '@/lib/runtime';

/**
 * v0.7.3 — fetch a chunk of a streamed response body. The server-side
 * executor spills bodies >5 MB to disk and the viewer paginates through
 * them here. `length` is capped at 8 MiB server-side to bound memory.
 */
export const fetchRunBodyChunk = (
  runId: number,
  offset: number,
  length: number,
): Promise<RunBodyChunk> =>
  request<RunBodyChunk>(`/runs/${runId}/body?offset=${offset}&length=${length}`);

export type RunInput = {
  method: string;
  url: string;
  headers: KeyValue[];
  params: KeyValue[];
  body_mode: string | null;
  body: unknown;
  auth: AuthScheme | null;
  environment_id: string | null;
  collection_id: string | null;
  request_id: string | null;
  request_name: string | null;
  assertions: Assertion[];
};

type RunResponse = { run_id: number; result: RunResult };

/**
 * Run a request. The endpoint is JSON for everything except form-data with
 * at least one file row and binary mode — those need actual file uploads,
 * which can only cross the SPA→backend boundary as multipart. The backend
 * controller branches on Content-Type and reattaches `UploadedFile` paths
 * into the body before validating.
 */
export const sendRun = async (input: RunInput): Promise<RunResponse> => {
  const multipart = buildMultipartIfNeeded(input);
  if (multipart === null) {
    return request<RunResponse>('/runs', { method: 'POST', body: input });
  }
  return sendMultipart(multipart);
};

/**
 * Returns FormData when the run carries actual files, otherwise null so
 * the caller can take the JSON fast path. Files in form-data rows are
 * rewritten to placeholders (`file:<index>`) so the backend can match
 * them up via UploadedFile lookups; the binary body becomes the
 * placeholder `file:body`.
 */
function buildMultipartIfNeeded(input: RunInput): FormData | null {
  const mode = input.body_mode;
  if (mode !== 'form-data' && mode !== 'binary') return null;

  const fd = new FormData();
  const payload: RunInput = { ...input };

  if (mode === 'binary') {
    const body = input.body;
    if (!(body instanceof File)) return null;
    fd.append('body', body);
    payload.body = 'file:body';
  } else {
    // form-data
    const rows = Array.isArray(input.body) ? (input.body as FormDataRow[]) : [];
    let hasFile = false;
    const rewritten = rows.map((row, i) => {
      if (row.type === 'file' && row.file instanceof File) {
        hasFile = true;
        fd.append(`body[${i}]`, row.file);
        return { ...row, value: `file:${i}`, file: undefined };
      }
      return { ...row, file: undefined };
    });
    if (!hasFile) return null;
    payload.body = rewritten;
  }

  fd.append('payload', JSON.stringify(payload));
  return fd;
}

function readCookie(name: string): string | null {
  if (typeof document === 'undefined') return null;
  const cookies = document.cookie ? document.cookie.split('; ') : [];
  for (const c of cookies) {
    const eq = c.indexOf('=');
    if (eq === -1) continue;
    if (decodeURIComponent(c.slice(0, eq)) === name) {
      return decodeURIComponent(c.slice(eq + 1));
    }
  }
  return null;
}

async function sendMultipart(fd: FormData): Promise<RunResponse> {
  const url = `${getApiBase()}/runs`;
  const xsrf = readCookie('XSRF-TOKEN');
  const response = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
      // Note: do NOT set Content-Type — the browser fills it in with the
      // generated boundary when given a FormData body.
    },
    body: fd,
  });
  const json = await response.json().catch(() => null);
  if (!response.ok) throw new ApiError(response.status, json);
  return json as RunResponse;
}

export type PreviewInput = {
  url: string;
  environment_id: string | null;
  headers?: KeyValue[];
  params?: KeyValue[];
  body?: unknown;
};

export const previewRun = (input: PreviewInput) =>
  request<PreviewResult>('/preview', { method: 'POST', body: input });
