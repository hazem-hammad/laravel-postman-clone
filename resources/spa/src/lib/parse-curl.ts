/**
 * Pure-TS curl-command parser. Used by the URL-bar smart-paste feature
 * (v0.2.8) so a user can paste a `curl ...` line and have the active
 * tab autofilled.
 *
 * Scope: handle the flags we know how to map onto our request DTO
 * (method/url/headers/params/body/auth). Everything else (`-k`, `-L`,
 * `-v`, unknown long flags) is collected into `warnings` so the import
 * dialog can surface them, but the parse never throws.
 *
 * Tokenizer is a small character-by-character pass that mimics POSIX
 * shell quoting just enough for clipboard-pasted curl commands:
 *   - single quotes preserve everything literally up to the next `'`
 *   - double quotes preserve whitespace; `\\"` and `\\\\` are escapes
 *   - backslash followed by newline is a line continuation
 *   - bare `\\<char>` outside quotes drops the backslash (unix-y enough)
 *
 * No regex — easier to reason about edge cases like colons in header
 * values or `:` in passwords.
 */

import type { FormDataRow, KeyValue } from '@/api/types';

export type ParsedCurl = {
  method: string;
  url: string;
  headers: { key: string; value: string }[];
  params: { key: string; value: string }[];
  body_mode: 'raw' | 'urlencoded' | 'form-data' | 'binary' | null;
  body: unknown;
  auth: { type: string; [k: string]: unknown } | null;
  warnings: string[];
};

/**
 * Walk the input one char at a time, emitting tokens split on
 * unquoted whitespace. Backslash-newline is a continuation and gets
 * eaten silently. The output array preserves the user's quoting
 * intent only in the sense that `"a b"` and `a\\ b` both produce the
 * single token `a b` — quote chars themselves are stripped.
 */
function shellTokenize(input: string): string[] {
  const tokens: string[] = [];
  let buf = '';
  let inSingle = false;
  let inDouble = false;
  let hasContent = false; // distinguishes empty arg ("") from no arg
  let i = 0;

  const flush = () => {
    if (hasContent) tokens.push(buf);
    buf = '';
    hasContent = false;
  };

  while (i < input.length) {
    const c = input[i];

    if (inSingle) {
      if (c === "'") {
        inSingle = false;
      } else {
        buf += c;
        hasContent = true;
      }
      i++;
      continue;
    }

    if (inDouble) {
      if (c === '"') {
        inDouble = false;
      } else if (c === '\\' && i + 1 < input.length) {
        const next = input[i + 1];
        // Inside double quotes, only `\"` `\\` `\$` and newline are
        // escape-y in POSIX. We support the first two — newline-after-
        // backslash is a continuation; everything else keeps the slash.
        if (next === '"' || next === '\\' || next === '$' || next === '`') {
          buf += next;
          hasContent = true;
          i += 2;
          continue;
        }
        if (next === '\n') {
          i += 2;
          continue;
        }
        buf += c;
        hasContent = true;
        i++;
        continue;
      } else {
        buf += c;
        hasContent = true;
      }
      i++;
      continue;
    }

    // Unquoted state.
    if (c === "'") {
      inSingle = true;
      hasContent = true; // an empty '' still emits "" as a token
      i++;
      continue;
    }
    if (c === '"') {
      inDouble = true;
      hasContent = true;
      i++;
      continue;
    }
    if (c === '\\') {
      // Line continuation: \<newline> is dropped along with the newline.
      if (i + 1 < input.length && input[i + 1] === '\n') {
        i += 2;
        continue;
      }
      // Bare \<char>: drop the slash, keep the char (covers `\ ` for
      // a literal space and the common `\$` in pasted commands).
      if (i + 1 < input.length) {
        buf += input[i + 1];
        hasContent = true;
        i += 2;
        continue;
      }
      i++;
      continue;
    }
    if (c === ' ' || c === '\t' || c === '\n' || c === '\r') {
      flush();
      i++;
      continue;
    }
    buf += c;
    hasContent = true;
    i++;
  }
  flush();
  return tokens;
}

