@once
<script>
// Live status for translations being made in the background. Nothing here blocks the
// page: the admin keeps working while a small spinner shows what is still in progress.
//  1. The message after saving English: each language still "being translated" shows a
//     spinner and changes by itself to "waiting for review" / "up to date" / "failed".
//  2. Overview and All translations: when the amount of open work changes, the data
//     on the page is refreshed quietly (never while you are typing or a menu is open).
(() => {
  const URL_PROGRESS = @json(route('translation-engine.progress'));
  const DELAY = (age) => (age < 120000 ? 4000 : 12000); // poll slower once it has taken a while
  const GIVE_UP = 20 * 60 * 1000;

  const get = async (query) => {
    const response = await fetch(URL_PROGRESS + query, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
    if (!response.ok) throw new Error('status');
    return response.json();
  };

  const loop = (step) => {
    const started = Date.now();
    const tick = async () => {
      if (Date.now() - started > GIVE_UP) return;
      if (!document.hidden) {
        try { if ((await step()) === false) return; } catch (e) { /* try again next time */ }
      }
      setTimeout(tick, DELAY(Date.now() - started));
    };
    setTimeout(tick, DELAY(0));
  };

  const init = () => {
  // 1. The message after saving.
  const notice = document.querySelector('[data-tr-notice]');
  if (notice && !notice.dataset.live) {
    notice.dataset.live = '1';
    const ids = notice.dataset.trNotice;
    loop(async () => {
      if (!notice.isConnected) return false;
      const { summary } = await get('?ids=' + encodeURIComponent(ids));
      if (!summary) return false;
      const items = notice.querySelectorAll('li');
      summary.lines.forEach((line, i) => {
        const li = items[i];
        if (!li) return;
        li.className = 'tr-notice-' + line.state;
        li.querySelector('span').textContent = line.text;
      });
      const review = notice.querySelector('[data-tr-review]');
      if (review) { if (summary.link) { review.href = summary.link; review.hidden = false; } else { review.hidden = true; } } // nothing waiting any more: no button
      if (!summary.busy) { notice.removeAttribute('aria-busy'); return false; }
    });
  }

  // 2. Pages that list work: refresh quietly when the amount of open work changes.
  const region = document.querySelector('[data-tr-live-region]');
  if (region && !region.dataset.live) {
    region.dataset.live = '1';
    let last = null;
    loop(async () => {
      if (!region.isConnected) return false;
      const { open } = await get('');
      if (last === null) { last = open; if (!document.querySelector('.tr-state-queued')) return false; return; }
      if (open === last) return;
      last = open;
      const typing = document.activeElement && /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName);
      if (typing) return;
      const response = await fetch(window.location.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (!response.ok || response.redirected) return;
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      const next = page.querySelector('[data-tr-live-region]');
      const current = document.querySelector('[data-tr-live-region]');
      if (next && current) current.innerHTML = next.innerHTML;
      if (open === 0) return false;
    });
  }
  };
  // The page content may be swapped in place (tabs): every run of this script checks again.
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
</script>
@endonce
