// [465] Asystent « Instrukcja receptury » (makiety 1 i 2), jak asystent SOP : 1 Opis (receptura, produkty, stan, wersja),
// 2 Etapy (zdjęcie z tabletu na żywo, plik albo zrzut Ctrl+V, tytuł, opis, oznaczenie HACCP / BHP / jakość, czas, kontrola),
// 3 Jakość (wzorce « Dobry » / « Niedobry » z powodem, powody proponowane na tablecie), 4 Zatwierdź (nowa wersja na tablecie).
// Pola tekstowe etapów i wzorców mają data-spell / data-spell-label : panel « Popraw pisownię » (spell-panel.js, lot C).
(() => {
    const app = document.getElementById('instrEditor');
    const boot = document.getElementById('instrBoot');
    if (!app || !boot || !window.tw) return;
    const esc = tw.esc;
    const STEPS = ['Opis', 'Etapy', 'Jakość', 'Zatwierdź'];
    const TAGS = [['', '—'], ['haccp', 'HACCP'], ['bhp', 'BHP'], ['quality', 'Jakość']];
    const CONTROLS = [['none', '—'], ['check', 'odhaczenie'], ['value', 'wartość w zakresie'], ['photo', 'zdjęcie przy wykonaniu']];
    const KIND = {good: 'Dobry', bad: 'Niedobry'};
    const MAX_REFS = 6;
    const BACK = {semi: ['Półprodukty', '/recipes?type=semi'], product: ['Produkty', '/recipes'], composition: ['Kompozycje', '/recipes?type=composition']};
    // [465] B2 : température (°C), humidité (%) et phase (prep = receptura, finish = wykończenie, saisie sur la tablette « Nowy produkt »).
    const blank = () => ({title: '', body: '', tag: '', minutes: '', control: 'none', value_min: '', value_max: '', value_unit: '', photo_id: null, photo: null, temp_c: '', humidity_pct: '', phase: 'prep'});
    const PHASES = [['prep', 'receptura'], ['finish', 'wykończenie']];
    let S = JSON.parse(boot.textContent).instruction;
    let step = Number((location.hash.match(/step=(\d)/) || [])[1]) || 1;
    let active = 0;               // etap zaznaczony (Ctrl+V wkleja do niego)
    let pasteKind = 'good';       // Jakość : kolumna, do której Ctrl+V dodaje zdjęcie
    let dirty = false;
    let hint = false;

    // --- Zdjęcia : zmniejszenie w przeglądarce (dłuższy bok 1600 px) ; zrzut ekranu PNG zostaje PNG, gdy nie za duży. ---------
    async function toDataUrl(file) {
        const bmp = await createImageBitmap(file);
        const scale = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
        const c = document.createElement('canvas');
        c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale);
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
        ctx.drawImage(bmp, 0, 0, c.width, c.height);
        if (file.type === 'image/png') { const png = c.toDataURL('image/png'); if (png.length < 3_000_000) return png; }
        return c.toDataURL('image/jpeg', 0.85);
    }
    async function upload(file) {
        if (!file || !file.type.startsWith('image/')) { at.notify(false, 'To nie jest obraz.'); return null; }
        const res = await tw.post('/ajax/recipe-instructions/photos', {photo: await toDataUrl(file)});
        return res.ok ? res.data.id : null;
    }
    async function stepPhoto(i, file) {
        const id = await upload(file);
        if (!id) return;
        collect();
        S.steps[i].photo_id = id;
        S.steps[i].photo = {source: 'desk', by: null, at: null};
        dirty = true;
        at.notify(true, `Etap ${i + 1} : zdjęcie dodane.`);
        render();
    }
    async function refPhoto(kind, file) {
        if (S.quality.filter(q => q.kind === kind).length >= MAX_REFS) { at.notify(false, `Najwyżej ${MAX_REFS} zdjęć « ${KIND[kind]} ».`); return; }
        const id = await upload(file);
        if (!id) return;
        collect();
        S.quality.push({kind, photo_id: id, caption: '', reason_code: kind === 'bad' ? '' : null, photo: {source: 'desk', by: null, at: null}});
        dirty = true;
        at.notify(true, `« ${KIND[kind]} » : zdjęcie dodane.`);
        render();
    }
    document.addEventListener('paste', (e) => {
        if (step !== 2 && step !== 3) return;
        const item = [...(e.clipboardData?.items || [])].find(x => x.type.startsWith('image/'));
        if (!item) return;
        e.preventDefault();
        if (step === 2) stepPhoto(active, item.getAsFile()); else refPhoto(pasteKind, item.getAsFile());
    });

    const photoUrl = (id) => `${at.root}/recipe-instructions/photo/${id}`;
    const pad = (n) => String(n).padStart(2, '0');
    /** « 10:31 » dziś, « 3.12 » innego dnia. */
    function when(dt, withTime) {
        if (!dt) return '';
        const d = new Date(dt.replace(' ', 'T'));
        if (isNaN(d)) return '';
        const today = new Date();
        const same = d.toDateString() === today.toDateString();
        const hm = `${d.getHours()}:${pad(d.getMinutes())}`;
        if (same) return withTime === 'long' ? `dziś ${hm}` : hm;
        return `${d.getDate()}.${pad(d.getMonth() + 1)}` + (withTime === 'long' ? ` ${hm}` : '');
    }
    const source = (p) => p && p.source === 'tablet' ? `<span class="ri-src"><i class="bi bi-tablet"></i> tablet${p.by ? ' · ' + esc(p.by) : ''}${p.at ? ' · ' + esc(when(p.at)) : ''}</span>` : '';
    const options = (list, cur) => list.map(([k, l]) => `<option value="${k}" ${String(cur ?? '') === k ? 'selected' : ''}>${esc(l)}</option>`).join('');
    const num = (v) => v === null || v === undefined ? '' : String(v).replace('.', ',');
    const spellBtn = `<button type="button" class="btn btn-sm btn-outline-primary" data-spell-open="#instrEditor"><i class="bi bi-spellcheck"></i> Popraw pisownię</button>`;
    const kioskBtn = `<button type="button" class="btn btn-sm btn-light" data-kiosk-hint aria-expanded="${hint}"><i class="bi bi-tablet"></i> Nagraj na tablecie</button>`;
    const kioskHint = () => `<div class="ri-hint"><i class="bi bi-tablet"></i><div><b>Nagrywanie na tablecie.</b> Kucharz otwiera na tablecie grupy zakładkę
        <b>Receptury</b>, wybiera tę recepturę i nagrywa etapy na żywo : zdjęcie aparatem tabletu, tytuł, czas — także zdjęcia « Dobry » / « Niedobry ».
        Nagrania trafiają tutaj do szkicu, z nazwiskiem i godziną. Zespół na tablecie widzi tylko wersję zatwierdzoną w kroku « Zatwierdź ».</div></div>`;

    function stepCard(s, i) {
        const n = i + 1;
        const valueRow = s.control === 'value' ? `<div class="row3"><input class="form-control form-control-sm" data-s="value_min" inputmode="decimal" placeholder="min" value="${esc(num(s.value_min))}" aria-label="Etap ${n} : minimum">
            <input class="form-control form-control-sm" data-s="value_max" inputmode="decimal" placeholder="maks" value="${esc(num(s.value_max))}" aria-label="Etap ${n} : maksimum">
            <input class="form-control form-control-sm" data-s="value_unit" placeholder="°C" maxlength="16" value="${esc(s.value_unit ?? '')}" aria-label="Etap ${n} : jednostka"></div>` : '';
        return `<div class="ri-card ${i === active ? 'on' : ''}" data-i="${i}">
            <div class="ri-num"><b>${n}</b><button type="button" data-up title="Wyżej" aria-label="Etap ${n} wyżej"><i class="bi bi-arrow-up"></i></button><button type="button" data-down title="Niżej" aria-label="Etap ${n} niżej"><i class="bi bi-arrow-down"></i></button><button type="button" class="del" data-del title="Usuń etap" aria-label="Usuń etap ${n}"><i class="bi bi-trash"></i></button></div>
            <div><div class="ri-ph ${s.photo_id ? 'has' : ''}" data-pick tabindex="0" role="button" aria-label="Etap ${n} : zdjęcie">${s.photo_id
                ? `<img src="${photoUrl(s.photo_id)}" alt=""><button type="button" class="x" data-nophoto>usuń</button>`
                : '<span><i class="bi bi-camera fs-4 d-block"></i>Zdjęcie : plik albo<br><b>Ctrl+V</b> wkleja tutaj</span>'}</div>
                <input type="file" accept="image/*" data-file hidden>${source(s.photo)}</div>
            <div class="ri-txt"><input class="form-control" data-s="title" maxlength="200" placeholder="Co zrobić (np. Odważ mąkę, wodę, sól i masło)" value="${esc(s.title)}"
                    data-spell data-spell-label="Etap ${n} · tytuł" aria-label="Etap ${n} : tytuł">
                <textarea class="form-control" data-s="body" rows="3" maxlength="4000" placeholder="Szczegóły : temperatury, na co uważać…"
                    data-spell data-spell-label="Etap ${n} · opis" aria-label="Etap ${n} : opis">${esc(s.body || '')}</textarea></div>
            <div class="ri-side">
                <label>Oznaczenie</label><select class="form-select form-select-sm" data-s="tag" aria-label="Etap ${n} : oznaczenie">${options(TAGS, s.tag)}</select>
                <label>Czas etapu (min)</label><input class="form-control form-control-sm" data-s="minutes" inputmode="numeric" value="${esc(s.minutes ?? '')}" aria-label="Etap ${n} : czas w minutach">
                <div class="ri-clim"><label>°C<input class="form-control form-control-sm" data-s="temp_c" inputmode="decimal" value="${esc(num(s.temp_c))}" aria-label="Etap ${n} : temperatura °C"></label>
                    <label>wilg. %<input class="form-control form-control-sm" data-s="humidity_pct" inputmode="numeric" value="${esc(s.humidity_pct ?? '')}" aria-label="Etap ${n} : wilgotność %"></label></div>
                <label>Faza</label><select class="form-select form-select-sm" data-s="phase" aria-label="Etap ${n} : faza">${options(PHASES, s.phase || 'prep')}</select>
                <label>Kontrola</label><select class="form-select form-select-sm" data-s="control" aria-label="Etap ${n} : kontrola">${options(CONTROLS, s.control)}</select>
                ${valueRow}
            </div></div>`;
    }

    function refCard(q, idx, n) {
        const label = `Jakość · ${KIND[q.kind]} ${n}`;
        return `<div class="ri-ref" data-q="${idx}"><div class="ri-ph has"><img src="${photoUrl(q.photo_id)}" alt=""><button type="button" class="x" data-noref>usuń</button></div>
            <div class="cap">${q.kind === 'bad' ? `<select class="form-select form-select-sm why" data-r="reason_code" aria-label="${esc(label)} : powód">
                    <option value="">— powód —</option>${S.reason_list.map(r => `<option value="${esc(r.code)}" ${q.reason_code === r.code ? 'selected' : ''}>${esc(r.label_pl)}</option>`).join('')}</select>` : ''}
                <textarea class="form-control" data-r="caption" rows="2" maxlength="300" placeholder="${q.kind === 'good' ? 'Co jest dobrze (np. złoty, równy kolor)' : 'Co nie tak i dlaczego'}"
                    data-spell data-spell-label="${esc(label)} · opis" aria-label="${esc(label)} : opis">${esc(q.caption || '')}</textarea>${source(q.photo)}</div></div>`;
    }

    function column(kind) {
        const refs = S.quality.map((q, idx) => [q, idx]).filter(([q]) => q.kind === kind);
        // Rząd pełny (3, 6…) : przycisk « Dodaj » jako wąski pasek pod zdjęciami, inaczej kafelek obok nich.
        const slim = refs.length && refs.length % 3 === 0;
        const add = refs.length < MAX_REFS ? `<div class="ri-ref add ${slim ? 'slim' : ''} ${pasteKind === kind ? 'on' : ''}" data-add-ref="${kind}" tabindex="0" role="button" aria-label="Dodaj zdjęcie « ${KIND[kind]} »">
            <div><i class="bi bi-camera"></i><span>Dodaj zdjęcie</span><small>plik albo Ctrl+V</small></div><input type="file" accept="image/*" data-ref-file="${kind}" hidden></div>` : '';
        return `<div class="${kind}"><h5><i class="bi ${kind === 'good' ? 'bi-check-square-fill' : 'bi-x-square-fill'}"></i> ${kind === 'good' ? 'Dobry — tak ma wyglądać' : 'Niedobry — z powodem'}</h5>
            <div class="ri-grid">${refs.map(([q, idx], k) => refCard(q, idx, k + 1)).join('')}${add}</div></div>`;
    }

    function tiles() {
        const photos = S.steps.filter(s => s.photo_id).length;
        const good = S.quality.filter(q => q.kind === 'good').length, bad = S.quality.length - good;
        return `<div class="ri-sum"><div><span>Etapy</span><b>${S.steps.length}</b><small>${photos} ze zdjęciem</small></div>
            <div><span>Wzorce jakości</span><b>${good} + ${bad}</b><small>dobry + niedobry</small></div>
            <div><span>Stan</span><b>${esc(S.state_label)}</b><small>${S.updated_by ? 'ostatnia zmiana : ' + esc(S.updated_by) : ''}</small></div>
            <div><span>Na tablecie</span><b>${S.version ? 'v' + S.version : '—'}</b><small>${S.version ? `${S.published_steps} ${tw.plural(S.published_steps, 'etap', 'etapy', 'etapów')}${S.approved_by ? ' · ' + esc(S.approved_by) : ''}` : 'jeszcze nie zatwierdzona'}</small></div></div>`;
    }

    function body() {
        if (step === 1) {
            const r = S.recipe;
            const typeLabel = {semi: 'półprodukt', product: 'produkt gotowy', composition: 'kompozycja'}[r.type] || '';
            return `<p class="tw-lead"><b>${esc(r.name)}</b> · ${esc(typeLabel)} — instrukcja należy do receptury : te same etapy dla każdego produktu z tą recepturą.</p>
                ${tiles()}
                ${r.products.length ? `<div class="small text-muted">Produkty z tą recepturą (karta produktu pokazuje te etapy)</div><div class="ri-prod">${r.products.map(p => `<a class="btn btn-sm btn-light" href="${at.root}/workshop/products#/product/${p.id}"><i class="bi bi-card-text"></i> ${esc(p.name)}</a>`).join('')}</div>` : ''}
                ${S.state === 'changed' ? tw.alert(`Zmieniona od v${S.version} — tablet nadal pokazuje v${S.version}, dopóki nowa wersja nie zostanie zatwierdzona.`, '', 'bi-pencil-square') : ''}
                ${S.state === 'draft' ? tw.alert('Szkic — zespół zobaczy instrukcję na tablecie dopiero po zatwierdzeniu (krok 4).', 'info', 'bi-info-square') : ''}
                ${kioskHint()}`;
        }
        if (step === 2) return `<div class="ri-bar"><p class="tw-lead">Jedno polecenie na etap. Zdjęcie : z tabletu (na żywo), aparat albo plik, Ctrl+V.</p><span class="ri-sp"></span>${spellBtn}${kioskBtn}</div>
            ${hint ? kioskHint() : ''}
            ${S.steps.length ? S.steps.map(stepCard).join('') : '<p class="tw-empty">Brak etapów — dodaj pierwszy albo nagraj go na tablecie.</p>'}
            <button type="button" class="btn btn-sm btn-light" data-add><i class="bi bi-plus-lg"></i> Dodaj etap</button>`;
        if (step === 3) return `<div class="ri-bar"><p class="tw-lead">Wzorce do kontroli jakości : co jest dobre, co nie i dlaczego. Najwyżej ${MAX_REFS} + ${MAX_REFS} zdjęć.</p><span class="ri-sp"></span>${spellBtn}</div>
            <div class="ri-q">${column('good')}${column('bad')}</div>
            <div class="ri-crit"><b style="font-size:14px">Powody « Niedobry » tego produktu</b> <span class="text-muted small">— lista wspólna, ten produkt używa zaznaczonych ; przyciski na tablecie</span>
                <div class="ri-chips">${S.reason_list.map(r => { const on = S.reasons.includes(r.code); return `<label class="ri-chip ${on ? 'on' : ''}"><input type="checkbox" data-reason="${esc(r.code)}" ${on ? 'checked' : ''}> ${esc(r.label_pl)}</label>`; }).join('')}</div></div>`;
        const noPhoto = S.steps.filter(s => !s.photo_id).length;
        const badNoReason = S.quality.filter(q => q.kind === 'bad' && !q.reason_code).length;
        const final = S.state === 'approved';
        return `${tiles()}
            ${!S.steps.length ? tw.alert('Instrukcja bez etapów — dodaj co najmniej jeden etap (krok 2).', '', 'bi-exclamation-triangle') : ''}
            ${noPhoto && S.steps.length ? tw.alert(`${noPhoto} ${tw.plural(noPhoto, 'etap', 'etapy', 'etapów')} bez zdjęcia — zdjęcie ułatwia pracę zespołu.`, 'info', 'bi-camera') : ''}
            ${badNoReason ? tw.alert(`${badNoReason} ${tw.plural(badNoReason, 'zdjęcie', 'zdjęcia', 'zdjęć')} « Niedobry » bez powodu — wybierz powód (krok 3).`, '', 'bi-exclamation-triangle') : ''}
            ${!S.quality.length ? tw.alert('Brak wzorców jakości — kontrola na tablecie nie pokaże zdjęć « Dobry » / « Niedobry ».', 'info', 'bi-images') : ''}
            <p class="tw-lead">${final ? `Wersja v${S.version} obowiązuje i jest na tablecie — brak zmian do zatwierdzenia.`
                : `Zatwierdzenie : wersja v${S.version + 1} trafia na tablet (zakładka Receptury i kontrola jakości)${S.version ? ` w miejsce v${S.version}` : ''}.`}</p>`;
    }

    // --- Zbieranie pól (także po « Popraw pisownię », które ustawia wartości i wysyła input / change). -----------------------
    function collect() {
        app.querySelectorAll('.ri-card').forEach(card => {
            const s = S.steps[Number(card.dataset.i)];
            if (s) card.querySelectorAll('[data-s]').forEach(el => { s[el.dataset.s] = el.value; });
        });
        app.querySelectorAll('[data-q]').forEach(card => {
            const q = S.quality[Number(card.dataset.q)];
            if (q) card.querySelectorAll('[data-r]').forEach(el => { q[el.dataset.r] = el.value; });
        });
        if (step === 3) S.reasons = [...app.querySelectorAll('[data-reason]')].filter(i => i.checked).map(i => i.dataset.reason);
    }

    async function save() {
        collect();
        const res = await tw.post(`/ajax/recipe-instructions/${S.recipe.id}`, {
            steps: S.steps.map(({title, body, tag, minutes, control, value_min, value_max, value_unit, photo_id, temp_c, humidity_pct, phase}) =>
                ({title, body, tag, minutes, control, value_min, value_max, value_unit, photo_id, temp_c, humidity_pct, phase})),
            quality: S.quality.map(({kind, photo_id, caption, reason_code}) => ({kind, photo_id, caption, reason_code})),
            reasons: S.reasons,
        }, 'PUT');
        if (!res.ok) return false;
        S = res.data;
        active = Math.min(active, Math.max(0, S.steps.length - 1));
        dirty = false;
        return true;
    }

    function next() {
        if (step < 4) return {label: 'Dalej', attr: 'data-next'};
        const final = S.state === 'approved';
        return {label: final ? `Obowiązuje v${S.version} — brak zmian` : `Zatwierdź wersję v${S.version + 1}`, attr: 'data-approve', final: true, disabled: final || !S.steps.length};
    }

    function render() {
        const sub = [`krok ${step} z 4`, S.state_label, S.updated_at && S.updated_by ? `ostatnia zmiana : ${S.updated_by}, ${when(S.updated_at, 'long')}` : ''].filter(Boolean).join(' · ');
        app.innerHTML = tw.frame({title: `${S.recipe.name} · instrukcja receptury${S.version ? ' v' + S.version : ''}`, sub, steps: STEPS, step, reached: 4,
            body: body(), prev: step > 1 ? 'Wstecz' : null, next: next(), later: false,
            extra: `<button type="button" class="tw-link" data-save><i class="bi bi-floppy"></i> Zapisz szkic</button>`});
        const back = app.querySelector('.tw-back');
        const [label, href] = BACK[S.recipe.type] || BACK.semi;
        if (back) { back.setAttribute('href', at.root + href); back.innerHTML = `<i class="bi bi-arrow-left"></i> ${esc(label)}`; }
    }

    async function go(n) {
        collect();
        n = Math.max(1, Math.min(4, n));
        if (n !== step && dirty && !(await save())) return;
        step = n;
        history.replaceState(null, '', '#step=' + step);
        render();
        window.scrollTo({top: 0});
    }

    tw.bind(app, (n) => go(n === -1 ? step - 1 : n));
    app.addEventListener('click', async (e) => {
        const card = e.target.closest('.ri-card');
        if (card && Number(card.dataset.i) !== active) {
            active = Number(card.dataset.i);
            app.querySelectorAll('.ri-card').forEach(c => c.classList.toggle('on', Number(c.dataset.i) === active));
        }
        const i = card ? Number(card.dataset.i) : null;
        const t = e.target.closest('button, a, [data-pick], [data-add-ref]');
        if (!t) return;
        if (t.matches('[data-next]')) { go(step + 1); return; }
        if (t.matches('[data-save]')) { if (await save()) { at.notify(true, 'Szkic zapisany.'); render(); } return; }
        if (t.matches('[data-kiosk-hint]')) { collect(); hint = !hint; render(); return; }
        if (t.matches('[data-add]')) { collect(); S.steps.push(blank()); active = S.steps.length - 1; dirty = true; render(); return; }
        if (t.matches('[data-nophoto]') && i !== null) { e.stopPropagation(); collect(); S.steps[i].photo_id = null; S.steps[i].photo = null; dirty = true; render(); return; }
        if (t.matches('[data-noref]')) { collect(); S.quality.splice(Number(t.closest('[data-q]').dataset.q), 1); dirty = true; render(); return; }
        if (t.matches('[data-pick]') && card) { card.querySelector('[data-file]').click(); return; }
        if (t.matches('[data-add-ref]')) {
            pasteKind = t.dataset.addRef;
            app.querySelectorAll('[data-add-ref]').forEach(x => x.classList.toggle('on', x.dataset.addRef === pasteKind));
            t.querySelector('[data-ref-file]').click();
            return;
        }
        if (t.matches('[data-del]') && i !== null) {
            collect();
            if ((S.steps[i].title || S.steps[i].photo_id) && !window.confirm(`Usunąć etap ${i + 1} ?`)) return;
            S.steps.splice(i, 1); active = Math.max(0, Math.min(active, S.steps.length - 1)); dirty = true; render(); return;
        }
        if (t.matches('[data-up]') && i > 0) { collect(); [S.steps[i - 1], S.steps[i]] = [S.steps[i], S.steps[i - 1]]; active = i - 1; dirty = true; render(); return; }
        if (t.matches('[data-down]') && i !== null && i < S.steps.length - 1) { collect(); [S.steps[i + 1], S.steps[i]] = [S.steps[i], S.steps[i + 1]]; active = i + 1; dirty = true; render(); return; }
        if (t.matches('[data-approve]')) {
            t.disabled = true;
            if (dirty && !(await save())) { t.disabled = false; return; }
            const res = await tw.post(`/ajax/recipe-instructions/${S.recipe.id}/approve`, {});
            if (res.ok) { S = res.data; at.notify(true, res.message); render(); } else t.disabled = false;
        }
    });
    app.addEventListener('keydown', (e) => {
        const z = e.target.closest('[data-pick], [data-add-ref]');
        if (z && (e.key === 'Enter' || e.key === ' ') && e.target === z) { e.preventDefault(); z.click(); }
    });
    app.addEventListener('input', () => { dirty = true; });
    app.addEventListener('change', (e) => {
        dirty = true;
        const f = e.target.closest('[data-file]');
        if (f) { active = Number(f.closest('.ri-card').dataset.i); if (f.files[0]) stepPhoto(active, f.files[0]); return; }
        const rf = e.target.closest('[data-ref-file]');
        if (rf) { if (rf.files[0]) refPhoto(rf.dataset.refFile, rf.files[0]); return; }
        if (e.target.matches('[data-s="control"]')) { collect(); render(); return; }
        if (e.target.matches('[data-reason]')) e.target.closest('.ri-chip').classList.toggle('on', e.target.checked);
    });
    // Glisser-déposer d'un fichier sur la photo d'une étape.
    app.addEventListener('dragover', (e) => { const z = e.target.closest('[data-pick]'); if (z) { e.preventDefault(); z.classList.add('over'); } });
    app.addEventListener('dragleave', (e) => { const z = e.target.closest('[data-pick]'); if (z) z.classList.remove('over'); });
    app.addEventListener('drop', (e) => {
        const z = e.target.closest('[data-pick]');
        if (!z) return;
        e.preventDefault();
        active = Number(z.closest('.ri-card').dataset.i);
        stepPhoto(active, e.dataTransfer.files[0]);
    });
    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    render();
})();
