#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des routes, sans en-têtes déjà partis

/**
 * Tests de « Vos demandes de bureaux » (panel/src/bureaux_demandes.php, 12/12/2026) : sans base, sans réseau.
 *
 *   php panel/bin/tests_bureaux_demandes.php
 *
 * Étape et groupe (les règles de Trooper), sous-ligne, phrase de Troop, et les deux routes : la lecture filtrée sur le
 * magasin, sans coordonnées ; le détail d'un lead d'un autre magasin, 404 ; MétaDonnée illisible, le questionnaire reste.
 * Les vrais modules sont chargés (metadonnee.php, bureaux_dev.php, trooper_bureaux.php) ; seuls sont doublés la base (Db),
 * les magasins (ep_stores), les réglages (setting) et le corps (body), comme shared/bin/tests_trooper_bureaux.php.
 */

$GLOBALS['rows'] = [];        // ce que rendent les Db::rows successifs (une file)
$GLOBALS['lectures'] = [];    // [sql, paramètres] de chaque Db::rows
$GLOBALS['row'] = null;       // le lead que rend Db::row (mar_md_lead)
$GLOBALS['form'] = null;
$GLOBALS['ecritures'] = [];
$GLOBALS['panne'] = false;    // les lectures de mar_md_lead échouent

final class Db
{
    public static function config(): array { return []; }
    public static function rows(string $q, array $p = []): array
    {
        $GLOBALS['lectures'][] = [$q, $p];
        if ($GLOBALS['panne'] && str_contains($q, 'mar_md_lead')) { throw new PDOException('table perdue'); }
        return array_shift($GLOBALS['rows']) ?? [];
    }
    public static function row(string $q, array $p = []): ?array
    {
        if (str_contains($q, 'FROM mar_md_form')) { return $GLOBALS['form']; }
        if (str_contains($q, 'FROM mar_md_lead')) { if ($GLOBALS['row'] === 'exception') { throw new PDOException('base perdue'); } return $GLOBALS['row']; }
        return null;
    }
    public static function exec(string $q, array $p = []): int
    {
        if (str_starts_with(ltrim($q), 'CREATE TABLE')) { return 0; }
        if (str_starts_with($q, 'INSERT INTO ceo_app_setting') && ($p[0] ?? '') === 'mdJeton') { return 0; }
        $GLOBALS['ecritures'][] = [$q, $p];
        return 1;
    }
}
function ep_stores(): array { return [['id' => 1, 'nom' => 'Gosselies'], ['id' => 2, 'nom' => 'Wavre']]; }
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return []; }

set_error_handler(static function (int $no, string $msg, string $f, int $ligne): bool { ok("avertissement PHP : $msg ($f:$ligne)", false); return true; });

require __DIR__ . '/../../marketing/src/metadonnee.php';
require __DIR__ . '/../src/bureaux_dev.php';
require __DIR__ . '/../../shared/src/trooper_bureaux.php';
require __DIR__ . '/../src/bureaux_demandes.php';

$reussis = 0; $echecs = 0;
function ok(string $quoi, bool $vrai): void
{
    global $reussis, $echecs;
    if ($vrai) { $reussis++; return; }
    $echecs++; fwrite(STDERR, "ÉCHEC : $quoi\n");
}

$NB = "\u{A0}";
$now = strtotime('2026-12-12 14:00:00');
$jour = static fn (int $j, string $h = '14:00:00'): string => date('Y-m-d', $now - $j * 86400) . ' ' . $h;
$reg = mdReglagesDefaut();
$mags = ['2' => ['nom' => 'Wavre']];
/** Un lead Meta léger (tbxLead) : par défaut envoyé au magasin 2, reçu il y a 30 min. */
$lead = static function (array $o = []) use ($reg, $now, $mags): array {
    $row = $o + ['id' => 1, 'shop_id' => '2', 'entreprise' => 'Lumen Consulting', 'cp' => '1300', 'etat' => 'envoye', 'motif' => null, 'statut_erp' => '',
        'recu_le' => date('Y-m-d H:i:s', $now - 1800), 'envoye_le' => date('Y-m-d H:i:s', $now - 1800), 'vu_le' => null, 'contacte_le' => null, 'connecte_le' => null, 'erp_id' => null];
    return tbxLead($row, $reg, $now, $mags);
};
$demande = static fn (string $statut, array $o = []): array => tbxDemande($o + ['id' => 7, 'shop_id' => '2', 'statut' => $statut, 'cree_le' => $GLOBALS['jour'](1),
    'traite_le' => null, 'd_societe' => 'Studio Pixelle', 'd_bureau' => null, 'd_cp' => '1310']);
