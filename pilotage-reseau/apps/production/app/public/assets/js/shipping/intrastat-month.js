// [398] Intrastat miesiąca (Kierownik produkcji — co miesiąc) : 1. wywóz (WDT) et przywóz (factures des fournisseurs UE) du mois
// écoulé, par société et par sens, regroupés par code CN × pays × VAT partenaire, CSV à recopier dans PUESC, 2. une décision par
// signal (code CN et masse par unité, kurs saisis ici ; VAT odbiorcy et factures corrigés dans l'ERP ; déclaration zgłoszona
// w PUESC avec numéro ou poniżej progu), 3. récapitulatif et validation → la tâche du mois se valide seule. Aucun XML officiel,
// aucun appel extérieur, aucun envoi : l'ERP prépare les chiffres, l'humain déclare.
(() => {
    const app = document.getElementById('imApp');
    if (!app || !window.tw) return;
    const {esc} = tw;
    let D = JSON.parse(document.getElementById('imBoot').textContent);
    let step = 1, reached = 1, busy = false;
    // Lista « Kody CN » : wpisane wartości, szukany tekst, wszystkie albo tylko bez kodu. Brakujące kursy starszych miesięcy, progi.
    const cat = {}, oldRate = {}, thr = {dispatch: '', arrival: ''};
    let catAll = false, catQuery = '', catOpen = location.hash === '#kody-cn';
    // Brouillons de l'étape 2 (décision, note, code CN, masse, kurs) par élément, gardés entre deux rendus.
    const draft = {};
    const STEPS = ['Przegląd', 'Do decyzji', 'Zatwierdź'];
    const DEC_CLS = {completed: 'ok', not_applicable: '', declared: 'ok', below_threshold: 'warn'};
    const SIG_CLS = {changed_after_declaration: 'bad', threshold_previous_year: 'bad', threshold_unknown: 'bad', threshold_exceeded: 'bad', threshold_below: 'ok', threshold_not_set: 'warn'};
    const KIND_ICON = {declaration: 'bi-file-earmark-spreadsheet', rate: 'bi-currency-exchange', product: 'bi-box-arrow-up-right', material: 'bi-box-arrow-in-down', partner: 'bi-person-badge', invoice: 'bi-receipt'};
    const sel = (k) => CSS.escape(k);
    const canFinish = () => !!D.can_finish;
    const nf = (v, d) => { const n = Number(v || 0), [i, f] = Math.abs(n).toFixed(d).split('.'), g = d === 2 ? f : (f || '').replace(/0+$/, ''); return (n < 0 ? '−' : '') + i.replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0') + (g ? ',' + g : ''); };
    const zl = (v) => nf(v, 2) + ' zł';
    const kg = (v) => nf(v, 3) + ' kg';
    const link = (l) => `<a class="tw-link" href="${at.root}${esc(l.href)}" target="_blank" rel="noopener" style="padding:0"><i class="bi bi-box-arrow-up-right"></i> ${esc(l.label)}</a>`;
    const links = (i) => i.links && i.links.length ? `<div style="display:flex;gap:4px 14px;flex-wrap:wrap">${i.links.map(link).join('')}</div>` : '';
    const csv = (dc) => `<a class="tw-link" style="padding:0" href="${at.root}/ajax/intrastat/month/csv?month=${D.month_key}&decl=${encodeURIComponent(dc.key)}"><i class="bi bi-filetype-csv"></i> CSV do PUESC</a>`;
    const eff = (i) => i.decision || i.earlier;
    const what = (i) => `<b><i class="bi ${KIND_ICON[i.kind] || 'bi-dot'}"></i> ${esc(i.title)}</b><small>${esc(i.kind_label)}${i.sub ? ' · ' + esc(i.sub) : ''}</small>`;
    const status = (i) => i.waiting ? tw.pill(i.kind === 'declaration' ? 'do zgłoszenia / decyzji' : 'do uzupełnienia', 'bad')
        : (eff(i) ? tw.pill(eff(i).label + (i.decision ? '' : ' (' + eff(i).month_label + ')'), DEC_CLS[eff(i).code] || '') : tw.pill('uzupełnione', 'ok'));
    const setting = (v) => v === null || v === undefined ? '<span class="tw-red">nie ustawiono</span>' : esc(v);

    function declTable(dc) {
        const head = [{label: 'Kod CN'}, {label: 'Kraj'}].concat(dc.dir === 'dispatch' ? [{label: 'VAT partnera'}] : [], [{label: 'Pochodzenie'}, {label: 'Masa netto', num: true}, {label: 'Wartość PLN', num: true}, {label: 'Dok.', num: true}, {label: 'Towary'}, {label: 'Uwagi'}]);
        const red = (v) => v ? esc(v) : '<span class="tw-red">—</span>';
        const rows = dc.rows.map(r => {
            const cells = [r.cn ? `<b>${esc(r.cn)}</b>` : red(null), red(r.country)];
            if (dc.dir === 'dispatch') cells.push(red(r.partner_vat));
            cells.push(r.origin ? esc(r.origin) : '<small class="tw-red">nieznane</small>', kg(r.mass_kg) + (r.mass_complete ? '' : ' <small class="tw-red">+ brak</small>'), (!r.value_complete && !r.value_pln ? '<span class="tw-red">—</span>' : zl(r.value_pln) + (r.value_complete ? '' : ' <small class="tw-red">+ bez kursu</small>')), String(r.docs),
                `<small>${esc(r.items.join(', '))}${r.items_count > r.items.length ? ' (+' + (r.items_count - r.items.length) + ')' : ''}</small>`,
                r.remarks.length ? `<small class="tw-red">${esc(r.remarks.join(', '))}</small>` : '');
            return {cls: r.remarks.length ? 'hl' : '', cells};
        });
        const thr = dc.threshold === null ? 'próg nie ustawiony' : `próg ${zl(dc.threshold)}`;
        return `<div class="tw-cap" style="display:flex;gap:12px;align-items:baseline;flex-wrap:wrap"><span>${esc(dc.dir_label)} — ${esc(dc.company_name)}${dc.company !== 'erp' ? ' · NIP ' + esc(dc.company) : ''}</span>
                <small>${zl(dc.value_pln)}${dc.value_complete ? '' : ' (bez pozycji bez kursu)'} · ${kg(dc.mass_kg)} · ${dc.docs} dok. · od początku ${esc(D.year)} ${zl(dc.year_pln)}${dc.year_complete ? '' : ' (niepełne)'} · cały ${esc(D.prev_year)} ${dc.prev_year_docs ? zl(dc.prev_year_pln) + (dc.prev_year_complete ? '' : ' (niepełne)') : 'brak dokumentów w ERP'} · ${thr}</small>${csv(dc)}</div>
            ${dc.correction ? tw.alert(`<div><b>Korekta do złożenia</b> : ${esc(dc.correction)}</div>`, 'bad') : ''}
            ${tw.table(head, rows)}`;
    }

    const inp = (attrs, value, ph, w) => `<input class="form-control form-control-sm" ${attrs} value="${esc(value)}" placeholder="${esc(ph)}" style="max-width:${w}px;min-height:36px;border-radius:9px">`;
    /** Miesiąc : poprzedni (do zatwierdzenia) albo dowolny wcześniejszy (podgląd, CSV, korekty). */
    const monthBar = () => `<div style="display:flex;gap:8px 12px;align-items:center;flex-wrap:wrap"><label for="imMonth"><b>Miesiąc</b></label>
            <input type="month" id="imMonth" class="form-control form-control-sm" data-im-month min="2020-01" max="${esc(D.month_max)}" value="${esc(D.month_key)}" style="max-width:180px;min-height:36px;border-radius:9px">
            ${D.is_current ? '' : `<span>Wcześniejszy miesiąc : podgląd, CSV i korekty.</span><button type="button" class="tw-btn ghost sm" data-im-current>Wróć do bieżącego przeglądu</button>`}</div>`;
    const corrections = () => D.corrections.length ? tw.alert(`<div><b>Korekty do złożenia w PUESC</b> : dane zgłoszonych miesięcy zmieniły się.</div>` + D.corrections.map(c =>
        `<div style="margin-top:6px"><b>${esc(c.month_label)}, ${esc(c.dir_label)}</b>${c.company && c.company !== 'erp' ? ' · NIP ' + esc(c.company) : ''} : ${esc(c.detail)} <button type="button" class="tw-btn ghost sm" data-im-open="${esc(c.month)}">Otwórz miesiąc</button></div>`).join(''), 'bad') : '';
    /** Progi : wpisywane przez użytkownika, ERP ich nie proponuje. */
    function thresholdForm() {
        const miss = ['dispatch', 'arrival'].filter(k => D.settings['threshold_' + k] === null);
        if (!miss.length) return '';
        const label = {dispatch: 'Wywóz', arrival: 'Przywóz'};
        const intro = `<div><b>Wpisz próg Intrastat</b> (${miss.map(k => label[k].toLowerCase()).join(', ')}) na ${esc(D.year)} rok, w złotych, z ogłoszenia GUS. Bez progu nie można zapisać « Poniżej progu ».</div>`;
        if (!D.settings_link) return tw.alert(intro + '<div>Progi wpisuje osoba z dostępem do Ustawień (administrator).</div>', 'warn');
        return tw.alert(intro + `<div style="display:flex;gap:8px 14px;align-items:center;flex-wrap:wrap;margin-top:8px">${miss.map(k =>
            `<label style="display:flex;gap:6px;align-items:center">${label[k]} ${inp(`inputmode="decimal" data-im-thr="${k}"`, thr[k], 'kwota w zł', 160)}</label>`).join('')}
            <button type="button" class="tw-btn ghost sm" data-im-save-thr ${busy || !miss.some(k => thr[k].trim()) ? 'disabled' : ''}>Zapisz progi</button></div>`, 'warn');
    }
    /** Miesiące bez kursu : bez nich sumy roku są niepełne. */
    function missingRates() {
        if (!D.missing_rates.length) return '';
        return '<div class="tw-cap">Brakujące kursy wcześniejszych miesięcy</div>' + tw.table([{label: 'Miesiąc'}, {label: 'Wartość w walucie', num: true}, {label: 'Dok.', num: true}, {label: 'Kurs PLN'}], D.missing_rates.map(r => {
            const k = r.month + r.currency, v = oldRate[k] ?? '';
            return {cells: [`<b>${esc(r.month_label)}</b>`, nf(r.value_doc, 2) + ' ' + esc(r.currency), String(r.docs), `<div style="display:flex;gap:6px;align-items:center"><span>1 ${esc(r.currency)} =</span>${inp(`inputmode="decimal" aria-label="Kurs ${esc(r.currency)}, ${esc(r.month_label)}" data-im-old="${esc(k)}"`, v, 'kurs PLN', 140)}
                <button type="button" class="tw-btn ghost sm" data-im-save-old="${esc(k)}" ${busy || !v.trim() ? 'disabled' : ''}>Zapisz kurs</button></div>`]};
        })) + '<p class="tw-note">Bez tych kursów sumy roku są niepełne i nie można zapisać « Poniżej progu ».</p>';
    }
    const excluded = () => D.excluded.length ? '<div class="tw-cap">Poza deklaracją</div>' + tw.table([{label: 'Kierunek'}, {label: 'Pozycja'}, {label: 'Powód'}, {label: 'Wartość', num: true}, {label: 'Poz.', num: true}],
        D.excluded.map(x => ({cells: [`${esc(x.dir_label)}<small>${esc(x.company_name)}</small>`, esc(x.name), esc(x.reason), nf(x.value, 2) + ' ' + esc(x.currency), String(x.lines)]}))) + '<p class="tw-note">Te kwoty nie wchodzą do deklaracji, CSV ani sum roku.</p>' : '';
    /** Kody CN wszystkich produktów : także przed pierwszą wysyłką. */
    function catalog() {
        const missing = D.catalog.filter(c => !c.cn_code).length, q = catQuery.trim().toLowerCase();
        const list = D.catalog.filter(c => (catAll || !c.cn_code || cat[c.key]) && (!q || c.name.toLowerCase().includes(q) || (c.cn_code || '').includes(q)));
        const rows = list.slice(0, 100).map(c => {
            const r = cat[c.key] || {cn: c.cn_code || '', origin: c.origin_country || ''}, k = esc(c.key);
            const dirty = r.cn !== (c.cn_code || '') || r.origin.toUpperCase() !== (c.origin_country || '');
            return {cells: [`<b>${esc(c.name)}</b><small>${c.kind === 'product' ? 'produkt' : 'surowiec'}</small>`, inp(`inputmode="numeric" maxlength="10" aria-label="Kod CN, ${esc(c.name)}" data-im-cat="${k}" data-f="cn"`, r.cn, 'kod CN (8 cyfr)', 160),
                inp(`maxlength="2" aria-label="Kraj pochodzenia, ${esc(c.name)}" data-im-cat="${k}" data-f="origin"`, r.origin, c.kind === 'product' ? 'PL' : 'np. FR', 80), `<button type="button" class="tw-btn ghost sm" data-im-save-cat="${k}" ${busy || !dirty ? 'disabled' : ''}>Zapisz</button>`]};
        });
        return `<details id="kody-cn" ${catOpen ? 'open' : ''} style="margin-top:16px"><summary class="tw-cap" style="cursor:pointer">Kody CN produktów i surowców${missing ? ` · bez kodu : ${missing}` : ' · komplet'}</summary>
            <p class="tw-note">Kod CN produktu drukuje się na nowych WZ, WDT, proformach i CMR oraz trafia do Intrastatu. Kody potwierdza księgowość. Kraj pochodzenia : puste przy produkcie = PL (własna produkcja).</p>
            <div style="display:flex;gap:8px 14px;align-items:center;flex-wrap:wrap;margin-bottom:8px">${inp('type="search" data-im-cat-q aria-label="Szukaj produktu"', catQuery, 'Szukaj po nazwie albo kodzie', 260)}
                <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" class="form-check-input" data-im-cat-all ${catAll ? 'checked' : ''}> pokaż też pozycje z kodem</label></div>
            ${tw.table([{label: 'Pozycja'}, {label: 'Kod CN'}, {label: 'Kraj pochodzenia'}, {label: ''}], rows, catAll || q ? 'Brak pozycji.' : 'Wszystkie pozycje mają kod CN.')}
            ${list.length > 100 ? `<p class="tw-note">Pokazano 100 z ${list.length}. Zawęź wyszukiwanie.</p>` : ''}</details>`;
    }

    function step1() {
        const t = D.totals, s = D.settings;
        const dirTile = (dir, label) => ({label, value: t[dir].declarations ? zl(t[dir].value_pln) : '—', sub: t[dir].declarations ? `${t[dir].docs} dok. · ${t[dir].declarations} ${tw.plural(t[dir].declarations, 'deklaracja', 'deklaracje', 'deklaracji')}${t[dir].value_complete ? '' : ' · część bez kursu'}` : 'brak w ERP w tym miesiącu'});
        const tiles = [dirTile('dispatch', 'Wywóz (WDT)'), dirTile('arrival', 'Przywóz (faktury UE)'),
            {label: 'Sygnały', value: String(t.signals), sub: `produkty ${t.by_kind.product} · surowce ${t.by_kind.material} · kursy ${t.by_kind.rate} · odbiorcy ${t.by_kind.partner} · faktury ${t.by_kind.invoice}`, cls: t.signals ? 'warn' : 'ok'},
            {label: 'Do decyzji', value: String(t.review), sub: t.review ? `${t.resolved} z ${t.review} z decyzją` : 'brak', cls: t.waiting ? 'warn' : 'ok'}];
        const missing = Object.values(D.sources).filter(x => !x.available);
        const settings = `<div><b>Ustawienia</b> (Ustawienia › Parametry, intrastat.*) : próg wywozu ${s.threshold_dispatch === null ? '<span class="tw-red">nie ustawiono</span>' : zl(s.threshold_dispatch)},
            próg przywozu ${s.threshold_arrival === null ? '<span class="tw-red">nie ustawiono</span>' : zl(s.threshold_arrival)}, rodzaj transakcji ${setting(s.transaction_nature)}, warunki dostawy ${setting(s.delivery_terms)},
            rodzaj transportu ${setting(s.transport_mode)}. Wartości z przepisów danego roku wpisuje użytkownik — ERP ich nie zakłada. Progi zmieniają się co rok : sprawdź je na ${esc(D.year)}.
            ${D.settings_link ? `<a class="tw-link" style="padding:0" href="${at.root}${esc(D.settings_link)}" target="_blank" rel="noopener">Otwórz parametry</a>` : ''}</div>`;
        const company = `<div><b>Firmy</b> : ERP zna jedną firmę${D.company ? ` (NIP ${esc(D.company.nip)}${D.company.name ? ', ' + esc(D.company.name) : ''})` : ''} — wywóz według sprzedawcy na WDT, przywóz przypisany tej firmie (faktura nie ma NIP nabywcy).
            Pozostałe firmy z obowiązku (Samloc, Atelier) nie mają dokumentów w ERP : ich Intrastat poza asystentem.</div>`;
        return `<p class="tw-lead">Miesiąc <b>${esc(D.month_label)}</b> : wywóz z dokumentów WDT (data wysyłki) i przywóz z faktur zakupowych od sprzedawców z VAT UE, według firmy i kierunku,
                zgrupowane po kodzie CN, kraju i numerze VAT partnera. Wartość w PLN po kursie wpisanym na miesiąc. Każdy sygnał i każda deklaracja trafia do kroku 2.</p>
            ${monthBar()}${corrections()}${thresholdForm()}
            ${tw.tiles(tiles)}
            ${tw.alert(settings + company, '', 'bi-info-circle')}
            ${missing.length ? tw.alert(missing.map(x => `<div><b>${esc(x.from)}</b> : ${esc(x.note)}</div>`).join(''), '', 'bi-info-circle') : ''}
            ${D.declarations.length ? D.declarations.map(declTable).join('') : '<p class="tw-empty">Brak wywozu WDT i przywozu od sprzedawców z UE w tym miesiącu.</p>'}
            ${excluded()}${missingRates()}${catalog()}
            <p class="tw-note">Plik CSV zawiera to, co wie ERP (kod CN, kraj, VAT partnera, kraj pochodzenia, masa netto, wartość PLN, ustawienia domyślne) — do przepisania w PUESC ; pozostałe pola zgłoszenia uzupełnia się w PUESC.
                ERP nie tworzy XML i niczego nie wysyła.</p>`;
    }

    function inputs(i, r) {
        if (i.kind === 'rate') return `<div style="display:flex;gap:6px;align-items:center"><span>1 ${esc(i.currency)} =</span><input class="form-control form-control-sm" inputmode="decimal" data-im-rate="${esc(i.key)}" value="${esc(r.rate)}" placeholder="kurs PLN" style="max-width:140px;min-height:36px;border-radius:9px"><span>PLN</span>
            <button type="button" class="tw-btn ghost sm" data-im-save-rate="${esc(i.key)}" ${busy || !String(r.rate).trim() ? 'disabled' : ''}>Zapisz kurs</button></div>`;
        if (i.kind !== 'product' && i.kind !== 'material') return '';
        if (!(i.item_id > 0)) return '<small class="tw-red">Pozycje bez produktu w kartotece : kodu CN nie można przypisać.</small>';
        const mass = i.needs_unit_mass ? `<input class="form-control form-control-sm" inputmode="decimal" data-im-mass="${esc(i.key)}" value="${esc(r.mass)}" placeholder="kg / 1 ${esc(i.base_unit || 'jedn.')}" title="Masa netto (kg) jednej jednostki bazowej surowca" style="max-width:150px;min-height:36px;border-radius:9px">` : '';
        return `<div style="display:flex;gap:6px;align-items:center"><input class="form-control form-control-sm" inputmode="numeric" maxlength="10" data-im-cn="${esc(i.key)}" value="${esc(r.cn)}" placeholder="kod CN (8 cyfr)" style="max-width:150px;min-height:36px;border-radius:9px">${mass}
            <button type="button" class="tw-btn ghost sm" data-im-save-code="${esc(i.key)}" ${busy ? 'disabled' : ''}>Zapisz kod</button></div>`;
    }

    function decisionCell(i) {
        const noBelow = i.kind === 'declaration' && i.signals.some(s => ['threshold_exceeded', 'threshold_previous_year', 'threshold_unknown', 'threshold_not_set'].includes(s.code));
        const a = i.decision;
        const r = draft[i.key] ?? (draft[i.key] = {decision: a ? a.code : '', note: a ? (a.note || '') : '', cn: i.cn_code || '', mass: i.unit_mass_kg === null || i.unit_mass_kg === undefined ? '' : String(i.unit_mass_kg).replace('.', ','), rate: ''});
        const allowed = D.kind_decisions[i.kind] || [];
        const seg = allowed.map(k => `<button type="button" class="${r.decision === k ? 'on' : ''}" data-im-dec="${esc(i.key)}" data-v="${k}" ${noBelow && k === 'below_threshold' ? 'disabled style="opacity:.45;cursor:not-allowed" title="Niemożliwe : próg przekroczony, nie wpisany albo sumy niepełne"' : ''}>${esc(D.decisions[k])}</button>`).join('');
        const need = D.note_required.includes(r.decision);
        const ph = r.decision === 'declared' ? 'Numer referencyjny zgłoszenia w PUESC (wymagany)' : (r.decision === 'below_threshold' ? 'Uzasadnienie (wymagane) : suma roku, próg z przepisów' : (r.decision === 'not_applicable' ? 'Dlaczego nie wchodzi do deklaracji (wymagane)' : 'Notatka (opcjonalnie)'));
        const saved = a ? `<small>${tw.pill(a.label, DEC_CLS[a.code] || '')} ${esc(a.at)}${a.by ? ' · ' + esc(a.by) : ''}${a.note ? ' — ' + esc(a.note) : ''}</small>`
            : (i.earlier ? `<small>${tw.pill(i.earlier.label, DEC_CLS[i.earlier.code] || '')} w miesiącu « ${esc(i.earlier.month_label)} »${i.earlier.note ? ' — ' + esc(i.earlier.note) : ''}</small>` : '');
        const dirty = !a || a.code !== r.decision || (a.note || '') !== r.note;
        const block = i.kind === 'declaration' && i.blocked ? `<small class="tw-red">« Zgłoszone » po uzupełnieniu ${i.blocked} ${tw.plural(i.blocked, 'elementu', 'elementów', 'elementów')} tej deklaracji.</small>` : '';
        const decl = i.kind === 'declaration' ? D.declarations.find(x => x.key === i.key) : null;
        return `<div style="display:grid;gap:6px;min-width:440px">${inputs(i, r)}<div class="tw-seg" style="justify-self:start">${seg}</div>
            <div style="display:flex;gap:6px"><input class="form-control form-control-sm" data-im-note="${esc(i.key)}" maxlength="500" value="${esc(r.note)}" placeholder="${esc(ph)}" style="min-height:36px;border-radius:9px">
            <button type="button" class="tw-btn ghost sm" data-im-save="${esc(i.key)}" ${!r.decision || !dirty || busy || (need && r.note.trim().length < 3) ? 'disabled' : ''}>Zapisz</button></div>
            ${block}${decl ? `<div>${csv(decl)}</div>` : ''}${links(i)}${i.reason ? `<small class="tw-red">${esc(i.reason)}</small>` : ''}${saved}</div>`;
    }

    function step2() {
        const list = D.review, t = D.totals;
        if (!list.length) return tw.alert('Nic do decyzji : brak wywozu i przywozu UE w tym miesiącu.', 'ok', 'bi-check-circle');
        const rows = list.map(i => ({cls: i.waiting ? 'hl' : '', cells: [what(i),
            i.signals.map(s => `<div style="display:flex;gap:6px;align-items:baseline;margin:1px 0"><i class="bi ${SIG_CLS[s.code] === 'ok' ? 'bi-check-circle tw-green' : 'bi-exclamation-circle ' + (SIG_CLS[s.code] === 'warn' ? '' : 'tw-red')}"></i><span><b>${esc(s.label)}</b>${s.detail ? ' : ' + esc(s.detail) : ''}</span></div>`).join('') || '<small>uzupełnione</small>',
            decisionCell(i)]}));
        return `<p class="tw-lead">Uzupełnij <b>kody CN</b> (8 cyfr) i masę, wpisz <b>kurs</b> waluty na miesiąc — zapis kodu albo kursu zapisuje « Uzupełnione », gdy sygnał znika.
                Odbiorcę bez VAT UE i fakturę bez surowca popraw w ERP (link) i zapisz « Uzupełnione », albo « Nie dotyczy » z powodem : te pozycje nie wchodzą wtedy do deklaracji, CSV ani sum roku. Na końcu dla każdej deklaracji :
                <b>Zgłoszone w PUESC</b> (numer referencyjny) albo <b>Poniżej progu — bez zgłoszenia</b> (uzasadnienie).</p>
            ${missingRates()}
            ${tw.tiles([{label: 'Do decyzji', value: String(t.review), sub: `${t.by_kind.declaration} ${tw.plural(t.by_kind.declaration, 'deklaracja', 'deklaracje', 'deklaracji')} · ${t.signals} sygnałów`},
                {label: 'Z decyzją', value: `${t.resolved} z ${t.review}`, sub: t.waiting ? `zostało ${t.waiting}` : 'wszystkie z decyzją', cls: t.waiting ? 'warn' : 'ok'},
                {label: 'Uzupełnione / nie dotyczy', value: `${t.completed} / ${t.not_applicable}`, sub: t.earlier ? `${t.earlier} z poprzednich miesięcy` : 'w tym przeglądzie'},
                {label: 'Zgłoszone / poniżej progu', value: `${t.declared} / ${t.below_threshold}`, sub: 'deklaracje'}])}
            ${tw.table([{label: 'Element'}, {label: 'Sygnał'}, {label: 'Decyzja'}], rows)}
            <p class="tw-note">Kody CN, masa jednostki i kursy obowiązują też w kolejnych miesiącach (kurs : tylko w swoim). Kod CN produktu drukuje się na nowych WZ, WDT, proformach i CMR. « Nie dotyczy » obowiązuje w kolejnych miesiącach, dopóki sygnał jest ten sam.</p>`;
    }

    function step3() {
        const t = D.totals;
        if (D.done) return tw.done('Intrastat miesiąca gotowy · ' + (D.done.at || ''), D.done.summary + ' · zadanie zaliczone');
        const decls = D.declarations.map(dc => ({cells: [`<b>${esc(dc.dir_label)}</b><small>${esc(dc.company_name)}</small>`, zl(dc.value_pln), kg(dc.mass_kg), String(dc.docs),
            dc.decision ? tw.pill(dc.decision.label, DEC_CLS[dc.decision.code] || '') + (dc.decision.note ? `<small>${esc(dc.decision.note)}</small>` : '') : tw.pill('bez decyzji', 'bad'), csv(dc)]}));
        return `<p class="tw-lead">Gotowe : <b>${esc(D.summary)}</b>.</p>
            ${tw.tiles([{label: 'Wywóz', value: zl(t.dispatch.value_pln), sub: `${t.dispatch.docs} dok.`}, {label: 'Przywóz', value: zl(t.arrival.value_pln), sub: `${t.arrival.docs} dok.`},
                {label: 'Decyzje', value: `${t.resolved} z ${t.review}`, sub: `${t.completed} uzupełnione · ${t.not_applicable} nie dotyczy · ${t.declared} zgłoszone · ${t.below_threshold} poniżej progu`, cls: 'ok'}])}
            ${decls.length ? '<div class="tw-cap">Deklaracje</div>' + tw.table([{label: 'Deklaracja'}, {label: 'Wartość PLN', num: true}, {label: 'Masa netto', num: true}, {label: 'Dok.', num: true}, {label: 'Decyzja'}, {label: ''}], decls) : ''}
            <p class="tw-note">« Zakończ » zalicza zadanie « Intrastat miesiąca » na ten miesiąc. ERP niczego nie wysyła — zgłoszenie w PUESC robi użytkownik.</p>`;
    }

    function render() {
        const top = canFinish() ? reached : Math.min(reached, 2);
        const active = document.activeElement && app.contains(document.activeElement) && document.activeElement.matches('[data-im-cat-q]') ? document.activeElement.selectionStart : null;
        if (step > top) step = top;
        const body = step === 1 ? step1() : (step === 2 ? step2() : step3());
        const next = step === 1 ? {label: 'Dalej : do decyzji', attr: 'data-im-next'}
            : step === 2 ? (D.is_current ? {label: 'Dalej : zatwierdź', attr: 'data-im-next', disabled: !canFinish()} : null)
                : (D.done ? null : {label: 'Zakończ', attr: 'data-im-finish', final: true, disabled: busy || !canFinish()});
        app.innerHTML = tw.frame({title: 'Intrastat miesiąca', sub: `${D.month_label} · krok ${step} z 3 · ok. 45 min`, steps: STEPS, step, reached: top, body,
            prev: step > 1 ? 'Wstecz' : null, next, later: !D.done && step < 3});
        if (active !== null) { const q = app.querySelector('[data-im-cat-q]'); if (q) { q.focus(); q.setSelectionRange(active, active); } }
    }

    const refresh = (key) => {
        const i = D.review.find(x => x.key === key), r = draft[key], a = i && i.decision, btn = app.querySelector(`[data-im-save="${sel(key)}"]`);
        if (!btn || !i) return;
        btn.disabled = !r.decision || busy || (D.note_required.includes(r.decision) && r.note.trim().length < 3) || (a && a.code === r.decision && (a.note || '') === r.note);
        const rb = app.querySelector(`[data-im-save-rate="${sel(key)}"]`);
        if (rb) rb.disabled = busy || !String(r.rate).trim();
    };
    const afterSave = (res, key) => { busy = false; if (res.ok) { D = res.data; delete draft[key]; } render(); };
    tw.bind(app, (n) => { step = n === -1 ? Math.max(1, step - 1) : n; render(); });
    async function openMonth(m) {
        if (busy) return;
        busy = true;
        const res = await at.send('/ajax/intrastat/month?month=' + encodeURIComponent(m), 'GET');
        busy = false;
        if (!res.ok || !res.data) { at.notify(false, res.message || 'Nie udało się otworzyć miesiąca.'); render(); return; }
        D = res.data; step = 1; reached = 1;
        for (const o of [draft, oldRate]) Object.keys(o).forEach(k => delete o[k]);
        history.replaceState(null, '', at.root + '/intrastat/month' + (D.is_current ? '' : '?month=' + D.month_key));
        render();
    }
    /** Zapis z polem miesiąca : odpowiedź wraca dla tego samego miesiąca. */
    const save = (url, body) => tw.post(url, Object.assign({month: D.month_key}, body));
    app.addEventListener('toggle', (e) => { if (e.target.id === 'kody-cn') catOpen = e.target.open; }, true);
    app.addEventListener('change', (e) => {
        if (e.target.matches('[data-im-month]')) { if (/^\d{4}-\d{2}$/.test(e.target.value)) openMonth(e.target.value); return; }
        if (e.target.matches('[data-im-cat-all]')) { catAll = e.target.checked; render(); }
    });
    app.addEventListener('input', (e) => {
        const t = e.target;
        if (t.matches('[data-im-cat-q]')) { catQuery = t.value; render(); return; }
        if (t.dataset.imThr) { thr[t.dataset.imThr] = t.value; app.querySelector('[data-im-save-thr]').disabled = busy || !Object.values(thr).some(v => v.trim()); return; }
        if (t.dataset.imOld) { oldRate[t.dataset.imOld] = t.value; app.querySelectorAll(`[data-im-old="${sel(t.dataset.imOld)}"]`).forEach(x => { if (x !== t) x.value = t.value; }); app.querySelectorAll(`[data-im-save-old="${sel(t.dataset.imOld)}"]`).forEach(b => { b.disabled = busy || !t.value.trim(); }); return; }
        if (t.dataset.imCat) {
            const key = t.dataset.imCat, c = D.catalog.find(x => x.key === key);
            (cat[key] ??= {cn: c.cn_code || '', origin: c.origin_country || ''})[t.dataset.f] = t.value;
            app.querySelector(`[data-im-save-cat="${sel(key)}"]`).disabled = busy || (cat[key].cn === (c.cn_code || '') && cat[key].origin.toUpperCase() === (c.origin_country || ''));
            return;
        }
        for (const [attr, field] of [['imNote', 'note'], ['imCn', 'cn'], ['imMass', 'mass'], ['imRate', 'rate']]) {
            const el = e.target.closest(`[data-${attr.replace(/[A-Z]/g, c => '-' + c.toLowerCase())}]`);
            if (!el) continue;
            const key = el.dataset[attr];
            (draft[key] ??= {decision: '', note: '', cn: '', mass: '', rate: ''})[field] = el.value;
            refresh(key);
            return;
        }
    });
    app.addEventListener('click', async (e) => {
        if (e.target.closest('[data-im-next]')) { step = Math.min(3, step + 1); reached = Math.max(reached, step); render(); return; }
        const open = e.target.closest('[data-im-open]');
        if (open) { openMonth(open.dataset.imOpen); return; }
        if (e.target.closest('[data-im-current]')) { openMonth(D.month_max); return; }
        if (e.target.closest('[data-im-save-thr]')) {
            if (busy) return;
            busy = true; e.target.closest('button').disabled = true;
            const res = await save('/ajax/intrastat/month/thresholds', thr);
            if (res.ok) { thr.dispatch = ''; thr.arrival = ''; }
            afterSave(res, null);
            return;
        }
        const old = e.target.closest('[data-im-save-old]');
        if (old) {
            const k = old.dataset.imSaveOld;
            if (busy || !(oldRate[k] || '').trim()) return;
            busy = true; old.disabled = true;
            const res = await save('/ajax/intrastat/month/rate', {rate_month: k.slice(0, 7), currency: k.slice(7), rate: oldRate[k]});
            if (res.ok) delete oldRate[k];
            afterSave(res, null);
            return;
        }
        const sc = e.target.closest('[data-im-save-cat]');
        if (sc) {
            const key = sc.dataset.imSaveCat;
            if (busy || !cat[key]) return;
            busy = true; sc.disabled = true;
            const res = await save('/ajax/intrastat/month/code', {key, cn_code: cat[key].cn, origin_country: cat[key].origin});
            if (res.ok) { delete cat[key]; at.notify(true, res.message); }
            afterSave(res, key);
            return;
        }
        const r = e.target.closest('[data-im-dec]');
        if (r) { const key = r.dataset.imDec; draft[key].decision = r.dataset.v; render(); app.querySelector(`[data-im-note="${sel(key)}"]`)?.focus(); return; }
        const c = e.target.closest('[data-im-save-code]');
        if (c) {
            const key = c.dataset.imSaveCode, d = draft[key], i = D.review.find(x => x.key === key);
            if (!d || busy) return;
            busy = true; c.disabled = true;
            const body = {key, cn_code: d.cn};
            if (i && i.needs_unit_mass) body.unit_mass_kg = d.mass;
            afterSave(await save('/ajax/intrastat/month/code', body), key);
            return;
        }
        const rt = e.target.closest('[data-im-save-rate]');
        if (rt) {
            const key = rt.dataset.imSaveRate, d = draft[key], i = D.review.find(x => x.key === key);
            if (!d || !i || busy) return;
            busy = true; rt.disabled = true;
            afterSave(await save('/ajax/intrastat/month/rate', {currency: i.currency, rate: d.rate}), key);
            return;
        }
        const s = e.target.closest('[data-im-save]');
        if (s) {
            const key = s.dataset.imSave, d = draft[key], i = D.review.find(x => x.key === key);
            if (!d || !d.decision || busy) return;
            busy = true; s.disabled = true;
            const dc = i && i.kind === 'declaration' ? D.declarations.find(x => x.key === key) : null;
            // seen : signaux affichés (si corrigés entre-temps dans l'ERP, « Uzupełnione » s'enregistre avec eux).
            afterSave(await save('/ajax/intrastat/month/decision', {key, decision: d.decision, note: d.note, seen: i ? i.signals.map(x => x.code) : [], ...(dc ? {shown: [dc.value_pln, dc.mass_kg, dc.lines_count]} : {})}), key);
            return;
        }
        if (e.target.closest('[data-im-finish]')) {
            if (busy) return;
            busy = true; render();
            const res = await tw.post('/ajax/intrastat/month/finish', {});
            busy = false;
            if (res.ok) { at.notify(true, res.message); D = res.data; }
            render();
        }
    });
    render();
    if (catOpen) document.getElementById('kody-cn')?.scrollIntoView();
})();
