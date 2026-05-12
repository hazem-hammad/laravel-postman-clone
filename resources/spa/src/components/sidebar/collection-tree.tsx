import { useEffect, useMemo, useState } from 'react';
import { createPortal } from 'react-dom';
import { useNavigate, useParams } from 'react-router-dom';
import { List, type RowComponentProps } from 'react-window';
import { useCollectionsStore } from '@/stores/collections-store';
import { useLinkedIssuesStore } from '@/stores/linked-issues-store';
import { useTabsStore } from '@/stores/tabs-store';
import { useUiStore } from '@/stores/ui-store';
import { applyOverride } from '@/stores/overrides-store';
import { methodTextClass } from '@/lib/method-style';
import { searchCollection } from '@/lib/collection-search';
import type {
  CollectionDetail,
  CollectionEntry,
  FolderNode,
  RequestNode,
  TreeNode,
} from '@/api/types';
import { RunModal, type RunModalTarget } from '@/components/runner/run-modal';
import { CollectionSearch, HighlightMatch } from './collection-search';

/**
 * v0.7.1 — Virtualized collection tree.
 *
 * The previous implementation recursively rendered the whole tree, which
 * scaled linearly with total request count. For a 5000-request collection
 * that meant 5000 DOM nodes mounted upfront — visible scroll jank.
 *
 * The new design flattens the visible tree (collections + expanded folders'
 * children) into a 1-D row list and hands it to `react-window`. Only rows
 * inside the visible viewport (~14 rows for a 400px sidebar) are mounted,
 * which makes the cost proportional to viewport size rather than tree size.
 *
 * Search results (the flat fuzzy list) keep their existing non-virtualized
 * rendering — the result set is already small (≤200 by the search lib's
 * cap) and that path needs `getByRole('listbox')` semantics that the
 * `<List>` container would replace with `role="list"` + `role="listitem"`.
 */

type CollectionRow = {
  kind: 'collection';
  depth: 0;
  entry: CollectionEntry;
  detail: CollectionDetail | undefined;
  expanded: boolean;
};

type FolderRow = {
  kind: 'folder';
  depth: number;
  collectionId: string;
  folder: FolderNode;
  expanded: boolean;
};

type RequestRow = {
  kind: 'request';
  depth: number;
  collectionId: string;
  request: RequestNode;
};

type FlatRow = CollectionRow | FolderRow | RequestRow;

function folderKey(collectionId: string, folderId: string): string {
  return `${collectionId}::folder::${folderId}`;
}

/**
 * Walk `nodes` and emit one row per visible item. Children of a collapsed
 * folder are skipped entirely — that's the whole point of flattening,
 * since `react-window` then asks for `rowCount` rows total and the
 * collapsed subtrees never contribute to that count.
 */
function flattenChildren(
  nodes: TreeNode[],
  collectionId: string,
  depth: number,
  expandedSet: Set<string>,
  out: FlatRow[],
): void {
  for (const node of nodes) {
    if (node.type === 'folder') {
      const expanded = expandedSet.has(folderKey(collectionId, node.id));
      out.push({ kind: 'folder', depth, collectionId, folder: node, expanded });
      if (expanded) {
        flattenChildren(node.items, collectionId, depth + 1, expandedSet, out);
      }
    } else {
      out.push({ kind: 'request', depth, collectionId, request: node });
    }
  }
}

/**
 * Exported for unit tests — flattens the configured collections into the
 * row sequence that drives the virtualized list. Kept pure (no Zustand
 * subscription, no DOM) so tests can drive it with synthetic 5000-row
 * inputs without rendering.
 */
export function flattenTree(
  entries: CollectionEntry[],
  loaded: Record<string, CollectionDetail | undefined>,
  expandedIds: ReadonlySet<string>,
): FlatRow[] {
  const rows: FlatRow[] = [];
  for (const entry of entries) {
    const detail = loaded[entry.id];
    const expanded = expandedIds.has(entry.id);
    rows.push({ kind: 'collection', depth: 0, entry, detail, expanded });
    if (expanded && detail) {
      flattenChildren(detail.items, entry.id, 1, expandedIds as Set<string>, rows);
    }
  }
  return rows;
}