$GLOBALS['jour'] = $jour;

// --- étapes -------------------------------------------------------------------------------------------------------
ok('étape meta : perdu = 0', bxdEtape($lead(['statut_erp' => 'perdu'])) === 0);
ok('étape meta : connecté = 4', bxdEtape($lead(['connecte_le' => $jour(2), 'statut_erp' => 'contacte'])) === 4);
ok('étape meta : bureau_cree = 3', bxdEtape($lead(['statut_erp' => 'bureau_cree'])) === 3);
ok('étape meta : contacté (date) = 2', bxdEtape($lead(['contacte_le' => $jour(1)])) === 2);
ok('étape meta : statut contacte = 2', bxdEtape($lead(['statut_erp' => 'contacte'])) === 2);
ok('étape meta : sinon 1', bxdEtape($lead()) === 1 && bxdEtape($lead(['statut_erp' => 'vu'])) === 1);
ok('étape questionnaire : rejoint 4, cree 3, refuse 0, sinon 1', bxdEtape($demande('rejoint')) === 4 && bxdEtape($demande('cree')) === 3
    && bxdEtape($demande('refuse')) === 0 && bxdEtape($demande('a_valider')) === 1 && bxdEtape($demande('hors_zone')) === 1);

// --- groupes ------------------------------------------------------------------------------------------------------
ok('groupe : lead à attribuer = rien', bxdGroupe($lead(['etat' => 'a_attribuer', 'shop_id' => null]), $now) === '');
ok('groupe : lead envoyé, étape 1 = à traiter', bxdGroupe($lead(), $now) === 'a_traiter');
ok('groupe : lead relié (a_envoyer), étape 1 = à traiter', bxdGroupe($lead(['etat' => 'a_envoyer', 'envoye_le' => null]), $now) === 'a_traiter');
ok('groupe : lead rejeté, étape 1 = rien', bxdGroupe($lead(['etat' => 'rejete']), $now) === '');
ok('groupe : étapes 2 et 3 = en cours', bxdGroupe($lead(['statut_erp' => 'contacte']), $now) === 'en_cours' && bxdGroupe($lead(['statut_erp' => 'bureau_cree']), $now) === 'en_cours');
ok('groupe : étape 0 = rien', bxdGroupe($lead(['statut_erp' => 'perdu']), $now) === '');
ok('groupe : en ligne il y a 10 jours = en ligne', bxdGroupe($lead(['connecte_le' => $jour(10)]), $now) === 'en_ligne');
ok('groupe : en ligne il y a 40 jours = rien', bxdGroupe($lead(['connecte_le' => $jour(40)]), $now) === '');
ok('groupe : questionnaire a_valider et reprise = à traiter', bxdGroupe($demande('a_valider'), $now) === 'a_traiter' && bxdGroupe($demande('reprise'), $now) === 'a_traiter');
ok('groupe : questionnaire hors zone = rien', bxdGroupe($demande('hors_zone'), $now) === '');
ok('groupe : questionnaire cree = en cours, refuse = rien', bxdGroupe($demande('cree'), $now) === 'en_cours' && bxdGroupe($demande('refuse'), $now) === '');
ok('groupe : questionnaire rejoint traité il y a 10 jours = en ligne, il y a 40 = rien',
    bxdGroupe($demande('rejoint', ['traite_le' => $jour(10)]), $now) === 'en_ligne' && bxdGroupe($demande('rejoint', ['traite_le' => $jour(40)]), $now) === '');