/** Header / form-data spec: split `key=value` on the first `=` only. */
function splitOnFirst(input: string, sep: string): [string, string] {
  const idx = input.indexOf(sep);
  if (idx < 0) return [input, ''];
  return [input.slice(0, idx), input.slice(idx + sep.length)];
}

/** Parse the part after `?` into ordered KeyValue rows. */
function parseQueryString(qs: string): KeyValue[] {
  if (!qs) return [];
  const out: KeyValue[] = [];
  for (const segment of qs.split('&')) {
    if (!segment) continue;
    const eq = segment.indexOf('=');
    const rawKey = eq < 0 ? segment : segment.slice(0, eq);
    const rawVal = eq < 0 ? '' : segment.slice(eq + 1);
    let key = rawKey;
    let value = rawVal;
    try {
      key = decodeURIComponent(rawKey.replace(/\+/g, ' '));
    } catch {
      // bad percent-encoding — keep raw
    }
    try {
      value = decodeURIComponent(rawVal.replace(/\+/g, ' '));
    } catch {
      // ditto
    }
    out.push({ key, value });
  }
  return out;
}

/**
 * Strip a leading shell prompt or `curl` literal from the token list.
 * Users paste "$ curl ..." or "> curl ..." sometimes; treat both as
 * no-ops at the head of the list.
 */
function stripCurlPrefix(tokens: string[]): string[] {
  let i = 0;
  if (tokens[i] === '$' || tokens[i] === '>' || tokens[i] === '#') i++;
  if (tokens[i] === 'curl') i++;
  return tokens.slice(i);
}

