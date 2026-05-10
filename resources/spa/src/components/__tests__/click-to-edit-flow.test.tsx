import { describe, it, expect, beforeEach, vi } from 'vitest';
import { act, fireEvent, render, waitFor } from '@testing-library/react';
import { VariableHighlightedInput } from '../variable-highlighted-input';
import { EnvPanel } from '../env-panel/env-panel';
import { useEnvironmentsStore } from '@/stores/environments-store';
import { useUiStore } from '@/stores/ui-store';
import * as envOverridesApi from '@/api/env-overrides';

/**
 * Integration test for backlog v0.2.3 acceptance criterion 4:
 *   "Vitest test simulates click → drawer open → save → token re-render."
 *
 * The unit-style suite in `variable-highlighted-input.test.tsx` stops at the
 * click → drawer-open-signal step. This file colocates BOTH the input and the
 * env panel inside one render so we can drive the full chain end-to-end and
 * prove that a successful `setEnvOverride` propagates back into the input's
 * overlay (i.e. the originally-red token re-renders green/resolved).
 */

beforeEach(() => {
  // Reset stores: environment has `host` declared but no value/override yet,
  // so it tokenizes as unresolved (red).
  useEnvironmentsStore.setState({
    environments: [
      {
        id: 'test',
        // No `host` defined → unresolved/red token in the input overlay.
        variables: [],
      },
    ],
    activeId: 'test',
  });
  useUiStore.setState({ envPanelOpen: false, envPanelFocusVariable: null });
});

describe('click-to-edit env override flow (v0.2.3 AC4)', () => {
  it('click red token → env drawer opens → save → token re-renders as resolved', async () => {
    // Arrange: stub the SPA env-overrides API so the store's setOverride()
    // resolves with a freshly-saved variable. The store then merges this into
    // its `environments` slice, which is what `useActiveVariables()` reads.
    const setOverrideSpy = vi
      .spyOn(envOverridesApi, 'setEnvOverride')
      .mockResolvedValue({
        variable: {
          name: 'host',
          value: 'api.example.com',
          is_secret: false,
          source: 'override',
        },
      });

    const { container } = render(
      <>
        <VariableHighlightedInput value="{{host}}" onChange={() => {}} />
        <EnvPanel />
      </>,
    );

    // The token starts as missing/red because `host` isn't in the env yet.
    const redToken = container.querySelector(
      'span[style*="--pc-var-missing"]',
    ) as HTMLElement;
    expect(redToken).toBeTruthy();
    expect(redToken.textContent).toBe('{{host}}');

    // Act 1: click the token. This opens the env panel and signals the panel
    // to focus the row for `host`. Because `host` isn't in the env's variables
    // list yet, no row exists for it — so we'll seed the row in the next step
    // (mirroring the real flow where a config-defined variable would already
    // have a row, just without an override value).
    fireEvent.click(redToken);
    expect(useUiStore.getState().envPanelOpen).toBe(true);
    expect(useUiStore.getState().envPanelFocusVariable).toBe('host');

    // Seed an empty row so the env panel renders an input for `host`.
    // (In production this row exists from config; we add it here because the
    // VariableRow auto-focus effect needs an inputRef to grab.)
    act(() => {
      useEnvironmentsStore.setState({
        environments: [
          {
            id: 'test',
            variables: [
              { name: 'host', value: '', is_secret: false, source: 'config' },
            ],
          },
        ],
      });
    });

    // The env panel's VariableRow effect fires on focusVariable === 'host' and
    // focuses + selects its input. Find that input by its current value (the
    // empty-string display).
    const hostInput = await waitFor(() => {
      const input = document.querySelector(
        'aside input[class*="font-mono"]',
      ) as HTMLInputElement | null;
      expect(input).toBeTruthy();
      return input as HTMLInputElement;
    });

    // Act 2: type a value and blur to trigger the onBlur → setOverride save.
    fireEvent.change(hostInput, { target: { value: 'api.example.com' } });

    await act(async () => {
      fireEvent.blur(hostInput);
      // Let the awaited setOverride() promise + subsequent setState flush.
      await Promise.resolve();
      await Promise.resolve();
    });

    // Assert: the API was called with the typed value...
    expect(setOverrideSpy).toHaveBeenCalledWith('test', 'host', 'api.example.com');

    // ...and the originally-red token in <VariableHighlightedInput> has
    // re-rendered as resolved (green) — proof that the store update
    // propagated through both the env panel and the input overlay.
    await waitFor(() => {
      const resolvedToken = container.querySelector(
        'span[style*="--pc-var-resolved"]',
      );
      expect(resolvedToken).toBeTruthy();
      expect(resolvedToken?.textContent).toBe('{{host}}');
      expect(
        container.querySelector('span[style*="--pc-var-missing"]'),
      ).toBeFalsy();
    });
  });
});
