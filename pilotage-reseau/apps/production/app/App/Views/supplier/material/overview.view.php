<?php
/**
 * Dostawcy surowców. [456] Liste utile (C-44) : statut actif, e-mail de commande, jours de livraison ; filtre actifs / tous ;
 * action principale hors du titre, <thead><tr>, état vide. La note A/B/C reste dans « Ocena dostawców (kwartał) ».
 */
use App\Services\Supplier\MaterialSupplierService;

$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$showAll = !empty($show_all);
?>
<?php $this->view("page_components/header"); ?>

    <div class="page-heading">
        <div class="page-title">
            <div class="row">
                <div class="col-12 col-md-6 order-md-1 order-last">
                    <h3>Dostawcy surowców</h3>
                    <p class="text-subtitle text-muted">E-mail zamówień i dni dostaw z karty dostawcy ; ocena A / B / C : <a href="<?= ROOT ?>/purchasing/supplier-review">Ocena dostawców (kwartał)</a>.</p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first d-flex justify-content-md-end align-items-start">
                    <a href="<?= ROOT ?>/material-suppliers/new" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Nowy dostawca</a>
                </div>
            </div>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <h4 class="card-title mb-0 me-auto">Lista dostawców</h4>
                    <nav class="at-seg" aria-label="Pokaż dostawców">
                        <a class="<?= $showAll ? '' : 'is-on' ?>" href="<?= ROOT ?>/material-suppliers"<?= $showAll ? '' : ' aria-current="page"' ?>>Aktywni</a>
                        <a class="<?= $showAll ? 'is-on' : '' ?>" href="<?= ROOT ?>/material-suppliers?show=all"<?= $showAll ? ' aria-current="page"' : '' ?>>Wszyscy</a>
                    </nav>
                </div>
                <div class="card-body">
                    <table class="table table-hover align-middle" data-at-table>
                        <thead>
                        <tr>
                            <th>Nazwa</th>
                            <th>E-mail zamówień</th>
                            <th>Dni dostaw</th>
                            <th>Stan</th>
                            <th class="text-end"><span class="visually-hidden">Akcje</span></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach (($rows ?? []) as $row): ?>
                            <?php $days = MaterialSupplierService::weekdays(isset($row['delivery_weekdays']) ? (int) $row['delivery_weekdays'] : null); ?>
                            <tr>
                                <td><a class="text-reset fw-semibold" href="<?= ROOT ?>/material-suppliers/<?= (int) $row['id'] ?>/edit"><?= $e($row['name']) ?></a></td>
                                <td><?= !empty($row['email']) ? $e($row['email']) : '<span class="text-muted">—</span>' ?></td>
                                <td><?= $days ? $e(implode(' ', array_map(fn($d) => MaterialSupplierService::WEEKDAYS[$d], $days))) : '<span class="text-muted">—</span>' ?></td>
                                <td><?= (int) ($row['is_active'] ?? 1) === 1 ? 'aktywny' : '<span class="tag-stop">nieaktywny</span>' ?></td>
                                <td class="text-end"><a href="<?= ROOT ?>/material-suppliers/<?= (int) $row['id'] ?>/edit" class="btn btn-sm btn-outline-secondary" aria-label="Edytuj : <?= $e($row['name']) ?>">Edytuj</a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Brak dostawców<?= $showAll ? '' : ' aktywnych' ?> — <a href="<?= ROOT ?>/material-suppliers/new">dodaj dostawcę</a>.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>

<?php $this->view("page_components/footer"); ?>
