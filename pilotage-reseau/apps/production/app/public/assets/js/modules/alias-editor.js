document.addEventListener('DOMContentLoaded', function () {
    const langCode = document.getElementById('langCode')?.value || 'pl';
    const aliasType = document.getElementById('aliasType')?.value || 'default';
    const langSelect = document.getElementById('langSelect');
    const aliasTypeSelect = document.getElementById('aliasTypeSelect');
    const btn = document.getElementById('langLoadBtn');
    const allowedLangs = ['fr', 'en', 'pl', 'nl'];
    const allowedTypes = ['default', 'product_label'];

    // Ustawienie selectów na podstawie URL
    const params = new URLSearchParams(window.location.search);
    const lang = params.get('lang_code');
    const type = params.get('alias_type');
    
    if (lang && allowedLangs.includes(lang)) {
        langSelect.value = lang;
    } else {
        langSelect.value = '-1';
    }

    if (aliasTypeSelect) {
        if (type && allowedTypes.includes(type)) {
            aliasTypeSelect.value = type;
        } else if (aliasType && allowedTypes.includes(aliasType)) {
            aliasTypeSelect.value = aliasType;
        } else {
            aliasTypeSelect.value = '-1';
        }
    }

    // [454] Lista wczytuje się po każdej zmianie typu albo języka (bez przycisku « Wczytaj ») ; dopóki język nie jest
    // wybrany, nic się nie dzieje.
    const reload = function () {
        const langVal = langSelect.value;
        const typeVal = aliasTypeSelect ? aliasTypeSelect.value : 'default';
        if (!allowedLangs.includes(langVal) || (aliasTypeSelect && !allowedTypes.includes(typeVal))) return;
        const url = new URL(window.location.href);
        url.searchParams.set('lang_code', langVal);
        if (aliasTypeSelect) url.searchParams.set('alias_type', typeVal);
        window.location.href = url.toString();
    };
    langSelect.addEventListener('change', reload);
    if (aliasTypeSelect) aliasTypeSelect.addEventListener('change', reload);
    if (btn) btn.addEventListener('click', reload);

    // Obsługa edycji aliasów
    document.querySelectorAll('.btn-edit-alias').forEach(editBtn => {
        editBtn.addEventListener('click', function () {
            const row = editBtn.closest('tr');
            row.querySelector('.alias-text').classList.add('d-none');
            row.querySelector('.alias-input').classList.remove('d-none');
            editBtn.classList.add('d-none');
            row.querySelector('.btn-save-alias').classList.remove('d-none');
        });
    });

    document.querySelectorAll('.btn-save-alias').forEach(saveBtn => {
        saveBtn.addEventListener('click', async function () {
            const row = saveBtn.closest('tr');
            const newAlias = row.querySelector('.alias-input').value;
            const idElem = row.getAttribute('data-alias-id_elem');
            const endpoint = window.endpoint;

            const data = {
                id: idElem,
                lang_code: langCode,
                alias: newAlias,
                alias_type: aliasType
            };

            api(endpoint.replace('{id}', idElem), {
                method: 'PATCH',
                data
            })
                .then(data => {
                    showSnack(data.ok, window.translations?.error_saving_alias || 'Nie zapisano. Spróbuj ponownie.', window.translations?.save_was_successful || 'Zapisano.');
                    row.querySelector('.alias-text').textContent = newAlias;
                    row.querySelector('.alias-text').classList.remove('d-none');
                    row.querySelector('.alias-input').classList.add('d-none');
                    row.querySelector('.btn-edit-alias').classList.remove('d-none');
                    saveBtn.classList.add('d-none');
                })
                .catch(error => {
                    alert(error?.message || window.translations?.error_saving_alias || 'Error saving alias');
                });
        });
    });
});
