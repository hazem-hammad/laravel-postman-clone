import type { EvaluationResult } from '@/api/types';

export function AssertionsPanel({ evaluation }: { evaluation: EvaluationResult | null }) {
  if (!evaluation || evaluation.outcomes.length === 0) {
    return <div className="p-3 text-xs text-fg-subtle">No assertions declared.</div>;
  }
  return (
    <table className="w-full text-xs">
      <thead className="text-[10px] uppercase tracking-wide text-fg-subtle bg-surface-2">
        <tr>
          <th scope="col" className="px-3 py-1.5 text-left w-12">Pass</th>
          <th scope="col" className="px-3 py-1.5 text-left w-32">Matcher</th>
          <th scope="col" className="px-3 py-1.5 text-left w-32">Operator</th>
          <th scope="col" className="px-3 py-1.5 text-left">Expected</th>
          <th scope="col" className="px-3 py-1.5 text-left">Actual / reason</th>
        </tr>
      </thead>
      <tbody>
        {evaluation.outcomes.map((o) => (
          <tr
            key={o.id}
            className="border-t border-line-subtle"
            data-pf={o.ok ? 'pass' : 'fail'}
            style={{
              background: o.ok ? 'var(--pc-status-success-bg)' : 'var(--pc-status-error-bg)',
            }}
          >
            <td
              className="px-3 py-1.5"
              style={{ color: o.ok ? 'var(--pc-status-success)' : 'var(--pc-status-error)' }}
            >
              {o.ok ? '✓' : '✗'}
            </td>
            <td className="px-3 py-1.5 font-mono text-fg">{o.matcher}</td>
            <td className="px-3 py-1.5 font-mono text-fg-muted">{o.operator}</td>
            <td className="px-3 py-1.5 font-mono text-fg break-all">{JSON.stringify(o.expected)}</td>
            <td className="px-3 py-1.5 text-fg break-all">
              {o.ok ? (
                <span className="font-mono">{JSON.stringify(o.actual)}</span>
              ) : (
                <span style={{ color: 'var(--pc-status-error)' }}>
                  {o.reason ?? `got ${JSON.stringify(o.actual)}`}
                </span>
              )}
            </td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}
