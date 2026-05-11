import { useEffect, useRef, useState } from 'react';
import { useTabsStore } from '@/stores/tabs-store';
import { useUiStore, type ResponseSubTab, type WorkspaceLayout } from '@/stores/ui-store';
import { ResponseStatusBar } from './response-status-bar';
import { ResponseBodyView } from './response-body-view';
import { AssertionsPanel } from './assertions-panel';
import { SaveAsExpectedDialog } from './save-as-expected-dialog';
import { LayoutToggle } from '../workspace/layout-toggle';
import { buildCurl, buildCurlFromServer } from '@/lib/build-curl';
import { buildPostmanFragmentFromServer } from '@/lib/build-postman-fragment';
import { buildSnippetFromServer, SNIPPET_LANGUAGES, type SnippetLanguageId } from '@/lib/build-snippet';
import type { RunResult } from '@/api/types';

const TABS: { id: ResponseSubTab; label: string }[] = [
  { id: 'body', label: 'Body' },
  { id: 'headers', label: 'Headers' },
  { id: 'tests', label: 'Tests' },
];

export function ResponseViewer({
  tabId,
  layout = 'vertical',
}: {
  tabId: string;
  layout?: WorkspaceLayout;
}) {
  const tab = useTabsStore((s) => s.tabs.find((t) => t.id === tabId));
  const sub = useUiStore((s) => s.responseSubTab);
  const setSub = useUiStore((s) => s.setResponseSubTab);
  if (!tab) return null;
  const result = tab.lastResult;

  const headerCount = result ? Object.keys(result.headers ?? {}).length : 0;
  const outcomes = result?.evaluation?.outcomes ?? [];
  const passingCount = outcomes.filter((o) => o.ok).length;
  const totalCount = outcomes.length;

  // In horizontal layout the divider becomes vertical (handled by RequestEditor's
  // border-r). Drop the border-t we'd use for the stacked layout.
  // basis-1/2 + flex-1 + min-w-0 mirrors the request side so the split is a
  // true 50/50 in horizontal mode, regardless of how wide the response body
  // wants to be — wide JSON now scrolls inside the response pane instead of
  // pushing the divider rightward.
  const sectionClass =
    layout === 'horizontal'
      ? 'flex flex-col min-h-0 bg-app basis-1/2 flex-1 min-w-0'
      : 'flex-1 flex flex-col min-h-0 border-t border-line-subtle bg-app';

  return (
    <section className={sectionClass}>
      <ResponseStatusBar result={result} />
      <div className="flex items-stretch border-b border-line-subtle pl-3 pr-2 bg-app">
        {TABS.map((t) => {
          const isActive = sub === t.id;
          return (
            <button
              key={t.id}
              onClick={() => setSub(t.id)}
              className={`relative flex items-center gap-1.5 px-3 py-2 text-xs font-medium ${
                isActive ? 'text-fg' : 'text-fg-muted hover:text-fg'
              }`}
            >
              {t.label}
              {t.id === 'headers' && headerCount > 0 ? (
                <span className="text-[10px] text-fg-subtle">({headerCount})</span>
              ) : null}
              {t.id === 'tests' && totalCount > 0 ? (
                <span
                  className="text-[10px]"
                  style={{
                    color: passingCount === totalCount ? 'var(--pc-status-success)' : 'var(--pc-status-error)',
                  }}
                >
                  ({passingCount}/{totalCount})
                </span>
              ) : null}
              {isActive ? (
                <span className="absolute left-2 right-2 -bottom-px h-[2px] bg-accent rounded-t" aria-hidden />
              ) : null}
            </button>
          );
        })}
        <div className="ml-auto flex items-center gap-1">
          <SaveAsExpectedButton tabId={tabId} />
          <CopyMenu tabId={tabId} />
          <LayoutToggle />
        </div>
      </div>
      <div className="flex-1 overflow-auto flex flex-col min-h-0">
        {sub === 'body' && <ResponseBodyView result={result} runId={tab.lastRunId ?? null} />}
        {sub === 'headers' && <HeaderTable result={result} />}
        {sub === 'tests' && <AssertionsPanel evaluation={result?.evaluation ?? null} />}
      </div>
    </section>
  );
}

