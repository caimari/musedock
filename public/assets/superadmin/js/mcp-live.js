/* Solicitudes MCP en directo: pregunta al panel qué espera aprobación y avisa sin recargar.
   Emite «mcp-live» con {pending, jobs}; lo usan la campana y la pantalla de Conexiones IA. */
(function () {
    const script = document.currentScript;
    const url = script && script.dataset.url;
    if (!url || window.McpLive) return;
    const page = script.dataset.page;
    const known = new Map();
    const store = { get(k) { try { return JSON.parse(sessionStorage.getItem(k)) || []; } catch (_) { return []; } }, set(k, v) { try { sessionStorage.setItem(k, JSON.stringify(v.slice(-200))); } catch (_) {} } };
    const baseTitle = document.title;
    let text = {}, timer = null, busy = false, errors = 0, stopped = false;
    window.McpLive = { last: null, poll, link: item => page + '?resource=' + encodeURIComponent(item.resource) + '#mcp-requests' };

    const style = document.createElement('style');
    style.textContent = '.mcp-live-toasts{position:fixed;right:20px;bottom:20px;z-index:1090;display:flex;flex-direction:column;gap:10px;width:min(370px,calc(100vw - 32px))}.mcp-live-toast{background:#fff;color:#1f2937;border:1px solid #dbe3ee;border-left:4px solid #3b7ddd;border-radius:10px;box-shadow:0 10px 30px #0f172a2e;padding:12px 14px;font-size:.9rem}.mcp-live-toast.is-ok{border-left-color:#1cbb8c}.mcp-live-toast.is-error{border-left-color:#dc3545}.mcp-live-toast strong{display:block;padding-right:22px}.mcp-live-toast p{margin:3px 0 0;color:#64748b;overflow-wrap:anywhere}.mcp-live-toast a{display:inline-block;margin-top:9px}.mcp-live-toast .mcp-live-x{float:right;border:0;background:none;font-size:20px;line-height:1;color:#64748b;padding:0 2px}';
    document.head.append(style);
    const box = document.createElement('div');
    box.className = 'mcp-live-toasts'; box.setAttribute('role', 'status'); box.setAttribute('aria-live', 'polite');
    document.body.append(box);

    function toast(kind, title, body, item, keep) {
        const el = document.createElement('div'); el.className = 'mcp-live-toast ' + kind;
        const x = document.createElement('button'); x.type = 'button'; x.className = 'mcp-live-x'; x.textContent = '×'; x.setAttribute('aria-label', text.close || 'Cerrar'); x.onclick = () => el.remove();
        const strong = document.createElement('strong'); strong.textContent = title;
        const p = document.createElement('p'); p.textContent = body;
        el.append(x, strong, p);
        if (item) { const a = document.createElement('a'); a.className = 'btn btn-sm btn-primary'; a.href = window.McpLive.link(item); a.dataset.mcpLiveLink = item.resource; a.textContent = text.review || 'Revisar'; a.addEventListener('click', () => el.remove()); el.append(a); }
        if (keep) el.dataset.pending = keep;
        box.append(el);
        while (box.childElementCount > 4) box.firstElementChild.remove();
        if (!keep) setTimeout(() => el.remove(), 9000);
    }
    const requestsOpen = resource => { const p = document.querySelector('[data-mcp-resource="' + CSS.escape(resource) + '"] [data-mcp-panel="requests"]'); return !!p && !p.hidden && !document.hidden; };

    function announce(data) {
        const seen = store.get('mcpLiveSeen'), done = store.get('mcpLiveDone');
        const fresh = data.pending.filter(i => !seen.includes(i.id));
        const outside = fresh.filter(i => !requestsOpen(i.resource));
        // Un aviso de algo que ya se aprobó, se rechazó o caducó deja de tener sentido.
        const ids = data.pending.map(i => i.id);
        box.querySelectorAll('[data-pending]').forEach(el => { if (!el.dataset.pending.split(',').some(id => ids.includes(id))) el.remove(); });
        if (outside.length === 1) toast('', text.one, [outside[0].title, outside[0].site, outside[0].client].filter(Boolean).join(' · '), outside[0], outside[0].id);
        else if (outside.length > 1) toast('', text.many.replace('{n}', outside.length), outside.slice(0, 3).map(i => i.title).join(' · '), outside[0], outside.map(i => i.id).join(','));
        if (fresh.length) store.set('mcpLiveSeen', seen.concat(fresh.map(i => i.id)));
        // Resultado: solo de lo que esta persona vio pendiente; lo automático no molesta.
        const dialog = document.getElementById('mcp-progress');
        data.jobs.filter(j => (j.status === 'completed' || j.status === 'failed') && seen.includes(j.id) && !done.includes(j.id)).forEach(j => {
            done.push(j.id);
            if (dialog && dialog.open) return;
            const ok = j.status === 'completed', name = (known.get(j.id) || {}).title || '';
            toast(ok ? 'is-ok' : 'is-error', ok ? text.done : text.failed, ok ? name : [name, j.error].filter(Boolean).join(' · '), ok ? null : j);
        });
        store.set('mcpLiveDone', done);
    }

    async function poll() {
        if (busy || stopped) return;
        busy = true; clearTimeout(timer);
        try {
            const response = await fetch(url + '&known=' + [...known.keys()].slice(-60).join(','), { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (response.status === 401 || response.status === 403 || response.redirected) { stopped = true; return; }
            if (!response.ok) throw new Error(response.status);
            const data = await response.json();
            errors = 0;
            if (!data.enabled) { stopped = true; return; }
            text = data.text;
            data.pending = data.pending.map(item => { if (item.title) known.set(item.id, item); return { ...known.get(item.id), ...item }; });
            window.McpLive.last = data;
            announce(data);
            document.title = (data.pending.length ? '(' + data.pending.length + ') ' : '') + baseTitle;
            window.dispatchEvent(new CustomEvent('mcp-live', { detail: data }));
        } catch (_) { errors++; }
        finally {
            busy = false;
            if (!stopped) timer = setTimeout(poll, Math.min(120000, (document.hidden ? 30000 : document.querySelector('[data-mcp-resource]') ? 5000 : 20000) * (1 + errors)));
        }
    }
    // En la propia pantalla no hace falta recargar: se abre la pestaña.
    document.addEventListener('click', event => {
        const link = event.target.closest('[data-mcp-live-link]');
        if (!link || !document.querySelector('[data-mcp-resource="' + CSS.escape(link.dataset.mcpLiveLink) + '"]')) return;
        event.preventDefault();
        document.querySelector('[data-mcp-tab="requests"]').click();
        document.querySelector('[data-mcp-panel="requests"]').scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
    poll();
})();
