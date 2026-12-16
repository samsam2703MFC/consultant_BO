<?php

declare(strict_types=1);

/**
 * Vos demandes de bureaux (12/12/2026) : Livraison › Bureaux, en tête. Les demandes d'un magasin en une seule liste :
 * les leads Meta (mar_md_lead, MétaDonnée) et les demandes du questionnaire (panel_bureau_dev), reçus depuis 60 jours.
 * Les lignes légères sont celles de shared/src/trooper_bureaux.php (tbxLead, tbxDemande) ; l'étape et le groupe sont les
 * règles de l'agent Commercial de Trooper (agenci_bureaux.php, wsm_ai_bureaux_etape et wsm_ai_bureaux_groupe), portées sur
 * les champs du cockpit. Rien ne s'écrit ici, rien ne change aux leads.
 *
 *   GET /dashboard/bureaux-demandes?shop=             {shop, lu, comptes: {a_traiter, retard, en_cours, en_ligne}, phrase,
 *                                                     groupes: {a_traiter, en_cours, en_ligne}} (+ erreurs: ['leads'] si
 *                                                     MétaDonnée ne se lit pas : les demandes du questionnaire restent) ;
 *                                                     400 sans `shop`. Aucune coordonnée dans la liste.
 *   GET /dashboard/bureaux-demandes/meta/{id}?shop=   {lead: {coordonnées, réponses, lien}} ; 404 si le lead n'est pas de ce
 *                                                     magasin (même réponse qu'un lead inconnu : il n'en révèle pas l'existence).
 *
 * Une demande « hors zone » reste dans son bloc (Demandes hors zone), pas ici. Les dates sont celles de la base (heure du
 * serveur). Tests : php panel/bin/tests_bureaux_demandes.php
 */

/** Les jours d'une ligne en ligne qui restent dans la liste. */
const BXD_JOURS_EN_LIGNE = 30;

/** Un instant de la base (« AAAA-MM-JJ HH:MM:SS ») en secondes, ou null s'il manque. */
function bxdInstant(mixed $v): ?int
{
    if (!is_string($v) || $v === '') { return null; }
    $t = strtotime($v);
    return $t === false ? null : $t;
}

/** L'étape : 1 reçue, 2 contactée, 3 bureau créé, 4 en ligne, 0 perdue ou refusée. Une ligne tbxLead (meta) ou tbxDemande. */
function bxdEtape(array $d): int
{
    $statut = (string) ($d['statut'] ?? '');
    if (($d['source'] ?? '') === 'questionnaire') {
        return match ($statut) { 'rejoint' => 4, 'cree' => 3, 'refuse' => 0, default => 1 };
    }
    if ($statut === 'perdu') { return 0; }
    if (!empty($d['connecte'])) { return 4; }
    if ($statut === 'bureau_cree') { return 3; }
    if (!empty($d['contacte']) || $statut === 'contacte') { return 2; }
    return 1;
}

/** Le groupe : a_traiter, en_cours, en_ligne (30 jours), ou '' (la ligne n'est pas montrée). */
function bxdGroupe(array $d, int $now): string
{
    $etape = bxdEtape($d);
    if (($d['source'] ?? '') === 'questionnaire') {
        if ($etape === 1) { return in_array((string) ($d['statut'] ?? ''), ['a_valider', 'reprise'], true) ? 'a_traiter' : ''; }
    } elseif ($etape === 1) {
        // Un lead pas encore attribué n'est jamais d'un magasin ; un lead relié (a_envoyer) se voit aussitôt.
        $sansMagasin = (string) ($d['shopId'] ?? '') === '';
        return in_array((string) ($d['etat'] ?? ''), ['a_envoyer', 'envoye'], true) && !$sansMagasin && empty($d['contacte']) ? 'a_traiter' : '';
    }
    if ($etape === 2 || $etape === 3) { return 'en_cours'; }
    if ($etape === 4) {
        $t = bxdInstant($d['connecte'] ?? null) ?? bxdInstant($d['traite'] ?? null);
        return $t !== null && $t >= $now - BXD_JOURS_EN_LIGNE * 86400 ? 'en_ligne' : '';
    }
    return '';
}

/** Une durée en toutes lettres, U+00A0 entre le nombre et l'unité : moins d'une heure « 40 min », moins de 48 h « 26 h », sinon « 3 j ». */
function bxdDuree(int $secondes): string
{
    $s = max(0, $secondes);
    if ($s < 3600) { return intdiv($s, 60) . "\u{A0}min"; }
    if ($s < 48 * 3600) { return intdiv($s, 3600) . "\u{A0}h"; }
    return intdiv($s, 86400) . "\u{A0}j";
}

