import { describe, it, expect, beforeEach } from 'vitest';
import { render } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { axe } from 'jest-axe';
import { CommandPalette } from '@/components/command-palette';
import { RequestEditor } from '@/components/request-editor/request-editor';
import { ResponseViewer } from '@/components/response-viewer/response-viewer';
import { AssertionsPanel } from '@/components/response-viewer/assertions-panel';
import { EnvPanel } from '@/components/env-panel/env-panel';
import { RunModal } from '@/components/runner/run-modal';
import { useTabsStore, type Tab } from '@/stores/tabs-store';
import { useUiStore } from '@/stores/ui-store';
import { useEnvironmentsStore } from '@/stores/environments-store';
import { useRunSessionsStore } from '@/stores/run-sessions-store';
import type { EvaluationResult, RunResult } from '@/api/types';

/**
 * v0.7.6 — Accessibility smoke tests.
 *
 * Each test seeds a realistic store snapshot, renders one of the SPA's
 * primary surfaces, and asserts axe-core reports no WCAG 2.1 A/AA
 * violations against the rendered DOM. Per backlog v0.7.6 AC1 the bar is
 * "no AA violations in the default render" — not every conceivable rule
 * is required, but anything axe flags as `serious` or `critical` must be
 * addressed (either fixed at source or documented as an acceptable
 * deviation with a justification comment).
 *
 * Tests render with `happy-dom` (vitest config) which is enough for axe
 * to walk the tree; layout-derived rules (e.g. visual contrast against
 * computed colours) are limited but the structural rule set — labels,
 * ARIA, table headers, name/role/value — works correctly.
 */

const SAMPLE_RESULT: RunResult = {
  status: 200,
  headers: { 'content-type': ['application/json'], 'x-request-id': ['abc-123'] },
  body: '{"ok":true}',
  body_truncated: false,
  size_bytes: 11,
  timing_ms: 87,
  error_kind: null,
  error_message: null,
  evaluation: {
    passed: true,
    outcomes: [
      { id: 'a1', matcher: 'status', operator: 'equals', expected: 200, actual: 200, ok: true, reason: null },
    ],
    extracted: {},
  },
};

function seedRequestTab(): string {
  const tab: Tab = {
    id: 'tab-a11y-1',
    collectionId: 'col-1',
    requestId: 'req-1',
    runSessionId: null,
    name: 'List widgets',
    method: 'GET',
    url: 'https://api.example.com/widgets',
    headers: [{ key: 'Accept', value: 'application/json', disabled: false }],
    params: [{ key: 'limit', value: '10', disabled: false }],
    bodyMode: null,
    body: null,
    auth: null,
    assertions: [],
    subTab: 'params',
    lastResult: SAMPLE_RESULT,
    lastRunId: null,
    sending: false,
    dirty: false,
  };
  useTabsStore.setState({ tabs: [tab], activeId: tab.id, recentlyClosedKeys: [] });
  return tab.id;
}

beforeEach(() => {
  useTabsStore.setState({ tabs: [], activeId: null, recentlyClosedKeys: [] });
  useUiStore.setState({
    commandPaletteOpen: false,
    helpOverlayOpen: false,
    envPanelOpen: false,
    settingsPanelOpen: false,
    responseSubTab: 'body',
  });
  useEnvironmentsStore.setState({
    environments: [
      {
        id: 'staging',
        variables: [
          { name: 'base_url', value: 'https://api.staging.example.com', is_secret: false, source: 'config' },
          { name: 'api_token', value: 'sk-secret', is_secret: true, source: 'override' },
        ],
      },
    ],
    activeId: 'staging',
    transientOverrides: {},
  });
  useRunSessionsStore.getState().reset();
});

describe('a11y — primary surfaces have no axe violations', () => {
  it('request editor (params sub-tab with seeded rows)', async () => {
    const id = seedRequestTab();
    const { container } = render(<RequestEditor tabId={id} />);
    const results = await axe(container);
    expect(results).toHaveNoViolations();
  });

  it('response viewer (body sub-tab with seeded result)', async () => {
    const id = seedRequestTab();
    useUiStore.setState({ responseSubTab: 'headers' });
    const { container } = render(<ResponseViewer tabId={id} />);
    const results = await axe(container);
    expect(results).toHaveNoViolations();
  });

  it('assertions panel (passing + failing outcomes)', async () => {
    const evaluation: EvaluationResult = {
      passed: false,
      outcomes: [
        { id: 'a1', matcher: 'status', operator: 'equals', expected: 200, actual: 200, ok: true, reason: null },
        { id: 'a2', matcher: 'body.json', operator: 'equals', expected: 'a@b', actual: 'a@c', ok: false, reason: 'expected a@b, got a@c' },
      ],
      extracted: {},
    };
    const { container } = render(<AssertionsPanel evaluation={evaluation} />);
    const results = await axe(container);
    expect(results).toHaveNoViolations();
  });

  it('environment panel (drawer open with mixed-source variables)', async () => {
    useUiStore.setState({ envPanelOpen: true });
    const { container } = render(<EnvPanel />);
    const results = await axe(container);
    expect(results).toHaveNoViolations();
  });

  it('runner pre-flight modal (idle state)', async () => {
    const { container } = render(
      <RunModal target={{ collectionId: 'col-1', label: 'Run collection: Auth' }} onClose={() => {}} />,
    );
    const results = await axe(container);
    expect(results).toHaveNoViolations();
  });

  it('command palette (open with seeded commands)', async () => {
    useUiStore.setState({ commandPaletteOpen: true });
    seedRequestTab();
    const { container } = render(
      <MemoryRouter>
        <CommandPalette />
      </MemoryRouter>,
    );
    const results = await axe(container);
    expect(results).toHaveNoViolations();
  });
});
