import { useState } from 'react';
import { useTabsStore } from '@/stores/tabs-store';
import type { Assertion } from '@/api/types';
import { MonacoArea } from '@/components/monaco-area';

const newId = () => 'a' + Math.random().toString(36).slice(2, 8);

/**
 * v0.3.3 — Matcher-aware, operator-aware assertion editor.
 *
 * Each row in `tab.assertions` is rendered as a logical Matcher | Target |
 * Operator | Expected | × layout. Target and Expected widgets adapt to the
 * chosen matcher + operator combination — JSONPath input for `body.json`,
 * header-name input for `header`, Monaco JSON editor for `body.schema`,
 * two-input range for the `in_range` operator, dropdown of types for
 * `is_type`, hidden value for `exists`/`not_exists`, etc. See
 * `MATCHER_DEFAULTS` and `EXPECTED_PRIORITY` below for the full rule set
 * and `MatcherLibrary::apply` on the backend for the truth semantics.
 */
const MATCHER_OPTIONS: { value: Assertion['matcher']; label: string }[] = [
  { value: 'status', label: 'Response status' },
  { value: 'response_time_ms', label: 'Response time (ms)' },
  { value: 'header', label: 'Response header' },
  { value: 'body.json', label: 'Body field (JSONPath)' },
  { value: 'body.text', label: 'Body (raw text)' },
  { value: 'body.schema', label: 'Body matches JSON Schema' },
  { value: 'extract', label: 'Extract value into variable' },
];

// Alphabetised by user-facing label, value = MatcherLibrary key.
const OPERATOR_OPTIONS: { value: string; label: string }[] = [
  { value: 'contains', label: 'contains' },
  { value: 'equals', label: 'equals' },
  { value: 'exists', label: 'exists' },
  { value: 'in_range', label: 'in range' },
  { value: 'is_type', label: 'is type' },
  { value: 'length', label: 'length' },
  { value: 'matches', label: 'matches (regex)' },
  { value: 'not_contains', label: 'not contains' },
  { value: 'not_equals', label: 'not equals' },
  { value: 'not_exists', label: 'not exists' },
];

// Sensible defaults for each matcher; used when switching matcher to
// reset the assertion shape to something runnable.
function defaultsFor(matcher: Assertion['matcher']): Pick<Assertion, 'operator' | 'expected' | 'target_meta'> {
  switch (matcher) {
    case 'status':
      return { operator: 'equals', expected: 200 };
    case 'response_time_ms':
      return { operator: 'in_range', expected: [0, 1000] };
    case 'header':
      return { operator: 'equals', expected: '', target_meta: { header: '' } };
    case 'body.json':
      return { operator: 'equals', expected: '', target_meta: { path: '$.' } };
    case 'body.text':
      return { operator: 'contains', expected: '' };
    case 'body.schema':
      return { operator: 'validates', expected: '{\n  "type": "object"\n}' };
    case 'extract':
      return { operator: 'extract', expected: null, target_meta: { path: '$.', as: '' } };
  }
}

// Operators that don't naturally fit each matcher's typical extracted
// type — still selectable, but rendered greyed-out as a nudge. The
// matcher library is the final arbiter of truth.
const PREFERRED_OPS: Record<Assertion['matcher'], string[]> = {
  status: ['equals', 'not_equals', 'in_range', 'is_type'],
  response_time_ms: ['equals', 'not_equals', 'in_range', 'is_type'],
  header: ['equals', 'not_equals', 'contains', 'not_contains', 'matches', 'exists', 'not_exists'],
  'body.json': ['equals', 'not_equals', 'contains', 'not_contains', 'matches', 'exists', 'not_exists', 'is_type', 'in_range', 'length'],
  'body.text': ['contains', 'not_contains', 'matches', 'length'],
  'body.schema': [],
  extract: [],
};

const TYPE_OPTIONS = ['string', 'number', 'bool', 'array', 'object', 'null'];

function inputCls(extra = '') {
  return `bg-surface-2 border border-line-subtle rounded px-2 py-1 text-xs text-fg outline-none focus:border-line w-full font-mono ${extra}`.trim();
}

