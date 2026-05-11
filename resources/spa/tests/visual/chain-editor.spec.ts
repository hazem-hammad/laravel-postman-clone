import { expect, test } from '@playwright/test';
import { seedStores, stubBootstrap } from './_helpers';

/**
 * v0.7.8 — chain editor with a seeded chain.
 *
 * Navigates to `/chains/chain-demo` and stubs `GET /api/chains/chain-demo`
 * so the editor mounts with a deterministic two-step chain (request +
 * extract). This catches layout regressions in the step list, the
 * matcher inspector, and the on_fail policy pickers.
 */
test('chain editor — seeded chain', async ({ page }) => {
  await stubBootstrap(page);
  await page.route('**/api/chains/chain-demo', async (route) => {
    if (route.request().method() !== 'GET') {
      return route.fallback();
    }
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        id: 'chain-demo',
        name: 'Login then fetch profile',
        default_environment: 'env-demo',
        steps: [
          {
            type: 'request',
            name: 'Authenticate',
            request_id: 'req-login',
            capture_response_as: 'auth',
            on_fail: { policy: 'stop' },
          },
          {
            type: 'extract',
            name: 'Grab token',
            source: '{{auth.body}}',
            jsonpath: '$.token',
            as: 'token',
            on_fail: { policy: 'stop' },
          },
        ],
      }),
    });
  });

  await seedStores(page, { tabs: [], activeTabId: null });
  await page.goto('/chains/chain-demo');
  await page.waitForLoadState('networkidle');
  await expect(page).toHaveScreenshot('chain-editor.png', { fullPage: true });
});
