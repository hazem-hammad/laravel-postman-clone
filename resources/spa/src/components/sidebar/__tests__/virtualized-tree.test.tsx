import { describe, expect, it, beforeEach } from 'vitest';
import { act, fireEvent, render } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import {
  CollectionTree,
  flattenTree,
} from '../collection-tree';
import { useCollectionsStore } from '@/stores/collections-store';
import { useUiStore } from '@/stores/ui-store';
import { useTabsStore } from '@/stores/tabs-store';
import type {
  CollectionDetail,
  CollectionEntry,
  FolderNode,
  RequestNode,
  TreeNode,
} from '@/api/types';

// v0.7.1 — Tests for the virtualized tree. We do NOT mount the `<List>`
// because happy-dom + react-window's ResizeObserver path is finicky; the
// virtualization itself is library code we trust. Instead we test what
// is genuinely ours: the flattener's correctness on large + nested
// inputs, expansion-toggle behaviour, and the click → tab open wire-up.

function makeRequest(id: string, name = id): RequestNode {
  return {
    type: 'request',
    id,
    name,
    method: 'GET',
    url: `https://api.example.com/${id}`,
    headers: [],
    params: [],
    body_mode: null,
    body: null,
    auth: null,
  };
}

function makeFolder(id: string, items: TreeNode[], name = id): FolderNode {
  return { type: 'folder', id, name, items };
}

beforeEach(() => {
  // Reset stores between tests — they're singletons and Vitest reuses
  // the module across cases.
  useUiStore.setState({ expandedTreeNodes: [] });
  useTabsStore.setState({ tabs: [], activeId: null, recentlyClosedKeys: [] });
});

describe('flattenTree', () => {
  it('flattens a 5000-row collection with mixed folder expansion correctly', () => {
    // Layout: 10 top-level folders, each with 500 requests. Two of those
    // folders are expanded; the rest are collapsed. The visible row count
    // must therefore be:
    //   1 collection header
    // + 10 folder headers
    // + 500 * 2 expanded folder requests
    // = 1011 rows out of 5011 total.
    const folders: TreeNode[] = [];
    for (let f = 0; f < 10; f++) {
      const items: TreeNode[] = [];
      for (let r = 0; r < 500; r++) {
        items.push(makeRequest(`r-${f}-${r}`));
      }
      folders.push(makeFolder(`f-${f}`, items));
    }
    const detail: CollectionDetail = {
      id: 'col-1',
      name: 'Big',
      description: null,
      variables: {},
      items: folders,
    };
    const entries: CollectionEntry[] = [
      { id: 'col-1', name: 'Big', source: 'config', missing: false },
    ];
    const expanded = new Set<string>([
      'col-1',
      'col-1::folder::f-2',
      'col-1::folder::f-7',
    ]);

    const rows = flattenTree(entries, { 'col-1': detail }, expanded);

    expect(rows.length).toBe(1 + 10 + 500 * 2);
    expect(rows[0].kind).toBe('collection');
    // First folder row appears at index 1.
    expect(rows[1].kind).toBe('folder');
    // Folder f-2 is expanded — its first child request should sit at
    // index 4 (1 collection + 3 folder headers before its children).
    const firstExpandedRequestIdx = rows.findIndex(
      (r) => r.kind === 'request' && r.request.id === 'r-2-0',
    );
    expect(firstExpandedRequestIdx).toBe(4);
    // Collapsed folder f-0's children must NOT be present.
    const collapsedChild = rows.find(
      (r) => r.kind === 'request' && r.request.id === 'r-0-0',
    );
    expect(collapsedChild).toBeUndefined();
  });

  it('returns only the collection header rows when none are expanded', () => {
    const entries: CollectionEntry[] = [
      { id: 'a', name: 'A', source: 'config', missing: false },
      { id: 'b', name: 'B', source: 'config', missing: false },
    ];
    const rows = flattenTree(entries, {}, new Set());
    expect(rows).toHaveLength(2);
    expect(rows.every((r) => r.kind === 'collection')).toBe(true);
  });
});

describe('CollectionTree virtualized integration', () => {
  beforeEach(() => {
    const detail: CollectionDetail = {
      id: 'col-1',
      name: 'My API',
      description: null,
      variables: {},
      items: [
        makeFolder('f-auth', [
          makeRequest('r-login', 'Login user'),
          makeRequest('r-logout', 'Logout'),
        ]),
        makeRequest('r-top', 'Top-level request'),
      ],
    };
    useCollectionsStore.setState({
      entries: [
        { id: 'col-1', name: 'My API', source: 'config', missing: false },
      ],
      loaded: { 'col-1': detail },
      loadingIds: new Set(),
      error: null,
    });
  });

  it('toggling a folder adds and then removes child rows from the flat list', () => {
    // Pre-expand the collection itself so the folder header is visible.
    useUiStore.setState({ expandedTreeNodes: ['col-1'] });

    const entries = useCollectionsStore.getState().entries;
    const loaded = useCollectionsStore.getState().loaded;

    let rows = flattenTree(entries, loaded, new Set(['col-1']));
    // collection + 1 folder header + 1 top-level request = 3 rows.
    expect(rows.length).toBe(3);

    // Expand the folder.
    act(() => {
      useUiStore.getState().setExpanded('col-1::folder::f-auth', true);
    });
    const expandedIds = new Set(useUiStore.getState().expandedTreeNodes);
    rows = flattenTree(entries, loaded, expandedIds);
    expect(rows.length).toBe(5); // adds 2 child requests
    expect(
      rows.some((r) => r.kind === 'request' && r.request.id === 'r-login'),
    ).toBe(true);

    // Collapse it again.
    act(() => {
      useUiStore.getState().setExpanded('col-1::folder::f-auth', false);
    });
    rows = flattenTree(
      entries,
      loaded,
      new Set(useUiStore.getState().expandedTreeNodes),
    );
    expect(rows.length).toBe(3);
    expect(
      rows.some((r) => r.kind === 'request' && r.request.id === 'r-login'),
    ).toBe(false);
  });

  it('clicking a request row opens it in a tab', () => {
    // Mount the tree with the collection already expanded so the
    // top-level request is visible without us needing to click the
    // virtualized collection header (whose row is rendered inside
    // react-window and may be measured at 0 width in happy-dom).
    useUiStore.setState({ expandedTreeNodes: ['col-1'] });

    const { container } = render(
      <MemoryRouter>
        <CollectionTree />
      </MemoryRouter>,
    );

    // Find the top-level request button by its visible text.
    const buttons = Array.from(container.querySelectorAll('button')).filter(
      (b) => b.textContent?.includes('Top-level request'),
    );
    expect(buttons.length).toBeGreaterThan(0);

    fireEvent.click(buttons[0]);

    const { tabs, activeId } = useTabsStore.getState();
    expect(tabs.length).toBe(1);
    expect(tabs[0].requestId).toBe('r-top');
    expect(activeId).toBe(tabs[0].id);
  });
});
