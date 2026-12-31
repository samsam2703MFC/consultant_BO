/* Cennik franczyzowy : filtry, rozwijanie produktu i zapis jednego wpisu. Każdy zapis zmienia ceny w sklepach, więc najpierw
   okno z produktem, ceną i dniem ; serwer sprawdza wszystko jeszcze raz. */
(() => {
    const page = document.getElementById('franchisePrices');
    const search = document.getElementById('fpSearch');
    if (!page || !search) return;
    const status = document.getElementById('fpStatus');
    const products = [...page.querySelectorAll('tbody[data-search]')];
    const base = '/ajax/price-lists/franchise/' + page.dataset.connection;
    const norm = (s) => s.toLocaleLowerCase('pl').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ł/g, 'l');

    const filter = () => {
        const words = norm(search.value.trim());
        products.forEach((p) => {
            const wanted = !status.value || (status.value === 'problems' ? p.dataset.problem === '1' : p.dataset.status === status.value);
            p.hidden = !wanted || !norm(p.dataset.search).includes(words);
        });
        document.getElementById('fpEmpty').hidden = products.some((p) => !p.hidden);
    };
    search.addEventListener('input', filter);
    status.addEventListener('change', filter);
    filter();

    document.getElementById('fpConnection').addEventListener('change', (e) => e.target.form.submit());
    page.querySelectorAll('[data-toggle-detail]').forEach((button) => button.addEventListener('click', () => {
        const detail = document.getElementById(button.getAttribute('aria-controls'));
        detail.hidden = !detail.hidden;
        button.setAttribute('aria-expanded', String(!detail.hidden));
    }));
    page.querySelector('.fp-detail:not([hidden])')?.closest('tbody').scrollIntoView({block: 'center'});

    // Wyrównanie dotyczy dnia zapisanego wpisu ; po zmianie dnia zostaje tylko korekta.
    page.querySelectorAll('button[value="unify"]').forEach((button) => {
        const date = button.form.elements.valid_from;
        date.addEventListener('input', () => { button.disabled = date.value !== date.defaultValue; });
    });

    // Jedna operacja naraz na stronie : druga i tak czekałaby na serwerze.
    let running = false;
    const run = (button, url, data, product) => {
        if (running) return;
        running = true;
        const label = button.innerHTML;
        button.disabled = true;
        button.textContent = 'Proszę czekać…';
        at.send(base + url, 'POST', {...data, csrf: page.dataset.csrf}).then((res) => {
            at.notify(res.ok, res.message);
            if (res.ok || res.saved) {
                const next = new URL(location.href);
                next.search = '';
                next.searchParams.set('connection_id', page.dataset.connection);
                if (product) next.searchParams.set('product_id', product);
                if (status.value) next.searchParams.set('status', status.value);
                setTimeout(() => location.assign(next), res.ok ? 900 : 2500);
                return;
            }
            running = false;
            button.disabled = false;
            button.innerHTML = label;
        });
    };
    const confirmed = (title, text, ok) => typeof Swal === 'undefined' ? Promise.resolve(window.confirm(title + '\n' + text))
        : Swal.fire({titleText: title, text, icon: 'warning', showCancelButton: true, confirmButtonText: ok, cancelButtonText: 'Wróć', reverseButtons: true, focusCancel: true}).then((r) => !!r.isConfirmed);

    document.getElementById('fpCheck').addEventListener('click', (e) => run(e.currentTarget, '/check', {}, null));
    page.querySelectorAll('form[data-publish]').forEach((form) => form.addEventListener('submit', (e) => {
        e.preventDefault();
        if (running) return;
        const button = e.submitter || form.querySelector('[type=submit]');
        const action = button.value;
        const data = {...at.formData(form), action};
        const typed = action === 'save' || action === 'unify';
        const text = typed ? `cena ${form.elements.price_net.value.trim()} € netto od ${form.elements.valid_from.value.split('-').reverse().join('.')}` : form.dataset.summary;
        confirmed(form.closest('tbody').dataset.name, `${button.textContent.trim()} : ${text}. Dotyczy wszystkich sklepów wybranej sieci.`, button.textContent.trim())
            .then((yes) => { if (yes) run(button, '/publish', data, data.product_id); });
    }));
})();
