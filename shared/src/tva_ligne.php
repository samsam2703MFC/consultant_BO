<?php

declare(strict_types=1);

/**
 * LE CA HORS TVA D'UNE LIGNE DE VENTES DE TF BUDDY (décision 15 de l'audit complet, variante B, Sam le 05/12/2026).
 *
 * `GET /shops/{s}/statistics/sales/product-category-groups` rend, par produit, `sales_value` (le TTC encaissé, remises
 * comprises) et `sales_net`. Lu en réel le 05/12/2026 (Gosselies, 3 jours, 137 lignes) : 115 lignes ont `sales_net` =
 * `sales_value` × 0,94 au lieu de ÷ 1,06 — TF Buddy écrit la TVA « TTC × taux » (audit complet, part 3, B2), et son hors
 * TVA est trop bas de 0,36 % à 6 %, de 4,4 % à 21 %. Le CA HT d'une ligne n'est donc jamais `sales_net` :
 *
 *     CA HT = `sales_value` ÷ (1 + taux de TVA du produit)
 *
 * Le taux, dans l'ordre : celui que le cockpit connaît pour le produit (`tax_value_percent` du catalogue du magasin,
 * products/available : adPrixCatalogue, phTvaProduits) ; à défaut celui que la ligne laisse lire (tvaTauxLigne) ; sinon
 * rien, et l'appelant garde son estimation d'avant (l'Analyse : le rapport des prix du catalogue ; Rapports : `sales_net`).
 *
 * Fonctions pures, sans base ni réseau. Servent : Vendre › Analyse (apCondense, daMarge), Rapports › Ventes et marge
 * (rptMargeDe) et la matière de l'Efficacité (rptMatiereDe). Tests : `panel/bin/tests_analyse.php`, `tests_rapports.php`.
 */

const TVA_TAUX_LIGNE = [6.0, 12.0, 21.0];   // les taux belges qu'une ligne laisse lire (ceux d'un ticket : VP_TAUX_TVA)

/**
 * Le taux de TVA (%) qu'une ligne laisse lire : son hors TVA tombe sur TTC ÷ (1 + t) (juste) ou sur TTC × (1 − t)
 * (« TTC × taux ») pour un seul des taux 6, 12 et 21 %, au centime près plus 0,1 % du TTC (les arrondis ligne à ligne,
 * la tolérance de vpTvaTicket). Null sinon : montants nuls ou de signes contraires, plusieurs taux mêlés, deux taux
 * possibles (une ligne de quelques centimes).
 */
function tvaTauxLigne(float $ttc, float $net): ?float
{
    if ($ttc < 0 && $net < 0) { $ttc = -$ttc; $net = -$net; }
    if ($ttc <= 0 || $net <= 0) { return null; }
    $tol = 0.006 + 0.001 * $ttc;
    $vus = [];
    foreach (TVA_TAUX_LIGNE as $t) {
        if (abs($net - $ttc / (1 + $t / 100)) <= $tol || abs($net - $ttc * (1 - $t / 100)) <= $tol) { $vus[] = $t; }
    }
    return count($vus) === 1 ? $vus[0] : null;
}

/**
 * Le CA hors TVA d'une ligne : [CA HT, taux, source]. $ttc : `sales_value` ; $net : `sales_net` tel que TF Buddy le rend
 * (il ne sert qu'à lire le taux, jamais de CA HT) ; $taux : le taux du produit au catalogue (%), null s'il n'est pas connu.
 * La source : « produit » (le taux du catalogue), « ligne » (le taux lu sur la ligne), ou null avec un CA HT null quand
 * aucun taux ne se lit — l'appelant garde alors son estimation. Non arrondi.
 *
 * @return array{0: ?float, 1: ?float, 2: ?string}
 */
function tvaCaHtLigne(float $ttc, mixed $net, ?float $taux): array
{
    if ($taux !== null && $taux >= 0 && $taux <= 30) { return [$ttc / (1 + $taux / 100), $taux, 'produit']; }
    $t = is_numeric($net) ? tvaTauxLigne($ttc, (float) $net) : null;
    return $t !== null ? [$ttc / (1 + $t / 100), $t, 'ligne'] : [null, null, null];
}