function CopyMenu({ tabId }: { tabId: string }) {
  const tab = useTabsStore((s) => s.tabs.find((t) => t.id === tabId));
  const includeSecrets = useUiStore((s) => s.curlIncludeSecrets);
  const setIncludeSecrets = useUiStore((s) => s.setCurlIncludeSecrets);
  const [open, setOpen] = useState(false);
  const [copiedLabel, setCopiedLabel] = useState<string | null>(null);
  // First-time confirmation gate for "Copy with secrets" — we'd rather warn
  // once per session than have a teammate paste an `Authorization: Bearer
  // sk-real-key` into Slack by reflex.
  const [secretsAcknowledged, setSecretsAcknowledged] = useState(false);
  // Snippet sub-menu: closed by default — only one extra click to expand.
  const [snippetOpen, setSnippetOpen] = useState(false);
  const ref = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    if (!open) return;
    const onClickAway = (e: MouseEvent) => {
      if (ref.current && !ref.current.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener('mousedown', onClickAway);
    return () => document.removeEventListener('mousedown', onClickAway);
  }, [open]);

  if (!tab) return null;

  const copy = async (text: string, label: string) => {
    try {
      await navigator.clipboard.writeText(text);
      setCopiedLabel(label);
      setTimeout(() => setCopiedLabel(null), 1500);
    } catch {
      const ta = document.createElement('textarea');
      ta.value = text;
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      document.body.removeChild(ta);
      setCopiedLabel(label);
      setTimeout(() => setCopiedLabel(null), 1500);
    }
    setOpen(false);
  };

  const body = tab.lastResult?.body ?? '';
  const hasBody = body !== '' && body !== null;

  return (
    <div ref={ref} className="relative">
      <button
        onClick={() => setOpen((v) => !v)}
        title="Copy options"
        className="inline-flex items-center gap-1 px-2 py-1 rounded text-[11px] font-medium text-fg-muted hover:text-fg hover:bg-surface-hover"
      >
        <CopyIcon />
        {copiedLabel ?? 'Copy'}
        <Caret />
      </button>
      {open ? (
        <div className="absolute right-0 mt-1 w-56 z-30 bg-surface border border-line rounded-md shadow-lg overflow-hidden">
          <button
            onClick={() => hasBody && copy(String(body), 'Body copied')}
            disabled={!hasBody}
            className="w-full text-left px-3 py-2 text-xs hover:bg-surface-hover text-fg disabled:text-fg-subtle disabled:cursor-not-allowed flex flex-col gap-0.5"
          >
            <span className="font-medium">Copy response body</span>
            <span className="text-[10px] text-fg-subtle">
              {hasBody ? 'Plain text from the last run' : 'No response yet'}
            </span>
          </button>
          <button
            onClick={async () => {
              try {
                const curl = await buildCurlFromServer(tab, { includeSecrets: false });
                setIncludeSecrets(false);
                await copy(curl, 'cURL copied');
              } catch {
                // Network down / package endpoint unreachable — fall back
                // to the literal-values renderer so the button still works
                // offline. Variables stay as `{{token}}` in this path.
                await copy(buildCurl(tab), 'cURL copied (offline)');
              }
            }}
            className="w-full text-left px-3 py-2 text-xs hover:bg-surface-hover text-fg border-t border-line-subtle flex flex-col gap-0.5"
          >
            <span className="font-medium">Copy as cURL (mask secrets)</span>
            <span className="text-[10px] text-fg-subtle">
              Resolved variables, secret values redacted
            </span>
          </button>
          <button
            onClick={async () => {
              if (!secretsAcknowledged) {
                const ok = window.confirm(
                  'Secrets will be in your clipboard. Continue?',
                );
                if (!ok) return;
                setSecretsAcknowledged(true);
              }
              try {
                const curl = await buildCurlFromServer(tab, { includeSecrets: true });
                setIncludeSecrets(true);
                await copy(curl, 'cURL with secrets copied');
              } catch {
                await copy(buildCurl(tab), 'cURL copied (offline)');
              }
            }}
            className="w-full text-left px-3 py-2 text-xs hover:bg-surface-hover text-fg border-t border-line-subtle flex flex-col gap-0.5"
            title={includeSecrets ? 'Last used' : undefined}
          >
            <span className="font-medium flex items-center gap-1">
              Copy with secrets
              {includeSecrets ? (
                <span className="text-[9px] uppercase tracking-wide text-amber-500">last used</span>
              ) : null}
            </span>
            <span className="text-[10px] text-fg-subtle">
              Pastes real tokens. Use only when sharing with trusted teammates.
            </span>
          </button>
          <div className="border-t border-line-subtle">
            <button
              type="button"
              onClick={() => setSnippetOpen((v) => !v)}
              data-testid="copy-snippet-toggle"
              aria-expanded={snippetOpen}
              className="w-full text-left px-3 py-2 text-xs hover:bg-surface-hover text-fg flex items-center justify-between"
            >
              <span className="flex flex-col gap-0.5">
                <span className="font-medium">Copy as snippet</span>
                <span className="text-[10px] text-fg-subtle">
                  Runnable code for PHP / JS / Python — resolves variables and masks secrets.
                </span>
              </span>
              <span
                className="text-[10px] text-fg-subtle transition-transform"
                style={{ transform: snippetOpen ? 'rotate(90deg)' : 'none' }}
                aria-hidden
              >
                ▸
              </span>
            </button>
            {snippetOpen
              ? SNIPPET_LANGUAGES.map((lang) => (
                  <button
                    key={lang.id}
                    type="button"
                    data-testid={`copy-snippet-${lang.id}`}
                    onClick={async () => {
                      try {
                        const snippet = await buildSnippetFromServer(
                          tab,
                          lang.id as SnippetLanguageId,
                          { includeSecrets: false },
                        );
                        await copy(snippet, `${lang.label} snippet copied`);
                      } catch {
                        // No offline fallback — generators live server-side
                        // so the secret-masking + variable-resolution stays
                        // in one place. Surface a transient failure.
                        setCopiedLabel('Snippet failed');
                        setTimeout(() => setCopiedLabel(null), 1500);
                        setOpen(false);
                      }
                    }}
                    className="w-full text-left pl-7 pr-3 py-1.5 text-xs hover:bg-surface-hover text-fg"
                  >
                    {lang.label}
                  </button>
                ))
              : null}
          </div>
          <button
            onClick={async () => {
              try {
                const fragment = await buildPostmanFragmentFromServer(tab);
                await copy(fragment, 'Postman fragment copied');
              } catch {
                // Server unreachable — there's no offline fallback for
                // the v2.1 export (it needs the same DTO normalisation the
                // server does). Surface a one-shot copy failure so the
                // user knows to retry rather than silently leaving the
                // clipboard untouched.
                setCopiedLabel('Fragment export failed');
                setTimeout(() => setCopiedLabel(null), 1500);
                setOpen(false);
              }
            }}
            data-testid="copy-postman-fragment"
            className="w-full text-left px-3 py-2 text-xs hover:bg-surface-hover text-fg border-t border-line-subtle flex flex-col gap-0.5"
          >
            <span className="font-medium">Copy as Postman fragment</span>
            <span className="text-[10px] text-fg-subtle">
              Single-request Postman v2.1 JSON — paste into a Postman folder or a bug report.
            </span>
          </button>
        </div>
      ) : null}
    </div>
  );
}