export function CollectionTree({
  onShowIssues,
}: {
  onShowIssues?: (collectionId: string) => void;
}) {
  const entries = useCollectionsStore((s) => s.entries);
  const loaded = useCollectionsStore((s) => s.loaded);
  const expandedTreeNodes = useUiStore((s) => s.expandedTreeNodes);
  const [filter, setFilter] = useState('');
  // v0.4.1 — `runTarget` non-null mounts the RunModal at the tree level
  // (rather than per-node) so the modal isn't unmounted when the user
  // collapses the originating tree branch mid-run.
  const [runTarget, setRunTarget] = useState<RunModalTarget | null>(null);
  const q = filter.trim();

  // v0.7.5 — the command palette can request a run modal via a custom
  // event so it stays decoupled from the tree component's local state.
  // Listening here means the modal still mounts at the tree level
  // (same lifetime guarantees as the click-driven path).
  useEffect(() => {
    const onOpen = (e: Event) => {
      const detail = (e as CustomEvent<{ collectionId: string; label: string }>).detail;
      if (!detail) return;
      setRunTarget({ collectionId: detail.collectionId, label: detail.label });
    };
    window.addEventListener('postman-clone:open-run-modal', onOpen);
    return () => window.removeEventListener('postman-clone:open-run-modal', onOpen);
  }, []);

  // v0.7.2 — When the user has typed a query, switch from the recursive
  // tree to a flat fuzzy-matched list across all loaded collections.
  // Collections that haven't been expanded yet (and therefore aren't in
  // `loaded`) get skipped — the tree-mode caret still triggers
  // `ensureLoaded`, so the user can populate them and re-search.
  const flatResults = useMemo(() => {
    if (q === '') return null;
    const out: Array<{ collectionId: string; collectionName: string; node: RequestNode }> = [];
    for (const entry of entries) {
      const detail = loaded[entry.id];
      if (!detail) continue;
      for (const node of searchCollection(detail.items, q)) {
        out.push({ collectionId: entry.id, collectionName: entry.name, node });
      }
    }
    return out;
  }, [entries, loaded, q]);

  // v0.7.1 — `expandedTreeNodes` is stored as an array for serialization;
  // the flattener wants set-membership lookups so we materialise once per
  // render. Memo keyed on the underlying array reference + entries/loaded
  // so the flat list is only recomputed on a real change.
  const rows = useMemo(() => {
    if (flatResults) return [] as FlatRow[];
    const expandedSet = new Set(expandedTreeNodes);
    return flattenTree(entries, loaded, expandedSet);
  }, [entries, loaded, expandedTreeNodes, flatResults]);

  if (entries.length === 0) {
    return <div className="text-xs text-fg-subtle px-3 py-1">No collections configured.</div>;
  }

  return (
    <div>
      <CollectionSearch value={filter} onChange={setFilter} />
      {flatResults ? (
        <FlatResults results={flatResults} query={q} />
      ) : (
        <VirtualTree rows={rows} onShowIssues={onShowIssues} onRun={setRunTarget} />
      )}
      {runTarget ? <RunModal target={runTarget} onClose={() => setRunTarget(null)} /> : null}
    </div>
  );
}

type RunHandler = (target: RunModalTarget) => void;

type RowProps = {
  rows: FlatRow[];
  onShowIssues?: (collectionId: string) => void;
  onRun: RunHandler;
};

function VirtualTree({ rows, onShowIssues, onRun }: RowProps) {
  // The sidebar fills its parent's height; the List itself needs a numeric
  // height for the viewport calculation. `defaultHeight` is used pre-mount
  // and the List then auto-grows to fill its container (height: 100% in
  // style). 28px rows match the existing tree's `py-1` + `py-1.5` line
  // box; tested visually side-by-side.
  return (
    <List
      rowComponent={Row}
      rowCount={rows.length}
      rowHeight={28}
      rowProps={{ rows, onShowIssues, onRun }}
      defaultHeight={600}
      style={{ height: '100%', minHeight: 200 }}
      overscanCount={8}
    />
  );
}

function Row({
  index,
  style,
  rows,
  onShowIssues,
  onRun,
}: RowComponentProps<RowProps>) {
  const row = rows[index];
  if (!row) return null;
  return (
    <div style={style}>
      {row.kind === 'collection' ? (
        <CollectionRowView row={row} onShowIssues={onShowIssues} onRun={onRun} />
      ) : row.kind === 'folder' ? (
        <FolderRowView row={row} onRun={onRun} />
      ) : (
        <RequestRowView row={row} onRun={onRun} />
      )}
    </div>
  );
}

