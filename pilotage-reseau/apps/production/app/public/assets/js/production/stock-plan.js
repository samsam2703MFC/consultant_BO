/*
 * Produkcja › Plan zapasu na okres : okres (grudzień, Wielkanoc, lato, własny), założenia (rok bazowy, progresja, nowe sklepy,
 * bufor, zdolność), wykres tydzień po tygodniu, zapas w zamrażarce na każdy poniedziałek — razem i na produkt.
 * Serwer liczy wszystko (GET, nic nie zapisuje) ; zapisuje tylko « Zatwierdź plan ».
 */
(function () {
    'use strict';
    const app = document.getElementById('stockPlanApp');
    if (!app) return;
    const root = app.dataset.root;
    const body = app.querySelector('[data-sp-body]');
    let D = JSON.parse(document.getElementById('stockPlanBoot').textContent);
    let H = null;
    let view = 'stock';
    let filter = '';
    let showAll = false;
    let seq = 0;
    let draft = null;      // daty okresu wpisane, jeszcze nie policzone
    let touched = false;   // założenia zmienione od otwarcia planu
    let drawing = false;   // render() podmienia pola : zdarzenia z podmiany to nie zmiany użytkownika
    const LIMIT = 40;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const num = (v, d = 0) => v === null || v === undefined ? '—' : Number(v).toLocaleString('pl-PL', {minimumFractionDigits: d, maximumFractionDigits: d, useGrouping: 'always'});
    const dm = (d) => d ? `${d.slice(8, 10)}.${d.slice(5, 7)}` : '—';
    const full = (d) => d ? `${dm(d)}.${d.slice(0, 4)}` : '—';
    const signed = (v) => (v > 0 ? '+' : '') + num(v, 1) + ' %';
    const pl = (n, one, few, many) => n === 1 ? one : ([2, 3, 4].includes(n % 10) && ![12, 13, 14].includes(n % 100) ? few : many);
    const val = (v) => v === null || v === undefined ? '' : String(v).replace('.', ',');

    const query = (o) => Object.entries(o).filter(([, v]) => v !== null && v !== undefined && v !== '').map(([k, v]) => k + '=' + encodeURIComponent(v)).join('&');
    const state = () => ({from: D.period.from, to: D.period.to, build_from: D.period.build_from, hyp: JSON.stringify(H)});
    async function call(method, url, data) {
        const res = await fetch(root + url, {method, credentials: 'same-origin', headers: {'Accept': 'application/json', 'Content-Type': 'application/json'}, body: data ? JSON.stringify(data) : undefined});
        const out = await res.json().catch(() => ({message: 'Błąd serwera (' + res.status + ').'}));
        if (!res.ok || out.ok === false) throw new Error(out.message || 'Błąd serwera.');
        return out;
    }
    const fail = (title, err) => window.Swal ? Swal.fire({icon: 'error', title, text: err.message}) : alert(err.message);

    /** Nowe liczenie ; odpowiedź starszego zapytania jest pomijana, przy błędzie zostają poprzednie liczby (i wpisane daty okresu). */
    async function load(params, mine = ++seq) {
        app.classList.add('sp-busy');
        try {
            const res = await call('GET', '/ajax/production/stock-plan?' + query(params));
            if (mine !== seq) return;
            D = res.data; H = null; draft = null;
            history.replaceState(null, '', '?' + query({from: D.period.from, to: D.period.to}));
        } catch (e) {
            if (mine !== seq) return;
            H = null;
            fail('Nie policzono planu', e);
        } finally {
            if (mine === seq) { app.classList.remove('sp-busy'); render(); }
        }
    }
    const recalc = (extra = {}) => { touched = true; load(Object.assign(state(), extra)); };
    /** Inny okres z listy : założenia bieżącego planu nie przechodzą — pytamy, gdy coś w nich zmieniono. */
    async function open(from, to) {
        if (touched) {
            const text = 'Zmienione założenia tego planu (progresja, sklepy, wyłączenia…) nie są zatwierdzone i zostaną porzucone.';
            const ok = window.Swal ? (await Swal.fire({icon: 'question', title: 'Otworzyć inny okres ?', text, showCancelButton: true, confirmButtonText: 'Otwórz', cancelButtonText: 'Zostań'})).isConfirmed : confirm(text);
            if (!ok) return;
        }
        touched = false;
        load({from, to});
    }
    /** Daty okresu wpisane ręcznie : liczone dopiero, gdy obie są gotowe ; założenia zostają (chyba że nowy okres ma zatwierdzony plan). */
    function openDraft() {
        const P = D.period;
        if (!draft || !draft.from || !draft.to || draft.to < draft.from || (P && draft.from === P.from && draft.to === P.to)) return;
        const p = {from: draft.from, to: draft.to, keep: 1};
        if (P && H) { p.hyp = JSON.stringify(Object.assign({}, H, {base_from: null})); if (draft.from === P.from) p.build_from = P.build_from; }
        load(p);
    }

    // --- Fragmenty ---------------------------------------------------------------------------------------------------
    const presetOf = (P) => Object.keys(D.presets).find(k => P && D.presets[k].from === P.from && D.presets[k].to === P.to) || 'own';
    function periodCard() {
        const P = D.period || null;
        const cur = presetOf(P);
        const v = draft || {from: P ? P.from : '', to: P ? P.to : ''};
        const wait = !!(draft && P && (draft.from !== P.from || draft.to !== P.to));
        const wrong = v.from && v.to && v.to < v.from;
        const date = (attr, value, title = '') => `<input type="date" class="form-control" min="2020-01-01" max="2099-12-31" ${attr} value="${value}" title="${title}">`;
        const seg = Object.entries(D.presets).map(([k, p]) => `<button type="button" data-sp-preset="${k}" class="${k === cur ? 'active' : ''}" title="${full(p.from)} – ${full(p.to)}">${esc(p.label)} ${p.from.slice(0, 4)}</button>`).join('');
        return `<div class="kw-card"><div class="sp-form">
            <div class="sp-f"><span>Okres</span><div class="at-tabs">${seg}<button type="button" class="${cur === 'own' ? 'active' : ''}" data-sp-own>Własny</button></div></div>
            <label class="sp-f"><span>Od</span>${date('data-sp-from', v.from)}</label>
            <label class="sp-f"><span>Do</span>${date('data-sp-to', v.to)}</label>
            <div class="sp-actions sp-go" ${!wait && P ? 'hidden' : ''} data-sp-wait><button type="button" class="kw-btn pri" data-sp-go ${wrong ? 'disabled' : ''}>Policz ten okres</button></div>
            ${P ? `<label class="sp-f"><span>Rok bazowy od</span>${date('data-sp-base', P.base_from, `Porównanie : ${full(P.base_from)} – ${full(P.base_to)}`)}</label>
            <label class="sp-f"><span>Budować zapas od</span>${date('data-sp-build', P.build_from, 'Liczy się poniedziałek wybranego tygodnia')}</label>
            <div class="sp-actions" data-sp-ready ${wait ? 'hidden' : ''}><a class="kw-btn" target="_blank" rel="noopener" href="${esc(root + '/production/stock-plan/pdf?' + query(state()))}"><i class="bi bi-printer"></i> PDF</a>
                ${P.started ? '' : `<button type="button" class="kw-btn pri" data-sp-approve><i class="bi bi-check2"></i> ${D.approval ? 'Zatwierdź ponownie' : 'Zatwierdź plan'}</button>`}</div>` : ''}
        </div><p class="kw-lead sp-bad" data-sp-wrong ${wrong ? '' : 'hidden'}>Koniec okresu jest przed początkiem.</p>
        ${P && P.started ? `<p class="kw-lead">Okres już trwa : liczby dotyczą tygodni od ${full(P.build_from)} do końca okresu. Zatwierdzony plan zostaje bez zmian.</p>` : ''}${approval()}</div>`;
    }
    function approval() {
        const a = D.approval;
        const others = (D.recent || []).filter(r => !D.period || r.from !== D.period.from || r.to !== D.period.to);
        const list = others.length ? `<span class="at-sub">Inne zatwierdzone : ${others.map(r => `<button type="button" class="fc-lnk" data-sp-open="${r.from}|${r.to}">${full(r.from)} – ${full(r.to)}</button>`).join('')}</span>` : '';
        if (!a) return list ? `<div class="sp-appr">${list}</div>` : '';
        return `<div class="sp-appr"><span class="kw-badge ok">zatwierdzony ${full(a.approved_at.slice(0, 10))}, ${a.approved_at.slice(11, 16)}${a.by ? ' — ' + esc(a.by) : ''}</span>
            ${a.changed ? `<span class="kw-badge warn">liczby inne niż zatwierdzone (było : ${num(a.cartons)} kart. w okresie, zapas maks. ${num(a.peak_stock)})</span>` : a.changed_hyp ? '<span class="kw-badge warn">założenia inne niż zatwierdzone</span>' : ''}
            ${a.note ? `<span class="at-sub">${esc(a.note)}</span>` : ''}${list}</div>`;
    }
    function hypotheses() {
        const G = D.growth, C = D.capacity, P = D.period, T = D.totals, S = D.stores;
        const capAuto = C.auto.source === 'param' ? 'z parametru Prognozy 13 tygodni' : `${C.auto.people} ${pl(C.auto.people, 'pracownik', 'pracowników', 'pracowników')} × ${num(C.auto.fte_hours)} h`;
        const auto = (key, txt) => `<button type="button" class="fc-lnk" data-sp-auto="${key}">${txt}</button>`;
        const rows = D.new_shops.map(s => `<tr><td>${esc(s.name)}<small>${s.auto !== null ? `z zamówień : ${num(s.auto)} % (${s.weeks} ${pl(s.weeks, 'pełny tydzień', 'pełne tygodnie', 'pełnych tygodni')})` : 'za mało tygodni — wartość ' + (s.future !== null ? 'z wpisu ręcznego' : 'domyślna')}</small></td>
                <td>${full(s.first)}</td><td class="r"><span class="sp-pct"><input type="text" inputmode="decimal" class="form-control" data-sp-share="${s.id}" value="${val(s.share)}" aria-label="Udział : ${esc(s.name)}"> %</span></td>
                <td>${s.manual ? auto('share:' + s.id, 'auto') : ''}</td></tr>`).join('');
        const future = D.hyp.future.map((s, i) => `<tr><td><input type="text" class="form-control" maxlength="80" data-sp-future="${i}:name" value="${esc(s.name)}" aria-label="Nazwa przyszłego sklepu">${D.matched[i] ? `<small>już zamawia jako « ${esc(D.matched[i])} » — wpis nie jest liczony</small>` : ''}</td>
                <td><input type="date" class="form-control" min="2020-01-01" max="2099-12-31" data-sp-future="${i}:opening" value="${s.opening}" aria-label="Data otwarcia"></td>
                <td class="r"><span class="sp-pct"><input type="text" inputmode="decimal" class="form-control" data-sp-future="${i}:share" value="${val(s.share)}" aria-label="Udział"> %</span></td>
                <td><button type="button" class="fc-lnk" data-sp-del="${i}" title="Usuń z planu">usuń</button></td></tr>`).join('');
        const lost = D.lost.length ? `<p class="kw-lead" title="${esc(D.lost.map(l => l.name + ' : ' + num(l.cartons) + ' kart.').join('\n'))}">Pominięci, bo przestali zamawiać (rok temu tak, od 8 tygodni nic) : ${esc(D.lost.slice(0, 4).map(l => l.name).join(', '))}${D.lost.length > 4 ? ` i ${D.lost.length - 4} innych` : ''}.</p>` : '';
        return `<div class="kw-card"><h5>Założenia <span class="at-sub">liczone automatycznie — każdą wartość można zmienić</span></h5><div class="sp-hyp">
            <div class="sp-box"><span class="sp-t">${P.base_manual ? 'Okres bazowy' : 'N-1 : ten sam okres rok temu'}</span><b>${num(T.n1)}</b>
                <small>kartonów z zamówień ${full(P.base_from)} – ${full(P.base_to)}${P.easter ? ' (od Wielkanocy do Wielkanocy)' : ' (te same dni tygodnia)'}${P.started ? ', tylko pozostałe tygodnie' : ''} ; ${S.base_clients} ${pl(S.base_clients, 'klient', 'klientów', 'klientów')}. Bez nowych sklepów, bez klientów, którzy przestali zamawiać, i bez wycofanych produktów (razem z nimi : ${num(T.n1_total)}).</small>${P.base_manual ? auto('base', 'wróć do automatycznego') : ''}</div>
            <div class="sp-box"><span class="sp-t">Progresja sklepów porównywalnych</span><span class="sp-pct sp-big"><input type="text" inputmode="decimal" class="form-control" data-sp-growth value="${val(G.applied)}" aria-label="Progresja"> %</span>
                <small>${P.same_year ? 'baza z tego samego roku : 0 %' : G.value === null ? 'brak danych rok temu' : `z danych : ${signed(G.value)} — ${G.clients} ${pl(G.clients, 'klient', 'klientów', 'klientów')}, ${G.weeks} ostatnich tygodni, te same produkty : ${num(G.now)} wobec ${num(G.last)} kart.`}</small>${G.manual ? auto('growth', 'wróć do automatycznej') : ''}</div>
            <div class="sp-box"><span class="sp-t">Zdolność i bufor</span>
                <span class="sp-pct"><input type="text" inputmode="decimal" class="form-control" data-sp-cap value="${val(C.hours)}" aria-label="Godziny na tydzień"> h / tydzień</span>
                <small>${C.manual ? 'wpisane ręcznie' : capAuto} ; święta odjęte${T.no_hours ? ` ; ${T.no_hours} z ${T.products} produktów bez czasu — średnia` : ''}</small>${C.manual ? auto('cap', 'wróć do automatycznej') : ''}
                <span class="sp-pct"><input type="text" inputmode="decimal" class="form-control" data-sp-buffer value="${val(D.hyp.buffer_days)}" aria-label="Bufor w dniach"> dni wysyłek jako bufor</span></div>
            <div class="sp-box sp-shops"><span class="sp-t">Nowe sklepy</span>
                ${rows || future ? `<div class="table-responsive"><table class="kw-t"><thead><tr><th>Sklep</th><th>Otwarcie / 1. wysyłka</th><th class="r">Udział średniego sklepu</th><th></th></tr></thead><tbody>${rows}${future}</tbody></table></div>` : '<small>Żaden sklep nie zaczął zamawiać po początku okresu bazowego.</small>'}
                <button type="button" class="kw-btn" data-sp-add><i class="bi bi-plus"></i> Dodaj przyszły sklep</button>
                <small>Średni sklep : ${S.count} ${S.network ? 'sklepów sieci' : 'klientów'} zamawiających rok temu i teraz.</small></div>
            </div>${lost}</div>`;
    }
    function tiles() {
        const T = D.totals, W = D.weeks, pk = W[T.peak_week], ps = W[T.peak_stock_week], pp = W[T.peak_pallets_week];
        const over = T.places > 0 && T.peak_pallets > T.places;
        const g = T.n1_total > 0 ? `${signed((T.forecast / T.n1_total - 1) * 100)} wobec ${D.period.base_manual ? 'okresu bazowego' : 'roku temu'} (${num(T.n1_total)})` : 'brak porównania';
        const cell = (cls, l, v, s) => `<div class="${cls}"><span>${l}</span><b>${v}</b><small>${s}</small></div>`;
        return `<div class="kw-tiles sp-tiles">${cell('', D.period.started ? 'Prognoza do końca okresu' : 'Prognoza okresu', num(T.forecast), 'kartonów · ' + g)}
            ${cell('', 'Szczyt tygodnia', num(pk.demand), `tydz. ${pk.iso_week} (${dm(pk.week_start)})${pk.capacity_cartons ? ' · ' + num(pk.demand / pk.capacity_cartons * 100) + ' % zdolności' : ''}`)}
            ${cell(T.missing_hours > 0 ? 'todo' : '', 'Zdolność w szczycie', num(pk.capacity_cartons), T.missing_hours > 0 ? `brakuje ${num(T.missing_hours)} h w planie` : `kartonów / tydzień (${num(pk.capacity_hours)} h)`)}
            ${cell('', 'Zapas maks. w zamrażarce', num(T.peak_stock), `kartonów, poniedziałek ${dm(ps.week_start)} (tydz. ${ps.iso_week})`)}
            ${cell(over ? 'todo' : '', 'Miejsca w zamrażarce', num(T.peak_pallets, 1) + (T.places ? ' / ' + num(T.places) : ''), T.places ? (over ? `palet — brakuje ${num(Math.ceil(T.peak_pallets - T.places))} (tydz. ${pp.iso_week})` : 'palet — mieści się') : 'palet — liczba miejsc nie podana')}</div>`;
    }
    function chart() {
        const W = D.weeks.slice(0, D.count), X0 = 58, WD = 1200, Y0 = 220, HT = 190, bw = (WD - X0 - 10) / W.length;
        const top = Math.max(1, ...W.map(w => Math.max(w.demand, w.stock, w.capacity_cartons || 0))) * 1.08;
        const mag = Math.pow(10, Math.floor(Math.log10(top / 4)));
        const step = [1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10].map(m => m * mag).find(s => s * 4 >= top) || mag * 10;
        const y = (v) => Y0 - v / (step * 4) * HT;
        let s = '';
        for (let i = 0; i <= 4; i++) s += `<line x1="${X0}" x2="${WD}" y1="${y(step * i)}" y2="${y(step * i)}" class="g"/><text x="${X0 - 8}" y="${y(step * i) + 4}" text-anchor="end">${num(step * i)}</text>`;
        W.forEach((w, i) => {
            const x = X0 + i * bw, b = Math.min(70, bw * .6), bx = x + (bw - b) / 2;
            let at = 0;
            const minus = Math.min(0, w.growth);
            const segs = [['n1', w.n1 + minus], ['up', Math.max(0, w.growth)], ['new', w.new], ['ord', w.orders]];
            s += `<g><title>${esc(`tydz. ${w.iso_week} (${dm(w.week_start)})\nwysyłki ${num(w.demand)} : N-1 ${num(w.n1)}, progresja ${num(w.growth)}, nowe sklepy i produkty ${num(w.new)}, zamówienia ponad prognozę ${num(w.orders)}\nprodukcja ${num(w.production)}, zapas w poniedziałek ${num(w.stock)}`)}</title><rect x="${x}" y="${Y0 - HT}" width="${bw}" height="${HT}" fill="transparent"/>`;
            segs.forEach(([k, v]) => { if (v > 0) { s += `<rect class="b-${k}" x="${bx}" y="${y(at + v)}" width="${b}" height="${Math.max(0, y(at) - y(at + v))}"/>`; at += v; } });
            s += `</g>${w.in_period ? `<rect class="per" x="${x + 2}" y="${Y0 + 3}" width="${bw - 4}" height="4"/>` : ''}
                <text class="wk" x="${x + bw / 2}" y="${Y0 + 22}" text-anchor="middle">${w.iso_week}</text>${W.length <= 24 ? `<text x="${x + bw / 2}" y="${Y0 + 36}" text-anchor="middle">${dm(w.week_start)}</text>` : ''}`;
            if (w.capacity_cartons) s += `<line class="cap" x1="${x}" x2="${x + bw}" y1="${y(w.capacity_cartons)}" y2="${y(w.capacity_cartons)}"/>`;
        });
        s += `<polyline class="st" points="${W.map((w, i) => `${X0 + (i + .5) * bw},${y(w.stock)}`).join(' ')}"/>` + W.map((w, i) => `<circle class="sd" cx="${X0 + (i + .5) * bw}" cy="${y(w.stock)}" r="4"/>`).join('');
        const lg = (c, t) => `<span><i class="${c}"></i>${t}</span>`;
        return `<div class="kw-card"><h5>Tydzień po tygodniu <span class="at-sub">kartony</span></h5><div class="table-responsive"><svg class="sp-svg" viewBox="0 0 ${WD} 262" role="img" aria-label="Wysyłki, zdolność i zapas w zamrażarce na tydzień — te same liczby są w tabeli poniżej">${s}</svg></div>
            <div class="sp-legend">${lg('b-n1', 'N-1')}${lg('b-up', 'progresja')}${lg('b-new', 'nowe sklepy i produkty')}${W.some(w => w.orders > 0) ? lg('b-ord', 'zamówienia ponad prognozę') : ''}${lg('l-st', 'zapas w zamrażarce (poniedziałek)')}${lg('l-cap', 'zdolność produkcji')}${lg('per', 'okres')}</div></div>`;
    }
    const STATE = {ok: ['ok', 'ok'], full: ['warn', 'pełna zdolność'], freezer: ['bad', 'brak miejsca'], capacity: ['bad', 'brak godzin'], after: ['', 'po okresie']};
    function weeks() {
        const T = D.totals;
        const rows = D.weeks.map((w, i) => {
            const pct = T.places > 0 ? w.pallets_all / T.places * 100 : null;
            const [cls, txt] = STATE[w.state];
            return `<tr class="${w.in_period ? 'sp-in' : ''}${w.after ? ' okrow' : ''}"><td><b>${w.iso_week}</b>${w.in_period ? ' <span class="kw-badge">okres</span>' : ''}</td>
                <td>${full(w.week_start)}${w.off.length ? ` <span class="fc-off" title="${esc(w.off.map(o => dm(o.date) + ' ' + o.name).join(' ; '))}">${5 - w.off.length} dni</span>` : ''}</td>
                <td class="r">${w.after ? '' : num(w.demand)}</td><td class="r">${w.after ? '' : num(w.production)}</td>
                <td class="r">${w.after || w.capacity_hours === null ? '' : `${num(w.hours)} / ${num(w.capacity_hours)} h`}</td>
                <td class="r sp-stock">${num(w.stock)}</td><td class="r">${num(w.pallets, 1)}</td>
                <td>${pct === null ? num(w.pallets_all, 1) + ' pal.' : `<span class="sp-meter ${pct > 100 ? 'bad' : pct > 85 ? 'warn' : ''}"><i style="width:${Math.min(100, pct)}%"></i></span>${num(w.pallets_all, 1)} / ${num(T.places)}`}</td>
                <td><span class="kw-badge ${cls}">${txt}</span></td></tr>`;
        }).join('');
        return `<div class="kw-card"><h5>W zamrażarce na dzień <span class="at-sub">zapas potrzebny w poniedziałek rano, z buforem ${num(D.hyp.buffer_days, D.hyp.buffer_days % 1 ? 1 : 0)} dni wysyłek</span></h5>
            <p class="kw-lead">Na ${full(D.weeks[0].week_start)} potrzeba <b>${num(D.weeks[0].stock)}</b> kartonów, dziś leży <b>${num(T.stock_now)}</b> : produktom, których jest za mało, brakuje <b>${num(T.start_missing)}</b>, innych jest o <b>${num(T.start_surplus)}</b> za dużo (stan dziś, przed produkcją i wysyłkami do tego dnia). « Do produkcji » zakłada, że w pierwszy poniedziałek leży dokładnie potrzebny zapas : nadwyżka zmniejsza pierwsze tygodnie. Zajętość : potrzebny zapas i inne produkty, które leżą w zamrażarce dziś (${num(T.other_pallets, 1)} pal.).</p>
            <div class="table-responsive"><table class="kw-t"><thead><tr><th>Tydz.</th><th>Poniedziałek</th><th class="r">Wysyłki</th><th class="r">Do produkcji</th><th class="r">Godziny</th><th class="r">W zamrażarce (kart.)</th><th class="r">Palety</th><th>Zajętość zamrażarki</th><th>Stan</th></tr></thead><tbody>${rows}</tbody></table></div></div>`;
    }
    function products() {
        const q = filter.trim().toLowerCase();
        const all = D.products.filter(p => !q || p.name.toLowerCase().includes(q));
        const shown = showAll || q ? all : all.slice(0, LIMIT);
        const cols = view === 'stock' ? D.weeks : D.weeks.slice(0, D.count);
        const flags = (p) => [p.is_new ? '<span class="fc-src">nowy produkt</span>' : '', p.never_frozen ? '<span class="fc-src">nie mrozić</span>' : '', p.not_sold ? '<span class="fc-src sp-warn" title="Rok temu tak, od 8 tygodni bez sprzedaży">bez sprzedaży</span>' : '',
            p.cpp === null ? '<span class="fc-src sp-warn" title="Karta produktu bez kartonów na paletę — palety nie liczone">brak kart./pal.</span>' : ''].join('');
        const rows = shown.map(p => `<tr><td><span class="sp-name" title="${esc(p.name)}">${esc(p.name)}</span>${flags(p)}</td><td>${num(p.n1)}</td><td class="s">${num(p.forecast)}</td><td>${num(p.now)}</td>
            ${cols.map((w, i) => { const v = p[view][i]; return `<td class="${v ? '' : 'z'}${w.in_period ? ' sp-inc' : ''}">${v ? num(v) : '—'}${v && view === 'stock' && p.cpp ? `<small>${num(v / p.cpp, 1)} pal.</small>` : ''}</td>`; }).join('')}
            <td title="${p.shelf_life ? `DLC ${p.shelf_life} dni × ${num(D.period.shelf_pct)} %` : 'Brak DLC na karcie produktu — bez limitu'}">${p.never_frozen ? '0' : p.max_weeks === null ? '—' : p.max_weeks}</td>
            <td><button type="button" class="fc-lnk" data-sp-excl="${p.product_id}" title="Nie liczyć w planie : ${esc(p.name)}" aria-label="Wyłącz z planu : ${esc(p.name)}">wyłącz</button></td></tr>`).join('');
        const list = (label, items, fn) => items.length ? `<p class="kw-lead">${label} : ${items.map(fn).join(', ')}</p>` : '';
        return `<div class="kw-card"><h5>Na produkt : ${view === 'stock' ? 'w zamrażarce na każdy poniedziałek' : 'do produkcji w tygodniu'} <span class="at-sub">kartony</span></h5>
            <div class="fc-filter"><div class="at-tabs"><button type="button" data-sp-view="stock" class="${view === 'stock' ? 'active' : ''}">W zamrażarce</button><button type="button" data-sp-view="production" class="${view === 'production' ? 'active' : ''}">Do produkcji</button></div>
                <input type="search" class="form-control" placeholder="Szukaj produktu…" data-sp-filter value="${esc(filter)}" aria-label="Szukaj produktu"></div>
            <div class="table-responsive"><table class="fc-t sp-pt"><thead><tr><th>Produkt</th><th>N-1</th><th>Prognoza okresu</th><th>Dziś</th>${cols.map(w => `<th><b>${w.iso_week}</b>${dm(w.week_start)}</th>`).join('')}<th title="Najwcześniej ile tygodni przed wysyłką można wyprodukować (DLC)">Maks. tyg.</th><th></th></tr></thead><tbody>${rows || `<tr><td colspan="${cols.length + 6}">Brak produktów.</td></tr>`}</tbody></table></div>
            ${!showAll && !q && all.length > LIMIT ? `<button type="button" class="kw-btn" data-sp-all>Pokaż wszystkie (${all.length})</button>` : ''}
            ${list('Wyłączone z planu', D.excluded, p => `${esc(p.name)} <button type="button" class="fc-lnk" data-sp-incl="${p.id}">przywróć</button>`)}
            ${list('Pominięte, bo nieaktywne', D.withdrawn, p => `${esc(p.name)} (${num(p.cartons)})`)}</div>`;
    }
    function decisions() {
        const items = D.decisions.map(d => `<li class="${d.level}"><b>${esc(d.title)}</b> ${esc(d.text)}</li>`).join('');
        return `<div class="sp-two"><div class="kw-card"><h5>Co trzeba zdecydować</h5>${items ? `<ul class="sp-dec">${items}</ul>` : '<p class="at-empty">Nic : plan mieści się w zdolności i w zamrażarce.</p>'}</div>
            <div class="kw-card"><h5>Jak to jest liczone</h5><ul class="sp-how">
                <li><b>Prognoza tygodnia</b> = zamówienia z tego samego tygodnia rok temu × (1 + progresja) + nowe sklepy (średni sklep × udział) ; produkt wprowadzony w ciągu roku : średnia ostatnich tygodni. Gdy zamówienia już złożone są większe, liczą się zamówienia.</li>
                <li><b>Zapas w poniedziałek</b> liczymy od końca okresu : gdy tydzień wymaga więcej godzin niż zdolność, nadwyżka jest produkowana wcześniej i czeka w zamrażarce (najpierw produkty z długą DLC). Do tego bufor.</li>
                <li><b>DLC</b> : karton czeka u nas najwyżej ${num(D.period.shelf_pct)} % przydatności z karty produktu${D.totals.no_shelf ? ` (${D.totals.no_shelf} ${pl(D.totals.no_shelf, 'produkt', 'produkty', 'produktów')} bez DLC — bez limitu)` : ''}.</li>
                <li><b>Palety</b> = kartony ÷ kartony na paletę${D.totals.no_cpp ? ` (${D.totals.no_cpp} ${pl(D.totals.no_cpp, 'produkt', 'produkty', 'produktów')} bez tej liczby — poza paletami)` : ''}.</li></ul></div></div>`;
    }

    function draw() {
        if (D.error || !D.period) {
            body.innerHTML = `<div class="kw">${periodCard()}<div class="kw-card"><p class="at-empty">${esc(D.error || 'Wybierz okres.')}</p></div></div>`;
            return;
        }
        if (!H) H = JSON.parse(JSON.stringify(D.hyp));
        // PHP zapisuje pustą mapę jako [] : udziały muszą być obiektem (id sklepu => %).
        if (Array.isArray(H.shares)) H.shares = Object.assign({}, H.shares);
        const empty = !D.products.length;
        body.innerHTML = `<div class="kw">${periodCard()}${hypotheses()}${empty ? '<div class="kw-card"><p class="at-empty">Brak kartonów w okresie bazowym i brak zamówień — nie ma z czego policzyć planu.</p></div>' : tiles() + chart() + weeks() + products()}${decisions()}</div>`;
    }

    /** Rysuje stronę i oddaje fokus : pole w trakcie pisania zachowuje tekst i kursor, reszta jest już nowa. */
    function render() {
        const a = document.activeElement;
        const attr = a && body.contains(a) ? Array.from(a.attributes).find(x => x.name.startsWith('data-sp-')) : null;
        const same = attr ? Array.from(body.querySelectorAll(`[${attr.name}]`)).filter(x => x.getAttribute(attr.name) === attr.value).indexOf(a) : -1;
        const typed = attr && 'value' in a && a.tagName === 'INPUT' && (a.dataset.typing || a.value !== a.defaultValue) ? a.value : null;
        let sel = null;
        try { if (a && a.selectionStart !== null) sel = [a.selectionStart, a.selectionEnd]; } catch (e) { /* date */ }
        drawing = true;
        draw();
        drawing = false;
        if (!attr) return;
        const b = Array.from(body.querySelectorAll(`[${attr.name}]`)).filter(x => x.getAttribute(attr.name) === attr.value)[same];
        if (!b || b.hidden) return;
        b.focus({preventScroll: true});
        if (typed !== null) { b.value = typed; if (a.dataset.typing) b.dataset.typing = '1'; }
        if (sel && b.type !== 'date' && b.setSelectionRange) try { b.setSelectionRange(sel[0], sel[1]); } catch (e) { /* bez kursora */ }
    }

    // --- Zdarzenia ----------------------------------------------------------------------------------------------------
    /** Zmiana pola : raz na wartość (« change », wyjście z pola albo Enter — co nastąpi pierwsze). */
    function commit(t) {
        const d = t.dataset;
        delete d.typing;
        if (t.value === t.defaultValue) return;
        if (t.type === 'date' && t.value && t.value < '2020-01-01') return;
        t.defaultValue = t.value;
        const text = t.value.trim();
        if ('spBase' in d) { H.base_from = text || null; recalc(); }
        else if ('spBuild' in d) recalc({build_from: text});
        else if ('spGrowth' in d) { H.growth = text || null; recalc(); }
        else if ('spCap' in d) { H.capacity_hours = text || null; recalc(); }
        else if ('spBuffer' in d) { H.buffer_days = text || null; recalc(); }
        else if ('spShare' in d) { if (text) H.shares[d.spShare] = text; else delete H.shares[d.spShare]; recalc(); }
        else if ('spFuture' in d) { const [i, k] = d.spFuture.split(':'); if (k === 'opening' && !text) return; H.future[i][k] = text; recalc(); }
    }
    const isPeriod = (t) => t && t.dataset && ('spFrom' in t.dataset || 'spTo' in t.dataset);
    /** Daty okresu : tylko zapamiętane ; przycisk « Policz ten okres » zamiast PDF i zatwierdzenia starego okresu. */
    function keepDraft() {
        draft = {from: app.querySelector('[data-sp-from]').value, to: app.querySelector('[data-sp-to]').value};
        const P = D.period, wait = !P || draft.from !== P.from || draft.to !== P.to, wrong = !!(draft.from && draft.to && draft.to < draft.from);
        app.querySelector('[data-sp-wait]').hidden = !wait;
        app.querySelector('[data-sp-go]').disabled = wrong || !draft.from || !draft.to;
        app.querySelector('[data-sp-wrong]').hidden = !wrong;
        const ready = app.querySelector('[data-sp-ready]');
        if (ready) ready.hidden = wait;
    }
    app.addEventListener('keydown', (e) => {
        const t = e.target;
        if (t.tagName !== 'INPUT' || 'spFilter' in t.dataset) return;
        if (e.key === 'Enter') { e.preventDefault(); if (isPeriod(t)) { keepDraft(); openDraft(); } else commit(t); }
        // Pisanie daty : przeglądarka zgłasza zmianę po każdej cyfrze, która daje poprawną datę.
        else if (t.type === 'date' && e.key !== 'Tab') t.dataset.typing = '1';
    });
    app.addEventListener('change', (e) => {
        const t = e.target;
        if (drawing || t.tagName !== 'INPUT' || 'spFilter' in t.dataset) return;
        if (isPeriod(t)) keepDraft();
        else if (!t.dataset.typing) commit(t);
    });
    app.addEventListener('focusout', (e) => {
        const t = e.target;
        if (drawing || t.tagName !== 'INPUT' || 'spFilter' in t.dataset) return;
        if (isPeriod(t)) { delete t.dataset.typing; keepDraft(); } else commit(t);
    });
    app.addEventListener('input', (e) => {
        if (!('spFilter' in e.target.dataset)) return;
        filter = e.target.value;
        render();
    });
    app.addEventListener('click', async (e) => {
        const b = e.target.closest('button');
        if (!b) return;
        const d = b.dataset;
        if (d.spPreset) open(D.presets[d.spPreset].from, D.presets[d.spPreset].to);
        else if ('spGo' in d) openDraft();
        else if ('spOwn' in d) app.querySelector('[data-sp-from]').focus();
        else if (d.spOpen) { const [from, to] = d.spOpen.split('|'); open(from, to); }
        else if (d.spView) { view = d.spView; render(); }
        else if ('spAll' in d) { showAll = true; render(); }
        else if (d.spAuto) {
            const [k, id] = d.spAuto.split(':');
            if (k === 'share') delete H.shares[id]; else H[{base: 'base_from', growth: 'growth', cap: 'capacity_hours'}[k]] = null;
            recalc();
        } else if ('spAdd' in d) { H.future.push({name: 'Nowy sklep ' + (H.future.length + 1), opening: D.period.from, share: D.default_share}); recalc(); }
        else if (d.spDel) { H.future.splice(Number(d.spDel), 1); recalc(); }
        else if (d.spExcl) { H.excluded.push(Number(d.spExcl)); recalc(); }
        else if (d.spIncl) { H.excluded = H.excluded.filter(x => x !== Number(d.spIncl)); recalc(); }
        else if ('spApprove' in d) {
            b.disabled = true;
            try {
                const res = await call('POST', '/ajax/production/stock-plan/approve', Object.assign(state(), {hyp: H, note: D.approval ? D.approval.note : null}));
                D = res.data; H = null; touched = false; render();
                if (window.Swal) Swal.fire({icon: 'success', title: res.message, timer: 1600, showConfirmButton: false});
            } catch (err) { b.disabled = false; fail('Nie zatwierdzono', err); }
        }
    });
    render();
})();
