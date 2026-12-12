#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests des routes Bureaux de Trooper (shared/src/trooper_bureaux.php, 12/12/2026, lot 1 des bureaux) : sans base, sans
 * réseau.
 *
 *   php shared/bin/tests_trooper_bureaux.php
 *
 * La liste légère (ni contact, ni e-mail, ni téléphone, ni lien « capacité », rien de créé : aucune ligne écrite, aucun
 * questionnaire ouvert, aucun appel à TF Buddy), le détail d'un lead et d'une demande (404 sinon), et relier un lead
 * « à attribuer » (corps exactement {shopId}, magasin connu, 409 « deja_relie » s'il ne l'est plus, 200 sinon).
 *
 * Les vrais modules sont chargés : marketing/src/metadonnee.php (et ce qu'il charge : crm/meta_graph.php, erp_cles.php)
 * et panel/src/bureaux_dev.php. Seuls sont doublés la base (Db), les magasins (ep_stores, lue par mdMagasins), les
 * réglages (setting) et le corps (body). Les fonctions réseau du panel (TF Buddy) ne sont PAS chargées : une route qui
 * les appellerait arrêterait ce test (« Call to undefined function »).
 */

// --- doublures : base, magasins, réglages, corps -----------------------------------------------------------------
$GLOBALS['rows'] = [];        // ce que rendent les Db::rows successifs (une file)
$GLOBALS['lectures'] = [];    // [sql, paramètres] de chaque Db::rows
$GLOBALS['row'] = null;       // le lead que rend Db::row (mar_md_lead)
$GLOBALS['form'] = null;      // le formulaire (mar_md_form)
$GLOBALS['demande'] = null;   // la demande (panel_bureau_dev)
$GLOBALS['ecritures'] = [];   // chaque écriture (hors CREATE TABLE et hors le jeton d'horloge de mdTables, voir exec)
$GLOBALS['corps'] = [];
$GLOBALS['reglages'] = [];
$GLOBALS['lues'] = [];        // [sql, paramètres] de chaque Db::row
$GLOBALS['leads'] = [];       // une file de leads pour les Db::row successifs de mar_md_lead (vide : $GLOBALS['row'])
$GLOBALS['prise'] = null;     // le nombre de lignes de la prise du lead (null : 1 si le lead est encore « à attribuer »)
$GLOBALS['prises'] = [];      // [sql, paramètres, lignes] de chaque prise

final class Db
{
    public static function config(): array { return []; }
    public static function rows(string $q, array $p = []): array
    {
        $GLOBALS['lectures'][] = [$q, $p];
        return array_shift($GLOBALS['rows']) ?? [];
    }
    public static function row(string $q, array $p = []): ?array
    {
        $GLOBALS['lues'][] = [$q, $p];
        if (str_contains($q, 'FROM mar_md_form')) { return $GLOBALS['form']; }
        if (str_contains($q, 'FROM panel_bureau_dev')) { return $GLOBALS['demande']; }
        if (str_contains($q, 'FROM mar_md_lead')) {
            $x = $GLOBALS['leads'] ? array_shift($GLOBALS['leads']) : $GLOBALS['row'];
            if ($x === 'exception') { throw new PDOException('base perdue'); }   // une panne après la prise
            return $x;
        }
        return null;
    }
    public static function exec(string $q, array $p = []): int
    {
        if (str_starts_with(ltrim($q), 'CREATE TABLE')) { return 0; }
        // mdTables() range, une fois, le jeton de l'horloge de MétaDonnée s'il manque (ON DUPLICATE KEY UPDATE value =
        // value : rien ne change s'il existe). Permis par le plan (« mdTables seulement ») : ni lead, ni demande.
        if (str_starts_with($q, 'INSERT INTO ceo_app_setting') && ($p[0] ?? '') === 'mdJeton') { return 0; }
        // La prise du lead (UPDATE … WHERE id = ? AND etat = 'a_attribuer') : comme MySQL, 0 ligne si le lead ne l'est plus,
        // et rien d'écrit alors.
        if (str_contains($q, "AND etat = 'a_attribuer'")) {
            $n = $GLOBALS['prise'] ?? ((($GLOBALS['row']['etat'] ?? '') === 'a_attribuer') ? 1 : 0);
            $GLOBALS['prises'][] = [$q, $p, $n];
            if ($n > 0) { $GLOBALS['ecritures'][] = [$q, $p]; }
            return $n;
        }
        $GLOBALS['ecritures'][] = [$q, $p];
        return 1;
    }
}
function ep_stores(): array { return [['id' => 1, 'nom' => 'Gosselies'], ['id' => 2, 'nom' => 'Wavre']]; }
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['reglages'][$k] ?? $d; }
function body(): array { return $GLOBALS['corps']; }

