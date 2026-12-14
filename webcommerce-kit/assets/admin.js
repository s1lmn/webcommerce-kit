(() => {
  'use strict';
  const root = document.querySelector('.wck');
  if (!root) return;
  root.addEventListener('submit', event => {
    const form = event.target;
    if (form.dataset.confirm && !window.confirm(wckSettings.confirm)) {
      event.preventDefault();
      return;
    }
    if (!['errors', 'export'].includes(form.elements.command.value)) {
      form.setAttribute('aria-busy', 'true');
      form.querySelector('button').disabled = true;
    }
  });
  const status = root.querySelector('.wck-progress[data-status="running"]');
  if (!status) return;
  async function poll() {
    try {
      const response = await fetch(status.dataset.url, {
        headers: { 'X-WP-Nonce': wckSettings.nonce },
        credentials: 'same-origin',
        cache: 'no-store',
        signal: AbortSignal.timeout(12000)
      });
      if (!response.ok) throw new Error('job fetch failed');
      const job = await response.json();
      if (job.status !== 'running') {
        window.location.reload();
        return;
      }
      const done = Number(job.done) + Number(job.failed);
      status.querySelector('progress').value = done;
      status.querySelector('strong').textContent = done + ' / ' + job.total;
      window.setTimeout(poll, 2500);
    } catch {
      status.querySelector('strong').textContent = wckSettings.error;
    }
  }
  window.setTimeout(poll, 2000);
})();
