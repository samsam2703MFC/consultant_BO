/*
 * [465] « Popraw pisownię » : relecture orthographique des champs d'une page par Claude (POST /ajax/spelling).
 *
 * SpellPanel.open(conteneurOuSélecteur) rassemble les input/textarea [data-spell] non vides du conteneur (visibles ou
 * non ; pas les champs désactivés ou en lecture seule), envoie {fields: [{key, text}]} et affiche à droite un panneau :
 * une ligne par champ corrigé (libellé data-spell-label, sinon le <label> du champ, sinon le placeholder), la
 * différence mot à mot (<del>/<ins>, calculée ici), une case cochée par défaut, « Zastosuj zaznaczone (n) » et
 * « Zamknij ». Rien n'est changé sans accord : seules les lignes cochées sont appliquées (valeur + événements input et
 * change, qui remontent), et seulement si le champ n'a pas été modifié entre-temps.
 *
 * Bouton générique : tout élément [data-spell-open="<sélecteur>"] ouvre le panneau sur ce conteneur (délégation sur
 * document : marche aussi pour les éléments ajoutés plus tard ; sélecteur vide = toute la page).
 * Envoi par at.send (page_components/ajax_helpers.twig) s'il existe, sinon fetch. Vanilla, sans compilation.
 */
(function () {
    'use strict';

    const LEAD = 'Tylko pisownia, interpunkcja i odmiana. Liczby, temperatury, nazwy produktów i składników zostają bez zmian.';
    let current = null; // panneau ouvert : {panel, rows, opener, token}
    let seq = 0;

    /* ---- Polonais : 1 poprawka, 2–4 poprawki, 5+ poprawek (12–14 : poprawek). */
    const plural = (n, one, few, many) => n === 1 ? one : (n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14) ? few : many);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    /* ---- Champs à relire ---------------------------------------------------------------- */
    function resolveRoot(target) {
        if (target && typeof target === 'object' && target.nodeType === 1) return target;
        if (typeof target === 'string' && target.trim() !== '') return document.querySelector(target);
        return document.body;
    }

    function labelOf(el, i) {
        const own = (el.dataset.spellLabel || '').trim();
        if (own) return own;
        const lab = el.labels && el.labels[0] ? el.labels[0].textContent.replace(/\s+/g, ' ').trim() : '';
        if (lab) return lab;
        const aria = (el.getAttribute('aria-label') || '').trim();
        if (aria) return aria;
        return (el.placeholder || '').trim() || 'Pole ' + (i + 1);
    }

    function collect(root) {
        const out = [];
        root.querySelectorAll('[data-spell]').forEach(el => {
            if (!el.matches('textarea, input:not([type]), input[type=text], input[type=search]')) return;
            if (el.disabled || el.readOnly || el.value.trim() === '') return;
            out.push({el, key: 'f' + out.length, label: labelOf(el, out.length), text: el.value});
        });
        return out;
    }

    /* ---- Différence mot à mot (LCS sur des jetons : mots, espaces, ponctuation) ---------------- */
    function tokenize(s) {
        return String(s).match(/\s+|[\p{L}\p{N}_]+|[^\s\p{L}\p{N}_]/gu) || [];
    }

    /** @return {Array<{t: 'eq'|'del'|'ins', s: string}>} segments, regroupés (suppressions puis ajouts par bloc). */
    function diff(a, b) {
        const x = tokenize(a), y = tokenize(b);
        let pre = 0;
        while (pre < x.length && pre < y.length && x[pre] === y[pre]) pre++;
        let suf = 0;
        while (suf < x.length - pre && suf < y.length - pre && x[x.length - 1 - suf] === y[y.length - 1 - suf]) suf++;
        const xs = x.slice(pre, x.length - suf), ys = y.slice(pre, y.length - suf);
        const n = xs.length, m = ys.length;
        let mid = [];
        if (n * m > 4000000) {
            // Très long texte : pas de LCS, tout le milieu en suppression + ajout.
            mid = xs.map(s => ({t: 'del', s})).concat(ys.map(s => ({t: 'ins', s})));
        } else {
            const L = Array.from({length: n + 1}, () => new Uint32Array(m + 1));
            for (let i = n - 1; i >= 0; i--) for (let j = m - 1; j >= 0; j--) {
                L[i][j] = xs[i] === ys[j] ? L[i + 1][j + 1] + 1 : Math.max(L[i + 1][j], L[i][j + 1]);
            }
            let i = 0, j = 0;
            while (i < n && j < m) {
                if (xs[i] === ys[j]) { mid.push({t: 'eq', s: xs[i]}); i++; j++; }
                else if (L[i + 1][j] >= L[i][j + 1]) mid.push({t: 'del', s: xs[i++]});
                else mid.push({t: 'ins', s: ys[j++]});
            }
            while (i < n) mid.push({t: 'del', s: xs[i++]});
            while (j < m) mid.push({t: 'ins', s: ys[j++]});
        }
        const ops = x.slice(0, pre).map(s => ({t: 'eq', s})).concat(mid, x.slice(x.length - suf).map(s => ({t: 'eq', s})));
        return group(widen(ops));
    }

    /* Un bloc de changement fait seulement d'espaces serait invisible (« Laminowanie : » → « Laminowanie: ») : il
       emporte le jeton voisin inchangé, affiché barré puis ajouté (<del> :</del><ins>:</ins>). */
    function widen(ops) {
        const out = ops.slice();
        let i = 0;
        while (i < out.length) {
            if (out[i].t === 'eq') { i++; continue; }
            let j = i;
            while (j < out.length && out[j].t !== 'eq') j++;
            if (out.slice(i, j).every(o => /^\s*$/.test(o.s))) {
                if (j < out.length) {
                    const s = out[j].s;
                    out.splice(j, 1, {t: 'del', s}, {t: 'ins', s});
                    j += 2;
                } else if (i > 0) {
                    const s = out[i - 1].s;
                    out.splice(i - 1, 1, {t: 'del', s}, {t: 'ins', s});
                    j += 1;
                }
            }
            i = j;
        }
        return out;
    }

    function group(ops) {
        const out = [];
        for (let i = 0; i < ops.length;) {
            if (ops[i].t === 'eq') {
                let s = '';
                while (i < ops.length && ops[i].t === 'eq') s += ops[i++].s;
                out.push({t: 'eq', s});
                continue;
            }
            let del = '', ins = '';
            while (i < ops.length && ops[i].t !== 'eq') { if (ops[i].t === 'del') del += ops[i].s; else ins += ops[i].s; i++; }
            if (del) out.push({t: 'del', s: del});
            if (ins) out.push({t: 'ins', s: ins});
        }
        return out;
    }

    /** Nombre de blocs changés (un <del> suivi d'un <ins> compte pour une poprawka). */
    function changes(segs) {
        let n = 0;
        segs.forEach((g, i) => { if (g.t === 'del' || (g.t === 'ins' && (i === 0 || segs[i - 1].t !== 'del'))) n++; });
        return n;
    }

    function diffHtml(segs) {
        return segs.map(g => g.t === 'eq' ? esc(g.s) : `<${g.t}>${esc(g.s)}</${g.t}>`).join('');
    }

    /* ---- Appel du serveur ------------------------------------------------------------------- */
    function send(fields) {
        const body = {fields: fields.map(f => ({key: f.key, text: f.text}))};
        if (window.at && typeof window.at.send === 'function') return window.at.send(SpellPanel.endpoint, 'POST', body);
        const root = SpellPanel.root ?? (window.at && window.at.root) ?? '';
        return fetch(root + SpellPanel.endpoint, {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
            body: JSON.stringify(body),
        }).then(r => r.json().catch(() => ({message: `Błąd serwera (HTTP ${r.status}).`})).then(b => ({ok: r.ok, ...b})),
            () => ({ok: false, network: true, message: 'Brak połączenia z serwerem — sprawdź sieć i spróbuj ponownie.'}));
    }

    /* ---- Panneau ---------------------------------------------------------------------------- */
    function build() {
        const panel = document.createElement('aside');
        panel.className = 'at-spell';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-modal', 'false');
        panel.setAttribute('aria-labelledby', 'at-spell-title');
        panel.tabIndex = -1;
        panel.innerHTML = `
            <div class="at-spell-head">
                <i class="bi bi-spellcheck" aria-hidden="true"></i>
                <b id="at-spell-title">Popraw pisownię</b>
                <span class="at-spell-count" aria-live="polite"></span>
                <button type="button" class="at-spell-x" data-spell-act="close" aria-label="Zamknij"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
            <p class="at-spell-lead">${esc(LEAD)}</p>
            <div class="at-spell-list" aria-live="polite"></div>
            <div class="at-spell-foot">
                <button type="button" class="btn btn-sm btn-primary" data-spell-act="apply" hidden>Zastosuj zaznaczone (0)</button>
                <button type="button" class="btn btn-sm btn-light" data-spell-act="close">Zamknij</button>
            </div>`;
        panel.addEventListener('click', (e) => {
            const act = e.target.closest('[data-spell-act]');
            if (!act) return;
            if (act.dataset.spellAct === 'close') close();
            else if (act.dataset.spellAct === 'apply') apply();
            else if (act.dataset.spellAct === 'retry' && current) run(current);
        });
        panel.addEventListener('change', (e) => { if (e.target.matches('.at-spell-row input[type=checkbox]')) refreshApply(); });
        return panel;
    }

    function setState(cur, html, {count = '', applyVisible = false} = {}) {
        cur.panel.querySelector('.at-spell-list').innerHTML = html;
        cur.panel.querySelector('.at-spell-count').textContent = count;
        cur.panel.querySelector('[data-spell-act=apply]').hidden = !applyVisible;
        cur.panel.setAttribute('aria-busy', 'false');
    }

    function refreshApply() {
        if (!current) return;
        const n = current.panel.querySelectorAll('.at-spell-row input[type=checkbox]:checked').length;
        const btn = current.panel.querySelector('[data-spell-act=apply]');
        btn.textContent = `Zastosuj zaznaczone (${n})`;
        btn.disabled = n === 0;
        current.panel.querySelectorAll('.at-spell-row').forEach(r => r.classList.toggle('is-off', !r.querySelector('input').checked));
    }

    function run(cur) {
        const token = cur.token = ++seq;
        const nf = cur.fields.length;
        cur.panel.setAttribute('aria-busy', 'true');
        setState(cur, `<div class="at-spell-state is-loading"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
            Sprawdzam ${nf} ${plural(nf, 'pole', 'pola', 'pól')}…</div>`);
        cur.panel.setAttribute('aria-busy', 'true');
        return Promise.resolve(send(cur.fields)).then(res => {
            if (current !== cur || cur.token !== token) return;
            if (!res || !res.ok) {
                setState(cur, `<div class="at-spell-state is-error" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                    <span>${esc((res && res.message) || 'Nie udało się sprawdzić pisowni.')}</span></div>
                    ${res && res.code === 'no_key' ? '' : '<button type="button" class="btn btn-sm btn-light at-spell-retry" data-spell-act="retry">Spróbuj ponownie</button>'}`);
                return;
            }
            const byKey = new Map(cur.fields.map(f => [f.key, f]));
            cur.rows = [];
            (res.corrections || []).forEach(c => {
                const f = byKey.get(c.key);
                if (!f || typeof c.corrected !== 'string' || c.corrected === f.text) return;
                const segs = diff(f.text, c.corrected);
                cur.rows.push({field: f, corrected: c.corrected, segs, n: Math.max(1, changes(segs))});
            });
            const skipped = Number(res.skipped || 0);
            const note = skipped > 0 ? `<p class="at-spell-note">Pominięto ${skipped} ${plural(skipped, 'propozycję', 'propozycje', 'propozycji')}
                zmieniające liczby albo cały tekst.</p>` : '';
            if (!cur.rows.length) {
                setState(cur, `<div class="at-spell-state is-empty"><i class="bi bi-check2-circle" aria-hidden="true"></i>
                    <span>Brak poprawek — ${nf === 1 ? 'tekst jest poprawny' : 'teksty są poprawne'}.</span></div>${note}`);
                return;
            }
            const total = cur.rows.reduce((s, r) => s + r.n, 0);
            const nr = cur.rows.length;
            const html = cur.rows.map((r, i) => `
                <label class="at-spell-row">
                    <input type="checkbox" class="form-check-input" checked data-spell-row="${i}">
                    <span class="at-spell-body"><small>${esc(r.field.label)}</small><span class="at-spell-diff">${diffHtml(r.segs)}</span></span>
                </label>`).join('');
            setState(cur, html + note, {
                count: `${total} ${plural(total, 'poprawka', 'poprawki', 'poprawek')} w ${nr} ${plural(nr, 'polu', 'polach', 'polach')}`,
                applyVisible: true,
            });
            refreshApply();
        });
    }

    function apply() {
        if (!current || !current.rows) return;
        let done = 0, stale = 0;
        current.panel.querySelectorAll('.at-spell-row input[type=checkbox]:checked').forEach(cb => {
            const r = current.rows[Number(cb.dataset.spellRow)];
            if (!r) return;
            const el = r.field.el;
            // Champ modifié pendant la relecture (ou retiré de la page) : on n'écrase pas.
            if (!el.isConnected || el.value !== r.field.text) { stale++; return; }
            el.value = r.corrected;
            el.dispatchEvent(new Event('input', {bubbles: true}));
            el.dispatchEvent(new Event('change', {bubbles: true}));
            done++;
        });
        close();
        const msg = (done ? `Zastosowano ${done} ${plural(done, 'poprawkę', 'poprawki', 'poprawek')}.` : 'Nic nie zmieniono.')
            + (stale ? ` Pominięto ${stale} ${plural(stale, 'pole zmienione', 'pola zmienione', 'pól zmienionych')} w międzyczasie.` : '');
        if (window.at && typeof window.at.notify === 'function') window.at.notify(stale === 0, msg);
        return {applied: done, stale};
    }

    /* Échap ferme le panneau (capture : une fenêtre Bootstrap ouverte dessous ne se ferme pas en même temps). */
    function onKey(e) {
        if (e.key === 'Escape' && current) { e.preventDefault(); e.stopPropagation(); close(); }
    }

    function close() {
        if (!current) return;
        const {panel, opener} = current;
        current = null;
        document.removeEventListener('keydown', onKey, true);
        panel.remove();
        if (opener) { opener.removeAttribute('aria-expanded'); if (opener.isConnected) opener.focus(); }
    }

    /**
     * Ouvre le panneau sur un conteneur (élément ou sélecteur ; vide = page entière).
     * @return {Promise<void>} résolue quand le résultat est affiché
     */
    function open(target, opts = {}) {
        close();
        const root = resolveRoot(target) || document.body;
        const panel = build();
        const opener = opts.opener || (document.activeElement !== document.body ? document.activeElement : null);
        // Ouvert depuis une fenêtre Bootstrap : le panneau va dans la fenêtre, sinon son piège à focus le lui reprend.
        const host = (opener && opener.closest && opener.closest('.modal')) || root.closest('.modal') || document.body;
        host.appendChild(panel);
        current = {panel, opener, fields: collect(root), rows: null, token: 0};
        if (opener && opener.setAttribute) opener.setAttribute('aria-expanded', 'true');
        document.addEventListener('keydown', onKey, true);
        panel.focus();
        if (!current.fields.length) {
            setState(current, '<div class="at-spell-state is-empty"><i class="bi bi-info-circle" aria-hidden="true"></i><span>Brak tekstu do sprawdzenia.</span></div>');
            return Promise.resolve();
        }
        return run(current);
    }

    // Bouton générique, aussi pour les éléments ajoutés après le chargement.
    document.addEventListener('click', (e) => {
        const btn = e.target.closest && e.target.closest('[data-spell-open]');
        if (!btn || btn.disabled) return;
        e.preventDefault();
        SpellPanel.open(btn.getAttribute('data-spell-open'), {opener: btn});
    });

    const SpellPanel = {open, close, apply, diff, tokenize, endpoint: '/ajax/spelling', root: undefined};
    window.SpellPanel = SpellPanel;
})();
