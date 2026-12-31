/*
 * Reklamacje › Lista : status (karty), okres według jednej z trzech dat i sortowanie — na liście już wczytanej, bez serwera.
 * Repris de l'ERP d'origine (complaint-overview.js), adapté à nos onglets. Dates comparées telles qu'affichées (texte
 * « RRRR-MM-DD GG:MM:SS »), sans conversion de fuseau ; une date absente reste en fin de liste dans les deux sens.
 */
(() => {
    const el = (id) => document.getElementById(id);
    const list = el('complaintsAccordion');
    const items = list ? Array.from(list.querySelectorAll('.complaint-item')) : [];
    const [sort, kind, from, to] = ['complaints-sort', 'complaints-date-kind', 'complaints-date-from', 'complaints-date-to'].map(el);
    const STATUSES = ['NEW', 'IN_REVIEW', 'ACCEPTED', 'REJECTED', 'ALL'];
    const KEY = 'complaints_status_filter';
    let status = 'NEW';

    function order() {
        if (!sort) return;
        const [field, direction] = sort.value.split(':');
        const sorted = field === 'default' ? items : items.map((item, i) => ({item, i, v: item.dataset[field] || ''})).sort((a, b) => {
            if (a.v === b.v) return a.i - b.i;
            if (a.v === '' || b.v === '') return a.v === '' ? 1 : -1;
            return (a.v < b.v ? -1 : 1) * (direction === 'asc' ? 1 : -1);
        }).map(x => x.item);
        sorted.forEach(item => list.appendChild(item));
    }

    function apply() {
        const [a, b] = from ? [from.value, to.value] : ['', ''];
        const invalid = !!(a && b && a > b);
        let visible = 0, undated = 0;
        items.forEach(item => {
            const inStatus = status === 'ALL' || item.dataset.status === status;
            const day = kind ? (item.dataset[kind.value] || '').slice(0, 10) : '';
            const inRange = !a && !b ? true : day !== '' && (!a || day >= a) && (!b || day <= b);
            const show = !invalid && inStatus && inRange;
            item.style.display = show ? '' : 'none';
            if (show) visible++;
            if (inStatus && !day && kind && kind.value === 'decided' && ['ACCEPTED', 'REJECTED'].includes(item.dataset.status)) undated++;
        });
        if (el('complaints-visible-count')) el('complaints-visible-count').textContent = String(visible);
        if (el('complaints-empty')) el('complaints-empty').hidden = invalid || visible > 0;
        if (el('complaints-date-error')) el('complaints-date-error').hidden = !invalid;
        [from, to].forEach(input => { if (input) { input.classList.toggle('is-invalid', invalid); input.setAttribute('aria-invalid', String(invalid)); } });
        // Les décisions sans date connue sortent de la période : le dire plutôt que les perdre.
        const note = el('complaints-undated');
        if (note) {
            note.hidden = invalid || !undated || (!a && !b);
            note.textContent = ` · ${undated} z decyzją o nieznanej dacie — nie ma ich w tym okresie`;
        }
        document.querySelectorAll('#status-tabs [data-status]').forEach(tab => {
            const active = tab.dataset.status === status;
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
    }

    function setStatus(value, remember = true) {
        status = STATUSES.includes(value) ? value : 'NEW';
        apply();
        if (remember) { try { localStorage.setItem(KEY, status); } catch (_) { /* bez zapamiętania */ } }
    }

    function reset() {
        if (sort) { sort.value = 'default'; kind.value = 'received'; from.value = to.value = ''; order(); }
        setStatus('ALL');
    }

    window.applyStatusFilter = setStatus;       // karty statusu (onclick)
    window.resetComplaintFilters = reset;       // « Wykres » otwiera reklamację na liście
    if (sort) {
        sort.addEventListener('change', order);
        [kind, from, to].forEach(input => input.addEventListener('change', apply));
        el('complaints-reset').addEventListener('click', reset);
    }

    let saved = 'NEW';
    try { saved = localStorage.getItem(KEY) || 'NEW'; } catch (_) { /* */ }
    // Lien vers une réclamation (#complaint-…, depuis l'archive) ou filtre d'une livraison : toutes, la réclamation ouverte.
    const target = /^#complaint-\d+$/.test(location.hash) ? document.querySelector(location.hash) : null;
    if (target || document.querySelector('[data-shipment-filter]')) setStatus('ALL', false);
    else setStatus(saved);
    if (target) {
        const panel = target.querySelector('.accordion-collapse');
        if (panel && window.bootstrap) (bootstrap.Collapse.getOrCreateInstance ? bootstrap.Collapse.getOrCreateInstance(panel) : new bootstrap.Collapse(panel, { toggle: false })).show();
        target.scrollIntoView({ block: 'start' });
    }
})();
