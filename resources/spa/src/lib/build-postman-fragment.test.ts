import { describe, it, expect, vi, beforeEach } from 'vitest';
import { buildPostmanFragmentFromServer } from './build-postman-fragment';
import * as client from '@/api/client';
import type { Tab } from '@/stores/tabs-store';

/**
 * v0.5.7 — branches:
 *   1. collection-resident → server resolves from the canonical
 *      collection file via `{collection_id, request_id}`.
 *   2. ad-hoc draft → full request payload (method, url, headers, …).
 *
 * Both share the same `/requests/postman-fragment` endpoint, so the
 * tests pin the branch by inspecting the body keys, not the path.
 */
function makeTab(over: Partial<Tab> = {}): Tab {
  return {
    id: 't1',
    collectionId: null,
    requestId: null,
    runSessionId: null,
    name: 'Sample',
    method: 'GET',
    url: 'https://api.example.com/items',
    headers: [],
    params: [],
    bodyMode: null,
    body: null,
    auth: null,
    assertions: [],
    subTab: 'body',
    lastResult: null,
    sending: false,
    dirty: false,
    ...over,
  };
}

describe('buildPostmanFragmentFromServer', () => {
  beforeEach(() => vi.restoreAllMocks());

  it('uses {collection_id, request_id} when the tab is collection-resident', async () => {
    const spy = vi.spyOn(client, 'request').mockResolvedValue({ fragment: '{"name":"x"}' });
    const tab = makeTab({ collectionId: 'cfg:abc', requestId: 'r-1' });

    const out = await buildPostmanFragmentFromServer(tab);

    expect(spy).toHaveBeenCalledTimes(1);
    const [path, options] = spy.mock.calls[0]!;
    expect(path).toBe('/requests/postman-fragment');
    const body = (options as { body: Record<string, unknown> }).body;
    expect(body.collection_id).toBe('cfg:abc');
    expect(body.request_id).toBe('r-1');
    // Ad-hoc draft fields must NOT be in the collection-resolved branch.
    expect(body.method).toBeUndefined();
    expect(out).toBe('{"name":"x"}');
  });

  it('sends the full ad-hoc draft when no collection/request id is set', async () => {
    const spy = vi.spyOn(client, 'request').mockResolvedValue({ fragment: '{"name":"draft"}' });
    const tab = makeTab({
      method: 'POST',
      url: 'https://x/items',
      headers: [{ key: 'X-A', value: '1' }],
    });

    await buildPostmanFragmentFromServer(tab);

    const body = (spy.mock.calls[0]![1] as { body: Record<string, unknown> }).body;
    expect(body.method).toBe('POST');
    expect(body.url).toBe('https://x/items');
    expect(body.collection_id).toBeUndefined();
  });
});
