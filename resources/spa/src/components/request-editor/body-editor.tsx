import { useTabsStore } from '@/stores/tabs-store';
import { JsonCodeArea } from '@/components/json-code-area';
import { MonacoArea } from '@/components/monaco-area';
import { config } from '@/lib/config';
import { KeyValueTable } from './key-value-table';
import { BodyFormData } from './body-form-data';
import { BodyBinary } from './body-binary';
import type { FormDataRow, KeyValue } from '@/api/types';

const MODES = [
  { value: '', label: 'none' },
  { value: 'raw', label: 'raw' },
  { value: 'urlencoded', label: 'urlencoded' },
  { value: 'form-data', label: 'form-data' },
  { value: 'binary', label: 'binary' },
] as const;

type ModeValue = (typeof MODES)[number]['value'];

/**
 * Pick a fresh body for the target mode. Switching modes wipes the body
 * deliberately — the shapes are incompatible (string vs row[] vs File)
 * and silently casting between them would surprise the user the next
 * time they hit Send.
 */
function emptyBodyFor(mode: ModeValue): unknown {
  switch (mode) {
    case 'raw':
      return '';
    case 'urlencoded':
      return [] as KeyValue[];
    case 'form-data':
      return [] as FormDataRow[];
    case 'binary':
      return null;
    default:
      return null;
  }
}

export function BodyEditor({ tabId }: { tabId: string }) {
  const tab = useTabsStore((s) => s.tabs.find((t) => t.id === tabId));
  const update = useTabsStore((s) => s.updateTab);

  if (!tab) return null;

  const currentMode = (tab.bodyMode ?? '') as ModeValue;
  const bodyText = typeof tab.body === 'string' ? tab.body : '';
  const isJsonish = bodyText.trim().startsWith('{') || bodyText.trim().startsWith('[');

  const formatJson = () => {
    try {
      const formatted = JSON.stringify(JSON.parse(bodyText), null, 2);
      update(tabId, { body: formatted });
    } catch {
      // not valid JSON; leave body unchanged
    }
  };

  const setMode = (mode: ModeValue) => {
    update(tabId, {
      bodyMode: mode === '' ? null : mode,
      body: emptyBodyFor(mode),
    });
  };

  return (
    <div className="p-3 flex flex-col gap-2 h-full min-h-0">
      <div className="flex items-center gap-1 text-xs">
        <div role="tablist" aria-label="body mode" className="flex items-center gap-1">
          {MODES.map((m) => {
            const active = currentMode === m.value;
            return (
              <button
                key={m.value}
                role="tab"
                aria-selected={active}
                onClick={() => setMode(m.value)}
                className={`px-2 py-1 rounded-md border text-xs ${
                  active
                    ? 'bg-surface-2 border-line text-fg'
                    : 'bg-transparent border-line-subtle text-fg-muted hover:bg-surface-2'
                }`}
              >
                {m.label}
              </button>
            );
          })}
        </div>
        {currentMode === 'raw' && isJsonish ? (
          <button
            onClick={formatJson}
            className="ml-auto text-[11px] px-2 py-1 rounded-md border border-line-subtle bg-surface-2 hover:bg-surface-hover text-fg"
            title="Pretty-print JSON"
          >
            Format
          </button>
        ) : null}
      </div>
      {currentMode === 'raw' ? (
        config.editor.experimental_legacy_textarea ? (
          <JsonCodeArea
            value={bodyText}
            onChange={(next) => update(tabId, { body: next })}
            placeholder='{"name": "value"}'
            className="flex-1 min-h-[10rem] border border-line-subtle rounded-md overflow-hidden"
            style={{ background: 'var(--pc-code-bg)' }}
          />
        ) : (
          <MonacoArea
            value={bodyText}
            onChange={(next) => update(tabId, { body: next })}
            language="json"
            className="flex-1 min-h-[10rem] border border-line-subtle rounded-md overflow-hidden"
          />
        )
      ) : currentMode === 'urlencoded' ? (
        <KeyValueTable
          rows={Array.isArray(tab.body) ? (tab.body as KeyValue[]) : []}
          onChange={(rows) => update(tabId, { body: rows })}
          placeholder="Param"
        />
      ) : currentMode === 'form-data' ? (
        <BodyFormData
          rows={Array.isArray(tab.body) ? (tab.body as FormDataRow[]) : []}
          onChange={(rows) => update(tabId, { body: rows })}
        />
      ) : currentMode === 'binary' ? (
        (() => {
          const body = tab.body as { file?: File | null; filename?: string } | File | null;
          const file = body instanceof File ? body : (body?.file ?? null);
          const filename = body instanceof File ? body.name : (body?.filename ?? null);
          return (
            <BodyBinary
              file={file ?? null}
              filename={filename}
              onChange={(f) =>
                update(tabId, { body: f ? f : { filename: filename ?? undefined } })
              }
            />
          );
        })()
      ) : (
        <p className="text-xs text-fg-subtle">No body.</p>
      )}
    </div>
  );
}
