<?php
/**
 * [456] Receptury : une seule liste pour les trois types (produits finis, semi-finis, compositions), choisis par les
 * onglets du groupe « Receptury » (/recipes, ?type=semi, ?type=composition). Mêmes colonnes et mêmes actions pour les
 * trois types ; les compétences se règlent dans le formulaire (étape « Grupa i kompetencje »), plus dans une fenêtre.
 */
$base = $type_info['base'];
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$nf = fn($v) => number_format((float) $v, 2, ',', ' ');
// [463] « 1 produkt », « 2–4 produkty » (bez 12–14), « 5 produktów ».
$produkty = fn(int $n) => $n . ' ' . ($n === 1 ? 'produkt' : (in_array($n % 10, [2, 3, 4], true) && !in_array($n % 100, [12, 13, 14], true) ? 'produkty' : 'produktów'));
?>
<?php $this->view("page_components/header"); ?>

<div class="page-heading">
    <div class="page-title">
        <div class="row">
            <div class="col-12 col-md-6 order-md-1 order-last">
                <h3>Receptury — <?= $e(mb_strtolower($type_info['label'])) ?></h3>
                <p class="text-subtitle text-muted">Koszt surowców każdej receptury ; kalkulacja, instrukcja i historia z menu wiersza.</p>
            </div>
            <div class="col-12 col-md-6 order-md-2 order-first d-flex flex-wrap justify-content-md-end align-items-start gap-2">
                <?php /* [460] C-13 : półprodukt — jedno okno « Nowy półprodukt » (to samo w asystencie produktu i w karcie produktu) ; bez JS adres /semi-products/new wraca tu z otwartym oknem. */ ?>
                <a href="<?= ROOT . $base ?>/new" class="btn btn-primary"<?= $type === 'semi' ? ' data-semi-new' : '' ?>><i class="bi bi-plus-lg"></i> <?= $e($type_info['new']) ?></a>
                <?php if ($type === 'product'): ?>
                    <a href="<?= ROOT ?>/products/new-with-recipe" class="btn btn-outline-secondary"><i class="bi bi-box-seam"></i> Nowy produkt z recepturą</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <section class="section">
        <div class="card">
            <div class="card-body">
                <?php if ($type === 'product'): ?>
                    <div class="d-flex flex-wrap justify-content-end gap-2 mb-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-download="without-recipe">
                            <i class="bi bi-file-earmark-pdf"></i> Produkty bez receptury (PDF)
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-download="costs">
                            <i class="bi bi-filetype-csv"></i> Receptury z kosztami (CSV)
                        </button>
                    </div>
                <?php endif; ?>
                <?php if ($type === 'semi'): ?>
                <?php /* [463] Maquette C-13 : półprodukt, grupa, która robi, koszt / kg, używany w, karta produktu. */ ?>
                <?php
                // [463] Décision du 04.12.2026 : l'en-tête suit l'unité (sur le serveur, tous les półprodukty sont en sztuki).
                // Une seule unité : « Koszt / szt » (ou kg, l), sans répéter l'unité par ligne ; mélange : « Koszt jednostkowy » + unité par ligne.
                $costUnits = array_values(array_unique(array_filter(array_map(fn($r) => !empty($r['has_elements']) ? $r['unit_cost_per'] : null, $recipes ?? []))));
                $costUnit = count($costUnits) === 1 ? $costUnits[0] : null;
                $costHead = $costUnit ? 'Koszt / ' . $costUnit : ($costUnits ? 'Koszt jednostkowy' : 'Koszt / kg');
                ?>
                <table class="table table-hover align-middle" data-at-table data-semi-list>
                    <thead>
                    <tr>
                        <th style="width: 34%">Półprodukt</th>
                        <th style="width: 18%">Grupa, która robi</th>
                        <th style="width: 14%" class="text-end"><?= $e($costHead) ?></th>
                        <th style="width: 16%">Używany w</th>
                        <th style="width: 18%" class="text-end"><span class="visually-hidden">Akcje</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach (($recipes ?? []) as $r): ?>
                        <?php
                        $id = (int) $r['id'];
                        $card = !empty($r['item_id']) ? ROOT . '/workshop/products#/item/' . (int) $r['item_id'] . '/4' : null;
                        $sub = array_filter([$card ? 'karta produktu' : 'bez karty produktu', $r['version_no'] ? 'receptura v' . (int) $r['version_no'] : null]);
                        $n = (int) $r['used_count'];
                        ?>
                        <tr>
                            <td><a class="text-reset fw-semibold" href="<?= $card ?? ROOT . $base . '/' . $id . '/calculation' ?>"><?= $e($r['name'] ?? '') ?></a>
                                <?php if (empty($r['has_elements'])): ?> <span class="tag-warn">receptura do uzupełnienia</span><?php endif; ?>
                                <div class="small text-muted"><?= $e(implode(' · ', $sub)) ?></div></td>
                            <td><?= $r['group_name'] !== null ? $e($r['group_name']) : '<span class="text-muted">nie przypisano</span>' ?></td>
                            <td class="text-end text-nowrap"><?php if ($r['unit_cost'] === null || empty($r['has_elements'])): /* sans składniki : pas de « 0,00 zł » trompeur */ ?><span class="text-muted">—</span><?php else: ?><?= $nf($r['unit_cost']) ?> zł<?php if ($r['unit_cost_per'] !== $costUnit): ?> <span class="text-muted">/ <?= $e($r['unit_cost_per']) ?></span><?php endif; ?><?php endif; ?></td>
                            <td><?php if ($n): ?><span title="<?= $e($r['used_names'] ?? '') ?>"><?= $e($produkty($n)) ?></span><?php else: ?><span class="text-muted">nieużywany</span><?php endif; ?></td>
                            <td class="text-end">
                                <div class="at-actions">
                                    <?php if ($card): ?><a href="<?= $card ?>" class="btn btn-sm btn-outline-secondary">Karta</a><?php else: ?><a href="<?= ROOT . $base ?>/<?= $id ?>/calculation" class="btn btn-sm btn-outline-secondary">Kalkulacja</a><?php endif; ?>
                                    <div class="at-more">
                                        <button type="button" class="at-more-toggle" aria-haspopup="menu" aria-expanded="false" aria-label="Więcej akcji : <?= $e($r['name'] ?? '') ?>" title="Więcej akcji"><i class="bi bi-three-dots"></i></button>
                                        <div class="at-more-menu" role="menu" hidden>
                                            <?php if ($card): ?><a role="menuitem" href="<?= ROOT . $base ?>/<?= $id ?>/calculation"><i class="bi bi-calculator"></i>Kalkulacja</a><?php endif; ?>
                                            <a role="menuitem" href="<?= ROOT . $base ?>/<?= $id ?>/edit"><i class="bi bi-pencil"></i>Edytuj (skład, przygotowanie, grupa i kompetencje)</a>
                                            <?php if (\App\Core\Web\PageAccess::visible('/recipe-instructions/' . $id)): /* [465] asystent « Instrukcja receptury » */ ?><a role="menuitem" href="<?= ROOT ?>/recipe-instructions/<?= $id ?>"><i class="bi bi-list-ol"></i>Instrukcja</a><?php endif; ?>
                                            <a role="menuitem" href="<?= ROOT ?>/recipes/<?= $id ?>/history"><i class="bi bi-clock-history"></i>Historia</a>
                                            <hr>
                                            <a role="menuitem" class="at-more-danger" href="<?= ROOT . $base ?>/<?= $id ?>/delete"><i class="bi bi-trash"></i>Usuń…</a>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($recipes)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Brak półproduktów — <a href="<?= ROOT . $base ?>/new" data-semi-new>nowy półprodukt</a>.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
                <p class="small text-muted mb-0">Koszt surowców partii na jednostkę półproduktu : kg, litr albo sztuka (waga sztuki nie jest zapisana). « Używany w » : aktywne produkty gotowe, także przez inny półprodukt.</p>
                <?php else: ?>
                <table class="table table-hover align-middle" data-at-table>
                    <thead>
                    <tr>
                        <th style="width: 55%">Nazwa</th>
                        <th style="width: 25%">Koszt surowców</th>
                        <th style="width: 20%" class="text-end"><span class="visually-hidden">Akcje</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach (($recipes ?? []) as $r): ?>
                        <?php $id = (int) $r['id']; ?>
                        <tr>
                            <td><a class="text-reset fw-semibold" href="<?= ROOT . $base ?>/<?= $id ?>/calculation"><?= $e($r['name'] ?? '') ?></a>
                                <?php if ($type === 'semi' && empty($r['has_elements'])): ?> <span class="tag-warn">receptura do uzupełnienia</span><?php endif; ?></td>
                            <td><?= $nf($r['precalculated_material_cost'] ?? 0) ?> zł / <?= $e($r['yield_quantity'] ?? '') ?> <?= $e($r['unit_name'] ?? '') ?></td>
                            <td class="text-end">
                                <div class="at-actions">
                                    <a href="<?= ROOT . $base ?>/<?= $id ?>/calculation" class="btn btn-sm btn-outline-secondary">Kalkulacja</a>
                                    <div class="at-more">
                                        <button type="button" class="at-more-toggle" aria-haspopup="menu" aria-expanded="false" aria-label="Więcej akcji : <?= $e($r['name'] ?? '') ?>" title="Więcej akcji"><i class="bi bi-three-dots"></i></button>
                                        <div class="at-more-menu" role="menu" hidden>
                                            <a role="menuitem" href="<?= ROOT . $base ?>/<?= $id ?>/edit"><i class="bi bi-pencil"></i>Edytuj (skład, przygotowanie, grupa i kompetencje)</a>
                                            <?php if (\App\Core\Web\PageAccess::visible('/recipe-instructions/' . $id)): /* [465] asystent « Instrukcja receptury » */ ?><a role="menuitem" href="<?= ROOT ?>/recipe-instructions/<?= $id ?>"><i class="bi bi-list-ol"></i>Instrukcja</a><?php endif; ?>
                                            <a role="menuitem" href="<?= ROOT ?>/recipes/<?= $id ?>/history"><i class="bi bi-clock-history"></i>Historia</a>
                                            <?php if ($type === 'product' && !empty($r['id_final_product'])): ?>
                                                <a role="menuitem" href="<?= ROOT ?>/workshop/products#/product/<?= (int) $r['id_final_product'] ?>"><i class="bi bi-card-text"></i>Karta produktu</a>
                                            <?php elseif ($type === 'semi' && !empty($r['item_id'])): ?>
                                                <a role="menuitem" href="<?= ROOT ?>/workshop/products#/item/<?= (int) $r['item_id'] ?>/4"><i class="bi bi-card-text"></i>Karta produktu (receptura)</a>
                                            <?php elseif ($type === 'composition' && !empty($r['has_elements'])): ?>
                                                <button type="button" role="menuitem" data-composition-card="<?= $id ?>"><i class="bi bi-file-earmark-arrow-down"></i>Karta kompozycji (PDF)</button>
                                            <?php elseif ($type === 'composition'): ?>
                                                <button type="button" role="menuitem" disabled><i class="bi bi-file-earmark-arrow-down"></i>Karta kompozycji — brak składników</button>
                                            <?php endif; ?>
                                            <hr>
                                            <a role="menuitem" class="at-more-danger" href="<?= ROOT . $base ?>/<?= $id ?>/delete"><i class="bi bi-trash"></i>Usuń…</a>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($recipes)): ?>
                        <tr><td colspan="3" class="text-center text-muted py-4">Brak receptur tego typu — <a href="<?= ROOT . $base ?>/new"<?= $type === 'semi' ? ' data-semi-new' : '' ?>><?= $e(mb_strtolower($type_info['new'])) ?></a>.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

