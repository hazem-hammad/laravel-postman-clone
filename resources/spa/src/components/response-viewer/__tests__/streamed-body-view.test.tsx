import { describe, it, expect, beforeEach, vi } from 'vitest';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { StreamedBodyView } from '../response-body-view';
import type { RunResult } from '@/api/types';

// The streamed-body viewer talks to the package API via fetchRunBodyChunk.
// Mock it so we can exercise the offset/length loop without booting the
// Laravel server. Each test installs its own chunk-producer.
vi.mock('@/api/runs', () => ({
  fetchRunBodyChunk: vi.fn(),
}));

import { fetchRunBodyChunk } from '@/api/runs';

const result: RunResult = {
  status: 200,
  headers: { 'content-type': ['application/octet-stream'] },
  body: null,
  body_streamed: true,
  body_truncated: false,
  size_bytes: 4096,
  timing_ms: 12,
  error_kind: null,
  error_message: null,
  evaluation: null,
};

describe('StreamedBodyView', () => {
  beforeEach(() => {
    vi.mocked(fetchRunBodyChunk).mockReset();
  });

  it('fetches and renders the initial chunk on mount', async () => {
    vi.mocked(fetchRunBodyChunk).mockResolvedValueOnce({
      content: 'first-chunk',
      offset: 0,
      length: 11,
      total_bytes: 4096,
      eof: false,
    });

    render(<StreamedBodyView runId={42} result={result} />);

    await waitFor(() => {
      expect(screen.getByTestId('streamed-body-scroll').textContent).toContain('first-chunk');
    });
    // Should have asked for the configured 64 KB window from offset 0.
    expect(fetchRunBodyChunk).toHaveBeenCalledWith(42, 0, 64 * 1024);
    // The header reports both the local and total byte counts.
    expect(screen.getByTestId('streamed-body-view').textContent).toMatch(/Showing\s+11 B\s+\/\s+4\.0 KB/);
  });

  it('fetches the next chunk when the user scrolls near the bottom', async () => {
    vi.mocked(fetchRunBodyChunk)
      .mockResolvedValueOnce({
        content: 'AAA',
        offset: 0,
        length: 3,
        total_bytes: 6,
        eof: false,
      })
      .mockResolvedValueOnce({
        content: 'BBB',
        offset: 3,
        length: 3,
        total_bytes: 6,
        eof: true,
      });

    render(<StreamedBodyView runId={7} result={result} />);

    // Initial chunk lands.
    await waitFor(() => expect(screen.getByTestId('streamed-body-scroll').textContent).toContain('AAA'));

    const scroller = screen.getByTestId('streamed-body-scroll');
    // happy-dom doesn't compute layout — fake the geometry so the
    // "near-bottom" check passes. `scrollHeight - scrollTop - clientHeight
    // < 200` is the threshold the component uses; here it's `0` < 200.
    Object.defineProperty(scroller, 'scrollHeight', { value: 1000, configurable: true });
    Object.defineProperty(scroller, 'clientHeight', { value: 800, configurable: true });
    Object.defineProperty(scroller, 'scrollTop', { value: 200, configurable: true });

    await act(async () => {
      fireEvent.scroll(scroller);
    });

    await waitFor(() => {
      expect(screen.getByTestId('streamed-body-scroll').textContent).toContain('AAABBB');
    });
    expect(fetchRunBodyChunk).toHaveBeenNthCalledWith(2, 7, 3, 64 * 1024);
  });
});
