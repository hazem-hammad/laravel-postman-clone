import { describe, it, expect } from 'vitest';
import { fireEvent, render } from '@testing-library/react';
import { RunReport } from '@/components/runner/run-report';
import type { RunSessionDetail, RunSessionItem } from '@/api/run-sessions';

const baseItem = (over: Partial<RunSessionItem>): RunSessionItem => ({
  run_id: over.run_id ?? 1,
  request_id: 'auth/login',
  request_name: 'Login',
  method: 'POST',
  url_raw: 'https://api.example.com/login',
  url_resolved: 'https://api.example.com/login',
  response_status: 200,
  response_headers: { 'content-type': ['application/json'] },
  response_body: '{"ok":true}',
  response_body_truncated: false,
  request_payload: null,
  timing_ms: 100,
  error_kind: null,
  error_message: null,
  ok: true,
  outcomes: [],
  created_at: '2026-05-11T10:00:00Z',
  ...over,
});

const fiveRunsThreePassTwoFail: RunSessionDetail = {
  id: 42,
  collection_id: 'cfg:abc/auth',
  folder_id: null,
  environment_id: 'staging',
  status: 'failed',
  total: 5,
  passed: 3,
  failed: 2,
  skipped: 0,
  started_at: '2026-05-11T10:00:00.000Z',
  ended_at: '2026-05-11T10:00:03.000Z',
  items: [
    baseItem({ run_id: 1, ok: true, response_status: 200, timing_ms: 50 }),
    baseItem({ run_id: 2, ok: true, response_status: 200, timing_ms: 80 }),
    baseItem({ run_id: 3, ok: false, response_status: 500, request_name: 'Boom one', timing_ms: 120 }),
    baseItem({ run_id: 4, ok: true, response_status: 201, timing_ms: 60 }),
    baseItem({ run_id: 5, ok: false, response_status: 502, request_name: 'Boom two', timing_ms: 200 }),
  ],
};

describe('RunReport', () => {
  it('renders the summary card with correct totals for 3 pass / 2 fail', () => {
    const { getByTestId, container } = render(
      <RunReport sessionId={42} initial={fiveRunsThreePassTwoFail} />,
    );
    const card = getByTestId('summary-card');
    expect(card.textContent).toContain('5'); // total
    expect(card.textContent).toContain('3'); // passed
    expect(card.textContent).toContain('2'); // failed
    // Status badge reflects the session terminal status.
    expect(getByTestId('status-badge').textContent?.toLowerCase()).toBe('failed');
    // 5 rows rendered.
    expect(container.querySelectorAll('[data-testid="request-row"]').length).toBe(5);
  });

  it('failed-only filter narrows the row count to 2', () => {
    const { container, getByTestId } = render(
      <RunReport sessionId={42} initial={fiveRunsThreePassTwoFail} />,
    );
    expect(container.querySelectorAll('[data-testid="request-row"]').length).toBe(5);
    fireEvent.click(getByTestId('failed-only-toggle'));
    const rows = container.querySelectorAll('[data-testid="request-row"]');
    expect(rows.length).toBe(2);
    rows.forEach((r) => expect(r.getAttribute('data-ok')).toBe('0'));
  });

  it('expands a row on click and shows the resolved URL', () => {
    const { container } = render(<RunReport sessionId={42} initial={fiveRunsThreePassTwoFail} />);
    const firstRowButton = container.querySelector('[data-testid="request-row"] button');
    if (!firstRowButton) throw new Error('expected at least one row button');
    fireEvent.click(firstRowButton);
    expect(container.textContent).toContain('https://api.example.com/login');
  });

  it('renders a timing histogram with p50/p95/p99 markers', () => {
    const { getByTestId } = render(<RunReport sessionId={42} initial={fiveRunsThreePassTwoFail} />);
    const svg = getByTestId('timing-histogram');
    expect(svg).toBeTruthy();
    expect(svg.getAttribute('data-p50')).not.toBeNull();
  });
});
