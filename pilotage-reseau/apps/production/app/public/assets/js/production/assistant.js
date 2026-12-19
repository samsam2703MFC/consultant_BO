// Asystent produkcji : filtr decyzji (Wszystkie / Produkować / Nie produkować / Do sprawdzenia) i wyszukiwanie produktu.
(function () {
    'use strict';
    const table = document.getElementById('paTable');
    if (!table) return;
    const tabs = document.querySelectorAll('#paTabs button[data-filter]');
    const search = document.getElementById('paSearch');
    const none = document.getElementById('paNone');
    let filter = 'all';

    function apply() {
        const q = (search ? search.value : '').trim().toLowerCase();
        let shown = 0;
        table.querySelectorAll('tbody tr[data-decision]').forEach(function (tr) {
            const ok = (filter === 'all' || tr.dataset.decision === filter) && (q === '' || (tr.dataset.search || '').includes(q));
            tr.hidden = !ok;
            if (ok) shown++;
        });
        if (none) none.hidden = shown > 0;
    }

    tabs.forEach(function (b) {
        b.addEventListener('click', function () {
            filter = b.dataset.filter;
            tabs.forEach(function (x) {
                x.classList.toggle('active', x === b);
                x.setAttribute('aria-pressed', x === b ? 'true' : 'false');
            });
            apply();
        });
    });
    if (search) search.addEventListener('input', apply);

    // « Przelicz teraz » : ponowne wczytanie (z datą tygodnia, gdy jest w adresie).
    const recalc = document.getElementById('paRecalc');
    if (recalc) recalc.addEventListener('click', function (e) {
        e.preventDefault();
        recalc.classList.add('disabled');
        recalc.setAttribute('aria-disabled', 'true');
        window.location.reload();
    });
})();