function CollectionRowView({
  row,
  onShowIssues,
  onRun,
}: {
  row: CollectionRow;
  onShowIssues?: (collectionId: string) => void;
  onRun: RunHandler;
}) {
  const { entry, expanded } = row;
  const ensureLoaded = useCollectionsStore((s) => s.ensureLoaded);
  const setExpanded = useUiStore((s) => s.setExpanded);
  const counts = useLinkedIssuesStore((s) => s.countsByCollection[entry.id]);
  const issueTotals = countTotals(counts);
  const [menu, setMenu] = useState<{ x: number; y: number } | null>(null);

  const onToggle = async () => {
    if (!expanded && !row.detail && !entry.missing) {
      await ensureLoaded(entry.id);
    }
    setExpanded(entry.id, !expanded);
  };

  const onContextMenu = (e: React.MouseEvent) => {
    if (entry.missing) return;
    e.preventDefault();
    setMenu({ x: e.clientX, y: e.clientY });
  };

  return (
    <div className="group flex items-center hover:bg-surface-hover" onContextMenu={onContextMenu}>
      <button
        onClick={onToggle}
        className="flex-1 text-left px-3 py-1.5 text-sm flex items-center gap-1.5 min-w-0"
      >
        <Caret open={expanded} />
        <CollectionGlyph />
        <span
          className={entry.missing ? 'text-status-error' : 'text-fg font-medium truncate'}
        >
          {entry.name}
        </span>
        {entry.missing ? (
          <span className="text-[10px] text-status-error">(missing)</span>
        ) : null}
      </button>
      {!entry.missing && issueTotals.total > 0 && onShowIssues ? (
        <button
          onClick={(e) => {
            e.stopPropagation();
            onShowIssues(entry.id);
          }}
          title={`${issueTotals.total} issue(s) — ${issueTotals.open} open, ${issueTotals.closed} closed`}
          className="mr-2 flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-medium border border-line-subtle bg-surface text-fg-muted hover:text-fg hover:border-line"
        >
          <CommentIcon />
          {issueTotals.total}
          {issueTotals.open > 0 ? (
            <span className="text-status-success">·{issueTotals.open}</span>
          ) : null}
        </button>
      ) : null}
      {menu ? (
        <ContextMenu
          x={menu.x}
          y={menu.y}
          onClose={() => setMenu(null)}
          items={[
            {
              label: 'Run collection',
              onSelect: () =>
                onRun({ collectionId: entry.id, label: `Run collection: ${entry.name}` }),
            },
          ]}
        />
      ) : null}
    </div>
  );
}

function FolderRowView({ row, onRun }: { row: FolderRow; onRun: RunHandler }) {
  const { folder, depth, collectionId, expanded } = row;
  const setExpanded = useUiStore((s) => s.setExpanded);
  const [menu, setMenu] = useState<{ x: number; y: number } | null>(null);

  const onContextMenu = (e: React.MouseEvent) => {
    e.preventDefault();
    setMenu({ x: e.clientX, y: e.clientY });
  };

  return (
    <div className="flex items-center" style={{ paddingLeft: depth * 12 }}>
      <button
        onClick={() => setExpanded(folderKey(collectionId, folder.id), !expanded)}
        onContextMenu={onContextMenu}
        className="w-full text-left px-2 py-1 text-sm hover:bg-surface-hover flex items-center gap-1.5 border-l border-line-subtle ml-1"
      >
        <Caret open={expanded} />
        <FolderGlyph open={expanded} />
        <span className="text-fg truncate">{folder.name}</span>
      </button>
      {menu ? (
        <ContextMenu
          x={menu.x}
          y={menu.y}
          onClose={() => setMenu(null)}
          items={[
            {
              label: 'Run folder',
              onSelect: () =>
                onRun({
                  collectionId,
                  folderId: folder.id,
                  label: `Run folder: ${folder.name}`,
                }),
            },
          ]}
        />
      ) : null}
    </div>
  );
}

