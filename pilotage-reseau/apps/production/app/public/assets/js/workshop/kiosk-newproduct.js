/*
 * [465] B2 — « Nowy produkt » de A à Z sur la tablette du kierownik (maquettes 6, 7, 8) : un fil en 4 écrans, reprenable,
 * Receptura (ingrédients, rendement, étapes avec photo et température) → Produkt (nom PL / FR, catégorie, poids, livré en
 * magasin comme, photo principale = vignette, finition) → Kontrola jakości (poids cible ± tolérance, Dobry / Niedobry) →
 * Pakowanie (blacha du magasin, pièces par plaque, sachets qui tombent juste, emballage, carton) → « Wyślij do biura ».
 *
 * Chargé avant kiosk.js, qui l'appelle (onglet « Nowe produkty ») avec ses outils (API avec jetons, en-tête, libellés…) :
 *   window.tfbNewProduct.mount(core, host, info)  — bloc « Nowy produkt » de l'onglet (liste à reprendre + bouton)
 *   window.tfbNewProduct.open(core, id)           — le fil d'un produit
 * Droit vérifié par l'API (« recipe_instructions » du poste). Formes : rectangles arrondis seulement (règle 8 : ni pastille
 * ni cercle, aussi pour le déclencheur de l'appareil photo et les numéros d'étape). Aparat : petit outil propre à ce fichier.
 */
