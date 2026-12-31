<?php
$this->view("page_components/header");
$h = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>

<div class="page-heading">
    <div class="page-title">
        <div class="row">
            <div class="col-12 col-md-6 order-md-1 order-last">
                <h3>Cena produktu gotowego</h3>
            </div>
            <div class="col-12 col-md-6 order-md-2 order-first">
                <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?=ROOT?>/dashboard">Dashboard</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Cena produktu gotowego
                        </li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>
    <section class="section">
        <div class="card">
            <div class="card-header">
                <h4 class="card-title">Podnieś wszystkie ceny</h4>
            </div>
            <div class="card-body">
                <p class="mb-3">Klient : <strong><?= $h($client['company'] ?? '') ?></strong></p>
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger" role="alert"><?= implode('<br>', array_map($h, $errors)) ?></div>
                <?php endif; ?>
                <?php if (!empty($shop)): ?>
                    <div class="alert alert-warning" role="note">Cena nie trafia do sklepu. Ten klient zamawia po cenach ze swojego sklepu, więc podwyżka zmieni tylko cennik w ERP.
                        Cenę w sklepie zmienia <?php if ($shop['path']): ?><a href="<?= ROOT . $h($shop['path']) ?>"><?= $h($shop['screen']) ?></a><?php else: ?><?= $h($shop['screen']) ?> (brak dostępu : poproś administratora)<?php endif; ?>.</div>
                <?php endif; ?>
                <form method="POST">
                    <div class="row align-items-end g-2">
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="percentage">Podwyżka [%]</label>
                            <input type="number" class="form-control" name="percentage" id="percentage" value="<?= $h($preview['percent'] ?? $_POST['percentage'] ?? '') ?>" required min="0.01" max="<?= (int) $max_percent ?>" step="0.01">
                        </div>
                        <div class="col-auto">
                            <button class="btn <?= empty($preview['rows']) ? 'btn-primary' : 'btn-outline-primary' ?>">Pokaż nowe ceny</button>
                            <a href="<?=ROOT?>/clients/<?= (int) $id_customer ?>/price-list" role="button" class="btn btn-secondary">Powrót</a>
                        </div>
                    </div>
                    <p class="form-text">Najpierw zobaczysz nowe ceny. Nic nie zmienia się przed zapisem.</p>
                </form>

                <?php if (!empty($preview)): ?>
                    <hr>
                    <?php if ($preview['last']): ?>
                        <div class="alert alert-info" role="note">Ostatnia podwyżka wszystkich cen tego klienta : <?= $h(date('d.m.Y H:i', strtotime($preview['last']))) ?>.</div>
                    <?php endif; ?>
                    <?php if (!$preview['rows']): ?>
                        <div class="alert alert-warning" role="alert">Brak cen do podniesienia : klient nie ma własnych cen większych od 0 albo podwyżka jest mniejsza niż 1 cent.</div>
                    <?php else: ?>
                        <h5>Nowe ceny : +<?= $h(rtrim(rtrim(number_format($preview['percent'], 2, ',', ''), '0'), ',')) ?> %, produktów : <?= count($preview['rows']) ?></h5>
                        <?php if ($preview['zero'] || $preview['unchanged']): ?>
                            <p class="text-muted small">Bez zmian : <?= $preview['zero'] ? 'z ceną 0 : ' . (int) $preview['zero'] : '' ?><?= $preview['zero'] && $preview['unchanged'] ? ', ' : '' ?><?= $preview['unchanged'] ? 'różnica poniżej 1 centa : ' . (int) $preview['unchanged'] : '' ?>.</p>
                        <?php endif; ?>
                        <div class="table-responsive" style="max-height: 60vh">
                            <table class="table table-hover">
                                <thead><tr><th>Produkt</th><th class="text-end">Cena teraz</th><th class="text-end">Nowa cena</th><th class="text-end">Różnica</th></tr></thead>
                                <tbody>
                                <?php foreach ($preview['rows'] as $r): ?>
                                    <tr><td><?= $h($r['name']) ?><?= $r['available'] ? '' : ' <small class="text-muted">wyłączony u klienta</small>' ?></td>
                                        <td class="text-end"><?= number_format($r['old'], 2, ',', ' ') ?> €</td>
                                        <td class="text-end"><strong><?= number_format($r['new'], 2, ',', ' ') ?> €</strong></td>
                                        <td class="text-end">+<?= number_format($r['new'] - $r['old'], 2, ',', ' ') ?> €</td></tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <form method="POST" id="raiseForm" class="mt-3">
                            <input type="hidden" name="step" value="save">
                            <input type="hidden" name="percentage" value="<?= $h($preview['percent']) ?>">
                            <input type="hidden" name="token" value="<?= $h($preview['token']) ?>">
                            <button class="btn btn-primary" id="raiseSubmit">Zapisz nowe ceny (<?= count($preview['rows']) ?>)</button>
                        </form>
                        <script>
                            document.getElementById('raiseForm').addEventListener('submit', () => { document.getElementById('raiseSubmit').disabled = true; });
                            window.addEventListener('pageshow', () => { document.getElementById('raiseSubmit').disabled = false; });
                        </script>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

<?php $this->view("page_components/footer"); ?>
