import { create } from 'zustand';
import { persist } from 'zustand/middleware';

export type RequestSubTab = 'params' | 'headers' | 'body' | 'auth' | 'tests' | 'comments';
export type ResponseSubTab = 'body' | 'headers' | 'tests';
export type ResponseBodyFormat = 'pretty' | 'raw' | 'preview';
export type WorkspaceLayout = 'vertical' | 'horizontal';

type State = {
  sidebarCollapsed: boolean;
  requestSubTab: RequestSubTab;
  responseSubTab: ResponseSubTab;
  responseBodyFormat: ResponseBodyFormat;
  envPanelOpen: boolean;
  /** v0.7.7 — settings drawer (currently scoped to the Theme editor). */
  settingsPanelOpen: boolean;
  /**
   * One-shot signal — set to a variable name when the user clicks a
   * `{{token}}` chip; the env panel reads it to focus the matching row's
   * input, then clears it so it doesn't re-fire on subsequent renders.
   */
  envPanelFocusVariable: string | null;
  expandedTreeNodes: string[]; // collection ids and folder ids that are expanded
  workspaceLayout: WorkspaceLayout;
  /**
   * When true, the body editor's Format button alphabetises object keys
   * (recursively) before pretty-printing. Persisted because it's a per-user
   * preference that should survive reloads, not a per-tab setting.
   */
  editorSortKeys: boolean;
  /**
   * Last choice in the "Copy as cURL" sub-menu — defaults to "mask secrets"
   * which is the safe option. Persisted so a user who deliberately picked
   * "Copy with secrets" once doesn't have to reach back into the sub-menu
   * on every subsequent copy in the same session.
   */
  curlIncludeSecrets: boolean;
  /**
   * v0.7.9 — Dismissed lint warnings keyed by collection id. The value
   * is the list of warning indices (position within the
   * `GET /collections/{id}/lint` response) the user has dismissed for
   * that collection. Persisted so dismissals survive reload — a user
   * who's already triaged a warning shouldn't see it again on every
   * Cmd-R. Resets implicitly if the rule order changes; that's
   * acceptable because the only way the order shifts is the linter
   * itself adding/removing rules.
   */
  dismissedLintBanners: Record<string, number[]>;
  /**
   * v0.7.5 — Command palette open state. The palette is mounted at the
   * app root and listens to this flag (plus its internal mode) to render
   * the centered modal. Not persisted — opening should always start
   * fresh, never resurrect from a previous tab.
   */
  commandPaletteOpen: boolean;
  /**
   * v0.7.5 — Help overlay open state. Lists every global hotkey + its
   * description. Triggered by Cmd-/ (also discoverable via the "Open
   * help" command in the palette). Not persisted for the same reason.
   */
  helpOverlayOpen: boolean;

  toggleSidebar: () => void;
  setRequestSubTab: (t: RequestSubTab) => void;
  setResponseSubTab: (t: ResponseSubTab) => void;
  setResponseBodyFormat: (f: ResponseBodyFormat) => void;
  toggleEnvPanel: () => void;
  toggleSettingsPanel: () => void;
  /** Open the env drawer and signal it to focus the named variable's input. */
  openEnvPanelForVariable: (name: string) => void;
  isExpanded: (id: string) => boolean;
  setExpanded: (id: string, expanded: boolean) => void;
  setWorkspaceLayout: (l: WorkspaceLayout) => void;
  setEditorSortKeys: (v: boolean) => void;
  setCurlIncludeSecrets: (v: boolean) => void;
  dismissLintWarning: (collectionId: string, index: number) => void;
  isLintWarningDismissed: (collectionId: string, index: number) => boolean;
  setCommandPaletteOpen: (open: boolean) => void;
  toggleCommandPalette: () => void;
  setHelpOverlayOpen: (open: boolean) => void;
  toggleHelpOverlay: () => void;
};

export const useUiStore = create<State>()(
  persist(
    (set, get) => ({
      sidebarCollapsed: false,
      requestSubTab: 'body',
      responseSubTab: 'body',
      responseBodyFormat: 'pretty',
      envPanelOpen: false,
      envPanelFocusVariable: null,
      settingsPanelOpen: false,
      expandedTreeNodes: [],
      workspaceLayout: 'vertical',
      editorSortKeys: false,
      curlIncludeSecrets: false,
      dismissedLintBanners: {},
      commandPaletteOpen: false,
      helpOverlayOpen: false,

      toggleSidebar: () => set((s) => ({ sidebarCollapsed: !s.sidebarCollapsed })),
      setRequestSubTab: (t) => set({ requestSubTab: t }),
      setResponseSubTab: (t) => set({ responseSubTab: t }),
      setResponseBodyFormat: (f) => set({ responseBodyFormat: f }),
      toggleEnvPanel: () => set((s) => ({ envPanelOpen: !s.envPanelOpen })),
      toggleSettingsPanel: () =>
        set((s) => ({ settingsPanelOpen: !s.settingsPanelOpen })),
      openEnvPanelForVariable: (name) =>
        set({ envPanelOpen: true, envPanelFocusVariable: name }),
      setWorkspaceLayout: (l) => set({ workspaceLayout: l }),
      setEditorSortKeys: (v) => set({ editorSortKeys: v }),
      setCurlIncludeSecrets: (v) => set({ curlIncludeSecrets: v }),

      dismissLintWarning: (collectionId, index) =>
        set((s) => {
          const current = s.dismissedLintBanners[collectionId] ?? [];
          if (current.includes(index)) return {};
          return {
            dismissedLintBanners: {
              ...s.dismissedLintBanners,
              [collectionId]: [...current, index],
            },
          };
        }),
      isLintWarningDismissed: (collectionId, index) =>
        (get().dismissedLintBanners[collectionId] ?? []).includes(index),

      setCommandPaletteOpen: (open) => set({ commandPaletteOpen: open }),
      toggleCommandPalette: () =>
        set((s) => ({ commandPaletteOpen: !s.commandPaletteOpen })),
      setHelpOverlayOpen: (open) => set({ helpOverlayOpen: open }),
      toggleHelpOverlay: () =>
        set((s) => ({ helpOverlayOpen: !s.helpOverlayOpen })),

      isExpanded: (id) => get().expandedTreeNodes.includes(id),
      setExpanded: (id, expanded) =>
        set((s) => {
          const set = new Set(s.expandedTreeNodes);
          if (expanded) set.add(id);
          else set.delete(id);
          return { expandedTreeNodes: Array.from(set) };
        }),
    }),
    {
      name: 'postman-clone-ui',
      version: 1,
      // v0.7.5 — the command palette and help overlay are transient
      // session UI; persisting them would resurrect the modal on every
      // page load, which is jarring. Strip them out before write.
      partialize: (s) => {
        const { commandPaletteOpen: _a, helpOverlayOpen: _b, ...rest } = s;
        void _a;
        void _b;
        return rest;
      },
      // v0 (the original release) defaulted requestSubTab to 'params'.
      // The intended default is 'body' since that's what most users open
      // a request to look at first. One-time migration flips persisted
      // 'params' to 'body'; explicit user picks of 'headers'/'auth' are
      // preserved.
      migrate: (persisted: unknown, version: number) => {
        if (
          version < 1 &&
          persisted &&
          typeof persisted === 'object' &&
          (persisted as { requestSubTab?: string }).requestSubTab === 'params'
        ) {
          return { ...(persisted as Record<string, unknown>), requestSubTab: 'body' };
        }
        return persisted as State;
      },
    }
  )
);
