import { useTabsStore } from '@/stores/tabs-store';

/**
 * A small input pill mounted next to the Send button on the URL bar.
 *
 * Bidirectional sync with the Tests sub-tab:
 *  - Reads the first `status` + `equals` assertion on the tab and shows its
 *    `expected` value (or empty).
 *  - On change, parses the input as an integer:
 *      * empty (after trim) -> remove the existing status==N row
 *      * not a clean integer -> ignore (avoids trashing the row mid-typing)
 *      * integer -> update existing row, or append a new one
 *  - Editing the assertion in the Tests tab is reflected here because the
 *    pill is just a view over `tab.assertions`.
 */
export function ExpectedStatusPill({ tabId }: { tabId: string }) {
  const tab = useTabsStore((s) => s.tabs.find((t) => t.id === tabId));
  const update = useTabsStore((s) => s.updateTab);
  if (!tab) return null;

  const statusAssert = tab.assertions.find(
    (a) => a.matcher === 'status' && a.operator === 'equals',
  );
  const value = statusAssert ? String(statusAssert.expected ?? '') : '';

  const onChange = (raw: string) => {
    const trimmed = raw.trim();
    if (trimmed === '') {
      if (statusAssert) {
        update(tabId, { assertions: tab.assertions.filter((a) => a !== statusAssert) });
      }
      return;
    }
    const n = Number(trimmed);
    if (!Number.isInteger(n)) return; // ignore non-integer typing midstream
    if (statusAssert) {
      update(tabId, {
        assertions: tab.assertions.map((a) =>
          a === statusAssert ? { ...a, expected: n } : a,
        ),
      });
    } else {
      update(tabId, {
        assertions: [
          ...tab.assertions,
          {
            id: 'a' + Math.random().toString(36).slice(2, 8),
            matcher: 'status',
            operator: 'equals',
            expected: n,
          },
        ],
      });
    }
  };

  return (
    <input
      placeholder="expected status"
      value={value}
      onChange={(e) => onChange(e.target.value)}
      className="w-20 px-2 py-1 text-xs font-mono bg-surface-2 border border-line-subtle rounded text-fg outline-none focus:border-line"
      title="Expected response status — syncs with the Tests tab"
    />
  );
}
