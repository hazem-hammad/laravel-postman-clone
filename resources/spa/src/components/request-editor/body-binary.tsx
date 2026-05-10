type Props = {
  file: File | null;
  filename: string | null;
  onChange: (file: File | null) => void;
};

/**
 * Binary body picker. Stores the selected `File` in tab state directly;
 * the `sendRun` API turns that into a multipart upload at request time.
 * Persisted state keeps `filename` for display, but the `File` blob does
 * not survive a reload — a hint nudges the user to re-attach.
 */
export function BodyBinary({ file, filename, onChange }: Props) {
  return (
    <div className="flex flex-col gap-2 text-xs">
      <label className="text-fg-muted">Binary file:</label>
      <input
        type="file"
        aria-label="binary body file"
        onChange={(e) => onChange(e.target.files?.[0] ?? null)}
        className="text-xs text-fg-muted file:mr-2 file:rounded file:border file:border-line-subtle file:bg-surface-2 file:px-2 file:py-0.5 file:text-xs file:text-fg"
      />
      {file ? (
        <p className="text-[11px] text-fg-subtle">
          {file.name} ({file.size.toLocaleString()} bytes)
        </p>
      ) : filename ? (
        <p className="text-[11px] text-fg-subtle italic">
          {filename} (re-attach after reload)
        </p>
      ) : (
        <p className="text-[11px] text-fg-subtle">No file selected.</p>
      )}
    </div>
  );
}
