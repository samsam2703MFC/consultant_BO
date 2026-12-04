<?php $this->view("page_components/header"); ?>

<div class="page-heading">
    <div class="page-title">
        <div class="row">
            <div class="col-12 col-md-6 order-md-1 order-last">
                <h3>Edytuj sieć franczyzową</h3>
                <p class="text-subtitle text-muted">Zmodyfikuj dane istniejącej sieci franczyzowej</p>
            </div>
            <div class="col-12 col-md-6 order-md-2 order-first">
                <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= ROOT ?>/clients">Klienci</a></li>
                        <li class="breadcrumb-item"><a href="<?= ROOT ?>/client-franchise-networks">Sieci franczyzowe</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Edycja</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>

    <section class="section">
        <div class="card">
            <div class="card-header">
                <h4 class="card-title">Formularz edycji</h4>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-12 col-lg-8 offset-lg-2">
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger text-center"><?= implode("<br>", $errors) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($row)): ?>
                    <form method="POST">
                        <div class="row">
                            <div class="col-12 col-lg-8 offset-lg-2">
                                <div class="mb-3">
                                    <label class="form-label" for="name">Nazwa *</label>
                                    <input value="<?= old_value('name', $row['name']) ?>" type="text" class="form-control" id="name" name="name" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label" for="contact_email">Email kontaktowy</label>
                                    <input value="<?= old_value('contact_email', $row['contact_email'] ?? '') ?>" type="email" class="form-control" id="contact_email" name="contact_email">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label" for="contact_phone">Telefon kontaktowy</label>
                                    <input value="<?= old_value('contact_phone', $row['contact_phone'] ?? '') ?>" type="text" class="form-control" id="contact_phone" name="contact_phone">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label" for="code">Kod *</label>
                                    <input value="<?= old_value('code', $row['code']) ?>" type="text" class="form-control" id="code" name="code" required readonly aria-describedby="code-help" data-original="<?= htmlspecialchars((string) $row['code']) ?>">
                                    <div class="form-text" id="code-help">Kod tworzy się z nazwy : zmiana nazwy zmienia kod.</div>
                                </div>
                            </div>
                        </div>

                        <div class="row mt-4">
                            <div class="col-12 col-lg-8 offset-lg-2">
                                <div class="d-flex gap-2"><button type="submit" class="btn btn-primary">Zapisz</button>
                                <a href="<?= ROOT ?>/client-franchise-networks" class="btn btn-secondary">Anuluj</a></div>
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

<script>
    // Kod generowany z nazwy (pole tylko do odczytu). [454] A-38 : zmiana kodu przy edycji jest zapowiedziana pod polem.
    document.getElementById('name').addEventListener('input', function () {
        const name = this.value;
        const code = name
            .toLowerCase()
            .normalize('NFD') // usunięcie znaków diakrytycznych
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9\s-]/g, '')
            .trim()
            .replace(/\s+/g, '-');

        const field = document.getElementById('code');
        field.value = code;
        const help = document.getElementById('code-help');
        if (help) help.innerHTML = code !== field.dataset.original
            ? '<span class="tag-warn">uwaga</span> Kod zmieni się z « ' + field.dataset.original.replace(/[<>&]/g, '') + ' » na « ' + code + ' ».'
            : 'Kod tworzy się z nazwy : zmiana nazwy zmienia kod.';
    });
</script>

<?php $this->view("page_components/footer"); ?>