export function parseCurl(input: string): ParsedCurl {
  const out: ParsedCurl = {
    method: 'GET',
    url: '',
    headers: [],
    params: [],
    body_mode: null,
    body: null,
    auth: null,
    warnings: [],
  };

  const tokens = stripCurlPrefix(shellTokenize(input.trim()));
  let methodExplicit = false;

  // Body collectors — finalized at the end so a curl with both -d and
  // -F (rare, but possible in a pasted snippet) doesn't silently lose
  // one. The last-seen body mode wins; -d after -F is treated as raw.
  let rawBody: string | null = null;
  let urlencodedRows: KeyValue[] = [];
  let formDataRows: FormDataRow[] = [];
  let binaryPath: string | null = null;
  let bodyKind: ParsedCurl['body_mode'] = null;

  const setBodyKind = (k: NonNullable<ParsedCurl['body_mode']>) => {
    bodyKind = k;
    if (!methodExplicit) out.method = 'POST';
  };

  for (let i = 0; i < tokens.length; i++) {
    const t = tokens[i];
    const next = (): string | undefined => tokens[++i];

    if (t === '-X' || t === '--request') {
      const v = next();
      if (v) {
        out.method = v.toUpperCase();
        methodExplicit = true;
      }
      continue;
    }

    if (t === '-H' || t === '--header') {
      const v = next();
      if (v) {
        const [k, val] = splitOnFirst(v, ':');
        out.headers.push({ key: k.trim(), value: val.trim() });
      }
      continue;
    }

    if (t === '-d' || t === '--data' || t === '--data-raw' || t === '--data-ascii') {
      const v = next();
      if (v !== undefined) {
        rawBody = v;
        setBodyKind('raw');
      }
      continue;
    }

    if (t === '--data-urlencode') {
      const v = next();
      if (v !== undefined) {
        const [k, val] = splitOnFirst(v, '=');
        // curl allows `--data-urlencode value` (no =) which sends the
        // raw value as the body. Treat that as a single empty-key row
        // — close enough for round-tripping in our editor.
        urlencodedRows.push({ key: k, value: val });
        setBodyKind('urlencoded');
      }
      continue;
    }

    if (t === '--data-binary') {
      const v = next();
      if (v !== undefined) {
        if (v.startsWith('@')) {
          binaryPath = v.slice(1);
          setBodyKind('binary');
        } else {
          // --data-binary with inline content behaves like --data for our purposes.
          rawBody = v;
          setBodyKind('raw');
        }
      }
      continue;
    }

    if (t === '-F' || t === '--form') {
      const v = next();
      if (v !== undefined) {
        const [k, val] = splitOnFirst(v, '=');
        if (val.startsWith('@')) {
          formDataRows.push({ key: k, value: val.slice(1), type: 'file' });
        } else {
          formDataRows.push({ key: k, value: val, type: 'text' });
        }
        setBodyKind('form-data');
      }
      continue;
    }

    if (t === '-u' || t === '--user') {
      const v = next();
      if (v !== undefined) {
        const [user, pass] = splitOnFirst(v, ':');
        out.auth = { type: 'basic', username: user, password: pass };
      }
      continue;
    }

    // Flags we recognize but can't act on — record a friendly warning so
    // the import dialog can show "we ignored this".
    if (t === '-k' || t === '--insecure') {
      out.warnings.push('Ignoring --insecure (-k): TLS verification is the browser\'s job.');
      continue;
    }
    if (t === '-L' || t === '--location') {
      out.warnings.push('Ignoring --location (-L): the executor follows redirects automatically.');
      continue;
    }
    if (t === '-v' || t === '--verbose' || t === '-s' || t === '--silent' || t === '-i' || t === '--include') {
      out.warnings.push(`Ignoring ${t}: not applicable in the request editor.`);
      continue;
    }
    if (t === '--compressed' || t === '--http2' || t === '--http1.1' || t === '--http1.0') {
      out.warnings.push(`Ignoring ${t}: transport details are handled server-side.`);
      continue;
    }

    // Unknown flag (long or short). Consume the next token if it looks
    // like the flag's value (i.e. doesn't start with -) so we don't
    // accidentally treat the value as the URL.
    if (t.startsWith('-')) {
      const peek = tokens[i + 1];
      if (peek !== undefined && !peek.startsWith('-') && !looksLikeUrl(peek)) {
        i++; // consume value
      }
      out.warnings.push(`Ignoring unknown flag: ${t}`);
      continue;
    }

    // Bare token: take the first one that looks like a URL as the URL.
    if (!out.url && looksLikeUrl(t)) {
      out.url = t;
      continue;
    }
    if (!out.url) {
      // Even a non-protocol token can be a URL (e.g. `api/x` or `localhost:8080/x`).
      out.url = t;
      continue;
    }
    // Extra bare token after URL — record as warning instead of crashing.
    out.warnings.push(`Ignoring extra token: ${t}`);
  }

  // Pull `?key=value&...` off the URL into params for the editor's
  // params tab — matches the behavior of url-params-sync on edit.
  if (out.url) {
    const q = out.url.indexOf('?');
    if (q >= 0) {
      out.params = parseQueryString(out.url.slice(q + 1));
      out.url = out.url.slice(0, q);
    }
  }

  // Finalize body. Last-seen kind wins; we never mix shapes.
  out.body_mode = bodyKind;
  if (bodyKind === 'raw') {
    out.body = rawBody ?? '';
  } else if (bodyKind === 'urlencoded') {
    out.body = urlencodedRows;
  } else if (bodyKind === 'form-data') {
    out.body = formDataRows;
  } else if (bodyKind === 'binary') {
    out.body = binaryPath ?? '';
  } else {
    out.body = null;
  }

  return out;
}

function looksLikeUrl(s: string): boolean {
  return (
    s.startsWith('http://') ||
    s.startsWith('https://') ||
    s.startsWith('ws://') ||
    s.startsWith('wss://') ||
    s.startsWith('//')
  );
}
