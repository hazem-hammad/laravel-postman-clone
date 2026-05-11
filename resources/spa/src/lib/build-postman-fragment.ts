import type { Tab } from '@/stores/tabs-store';
import { request } from '@/api/client';

/**
 * v0.5.7 — fetch a Postman v2.1 single-item JSON fragment for the active
 * tab. Mirrors `buildCurlFromServer` from v0.5.1 in shape and call style
 * so the CopyMenu in the response viewer can call either flavour with the
 * same Tab object.
 *
 * Branches the same way the server does:
 *   - If the tab is bound to a collection (collectionId + requestId), the
 *     server resolves the canonical Request DTO from the collection file.
 *   - Otherwise, the ad-hoc draft fields (method/url/headers/...) are
 *     validated and exported as a one-off.
 *
 * Returns the raw JSON string so the caller can drop it into the
 * clipboard, paste it into a Postman folder, attach it to a GitHub
 * issue, etc.
 */
export async function buildPostmanFragmentFromServer(tab: Tab): Promise<string> {
  // Branch A: collection-resident request — the server resolves from the
  // canonical collection file rather than the editor's in-flight state,
  // so a teammate importing the fragment gets the version of record.
  if (tab.collectionId && tab.requestId) {
    const res = await request<{ fragment: string }>(
      '/requests/postman-fragment',
      {
        method: 'POST',
        body: { collection_id: tab.collectionId, request_id: tab.requestId },
      },
    );
    return res.fragment;
  }

  // Branch B: ad-hoc draft.
  const payload = {
    method: tab.method.toUpperCase(),
    url: tab.url || '',
    request_name: tab.name || 'Request',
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
    assertions: tab.assertions,
  };
  const res = await request<{ fragment: string }>(
    '/requests/postman-fragment',
    { method: 'POST', body: payload },
  );
  return res.fragment;
}
