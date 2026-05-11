import { create } from 'zustand';
import { listChains, type ChainListEntry } from '@/api/chains';

/**
 * v0.6.2 — sidebar-driven store for the chain editor. Holds the listing
 * (refreshed on demand) plus the currently-focused chain id so the
 * sidebar can highlight the active row when the user is editing.
 *
 * The editor itself fetches the full chain document via `getChain(id)`
 * and owns its draft state — we don't cache the per-chain doc here
 * because keeping a single source of truth for in-flight edits is
 * simpler than reconciling a global cache with the editor's local
 * dirty buffer.
 */

type State = {
  chains: ChainListEntry[];
  activeChainId: string | null;
  loading: boolean;
  error: string | null;
  refresh: () => Promise<void>;
  setActive: (id: string | null) => void;
};

export const useChainsStore = create<State>((set) => ({
  chains: [],
  activeChainId: null,
  loading: false,
  error: null,

  async refresh() {
    set({ loading: true, error: null });
    try {
      const chains = await listChains();
      set({ chains, loading: false });
    } catch (e) {
      set({
        loading: false,
        error: e instanceof Error ? e.message : 'Failed to load chains',
      });
    }
  },

  setActive(id) {
    set({ activeChainId: id });
  },
}));
