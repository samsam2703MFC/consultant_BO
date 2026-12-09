<?php
// Trooper — les délais des rappels de paiement des magasins (09/12/2026, Sam : « rappel automatique 7 jours = rappel
// doux, 14 jours rappel, ensuite mail + SMS tous les 7 jours » ; « le siège, pour tout le réseau »). Le Directeur
// financier (MET-25) rappelle les factures échues des entreprises de chaque magasin, depuis le dashboard du magasin
// (panel/src/rappels_agent.php du cockpit) ; ses trois délais, comptés depuis l'échéance, se règlent ICI, sur la page du
// poste au back office (op `rappels_delais` d'api/admin.php), et le dashboard les lit de serveur à serveur (op `rappels`
// d'api/boutique.php). Un réglage de Troop : propre au client du futur socle. Le magasin les lit, il ne les règle pas.
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_RAPPELS_DEFAUT = ['doux' => 7, 'rappel' => 14, 'puis' => 7];
const TR_RAPPELS_MIN = 1;
const TR_RAPPELS_MAX = 60;

/** Des délais nets, ou une InvalidArgumentException : des entiers de 1 à 60 jours, le rappel après le rappel doux. */
function tr_rappels_valides(array $in): array {
    $o = [];
    foreach (array_keys(TR_RAPPELS_DEFAUT) as $k) {
        $v = $in[$k] ?? null;
        if (is_string($v) && preg_match('/^\s*\d{1,3}\s*$/', $v)) $v = (int) trim($v);
        if (!is_int($v) || $v < TR_RAPPELS_MIN || $v > TR_RAPPELS_MAX) throw new InvalidArgumentException("$k : un nombre de jours de " . TR_RAPPELS_MIN . ' à ' . TR_RAPPELS_MAX);
        $o[$k] = $v;
    }
    if ($o['rappel'] <= $o['doux']) throw new InvalidArgumentException('le rappel vient après le rappel doux');
    return $o;
}

/** Les délais du réseau : le réglage `rappels.delais`, sinon 7 · 14 · 7 (un réglage illisible aussi). */
function tr_rappels_delais(): array {
    $j = json_decode((string) tr_reglage('rappels.delais', ''), true);
    if (!is_array($j)) return TR_RAPPELS_DEFAUT;
    try { return tr_rappels_valides($j); } catch (InvalidArgumentException) { return TR_RAPPELS_DEFAUT; }
}

/** Au back office : écrit les trois délais (validés) ; « defaut » les remet à 7 · 14 · 7. */
function tr_rappels_delais_ecrire(array $in): array {
    if (!empty($in['defaut'])) { tr_reglage_ecrire('rappels.delais', null); return TR_RAPPELS_DEFAUT; }
    $d = tr_rappels_valides($in);
    tr_reglage_ecrire('rappels.delais', json_encode($d));
    return $d;
}

/** L'op `rappels` de l'entrée de serveur à serveur : {delais, defaut, regle}. */
function tr_btq_rappels(array $in): array {
    tr_btq_client((string) ($in['client'] ?? ''));
    $d = tr_rappels_delais();
    return ['delais' => $d, 'defaut' => $d === TR_RAPPELS_DEFAUT,
        'regle' => 'jours comptés depuis l’échéance : rappel doux à ' . $d['doux'] . ', rappel à ' . $d['rappel'] . ', puis e-mail + SMS tous les ' . $d['puis']];
}
