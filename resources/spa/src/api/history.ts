import { request } from './client';
import type { Paginated, RunDetailPayload, RunRecordFull, RunRecordSummary } from './types';

export const listHistory = (perPage = 50) =>
  request<Paginated<RunRecordSummary>>(`/history?per_page=${perPage}`);

export const showRun = (id: number) => request<RunRecordFull>(`/runs/${id}`);
export const deleteRun = (id: number) => request<{ ok: true }>(`/runs/${id}`, { method: 'DELETE' });

// v0.5.2 — enriched read-only detail used by the permalink view.
export const showRunDetail = (id: number) => request<RunDetailPayload>(`/runs/${id}/detail`);