// --- sous-ligne ---------------------------------------------------------------------------------------------------
$en26h = $lead(['envoye_le' => date('Y-m-d H:i:s', $now - 26 * 3600), 'recu_le' => date('Y-m-d H:i:s', $now - 27 * 3600)]);
ok('sous : échéance passée, 26 h', bxdSous($en26h, $now) === ['texte' => "pas vue depuis 26{$NB}h", 'retard' => true]);
ok('sous : reçue il y a 30 min', bxdSous($lead(), $now) === ['texte' => "reçue il y a 30{$NB}min", 'retard' => false]);
$r3 = $lead(['recu_le' => date('Y-m-d H:i:s', $now - 3 * 3600), 'envoye_le' => date('Y-m-d H:i:s', $now - 3600)]);
ok('sous : reçue il y a, depuis la réception et non l\'envoi', bxdSous($r3, $now) === ['texte' => "reçue il y a 3{$NB}h", 'retard' => false]);
ok('sous : vue aujourd\'hui à 10 h 05', bxdSous($lead(['vu_le' => '2026-12-12 10:05:00', 'statut_erp' => 'vu', 'envoye_le' => '2026-12-12 09:30:00']), $now)
    === ['texte' => "vue à 10{$NB}h 05", 'retard' => false]);
ok('sous : vue un autre jour', bxdSous($lead(['vu_le' => '2026-12-11 16:00:00', 'statut_erp' => 'vu', 'envoye_le' => '2026-12-11 15:00:00']), $now)['texte'] === 'vue le 11/12');
ok('sous : depuis 3 jours, la durée est en jours', bxdDuree(3 * 86400 + 5) === "3{$NB}j" && bxdDuree(47 * 3600 + 59) === "47{$NB}h" && bxdDuree(59 * 60) === "59{$NB}min");
ok('sous : questionnaire à valider, à reprendre', bxdSous($demande('a_valider'), $now)['texte'] === 'à valider' && bxdSous($demande('reprise'), $now)['texte'] === 'à reprendre');
ok('sous : contactée le', bxdSous($lead(['contacte_le' => '2026-12-10 11:00:00']), $now)['texte'] === 'contactée le 10/12');
ok('sous : pas encore en ligne', bxdSous($lead(['statut_erp' => 'bureau_cree']), $now)['texte'] === 'pas encore en ligne');
ok('sous : depuis le 28/11 (connecté)', bxdSous($lead(['connecte_le' => '2026-11-28 09:00:00']), $now)['texte'] === 'depuis le 28/11');
ok('sous : depuis le (traité) pour le questionnaire', bxdSous($demande('rejoint', ['traite_le' => '2026-12-01 09:00:00']), $now)['texte'] === 'depuis le 01/12');

// --- phrase -------------------------------------------------------------------------------------------------------
ok('phrase : rien n\'attend', bxdPhrase([], $now) === '');
$a26 = $lead(['entreprise' => 'Lumen Consulting', 'recu_le' => date('Y-m-d H:i:s', $now - 26 * 3600), 'envoye_le' => date('Y-m-d H:i:s', $now - 26 * 3600)]);
ok('phrase : une demande', bxdPhrase([$a26], $now) === "Lumen Consulting attend depuis 26{$NB}h{$NB}: un appel aujourd’hui.");
$b40 = $lead(['id' => 2, 'entreprise' => 'B', 'envoye_le' => date('Y-m-d H:i:s', $now - 40 * 60)]);
$a = $lead(['id' => 3, 'entreprise' => 'A', 'envoye_le' => date('Y-m-d H:i:s', $now - 26 * 3600)]);
ok('phrase : deux demandes, la plus ancienne d\'abord', bxdPhrase([$b40, $a], $now) === "2 demandes attendent{$NB}: A depuis 26{$NB}h, B depuis 40{$NB}min.");
$c = $lead(['id' => 4, 'entreprise' => 'C', 'envoye_le' => date('Y-m-d H:i:s', $now - 5 * 60)]);
ok('phrase : trois demandes, les deux plus anciennes nommées', bxdPhrase([$c, $b40, $a], $now) === "3 demandes attendent{$NB}: A depuis 26{$NB}h, B depuis 40{$NB}min.");
ok('phrase : une demande sans nom', str_starts_with(bxdPhrase([$lead(['entreprise' => ''])], $now), 'Une demande attend'));

