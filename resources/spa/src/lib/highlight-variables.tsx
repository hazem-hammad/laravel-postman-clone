import type { CSSProperties, ReactNode } from 'react';
import { useEnvironmentsStore } from '@/stores/environments-store';

const VAR_RE = /\{\{\s*([a-zA-Z0-9_.\-]+)\s*\}\}/g;

/**
 * Resolved → green, secret → blue, unresolved → red. Single source of truth
 * for the variable palette so the body editor, the JSON renderer, and the
 * hover popover all stay in lockstep.
 *
 * `background: false` opts out of the chip background — the popover lists
 * variables as text-only colored entries and would look noisy with chips.
 */
export function variableTokenStyle(
  token: { resolved: boolean; isSecret: boolean },
  opts?: { background?: boolean },
): CSSProperties {
  const withBg = opts?.background !== false;
  if (!token.resolved) {
    return withBg
      ? { color: 'var(--pc-var-missing-fg)', background: 'var(--pc-var-missing-bg)' }
      : { color: 'var(--pc-var-missing-fg)' };
  }
  if (token.isSecret) {
    return withBg
      ? { color: 'var(--pc-var-secret-fg)', background: 'var(--pc-var-secret-bg)' }
      : { color: 'var(--pc-var-secret-fg)' };
  }
  return withBg
    ? { color: 'var(--pc-var-resolved-fg)', background: 'var(--pc-var-resolved-bg)' }
    : { color: 'var(--pc-var-resolved-fg)' };
}

export type VarToken =
  | { type: 'text'; text: string }
  | { type: 'var'; text: string; name: string; resolved: boolean; value: string; isSecret: boolean };

export type VarMap = Map<string, { value: string; isSecret: boolean; source: string }>;

/**
 * Read the active environment's variables as a flat map. Falls back to an
 * empty map when no environment is active. Used by VariableHighlightedInput
 * to colorize {{var}} occurrences and to populate the hover popover.
 */
export function useActiveVariables(): VarMap {
  const environments = useEnvironmentsStore((s) => s.environments);
  const activeId = useEnvironmentsStore((s) => s.activeId);
  const transient = useEnvironmentsStore((s) => s.transientOverrides);
  const env = environments.find((e) => e.id === activeId);
  const map: VarMap = new Map();
  if (env) {
    for (const v of env.variables) {
      map.set(v.name, { value: v.value, isSecret: v.is_secret, source: v.source });
    }
  }
  // Session-local extractions win over both collection and override layers.
  // They are never persisted, so this layer evaporates on reload.
  for (const [name, value] of Object.entries(transient)) {
    map.set(name, { value, isSecret: false, source: 'extracted' });
  }
  return map;
}

export function tokenizeWithVariables(input: string, vars: VarMap): VarToken[] {
  const tokens: VarToken[] = [];
  let last = 0;
  let m: RegExpExecArray | null;
  VAR_RE.lastIndex = 0;
  while ((m = VAR_RE.exec(input)) !== null) {
    if (m.index > last) {
      tokens.push({ type: 'text', text: input.slice(last, m.index) });
    }
    const name = m[1];
    const hit = vars.get(name);
    tokens.push({
      type: 'var',
      text: m[0],
      name,
      resolved: !!hit,
      value: hit?.value ?? '',
      isSecret: !!hit?.isSecret,
    });
    last = VAR_RE.lastIndex;
  }
  if (last < input.length) {
    tokens.push({ type: 'text', text: input.slice(last) });
  }
  return tokens;
}

/**
 * Render a tokenized string as React fragments. Vars get a colored class:
 *   - resolved → emerald (green)
 *   - unresolved → red
 *   - secret-resolved → blue (still resolved, but value is masked)
 *
 * When `onClick` is supplied, each variable span becomes a keyboard-navigable
 * button (role=button, tabIndex=0, Enter/Space activation) and opts into
 * pointer events via `pointer-events-auto` so it can capture clicks even
 * when its parent overlay sits behind a `pointer-events-none` lid (the body
 * editor's `<pre>` overlay is the canonical case).
 */
export function renderTokens(
  tokens: VarToken[],
  onClick?: (name: string) => void,
): ReactNode {
  return tokens.map((t, i) => {
    if (t.type === 'text') {
      return <span key={i} className="text-fg">{t.text}</span>;
    }
    const interactive = onClick !== undefined;
    return (
      <span
        key={i}
        className={
          interactive
            ? 'rounded px-0.5 cursor-pointer pointer-events-auto hover:underline'
            : 'rounded px-0.5'
        }
        style={variableTokenStyle(t)}
        role={interactive ? 'button' : undefined}
        tabIndex={interactive ? 0 : undefined}
        onClick={
          interactive
            ? (e) => {
                e.stopPropagation();
                onClick(t.name);
              }
            : undefined
        }
        onKeyDown={
          interactive
            ? (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                  e.preventDefault();
                  onClick(t.name);
                }
              }
            : undefined
        }
      >
        {t.text}
      </span>
    );
  });
}

/**
 * List of unique variable names in the input, with their resolution state.
 * Used by the hover popover.
 */
export function listVarsInInput(input: string, vars: VarMap): VarToken[] {
  const seen = new Set<string>();
  const out: VarToken[] = [];
  for (const tok of tokenizeWithVariables(input, vars)) {
    if (tok.type === 'var' && !seen.has(tok.name)) {
      seen.add(tok.name);
      out.push(tok);
    }
  }
  return out;
}