<?php $this->view("page_components/footer"); ?>

<?php if ($type === 'semi'): ?>
<script src="<?= ROOT ?>/assets/js/product/semi-quick.js?v=<?= $e(\App\Core\Twig\AppExtension::assetVersion()) ?>"></script>
<script>
    // [460] C-13 : okno « Nowy półprodukt » ; dawna strona /semi-products/new → ?new=1 (z ?for_product= z karty produktu).
    (function () {
        const q = new URLSearchParams(location.search);
        const forProduct = parseInt(q.get('for_product') || '', 10) || null;
        const open = () => SemiQuick.open({root: <?= json_encode(ROOT) ?>, forProduct});
        document.querySelectorAll('[data-semi-new]').forEach((b) => b.addEventListener('click', (ev) => { ev.preventDefault(); open(); }));
        if (q.get('new') === '1') {
            q.delete('new');
            history.replaceState(null, '', location.pathname + '?' + q.toString());
            open();
        }
    })();
</script>
<?php endif; ?>

<script>
    // Pobrania : lista kosztów (CSV), produkty bez receptury (PDF), karta kompozycji (PDF) ; przycisk wraca zawsze.
    (function () {
        const busy = (btn, promise) => {
            const html = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Generowanie pliku…';
            Promise.resolve(promise).finally(() => { btn.disabled = false; btn.innerHTML = html; });
        };
        document.addEventListener('click', (e) => {
            const dl = e.target.closest('[data-download]');
            if (dl) {
                busy(dl, dl.dataset.download === 'costs'
                    ? downloadCSV('/ajax/recipes/final-recipes/costs/csv', {}, 'receptury_produktow_gotowych.csv')
                    : downloadPDF('/ajax/recipes/products-without-recipe/pdf', {}, 'produkty_bez_receptury.pdf'));
                return;
            }
            const card = e.target.closest('[data-composition-card]');
            if (card) downloadPDF(`/ajax/compositions/${card.dataset.compositionCard}/technical-card`, {}, 'Karta_kompozycji');
        });
    })();
</script>
