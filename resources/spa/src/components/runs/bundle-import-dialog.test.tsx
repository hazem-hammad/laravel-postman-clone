import { describe, it, expect, beforeEach, vi } from 'vitest';
import { fireEvent, render, waitFor, act } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { BundleImportDialog } from '@/components/runs/bundle-import-dialog';
import { useTabsStore } from '@/stores/tabs-store';
import { useCollectionsStore } from '@/stores/collections-store';
import * as historyApi from '@/api/history';

/**
 * v0.5.5 — `BundleImportDialog` parses a bundle file client-side, surfaces
 * a preview (requests + env + run summary), and on confirm posts to the
 * backend importer, then refreshes the collections store and opens the
 * imported request as a fresh editable tab.
 */

const validBundle = {
  bundle_version: 1,
  exported_at: '2026-05-11T18:30:00Z',
  exporter: 'postman-clone/0.5.0-dev',
  collection_slice: {
    name: 'Imported',
    requests: [
      {
        name: 'Login',
        request: {
          method: 'POST',
          header: [{ key: 'Content-Type', value: 'application/json' }],
          url: { raw: '{{host}}/login' },
          body: { mode: 'raw', raw: '{"u":"a"}' },
        },
      },
    ],
  },
  environment: {
    id: 'staging',
    variables: [
      { name: 'host', value: 'api.example.com', is_secret: false },
      { name: 'token', value: '<redacted>', is_secret: true },
    ],
  },
  run: {
    method: 'POST',
    url_raw: '{{host}}/login',
    response_status: 200,
    timing_ms: 142,
  },
};

function bundleFile(doc: unknown, name = 'bundle.json'): File {
  return new File([JSON.stringify(doc)], name, { type: 'application/json' });
}

beforeEach(() => {
  useTabsStore.setState({ tabs: [], activeId: null, recentlyClosedKeys: [] });
  useCollectionsStore.setState({
    entries: [],
    loaded: {},
    loadingIds: new Set(),
    error: null,
  });
  vi.restoreAllMocks();
});

