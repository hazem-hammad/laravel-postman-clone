import { expect, test } from '@playwright/test';
import { seedStores, stubBootstrap } from './_helpers';

/**
 * v0.7.8 — runner modal at rest.
 *
 * The modal is mounted at the collection tree level (see
 * `collection-tree.tsx`), triggered by either a tree-row click or a
 * `postman-clone:open-run-modal` custom event. We use the event path
 * here because it avoids needing to drive a virtualised tree row click
 * (which is timing-sensitive and irrelevant to the snapshot).
 */
test('runner modal at rest', async ({ page }) => {
  await stubBootstrap(page);
  await seedStores(page, { tabs: [], activeTabId: null });
  await page.goto('/');
  await page.waitForLoadState('networkidle');

  await page.evaluate(() => {
    window.dispatchEvent(
      new CustomEvent('postman-clone:open-run-modal', {
        detail: { collectionId: 'col-demo', label: 'Demo Collection' },
      }),
    );
  });

  // Modal heading is rendered as soon as the dispatch handler fires;
  // wait on it instead of `networkidle` so we don't capture mid-fade.
  await expect(page.getByRole('dialog')).toBeVisible({ timeout: 5_000 });
  await expect(page).toHaveScreenshot('runner-modal.png', { fullPage: true });
});
