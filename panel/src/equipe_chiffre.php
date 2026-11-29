<?php
declare(strict_types=1);

/**
 * MON ÉQUIPE › LE CHIFFRE DE L'ASSISTANT DE LA SEMAINE (29/11/2026 ; conception
 * docs/superpowers/specs/2026-11-29-assistant-chiffre-n1-design.md, maquettes panel/docs/maquettes/assistant-chiffre-n1/).
 * Sam : « reprendre n-1 + le coefficient de développement (rajouter les grosses commandes de l'année passée s'il y en a
 * eu, pour info) » ; « le but étant vraiment d'avoir un CA et donc d'avoir une fourchette de budget disponible, par
 * semaine et par jour ».
 *
 * L'assistant mesurait la semaine au budget du mois réparti par jour (resObjectifsJours). Il prend maintenant, pour
 * chaque jour à venir, le CA du même jour l'an passé (364 jours plus tôt : un lundi tombe sur un lundi ; comptoir + B2B,
 * TTC, comme l'objectif : margin-heatmap du panel, la copie de caisse à défaut) × le coefficient de développement : le
 * CA des 8 dernières semaines complètes ÷ leur N-1. L'écran en tire la fourchette de budget (de la cible au palier rouge
 * du réseau). Sans N-1 ce jour-là, l'écran garde le budget du mois.
 *
 *   GET /dashboard/equipe/semaine/chiffre?shop=&du= (option « Assistant de la semaine ») — {jours: [{date, dateN1, caN1,
 *       source, commandes: [{heure, montant, client, b2b}], creux}], coef: {valeur, semaines, ca, caN1, motif}, n1Motif,
 *       seuilCommande}. Les commandes : les tickets de EQP_GROSSE_CDE € TTC et plus du même jour N-1, pour info (rien
 *       n'est retiré du CA). Les creux : les temps morts habituels du jour (eqpTempsMorts), où les propositions coupent
 *       d'abord. Gardé une heure (eqcChiffre:{shop}:{du}).
 */

const EQP_GROSSE_CDE = 250.0;   // une grosse commande : un ticket de 250 € TTC et plus (pour info)
const EQC_SEMAINES = 8;         // le coefficient : les 8 dernières semaines complètes face à leur N-1
const EQC_SEMAINES_MIN = 4;     // moins de 4 semaines comparables : pas de coefficient (1,00)
const EQC_GARDE = 3600;         // la réponse se garde une heure

/**
 * Le coefficient de développement (pur) : le CA des semaines comparables ÷ leur N-1. Une semaine compte si son CA et
 * son N-1 sont positifs et que leurs jours vendus diffèrent d'un au plus (un férié, pas une ouverture ni une fermeture).
 * @param list<array{ca: ?float, jours: int, caN1: ?float, joursN1: int}> $semaines
 * @return array{valeur: float, semaines: int, ca: float, caN1: float, motif: ?string}
 */
function eqcCoef(array $semaines): array
{
    $ca = 0.0; $ca1 = 0.0; $n = 0;
    foreach ($semaines as $s) {
        $c = (float) ($s['ca'] ?? 0); $c1 = (float) ($s['caN1'] ?? 0);
        if ($c <= 0 || $c1 <= 0 || abs((int) ($s['jours'] ?? 0) - (int) ($s['joursN1'] ?? 0)) > 1) { continue; }
        $ca += $c; $ca1 += $c1; $n++;
    }
    $assez = $n >= EQC_SEMAINES_MIN;
    return ['valeur' => $assez ? round($ca / $ca1, 2) : 1.0, 'semaines' => $n, 'ca' => round($ca, 2), 'caN1' => round($ca1, 2),
        'motif' => $assez ? null : 'moins de ' . EQC_SEMAINES_MIN . ' semaines comparables'];
}

/**
 * Les grosses commandes (pur) : les lignes de la copie de caisse regroupées par ticket (un ticket peut tenir sur plusieurs
 * lignes), gardées à partir de $seuil € TTC, par jour et par heure. Le client : la société (B2B), jamais le nom d'un
 * particulier.
 * @return array<string, list<array{heure: string, montant: float, client: ?string, b2b: bool}>>
 */
function eqcCommandes(array $lignes, float $seuil): array
{
    $t = [];
    foreach ($lignes as $l) {
        $k = (string) ($l['ticket'] ?? '');
        $ts = (string) ($l['ts'] ?? '');
        if ($k === '' || strlen($ts) < 16) { continue; }
        $t[$k] ??= ['ts' => $ts, 'montant' => 0.0, 'client' => null, 'b2b' => false];
        $t[$k]['montant'] += (float) ($l['ttc'] ?? 0);
        if ($ts < $t[$k]['ts']) { $t[$k]['ts'] = $ts; }
        $soc = trim((string) ($l['societe'] ?? ''));
        if ($soc !== '') { $t[$k]['client'] = $soc; }
        if ((int) ($l['b2b'] ?? 0) === 1) { $t[$k]['b2b'] = true; }
    }
    $out = [];
    foreach ($t as $x) {
        if ($x['montant'] + 1e-9 < $seuil) { continue; }
        $out[substr($x['ts'], 0, 10)][] = ['heure' => substr($x['ts'], 11, 5), 'montant' => round($x['montant'], 2), 'client' => $x['client'], 'b2b' => $x['b2b']];
    }
    foreach ($out as $j => $L) { usort($L, static fn ($a, $b) => strcmp($a['heure'], $b['heure'])); $out[$j] = $L; }
    ksort($out);
    return $out;
}

/**
 * Les jours de la semaine face à leur N-1 (pur) : le même jour 364 jours plus tôt, son CA et sa source, ses grosses
 * commandes, et les creux habituels du jour (null : pas assez de jours mesurés).
 * @param list<string> $dates les 7 jours de la semaine
 * @param array<string, array{ca: float, source: string}> $caN1 par jour N-1
 * @param array<string, list<array>> $commandes par jour N-1 (eqcCommandes)
 * @param array<string, ?list<array{0: int, 1: int}>> $creux par jour de la semaine (minutes)
 */
function eqcJours(array $dates, array $caN1, array $commandes, array $creux): array
{
    $out = [];
    foreach ($dates as $d) {
        $d1 = date('Y-m-d', strtotime($d . ' -364 days'));
        $x = $caN1[$d1] ?? null;
        $ca = is_array($x) && (float) ($x['ca'] ?? 0) > 0 ? round((float) $x['ca'], 2) : null;
        $out[] = ['date' => $d, 'dateN1' => $d1, 'caN1' => $ca, 'source' => $ca !== null ? (string) $x['source'] : null,
            'commandes' => $commandes[$d1] ?? [], 'creux' => $creux[$d] ?? null];
    }
    return $out;
}
