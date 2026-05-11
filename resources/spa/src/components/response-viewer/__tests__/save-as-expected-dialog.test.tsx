import { describe, it, expect, beforeEach, vi } from 'vitest';
import { render, fireEvent, waitFor } from '@testing-library/react';
import { SaveAsExpectedDialog } from '../save-as-expected-dialog';
import { useTabsStore } from '@/stores/tabs-store';

vi.mock('@/api/assertions', () => ({
  assertionsFromSample: vi.fn(async () => ({
    schema: {
      type: 'object',
      required: ['email'],
      properties: { email: { type: 'string' } },
    },
    matchers: [
      { matcher: 'status', operator: 'equals', expected: 200 },
      { matcher: 'response_time_ms', operator: 'in_range', expected: [0, 500] },
    ],
  })),
  evaluateAssertions: vi.fn(async () => ({
    evaluation: {
      passed: true,
      outcomes: [
        {
          id: 'mock-schema',
          matcher: 'body.schema',
          operator: 'schema',
          expected: '{}',
          actual: null,
          ok: true,
          reason: null,
        },
        {
          id: 'mock-status',
          matcher: 'status',
          operator: 'equals',
          expected: 200,
          actual: 200,
          ok: true,
          reason: null,
        },
        {
          id: 'mock-rt',
          matcher: 'response_time_ms',
          operator: 'in_range',
          expected: [0, 500],
          actual: 42,
          ok: true,
          reason: null,
        },
      ],
      extracted: {},
    },
  })),
}));

beforeEach(() => {
  useTabsStore.setState({
    tabs: [
      {
        id: 't1',
        collectionId: null,
        requestId: null,
        name: 'r',
        method: 'GET',
        url: '',
        headers: [],
        params: [],
        bodyMode: null,
        body: null,
        auth: null,
        assertions: [],
        subTab: 'tests',
        lastResult: {
          status: 200,
          headers: {},
          body: '{"email":"a@b.c"}',
          body_truncated: false,
          size_bytes: 17,
          timing_ms: 42,
          error_kind: null,
          error_message: null,
          evaluation: null,
        },
        lastRunId: null,
        sending: false,
        dirty: false,
      },
    ],
    activeId: 't1',
    recentlyClosedKeys: [],
  });
});

describe('SaveAsExpectedDialog', () => {
  it('fetches a preview and renders the schema + default matchers', async () => {
    const onClose = vi.fn();
    const { findByTestId, getByText } = render(
      <SaveAsExpectedDialog
        tabId="t1"
        responseBody='{"email":"a@b.c"}'
        responseStatus={200}
        timingMs={42}
        onClose={onClose}
      />,
    );

    const pre = await findByTestId('schema-preview');
    expect(pre.textContent).toContain('"type": "object"');
    expect(pre.textContent).toContain('"email"');
    // Default matchers list rendered.
    expect(getByText('status')).toBeTruthy();
    expect(getByText('response_time_ms')).toBeTruthy();
  });

  it('appends a schema row + default matchers to tab.assertions on confirm', async () => {
    const onClose = vi.fn();
    const { findByText } = render(
      <SaveAsExpectedDialog
        tabId="t1"
        responseBody='{"email":"a@b.c"}'
        responseStatus={200}
        timingMs={42}
        onClose={onClose}
      />,
    );

    const confirm = await findByText('Append to tests');
    // Wait until the preview has loaded so the button is enabled.
    await waitFor(() => {
      expect((confirm as HTMLButtonElement).disabled).toBe(false);
    });
    fireEvent.click(confirm);

    const tab = useTabsStore.getState().tabs.find((t) => t.id === 't1')!;
    expect(tab.assertions).toHaveLength(3);
    // Schema matcher first — body.schema with the inline JSON in expected.
    expect(tab.assertions[0].matcher).toBe('body.schema');
    expect(tab.assertions[0].operator).toBe('schema');
    expect(typeof tab.assertions[0].expected).toBe('string');
    expect(JSON.parse(String(tab.assertions[0].expected)).type).toBe('object');
    // Then the two default matchers.
    expect(tab.assertions[1].matcher).toBe('status');
    expect(tab.assertions[1].expected).toBe(200);
    expect(tab.assertions[2].matcher).toBe('response_time_ms');
    expect(tab.assertions[2].expected).toEqual([0, 500]);

    expect(onClose).toHaveBeenCalled();
  });

  it('writes the dry-run evaluation onto tab.lastResult so the strip turns green immediately', async () => {
    const onClose = vi.fn();
    const { findByText } = render(
      <SaveAsExpectedDialog
        tabId="t1"
        responseBody='{"email":"a@b.c"}'
        responseStatus={200}
        timingMs={42}
        onClose={onClose}
      />,
    );

    const confirm = await findByText('Append to tests');
    await waitFor(() => {
      expect((confirm as HTMLButtonElement).disabled).toBe(false);
    });
    fireEvent.click(confirm);

    // The mocked evaluateAssertions resolves on a microtask — wait for
    // the store to pick up the new evaluation before asserting.
    await waitFor(() => {
      const tab = useTabsStore.getState().tabs.find((t) => t.id === 't1')!;
      expect(tab.lastResult?.evaluation).not.toBeNull();
    });

    const tab = useTabsStore.getState().tabs.find((t) => t.id === 't1')!;
    expect(tab.lastResult?.evaluation?.passed).toBe(true);
    expect(tab.lastResult?.evaluation?.outcomes).toHaveLength(3);
    expect(tab.lastResult?.evaluation?.outcomes?.[1].matcher).toBe('status');
  });

  it('does not mutate tab.assertions on cancel', async () => {
    const onClose = vi.fn();
    const { findByText, getByText } = render(
      <SaveAsExpectedDialog
        tabId="t1"
        responseBody='{"email":"a@b.c"}'
        responseStatus={200}
        timingMs={42}
        onClose={onClose}
      />,
    );

    await findByText('Append to tests');
    fireEvent.click(getByText('Cancel'));
    const tab = useTabsStore.getState().tabs.find((t) => t.id === 't1')!;
    expect(tab.assertions).toHaveLength(0);
    expect(onClose).toHaveBeenCalled();
  });
});