describe('BundleImportDialog', () => {
  it('renders the file picker and a disabled Import button initially', () => {
    const { getByTestId } = render(
      <MemoryRouter>
        <BundleImportDialog onClose={() => {}} />
      </MemoryRouter>,
    );

    expect(getByTestId('bundle-import-file')).toBeTruthy();
    expect(getByTestId('bundle-import-confirm')).toBeDisabled();
  });

  it('shows a preview after selecting a valid bundle file', async () => {
    const { getByTestId, container } = render(
      <MemoryRouter>
        <BundleImportDialog onClose={() => {}} />
      </MemoryRouter>,
    );

    const input = getByTestId('bundle-import-file') as HTMLInputElement;
    await act(async () => {
      fireEvent.change(input, { target: { files: [bundleFile(validBundle)] } });
    });

    await waitFor(() => {
      expect(container.textContent).toContain('Login');
      expect(container.textContent).toContain('{{host}}/login');
    });
    // Env preview shows the redacted token (informational only).
    expect(container.textContent).toContain('staging');
    expect(container.textContent).toContain('<redacted>');
    expect(getByTestId('bundle-import-confirm')).not.toBeDisabled();
  });

  it('surfaces a parse error when the file is malformed', async () => {
    const badFile = new File(['{not json'], 'bad.json', { type: 'application/json' });

    const { getByTestId } = render(
      <MemoryRouter>
        <BundleImportDialog onClose={() => {}} />
      </MemoryRouter>,
    );

    const input = getByTestId('bundle-import-file') as HTMLInputElement;
    await act(async () => {
      fireEvent.change(input, { target: { files: [badFile] } });
    });

    await waitFor(() => {
      expect(getByTestId('bundle-import-parse-error')).toBeTruthy();
    });
    expect(getByTestId('bundle-import-confirm')).toBeDisabled();
  });

  it('rejects an unsupported bundle_version client-side', async () => {
    const wrongVersion = { ...validBundle, bundle_version: 99 };

    const { getByTestId } = render(
      <MemoryRouter>
        <BundleImportDialog onClose={() => {}} />
      </MemoryRouter>,
    );

    const input = getByTestId('bundle-import-file') as HTMLInputElement;
    await act(async () => {
      fireEvent.change(input, { target: { files: [bundleFile(wrongVersion)] } });
    });

    await waitFor(() => {
      const err = getByTestId('bundle-import-parse-error');
      expect(err.textContent).toContain('Unsupported bundle_version');
    });
    expect(getByTestId('bundle-import-confirm')).toBeDisabled();
  });

  it('posts to the importer and opens a fresh tab on confirm', async () => {
    const spy = vi.spyOn(historyApi, 'importRunBundle').mockResolvedValue({
      collection_id: 'imp:abc123',
      request_ids: ['Login-imported-abc'],
      run_id: 42,
      env: validBundle.environment,
    });
    const refreshSpy = vi
      .spyOn(useCollectionsStore.getState(), 'refresh')
      .mockResolvedValue();

    const onClose = vi.fn();

    const { getByTestId } = render(
      <MemoryRouter initialEntries={['/runs/x']}>
        <Routes>
          <Route path="*" element={<BundleImportDialog onClose={onClose} />} />
        </Routes>
      </MemoryRouter>,
    );

    const input = getByTestId('bundle-import-file') as HTMLInputElement;
    await act(async () => {
      fireEvent.change(input, { target: { files: [bundleFile(validBundle)] } });
    });

    await waitFor(() => expect(getByTestId('bundle-import-confirm')).not.toBeDisabled());

    await act(async () => {
      fireEvent.click(getByTestId('bundle-import-confirm'));
    });

    await waitFor(() => expect(spy).toHaveBeenCalled());

    // Collections store refresh was triggered so the sidebar will pick
    // up the new entry on next render.
    expect(refreshSpy).toHaveBeenCalled();

    // A tab opened for the imported request, with the slice's headers
    // and raw body re-hydrated for editing.
    const tabs = useTabsStore.getState().tabs;
    expect(tabs).toHaveLength(1);
    expect(tabs[0].collectionId).toBe('imp:abc123');
    expect(tabs[0].requestId).toBe('Login-imported-abc');
    expect(tabs[0].method).toBe('POST');
    expect(tabs[0].url).toBe('{{host}}/login');
    expect(tabs[0].headers).toEqual([
      { key: 'Content-Type', value: 'application/json', disabled: false },
    ]);
    expect(tabs[0].bodyMode).toBe('raw');
    expect(tabs[0].body).toBe('{"u":"a"}');

    expect(onClose).toHaveBeenCalled();
  });

  it('passes the chosen target collection id to the importer', async () => {
    useCollectionsStore.setState({
      entries: [
        { id: 'cfg:source', name: 'My API', source: 'config', missing: false },
      ],
      loaded: {},
      loadingIds: new Set(),
      error: null,
    });
    const spy = vi.spyOn(historyApi, 'importRunBundle').mockResolvedValue({
      collection_id: 'imp:abc',
      request_ids: ['r1'],
      run_id: 1,
      env: null,
    });
    vi.spyOn(useCollectionsStore.getState(), 'refresh').mockResolvedValue();

    const { getByTestId } = render(
      <MemoryRouter>
        <BundleImportDialog onClose={() => {}} />
      </MemoryRouter>,
    );

    const input = getByTestId('bundle-import-file') as HTMLInputElement;
    await act(async () => {
      fireEvent.change(input, { target: { files: [bundleFile(validBundle)] } });
    });
    await waitFor(() => expect(getByTestId('bundle-import-target')).toBeTruthy());

    fireEvent.change(getByTestId('bundle-import-target'), { target: { value: 'cfg:source' } });

    await waitFor(() => expect(getByTestId('bundle-import-confirm')).not.toBeDisabled());
    await act(async () => {
      fireEvent.click(getByTestId('bundle-import-confirm'));
    });

    await waitFor(() => expect(spy).toHaveBeenCalled());
    expect(spy.mock.calls[0][1]).toBe('cfg:source');
  });
});
