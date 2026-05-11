import { create } from 'zustand';
import { persist, createJSONStorage } from 'zustand/middleware';
import type { Assertion, AuthScheme, KeyValue, RunResult } from '@/api/types';
import type { RequestSubTab } from '@/stores/ui-store';

export type Tab = {
  id: string;
  collectionId: string | null;
  requestId: string | null;
  // v0.4.2 — non-null marks a "run report" tab. The workspace renders
  // `<RunReport sessionId={...} />` instead of the request editor when
  // this is set; `requestId`/`url`/etc. are left as empty strings for
  // the run-report variant.
  runSessionId?: number | null;
  name: string;
  method: string;
  url: string;
  headers: KeyValue[];
  params: KeyValue[];
  bodyMode: string | null;
  body: unknown;
  // Auth scheme for this tab. Persisted via the regular tab store so a
  // mid-session reload keeps the user's tagged-union form state. `null`
  // (no auth tab edit yet) and `{ type: 'none' }` (user explicitly chose
  // no auth) both render as the no-auth state but are kept distinct so
  // we don't accidentally serialise unedited tabs as `type: 'none'`.
  auth: AuthScheme | null;
  // Declarative assertions evaluated server-side after the request runs.
  // Edited in the Tests sub-tab; sent on every run; outcomes come back
  // attached to lastResult.evaluation.
  assertions: Assertion[];
  // Per-tab sub-tab state (Postman matches this — each tab remembers its
  // own active sub-tab independently). Defaults to 'body' on open.
  subTab: RequestSubTab;
  lastResult: RunResult | null;
  /**
   * v0.7.3 — the Run row id for the last completed run on this tab.
   * Needed by the response-body viewer's streamed-body paginator to
   * call `GET /api/runs/{id}/body`. Optional so the many existing test
   * fixtures that build a `Tab` literal don't have to be updated; the
   * paginator treats `null` / `undefined` identically.
   */
  lastRunId?: number | null;
  sending: boolean;
  dirty: boolean;
};

// `auth` and `assertions` are omitted here so the many existing call sites
// (collection tree, history list, deep links, dogfood comments) don't
// have to thread defaults through. New tabs always start at no-auth /
// no-assertions; the auth-editor and tests-editor are the only producers
// that flip them.
type OpenInput = Omit<Tab, 'id' | 'subTab' | 'auth' | 'assertions' | 'lastResult' | 'lastRunId' | 'sending' | 'dirty'>;

type State = {
  tabs: Tab[];
  activeId: string | null;
  /**
   * Short-lived suppression set, keyed by `${collectionId}::${requestId}`.
   * Populated when the user closes a tab so the URL → store sync doesn't
   * resurrect it from stale `useParams()` values during the brief window
   * before react-router commits the navigate('/'). Each entry self-clears
   * after a tick.
   */
  recentlyClosedKeys: string[];
  openRequestTab: (input: OpenInput) => void;
  openRunReportTab: (input: { runSessionId: number; name: string }) => void;
  closeTab: (id: string) => void;
  updateTab: (id: string, patch: Partial<Tab>) => void;
  setActive: (id: string) => void;
  setSubTab: (id: string, subTab: Tab['subTab']) => void;
  setSending: (id: string, sending: boolean) => void;
  setResult: (id: string, result: RunResult, runId?: number | null) => void;
  markClean: (id: string) => void;
};

let nextId = 1;
const newId = () => `tab-${nextId++}`;