// Un avertissement de PHP (« Array to string conversion »…) est un échec.
set_error_handler(static function (int $no, string $msg, string $f, int $ligne): bool { ok("avertissement PHP : $msg ($f:$ligne)", false); return true; });

require __DIR__ . '/../../marketing/src/metadonnee.php';   // charge aussi crm/meta_graph.php et shared/src/erp_cles.php
require __DIR__ . '/../../panel/src/bureaux_dev.php';
require __DIR__ . '/../src/trooper_bureaux.php';

/** Les réglages par défaut de MétaDonnée (relanceH, escaladeH, lienLead…). */
function mdReglagesDefautPourTest(): array { return mdReglagesDefaut(); }

$reussis = 0; $echecs = 0;
function ok(string $quoi, bool $vrai): void
{
    global $reussis, $echecs;
    if ($vrai) { $reussis++; return; }
    $echecs++; fwrite(STDERR, "ÉCHEC : $quoi\n");
}

// --- le brief -----------------------------------------------------------------------------------------------------
$reg = ['erp' => ['lienLead' => 'https://erp.exemple/leads/{erp_id}'], 'sms' => ['relanceH' => 4]] + mdReglagesDefautPourTest();
$l = ['id' => 9, 'shop_id' => null, 'entreprise' => 'Clinique Saint-Roch', 'contact' => 'Dr Wauters', 'email' => 'c@x.be', 'telephone' => '+32470', 'cp' => '1410',
      'etat' => 'a_attribuer', 'motif' => 'aucun magasin pour le code postal 1410', 'statut_erp' => '', 'recu_le' => '2026-12-11 16:40:00', 'envoye_le' => null,
      'vu_le' => null, 'contacte_le' => null, 'connecte_le' => null, 'erp_id' => null];
$v = tbxLead($l, $reg, strtotime('2026-12-12 14:00'), []);
ok('lead léger : ni contact, ni e-mail, ni téléphone', !array_intersect(array_keys($v), ['contact', 'email', 'telephone', 'adresse']));
ok('lead léger : motif du cockpit', $v['motif'] === 'aucun magasin pour le code postal 1410' && $v['source'] === 'meta' && $v['shopId'] === null);
$d = tbxDemande(['id' => 3, 'shop_id' => '2', 'statut' => 'a_valider', 'cree_le' => '2026-12-12 09:02:00', 'traite_le' => null,
                 'donnees' => json_encode(['societe' => 'Studio Pixelle', 'email' => 'p@x.be', 'tel' => '0470', 'cp' => '1310', 'prenom' => 'Lou'])]);
ok('demande légère', $d === ['source' => 'questionnaire', 'id' => 3, 'shopId' => '2', 'entreprise' => 'Studio Pixelle', 'cp' => '1310', 'statut' => 'a_valider', 'recu' => '2026-12-12 09:02:00', 'traite' => null]);
ok('demande aux données illisibles : société vide', tbxDemande(['id' => 4, 'shop_id' => '2', 'statut' => 'cree', 'cree_le' => '2026-12-01 10:00:00', 'traite_le' => null, 'donnees' => '{'])['entreprise'] === '');
$GLOBALS['rows'] = [/* mar_md_lead */ [$l], /* panel_bureau_dev */ []];
$r = tbxRoute('GET', '/trooper/bureaux');
ok('liste : jours 60 par défaut, rien de « jeton= »', $r['jours'] === 60 && !str_contains(json_encode($r), 'jeton='));
ok('liste : aucun INSERT ni appel à TF Buddy', $GLOBALS['ecritures'] === []);
// PUT
$GLOBALS['corps'] = ['shopId' => '2', 'envoyer' => true];
ok('PUT : une autre clé que shopId, 422', (tbxRoute('PUT', '/trooper/bureaux/meta/9')['error'] ?? '') === 'corps');
foreach ([['shopId' => ''], ['shopId' => 2], ['shopId' => '999']] as $c) { $GLOBALS['corps'] = $c; ok('PUT : magasin inconnu, 422 ' . json_encode($c), (tbxRoute('PUT', '/trooper/bureaux/meta/9')['error'] ?? '') === 'magasin inconnu'); }
$GLOBALS['row'] = ['etat' => 'envoye', 'shop_id' => '1'] + $l;
$GLOBALS['corps'] = ['shopId' => '2'];
$r = tbxRoute('PUT', '/trooper/bureaux/meta/9');
ok('PUT : déjà relié, 409 et le magasin qui l\'a', ($r['error'] ?? '') === 'deja_relie' && http_response_code() === 409);
ok('PUT : rien écrit', $GLOBALS['ecritures'] === []);

