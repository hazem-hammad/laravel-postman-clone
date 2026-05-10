import { describe, it, expect, beforeEach } from 'vitest';
import { fireEvent, render } from '@testing-library/react';
import { VariableHighlightedInput } from './variable-highlighted-input';
import { useEnvironmentsStore } from '@/stores/environments-store';
import { useUiStore } from '@/stores/ui-store';

beforeEach(() => {
  useEnvironmentsStore.setState({
    environments: [
      {
        id: 'test',
        variables: [
          { name: 'host', value: 'api.example.com', is_secret: false, source: 'config' },
          { name: 'token', value: 'sk-abc', is_secret: true, source: 'config' },
        ],
      },
    ],
    activeId: 'test',
  });
  useUiStore.setState({ envPanelOpen: false, envPanelFocusVariable: null });
});

describe('VariableHighlightedInput', () => {
  it('renders resolved (green) tokens', () => {
    const { container } = render(
      <VariableHighlightedInput value="https://{{host}}/x" onChange={() => {}} />,
    );
    expect(container.querySelector('span[style*="--pc-var-resolved"]')).toBeTruthy();
  });

  it('renders secret-masked (blue) tokens', () => {
    const { container } = render(
      <VariableHighlightedInput value="Bearer {{token}}" onChange={() => {}} />,
    );
    expect(container.querySelector('span[style*="--pc-var-secret"]')).toBeTruthy();
  });

  it('renders unresolved (red) tokens', () => {
    const { container } = render(
      <VariableHighlightedInput value="{{ghost}}" onChange={() => {}} />,
    );
    expect(container.querySelector('span[style*="--pc-var-missing"]')).toBeTruthy();
  });

  it('highlights variable tokens alongside Arabic content', () => {
    const { container } = render(
      <VariableHighlightedInput value="مرحبا {{host}} بكم" onChange={() => {}} />,
    );
    const tokenSpan = container.querySelector('span[style*="--pc-var-resolved"]');
    expect(tokenSpan).toBeTruthy();
    expect(tokenSpan?.textContent).toBe('{{host}}');
    expect(container.textContent).toContain('مرحبا');
    expect(container.textContent).toContain('بكم');
  });

  it('opens env panel focused on the variable when token is clicked', () => {
    const { container } = render(
      <VariableHighlightedInput value="{{host}}" onChange={() => {}} />,
    );
    const token = container.querySelector(
      'span[style*="--pc-var-resolved"]',
    ) as HTMLElement;
    expect(token).toBeTruthy();
    expect(token.getAttribute('role')).toBe('button');
    expect(token.getAttribute('tabindex')).toBe('0');

    fireEvent.click(token);

    expect(useUiStore.getState().envPanelOpen).toBe(true);
    expect(useUiStore.getState().envPanelFocusVariable).toBe('host');
  });

  it('opens env panel via keyboard activation (Enter) on a token', () => {
    const { container } = render(
      <VariableHighlightedInput value="{{ghost}}" onChange={() => {}} />,
    );
    const token = container.querySelector(
      'span[style*="--pc-var-missing"]',
    ) as HTMLElement;
    expect(token).toBeTruthy();

    fireEvent.keyDown(token, { key: 'Enter' });

    expect(useUiStore.getState().envPanelOpen).toBe(true);
    expect(useUiStore.getState().envPanelFocusVariable).toBe('ghost');
  });
});