// --- la liste -----------------------------------------------------------------------------------------------------
$_GET = [];
ok('liste : sans shop, 400', (bxdRoute('GET', '/dashboard/bureaux-demandes')['error'] ?? '') === 'shop manquant' && http_response_code() === 400);
http_response_code(200);
$_GET['shop'] = '2';
$ligne = static fn (array $o = []): array => $o + ['id' => 1, 'shop_id' => '2', 'entreprise' => 'Lumen Consulting', 'cp' => '1300', 'etat' => 'envoye', 'motif' => null, 'statut_erp' => '',
    'recu_le' => date('Y-m-d H:i:s', time() - 26 * 3600), 'envoye_le' => date('Y-m-d H:i:s', time() - 26 * 3600), 'vu_le' => null, 'contacte_le' => null, 'connecte_le' => null, 'erp_id' => 'L1'];
$dl = ['id' => 7, 'shop_id' => '2', 'statut' => 'a_valider', 'cree_le' => date('Y-m-d H:i:s', time() - 3600), 'traite_le' => null, 'd_societe' => 'Studio Pixelle', 'd_bureau' => null, 'd_cp' => '1310'];
$GLOBALS['rows'] = [[$ligne(['id' => 1]), $ligne(['id' => 2, 'entreprise' => 'Récent', 'recu_le' => date('Y-m-d H:i:s', time() - 600), 'envoye_le' => date('Y-m-d H:i:s', time() - 600)]),
    $ligne(['id' => 3, 'statut_erp' => 'contacte', 'contacte_le' => date('Y-m-d H:i:s', time() - 86400)]), $ligne(['id' => 4, 'connecte_le' => date('Y-m-d H:i:s', time() - 5 * 86400)])], [$dl]];
$GLOBALS['lectures'] = [];
$r = bxdRoute('GET', '/dashboard/bureaux-demandes');
ok('liste : les clés', array_keys($r) === ['shop', 'lu', 'comptes', 'phrase', 'groupes'] && array_keys($r['groupes']) === ['a_traiter', 'en_cours', 'en_ligne']);
ok('liste : comptes', $r['comptes'] === ['a_traiter' => 3, 'retard' => 1, 'en_cours' => 1, 'en_ligne' => 1]);
ok('liste : à traiter, le lead en retard d\'abord, puis le plus récent', array_column($r['groupes']['a_traiter'], 'id') === [1, 2, 7]);
$l0 = $r['groupes']['a_traiter'][0];
ok('liste : la ligne porte etape, sous, retard bool, lien', $l0['etape'] === 1 && $l0['retard'] === true && $l0['sous']['retard'] === true && str_starts_with($l0['sous']['texte'], 'pas vue depuis')
    && array_key_exists('lien', $l0) && is_bool($l0['retard']));
ok('liste : phrase de Troop', str_contains($r['phrase'], '3 demandes attendent'));
ok('liste : deux lectures filtrées sur shop_id = ?, 60 jours', count($GLOBALS['lectures']) === 2
    && str_contains($GLOBALS['lectures'][0][0], 'FROM mar_md_lead WHERE shop_id = ? AND recu_le >= ?') && str_contains($GLOBALS['lectures'][1][0], 'FROM panel_bureau_dev WHERE shop_id = ? AND cree_le >= ?')
    && $GLOBALS['lectures'][0][1][0] === '2' && $GLOBALS['lectures'][1][1][0] === '2' && abs(time() - 60 * 86400 - strtotime($GLOBALS['lectures'][0][1][1])) <= 5);
ok('liste : aucune colonne de coordonnées', !preg_match('/\b(contact|email|telephone|reponses_json|payload_json)\b|\*/', $GLOBALS['lectures'][0][0] . $GLOBALS['lectures'][1][0])
    && !str_contains(str_replace(['JSON_VALID(donnees)', 'JSON_EXTRACT(donnees, '], '', $GLOBALS['lectures'][1][0]), 'donnees'));
