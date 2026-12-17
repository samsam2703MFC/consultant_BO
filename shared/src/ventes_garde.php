<?php

declare(strict_types=1);

/**
 * LA DURÉE DE VIE D'UNE LECTURE DE VENTES GARDÉE (audit fonctionnel du 04/12/2026, part 1, bloquant 1).
 *
 * Une période finie peut encore changer chez TF Buddy les jours qui suivent : une correction faite après coup, une
 * remise de facture. (Gosselies, le 03/12/2026, 3 137,30 € contre 2 938,16 € : ce n'était pas une correction tardive
 * mais deux définitions — `sales/kpis` et margin-heatmap gardent les ventes annulées, le Z du rapport de caisse non ;
 * `sales/kpis` rend encore 3 137,30 € le 17/12/2026. Audit du CA, `consultant/docs/audit-ca-tfbuddy-2026-12-17.md`.)
 * Une lecture gardée ne vaut donc pour de bon que si elle a été faite VENTES_SURE (7 jours) au moins après la fin de sa
 * période ; avant, elle se relit au plus toutes les heures (VENTES_RELUE), ou plus souvent si l'appelant le dit (le
 * jour en cours, dix minutes).
 *
 * La règle porte sur `quand`, l'heure de lecture gardée avec l'entrée : une entrée « close » gravée trop tôt (le
 * lendemain de sa fin) ou sans heure (format ancien) se relit une fois, puis se garde ; rien à purger à la main. Rien de
 * nouveau n'est gardé : seule la durée de vie des lectures déjà gardées change.
 *
 * Servent : l'Analyse produits (apTrancheValable), les ventes du panel (panel_ventes.php : pvMois, pvE, pvCa) et les
 * périodes face au N-1 (ventes_semaines.php : vsP, vsA, vsPro).
 */

const VENTES_SURE = 7 * 86400;
const VENTES_RELUE = 3600;

/**
 * Une lecture gardée d'une période qui finit le jour `$au` (AAAA-MM-JJ) sert-elle encore ? Oui si elle a été lue
 * VENTES_SURE après la fin de ce jour (minuit qui le suit), ou il y a moins de `$relue` secondes. Un `quand` absent ou
 * illisible vaut 0 : relue.
 */
function ventesGardeValable(mixed $quand, string $au, int $relue = VENTES_RELUE, ?int $maintenant = null): bool
{
    $maintenant ??= time();
    $quand = is_numeric($quand) ? (int) $quand : 0;
    $fin = strtotime($au . ' 00:00:00 +1 day');
    if ($fin !== false && $quand >= $fin + VENTES_SURE) { return true; }
    return $quand > $maintenant - $relue;
}
