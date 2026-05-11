import type { Page } from '@playwright/test';

/**
 * v0.7.8 — shared seeding helpers for visual specs.
 *
 * The SPA boots by fetching `/api/bootstrap` and the persisted Zustand
 * slices from `localStorage`. We can't depend on a live Laravel backend
 * for visual tests, so each spec:
 *
 *  1. `page.route('**\/api/**', ...)` — stubs every network call with
 *     a fixed JSON shape so the UI renders deterministically.
 *  2. `page.addInitScript(...)` — writes Zustand persist keys to
 *     `localStorage` before the bundle boots, mirroring the patterns
 *     the production code uses for tabs/UI state.
 *
 * The persist keys here mirror those defined inside each Zustand store
 * (see `src/stores/*.ts`). Changing one of those keys without updating
 * this helper will silently break the visual harness.
 */

export type SeededTab = {
  id: string;
  collectionId: string | null;
  requestId: string | null;
  runSessionId?: number | null;
  name: string;
  method: string;
  url: string;
  headers: Array<{ key: string; value: string; disabled?: boolean }>;
  params: Array<{ key: string; value: string; disabled?: boolean }>;
  bodyMode: string | null;
  body: unknown;
  auth: null;
  assertions: [];
  subTab: 'params' | 'headers' | 'body' | 'auth' | 'tests';
  lastResult: unknown | null;
  lastRunId?: number | null;
  sending: false;
  dirty: false;
};

export function makeTab(overrides: Partial<SeededTab> = {}): SeededTab {
  return {
    id: 'tab-1',
    collectionId: 'col-demo',
    requestId: 'req-demo',
    runSessionId: null,
    name: 'Get widgets',
    method: 'GET',
    url: 'https://api.example.com/widgets',
    headers: [],
    params: [],
    bodyMode: null,
    body: null,
    auth: null,
    assertions: [],
    subTab: 'body',
    lastResult: null,
    lastRunId: null,
    sending: false,
    dirty: false,
    ...overrides,
  };
}

/**
 * Stub every `/api/*` request with a deterministic JSON body. Specs may
 * override individual routes after calling this for finer-grained
 * fixtures.
 */
export async function stubBootstrap(page: Page): Promise<void> {
  await page.route('**/api/bootstrap', async (route) => {
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        collections: [
          { id: 'col-demo', name: 'Demo Collection', source: 'config', missing: false },
        ],
        environments: [{ id: 'env-demo', variable_count: 2 }],
        active_environment: 'env-demo',
        history_count: 0,
        git_branch: 'feat/visual-baseline',
        github: { enabled: false, repo: null, current_user: null },
      }),
    });
  });

  await page.route('**/api/collections', async (route) => {
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify([
        { id: 'col-demo', name: 'Demo Collection', source: 'config', missing: false },
      ]),
    });
  });

  await page.route('**/api/collections/col-demo', async (route) => {
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        id: 'col-demo',
        name: 'Demo Collection',
        items: [
          {
            type: 'request',
            id: 'req-demo',
            name: 'Get widgets',
            method: 'GET',
            url: 'https://api.example.com/widgets',
            headers: [],
            params: [],
            body_mode: null,
            body: null,
          },
        ],
      }),
    });
  });

  await page.route('**/api/environments', async (route) => {
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify([
        {
          id: 'env-demo',
          name: 'Demo',
          variables: [
            { name: 'base_url', value: 'https://api.example.com' },
            { name: 'token', value: 'secret' },
          ],
        },
      ]),
    });
  });

  await page.route('**/api/history**', async (route) => {
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ data: [], total: 0 }),
    });
  });

  await page.route('**/api/chains', async (route) => {
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify([
        { id: 'chain-demo', name: 'Login then fetch profile', step_count: 2 },
      ]),
    });
  });
}

/**
 * Seed Zustand persist slices before the SPA bundle loads. Mirrors the
 * `name:` argument passed to `persist(...)` in each store file.
 */
export async function seedStores(
  page: Page,
  opts: {
    tabs?: SeededTab[];
    activeTabId?: string | null;
    ui?: Record<string, unknown>;
  } = {},
): Promise<void> {
  const tabs = opts.tabs ?? [];
  const activeId = opts.activeTabId ?? tabs[0]?.id ?? null;
  const ui = opts.ui ?? {};
  await page.addInitScript(
    ({ tabsPayload, uiPayload }) => {
      try {
        window.localStorage.setItem('postman-clone-tabs', JSON.stringify(tabsPayload));
        window.localStorage.setItem('postman-clone-ui', JSON.stringify(uiPayload));
      } catch {
        // Ignored: a freshly-opened page may not have storage yet, in
        // which case Playwright re-runs the init script after the first
        // navigation and the writes succeed on the second pass.
      }
    },
    {
      tabsPayload: { state: { tabs, activeId }, version: 0 },
      uiPayload: { state: ui, version: 0 },
    },
  );
}
