import { describe, it, expect } from 'vitest';
import { render } from '@testing-library/react';
import { AssertionsPanel } from '../assertions-panel';
import type { EvaluationResult } from '@/api/types';

const evalPassing: EvaluationResult = {
  passed: true,
  outcomes: [
    { id: 'a1', matcher: 'status', operator: 'equals', expected: 200, actual: 200, ok: true, reason: null },
  ],
  extracted: {},
};

const evalMixed: EvaluationResult = {
  passed: false,
  outcomes: [
    { id: 'a1', matcher: 'status', operator: 'equals', expected: 200, actual: 200, ok: true, reason: null },
    { id: 'a2', matcher: 'body.json', operator: 'equals', expected: 'a@b', actual: 'a@c', ok: false, reason: 'expected a@b, got a@c' },
  ],
  extracted: {},
};

describe('AssertionsPanel', () => {
  it('renders nothing when evaluation is null', () => {
    const { container } = render(<AssertionsPanel evaluation={null} />);
    expect(container.textContent).toMatch(/no assertions/i);
  });

  it('renders all passing rows in green', () => {
    const { container } = render(<AssertionsPanel evaluation={evalPassing} />);
    expect(container.querySelector('[data-pf="pass"]')).toBeTruthy();
  });

  it('shows reason for failing assertions', () => {
    const { container } = render(<AssertionsPanel evaluation={evalMixed} />);
    expect(container.textContent).toContain('expected a@b, got a@c');
    expect(container.querySelector('[data-pf="fail"]')).toBeTruthy();
  });
});
