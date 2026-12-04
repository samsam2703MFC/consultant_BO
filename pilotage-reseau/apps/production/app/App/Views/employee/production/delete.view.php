<?php $this->view("page_components/header"); ?>

    <div class="page-heading">
        <div class="page-title">
            <div class="row">
                <div class="col-12 col-md-6 order-md-1 order-last">
                    <h3>Pracownik</h3>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="<?=ROOT?>/production-employees">Pracownicy produkcji</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Pracownik
                            </li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h4 class="card-title">Usuń pracownika</h4>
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
                                        <span class="form-label">Imię</span>
                                        <div class="form-control"><?=old_value('name', $row['name'])?></div>
                                    </div>
                                    <div class="row mt-3">
                                        <span class="form-label">Nazwisko</span>
                                        <div class="form-control"><?=old_value('surname', $row['surname'])?></div>
                                    </div>
                                </div>
                            </div>
                            <div class="row mt-4">
                                <div class="col-2"></div>
                                <div class="col-8">
                                    <?php /* [455] Audit UX (B-42) : skutek usunięcia opisany przed przyciskiem. */ ?>
                                    <p class="at-profit-note">Usunięcia nie można cofnąć : osoba znika z listy pracowników, z tabletu (logowanie PIN) i z premii zespołów.
                                        Przy dłuższej nieobecności wystarczy odznaczyć « Aktywny » na <a href="<?=ROOT?>/production-employees">liście pracowników</a>.</p>
                                    <button class="btn btn-danger" onclick="return confirm('Usunąć tego pracownika ? Tej operacji nie można cofnąć.')">Usuń na stałe</button>
                                    <a href="<?=ROOT?>/production-employees" role="button" class="btn btn-secondary float-end">Powrót</a>
                                </div>
                            </div>
                        </form>

                    <?php else: ?>
                        <div class="row">
                            <div class="col-4"></div>
                            <div class="col-4">
                                <div class="alert alert-danger text-center">Wybrany pracownik produkcji nie istnieje!</div>
                            </div>
                        </div>
                        <div class="row mt-4">
                            <div class="col-4"></div>
                            <div class="col-4 text-center">
                                <a href="<?=ROOT?>/production-employees" role="button" class="btn btn-secondary">Powrót</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </div>

<?php $this->view("page_components/footer"); ?>