import { describe, it, expect, beforeEach } from 'vitest';
import { render } from '@testing-library/react';
import { VariableHighlightedInput } from './variable-highlighted-input';
import { useEnvironmentsStore } from '@/stores/environments-store';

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
});