function RequestRowView({ row, onRun }: { row: RequestRow; onRun: RunHandler }) {
  const { request, collectionId, depth } = row;
  const open = useTabsStore((s) => s.openRequestTab);
  const navigate = useNavigate();
  const params = useParams();
  const [menu, setMenu] = useState<{ x: number; y: number } | null>(null);
  const isActive =
    params.collectionId &&
    params.requestId &&
    decodeURIComponent(params.collectionId) === collectionId &&
    decodeURIComponent(params.requestId) === request.id;

  const onContextMenu = (e: React.MouseEvent) => {
    e.preventDefault();
    setMenu({ x: e.clientX, y: e.clientY });
  };

  return (
    <div className="flex items-center" style={{ paddingLeft: depth * 12 }} onContextMenu={onContextMenu}>
      <button
        onClick={() => {
          open(
            applyOverride({
              collectionId,
              requestId: request.id,
              name: request.name,
              method: request.method,
              url: request.url,
              headers: request.headers,
              params: request.params,
              bodyMode: request.body_mode,
              body: request.body,
            }),
          );
          navigate(
            `/collections/${encodeURIComponent(collectionId)}/requests/${encodeURIComponent(request.id)}`,
          );
        }}
        className={`w-full text-left pl-3 pr-2 py-1.5 text-[13px] flex items-center gap-2 border-l-2 ${
          isActive
            ? 'bg-accent/10 text-fg border-accent'
            : 'hover:bg-surface-hover text-fg border-transparent'
        }`}
      >
        <MethodPill method={request.method} />
        <span className="truncate">{request.name}</span>
      </button>
      {menu ? (
        <ContextMenu
          x={menu.x}
          y={menu.y}
          onClose={() => setMenu(null)}
          items={[
            {
              label: 'Run request',
              onSelect: () =>
                onRun({
                  collectionId,
                  requestId: request.id,
                  label: `Run request: ${request.name}`,
                }),
            },
          ]}
        />
      ) : null}
    </div>
  );
}

function FlatResults({
  results,
  query,
}: {
  results: Array<{ collectionId: string; collectionName: string; node: RequestNode }>;
  query: string;
}) {
  if (results.length === 0) {
    return (
      <div className="text-xs text-fg-subtle px-3 py-2" role="status">
        No matching requests.
      </div>
    );
  }
  return (
    <ul role="listbox" aria-label="Search results">
      {results.map((r) => (
        <FlatResultItem
          key={`${r.collectionId}::${r.node.id}`}
          collectionId={r.collectionId}
          collectionName={r.collectionName}
          node={r.node}
          query={query}
        />
      ))}
    </ul>
  );
}

function FlatResultItem({
  collectionId,
  collectionName,
  node,
  query,
}: {
  collectionId: string;
  collectionName: string;
  node: RequestNode;
  query: string;
}) {
  const open = useTabsStore((s) => s.openRequestTab);
  const navigate = useNavigate();
  return (
    <li>
      <button
        onClick={() => {
          open(
            applyOverride({
              collectionId,
              requestId: node.id,
              name: node.name,
              method: node.method,
              url: node.url,
              headers: node.headers,
              params: node.params,
              bodyMode: node.body_mode,
              body: node.body,
            }),
          );
          navigate(
            `/collections/${encodeURIComponent(collectionId)}/requests/${encodeURIComponent(node.id)}`,
          );
        }}
        className="w-full text-left px-3 py-1.5 text-[13px] flex items-center gap-2 hover:bg-surface-hover"
      >
        <MethodPill method={node.method} />
        <span className="truncate flex-1 min-w-0">
          <HighlightMatch text={node.name} query={query} />
          <span className="text-fg-subtle text-[11px] ml-1.5">· {collectionName}</span>
        </span>
      </button>
    </li>
  );
}

/**
 * Small floating menu rendered at viewport coordinates. Used by both the
 * collection and folder nodes for the right-click "Run" action. Auto-
 * dismisses on outside-click / Escape.
 */