ok('liste : rien d\'écrit', $GLOBALS['ecritures'] === []);
ok('liste : sans erreur, pas de clé erreurs', !array_key_exists('erreurs', $r));

// MétaDonnée illisible : le questionnaire reste.
$GLOBALS['panne'] = true; $GLOBALS['rows'] = [[$dl]];
$r = bxdRoute('GET', '/dashboard/bureaux-demandes');
ok('liste : leads illisibles, erreurs [leads] et le questionnaire reste', ($r['erreurs'] ?? null) === ['leads'] && $r['comptes']['a_traiter'] === 1 && $r['groupes']['a_traiter'][0]['source'] === 'questionnaire');
$GLOBALS['panne'] = false;
$GLOBALS['rows'] = [[], []];
ok('liste vide : rien, phrase vide', bxdRoute('GET', '/dashboard/bureaux-demandes')['phrase'] === '');

// --- le détail d'un lead ------------------------------------------------------------------------------------------
$GLOBALS['row'] = $ligne(['id' => 9, 'shop_id' => '1', 'contact' => 'Dr Wauters', 'email' => 'c@x.be', 'telephone' => '+32470123456', 'reponses_json' => '[]']);
$r = bxdRoute('GET', '/dashboard/bureaux-demandes/meta/9');
ok('détail : un lead d\'un autre magasin, 404, rien de lui', http_response_code() === 404 && ($r['error'] ?? '') === 'introuvable' && !str_contains(json_encode($r), 'Wauters'));
http_response_code(200);
$GLOBALS['row'] = null;
$inconnu = bxdRoute('GET', '/dashboard/bureaux-demandes/meta/9');
ok('détail : un lead inconnu répond pareil', http_response_code() === 404 && $inconnu === $r);
http_response_code(200);
$GLOBALS['row'] = $ligne(['id' => 9, 'shop_id' => null, 'etat' => 'a_attribuer', 'contact' => 'Dr Wauters']);
bxdRoute('GET', '/dashboard/bureaux-demandes/meta/9');
ok('détail : un lead sans magasin, 404', http_response_code() === 404);
http_response_code(200);
$GLOBALS['row'] = $ligne(['id' => 9, 'shop_id' => '2', 'contact' => 'Dr Wauters', 'email' => 'c@x.be', 'telephone' => '+32470123456',
    'reponses_json' => json_encode([['label' => 'Combien de personnes ?', 'valeur' => '12']])]);
$r = bxdRoute('GET', '/dashboard/bureaux-demandes/meta/9');
ok('détail : un lead du magasin, ses coordonnées, ses réponses, son lien', http_response_code() === 200 && ($r['lead']['contact'] ?? '') === 'Dr Wauters' && ($r['lead']['email'] ?? '') === 'c@x.be'
    && ($r['lead']['reponses'][0]['reponse'] ?? '') === '12' && array_key_exists('lien', $r['lead']) && !array_key_exists('reponses', $r));
$GLOBALS['panne'] = true; $GLOBALS['row'] = 'exception';
$r = bxdRoute('GET', '/dashboard/bureaux-demandes/meta/9');
ok('détail : MétaDonnée illisible, 503 sans coordonnées', http_response_code() === 503 && ($r['error'] ?? '') === 'Les demandes ne se lisent pas pour le moment.' && !str_contains(json_encode($r), 'Wauters'));
http_response_code(200); $GLOBALS['panne'] = false;
unset($_GET['shop']);
bxdRoute('GET', '/dashboard/bureaux-demandes/meta/9');
ok('détail : sans shop, 400', http_response_code() === 400);
http_response_code(200);
ok('route inconnue : 404', (bxdRoute('GET', '/dashboard/bureaux-demandes/x')['error'] ?? '') === 'route inconnue' && http_response_code() === 404 && bxdRoute('GET', '/dashboard/autre') === null);

ob_end_clean();
echo "$reussis réussis, $echecs échecs\n";
exit($echecs > 0 ? 1 : 0);
