import { describe, it, expect, beforeEach } from 'vitest';
import { fireEvent, render, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { CommandPalette } from '@/components/command-palette';
import { useUiStore } from '@/stores/ui-store';
import { useTabsStore } from '@/stores/tabs-store';

beforeEach(() => {
  useUiStore.setState({
    commandPaletteOpen: true,
    helpOverlayOpen: false,
    envPanelOpen: false,
    settingsPanelOpen: false,
  });
  useTabsStore.setState({ tabs: [], activeId: null, recentlyClosedKeys: [] });
});

function renderPalette() {
  return render(
    <MemoryRouter>
      <CommandPalette />
    </MemoryRouter>,
  );
}

describe('CommandPalette', () => {
  it('renders the centered modal with the baseline command list', async () => {
    const { getByRole, getByText } = renderPalette();
    expect(getByRole('dialog')).toBeTruthy();
    expect(getByText('New tab')).toBeTruthy();
    expect(getByText('Open settings')).toBeTruthy();
    expect(getByText('Open help')).toBeTruthy();
    expect(getByText('Toggle theme')).toBeTruthy();
  });

  it('fuzzy-filters the command list as the user types', async () => {
    const { getByPlaceholderText, queryByText, getByText } = renderPalette();
    const input = getByPlaceholderText('Type a command…') as HTMLInputElement;

    fireEvent.change(input, { target: { value: 'sett' } });

    await waitFor(() => {
      expect(getByText('Open settings')).toBeTruthy();
      // "New tab" should not survive a query targeted at "Open settings".
      expect(queryByText('New tab')).toBeNull();
    });
  });

  it('runs the highlighted command on Enter and closes the palette', async () => {
    const { getByPlaceholderText } = renderPalette();
    const input = getByPlaceholderText('Type a command…') as HTMLInputElement;

    // Narrow to a single deterministic command, then press Enter.
    fireEvent.change(input, { target: { value: 'Open settings' } });
    fireEvent.keyDown(input, { key: 'Enter' });

    await waitFor(() => {
      expect(useUiStore.getState().settingsPanelOpen).toBe(true);
      expect(useUiStore.getState().commandPaletteOpen).toBe(false);
    });
  });
});
