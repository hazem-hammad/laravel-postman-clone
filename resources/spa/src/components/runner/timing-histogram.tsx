/**
 * v0.4.2 — pure-SVG histogram of per-request latencies for the run report.
 *
 * No third-party charting deps — `recharts`/`victory` would balloon the
 * SPA bundle for one 80-line widget. 20 fixed buckets across the full
 * timing range; p50/p95/p99 markers as vertical lines with numeric
 * labels above the chart. Accepts `timings: number[]` only — the
 * RunReport component is responsible for filtering out null/errored
 * runs before passing in.
 */

export type TimingHistogramProps = {
  timings: number[];
  width?: number;
  height?: number;
};

const BUCKETS = 20;

export function percentile(sorted: number[], p: number): number {
  if (sorted.length === 0) return 0;
  if (sorted.length === 1) return sorted[0];
  // Nearest-rank method — predictable on small samples (5 runs, p95) and
  // matches Postman's own report behavior. Cap the index so p100 lands
  // on the max instead of overflowing.
  const rank = Math.ceil((p / 100) * sorted.length);
  return sorted[Math.min(sorted.length - 1, Math.max(0, rank - 1))];
}

export function bucketize(values: number[], buckets: number): { counts: number[]; min: number; max: number; bucketWidth: number } {
  if (values.length === 0) {
    return { counts: new Array(buckets).fill(0), min: 0, max: 0, bucketWidth: 0 };
  }
  const min = Math.min(...values);
  const max = Math.max(...values);
  // Degenerate single-value range — drop everything in the first bucket
  // rather than producing NaN buckets.
  if (min === max) {
    const counts = new Array(buckets).fill(0);
    counts[0] = values.length;
    return { counts, min, max, bucketWidth: 0 };
  }
  const bucketWidth = (max - min) / buckets;
  const counts = new Array(buckets).fill(0);
  for (const v of values) {
    // Snap the max value into the last bucket so it doesn't land at
    // index === buckets (off-by-one would lose the slowest request).
    const idx = Math.min(buckets - 1, Math.floor((v - min) / bucketWidth));
    counts[idx]++;
  }
  return { counts, min, max, bucketWidth };
}

export function TimingHistogram({ timings, width = 480, height = 120 }: TimingHistogramProps) {
  if (timings.length === 0) {
    return (
      <div className="text-xs text-fg-subtle px-3 py-2" data-testid="timing-histogram-empty">
        No timing data.
      </div>
    );
  }
  const sorted = [...timings].sort((a, b) => a - b);
  const p50 = percentile(sorted, 50);
  const p95 = percentile(sorted, 95);
  const p99 = percentile(sorted, 99);

  const { counts, min, max } = bucketize(timings, BUCKETS);
  const maxCount = Math.max(...counts, 1);

  const padLeft = 8;
  const padRight = 8;
  const padTop = 22;
  const padBottom = 18;
  const innerW = width - padLeft - padRight;
  const innerH = height - padTop - padBottom;
  const barW = innerW / BUCKETS;

  // Map a millisecond value onto the chart's x-axis. Degenerate
  // (min === max) collapses to a single tick centered in the chart.
  const xOf = (v: number): number => {
    if (max === min) return padLeft + innerW / 2;
    return padLeft + ((v - min) / (max - min)) * innerW;
  };

  return (
    <svg
      role="img"
      aria-label="Request timing distribution"
      width={width}
      height={height}
      viewBox={`0 0 ${width} ${height}`}
      data-testid="timing-histogram"
      data-p50={p50}
      data-p95={p95}
      data-p99={p99}
      className="block"
    >
      {/* Bars */}
      {counts.map((c, i) => {
        const h = (c / maxCount) * innerH;
        const x = padLeft + i * barW;
        const y = padTop + (innerH - h);
        return (
          <rect
            key={i}
            x={x + 1}
            y={y}
            width={Math.max(0, barW - 2)}
            height={h}
            fill="currentColor"
            className="text-accent/60"
          />
        );
      })}
      {/* Baseline */}
      <line
        x1={padLeft}
        y1={padTop + innerH}
        x2={padLeft + innerW}
        y2={padTop + innerH}
        className="text-line-subtle"
        stroke="currentColor"
        strokeWidth={1}
      />
      {/* Percentile markers */}
      <Marker x={xOf(p50)} label={`p50 ${Math.round(p50)}ms`} top={padTop} bottom={padTop + innerH} color="var(--pc-fg-muted)" />
      <Marker x={xOf(p95)} label={`p95 ${Math.round(p95)}ms`} top={padTop} bottom={padTop + innerH} color="var(--pc-status-warn)" />
      <Marker x={xOf(p99)} label={`p99 ${Math.round(p99)}ms`} top={padTop} bottom={padTop + innerH} color="var(--pc-status-error)" />
      {/* X-axis range labels */}
      <text x={padLeft} y={height - 4} fontSize={9} className="fill-current text-fg-subtle">
        {Math.round(min)}ms
      </text>
      <text x={padLeft + innerW} y={height - 4} fontSize={9} textAnchor="end" className="fill-current text-fg-subtle">
        {Math.round(max)}ms
      </text>
    </svg>
  );
}

function Marker({ x, label, top, bottom, color }: { x: number; label: string; top: number; bottom: number; color: string }) {
  return (
    <g>
      <line x1={x} y1={top} x2={x} y2={bottom} stroke={color} strokeWidth={1} strokeDasharray="2,2" />
      <text x={x} y={top - 4} fontSize={9} textAnchor="middle" fill={color}>
        {label}
      </text>
    </g>
  );
}
