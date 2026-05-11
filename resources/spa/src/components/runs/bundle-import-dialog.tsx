import { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { importRunBundle, type BundleImportResult } from '@/api/history';
import { useTabsStore } from '@/stores/tabs-store';
import { useCollectionsStore } from '@/stores/collections-store';
import { methodTextClass } from '@/lib/method-style';

/**
 * v0.5.5 — modal that imports a Run bundle file produced by
 * `RunBundleExporter` (Task 6).
 *
 * Flow:
 *   1. User picks the bundle .json from disk.
 *   2. We parse it client-side, validate the version, and render a
 *      preview: the slice's requests, the env block (informational
 *      only — values are `<redacted>` if they were secrets), and a
 *      summary of the captured run.
 *   3. User picks an optional target collection (default: new
 *      top-level entry).
 *   4. On confirm we POST multipart to `/api/bundles/import`. On
 *      success we refresh `collections-store` and open the imported
 *      request as a fresh editable tab (the Replay flow from Task 2).
 *
 * The dialog does NOT auto-apply env vars. Pasting `<redacted>` would
 * silently break a replay; the user has to recreate the env themselves.
 */
export function BundleImportDialog({ onClose }: { onClose: () => void }) {
  const navigate = useNavigate();
  const openRequestTab = useTabsStore((s) => s.openRequestTab);
  const collections = useCollectionsStore((s) => s.entries);
  const refreshCollections = useCollectionsStore((s) => s.refresh);

  const [file, setFile] = useState<File | null>(null);
  const [rawText, setRawText] = useState<string | null>(null);
  const [target, setTarget] = useState<string>('');
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);

  const parsed = useMemo<ParsedBundle | null>(() => {
    if (!rawText) return null;
    try {
      const doc = JSON.parse(rawText);
      if (typeof doc !== 'object' || doc === null) {
        return { ok: false, error: 'Bundle is not a JSON object.' };
      }
      const version = (doc as { bundle_version?: unknown }).bundle_version;
      if (version !== 1) {
        return {
          ok: false,
          error: `Unsupported bundle_version (${String(version)}). Expected 1.`,
        };
      }
      const slice = (doc as { collection_slice?: unknown }).collection_slice;
      const run = (doc as { run?: unknown }).run;
      if (!slice || typeof slice !== 'object' || !run || typeof run !== 'object') {
        return { ok: false, error: 'Bundle is missing `collection_slice` or `run`.' };
      }
      return { ok: true, doc: doc as BundleDoc };
    } catch (e) {
      return { ok: false, error: e instanceof Error ? e.message : 'Failed to parse JSON' };
    }
  }, [rawText]);

  const onPick = async (f: File | null) => {
    if (!f) {
      setFile(null);
      setRawText(null);
      return;
    }
    setFile(f);
    setError(null);
    const text = await f.text();
    setRawText(text);
  };

  const onConfirm = async () => {
    if (!file || !parsed?.ok || submitting) return;
    setSubmitting(true);
    setError(null);
    try {
      const result = await importRunBundle(file, target || null);
      // Refresh collections so the sidebar sees the new entry.
      await refreshCollections();
      // Open the imported request as a fresh editable tab. The bundle's
      // slice is guaranteed non-empty, so this is safe to read from the
      // doc we already parsed.
      const requestItem = parsed.doc.collection_slice.requests[0];
      const importedRequestId = result.request_ids[0] ?? null;
      openImportedRequest({
        collectionId: result.collection_id,
        requestId: importedRequestId,
        item: requestItem,
        openRequestTab,
      });
      navigate('/');
      onClose();
    } catch (e) {
      setError(formatApiError(e));
    } finally {
      setSubmitting(false);
    }
  };

  const requests = parsed?.ok ? parsed.doc.collection_slice.requests : [];
  const env = parsed?.ok ? parsed.doc.environment ?? null : null;
  const run = parsed?.ok ? parsed.doc.run : null;

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Import run bundle"
      className="fixed inset-0 z-50 flex items-start justify-center bg-black/50 p-6 pt-[10vh]"
      onClick={onClose}
      data-testid="bundle-import-dialog"
    >
      <div
        className="w-full max-w-2xl bg-surface border border-line rounded-lg shadow-2xl flex flex-col max-h-[80vh] overflow-hidden"
        onClick={(e) => e.stopPropagation()}
      >
        <header className="px-4 py-3 border-b border-line-subtle">
          <div className="text-sm font-semibold text-fg">Import run bundle</div>
          <div className="text-[11px] text-fg-subtle mt-0.5">
            Imports a single shared run as a new collection entry. Secrets and
            environment values are never auto-applied — you'll see them below
            so you can recreate the env manually.
          </div>
        </header>

        <div className="p-4 space-y-4 overflow-y-auto">
          <label className="flex flex-col gap-1.5 text-xs">
            <span className="text-fg-subtle">Bundle file</span>
            <input
              type="file"
              accept="application/json,.json"
              onChange={(e) => onPick(e.target.files?.[0] ?? null)}
              data-testid="bundle-import-file"
              className="text-xs"
            />
          </label>

          {parsed && !parsed.ok ? (
            <div
              className="text-xs text-status-error bg-status-error/5 border border-status-error/20 rounded p-2"
              data-testid="bundle-import-parse-error"
            >
              {parsed.error}
            </div>
          ) : null}

          {parsed?.ok ? (
            <>
              <label className="flex flex-col gap-1.5 text-xs">
                <span className="text-fg-subtle">
                  Target collection (optional — nests the slice as a folder)
                </span>
                <select
                  value={target}
                  onChange={(e) => setTarget(e.target.value)}
                  data-testid="bundle-import-target"
                  className="text-xs border border-line rounded px-2 py-1 bg-surface"
                >
                  <option value="">New collection (top-level)</option>
                  {collections
                    .filter((c) => !c.missing)
                    .map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name}
                      </option>
                    ))}
                </select>
              </label>

              <Section title={`Requests (${requests.length})`}>
                <ul className="text-xs divide-y divide-line-subtle">
                  {requests.map((r, i) => (
                    <li key={i} className="px-3 py-2 flex items-center gap-2">
                      <span
                        className={`text-[10px] font-bold ${methodTextClass(r.request?.method ?? 'GET')}`}
                      >
                        {(r.request?.method ?? 'GET').toUpperCase()}
                      </span>
                      <span className="font-mono truncate">{r.name}</span>
                      <span className="ml-auto text-fg-subtle truncate font-mono text-[10px]">
                        {r.request?.url?.raw ?? ''}
                      </span>
                    </li>
                  ))}
                </ul>
              </Section>

              {env ? (
                <Section title={`Environment "${env.id}" (informational)`}>
                  <table className="w-full text-xs">
                    <tbody>
                      {env.variables.map((v, i) => (
                        <tr key={i} className="border-t border-line-subtle">
                          <td className="px-3 py-1.5 font-mono text-fg-muted w-1/3 align-top">
                            {v.name}
                          </td>
                          <td className="px-3 py-1.5 font-mono text-fg break-all">
                            {v.is_secret ? (
                              <span className="text-fg-subtle italic">{v.value}</span>
                            ) : (
                              v.value
                            )}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </Section>
              ) : null}

              {run ? (
                <Section title="Run">
                  <dl className="text-xs px-3 py-2 grid grid-cols-2 gap-x-3 gap-y-1">
                    <dt className="text-fg-subtle">Method</dt>
                    <dd className="font-mono text-fg">{run.method}</dd>
                    <dt className="text-fg-subtle">URL</dt>
                    <dd className="font-mono text-fg break-all">{run.url_raw}</dd>
                    <dt className="text-fg-subtle">Status</dt>
                    <dd className="font-mono text-fg">{run.response_status ?? '—'}</dd>
                    {run.timing_ms != null ? (
                      <>
                        <dt className="text-fg-subtle">Timing</dt>
                        <dd className="font-mono text-fg">{run.timing_ms}ms</dd>
                      </>
                    ) : null}
                  </dl>
                </Section>
              ) : null}
            </>
          ) : null}

          {error ? (
            <div
              className="text-xs text-status-error bg-status-error/5 border border-status-error/20 rounded p-2"
              data-testid="bundle-import-error"
            >
              {error}
            </div>
          ) : null}
        </div>

        <footer className="px-4 py-3 border-t border-line-subtle flex items-center justify-end gap-2">
          <button
            type="button"
            onClick={onClose}
            className="px-3 py-1 text-xs border border-line rounded hover:bg-surface-hover"
            data-testid="bundle-import-cancel"
          >
            Cancel
          </button>
          <button
            type="button"
            onClick={onConfirm}
            disabled={!parsed?.ok || submitting}
            className="px-3 py-1 text-xs border border-line rounded bg-primary text-primary-foreground hover:opacity-90 disabled:opacity-50"
            data-testid="bundle-import-confirm"
          >
            {submitting ? 'Importing…' : 'Import'}
          </button>
        </footer>
      </div>
    </div>
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section className="border border-line-subtle rounded overflow-hidden">
      <h3 className="px-3 py-1.5 text-[10px] uppercase tracking-wide text-fg-subtle bg-surface-2">
        {title}
      </h3>
      <div className="bg-surface">{children}</div>
    </section>
  );
}