function selectCls(extra = '') {
  return `bg-surface-2 border border-line-subtle rounded px-2 py-1 text-xs text-fg outline-none focus:border-line ${extra}`.trim();
}

export function TestsEditor({ tabId }: { tabId: string }) {
  const tab = useTabsStore((s) => s.tabs.find((t) => t.id === tabId));
  const update = useTabsStore((s) => s.updateTab);
  if (!tab) return null;

  const set = (next: Assertion[]) => update(tabId, { assertions: next });

  const add = () =>
    set([
      ...tab.assertions,
      { id: newId(), matcher: 'status', operator: 'equals', expected: 200 },
    ]);

  const replace = (i: number, patch: Partial<Assertion>) =>
    set(tab.assertions.map((a, j) => (j === i ? { ...a, ...patch } : a)));

  const changeMatcher = (i: number, matcher: Assertion['matcher']) => {
    const d = defaultsFor(matcher);
    replace(i, {
      matcher,
      operator: d.operator,
      expected: d.expected,
      target_meta: d.target_meta,
    });
  };

  const remove = (i: number) =>
    set(tab.assertions.filter((_, j) => j !== i));

  return (
    <div className="p-3 flex flex-col gap-2">
      <div className="flex items-center gap-2 text-xs text-fg-muted">
        <span>Declare what makes a successful response.</span>
        <button
          onClick={add}
          className="ml-auto px-2 py-1 rounded border border-line-subtle bg-surface-2 text-fg hover:bg-surface-hover text-[11px]"
        >
          + Add
        </button>
      </div>

      {tab.assertions.length === 0 ? (
        <div className="text-center text-fg-subtle py-6 text-[11px] border border-line-subtle rounded">
          No assertions yet. Add one above.
        </div>
      ) : (
        <div className="flex flex-col gap-2">
          {tab.assertions.map((a, i) => (
            <AssertionRow
              key={a.id}
              assertion={a}
              onChangeMatcher={(m) => changeMatcher(i, m)}
              onPatch={(p) => replace(i, p)}
              onRemove={() => remove(i)}
            />
          ))}
        </div>
      )}
    </div>
  );
}

function AssertionRow({
  assertion: a,
  onChangeMatcher,
  onPatch,
  onRemove,
}: {
  assertion: Assertion;
  onChangeMatcher: (m: Assertion['matcher']) => void;
  onPatch: (p: Partial<Assertion>) => void;
  onRemove: () => void;
}) {
  const isSchema = a.matcher === 'body.schema';
  const isExtract = a.matcher === 'extract';
  const preferred = PREFERRED_OPS[a.matcher] ?? [];

  return (
    <div className="border border-line-subtle rounded p-2 flex flex-col gap-2 bg-surface-1">
      <div className="flex flex-wrap items-center gap-2">
        {/* Matcher */}
        <select
          aria-label="Matcher"
          value={a.matcher}
          onChange={(e) => onChangeMatcher(e.target.value as Assertion['matcher'])}
          className={selectCls('w-48')}
        >
          {MATCHER_OPTIONS.map((m) => (
            <option key={m.value} value={m.value}>
              {m.label}
            </option>
          ))}
        </select>

        {/* Target widget */}
        <TargetWidget assertion={a} onPatch={onPatch} />

        {/* Operator */}
        {isSchema ? (
          <select aria-label="Operator" disabled value="validates" className={selectCls('w-36 opacity-70')}>
            <option value="validates">validates</option>
          </select>
        ) : isExtract ? (
          <select aria-label="Operator" disabled value="extract" className={selectCls('w-36 opacity-70')}>
            <option value="extract">extract</option>
          </select>
        ) : (
          <select
            aria-label="Operator"
            value={a.operator}
            onChange={(e) => onPatch({ operator: e.target.value, expected: defaultExpectedForOperator(e.target.value, a) })}
            className={selectCls('w-36')}
          >
            {OPERATOR_OPTIONS.map((op) => {
              const dim = preferred.length > 0 && !preferred.includes(op.value);
              return (
                <option key={op.value} value={op.value} className={dim ? 'text-fg-subtle' : ''}>
                  {dim ? `${op.label} ·` : op.label}
                </option>
              );
            })}
          </select>
        )}

        {/* Expected widget (inline variants) */}
        <ExpectedInline assertion={a} onPatch={onPatch} />

        <button
          onClick={onRemove}
          aria-label="Remove assertion"
          className="ml-auto text-fg-subtle hover:text-status-error px-1"
        >
          ×
        </button>
      </div>

      {/* Expected widget (block-level variants — Monaco) */}
      <ExpectedBlock assertion={a} onPatch={onPatch} />
    </div>
  );
}

