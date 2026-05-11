import { request } from './client';

/**
 * v0.7.7 — REST wrapper for the editable `--pc-*` design tokens.
 *
 * The server merges per-developer overrides in
 * `storage/postman-clone/theme.local.json` (gitignored) on top of the
 * config-level `theme.tokens` defaults. The shape returned by every call
 * is the same: a merged tokens map, the override layer, and (on GET) the
 * config-level defaults so the SPA can show "Reset this token" affordances.
 */
export type ThemePayload = {
  tokens: Record<string, string>;
  overrides: Record<string, string>;
  defaults?: Record<string, string>;
};

export const getTheme = () => request<ThemePayload>('/theme');

export const saveTheme = (tokens: Record<string, string>) =>
  request<ThemePayload>('/theme', { method: 'PUT', body: { tokens } });

export const resetTheme = () => request<ThemePayload>('/theme', { method: 'DELETE' });
