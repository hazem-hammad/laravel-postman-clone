import { request } from './client';

/**
 * v0.6.2 — REST client for chain CRUD + run endpoints. The shapes here
 * mirror the PHP ChainStep DTO's `$config` map (already schema-validated
 * server-side); the editor passes the raw object through unchanged on
 * save, so any field tolerated by the JSON Schema flows through without
 * the client needing per-step knowledge.
 */

export type ChainStepType = 'request' | 'extract' | 'set' | 'assert' | 'delay';

export type ChainMatcher = {
  kind: string;
  // Matcher-specific extras (operator, path, expected, etc.) — kept open
  // so the editor can wrap the v0.3 TestsEditor shape without duplicating
  // the matcher catalogue here.
  [key: string]: unknown;
};

export type ChainOnFail =
  | { policy: 'stop' }
  | { policy: 'continue' }
  | { policy: 'retry'; max?: number; backoff_ms?: number };

export type ChainStep = {
  type: ChainStepType;
  name: string;
  // request
  request_id?: string;
  capture_response_as?: string;
  // extract
  source?: string;
  jsonpath?: string;
  as?: string;
  // set
  value?: unknown;
  ref?: string;
  // assert
  matchers?: ChainMatcher[];
  // delay
  ms?: number;
  // shared
  on_fail?: ChainOnFail;
  // Forward-compat: tolerate unknown fields so a chain written by a
  // future schema version doesn't get clobbered when round-tripped
  // through the editor.
  [key: string]: unknown;
};

export type Chain = {
  id: string;
  name: string;
  default_environment?: string;
  steps: ChainStep[];
};

export type ChainListEntry = {
  id: string;
  name: string;
  step_count: number;
};

export type ChainRunResult = {
  id: number;
  chain_id: string;
  chain_name: string;
  status: string;
  total: number;
  passed: number;
  failed: number;
  skipped: number;
  started_at: string | null;
  ended_at: string | null;
  summary_json: unknown;
};

export const listChains = () =>
  request<{ data: ChainListEntry[] }>('/chains').then((r) => r.data);

export const getChain = (id: string) => request<Chain>(`/chains/${id}`);

export const saveChain = (id: string, chain: Chain) =>
  request<{ data: Chain; warning: string | null }>(`/chains/${id}`, {
    method: 'PUT',
    body: chain,
  });

export const runChain = (id: string, environmentId?: string | null) =>
  request<ChainRunResult>(`/chains/${id}/run`, {
    method: 'POST',
    body: environmentId ? { environment_id: environmentId } : {},
  });