function formatApiError(e: unknown): string {
  if (!e || typeof e !== 'object') return 'Import failed';
  const payload = (e as { payload?: { message?: string } }).payload;
  if (payload && typeof payload.message === 'string') return payload.message;
  return e instanceof Error ? e.message : 'Import failed';
}

/**
 * Take the imported bundle's request item and feed it into `tabs-store`
 * as a fresh editable tab. Mirrors the shape `Replay` builds in
 * `RunDetailView`, with the difference that we read the request body /
 * headers out of the v2.1 slice (not out of `request_payload_json` —
 * the synthesised Run keeps the same payload, but the slice is the
 * canonical source for re-editing).
 */
function openImportedRequest(args: {
  collectionId: string;
  requestId: string | null;
  item: BundleRequestItem;
  openRequestTab: ReturnType<typeof useTabsStore.getState>['openRequestTab'];
}) {
  const { collectionId, requestId, item, openRequestTab } = args;
  const req = item.request ?? {};
  const headers = (req.header ?? []).map((h) => ({
    key: h.key ?? '',
    value: h.value ?? '',
    disabled: !!h.disabled,
  }));
  const params = (req.url?.query ?? []).map((q) => ({
    key: q.key ?? '',
    value: q.value ?? '',
    disabled: !!q.disabled,
  }));
  const { bodyMode, body } = unpackBody(req.body ?? null);

  openRequestTab({
    collectionId,
    requestId,
    name: item.name ?? `${(req.method ?? 'GET').toUpperCase()} ${req.url?.raw ?? ''}`,
    method: (req.method ?? 'GET').toUpperCase(),
    url: req.url?.raw ?? '',
    headers,
    params,
    bodyMode,
    body,
  });
}

