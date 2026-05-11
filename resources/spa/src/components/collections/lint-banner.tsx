import { useEffect, useState } from 'react';
import type { CollectionLintWarning } from '@/api/types';
import { lintCollection } from '@/api/collections';
import { useUiStore } from '@/stores/ui-store';

/**
 * v0.7.9 — Non-modal lint banner rendered above the request editor when
 * the active tab is bound to a collection. Fetches `/collections/{id}/lint`
 * on mount (and whenever the collection id or active environment
 * changes) and renders one row per warning that hasn't been dismissed
 * for this collection.
 *
 * The banner is intentionally advisory and unobtrusive:
 *   - Per-warning dismiss persists in {@link useUiStore} keyed by the
 *     collection id; refreshing the page does not bring dismissed
 *     warnings back. Re-opening the collection in a different
 *     environment re-fetches, but the dismissed-indices map persists.
 *   - No spinner / no error state — a fetch failure silently renders
 *     nothing. Lint is a nice-to-have; broken lint must never get in
 *     the way of running requests.
 */
export function LintBanner({
  collectionId,
  environmentId,
}: {
  collectionId: string;
  environmentId: string | null;
}) {
  const [warnings, setWarnings] = useState<CollectionLintWarning[]>([]);
  const dismiss = useUiStore((s) => s.dismissLintWarning);
  // Subscribe to the whole map so the banner re-renders when *any*
  // warning is dismissed — `isLintWarningDismissed` is a getter, not
  // reactive on its own.
  const dismissedMap = useUiStore((s) => s.dismissedLintBanners);

  useEffect(() => {
    let cancelled = false;
    lintCollection(collectionId, environmentId)
      .then((res) => {
        if (!cancelled) setWarnings(res.warnings);
      })
      .catch(() => {
        if (!cancelled) setWarnings([]);
      });
    return () => {
      cancelled = true;
    };
  }, [collectionId, environmentId]);

  const dismissed = dismissedMap[collectionId] ?? [];
  const visible = warnings
    .map((w, i) => ({ warning: w, index: i }))
    .filter(({ index }) => !dismissed.includes(index));

  if (visible.length === 0) return null;

  return (
    <div
      role="alert"
      aria-label="Collection lint warnings"
      data-testid="lint-banner"
      className="border-b border-amber-300/60 bg-amber-50 text-amber-900"
    >
      {visible.map(({ warning, index }) => (
        <div
          key={`${warning.rule}-${index}`}
          className="flex items-start gap-3 px-3 py-2 text-sm"
        >
          <span
            aria-hidden
            className="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber-200 text-xs font-semibold"
          >
            !
          </span>
          <div className="flex-1">
            <span className="font-medium capitalize">
              {warning.rule.replace(/_/g, ' ')}
            </span>
            <span className="ml-2">{warning.message}</span>
          </div>
          <button
            type="button"
            aria-label={`Dismiss ${warning.rule} warning`}
            onClick={() => dismiss(collectionId, index)}
            className="shrink-0 rounded px-2 py-0.5 text-xs hover:bg-amber-100"
          >
            Dismiss
          </button>
        </div>
      ))}
    </div>
  );
}
