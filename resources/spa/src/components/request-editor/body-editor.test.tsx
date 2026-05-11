import { describe, it, expect, beforeEach, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

// MonacoArea dynamically imports @monaco-editor/react. Real Monaco needs
// canvas/ResizeObserver which happy-dom does not implement, so we mock
// the wrapper to a deterministic textarea — the BodyEditor tests only
// care about the surrounding tab-strip and store wiring, not Monaco
// internals.
vi.mock('@monaco-editor/react', () => ({
  Editor: ({ value, onChange }: { value: string; onChange?: (v: string | undefined) => void }) => (
    <textarea
      data-testid="monaco-stub"
      value={value}
      onChange={(e) => onChange?.(e.target.value)}
    />
  ),
}));

import { BodyEditor } from './body-editor';
import { useTabsStore } from '@/stores/tabs-store';
import { useEnvironmentsStore } from '@/stores/environments-store';
import { useUiStore } from '@/stores/ui-store';

function seedTab(patch: Record<string, unknown> = {}) {
  useTabsStore.setState({
    tabs: [
      {
        id: 't1',
        collectionId: null,
        requestId: null,
        name: 'New Request',
        method: 'POST',
        url: 'https://api.example.com/x',
        headers: [],
        params: [],
        bodyMode: null,
        body: null,
        auth: null,
        assertions: [],
        subTab: 'body',
        lastResult: null,
        sending: false,
        dirty: false,
        ...patch,
      },
    ],
    activeId: 't1',
    recentlyClosedKeys: [],
  });
}

beforeEach(() => {
  useEnvironmentsStore.setState({
    environments: [
      {
        id: 'test',
        variables: [
          { name: 'host', value: 'api.example.com', is_secret: false, source: 'config' },
        ],
      },
    ],
    activeId: 'test',
  });
  // Sort Keys is persisted, so reset between tests so order matters.
  useUiStore.setState({ editorSortKeys: false });
  seedTab();
});

describe('BodyEditor tab strip', () => {
  it('renders the five body-mode tabs and switches mode on click', () => {
    render(<BodyEditor tabId="t1" />);

    // Tab strip exists with the five mode buttons.
    expect(screen.getByRole('tab', { name: 'none' })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: 'raw' })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: 'urlencoded' })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: 'form-data' })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: 'binary' })).toBeInTheDocument();

    // Default 'none' is selected.
    expect(screen.getByRole('tab', { name: 'none' })).toHaveAttribute('aria-selected', 'true');

    // Switch to form-data — store reflects the new mode.
    fireEvent.click(screen.getByRole('tab', { name: 'form-data' }));
    expect(useTabsStore.getState().tabs[0].bodyMode).toBe('form-data');
    expect(useTabsStore.getState().tabs[0].body).toEqual([]);
  });

  it('urlencoded panel renders a key/value table', () => {
    seedTab({ bodyMode: 'urlencoded', body: [{ key: 'k', value: 'v' }] });
    render(<BodyEditor tabId="t1" />);
    // KeyValueTable renders the key column header.
    expect(screen.getByText('Key')).toBeInTheDocument();
    expect(screen.getByDisplayValue('k')).toBeInTheDocument();
  });

  it('form-data panel exposes a text/file row toggle that swaps the value cell', () => {
    seedTab({
      bodyMode: 'form-data',
      body: [{ key: 'avatar', value: '', type: 'text' }],
    });
    render(<BodyEditor tabId="t1" />);

    const typeSelect = screen.getByLabelText('row 0 type') as HTMLSelectElement;
    expect(typeSelect.value).toBe('text');

    // Switch to file: the value cell is now a file input.
    fireEvent.change(typeSelect, { target: { value: 'file' } });
    expect(useTabsStore.getState().tabs[0].body).toEqual([
      expect.objectContaining({ key: 'avatar', type: 'file', value: '' }),
    ]);
    expect(screen.getByLabelText('row 0 file')).toBeInTheDocument();
  });

  it('binary panel exposes a file picker that stores the File on the tab', () => {
    seedTab({ bodyMode: 'binary', body: null });
    render(<BodyEditor tabId="t1" />);

    const picker = screen.getByLabelText('binary body file') as HTMLInputElement;

    const file = new File(['HELLO'], 'thing.bin', { type: 'application/octet-stream' });
    fireEvent.change(picker, { target: { files: [file] } });

    const stored = useTabsStore.getState().tabs[0].body;
    expect(stored).toBeInstanceOf(File);
    expect((stored as File).name).toBe('thing.bin');
  });

  it('switching from raw to urlencoded resets the body to an empty row list', () => {
    seedTab({ bodyMode: 'raw', body: '{"a":1}' });
    render(<BodyEditor tabId="t1" />);

    fireEvent.click(screen.getByRole('tab', { name: 'urlencoded' }));
    expect(useTabsStore.getState().tabs[0].bodyMode).toBe('urlencoded');
    expect(useTabsStore.getState().tabs[0].body).toEqual([]);
  });
});

