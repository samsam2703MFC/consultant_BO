<?php $this->view("page_components/header"); ?>

    <?php if (!empty($row)) $this->view('user/_card', ['cardUser' => $row, 'cardTab' => 'usun']); else { ?>
    <div class="page-heading"><div class="page-title"><h1>Karta użytkownika</h1></div></div>
    <?php } ?>
    <div>
        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title h4">Usunąć konto?</h2>
                    <p class="text-muted mb-0">Osoba nie zaloguje się już do ERP. Konta nie da się przywrócić — jeśli ktoś tylko odchodzi czasowo, zmień hasło albo stanowisko.</p>
                </div>
                <div class="card-body">

                    <div class="row">
                        <div class="col-2"></div>
                        <div class="col-8">
                            <?php if (!empty($refusal)): ?>
                                <div class="alert alert-warning"><?= htmlspecialchars($refusal) ?></div>
                            <?php elseif (!empty($errors)): ?>
                                <div class="alert alert-danger text-center"><?= implode("<br>", $errors) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!empty($row)): ?>

                        <form method="POST">
                            <div class="row">
                                <div class="col-4"></div>
                                <div class="col-4">
                                    <div class="row">
                                        <label class="form-label">
                                            Imię
                                        </label>
                                        <div class="form-control"><?= htmlspecialchars((string) $row['name']) ?></div>
                                    </div>
                                    <div class="row mt-3">
                                        <label class="form-label">
                                            Nazwisko
                                        </label>
                                        <div class="form-control"><?= htmlspecialchars((string) $row['surname']) ?></div>
                                    </div>
                                    <div class="row mt-3">
                                        <label class="form-label">
                                            Telefon kontaktowy
                                        </label>
                                        <div class="form-control"><?= htmlspecialchars((string) ($row['phone'] ?: '—')) ?></div>
                                    </div>
                                </div>
                            </div>
                            <div class="row mt-4">
                                <div class="col-2"></div>
                                <div class="col-8">
                                    <?php if (empty($refusal)): ?><button class="btn btn-danger"><i class="bi bi-trash"></i> Usuń konto na stałe</button><?php endif; ?>
                                    <a href="<?= ROOT ?>/users/<?= (int) $row['id'] ?>/edit" class="btn btn-link float-end">Anuluj</a>
                                </div>
                            </div>
                        </form>

                    <?php else: ?>
                        <div class="row">
                            <div class="col-4"></div>
                            <div class="col-4">
                                <div class="alert alert-danger text-center">Użytkownik nie istnieje.</div>
                            </div>
                        </div>
                        <div class="row mt-4">
                            <div class="col-4"></div>
                            <div class="col-4 text-center">
                                <a href="<?= ROOT ?>/users" class="btn btn-primary">Lista użytkowników</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </div>

<?php $this->view("page_components/footer"); ?>