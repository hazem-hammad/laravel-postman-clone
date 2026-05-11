import { describe, it, expect } from 'vitest';
import { render } from '@testing-library/react';
import { ResponseStatusBar } from '../response-status-bar';

const baseResult = {
  status: 200,
  headers: {},
  body: '{}',
  body_truncated: false,
  size_bytes: 2,
  timing_ms: 5,
  error_kind: null,
  error_message: null,
};

describe('ResponseStatusBar pass/fail signal', () => {
  it('renders a green pass band when evaluation passes', () => {
    const { container } = render(
      <ResponseStatusBar
        result={{
          ...baseResult,
          evaluation: {
            passed: true,
            outcomes: [
              { id: 'a', matcher: 'status', operator: 'equals', expected: 200, actual: 200, ok: true, reason: null },
            ],
            extracted: {},
          },
        }}
      />,
    );
    expect(container.querySelector('[data-pf-strip="pass"]')).toBeTruthy();
  });

  it('renders a red fail band when any assertion fails', () => {
    const { container } = render(
      <ResponseStatusBar
        result={{
          ...baseResult,
          evaluation: {
            passed: false,
            outcomes: [
              { id: 'a', matcher: 'status', operator: 'equals', expected: 200, actual: 500, ok: false, reason: 'expected 200, got 500' },
            ],
            extracted: {},
          },
        }}
      />,
    );
    expect(container.querySelector('[data-pf-strip="fail"]')).toBeTruthy();
  });

  it('renders no strip when evaluation is null', () => {
    const { container } = render(<ResponseStatusBar result={{ ...baseResult, evaluation: null }} />);
    expect(container.querySelector('[data-pf-strip]')).toBeFalsy();
  });
});