function ContextMenu({
  x,
  y,
  items,
  onClose,
}: {
  x: number;
  y: number;
  items: { label: string; onSelect: () => void }[];
  onClose: () => void;
}) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    const onClick = () => onClose();
    document.addEventListener('keydown', onKey);
    document.addEventListener('click', onClick);
    return () => {
      document.removeEventListener('keydown', onKey);
      document.removeEventListener('click', onClick);
    };
  }, [onClose]);

  // Portal to <body> so position:fixed escapes any transformed ancestor
  // (react-window virtualization uses transform on each row, which would
  // otherwise trap this menu inside the row's stacking context).
  return createPortal(
    <ul
      role="menu"
      style={{ position: 'fixed', top: y, left: x, zIndex: 60 }}
      className="bg-surface border border-line-subtle rounded shadow-md text-sm py-1 min-w-[160px]"
      onClick={(e) => e.stopPropagation()}
    >
      {items.map((it) => (
        <li key={it.label}>
          <button
            role="menuitem"
            onClick={() => {
              it.onSelect();
              onClose();
            }}
            className="w-full text-left px-3 py-1.5 hover:bg-surface-hover"
          >
            {it.label}
          </button>
        </li>
      ))}
    </ul>,
    document.body,
  );
}

function Caret({ open }: { open: boolean }) {
  return (
    <svg
      viewBox="0 0 16 16"
      width="9"
      height="9"
      aria-hidden
      className={`text-fg-subtle transition-transform ${open ? 'rotate-90' : ''}`}
    >
      <path fill="currentColor" d="M6 12V4l5 4z" />
    </svg>
  );
}

function countTotals(
  counts: Record<string, { open: number; closed: number }> | undefined,
): { total: number; open: number; closed: number } {
  if (!counts) return { total: 0, open: 0, closed: 0 };
  let open = 0;
  let closed = 0;
  for (const c of Object.values(counts)) {
    open += c.open;
    closed += c.closed;
  }
  return { total: open + closed, open, closed };
}

function CommentIcon() {
  return (
    <svg viewBox="0 0 16 16" width="10" height="10" aria-hidden>
      <path
        fill="currentColor"
        d="M1 2.75A2.75 2.75 0 0 1 3.75 0h8.5A2.75 2.75 0 0 1 15 2.75v6.5A2.75 2.75 0 0 1 12.25 12H7.81l-3.13 3.13a.75.75 0 0 1-1.28-.53V12h-.65A2.75 2.75 0 0 1 1 9.25v-6.5z"
      />
    </svg>
  );
}

function CollectionGlyph() {
  return (
    <svg viewBox="0 0 16 16" width="13" height="13" aria-hidden className="text-fg-muted">
      <path
        fill="currentColor"
        d="M2 2.75A1.75 1.75 0 0 1 3.75 1h8.5A1.75 1.75 0 0 1 14 2.75v10.5A1.75 1.75 0 0 1 12.25 15h-8.5A1.75 1.75 0 0 1 2 13.25V2.75zM3.75 2.5a.25.25 0 0 0-.25.25v9.5h9V2.75a.25.25 0 0 0-.25-.25h-8.5z"
      />
    </svg>
  );
}

function FolderGlyph({ open }: { open: boolean }) {
  return open ? (
    <svg viewBox="0 0 16 16" width="13" height="13" aria-hidden className="text-fg-muted">
      <path
        fill="currentColor"
        d="M1.75 2A1.75 1.75 0 0 0 0 3.75v9.5C0 14.216.784 15 1.75 15h12.5A1.75 1.75 0 0 0 16 13.25V5.75A1.75 1.75 0 0 0 14.25 4H7.5L6.397 2.526A1.25 1.25 0 0 0 5.395 2H1.75z"
      />
    </svg>
  ) : (
    <svg viewBox="0 0 16 16" width="13" height="13" aria-hidden className="text-fg-muted">
      <path
        fill="currentColor"
        d="M1.75 1A1.75 1.75 0 0 0 0 2.75v10.5C0 14.216.784 15 1.75 15h12.5A1.75 1.75 0 0 0 16 13.25v-7.5A1.75 1.75 0 0 0 14.25 4H8.5L7.397 2.526A1.25 1.25 0 0 0 6.395 2H1.75z"
      />
    </svg>
  );
}

function shortMethod(m: string): string {
  const upper = m.toUpperCase();
  if (upper === 'DELETE') return 'DEL';
  if (upper === 'OPTIONS') return 'OPT';
  return upper;
}

function MethodPill({ method }: { method: string }) {
  return (
    <span
      className={`text-[10px] font-bold w-11 shrink-0 text-center px-1.5 py-0.5 rounded bg-surface-3/60 ${methodTextClass(
        method,
      )}`}
    >
      {shortMethod(method)}
    </span>
  );
}
