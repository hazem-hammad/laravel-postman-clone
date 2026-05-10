import { useEffect, useState } from 'react';
import { useTabsStore } from '@/stores/tabs-store';
import { useUiStore } from '@/stores/ui-store';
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
 * Walk `text` up to `position`, counting newlines, to derive a 1-based
 * (line, col) coordinate. Used to translate the byte-offset that V8/JSC
 * report in `JSON.parse` errors into a user-friendly squiggle marker.
 */
function getLineCol(text: string, position: number): { line: number; col: number } {
  let line = 1;
  let lastNewline = -1;
  for (let i = 0; i < position && i < text.length; i++) {
    if (text.charCodeAt(i) === 10 /* \n */) {
      line++;
      lastNewline = i;
    }
  }
  return { line, col: position - lastNewline };
}

/**
 * Recursively sort object keys alphabetically. Arrays preserve their order
 * (sorting array elements would change semantics — e.g. a list of pipeline
 * steps), but their items are descended into so nested object keys still
 * get sorted. Returns a new value tree; the input is not mutated.
 */
function sortKeysDeep<T>(value: T): T {
  if (Array.isArray(value)) {
    return value.map((v) => sortKeysDeep(v)) as unknown as T;
  }
  if (value && typeof value === 'object') {
    return Object.keys(value as object)
      .sort()
      .reduce(
        (acc, k) => {
          (acc as Record<string, unknown>)[k] = sortKeysDeep(
            (value as Record<string, unknown>)[k],
          );
          return acc;
        },
        {} as Record<string, unknown>,
      ) as unknown as T;
  }
  return value;
}

type ValidateResult =
  | { ok: true }
  | { ok: false; line: number; col: number; message: string }
  | null;

/**
 * Cheap synchronous JSON validator. Returns `null` for empty input so the
 * caller can render no indicator at all (vs. an invalid marker for a real
 * parse failure).
 *
 * V8 and JSC produce different error message shapes — V8 has historically
 * said "Unexpected token X in JSON at position N", and newer V8 builds plus
 * Bun emit "at line N column M". Both are tried; falling back to (0, 0)
 * keeps the UI honest without inventing a fake coordinate.
 */
function validate(json: string): ValidateResult {
  if (json.trim() === '') return null;
  try {
    JSON.parse(json);
    return { ok: true };
  } catch (e) {
    const message = (e as Error).message;
    const posMatch = /position\s+(\d+)/.exec(message);
    if (posMatch) {
      const { line, col } = getLineCol(json, Number(posMatch[1]));
      return { ok: false, line, col, message };
    }
    const lineMatch = /line\s+(\d+).*column\s+(\d+)/.exec(message);
    if (lineMatch) {
      return {
        ok: false,
        line: Number(lineMatch[1]),
        col: Number(lineMatch[2]),
        message,
      };
    }
    return { ok: false, line: 0, col: 0, message };
  }
}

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
  const sortKeys = useUiStore((s) => s.editorSortKeys);
  const setSortKeys = useUiStore((s) => s.setEditorSortKeys);

  if (!tab) return null;

  const currentMode = (tab.bodyMode ?? '') as ModeValue;
  const bodyText = typeof tab.body === 'string' ? tab.body : '';
  const isJsonish = bodyText.trim().startsWith('{') || bodyText.trim().startsWith('[');

  // Debounced validation result. We re-validate after a 250ms idle so that
  // the indicator doesn't flicker on every keystroke through a half-typed
  // object literal. The first paint runs validate eagerly so the indicator
  // appears immediately for already-saved bodies; subsequent edits go
  // through the timer.
  const [validation, setValidation] = useState<ValidateResult>(() =>
    currentMode === 'raw' ? validate(bodyText) : null,
  );
  useEffect(() => {
    if (currentMode !== 'raw') {
      setValidation(null);
      return;
    }
    const id = setTimeout(() => setValidation(validate(bodyText)), 250);
    return () => clearTimeout(id);
  }, [bodyText, currentMode]);

  const formatJson = () => {
    try {
      const parsed = JSON.parse(bodyText);
      const tree = sortKeys ? sortKeysDeep(parsed) : parsed;
      const formatted = JSON.stringify(tree, null, 2);
      update(tabId, { body: formatted });
    } catch {
      // not valid JSON; leave body unchanged
    }
  };

  const minifyJson = () => {
    try {
      const minified = JSON.stringify(JSON.parse(bodyText));
      update(tabId, { body: minified });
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
          <div className="ml-auto flex items-center gap-1">
            {validation && validation.ok ? (
              <span
                title="Valid JSON"
                aria-label="Valid JSON"
                className="text-[11px] text-status-success font-mono leading-none px-1"
              >
                {/* checkmark */}✓
              </span>
            ) : null}
            {validation && !validation.ok ? (
              <span
                aria-label="Invalid JSON"
                title={`${validation.line}:${validation.col} ${validation.message}`}
                className="text-[11px] text-status-error font-mono leading-none px-1"
              >
                {/* cross */}✗
              </span>
            ) : null}
            <button
              onClick={formatJson}
              className="text-[11px] px-2 py-1 rounded-md border border-line-subtle bg-surface-2 hover:bg-surface-hover text-fg"
              title="Pretty-print JSON"
            >
              Format
            </button>
            <button
              onClick={minifyJson}
              className="text-[11px] px-2 py-1 rounded-md border border-line-subtle bg-surface-2 hover:bg-surface-hover text-fg"
              title="Minify JSON"
            >
              Minify
            </button>
            <button
              onClick={() => setSortKeys(!sortKeys)}
              aria-pressed={sortKeys}
              className={`text-[11px] px-2 py-1 rounded-md border ${
                sortKeys
                  ? 'border-line bg-surface-2 text-fg'
                  : 'border-line-subtle bg-transparent text-fg-muted hover:bg-surface-2'
              }`}
              title={
                sortKeys
                  ? 'Sort Keys is on — Format will alphabetise object keys'
                  : 'Sort Keys is off — Format preserves original key order'
              }
            >
              Sort Keys
            </button>
          </div>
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
