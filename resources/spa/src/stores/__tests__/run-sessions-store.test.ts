import { describe, it, expect, beforeEach, vi } from 'vitest';
import { useRunSessionsStore } from '../run-sessions-store';
import * as runSessionsApi from '@/api/run-sessions';

beforeEach(() => {
  useRunSessionsStore.getState().reset();
  vi.restoreAllMocks();
});

describe('run-sessions-store', () => {
  it('drives progress rows from streamed SSE events', async () => {
    let handler: ((event: runSessionsApi.RunSessionEvent) => void) | null = null;
    const fakeSource = { close: vi.fn() } as unknown as EventSource;

    vi.spyOn(runSessionsApi, 'createRunSession').mockResolvedValue({
      id: 1,
      stream_url: '/x',
      options: { bail: false, filter: null, iterations: 1 },
    });
    vi.spyOn(runSessionsApi, 'streamRunSession').mockImplementation((_id, opts) => {
      handler = opts.onEvent;
      return fakeSource;
    });

    await useRunSessionsStore.getState().start({ collection_id: 'c1' });
    expect(useRunSessionsStore.getState().status).toBe('running');

    handler!({
      type: 'request.started',
      payload: {
        index: 0,
        iteration: 0,
        request_id: 'r1',
        request_name: 'Login',
        method: 'POST',
        url: 'https://x/login',
      },
    });
    expect(useRunSessionsStore.getState().rows).toHaveLength(1);
    expect(useRunSessionsStore.getState().rows[0].status).toBe('running');

    handler!({
      type: 'request.finished',
      payload: {
        index: 0,
        iteration: 0,
        request_id: 'r1',
        request_name: 'Login',
        ok: true,
        response_status: 200,
        timing_ms: 42,
      },
    });
    expect(useRunSessionsStore.getState().rows[0].status).toBe('passed');
    expect(useRunSessionsStore.getState().rows[0].response_status).toBe(200);

    handler!({
      type: 'session.finished',
      payload: { session_id: 1, status: 'passed', total: 1, passed: 1, failed: 0, skipped: 0 },
    });
    expect(useRunSessionsStore.getState().status).toBe('passed');
    expect(useRunSessionsStore.getState().totals.passed).toBe(1);
  });

  it('abort calls the API and closes the SSE source', async () => {
    const fakeSource = { close: vi.fn() } as unknown as EventSource;
    vi.spyOn(runSessionsApi, 'createRunSession').mockResolvedValue({
      id: 7,
      stream_url: '/x',
      options: { bail: false, filter: null, iterations: 1 },
    });
    vi.spyOn(runSessionsApi, 'streamRunSession').mockReturnValue(fakeSource);
    const abortSpy = vi.spyOn(runSessionsApi, 'abortRunSession').mockResolvedValue({ status: 'aborted' });

    await useRunSessionsStore.getState().start({ collection_id: 'c1' });
    await useRunSessionsStore.getState().abort();

    expect(abortSpy).toHaveBeenCalledWith(7);
    expect(fakeSource.close).toHaveBeenCalled();
    expect(useRunSessionsStore.getState().status).toBe('aborted');
  });
});
