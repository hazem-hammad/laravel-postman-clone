export type CollectionEntry = {
  id: string;
  name: string;
  source: 'config' | 'upload' | 'imported';
  missing: boolean;
};

export type EnvironmentSummary = { id: string; variable_count: number };

export type GithubBootstrap = {
  enabled: boolean;
  repo: string | null;
  current_user: {
    id: number;
    github_login: string;
    name: string | null;
    avatar_url: string;
    has_repo_access: boolean;
  } | null;
};

export type Bootstrap = {
  collections: CollectionEntry[];
  environments: EnvironmentSummary[];
  active_environment: string | null;
  history_count: number;
  git_branch: string | null;
  github: GithubBootstrap;
};

export type KeyValue = { key: string; value: string; disabled?: boolean };

/**
 * One row in a form-data multipart body. `type: 'text'` (default) carries
 * a string `value`; `type: 'file'` carries a browser-side `File` object,
 * which is serialised into a multipart upload at send time. The `value`
 * field is only meaningful for text rows; `filename` is a display-only
 * mirror of `file?.name` and survives store rehydration after a reload
 * even though the `File` itself does not.
 */
export type FormDataRow = {
  key: string;
  value: string;
  type: 'text' | 'file';
  file?: File | null;
  filename?: string;
  disabled?: boolean;
};

/**
 * Tagged union of auth schemes the executor knows how to apply. The
 * SPA's auth-editor selects a `type` and the corresponding form fields
 * become the rest of the object — no field carries over between schemes.
 *
 * `none` is its own variant rather than `AuthScheme | null` so the
 * `<select>` options map cleanly onto `type` values without a
 * "type=null" special case in render code.
 */
export type AuthScheme =
  | { type: 'none' }
  | { type: 'bearer'; token: string }
  | { type: 'basic'; username: string; password: string }
  | { type: 'api_key'; in: 'header' | 'query'; key: string; value: string }
  | {
      type: 'oauth2_client_credentials';
      token_url: string;
      client_id: string;
      client_secret: string;
      scope: string | null;
    };

export type RequestNode = {
  type: 'request';
  id: string;
  name: string;
  method: string;
  url: string;
  headers: KeyValue[];
  params: KeyValue[];
  body_mode: string | null;
  body: unknown;
  auth: AuthScheme | null;
};

export type FolderNode = {
  type: 'folder';
  id: string;
  name: string;
  items: TreeNode[];
};

export type TreeNode = FolderNode | RequestNode;

export type CollectionDetail = {
  id: string;
  name: string;
  description: string | null;
  variables: Record<string, string>;
  items: TreeNode[];
};

/**
 * v0.7.9 — A single advisory warning returned by
 * `GET /api/collections/{id}/lint`. Surfaced in the SPA as a
 * dismissable banner above the request editor. `rule` is stable enough
 * to key dismissal state by; `context` carries rule-specific payload
 * for future drill-down UIs.
 */
export type CollectionLintWarning = {
  rule: 'flat_structure' | 'duplicate_request_name' | 'unused_environment_variable';
  severity: 'warn' | 'info';
  message: string;
  context?: Record<string, unknown>;
};

export type EnvironmentVariable = {
  name: string;
  value: string;
  is_secret: boolean;
  source: 'collection' | 'config' | 'override' | 'extracted';
};

export type EnvironmentDetail = {
  id: string;
  variables: EnvironmentVariable[];
};

/**
 * Declarative test assertion on a request. The SPA edits these in the
 * Tests sub-tab; the backend evaluates them after the response and
 * attaches the outcomes to `RunResult.evaluation`. `operator` is kept
 * as a free-form string until v0.3.3 (Task 2) lands the operator
 * dropdown — `equals` is the only one wired through in v0.3.1.
 */
export type Assertion = {
  id: string;
  matcher: 'status' | 'header' | 'body.json' | 'body.text' | 'body.schema' | 'response_time_ms' | 'extract';
  operator: string;
  expected: unknown;
  target_meta?: { path?: string; header?: string; schema?: string; as?: string };
};

