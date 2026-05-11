import { useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { useChainsStore } from '@/stores/chains-store';

/**
 * v0.6.2 — sidebar "Chains" section. Lists chains discovered server-side
 * via `GET /api/chains`. Clicking a row navigates to `/chains/:id`,
 * which mounts `<ChainEditorView />` and lets the user reorder steps
 * and save.
 */
export function ChainsList() {
  const chains = useChainsStore((s) => s.chains);
  const loading = useChainsStore((s) => s.loading);
  const error = useChainsStore((s) => s.error);
  const refresh = useChainsStore((s) => s.refresh);
  const activeId = useChainsStore((s) => s.activeChainId);
  const navigate = useNavigate();

  useEffect(() => {
    void refresh();
  }, [refresh]);

  if (loading && chains.length === 0) {
    return <div className="text-xs text-fg-subtle px-3 py-1">Loading chains…</div>;
  }

  if (error && chains.length === 0) {
    return (
      <div className="text-xs text-status-error px-3 py-1" data-testid="chains-list-error">
        {error}
      </div>
    );
  }

  if (chains.length === 0) {
    return <div className="text-xs text-fg-subtle px-3 py-1">No chains configured.</div>;
  }

  return (
    <ul data-testid="chains-list">
      {chains.map((c) => {
        const isActive = c.id === activeId;
        return (
          <li key={c.id}>
            <button
              onClick={() => navigate(`/chains/${c.id}`)}
              data-testid="chains-list-item"
              data-chain-id={c.id}
              className={`w-full text-left px-3 py-1.5 text-sm flex items-center gap-2 hover:bg-surface-hover ${
                isActive ? 'bg-surface-hover text-fg' : 'text-fg'
              }`}
            >
              <span className="truncate flex-1">{c.name}</span>
              <span className="text-[10px] text-fg-subtle">{c.step_count} step{c.step_count === 1 ? '' : 's'}</span>
            </button>
          </li>
        );
      })}
    </ul>
  );
}
