<?php $this->view("page_components/header"); ?>

<div class="page-heading">
    <div class="page-title">
        <div class="row">
            <div class="col-12 col-md-6 order-md-1 order-last">
                <h3>Sieci franczyzowe</h3>
            </div>
            <div class="col-12 col-md-6 order-md-2 order-first">
                <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?=ROOT?>/clients">Klienci</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Sieci franczyzowe</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>
    <section class="section">
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h4 class="card-title mb-0">Lista utworzonych sieci</h4>
                <a href="<?=ROOT?>/client-franchise-networks/new" class="btn btn-primary" role="button">Dodaj nową sieć</a>
            </div>
            <div class="card-body">
                <?php /* [454] Audit UX A-36 / A-33 : en-têtes nommés, état vide, modèle « Edytuj + ⋯ » des listes, suppression confirmée dans une fenêtre. */ ?>
                <div class="table-responsive">
                        <table class="table table-hover">
                            <thead><tr>
                            <th>Nazwa sieci</th>
                            <th>E-mail</th>
                            <th>Telefon</th>
                            <th class="text-end">Aktywne sklepy</th>
                            <th class="text-end">Akcje</th>
                            </tr></thead>
                            <tbody>
                            <?php if(!empty($networks)): ?>
                                <?php foreach($networks as $row): ?>
                                    <tr>
                                        <td><?= htmlspecialchars((string) $row['name']) ?></td>
                                        <td><?= htmlspecialchars((string) $row['contact_email']) ?></td>
                                        <td><?= htmlspecialchars((string) $row['contact_phone']) ?></td>
                                        <td class="text-end"><?= (int) $row['qty_shop'] ?></td>
                                        <td class="text-end">
                                            <div class="at-actions">
                                                <a href="<?=ROOT?>/client-franchise-networks/<?=$row['id']?>/edit" class="btn btn-sm btn-secondary">Edytuj</a>
                                                <div class="at-more">
                                                    <button type="button" class="at-more-toggle" aria-haspopup="menu" aria-expanded="false" aria-label="Więcej akcji" title="Więcej akcji"><i class="bi bi-three-dots"></i></button>
                                                    <div class="at-more-menu" role="menu" hidden>
                                                        <a role="menuitem" href="<?=ROOT?>/client-franchise-networks/<?=$row['id']?>/franchises"><i class="bi bi-shop"></i>Franczyzy</a>
                                                        <hr>
                                                        <button type="submit" role="menuitem" class="at-more-danger" form="del-network-<?= (int) $row['id'] ?>"
                                                                data-at-confirm="Usunąć sieć <?= htmlspecialchars((string) $row['name']) ?> ?" data-at-confirm-ok="Usuń"><i class="bi bi-trash"></i>Usuń…</button>
                                                    </div>
                                                </div>
                                            </div>
                                            <form id="del-network-<?= (int) $row['id'] ?>" method="POST" action="<?=ROOT?>/client-franchise-networks/<?= (int) $row['id'] ?>/delete" hidden></form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">Brak sieci.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                </div>
            </div>
        </div>
    </section>
</div>

<?php $this->view("page_components/footer"); ?>