(function () {
    'use strict';
    const VERSION = (document.currentScript && new URL(document.currentScript.src, location.href).searchParams.get('v')) || '';
    let core = null;
    let labels = {};
    let labelsLang = null;
    let opts = null; // listes de choix : catégories, blachy, cuisson, emballages, raisons, écrans
    const photos = new Map(); // id → data URL (photos du produit, chargées à la demande)

    // Icônes Lucide (licence ISC) propres à ce fichier : celles de kiosk.js restent inchangées.
    const ICONS = {
        save: '<path d="M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z" /><path d="M17 21v-7a1 1 0 0 0-1-1H8a1 1 0 0 0-1 1v7" /><path d="M7 3v4a1 1 0 0 0 1 1h7" />',
        send: '<path d="M14.536 21.686a.5.5 0 0 0 .937-.024l6.5-19a.496.496 0 0 0-.635-.635l-19 6.5a.5.5 0 0 0-.024.937l7.93 3.18a2 2 0 0 1 1.112 1.11z" /><path d="m21.854 2.147-10.94 10.939" />',
        thermo: '<path d="M14 4v10.54a4 4 0 1 1-4 0V4a2 2 0 0 1 4 0Z" />',
        drop: '<path d="M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5C6 11.1 5 13 5 15a7 7 0 0 0 7 7z" />',
        clock: '<rect x="3" y="3" width="18" height="18" rx="4" /><path d="M12 7v5l3 2" />',
        camera: '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z" /><rect x="9" y="10" width="6" height="6" rx="1.5" />',
        search: '<rect x="3" y="3" width="13" height="13" rx="4" /><path d="m21 21-5-5" />',
        plus: '<path d="M5 12h14" /><path d="M12 5v14" />',
        x: '<path d="M18 6 6 18" /><path d="m6 6 12 12" />',
        check: '<path d="M20 6 9 17l-5-5" />',
        left: '<path d="m15 18-6-6 6-6" />',
        right: '<path d="m9 18 6-6-6-6" />',
        image: '<rect width="18" height="18" x="3" y="3" rx="3" /><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21" />',
        alert: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" /><path d="M12 9v4" /><path d="M12 17h.01" />',
    };
    const ico = (n, cls) => `<svg class="k-ico ${cls || ''}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[n] || ''}</svg>`;
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const L = (k, p) => { let s = labels[k] ?? k; for (const [a, b] of Object.entries(p || {})) s = s.split('{' + a + '}').join(String(b)); return s; };
    const num = (v) => { const n = Number(String(v ?? '').replace(',', '.').replace(/\s/g, '')); return String(v ?? '').trim() !== '' && Number.isFinite(n) ? n : null; };
    const fmt = (n) => n === null || n === undefined ? '' : Number(n).toLocaleString(core.lang() === 'fr' ? 'fr-FR' : 'pl-PL', {maximumFractionDigits: 3});
    const cm = (mm) => mm === null || mm === undefined ? '' : String(Math.round(mm) / 10).replace('.', ',');
    const mm = (v) => { const n = num(v); return n === null ? null : Math.round(n * 10); };
    const date = (s) => s ? `${String(s).slice(8, 10)}.${String(s).slice(5, 7)} ${String(s).slice(11, 16)}` : '';
    const api = (m, path, body) => core.api(m, path, body, true);

    async function loadLabels() {
        const lang = core.lang();
        if (labelsLang === lang) return;
        const res = await fetch(`${core.root}/resources/lang/ui/${lang}/newproduct.json${VERSION ? '?v=' + encodeURIComponent(VERSION) : ''}`, {credentials: 'same-origin'});
        labels = res.ok ? await res.json() : {};
        labelsLang = lang;
    }

    // --- Calculs (mêmes règles que NewProductService::trayFit / packOptions) -----------------------------------------------
    // Sur une longueur L : n = ⌊(L + écart) / (pièce + écart)⌋ ; deux orientations, la meilleure.
    function trayFit(trayW, trayD, pL, pW, gap) {
        const fit = (len, p) => p > 0 && len > 0 ? Math.floor((len + gap) / (p + gap)) : 0;
        const a = {cols: fit(trayW, pL), rows: fit(trayD, pW), rotated: false};
        const b = {cols: fit(trayW, pW), rows: fit(trayD, pL), rotated: true};
        a.count = a.cols * a.rows;
        b.count = b.cols * b.rows;
        return b.count > a.count ? b : a;
    }
    function packOptions(perTray) {
        const options = [];
        for (let d = perTray; d >= 1; d--) if (perTray % d === 0 && (d >= 2 || perTray === 1)) options.push({ppb: d, packs: perTray / d});
        return {options, recommended: perTray % 2 === 0 && perTray >= 4 ? perTray / 2 : perTray};
    }
    const packWord = (n) => n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14) ? L('np_pack_word_few') : L('np_pack_word_many');
    const FRAC = {2: '½', 3: '⅓', 4: '¼', 5: '⅕', 6: '⅙', 8: '⅛'};

    // --- Aparat : podgląd na żywo (getUserMedia), migawka (prostokąt zaokrąglony), plik jako zapas ---------------------------
    function shrink(src) {
        return new Promise((resolve, reject) => {
            const img = new Image();
            img.onload = () => {
                const scale = Math.min(1, 1600 / Math.max(img.width, img.height));
                const c = document.createElement('canvas');
                c.width = Math.round(img.width * scale);
                c.height = Math.round(img.height * scale);
                c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                resolve(c.toDataURL('image/jpeg', 0.8));
            };
            img.onerror = reject;
            img.src = src;
        });
    }
    const readFile = (file) => new Promise((resolve, reject) => { const r = new FileReader(); r.onload = () => resolve(r.result); r.onerror = reject; r.readAsDataURL(file); });
    function capture() {
        return new Promise((resolve) => {
            const box = document.createElement('div');
            box.className = 'np-cam';
            box.innerHTML = `<div class="np-cam-box"><div class="np-cam-view"><video playsinline muted autoplay></video><span class="np-cam-live">${esc(L('np_live'))}</span>
                <p class="np-cam-off" hidden>${esc(L('np_camera_off'))}</p></div>
                <div class="np-cam-bar"><button type="button" class="kiosk-btn is-small" data-cam-cancel>${esc(L('np_cancel'))}</button>
                    <button type="button" class="np-shutter" data-cam-shot aria-label="${esc(L('np_take_photo'))}">${ico('camera')}</button>
                    <label class="kiosk-btn is-small np-file">${ico('image')} ${esc(L('np_from_file'))}<input type="file" accept="image/*" capture="environment" hidden data-cam-file></label></div></div>`;
            document.body.appendChild(box);
            core.setLongIdle(true);
            const video = box.querySelector('video');
            let stream = null;
            const done = (v) => { if (stream) stream.getTracks().forEach(tr => tr.stop()); box.remove(); resolve(v); };
            const off = () => { box.querySelector('.np-cam-off').hidden = false; box.querySelector('[data-cam-shot]').disabled = true; box.querySelector('.np-cam-live').hidden = true; };
            if (window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
                navigator.mediaDevices.getUserMedia({video: {facingMode: {ideal: 'environment'}, width: {ideal: 1600}, height: {ideal: 1200}}, audio: false})
                    .then((s) => { stream = s; video.srcObject = s; }).catch(off);
            } else off();
            box.querySelector('[data-cam-cancel]').addEventListener('click', () => done(null));
            box.querySelector('[data-cam-shot]').addEventListener('click', () => {
                if (!video.videoWidth) return;
                const c = document.createElement('canvas');
                const scale = Math.min(1, 1600 / Math.max(video.videoWidth, video.videoHeight));
                c.width = Math.round(video.videoWidth * scale);
                c.height = Math.round(video.videoHeight * scale);
                c.getContext('2d').drawImage(video, 0, 0, c.width, c.height);
                done(c.toDataURL('image/jpeg', 0.8));
            });
            box.querySelector('[data-cam-file]').addEventListener('change', async (e) => {
                const f = e.target.files && e.target.files[0];
                if (!f) return;
                try { done(await shrink(await readFile(f))); } catch (err) { core.toast(err.message || 'error', true); }
            });
        });
    }

    // Photos du produit : chargées après l'affichage (data URL), puis gardées.
    function fillPhotos(id) {
        core.el.querySelectorAll('img[data-np-ph]').forEach(async (img) => {
            const pid = Number(img.dataset.npPh);
            try {
                if (!photos.has(pid)) photos.set(pid, (await api('GET', `/kiosk/new-products/${id}/photos/${pid}`)).src);
                img.src = photos.get(pid);
            } catch (e) { /* photo indisponible : cadre vide */ }
        });
    }
    const thumb = (pid, cls) => pid ? `<img class="${cls || ''}" data-np-ph="${pid}" alt="" data-zoom-np>` : `<span class="np-thumb-empty ${cls || ''}">${ico('image')}</span>`;

    // --- Onglet « Nowe produkty » : liste à reprendre + « Nowy produkt » ------------------------------------------------------
    async function mount(c, host, info) {
        core = c;
        if (!host) return;
        await loadLabels();
        let h;
        try { h = await api('GET', '/kiosk/new-products'); } catch (err) { host.innerHTML = ''; return; }
        opts = h.options;
        host.innerHTML = `<section class="kiosk-card np-home"><div class="np-home-head"><div><h2>${esc(L('np_title'))}</h2><p class="kiosk-muted">${esc(L('np_home_help'))}</p></div>
            <button type="button" class="kiosk-btn is-primary" data-np-new>${ico('plus')} ${esc(L('np_new'))}</button></div>
            ${h.drafts.length ? `<div class="np-tiles">${h.drafts.map(d => `<button type="button" class="np-tile" data-np-open="${d.id}">${thumb(d.main_photo_id, 'np-tile-ph')}
                <span class="np-tile-body"><strong>${esc(d.name)}</strong><span class="np-tag ${d.status === 'sent' ? 'is-ok' : ''}">${esc(d.status === 'sent' ? L('np_sent') : L('np_draft'))}</span>
                <span class="kiosk-muted">${esc(L('np_resume', {step: d.step_label}))}</span><small class="kiosk-muted">${esc([d.created_by, L('np_updated', {date: date(d.updated_at)})].filter(Boolean).join(' · '))}</small></span></button>`).join('')}</div>`
                : `<p class="kiosk-muted">${esc(L('np_none'))}</p>`}</section>`;
        host.querySelector('[data-np-new]').addEventListener('click', () => renderCreate());
        host.querySelectorAll('[data-np-open]').forEach(b => b.addEventListener('click', () => open(core, Number(b.dataset.npOpen))));
        h.drafts.forEach(d => { if (d.main_photo_id) host.querySelectorAll(`img[data-np-ph="${d.main_photo_id}"]`).forEach(async (img) => {
            try { if (!photos.has(d.main_photo_id)) photos.set(d.main_photo_id, (await api('GET', `/kiosk/new-products/${d.id}/photos/${d.main_photo_id}`)).src); img.src = photos.get(d.main_photo_id); } catch (e) { /* rien */ }
        }); });
    }

    const back = () => `<button type="button" class="kiosk-btn is-small kiosk-back" data-np-home>‹ ${esc(core.t('back'))}</button>`;

    function renderCreate() {
        core.setLongIdle(true);
        core.el.innerHTML = core.header(back(), true) + `<section class="kiosk-card np-create"><h2>${esc(L('np_name_ask'))}</h2>
            <input class="np-input np-input-lg" data-np-name maxlength="255" placeholder="${esc(L('np_name_ph'))}" autocomplete="off">
            <div class="kiosk-row"><button type="button" class="kiosk-btn" data-np-home>${esc(L('np_cancel'))}</button>
                <button type="button" class="kiosk-btn is-primary" data-np-create>${esc(L('np_create'))} ${ico('right')}</button></div></section>`;
        const input = core.el.querySelector('[data-np-name]');
        input.focus();
        core.el.querySelectorAll('[data-np-home]').forEach(b => b.addEventListener('click', () => core.renderDev()));
        const go = async () => {
            const name = input.value.trim();
            if (name.length < 2) { core.toast(L('np_need_name'), true); return; }
            try { const c = await api('POST', '/kiosk/new-products', {name}); show(c, 1); } catch (err) { core.toast(err.message, true); }
        };
        core.el.querySelector('[data-np-create]').addEventListener('click', go);
        input.addEventListener('keydown', (e) => { if (e.key === 'Enter') go(); });
    }

    // --- Le fil ---------------------------------------------------------------------------------------------------------------
    let C = null; // fil en cours (réponse de l'API)
    let step = 1;
    let F = {}; // saisie de l'écran en cours, pas encore enregistrée

    async function open(c, id) {
        core = c;
        await loadLabels();
        try {
            if (!opts) opts = (await api('GET', '/kiosk/new-products')).options;
            const chain = await api('GET', `/kiosk/new-products/${id}`);
            show(chain, chain.step || 1);
        } catch (err) { core.toast(err.message, true); }
    }

    function show(chain, s) {
        C = chain;
        step = Math.min(4, Math.max(1, s));
        F = initForm();
        render();
    }

    function initForm() {
        if (step === 1) return {yield_pcs: C.recipe.yield_pcs, lines: C.recipe.lines.map(l => ({...l}))};
        if (step === 2) return {name: C.name, name_fr: C.name_fr || '', id_category: C.product.category ? C.product.category.id : null, weight_g: C.product.weight_g,
            weight_raw_g: C.product.weight_raw_g, bake_state: C.product.bake_state};
        if (step === 3) return {target_g: C.quality.target_g, tolerance_g: C.quality.tolerance_g};
        const p = C.packaging;
        return {id_tray: p.id_tray, piece_w_mm: p.piece_w_mm, piece_d_mm: p.piece_d_mm, gap_mm: p.gap_mm ?? 30, ppb: p.ppb, bpc: p.bpc, pack_type: p.pack_type};
    }

    // Corps de « Zapisz » pour l'écran en cours (seulement sa section).
    function payload() {
        if (step === 1) {
            const keep = F.lines.filter(l => num(l.quantity) !== null && num(l.quantity) > 0);
            const skipped = F.lines.filter(l => !keep.includes(l)).map(l => l.name);
            if (skipped.length) core.toast(L('np_lines_skipped', {names: skipped.join(', ')}), true);
            return {step, recipe: {yield_pcs: num(F.yield_pcs), lines: keep.map(l => ({kind: l.kind, id: l.id, quantity: num(l.quantity)}))}};
        }
        if (step === 2) return {step, product: {name: String(F.name || '').trim(), name_fr: String(F.name_fr || '').trim() || null, id_category: F.id_category,
            weight_g: num(F.weight_g), weight_raw_g: num(F.weight_raw_g), bake_state: F.bake_state}};
        if (step === 3) return {step, quality: {target_g: num(F.target_g), tolerance_g: num(F.tolerance_g)}};
        return {step, packaging: {id_tray: F.id_tray, piece_w_mm: F.piece_w_mm, piece_d_mm: F.piece_d_mm, gap_mm: F.gap_mm, ppb: F.ppb, bpc: num(F.bpc), pack_type: F.pack_type}};
    }

    async function save(nextStep) {
        try {
            const body = payload();
            if (nextStep) body.step = nextStep;
            C = await api('PUT', `/kiosk/new-products/${C.id}`, body);
            return true;
        } catch (err) { core.toast(err.message, true); return false; }
    }

    async function go(s) {
        if (s === step) return;
        if (await save(s)) { step = s; F = initForm(); render(); }
    }

    const STEP_KEYS = ['recipe', 'product', 'quality', 'packaging'];
    function stepper() {
        return `<nav class="np-steps">${opts.steps.map((label, i) => {
            const n = i + 1;
            const done = C.done[STEP_KEYS[i]];
            const sub = n !== step && done && C.summary[STEP_KEYS[i]] ? C.summary[STEP_KEYS[i]] : L('np_step_hint_' + n);
            return `<button type="button" class="np-step ${n === step ? 'is-active' : ''} ${done ? 'is-done' : ''}" data-np-step="${n}" ${n === step ? 'aria-current="step"' : ''}>
                <span class="np-step-no">${done && n !== step ? ico('check') : n}</span><span><strong>${esc(label)}</strong><small>${esc(sub)}</small></span></button>`;
        }).join('')}</nav>`;
    }

    function render() {
        core.setLongIdle(true);
        const who = C.created_by ? ' · ' + C.created_by : '';
        const lead = `<button type="button" class="kiosk-btn is-small kiosk-back" data-np-home>‹ ${esc(core.t('back'))}</button>`;
        const body = [null, screenRecipe, screenProduct, screenQuality, screenPackaging][step]();
        const nextLabel = step < 4 ? L('np_next', {step: opts.steps[step]}) : L('np_send');
        core.el.innerHTML = core.header(lead, true) + `
            <div class="np-bar"><h2>${esc(L('np_title'))} <span class="kiosk-muted">· ${esc(C.name)} · ${esc(C.status === 'sent' ? L('np_sent') : L('np_draft'))}${esc(who)}</span></h2>
                <button type="button" class="kiosk-btn is-small np-ghost" data-np-later>${ico('save')} ${esc(L('np_save_later'))}</button></div>
            ${C.status === 'sent' ? `<p class="np-note is-ok">${ico('check')} ${esc(L('np_sent_info', {date: date(C.sent_at)}))}</p>` : ''}
            ${stepper()}
            <div class="np-body">${body}</div>
            <div class="np-foot"><button type="button" class="kiosk-btn np-ghost" data-np-prev ${step === 1 ? 'disabled' : ''}>${esc(L('np_back'))}</button>
                <button type="button" class="kiosk-btn ${step < 4 ? 'is-primary' : 'is-ok'} np-next" data-np-next>${step < 4 ? esc(nextLabel) + ' ' + ico('right') : ico('send') + ' ' + esc(nextLabel)}</button></div>`;
        const el = core.el;
        el.querySelector('[data-np-home]').addEventListener('click', async () => { if (await save()) core.renderDev(); });
        el.querySelector('[data-np-later]').addEventListener('click', async () => { if (await save()) core.renderDev(L('np_saved')); });
        el.querySelectorAll('[data-np-step]').forEach(b => b.addEventListener('click', () => go(Number(b.dataset.npStep))));
        el.querySelector('[data-np-prev]').addEventListener('click', () => go(step - 1));
        el.querySelector('[data-np-next]').addEventListener('click', () => (step < 4 ? go(step + 1) : send()));
        el.querySelectorAll('[data-zoom-np]').forEach(img => img.addEventListener('click', (e) => { e.stopPropagation(); if (img.src) core.zoom(img.src); }));
        [null, bindRecipe, bindProduct, bindQuality, bindPackaging][step]();
        fillPhotos(C.id);
    }

    // Saisie : champ → F (sans redessiner, pour garder le clavier).
    function bindFields() {
        core.el.querySelectorAll('[data-f]').forEach(inp => inp.addEventListener('input', () => { F[inp.dataset.f] = inp.value; core.resetIdle(); }));
    }
    const field = (f, label, value, attrs) => `<label class="np-field">${esc(label)}<input class="np-input" data-f="${f}" value="${esc(value ?? '')}" ${attrs || 'inputmode="decimal"'}></label>`;

    // Étape (photo, titre, minutes, °C, wilgotność) : carte comme la maquette 6.
    const clim = (s) => {
        const parts = [];
        if (s.temp_c !== null) parts.push(fmt(s.temp_c) + ' °C');
        if (s.humidity_pct !== null) parts.push(s.humidity_pct + ' %');
        if (s.minutes !== null) parts.push(s.minutes + ' min');
        return parts.length ? `<span class="np-clim">${ico(s.temp_c !== null ? 'thermo' : 'clock')} ${esc(parts.join(' · '))}</span>` : '';
    };
    const stepCard = (s, i) => `<article class="np-stepcard"><span class="np-no">${i + 1}</span>${thumb(s.photo_id, 'np-stepph')}
        <div class="np-stepcard-txt"><strong>${esc(s.title)}</strong>${s.body ? `<small class="kiosk-muted">${esc(s.body)}</small>` : ''}</div>${clim(s)}
        <button type="button" class="np-del" data-np-del-step="${s.id}" aria-label="${esc(L('np_delete'))}">${ico('x')}</button></article>`;

    // --- 1. Receptura -------------------------------------------------------------------------------------------------------
    function screenRecipe() {
        return `<div class="np-cols"><section><div class="np-h"><h3>${esc(L('np_ingredients'))}</h3><span class="kiosk-muted">${esc(L('np_per_batch'))}</span></div>
                <div class="np-search">${ico('search')}<input class="np-input" data-np-search placeholder="${esc(L('np_search_ph'))}" autocomplete="off"><div class="np-results" data-np-results hidden></div></div>
                <div data-np-lines>${linesHtml()}</div>
                ${field('yield_pcs', L('np_yield'), F.yield_pcs !== null ? fmt(F.yield_pcs) : '')}</section>
            <section><div class="np-h"><h3>${esc(L('np_steps'))}</h3><button type="button" class="kiosk-btn is-small np-ghost" data-np-add-step="prep">${ico('camera')} ${esc(L('np_add_step'))}</button></div>
                ${C.recipe.steps.length ? C.recipe.steps.map(stepCard).join('') : `<p class="np-empty">${esc(L('np_no_steps'))}</p>`}</section></div>`;
    }
    function linesHtml() {
        if (!F.lines.length) return `<p class="np-empty">${esc(L('np_no_lines'))}</p>`;
        return F.lines.map((l, i) => `<div class="np-line"><div><strong>${esc(l.name)}</strong>${l.kind === 'semi' ? `<small class="kiosk-muted">${esc(L('np_semi'))}</small>` : ''}</div>
            <input class="np-input np-qty" data-line="${i}" inputmode="decimal" value="${esc(l.quantity !== null && l.quantity !== undefined && l.quantity !== '' ? (typeof l.quantity === 'number' ? fmt(l.quantity) : l.quantity) : '')}">
            <span class="np-unit">${esc(l.unit)}</span><button type="button" class="np-del" data-line-del="${i}" aria-label="${esc(L('np_delete'))}">${ico('x')}</button></div>`).join('');
    }
    function bindLines() {
        const box = core.el.querySelector('[data-np-lines]');
        box.innerHTML = linesHtml();
        box.querySelectorAll('[data-line]').forEach(inp => inp.addEventListener('input', () => { F.lines[Number(inp.dataset.line)].quantity = inp.value; core.resetIdle(); }));
        box.querySelectorAll('[data-line-del]').forEach(b => b.addEventListener('click', () => { F.lines.splice(Number(b.dataset.lineDel), 1); bindLines(); }));
    }
    function bindRecipe() {
        bindFields();
        bindLines();
        const input = core.el.querySelector('[data-np-search]');
        const out = core.el.querySelector('[data-np-results]');
        let timer = null;
        let seq = 0;
        input.addEventListener('input', () => {
            core.resetIdle();
            window.clearTimeout(timer);
            const q = input.value.trim();
            if (q.length < 2) { out.hidden = true; return; }
            timer = window.setTimeout(async () => {
                const my = ++seq;
                let rows = [];
                try { rows = await api('GET', '/kiosk/new-products/items?q=' + encodeURIComponent(q)); } catch (err) { core.toast(err.message, true); return; }
                if (my !== seq) return;
                out.innerHTML = rows.length ? rows.map((r, i) => `<button type="button" class="np-result" data-r="${i}"><span>${esc(r.name)}</span><small class="kiosk-muted">${esc(r.kind === 'semi' ? L('np_semi') : L('np_material'))}${r.unit ? ' · ' + esc(r.unit) : ''}</small></button>`).join('')
                    : `<p class="kiosk-muted np-result">${esc(L('np_no_results'))}</p>`;
                out.hidden = false;
                out.querySelectorAll('[data-r]').forEach(b => b.addEventListener('click', () => {
                    const r = rows[Number(b.dataset.r)];
                    if (!F.lines.some(l => l.kind === r.kind && l.id === r.id)) F.lines.push({kind: r.kind, id: r.id, name: r.name, unit: r.unit, quantity: ''});
                    input.value = '';
                    out.hidden = true;
                    bindLines();
                    const q2 = core.el.querySelectorAll('[data-line]');
                    if (q2.length) q2[q2.length - 1].focus();
                }));
            }, 250);
        });
        bindSteps();
    }

    // Étapes et finition : feuille « Dodaj etap » (photo, titre, opis, min, °C, %).
    function bindSteps() {
        core.el.querySelectorAll('[data-np-add-step]').forEach(b => b.addEventListener('click', () => stepSheet(b.dataset.npAddStep)));
        core.el.querySelectorAll('[data-np-del-step]').forEach(b => b.addEventListener('click', () => removeItem('steps', b.dataset.npDelStep)));
    }
    async function removeItem(kind, id) {
        if (!window.confirm(L('np_delete_ask'))) return;
        if (!(await save())) return;
        try { C = await api('DELETE', `/kiosk/new-products/${C.id}/${kind}/${id}`); F = initForm(); render(); } catch (err) { core.toast(err.message, true); }
    }
    function sheet(title, inner, onOk) {
        const box = document.createElement('div');
        box.className = 'np-sheet';
        box.innerHTML = `<div class="np-sheet-box" role="dialog" aria-label="${esc(title)}"><h3>${esc(title)}</h3>${inner}
            <div class="kiosk-row np-sheet-bar"><button type="button" class="kiosk-btn" data-sheet-cancel>${esc(L('np_cancel'))}</button>
                <button type="button" class="kiosk-btn is-primary" data-sheet-ok>${esc(L('np_add'))}</button></div></div>`;
        document.body.appendChild(box);
        const close = () => box.remove();
        box.querySelector('[data-sheet-cancel]').addEventListener('click', close);
        box.querySelector('[data-sheet-ok]').addEventListener('click', async (e) => {
            e.currentTarget.disabled = true;
            if (await onOk(box)) close(); else e.currentTarget.disabled = false;
        });
        return box;
    }
    function photoPicker(box) {
        const st = {photo: null};
        const slot = box.querySelector('[data-pick]');
        const draw = () => {
            slot.innerHTML = st.photo ? `<img src="${st.photo}" alt=""><button type="button" class="np-retake" data-shot>${ico('camera')} ${esc(L('np_retake'))}</button>`
                : `<button type="button" class="np-shotbox" data-shot>${ico('camera')}<span>${esc(L('np_take_photo'))}</span></button>`;
            slot.querySelector('[data-shot]').addEventListener('click', async () => { const p = await capture(); if (p) { st.photo = p; draw(); } });
        };
        draw();
        return st;
    }
    function stepSheet(phase) {
        const box = sheet(L('np_add_step'), `<div class="np-sheet-cols"><div class="np-pick" data-pick></div><div class="np-sheet-fields">
            <label class="np-field">${esc(L('np_step_title'))}<input class="np-input" data-s="title" maxlength="200"></label>
            <label class="np-field">${esc(L('np_step_body'))}<textarea class="np-input" data-s="body" rows="2" maxlength="4000"></textarea></label>
            <div class="np-grid3"><label class="np-field">${esc(L('np_minutes'))}<input class="np-input" data-s="minutes" inputmode="numeric"></label>
                <label class="np-field">${esc(L('np_temp'))}<input class="np-input" data-s="temp_c" inputmode="decimal"></label>
                <label class="np-field">${esc(L('np_humidity'))}<input class="np-input" data-s="humidity_pct" inputmode="numeric"></label></div></div></div>`, async (b) => {
            const v = (k) => b.querySelector(`[data-s="${k}"]`).value.trim();
            if (!v('title')) { core.toast(L('np_need_title'), true); return false; }
            if (!(await save())) return false;
            try {
                C = await api('POST', `/kiosk/new-products/${C.id}/steps`, {title: v('title'), body: v('body') || null, minutes: v('minutes') || null,
                    temp_c: num(v('temp_c')), humidity_pct: num(v('humidity_pct')), phase, photo: st.photo});
                F = initForm();
                render();
                return true;
            } catch (err) { core.toast(err.message, true); return false; }
        });
        const st = photoPicker(box);
        box.querySelector('[data-s="title"]').focus();
    }

    // --- 2. Produkt ---------------------------------------------------------------------------------------------------------
    function screenProduct() {
        const p = C.product;
        const chips = (list, key, cur) => `<div class="np-chips">${list.map(o => `<button type="button" class="np-chip ${String(o.code) === String(cur) ? 'is-on' : ''}" data-chip="${key}" data-v="${esc(o.code)}">${esc(o.label)}</button>`).join('')}</div>`;
        return `<div class="np-cols3"><section><p class="np-label">${esc(L('np_product_photo'))}</p>
                <div class="np-mainph">${p.main_photo_id ? `${thumb(p.main_photo_id)}<button type="button" class="np-retake" data-np-photo="main">${ico('camera')} ${esc(L('np_retake'))}</button>`
                    : `<button type="button" class="np-shotbox is-big" data-np-photo="main">${ico('camera')}<span>${esc(L('np_take_photo'))}</span></button>`}</div>
                <p class="np-label">${esc(L('np_cut_photo'))}</p>
                <div class="np-cutph">${p.cut_photo_id ? `${thumb(p.cut_photo_id)}<button type="button" class="np-retake" data-np-photo="cut">${ico('camera')} ${esc(L('np_retake'))}</button>`
                    : `<button type="button" class="np-shotbox" data-np-photo="cut">${ico('camera')}<span>${esc(L('np_take_photo'))}</span></button>`}</div></section>
            <section>${field('name', L('np_name_pl'), F.name, 'maxlength="255"')}${field('name_fr', L('np_name_fr'), F.name_fr, 'maxlength="255"')}
                <p class="np-label">${esc(L('np_category'))}</p>${chips(opts.categories.map(c => ({code: c.id, label: c.name})), 'id_category', F.id_category)}
                <div class="np-grid2">${field('weight_g', L('np_weight'), F.weight_g !== null ? fmt(F.weight_g) : '')}${field('weight_raw_g', L('np_weight_raw'), F.weight_raw_g !== null ? fmt(F.weight_raw_g) : '')}</div>
                <p class="np-label">${esc(L('np_bake_state'))}</p>${chips(opts.bake_states, 'bake_state', F.bake_state)}</section>
            <section><div class="np-h"><h3>${esc(L('np_finishing'))}</h3><button type="button" class="kiosk-btn is-small np-ghost" data-np-add-step="finish">${ico('camera')} ${esc(L('np_add_step'))}</button></div>
                ${p.finishing.length ? p.finishing.map(stepCard).join('') : `<p class="np-empty">${esc(L('np_no_finishing'))}</p>`}</section></div>`;
    }
    function bindChips() {
        core.el.querySelectorAll('[data-chip]').forEach(b => b.addEventListener('click', () => {
            const k = b.dataset.chip;
            F[k] = k === 'id_category' || k === 'id_tray' ? Number(b.dataset.v) : b.dataset.v;
            core.el.querySelectorAll(`[data-chip="${k}"]`).forEach(x => x.classList.toggle('is-on', x === b));
            if (step === 4) drawPack();
        }));
    }
    function bindProduct() {
        bindFields();
        bindChips();
        bindSteps();
        core.el.querySelectorAll('[data-np-photo]').forEach(b => b.addEventListener('click', async () => {
            const photo = await capture();
            if (!photo || !(await save())) return;
            try { C = await api('POST', `/kiosk/new-products/${C.id}/photo`, {kind: b.dataset.npPhoto, photo}); F = initForm(); render(); } catch (err) { core.toast(err.message, true); }
        }));
    }

    // --- 3. Kontrola jakości ------------------------------------------------------------------------------------------------
    function screenQuality() {
        const q = C.quality;
        const refs = (list, kind) => `<div class="np-refs">${list.map(r => `<figure class="np-ref is-${kind}">${thumb(r.photo_id)}<figcaption>
                ${kind === 'bad' && r.reason_label ? `<strong>${esc(r.reason_label)}</strong>` : ''}${r.caption ? `<small>${esc(r.caption)}</small>` : ''}</figcaption>
                <button type="button" class="np-del" data-np-del-ref="${r.id}" aria-label="${esc(L('np_delete'))}">${ico('x')}</button></figure>`).join('')}
            <button type="button" class="np-ref np-ref-add" data-np-ref="${kind}">${ico('camera')}<span>${esc(L(kind === 'good' ? 'np_add_good' : 'np_add_bad'))}</span></button></div>`;
        return `<div class="np-grid2 np-qcw">${field('target_g', L('np_qc_weight'), F.target_g !== null ? fmt(F.target_g) : '')}${field('tolerance_g', L('np_qc_tolerance'), F.tolerance_g !== null ? fmt(F.tolerance_g) : '')}</div>
            <div class="np-cols"><section><div class="np-h"><h3 class="np-good">${ico('check')} ${esc(L('np_good'))}</h3><span class="kiosk-muted">${q.good.length}</span></div>${refs(q.good, 'good')}</section>
                <section><div class="np-h"><h3 class="np-bad">${ico('x')} ${esc(L('np_bad'))}</h3><span class="kiosk-muted">${q.bad.length}</span></div>${refs(q.bad, 'bad')}</section></div>`;
    }
    function bindQuality() {
        bindFields();
        core.el.querySelectorAll('[data-np-del-ref]').forEach(b => b.addEventListener('click', () => removeItem('quality', b.dataset.npDelRef)));
        core.el.querySelectorAll('[data-np-ref]').forEach(b => b.addEventListener('click', () => {
            const kind = b.dataset.npRef;
            const box = sheet(L(kind === 'good' ? 'np_add_good' : 'np_add_bad'), `<div class="np-sheet-cols"><div class="np-pick" data-pick></div><div class="np-sheet-fields">
                ${kind === 'bad' ? `<p class="np-label">${esc(L('np_reason'))}</p><div class="np-chips">${opts.reasons.map(r => `<button type="button" class="np-chip" data-reason="${esc(r.code)}">${esc(r.label)}</button>`).join('')}</div>` : ''}
                <label class="np-field">${esc(L('np_caption'))}<input class="np-input" data-s="caption" maxlength="200"></label></div></div>`, async (bx) => {
                if (!st.photo) { core.toast(L('np_need_photo'), true); return false; }
                if (kind === 'bad' && !reason) { core.toast(L('np_need_reason'), true); return false; }
                if (!(await save())) return false;
                try {
                    C = await api('POST', `/kiosk/new-products/${C.id}/quality`, {kind, photo: st.photo, caption: bx.querySelector('[data-s="caption"]').value.trim() || null, reason_code: reason});
                    F = initForm();
                    render();
                    return true;
                } catch (err) { core.toast(err.message, true); return false; }
            });
            let reason = null;
            box.querySelectorAll('[data-reason]').forEach(r => r.addEventListener('click', () => {
                reason = r.dataset.reason;
                box.querySelectorAll('[data-reason]').forEach(x => x.classList.toggle('is-on', x === r));
            }));
            const st = photoPicker(box);
        }));
    }

    // --- 4. Pakowanie -------------------------------------------------------------------------------------------------------
    function screenPackaging() {
        return `<div class="np-cols3"><section><p class="np-label">${esc(L('np_tray'))}</p>
                <div class="np-chips">${opts.trays.map(t => `<button type="button" class="np-chip ${t.id === F.id_tray ? 'is-on' : ''}" data-chip="id_tray" data-v="${t.id}">${esc(cm(t.width_mm))} × ${esc(cm(t.depth_mm))} cm</button>`).join('')}</div>
                <div class="np-grid3">${field('piece_l', L('np_piece_l'), cm(F.piece_w_mm))}${field('piece_w', L('np_piece_w'), cm(F.piece_d_mm))}${field('gap', L('np_gap'), cm(F.gap_mm))}</div>
                <div class="np-tray" data-np-tray></div><p class="np-fit" data-np-fit></p></section>
            <section><p class="np-label">${esc(L('np_ppb_ask'))}</p><div data-np-opts></div>
                <p class="np-label">${esc(L('np_pack_type'))}</p><div class="np-chips">${opts.pack_types.map(o => `<button type="button" class="np-chip ${o.code === F.pack_type ? 'is-on' : ''}" data-chip="pack_type" data-v="${o.code}">${esc(o.label)}</button>`).join('')}</div>
                <div class="np-grid2">${field('bpc', L('np_bpc'), F.bpc ?? '', 'inputmode="numeric"')}<p class="np-ppc" data-np-ppc></p></div></section>
            <section><p class="np-label">${esc(L('np_vignette'))}</p><div class="np-vignette" data-np-vignette></div></section></div>`;
    }
    function calc() {
        const tray = opts.trays.find(t => t.id === F.id_tray);
        if (!tray || !F.piece_w_mm || !F.piece_d_mm) return null;
        return {tray, fit: trayFit(tray.width_mm, tray.depth_mm, F.piece_w_mm, F.piece_d_mm, F.gap_mm || 0)};
    }
    function drawPack() {
        const el = core.el;
        const r = calc();
        const trayBox = el.querySelector('[data-np-tray]');
        const fitP = el.querySelector('[data-np-fit]');
        const optBox = el.querySelector('[data-np-opts]');
        if (!r || !r.fit.count) {
            trayBox.innerHTML = '';
            trayBox.style.aspectRatio = '';
            fitP.textContent = L('np_no_tray');
        } else {
            const f = r.fit;
            trayBox.style.aspectRatio = `${r.tray.width_mm} / ${r.tray.depth_mm}`;
            trayBox.style.gridTemplateColumns = `repeat(${f.cols}, minmax(0, 1fr))`;
            const hl = F.ppb && f.count % F.ppb === 0 ? F.ppb : 0;
            trayBox.innerHTML = Array.from({length: f.count}, (_, i) => `<span class="np-piece ${i < hl ? 'is-pack' : ''}"></span>`).join('');
            fitP.innerHTML = `<strong>${esc(L('np_per_tray', {n: f.count, cols: f.cols, rows: f.rows}))}</strong>${f.rotated ? ' · ' + esc(L('np_per_tray_rot')) : ''}`;
        }
        const count = r ? r.fit.count : 0;
        const po = packOptions(count);
        // Recommandé d'abord, puis le reste (6 sachets par plaque au plus).
        const list = po.options.filter(o => o.packs <= 6).sort((a, b) => (b.ppb === po.recommended) - (a.ppb === po.recommended) || b.ppb - a.ppb);
        const custom = F.ppb && !list.some(o => o.ppb === F.ppb);
        optBox.innerHTML = `${list.map(o => `<button type="button" class="np-opt ${o.ppb === F.ppb ? 'is-on' : ''}" data-ppb="${o.ppb}"><b>${o.ppb}</b><span>${esc(o.packs === 1 ? L('np_pack_1')
            : L('np_pack_n', {frac: FRAC[o.packs] || '1/' + o.packs, n: o.packs, word: packWord(o.packs)}))}${o.ppb === po.recommended && o.packs > 1 ? `<small>${esc(L('np_recommended', {n: o.packs}))}</small>` : ''}</span></button>`).join('')}
            <label class="np-field np-ppb-other">${esc(L('np_ppb_other'))}<input class="np-input" data-np-ppb inputmode="numeric" value="${custom ? F.ppb : ''}"></label>`;
        optBox.querySelectorAll('[data-ppb]').forEach(b => b.addEventListener('click', () => { F.ppb = Number(b.dataset.ppb); drawPack(); }));
        optBox.querySelector('[data-np-ppb]').addEventListener('change', (e) => { const v = num(e.target.value); F.ppb = v && v >= 1 ? Math.round(v) : null; drawPack(); });
        const bpc = num(F.bpc);
        el.querySelector('[data-np-ppc]').textContent = F.ppb && bpc ? L('np_ppc', {n: F.ppb * bpc}) : '';
        drawVignette(count);
    }
    // Winieta : photo, nom PL / FR, « 12 szt. × 95 g · surowy mrożony », cuisson en magasin (étapes de finition avec °C).
    function drawVignette(count) {
        const p = C.product;
        const w = p.bake_state === 'none' ? (p.weight_raw_g ?? p.weight_g) : (p.weight_g ?? p.weight_raw_g);
        const bake = (opts.bake_states.find(b => b.code === p.bake_state) || {}).label || '';
        const hot = [...C.recipe.steps, ...p.finishing].filter(s => s.temp_c !== null && s.temp_c >= 100).slice(-1)[0];
        const packs = count && F.ppb && count % F.ppb === 0 ? count / F.ppb : null;
        const box = core.el.querySelector('[data-np-vignette]');
        box.innerHTML = `${thumb(p.main_photo_id, 'np-vig-ph')}<strong>${esc(C.name)}</strong>${C.name_fr ? `<span>${esc(C.name_fr)}</span>` : ''}
            <small class="kiosk-muted">${esc(L('np_vignette_line', {ppb: F.ppb || '…', weight: w !== null ? fmt(w) : '…', bake: bake || '…'}))}</small>
            ${hot || packs ? `<div class="np-vig-bake"><strong>${esc(L('np_bake_in_store'))}</strong><span>${esc([hot ? fmt(hot.temp_c) + ' °C' + (hot.minutes !== null ? ' · ' + hot.minutes + ' min' : '') : null,
                packs ? L('np_tray_packs', {n: packs, word: packs === 1 ? (core.lang() === 'fr' ? 'sachet' : 'opakowanie') : packWord(packs)}) : null].filter(Boolean).join(' · '))}</span></div>` : ''}`;
        fillPhotos(C.id);
    }
    function bindPackaging() {
        bindChips();
        const el = core.el;
        el.querySelectorAll('[data-f]').forEach(inp => inp.addEventListener('input', () => {
            core.resetIdle();
            const k = inp.dataset.f;
            if (k === 'piece_l') F.piece_w_mm = mm(inp.value);
            else if (k === 'piece_w') F.piece_d_mm = mm(inp.value);
            else if (k === 'gap') F.gap_mm = mm(inp.value) ?? 0;
            else F[k] = inp.value;
            drawPack();
        }));
        drawPack();
    }

    async function send() {
        if (!(await save())) return;
        if (C.missing.length) { core.toast(L('np_missing', {list: C.missing.map(m => m.label).join(', ')}), true); render(); return; }
        if (!window.confirm(L('np_send_ask', {name: C.name}))) return;
        try {
            await api('POST', `/kiosk/new-products/${C.id}/send`);
            core.renderDev(L('np_sent_ok'));
        } catch (err) { core.toast(err.message, true); }
    }

    window.tfbNewProduct = {mount, open, trayFit, packOptions};
})();
