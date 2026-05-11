import { describe, expect, it } from 'vitest';
import { searchCollection } from '../collection-search';
import type { RequestNode, TreeNode } from '@/api/types';

function req(partial: Partial<RequestNode> & { id: string; name: string }): RequestNode {
  return {
    type: 'request',
    method: 'GET',
    url: '',
    headers: [],
    params: [],
    body_mode: null,
    body: null,
    auth: null,
    ...partial,
  };
}

const tree: TreeNode[] = [
  {
    type: 'folder',
    id: 'f1',
    name: 'Auth',
    items: [
      req({
        id: 'r1',
        name: 'Login',
        url: '{{baseUrl}}/api/auth/login',
        headers: [
          { key: 'Authorization', value: 'Bearer secret-token-xyz' },
          { key: 'Accept', value: 'application/json' },
        ],
        body: '{"email":"hazem@example.com"}',
      }),
      req({
        id: 'r2',
        name: 'Logout',
        url: '{{baseUrl}}/api/auth/logout',
      }),
    ],
  },
  req({
    id: 'r3',
    name: 'List products',
    url: '{{baseUrl}}/api/products',
  }),
];

describe('searchCollection', () => {
  it('returns all requests in tree order when query is empty', () => {
    const result = searchCollection(tree, '');
    expect(result.map((r) => r.id)).toEqual(['r1', 'r2', 'r3']);
  });

  it('returns all requests when query is only whitespace', () => {
    const result = searchCollection(tree, '   ');
    expect(result.map((r) => r.id)).toEqual(['r1', 'r2', 'r3']);
  });

  it('matches a request by name', () => {
    const ids = searchCollection(tree, 'Login').map((r) => r.id);
    expect(ids).toContain('r1');
    // "Login" should rank ahead of "Logout" / "List products"
    expect(ids[0]).toBe('r1');
  });

  it('matches a request by URL substring', () => {
    const ids = searchCollection(tree, 'products').map((r) => r.id);
    expect(ids).toContain('r3');
  });

  it('matches a request by header value', () => {
    const ids = searchCollection(tree, 'secret-token-xyz').map((r) => r.id);
    expect(ids).toContain('r1');
  });

  it('matches a request by body content (string body)', () => {
    const ids = searchCollection(tree, 'hazem@example.com').map((r) => r.id);
    expect(ids).toContain('r1');
  });

  it('returns under 50ms per keystroke on a 5000-request synthetic collection (steady state)', () => {
    const big: TreeNode[] = [];
    for (let i = 0; i < 100; i++) {
      const items: TreeNode[] = [];
      for (let j = 0; j < 50; j++) {
        items.push(
          req({
            id: `req-${i}-${j}`,
            name: `Request ${i}-${j}`,
            url: `https://api.example.com/v${i}/resource/${j}`,
            headers: [
              { key: 'X-Trace', value: `trace-${i}-${j}` },
              { key: 'Accept', value: 'application/json' },
            ],
            body: `{"index":${i * 50 + j}}`,
          }),
        );
      }
      big.push({ type: 'folder', id: `folder-${i}`, name: `Folder ${i}`, items });
    }

    // Warm the per-tree Fuse cache once — the first call eats the index
    // build cost, which only happens once per collection load in real use.
    searchCollection(big, 'warmup');

    // Now time a "steady-state" keystroke. The per-tree cache means the
    // index is reused, so this is what the user actually feels when they
    // continue typing into the search box.
    const t0 = performance.now();
    const result = searchCollection(big, 'resource/42');
    const elapsed = performance.now() - t0;

    expect(result.length).toBeGreaterThan(0);
    expect(elapsed).toBeLessThan(50);
  });
});
