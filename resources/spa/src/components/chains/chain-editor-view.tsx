import { useEffect } from 'react';
import { useParams } from 'react-router-dom';
import { TopBar } from '@/components/top-bar';
import { Sidebar } from '@/components/sidebar/sidebar';
import { StatusFooter } from '@/components/status-footer';
import { ChainEditor } from './chain-editor';
import { useChainsStore } from '@/stores/chains-store';

/**
 * v0.6.2 — page-level wrapper around `<ChainEditor>` rendered by the
 * `/chains/:id` route. Mirrors the App.tsx layout (TopBar + Sidebar +
 * content + StatusFooter) so deep-linking into a chain doesn't lose the
 * surrounding chrome.
 */
export function ChainEditorView() {
  const { id } = useParams<{ id: string }>();
  const setActive = useChainsStore((s) => s.setActive);
  const refresh = useChainsStore((s) => s.refresh);

  useEffect(() => {
    setActive(id ?? null);
    void refresh();
    return () => setActive(null);
  }, [id, setActive, refresh]);

  return (
    <div className="h-full flex flex-col bg-app text-fg">
      <TopBar />
      <div className="flex-1 flex overflow-hidden">
        <Sidebar />
        <div className="flex-1 overflow-hidden">
          {id ? <ChainEditor chainId={id} /> : <div className="p-4">No chain id</div>}
        </div>
      </div>
      <StatusFooter />
    </div>
  );
}
