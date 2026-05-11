import { request } from './client';
import type { Assertion, EvaluationResult } from './types';

/**
 * Input for POST /api/assertions/from-sample — the body the backend uses
 * to infer a JSON Schema + default matchers from a captured response.
 *
 * `strictness` controls how locked-down the generated assertion is:
 *   - 'strict'        : every top-level key required; exact scalar types.
 *   - 'loose'         : no required keys; widened nullable types.
 *   - 'required-only' : keys required but types still nullable (presence
 *                       guard without locking the value).
 */
export type SampleInput = {
  response_body: string;
  response_status: number;
  timing_ms: number;
  strictness: 'strict' | 'loose' | 'required-only';
};

/**
 * Server response — the builder output verbatim. The SPA stringifies
 * `schema` and appends it as a `body.schema` matcher (operator=`schema`,
 * expected=<inline JSON>) alongside the two default matchers (status,
 * response_time_ms).
 */
export type SampleResult = {
  schema: Record<string, unknown>;
  matchers: Array<{
    matcher: string;
    operator: string;
    expected: unknown;
    target_meta?: Record<string, unknown>;
  }>;
};

export const assertionsFromSample = (input: SampleInput) =>
  request<SampleResult>('/assertions/from-sample', { method: 'POST', body: input });

/**
 * Input for POST /api/assertions/evaluate — the server-side dry-run path
 * used by Save-as-expected. We hand the server the captured response
 * snapshot and the assertion list; it returns an `EvaluationResult` so
 * the SPA can paint the pass/fail strip without waiting for the next
 * /runs round-trip.
 */
export type EvaluateInput = {
  response_status: number;
  response_headers?: Record<string, string[]>;
  response_body?: string | null;
  timing_ms?: number;
  assertions: Assertion[];
};

export const evaluateAssertions = (input: EvaluateInput) =>
  request<{ evaluation: EvaluationResult }>('/assertions/evaluate', {
    method: 'POST',
    body: input,
  });