function TargetWidget({
  assertion: a,
  onPatch,
}: {
  assertion: Assertion;
  onPatch: (p: Partial<Assertion>) => void;
}) {
  if (a.matcher === 'header') {
    return (
      <input
        aria-label="Header name"
        placeholder="content-type"
        value={a.target_meta?.header ?? ''}
        onChange={(e) => onPatch({ target_meta: { ...a.target_meta, header: e.target.value } })}
        className={inputCls('w-48')}
      />
    );
  }
  if (a.matcher === 'body.json') {
    return (
      <input
        aria-label="JSONPath"
        placeholder="$.data.email"
        value={a.target_meta?.path ?? ''}
        onChange={(e) => onPatch({ target_meta: { ...a.target_meta, path: e.target.value } })}
        className={inputCls('w-56')}
      />
    );
  }
  if (a.matcher === 'extract') {
    return (
      <div className="flex items-center gap-2 flex-1">
        <input
          aria-label="JSONPath"
          placeholder="$.data.id"
          value={a.target_meta?.path ?? ''}
          onChange={(e) => onPatch({ target_meta: { ...a.target_meta, path: e.target.value } })}
          className={inputCls('w-56')}
        />
        <span className="text-[10px] text-fg-subtle">into</span>
        <input
          aria-label="Variable name"
          placeholder="order_id"
          value={a.target_meta?.as ?? ''}
          onChange={(e) => onPatch({ target_meta: { ...a.target_meta, as: e.target.value } })}
          className={inputCls('w-40')}
        />
      </div>
    );
  }
  return null;
}

/**
 * Pick a sensible Expected reset when the user changes operator on an
 * existing assertion — `in_range` needs a tuple, `is_type` needs one of
 * the enum, etc. We only swap when the existing shape clearly doesn't
 * fit; otherwise keep what the user typed.
 */
function defaultExpectedForOperator(op: string, a: Assertion): unknown {
  if (op === 'in_range') return Array.isArray(a.expected) ? a.expected : [0, 1000];
  if (op === 'is_type') return typeof a.expected === 'string' && TYPE_OPTIONS.includes(a.expected) ? a.expected : 'string';
  if (op === 'length') return typeof a.expected === 'number' ? a.expected : 0;
  if (op === 'exists' || op === 'not_exists') return null;
  // Numeric matchers want a number when the operator is comparison-style.
  if ((a.matcher === 'status' || a.matcher === 'response_time_ms') && (op === 'equals' || op === 'not_equals')) {
    return typeof a.expected === 'number' ? a.expected : 200;
  }
  // Default — keep current value, coerced to a string for safety.
  return typeof a.expected === 'string' || typeof a.expected === 'number' ? a.expected : '';
}

