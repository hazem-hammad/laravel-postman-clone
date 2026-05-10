import { describe, it, expect, vi } from 'vitest';
import { fireEvent, render, waitFor } from '@testing-library/react';

// Monaco itself relies on browser APIs that happy-dom does not implement
// (canvas measuring, ResizeObserver, layout). Mock the React wrapper to a
// deterministic textarea so we can assert the lazy-load and prop contract
// without spinning up the real editor. The real editor is exercised by
// the production bundle and manually in dev.
vi.mock('@monaco-editor/react', () => ({
  Editor: ({
    value,
    onChange,
    language,
    options,
  }: {
    value: string;
    onChange?: (v: string | undefined) => void;
    language: string;
    options?: { readOnly?: boolean };
  }) => (
    <textarea
      data-testid="monaco-stub"
      data-language={language}
      data-readonly={options?.readOnly ? 'true' : 'false'}
      value={value}
      readOnly={options?.readOnly}
      onChange={(e) => onChange?.(e.target.value)}
      className="monaco-editor"
    />
  ),
}));

import { MonacoArea } from './monaco-area';

describe('MonacoArea', () => {
  it('shows a placeholder while the editor chunk is loading', () => {
    const { getByText } = render(
      <MonacoArea value="" onChange={() => {}} language="json" />,
    );
    // The Suspense fallback renders synchronously before React.lazy
    // resolves the dynamic import.
    expect(getByText(/loading editor/i)).toBeTruthy();
  });

  it('mounts the editor and surfaces the initial value once loaded', async () => {
    const { findByTestId } = render(
      <MonacoArea value='{"x":1}' onChange={() => {}} language="json" />,
    );
    const stub = (await findByTestId('monaco-stub')) as HTMLTextAreaElement;
    expect(stub.value).toBe('{"x":1}');
    expect(stub.dataset.language).toBe('json');
  });

  it('forwards edits via onChange', async () => {
    const onChange = vi.fn();
    const { findByTestId } = render(
      <MonacoArea value="" onChange={onChange} language="json" />,
    );
    const stub = (await findByTestId('monaco-stub')) as HTMLTextAreaElement;
    fireEvent.change(stub, { target: { value: '{"a":2}' } });
    expect(onChange).toHaveBeenCalledWith('{"a":2}');
  });

  it('respects readOnly', async () => {
    const { findByTestId } = render(
      <MonacoArea
        value="response body"
        onChange={() => {}}
        language="plaintext"
        readOnly
      />,
    );
    const stub = (await findByTestId('monaco-stub')) as HTMLTextAreaElement;
    expect(stub.dataset.readonly).toBe('true');
    expect(stub.readOnly).toBe(true);
  });
});
