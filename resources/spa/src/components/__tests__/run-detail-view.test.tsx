import { describe, it, expect, beforeEach, vi } from 'vitest';
import { fireEvent, render, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { RunDetailView } from '@/components/runs/run-detail-view';
import { useTabsStore } from '@/stores/tabs-store';
import * as historyApi from '@/api/history';
import type { RunDetailPayload } from '@/api/types';

const payload: RunDetailPayload = {
  run: {
    id: 42,
    method: 'POST',
    url_raw: '{{host}}/login',
    url_resolved: 'https://api.example.com/login',
    response_status: 200,
    error_kind: null,
    error_message: null,
    timing_ms: 142,
    request_name: 'Login',
    collection_id: 'cfg:abc',
    request_id: 'auth/login',
    environment_id: 'staging',
    request_payload_json: {
      headers: [{ key: 'Content-Type', value: 'application/json' }],
      params: [],
      body_mode: 'raw',
      body: '{"u":"a"}',
    },
    response_headers_json: { 'content-type': ['application/json'] },
    response_body: '{"ok":true}',
    response_body_truncated: false,
    response_size_bytes: 11,
    assertions_json: [
      {
        id: 'a1',
        matcher: 'status',
        operator: 'equals',
        expected: 200,
        actual: 200,
        ok: true,
        reason: null,
      },
    ],
    extracted_json: null,
    created_at: '2026-05-11T10:00:00Z',
  },
  session: null,
  collection_name: 'TicketScape API',
  request_name: 'Login',
};

beforeEach(() => {
  useTabsStore.setState({ tabs: [], activeId: null, recentlyClosedKeys: [] });
  vi.restoreAllMocks();
});

describe('RunDetailView', () => {
  it('renders the read-only view from a provided initial payload', () => {
    const { getByTestId, container } = render(
      <MemoryRouter initialEntries={['/runs/42']}>
        <Routes>
          <Route path="/runs/:id" element={<RunDetailView initial={payload} />} />
        </Routes>
      </MemoryRouter>,
    );

    expect(getByTestId('run-detail-view')).toBeTruthy();
    expect(getByTestId('run-detail-url').textContent).toBe('https://api.example.com/login');
    expect(container.textContent).toContain('POST');
    expect(container.textContent).toContain('200');
    expect(container.textContent).toContain('TicketScape API');
    expect(container.textContent).toContain('Login');
    // Assertions panel rendered with the saved outcome.
    expect(container.textContent).toContain('status');
  });

  it('fetches via showRunDetail when no initial prop is provided', async () => {
    const spy = vi.spyOn(historyApi, 'showRunDetail').mockResolvedValue(payload);

    const { getByTestId } = render(
      <MemoryRouter initialEntries={['/runs/42']}>
        <Routes>
          <Route path="/runs/:id" element={<RunDetailView />} />
        </Routes>
      </MemoryRouter>,
    );

    await waitFor(() => expect(spy).toHaveBeenCalledWith(42));
    await waitFor(() => expect(getByTestId('run-detail-url').textContent).toBe('https://api.example.com/login'));
  });

  it('Export bundle triggers a download via exportRunBundle', async () => {
    const blob = new Blob(['{"bundle_version":1}'], { type: 'application/json' });
    const spy = vi
      .spyOn(historyApi, 'exportRunBundle')
      .mockResolvedValue({ blob, filename: 'run-42-bundle.json' });

    // Stub the bits of the DOM `<a download>` plumbing the click handler
    // touches — JSDOM doesn't navigate, but we still need URL.createObjectURL
    // to exist and the anchor click to register so the assertions below run.
    const createObjectURL = vi.fn().mockReturnValue('blob:fake');
    const revokeObjectURL = vi.fn();
    Object.assign(globalThis.URL, { createObjectURL, revokeObjectURL });

    const clickSpy = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

    const { getByTestId } = render(
      <MemoryRouter initialEntries={['/runs/42']}>
        <Routes>
          <Route path="/runs/:id" element={<RunDetailView initial={payload} />} />
        </Routes>
      </MemoryRouter>,
    );

    fireEvent.click(getByTestId('run-detail-export-bundle'));

    await waitFor(() => expect(spy).toHaveBeenCalledWith(42));
    await waitFor(() => expect(clickSpy).toHaveBeenCalled());
    expect(createObjectURL).toHaveBeenCalledWith(blob);
    expect(revokeObjectURL).toHaveBeenCalledWith('blob:fake');
  });

  it('Replay opens a new editable tab in the tabs store', () => {
    const { getByTestId } = render(
      <MemoryRouter initialEntries={['/runs/42']}>
        <Routes>
          <Route path="/runs/:id" element={<RunDetailView initial={payload} />} />
          <Route path="/" element={<div data-testid="home" />} />
        </Routes>
      </MemoryRouter>,
    );

    expect(useTabsStore.getState().tabs).toHaveLength(0);
    fireEvent.click(getByTestId('run-detail-replay'));

    const tabs = useTabsStore.getState().tabs;
    expect(tabs).toHaveLength(1);
    expect(tabs[0].method).toBe('POST');
    expect(tabs[0].url).toBe('{{host}}/login');
    expect(tabs[0].collectionId).toBe('cfg:abc');
    expect(tabs[0].requestId).toBe('auth/login');
    expect(tabs[0].headers).toEqual([{ key: 'Content-Type', value: 'application/json' }]);
    expect(tabs[0].bodyMode).toBe('raw');
  });
});
