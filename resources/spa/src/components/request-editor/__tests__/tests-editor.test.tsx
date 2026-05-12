import { describe, it, expect, beforeEach, vi } from 'vitest';
import { render, fireEvent } from '@testing-library/react';

// Mock Monaco the same way `monaco-area.test.tsx` does — happy-dom can't
// run the real editor, and we only need to assert prop-contract here.
vi.mock('@monaco-editor/react', () => ({
  Editor: ({
    value,
    onChange,
    language,
  }: {
    value: string;
    onChange?: (v: string | undefined) => void;
    language: string;
  }) => (
    <textarea
      data-testid="monaco-stub"
      data-language={language}
      value={value}
      onChange={(e) => onChange?.(e.target.value)}
    />
  ),
}));

import { TestsEditor } from '../tests-editor';
import { useTabsStore } from '@/stores/tabs-store';
import type { Assertion } from '@/api/types';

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

function seedAssertions(assertions: Assertion[]) {
  useTabsStore.setState((s) => ({
    tabs: s.tabs.map((t) => (t.id === 't1' ? { ...t, assertions } : t)),
  }));
}

function getTab() {
  return useTabsStore.getState().tabs.find((t) => t.id === 't1')!;
}

describe('TestsEditor', () => {
  it('adds a default status assertion when + Add is clicked', () => {
    const { getByText } = render(<TestsEditor tabId="t1" />);
    fireEvent.click(getByText('+ Add'));
    const tab = getTab();
    expect(tab.assertions).toHaveLength(1);
    expect(tab.assertions[0].matcher).toBe('status');
    expect(tab.assertions[0].expected).toBe(200);
  });

  it('removes an assertion when × is clicked', () => {
    seedAssertions([{ id: 'a1', matcher: 'status', operator: 'equals', expected: 200 }]);
    const { getByLabelText } = render(<TestsEditor tabId="t1" />);
    fireEvent.click(getByLabelText('Remove assertion'));
    expect(getTab().assertions).toHaveLength(0);
  });

  it('renders a Monaco JSON editor when matcher switches to body.schema', async () => {
    seedAssertions([{ id: 'a1', matcher: 'status', operator: 'equals', expected: 200 }]);
    const { getByLabelText, findByTestId } = render(<TestsEditor tabId="t1" />);
    fireEvent.change(getByLabelText('Matcher'), { target: { value: 'body.schema' } });
    const stub = (await findByTestId('monaco-stub')) as HTMLTextAreaElement;
    expect(stub.dataset.language).toBe('json');
    const a = getTab().assertions[0];
    expect(a.matcher).toBe('body.schema');
    expect(a.operator).toBe('validates');
    expect(String(a.expected)).toContain('"type"');
  });

  it('renders two number inputs and writes a [min, max] tuple for in_range', () => {
    seedAssertions([{ id: 'a1', matcher: 'response_time_ms', operator: 'in_range', expected: [0, 1000] }]);
    const { getByLabelText } = render(<TestsEditor tabId="t1" />);
    const min = getByLabelText('Min') as HTMLInputElement;
    const max = getByLabelText('Max') as HTMLInputElement;
    expect(min.type).toBe('number');
    expect(max.type).toBe('number');
    fireEvent.change(min, { target: { value: '100' } });
    fireEvent.change(max, { target: { value: '5000' } });
    const a = getTab().assertions[0];
    expect(a.expected).toEqual([100, 5000]);
  });

  it('hides the Expected input when operator is exists', () => {
    seedAssertions([
      { id: 'a1', matcher: 'body.json', operator: 'exists', expected: null, target_meta: { path: '$.id' } },
    ]);
    const { queryByLabelText, getByText } = render(<TestsEditor tabId="t1" />);
    expect(queryByLabelText('Expected')).toBeNull();
    expect(getByText('no value needed')).toBeTruthy();
  });

  it('renders a header-name target input bound to target_meta.header', () => {
    seedAssertions([
      { id: 'a1', matcher: 'header', operator: 'equals', expected: '', target_meta: { header: '' } },
    ]);
    const { getByLabelText } = render(<TestsEditor tabId="t1" />);
    const input = getByLabelText('Header name') as HTMLInputElement;
    fireEvent.change(input, { target: { value: 'content-type' } });
    expect(getTab().assertions[0].target_meta?.header).toBe('content-type');
  });

  it('renders path + as inputs and hides Expected when matcher is extract', () => {
    seedAssertions([
      { id: 'a1', matcher: 'extract', operator: 'extract', expected: null, target_meta: { path: '$.', as: '' } },
    ]);
    const { getByLabelText, queryByLabelText } = render(<TestsEditor tabId="t1" />);
    fireEvent.change(getByLabelText('JSONPath'), { target: { value: '$.data.id' } });
    fireEvent.change(getByLabelText('Variable name'), { target: { value: 'order_id' } });
    const a = getTab().assertions[0];
    expect(a.target_meta?.path).toBe('$.data.id');
    expect(a.target_meta?.as).toBe('order_id');
    expect(queryByLabelText('Expected')).toBeNull();
  });
});