// --- en plus du brief : la forme d'un lead ------------------------------------------------------------------------
$t = strtotime('2026-12-12 14:00');
$mags = mdMagasins();
ok('lead léger : les clés du contrat, dans l\'ordre', array_keys($v) === ['source', 'id', 'shopId', 'magasin', 'entreprise', 'cp', 'etat', 'motif', 'statut', 'recu',
    'envoye', 'vu', 'contacte', 'connecte', 'retard', 'lien']);
ok('lead léger : id entier, dates nulles, pas de lien', $v['id'] === 9 && $v['recu'] === '2026-12-11 16:40:00' && $v['envoye'] === null && $v['retard'] === null && $v['lien'] === null);
$env = ['etat' => 'envoye', 'shop_id' => '2', 'motif' => 'vieux motif', 'statut_erp' => 'nouveau', 'envoye_le' => '2026-12-12 08:16:00', 'erp_id' => 'L/42'] + $l;
$ve = tbxLead($env, $reg, $t, $mags);
ok('lead envoyé : magasin du cockpit, shopId en chaîne', $ve['shopId'] === '2' && $ve['magasin'] === 'Wavre');
ok('lead envoyé : motif vide hors « à attribuer »', $ve['motif'] === '');
ok('lead envoyé : lien vers l\'ERP', $ve['lien'] === 'https://erp.exemple/leads/L%2F42');
ok('lead pas vu : retard = l\'échéance (envoyé + relanceH)', $ve['retard'] === '2026-12-12 12:16:00');
ok('lead vu : retard = envoyé + escaladeH', tbxLead(['statut_erp' => 'vu'] + $env, $reg, $t, $mags)['retard'] === '2026-12-13 08:16:00');
$regBas = ['sms' => ['relanceH' => 6, 'escaladeH' => 3] + mdReglagesDefaut()['sms']] + mdReglagesDefaut();
ok('lead pas vu, escaladeH < relanceH : le premier des deux seuils', tbxLead($env, $regBas, $t, $mags)['retard'] === '2026-12-12 11:16:00');
// Le retard de Trooper (échéance passée) et celui du cockpit (mdRetard) disent la même chose, à toute heure.
$pareil = true;
foreach ([[2, 24], [4, 24], [6, 3], [5, 5], [0, 1]] as [$rh, $eh]) {
    $rg = ['sms' => ['relanceH' => $rh, 'escaladeH' => $eh] + mdReglagesDefaut()['sms']] + mdReglagesDefaut();
    foreach (['', 'nouveau', 'vu', 'contacte', 'bureau_cree', 'perdu'] as $st) {
        $ld = ['statut_erp' => $st] + $env;
        $ech = tbxLead($ld, $rg, $t, $mags)['retard'];
        for ($min = 0; $min <= 30 * 60; $min += 7) {
            $now = strtotime('2026-12-12 08:16:00') + $min * 60;
            if ((mdRetard($ld, $rg, $now) !== null) !== ($ech !== null && strtotime($ech) < $now)) { $pareil = false; }
        }
    }
}
ok('retard : l\'échéance de Trooper suit mdRetard (seuils, statuts, heures)', $pareil);
ok('lead contacté : pas de retard', tbxLead(['statut_erp' => 'contacte'] + $env, $reg, $t, $mags)['retard'] === null);
ok('lead d\'un magasin inconnu du cockpit : son numéro', tbxLead(['shop_id' => '77'] + $env, $reg, $t, $mags)['magasin'] === '77');
ok('lead sans entreprise ni cp : chaînes vides', ($x = tbxLead(['entreprise' => null, 'cp' => null, 'statut_erp' => null] + $l, $reg, $t, $mags))['entreprise'] === '' && $x['cp'] === '' && $x['statut'] === '');

// --- la forme d'une demande ---------------------------------------------------------------------------------------
ok('demande : le bureau si pas de société', tbxDemande(['id' => 5, 'shop_id' => 1, 'statut' => 'cree', 'cree_le' => '2026-12-01 10:00:00', 'traite_le' => '2026-12-02 11:00:00',
    'donnees' => json_encode(['bureau' => 'Siège Nord'])])['entreprise'] === 'Siège Nord');
$d5 = tbxDemande(['id' => '5', 'shop_id' => 1, 'statut' => 'cree', 'cree_le' => '2026-12-01 10:00:00', 'traite_le' => '2026-12-02 11:00:00', 'donnees' => '5']);
ok('demande aux données scalaires : société vide, id entier, shopId chaîne, traite', $d5['entreprise'] === '' && $d5['id'] === 5 && $d5['shopId'] === '1' && $d5['traite'] === '2026-12-02 11:00:00');
ok('demande aux données vides : société vide', tbxDemande(['id' => 6, 'shop_id' => '2', 'statut' => 'a_valider', 'cree_le' => '2026-12-01 10:00:00', 'traite_le' => null, 'donnees' => ''])['entreprise'] === '');

