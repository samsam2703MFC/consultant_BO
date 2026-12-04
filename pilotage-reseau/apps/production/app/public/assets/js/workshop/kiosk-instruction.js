/*
 * [465] Instrukcje receptur — tablet grupy, zakładka « Receptury » (makiety 3 i 4).
 *  - Receptura krok po kroku : wersja ZATWIERDZONA w biurze (duże zdjęcie, tytuł, opis, minutnik, kontrola do
 *    potwierdzenia przed « Dalej », etapy u góry, « Jak ma wyglądać » = zdjęcia Dobry / Niedobry). Potwierdzenia
 *    kontroli zostają na tablecie (nie są zapisywane w ERP).
 *  - « Nagraj instrukcję » (tylko stanowiska z prawem « Instrukcje receptur ») : kamera na żywo (tylna, 1280 × 720),
 *    zdjęcie → JPEG do 1600 px, tytuł, uwaga, czas ; zakładki Etapy / Dobry / Niedobry (Niedobry z powodem) ; każdy
 *    etap idzie od razu do szkicu w ERP, « Wyślij do biura » kończy (biuro uzupełnia i zatwierdza). Bez kamery : zdjęcie
 *    z aparatu (input file). Kamera zwalniana przy każdym wyjściu.
 * Moduł osobny (kiosk.js tylko go woła : renderRecipe → mount, stopScan → stop) ; własne etykiety
 * resources/lang/ui/{pl,fr}/instruction.json. Żadnych kół ani pigułek : prostokąty z zaokrąglonymi rogami.
 */
