/**
 * Runtime feature flags for the SPA. Sourced from
 * `window.__POSTMAN_CLONE__.config` (injected by Blade) so an operator can
 * flip a flag without rebuilding the SPA. Falls back to safe defaults so
 * tests, dev mode, and embed contexts all keep working.
 *
 * Flags here are intentionally short-lived — they exist to ease cutovers
 * (e.g. JsonCodeArea -> Monaco) and should be removed once the new path
 * has shipped one release without incident.
 */
type EditorConfig = {
  /**
   * If true, body raw mode renders the legacy textarea-overlay
   * `JsonCodeArea` instead of Monaco. Kept for one release after the
   * Monaco cutover (v0.2.2) so an operator can revert without redeploying
   * the SPA. Removed in v0.3.
   */
  experimental_legacy_textarea: boolean;
};

type RuntimeConfig = {
  editor: EditorConfig;
};

type Window = typeof globalThis & {
  __POSTMAN_CLONE__?: { config?: Partial<{ editor: Partial<EditorConfig> }> };
};

const DEFAULTS: RuntimeConfig = {
  editor: {
    experimental_legacy_textarea: false,
  },
};

function read(): RuntimeConfig {
  const w = (typeof window !== 'undefined' ? window : globalThis) as Window;
  const raw = w.__POSTMAN_CLONE__?.config ?? {};
  return {
    editor: {
      experimental_legacy_textarea:
        raw.editor?.experimental_legacy_textarea ?? DEFAULTS.editor.experimental_legacy_textarea,
    },
  };
}

export const config: RuntimeConfig = read();