// --- la liste -----------------------------------------------------------------------------------------------------
$GLOBALS['ecritures'] = []; $GLOBALS['lectures'] = [];
$dem = ['id' => 3, 'shop_id' => '2', 'source' => 'questionnaire', 'statut' => 'a_valider', 'cree_le' => '2026-12-12 09:02:00', 'traite_le' => null,
        'donnees' => json_encode(['societe' => 'Studio Pixelle', 'prenom' => 'Lou', 'nom' => 'Martin', 'email' => 'p@x.be', 'tel' => '+32470111222', 'adresse' => 'Rue Haute 1', 'logo' => 'data:image/png;base64,AAAA'])];
// Ce que MySQL rend à la liste (tbxChampSql) : la société, le bureau et le code postal ; NULL pour des données illisibles.
$demListe = ['id' => 3, 'shop_id' => '2', 'statut' => 'a_valider', 'cree_le' => '2026-12-12 09:02:00', 'traite_le' => null, 'd_societe' => 'Studio Pixelle', 'd_bureau' => 'Studio Pixelle', 'd_cp' => '1310'];
$demIllisible = ['id' => 4, 'shop_id' => '1', 'statut' => 'cree', 'cree_le' => '2026-12-11 09:02:00', 'traite_le' => '2026-12-11 10:00:00', 'd_societe' => null, 'd_bureau' => null, 'd_cp' => null];
$GLOBALS['rows'] = [[$l, $env], [$demListe, $demIllisible]];
$r = tbxRoute('GET', '/trooper/bureaux');
$j = json_encode($r, JSON_UNESCAPED_UNICODE);
ok('liste : les quatre clés', array_keys($r) === ['lu', 'jours', 'leads', 'demandes']);
ok('liste : lu en « AAAA-MM-JJ HH:MM:SS »', preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $r['lu']) === 1);
ok('liste : leads et demandes, des listes', array_is_list($r['leads']) && array_is_list($r['demandes']) && count($r['leads']) === 2 && count($r['demandes']) === 2);
ok('liste : la demande légère, des champs extraits', $r['demandes'][0] === ['source' => 'questionnaire', 'id' => 3, 'shopId' => '2', 'entreprise' => 'Studio Pixelle', 'cp' => '1310',
    'statut' => 'a_valider', 'recu' => '2026-12-12 09:02:00', 'traite' => null]);
ok('liste : données illisibles (NULL de MySQL), société vide', $r['demandes'][1]['entreprise'] === '' && $r['demandes'][1]['cp'] === '' && $r['demandes'][1]['traite'] === '2026-12-11 10:00:00');
$sqlDem = $GLOBALS['lectures'][1][0];
ok('liste : `donnees` jamais lue entière, seulement sous JSON_VALID et JSON_EXTRACT',
    !str_contains(str_replace(['JSON_VALID(donnees)', 'JSON_EXTRACT(donnees, '], '', $sqlDem), 'donnees') && substr_count($sqlDem, 'JSON_VALID(donnees)') === 3);
ok('liste : société, bureau et code postal extraits sous d_*', str_contains($sqlDem, "'$.societe')") && str_contains($sqlDem, 'AS d_societe') && str_contains($sqlDem, 'AS d_bureau') && str_contains($sqlDem, 'AS d_cp'));
ok('liste : ni nom de contact, ni e-mail, ni téléphone, ni adresse, ni logo', !preg_match('/Wauters|c@x\.be|\+32470|p@x\.be|Martin|Lou|Rue Haute|base64/', $j));
ok('liste : sources', $r['leads'][0]['source'] === 'meta' && $r['demandes'][0]['source'] === 'questionnaire');
ok('liste : rien écrit', $GLOBALS['ecritures'] === []);
ok('liste : deux lectures, leads puis demandes, toutes boutiques', count($GLOBALS['lectures']) === 2 && str_contains($GLOBALS['lectures'][0][0], 'FROM mar_md_lead WHERE recu_le >= ?')
    && str_contains($GLOBALS['lectures'][1][0], 'FROM panel_bureau_dev WHERE cree_le >= ?') && !str_contains($GLOBALS['lectures'][0][0] . $GLOBALS['lectures'][1][0], 'shop_id = ?'));
