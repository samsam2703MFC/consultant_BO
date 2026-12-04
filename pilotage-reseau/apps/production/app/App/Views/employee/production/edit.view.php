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
                    <h4 class="card-title">Edycja pracownika produkcji</h4>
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

                    <?php if (!empty($created)):
                        $todo = [['Telefon i identyfikator', ROOT . '/workshop/execution#people'], ['Godziny pracy', ROOT . '/time/month'], ['Karta stanowiska', ROOT . '/organization/positions']];
                        if (!empty($can_pay)) $todo[] = ['Płaca (koszt, minimum)', ROOT . '/production-employees#emp-' . (int) $row['id']];
                        ?>
                        <div class="at-note at-note-safe mb-3" role="status">
                            <i class="bi bi-check-circle"></i>
                            <div><strong>Pracownik utworzony.</strong> Dział, koszt, zespół, płaca i dostęp do tabletu są zapisane ; karta poniżej.
                                <?php if (!empty($created['problems'])): ?><div class="text-danger mt-1"><?= implode('<br>', array_map('htmlspecialchars', $created['problems'])) ?></div><?php endif; ?>
                                <div class="mt-1">Do uzupełnienia : <?= implode(' · ', array_map(fn($t) => '<a href="' . htmlspecialchars($t[1]) . '">' . htmlspecialchars($t[0]) . '</a>', $todo)) ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <form method="POST">
                        <div class="row">
                            <div class="col-2"></div>
                            <div class="col-4">
                                <label class="form-label" for="name">
                                    Imię
                                </label>
                                <input value="<?=old_value('name', $row['name'])?>" type="text" class="form-control" id="name" name="name" placeholder="Imię">
                            </div>
                            <div class="col-4">
                                <label class="form-label" for="surname">
                                    Nazwisko
                                </label>
                                <input value="<?=old_value('surname', $row['surname'])?>" type="text" class="form-control" id="surname" name="surname" placeholder="Nazwisko">
                            </div>
                        </div>

                        <div class="row mt-4">
                            <div class="col-2"></div>
                            <div class="col-4">
                                <div class="row">
                                    <label class="form-label" for="id_section">
                                        Dział produkcyjny
                                    </label>
                                    <select class="form-select" name="id_section" id="id_section">
                                        <?php if(!empty($production_sections)): ?>
                                            <?php foreach($production_sections as $section): ?>
                                                <option value="<?=$section['id']?>" <?=old_select('id_section', $section['id'], $row['id_section'])?>><?=$section['name']?></option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                </div>
                            </div>
                            <?php if (!empty($can_pay)): /* [256] Płace : tylko z prawem do Budżetu personelu. */ ?>
                            <div class="col-4">
                                <span class="form-label d-block">Koszt pracodawcy / mies.</span>
                                <?php /* Jedna karta płacy (P17) : koszt wpisuje się tylko na liście Pracownicy produkcji. */ ?>
                                <div class="form-control-plaintext"><strong><?= number_format((float) $row['cost'], 2, ',', ' ') ?> zł</strong>
                                    · <a href="<?= ROOT ?>/production-employees#emp-<?= (int) $row['id'] ?>">zmień na liście pracowników</a></div>
                            </div>
                            <?php endif; ?>
                        </div>


                        <div class="row mt-4">
                            <div class="col-2"></div>
                            <div class="col-8">
                                <?php /* [455] Lot F n° 14 : PIN i identyfikator zmienia się w jednym miejscu (Tablety › Tablety i PIN). */ ?>
                                <p class="at-profit-note">PIN i identyfikator tabletu, odblokowanie, zgoda : <a href="<?=ROOT?>/workshop/execution#people">Tablety › Tablety i PIN</a>.</p>
                                <button class="btn btn-primary">Zapisz</button>
                                <a href="<?=ROOT?>/production-employees" role="button" class="btn btn-secondary float-end">Powrót</a>
                            </div>
                        </div>

                    </form>
                </div>
            </div>
        </section>
    </div>

<?php $this->view("page_components/footer"); ?>