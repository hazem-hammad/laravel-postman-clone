import { useTabsStore } from '@/stores/tabs-store';
import type { AuthScheme } from '@/api/types';

const SCHEMES = ['none', 'bearer', 'basic', 'api_key', 'oauth2_client_credentials'] as const;
type SchemeType = (typeof SCHEMES)[number];

const LABELS: Record<SchemeType, string> = {
  none: 'No Auth',
  bearer: 'Bearer Token',
  basic: 'Basic Auth',
  api_key: 'API Key',
  oauth2_client_credentials: 'OAuth 2.0 (Client Credentials)',
};

/**
 * Build a fresh scheme of the requested type with all fields blanked out.
 * Used when the user picks a new type from the dropdown — we don't carry
 * fields between schemes (a token from `bearer` shouldn't sit unused
 * behind `basic`'s username/password inputs).
 */
function emptyScheme(type: SchemeType): AuthScheme {
  switch (type) {
    case 'bearer':
      return { type: 'bearer', token: '' };
    case 'basic':
      return { type: 'basic', username: '', password: '' };
    case 'api_key':
      return { type: 'api_key', in: 'header', key: '', value: '' };
    case 'oauth2_client_credentials':
      return {
        type: 'oauth2_client_credentials',
        token_url: '',
        client_id: '',
        client_secret: '',
        scope: null,
      };
    case 'none':
    default:
      return { type: 'none' };
  }
}

const inputClass =
  'bg-surface-2 border border-line-subtle rounded-md px-2 py-1 text-xs flex-1 min-w-0';
const labelClass = 'text-xs text-fg-muted w-28 shrink-0';
const rowClass = 'flex items-center gap-2';

export function AuthEditor({ tabId }: { tabId: string }) {
  const tab = useTabsStore((s) => s.tabs.find((t) => t.id === tabId));
  const update = useTabsStore((s) => s.updateTab);
  if (!tab) return null;
  const auth: AuthScheme = tab.auth ?? { type: 'none' };
  const setAuth = (a: AuthScheme | null) => update(tabId, { auth: a });

  return (
    <div className="p-3 flex flex-col gap-3">
      <div className="flex items-center gap-2 text-xs">
        <label htmlFor="auth-type" className={labelClass}>
          Type
        </label>
        <select
          id="auth-type"
          aria-label="auth type"
          value={auth.type}
          onChange={(e) => setAuth(emptyScheme(e.target.value as SchemeType))}
          className="bg-surface-2 border border-line-subtle rounded-md px-2 py-1"
        >
          {SCHEMES.map((s) => (
            <option key={s} value={s}>
              {LABELS[s]}
            </option>
          ))}
        </select>
      </div>

      {auth.type === 'none' && (
        <p className="text-xs text-fg-muted">
          No auth header will be added. Pick a scheme above to inject one automatically.
        </p>
      )}

      {auth.type === 'bearer' && (
        <div className={rowClass}>
          <label htmlFor="auth-token" className={labelClass}>
            Token
          </label>
          <input
            id="auth-token"
            aria-label="bearer token"
            type="text"
            value={auth.token}
            onChange={(e) => setAuth({ type: 'bearer', token: e.target.value })}
            className={inputClass}
            placeholder="sk-…"
          />
        </div>
      )}

      {auth.type === 'basic' && (
        <>
          <div className={rowClass}>
            <label htmlFor="auth-username" className={labelClass}>
              Username
            </label>
            <input
              id="auth-username"
              aria-label="basic username"
              type="text"
              value={auth.username}
              onChange={(e) =>
                setAuth({ type: 'basic', username: e.target.value, password: auth.password })
              }
              className={inputClass}
            />
          </div>
          <div className={rowClass}>
            <label htmlFor="auth-password" className={labelClass}>
              Password
            </label>
            <input
              id="auth-password"
              aria-label="basic password"
              type="password"
              value={auth.password}
              onChange={(e) =>
                setAuth({ type: 'basic', username: auth.username, password: e.target.value })
              }
              className={inputClass}
            />
          </div>
        </>
      )}

      {auth.type === 'api_key' && (
        <>
          <div className={rowClass}>
            <label htmlFor="auth-apikey-in" className={labelClass}>
              Add to
            </label>
            <select
              id="auth-apikey-in"
              aria-label="api key location"
              value={auth.in}
              onChange={(e) =>
                setAuth({
                  type: 'api_key',
                  in: e.target.value === 'query' ? 'query' : 'header',
                  key: auth.key,
                  value: auth.value,
                })
              }
              className="bg-surface-2 border border-line-subtle rounded-md px-2 py-1"
            >
              <option value="header">Header</option>
              <option value="query">Query Param</option>
            </select>
          </div>
          <div className={rowClass}>
            <label htmlFor="auth-apikey-key" className={labelClass}>
              Key
            </label>
            <input
              id="auth-apikey-key"
              aria-label="api key name"
              type="text"
              value={auth.key}
              onChange={(e) =>
                setAuth({ type: 'api_key', in: auth.in, key: e.target.value, value: auth.value })
              }
              className={inputClass}
              placeholder="X-Api-Key"
            />
          </div>
          <div className={rowClass}>
            <label htmlFor="auth-apikey-value" className={labelClass}>
              Value
            </label>
            <input
              id="auth-apikey-value"
              aria-label="api key value"
              type="text"
              value={auth.value}
              onChange={(e) =>
                setAuth({ type: 'api_key', in: auth.in, key: auth.key, value: e.target.value })
              }
              className={inputClass}
            />
          </div>
        </>
      )}

      {auth.type === 'oauth2_client_credentials' && (
        <>
          <div className={rowClass}>
            <label htmlFor="auth-oauth-token-url" className={labelClass}>
              Token URL
            </label>
            <input
              id="auth-oauth-token-url"
              aria-label="oauth2 token url"
              type="text"
              value={auth.token_url}
              onChange={(e) =>
                setAuth({ ...auth, token_url: e.target.value })
              }
              className={inputClass}
              placeholder="https://auth.example.com/token"
            />
          </div>
          <div className={rowClass}>
            <label htmlFor="auth-oauth-client-id" className={labelClass}>
              Client ID
            </label>
            <input
              id="auth-oauth-client-id"
              aria-label="oauth2 client id"
              type="text"
              value={auth.client_id}
              onChange={(e) =>
                setAuth({ ...auth, client_id: e.target.value })
              }
              className={inputClass}
            />
          </div>
          <div className={rowClass}>
            <label htmlFor="auth-oauth-client-secret" className={labelClass}>
              Client Secret
            </label>
            <input
              id="auth-oauth-client-secret"
              aria-label="oauth2 client secret"
              type="password"
              value={auth.client_secret}
              onChange={(e) =>
                setAuth({ ...auth, client_secret: e.target.value })
              }
              className={inputClass}
            />
          </div>
          <div className={rowClass}>
            <label htmlFor="auth-oauth-scope" className={labelClass}>
              Scope
            </label>
            <input
              id="auth-oauth-scope"
              aria-label="oauth2 scope"
              type="text"
              value={auth.scope ?? ''}
              onChange={(e) =>
                setAuth({
                  ...auth,
                  scope: e.target.value === '' ? null : e.target.value,
                })
              }
              className={inputClass}
              placeholder="space-separated scopes"
            />
          </div>
        </>
      )}
    </div>
  );
}
