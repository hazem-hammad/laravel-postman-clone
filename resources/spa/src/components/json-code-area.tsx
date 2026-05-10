import { useEffect, useRef, useState } from 'react';
import { highlightJsonWithVariables } from '@/lib/highlight-json';
import { listVarsInInput, useActiveVariables } from '@/lib/highlight-variables';
import { useUiStore } from '@/stores/ui-store';
import { VarHoverPopover } from './var-hover-popover';

type Props = {
  value: string;
  onChange: (next: string) => void;
  placeholder?: string;
  className?: string;
  style?: React.CSSProperties;
};

/**
 * Editable code area with JSON syntax highlighting.
 *
 * Implementation: a transparent <textarea> stacked exactly on top of a
 * colored <pre>. The user types in the textarea (gets all native input
 * handling — caret, selection, IME, undo, copy/paste); they see the
 * colors from the pre underneath. Both share the same font, size,
 * line-height, padding, and box so cursor position lines up exactly.
 *
 * Hover affordance: because the <pre> overlay is `pointer-events-none`
 * (the textarea has to catch every mouse event for native input handling),
 * per-token hover isn't structurally possible here. Instead we mirror
 * `VariableHighlightedInput`: a wrapper-level hover popover that lists
 * every `{{var}}` in the value with its resolution state. The user gets
 * the same affordance as the URL/header/param fields.
 */
export function JsonCodeArea({ value, onChange, placeholder, className, style }: Props) {
  const taRef = useRef<HTMLTextAreaElement | null>(null);
  const preRef = useRef<HTMLPreElement | null>(null);
  const wrapperRef = useRef<HTMLDivElement | null>(null);
  const vars = useActiveVariables();
  const openEnvForVariable = useUiStore((s) => s.openEnvPanelForVariable);
  const [hovering, setHovering] = useState(false);

  const inputVars = listVarsInInput(value, vars);
  const hasVars = inputVars.length > 0;

  // Keep the highlight layer's scroll in sync with the textarea so colors
  // don't lag when content overflows.
  useEffect(() => {
    const ta = taRef.current;
    const pre = preRef.current;
    if (!ta || !pre) return;
    const sync = () => {
      pre.scrollTop = ta.scrollTop;
      pre.scrollLeft = ta.scrollLeft;
    };
    ta.addEventListener('scroll', sync);
    return () => ta.removeEventListener('scroll', sync);
  }, []);

  // Indent on Tab inside the textarea so JSON editing stays comfortable.
  const handleKeyDown = (e: React.KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === 'Tab') {
      e.preventDefault();
      const ta = e.currentTarget;
      const start = ta.selectionStart;
      const end = ta.selectionEnd;
      const next = value.substring(0, start) + '  ' + value.substring(end);
      onChange(next);
      // restore caret position after insertion
      requestAnimationFrame(() => {
        ta.selectionStart = ta.selectionEnd = start + 2;
      });
    }
  };

  return (
    <div
      ref={wrapperRef}
      className={`relative ${className ?? ''}`}
      style={style}
      onMouseEnter={() => hasVars && setHovering(true)}
      onMouseLeave={() => setHovering(false)}
    >
      <pre
        ref={preRef}
        aria-hidden
        className="absolute inset-0 m-0 p-2 font-mono text-sm leading-6 whitespace-pre overflow-auto pointer-events-none z-20"
      >
        {highlightJsonWithVariables(value, vars, openEnvForVariable)}
        {/* Trailing newline so caret on the last line stays visible. */}
        {'\n'}
      </pre>
      <textarea
        ref={taRef}
        value={value}
        onChange={(e) => onChange(e.target.value)}
        onKeyDown={handleKeyDown}
        placeholder={placeholder}
        spellCheck={false}
        className="
          relative z-10 w-full h-full m-0 p-2 font-mono text-sm leading-6
          bg-transparent border-0 outline-none resize-none
          text-transparent
          selection:bg-blue-500/40
          placeholder:text-fg-subtle
        "
        style={{ caretColor: 'var(--pc-fg)' }}
      />
      {hovering && hasVars ? (
        <VarHoverPopover anchorRef={wrapperRef} vars={inputVars} />
      ) : null}
    </div>
  );
}