/** L'instant où la demande est arrivée au magasin : l'envoi à l'ERP pour un lead, sinon la réception. */
function bxdDepuis(array $d): ?int
{
    return bxdInstant($d['envoye'] ?? null) ?? bxdInstant($d['recu'] ?? null);
}

/** Un lead est en retard quand son échéance (tbxRetard) est passée. */
function bxdEnRetard(array $d, int $now): bool
{
    $e = bxdInstant($d['retard'] ?? null);
    return $e !== null && $e < $now;
}

/** « JJ/MM » d'une date de la base, '' si elle manque. */
function bxdJourMois(mixed $v): string
{
    $t = bxdInstant($v);
    return $t === null ? '' : date('d/m', $t);
}

/** La sous-ligne d'état : {texte, retard}. */
function bxdSous(array $d, int $now): array
{
    $etape = bxdEtape($d);
    $meta = ($d['source'] ?? '') === 'meta';
    if ($etape === 1 && $meta) {
        $depuis = bxdDepuis($d);
        $duree = bxdDuree($depuis === null ? 0 : $now - $depuis);
        if (bxdEnRetard($d, $now)) { return ['texte' => 'pas vue depuis ' . $duree, 'retard' => true]; }
        $vu = bxdInstant($d['vu'] ?? null);
        if ($vu !== null) {
            $texte = date('Y-m-d', $vu) === date('Y-m-d', $now) ? 'vue à ' . date('G', $vu) . "\u{A0}h " . date('i', $vu) : 'vue le ' . date('d/m', $vu);
            return ['texte' => $texte, 'retard' => false];
        }
        $recu = bxdInstant($d['recu'] ?? null) ?? $depuis;
        return ['texte' => 'reçue il y a ' . bxdDuree($recu === null ? 0 : $now - $recu), 'retard' => false];
    }
    if ($etape === 1) {
        return ['texte' => match ((string) ($d['statut'] ?? '')) { 'a_valider' => 'à valider', 'reprise' => 'à reprendre', default => '' }, 'retard' => false];
    }
    if ($etape === 2) {
        $j = bxdJourMois($d['contacte'] ?? null);
        return ['texte' => $j !== '' ? 'contactée le ' . $j : 'contactée', 'retard' => false];
    }
    if ($etape === 3) { return ['texte' => 'pas encore en ligne', 'retard' => false]; }
    if ($etape === 4) {
        $j = bxdJourMois($d['connecte'] ?? null) ?: bxdJourMois($d['traite'] ?? null);
        return ['texte' => $j !== '' ? 'depuis le ' . $j : 'en ligne', 'retard' => false];
    }
    return ['texte' => '', 'retard' => false];
}

/** La phrase de Troop sur ce qui attend ; '' si rien n'attend. Les deux plus anciennes sont nommées quand il y en a plusieurs. */
function bxdPhrase(array $aTraiter, int $now): string
{
    if ($aTraiter === []) { return ''; }
    $nom = static fn (array $d): string => (string) ($d['entreprise'] ?? '') !== '' ? (string) $d['entreprise'] : 'Une demande';
    $duree = static fn (array $d): string => bxdDuree($now - (bxdDepuis($d) ?? $now));
    usort($aTraiter, static fn (array $a, array $b): int => (bxdDepuis($a) ?? $now) <=> (bxdDepuis($b) ?? $now));
    if (count($aTraiter) === 1) { return $nom($aTraiter[0]) . ' attend depuis ' . $duree($aTraiter[0]) . "\u{A0}: un appel aujourd’hui."; }
    return count($aTraiter) . " demandes attendent\u{A0}: " . $nom($aTraiter[0]) . ' depuis ' . $duree($aTraiter[0]) . ', '
        . $nom($aTraiter[1]) . ' depuis ' . $duree($aTraiter[1]) . '.';
}

/** Une ligne de la liste : la ligne légère, avec son étape, sa sous-ligne et son retard (vrai ou faux). */
function bxdLigne(array $d, int $now): array
{
    $sous = bxdSous($d, $now);
    return ['retard' => $sous['retard'], 'etape' => bxdEtape($d), 'sous' => $sous] + array_diff_key($d, ['retard' => 1]);
}

/** Les lignes d'un groupe, les plus récentes d'abord ; à traiter : celles en retard d'abord. */
function bxdTrier(array $lignes, bool $retardsDabord = false): array
{
    usort($lignes, static function (array $a, array $b) use ($retardsDabord): int {
        if ($retardsDabord && $a['retard'] !== $b['retard']) { return $a['retard'] ? -1 : 1; }
        return [$b['recu'], $b['id']] <=> [$a['recu'], $a['id']];
    });
    return $lignes;
}

