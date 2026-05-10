import { describe, it, expect, beforeEach } from 'vitest';
import { render } from '@testing-library/react';
import { JsonCodeArea } from './json-code-area';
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

describe('JsonCodeArea variable highlighting', () => {
  it('renders {{var}} as a colored token, not raw text', () => {
    const json = '{"host": "{{host}}"}';
    const { container } = render(<JsonCodeArea value={json} onChange={() => {}} />);
    const tokenSpan = container.querySelector('span[style*="--pc-var-resolved"]');
    expect(tokenSpan).toBeTruthy();
    expect(tokenSpan?.textContent).toBe('{{host}}');
  });

  it('preserves JSON syntax coloring around variable tokens', () => {
    const json = '{"host": "{{host}}"}';
    const { container } = render(<JsonCodeArea value={json} onChange={() => {}} />);
    expect(container.textContent).toContain('"host"');
    expect(container.textContent).toContain('{{host}}');
  });

  it('renders {{secret}} as a blue masked token', () => {
    const json = '{"auth": "Bearer {{token}}"}';
    const { container } = render(<JsonCodeArea value={json} onChange={() => {}} />);
    const tokenSpan = container.querySelector('span[style*="--pc-var-secret"]');
    expect(tokenSpan).toBeTruthy();
    expect(tokenSpan?.textContent).toBe('{{token}}');
  });

  it('renders unresolved {{ghost}} as a red token', () => {
    const json = '{"x": "{{ghost}}"}';
    const { container } = render(<JsonCodeArea value={json} onChange={() => {}} />);
    const tokenSpan = container.querySelector('span[style*="--pc-var-missing"]');
    expect(tokenSpan).toBeTruthy();
    expect(tokenSpan?.textContent).toBe('{{ghost}}');
  });

  it('highlights variable tokens inside Arabic JSON content', () => {
    const json = '{"اسم": "{{host}}"}';
    const { container } = render(<JsonCodeArea value={json} onChange={() => {}} />);
    const tokenSpan = container.querySelector('span[style*="--pc-var-resolved"]');
    expect(tokenSpan).toBeTruthy();
    expect(tokenSpan?.textContent).toBe('{{host}}');
    expect(container.textContent).toContain('اسم');
  });
});