export type AssertionOutcome = Omit<Assertion, 'target_meta'> & {
  actual: unknown;
  ok: boolean;
  reason: string | null;
};

export type EvaluationResult = {
  passed: boolean;
  outcomes: AssertionOutcome[];
  extracted: Record<string, unknown>;
};

export type RunResult = {
  status: number | null;
  headers: Record<string, string[]>;
  body: string | null;
  body_truncated: boolean;
  /**
   * v0.7.3 — set when the response exceeded the in-memory cap and was
   * spilled to disk server-side. `body` is null in that case and the
   * viewer must paginate through `GET /api/runs/{id}/body`.
   */
  body_streamed?: boolean;
  size_bytes: number | null;
  timing_ms: number;
  error_kind: string | null;
  error_message: string | null;
  evaluation: EvaluationResult | null;
};

/**
 * v0.7.3 — chunk envelope returned by `GET /api/runs/{id}/body`. Used by
 * the response-viewer's streamed-body paginator.
 */
export type RunBodyChunk = {
  content: string;
  offset: number;
  length: number;
  total_bytes: number;
  eof: boolean;
};

export type RunRecordSummary = {
  id: number;
  method: string;
  url_raw: string;
  url_resolved: string;
  response_status: number | null;
  error_kind: string | null;
  timing_ms: number | null;
  request_name: string | null;
  collection_id: string | null;
  request_id: string | null;
  created_at: string | null;
};

export type RunRecordFull = RunRecordSummary & {
  environment_id: string | null;
  request_payload_json: Record<string, unknown>;
  response_headers_json: Record<string, string[]> | null;
  response_body: string | null;
  response_body_truncated: boolean;
  response_size_bytes: number | null;
  error_message: string | null;
};

/**
 * v0.5.2 — full read-only payload for the permalink endpoint. Adds the
 * assertion outcomes + extracted variables on top of `RunRecordFull` and
 * carries the parent session + collection display name so the standalone
 * report can render context without extra fetches.
 */
export type RunDetailPayload = {
  run: RunRecordFull & {
    assertions_json: AssertionOutcome[] | null;
    extracted_json: Record<string, unknown> | null;
  };
  session: {
    id: number;
    collection_id: string | null;
    folder_id: string | null;
    environment_id: string | null;
    status: string;
    total: number;
    passed: number;
    failed: number;
    skipped: number;
    started_at: string | null;
    ended_at: string | null;
  } | null;
  collection_name: string | null;
  request_name: string | null;
};

/**
 * v0.5.8 — payload returned by `GET /api/runs/diff?a=…&b=…`.
 *
 * `body_diff` is null when either side couldn't be parsed as JSON — the
 * SPA falls back to rendering the raw bodies side-by-side in that case.
 */
export type RunDiffEntry = {
  path: string;
  kind: 'added' | 'removed' | 'changed' | 'type_changed';
  left?: unknown;
  right?: unknown;
};

export type RunDiffHeaderEntry = {
  key: string;
  kind: 'added' | 'removed' | 'changed';
  left?: string;
  right?: string;
};

export type RunDiffSide = {
  run_id: number;
  method: string;
  url_resolved: string;
  status: number | null;
  timing_ms: number | null;
  request_id: string | null;
  request_name: string | null;
  headers: Record<string, string[]>;
  body: string | null;
  created_at: string | null;
};

export type RunDiffPayload = {
  left: RunDiffSide;
  right: RunDiffSide;
  status_diff: { left: number | null; right: number | null };
  header_diff: RunDiffHeaderEntry[];
  body_diff: RunDiffEntry[] | null;
};

export type PreviewResult = {
  url: string;
  resolved_url: string;
  masked_headers: KeyValue[];
  masked_params: KeyValue[];
  masked_body: unknown;
  unresolved_keys: string[];
};

export type Paginated<T> = {
  data: T[];
  meta: {
    total: number;
    per_page: number;
    current_page: number;
    last_page: number;
  };
};
