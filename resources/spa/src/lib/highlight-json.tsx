import type { ReactNode } from 'react';
import { tokenizeWithVariables, type VarMap } from './highlight-variables';

type TokenType =
  | 'key'
  | 'string'
  | 'number'
  | 'literal'
  | 'punct'
  | 'whitespace'
  | 'other';

const STYLE: Record<TokenType, { color?: string } | undefined> = {
  key: { color: 'var(--pc-code-key)' },
  string: { color: 'var(--pc-code-string)' },
  number: { color: 'var(--pc-code-number)' },
  literal: { color: 'var(--pc-code-literal)' },
  punct: { color: 'var(--pc-code-punct)' },
  whitespace: undefined,
  other: { color: 'var(--pc-code-text)' },
};

/**
 * Minimal JSON syntax highlighter — single-pass regex over a pre-formatted
 * JSON string. Returns React fragments rather than HTML to avoid
 * dangerouslySetInnerHTML.
 *
 * Recognizes: object keys, string values, numbers, true/false/null,
 * structural punctuation. Anything that doesn't match is rendered as
 * plain text so non-JSON input degrades to readable plain output.
 */
export function highlightJson(input: string): ReactNode {
  if (input === '') return null;

  // Capture groups:
  //   1: object key (a string immediately followed by `:`) — matched by 1+2
  //   2: the trailing `:` (always present when group 1 matches)
  //   3: standalone string value
  //   4: number
  //   5: literal (true/false/null)
  //   6: structural punct ({ } [ ] , :)
  //   7: whitespace
  //   8: anything else (single char fallback)
  const re =
    /("(?:\\.|[^"\\])*")(\s*:)|("(?:\\.|[^"\\])*")|(-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)|\b(true|false|null)\b|([\{\}\[\],:])|(\s+)|([\s\S])/g;

  const out: ReactNode[] = [];
  let i = 0;
  let match: RegExpExecArray | null;
  re.lastIndex = 0;
  while ((match = re.exec(input)) !== null) {
    if (match[1] !== undefined && match[2] !== undefined) {
      out.push(<span key={i++} style={STYLE.key}>{match[1]}</span>);
      out.push(<span key={i++} style={STYLE.punct}>{match[2]}</span>);
    } else if (match[3] !== undefined) {
      out.push(<span key={i++} style={STYLE.string}>{match[3]}</span>);
    } else if (match[4] !== undefined) {
      out.push(<span key={i++} style={STYLE.number}>{match[4]}</span>);
    } else if (match[5] !== undefined) {
      out.push(<span key={i++} style={STYLE.literal}>{match[5]}</span>);
    } else if (match[6] !== undefined) {
      out.push(<span key={i++} style={STYLE.punct}>{match[6]}</span>);
    } else if (match[7] !== undefined) {
      out.push(<span key={i++}>{match[7]}</span>);
    } else if (match[8] !== undefined) {
      out.push(<span key={i++} style={STYLE.other}>{match[8]}</span>);
    }
  }
  return out;
}

/**
 * Render the inner text of a JSON string literal (everything between the
 * surrounding `"` quotes) with `{{var}}` occurrences colored by their
 * resolution state. Resolved → green, secret → blue, unresolved → red.
 * Non-variable runs keep the JSON-string color so the string stays visually
 * one continuous literal.
 */
function renderStringInnerWithVars(inner: string, vars: VarMap, baseKey: number): ReactNode[] {
  if (inner === '') return [];
  const tokens = tokenizeWithVariables(inner, vars);
  return tokens.map((t, idx) => {
    if (t.type === 'text') {
      return (
        <span key={`${baseKey}.${idx}`} style={STYLE.string}>
          {t.text}
        </span>
      );
    }
    const styleVar = !t.resolved
      ? { color: 'var(--pc-var-missing-fg)', background: 'var(--pc-var-missing-bg)' }
      : t.isSecret
        ? { color: 'var(--pc-var-secret-fg)', background: 'var(--pc-var-secret-bg)' }
        : { color: 'var(--pc-var-resolved-fg)', background: 'var(--pc-var-resolved-bg)' };
    return (
      <span key={`${baseKey}.${idx}`} className="rounded px-0.5" style={styleVar}>
        {t.text}
      </span>
    );
  });
}

