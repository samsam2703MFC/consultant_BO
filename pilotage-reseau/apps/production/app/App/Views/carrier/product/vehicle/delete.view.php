<?php $this->view("page_components/header"); ?>
<?php
// [458] Usunięcie pojazdu (link « Usuń pojazd » w Logistyka › Pojazdy i kierowcy) : potwierdzenia, powrót do tej listy.
$back = ROOT . '/logistics/vehicles' . (!empty($row) ? '?carrier=' . (int) $row['id_carrier'] : '');
?>
    <div class="page-heading">
        <div class="page-title">
            <h3>Usuń pojazd</h3>
            <p class="text-subtitle text-muted">Logistyka › Pojazdy i kierowcy</p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    <?php if(!empty($errors)):?>
                        <div class="alert alert-danger" role="alert"><?=implode("<br>", array_map('htmlspecialchars', $errors))?></div>
                    <?php endif; ?>

                    <?php if(!empty($row)): ?>
                        <form method="POST">
                            <p class="mb-2"><span class="tag-stop">Nieodwracalne</span> Pojazd <strong><?=htmlspecialchars((string) $row['regis_num'])?></strong>
                                zniknie z tras, z planu logistyki i z listy pojazdów.</p>
                            <p class="text-muted">Pojazd tylko chwilowo nie jeździ ? Odznacz « W użyciu » na liście pojazdów zamiast go usuwać : historia wysyłek zostaje.</p>
                            <div class="d-flex gap-2 flex-wrap mt-3">
                                <a href="<?=$back?>" class="btn btn-outline-secondary">Anuluj</a>
                                <button class="btn btn-danger"><i class="bi bi-trash"></i> Usuń pojazd</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <p class="at-empty">Ten pojazd nie istnieje (mógł zostać już usunięty).</p>
                        <a href="<?=$back?>" class="btn btn-outline-secondary">Wróć do listy pojazdów</a>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </div>

<?php $this->view("page_components/footer"); ?>
