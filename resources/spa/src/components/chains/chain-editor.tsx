import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  getChain,
  runChain,
  saveChain,
  type Chain,
  type ChainStep,
  type ChainStepType,
} from '@/api/chains';

/**
 * v0.6.2 — chain editor.
 *
 * Vertical list of step cards with drag-and-drop reordering (native
 * HTML5 DnD; no third-party lib). Each card hosts an inline editor
 * sized to its `type`. The component owns the editable draft in local
 * state and only PUTs back to the server when the user clicks Save —
 * so accidental reorders or partially-typed values never get
 * persisted.
 */
export function ChainEditor({ chainId }: { chainId: string }) {
  const [chain, setChain] = useState<Chain | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [saveState, setSaveState] = useState<'idle' | 'saving' | 'saved' | 'error'>('idle');
  const [saveError, setSaveError] = useState<string | null>(null);
  const [runState, setRunState] = useState<'idle' | 'running' | 'done' | 'error'>('idle');
  const [runMessage, setRunMessage] = useState<string | null>(null);

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    getChain(chainId)
      .then((c) => {
        if (cancelled) return;
        setChain(c);
        setLoading(false);
      })
      .catch((e) => {
        if (cancelled) return;
        setError(e instanceof Error ? e.message : 'Failed to load chain');
        setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [chainId]);

  const updateStep = useCallback((index: number, patch: Partial<ChainStep>) => {
    setChain((prev) => {
      if (!prev) return prev;
      const steps = prev.steps.slice();
      steps[index] = { ...steps[index], ...patch };
      return { ...prev, steps };
    });
  }, []);

  const addStep = useCallback((type: ChainStepType) => {
    setChain((prev) => {
      if (!prev) return prev;
      return { ...prev, steps: [...prev.steps, makeBlankStep(type)] };
    });
  }, []);

  const removeStep = useCallback((index: number) => {
    setChain((prev) => {
      if (!prev) return prev;
      const steps = prev.steps.slice();
      steps.splice(index, 1);
      return { ...prev, steps };
    });
  }, []);

  const reorder = useCallback((from: number, to: number) => {
    setChain((prev) => {
      if (!prev) return prev;
      if (from === to || from < 0 || to < 0) return prev;
      const steps = prev.steps.slice();
      if (from >= steps.length || to >= steps.length) return prev;
      const [moved] = steps.splice(from, 1);
      steps.splice(to, 0, moved);
      return { ...prev, steps };
    });
  }, []);

  const handleSave = useCallback(async () => {
    if (!chain) return;
    setSaveState('saving');
    setSaveError(null);
    try {
      await saveChain(chain.id, chain);
      setSaveState('saved');
    } catch (e) {
      setSaveState('error');
      setSaveError(e instanceof Error ? e.message : 'Save failed');
    }
  }, [chain]);

  const handleRun = useCallback(async () => {
    if (!chain) return;
    setRunState('running');
    setRunMessage(null);
    try {
      const result = await runChain(chain.id);
      setRunState('done');
      setRunMessage(`${result.status} — ${result.passed}/${result.total} passed`);
    } catch (e) {
      setRunState('error');
      setRunMessage(e instanceof Error ? e.message : 'Run failed');
    }
  }, [chain]);

  if (loading) {
    return <div className="p-4 text-fg-muted">Loading chain…</div>;
  }
  if (error || !chain) {
    return (
      <div className="p-4 text-status-error" data-testid="chain-editor-error">
        {error ?? 'Chain not found'}
      </div>
    );
  }

  return (
    <div className="flex flex-col h-full overflow-hidden bg-app text-fg" data-testid="chain-editor">
      <div className="flex items-center gap-3 px-4 py-2 border-b border-line-subtle">
        <input
          type="text"
          value={chain.name}
          onChange={(e) => setChain({ ...chain, name: e.target.value })}
          className="bg-transparent text-sm font-semibold border-b border-transparent hover:border-line focus:border-accent outline-none px-1 py-0.5 min-w-[200px]"
          data-testid="chain-name-input"
        />
        <span className="text-xs text-fg-subtle">id: {chain.id}</span>
        <div className="ml-auto flex items-center gap-2">
          <button
            onClick={handleRun}
            disabled={runState === 'running'}
            className="px-3 py-1 text-xs border border-line rounded hover:bg-surface-hover disabled:opacity-50"
            data-testid="chain-run-btn"
          >
            {runState === 'running' ? 'Running…' : 'Run'}
          </button>
          <button
            onClick={handleSave}
            disabled={saveState === 'saving'}
            className="px-3 py-1 text-xs bg-accent text-accent-fg rounded hover:opacity-90 disabled:opacity-50"
            data-testid="chain-save-btn"
          >
            {saveState === 'saving' ? 'Saving…' : 'Save'}
          </button>
        </div>
      </div>

      {saveState === 'saved' ? (
        <div className="px-4 py-1 text-xs text-status-success" data-testid="chain-save-success">
          Saved.
        </div>
      ) : null}
      {saveState === 'error' && saveError ? (
        <div className="px-4 py-1 text-xs text-status-error" data-testid="chain-save-error">
          {saveError}
        </div>
      ) : null}
      {runMessage ? (
        <div
          className={`px-4 py-1 text-xs ${
            runState === 'error' ? 'text-status-error' : 'text-status-success'
          }`}
          data-testid="chain-run-status"
        >
          {runMessage}
        </div>
      ) : null}

      <div className="flex-1 overflow-y-auto p-4 space-y-2" data-testid="chain-steps">
        {chain.steps.map((step, index) => (
          <StepCard
            key={index}
            step={step}
            index={index}
            total={chain.steps.length}
            onChange={(patch) => updateStep(index, patch)}
            onRemove={() => removeStep(index)}
            onReorder={reorder}
          />
        ))}
        {chain.steps.length === 0 ? (
          <div className="text-xs text-fg-subtle">No steps yet — use the buttons below to add one.</div>
        ) : null}
      </div>

      <div className="border-t border-line-subtle px-4 py-2 flex items-center gap-2">
        <span className="text-xs text-fg-subtle">Add step:</span>
        {(['request', 'extract', 'set', 'assert', 'delay'] as ChainStepType[]).map((t) => (
          <button
            key={t}
            onClick={() => addStep(t)}
            data-testid={`chain-add-step-${t}`}
            className="px-2 py-1 text-xs border border-line rounded hover:bg-surface-hover"
          >
            + {t}
          </button>
        ))}
      </div>
    </div>
  );
}

function makeBlankStep(type: ChainStepType): ChainStep {
  switch (type) {
    case 'request':
      return { type, name: 'New request', request_id: '' };
    case 'extract':
      return { type, name: 'Extract value', jsonpath: '$.', as: '' };
    case 'set':
      return { type, name: 'Set variable', as: '', value: '' };
    case 'assert':
      return { type, name: 'Assert', matchers: [] };
    case 'delay':
      return { type, name: 'Delay', ms: 250 };
  }
}

type StepCardProps = {
  step: ChainStep;
  index: number;
  total: number;
  onChange: (patch: Partial<ChainStep>) => void;
  onRemove: () => void;
  onReorder: (from: number, to: number) => void;
};

function StepCard({ step, index, total, onChange, onRemove, onReorder }: StepCardProps) {
  const dragKey = useMemo(() => `chain-step-${index}`, [index]);

  return (
    <div
      data-testid="chain-step-card"
      data-step-type={step.type}
      data-step-index={index}
      draggable
      onDragStart={(e) => {
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/x-chain-step-index', String(index));
        e.dataTransfer.setData('text/plain', dragKey);
      }}
      onDragOver={(e) => {
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
      }}
      onDrop={(e) => {
        e.preventDefault();
        const raw = e.dataTransfer.getData('text/x-chain-step-index');
        const from = Number.parseInt(raw, 10);
        if (Number.isNaN(from)) return;
        onReorder(from, index);
      }}
      className="border border-line-subtle rounded bg-surface px-3 py-2"
    >
      <div className="flex items-center gap-2 mb-2">
        <span
          className="cursor-grab text-fg-subtle text-xs select-none"
          aria-label="Drag handle"
          data-testid="chain-step-drag-handle"
        >
          ⋮⋮
        </span>
        <span className="text-[10px] font-bold uppercase tracking-wider text-fg-muted px-1.5 py-0.5 bg-surface-hover rounded">
          {step.type}
        </span>
        <input
          type="text"
          value={step.name}
          onChange={(e) => onChange({ name: e.target.value })}
          className="flex-1 bg-transparent text-sm border-b border-transparent hover:border-line focus:border-accent outline-none px-1 py-0.5"
          data-testid="chain-step-name-input"
        />
        <span className="text-xs text-fg-subtle">
          {index + 1} / {total}
        </span>
        <button
          onClick={onRemove}
          data-testid="chain-step-remove"
          className="text-xs text-status-error hover:underline"
        >
          remove
        </button>
      </div>
      <StepBody step={step} onChange={onChange} />
    </div>
  );
}

function StepBody({ step, onChange }: { step: ChainStep; onChange: (patch: Partial<ChainStep>) => void }) {
  switch (step.type) {
    case 'request':
      return (
        <div className="grid grid-cols-2 gap-2">
          <Field label="Request id">
            <input
              type="text"
              value={asString(step.request_id)}
              onChange={(e) => onChange({ request_id: e.target.value })}
              placeholder="orders-list"
              className="w-full bg-app border border-line rounded px-2 py-1 text-sm"
              data-testid="chain-step-request-id"
            />
          </Field>
          <Field label="Capture response as (optional)">
            <input
              type="text"
              value={asString(step.capture_response_as)}
              onChange={(e) =>
                onChange({ capture_response_as: e.target.value || undefined })
              }
              placeholder="last_order"
              className="w-full bg-app border border-line rounded px-2 py-1 text-sm"
            />
          </Field>
        </div>
      );
    case 'extract':
      return (
        <div className="grid grid-cols-2 gap-2">
          <Field label="JSONPath">
            <input
              type="text"
              value={asString(step.jsonpath)}
              onChange={(e) => onChange({ jsonpath: e.target.value })}
              placeholder="$.data.token"
              className="w-full bg-app border border-line rounded px-2 py-1 text-sm font-mono"
              data-testid="chain-step-jsonpath"
            />
          </Field>
          <Field label="Save as">
            <input
              type="text"
              value={asString(step.as)}
              onChange={(e) => onChange({ as: e.target.value })}
              placeholder="access_token"
              className="w-full bg-app border border-line rounded px-2 py-1 text-sm"
              data-testid="chain-step-as"
            />
          </Field>
        </div>
      );
    case 'set':
      return (
        <div className="grid grid-cols-3 gap-2">
          <Field label="Name">
            <input
              type="text"
              value={asString(step.as)}
              onChange={(e) => onChange({ as: e.target.value })}
              className="w-full bg-app border border-line rounded px-2 py-1 text-sm"
              data-testid="chain-step-set-name"
            />
          </Field>
          <Field label="Value (literal)">
            <input
              type="text"
              value={step.value === undefined ? '' : String(step.value)}
              onChange={(e) => onChange({ value: e.target.value, ref: undefined })}
              className="w-full bg-app border border-line rounded px-2 py-1 text-sm"
              data-testid="chain-step-set-value"
            />
          </Field>
          <Field label="Or $ref">
            <input
              type="text"
              value={asString(step.ref)}
              onChange={(e) => onChange({ ref: e.target.value, value: undefined })}
              placeholder="$.scope.access_token"
              className="w-full bg-app border border-line rounded px-2 py-1 text-sm font-mono"
            />
          </Field>
        </div>
      );
    case 'assert':
      return (
        <Field label="Matchers (JSON; reuse the v0.3 Tests editor shape)">
          <textarea
            value={JSON.stringify(step.matchers ?? [], null, 2)}
            onChange={(e) => {
              try {
                const next = JSON.parse(e.target.value);
                onChange({ matchers: Array.isArray(next) ? next : [] });
              } catch {
                // Ignore parse errors mid-typing; the textarea keeps the
                // user's text via its own DOM state until they fix it.
              }
            }}
            rows={4}
            className="w-full bg-app border border-line rounded px-2 py-1 text-xs font-mono"
            data-testid="chain-step-matchers"
          />
        </Field>
      );
    case 'delay':
      return (
        <Field label="Milliseconds (1 – 60000)">
          <input
            type="number"
            min={1}
            max={60000}
            value={typeof step.ms === 'number' ? step.ms : 0}
            onChange={(e) => onChange({ ms: Number.parseInt(e.target.value, 10) || 0 })}
            className="w-32 bg-app border border-line rounded px-2 py-1 text-sm"
            data-testid="chain-step-delay-ms"
          />
        </Field>
      );
    default:
      return null;
  }
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <label className="block">
      <span className="block text-[10px] uppercase tracking-wider text-fg-subtle mb-1">{label}</span>
      {children}
    </label>
  );
}

function asString(v: unknown): string {
  return typeof v === 'string' ? v : '';
}
