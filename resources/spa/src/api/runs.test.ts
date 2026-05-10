import { describe, it, expect, vi, beforeEach } from 'vitest';
import { previewRun } from './runs';
import * as client from './client';

describe('previewRun', () => {
  beforeEach(() => vi.restoreAllMocks());

  it('POSTs to /preview with the typed payload', async () => {
    const spy = vi.spyOn(client, 'request').mockResolvedValue({
      url: 'https://api/x',
      resolved_url: 'https://api/x',
      masked_headers: [],
      masked_params: [],
      masked_body: null,
      unresolved_keys: [],
    });

    await previewRun({ url: '{{host}}/x', environment_id: 'test' });

    expect(spy).toHaveBeenCalledWith('/preview', {
      method: 'POST',
      body: { url: '{{host}}/x', environment_id: 'test' },
    });
  });
});
