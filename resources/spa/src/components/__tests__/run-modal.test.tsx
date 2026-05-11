import { describe, it, expect, beforeEach, vi } from 'vitest';
import { fireEvent, render, waitFor } from '@testing-library/react';
import { RunModal } from '@/components/runner/run-modal';
import { useRunSessionsStore } from '@/stores/run-sessions-store';
import * as runSessionsApi from '@/api/run-sessions';

beforeEach(() => {
  useRunSessionsStore.getState().reset();
  vi.restoreAllMocks();
});

describe('RunModal', () => {
  it('renders the pre-flight form and dispatches createRunSession on Run', async () => {
    const create = vi
      .spyOn(runSessionsApi, 'createRunSession')
      .mockResolvedValue({ id: 1, stream_url: '/x', options: { bail: false, filter: null, iterations: 1 } });
    vi.spyOn(runSessionsApi, 'streamRunSession').mockReturnValue({ close: vi.fn() } as unknown as EventSource);

    const { getByText, getByRole } = render(
      <RunModal target={{ collectionId: 'c1', label: 'Run collection: Auth' }} onClose={() => {}} />,
    );

    expect(getByText('Run collection: Auth')).toBeTruthy();
    fireEvent.click(getByText('Run'));

    await waitFor(() => expect(create).toHaveBeenCalled());
    const call = create.mock.calls[0][0];
    expect(call.collection_id).toBe('c1');
    // After start(), status flips to running — modal swaps to progress body.
    expect(getByRole('dialog')).toBeTruthy();
  });
});
