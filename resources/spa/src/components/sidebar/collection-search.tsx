/**
 * v0.7.2 — Fuzzy-search input that sits above the collection tree. The
 * actual search runs in `lib/collection-search.ts`; this component is just
 * the controlled input that lifts its value up to the parent so the parent
 * can decide between rendering the tree (empty query) vs a flat result
 * list (non-empty query).
 */
export function CollectionSearch({
  value,
  onChange,
}: {
  value: string;
  onChange: (next: string) => void;
}) {
  return (
    <div className="px-3 pb-2">
      <div className="relative">
        <svg
          viewBox="0 0 16 16"
          width="11"
          height="11"
          aria-hidden
          className="absolute left-2.5 top-1/2 -translate-y-1/2 text-fg-subtle pointer-events-none"
        >
          <path
            fill="currentColor"
            d="M11.5 7a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0zm-.82 4.74a6 6 0 1 1 1.06-1.06l3.04 3.03a.75.75 0 1 1-1.06 1.06l-3.04-3.03z"
          />
        </svg>
        <input
          type="search"
          aria-label="Search collection"
          value={value}
          onChange={(e) => onChange(e.target.value)}
          placeholder="Search requests…"
          className="w-full bg-surface-2 border border-line-subtle rounded-md pl-7 pr-2 py-1 text-xs text-fg placeholder:text-fg-subtle outline-none focus:border-line"
        />
      </div>
    </div>
  );
}

/**
 * Highlights the first occurrence of `query` (case-insensitive) inside
 * `text`. Falls back to rendering plain text when the query is empty or
 * doesn't appear as a substring (Fuse may have matched fuzzily / on a
 * different field).
 */
export function HighlightMatch({ text, query }: { text: string; query: string }) {
  const q = query.trim();
  if (!q) return <>{text}</>;

  const lower = text.toLowerCase();
  const idx = lower.indexOf(q.toLowerCase());
  if (idx === -1) return <>{text}</>;

  return (
    <>
      {text.slice(0, idx)}
      <mark className="bg-accent/30 text-fg rounded-sm px-0.5">
        {text.slice(idx, idx + q.length)}
      </mark>
      {text.slice(idx + q.length)}
    </>
  );
}