function unpackBody(body: BundleRequestBody | null): {
  bodyMode: string | null;
  body: unknown;
} {
  if (!body || typeof body !== 'object') return { bodyMode: null, body: null };
  const mode = body.mode;
  if (mode === 'raw') return { bodyMode: 'raw', body: body.raw ?? '' };
  if (mode === 'urlencoded') return { bodyMode: 'urlencoded', body: body.urlencoded ?? [] };
  if (mode === 'formdata') return { bodyMode: 'form-data', body: body.formdata ?? [] };
  if (mode === 'file') return { bodyMode: 'binary', body: body.file?.src ?? '' };
  return { bodyMode: null, body: null };
}

type BundleRequestBody = {
  mode?: string;
  raw?: string;
  urlencoded?: Array<{ key?: string; value?: string; disabled?: boolean }>;
  formdata?: Array<{ key?: string; value?: string; src?: string; type?: string; disabled?: boolean }>;
  file?: { src?: string };
};

type BundleRequestItem = {
  name?: string;
  request?: {
    method?: string;
    header?: Array<{ key?: string; value?: string; disabled?: boolean }>;
    url?: {
      raw?: string;
      query?: Array<{ key?: string; value?: string; disabled?: boolean }>;
    };
    body?: BundleRequestBody;
  };
};

type BundleDoc = {
  bundle_version: number;
  exported_at?: string;
  exporter?: string;
  collection_slice: {
    name?: string;
    requests: BundleRequestItem[];
  };
  environment?: {
    id: string;
    variables: Array<{ name: string; value: string; is_secret: boolean }>;
  } | null;
  run?: {
    method: string;
    url_raw: string;
    response_status?: number | null;
    timing_ms?: number | null;
  };
};

type ParsedBundle =
  | { ok: true; doc: BundleDoc }
  | { ok: false; error: string };

// Re-export the import API type alias so consumers don't have to dual-import.
export type { BundleImportResult };
