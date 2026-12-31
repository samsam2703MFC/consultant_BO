<?php $this->view("page_components/header"); ?>

<div class="page-heading">
    <div class="page-title">
        <div class="row">
            <div class="col-12 col-md-6 order-md-1 order-last">
                <h3>Sieci franczyzowe · usuń sieć</h3>
            </div>
            <div class="col-12 col-md-6 order-md-2 order-first">
                <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?=ROOT?>/clients">Klienci</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Sieć franczyzowa klientów
                        </li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>
    <section class="section">
        <div class="card">
            <div class="card-header">
                <h4 class="card-title">Usuń sieć franczyzową</h4>
            </div>
            <div class="card-body">

                <div class="row">
                    <div class="col-12 col-lg-8 offset-lg-2">
                        <?php if (!empty($refusal)): ?>
                            <div class="alert alert-warning"><?= htmlspecialchars($refusal) ?>
                                <a class="btn btn-sm btn-outline-primary ms-2" href="<?= ROOT ?>/client-franchise-networks/<?= (int) $row['id'] ?>/franchises">Sklepy tej sieci</a></div>
                        <?php elseif (!empty($errors)): ?>
                            <div class="alert alert-danger text-center"><?= implode("<br>", $errors) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($row)): ?>

                    <form method="POST">
                        <div class="row">
                            <div class="col-12 col-lg-4 offset-lg-4">
                                <div class="row">
                                    <label class="form-label" for="name">
                                        Nazwa
                                    </label>
                                    <div class="form-control"><?= old_value('name', $row['name']) ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="row mt-4">
                            <div class="col-12 col-lg-8 offset-lg-2">
                                <?php if (empty($refusal)): ?><button class="btn btn-danger">Usuń</button><?php endif; ?>
                                <a href="<?= ROOT ?>/client-franchise-networks" role="button"
                                   class="btn btn-secondary float-end">Powrót</a>
                            </div>
                        </div>
                    </form>

                <?php else: ?>
                    <div class="row">
                        <div class="col-12 col-lg-4 offset-lg-4">
                            <div class="alert alert-danger text-center">Sieć nie istnieje!</div>
                        </div>
                    </div>
                    <div class="row mt-4">
                        <div class="col-12 col-lg-4 offset-lg-4 text-center">
                            <a href="<?= ROOT ?>/client-franchise-networks" role="button" class="btn btn-secondary">Powrót</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

<?php $this->view("page_components/footer"); ?>
