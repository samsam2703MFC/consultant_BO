<?php $this->view("page_components/header"); ?>
    <div class="page-heading">
        <div class="page-title">
            <div class="row">
                <div class="col-12 col-md-6 order-md-1 order-last">
                    <h3>Zamówienia klientów · usuń zamówienie</h3>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="<?=ROOT?>/client-orders">Zamówienia klientów</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Usuń
                            </li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h4 class="card-title">Usuwanie zamówienia</h4>
                </div>
                <div class="card-body">

                    <div class="row">
                        <div class="col-2"></div>
                        <div class="col-8">
                            <?php if(!empty($errors)):?>
                                <div class="alert alert-danger text-center"><?=implode("<br>", $errors)?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if(!empty($row)): ?>

                        <?php if (!empty($delete_block)): ?>
                            <div class="alert alert-warning" role="alert"><i class="bi bi-lock me-2"></i><strong>Zamówienia #<?= (int) $row['id'] ?> nie można usunąć.</strong> <?= esc($delete_block) ?></div>
                            <a href="<?= ROOT ?>/client-orders/<?= (int) $row['id'] ?>/edit" class="btn btn-secondary">Powrót do zamówienia</a>
                        <?php else: ?>
                        <form method="POST" onsubmit="this.querySelector('button').disabled = true">
                            <div class="alert alert-warning" role="alert">Zamówienie #<?= (int) $row['id'] ?> zniknie z listy, planu wysyłek i prognoz.<?= !empty($row['id_proforma']) ? ' Jego nieopłacona proforma zostanie anulowana i nie będzie przypomnień o płatności.' : '' ?> Tej operacji nie można cofnąć. Jeśli klient tylko nie odebrał towaru, użyj archiwizacji na liście zamówień.</div>
                            <div class="row">
                                <div class="col-4"></div>
                                <div class="col-4">
                                    <div class="row">
                                        <label class="form-label" for="">
                                            Klient
                                        </label>
                                        <div class="form-control"><?= esc($row['company']) ?></div>
                                    </div>
                                    <div class="row mt-4">
                                        <label class="form-label" for="expected_shipping_date">
                                            Przewidywana data wysyłki
                                        </label>
                                        <div class="form-control"><?= esc($row['expected_shipping_date']) ?></div>
                                    </div>
                                    <div class="row mt-4">
                                        <div class="col-6">
                                            <button class="btn btn-danger">Usuń zamówienie</button>
                                        </div>
                                        <div class="col-6">
                                            <a href="<?= ROOT ?>/client-orders/<?= (int) $row['id'] ?>/edit" role="button" class="btn btn-secondary float-end">Powrót</a>
                                        </div>
                                    </div>
                                </div>

                            </div>

                        </form>
                        <?php endif; ?>

                    <?php else: ?>
                        <div class="row">
                            <div class="col-4"></div>
                            <div class="col-4">
                                <div class="alert alert-danger text-center">Zamówienie nie istnieje!</div>
                            </div>
                        </div>
                        <div class="row mt-4">
                            <div class="col-4"></div>
                            <div class="col-4 text-center">
                                <a href="<?=ROOT?>/client-orders" role="button" class="btn btn-secondary">Powrót</a>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>
            </div>
        </section>
    </div>

<?php $this->view("page_components/footer"); ?>

