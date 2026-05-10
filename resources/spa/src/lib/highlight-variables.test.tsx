import { describe, it, expect } from 'vitest';
import { tokenizeWithVariables, type VarMap } from './highlight-variables';

const vars: VarMap = new Map([
  ['host', { value: 'api.example.com', isSecret: false, source: 'config' }],
  ['token', { value: 'sk-abc', isSecret: true, source: 'config' }],
]);

describe('tokenizeWithVariables', () => {
  it('emits resolved tokens for non-secret hits', () => {
    const tokens = tokenizeWithVariables('https://{{host}}/x', vars);
    expect(tokens).toMatchSnapshot();
  });

  it('emits secret-masked tokens', () => {
    const tokens = tokenizeWithVariables('Bearer {{token}}', vars);
    const tok = tokens.find((t) => t.type === 'var');
    expect(tok).toMatchObject({ resolved: true, isSecret: true });
  });

  it('emits unresolved tokens for missing names', () => {
    const tokens = tokenizeWithVariables('{{ghost}}', vars);
    const tok = tokens.find((t) => t.type === 'var');
    expect(tok).toMatchObject({ resolved: false, isSecret: false });
  });

  it('handles RTL Arabic text around tokens', () => {
    const tokens = tokenizeWithVariables('مرحبا {{host}} وداعا', vars);
    expect(tokens.map((t) => t.text)).toEqual(['مرحبا ', '{{host}}', ' وداعا']);
  });
});
