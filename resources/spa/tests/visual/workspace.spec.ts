import { expect, test } from '@playwright/test';
import { seedStores, stubBootstrap } from './_helpers';

/**
 * v0.7.8 — workspace empty state.
 *
 * No tabs open, sidebar populated from the stubbed `/api/bootstrap`
 * response. This catches header / sidebar / status-footer layout
 * regressions that wouldn't show up in any single component spec.
 */
test('workspace empty state', async ({ page }) => {
  await stubBootstrap(page);
  await seedStores(page, { tabs: [], activeTabId: null });
  await page.goto('/');
  await page.waitForLoadState('networkidle');
  await expect(page).toHaveScreenshot('workspace-empty.png', { fullPage: true });
});
