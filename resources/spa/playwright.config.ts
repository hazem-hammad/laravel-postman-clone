import { defineConfig, devices } from '@playwright/test';

/**
 * v0.7.8 — Playwright visual regression harness.
 *
 * Chromium-only by design: cross-browser visual regression is parked
 * (see plans/2026-05-11-v0.7-polish-and-performance.md, Task 9). The
 * baseline screenshots in `tests/visual/__screenshots__/` are produced
 * by the maintainer's macOS-arm64 environment; CI runs Linux Chromium
 * with the same headed-off settings, so the small font-render delta is
 * absorbed by `maxDiffPixelRatio: 0.02`.
 *
 * `BASE_URL` defaults to `http://127.0.0.1:4173`, matching `vite preview`.
 * CI builds the SPA, boots a static server, then runs `npm run test:visual`.
 * Local contributors:
 *   1. `npm run build`
 *   2. `npx vite preview --port 4173` (in another shell)
 *   3. `npm run test:visual:update` on first run to seed baselines.
 *
 * The harness does **not** spawn the SPA itself — that's left to the
 * caller because the SPA assumes a live Laravel backend for `/api/*`,
 * and the visual specs stub network responses via `page.route`.
 */
export default defineConfig({
  testDir: './tests/visual',
  snapshotDir: './tests/visual/__screenshots__',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  workers: process.env.CI ? 2 : undefined,
  reporter: process.env.CI ? [['github'], ['list']] : 'list',
  expect: {
    toHaveScreenshot: {
      // Loose enough that font-render deltas between contributor machines
      // and Linux CI don't flake; tight enough that a layout regression
      // (Tailwind class drop, accidental margin) is still caught.
      maxDiffPixelRatio: 0.02,
    },
  },
  use: {
    baseURL: process.env.BASE_URL ?? 'http://127.0.0.1:4173',
    viewport: { width: 1280, height: 800 },
    trace: 'retain-on-failure',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'], viewport: { width: 1280, height: 800 } },
    },
  ],
  // No `webServer` block: contributors and CI both pre-boot the SPA so
  // the harness stays decoupled from the Laravel backend's lifecycle.
});
