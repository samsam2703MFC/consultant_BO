<?php $this->view("page_components/header"); ?>

    <div class="page-heading">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div class="page-title">
                <h3>Przewoźnicy</h3>
                <p class="text-subtitle text-muted">Firmy przewozowe na CMR ; ich pojazdy i kierowcy : Logistyka › Pojazdy i kierowcy</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="<?=ROOT?>/product-carriers/new" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Dodaj przewoźnika</a>
            </div>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body pt-0">
                    <?php if(!empty($rows)): ?>
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead><tr>
                                <th>Nazwa</th>
                                <th class="text-end"><span class="visually-hidden">Akcje</span></th>
                            </tr></thead>
                            <tbody>
                            <?php foreach($rows as $row): ?>
                                <tr>
                                    <td><?=htmlspecialchars((string) $row['name'])?></td>
                                    <td class="text-end text-nowrap">
                                        <a href="<?=ROOT?>/logistics/vehicles?carrier=<?=(int) $row['id']?>" class="btn btn-sm btn-link">Pojazdy</a>
                                        <a href="<?=ROOT?>/product-carriers/<?=(int) $row['id']?>/edit" class="btn btn-sm btn-link">Edytuj</a>
                                        <a href="<?=ROOT?>/product-carriers/<?=(int) $row['id']?>/delete" class="btn btn-sm btn-danger" aria-label="Usuń <?=htmlspecialchars((string) $row['name'])?>">Usuń</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                        <p class="at-empty">Brak przewoźników — dodaj pierwszego.</p>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </div>

<?php $this->view("page_components/footer"); ?>
