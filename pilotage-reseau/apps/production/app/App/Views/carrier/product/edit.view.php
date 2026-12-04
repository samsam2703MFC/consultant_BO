<?php $this->view("page_components/header"); ?>

    <div class="page-heading">
        <div class="page-title">
            <h3>Edytuj przewoźnika</h3>
            <p class="text-subtitle text-muted">Przewoźnicy · Dane na CMR : nazwa, adres siedziby, kontakt</p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h4 class="card-title">Dane przewoźnika</h4>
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
                                <div class="col-2"></div>
                                <div class="col-8">
                                    <div class="row">
                                        <div class="col-6">
                                            <label class="form-label" for="name">
                                                Nazwa
                                            </label>
                                            <input value="<?=old_value('name', $row['name'])?>" type="text" class="form-control" id="name" name="name" placeholder="Nazwa">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="active">
                                                Aktywny
                                            </label>
                                            <select class="form-select" name="active" id="active">
                                                <option value="1" <?php if($row['active'] == "1") echo 'selected'; ?>>Tak</option>
                                                <option value="0" <?php if($row['active'] == "0") echo 'selected'; ?>>Nie</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="row mt-4">
                                        <div class="col-6">
                                            <label class="form-label" for="phone">
                                                Numer telefonu
                                            </label>
                                            <input value="<?=old_value('phone', $row['phone'])?>" type="text" class="form-control" id="phone" name="phone" placeholder="Numer telefonu">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="email">
                                                Email
                                            </label>
                                            <input value="<?=old_value('email', $row['email'])?>" type="email" class="form-control" id="email" name="email" placeholder="przykladowy@email.com">
                                        </div>
                                    </div>
                                    <div class="row mt-4">
                                        <div class="col-6">
                                            <label class="form-label" for="street">
                                                Nazwa ulicy siedziby
                                            </label>
                                            <input value="<?=old_value('street', $row['street'])?>" type="text" class="form-control" id="street" name="street" placeholder="Ulica">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="street_num">
                                                Numer budynku
                                            </label>
                                            <input value="<?=old_value('street_num', $row['street_num'])?>" type="text" class="form-control" id="street_num" name="street_num" placeholder="Numer">
                                        </div>
                                    </div>
                                    <div class="row mt-4">
                                        <div class="col-6">
                                            <label class="form-label" for="zip">
                                                Kod pocztowy
                                            </label>
                                            <input value="<?=old_value('zip', $row['zip'])?>" type="text" class="form-control" id="zip" name="zip" placeholder="Kod pocztowy">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="town">
                                                Miasto
                                            </label>
                                            <input value="<?=old_value('town', $row['town'])?>" type="text" class="form-control" id="town" name="town" placeholder="Miasto">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="row mt-4">
                                <div class="col-2"></div>
                                <div class="col-8">
                                    <button class="btn btn-primary">Zapisz</button>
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