function CopyIcon() {
  return (
    <svg viewBox="0 0 16 16" width="11" height="11" aria-hidden>
      <path
        fill="currentColor"
        d="M0 6.75C0 5.784.784 5 1.75 5h1.5a.75.75 0 0 1 0 1.5h-1.5a.25.25 0 0 0-.25.25v7.5c0 .138.112.25.25.25h7.5a.25.25 0 0 0 .25-.25v-1.5a.75.75 0 0 1 1.5 0v1.5A1.75 1.75 0 0 1 9.25 16h-7.5A1.75 1.75 0 0 1 0 14.25z"
      />
      <path
        fill="currentColor"
        d="M5 1.75C5 .784 5.784 0 6.75 0h7.5C15.216 0 16 .784 16 1.75v7.5A1.75 1.75 0 0 1 14.25 11h-7.5A1.75 1.75 0 0 1 5 9.25zm1.75-.25a.25.25 0 0 0-.25.25v7.5c0 .138.112.25.25.25h7.5a.25.25 0 0 0 .25-.25v-7.5a.25.25 0 0 0-.25-.25z"
      />
    </svg>
  );
}

function Caret() {
  return (
    <svg viewBox="0 0 16 16" width="9" height="9" aria-hidden>
      <path fill="currentColor" d="M4 6l4 4 4-4z" />
    </svg>
  );
}

