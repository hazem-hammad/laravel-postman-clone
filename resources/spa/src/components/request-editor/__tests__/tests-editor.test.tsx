import { describe, it, expect, beforeEach } from 'vitest';
import { render, fireEvent } from '@testing-library/react';
import { TestsEditor } from '../tests-editor';
import { useTabsStore } from '@/stores/tabs-store';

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
        lastResult: null,
        sending: false,
        dirty: false,
      },
    ],
    activeId: 't1',
    recentlyClosedKeys: [],
  });
});

describe('TestsEditor', () => {
  it('adds a default status assertion when + Add is clicked', () => {
    const { getByText } = render(<TestsEditor tabId="t1" />);
    fireEvent.click(getByText('+ Add'));
    const tab = useTabsStore.getState().tabs.find((t) => t.id === 't1')!;
    expect(tab.assertions).toHaveLength(1);
    expect(tab.assertions[0].matcher).toBe('status');
    expect(tab.assertions[0].expected).toBe(200);
  });

  it('removes an assertion when × is clicked', () => {
    useTabsStore.setState((s) => ({
      tabs: s.tabs.map((t) =>
        t.id === 't1'
          ? { ...t, assertions: [{ id: 'a1', matcher: 'status', operator: 'equals', expected: 200 }] }
          : t,
      ),
    }));
    const { getByLabelText } = render(<TestsEditor tabId="t1" />);
    fireEvent.click(getByLabelText('Remove assertion'));
    expect(useTabsStore.getState().tabs.find((t) => t.id === 't1')!.assertions).toHaveLength(0);
  });
});