ok('liste : la lecture des leads ne prend pas les coordonnées', !preg_match('/\b(contact|email|telephone|reponses_json|payload_json)\b|\*/', $GLOBALS['lectures'][0][0]));
ok('liste : au plus 2000 de chaque', str_contains($GLOBALS['lectures'][0][0], 'LIMIT 2000') && str_contains($GLOBALS['lectures'][1][0], 'LIMIT 2000'));
$depuis = strtotime((string) $GLOBALS['lectures'][0][1][0]);
ok('liste : depuis 60 jours', abs(time() - 60 * 86400 - $depuis) <= 5 && $GLOBALS['lectures'][1][1][0] === $GLOBALS['lectures'][0][1][0]);
$GLOBALS['rows'] = [[], []];
$r = tbxRoute('GET', '/trooper/bureaux');
ok('liste vide : deux listes JSON', json_encode([$r['leads'], $r['demandes']]) === '[[],[]]');
foreach (['500' => 90, '0' => 1, '7' => 7, 'abc' => 60, '' => 60, '-3' => 60] as $q => $attendu) {
    $_GET['jours'] = (string) $q; $GLOBALS['rows'] = [[], []];
    ok("liste : jours=$q → $attendu", tbxRoute('GET', '/trooper/bureaux')['jours'] === $attendu);
}
$_GET['jours'] = ['x']; $GLOBALS['rows'] = [[], []];
ok('liste : jours[]=x → 60, sans avertissement', tbxRoute('GET', '/trooper/bureaux')['jours'] === 60);
unset($_GET['jours']);

// --- le détail d'un lead ------------------------------------------------------------------------------------------
$GLOBALS['ecritures'] = [];
$GLOBALS['row'] = ['telephone' => '+32476123456'] + $env + ['form_id' => 'F1', 'campagne' => 'Bureaux, hiver', 'annonce' => 'Annonce A', 'sms_le' => '2026-12-12 08:17:00', 'sms_relances' => '1',
    'reponses_json' => json_encode([['key' => 'n', 'label' => 'Combien de personnes ?', 'valeur' => '12'], ['key' => 'consentement', 'label' => 'Case de consentement', 'valeur' => 'oui'], 'x'])];
$GLOBALS['form'] = ['form_id' => 'F1', 'nom' => 'Lunch au bureau, FR'];
http_response_code(200);
$r = tbxRoute('GET', '/trooper/bureaux/meta/9');
ok('détail lead : lead et réponses', array_keys($r) === ['lead', 'reponses'] && $r['lead']['id'] === 9 && $r['lead']['source'] === 'meta');
ok('détail lead : les coordonnées', $r['lead']['contact'] === 'Dr Wauters' && $r['lead']['email'] === 'c@x.be' && $r['lead']['telephone'] === '0476 12 34 56');
ok('détail lead : formulaire, campagne, annonce, SMS', $r['lead']['form'] === 'Lunch au bureau, FR' && $r['lead']['campagne'] === 'Bureaux, hiver' && $r['lead']['annonce'] === 'Annonce A'
    && $r['lead']['sms'] === '2026-12-12 08:17:00' && $r['lead']['smsRelances'] === 1);
ok('détail lead : réponses {question, reponse}', $r['reponses'] === [['question' => 'Combien de personnes ?', 'reponse' => '12'], ['question' => 'Case de consentement', 'reponse' => 'oui']]);
ok('détail lead : rien écrit', $GLOBALS['ecritures'] === [] && http_response_code() === 200);
$GLOBALS['row'] = null;
$r = tbxRoute('GET', '/trooper/bureaux/meta/404');
ok('détail lead : 404 introuvable', $r === ['error' => 'introuvable'] && http_response_code() === 404);

// --- le détail d'une demande --------------------------------------------------------------------------------------
http_response_code(200);
$GLOBALS['lues'] = [];
$GLOBALS['demande'] = $dem;
$GLOBALS['demande']['donnees'] = json_encode(['societe' => 'Studio Pixelle', 'prenom' => 'Lou', 'nom' => 'Martin', 'fonction' => 'Office manager', 'email' => 'p@x.be',
    'tel' => '+32470111222', 'adresse' => 'Rue Haute 1', 'cp' => '1310', 'ville' => 'La Hulpe', 'personnes' => 18, 'jours' => [1, 3, 5], 'remarque' => 'Végétarien',
    'logo' => 'data:image/png;base64,AAAA']);
$r = tbxRoute('GET', '/trooper/bureaux/questionnaire/3');
$x = $r['demande'] ?? [];
ok('détail demande : la demande légère d\'abord', array_slice($x, 0, 8, true) === ['source' => 'questionnaire', 'id' => 3, 'shopId' => '2', 'entreprise' => 'Studio Pixelle', 'cp' => '1310',
    'statut' => 'a_valider', 'recu' => '2026-12-12 09:02:00', 'traite' => null]);
