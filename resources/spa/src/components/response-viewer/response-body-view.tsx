import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { RunResult } from '@/api/types';
import { fetchRunBodyChunk } from '@/api/runs';
import { useUiStore, type ResponseBodyFormat } from '@/stores/ui-store';
import { highlightJson } from '@/lib/highlight-json';
import { MonacoArea } from '@/components/monaco-area';

/**
 * Map a Content-Type header to a Monaco language id. Anything we don't
 * recognise falls back to plaintext, which still gets find/replace,
 * folding, and copy with selection — just no syntax colouring.
 */
function detectFromContentType(contentType: string): 'json' | 'xml' | 'plaintext' {
  if (!contentType) return 'plaintext';
  const ct = contentType.toLowerCase();
  if (ct.includes('json')) return 'json';
  if (ct.includes('xml') || ct.includes('html')) return 'xml';
  return 'plaintext';
}

const FORMATS: { id: ResponseBodyFormat; label: string }[] = [
  { id: 'pretty', label: 'Pretty' },
  { id: 'raw', label: 'Raw' },
  { id: 'preview', label: 'Preview' },
];

function getContentType(headers: Record<string, string[]>): string {
  for (const [k, v] of Object.entries(headers ?? {})) {
    if (k.toLowerCase() === 'content-type') {
      return (v[0] ?? '').toLowerCase();
    }
  }
  return '';
}

const STREAMED_CHUNK_BYTES = 64 * 1024;

/**
 * v0.7.3 — when the server marks a response as streamed (body spilled to
 * disk), the SPA gets a `body: null` and must paginate through
 * `GET /api/runs/{id}/body`. This view fetches the initial 64 KB on
 * mount, appends more on scroll, and offers a "Download full" escape
 * hatch that asks for the entire remaining body in one shot.
 */
export function ResponseBodyView({
  result,
  runId,
}: {
  result: RunResult | null;
  runId?: number | null;
}) {
  if (result?.body_streamed && (runId ?? null) !== null) {
    return <StreamedBodyView runId={runId as number} result={result} />;
  }
  return <InlineBodyView result={result} />;
}

function InlineBodyView({ result }: { result: RunResult | null }) {
  const fmt = useUiStore((s) => s.responseBodyFormat);
  const setFmt = useUiStore((s) => s.setResponseBodyFormat);

  const contentType = useMemo(
    () => (result ? getContentType(result.headers) : ''),
    [result]
  );

  const pretty = useMemo(() => {
    if (!result?.body) return '';
    try {
      return JSON.stringify(JSON.parse(result.body), null, 2);
    } catch {
      return result.body;
    }
  }, [result?.body]);

  if (!result) return null;

  if (result.error_kind && !result.body) {
    return (
      <div className="flex-1 p-3 text-xs text-fg-subtle">
        No response body. The error is shown in the banner above.
      </div>
    );
  }

  const body = result.body ?? '';
  const isHtml = contentType.includes('text/html');
  const isImage = contentType.startsWith('image/');

  const language = detectFromContentType(contentType);

  return (
    <div className="flex-1 flex flex-col min-h-0 min-w-0" style={{ background: 'var(--pc-code-bg)' }}>
      <FormatToolbar value={fmt} onChange={setFmt} contentType={contentType} />
      {fmt === 'pretty' && (
        <MonacoArea
          value={pretty}
          onChange={() => {}}
          language={language}
          readOnly
          className="flex-1 min-w-0"
        />
      )}
      {fmt === 'raw' && (
        <MonacoArea
          value={body}
          onChange={() => {}}
          language="plaintext"
          readOnly
          className="flex-1 min-w-0"
        />
      )}
      {fmt === 'preview' && (
        <PreviewBody body={body} contentType={contentType} isHtml={isHtml} isImage={isImage} pretty={pretty} />
      )}
    </div>
  );
}

