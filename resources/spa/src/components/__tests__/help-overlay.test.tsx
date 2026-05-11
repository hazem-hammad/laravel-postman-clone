import { describe, it, expect, beforeEach } from 'vitest';
import { fireEvent, render, waitFor } from '@testing-library/react';
import { HelpOverlay, HOTKEY_GROUPS } from '@/components/help-overlay';
import { useUiStore } from '@/stores/ui-store';

beforeEach(() => {
  useUiStore.setState({ helpOverlayOpen: true });
});

describe('HelpOverlay', () => {
  it('renders every documented hotkey and closes on Escape', async () => {
    const { getByText } = render(<HelpOverlay />);

    // Each documented row should be on screen.
    for (const group of HOTKEY_GROUPS) {
      expect(getByText(group.title)).toBeTruthy();
      for (const row of group.rows) {
        expect(getByText(row.keys)).toBeTruthy();
        expect(getByText(row.description)).toBeTruthy();
      }
    }

    // Esc on the window closes the overlay (the keydown listener is
    // attached at window scope so we dispatch there too).
    fireEvent.keyDown(window, { key: 'Escape' });

    await waitFor(() => {
      expect(useUiStore.getState().helpOverlayOpen).toBe(false);
    });
  });
});