ok('détail demande : ses coordonnées', $x['personne'] === 'Lou Martin' && $x['fonction'] === 'Office manager' && $x['email'] === 'p@x.be' && $x['tel'] === '+32470111222'
    && $x['adresse'] === 'Rue Haute 1' && $x['ville'] === 'La Hulpe' && $x['personnes'] === 18 && $x['remarque'] === 'Végétarien');
ok('détail demande : les jours en toutes lettres', $x['jours'] === ['lundi', 'mercredi', 'vendredi']);
ok('détail demande : ni logo ni données brutes', !str_contains(json_encode($r), 'base64') && !isset($x['d']) && !isset($x['donnees']));
$GLOBALS['demande']['donnees'] = '{';
$x = tbxRoute('GET', '/trooper/bureaux/questionnaire/3')['demande'] ?? [];
ok('détail demande illisible : champs vides, sans erreur', $x['entreprise'] === '' && $x['personne'] === '' && $x['personnes'] === 0 && $x['jours'] === []);
ok('détail demande : lue par son seul id (toutes boutiques)', ($GLOBALS['lues'][0][1] ?? null) === [3] && !str_contains($GLOBALS['lues'][0][0], 'shop_id'));
$GLOBALS['demande'] = null;
$r = tbxRoute('GET', '/trooper/bureaux/questionnaire/8');
ok('détail demande : 404 introuvable', $r === ['error' => 'introuvable'] && http_response_code() === 404);
ok('détail demande : rien écrit (aucun questionnaire ouvert)', $GLOBALS['ecritures'] === []);

// --- relier -------------------------------------------------------------------------------------------------------
http_response_code(200);
$GLOBALS['ecritures'] = [];
$GLOBALS['row'] = ['etat' => 'envoye', 'shop_id' => '1'] + $l;
$GLOBALS['corps'] = ['shopId' => '2'];
$r = tbxRoute('PUT', '/trooper/bureaux/meta/9');
ok('PUT : 409 exactement {error: deja_relie, magasin}', $r === ['error' => 'deja_relie', 'magasin' => 'Gosselies']);
foreach ([[], ['shopid' => '2'], ['shopId' => '2', 'x' => 1], ['2']] as $c) {
    http_response_code(200); $GLOBALS['corps'] = $c;
    ok('PUT : corps ' . json_encode($c) . ' → 422 corps', tbxRoute('PUT', '/trooper/bureaux/meta/9') === ['error' => 'corps'] && http_response_code() === 422);
}
foreach ([['shopId' => ' 2'], ['shopId' => null], ['shopId' => ['2']], ['shopId' => true]] as $c) {
    http_response_code(200); $GLOBALS['corps'] = $c;
    ok('PUT : ' . json_encode($c) . ' → 422 magasin inconnu', tbxRoute('PUT', '/trooper/bureaux/meta/9') === ['error' => 'magasin inconnu'] && http_response_code() === 422);
}
ok('PUT refusés : rien écrit', $GLOBALS['ecritures'] === []);
http_response_code(200);
$GLOBALS['row'] = null; $GLOBALS['corps'] = ['shopId' => '2'];
ok('PUT : lead absent, 404 introuvable', tbxRoute('PUT', '/trooper/bureaux/meta/12') === ['error' => 'introuvable'] && http_response_code() === 404);
http_response_code(200);
$GLOBALS['row'] = ['etat' => 'attente', 'shop_id' => null] + $l;
$r = tbxRoute('PUT', '/trooper/bureaux/meta/9');
ok('PUT : lead en attente sans magasin, 409 magasin vide', $r === ['error' => 'deja_relie', 'magasin' => ''] && http_response_code() === 409 && $GLOBALS['ecritures'] === []);
// Le lead encore à attribuer : relié par wr_md_lead_put (le vrai) puis envoyé à l'ERP par mdEnvoyer (le vrai), 200.
// Le formulaire suivi et mappé, le lead tel que la prise le laisse ; l'ERP doublé par MdErp::$transport, qui compte.
$GLOBALS['form'] = ['form_id' => 'F1', 'nom' => 'Lunch au bureau, FR', 'page_nom' => '', 'suivi' => 1, 'affectation' => 'cp', 'shop_id' => null,
    'mapping_le' => '2026-12-01 10:00:00', 'mapping_json' => json_encode(['entreprise' => 'company.name', 'tel' => 'contact.phone']), 'valeurs_json' => null];
