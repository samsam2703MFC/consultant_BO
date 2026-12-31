/*
 * Karty produktów › katalog sieci franczyzowej (wczytywane tylko przy aktywnym połączeniu) : stan każdego produktu, okno
 * porównania ERP / katalog sieci, wysyłka jednego produktu i wysyłka po zapisie. Zapis u sieci zawsze przez okno
 * porównania : widać różnice, zanim cokolwiek się zmieni.
 */
(function () {
    'use strict';
    const FIELDS = ['name', 'active', 'category_name', 'package_size', 'package_unit', 'weight_grams', 'shelf_life_days', 'storage_info', 'preparation_info', 'composition', 'allergens'];
    const BADGE = {matched: 'bg-success', different: 'bg-warning', missing: 'bg-secondary', error: 'bg-danger', unchecked: 'bg-secondary'};

    window.TfbFranchiseCatalog = function (el, api, ui) {
        const {networks, auto, csrf} = JSON.parse(el.dataset.catalog);
        const esc = ui.esc;
        const t = (k, p) => api.t('fc.' + k, p);
        let network = networks[0]?.id ?? null;
        let states = null;
        let box = null;

        const stateOf = (productId) => (states || {})[productId] || null;
        const statusOf = (productId) => stateOf(productId)?.check_status || 'unchecked';
        const date = (v) => v ? new Date(v.replace(' ', 'T')).toLocaleString(api.lang === 'fr' ? 'fr-FR' : 'pl-PL', {dateStyle: 'short', timeStyle: 'short'}) : '—';
        const call = (productId, action, body) => window.api(`/ajax/products/${productId}/${action}`, {method: 'POST', data: {csrf, ...body}});

        /** Stany wybranej sieci (parametr network listy) ; błąd = lista bez stanów, reszta działa. */
        async function load(wanted, fresh) {
            if (!networks.length) return;
            const id = (networks.find(x => String(x.id) === wanted) || networks[0]).id;
            if (states && id === network && !fresh) return;
            network = id;
            states = null;
            const res = await window.api('/ajax/products/catalog-states', {data: {connection_id: id}}).catch(() => ({ok: false}));
            if (network !== id) return;
            if (res.ok) states = res.states; else ui.notify(false, res.message || t('load_error'));
        }

        const options = (list, current) => list.map(([v, label]) => `<option value="${esc(v)}" ${String(current) === String(v) ? 'selected' : ''}>${esc(label)}</option>`).join('');
        function filters(params) {
            if (!networks.length) return '';
            return (networks.length > 1 ? `<select class="form-select form-select-sm" name="network" aria-label="${esc(t('network'))}">${options(networks.map(x => [x.id, x.name]), network)}</select>` : '')
                + `<select class="form-select form-select-sm" name="catalog" aria-label="${esc(t('title'))}">${options([['', `${t('title')}: ${api.t('all')}`], ...Object.keys(BADGE).map(s => [s, `${t('title')}: ${t('status.' + s)}`])], params.get('catalog') || '')}</select>`;
        }
        function badge(productId) {
            if (!states) return '';
            const s = stateOf(productId);
            const status = statusOf(productId);
            return `<div class="small text-muted"><span class="badge ${BADGE[status]}" title="${esc(t('dates', {checked: date(s?.checked_at), sent: date(s?.synced_at)}))}">${esc(t('title'))}: ${esc(t('status.' + status))}</span>${s?.error_text ? ` <span class="text-danger">${esc(t('last_error', {error: s.error_text}))}</span>` : ''}</div>`;
        }
        const menu = () => networks.length ? `<button type="button" role="menuitem" data-catalog-open><i class="bi bi-diagram-3"></i>${esc(t('compare'))}</button>` : '';

        function show(value, field) {
            if (typeof value === 'boolean') return t(value ? 'yes' : 'no');
            if (value === null || value === undefined || value === '') return '—';
            if (field === 'package_unit' && value === 'pcs') return api.t('st.pcs');
            return typeof value === 'number' ? ui.fmt(value, 2, api.lang) : String(value);
        }
        function table({erp, supplier, status}) {
            const rows = FIELDS.map(f => {
                const differs = !supplier || erp[f] !== supplier[f];
                return `<tr class="${differs ? 'table-warning' : ''}"><th scope="row">${esc(t('f.' + f))}${differs ? ` <span class="small fw-normal">(${esc(t('differs'))})</span>` : ''}</th><td class="text-break">${esc(show(erp[f], f))}</td><td class="text-break">${esc(show(supplier?.[f], f))}</td></tr>`;
            }).join('');
            return `<p class="mb-2"><span class="badge ${BADGE[status]}">${esc(t('status.' + status))}</span> ${status === 'missing' ? esc(t('missing_help')) : ''}</p>
                <div class="table-responsive"><table class="table table-sm align-top mb-2"><thead><tr><th></th><th>ERP</th><th>${esc(t('title'))}</th></tr></thead><tbody>${rows}</tbody></table></div>
                <p class="form-text mb-0">${esc(t('no_prices'))}</p>`;
        }

        /** Okno produktu : od razu pobiera dane z sieci ; « Wyślij » pojawia się tylko, gdy coś się różni. changed() = odśwież listę. */
        function open(productId, name, changed) {
            const target = networks.find(x => x.id === network);
            box?.remove();
            box = document.createElement('div');
            box.className = 'modal fade';
            box.tabIndex = -1;
            box.setAttribute('aria-labelledby', 'fcTitle');
            box.innerHTML = `<div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
                <div class="modal-header"><div><h5 class="modal-title" id="fcTitle">${esc(name)}</h5><p class="at-sub mb-0">${esc(t('title'))}: ${esc(target.name)}</p></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="${esc(t('close'))}"></button></div>
                <div class="modal-body"><p data-message class="mb-2" role="status"></p><div data-table></div></div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">${esc(t('close'))}</button>
                    <button type="button" class="btn btn-outline-primary" data-again>${esc(t('again'))}</button>
                    <button type="button" class="btn btn-primary" data-send hidden></button></div></div></div>`;
            document.body.append(box);
            const mine = box;
            const send = box.querySelector('[data-send]');
            const again = box.querySelector('[data-again]');
            const message = box.querySelector('[data-message]');
            const run = async (action) => {
                send.disabled = again.disabled = true;
                message.className = 'mb-2 text-muted';
                message.textContent = t(action === 'compare' ? 'reading' : 'sending');
                const res = await call(productId, action, {connection_id: target.id}).catch(() => ({ok: false, message: t('no_answer')}));
                again.disabled = false;
                message.className = 'mb-2 ' + (res.ok ? 'text-success' : 'text-danger');
                message.textContent = res.message || t('no_answer');
                const c = res.comparison;
                mine.querySelector('[data-table]').innerHTML = c ? table(c) : '';
                send.hidden = !c || c.status === 'matched';
                send.disabled = false;
                if (c) send.textContent = t(c.status === 'missing' ? 'add' : 'update');
                if (res.state && states && network === target.id) { states[productId] = res.state; changed(); }
            };
            again.addEventListener('click', () => run('compare'));
            send.addEventListener('click', () => run('synchronize'));
            box.addEventListener('hidden.bs.modal', () => { mine.remove(); if (box === mine) box = null; });
            new bootstrap.Modal(box).show();
            run('compare');
        }

        /** Po zapisie produktu w ERP (przełącznik « wysyłka po zapisie ») : ERP już zapisał, błąd sieci tylko ostrzega. */
        async function afterSave(productId) {
            states = null;
            if (!auto.length || !productId) return;
            const res = await call(productId, 'publish-saved', {}).catch(() => ({ok: false}));
            if (!res.skipped) ui.notify(!!res.ok, res.message || t('save_unknown'));
        }
        const notice = () => auto.length ? `<p class="form-text tfb-full"><i class="bi bi-diagram-3" aria-hidden="true"></i> ${esc(t('auto_notice', {names: auto.join(', ')}))}</p>` : '';

        return {load, filters, badge, menu, open, afterSave, notice, matches: (productId, status) => !status || !states || statusOf(productId) === status};
    };
})();
