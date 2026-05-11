import { describe, it, expect, beforeEach } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { EnvPanel } from '../env-panel';
import { useEnvironmentsStore } from '@/stores/environments-store';
import { useUiStore } from '@/stores/ui-store';

/**
 * Backlog v0.3.6 acceptance criterion 2:
 *   "Extracted value is visible in the env overrides drawer for the running
 *   session."
 *
 * `setExtracted` writes to `transientOverrides`. This test proves the env
 * drawer surfaces those entries as virtual `extracted` rows and that the
 * Clear button wipes them from the running session.
 */
beforeEach(() => {
  useEnvironmentsStore.setState({
    environments: [
      {
        id: 'e1',
        variables: [
          { name: 'host', value: 'api.example.com', is_secret: false, source: 'config' },
        ],
      },
    ],
    activeId: 'e1',
    transientOverrides: {},
  });
  useUiStore.setState({ envPanelOpen: true, envPanelFocusVariable: null });
});

describe('EnvPanel — session-extracted variables (v0.3.6 AC2)', () => {
  it('renders a row for each transient override with an `extracted` badge', () => {
    useEnvironmentsStore.getState().setExtracted({ order_id: 42 });

    render(<EnvPanel />);

    // The synthetic row carries the variable name + stringified value.
    const nameCell = screen.getByText('order_id');
    expect(nameCell).toBeTruthy();
    expect(screen.getByText('42')).toBeTruthy();

    // The badge text uses the `extracted` source label.
    const badge = screen.getByText('extracted');
    expect(badge).toBeTruthy();
  });

  it('Clear button removes the entry from transientOverrides', () => {
    useEnvironmentsStore.getState().setExtracted({ order_id: 42 });
    render(<EnvPanel />);

    expect(useEnvironmentsStore.getState().transientOverrides.order_id).toBe('42');

    const clearBtn = screen.getByText('Clear');
    fireEvent.click(clearBtn);

    expect(useEnvironmentsStore.getState().transientOverrides.order_id).toBeUndefined();
  });

  it('does not duplicate a row when a real env variable shares the name', () => {
    // If a transient override collides with a real env variable, the real
    // row wins (it owns edit/persist), so we should not double-render.
    useEnvironmentsStore.getState().setExtracted({ host: 'staging.example.com' });
    render(<EnvPanel />);

    // Only one `host` row exists.
    const hostCells = screen.getAllByText('host');
    expect(hostCells.length).toBe(1);
    // No `extracted` badge — the real config row owns the slot.
    expect(screen.queryByText('extracted')).toBeNull();
  });
});
