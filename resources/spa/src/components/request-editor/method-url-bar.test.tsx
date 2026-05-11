import { describe, it, expect, beforeEach } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { MethodUrlBar } from './method-url-bar';
import { useTabsStore } from '@/stores/tabs-store';
import { useCollectionsStore } from '@/stores/collections-store';
import { useOverridesStore } from '@/stores/overrides-store';

function seedTab(patch: Record<string, unknown> = {}) {
  useTabsStore.setState({
    tabs: [
      {
        id: 't1',
        collectionId: null,
        requestId: null,
        name: 'New Request',
        method: 'GET',
        url: 'https://api.example.com/x',
        headers: [],
        params: [],
        bodyMode: null,
        body: null,
        auth: null,
        assertions: [],
        subTab: 'body',
        lastResult: null,
        sending: false,
        dirty: false,
        ...patch,
      },
    ],
    activeId: 't1',
    recentlyClosedKeys: [],
  });
}

beforeEach(() => {
  // Reset peripheral stores so they don't bleed between tests.
  useCollectionsStore.setState({ entries: [], loaded: {} } as never, false);
  useOverridesStore.setState({ overrides: {} } as never, false);
  seedTab();
});

/**
 * Helper — fireEvent.paste in jsdom doesn't auto-populate clipboardData,
 * so we hand-roll a ClipboardEvent that mimics the browser shape just
 * enough for our `e.clipboardData.getData('text')` call.
 */
function pasteInto(input: HTMLInputElement, text: string) {
  fireEvent.paste(input, {
    clipboardData: {
      getData: (type: string) => (type === 'text' || type === 'text/plain' ? text : ''),
    },
  });
}

describe('MethodUrlBar — smart paste curl', () => {
  it('opens the import dialog when the clipboard begins with `curl `', () => {
    render(
      <MemoryRouter>
        <MethodUrlBar tabId="t1" onSend={() => {}} />
      </MemoryRouter>
    );
    const url = document.querySelector('input[type="text"]') as HTMLInputElement;
    expect(url).toBeTruthy();

    pasteInto(url, 'curl -X POST -H "X-Foo: bar" https://api.import.test/users');

    const dialog = screen.getByRole('dialog', { name: 'Import cURL command' });
    expect(dialog).toBeInTheDocument();
    // Preview echoes the parsed shape (scoped to the dialog so we don't
    // collide with the method <select> options that contain "POST").
    expect(dialog).toHaveTextContent('https://api.import.test/users');
    expect(dialog).toHaveTextContent('POST');
    expect(dialog).toHaveTextContent('X-Foo');
  });

  it('confirming the dialog patches the active tab with the parsed request', () => {
    render(
      <MemoryRouter>
        <MethodUrlBar tabId="t1" onSend={() => {}} />
      </MemoryRouter>
    );
    const url = document.querySelector('input[type="text"]') as HTMLInputElement;

    pasteInto(
      url,
      `curl -X POST -H "Content-Type: application/json" -d '{"a":1}' https://api.import.test/x`
    );
    fireEvent.click(screen.getByRole('button', { name: 'Import' }));

    const tab = useTabsStore.getState().tabs[0];
    expect(tab.method).toBe('POST');
    expect(tab.url).toBe('https://api.import.test/x');
    expect(tab.headers).toEqual([{ key: 'Content-Type', value: 'application/json' }]);
    expect(tab.bodyMode).toBe('raw');
    expect(tab.body).toBe('{"a":1}');
  });

  it('cancel leaves the tab unchanged', () => {
    const before = { ...useTabsStore.getState().tabs[0] };
    render(
      <MemoryRouter>
        <MethodUrlBar tabId="t1" onSend={() => {}} />
      </MemoryRouter>
    );
    const url = document.querySelector('input[type="text"]') as HTMLInputElement;

    pasteInto(url, 'curl -X DELETE https://api.import.test/x');
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));

    expect(screen.queryByRole('dialog', { name: 'Import cURL command' })).toBeNull();
    const after = useTabsStore.getState().tabs[0];
    expect(after.method).toBe(before.method);
    expect(after.url).toBe(before.url);
  });

  it('does not intercept normal URL paste (only curl)', () => {
    render(
      <MemoryRouter>
        <MethodUrlBar tabId="t1" onSend={() => {}} />
      </MemoryRouter>
    );
    const url = document.querySelector('input[type="text"]') as HTMLInputElement;

    pasteInto(url, 'https://api.example.com/somewhere-else');

    // No dialog opens — the paste falls through to the default handler.
    expect(screen.queryByRole('dialog', { name: 'Import cURL command' })).toBeNull();
  });

  it('imports basic auth from `-u user:pass`', () => {
    render(
      <MemoryRouter>
        <MethodUrlBar tabId="t1" onSend={() => {}} />
      </MemoryRouter>
    );
    const url = document.querySelector('input[type="text"]') as HTMLInputElement;

    pasteInto(url, 'curl -u alice:s3cret https://api.import.test/private');
    fireEvent.click(screen.getByRole('button', { name: 'Import' }));

    const tab = useTabsStore.getState().tabs[0];
    expect(tab.auth).toEqual({ type: 'basic', username: 'alice', password: 's3cret' });
  });
});