/**
 * Split `"…"` into `"`, inner, `"` and emit a styled span for each piece —
 * inner is variable-aware. Quotes keep JSON-string coloring so the literal
 * remains visually intact even when a `{{var}}` sits inside it.
 */
function emitStringWithVars(
  out: ReactNode[],
  raw: string,
  vars: VarMap,
  keyStart: number,
): number {
  let i = keyStart;
  // raw is guaranteed to start and end with `"` per the JSON tokenizer regex.
  const inner = raw.length >= 2 ? raw.slice(1, -1) : '';
  out.push(
    <span key={i++} style={STYLE.string}>
      {'"'}
    </span>,
  );
  for (const node of renderStringInnerWithVars(inner, vars, i)) {
    out.push(node);
  }
  // Bump key counter past the inner-token sub-keys to keep React keys unique.
  i += 1;
  out.push(
    <span key={i++} style={STYLE.string}>
      {'"'}
    </span>,
  );
  return i;
}

/**
 * Composed highlighter: JSON syntax + `{{var}}` resolution coloring.
 *
 * Wraps `highlightJson` so the JSON tokenizer's boundaries are preserved.
 * For each string literal (object key OR standalone string), the inner text
 * is split by the variable tokenizer so `{{var}}` occurrences get the
 * resolved/secret/unresolved palette while quotes and structural punctuation
 * stay JSON-styled.
 *
 * Variables outside string literals fall through unchanged — they would be
 * invalid JSON anyway, so we don't try to colorize them here.
 */
export function highlightJsonWithVariables(input: string, vars: VarMap): ReactNode {
  if (input === '') return null;

  // Same regex shape as `highlightJson` so token boundaries match exactly.
  const re =
    /("(?:\\.|[^"\\])*")(\s*:)|("(?:\\.|[^"\\])*")|(-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)|\b(true|false|null)\b|([\{\}\[\],:])|(\s+)|([\s\S])/g;

  const out: ReactNode[] = [];
  let i = 0;
  let match: RegExpExecArray | null;
  re.lastIndex = 0;
  while ((match = re.exec(input)) !== null) {
    if (match[1] !== undefined && match[2] !== undefined) {
      // Object key: split inner for var coloring, but keep KEY palette outside.
      // Keys with `{{var}}` are unusual but supported — render quotes/inner/quote
      // exactly like a string but using STYLE.key for the wrapping spans.
      const raw = match[1];
      const inner = raw.length >= 2 ? raw.slice(1, -1) : '';
      out.push(
        <span key={i++} style={STYLE.key}>
          {'"'}
        </span>,
      );
      const innerTokens = tokenizeWithVariables(inner, vars);
      for (let j = 0; j < innerTokens.length; j++) {
        const t = innerTokens[j];
        if (t.type === 'text') {
          out.push(
            <span key={i++} style={STYLE.key}>
              {t.text}
            </span>,
          );
        } else {
          const styleVar = !t.resolved
            ? { color: 'var(--pc-var-missing-fg)', background: 'var(--pc-var-missing-bg)' }
            : t.isSecret
              ? { color: 'var(--pc-var-secret-fg)', background: 'var(--pc-var-secret-bg)' }
              : { color: 'var(--pc-var-resolved-fg)', background: 'var(--pc-var-resolved-bg)' };
          out.push(
            <span key={i++} className="rounded px-0.5" style={styleVar}>
              {t.text}
            </span>,
          );
        }
      }
      out.push(
        <span key={i++} style={STYLE.key}>
          {'"'}
        </span>,
      );
      out.push(
        <span key={i++} style={STYLE.punct}>
          {match[2]}
        </span>,
      );
    } else if (match[3] !== undefined) {
      i = emitStringWithVars(out, match[3], vars, i);
    } else if (match[4] !== undefined) {
      out.push(<span key={i++} style={STYLE.number}>{match[4]}</span>);
    } else if (match[5] !== undefined) {
      out.push(<span key={i++} style={STYLE.literal}>{match[5]}</span>);
    } else if (match[6] !== undefined) {
      out.push(<span key={i++} style={STYLE.punct}>{match[6]}</span>);
    } else if (match[7] !== undefined) {
      out.push(<span key={i++}>{match[7]}</span>);
    } else if (match[8] !== undefined) {
      out.push(<span key={i++} style={STYLE.other}>{match[8]}</span>);
    }
  }
  return out;
}
