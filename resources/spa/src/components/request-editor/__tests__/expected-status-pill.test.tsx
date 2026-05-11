import { describe, it, expect, beforeEach } from 'vitest';
import { render, fireEvent } from '@testing-library/react';
import { ExpectedStatusPill } from '../expected-status-pill';
import { useTabsStore } from '@/stores/tabs-store';

beforeEach(() => {
  useTabsStore.setState({
    tabs: [{
      id: 't1', collectionId: null, requestId: null, name: 'r',
      method: 'GET', url: '', headers: [], params: [],
      bodyMode: null, body: null, auth: null,
      assertions: [],
      subTab: 'tests', lastResult: null, sending: false, dirty: false,
    }],
    activeId: 't1', recentlyClosedKeys: [],
  });
});

describe('ExpectedStatusPill', () => {
  it('shows empty state when no status assertion exists', () => {
    const { getByPlaceholderText } = render(<ExpectedStatusPill tabId="t1" />);
    expect(getByPlaceholderText('expected status')).toHaveValue('');
  });

  it('syncs entered value into an assertion', () => {
    const { getByPlaceholderText } = render(<ExpectedStatusPill tabId="t1" />);
    fireEvent.change(getByPlaceholderText('expected status'), { target: { value: '201' } });
    const tab = useTabsStore.getState().tabs.find((t) => t.id === 't1')!;
    expect(tab.assertions[0].matcher).toBe('status');
    expect(tab.assertions[0].expected).toBe(201);
  });

  it('clearing the field removes the status assertion', () => {
    useTabsStore.setState((s) => ({
      tabs: s.tabs.map((t) => t.id === 't1'
        ? { ...t, assertions: [{ id: 'a1', matcher: 'status', operator: 'equals', expected: 200 }] }
        : t),
    }));
    const { getByPlaceholderText } = render(<ExpectedStatusPill tabId="t1" />);
    fireEvent.change(getByPlaceholderText('expected status'), { target: { value: '' } });
    expect(useTabsStore.getState().tabs.find((t) => t.id === 't1')!.assertions).toHaveLength(0);
  });
});
