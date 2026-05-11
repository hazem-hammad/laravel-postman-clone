import { request } from './client';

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
