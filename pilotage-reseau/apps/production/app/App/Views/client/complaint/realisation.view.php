<?php $this->view("page_components/header"); ?>

    <div class="page-heading">
        <div class="page-title">
            <div class="row">
                <div class="col-12 col-md-6 order-md-1 order-last">
                    <h3>Zwroty do wysłania · zaplanuj wysyłkę zamiennika</h3>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="<?=ROOT?>/client-complaints/to-ship">Zwroty do wysłania</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Zaplanuj wysyłkę</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h4 class="card-title">Ustalanie daty wysyłki dla wybranych produktów</h4>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-12 col-lg-8 offset-lg-2">
                            <?php if(!empty($errors)):?>
                                <div class="alert alert-danger text-center"><?=implode("<br>", $errors)?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if(!empty($pending_product_info)): ?>
                        <form method="POST">
                            <div class="row">
                                <div class="col-12 col-lg-8 offset-lg-2">
                                    <div class="row g-3">
                                        <div class="col-12 col-md-4">
                                            <span class="form-label d-block">Klient</span>
                                            <div class="form-control-plaintext fw-semibold"><?=htmlspecialchars((string)$pending_product_info['company'])?></div>
                                        </div>
                                        <div class="col-12 col-md-4">
                                            <span class="form-label d-block">Produkt</span>
                                            <div class="form-control-plaintext fw-semibold"><?=htmlspecialchars((string)$pending_product_info['product_name'])?></div>
                                        </div>
                                        <div class="col-12 col-md-4">
                                            <span class="form-label d-block">Zapełnienie kartonu</span>
                                            <div class="form-control-plaintext fw-semibold"><?=$pending_product_info['pending_product_qty']?> / <?=$pending_product_info['ppc']?></div>
                                        </div>
                                    </div>
                                    <div class="row g-3 mt-2">
                                        <div class="col-12 col-md-4">
                                            <label for="shipping_date" class="form-label">
                                                Data wysyłki
                                            </label>
                                            <input type="date" class="form-control" name="shipping_date" id="shipping_date" required min="">
                                        </div>
                                        <div class="col-12 col-md-4">
                                            <label for="carton_qty" class="form-label">
                                                Ilość kartonów
                                            </label>
                                            <input type="number" class="form-control" name="carton_qty" id="carton_qty" required min="1" value="<?=$pending_product_info['expected_carton_qty']?>">
                                        </div>
                                    </div>
                                    <div class="d-flex gap-2 mt-4">
                                        <button class="btn btn-primary">Zapisz</button>
                                        <a href="<?=ROOT?>/client-complaints/to-ship" class="btn btn-secondary">Anuluj</a>
                                    </div>
                                </div>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="row">
                            <div class="col-12 text-center">
                                <h4>Brak danych dotyczących wybranego produktu!</h4>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </div>

<?php $this->view("page_components/footer"); ?>

<script>
    // Jedno wysłanie formularza ; po « Wstecz » przycisk znów działa.
    (function () {
        const form = document.querySelector('form[method="POST"]');
        if (!form) return;
        const button = form.querySelector('button.btn-primary');
        form.addEventListener('submit', function () { button.disabled = true; });
        window.addEventListener('pageshow', function () { button.disabled = false; });
    })();
    if (document.getElementById("shipping_date")) document.getElementById("shipping_date").min = new Date().toISOString().split("T")[0];
</script>

