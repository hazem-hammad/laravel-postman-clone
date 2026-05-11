// Best-effort prewarm of the Monaco editor bundle so the first real mount
// (request body editor, response viewer) doesn't pay the full chunk +
// worker-init cost on the critical path. Runs only when the browser is
// genuinely idle so we don't compete with the user's first interaction.
export function schedulePrewarm(): void {
  if (typeof window === 'undefined') return;
  if (typeof window.requestIdleCallback !== 'function') return;

  let done = false;
  window.requestIdleCallback(async (deadline) => {
    if (done) return;
    // If the browser is already busy, bail — we'll get another chance
    // when the user actually opens an editor, and a slow prewarm here
    // would actively hurt input latency.
    if (deadline.timeRemaining() < 5) return;
    done = true;

    let host: HTMLDivElement | null = null;
    try {
      const mod = await import('@monaco-editor/react');
      // Touch the loader's `loader` export, which is what kicks off the
      // monaco-editor core download + AMD bootstrap. We don't actually
      // need to mount a React tree — just resolving the loader is enough
      // to warm Vite's module graph and the browser's HTTP cache.
      const loader = (mod as { loader?: { init?: () => Promise<unknown> } }).loader;
      if (loader && typeof loader.init === 'function') {
        await loader.init();
      }
      // Reserve an off-screen host in case future Monaco versions require
      // a live DOM node to finish worker setup. Cheap and harmless.
      host = document.createElement('div');
      Object.assign(host.style, {
        position: 'absolute',
        top: '-9999px',
        width: '1px',
        height: '1px',
        visibility: 'hidden',
      });
      host.setAttribute('aria-hidden', 'true');
      document.body.appendChild(host);
    } catch {
      // Prewarm is purely an optimization — never let it surface errors.
    } finally {
      if (host && host.parentNode) host.parentNode.removeChild(host);
    }
  });
}
