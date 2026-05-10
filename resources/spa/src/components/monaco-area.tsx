import { Suspense, lazy } from 'react';

/**
 * Lazy-loaded Monaco wrapper.
 *
 * Monaco itself is large (~500 kB after gzip), so we never want it in the
 * initial bundle. The dynamic import below is paired with a `manualChunks`
 * rule in `vite.config.ts` to keep `monaco-editor` + `@monaco-editor/react`
 * in their own chunk, fetched the first time a `<MonacoArea>` mounts.
 *
 * This is used for both editable bodies (request) and read-only bodies
 * (response). For editable mode it gives proper JSON/XML language services
 * (folding, error squiggles, format-on-paste). For read-only mode it gives
 * find-in-response, folding, and copy with selection retention.
 *
 * Variable highlighting: Monaco does NOT highlight `{{var}}` tokens out
 * of the box the way `JsonCodeArea` did. v0.2.2 ships without this for
 * the body editor — it's tracked as a follow-up. Variable highlighting
 * for URL bar / params / headers / response status etc. is unaffected
 * (those don't go through MonacoArea).
 */
const Editor = lazy(() =>
  import('@monaco-editor/react').then((m) => ({ default: m.Editor })),
);

export type MonacoAreaProps = {
  value: string;
  onChange: (next: string) => void;
  language: 'json' | 'xml' | 'plaintext';
  readOnly?: boolean;
  className?: string;
};

export function MonacoArea({
  value,
  onChange,
  language,
  readOnly = false,
  className,
}: MonacoAreaProps) {
  return (
    <div className={className}>
      <Suspense
        fallback={
          <div className="p-3 text-xs text-fg-subtle font-mono">
            Loading editor…
          </div>
        }
      >
        <Editor
          value={value}
          onChange={(v) => onChange(v ?? '')}
          language={language}
          theme="vs-dark"
          loading={
            <div className="p-3 text-xs text-fg-subtle font-mono">
              Loading editor…
            </div>
          }
          options={{
            minimap: { enabled: false },
            readOnly,
            automaticLayout: true,
            fontFamily: 'var(--pc-mono-font, ui-monospace, monospace)',
            fontSize: 13,
            scrollBeyondLastLine: false,
            wordWrap: 'on',
            tabSize: 2,
            renderLineHighlight: 'line',
            scrollbar: { verticalScrollbarSize: 10, horizontalScrollbarSize: 10 },
          }}
        />
      </Suspense>
    </div>
  );
}
