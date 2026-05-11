import '@testing-library/jest-dom/vitest';
import { expect } from 'vitest';
import { toHaveNoViolations } from 'jest-axe';

// jest-axe ships its own matcher; register it against Vitest's `expect` so
// `expect(...).toHaveNoViolations()` works in the v0.7.6 a11y suite. The
// matcher is framework-agnostic — under the hood it just calls axe-core on
// the rendered DOM and asserts the `violations` array is empty.
expect.extend(toHaveNoViolations);

(globalThis as any).window ||= {};
(window as any).__POSTMAN_CLONE__ = {
  theme: { primary_color: '#0B5FFF', primary_text: '#FFFFFF', app_name: 'Postman Clone' },
  route_prefix: 'postman',
};