/**
 * Trigger for the "save as expected sample" dialog. Hidden when there's
 * no response body to infer a schema from — the v0.3.5 flow only makes
 * sense after a successful run produced a body.
 */
function SaveAsExpectedButton({ tabId }: { tabId: string }) {
  const tab = useTabsStore((s) => s.tabs.find((t) => t.id === tabId));
  const [open, setOpen] = useState(false);
  if (!tab) return null;
  const body = tab.lastResult?.body;
  const hasBody = typeof body === 'string' && body !== '';
  if (!hasBody) return null;
  return (
    <>
      <button
        type="button"
        onClick={() => setOpen(true)}
        title="Generate JSON Schema + default matchers from this response"
        className="inline-flex items-center gap-1 px-2 py-1 rounded text-[11px] font-medium text-fg-muted hover:text-fg hover:bg-surface-hover"
      >
        <SaveIcon />
        Save as expected
      </button>
      {open ? (
        <SaveAsExpectedDialog
          tabId={tabId}
          responseBody={body as string}
          responseStatus={tab.lastResult?.status ?? 0}
          timingMs={tab.lastResult?.timing_ms ?? 0}
          onClose={() => setOpen(false)}
        />
      ) : null}
    </>
  );
}

function SaveIcon() {
  return (
    <svg viewBox="0 0 16 16" width="11" height="11" aria-hidden>
      <path
        fill="currentColor"
        d="M2 2.75A1.75 1.75 0 0 1 3.75 1h7.836c.464 0 .909.184 1.237.513l1.664 1.664c.329.328.513.773.513 1.237V13.25A1.75 1.75 0 0 1 13.25 15h-1.5a.75.75 0 0 1-.75-.75v-3.5a.25.25 0 0 0-.25-.25h-5.5a.25.25 0 0 0-.25.25v3.5a.75.75 0 0 1-.75.75h-1.5A1.75 1.75 0 0 1 2 13.25zM10.5 8.5h-5a1.75 1.75 0 0 0-1.75 1.75v3.25h.5v-3a.75.75 0 0 1 .75-.75h6a.75.75 0 0 1 .75.75v3h.5v-3.25A1.75 1.75 0 0 0 10.5 8.5z"
      />
    </svg>
  );
}

function HeaderTable({ result }: { result: RunResult | null }) {
  if (!result) return <div className="p-3 text-xs text-fg-subtle">No response yet.</div>;
  const entries = Object.entries(result.headers ?? {});
  if (entries.length === 0) return <div className="p-3 text-xs text-fg-subtle">No headers.</div>;
  return (
    <table className="w-full text-xs font-mono">
      <thead className="text-[10px] uppercase tracking-wide text-fg-subtle bg-surface-2">
        <tr>
          <th scope="col" className="px-3 py-1.5 text-left font-medium w-1/3">Key</th>
          <th scope="col" className="px-3 py-1.5 text-left font-medium">Value</th>
        </tr>
      </thead>
      <tbody>
        {entries.map(([k, v]) => (
          <tr key={k} className="border-t border-line-subtle">
            <td className="px-3 py-1 text-fg-muted align-top">{k}</td>
            <td className="px-3 py-1 text-fg break-all">{v.join(', ')}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}