export const useTabsStore = create<State>()(
  persist(
    (set, get) => ({
      tabs: [],
      activeId: null,
      recentlyClosedKeys: [],

      openRequestTab(input) {
        const key =
          input.collectionId && input.requestId
            ? `${input.collectionId}::${input.requestId}`
            : null;
        // If the user just closed this tab in the same tick, treat the
        // open request as a no-op so a stale URL → store re-fire can't
        // resurrect it. The suppression entry self-clears below, so a
        // genuine intentional re-open (sidebar click) on the next tick
        // succeeds normally.
        if (key && get().recentlyClosedKeys.includes(key)) return;

        const existing = get().tabs.find(
          (t) => t.collectionId === input.collectionId && t.requestId === input.requestId && t.collectionId !== null,
        );
        if (existing) {
          set({ activeId: existing.id });
          return;
        }
        const id = newId();
        set({
          tabs: [
            ...get().tabs,
            { ...input, id, runSessionId: null, auth: null, assertions: [], subTab: 'body', lastResult: null, lastRunId: null, sending: false, dirty: false },
          ],
          activeId: id,
        });
      },

      openRunReportTab(input) {
        // Reuse an existing report tab for the same session if open —
        // matches the request-tab dedupe behavior so re-clicking the
        // sidebar entry just refocuses.
        const existing = get().tabs.find((t) => t.runSessionId === input.runSessionId);
        if (existing) {
          set({ activeId: existing.id });
          return;
        }
        const id = newId();
        set({
          tabs: [
            ...get().tabs,
            {
              id,
              collectionId: null,
              requestId: null,
              runSessionId: input.runSessionId,
              name: input.name,
              method: 'RUN',
              url: '',
              headers: [],
              params: [],
              bodyMode: null,
              body: null,
              auth: null,
              assertions: [],
              subTab: 'body',
              lastResult: null,
              lastRunId: null,
              sending: false,
              dirty: false,
            },
          ],
          activeId: id,
        });
      },

      closeTab(id) {
        const { tabs, activeId } = get();
        const closed = tabs.find((t) => t.id === id);
        const remaining = tabs.filter((t) => t.id !== id);
        let nextActive = activeId;
        if (activeId === id) {
          nextActive = remaining[remaining.length - 1]?.id ?? null;
        }

        const key =
          closed && closed.collectionId && closed.requestId
            ? `${closed.collectionId}::${closed.requestId}`
            : null;

        set({
          tabs: remaining,
          activeId: nextActive,
          recentlyClosedKeys: key
            ? [...get().recentlyClosedKeys, key]
            : get().recentlyClosedKeys,
        });

        if (key) {
          // Clear the suppression after a tick so subsequent intentional
          // opens (sidebar click, deep link paste) work as expected.
          setTimeout(() => {
            set({
              recentlyClosedKeys: get().recentlyClosedKeys.filter((k) => k !== key),
            });
          }, 0);
        }
      },

      updateTab(id, patch) {
        set({
          tabs: get().tabs.map((t) => (t.id === id ? { ...t, ...patch, dirty: true } : t)),
        });
      },

      setActive(id) {
        set({ activeId: id });
      },

      setSubTab(id, subTab) {
        // Sub-tab switches are UI navigation, not user edits — don't dirty.
        set({
          tabs: get().tabs.map((t) => (t.id === id ? { ...t, subTab } : t)),
        });
      },

      setSending(id, sending) {
        set({
          tabs: get().tabs.map((t) => (t.id === id ? { ...t, sending } : t)),
        });
      },

      setResult(id, result, runId) {
        set({
          tabs: get().tabs.map((t) =>
            t.id === id
              ? {
                  ...t,
                  lastResult: result,
                  // `runId === undefined` means the caller didn't supply
                  // one (e.g. local error-path setResult in workspace.tsx);
                  // keep whatever was there. An explicit `null` clears it.
                  lastRunId: runId === undefined ? t.lastRunId : runId,
                  sending: false,
                }
              : t,
          ),
        });
      },

      markClean(id) {
        set({
          tabs: get().tabs.map((t) => (t.id === id ? { ...t, dirty: false } : t)),
        });
      },
    }),
    {
      name: 'postman-clone-tabs',
      version: 5,
      storage: createJSONStorage(() => localStorage),
      // Don't persist transient runtime state — only what's needed to
      // restore the workspace shape. lastResult is too big and sending
      // would get stuck if persisted mid-flight.
      partialize: (s) => ({
        tabs: s.tabs.map((t) => ({ ...t, lastResult: null, lastRunId: null, sending: false })),
        activeId: s.activeId,
        // Never persist the suppression list — it's purely an in-memory
        // race-prevention guard scoped to a single click.
        recentlyClosedKeys: [],
      }),
      // v0 → v1: tabs gained per-tab subTab. Default existing tabs to
      // 'body' so they don't crash on rehydrate with subTab=undefined.
      // v1 → v2: tabs gained `auth`. Default existing tabs to null so the
      // editor renders the no-auth state for any pre-existing tab.
      // v2 → v3: tabs gained `assertions`. Default to [] so pre-existing
      // tabs render an empty Tests sub-tab rather than crashing on .map().
      migrate: (persisted: unknown, version: number) => {
        if (
          persisted &&
          typeof persisted === 'object' &&
          Array.isArray((persisted as { tabs?: unknown }).tabs)
        ) {
          const p = persisted as { tabs: Array<Record<string, unknown>>; activeId: string | null };
          let tabs = p.tabs;
          if (version < 1) {
            tabs = tabs.map((t) => ({ ...t, subTab: t.subTab ?? 'body' }));
          }
          if (version < 2) {
            tabs = tabs.map((t) => ({ ...t, auth: t.auth ?? null }));
          }
          if (version < 3) {
            tabs = tabs.map((t) => ({ ...t, assertions: Array.isArray(t.assertions) ? t.assertions : [] }));
          }
          // v3 → v4: tabs gained `runSessionId` for the v0.4.2 run-report
          // tab type. Default existing tabs to null so the workspace
          // renders the regular request editor for any pre-existing tab.
          if (version < 4) {
            tabs = tabs.map((t) => ({ ...t, runSessionId: t.runSessionId ?? null }));
          }
          // v4 → v5: tabs gained `lastRunId` (v0.7.3 streamed-body
          // viewer). Default to null — rehydrated tabs have no live run
          // yet anyway, so this only matters once the user re-sends.
          if (version < 5) {
            tabs = tabs.map((t) => ({ ...t, lastRunId: t.lastRunId ?? null }));
          }
          return { ...p, tabs };
        }
        return persisted as State;
      },
      onRehydrateStorage: () => (state) => {
        if (!state) return;
        // If the persisted activeId points to a tab that no longer exists,
        // promote the last surviving tab — otherwise the workspace would
        // mount in the "tabs visible but EmptyState shown" inconsistent
        // state until the user clicks a tab manually.
        if (
          state.activeId &&
          !state.tabs.find((t) => t.id === state.activeId)
        ) {
          state.activeId = state.tabs[state.tabs.length - 1]?.id ?? null;
        }
      },
    }
  )
);
