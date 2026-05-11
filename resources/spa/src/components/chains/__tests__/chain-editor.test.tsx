import { describe, it, expect, beforeEach, vi } from 'vitest';
import { fireEvent, render, waitFor } from '@testing-library/react';
import { ChainEditor } from '../chain-editor';
import * as chainsApi from '@/api/chains';

beforeEach(() => {
  vi.restoreAllMocks();
});

function makeChain(): chainsApi.Chain {
  return {
    id: 'login-flow',
    name: 'Login flow',
    steps: [
      { type: 'request', name: 'Login', request_id: 'auth-login' },
      { type: 'extract', name: 'Grab token', jsonpath: '$.token', as: 'token' },
      { type: 'delay', name: 'Pause', ms: 100 },
    ],
  };
}

describe('ChainEditor', () => {
  it('renders the loaded chain steps', async () => {
    vi.spyOn(chainsApi, 'getChain').mockResolvedValue(makeChain());
    const { findAllByTestId, getByTestId } = render(<ChainEditor chainId="login-flow" />);
    const cards = await findAllByTestId('chain-step-card');
    expect(cards).toHaveLength(3);
    expect(getByTestId('chain-name-input')).toBeTruthy();
    expect((getByTestId('chain-name-input') as HTMLInputElement).value).toBe('Login flow');
    expect(cards[0].getAttribute('data-step-type')).toBe('request');
    expect(cards[1].getAttribute('data-step-type')).toBe('extract');
    expect(cards[2].getAttribute('data-step-type')).toBe('delay');
  });

  it('appends a new step when an add-step button is clicked', async () => {
    vi.spyOn(chainsApi, 'getChain').mockResolvedValue(makeChain());
    const { findAllByTestId, getByTestId } = render(<ChainEditor chainId="login-flow" />);
    await findAllByTestId('chain-step-card');

    fireEvent.click(getByTestId('chain-add-step-set'));

    await waitFor(() => {
      const cards = document.querySelectorAll('[data-testid="chain-step-card"]');
      expect(cards.length).toBe(4);
      expect(cards[cards.length - 1].getAttribute('data-step-type')).toBe('set');
    });
  });

  it('removes a step when the remove button is clicked', async () => {
    vi.spyOn(chainsApi, 'getChain').mockResolvedValue(makeChain());
    const { findAllByTestId } = render(<ChainEditor chainId="login-flow" />);
    const cards = await findAllByTestId('chain-step-card');
    const removeBtn = cards[1].querySelector('[data-testid="chain-step-remove"]') as HTMLButtonElement;
    expect(removeBtn).toBeTruthy();

    fireEvent.click(removeBtn);

    await waitFor(() => {
      const remaining = document.querySelectorAll('[data-testid="chain-step-card"]');
      expect(remaining.length).toBe(2);
      expect(remaining[0].getAttribute('data-step-type')).toBe('request');
      expect(remaining[1].getAttribute('data-step-type')).toBe('delay');
    });
  });

  it('reorders steps via drag-and-drop and PUTs the new order on Save', async () => {
    vi.spyOn(chainsApi, 'getChain').mockResolvedValue(makeChain());
    const saveSpy = vi
      .spyOn(chainsApi, 'saveChain')
      .mockResolvedValue({ data: makeChain(), warning: null });

    const { findAllByTestId, getByTestId } = render(<ChainEditor chainId="login-flow" />);
    const cards = await findAllByTestId('chain-step-card');
    expect(cards.map((c) => c.getAttribute('data-step-type'))).toEqual(['request', 'extract', 'delay']);

    // Simulate dragging card[0] (request) onto card[2] (delay).
    const data = new Map<string, string>();
    const dt = {
      effectAllowed: '',
      dropEffect: '',
      setData(key: string, value: string) {
        data.set(key, value);
      },
      getData(key: string) {
        return data.get(key) ?? '';
      },
    } as unknown as DataTransfer;

    fireEvent.dragStart(cards[0], { dataTransfer: dt });
    fireEvent.dragOver(cards[2], { dataTransfer: dt });
    fireEvent.drop(cards[2], { dataTransfer: dt });

    await waitFor(() => {
      const reordered = document.querySelectorAll('[data-testid="chain-step-card"]');
      const types = Array.from(reordered).map((c) => c.getAttribute('data-step-type'));
      expect(types).toEqual(['extract', 'delay', 'request']);
    });

    // Save and inspect the payload to confirm the new order round-trips.
    fireEvent.click(getByTestId('chain-save-btn'));
    await waitFor(() => expect(saveSpy).toHaveBeenCalled());
    const [chainIdArg, chainArg] = saveSpy.mock.calls[0];
    expect(chainIdArg).toBe('login-flow');
    expect(chainArg.steps.map((s) => s.type)).toEqual(['extract', 'delay', 'request']);
  });

  it('edits a step name inline', async () => {
    vi.spyOn(chainsApi, 'getChain').mockResolvedValue(makeChain());
    const { findAllByTestId } = render(<ChainEditor chainId="login-flow" />);
    const cards = await findAllByTestId('chain-step-card');
    const nameInput = cards[0].querySelector('[data-testid="chain-step-name-input"]') as HTMLInputElement;
    expect(nameInput.value).toBe('Login');

    fireEvent.change(nameInput, { target: { value: 'Authenticate' } });

    await waitFor(() => {
      const updated = document.querySelectorAll('[data-testid="chain-step-card"]')[0];
      const input = updated.querySelector('[data-testid="chain-step-name-input"]') as HTMLInputElement;
      expect(input.value).toBe('Authenticate');
    });
  });
});
