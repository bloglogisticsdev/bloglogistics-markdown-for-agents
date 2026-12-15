/* Administrator-only DNS-AID diagnostic UI. */
(() => {
    'use strict';
    const cfg = window.BLMFADNS;
    const results = document.getElementById('bl-mfa-dns-results');
    const button = document.getElementById('bl-mfa-dns-check');
    const status = document.getElementById('bl-mfa-dns-status');
    if (!cfg || !results || !button || !status) return;
    function render(data) {
        const table = document.createElement('table');
        table.className = 'widefat striped';
        const body = table.createTBody();
        for (const item of data.rows || []) {
            const row = body.insertRow();
            const label = document.createElement('th');
            label.scope = 'row';
            label.textContent = item.label;
            row.appendChild(label);
            const badge = row.insertCell();
            badge.textContent = cfg.labels[item.status] || cfg.labels.unknown;
            badge.className = 'bl-mfa-dns-state-cell';
            const marker = document.createElement('span');
            marker.className = 'bl-mfa-status bl-mfa-status-' + ({ok: 'healthy', warning: 'review', unknown: 'na'}[item.status] || 'na');
            marker.textContent = badge.textContent;
            badge.replaceChildren(marker);
            const detail = row.insertCell();
            detail.textContent = item.detail;
            detail.style.overflowWrap = 'anywhere';
        }
        results.replaceChildren(table);
        status.textContent = cfg.labels.last + ' ' + new Date(data.time * 1000).toLocaleString();
    }
    async function check() {
        if (button.disabled) return;
        button.disabled = true;
        status.textContent = cfg.labels.checking;
        try {
            const body = new URLSearchParams({action: 'bloglogistics_mfa_dns_check', nonce: cfg.nonce});
            const response = await fetch(cfg.url, {method: 'POST', credentials: 'same-origin', body});
            const json = await response.json();
            if (!response.ok || !json.success) throw new Error(json.data?.message || cfg.labels.error);
            render(json.data);
        } catch (err) {
            status.textContent = err.message || cfg.labels.error;
        } finally { button.disabled = false; }
    }
    button.addEventListener('click', check);
    document.getElementById('bl-mfa-dns-copy')?.addEventListener('click', async () => {
        const input = document.getElementById('bl-mfa-dns-records');
        const feedback = document.getElementById('bl-mfa-dns-copy-status');
        try { await navigator.clipboard.writeText(input.value); feedback.textContent = cfg.labels.copied; }
        catch { input.focus(); input.select(); feedback.textContent = cfg.labels.copyError; }
    });
    if (cfg.cache) render(cfg.cache); else check();
})();
