import { expect, test } from '@playwright/test';
import { makeTab, seedStores, stubBootstrap } from './_helpers';

/**
 * v0.7.8 — request editor across all four body modes.
 *
 * Mirrors the modes the body-editor component switches between
 * (`raw` | `urlencoded` | `form-data` | `binary`). Each variant seeds
 * a tab with the matching `bodyMode` so the panel renders directly
 * instead of needing a click that might race with Monaco's lazy mount.
 */
const modes: Array<{
  name: string;
  bodyMode: 'raw' | 'urlencoded' | 'form-data' | 'binary';
  body: unknown;
}> = [
  { name: 'raw', bodyMode: 'raw', body: '{\n  "hello": "world"\n}' },
  {
    name: 'urlencoded',
    bodyMode: 'urlencoded',
    body: [
      { key: 'grant_type', value: 'password' },
      { key: 'username', value: 'demo' },
    ],
  },
  {
    name: 'form-data',
    bodyMode: 'form-data',
    body: [
      { key: 'avatar', value: '', type: 'file', filename: 'avatar.png' },
      { key: 'name', value: 'Demo User', type: 'text' },
    ],
  },
  { name: 'binary', bodyMode: 'binary', body: null },
];

for (const mode of modes) {
  test(`request editor body mode: ${mode.name}`, async ({ page }) => {
    await stubBootstrap(page);
    await seedStores(page, {
      tabs: [
        makeTab({
          id: `tab-${mode.name}`,
          method: 'POST',
          url: 'https://api.example.com/widgets',
          bodyMode: mode.bodyMode,
          body: mode.body,
          subTab: 'body',
        }),
      ],
      activeTabId: `tab-${mode.name}`,
    });
    await page.goto('/');
    await page.waitForLoadState('networkidle');
    await expect(page).toHaveScreenshot(`request-editor-${mode.name}.png`, {
      fullPage: true,
    });
  });
}