/**
 * v0.7.3 — paginated viewer for streamed response bodies. We deliberately
 * use a plain scroll container instead of Monaco here: Monaco's diff-on-
 * change pass is O(text length) and pasting a 50 MB body into it freezes
 * the editor. A `<pre>` with whitespace-preserved text scrolls without
 * re-layout cost. Syntax colouring is the trade-off, but the user can
 * still `Download full` to feed it into a real editor.
 */
export function StreamedBodyView({
  runId,
  result,
}: {
  runId: number;
  result: RunResult;
}) {
  const contentType = useMemo(() => getContentType(result.headers), [result.headers]);
  const [content, setContent] = useState('');
  const [offset, setOffset] = useState(0);
  const [total, setTotal] = useState<number | null>(result.size_bytes ?? null);
  const [eof, setEof] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const scrollRef = useRef<HTMLDivElement | null>(null);
  // Guard against concurrent fetches racing each other into duplicate
  // appends — `loading` alone doesn't help because React batches the
  // state update, so the scroll handler can fire twice before `loading`
  // becomes true.
  const inFlight = useRef(false);

  const loadNext = useCallback(async () => {
    if (eof || inFlight.current) return;
    inFlight.current = true;
    setLoading(true);
    setError(null);
    try {
      const chunk = await fetchRunBodyChunk(runId, offset, STREAMED_CHUNK_BYTES);
      setContent((prev) => prev + chunk.content);
      setOffset(chunk.offset + chunk.length);
      setTotal(chunk.total_bytes);
      if (chunk.eof) setEof(true);
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e));
    } finally {
      setLoading(false);
      inFlight.current = false;
    }
  }, [runId, offset, eof]);

  // Initial chunk. Re-fires when `runId` changes (e.g. user re-sends and
  // gets a new streamed run on the same tab).
  useEffect(() => {
    setContent('');
    setOffset(0);
    setEof(false);
    setError(null);
    setTotal(result.size_bytes ?? null);
    inFlight.current = false;
    // Defer to next tick so the cleared state lands before the fetch
    // schedules a setState — otherwise React can drop the initial setContent.
    let cancelled = false;
    (async () => {
      try {
        inFlight.current = true;
        setLoading(true);
        const chunk = await fetchRunBodyChunk(runId, 0, STREAMED_CHUNK_BYTES);
        if (cancelled) return;
        setContent(chunk.content);
        setOffset(chunk.offset + chunk.length);
        setTotal(chunk.total_bytes);
        if (chunk.eof) setEof(true);
      } catch (e) {
        if (!cancelled) setError(e instanceof Error ? e.message : String(e));
      } finally {
        if (!cancelled) setLoading(false);
        inFlight.current = false;
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [runId, result.size_bytes]);

  const onScroll = useCallback(() => {
    const el = scrollRef.current;
    if (!el || eof || loading) return;
    // "Near the bottom" is 200 px — same heuristic the task brief calls
    // out. Smaller than that would feel jumpy on fast scrolls; larger
    // would prefetch more aggressively than needed.
    if (el.scrollHeight - el.scrollTop - el.clientHeight < 200) {
      void loadNext();
    }
  }, [eof, loading, loadNext]);

  const downloadFull = useCallback(async () => {
    if (total === null) return;
    setLoading(true);
    setError(null);
    try {
      const chunk = await fetchRunBodyChunk(runId, 0, total);
      const blob = new Blob([chunk.content], { type: contentType || 'application/octet-stream' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `run-${runId}-body.bin`;
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 0);
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e));
    } finally {
      setLoading(false);
    }
  }, [runId, total, contentType]);

  return (
    <div
      className="flex-1 flex flex-col min-h-0 min-w-0"
      data-testid="streamed-body-view"
      style={{ background: 'var(--pc-code-bg)' }}
    >
      <div className="px-3 py-1.5 border-b border-line-subtle flex items-center gap-2 text-xs bg-app">
        <span className="text-fg-subtle font-mono text-[11px]">
          Showing {formatBytes(content.length)}
          {total !== null ? ` / ${formatBytes(total)}` : ''}
        </span>
        {contentType ? (
          <span className="ml-2 text-fg-subtle font-mono text-[11px]">{contentType}</span>
        ) : null}
        <span className="ml-auto flex items-center gap-2">
          {loading ? (
            <span className="text-[11px] text-fg-subtle" role="status">Loading…</span>
          ) : null}
          <button
            type="button"
            onClick={downloadFull}
            disabled={loading || total === null}
            className="px-2 py-1 rounded text-[11px] font-medium text-fg-muted hover:text-fg hover:bg-surface-hover disabled:text-fg-subtle disabled:cursor-not-allowed"
            data-testid="download-full"
          >
            Download full
          </button>
        </span>
      </div>
      {error ? (
        <div className="px-3 py-1 text-[11px] text-fg" style={{ color: 'var(--pc-status-error)' }}>
          {error}
        </div>
      ) : null}
      <div
        ref={scrollRef}
        onScroll={onScroll}
        data-testid="streamed-body-scroll"
        className="flex-1 overflow-auto"
      >
        <pre
          className="p-3 text-xs font-mono whitespace-pre m-0"
          style={{ color: 'var(--pc-code-text)' }}
        >
          {content}
        </pre>
      </div>
    </div>
  );
}

function formatBytes(n: number): string {
  if (n < 1024) return `${n} B`;
  if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
  return `${(n / 1024 / 1024).toFixed(2)} MB`;
}

function FormatToolbar({
  value, onChange, contentType,
}: {
  value: ResponseBodyFormat;
  onChange: (f: ResponseBodyFormat) => void;
  contentType: string;
}) {
  return (
    <div className="px-3 py-1.5 border-b border-line-subtle flex items-center gap-1 text-xs bg-app">
      <div className="inline-flex items-center gap-0.5">
        {FORMATS.map((f) => (
          <button
            key={f.id}
            onClick={() => onChange(f.id)}
            className={`px-2.5 py-1 rounded-md text-[11px] font-medium transition-colors ${
              value === f.id
                ? 'bg-surface-3 text-fg'
                : 'text-fg-muted hover:bg-surface-hover hover:text-fg'
            }`}
          >
            {f.label}
          </button>
        ))}
      </div>
      {contentType ? (
        <span className="ml-2 text-fg-subtle font-mono text-[11px]">{contentType}</span>
      ) : null}
    </div>
  );
}

function PreviewBody({
  body, contentType, isHtml, isImage, pretty,
}: {
  body: string;
  contentType: string;
  isHtml: boolean;
  isImage: boolean;
  pretty: string;
}) {
  if (isHtml && body) {
    return (
      <iframe
        title="HTML preview"
        sandbox=""
        srcDoc={body}
        className="flex-1 w-full bg-white border-0"
      />
    );
  }
  if (isImage && body) {
    const dataUrl = body.startsWith('data:')
      ? body
      : `data:${contentType};base64,${btoa(body)}`;
    return (
      <div className="flex-1 overflow-auto p-3 flex items-center justify-center" style={{ background: 'var(--pc-code-bg)' }}>
        <img src={dataUrl} alt="response" className="max-w-full max-h-full" />
      </div>
    );
  }
  // Fallback: pretty-printed JSON
  return (
    <div className="flex-1 flex flex-col">
      <div className="px-3 py-1.5 text-[11px] text-fg-subtle border-b border-line-subtle">
        No HTML preview for <span className="font-mono">{contentType || 'unknown'}</span> — showing pretty JSON.
      </div>
      <pre className="flex-1 overflow-auto p-3 text-xs font-mono whitespace-pre" style={{ color: 'var(--pc-code-text)' }}>
        {highlightJson(pretty)}
      </pre>
    </div>
  );
}
