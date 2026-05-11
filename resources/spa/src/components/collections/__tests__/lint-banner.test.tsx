import { describe, it, expect, beforeEach, vi } from 'vitest';
import { fireEvent, render, waitFor } from '@testing-library/react';
import { LintBanner } from '../lint-banner';
import { useUiStore } from '@/stores/ui-store';
import * as collectionsApi from '@/api/collections';

beforeEach(() => {
  // Reset only the dismissed slice; leave the rest of the (already-default)
  // ui-store alone so other tests keep their fixtures intact.
  useUiStore.setState({ dismissedLintBanners: {} });
  vi.restoreAllMocks();
});

describe('LintBanner', () => {
  it('renders one row per warning fetched from the lint endpoint', async () => {
    vi.spyOn(collectionsApi, 'lintCollection').mockResolvedValue({
      warnings: [
        { rule: 'flat_structure', severity: 'warn', message: '1100 requests, no folders.' },
        { rule: 'unused_environment_variable', severity: 'warn', message: 'ghost is never used.' },
      ],
    });

    const { findByText, getByLabelText } = render(
      <LintBanner collectionId="cfg:abc" environmentId="staging" />,
    );

    await findByText('1100 requests, no folders.');
    await findByText('ghost is never used.');
    expect(getByLabelText('Collection lint warnings')).toBeTruthy();
    expect(collectionsApi.lintCollection).toHaveBeenCalledWith('cfg:abc', 'staging');
  });

  it('hides a warning after Dismiss and persists the dismissal in ui-store', async () => {
    vi.spyOn(collectionsApi, 'lintCollection').mockResolvedValue({
      warnings: [
        { rule: 'duplicate_request_name', severity: 'warn', message: 'Two "Login" in /Auth.' },
        { rule: 'flat_structure', severity: 'warn', message: '1100 requests, no folders.' },
      ],
    });

    const { findByText, getByLabelText, queryByText } = render(
      <LintBanner collectionId="cfg:xyz" environmentId={null} />,
    );

    await findByText('Two "Login" in /Auth.');
    fireEvent.click(getByLabelText('Dismiss duplicate_request_name warning'));

    await waitFor(() => expect(queryByText('Two "Login" in /Auth.')).toBeNull());
    // The other warning is still visible.
    expect(queryByText('1100 requests, no folders.')).not.toBeNull();
    // And the dismissal lives in the persisted ui-store map under the
    // collection's id, keyed by warning index.
    expect(useUiStore.getState().dismissedLintBanners['cfg:xyz']).toEqual([0]);
  });
});
