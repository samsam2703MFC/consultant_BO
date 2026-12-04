<?php $this->view("page_components/header"); ?>

    <div class="page-heading">
        <div class="page-title">
            <h3>Usuń przewoźnika</h3>
            <p class="text-subtitle text-muted">Przewoźnicy</p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h4 class="card-title">Usunąć tego przewoźnika ?</h4>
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

                        <form method="POST">
                            <div class="row">
                                <div class="col-4"></div>
                                <div class="col-4">
                                    <div class="row">
                                        <label class="form-label" for="name">
                                            Nazwa
                                        </label>
                                        <div class="form-control"><?=old_value('name', $row['name'])?></div>
                                    </div>
                                </div>
                            </div>
                            <div class="row mt-4">
                                <div class="col-2"></div>
                                <div class="col-8">
                                    <button class="btn btn-danger"><i class="bi bi-trash"></i> Usuń przewoźnika</button>
                                    <a href="<?=ROOT?>/product-carriers" role="button" class="btn btn-outline-secondary float-end">Anuluj</a>
                                </div>
                            </div>
                        </form>

                    <?php else: ?>
                        <div class="row">
                            <div class="col-4"></div>
                            <div class="col-4">
                                <div class="alert alert-danger text-center">Przewoźnik nie istnieje.</div>
                            </div>
                        </div>
                        <div class="row mt-4">
                            <div class="col-4"></div>
                            <div class="col-4 text-center">
                                <a href="<?=ROOT?>/product-carriers" role="button" class="btn btn-outline-secondary">Wróć do listy</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </div>

<?php $this->view("page_components/footer"); ?>