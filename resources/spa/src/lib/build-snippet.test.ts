import { describe, it, expect, vi, beforeEach } from 'vitest';
import { buildSnippetFromServer, SNIPPET_LANGUAGES } from './build-snippet';
import * as client from '@/api/client';
import type { Tab } from '@/stores/tabs-store';

function makeTab(over: Partial<Tab> = {}): Tab {
  return {
    id: 't1',
    collectionId: null,
    requestId: null,
    runSessionId: null,
    name: 'Sample',
    method: 'POST',
    url: 'https://api.example.com/items',
    headers: [{ key: 'X-Trace', value: 'abc' }],
    params: [],
    bodyMode: 'raw',
    body: '{"a":1}',
    auth: null,
    assertions: [],
    subTab: 'body',
    lastResult: null,
    sending: false,
    dirty: false,
    ...over,
  };
}

describe('buildSnippetFromServer', () => {
  beforeEach(() => vi.restoreAllMocks());

  it('exposes the v0.5.6 language catalogue', () => {
    expect(SNIPPET_LANGUAGES.map((l) => l.id)).toEqual([
      'php-guzzle',
      'js-fetch',
      'python-requests',
    ]);
  });

  it('posts to /run/snippet with the chosen language and tab draft', async () => {
    const spy = vi
      .spyOn(client, 'request')
      .mockResolvedValue({ snippet: '<?php\n// hi\n' });
    const tab = makeTab();

    const out = await buildSnippetFromServer(tab, 'php-guzzle');

    expect(spy).toHaveBeenCalledTimes(1);
    const [path, options] = spy.mock.calls[0]!;
    expect(path).toBe('/run/snippet');
    const body = (options as { body: Record<string, unknown> }).body;
    expect(body.language).toBe('php-guzzle');
    expect(body.method).toBe('POST');
    expect(body.url).toBe('https://api.example.com/items');
    expect(body.body).toBe('{"a":1}');
    expect(body.include_secrets).toBe(false);
    expect(out).toBe('<?php\n// hi\n');
  });

  it('forwards include_secrets when requested', async () => {
    const spy = vi
      .spyOn(client, 'request')
      .mockResolvedValue({ snippet: '' });
    await buildSnippetFromServer(makeTab(), 'js-fetch', { includeSecrets: true });
    const body = (spy.mock.calls[0]![1] as { body: Record<string, unknown> }).body;
    expect(body.include_secrets).toBe(true);
    expect(body.language).toBe('js-fetch');
  });
});
