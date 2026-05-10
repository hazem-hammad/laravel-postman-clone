import { useRef, useState } from 'react';
import {
  listVarsInInput,
  renderTokens,
  tokenizeWithVariables,
  useActiveVariables,
} from '@/lib/highlight-variables';
import { useUiStore } from '@/stores/ui-store';
import { VarHoverPopover } from './var-hover-popover';

type Props = {
  value: string;
  onChange: (next: string) => void;
  placeholder?: string;
  className?: string;
  inputClassName?: string;
  /** Smaller "compact" styling for use inside table rows. */
  compact?: boolean;
  type?: 'text' | 'url';
  /**
   * Forwarded to the underlying <input>'s `onPaste`. The URL bar uses
   * this to intercept curl pastes (smart-paste); leave undefined for
   * the default browser behavior.
   */
  onPaste?: (e: React.ClipboardEvent<HTMLInputElement>) => void;
};

/**
 * Single-line text input that visually highlights `{{var}}` occurrences
 * and shows a hover popover listing each variable in the value with its
 * resolved value (or "unresolved" tag). Implementation mirrors the
 * JsonCodeArea overlay pattern: a transparent <input> stacked on top of
 * a styled <div> so the user types in plain text but sees colored vars.
 *
 * The popover is portaled to <body> with fixed positioning so it escapes
 * any ancestor with `overflow: hidden` (e.g. the rounded URL bar shell).
 */
export function VariableHighlightedInput({
  value,
  onChange,
  placeholder,
  className,
  inputClassName,
  compact = false,
  type = 'text',
  onPaste,
}: Props) {
  const vars = useActiveVariables();
  const openEnvForVariable = useUiStore((s) => s.openEnvPanelForVariable);
  const tokens = tokenizeWithVariables(value, vars);
  const inputRef = useRef<HTMLInputElement | null>(null);
  const overlayRef = useRef<HTMLDivElement | null>(null);
  const wrapperRef = useRef<HTMLDivElement | null>(null);
  const [hovering, setHovering] = useState(false);

  const inputVars = listVarsInInput(value, vars);
  const hasVars = inputVars.length > 0;

  const syncScroll = () => {
    const ta = inputRef.current;
    const ov = overlayRef.current;
    if (!ta || !ov) return;
    ov.scrollLeft = ta.scrollLeft;
  };

  const padCls = compact ? 'px-1 py-0.5' : 'px-3 py-1.5';
  const fontCls = compact ? 'text-xs' : 'text-sm font-mono';

  return (
    <div
      ref={wrapperRef}
      className={`relative ${className ?? ''}`}
      onMouseEnter={() => hasVars && setHovering(true)}
      onMouseLeave={() => setHovering(false)}
    >
      <div
        ref={overlayRef}
        aria-hidden
        className={`absolute inset-0 m-0 ${padCls} ${fontCls} whitespace-pre overflow-hidden pointer-events-none flex items-center z-20`}
        style={{ lineHeight: '1.5rem' }}
      >
        <span className="whitespace-pre">{renderTokens(tokens, openEnvForVariable)}</span>
      </div>
      <input
        ref={inputRef}
        type={type}
        value={value}
        onChange={(e) => onChange(e.target.value)}
        onScroll={syncScroll}
        onPaste={onPaste}
        placeholder={placeholder}
        spellCheck={false}
        autoComplete="off"
        className={`
          relative z-10 w-full m-0 ${padCls} ${fontCls}
          bg-transparent outline-none
          text-transparent
          selection:bg-blue-500/40
          placeholder:text-fg-subtle
          ${inputClassName ?? ''}
        `}
        style={{ lineHeight: '1.5rem', caretColor: 'var(--pc-fg)' }}
      />
      {hovering && hasVars ? (
        <VarHoverPopover anchorRef={wrapperRef} vars={inputVars} />
      ) : null}
    </div>
  );
}
