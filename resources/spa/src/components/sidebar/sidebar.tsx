import { useState } from 'react';
import { CollectionTree } from './collection-tree';
import { HistoryList } from './history-list';
import { RunsList } from './runs-list';
import { ChainsList } from './chains-list';
import { CollectionIssuesDialog } from '../comments/collection-issues-dialog';
import { BundleImportDialog } from '../runs/bundle-import-dialog';

export function Sidebar() {
  const [issuesFor, setIssuesFor] = useState<string | null>(null);
  // v0.5.5 — opening this dialog kicks off the run-bundle import flow.
  // It lives at the sidebar root (not inside History) because the
  // resulting collection lands in the Collections tree above too.
  const [importingBundle, setImportingBundle] = useState(false);

  return (
    <aside className="w-72 border-r border-line-subtle bg-surface flex flex-col h-full overflow-hidden text-fg">
      <div className="flex-1 overflow-y-auto py-1">
        <Section title="Collections" defaultOpen>
          <CollectionTree onShowIssues={setIssuesFor} />
        </Section>
        <Section title="Chains">
          <ChainsList />
        </Section>
        <Section title="Runs">
          <RunsList />
        </Section>
        <Section title="History" defaultOpen>
          <HistoryList />
        </Section>
      </div>
      <div className="border-t border-line-subtle p-2">
        <button
          type="button"
          onClick={() => setImportingBundle(true)}
          className="w-full px-3 py-1.5 text-xs border border-line rounded hover:bg-surface-hover text-fg"
          data-testid="sidebar-import-bundle"
          title="Import a run bundle .json shared by a teammate"
        >
          Import bundle…
        </button>
      </div>
      {issuesFor ? (
        <CollectionIssuesDialog
          collectionId={issuesFor}
          onClose={() => setIssuesFor(null)}
        />
      ) : null}
      {importingBundle ? (
        <BundleImportDialog onClose={() => setImportingBundle(false)} />
      ) : null}
    </aside>
  );
}

function Section({
  title,
  defaultOpen,
  children,
}: {
  title: string;
  defaultOpen?: boolean;
  children: React.ReactNode;
}) {
  const [open, setOpen] = useState(defaultOpen ?? true);
  return (
    <section className="select-none">
      <button
        onClick={() => setOpen((v) => !v)}
        className="w-full flex items-center gap-1.5 px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-fg-subtle hover:text-fg-muted"
      >
        <Chevron open={open} />
        {title}
      </button>
      {open ? <div className="pb-1">{children}</div> : null}
    </section>
  );
}

function Chevron({ open }: { open: boolean }) {
  return (
    <svg
      viewBox="0 0 16 16"
      width="10"
      height="10"
      aria-hidden
      className={`text-fg-subtle transition-transform ${open ? 'rotate-90' : ''}`}
    >
      <path fill="currentColor" d="M6 12V4l5 4z" />
    </svg>
  );
}
