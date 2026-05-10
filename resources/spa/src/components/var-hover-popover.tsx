import { useEffect, useLayoutEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { variableTokenStyle, type listVarsInInput } from '@/lib/highlight-variables';
import { useUiStore } from '@/stores/ui-store';

/**
 * Wrapper-level hover popover that lists every `{{var}}` occurring in a
 * field along with its resolution state (resolved value, masked secret,
 * or "unresolved").
 *
 * Portaled to <body> with fixed positioning so it escapes any ancestor
 * with `overflow: hidden` (e.g. the rounded URL bar shell, or the body
 * editor's clipped textarea overlay).
 *
 * Shared by both `VariableHighlightedInput` (single-line URL/header/param
 * fields) and `JsonCodeArea` (multi-line body editor) so the two surfaces
 * give the user the exact same affordance.
 */
export function VarHoverPopover({
  anchorRef,
  vars,
}: {
  anchorRef: React.RefObject<HTMLDivElement | null>;
  vars: ReturnType<typeof listVarsInInput>;
}) {
  const [pos, setPos] = useState<{ top: number; left: number } | null>(null);
  const openEnvForVariable = useUiStore((s) => s.openEnvPanelForVariable);

  useLayoutEffect(() => {
    const node = anchorRef.current;
    if (!node) return;
    const r = node.getBoundingClientRect();
    setPos({ top: r.bottom + 4, left: r.left });
  }, [anchorRef]);

  // Keep the popover anchored when the user scrolls or resizes mid-hover.
  useEffect(() => {
    const update = () => {
      const node = anchorRef.current;
      if (!node) return;
      const r = node.getBoundingClientRect();
      setPos({ top: r.bottom + 4, left: r.left });
    };
    window.addEventListener('scroll', update, true);
    window.addEventListener('resize', update);
    return () => {
      window.removeEventListener('scroll', update, true);
      window.removeEventListener('resize', update);
    };
  }, [anchorRef]);

  if (!pos) return null;

  return createPortal(
    <div
      className="fixed z-50 bg-surface border border-line rounded-md shadow-lg p-2 min-w-[16rem] max-w-md text-xs"
      style={{ top: pos.top, left: pos.left }}
      role="tooltip"
    >
      <div className="text-fg-subtle mb-1 text-[10px] uppercase tracking-wide font-semibold">
        Variables in this field
      </div>
      <ul className="flex flex-col gap-1">
        {vars.map((v) => {
          if (v.type !== 'var') return null;
          return (
            <li key={v.name}>
              <button
                type="button"
                onClick={() => openEnvForVariable(v.name)}
                className="w-full flex items-baseline gap-2 text-left rounded px-1 py-0.5 hover:bg-surface-hover focus:outline-none focus:bg-surface-hover"
                title="Edit this variable in the env drawer"
              >
                <code className="font-mono text-fg">{`{{${v.name}}}`}</code>
                <span className="text-fg-subtle">→</span>
                {v.resolved ? (
                  <span style={variableTokenStyle(v, { background: false })}>
                    {v.isSecret ? '••••••' : v.value || <span className="italic text-fg-subtle">(empty)</span>}
                  </span>
                ) : (
                  <span style={variableTokenStyle(v, { background: false })}>unresolved</span>
                )}
              </button>
            </li>
          );
        })}
      </ul>
    </div>,
    document.body,
  );
}