function ExpectedInline({
  assertion: a,
  onPatch,
}: {
  assertion: Assertion;
  onPatch: (p: Partial<Assertion>) => void;
}) {
  // Block-level expected (Monaco) is handled by ExpectedBlock — skip inline.
  if (a.matcher === 'body.schema') return null;
  // Extract has no expected at all.
  if (a.matcher === 'extract') return null;

  const op = a.operator;

  if (op === 'exists' || op === 'not_exists') {
    return (
      <span className="text-[11px] text-fg-subtle italic px-2 py-1 flex-1">no value needed</span>
    );
  }

  if (op === 'is_type') {
    const v = typeof a.expected === 'string' ? a.expected : 'string';
    return (
      <select
        aria-label="Expected type"
        value={v}
        onChange={(e) => onPatch({ expected: e.target.value })}
        className={selectCls('w-32')}
      >
        {TYPE_OPTIONS.map((t) => (
          <option key={t} value={t}>
            {t}
          </option>
        ))}
      </select>
    );
  }

  if (op === 'in_range') {
    const arr = Array.isArray(a.expected) ? (a.expected as unknown[]) : [0, 1000];
    const min = typeof arr[0] === 'number' ? arr[0] : 0;
    const max = typeof arr[1] === 'number' ? arr[1] : 1000;
    return (
      <div className="flex items-center gap-1">
        <input
          aria-label="Min"
          type="number"
          value={min}
          onChange={(e) => onPatch({ expected: [Number(e.target.value), max] })}
          className={inputCls('w-20')}
        />
        <span className="text-[10px] text-fg-subtle">…</span>
        <input
          aria-label="Max"
          type="number"
          value={max}
          onChange={(e) => onPatch({ expected: [min, Number(e.target.value)] })}
          className={inputCls('w-20')}
        />
      </div>
    );
  }

  if (op === 'length') {
    const v = typeof a.expected === 'number' ? a.expected : 0;
    return (
      <input
        aria-label="Expected length"
        type="number"
        value={v}
        onChange={(e) => onPatch({ expected: Number(e.target.value) })}
        className={inputCls('w-24')}
      />
    );
  }

  if (op === 'matches') {
    return (
      <div className="flex items-center gap-2 flex-1 min-w-[200px]">
        <input
          aria-label="Expected"
          placeholder="/^foo.*/i"
          value={typeof a.expected === 'string' ? a.expected : ''}
          onChange={(e) => onPatch({ expected: e.target.value })}
          className={inputCls('flex-1')}
        />
        <span className="text-[10px] text-fg-subtle whitespace-nowrap">use /pattern/flags</span>
      </div>
    );
  }

  // status / response_time_ms with equals/not_equals → number input.
  if (
    (a.matcher === 'status' || a.matcher === 'response_time_ms') &&
    (op === 'equals' || op === 'not_equals')
  ) {
    const v = typeof a.expected === 'number' ? a.expected : 0;
    return (
      <input
        aria-label="Expected"
        type="number"
        value={v}
        onChange={(e) => onPatch({ expected: Number(e.target.value) })}
        className={inputCls('w-24')}
      />
    );
  }

  // Default — free-text input.
  return (
    <input
      aria-label="Expected"
      value={typeof a.expected === 'string' || typeof a.expected === 'number' ? String(a.expected) : ''}
      onChange={(e) => onPatch({ expected: e.target.value })}
      className={inputCls('flex-1 min-w-[120px]')}
    />
  );
}

function ExpectedBlock({
  assertion: a,
  onPatch,
}: {
  assertion: Assertion;
  onPatch: (p: Partial<Assertion>) => void;
}) {
  const [jsonValid, setJsonValid] = useState<boolean | null>(null);

  if (a.matcher !== 'body.schema') return null;

  const value = typeof a.expected === 'string' ? a.expected : '';

  const validate = () => {
    try {
      JSON.parse(value);
      setJsonValid(true);
    } catch {
      setJsonValid(false);
    }
  };

  return (
    <div className="flex flex-col gap-1">
      <div className="flex items-center gap-2 text-[10px] text-fg-subtle">
        <span>JSON Schema</span>
        {jsonValid === true ? (
          <span className="text-status-success" aria-label="JSON valid">✓</span>
        ) : jsonValid === false ? (
          <span className="text-status-error" aria-label="JSON invalid">✗</span>
        ) : null}
      </div>
      <div className="border border-line-subtle rounded overflow-hidden" onBlur={validate}>
        <MonacoArea
          value={value}
          onChange={(next) => {
            setJsonValid(null);
            onPatch({ expected: next });
          }}
          language="json"
          className="min-h-[8em] h-32 resize-y overflow-auto"
        />
      </div>
    </div>
  );
}
