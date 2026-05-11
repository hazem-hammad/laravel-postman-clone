import { describe, it, expect, vi, beforeEach } from 'vitest';
import { buildCurl, buildCurlFromServer } from './build-curl';
import * as client from '@/api/client';
import type { Tab } from '@/stores/tabs-store';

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

describe('buildCurl (offline fallback)', () => {
  it('emits curl with method, URL, and headers using single-quoted args', () => {
    const tab = makeTab({
      method: 'POST',
      url: 'https://x/items',
      headers: [{ key: 'X-A', value: '1' }],
    });
    const out = buildCurl(tab);
    expect(out).toContain("curl -X POST 'https://x/items'");
    expect(out).toContain("-H 'X-A: 1'");
  });
});

describe('buildCurlFromServer', () => {
  beforeEach(() => vi.restoreAllMocks());

  it('POSTs the tab payload to /run/curl with include_secrets=false by default', async () => {
    const spy = vi.spyOn(client, 'request').mockResolvedValue({ curl: 'curl ...' });
    const tab = makeTab({
      method: 'POST',
      url: 'https://x/items',
      headers: [{ key: 'X-A', value: '1' }],
    });
    await buildCurlFromServer(tab);
    expect(spy).toHaveBeenCalledTimes(1);
    const [path, options] = spy.mock.calls[0]!;
    expect(path).toBe('/run/curl');
    expect((options as { body: { include_secrets: boolean; method: string } }).body.include_secrets).toBe(false);
    expect((options as { body: { method: string } }).body.method).toBe('POST');
  });

  it('forwards includeSecrets=true to the server', async () => {
    const spy = vi.spyOn(client, 'request').mockResolvedValue({ curl: 'curl ...' });
    await buildCurlFromServer(makeTab(), { includeSecrets: true });
    const body = (spy.mock.calls[0]![1] as { body: { include_secrets: boolean } }).body;
    expect(body.include_secrets).toBe(true);
  });
});
