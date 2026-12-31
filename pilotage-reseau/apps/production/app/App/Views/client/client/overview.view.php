<?php $this->view("page_components/header"); ?>

<style>
    #clients-table { font-size: .8rem; }
    #clients-table thead th { white-space: nowrap; } /* [454] A-50 : en-tête du DS (.table), plus de gris bleutés Bootstrap */
    #clients-table tbody td {
        padding: .35rem .6rem;
        vertical-align: middle;
    }

    #clients-table .col-fixed { width: 1%; white-space: nowrap; }
    .client-company { font-weight: 500; color: #212529; }
    .client-meta    { font-size: .75rem; color: #868e96; }
</style>

<div class="page-heading">
    <div class="page-title">
        <div class="row align-items-center">
            <div class="col-12 col-md-6 order-md-1 order-last">
                <h3 class="mb-0">Klienci</h3>
                <p class="text-subtitle text-muted mb-0">Zarządzanie bazą klientów</p>
            </div>
            <div class="col-12 col-md-6 order-md-2 order-first">
                <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= ROOT ?>">Dashboard</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Klienci</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>

    <section class="section">
        <div class="card">

            <div class="card-header d-flex flex-wrap align-items-center gap-2 justify-content-between">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-people fs-5 text-primary"></i>
                    <h4 class="card-title mb-0">Lista klientów</h4>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <select class="form-select form-select-sm" id="select_option" aria-label="Rodzaj klientów"
                            onchange="displaySelected(this.value)" style="width: auto;">
                        <?php $clientType = $type ?? 'active'; ?>
                        <option value="all"        <?= $clientType === 'all'        ? 'selected' : '' ?>>Wszyscy</option>
                        <option value="active"     <?= $clientType === 'active'     ? 'selected' : '' ?>>Aktywni</option>
                        <option value="inactive"   <?= $clientType === 'inactive'   ? 'selected' : '' ?>>Nieaktywni</option>
                        <option value="franchisee" <?= $clientType === 'franchisee' ? 'selected' : '' ?>>Franczyzobiorcy</option>
                    </select>
                    <a href="<?= ROOT ?>/clients/new" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus me-1"></i>Nowy klient
                    </a>
                </div>
            </div>

            <p class="small text-muted px-3 mb-2" id="clients-active-help">
                Zmiana « Aktywny » zapisuje się od razu. Nieaktywny klient jest pomijany przy pobieraniu zamówień i reklamacji ze sklepów ; jego dokumenty zostają w systemie.
            </p>

            <div class="card-body px-0 py-0 at-table-pad">
                <table class="table table-sm table-hover mb-0" id="clients-table" data-at-table>
                    <thead>
                        <tr>
                            <th>Firma</th>
                            <th>Imię i nazwisko</th>
                            <th>Email</th>
                            <th>Telefon</th>
                            <th class="col-fixed text-center">Aktywny</th>
                            <th class="col-fixed text-end pe-3">Akcje</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!empty($rows)): ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                                $isFranchise = !is_null($row['franchise_network_id']);
                                $isActive    = $row['active'] == '1';
                            ?>
                            <tr class="<?= $isFranchise ? 'franchise-row' : '' ?>">

                                <td>
                                    <div class="client-company">
                                        <?php if ($isFranchise): ?>
                                            <i class="bi bi-diagram-3 text-info me-1" title="Franczyzobiorca"></i>
                                        <?php endif; ?>
                                        <?= htmlspecialchars($row['company']) ?>
                                    </div>
                                    <span class="badge bg-secondary mt-1" style="font-size:.62rem;" data-inactive <?= $isActive ? 'hidden' : '' ?>>nieaktywny</span>
                                </td>

                                <td class="client-meta">
                                    <?= htmlspecialchars(trim($row['name'] . ' ' . $row['surname'])) ?: '<span class="opacity-50">—</span>' ?>
                                </td>

                                <td class="client-meta">
                                    <?php if (!empty($row['email_head'])): ?>
                                        <a href="mailto:<?= htmlspecialchars($row['email_head']) ?>"
                                           class="text-muted text-decoration-none">
                                            <?= htmlspecialchars($row['email_head']) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="opacity-50">—</span>
                                    <?php endif; ?>
                                </td>

                                <td class="client-meta">
                                    <?= htmlspecialchars($row['phone_head']) ?: '<span class="opacity-50">—</span>' ?>
                                </td>

                                <td class="col-fixed text-center">
                                    <div class="form-switch d-flex justify-content-center">
                                        <input class="form-check-input" type="checkbox" role="switch" aria-describedby="clients-active-help"
                                               name="active" aria-label="Aktywny — <?= htmlspecialchars((string) $row['company']) ?>"
                                               onchange="update(<?= $row['id'] ?>, this);"
                                               value="<?= $row['active'] ?>"
                                               <?= $isActive ? 'checked' : '' ?>>
                                    </div>
                                </td>

                                <td class="col-fixed text-end pe-3">
                                    <div class="at-actions">
                                        <a href="<?= ROOT ?>/clients/<?= $row['id'] ?>/edit" class="btn btn-sm btn-primary">Edytuj</a>
                                        <div class="at-more">
                                            <button type="button" class="at-more-toggle" aria-haspopup="menu" aria-expanded="false" aria-label="Więcej akcji" title="Więcej akcji"><i class="bi bi-three-dots"></i></button>
                                            <div class="at-more-menu" role="menu" hidden>
                                                <a role="menuitem" href="<?= ROOT ?>/clients/<?= $row['id'] ?>/price-list"><i class="bi bi-tags"></i>Cennik — ceny klienta</a>
                                                <button title="Bez produktów z ceną poniżej 10 €" type="button" role="menuitem" onclick="getPriceListByClient(<?= $row['id'] ?>)"><i class="bi bi-file-earmark-text"></i>Cennik (PDF)</button>
                                                <?php if (isset($space_enabled[(int) $row['id']])): ?><a role="menuitem" href="<?= ROOT ?>/clients/<?= $row['id'] ?>/space"><i class="bi bi-folder2-open"></i>Strona klienta</a><?php endif; ?>
                                                <a role="menuitem" href="<?= ROOT ?>/finances/sales-analytics?customer_id=<?= $row['id'] ?>"><i class="bi bi-graph-up"></i>Sprzedaż i rentowność</a>
                                                <?php if (!empty($row['franchisee_uid'])): ?>
                                                    <a role="menuitem" href="<?= ROOT ?>/clients/<?= $row['id'] ?>/franchise-product-snapshot"><i class="bi bi-clipboard-data"></i>Diagnostyka produktów franczyzowych</a>
                                                <?php endif; ?>
                                                <hr>
                                                <?php /* [454] A-33 : confirmation dans une fenêtre, plus de page « Usuń » à part. */ ?>
                                                <button type="submit" role="menuitem" class="at-more-danger" form="del-client-<?= (int) $row['id'] ?>"
                                                        data-at-confirm="Usunąć klienta <?= htmlspecialchars((string) $row['company']) ?> ?" data-at-confirm-ok="Usuń"><i class="bi bi-trash"></i>Usuń…</button>
                                            </div>
                                        </div>
                                    </div>
                                    <form id="del-client-<?= (int) $row['id'] ?>" method="POST" action="<?= ROOT ?>/clients/<?= (int) $row['id'] ?>/delete" hidden></form>
                                </td>

                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">
                                <i class="bi bi-people fs-2 d-block mb-2 opacity-25"></i>
                                Brak klientów do wyświetlenia
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>

                <?php if (!empty($rows)): ?>
                    <div class="px-3 py-2 border-top d-flex justify-content-end">
                        <span class="text-muted" style="font-size: .75rem;">
                            Łącznie: <strong><?= count($rows) ?></strong> klientów
                        </span>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </section>
</div>

<?php $this->view("page_components/footer"); ?>

<script>
    function getPriceListByClient(id) {
        downloadPDF(`/ajax/clients/${id}/price-list`);
    }

    function displaySelected(type) {
        const url = new URL(window.location.href);
        // [325] Bez parametru = aktywni ; « Wszyscy » → type=all.
        if (type === 'active') {
            url.searchParams.delete('type');
        } else {
            url.searchParams.set('type', type);
        }
        window.location.href = url.toString();
    }

    /** Przełącznik zablokowany na czas zapisu ; po błędzie wraca do stanu zapisanego, żeby ekran nie pokazywał nieprawdy. */
    async function update(id, control) {
        const wanted = control.checked;
        control.disabled = true;
        try {
            const res = await api(`/ajax/clients/${id}`, { method: 'PATCH', data: { id, [control.name]: Number(wanted) } });
            if (!res.ok) throw new Error(res.message || '');
            control.closest('tr').querySelector('[data-inactive]').hidden = wanted;
            showSnack(true, '', wanted ? 'Klient aktywny.' : 'Klient nieaktywny : zamówienia i reklamacje nie będą pobierane.');
        } catch (e) {
            control.checked = !wanted;
            showSnack(false, 'Nie zapisano zmiany. ' + (e instanceof TypeError ? 'Sprawdź połączenie i spróbuj ponownie.' : e.message));
        } finally {
            control.disabled = false;
        }
    }

</script>
