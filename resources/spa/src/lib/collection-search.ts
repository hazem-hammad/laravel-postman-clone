import Fuse, { type IFuseOptions } from 'fuse.js';
import type { RequestNode, TreeNode } from '@/api/types';

/**
 * v0.7.2 — Fuzzy search across a collection tree, returning a flat list of
 * matching `RequestNode`s. Searches over the request name, URL, header values,
 * and body when the body is a string (raw/text bodies). Folder nodes are not
 * returned directly; they're effectively transparent containers for this
 * search.
 *
 * The Fuse index is rebuilt on each call — collection trees are small enough
 * (low thousands of requests at most) that this stays well under the 50ms
 * budget enforced by `__tests__/collection-search.test.ts`. Callers that
 * need to debounce typing should do so at the input layer.
 */
export type SearchableRequest = RequestNode & {
  /**
   * Snapshot of header values joined with `\n`. Fuse's nested-key lookups
   * recurse through arrays of objects fine, but a flat string here lets us
   * keep one weighted key for headers instead of paying per-row indexing
   * cost on every keystroke for large collections.
   */
  _headers_text: string;
  /** Body coerced to a search-friendly string. `null` for non-string bodies. */
  _body_text: string | null;
};

const FUSE_OPTIONS: IFuseOptions<SearchableRequest> = {
  // Threshold tuned by hand: 0.4 catches typos but doesn't return everything.
  // Lower = stricter, 0 = exact match only, 1 = anything.
  threshold: 0.4,
  ignoreLocation: true,
  includeScore: true,
  keys: [
    { name: 'name', weight: 2 },
    { name: 'url', weight: 1.5 },
    { name: '_headers_text', weight: 0.6 },
    { name: '_body_text', weight: 0.6 },
  ],
};

function flattenRequests(tree: TreeNode[]): SearchableRequest[] {
  const out: SearchableRequest[] = [];
  const walk = (items: TreeNode[]) => {
    for (const item of items) {
      if (item.type === 'request') {
        out.push({
          ...item,
          _headers_text: (item.headers ?? [])
            .map((h) => `${h.key} ${h.value}`)
            .join('\n'),
          _body_text: typeof item.body === 'string' ? item.body : null,
        });
      } else if (item.type === 'folder') {
        walk(item.items);
      }
    }
  };
  walk(tree);
  return out;
}

/**
 * Per-tree cache so that successive keystrokes against the same collection
 * tree reuse the flattened request list AND the Fuse index. The cache is
 * keyed by the `TreeNode[]` reference — stores reuse the same array across
 * unrelated re-renders, but rebuild it after a `refresh()`, which is
 * exactly when we want a fresh index. A WeakMap means cache entries die
 * naturally when the tree is replaced.
 */
type CacheEntry = { flat: SearchableRequest[]; fuse: Fuse<SearchableRequest> };
const cache = new WeakMap<TreeNode[], CacheEntry>();

function getEntry(tree: TreeNode[]): CacheEntry {
  const hit = cache.get(tree);
  if (hit) return hit;
  const flat = flattenRequests(tree);
  const fuse = new Fuse(flat, FUSE_OPTIONS);
  const entry = { flat, fuse };
  cache.set(tree, entry);
  return entry;
}

/**
 * Run a fuzzy search across `tree`. An empty/whitespace-only `query` returns
 * every request node in tree order. The return type is `RequestNode[]` (the
 * `_headers_text`/`_body_text` augmentation is an implementation detail and
 * is stripped before returning, so the result is safe to render with the
 * same components the tree uses).
 */
export function searchCollection(tree: TreeNode[], query: string): RequestNode[] {
  const { flat, fuse } = getEntry(tree);
  const q = query.trim();
  if (q === '') return flat.map(stripSearchFields);

  const results = fuse.search(q);
  return results.map((r) => stripSearchFields(r.item));
}

function stripSearchFields(req: SearchableRequest): RequestNode {
  // eslint-disable-next-line @typescript-eslint/no-unused-vars
  const { _headers_text, _body_text, ...rest } = req;
  return rest;
}
