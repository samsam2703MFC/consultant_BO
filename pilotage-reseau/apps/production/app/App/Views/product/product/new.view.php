<?php $this->view("page_components/header"); ?>
    <div class="page-heading">
        <div class="page-title">
            <div class="row">
                <div class="col-12 col-md-6 order-md-1 order-last">
                    <h3>Nowy produkt bez receptury</h3>
                    <p class="text-subtitle text-muted">Z recepturą : <a href="<?= ROOT ?>/products/new-with-recipe">asystent « Nowy produkt »</a>.</p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="<?=ROOT?>/workshop/products">Karty produktów</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Nowy produkt
                            </li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h4 class="card-title">Tworzenie nowego produktu</h4>
                </div>
                <div class="card-body">

                    <div class="row">
                        <div class="col-12">
                            <?php if (!empty($errors)): ?>
                                <div class="alert alert-danger text-center"><?= implode("<br>", $errors) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <form method="POST">
                        <?php /* [456] Grille adaptative (C-38) : deux colonnes sur écran large, une sur tablette étroite. */ ?>
                        <div class="row g-4">
                            <div class="col-12 col-md-6">
                                <div class="row">
                                    <label class="form-label" for="name">
                                        Nazwa
                                    </label>
                                    <input value="<?= old_value('name') ?>" type="text" class="form-control" id="name"
                                           name="name" placeholder="Nazwa" required>
                                </div>
                                <div class="row mt-3">
                                    <label class="form-label" for="id_category">
                                        Kategoria
                                    </label>
                                    <select class="form-select choices" name="id_category" id="id_category" required>
                                        <?php if (!empty($category_product)): ?>
                                            <?php foreach ($category_product as $category): ?>
                                                <option value="<?= $category['id'] ?>" <?= old_select('id_category', $category['id']) ?> ><?= $category['name'] ?></option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                </div>
                                <div class="row mt-3">
                                    <label class="form-label" for="id_section">
                                        Dział produkcyjny
                                    </label>
                                    <select class="form-select choices" name="id_section" id="id_section" required>
                                        <?php if (!empty($production_sections)): ?>
                                            <?php foreach ($production_sections as $section): ?>
                                                <option value="<?= $section['id'] ?>" <?= old_select('id_section', $section['id']) ?>><?= $section['name'] ?></option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                </div>
                                <div class="row mt-3">
                                    <label class="form-label" for="weight">
                                        Waga produktu
                                    </label>
                                    <input value="<?= old_value('weight') ?>" type="number" class="form-control"
                                           id="weight" name="weight" placeholder="Waga" required>
                                </div>
                                <div class="row mt-3">
                                    <label class="form-label" for="label_type">
                                        Typ etykiety
                                    </label>
                                    <select class="form-select" name="label_type" id="label_type">
                                        <option value="0" <?php if (old_value('label_type') == 0) echo "selected"; ?>>
                                            Mała etykieta
                                        </option>
                                        <option value="1" <?php if (old_value('label_type') == 1) echo "selected"; ?>>
                                            Duża etykieta
                                        </option>
                                    </select>
                                </div>
                                <div class="row mt-3">
                                    <label class="form-label" for="shelf_life">
                                        Czas przydatności do spożycia (dni)
                                    </label>
                                    <input value="<?= old_value('shelf_life') ?>" type="number" class="form-control"
                                           id="shelf_life" name="shelf_life"
                                           placeholder="Czas przydatności do spożycia" required>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <div class="row">
                                    <label class="form-label" for="ppc">
                                        Ilość sztuk w kartonie
                                    </label>
                                    <input value="<?= old_value('ppc') ?>" type="number" class="form-control" id="ppc"
                                           name="ppc" placeholder="0" required>
                                </div>
                                <div class="row mt-3">
                                    <label class="form-label" for="ppb">
                                        Ilość sztuk w opakowaniu
                                    </label>
                                    <input value="<?= old_value('ppb') ?>" type="number" min="0" step="1" class="form-control" id="ppb"
                                           name="ppb" placeholder="0" aria-describedby="ppb_hint">
                                    <small class="text-muted" id="ppb_hint">0 albo puste = bez opakowania</small>
                                </div>
                                <div class="row mt-3">
                                    <label class="form-label" for="bpc">
                                        Ilość opakowań w kartonie
                                    </label>
                                    <input value="<?= old_value('bpc') ?>" type="number" min="0" step="1" class="form-control" id="bpc"
                                           name="bpc" placeholder="0" aria-describedby="bpc_hint">
                                    <small class="text-muted" id="bpc_hint">0 albo puste = bez opakowania</small>
                                </div>
                                <div class="row mt-3">
                                    <label class="form-label" for="cpl">
                                        Ilość kartonów/warstwa
                                    </label>
                                    <input value="<?= old_value('cpl') ?>" type="number" class="form-control" id="cpl"
                                           name="cpl" placeholder="0" required>
                                </div>
                                <div class="row mt-3">
                                    <label class="form-label" for="lpp">
                                        Ilość warstw na palecie
                                    </label>
                                    <input value="<?= old_value('lpp') ?>" type="number" class="form-control" id="lpp"
                                           name="lpp" placeholder="0" required>
                                </div>
                                <div class="row mt-3">
                                    <label class="form-label" for="cpp">
                                        Ilość kartonów na palecie
                                    </label>
                                    <input value="<?= old_value('cpp') ?>" type="number" class="form-control" id="cpp"
                                           name="cpp" placeholder="0" required>
                                </div>
                                <div class="row mt-3">
                                    <label class="form-label" for="stock_minimum">
                                        Minimalny stan magazynowy (kartony, opcjonalnie)
                                    </label>
                                    <input value="<?= old_value('stock_minimum') ?>" type="number" min="0" step="1" class="form-control"
                                           id="stock_minimum" name="stock_minimum" placeholder="puste = na zamówienie (MTO)">
                                    <small class="text-muted px-0">Tylko dla produktów na zapas (MTS) ; resztę karty uzupełnisz w Karcie produktu.</small>
                                </div>
                            </div>

                        </div>
                        <?php if (!empty($catalog_targets)): ?>
                            <p class="form-text mt-3 mb-0"><i class="bi bi-diagram-3" aria-hidden="true"></i> Po zapisie produkt trafi też do katalogu sieci: <?= htmlspecialchars(implode(', ', $catalog_targets), ENT_QUOTES, 'UTF-8') ?>. Cen sprzedaży do sieci nie wysyłamy.</p>
                        <?php endif; ?>
                        <div class="row mt-4">
                            <div class="col-12">
                                <button class="btn btn-primary">Utwórz</button>
                                <a href="<?= ROOT ?>/workshop/products#/categories" role="button"
                                   class="btn btn-secondary float-end">Powrót</a>
                            </div>
                        </div>

                    </form>
                </div>
            </div>
        </section>
    </div>
<?php $this->view("page_components/footer"); ?>