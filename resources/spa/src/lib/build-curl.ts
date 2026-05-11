import type { Tab } from '@/stores/tabs-store';
import { request } from '@/api/client';
import { useEnvironmentsStore } from '@/stores/environments-store';

/**
 * Offline-fallback curl renderer — same shape as v0.1 (literal tab values,
 * `{{var}}` preserved). Kept so the CopyMenu degrades gracefully when the
 * server endpoint is unreachable, and so unit tests can render without
 * standing the API up.
 *
 * For the canonical, secret-aware render see `buildCurlFromServer` below
 * (delegates to `POST /api/run/curl` and reuses `CurlRenderer` on the PHP
 * side — same renderer that v0.5.3 will use for GitHub issue bodies).
 */
export function buildCurl(tab: Tab): string {
  const lines: string[] = [];
  const method = tab.method.toUpperCase();
  const url = tab.url || '';

  lines.push(`curl -X ${method} ${shellQuote(url)}`);

  for (const h of tab.headers ?? []) {
    if (h.disabled || !h.key) continue;
    lines.push(`  -H ${shellQuote(`${h.key}: ${h.value ?? ''}`)}`);
  }

  if (tab.body !== null && tab.body !== '' && tab.bodyMode) {
    if (tab.bodyMode === 'raw' || tab.bodyMode === 'json') {
      const bodyStr = typeof tab.body === 'string' ? tab.body : JSON.stringify(tab.body);
      lines.push(`  --data-raw ${shellQuote(bodyStr)}`);
    } else if (tab.bodyMode === 'form-urlencoded' || tab.bodyMode === 'x-www-form-urlencoded') {
      const bodyStr = typeof tab.body === 'string' ? tab.body : '';
      lines.push(`  --data ${shellQuote(bodyStr)}`);
    } else if (tab.bodyMode === 'form-data') {
      // form-data is more complex; emit the raw body so the user can adapt it.
      const bodyStr = typeof tab.body === 'string' ? tab.body : JSON.stringify(tab.body);
      lines.push(`  --data ${shellQuote(bodyStr)}`);
    }
  }

  return lines.join(' \\\n');
}

/**
 * Render curl through the server-side `CurlRenderer`. Resolves `{{var}}`
 * tokens against the active environment, masks secrets unless explicitly
 * opted out, and shapes the output identically to the GitHub-issue curl
 * block from v0.5.3 — so what the user sees in the clipboard is the same
 * string that lands in their bug report.
 */
export async function buildCurlFromServer(
  tab: Tab,
  options: { includeSecrets?: boolean } = {},
): Promise<string> {
  const envId = useEnvironmentsStore.getState().activeId;
  const payload = {
    method: tab.method.toUpperCase(),
    url: tab.url || '',
    headers: (tab.headers ?? []).map((h) => ({
      key: h.key,
      value: h.value ?? '',
      disabled: h.disabled ?? false,
    })),
    params: (tab.params ?? []).map((p) => ({
      key: p.key,
      value: p.value ?? '',
      disabled: p.disabled ?? false,
    })),
    body_mode: tab.bodyMode,
    body: tab.body,
    auth: tab.auth,
    environment_id: envId ?? null,
    include_secrets: options.includeSecrets ?? false,
  };
  const res = await request<{ curl: string }>('/run/curl', { method: 'POST', body: payload });
  return res.curl;
}

/**
 * POSIX-shell single-quote a value: wrap in single quotes, and escape any
 * embedded single quotes by closing, escaping, and reopening.
 */
function shellQuote(s: string): string {
  if (s === '') return "''";
  return `'${s.replace(/'/g, `'\\''`)}'`;
}
