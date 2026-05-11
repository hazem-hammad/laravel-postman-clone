import { useTabsStore } from '@/stores/tabs-store';
import type { Assertion } from '@/api/types';

const MATCHERS: Assertion['matcher'][] = [
  'status', 'header', 'body.json', 'body.text', 'response_time_ms',
];

const newId = () => 'a' + Math.random().toString(36).slice(2, 8);

/**
 * Minimal v0.3.1 editor for declarative assertions. Each row is one
 * assertion — matcher, operator, expected. The operator/expected UIs
 * are intentionally bare (a free-form text input each) until Task 2
 * lands the typed operator dropdown and matcher-specific target_meta
 * editors (JSONPath input for `body.json`, header-name input for
 * `header`, etc.). Adding the foundation here keeps Task 1 focused.
 */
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
      <table className="w-full text-xs">
        <thead className="text-[10px] uppercase tracking-wide text-fg-subtle bg-surface-2">
          <tr>
            <th className="px-2 py-1.5 text-left w-40">Matcher</th>
            <th className="px-2 py-1.5 text-left w-32">Operator</th>
            <th className="px-2 py-1.5 text-left">Expected</th>
            <th className="px-2 py-1.5 w-10"></th>
          </tr>
        </thead>
        <tbody>
          {tab.assertions.map((a, i) => (
            <tr key={a.id} className="border-t border-line-subtle">
              <td className="px-2 py-1">
                <select
                  value={a.matcher}
                  onChange={(e) => replace(i, { matcher: e.target.value as Assertion['matcher'] })}
                  className="bg-transparent text-fg outline-none"
                >
                  {MATCHERS.map((m) => (
                    <option key={m} value={m}>
                      {m}
                    </option>
                  ))}
                </select>
              </td>
              <td className="px-2 py-1">
                <input
                  value={a.operator}
                  onChange={(e) => replace(i, { operator: e.target.value })}
                  className="bg-transparent text-fg outline-none w-full font-mono"
                />
              </td>
              <td className="px-2 py-1">
                <input
                  value={String(a.expected ?? '')}
                  onChange={(e) => replace(i, { expected: e.target.value })}
                  className="bg-transparent text-fg outline-none w-full font-mono"
                />
              </td>
              <td className="px-2 py-1 text-center">
                <button
                  onClick={() => remove(i)}
                  aria-label="Remove assertion"
                  className="text-fg-subtle hover:text-status-error"
                >
                  ×
                </button>
              </td>
            </tr>
          ))}
          {tab.assertions.length === 0 ? (
            <tr>
              <td colSpan={4} className="text-center text-fg-subtle py-6 text-[11px]">
                No assertions yet. Add one above.
              </td>
            </tr>
          ) : null}
        </tbody>
      </table>
    </div>
  );
}
