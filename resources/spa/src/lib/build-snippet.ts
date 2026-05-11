import type { Tab } from '@/stores/tabs-store';
import { request } from '@/api/client';
import { useEnvironmentsStore } from '@/stores/environments-store';

/**
 * v0.5.6 — supported snippet language ids. Source of truth lives on the
 * server (`SnippetRegistry`); this list is duplicated client-side so the
 * CopyMenu can render its dropdown synchronously instead of waiting for a
 * round-trip on first open.
 */
export const SNIPPET_LANGUAGES = [
  { id: 'php-guzzle', label: 'PHP (Guzzle)' },
  { id: 'js-fetch', label: 'JavaScript (fetch)' },
  { id: 'python-requests', label: 'Python (requests)' },
] as const;

export type SnippetLanguageId = (typeof SNIPPET_LANGUAGES)[number]['id'];

/**
 * Fetch a rendered snippet for the active tab in the chosen language.
 * Mirrors `buildCurlFromServer` and `buildPostmanFragmentFromServer` so
 * the same Tab object feeds all three CopyMenu actions.
 */
export async function buildSnippetFromServer(
  tab: Tab,
  language: SnippetLanguageId,
  options: { includeSecrets?: boolean } = {},
): Promise<string> {
  const envId = useEnvironmentsStore.getState().activeId;
  const payload = {
    language,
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
  const res = await request<{ snippet: string }>('/run/snippet', {
    method: 'POST',
    body: payload,
  });
  return res.snippet;
}
