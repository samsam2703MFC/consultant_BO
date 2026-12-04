<?php
/**
 * Nowe produkty — lista (onglet « Lista » du groupe Nowe produkty ; « Etapy » = la même chose en tableau).
 * [456] Un seul état affiché : l'étape de développement (la même que le tableau et la fiche) ; plus de « Status » modifiable
 * ni d'échéance tirée du dziennik (C-15, C-41). La ligne ouvre la fiche du nouveau produit.
 */
use App\Services\Workshop\Execution\DevProductService;

$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$today = date('Y-m-d');
?>
<?php $this->view("page_components/header"); ?>

<div class="page-heading">
    <div class="page-title">
        <div class="row">
            <div class="col-12 col-md-6 order-md-1 order-last">
                <h3>Nowe produkty — lista</h3>
                <p class="text-subtitle text-muted">Etap, grupa i data docelowa każdego produktu w rozwoju ; etap zmieniasz na karcie nowego produktu.</p>
            </div>
            <div class="col-12 col-md-6 order-md-2 order-first d-flex justify-content-md-end align-items-start">
                <a href="<?= ROOT ?>/test-products/new" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Nowy produkt testowy</a>
            </div>
        </div>
    </div>
    <section class="section">
        <div class="card">
            <div class="card-body">
                <table class="table table-hover align-middle" data-at-table>
                    <thead>
                    <tr>
                        <th style="width: 24%">Nazwa</th>
                        <th style="width: 16%">Kategoria</th>
                        <th style="width: 10%">Typ</th>
                        <th style="width: 18%">Etap</th>
                        <th style="width: 12%">Grupa</th>
                        <th style="width: 10%">Data docelowa</th>
                        <th style="width: 10%" class="text-end"><span class="visually-hidden">Akcje</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach (($rows ?? []) as $row): ?>
                        <?php
                        $stage = (string) ($row['stage'] ?? 'idea');
                        $stageLabel = DevProductService::STAGES[$stage][0] ?? $stage;
                        $open = !in_array($stage, ['launched', 'stopped'], true);
                        $late = $open && !empty($row['target_date']) && $row['target_date'] < $today;
                        ?>
                        <tr>
                            <td><a class="text-reset fw-semibold" href="<?= ROOT ?>/test-products/<?= (int) $row['id'] ?>/tablet"><?= $e($row['name']) ?></a></td>
                            <td><?= $e($row['category_name']) ?></td>
                            <td><?= $e($row['type_name']) ?></td>
                            <td><?= $e($stageLabel) ?><?= $stage === 'stopped' ? ' <span class="tag-stop">wstrzymany</span>' : '' ?></td>
                            <td><?= $e($row['group_name'] ?: '—') ?></td>
                            <td><?= !empty($row['target_date']) ? $e(date('d.m.Y', strtotime($row['target_date']))) : '—' ?><?= $late ? ' <span class="tag-warn">po terminie</span>' : '' ?></td>
                            <td class="text-end">
                                <div class="at-actions">
                                    <a href="<?= ROOT ?>/test-products/<?= (int) $row['id'] ?>/tablet" class="btn btn-sm btn-outline-secondary">Karta</a>
                                    <div class="at-more">
                                        <button type="button" class="at-more-toggle" aria-haspopup="menu" aria-expanded="false" aria-label="Więcej akcji : <?= $e($row['name']) ?>" title="Więcej akcji"><i class="bi bi-three-dots"></i></button>
                                        <div class="at-more-menu" role="menu" hidden>
                                            <a role="menuitem" class="at-more-danger" href="<?= ROOT ?>/test-products/<?= (int) $row['id'] ?>/delete"><i class="bi bi-trash"></i>Usuń…</a>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">Brak produktów w rozwoju — <a href="<?= ROOT ?>/test-products/new">nowy produkt testowy</a>.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>
<?php $this->view("page_components/footer"); ?>
