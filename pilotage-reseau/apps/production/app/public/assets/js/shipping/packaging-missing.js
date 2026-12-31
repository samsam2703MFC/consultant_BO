// Wysyłki i dokumenty : okno « Uzupełnij » (braki BDO zapisanej wysyłki), utworzenie ewidencji BDO, dane PPWR.
// GET  /ajax/shipments/{id}/packaging-evidence/missing-items        pozycje z brakami
// PATCH /ajax/shipments/{id}/packaging-evidence/items/{pozycja}     dane wpisane ręcznie
// POST /ajax/shipments/{id}/packaging-evidence/complete             braki z bieżącej receptury i kartoteki surowca
(() => {
    'use strict';
    const modalEl = document.getElementById('packagingMissingModal');
    if (!modalEl) return;
    const ROOT = document.getElementById('generatedDocsTable')?.dataset.root || '';
    const list = document.getElementById('packagingMissingList');
    const errorBox = document.getElementById('packagingMissingError');
    const recalc = document.getElementById('packagingMissingRecalculate');
    const tpl = document.getElementById('packagingMissingRow');
    const ISSUES = {
        MISSING_RECIPE: ['Brak receptury', 'Dodaj recepturę do produktu, potem kliknij « Uzupełnij z bieżących danych ».'],
        MISSING_PACKAGING: ['Brak opakowania w recepturze', 'Dodaj element opakowania do receptury (surowiec oznaczony jako część opakowania), potem kliknij « Uzupełnij z bieżących danych ».'],
        MISSING_CATEGORY: ['Brak kategorii BDO albo rodzaju użycia', ''],
        MISSING_WEIGHT: ['Brak masy jednej sztuki', ''],
    };
    let shipmentId = null, busy = false, modal = null;

    async function call(method, path, body) {
        let response, data;
        try {
            response = await fetch(ROOT + path, {method, credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json'}, body: body === undefined ? undefined : JSON.stringify(body)});
            data = await response.json();
        } catch (_) {
            throw new Error('Nie udało się połączyć z serwerem. Spróbuj ponownie.');
        }
        if (!response.ok) throw new Error(data.message || 'Nie udało się zapisać danych.');
        return data;
    }
    // Jedna czynność naraz : wszystkie przyciski okna są wyłączone do odpowiedzi serwera.
    async function once(action) {
        if (busy) return;
        busy = true;
        errorBox.hidden = true;
        modalEl.querySelectorAll('button:not([data-bs-dismiss])').forEach(b => { b.disabled = true; });
        try {
            await action();
        } catch (e) {
            errorBox.textContent = e.message;
            errorBox.hidden = false;
        } finally {
            busy = false;
            modalEl.querySelectorAll('button').forEach(b => { b.disabled = false; });
        }
    }
    async function ask(title, text, confirmText, denyText) {
        if (typeof Swal === 'undefined') return confirm(title + '\n' + text) ? 'yes' : 'cancel';
        const r = await Swal.fire({title, text, icon: 'question', allowOutsideClick: false, showCancelButton: true, showDenyButton: !!denyText, confirmButtonText: confirmText, denyButtonText: denyText || '', denyButtonColor: '#6b625c', cancelButtonText: 'Anuluj', target: modalEl.classList.contains('show') ? modalEl : document.body});
        return r.isConfirmed ? 'yes' : (r.isDenied ? 'no' : 'cancel');
    }

    function row(item) {
        const form = tpl.content.firstElementChild.cloneNode(true);
        const f = name => form.querySelector(`[data-f="${name}"]`);
        const [label, help] = ISSUES[item.issue] || [item.issue, ''];
        f('material').textContent = item.material_name || item.product_name;
        f('product').textContent = item.material_name ? item.product_name : '';
        f('issue').textContent = label;
        if (!item.editable) {
            f('fields').remove();
            f('help').hidden = false;
            f('help').textContent = help || 'Tego surowca nie ma już w kartotece. Popraw recepturę produktu, potem kliknij « Uzupełnij z bieżących danych ».';
            const link = document.createElement('a');
            link.href = `${ROOT}/products/${item.id_product}/edit`;
            link.target = '_blank';
            link.rel = 'noopener';
            link.className = 'd-inline-block mt-1';
            link.textContent = 'Otwórz produkt';
            f('help').append(document.createElement('br'), link);
            return form;
        }
        const field = name => form.elements.namedItem(name);
        field('bdo_material_category').value = item.defaults.bdo_material_category || '';
        field('packaging_usage_type').value = item.defaults.packaging_usage_type || '';
        field('packaging_unit_weight_g').value = item.defaults.packaging_unit_weight_g ? String(Number(item.defaults.packaging_unit_weight_g)).replace('.', ',') : '';
        f('weight').hidden = !item.requires_unit_weight;
        form.addEventListener('submit', event => {
            event.preventDefault();
            once(async () => {
                const weight = field('packaging_unit_weight_g').value.trim().replace(',', '.');
                const values = {bdo_material_category: field('bdo_material_category').value, packaging_usage_type: field('packaging_usage_type').value,
                    packaging_unit_weight_g: item.requires_unit_weight ? weight : null, update_material: field('update_material').checked};
                if (!values.bdo_material_category || !values.packaging_usage_type) throw new Error('Wybierz kategorię BDO oraz rodzaj użycia.');
                if (item.requires_unit_weight && !(Number(weight) > 0)) throw new Error('Podaj masę jednej sztuki większą od 0 g.');
                // Nadpisanie : tylko gdy kartoteka ma już inne dane niż wpisane.
                const d = item.defaults, other = (a, b) => a !== null && a !== '' && a !== undefined && String(a) !== String(b);
                const overwrites = other(d.bdo_material_category, values.bdo_material_category) || other(d.packaging_usage_type, values.packaging_usage_type)
                    || (item.requires_unit_weight && Number(d.packaging_unit_weight_g) > 0 && Number(d.packaging_unit_weight_g) !== Number(weight));
                if (values.update_material && item.material_has_existing_data && overwrites) {
                    const answer = await ask('Nadpisać dane w kartotece surowca?', 'Surowiec « ' + (item.material_name || '') + ' » ma już inne dane opakowania.', 'Nadpisz kartotekę', 'Tylko ta wysyłka');
                    if (answer === 'cancel') return;
                    values.update_material = answer === 'yes';
                }
                const r = await call('PATCH', `/ajax/shipments/${shipmentId}/packaging-evidence/items/${item.id}`, values);
                showSnack(true, '', r.message);
                refreshCell(shipmentId, r.data.remaining);
                await load();
            });
        });
        return form;
    }

    async function load() {
        const items = (await call('GET', `/ajax/shipments/${shipmentId}/packaging-evidence/missing-items`)).data;
        list.replaceChildren(...items.map(row));
        recalc.hidden = items.length === 0;
        if (!items.length) {
            const done = document.createElement('p');
            done.className = 'at-note at-note-safe mb-0';
            done.textContent = 'Ewidencja BDO tej wysyłki jest kompletna. Możesz pobrać PDF z listy.';
            list.append(done);
        }
        refreshCell(shipmentId, items.length);
    }
    function refreshCell(id, remaining) {
        const box = document.getElementById('bdo-missing-' + id);
        if (!box) return;
        if (remaining > 0) box.querySelector('.badge').textContent = 'Braki: ' + remaining;
        else box.remove();
    }

    window.openPackagingMissing = (id, label) => {
        if (busy) return;
        shipmentId = id;
        document.getElementById('packagingMissingShipment').textContent = label;
        list.textContent = 'Wczytywanie…';
        modal ||= new bootstrap.Modal(modalEl);
        modal.show();
        once(async () => {
            try { await load(); } catch (e) { list.textContent = ''; throw e; }
        });
    };
    recalc.addEventListener('click', () => once(async () => {
        const r = await call('POST', `/ajax/shipments/${shipmentId}/packaging-evidence/complete`, {});
        await load();
        showSnack(r.data.remaining === 0 || r.data.updated > 0, r.message, r.message);
    }));

    window.createBdoEvidence = async (id, button) => {
        if (button.disabled) return;
        if (await ask('Utworzyć ewidencję BDO?', 'Zostanie wyliczona z bieżącej receptury i bieżących danych opakowań, nie z dnia wysyłki.', 'Utwórz') !== 'yes') return;
        button.disabled = true;
        try {
            await call('POST', `/ajax/shipments/${id}/packaging-evidence/current-data`, {});
            location.reload();
        } catch (e) {
            showSnack(false, e.message);
            button.disabled = false;
        }
    };

    // Raport PPWR : utworzenie (brak danych) albo uzupełnienie braków ; pozycje kompletne zostają bez zmian.
    window.createPpwrEvidence = async (id, button) => {
        if (button.disabled) return;
        if (await ask('Uzupełnić dane PPWR?', 'Brakujące dane zostaną wzięte z bieżącej receptury i profili PPWR. Kompletne pozycje zostają bez zmian.', 'Uzupełnij') !== 'yes') return;
        button.disabled = true;
        try {
            const r = await call('POST', `/ajax/shipments/${id}/ppwr-evidence/current-data`, {});
            const action = document.getElementById('ppwr-action-' + id), status = document.getElementById('ppwr-status-' + id), missing = document.getElementById('ppwr-missing-' + id);
            action.textContent = 'PPWR (PDF)';
            action.onclick = () => downloadPpwr(id);
            status.className = 'small ' + (r.data.reconstructed ? 'text-warning' : 'text-success');
            status.textContent = r.data.reconstructed ? 'Dane bieżące' : 'Dane z dnia wysyłki';
            missing.hidden = r.data.remaining === 0;
            missing.querySelector('.badge').textContent = 'Braki: ' + r.data.remaining;
            if (r.data.remaining > 0 && typeof Swal !== 'undefined') await Swal.fire({icon: 'warning', title: 'Brakuje danych surowców', text: r.message, confirmButtonText: 'OK'});
            else showSnack(r.data.remaining === 0, r.message, r.message);
            downloadPpwr(id);
        } catch (e) {
            showSnack(false, e.message);
        } finally {
            button.disabled = false;
        }
    };
})();