(function () {
    'use strict';
    const VERSION = (document.currentScript && new URL(document.currentScript.src, location.href).searchParams.get('v')) || '';
    const MAX_PX = 1600;
    let labels = {};
    let labelsLang = null;
    let kit = null;          // narzędzia kiosk.js : el, api, esc, icon, toast, lang(), session(), resetIdle, root
    let cam = null;          // {stream, track, torch}
    let ticker = null;       // minutnik odtwarzacza
    let watcher = null;      // ekran modułu zniknął (wylogowanie, inna zakładka) → kamera i minutnik stop
    const photos = new Map(); // id → Promise<data URL>
    const players = new Map(); // recipeId → stan odtwarzacza (powrót do tego samego etapu)

    const L = (k, p) => { let s = labels[k] ?? k; for (const [a, b] of Object.entries(p || {})) s = s.split('{' + a + '}').join(String(b)); return s; };
    const esc = (v) => kit.esc(v);
    const icon = (n, c) => kit.icon(n, c);
    const plural = (n, one, few, many) => n === 1 ? one : ([2, 3, 4].includes(n % 10) && ![12, 13, 14].includes(n % 100) ? few : many);
    const num = (v) => Number(v).toLocaleString(kit.lang() === 'fr' ? 'fr-FR' : 'pl-PL', {maximumFractionDigits: 2});
    const shortName = (n) => { const w = String(n || '').trim().split(/\s+/); return w.length > 1 ? `${w[0]} ${w[w.length - 1].charAt(0)}.` : (w[0] || ''); };
    const mmss = (s) => `${Math.floor(Math.max(0, s) / 60)}:${String(Math.max(0, Math.round(s)) % 60).padStart(2, '0')}`;

    async function loadLabels() {
        if (labelsLang === kit.lang()) return;
        try {
            const res = await fetch(`${kit.root}/resources/lang/ui/${kit.lang()}/instruction.json${VERSION ? '?v=' + encodeURIComponent(VERSION) : ''}`, {credentials: 'same-origin'});
            labels = res.ok ? await res.json() : {};
        } catch (e) { labels = {}; }
        labelsLang = kit.lang();
    }

    // Zdjęcia instrukcji : data URL z API (jeton tabletu), raz na zdjęcie.
    function photoSrc(id) {
        if (!photos.has(id)) photos.set(id, kit.api('GET', `/kiosk/recipe-instructions/photos/${id}`).then(r => r.src).catch(() => { photos.delete(id); return null; }));
        return photos.get(id);
    }
    function fillPhotos(root) {
        root.querySelectorAll('img[data-photo-id]').forEach(img => {
            const id = Number(img.dataset.photoId);
            if (!id || img.dataset.loaded) return;
            img.dataset.loaded = '1';
            photoSrc(id).then(src => { if (src) { img.src = src; img.closest('[data-ph]')?.classList.add('has-photo'); } });
        });
    }

    function stop() {
        if (cam) { cam.stream.getTracks().forEach(tr => tr.stop()); cam = null; }
        window.clearInterval(ticker);
        ticker = null;
        if (watcher) { watcher.disconnect(); watcher = null; }
    }

    // Ekran modułu : gdy kiosk.js narysuje coś innego (wylogowanie, zmiana języka, zakładka), kamera i minutnik stają.
    function screen(html) {
        stop();
        kit.el.innerHTML = `<div class="ki" data-ki>${html}</div>`;
        const root = kit.el.querySelector('[data-ki]');
        watcher = new MutationObserver(() => { if (!kit.el.contains(root)) stop(); });
        watcher.observe(kit.el, {childList: true});
        window.scrollTo(0, 0);
        return root;
    }

    function zoom(src) {
        if (!src) return;
        const box = document.createElement('div');
        box.className = 'kiosk-zoom';
        box.innerHTML = `<img src="${src}" alt="">`;
        box.addEventListener('click', () => box.remove());
        document.body.appendChild(box);
    }

    // --- Karta w widoku receptury -------------------------------------------------------------------------------

    async function mount(slot, k, opts) {
        kit = k;
        if (!slot) return;
        await loadLabels();
        let d;
        try { d = await kit.api('GET', `/kiosk/recipe-instructions/${opts.recipeId}`, undefined, true); } catch (e) { return; }
        if (!slot.isConnected) return;
        const ctx = {...opts, data: d};
        const ins = d.instruction;
        if (!ins && !d.can_record) return;
        const n = ins ? ins.steps.length : 0;
        const draft = d.draft;
        slot.innerHTML = `<section class="kiosk-card ki-card">
            <div class="ki-card-text"><h2>${icon('list-ordered')} ${esc(L('card_title'))}</h2>
                <p class="kiosk-muted">${ins ? esc(L('card_published', {v: ins.version, n, steps: L(plural(n, 'step_one', 'step_few', 'step_many'))})) : esc(L('card_none'))}
                ${d.can_record && draft ? ' · ' + esc(draft.exists ? L('card_draft', {n: draft.steps.length}) : L('card_no_draft')) : ''}</p></div>
            <div class="ki-card-actions">
                ${d.can_record ? `<button type="button" class="kiosk-btn" data-ki-record>${icon('camera')} ${esc(L('record'))}</button>` : ''}
                ${ins ? `<button type="button" class="kiosk-btn is-primary" data-ki-play>${icon('play')} ${esc(L('play'))}</button>` : ''}
            </div></section>`;
        slot.querySelector('[data-ki-play]')?.addEventListener('click', () => player(ctx));
        slot.querySelector('[data-ki-record]')?.addEventListener('click', () => recorder(ctx));
        if (ins && opts.auto) player(ctx);
    }

    // --- Receptura krok po kroku (makieta 4) ----------------------------------------------------------------------

    function player(ctx) {
        const ins = ctx.data.instruction;
        const steps = ins.steps;
        const st = players.get(ctx.recipeId) || {i: 0, done: {}, ok: {}, val: {}, shot: {}, timers: {}};
        players.set(ctx.recipeId, st);
        if (st.i >= steps.length) st.i = 0;
        const refs = ins.quality.good.length + ins.quality.bad.length;
        // Ilość z widoku receptury, odczytana raz : po pierwszym rysowaniu tego widoku już nie ma.
        const forText = ctx.forLabel ? ctx.forLabel() : '';

        const controlOk = (s, i) => s.control === 'none' || (s.control === 'check' && !!st.ok[i]) || (s.control === 'photo' && !!st.shot[i])
            || (s.control === 'value' && inRange(s, st.val[i]));
        const inRange = (s, v) => {
            const x = Number(String(v ?? '').replace(',', '.').replace(/\s/g, ''));
            if (v === undefined || v === null || String(v).trim() === '' || !Number.isFinite(x)) return false;
            return (s.value_min === null || x >= s.value_min) && (s.value_max === null || x <= s.value_max);
        };
        const range = (s) => s.value_min !== null && s.value_max !== null ? `${num(s.value_min)}–${num(s.value_max)}` : (s.value_min !== null ? `≥ ${num(s.value_min)}` : `≤ ${num(s.value_max)}`);

        const timerOf = (i, s) => st.timers[i] || (st.timers[i] = {total: s.minutes * 60, left: s.minutes * 60, end: null});
        const leftOf = (tm) => tm.end ? Math.max(0, (tm.end - Date.now()) / 1000) : tm.left;

        const draw = () => {
            const i = st.i;
            const s = steps[i];
            const last = i === steps.length - 1;
            const ok = controlOk(s, i);
            const tm = s.minutes ? timerOf(i, s) : null;
            const dots = steps.map((x, j) => {
                const cls = j === i ? 'is-current' : (st.done[j] ? 'is-done' : '');
                const can = j <= i || st.done[j] || st.done[j - 1];
                return `<button type="button" class="ki-stepno ${cls}" data-go="${j}" ${can ? '' : 'disabled'} aria-label="${esc(L('step_n', {n: j + 1}))}"${j === i ? ' aria-current="step"' : ''}>${st.done[j] && j !== i ? icon('check', 'is-sm') : j + 1}</button>`;
            }).join('');
            const tag = s.tag ? `<span class="ki-tag is-${esc(s.tag)}">${esc(L({haccp: 'tag_haccp', bhp: 'tag_bhp', quality: 'tag_quality'}[s.tag] || s.tag))}</span>` : '';
            let control = '';
            if (s.control === 'check') {
                control = `<div class="ki-control ${ok ? 'is-ok' : ''}"><p>${icon('clipboard-check')} ${esc(L('control_check'))}</p>
                    <button type="button" class="kiosk-btn ${ok ? 'is-ok' : ''}" data-ki-check aria-pressed="${ok}">${icon('check')} ${esc(L(ok ? 'control_checked' : 'control_confirm'))}</button></div>`;
            } else if (s.control === 'value') {
                const v = st.val[i] ?? '';
                const bad = String(v).trim() !== '' && !ok;
                control = `<div class="ki-control ${ok ? 'is-ok' : (bad ? 'is-bad' : '')}"><p>${icon('clipboard-check')} ${esc(L('control_value', {range: range(s), unit: s.value_unit || ''}))}</p>
                    <label class="ki-value"><input inputmode="decimal" autocomplete="off" data-ki-value value="${esc(v)}" aria-label="${esc(L('control_value_input'))}"><span>${esc(s.value_unit || '')}</span></label>
                    <p class="ki-control-status" data-ki-vstatus>${ok ? esc(L('control_in_range')) : (bad ? esc(L('control_out_range')) : '')}</p></div>`;
            } else if (s.control === 'photo') {
                control = `<div class="ki-control ${ok ? 'is-ok' : ''}"><p>${icon('camera')} ${esc(L('control_photo'))}</p>
                    <label class="kiosk-btn ki-file">${st.shot[i] ? `<img src="${st.shot[i]}" alt="">` : icon('camera')} ${esc(L(ok ? 'control_photo_again' : 'control_photo_take'))}
                        <input type="file" accept="image/*" capture="environment" data-ki-shot hidden></label></div>`;
            }
            const timer = tm ? `<div class="ki-timer ${leftOf(tm) <= 0 ? 'is-over' : ''}" data-ki-timer>
                    <span class="ki-timer-label">${icon('hourglass')} ${esc(L('timer', {n: s.minutes}))}</span>
                    <strong data-ki-left>${mmss(leftOf(tm))}</strong>
                    <button type="button" class="kiosk-btn is-small" data-ki-tstart>${icon(tm.end ? 'pause' : 'play', 'is-sm')} ${esc(L(tm.end ? 'timer_pause' : (tm.left < tm.total ? 'timer_resume' : 'timer_start')))}</button>
                    ${tm.left < tm.total || tm.end ? `<button type="button" class="kiosk-btn is-small" data-ki-treset aria-label="${esc(L('timer_reset'))}">${icon('square', 'is-sm')}</button>` : ''}</div>` : '';
            const root = screen(`<header class="ki-head"><button type="button" class="kiosk-btn is-small" data-ki-back>‹ ${esc(L('ingredients'))}</button>
                    <div class="ki-head-title"><strong>${esc(ctx.data.name)}</strong><span>${esc([forText, 'v' + ins.version].filter(Boolean).join(' · '))}</span></div>
                    <nav class="ki-steps" aria-label="${esc(L('steps'))}">${dots}</nav></header>
                <div class="ki-play">
                    <div class="ki-photo" data-ph>${s.photo_id ? `<img data-photo-id="${s.photo_id}" alt="" data-ki-zoom>` : ''}<span class="ki-photo-empty" aria-hidden="true">${icon('image')}</span></div>
                    <div class="ki-side">
                        <p class="ki-of">${esc(L('step_of', {n: i + 1, of: steps.length}))} ${tag}</p>
                        <h2 class="ki-title">${esc(s.title)}</h2>
                        ${s.body ? `<p class="ki-body">${esc(s.body).replace(/\n/g, '<br>')}</p>` : ''}
                        ${timer}${control}
                        <div class="ki-actions">
                            ${refs ? `<button type="button" class="kiosk-btn ki-look" data-ki-look>${icon('eye')} ${esc(L('look'))}</button>` : ''}
                            <button type="button" class="kiosk-btn is-primary ki-next" data-ki-next ${ok ? '' : 'disabled'}>${esc(L(last ? 'finish' : 'next'))} ${icon(last ? 'check' : 'chevron-right')}</button>
                        </div>
                        ${ok ? '' : `<p class="kiosk-muted ki-hint">${esc(L('control_first'))}</p>`}
                    </div>
                </div>`);
            fillPhotos(root);
            root.querySelector('[data-ki-back]').addEventListener('click', () => { stop(); ctx.back(); });
            root.querySelectorAll('[data-go]').forEach(b => b.addEventListener('click', () => { st.i = Number(b.dataset.go); draw(); }));
            root.querySelector('[data-ki-zoom]')?.addEventListener('click', (e) => zoom(e.target.src));
            root.querySelector('[data-ki-look]')?.addEventListener('click', () => look(ins));
            root.querySelector('[data-ki-check]')?.addEventListener('click', () => { st.ok[i] = !st.ok[i]; draw(); });
            root.querySelector('[data-ki-shot]')?.addEventListener('change', async (e) => {
                const f = e.target.files && e.target.files[0];
                if (!f) return;
                try { st.shot[i] = (await readFile(f)).dataUrl; } catch (err) { kit.toast(L('photo_error'), true); }
                draw();
            });
            const vin = root.querySelector('[data-ki-value]');
            if (vin) vin.addEventListener('input', () => {
                st.val[i] = vin.value;
                const good = inRange(s, vin.value);
                const box = vin.closest('.ki-control');
                box.classList.toggle('is-ok', good);
                box.classList.toggle('is-bad', !good && vin.value.trim() !== '');
                root.querySelector('[data-ki-vstatus]').textContent = good ? L('control_in_range') : (vin.value.trim() !== '' ? L('control_out_range') : '');
                root.querySelector('[data-ki-next]').disabled = !good;
                root.querySelector('.ki-hint')?.toggleAttribute('hidden', good);
            });
            if (tm) {
                root.querySelector('[data-ki-tstart]').addEventListener('click', () => {
                    if (tm.end) { tm.left = leftOf(tm); tm.end = null; } else if (tm.left > 0) tm.end = Date.now() + tm.left * 1000;
                    draw();
                });
                root.querySelector('[data-ki-treset]')?.addEventListener('click', () => { tm.end = null; tm.left = tm.total; draw(); });
                ticker = window.setInterval(() => {
                    const left = leftOf(tm);
                    const n = root.querySelector('[data-ki-left]');
                    if (n) n.textContent = mmss(left);
                    if (tm.end && left <= 0) {
                        tm.end = null; tm.left = 0;
                        root.querySelector('[data-ki-timer]')?.classList.add('is-over');
                        if (navigator.vibrate) navigator.vibrate([300, 150, 300]);
                        kit.toast(L('timer_done', {title: s.title}));
                        draw();
                    }
                }, 1000);
            }
            root.querySelector('[data-ki-next]').addEventListener('click', () => {
                if (!controlOk(s, i)) return;
                st.done[i] = true;
                if (last) { players.delete(ctx.recipeId); stop(); kit.toast(L('finished')); ctx.back(); return; }
                st.i = i + 1;
                draw();
            });
            kit.resetIdle();
        };
        draw();
    }

    // « Jak ma wyglądać » : zdjęcia Dobry / Niedobry wersji zatwierdzonej.
    function look(ins) {
        const card = (q, kind) => `<figure class="ki-ref is-${kind}"><div class="ki-ref-photo" data-ph><img data-photo-id="${q.photo_id}" alt="" data-ki-zoom></div>
            <figcaption>${q.reason ? `<strong>${esc(q.reason)}</strong>` : ''}${q.caption ? `<span>${esc(q.caption)}</span>` : ''}</figcaption></figure>`;
        const box = document.createElement('div');
        box.className = 'ki-sheet';
        box.innerHTML = `<div class="ki-sheet-box" role="dialog" aria-modal="true" aria-label="${esc(L('look'))}">
            <div class="ki-sheet-head"><h2>${icon('eye')} ${esc(L('look'))}</h2><button type="button" class="kiosk-btn is-small" data-close>${icon('x', 'is-sm')} ${esc(L('close'))}</button></div>
            ${ins.quality.good.length ? `<h3 class="ki-kind is-good">${icon('check', 'is-sm')} ${esc(L('good'))}</h3><div class="ki-refs">${ins.quality.good.map(q => card(q, 'good')).join('')}</div>` : ''}
            ${ins.quality.bad.length ? `<h3 class="ki-kind is-bad">${icon('x', 'is-sm')} ${esc(L('bad'))}</h3><div class="ki-refs">${ins.quality.bad.map(q => card(q, 'bad')).join('')}</div>` : ''}
        </div>`;
        box.addEventListener('click', (e) => {
            if (e.target === box || e.target.closest('[data-close]')) { box.remove(); return; }
            const img = e.target.closest('[data-ki-zoom]');
            if (img) zoom(img.src);
        });
        document.body.appendChild(box);
        fillPhotos(box);
    }

    // --- Nagrywanie instrukcji (makieta 3) -------------------------------------------------------------------------

    async function readFile(file) {
        if (window.tfbLabelOcr) return window.tfbLabelOcr.readPhoto(file, MAX_PX);
        const url = await new Promise((res, rej) => { const r = new FileReader(); r.onload = () => res(r.result); r.onerror = rej; r.readAsDataURL(file); });
        const img = await new Promise((res, rej) => { const im = new Image(); im.onload = () => res(im); im.onerror = rej; im.src = url; });
        return {dataUrl: toJpeg(img, img.naturalWidth, img.naturalHeight)};
    }

    // Klatka (wideo albo obraz) → JPEG, dłuższy bok do 1600 px.
    function toJpeg(src, w, h) {
        const scale = Math.min(1, MAX_PX / Math.max(w, h));
        const c = document.createElement('canvas');
        c.width = Math.round(w * scale);
        c.height = Math.round(h * scale);
        c.getContext('2d').drawImage(src, 0, 0, c.width, c.height);
        return c.toDataURL('image/jpeg', 0.82);
    }

    function recorder(ctx) {
        const d = ctx.data;
        const who = shortName(kit.session() && kit.session().name);
        const rs = {tab: 'steps', shot: null, minutes: null, custom: false, reason: null, busy: false,
            steps: (d.draft && d.draft.steps) || [], next: (d.draft && d.draft.next_no) || 1, added: 0,
            refs: {good: [], bad: []}, count: {good: (d.draft && d.draft.good) || 0, bad: (d.draft && d.draft.bad) || 0}};
        let root = null;

        const startCamera = async () => {
            const box = root.querySelector('[data-ki-cam]');
            const video = root.querySelector('[data-ki-video]');
            if (!(window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia)) { box.classList.add('is-off'); return; }
            try {
                const stream = await navigator.mediaDevices.getUserMedia({video: {facingMode: {ideal: 'environment'}, width: {ideal: 1280}, height: {ideal: 720}}, audio: false});
                if (!root.isConnected) { stream.getTracks().forEach(tr => tr.stop()); return; }
                const track = stream.getVideoTracks()[0];
                const caps = track && track.getCapabilities ? track.getCapabilities() : {};
                cam = {stream, track, torch: false};
                video.srcObject = stream;
                box.classList.remove('is-off');
                box.classList.add('is-live');
                if (caps && caps.torch) root.querySelector('[data-ki-torch]').hidden = false;
            } catch (e) {
                box.classList.add('is-off');
            }
        };

        const capture = () => {
            const video = root.querySelector('[data-ki-video]');
            if (!cam || !video || !video.videoWidth) return null;
            return toJpeg(video, video.videoWidth, video.videoHeight);
        };

        const showShot = () => {
            const box = root.querySelector('[data-ki-cam]');
            const img = root.querySelector('[data-ki-shot]');
            box.classList.toggle('is-shot', !!rs.shot);
            if (rs.shot) img.src = rs.shot; else img.removeAttribute('src');
            root.querySelector('[data-ki-retake]').disabled = !rs.shot;
        };

        const strip = () => {
            if (rs.tab === 'steps') {
                const shown = rs.steps.slice(-3);
                const saved = rs.steps.length;
                return `<div class="ki-strip">${shown.map(s => `<div class="ki-thumb" data-ph>${s.photo_id ? `<img data-photo-id="${s.photo_id}" alt="">` : ''}<span class="ki-thumb-no">${s.no}</span></div>`).join('')}
                    <div class="ki-thumb is-next"><span class="ki-thumb-no">${rs.next}</span></div></div>
                    <p class="ki-strip-text">${esc(L(plural(saved, 'saved_one', 'saved_few', 'saved_many'), {n: saved}))} · ${esc(L('saved_erp'))}</p>`;
            }
            const list = rs.refs[rs.tab];
            const n = rs.count[rs.tab];
            return `<div class="ki-strip">${list.map(r => `<div class="ki-thumb is-${rs.tab}" data-ph><img src="${r.src}" alt=""></div>`).join('')}
                <div class="ki-thumb is-next is-${rs.tab}">${icon(rs.tab === 'good' ? 'check' : 'x')}</div></div>
                <p class="ki-strip-text">${esc(L(rs.tab === 'good' ? 'refs_good' : 'refs_bad', {n, max: 6}))}</p>`;
        };

        const form = () => {
            if (rs.tab === 'steps') {
                const chips = [5, 10, 20].map(m => `<button type="button" class="ki-chip ${rs.minutes === m && !rs.custom ? 'is-on' : ''}" data-min="${m}" aria-pressed="${rs.minutes === m && !rs.custom}">${esc(L('min', {n: m}))}</button>`).join('');
                return `<h2 class="ki-form-title">${esc(L('step_n', {n: rs.next}))}</h2>
                    <label class="ki-field">${esc(L('what'))}<input data-ki-title maxlength="200" autocomplete="off" enterkeyhint="next"></label>
                    <label class="ki-field">${esc(L('note'))}<textarea data-ki-note maxlength="4000" rows="3" placeholder="${esc(L('note_ph'))}"></textarea></label>
                    <div class="ki-field">${esc(L('time'))}<div class="ki-chips">${chips}
                        <button type="button" class="ki-chip ${rs.custom ? 'is-on' : ''}" data-min-custom aria-pressed="${rs.custom}">${rs.custom && rs.minutes ? esc(L('min', {n: rs.minutes})) : '…'}</button></div>
                        <input class="ki-min-input" data-ki-min inputmode="numeric" maxlength="4" placeholder="${esc(L('min_ph'))}" ${rs.custom ? '' : 'hidden'} value="${rs.custom && rs.minutes ? rs.minutes : ''}"></div>
                    <p class="kiosk-error ki-err" data-ki-err role="alert"></p>
                    <button type="button" class="kiosk-btn is-primary ki-save" data-ki-save>${esc(L('next_step'))} ${icon('chevron-right')}</button>`;
            }
            const bad = rs.tab === 'bad';
            const reasons = d.reasons || [];
            return `<h2 class="ki-form-title ${bad ? 'is-bad' : 'is-good'}">${icon(bad ? 'x' : 'check')} ${esc(L(bad ? 'bad_ref' : 'good_ref', {n: rs.count[rs.tab] + 1}))}</h2>
                <p class="kiosk-muted">${esc(L(bad ? 'bad_help' : 'good_help'))}</p>
                ${bad ? `<div class="ki-field">${esc(L('why'))}<div class="ki-chips">${reasons.map(r => `<button type="button" class="ki-chip ${rs.reason === r.code ? 'is-on is-bad' : ''}" data-reason="${esc(r.code)}" aria-pressed="${rs.reason === r.code}">${esc(r.label)}</button>`).join('')}</div></div>` : ''}
                <label class="ki-field">${esc(L('caption'))}<input data-ki-caption maxlength="300" autocomplete="off" placeholder="${esc(L(bad ? 'caption_bad_ph' : 'caption_good_ph'))}"></label>
                <p class="kiosk-error ki-err" data-ki-err role="alert"></p>
                <button type="button" class="kiosk-btn is-primary ki-save" data-ki-save ${rs.count[rs.tab] >= 6 ? 'disabled' : ''}>${esc(L(bad ? 'save_bad' : 'save_good'))}</button>`;
        };

        const drawSide = () => {
            root.querySelector('[data-ki-form]').innerHTML = form();
            root.querySelector('[data-ki-bottom]').innerHTML = strip();
            root.querySelectorAll('[data-ki-tab]').forEach(b => { const on = b.dataset.kiTab === rs.tab; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', String(on)); });
            fillPhotos(root);
            bindForm();
        };

        const bindForm = () => {
            const f = root.querySelector('[data-ki-form]');
            f.querySelectorAll('[data-min]').forEach(b => b.addEventListener('click', () => {
                const m = Number(b.dataset.min);
                rs.minutes = rs.minutes === m && !rs.custom ? null : m;
                rs.custom = false;
                keepInputs(drawSide);
            }));
            f.querySelector('[data-min-custom]')?.addEventListener('click', () => {
                rs.custom = !rs.custom;
                if (!rs.custom) rs.minutes = null;
                keepInputs(drawSide);
                if (rs.custom) root.querySelector('[data-ki-min]').focus();
            });
            f.querySelector('[data-ki-min]')?.addEventListener('input', (e) => {
                const v = parseInt(e.target.value.replace(/\D/g, ''), 10);
                rs.minutes = Number.isFinite(v) && v > 0 ? Math.min(v, 1440) : null;
            });
            f.querySelectorAll('[data-reason]').forEach(b => b.addEventListener('click', () => { rs.reason = b.dataset.reason; keepInputs(drawSide); }));
            f.querySelector('[data-ki-save]').addEventListener('click', save);
        };

        // Rysowanie panelu bez utraty wpisanego tekstu.
        const keepInputs = (fn) => {
            const v = {};
            ['title', 'note', 'caption'].forEach(k => { const n = root.querySelector(`[data-ki-${k}]`); if (n) v[k] = n.value; });
            fn();
            Object.entries(v).forEach(([k, x]) => { const n = root.querySelector(`[data-ki-${k}]`); if (n) n.value = x; });
        };

        const err = (m) => { const n = root.querySelector('[data-ki-err]'); if (n) n.textContent = m || ''; };

        async function save() {
            if (rs.busy) return;
            err('');
            const photo = rs.shot || capture();
            let path, body;
            if (rs.tab === 'steps') {
                const title = root.querySelector('[data-ki-title]').value.trim();
                if (!title) { err(L('title_required')); root.querySelector('[data-ki-title]').focus(); return; }
                const note = root.querySelector('[data-ki-note]').value.trim();
                path = 'steps';
                body = {title, note: note || null, minutes: rs.minutes, photo};
            } else {
                if (!photo) { err(L('photo_required')); return; }
                if (rs.tab === 'bad' && !rs.reason) { err(L('reason_required')); return; }
                const caption = root.querySelector('[data-ki-caption]').value.trim();
                path = 'quality';
                body = {kind: rs.tab, photo, caption: caption || null, reason_code: rs.tab === 'bad' ? rs.reason : null};
            }
            rs.busy = true;
            const btn = root.querySelector('[data-ki-save]');
            btn.disabled = true;
            try {
                const r = await kit.api('POST', `/kiosk/recipe-instructions/${ctx.recipeId}/${path}`, body, true);
                if (!root.isConnected) return;
                if (path === 'steps') {
                    rs.steps = r.draft.steps;
                    rs.next = r.draft.next_no;
                    rs.added++;
                    if (r.step.photo_id && photo) photos.set(r.step.photo_id, Promise.resolve(photo));
                    kit.toast(L('step_saved', {n: r.step.no}));
                    rs.minutes = null; rs.custom = false;
                } else {
                    rs.refs[rs.tab].push({src: photo});
                    rs.count = {good: r.draft.good, bad: r.draft.bad};
                    rs.added++;
                    kit.toast(L(rs.tab === 'good' ? 'good_saved' : 'bad_saved'));
                    rs.reason = null;
                }
                rs.shot = null;
                showShot();
                drawSide();
            } catch (e) {
                err(e.message);
                btn.disabled = false;
            } finally { rs.busy = false; kit.resetIdle(); }
        }

        const sub = [L('recording'), who].filter(Boolean).join(' · ');
        root = screen(`<header class="ki-head"><button type="button" class="kiosk-btn is-small" data-ki-back aria-label="${esc(L('back'))}">‹ ${esc(L('back'))}</button>
                <div class="ki-head-title"><strong>${esc(d.name)}</strong><span>${esc(sub)}</span></div>
                <nav class="ki-tabs" aria-label="${esc(L('record'))}">
                    <button type="button" class="ki-tab" data-ki-tab="steps">${icon('list-ordered')} ${esc(L('tab_steps'))}</button>
                    <button type="button" class="ki-tab is-good" data-ki-tab="good">${icon('check')} ${esc(L('good'))}</button>
                    <button type="button" class="ki-tab is-bad" data-ki-tab="bad">${icon('x')} ${esc(L('bad'))}</button></nav></header>
            <div class="ki-rec">
                <div class="ki-cam is-off" data-ki-cam>
                    <video data-ki-video autoplay playsinline muted></video><img class="ki-cam-shot" data-ki-shot alt="">
                    <div class="ki-grid" aria-hidden="true"></div>
                    <span class="ki-live"><i aria-hidden="true"></i>${esc(L('live'))}</span>
                    <div class="ki-cam-off"><p>${esc(L('no_camera'))}</p>
                        <label class="kiosk-btn is-primary">${icon('camera')} ${esc(L('take_photo'))}<input type="file" accept="image/*" capture="environment" data-ki-file hidden></label></div>
                    <div class="ki-cam-bar">
                        <button type="button" class="kiosk-btn ki-cam-btn" data-ki-retake disabled>${icon('pencil')} ${esc(L('retake'))}</button>
                        <button type="button" class="ki-shutter" data-ki-shutter aria-label="${esc(L('shutter'))}"><span></span></button>
                        <button type="button" class="kiosk-btn ki-cam-btn" data-ki-torch hidden aria-pressed="false">${icon('flame')} ${esc(L('flash'))}</button>
                    </div>
                </div>
                <div class="ki-form" data-ki-form></div>
                <div class="ki-bottom" data-ki-bottom></div>
                <button type="button" class="kiosk-btn is-ok ki-send" data-ki-send>${icon('chevron-right')} ${esc(L('send'))}</button>
            </div>`);
        drawSide();
        showShot();
        root.querySelector('[data-ki-back]').addEventListener('click', () => leave(false));
        root.querySelector('[data-ki-send]').addEventListener('click', () => leave(true));
        root.querySelectorAll('[data-ki-tab]').forEach(b => b.addEventListener('click', () => { if (rs.tab !== b.dataset.kiTab) { rs.tab = b.dataset.kiTab; drawSide(); } }));
        root.querySelector('[data-ki-shutter]').addEventListener('click', () => {
            const shot = capture();
            if (!shot) { root.querySelector('[data-ki-file]').click(); return; }
            rs.shot = shot;
            showShot();
            kit.resetIdle();
        });
        root.querySelector('[data-ki-retake]').addEventListener('click', () => { rs.shot = null; showShot(); });
        root.querySelector('[data-ki-file]').addEventListener('change', async (e) => {
            const f = e.target.files && e.target.files[0];
            e.target.value = '';
            if (!f) return;
            try { rs.shot = (await readFile(f)).dataUrl; showShot(); } catch (er) { kit.toast(L('photo_error'), true); }
        });
        root.querySelector('[data-ki-torch]').addEventListener('click', async (e) => {
            if (!cam || !cam.track) return;
            cam.torch = !cam.torch;
            try { await cam.track.applyConstraints({advanced: [{torch: cam.torch}]}); } catch (er) { cam.torch = false; }
            e.currentTarget.setAttribute('aria-pressed', String(cam.torch));
            e.currentTarget.classList.toggle('is-on', cam.torch);
        });

        function leave(sent) {
            stop();
            if (sent) kit.toast(rs.added ? L('sent', {n: rs.added}) : L('sent_nothing'));
            ctx.back();
        }

        startCamera();
    }

    window.tfbKioskInstruction = {mount, stop};
})();