$pris9 = ['shop_id' => '2', 'shop_par' => 'main', 'etat' => 'a_envoyer', 'motif' => null, 'form_id' => 'F1', 'meta_lead_id' => 'm9', 'plateforme' => 'fb',
    'campagne' => null, 'annonce' => null, 'essais' => 0, 'reponses_json' => json_encode([['key' => 'entreprise', 'label' => 'Entreprise', 'valeur' => 'Clinique Saint-Roch'],
    ['key' => 'tel', 'label' => 'Téléphone', 'valeur' => '0470 12 34 56']])] + $l;
$GLOBALS['appelsErp'] = [];
MdErp::$transport = static function (string $m, string $chemin, ?array $corps): array {
    $GLOBALS['appelsErp'][] = [$m, $chemin, $corps];
    if (!empty($GLOBALS['erpPanne'])) { throw new RuntimeException('panel injoignable'); }
    return [201, ['id' => 'L-77', 'status' => 'new']];
};
$relier = static function (bool $auto) use ($pris9): array {
    http_response_code(200);
    $GLOBALS['ecritures'] = []; $GLOBALS['appelsErp'] = [];
    $GLOBALS['reglages']['mdReglages'] = ['erp' => ['envoiActif' => $auto]];
    $GLOBALS['prise'] = 1; $GLOBALS['leads'] = [$pris9, $pris9];   // lu par wr_md_lead_put, puis par mdEnvoyer
    $GLOBALS['corps'] = ['shopId' => '2'];
    return tbxRoute('PUT', '/trooper/bureaux/meta/9');
};
$r = $relier(false);
$maj = array_values(array_filter($GLOBALS['ecritures'], static fn ($e) => str_starts_with($e[0], 'UPDATE mar_md_lead')));
ok('PUT : relié, 200 et {ok: true}', ($r['ok'] ?? null) === true && http_response_code() === 200);
ok('PUT : le lead pris d\'un coup, s\'il est encore à attribuer', str_contains($maj[0][0] ?? '', "SET shop_id = ?, shop_par = 'main', etat = 'a_envoyer', motif = NULL WHERE id = ? AND etat = 'a_attribuer'")
    && $maj[0][1] === ['2', 9]);
ok('PUT : puis wr_md_lead_put, le même magasin', ($maj[1][1] ?? null) === ['2', 9] && str_contains($maj[1][0], "shop_par = 'main'"));
ok('PUT : le journal du cockpit', count(array_filter($GLOBALS['ecritures'], static fn ($e) => str_starts_with($e[0], 'INSERT INTO mar_md_journal'))) === 2);
ok('PUT, envoi automatique éteint : le lead part quand même à l\'ERP, une fois', count($GLOBALS['appelsErp']) === 1 && $GLOBALS['appelsErp'][0][0] === 'POST'
    && ($GLOBALS['appelsErp'][0][2]['meta_lead_id'] ?? '') === 'm9');
ok('PUT, envoi automatique éteint : envoyé, et dit', ($r['envoi'] ?? null) === ['ok' => true, 'etat' => 'envoye', 'erpId' => 'L-77']
    && count($maj) === 3 && ($maj[2][1][0] ?? '') === 'envoye');
$r = $relier(true);
ok('PUT, envoi automatique allumé : une seule fois à l\'ERP (par wr_md_lead_put)', count($GLOBALS['appelsErp']) === 1 && ($r['envoi']['ok'] ?? null) === true
    && http_response_code() === 200);
// Le corps reste {shopId} seul : `envoyer` est toujours refusé, c'est le serveur qui envoie.
http_response_code(200); $GLOBALS['corps'] = ['shopId' => '2', 'envoyer' => true]; $GLOBALS['appelsErp'] = [];
ok('PUT : `envoyer` toujours refusé, rien envoyé', tbxRoute('PUT', '/trooper/bureaux/meta/9') === ['error' => 'corps'] && $GLOBALS['appelsErp'] === []);
// Une exception après la prise : le lien est fait, 200 et l'envoi dit manqué, au journal du module (jamais « rien n'a changé »).
$log = ini_get('error_log'); ini_set('error_log', '/dev/null');
$GLOBALS['erpPanne'] = true;
$r = $relier(false);
$GLOBALS['erpPanne'] = false;
ini_set('error_log', (string) $log);
$journal = array_values(array_filter($GLOBALS['ecritures'], static fn ($e) => str_starts_with($e[0], 'INSERT INTO mar_md_journal')));
ok('envoi en exception : 200, ok, envoi manqué', http_response_code() === 200 && ($r['ok'] ?? null) === true && ($r['envoi']['ok'] ?? null) === false
    && str_contains((string) ($r['envoi']['motif'] ?? ''), 'relié'));
