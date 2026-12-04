/*
 * [460] C-13 — « Nowy półprodukt » : jedno krótkie okno, to samo na liście Receptury › Półprodukty, w asystencie nowego
 * produktu (krok Receptura) i w karcie produktu (krok Receptura). Nazwa, grupa, która robi, wydajność partii, przydatność,
 * receptura « od razu » (karta półproduktu, zakładka Receptura) albo « później ». Zapis : POST /ajax/semi-products/quick,
 * jedyne wejście tworzenia półproduktu. Wywołujący decyduje, co dalej (onCreated) ; SemiQuick.follow() = zachowanie domyślne.
 *
 *   SemiQuick.open({root, lang: 'pl'|'fr', forProduct, newTab, onCreated(semi)})
 */
(function () {
    'use strict';

    const L = {
        pl: {
            title: 'Nowy półprodukt', sub: 'Krótkie okno — szczegóły uzupełnisz w karcie produktu.', name: 'Nazwa', group: 'Grupa, która robi',
            group_none: '— nie ustawiono —', batch: 'Wydajność partii', shelf: 'Przydatność', days: 'dni', recipe: 'Receptura',
            now: 'Od razu dodaj składniki (otworzy kartę, zakładka Receptura)', now_tab: 'Od razu dodaj składniki (otworzy kartę w nowej karcie przeglądarki, zakładka Receptura)',
            later: 'Później', cancel: 'Anuluj', save: 'Utwórz półprodukt', saving: 'Zapisywanie…', close: 'Zamknij',
            need_name: 'Wprowadź nazwę.', error: 'Nie udało się zapisać półproduktu.', load_error: 'Nie udało się wczytać grup.',
            batch_help: 'Partia produkcyjna karty (np. 12,5).', unit_pcs: 'szt.',
        },
        fr: {
            title: 'Nouveau semi-fini', sub: 'Fenêtre courte — le reste se complète dans la fiche produit.', name: 'Nom', group: 'Groupe qui le fait',
            group_none: '— non défini —', batch: 'Quantité par lot', shelf: 'Conservation', days: 'jours', recipe: 'Recette',
            now: 'Ajouter les ingrédients tout de suite (ouvre la fiche, onglet Recette)', now_tab: 'Ajouter les ingrédients tout de suite (ouvre la fiche dans un nouvel onglet, onglet Recette)',
            later: 'Plus tard', cancel: 'Annuler', save: 'Créer le semi-fini', saving: 'Enregistrement…', close: 'Fermer',
            need_name: 'Saisissez le nom.', error: 'Le semi-fini n’a pas pu être enregistré.', load_error: 'Les groupes n’ont pas pu être chargés.',
            batch_help: 'Lot de production de la fiche (ex. 12,5).', unit_pcs: 'pcs',
        },
    };
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    let box = null;
    let current = null;
    const groupsByRoot = {};

    function modalOf(el) {
        // Bootstrap tej wersji nie ma getOrCreateInstance.
        return typeof bootstrap === 'undefined' ? null : (bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el));
    }

    function build(t) {
        if (box) box.remove();
        box = document.createElement('div');
        box.className = 'modal fade';
        box.id = 'semiQuickModal';
        box.tabIndex = -1;
        box.setAttribute('aria-labelledby', 'semiQuickTitle');
        box.setAttribute('aria-hidden', 'true');
        box.innerHTML = `<div class="modal-dialog">
            <form class="modal-content" novalidate data-semi-quick-form>
                <div class="modal-header"><div><h5 class="modal-title" id="semiQuickTitle">${esc(t.title)}</h5><p class="at-sub mb-0">${esc(t.sub)}</p></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="${esc(t.close)}"></button></div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label" for="sqName">${esc(t.name)}</label>
                        <input class="form-control" id="sqName" name="name" maxlength="255" required autocomplete="off" aria-describedby="sqNameError">
                        <div class="invalid-feedback" id="sqNameError" data-error="name"></div></div>
                    <div class="mb-3"><label class="form-label" for="sqGroup">${esc(t.group)}</label>
                        <select class="form-select" id="sqGroup" name="group_id"><option value="">${esc(t.group_none)}</option></select>
                        <div class="invalid-feedback" data-error="group_id"></div></div>
                    <div class="row g-2 mb-3">
                        <div class="col"><label class="form-label" for="sqBatch">${esc(t.batch)}</label>
                            <div class="input-group has-validation"><input class="form-control" id="sqBatch" name="batch" inputmode="decimal" autocomplete="off" aria-describedby="sqBatchHelp">
                                <span class="input-group-text">${esc(t.unit_pcs)}</span><div class="invalid-feedback" data-error="batch"></div></div>
                            <div class="form-text" id="sqBatchHelp">${esc(t.batch_help)}</div></div>
                        <div class="col"><label class="form-label" for="sqShelf">${esc(t.shelf)}</label>
                            <div class="input-group has-validation"><input class="form-control" id="sqShelf" name="shelf_life_days" type="number" min="1" max="3650" step="1" inputmode="numeric">
                                <span class="input-group-text">${esc(t.days)}</span><div class="invalid-feedback" data-error="shelf_life_days"></div></div></div>
                    </div>
                    <fieldset class="mb-1"><legend class="form-label fs-6 mb-1">${esc(t.recipe)}</legend>
                        <div class="form-check"><input class="form-check-input" type="radio" name="recipe" id="sqRecipeNow" value="now" checked>
                            <label class="form-check-label" for="sqRecipeNow" data-now-label>${esc(t.now)}</label></div>
                        <div class="form-check"><input class="form-check-input" type="radio" name="recipe" id="sqRecipeLater" value="later">
                            <label class="form-check-label" for="sqRecipeLater">${esc(t.later)}</label></div>
                    </fieldset>
                </div>
                <div class="modal-footer">
                    <span class="at-wizard-hint me-auto" data-hint aria-live="polite"></span>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">${esc(t.cancel)}</button>
                    <button type="submit" class="btn btn-primary" data-save>${esc(t.save)}</button>
                </div>
            </form></div>`;
        document.body.appendChild(box);
        box.querySelector('form').addEventListener('submit', submit);
        // Sans Bootstrap (page d'essai) : fermeture par les boutons.
        box.querySelectorAll('[data-bs-dismiss="modal"]').forEach((b) => b.addEventListener('click', () => { if (!modalOf(box)) hide(); }));
    }

    function hide() {
        const m = modalOf(box);
        if (m) m.hide(); else { box.classList.remove('show'); box.style.display = 'none'; }
    }

    async function groups(root) {
        if (!groupsByRoot[root]) {
            const res = await fetch(root + '/ajax/semi-products/quick', {credentials: 'same-origin', headers: {Accept: 'application/json'}});
            if (!res.ok) throw new Error('groups');
            groupsByRoot[root] = ((await res.json()).data || {}).groups || [];
        }
        return groupsByRoot[root];
    }

    function hint(text, error) {
        const h = box.querySelector('[data-hint]');
        h.textContent = text || '';
        h.classList.toggle('is-error', !!error);
    }

    function fieldErrors(errors) {
        box.querySelectorAll('.is-invalid').forEach((f) => f.classList.remove('is-invalid'));
        box.querySelectorAll('[data-error]').forEach((d) => { d.textContent = ''; });
        Object.entries(errors || {}).forEach(([k, msg]) => {
            const d = box.querySelector(`[data-error="${k}"]`);
            const f = box.querySelector(`[name="${k}"]`);
            if (d) d.textContent = msg;
            if (f) f.classList.add('is-invalid');
        });
    }

    async function open(opts) {
        current = Object.assign({root: '', lang: 'pl', forProduct: null, newTab: false, onCreated: follow}, opts || {});
        current.root = String(current.root || '').replace(/\/$/, '');
        const t = L[current.lang] || L.pl;
        current.t = t;
        build(t);
        box.querySelector('[data-now-label]').textContent = current.newTab ? t.now_tab : t.now;
        const m = modalOf(box);
        if (m) m.show(); else { box.classList.add('show'); box.style.display = 'block'; }
        setTimeout(() => box.querySelector('#sqName').focus(), 200);
        try {
            const sel = box.querySelector('#sqGroup');
            sel.insertAdjacentHTML('beforeend', (await groups(current.root)).map((g) => `<option value="${g.id}">${esc(current.lang === 'fr' && g.name_fr ? g.name_fr : g.name)}</option>`).join(''));
        } catch (e) {
            hint(t.load_error, true);
        }
    }

    async function submit(e) {
        e.preventDefault();
        const t = current.t;
        const f = e.target;
        const v = (n) => f.elements.namedItem(n);
        const name = v('name').value.trim();
        fieldErrors({});
        if (!name) { fieldErrors({name: t.need_name}); hint(t.need_name, true); v('name').focus(); return; }
        const body = {name, group_id: v('group_id').value || null, batch: v('batch').value.trim() || null, shelf_life_days: v('shelf_life_days').value.trim() || null,
            recipe: f.querySelector('[name="recipe"]:checked').value, for_product: current.forProduct || null};
        const btn = f.querySelector('[data-save]');
        btn.disabled = true;
        hint(t.saving);
        let res, payload = null;
        try {
            res = await fetch(current.root + '/ajax/semi-products/quick', {method: 'POST', credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', Accept: 'application/json'}, body: JSON.stringify(body)});
            payload = await res.json().catch(() => null);
        } catch (err) {
            res = {ok: false};
        } finally {
            btn.disabled = false;
        }
        if (!res.ok || !payload || !payload.data) {
            fieldErrors(payload && payload.errors);
            hint((payload && payload.message) || t.error, true);
            return;
        }
        hint('');
        hide();
        const semi = Object.assign({}, payload.data, {message: payload.message});
        current.onCreated(semi, current);
    }

    /** Zachowanie domyślne : « od razu » → karta półproduktu (zakładka Receptura) ; « później » → dalszy krok albo lista. */
    function follow(semi, opts) {
        const root = (opts && opts.root) || '';
        if (semi.recipe === 'now') { location.href = root + semi.card_url; return; }
        if (semi.next) { location.href = root + semi.next; return; }
        location.href = root + '/recipes?type=semi';
    }

    window.SemiQuick = {open, follow};
})();