describe('BodyEditor JSON validation indicator', () => {
  it('shows a Valid JSON checkmark when body parses cleanly', async () => {
    seedTab({ bodyMode: 'raw', body: '{"x":1}' });
    render(<BodyEditor tabId="t1" />);

    // Indicator is debounced by 250ms; advance fake timers, but vitest's
    // default config has real timers, so just await the next tick a few
    // times. The debounce is short enough that a microtask flush + 300ms
    // wait covers it.
    await new Promise((r) => setTimeout(r, 300));

    expect(screen.getByTitle('Valid JSON')).toBeInTheDocument();
  });

  it('shows an invalid-JSON marker with line:col in the title for broken input', async () => {
    seedTab({ bodyMode: 'raw', body: '{"x"' });
    render(<BodyEditor tabId="t1" />);

    await new Promise((r) => setTimeout(r, 300));

    // The marker has aria-label='Invalid JSON' and a title that contains
    // a line:col coordinate (e.g. '1:5 ...'). We don't pin the exact
    // engine error string — just the presence of a coordinate.
    const marker = screen.getByLabelText('Invalid JSON');
    expect(marker).toBeInTheDocument();
    expect(marker.getAttribute('title') ?? '').toMatch(/\d+:\d+/);
  });

  it('renders no validation indicator when the body is empty', async () => {
    seedTab({ bodyMode: 'raw', body: '' });
    render(<BodyEditor tabId="t1" />);

    await new Promise((r) => setTimeout(r, 300));

    expect(screen.queryByTitle('Valid JSON')).not.toBeInTheDocument();
    expect(screen.queryByLabelText('Invalid JSON')).not.toBeInTheDocument();
  });
});

describe('BodyEditor Minify button', () => {
  it('Minify then Format produces canonical 2-space output', () => {
    seedTab({ bodyMode: 'raw', body: '{ "x":   1 }' });
    render(<BodyEditor tabId="t1" />);

    fireEvent.click(screen.getByRole('button', { name: /minify/i }));
    expect(useTabsStore.getState().tabs[0].body).toBe('{"x":1}');

    fireEvent.click(screen.getByRole('button', { name: /^format$/i }));
    expect(useTabsStore.getState().tabs[0].body).toBe(
      JSON.stringify(JSON.parse('{ "x":   1 }'), null, 2),
    );
  });
});

describe('BodyEditor Sort Keys toggle', () => {
  it('Format with Sort Keys on alphabetises object keys recursively', () => {
    seedTab({ bodyMode: 'raw', body: '{"b":1,"a":{"d":4,"c":3}}' });
    render(<BodyEditor tabId="t1" />);

    // Toggle Sort Keys on, then Format.
    fireEvent.click(screen.getByRole('button', { name: /sort keys/i }));
    fireEvent.click(screen.getByRole('button', { name: /^format$/i }));

    const out = useTabsStore.getState().tabs[0].body as string;
    // Outer keys are alphabetised: 'a' first.
    expect(out.startsWith('{\n  "a"')).toBe(true);
    // Nested keys also sorted: 'c' appears before 'd'.
    expect(out.indexOf('"c"')).toBeLessThan(out.indexOf('"d"'));
  });

  it('Sort Keys is persisted across renders via the UI store', () => {
    seedTab({ bodyMode: 'raw', body: '{"a":1}' });
    const { unmount } = render(<BodyEditor tabId="t1" />);

    fireEvent.click(screen.getByRole('button', { name: /sort keys/i }));
    expect(useUiStore.getState().editorSortKeys).toBe(true);

    unmount();
    render(<BodyEditor tabId="t1" />);
    // After remount the toggle reflects the persisted value.
    expect(screen.getByRole('button', { name: /sort keys/i })).toHaveAttribute(
      'aria-pressed',
      'true',
    );
  });
});

