import { describe, it, expect, beforeEach, vi } from 'vitest';
import { render, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { RunDiffView } from './run-diff-view';
import * as historyApi from '@/api/history';
import type { RunDiffPayload } from '@/api/types';

const fixture: RunDiffPayload = {
  left: {
    run_id: 100,
    method: 'GET',
    url_resolved: 'https://api.example.com/users/1',
    status: 200,
    timing_ms: 80,
    request_id: 'users/show',
    request_name: 'Show user',
    headers: { 'content-type': ['application/json'], 'x-trace': ['abc'] },
    body: '{"data":{"email":"a@b","age":30}}',
    created_at: '2026-05-10T10:00:00Z',
  },
  right: {
    run_id: 105,
    method: 'GET',
    url_resolved: 'https://api.example.com/users/1',
    status: 500,
    timing_ms: 240,
    request_id: 'users/show',
    request_name: 'Show user',
    headers: { 'content-type': ['application/json'], 'x-trace': ['def'], 'x-new': ['yes'] },
    body: '{"data":{"email":"a@c","age":"30"}}',
    created_at: '2026-05-11T10:00:00Z',
  },
  status_diff: { left: 200, right: 500 },
  header_diff: [
    { key: 'x-new', kind: 'added', right: 'yes' },
    { key: 'x-trace', kind: 'changed', left: 'abc', right: 'def' },
  ],
  body_diff: [
    { path: '/data/email', kind: 'changed', left: 'a@b', right: 'a@c' },
    { path: '/data/age', kind: 'type_changed', left: 30, right: '30' },
    { path: '/data/extra', kind: 'added', right: true },
    { path: '/data/old', kind: 'removed', left: 'x' },
  ],
};

beforeEach(() => {
  vi.restoreAllMocks();
});

describe('RunDiffView', () => {
  it('renders status pills, headers and body diff rows with kind-specific classes', () => {
    const { getByTestId, container } = render(
      <MemoryRouter initialEntries={['/runs/100/diff/105']}>
        <Routes>
          <Route path="/runs/:a/diff/:b" element={<RunDiffView initial={fixture} />} />
        </Routes>
      </MemoryRouter>,
    );

    expect(getByTestId('run-diff-view')).toBeTruthy();

    // Both status pills appear (200 + 500), distinguished by tone class.
    const pills = container.querySelectorAll('[data-testid="run-diff-status-pill"]');
    expect(pills.length).toBe(2);
    expect(pills[0].textContent).toBe('200');
    expect(pills[0].className).toContain('status-success');
    expect(pills[1].textContent).toBe('500');
    expect(pills[1].className).toContain('status-error');

    // Header diff: one added (green tone), one changed (amber tone).
    expect(getByTestId('run-diff-header-row-added').className).toContain('status-success');
    expect(getByTestId('run-diff-header-row-changed').className).toContain('status-warn');

    // Body diff: every kind picks the matching color token.
    expect(getByTestId('run-diff-body-row-changed').className).toContain('status-warn');
    expect(getByTestId('run-diff-body-row-type_changed').className).toContain('status-info');
    expect(getByTestId('run-diff-body-row-added').className).toContain('status-success');
    expect(getByTestId('run-diff-body-row-removed').className).toContain('status-error');
  });

  it('fetches via showRunDiff when no initial prop is provided', async () => {
    const spy = vi.spyOn(historyApi, 'showRunDiff').mockResolvedValue(fixture);

    const { getByTestId } = render(
      <MemoryRouter initialEntries={['/runs/100/diff/105']}>
        <Routes>
          <Route path="/runs/:a/diff/:b" element={<RunDiffView />} />
        </Routes>
      </MemoryRouter>,
    );

    await waitFor(() => expect(spy).toHaveBeenCalledWith(100, 105));
    await waitFor(() => expect(getByTestId('run-diff-view')).toBeTruthy());
  });

  it('falls back to raw side-by-side bodies when body_diff is null', () => {
    const noJson: RunDiffPayload = {
      ...fixture,
      body_diff: null,
      left: { ...fixture.left, body: '<html>plain</html>' },
      right: { ...fixture.right, body: '<html>changed</html>' },
    };

    const { getByTestId, queryByTestId } = render(
      <MemoryRouter initialEntries={['/runs/100/diff/105']}>
        <Routes>
          <Route path="/runs/:a/diff/:b" element={<RunDiffView initial={noJson} />} />
        </Routes>
      </MemoryRouter>,
    );

    expect(getByTestId('run-diff-raw-bodies')).toBeTruthy();
    expect(queryByTestId('run-diff-body-table')).toBeNull();
    expect(getByTestId('run-diff-raw-bodies').textContent).toContain('<html>plain</html>');
    expect(getByTestId('run-diff-raw-bodies').textContent).toContain('<html>changed</html>');
  });

  it('shows an empty-state row when header_diff is empty', () => {
    const empty: RunDiffPayload = { ...fixture, header_diff: [] };
    const { container } = render(
      <MemoryRouter initialEntries={['/runs/100/diff/105']}>
        <Routes>
          <Route path="/runs/:a/diff/:b" element={<RunDiffView initial={empty} />} />
        </Routes>
      </MemoryRouter>,
    );
    expect(container.textContent).toContain('No header differences.');
  });
});
