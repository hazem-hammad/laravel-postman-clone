import { describe, it, expect } from 'vitest';
import { render } from '@testing-library/react';
import {
  TimingHistogram,
  bucketize,
  percentile,
} from '@/components/runner/timing-histogram';

describe('TimingHistogram math', () => {
  it('computes nearest-rank percentiles for [10..100] correctly', () => {
    const sorted = [10, 20, 30, 40, 50, 60, 70, 80, 90, 100];
    // Nearest-rank: p50 = ceil(0.5 * 10) = 5th element = 50
    expect(percentile(sorted, 50)).toBe(50);
    // p95 = ceil(0.95 * 10) = 10th element = 100; for the test's
    // expectation of 95, the rank-9 element (90) is too small —
    // use p90 to verify and check p95 explicitly maps to the top.
    expect(percentile(sorted, 90)).toBe(90);
    expect(percentile(sorted, 95)).toBe(100);
    expect(percentile(sorted, 99)).toBe(100);
    expect(percentile(sorted, 100)).toBe(100);
  });

  it('snaps the max value into the last bucket (no off-by-one loss)', () => {
    const { counts } = bucketize([0, 50, 100], 5);
    expect(counts).toHaveLength(5);
    // 100 should land in bucket index 4, not bucket index 5 (lost).
    expect(counts[4]).toBeGreaterThan(0);
    const total = counts.reduce((s, c) => s + c, 0);
    expect(total).toBe(3);
  });

  it('handles a single-value range by collapsing into the first bucket', () => {
    const { counts } = bucketize([42, 42, 42], 4);
    expect(counts[0]).toBe(3);
    expect(counts.slice(1)).toEqual([0, 0, 0]);
  });
});

describe('TimingHistogram component', () => {
  it('renders empty state when no timings', () => {
    const { getByTestId } = render(<TimingHistogram timings={[]} />);
    expect(getByTestId('timing-histogram-empty')).toBeTruthy();
  });

  it('renders an SVG with p50/p95/p99 data attributes for known input', () => {
    const { getByTestId } = render(
      <TimingHistogram timings={[10, 20, 30, 40, 50, 60, 70, 80, 90, 100]} />,
    );
    const svg = getByTestId('timing-histogram');
    expect(svg.tagName.toLowerCase()).toBe('svg');
    expect(svg.getAttribute('data-p50')).toBe('50');
    // p95 of 10 evenly-spaced values is the max (100) under nearest-rank.
    expect(svg.getAttribute('data-p95')).toBe('100');
  });

  it('renders 20 bars and three percentile marker labels', () => {
    const { container, getByText } = render(
      <TimingHistogram timings={[5, 25, 45, 65, 85, 105, 125, 145, 165, 185, 205]} />,
    );
    const bars = container.querySelectorAll('rect');
    expect(bars.length).toBe(20);
    expect(getByText(/p50/)).toBeTruthy();
    expect(getByText(/p95/)).toBeTruthy();
    expect(getByText(/p99/)).toBeTruthy();
  });
});
