import { describe, it, expect, beforeEach } from 'vitest';
import { renderHook } from '@testing-library/react';
import { useEnvironmentsStore } from '../environments-store';
import { useActiveVariables } from '@/lib/highlight-variables';

describe('transient overrides', () => {
  beforeEach(() => {
    useEnvironmentsStore.setState({
      environments: [
        {
          id: 'e1',
          variables: [
            { name: 'host', value: 'a', is_secret: false, source: 'config' },
          ],
        },
      ],
      activeId: 'e1',
      transientOverrides: {},
    });
  });

  it('layers transient overrides on top of env config', () => {
    useEnvironmentsStore.getState().setExtracted({ order_id: 42 });
    const { result } = renderHook(() => useActiveVariables());
    expect(result.current.get('order_id')?.value).toBe('42');
    expect(result.current.get('order_id')?.source).toBe('extracted');
    // Existing variables from the env are preserved.
    expect(result.current.get('host')?.value).toBe('a');
  });

  it('stringifies objects through JSON.stringify', () => {
    useEnvironmentsStore.getState().setExtracted({ payload: { a: 1 } });
    const { result } = renderHook(() => useActiveVariables());
    expect(result.current.get('payload')?.value).toBe('{"a":1}');
  });

  it('clearTransientOverrides wipes the slice', () => {
    useEnvironmentsStore.getState().setExtracted({ order_id: 42 });
    expect(useEnvironmentsStore.getState().transientOverrides.order_id).toBe('42');
    useEnvironmentsStore.getState().clearTransientOverrides();
    expect(useEnvironmentsStore.getState().transientOverrides).toEqual({});
  });
});
