import { create } from 'zustand';
import type { EnvironmentDetail, EnvironmentVariable } from '@/api/types';
import { listEnvironments } from '@/api/environments';
import { setEnvOverride, clearEnvOverride } from '@/api/env-overrides';

type State = {
  environments: EnvironmentDetail[];
  activeId: string | null;
  // Session-local overrides written by the `extract` assertion matcher.
  // Layered on top of env config + persisted overrides during {{var}}
  // substitution. Intentionally never persisted: a page reload wipes them
  // so chained values don't outlive their request lineage.
  transientOverrides: Record<string, string>;
  refresh: () => Promise<void>;
  setActive: (id: string | null) => void;
  setOverride: (envId: string, name: string, value: string) => Promise<void>;
  clearOverride: (envId: string, name: string) => Promise<void>;
  setExtracted: (next: Record<string, unknown>) => void;
  clearTransientOverride: (name: string) => void;
  clearTransientOverrides: () => void;
};

export const useEnvironmentsStore = create<State>((set, get) => ({
  environments: [],
  activeId: null,
  transientOverrides: {},

  async refresh() {
    const environments = await listEnvironments();
    set({ environments });
  },

  setActive(id) {
    set({ activeId: id });
  },

  async setOverride(envId, name, value) {
    const { variable } = await setEnvOverride(envId, name, value);
    const typed: EnvironmentVariable = {
      name: variable.name,
      value: variable.value,
      is_secret: variable.is_secret,
      source: (variable.source as EnvironmentVariable['source']) ?? 'override',
    };
    set({
      environments: get().environments.map((e) =>
        e.id !== envId ? e : { ...e, variables: replaceVar(e.variables, typed) }
      ),
    });
  },

  async clearOverride(envId, name) {
    await clearEnvOverride(envId, name);
    await get().refresh();
  },

  setExtracted(next) {
    set((s) => {
      const stringified: Record<string, string> = { ...s.transientOverrides };
      for (const [k, v] of Object.entries(next)) {
        // Coerce non-string values so the substitution layer (which works on
        // strings) can interpolate them. Objects/arrays go through JSON; the
        // rest go through String() — that gives numbers and booleans their
        // expected human form ("42", "true").
        if (v === null || v === undefined) continue;
        stringified[k] = typeof v === 'object' ? JSON.stringify(v) : String(v);
      }
      return { transientOverrides: stringified };
    });
  },

  clearTransientOverride(name) {
    set((s) => {
      const next = { ...s.transientOverrides };
      delete next[name];
      return { transientOverrides: next };
    });
  },

  clearTransientOverrides() {
    set({ transientOverrides: {} });
  },
}));

function replaceVar(rows: EnvironmentVariable[], replacement: EnvironmentVariable): EnvironmentVariable[] {
  const idx = rows.findIndex((r) => r.name === replacement.name);
  if (idx === -1) return [...rows, replacement];
  const next = rows.slice();
  next[idx] = replacement;
  return next;
}
