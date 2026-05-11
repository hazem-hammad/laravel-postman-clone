import { describe, it, expect, beforeEach, vi, afterEach } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { ThemeEditor } from '../theme-editor';
import { useUiStore } from '@/stores/ui-store';
import * as themeApi from '@/api/theme';

/**
 * v0.7.7 — UI contract for the theme editor in the settings drawer.
 *
 * The drawer reads the current merged tokens from the bootstrap blob
 * (refreshed via GET /api/theme on mount), writes every picker change
 * straight to `document.documentElement.style` for live preview, and
 * persists/clears the override file via PUT and DELETE.
 */

beforeEach(() => {
  // Seed the bootstrap blob the same way `test-setup.ts` does, but with
  // the `tokens` map the theme editor reads from.
  (window as unknown as { __POSTMAN_CLONE__: unknown }).__POSTMAN_CLONE__ = {
    theme: {
      primary_color: '#0B5FFF',
      primary_text: '#FFFFFF',
      app_name: 'Postman Clone',
      tokens: {
        '--pc-primary': '#ff6b35',
        '--pc-primary-text': '#ffffff',
      },
    },
    route_prefix: 'postman',
  };
  useUiStore.setState({ settingsPanelOpen: true });
  document.documentElement.removeAttribute('style');
});

afterEach(() => {
  vi.restoreAllMocks();
  document.documentElement.removeAttribute('style');
});

describe('ThemeEditor (v0.7.7)', () => {
  it('renders one color picker per token with the current value', async () => {
    // Stub `getTheme` so the mount-time refresh resolves with predictable
    // server-side values (mirrors the bootstrap seed here).
    vi.spyOn(themeApi, 'getTheme').mockResolvedValue({
      tokens: { '--pc-primary': '#ff6b35', '--pc-primary-text': '#ffffff' },
      overrides: {},
      defaults: { '--pc-primary': '#ff6b35', '--pc-primary-text': '#ffffff' },
    });

    render(<ThemeEditor />);

    const primary = (await screen.findByLabelText('--pc-primary')) as HTMLInputElement;
    const primaryText = (await screen.findByLabelText(
      '--pc-primary-text',
    )) as HTMLInputElement;
    expect(primary.value).toBe('#ff6b35');
    expect(primaryText.value).toBe('#ffffff');
  });

  it('writes the new value to document.documentElement.style on change (live preview)', async () => {
    vi.spyOn(themeApi, 'getTheme').mockResolvedValue({
      tokens: { '--pc-primary': '#ff6b35' },
      overrides: {},
      defaults: { '--pc-primary': '#ff6b35' },
    });

    render(<ThemeEditor />);

    const picker = (await screen.findByLabelText('--pc-primary')) as HTMLInputElement;
    fireEvent.change(picker, { target: { value: '#00ff00' } });

    expect(document.documentElement.style.getPropertyValue('--pc-primary')).toBe('#00ff00');
  });

  it('Save dispatches PUT /api/theme via saveTheme with the current token map', async () => {
    vi.spyOn(themeApi, 'getTheme').mockResolvedValue({
      tokens: { '--pc-primary': '#ff6b35' },
      overrides: {},
      defaults: { '--pc-primary': '#ff6b35' },
    });
    const saveSpy = vi.spyOn(themeApi, 'saveTheme').mockResolvedValue({
      tokens: { '--pc-primary': '#00ff00' },
      overrides: { '--pc-primary': '#00ff00' },
    });

    render(<ThemeEditor />);

    const picker = (await screen.findByLabelText('--pc-primary')) as HTMLInputElement;
    fireEvent.change(picker, { target: { value: '#00ff00' } });

    fireEvent.click(screen.getByRole('button', { name: 'Save' }));

    await waitFor(() => {
      expect(saveSpy).toHaveBeenCalledTimes(1);
    });
    expect(saveSpy.mock.calls[0][0]).toMatchObject({ '--pc-primary': '#00ff00' });
    // "Saved" badge surfaces after a successful save.
    await screen.findByText('Saved');
  });

  it('Reset dispatches DELETE /api/theme via resetTheme and clears inline overrides', async () => {
    vi.spyOn(themeApi, 'getTheme').mockResolvedValue({
      tokens: { '--pc-primary': '#ff6b35' },
      overrides: { '--pc-primary': '#ff6b35' },
      defaults: { '--pc-primary': '#ff6b35' },
    });
    const resetSpy = vi.spyOn(themeApi, 'resetTheme').mockResolvedValue({
      tokens: { '--pc-primary': '#ff6b35' },
      overrides: {},
    });

    render(<ThemeEditor />);

    // Force an inline override so we can prove Reset clears it.
    await screen.findByLabelText('--pc-primary');
    document.documentElement.style.setProperty('--pc-primary', '#00ff00');
    expect(document.documentElement.style.getPropertyValue('--pc-primary')).toBe('#00ff00');

    fireEvent.click(screen.getByRole('button', { name: 'Reset to defaults' }));

    await waitFor(() => {
      expect(resetSpy).toHaveBeenCalledTimes(1);
    });
    // After reset, the server-returned default is re-applied to the root.
    await waitFor(() => {
      expect(document.documentElement.style.getPropertyValue('--pc-primary')).toBe('#ff6b35');
    });
  });
});
