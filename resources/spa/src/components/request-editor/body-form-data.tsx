import type { FormDataRow } from '@/api/types';
import { VariableHighlightedInput } from '@/components/variable-highlighted-input';

type Props = {
  rows: FormDataRow[];
  onChange: (rows: FormDataRow[]) => void;
};

/**
 * Multipart form-data editor. Each row carries a key, a `text` or `file`
 * type toggle, and the corresponding value (string for text, browser
 * `File` for file). The trailing empty row mirrors the KeyValueTable
 * pattern — typing into it materialises a real row.
 */
export function BodyFormData({ rows, onChange }: Props) {
  const all: FormDataRow[] = [
    ...rows,
    { key: '', value: '', type: 'text', disabled: false },
  ];

  const update = (i: number, patch: Partial<FormDataRow>) => {
    const next = all.map((r, j) => (j === i ? { ...r, ...patch } : r));
    onChange(
      next.filter(
        (r, idx) =>
          idx < next.length - 1 ||
          r.key !== '' ||
          r.value !== '' ||
          r.file != null,
      ),
    );
  };

  const remove = (i: number) => {
    onChange(rows.filter((_, j) => j !== i));
  };

  return (
    <table className="w-full text-sm">
      <thead className="text-[10px] text-fg-subtle text-left uppercase tracking-wide bg-surface-2">
        <tr>
          <th className="w-8"></th>
          <th className="px-2 py-1.5 font-medium">Key</th>
          <th className="px-2 py-1.5 font-medium w-24">Type</th>
          <th className="px-2 py-1.5 font-medium">Value</th>
          <th className="w-8"></th>
        </tr>
      </thead>
      <tbody>
        {all.map((row, i) => {
          const isTrailer = i === all.length - 1;
          return (
            <tr
              key={i}
              className={`border-t border-line-subtle ${row.disabled ? 'opacity-50' : ''}`}
            >
              <td className="px-2 py-0.5 text-center">
                {!isTrailer ? (
                  <input
                    type="checkbox"
                    checked={!row.disabled}
                    onChange={(e) => update(i, { disabled: !e.target.checked })}
                    className="accent-accent"
                  />
                ) : null}
              </td>
              <td className="px-2 py-0.5">
                <VariableHighlightedInput
                  value={row.key}
                  onChange={(next) => update(i, { key: next })}
                  placeholder="Form field key"
                  compact
                  className="w-full"
                />
              </td>
              <td className="px-2 py-0.5">
                <select
                  aria-label={`row ${i} type`}
                  value={row.type}
                  onChange={(e) =>
                    update(i, {
                      type: e.target.value as 'text' | 'file',
                      // Switching between text and file clears the value of
                      // the previous shape so we don't leak file refs into
                      // text fields or vice versa.
                      value: '',
                      file: null,
                      filename: undefined,
                    })
                  }
                  className="bg-surface-2 border border-line-subtle rounded-md px-2 py-1 text-xs text-fg outline-none focus:border-line"
                >
                  <option value="text">text</option>
                  <option value="file">file</option>
                </select>
              </td>
              <td className="px-2 py-0.5">
                {row.type === 'file' ? (
                  <div className="flex items-center gap-2">
                    <input
                      type="file"
                      aria-label={`row ${i} file`}
                      onChange={(e) => {
                        const f = e.target.files?.[0] ?? null;
                        update(i, {
                          file: f,
                          filename: f?.name,
                          value: f?.name ?? '',
                        });
                      }}
                      className="text-xs text-fg-muted file:mr-2 file:rounded file:border file:border-line-subtle file:bg-surface-2 file:px-2 file:py-0.5 file:text-xs file:text-fg"
                    />
                    {row.filename && !row.file ? (
                      <span className="text-[11px] text-fg-subtle italic">
                        {row.filename} (re-attach after reload)
                      </span>
                    ) : null}
                  </div>
                ) : (
                  <VariableHighlightedInput
                    value={row.value}
                    onChange={(next) => update(i, { value: next })}
                    placeholder="value"
                    compact
                    className="w-full"
                  />
                )}
              </td>
              <td className="px-2 py-0.5 text-center">
                {!isTrailer ? (
                  <button
                    onClick={() => remove(i)}
                    className="text-fg-subtle hover:text-status-error text-base leading-none"
                    aria-label="Remove row"
                  >
                    ×
                  </button>
                ) : null}
              </td>
            </tr>
          );
        })}
      </tbody>
    </table>
  );
}