/** GET /dashboard/bureaux-demandes?shop= */
function bxdListe(): array
{
    $shop = bdvShop();
    if ($shop === '') { http_response_code(400); return ['error' => 'shop manquant']; }
    $t = time();
    $depuis = date('Y-m-d H:i:s', $t - 60 * 86400);
    $lignes = [];
    $erreurs = [];
    // MétaDonnée peut ne pas se lire : les demandes du questionnaire s'affichent quand même.
    try {
        mdTables();
        $reg = mdReglages();
        $mags = mdMagasins();
        // Les seules colonnes de la liste : jamais les coordonnées ni les réponses (comme tbxListe).
        $leads = Db::rows('SELECT id, shop_id, entreprise, cp, etat, motif, statut_erp, recu_le, envoye_le, vu_le, contacte_le, connecte_le, erp_id'
            . ' FROM mar_md_lead WHERE shop_id = ? AND recu_le >= ? ORDER BY recu_le DESC LIMIT 2000', [$shop, $depuis]);
        foreach ($leads as $l) { $lignes[] = tbxLead($l, $reg, $t, $mags); }
    } catch (Throwable $e) {
        error_log('[bureaux demandes] leads illisibles : ' . $e->getMessage());
        $erreurs[] = 'leads';
    }
    ensureBureauxDevTables();
    $demandes = Db::rows('SELECT id, shop_id, statut, cree_le, traite_le, ' . tbxChampSql('societe') . ', ' . tbxChampSql('bureau') . ', '
        . tbxChampSql('cp') . ' FROM panel_bureau_dev WHERE shop_id = ? AND cree_le >= ? ORDER BY cree_le DESC LIMIT 2000', [$shop, $depuis]);
    foreach ($demandes as $r) { $lignes[] = tbxDemande($r); }
    $groupes = ['a_traiter' => [], 'en_cours' => [], 'en_ligne' => []];
    foreach ($lignes as $d) {
        $g = bxdGroupe($d, $t);
        if ($g !== '') { $groupes[$g][] = bxdLigne($d, $t); }
    }
    $groupes['a_traiter'] = bxdTrier($groupes['a_traiter'], true);
    $groupes['en_cours'] = bxdTrier($groupes['en_cours']);
    $groupes['en_ligne'] = bxdTrier($groupes['en_ligne']);
    $retard = count(array_filter($groupes['a_traiter'], static fn (array $d): bool => $d['retard']));
    $r = ['shop' => $shop, 'lu' => date('Y-m-d H:i:s', $t),
        'comptes' => ['a_traiter' => count($groupes['a_traiter']), 'retard' => $retard, 'en_cours' => count($groupes['en_cours']), 'en_ligne' => count($groupes['en_ligne'])],
        'phrase' => bxdPhrase($groupes['a_traiter'], $t), 'groupes' => $groupes];
    if ($erreurs !== []) { $r['erreurs'] = $erreurs; }
    return $r;
}

/** GET /dashboard/bureaux-demandes/meta/{id}?shop= : un lead du magasin, avec ses coordonnées et ses réponses ; 404 sinon. */
function bxdLeadDetail(int $id): array
{
    $shop = bdvShop();
    if ($shop === '') { http_response_code(400); return ['error' => 'shop manquant']; }
    // MétaDonnée peut ne pas se lire : une réponse claire, sans rien de la panne.
    try {
        mdTables();
        $l = Db::row('SELECT id, shop_id FROM mar_md_lead WHERE id = ?', [$id]);
        // Un lead d'un autre magasin ou sans magasin répond comme un lead qui n'existe pas.
        if ($l === null || (string) ($l['shop_id'] ?? '') !== $shop) { http_response_code(404); return ['error' => 'introuvable']; }
        $r = tbxLeadDetail($id);
    } catch (Throwable $e) {
        error_log('[bureaux demandes] lead ' . $id . ' illisible : ' . $e->getMessage());
        http_response_code(503);
        return ['error' => 'Les demandes ne se lisent pas pour le moment.'];
    }
    if (!isset($r['lead'])) { return $r; }
    return ['lead' => $r['lead'] + ['reponses' => $r['reponses']]];
}

/** Les routes /dashboard/bureaux-demandes… ; null hors d'elles. */
function bxdRoute(string $method, string $path): ?array
{
    if ($path !== '/dashboard/bureaux-demandes' && !str_starts_with($path, '/dashboard/bureaux-demandes/')) { return null; }
    if ($method === 'GET' && $path === '/dashboard/bureaux-demandes') { return bxdListe(); }
    if ($method === 'GET' && preg_match('~^/dashboard/bureaux-demandes/meta/([0-9]{1,10})$~D', $path, $m)) { return bxdLeadDetail((int) $m[1]); }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
