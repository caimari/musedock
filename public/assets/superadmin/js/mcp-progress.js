(function () {
    const dialog = document.getElementById('mcp-progress');
    if (!dialog) return;
    const forms = () => [...document.querySelectorAll('[data-mcp-request-form]')];
    const summary = document.getElementById('mcp-progress-summary');
    const list = document.getElementById('mcp-progress-list');
    const spinner = document.getElementById('mcp-progress-spinner');
    const close = document.getElementById('mcp-progress-close');
    let running = false;
    dialog.addEventListener('close', () => { refreshRequests(); window.McpLive?.poll(); });
    close.addEventListener('click', () => dialog.close());
    // La lista se actualiza sola cuando cambia algo de verdad, y lo que estuviera desplegado sigue desplegado.
    let refreshing = false, jobsShown = null;
    const resource = document.querySelector('[data-mcp-resource]')?.dataset.mcpResource;
    async function refreshRequests() {
        if (refreshing || (running && dialog.open)) return;
        refreshing = true;
        try {
            const url = new URL(location.href); url.hash = '';
            const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store'});
            if (!response.ok) return;
            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const panels = [...document.querySelectorAll('[data-mcp-panel="requests"]')];
            const updated = [...html.querySelectorAll('[data-mcp-panel="requests"]')];
            if (updated.length !== panels.length) return;
            const open = [...document.querySelectorAll('[data-mcp-request]')].filter(card => card.querySelector('details[open]')).map(card => card.dataset.mcpRequest);
            panels.forEach((panel, index) => { panel.innerHTML = updated[index].innerHTML; });
            document.querySelectorAll('[data-mcp-request]').forEach(card => { if (open.includes(card.dataset.mcpRequest)) card.querySelector('details').open = true; });
            startCountdowns();
        } catch (_) { /* Keep the last verified state during a network interruption. */ }
        finally { refreshing = false; }
    }
    function startCountdowns() {
        document.querySelectorAll('[data-mcp-expires]').forEach(el => { el.dataset.until = Date.now() + Number(el.dataset.mcpExpires) * 1000; });
        tick();
    }
    function tick() {
        document.querySelectorAll('[data-mcp-expires]').forEach(el => {
            const left = Math.max(0, Math.round((Number(el.dataset.until) - Date.now()) / 1000));
            el.textContent = left >= 3600 ? Math.round(left / 3600) + ' h' : Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
            el.classList.toggle('text-danger', left < 120);
        });
    }
    setInterval(tick, 1000);
    startCountdowns();
    function setCount(el, count) { if (el) { el.textContent = count; el.hidden = !count; } }
    function live(data) {
        const mine = data.pending.filter(item => item.resource === resource);
        setCount(document.querySelector('[data-mcp-pending-count]'), mine.length);
        document.querySelectorAll('[data-mcp-pending-resource]').forEach(el => setCount(el, data.pending.filter(item => item.resource === el.dataset.mcpPendingResource).length));
        const shown = [...document.querySelectorAll('[data-mcp-request]')].map(card => card.dataset.mcpRequest).sort().join();
        const jobs = data.jobs.filter(job => job.resource === resource).map(job => job.id + job.status).sort().join();
        const changed = shown !== mine.map(item => item.id).sort().join() || (jobsShown !== null && jobs !== jobsShown);
        if (running && dialog.open) return;
        jobsShown = jobs;
        if (changed) refreshRequests();
    }
    window.addEventListener('mcp-live', event => live(event.detail));
    if (window.McpLive?.last) live(window.McpLive.last);
    const name = form => form.dataset.label || form.elements.request.value.slice(0, 12);
    async function run(jobs) {
        if (running) return;
        running = true;
        spinner.hidden = false;
        close.disabled = false;
        close.textContent = 'Cerrar (sigue en el servidor y te avisamos al terminar)';
        dialog.showModal();
        list.replaceChildren();
        const rows = jobs.map(job => {
            const row = document.createElement('li');
            row.textContent = name(job.form) + ' — En cola';
            list.append(row);
            return row;
        });
        let completed = 0;
        let failures = 0;
        for (let i = 0; i < jobs.length; i++) {
            const { form, action } = jobs[i];
            const since = Date.now();
            rows[i].textContent = name(form) + ' — Enviando la aprobación…';
            summary.textContent = 'Solicitud ' + (i + 1) + ' de ' + jobs.length + '. Finalizadas: ' + completed + '.';
            const data = new FormData(form);
            data.set('action', action);
            // Controls named "action" shadow the form.action DOM property.
            const endpoint = new URL(form.getAttribute('action') || location.href, location.href);
            endpoint.hash = '';
            try {
                const response = await fetch(endpoint.href, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-MCP-Progress': '1', 'Accept': 'application/json' } });
                if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('Respuesta no verificable. Revisa el estado antes de volver a aprobar.');
                let result = await response.json();
                if (!response.ok || !result.ok) throw new Error(result.error || 'No se pudo completar la solicitud.');
                if (result.result?.status === 'queued') {
                    for (;;) {
                        rows[i].textContent = name(form) + ' — ' + (result.status === 'executing' ? 'En marcha…' : 'En cola; suele empezar en menos de un minuto (' + Math.round((Date.now() - since) / 1000) + ' s)');
                        await new Promise(resolve => setTimeout(resolve, 3000));
                        const poll = new FormData(form);
                        poll.set('action', 'operation_status');
                        const response = await fetch(endpoint.href, { method: 'POST', body: poll, credentials: 'same-origin', headers: { 'X-MCP-Progress': '1', 'Accept': 'application/json' } });
                        if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('No se pudo consultar el estado. La cola permanece en el servidor; recarga para revisarla.');
                        result = await response.json();
                        if (!response.ok || !result.ok) throw new Error(result.error || 'No se pudo consultar el estado.');
                        if (result.status === 'completed') break;
                        if (result.status === 'failed') throw new Error(result.error || 'La operación falló.');
                    }
                }
                rows[i].textContent = name(form) + (action === 'approve' ? ' — Hecho ✓' : ' — Rechazada');
                if (result.result?.media?.url) {
                    const link = document.createElement('a');
                    link.href = result.result.media.url;
                    link.target = '_blank';
                    link.rel = 'noopener noreferrer';
                    link.textContent = ' Ver imagen';
                    rows[i].append(link);
                }
                form.querySelectorAll('button').forEach(button => button.disabled = true);
            } catch (error) {
                failures++;
                rows[i].textContent = name(form) + ' — ' + error.message;
            }
            completed++;
        }
        running = false;
        spinner.hidden = true;
        close.textContent = 'Cerrar';
        summary.textContent = failures ? (completed - failures) + ' correctas y ' + failures + ' con problemas.' : 'Terminado sin problemas.';
    }
    document.addEventListener('submit', event => {
        const form = event.target;
        if (!form.matches('[data-mcp-request-form]')) return;
        event.preventDefault();
        run([{ form, action: event.submitter?.value || 'approve' }]);
    });
    document.addEventListener('click', event => {
        if (!event.target.closest('#mcp-approve-all')) return;
        run(forms().filter(form => !form.querySelector('button').disabled).map(form => ({ form, action: 'approve' })));
    });
})();