ok('envoi en exception : au journal du module, avec son message', str_contains((string) (end($journal)[1][2] ?? ''), 'envoi interrompu : panel injoignable'));
ok('envoi en exception : le lead reste pris (a_envoyer)', str_contains($GLOBALS['ecritures'][0][0], "etat = 'a_envoyer'") && $GLOBALS['ecritures'][0][1] === ['2', 9]);
// wr_md_lead_put lui-même en exception (la base, après la prise) : 200 de même.
http_response_code(200); $GLOBALS['ecritures'] = []; $GLOBALS['appelsErp'] = [];
$GLOBALS['prise'] = 1; $GLOBALS['leads'] = ['exception']; $GLOBALS['corps'] = ['shopId' => '2'];
ini_set('error_log', '/dev/null');
$r = tbxRoute('PUT', '/trooper/bureaux/meta/9');
ini_set('error_log', (string) $log);
ok('wr_md_lead_put en exception : 200, ok, envoi manqué, rien à l\'ERP', http_response_code() === 200 && ($r['ok'] ?? null) === true && ($r['envoi']['ok'] ?? null) === false
    && $GLOBALS['appelsErp'] === []);
$GLOBALS['reglages'] = []; $GLOBALS['prise'] = null; $GLOBALS['leads'] = [];

// La course : le lead pris par un autre entre la lecture de Trooper et ce PUT (la prise touche 0 ligne).
http_response_code(200);
$GLOBALS['ecritures'] = []; $GLOBALS['lues'] = [];
$GLOBALS['row'] = $l; $GLOBALS['prise'] = 0;
$GLOBALS['leads'] = [['id' => 9, 'etat' => 'a_envoyer', 'shop_id' => '1']];
$r = tbxRoute('PUT', '/trooper/bureaux/meta/9');
ok('course : la prise touche 0 ligne, 409 deja_relie et le magasin qui l\'a', $r === ['error' => 'deja_relie', 'magasin' => 'Gosselies'] && http_response_code() === 409);
ok('course : wr_md_lead_put pas appelé, rien écrit', $GLOBALS['ecritures'] === [] && count($GLOBALS['lues']) === 1 && !str_contains($GLOBALS['lues'][0][0], 'SELECT *'));
// wr_md_lead_put refuse quand même (409 : le lead est dans l'ERP d'un autre magasin) : la réponse de Trooper.
http_response_code(200);
$GLOBALS['ecritures'] = []; $GLOBALS['prise'] = 1;
$GLOBALS['leads'] = [['etat' => 'envoye', 'shop_id' => '1'] + $l, ['id' => 9, 'etat' => 'envoye', 'shop_id' => '1']];
$r = tbxRoute('PUT', '/trooper/bureaux/meta/9');
ok('wr_md_lead_put en 409 : deja_relie et le magasin du lead', $r === ['error' => 'deja_relie', 'magasin' => 'Gosselies'] && http_response_code() === 409);
ok('wr_md_lead_put en 409 : seule la prise écrite', count($GLOBALS['ecritures']) === 1 && str_contains($GLOBALS['ecritures'][0][0], "AND etat = 'a_attribuer'"));
// Le lead effacé entre la prise et wr_md_lead_put : 404 introuvable.
http_response_code(200);
$GLOBALS['leads'] = []; $GLOBALS['row'] = null; $GLOBALS['prise'] = 1;
ok('lead effacé après la prise : 404 introuvable', tbxRoute('PUT', '/trooper/bureaux/meta/9') === ['error' => 'introuvable'] && http_response_code() === 404);
$GLOBALS['prise'] = null;

// --- hors de ses routes -------------------------------------------------------------------------------------------
ok('hors de /trooper/bureaux : null', tbxRoute('GET', '/trooper/routes') === null && tbxRoute('GET', '/trooper/bureauxx') === null && tbxRoute('GET', '/stores') === null);
http_response_code(200);
ok('POST /trooper/bureaux : 404', tbxRoute('POST', '/trooper/bureaux') === ['error' => 'route inconnue'] && http_response_code() === 404);
http_response_code(200);
ok('GET /trooper/bureaux/meta/5/x : 404', tbxRoute('GET', '/trooper/bureaux/meta/5/x') === ['error' => 'route inconnue'] && http_response_code() === 404);
http_response_code(200);
ok('PUT /trooper/bureaux/questionnaire/5 : 404', tbxRoute('PUT', '/trooper/bureaux/questionnaire/5') === ['error' => 'route inconnue']);
ok('id de 11 chiffres : 404', tbxRoute('GET', '/trooper/bureaux/meta/12345678901') === ['error' => 'route inconnue']);

echo "$reussis réussis, $echecs échecs\n";
exit($echecs ? 1 : 0);
