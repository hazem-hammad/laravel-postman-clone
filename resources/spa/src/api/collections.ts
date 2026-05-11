import { request } from './client';
import type { CollectionDetail, CollectionEntry, CollectionLintWarning } from './types';

export const listCollections = () =>
  request<{ data: CollectionEntry[] }>('/collections').then((r) => r.data);

export const showCollection = (id: string) =>
  request<CollectionDetail>(`/collections/${encodeURIComponent(id)}`);

/**
 * v0.7.9 — Soft-validation pass on a collection (flat structure, duplicate
 * request names, unused environment variables). Always 200 on a healthy
 * collection — an empty `warnings` array means "nothing to surface".
 */
export const lintCollection = (id: string, environmentId: string | null = null) => {
  const qs = environmentId ? `?environment_id=${encodeURIComponent(environmentId)}` : '';
  return request<{ warnings: CollectionLintWarning[] }>(
    `/collections/${encodeURIComponent(id)}/lint${qs}`,
  );
};
