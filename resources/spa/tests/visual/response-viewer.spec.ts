import { expect, test } from '@playwright/test';
import { makeTab, seedStores, stubBootstrap } from './_helpers';

/**
 * v0.7.8 — response viewer in its two terminal shapes.
 *
 * The viewer changes shape based on whether any assertion failed: the
 * status pill flips red, the Tests sub-tab shows a fail count, and the
 * body header gains an error band. We seed both via `lastResult` so
 * the renderer has fixed input — no real HTTP needed.
 */
function baseResult(overrides: Partial<Record<string, unknown>> = {}): Record<string, unknown> {
  return {
    status: 200,
    status_text: 'OK',
    duration_ms: 142,
    size_bytes: 256,
    headers: [
      { key: 'content-type', value: 'application/json' },
      { key: 'x-request-id', value: 'demo-req-1' },
    ],
    body: '{\n  "id": 1,\n  "name": "widget"\n}',
    body_kind: 'text',
    evaluation: { passed: 1, failed: 0, assertions: [] },
    ...overrides,
  };
}

test('response viewer — passing state', async ({ page }) => {
  await stubBootstrap(page);
  await seedStores(page, {
    tabs: [
      makeTab({
        id: 'tab-pass',
        method: 'GET',
        url: 'https://api.example.com/widgets/1',
        lastResult: baseResult(),
        subTab: 'body',
      }),
    ],
    activeTabId: 'tab-pass',
  });
  await page.goto('/');
  await page.waitForLoadState('networkidle');
  await expect(page).toHaveScreenshot('response-viewer-pass.png', { fullPage: true });
});

test('response viewer — failing state', async ({ page }) => {
  await stubBootstrap(page);
  await seedStores(page, {
    tabs: [
      makeTab({
        id: 'tab-fail',
        method: 'GET',
        url: 'https://api.example.com/widgets/999',
        lastResult: baseResult({
          status: 404,
          status_text: 'Not Found',
          body: '{\n  "error": "widget not found"\n}',
          evaluation: {
            passed: 0,
            failed: 1,
            assertions: [
              {
                kind: 'status',
                description: 'status === 200',
                passed: false,
                actual: '404',
                expected: '200',
              },
            ],
          },
        }),
        subTab: 'tests',
      }),
    ],
    activeTabId: 'tab-fail',
  });
  await page.goto('/');
  await page.waitForLoadState('networkidle');
  await expect(page).toHaveScreenshot('response-viewer-fail.png', { fullPage: true });
});
