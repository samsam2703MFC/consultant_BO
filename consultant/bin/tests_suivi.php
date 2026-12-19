#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du Suivi des franchisés — sans base, sans réseau.
 *
 *   php bin/tests_suivi.php
 *
 * Ce qui doit rester vrai quoi qu'on règle dans « Qui fait quoi » : le rendu des
 * courriels (paragraphes, listes, variable vide, lien), les modèles livrés dans les
 * quatre langues, la date longue de chaque langue, la note du client mystère ramenée
 * sur 20, la langue d'un magasin d'après sa région, le jeton de la page du franchisé.
 *
 * Le code lit la base par `Db` et les réglages par `setting()` : des doublures
 * minimales les remplacent le temps du test.
 */

// La sortie est retenue jusqu'à la fin : http_response_code() ne pose le code (le 422 d'un refus) que si rien n'est parti.
ob_start();
set_error_handler(static fn (int $n, string $m): bool => str_contains($m, 'http_response_code'), E_WARNING);

// --- doublures : pas de base, pas de réglage, pas de journal ---------------------
final class Db
{
    // Des lignes lues en base : aucune, sauf si un test pose sa doublure dans $GLOBALS['DB_ROWS'].
    public static function rows(string $sql, array $a = []): array { return isset($GLOBALS['DB_ROWS']) ? ($GLOBALS['DB_ROWS'])($sql, $a) : []; }
    // Une ligne lue en base : null, sauf si un test pose sa doublure dans $GLOBALS['DB_ROW'].
    public static function row(string $sql, array $a = []): ?array { return isset($GLOBALS['DB_ROW']) ? ($GLOBALS['DB_ROW'])($sql, $a) : null; }
    public static function exec(string $sql, array $a = []): void {}
}
$REGLAGES = ['visitesJeton' => 'jeton-de-test'];
function setting(string $k, mixed $d = null): mixed { global $REGLAGES; return $REGLAGES[$k] ?? $d; }
function journalAdd(string $actor, string $kind, ?string $project, string $message): void {}
function body(): array { return $GLOBALS['CORPS'] ?? []; }
// Les écritures de réglages que fait wr_suivi_regles : comptées, jamais faites.
$ECRITS = [];
function viSettingSet(string $k, mixed $v): void { $GLOBALS['ECRITS'][] = $k; }
function viConsultants(): array { return []; }
function ensureVisites(): void {}
function viMagasins(): array
{
    return ['2' => ['id' => '2', 'court' => 'Corbais', 'nom' => "L'Atelier by - Corbais", 'ville' => 'Corbais'],
        '4' => ['id' => '4', 'court' => 'Halle', 'nom' => "L'Atelier by - Halle", 'ville' => 'Halle'],
        '9' => ['id' => '9', 'court' => 'Eupen', 'nom' => "L'Atelier by - Eupen", 'ville' => 'Eupen'],
        '10' => ['id' => '10', 'court' => 'Gent', 'nom' => "L'Atelier by - Gent", 'ville' => 'Gent'],
        '11' => ['id' => '11', 'court' => 'Halleux', 'nom' => "L'Atelier by - Halleux", 'ville' => 'Halleux']];
}
// Les types de visite viennent du cadre (visites_cadre.php) : suTypesParCode les lit par vcTypes().
function vcTypes(): array { return [['code' => 'reguliere', 'nom' => 'Régulière', 'mode' => 'sur_place'], ['code' => 'flash', 'nom' => 'Contrôle flash', 'mode' => 'sur_place'], ['code' => 'msp', 'nom' => 'Visio du suivi', 'mode' => 'visio']]; }

// Les photos d'une visite (src/visites.php, pas chargé ici) : la checklist gelée se lit dans la ligne de la visite, une photo
// enregistrée est gardée en mémoire — par client_id, comme la vraie, qui rend la ligne déjà écrite sans en écrire une seconde.
$VISITES = []; $PHOTOS = [];
function viChecklistVisite(array $v): array { $c = $v['checklist'] ?? null; return is_string($c) ? (json_decode($c, true) ?: []) : (array) $c; }
function viVisiteParId(string $id): ?array { return $GLOBALS['VISITES'][(int) $id] ?? null; }
function viPhotoEnregistrer(array $b): array
{
    $cid = (string) ($b['client_id'] ?? '');
    foreach ($GLOBALS['PHOTOS'] as $p) { if ($cid !== '' && $p['client_id'] === $cid) { return ['ok' => true, 'photo' => ['id' => $p['id']], 'deja' => true]; } }
    $p = ['id' => count($GLOBALS['PHOTOS']) + 1, 'client_id' => $cid, 'shop_id' => (string) ($b['shop'] ?? ''), 'visite_id' => (int) ($b['visite_id'] ?? 0), 'plan_id' => isset($b['plan_id']) ? (int) $b['plan_id'] : null,
        'point_ref' => (string) $b['ref'], 'genre' => (string) $b['genre'], 'par' => (string) ($b['par'] ?? ''), 'chemin' => 'uploads/visites/' . ($b['shop'] ?? '') . '/x.jpg'];
    $GLOBALS['PHOTOS'][] = $p;
    return ['ok' => true, 'photo' => ['id' => $p['id']]];
}

// Ce que la correction du franchisé appelle dans src/visites.php : la notification et la ligne d'un point, sans effet.
function viNotifier(string $qui, string $titre, string $texte, string $lien = '', string $cle = ''): void {}
function viPlanLigne(?array $p): array { return (array) $p; }

// L'envoi : coupé, sauf quand un test l'ouvre ($SMTP_ON) ; il garde alors ce qui serait parti, rien ne part.
$SMTP_ON = false; $PARTIS = [];
final class Smtp
{
    public static ?string $lastError = null;
    public static function configured(): bool { return $GLOBALS['SMTP_ON']; }
    public static function envoyer(string $a, string $sujet, string $html, array $pieces = [], string $texte = '', array $cc = []): bool { $GLOBALS['PARTIS'][] = ['a' => $a, 'sujet' => $sujet, 'html' => $html]; return true; }
}

require __DIR__ . '/../src/suivi.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// --- 1. le rendu d'un courriel -------------------------------------------------------
echo "Rendu des courriels\n";
$m = ['sujet' => "Visite du {date}\n— {magasin}", 'corps' => "Bonjour,\n\n{consultant} passera le {date}.\nType : {type}.\n\n{sujets}\n\n{piece}\n\nVotre page : {lien}\n\n{inconnue} reste tel quel."];
$r = suRendre($m, ['date' => 'lundi 26 octobre', 'magasin' => 'Halle', 'consultant' => 'Sam <V>', 'type' => 'Régulière', 'sujets' => ['La vitrine', 'Le comptoir'], 'piece' => '', 'lien' => 'https://x.test/suivi/?shop=4&jeton=a'], 'fr');
verifie('le sujet tient sur une ligne', $r['sujet'] === 'Visite du lundi 26 octobre — Halle', $r['sujet']);
verifie('une liste seule sur son paragraphe devient des puces', str_contains($r['html'], '<li style="margin:0 0 4px">La vitrine</li>') && str_contains($r['texte'], "- La vitrine\n- Le comptoir"));
verifie('une variable vide seule sur son paragraphe disparaît', !str_contains($r['texte'], '{piece}') && substr_count($r['html'], '<p ') === 4, (string) substr_count($r['html'], '<p '));
verifie('le lien devient un lien, échappé', str_contains($r['html'], '<a href="https://x.test/suivi/?shop=4&amp;jeton=a"'));
verifie('les valeurs sont échappées dans le HTML', str_contains($r['html'], 'Sam &lt;V&gt;') && str_contains($r['texte'], 'Sam <V>'));
verifie('le retour à la ligne d’un paragraphe garde sa ligne', str_contains($r['html'], 'octobre.<br>'));
verifie('une variable inconnue reste telle quelle', str_contains($r['texte'], '{inconnue} reste tel quel.'));
$r = suRendre(['sujet' => 'x', 'corps' => "Points :\n\n{points}"], ['points' => []], 'nl');
verifie('une liste vide dit pourquoi, dans la langue', str_contains($r['texte'], 'Geen werkpunten.'), $r['texte']);
$r = suRendre(['sujet' => 'x', 'corps' => 'Sujets : {sujets}.'], ['sujets' => ['A', 'B']], 'fr');
verifie('au fil d’une phrase, une liste se lit avec des virgules', $r['texte'] === 'Sujets : A, B.', $r['texte']);

// --- 2. les modèles livrés -------------------------------------------------------------
echo "Modèles livrés\n";
$def = suModelesDefaut();
verifie('les six modèles sont livrés', array_keys($def) === SU_MODELES, implode(',', array_keys($def)));
$trous = []; $etrangeres = [];
foreach ($def as $code => $mo) {
    foreach (array_keys(SU_LANGUES) as $l) {
        $t = $mo['textes'][$l] ?? null;
        if (!$t || trim($t['sujet']) === '' || trim($t['corps']) === '') { $trous[] = "$code/$l"; continue; }
        preg_match_all('/\{([a-z_]+)\}/', $t['sujet'] . ' ' . $t['corps'], $mm);
        foreach (array_unique($mm[1]) as $v) { if (!in_array($v, $mo['vars'], true) && $v !== 'piece') { $etrangeres[] = "$code/$l:{$v}"; } }
    }
}
verifie('chaque modèle a un objet et un texte dans les quatre langues', $trous === [], implode(' ', $trous));
verifie('un modèle n’emploie que ses variables', $etrangeres === [], implode(' ', $etrangeres));
verifie('l’annonce cite les sujets et le lien', str_contains($def['annonce']['textes']['de']['corps'], '{sujets}') && str_contains($def['annonce']['textes']['en']['corps'], '{lien}'));
$REGLAGES['suiviModeles'] = ['annonce' => ['nl' => ['sujet' => 'Eigen onderwerp', 'corps' => 'Eigen tekst {magasin}'], 'en' => ['sujet' => '', 'corps' => 'vide']]];
$mx = suModeles();
verifie('un modèle réglé remplace le texte livré', $mx['annonce']['textes']['nl']['sujet'] === 'Eigen onderwerp' && $mx['annonce']['modifie']['nl'] === true);
verifie('un modèle réglé à moitié garde le texte livré', $mx['annonce']['textes']['en']['sujet'] === $def['annonce']['textes']['en']['sujet'] && $mx['annonce']['modifie']['en'] === false);
verifie('une langue inconnue retombe sur le français', suModele('annonce', 'es')['sujet'] === $def['annonce']['textes']['fr']['sujet']);
unset($REGLAGES['suiviModeles']);

// --- 3. la date longue et les noms ----------------------------------------------------------
echo "Dates et noms\n";
verifie('fr : lundi 26 octobre', suDateLongue('2026-10-26', 'fr') === 'lundi 26 octobre', suDateLongue('2026-10-26', 'fr'));
verifie('nl : maandag 26 oktober', suDateLongue('2026-10-26', 'nl') === 'maandag 26 oktober', suDateLongue('2026-10-26', 'nl'));
verifie('en : Monday 26 October', suDateLongue('2026-10-26', 'en') === 'Monday 26 October', suDateLongue('2026-10-26', 'en'));
verifie('de : Montag, 26. Oktober', suDateLongue('2026-10-26', 'de') === 'Montag, 26. Oktober', suDateLongue('2026-10-26', 'de'));
verifie('une date avec heure se lit', suDateLongue('2026-10-26 09:30:00', 'fr') === 'lundi 26 octobre');
verifie('un type livré se traduit', suTypeNom('bilan', 'nl') === 'Kwartaalbespreking' && suTypeNom('msp', 'de') === 'Testkauf');
verifie('un type créé ici garde son nom', suTypeNom('flash', 'nl') === 'Contrôle flash');
verifie('une cause se traduit', suL('c_hygiene', 'en') === 'Hygiene, cleanliness' && suL('c_hygiene', 'xx') === 'Hygiène, propreté');

// --- 4. le client mystère sur 20 -------------------------------------------------------------
echo "Client mystère\n";
verifie('17 / 20 reste 17', suNote20('17 / 20') === 17.0);
verifie('8,5/10 devient 17', suNote20('8,5/10') === 17.0);
verifie('un nombre reste tel quel', suNote20(14) === 14.0 && suNote20('12,5') === 12.5);
verifie('un maximum nul ou un texte ne donnent rien', suNote20('3/0') === null && suNote20('bien') === null && suNote20('') === null);

// --- 5. la langue d'un magasin, le jeton de sa page -----------------------------------------
echo "Langue et jeton\n";
verifie('Halle parle néerlandais', suLangueDefaut('4') === 'nl');
verifie('Gent parle néerlandais', suLangueDefaut('10') === 'nl');
verifie('Eupen parle allemand', suLangueDefaut('9') === 'de');
verifie('Corbais et Halleux parlent français', suLangueDefaut('2') === 'fr' && suLangueDefaut('11') === 'fr');
verifie('un magasin inconnu parle français', suLangueDefaut('99') === 'fr');
$j = suJeton('4');
verifie('le jeton fait 24 caractères', strlen($j) === 24 && ctype_xdigit($j));
verifie('le jeton ouvre son magasin, pas un autre', suJetonOk('4', $j) && !suJetonOk('2', $j) && !suJetonOk('4', '') && !suJetonOk('4', strtoupper($j) . 'x'));
$REGLAGES['visitesJeton'] = 'autre-secret';
verifie('changer le secret invalide les anciens liens', !suJetonOk('4', $j));

// --- Sources et API (26/10/2026) : la lecture des chemins du panel et la spécification des API manquantes ------
echo "\nSources et API\n";
require_once __DIR__ . '/../../marketing/src/marketing_sources.php';
require_once __DIR__ . '/../src/con_tables.php';
require_once __DIR__ . '/../src/suivi_sources.php';
verifie('chemin : variable et urlencode', ssChemin("'/consultant/shops/' . \$shopId . '/tasks?date=' . urlencode(\$date)") === '/consultant/shops/{shop}/tasks?date={date}', (string) ssChemin("'/consultant/shops/' . \$shopId . '/tasks?date=' . urlencode(\$date)"));
verifie('chemin : la requête fabriquée', ssChemin("'/shops/' . \$sid . '/statistics/sales/kpis?' . http_build_query(['date_from' => \$d])") === '/shops/{shop}/statistics/sales/kpis?{query}');
verifie('chemin : chaîne entre guillemets', ssChemin('"/transactions/{$id}?include=products"') === '/transactions/{id}?include=products');
verifie('chemin : ce qui n’est pas un chemin', ssChemin('$x') === null && ssChemin("'abc'") === null);
$v = ssVariablesChemin("\$base = '/consultant/shops/' . \$shopId . '/pnl';\n\$ch[] = \$base . '/daily?' . http_build_query(['a' => 1]);\n\$ch[] = \$base . '?' . self::q(\$p, \$d);");
verifie('variable de chemin : la base reprise', ($v['ch'] ?? []) === ['/consultant/shops/{shop}/pnl/daily?{query}', '/consultant/shops/{shop}/pnl?{query}'], json_encode($v));
$v = ssVariablesChemin("\$paths = ['cats' => '/consultant/shops/category-sales?' . http_build_query([])];\n\$paths['k' . \$id] = '/shops/' . \$id . '/schedule?date=' . \$date;");
verifie('tableau de chemins à clés', ($v['paths'] ?? []) === ['/consultant/shops/category-sales?{query}', '/shops/{shop}/schedule?date={date}'], json_encode($v));
$a = ssAppelsApi("\$r = PanelApi::envoi('PUT', '/consultant/shops/' . \$s . '/targets', \$b); \$t = PanelApi::get('/consultant/tasks'); PanelApi::configured();", 'PanelApi::');
verifie('appels : verbe d’envoi, lecture, socle ignoré', $a === [['m' => 'PUT', 'chemin' => '/consultant/shops/{shop}/targets'], ['m' => 'GET', 'chemin' => '/consultant/tasks']], json_encode($a));
$a = ssAppelsApi("PanelApi::shopTasks(\$s, \$d);", 'PanelApi::', ['shopTasks' => [['m' => 'GET', 'chemin' => '/consultant/shops/{shop}/tasks?date={date}']]]);
verifie('appels : une méthode de PanelApi donne ses chemins', $a === [['m' => 'GET', 'chemin' => '/consultant/shops/{shop}/tasks?date={date}']]);
$col = static fn ($n, $t, $ct, $nul = 'YES', $def = null, $ex = '', $k = '') => ['COLUMN_NAME' => $n, 'DATA_TYPE' => $t, 'COLUMN_TYPE' => $ct, 'IS_NULLABLE' => $nul, 'COLUMN_DEFAULT' => $def, 'EXTRA' => $ex, 'COLUMN_KEY' => $k];
$ch = [ssChamp($col('id', 'int', 'int(11)', 'NO', null, 'auto_increment', 'PRI'), null), ssChamp($col('visite_id', 'int', 'int(11)', 'NO'), null), ssChamp($col('etat', 'varchar', 'varchar(4)', 'NO', "'ok'"), null),
    ssChamp($col('rubriques', 'text', 'text', 'YES', 'NULL'), 'objet'), ssChamp($col('maj_le', 'datetime', 'datetime', 'NO'), null)];
verifie('champ : obligatoire sans défaut, défaut MariaDB lu', $ch[1]['requis'] && !$ch[2]['requis'] && $ch[2]['defaut'] === 'ok' && $ch[3]['defaut'] === null && !$ch[0]['requis']);
verifie('champ : texte JSON reconnu', $ch[3]['type'] === 'object (JSON)' && $ch[2]['type'] === 'string ≤ 4');
$e = ssEndpoints('con_visite_point', CON_TABLES['con_visite_point']['api'], $ch);
verifie('API d’une table : les cinq verbes', array_column($e, 'm') === ['GET', 'GET', 'POST', 'PATCH', 'DELETE'], json_encode(array_column($e, 'm')));
verifie('API d’une table : le corps sans id, sans parent, sans date technique', array_keys($e[2]['corps']) === ['etat', 'rubriques'], json_encode(array_keys($e[2]['corps'])));
$e = ssEndpoints('con_tache_jour', CON_TABLES['con_tache_jour']['api'], $ch);
verifie('API d’une table à clé composée : lister, écrire, retirer', array_column($e, 'm') === ['GET', 'PUT', 'DELETE']);
$e = ssEndpoints('con_visite_photo', CON_TABLES['con_visite_photo']['api'], $ch);
verifie('API des photos : dépôt et lien signé', in_array('/consultant/visits/{visite_id}/photos/{id}/presigned-url', array_column($e, 'chemin'), true));
$routeur = (string) file_get_contents(__DIR__ . '/../../shared/public/api/index.php') . (string) file_get_contents(__DIR__ . '/../src/suivi.php');
$index = msIndex(dirname(__DIR__, 2));
$absentes = array_values(array_filter(SS_ROUTES, static fn ($r) => !isset($index[$r[3]]) || !preg_match('/\b' . $r[3] . '\(/', $routeur)));
verifie('chaque route du rapport existe et est routée', $absentes === [], json_encode(array_column($absentes, 3)));
verifie('chaque écran du rapport est nommé', !array_filter(SS_ROUTES, static fn ($r) => !isset(SS_ECRANS[$r[0]])));

// --- Les questions génériques et bilingues (26/10/2026) ------------------------------------------------------
echo "\nQuestions de la checklist\n";
require_once __DIR__ . '/../src/visites_questions.php';
verifie('question sans type : OK / Écart / N/A, % reconnu', viPointNormalise(['ref' => 'a', 'libelle' => 'A'])['type'] === 'etat' && viPointNormalise(['ref' => 'b', 'libelle' => 'B', 'pct' => true])['type'] === 'pct');
verifie('question sans libellé ou sans référence : refusée', viPointNormalise(['ref' => '', 'libelle' => 'X']) === null && viPointNormalise(['ref' => 'x', 'libelle' => '  ']) === null);
$q = viPointNormalise(['ref' => 'etat_vitrine', 'libelle' => 'État de la vitrine', 'libelle_nl' => 'Staat van de vitrine', 'type' => 'multi', 'photo' => 1,
    'choix' => [['fr' => 'Propre'], ['code' => 'SALE!', 'fr' => 'Sale', 'nl' => 'Vuil', 'ko' => 1], ['fr' => ''], ['code' => 'sale', 'fr' => 'Encore sale']]]);
verifie('choix multiples : libellés, codes, écart, doublon renommé, vide écarté', $q['type'] === 'multi' && $q['libelle_nl'] === 'Staat van de vitrine' && count($q['choix']) === 3
    && $q['choix'][0]['code'] === 'propre' && $q['choix'][1] === ['code' => 'sale', 'fr' => 'Sale', 'nl' => 'Vuil', 'ko' => true] && $q['choix'][2]['code'] !== 'sale', json_encode($q['choix']));
$q = viPointNormalise(['ref' => 't', 'libelle' => 'Température', 'type' => 'nombre', 'min' => '6', 'max' => '2', 'unite' => '°C']);
verifie('nombre : bornes remises dans l’ordre, unité', $q['min'] === 2.0 && $q['max'] === 6.0 && $q['unite'] === '°C' && !isset($q['choix']));
verifie('type inconnu : l’ancienne règle', viPointNormalise(['ref' => 'z', 'libelle' => 'Z', 'type' => 'pirate'])['type'] === 'etat');
verifie('réponse : code, liste, nombre, texte, rien', viReponseNormalise('Sale') === '"Sale"' && viReponseNormalise(['sale', 'Propre', 'sale', '']) === '["sale","propre"]'
    && viReponseNormalise(4.5) === '4.5' && viReponseNormalise('  ') === null && viReponseNormalise(null) === null && viReponseNormalise([]) === null);
$def = ['type' => 'multi', 'choix' => [['code' => 'propre', 'fr' => 'Propre', 'nl' => 'Proper'], ['code' => 'sale', 'fr' => 'Sale', 'nl' => 'Vuil', 'ko' => true]]];
verifie('réponse lue dans la langue', viReponseTexte($def, ['propre', 'sale']) === 'Propre, Sale' && viReponseTexte($def, ['sale'], 'nl') === 'Vuil');
verifie('nombre lu avec son unité', viReponseTexte(['type' => 'nombre', 'unite' => 'kg'], 12.5) === '12,5 kg' && viReponseTexte(['type' => 'nombre'], 3) === '3');
$m = viModuleNormalise(['nom' => 'Hygiène', 'nom_nl' => 'Hygiëne', 'points' => [['ref' => 'sol', 'libelle' => 'Sol'], 'pas une question']], 'hygiene');
verifie('module : noms FR et NL, questions normalisées', $m['nom_nl'] === 'Hygiëne' && count($m['points']) === 1 && $m['points'][0]['type'] === 'etat');
$cl = viAvecNl([['id' => 'hygiene', 'nom' => 'Hygiène', 'points' => [['ref' => 'sol', 'libelle' => 'Sol zone production propre'], ['ref' => 'frigo', 'libelle' => 'Frigo réécrit par le réseau']]]]);
verifie('néerlandais livré : seulement là où le français est celui d’origine', $cl[0]['nom_nl'] === 'Hygiëne' && $cl[0]['points'][0]['libelle_nl'] === 'Vloer productiezone proper' && !isset($cl[0]['points'][1]['libelle_nl']));
verifie('un libellé néerlandais posé n’est pas remplacé', viAvecNl([['id' => 'hygiene', 'points' => [['ref' => 'sol', 'libelle' => 'Sol zone production propre', 'libelle_nl' => 'Eigen']]]])[0]['points'][0]['libelle_nl'] === 'Eigen');
verifie('libellé dans la langue, repli sur le français', viLibelle(['libelle' => 'A', 'libelle_nl' => 'B'], 'nl') === 'B' && viLibelle(['libelle' => 'A'], 'nl') === 'A');

// --- Le score de la visite (26/10/2026, maquette A) ----------------------------------------------------------
echo "\nScore de la visite\n";
verifie('question : compte par défaut, poids 1 ; le texte libre ne compte jamais', viPointNormalise(['ref' => 'a', 'libelle' => 'A'])['score'] === true
    && viPointNormalise(['ref' => 'a', 'libelle' => 'A'])['poids'] === 1 && viPointNormalise(['ref' => 't', 'libelle' => 'T', 'type' => 'texte', 'score' => true])['score'] === false);
verifie('poids hors de 1 à 3 : ramené à 1 ; « ne compte pas » gardé', viPointNormalise(['ref' => 'a', 'libelle' => 'A', 'poids' => 7])['poids'] === 1
    && viPointNormalise(['ref' => 'a', 'libelle' => 'A', 'poids' => '3'])['poids'] === 3 && viPointNormalise(['ref' => 'a', 'libelle' => 'A', 'score' => false])['score'] === false);
$cl = [['id' => 'hygiene', 'nom' => 'Hygiène', 'nom_nl' => 'Hygiëne', 'points' => [
    ['ref' => 'sol', 'type' => 'etat', 'score' => true, 'poids' => 1], ['ref' => 'frigo', 'type' => 'nombre', 'score' => true, 'poids' => 3],
    ['ref' => 'impression', 'type' => 'note', 'score' => true, 'poids' => 1], ['ref' => 'dit', 'type' => 'texte', 'score' => false, 'poids' => 1],
    ['ref' => 'decor', 'type' => 'etat', 'score' => false, 'poids' => 1]]],
    ['id' => 'planogramme', 'nom' => 'Planogramme', 'points' => [['ref' => 'pains', 'type' => 'pct', 'score' => true, 'poids' => 1]]],
    ['id' => 'produit', 'nom' => 'Produit', 'points' => [['ref' => 'pain', 'type' => 'etat']]]];
$pts = [['module' => 'hygiene', 'ref' => 'sol', 'etat' => 'ok'], ['module' => 'hygiene', 'ref' => 'frigo', 'etat' => 'ko', 'reponse' => 6],
    ['module' => 'hygiene', 'ref' => 'impression', 'etat' => 'ok', 'note' => 4], ['module' => 'hygiene', 'ref' => 'dit', 'etat' => 'ok', 'reponse' => 'x'],
    ['module' => 'hygiene', 'ref' => 'decor', 'etat' => 'ko'], ['module' => 'planogramme', 'ref' => 'pains', 'etat' => 'ok', 'valeur' => 80],
    ['module' => 'produit', 'ref' => 'pain', 'etat' => 'na'], ['module' => 'produit', 'ref' => 'oblig_1', 'etat' => 'ok'], ['module' => 'produit', 'ref' => 'oblig_2', 'etat' => 'ok'],
    ['module' => 'produit', 'ref' => 'oblig_3', 'etat' => 'ko'], ['module' => 'produit', 'ref' => 'oblig_4', 'etat' => ''], ['module' => 'xp', 'ref' => 'lev_xp', 'etat' => 'ok']];
$sc = viScore($cl, $pts);
$mods = array_column($sc['modules'], 'score', 'id');
// hygiène : sol 1×1 + frigo 3×0 + note 4 → 0,75 ; sur 5 de poids : 1,75 / 5 = 35
verifie('module : poids, écart à zéro, note au prorata, texte et « ne compte pas » écartés', $mods['hygiene'] === 35, json_encode($sc['modules']));
verifie('pourcentage : sa valeur (80 % → 80)', $mods['planogramme'] === 80);
verifie('obligatoires : une question, la part de ceux qui sont là (2 sur 3) ; N/A écarté', $mods['produit'] === 67);
verifie('question hors checklist (les leviers) : poids 1, nom livré', $mods['xp'] === 100 && $sc['modules'][3]['nom'] === 'Expérience client');
// total : hygiène 1,75 / 5 + plano 0,8 / 1 + produit 0,667 / 1 + xp 1 / 1 = 4,217 / 8 = 53
verifie('total pondéré sur 100, questions comptées', $sc['score'] === 53 && $sc['n'] === 6, json_encode(['score' => $sc['score'], 'n' => $sc['n']]));
verifie('modules dans l’ordre de la checklist, puis les autres', array_column($sc['modules'], 'id') === ['hygiene', 'planogramme', 'produit', 'xp']);
verifie('rien de noté : pas de score', viScore($cl, [['module' => 'hygiene', 'ref' => 'dit', 'etat' => 'ok']]) === ['score' => null, 'n' => 0, 'modules' => []]);


// --- Les photos du jour, chacune une question (27/10/2026) -----------------------------------------------------
echo "\nPhotos du jour : une question par photo\n";
$ph = viPhotosNormalise(null);
verifie('défaut : trois questions OK / Écart / N/A, photo attendue, FR et NL', $ph['id'] === 'photos' && array_column($ph['points'], 'ref') === ['jour_facade', 'jour_arriere', 'jour_interieur']
    && array_column($ph['points'], 'type') === ['etat', 'etat', 'etat'] && array_column($ph['points'], 'photo') === [true, true, true]
    && $ph['points'][0]['libelle_nl'] === 'Gevel (foto van de dag)' && $ph['nom_nl'] === 'De foto’s van de dag', json_encode($ph, JSON_UNESCAPED_UNICODE));
$ph = viPhotosNormalise(['nom' => 'Photos', 'points' => [
    ['ref' => 'jour_interieur', 'libelle' => 'Vitrine propre ?', 'type' => 'ouinon', 'poids' => 3],
    ['ref' => 'jour_facade', 'libelle' => '', 'type' => 'choix', 'choix' => [['fr' => 'Propre'], ['fr' => 'Sale', 'ko' => true]], 'photo' => false],
    ['ref' => 'ajoutee', 'libelle' => 'Une question en plus']]]);
verifie('réglée : type, choix et poids gardés ; libellé vide → celui livré ; photo toujours attendue', $ph['points'][2]['type'] === 'ouinon' && $ph['points'][2]['poids'] === 3
    && $ph['points'][2]['libelle'] === 'Vitrine propre ?' && $ph['points'][0]['type'] === 'choix' && count($ph['points'][0]['choix']) === 2 && $ph['points'][0]['choix'][1]['ko'] === true
    && $ph['points'][0]['libelle'] === 'Façade (photo du jour)' && $ph['points'][0]['photo'] === true, json_encode($ph['points'], JSON_UNESCAPED_UNICODE));
verifie('les trois questions seulement, dans l’ordre : rien ne s’ajoute ni ne se retire', array_column($ph['points'], 'ref') === ['jour_facade', 'jour_arriere', 'jour_interieur'] && $ph['nom'] === 'Photos');
$sc = viScore(array_merge([viPhotosNormalise(null)], $cl), array_merge($pts, [['module' => 'photos', 'ref' => 'jour_facade', 'etat' => 'ok'], ['module' => 'photos', 'ref' => 'jour_arriere', 'etat' => 'ko']]));
verifie('le score compte les photos, en tête (façade OK, arrière écart → 50)', $sc['modules'][0]['id'] === 'photos' && $sc['modules'][0]['score'] === 50 && $sc['n'] === 8, json_encode($sc['modules'][0]));

// --- La charte de communication : un support par question, Oui / Non et photo (31/10/2026) ----------------------
echo "\nCharte de communication : un support, une photo, Oui / Non\n";
$ch = viCharteNormalise(null);
verifie('défaut : les supports livrés, tous Oui / Non, photo exigée, FR et NL', $ch['id'] === 'charte' && !empty($ch['charte']) && count($ch['points']) === count(VI_CHARTE_DEFAUT)
    && array_unique(array_column($ch['points'], 'type')) === ['ouinon'] && !in_array(false, array_column($ch['points'], 'photoExigee'), true)
    && !in_array(false, array_column($ch['points'], 'photo'), true) && $ch['nom_nl'] === 'Huisstijl en communicatie'
    && in_array('ch_billboard', array_column($ch['points'], 'ref'), true) && in_array('ch_leaflets', array_column($ch['points'], 'ref'), true), json_encode($ch['points'][0] ?? null, JSON_UNESCAPED_UNICODE));
verifie('défaut : chaque support dit où il se regarde (billboard dehors, leaflets dedans)', array_column($ch['points'], 'lieu', 'ref')['ch_billboard'] === 'ext' && array_column($ch['points'], 'lieu', 'ref')['ch_leaflets'] === 'int');
$ch = viCharteNormalise(['nom' => 'Charte', 'points' => [
    ['ref' => 'ch_affiches', 'libelle' => 'Affiches A2', 'type' => 'note', 'photo' => false, 'poids' => 2, 'lieu' => 'ext'],
    ['ref' => 'ch_affiches', 'libelle' => 'Totem'],
    ['libelle' => 'Drapeaux', 'lieu' => 'nulle part'],
    ['ref' => 'ch_vide', 'libelle' => '']]]);
verifie('réglée : le type et la photo ne se règlent pas, le poids oui ; une référence en double ou absente en reçoit une', count($ch['points']) === 3
    && array_column($ch['points'], 'type') === ['ouinon', 'ouinon', 'ouinon'] && array_column($ch['points'], 'photoExigee') === [true, true, true] && $ch['points'][0]['poids'] === 2
    && $ch['points'][0]['ref'] === 'ch_affiches' && $ch['points'][1]['ref'] !== 'ch_affiches' && $ch['points'][2]['ref'] !== '' && $ch['nom'] === 'Charte', json_encode($ch['points'], JSON_UNESCAPED_UNICODE));
verifie('réglée : un lieu inconnu → dedans', array_column($ch['points'], 'lieu') === ['ext', 'int', 'int']);
verifie('tous les supports retirés : le module reste vide (il disparaît des visites)', viCharteNormalise(['points' => []])['points'] === []);
$sc = viScore(array_merge([viPhotosNormalise(null)], $cl, [viCharteNormalise(null)]), [['module' => 'charte', 'ref' => 'ch_affiches', 'etat' => 'ok'], ['module' => 'charte', 'ref' => 'ch_billboard', 'etat' => 'ko'],
    ['module' => 'charte', 'ref' => 'ch_leaflets', 'etat' => 'ok'], ['module' => 'charte', 'ref' => 'ch_menu', 'etat' => 'ok']]);
verifie('le score compte la charte, sous son nom (3 Oui sur 4 → 75)', $sc['modules'][0]['id'] === 'charte' && $sc['modules'][0]['score'] === 75 && $sc['modules'][0]['nom'] === 'Charte de communication', json_encode($sc['modules'][0], JSON_UNESCAPED_UNICODE));
verifie('« Pas ce support ici » proposé partout, sauf « Aucun support hors charte »', array_column(viCharteNormalise(null)['points'], 'pasIci', 'ref') === array_merge(array_fill_keys(array_column(array_slice(VI_CHARTE_DEFAUT, 0, -1), 0), true), ['ch_hors_charte' => false]));
$ch = viCharteNormalise(['points' => [['ref' => 'ch_a', 'libelle' => 'Affiches', 'pasIci' => false], ['ref' => 'ch_b', 'libelle' => 'Bâches']]]);
verifie('réglée : « Pas ce support ici » retiré reste retiré ; sans réglage, proposé', array_column($ch['points'], 'pasIci') === [false, true]);
verifie('un Non demande sa raison en commentaire, sur chaque support (livré ou réglé)', array_unique(array_column(viCharteNormalise(null)['points'], 'commentaireNon')) === [true] && array_column($ch['points'], 'commentaireNon') === [true, true]);
$sc = viScore([viCharteNormalise(null)], [['module' => 'charte', 'ref' => 'ch_affiches', 'etat' => 'ok'], ['module' => 'charte', 'ref' => 'ch_billboard', 'etat' => 'na'], ['module' => 'charte', 'ref' => 'ch_baches', 'etat' => 'ko']]);
verifie('« Pas ce support ici » (N/A) ne compte pas dans le score (1 Oui, 1 Non, 1 absent → 50 sur 2)', $sc['score'] === 50 && $sc['n'] === 2, json_encode($sc));

// --- Les finances du franchisé, dans la météo (28/10/2026) -----------------------------------------------------
echo "\nMétéo du franchisé : finances\n";
require __DIR__ . '/../src/franchises.php';
$pm = frMeteoPaiements(['paye_a_temps' => 0, 'retards' => '["loyer","inconnu","atelier"]', 'retards_info' => 'Loyer d’octobre pas payé']);
verifie('pas payé à temps : les retards connus seulement, leurs libellés, le détail', $pm['payeATemps'] === false && $pm['retards'] === ['loyer', 'atelier']
    && $pm['retardsLib'] === ['Loyer', 'Factures L’Atelier'] && $pm['retardsInfo'] === 'Loyer d’octobre pas payé', json_encode($pm, JSON_UNESCAPED_UNICODE));
verifie('payé à temps : ni retard ni détail', frMeteoPaiements(['paye_a_temps' => 1, 'retards' => '["loyer"]', 'retards_info' => 'ancien']) === ['payeATemps' => true, 'retards' => [], 'retardsLib' => [], 'retardsInfo' => '']);
verifie('pas demandé (météo d’avant) : ni oui ni non', frMeteoPaiements(['moral' => 3])['payeATemps'] === null);
verifie('le ressenti financier est une échelle de la météo (1 à 5)', isset(FR_METEO_ECHELLES['finances']) && count(FR_METEO_RETARDS) === 7);

echo "\nÉvaluation rapide (05/11/2026)\n";
verifie('six axes, dans les quatre langues', count(viEvalAxes()) === 6 && !array_filter(viEvalAxes(), static fn ($a) => !isset($a['fr'], $a['nl'], $a['en'], $a['de'])));
$ev = viEvaluation(['proprete' => ['note' => 4, 'com' => '  net  '], 'metier' => ['note' => 7], 'client' => ['note' => '5', 'com' => str_repeat('x', 600)], 'inconnu' => ['note' => 3]], 'Loic V.');
verifie('les notes de 1 à 5 seulement, les axes connus, le commentaire nettoyé et borné', $ev !== null && $ev['n'] === 2 && $ev['notes']['proprete'] === ['note' => 4, 'com' => 'net']
    && $ev['notes']['metier']['note'] === null && $ev['notes']['client']['note'] === 5 && mb_strlen($ev['notes']['client']['com']) === 500 && !isset($ev['notes']['inconnu']) && count($ev['notes']) === 6, json_encode($ev));
verifie('la forme envoyée par la tablette ({ notes: … }) se lit comme les axes directs', viEvaluation(['notes' => ['normes' => ['note' => 3, 'com' => 'ok']]], 'x')['notes']['normes'] === ['note' => 3, 'com' => 'ok']);
verifie('rien de noté : pas d’évaluation', viEvaluation(['proprete' => ['note' => 0, 'com' => 'texte']], 'x') === null && viEvaluation('n’importe quoi', 'x') === null);
verifie('la moyenne des notes données, à une décimale', suEvalMoyenne(['a' => ['note' => 4], 'b' => ['note' => 3], 'c' => ['note' => null]]) === 3.5 && suEvalMoyenne([]) === null);
$notes = ['proprete' => ['note' => 4, 'com' => 'Comptoir net'], 'metier' => ['note' => 3, 'com' => ''], 'management' => ['note' => 2, 'com' => 'Pas de briefing'],
    'commercial' => ['note' => 3, 'com' => ''], 'client' => ['note' => 5, 'com' => ''], 'normes' => ['note' => 4, 'com' => '']];
$prec = ['le' => '2026-10-24', 'notes' => ['proprete' => ['note' => 3], 'metier' => ['note' => 3], 'management' => ['note' => 3], 'commercial' => ['note' => 2], 'client' => ['note' => 4], 'normes' => ['note' => 3]]];
$svg = suEvalRadarSvg($notes, $prec, 'nl');
verifie('le radar : six libellés dans la langue, cette visite et la précédente en pointillé', substr_count($svg, '<polygon') === 7 && str_contains($svg, 'Naleving van de normen') && str_contains($svg, 'stroke-dasharray'));
verifie('le radar s’élargit pour le plus long libellé de côté', (int) preg_replace('/.*viewBox="0 0 (\d+) .*/s', '$1', suEvalRadarSvg($notes, null, 'nl')) > (int) preg_replace('/.*viewBox="0 0 (\d+) .*/s', '$1', suEvalRadarSvg($notes, null, 'fr')));
$e = static fn ($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$h = suEvalHtml(['notes' => $notes, 'precedent' => $prec], 'fr', $e);
verifie('dans le rapport : la moyenne, l’écart à la précédente, chaque axe et son commentaire', str_contains($h, 'Évaluation rapide') && str_contains($h, '3,5') && str_contains($h, '+0,5')
    && str_contains($h, 'Pas de briefing') && str_contains($h, '−1') && str_contains($h, '<svg'));
verifie('sans précédente : « première évaluation » ; sans évaluation : rien', str_contains(suEvalHtml(['notes' => $notes, 'precedent' => null], 'fr', $e), 'première évaluation') && suEvalHtml(null, 'fr', $e) === '');
verifie('en néerlandais dans le rapport de Halle', str_contains(suEvalHtml(['notes' => $notes, 'precedent' => null], 'nl', $e), 'Snelle evaluatie'));

echo "\nRepères sur les photos de la tablette (05/11/2026)\n";
$sans = suPhotoReperesHtml('data:image/jpeg;base64,AAAA', [], 'fr');
verifie('une photo sans repère reste une vignette', str_contains($sans, 'width:31%') && !str_contains($sans, 'position:absolute'));
$avec = suPhotoReperesHtml('data:image/jpeg;base64,AAAA', [['n' => 1, 'x' => 0.1, 'y' => 0.2, 'l' => 0.3, 'h' => 0.25, 'niveau' => 2, 'txt' => 'Grilles vides à 11 h'],
    ['n' => 2, 'x' => 0.6, 'y' => 0.1, 'l' => 0.2, 'h' => 0.2, 'niveau' => 4, 'txt' => '']], 'nl');
verifie('une photo annotée : en grand, ses cadres numérotés, chaque remarque et sa gravité dans la langue du magasin', str_contains($avec, 'width:48%') && substr_count($avec, 'border-radius:4px;box-sizing:border-box') === 2
    && str_contains($avec, 'left:10.00%;top:20.00%;width:30.00%;height:25.00%') && str_contains($avec, 'Grilles vides à 11 h') && str_contains($avec, 'groot') && str_contains($avec, 'in orde') && str_contains($avec, '2px dashed'));

echo "\nL'équipe en poste (05/11/2026)\n";
require_once __DIR__ . '/../src/visites_equipe.php';
$pe = viPersonnel(['personnes' => [['emp' => 12, 'nom' => ' Lina V. ', 'heures' => '04:00 – 12:00', 'note' => 4, 'tenue' => 1, 'sbam' => 0, 'xp' => 7, 'com' => 'Accueil souriant'],
    ['emp' => 13, 'nom' => 'Tom C.', 'vu' => false, 'note' => 5, 'tenue' => 1, 'com' => 'ne doit pas rester'], ['nom' => '', 'note' => 3], ['emp' => 14, 'nom' => 'Emma D.', 'note' => 9]]], 'Loic V.');
verifie('chaque personne : la note de 1 à 5, les contrôles Oui / Non seulement, la remarque', $pe !== null && $pe['personnes'][0] === ['emp' => 12, 'nom' => 'Lina V.', 'heures' => '04:00 – 12:00', 'vu' => true, 'note' => 4, 'com' => 'Accueil souriant', 'tenue' => 1, 'sbam' => 0, 'xp' => null], json_encode($pe, JSON_UNESCAPED_UNICODE));
verifie('« pas vue » : ni note, ni contrôle, ni remarque ; sans nom : écartée ; note hors bornes : vide', $pe['personnes'][1]['vu'] === false && $pe['personnes'][1]['note'] === null && $pe['personnes'][1]['tenue'] === null && $pe['personnes'][1]['com'] === ''
    && count($pe['personnes']) === 3 && $pe['personnes'][2]['note'] === null);
verifie('rien de noté pour personne : pas de note d’équipe', viPersonnel([['nom' => 'Emma D.']], 'x') === null && viPersonnel('?', 'x') === null);
verifie('trois contrôles éclair : tenue, SBAM, expérience client', array_column(VI_EQUIPE_CHECKS, 'k') === ['tenue', 'sbam', 'xp']);

echo "\nLe SMS de la validation : au franchisé, copie à Sam (11/11/2026)\n";
require_once __DIR__ . '/../../shared/src/sms.php';
// Doublures : les seuils des visites, l'adresse du cockpit, le fournisseur SMSAPI qui note ce qu'il envoie.
function viSeuils(): array { return ['escaladeJours' => 3]; }
function rapBaseUrl(): string { return 'https://cockpit.test/'; }
final class MdSms
{
    public static array $envois = [];
    public static bool $ok = true;
    public static function configured(): bool { return true; }
    public static function envoyer(string $tel, string $texte, string $from = ''): array { self::$envois[] = [$tel, $texte]; return self::$ok ? [true, 'sms-1'] : [false, 'pays bloqué']; }
}
$REGLAGES['visitesJeton'] = 'jeton-de-test';
$gsm7 = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
$horsGsm = [];
foreach (array_keys(SU_LANGUES) as $l) {
    foreach ([0, 1, 3] as $n) {
        $t = suSmsTexte(['shop_id' => '4', 'prevu_le' => '2026-10-24'], $n, $l);
        foreach (mb_str_split($t) as $c) { if (!str_contains($gsm7, $c)) { $horsGsm[] = "$l:$c"; } }
    }
}
verifie('le SMS dans les quatre langues : sans caractère hors de l’alphabet GSM (160 par SMS)', $horsGsm === [], implode(' ', array_unique($horsGsm)));
$t = suSmsTexte(['shop_id' => '4', 'prevu_le' => '2026-10-24'], 3, 'fr');
verifie('le SMS dit la visite, le magasin, les points et le lien de sa page', str_contains($t, '24/10') && str_contains($t, '(Halle)') && str_contains($t, '3 points à travailler') && str_contains($t, 'https://cockpit.test/suivi/?shop=4&jeton=' . suJeton('4')), $t);
// GET /suivi/preparation et /suivi/rapport lus par Trooper (R31) : l'aperçu du courriel reste, le jeton du lien non.
require_once __DIR__ . '/../../shared/src/trooper_service.php';
$apercu = suRendre(suModele('annonce', 'fr'), ['date' => 'lundi 26 octobre', 'heure' => '10:00', 'magasin' => 'Halle', 'consultant' => 'Sam', 'type' => 'Régulière',
    'sujets' => ['La vitrine'], 'lien' => suLien('4')], 'fr');
$lu = trooperExpurger('/suivi/preparation', ['odj' => ['sujet' => $apercu['sujet'], 'texte' => $apercu['texte']]]);
verifie('l’aperçu de l’annonce porte le lien de la page du franchisé (le cockpit)', str_contains($apercu['texte'], suLien('4')));
verifie('lu par Trooper : l’aperçu sans le jeton de la page, le reste du texte gardé', !str_contains($lu['odj']['texte'], suJeton('4'))
    && str_contains($lu['odj']['texte'], 'https://cockpit.test/suivi/?shop=4&jeton=…') && str_contains($lu['odj']['texte'], 'La vitrine') && $lu['odj']['sujet'] === $apercu['sujet'], $lu['odj']['texte']);
$apercu = suRendre(suModele('rapport', 'nl'), ['date' => 'maandag 26 oktober', 'magasin' => 'Halle', 'consultant' => 'Sam', 'type' => 'Regulier', 'phrase' => 'Goed.',
    'points' => [], 'piece' => '', 'outils_titre' => '', 'outils' => '', 'rappel' => '', 'lien' => suLien('4')], 'nl');
verifie('lu par Trooper : l’aperçu du rapport (nl) sans le jeton de la page', str_contains($apercu['texte'], suJeton('4'))
    && !str_contains((string) json_encode(trooperExpurger('/suivi/rapport', ['apercu' => $apercu])), suJeton('4')));
verifie('aucun point, un point : la phrase suit',str_contains(suSmsTexte(['shop_id' => '4', 'prevu_le' => '2026-10-24'], 0, 'nl'), 'geen werkpunten') && str_contains(suSmsTexte(['shop_id' => '4', 'prevu_le' => '2026-10-24'], 1, 'de'), ': 1 Arbeitspunkt.'));
verifie('un numéro belge tapé à la main se lit, un texte non', smsNorme('0476 12 34 56') === '+32476123456' && smsNorme('+32 476/12.34.56') === '+32476123456' && smsNorme('pas de numéro') === null && smsNorme('') === null);
verifie('le fournisseur des alertes de leads sert d’abord', smsFournisseur() === 'smsapi');

$GLOBALS['DB_ROW'] = static fn (string $sql, array $a): ?array => str_contains($sql, 'mar_md_shop') && $a === ['2'] ? ['sms_tel' => '0470 11 22 33'] : null;
$REGLAGES['suiviRegles'] = ['magasins' => ['4' => ['tel' => '0476 12 34 56']], 'sms' => ['actif' => true, 'copie' => [['nom' => 'Sam', 'tel' => '0470 00 00 01'], ['nom' => 'sans numéro', 'tel' => ' ']]]];
verifie('le GSM de Qui fait quoi d’abord, puis celui des alertes de leads, sinon aucun', suTel('4') === ['tel' => '+32476123456', 'source' => 'Qui fait quoi'] && suTel('2') === ['tel' => '+32470112233', 'source' => 'alertes SMS des leads'] && suTel('9')['tel'] === null);
verifie('une copie sans numéro tombe', suRegles()['sms']['copie'] === [['nom' => 'Sam', 'tel' => '0470 00 00 01']]);

$v = ['id' => 7, 'shop_id' => '4', 'prevu_le' => '2026-10-24'];
MdSms::$envois = [];
$r = suSmsRapport($v, 2);
verifie('le franchisé reçoit le SMS dans sa langue, Sam la copie qui dit à qui il est parti', $r['envoye'] && $r['langue'] === 'nl' && count(MdSms::$envois) === 2
    && MdSms::$envois[0][0] === '+32476123456' && str_contains(MdSms::$envois[0][1], '2 werkpunten')
    && MdSms::$envois[1][0] === '+32470000001' && MdSms::$envois[1][1] === 'Copie du SMS envoyé à Halle (+32476123456) : ' . MdSms::$envois[0][1]
    && $r['copies'] === [['nom' => 'Sam', 'envoye' => true, 'motif' => null]], json_encode([$r, MdSms::$envois], JSON_UNESCAPED_UNICODE));
MdSms::$envois = []; MdSms::$ok = false;
$r = suSmsRapport($v, 2);
verifie('le SMS du franchisé ne part pas : pas de copie, le motif remonte', !$r['envoye'] && $r['motif'] === 'pays bloqué' && count(MdSms::$envois) === 1 && $r['copies'] === []);
MdSms::$envois = []; MdSms::$ok = true;
$r = suSmsRapport(['shop_id' => '9'] + $v, 2);
verifie('sans GSM : rien ne part, l’écran dit où le régler', !$r['envoye'] && str_contains($r['motif'], 'Qui fait quoi') && MdSms::$envois === []);
$REGLAGES['suiviRegles']['sms']['actif'] = false;
$r = suSmsRapport($v, 2);
verifie('SMS coupés dans Qui fait quoi : rien ne part', !$r['envoye'] && MdSms::$envois === []);
unset($REGLAGES['suiviRegles'], $GLOBALS['DB_ROW']);
verifie('par défaut : le SMS part, sans copie tant qu’aucun numéro n’est donné', suRegles()['sms'] === ['actif' => true, 'copie' => []]);

echo "\nLes outils de gestion (17/11/2026)\n";
verifie('sept outils, libellés dans les quatre langues', count(viOutilsListe()) === 7 && !array_filter(viOutilsListe(), static fn ($o) => !isset($o['fr'], $o['nl'], $o['en'], $o['de'], $o['aide'])));
$og = viOutils(['items' => ['tresorerie' => ['v' => 'part', 'com' => '  plus tenu  ', 'lu' => 'maj 02/11'], 'commandes' => ['v' => 'ko', 'com' => str_repeat('x', 600)],
    'etiq_produits' => ['v' => 'ok'], 'taches' => ['v' => 'na'], 'soir' => ['v' => 'peut-être'], 'inconnu' => ['v' => 'ok']], 'rappelLu' => '2026-11-17T10:12:00'], 'Loic V.');
verifie('les verdicts connus seulement, les outils connus, la remarque nettoyée et bornée, le rappel horodaté', $og !== null && $og['n'] === 4 && $og['items']['tresorerie'] === ['v' => 'part', 'com' => 'plus tenu', 'lu' => 'maj 02/11']
    && $og['items']['soir']['v'] === null && mb_strlen($og['items']['commandes']['com']) === 500 && !isset($og['items']['inconnu']) && count($og['items']) === 7 && $og['rappelLu'] === '2026-11-17 10:12:00', json_encode($og));
verifie('le score : suivi 1, en partie ½, pas suivi 0, sans objet hors calcul', $og['score'] === 50 && viOutilsScore([['v' => 'na']]) === null && viOutilsScore([['v' => 'ok'], ['v' => 'ok']]) === 100, (string) $og['score']);
verifie('rien de jugé : pas d’audit ; un rappel mal daté : ignoré', viOutils(['items' => ['tresorerie' => ['v' => '']]], 'x') === null && viOutils('n’importe quoi', 'x') === null
    && viOutils(['items' => ['taches' => ['v' => 'ok']], 'rappelLu' => 'hier'], 'x')['rappelLu'] === null);
verifie('le rappel, dans les quatre langues, avec « aucun effort »', str_contains(viOutilsRappel('fr'), 'aucun effort ne sera fait de la part de la marque') && str_contains(viOutilsRappel('nl'), 'geen enkele inspanning')
    && str_contains(viOutilsRappel('en'), 'no effort') && str_contains(viOutilsRappel('de'), 'keinerlei') && viOutilsRappel('xx') === viOutilsRappel('fr'));
$o = ['items' => $og['items'], 'score' => $og['score'], 'precedent' => ['le' => '2026-10-26', 'score' => 71], 'rappelLu' => null];
verifie('le titre : le score et la précédente, dans la langue', suOutilsTitre($o, 'fr') === 'Le respect des outils de gestion : 50 / 100 (visite précédente : 71)' && str_contains(suOutilsTitre($o, 'nl'), 'vorig bezoek : 71'), suOutilsTitre($o, 'fr'));
$lc = suOutilsCourriel($o, 'fr');
verifie('les lignes du courriel : les outils jugés, dans l’ordre, avec leur remarque', count($lc) === 4 && $lc[0] === '◐ Plan de trésorerie : en partie — plus tenu' && str_starts_with($lc[1], '✗ Les commandes dans l’ordinateur : pas suivi')
    && $lc[3] === '– Le suivi des tâches et des checklists : sans objet', json_encode($lc, JSON_UNESCAPED_UNICODE));
$h = suOutilsHtml($o, 'fr', $e);
verifie('dans le rapport : le score, chaque outil, la remarque, le rappel encadré', str_contains($h, 'Les outils de gestion') && str_contains($h, '>50<') && str_contains($h, 'visite précédente (26/10) : 71')
    && str_contains($h, 'plus tenu') && str_contains($h, 'aucun effort ne sera fait') && str_contains($h, '(i)'));
verifie('sans audit, le rapport porte quand même le rappel', str_contains(suOutilsHtml(null, 'nl', $e), 'geen enkele inspanning'));
$m = suModele('rapport', 'fr');
verifie('le modèle livré du rapport a le bloc des outils et le rappel, dans les quatre langues', !array_filter(array_keys(SU_LANGUES), static fn ($l) => !str_contains(suModele('rapport', $l)['corps'], "{outils_titre}\n\n{outils}\n\n{rappel}")));
$vx = ['date' => 'mardi 17 novembre 2026', 'consultant' => 'Loic V.', 'type' => 'Régulière', 'phrase' => 'Bien tenue.', 'points' => ['P1 · Encoder les commandes'], 'piece' => '', 'lien' => 'https://x.test/suivi/',
    'outils_titre' => suOutilsTitre($o, 'fr') . ' :', 'outils' => $lc, 'rappel' => viOutilsRappel('fr'), 'magasin' => 'Halle'];
$r = suRendre($m, $vx, 'fr');
verifie('le courriel : le titre, les lignes en puces, le rappel encadré en gras, avant le lien', str_contains($r['html'], 'Le respect des outils de gestion : 50 / 100') && str_contains($r['html'], '<li style="margin:0 0 4px">◐ Plan de trésorerie')
    && str_contains($r['html'], 'border-left:4px solid #8D1D2C') && str_contains($r['texte'], '(i) Les outils de gestion mis en place') && strpos($r['texte'], '(i) ') < strpos($r['texte'], 'https://x.test/suivi/'));
$r = suRendre($m, ['outils_titre' => '', 'outils' => ''] + $vx, 'fr');
verifie('sans audit à cette visite : ni titre ni lignes, le rappel reste', !str_contains($r['texte'], 'Le respect des outils') && !str_contains($r['texte'], '{outils') && str_contains($r['texte'], '(i) Les outils de gestion'));
$t = suModeleAvecRappel(['sujet' => 's', 'corps' => "Bonjour,\n\n{points}\n\nL’équipe"]);
verifie('un modèle réécrit avant le 17/11 reçoit le bloc et le rappel avant sa signature', $t['corps'] === "Bonjour,\n\n{points}\n\n{outils_titre}\n\n{outils}\n\n{rappel}\n\nL’équipe", $t['corps']);
verifie('un modèle qui a déjà {rappel} reste tel quel', suModeleAvecRappel(['corps' => "A\n\n{rappel}\n\nB"])['corps'] === "A\n\n{rappel}\n\nB");
verifie('l’aperçu du modèle montre un audit d’exemple et le rappel', str_contains(suRendre(suModele('rapport', 'de'), suOutilsExemple('de') + $vx, 'de')['texte'], 'keinerlei Entgegenkommen'));

echo "\nLe dossier de la tablette\n";
$blocsT = [['cle' => 'sante', 'lignes' => ['CA du mois'], 'cockpit' => false], ['cle' => 'msp', 'lignes' => []], ['cle' => 'meteo', 'lignes' => ['moral 4 / 5']],
    ['cle' => 'fil', 'lignes' => ['18/11 · Problème de gestion · Invendus'], 'cockpit' => true]];
verifie('par défaut : tout part, sauf le client mystère sans relevé et le fil du franchisé', array_column(suDossierTablette($blocsT, []), 'cle') === ['sante', 'meteo']);
verifie('le fil du franchisé ne part jamais sur la tablette, même coché', !in_array('fil', array_column(suDossierTablette($blocsT, ['fil' => true, 'msp' => true]), 'cle'), true));
verifie('un bloc retiré par le bureau ne part pas', array_column(suDossierTablette($blocsT, ['sante' => false]), 'cle') === ['meteo']);

echo "\nLes visites non signées, à effacer (19/11/2026)\n";
$jour = '2026-11-19';
$vNs = static fn (string $statut, string $le, ?string $rap = null): array => ['statut' => $statut, 'prevu_le' => $le, 'rapport_statut' => $rap];
verifie('à venir, prévue aujourd’hui ou plus tard', suNonSigneeGroupe($vNs('planifiee', '2026-11-19'), false, $jour) === 'avenir' && suNonSigneeGroupe($vNs('confirmee', '2026-12-02'), false, $jour) === 'avenir');
verifie('date passée sans avoir été faite', suNonSigneeGroupe($vNs('planifiee', '2026-11-18'), false, $jour) === 'passee');
verifie('en cours sur la tablette', suNonSigneeGroupe($vNs('en_cours', '2026-11-19'), false, $jour) === 'cours');
verifie('terminée sans signature, brouillon du rapport au bureau', suNonSigneeGroupe($vNs('terminee', '2026-11-17', 'brouillon'), false, $jour) === 'terminee');
verifie('le rapport parti, ou une vieille visite sans brouillon : plus dans la liste', suNonSigneeGroupe($vNs('terminee', '2026-11-17', 'envoye'), false, $jour) === null
    && suNonSigneeGroupe($vNs('terminee', '2026-09-17'), false, $jour) === null);
verifie('signée ou annulée : plus dans la liste', suNonSigneeGroupe($vNs('terminee', '2026-11-17', 'brouillon'), true, $jour) === null && suNonSigneeGroupe($vNs('en_cours', '2026-11-19'), true, $jour) === null
    && suNonSigneeGroupe($vNs('annulee', '2026-11-25'), false, $jour) === null);
verifie('sans base : la liste est vide, pas d’erreur', suNonSignees() === [] && suNonSignees('c1') === []);

// Les absences de Mon équipe dans l'équipe de la visite (27/11/2026, panel/src/equipe_absences.php) : le planning du jour
// par l'API de TF Buddy (18/12/2026 : plus de repli sur la table franchisee_employee_schedule), et les absences payées du jour.
function eqaAbsencesDuJour(array $shops, string $date): array { return ['id' => [], 'cle' => ['4' => ['13|07:00' => 'cp', '14|06:00' => 'maladie']]]; }
// Un PanelApi de banc, déclaré ici seulement : configuré le temps de ce test.
if (!class_exists('PanelApi')) {
    final class PanelApi {
        public static bool $on = false; public static ?array $sch = null; public static array $lus = [];
        public static function configured(): bool { return self::$on; }
        public static function getParallele(array $chemins, int $n = 2): array { self::$lus = array_merge(self::$lus, array_values($chemins)); return ['sch' => self::$sch, 'emp' => []]; }
        public static array $sonde = [];
        public static function sondeGet(string $p, int $t = 12): array { self::$lus[] = $p; foreach (self::$sonde as $re => $c) { if (preg_match($re, $p)) { return ['code' => 200, 'corps' => $c]; } } return ['code' => 500, 'corps' => null]; }
        public static function __callStatic(string $m, array $a): mixed { return null; }
    }
}
function analyseListe(mixed $r): array { return is_array($r) ? (array_is_list($r) ? $r : (array) ($r['data'] ?? [])) : []; }
$GLOBALS['DB_ROWS'] = static function ($sql, $a) { if (str_contains($sql, 'franchisee_employee_schedule')) { throw new RuntimeException('lecture SQL du planning'); } return []; };
PanelApi::$on = true;
PanelApi::$sch = [
    ['id_schedule' => 1, 'id_employee' => 12, 'display_name' => 'Lina V.', 'start_hour' => '06:00:00', 'end_hour' => '13:00:00', 'work_date' => '2026-11-19', 'id_shop' => 4],
    ['id_schedule' => 2, 'id_employee' => 13, 'display_name' => 'Emma D.', 'start_hour' => '07:00:00', 'end_hour' => '14:00:00', 'work_date' => '2026-11-19', 'id_shop' => 4],
    ['id_schedule' => 3, 'id_employee' => 14, 'display_name' => 'Max P.', 'start_hour' => '06:00:00', 'end_hour' => '10:00:00', 'work_date' => '2026-11-19', 'id_shop' => 4],
    ['id_schedule' => 4, 'id_employee' => 14, 'display_name' => 'Max P.', 'start_hour' => '15:00:00', 'end_hour' => '19:00:00', 'work_date' => '2026-11-19', 'id_shop' => 4]];
$EQV = viEquipeJour(4, '2026-11-19');
verifie('la visite : le planning vient de TF Buddy (/shops/4/schedule), pas de la table', $EQV['source'] === 'panel' && in_array('/shops/4/schedule?date=2026-11-19', PanelApi::$lus, true), json_encode($EQV, JSON_UNESCAPED_UNICODE));
$parV = array_column($EQV['personnes'], null, 'nom');
verifie('la visite : une absence de Mon équipe, avec son motif, sans créneau de présence', ($parV['Emma D.']['absence'] ?? null) === 'cp' && $parV['Emma D.']['creneaux'] === [] && $parV['Emma D.']['absHeures'] === [['07:00', '14:00']], json_encode($EQV, JSON_UNESCAPED_UNICODE));
verifie('la visite : présente à un autre service ce jour-là, elle compte présente', !isset($parV['Max P.']['absence']) && $parV['Max P.']['creneaux'] === [['15:00', '19:00']]);
verifie('la visite : les absentes en dernier, les autres par heure d’arrivée', array_column($EQV['personnes'], 'nom') === ['Lina V.', 'Max P.', 'Emma D.'], json_encode(array_column($EQV['personnes'], 'nom')));
PanelApi::$sch = null;
$EQ0 = viEquipeJour(4, '2026-11-20');
verifie('TF Buddy muet : planning indisponible, aucun repli sur la table', $EQ0['source'] === null && $EQ0['personnes'] === [] && $EQ0['erreur'] === 'planning du panel indisponible', json_encode($EQ0, JSON_UNESCAPED_UNICODE));
// Les outils de la visite par l'API (18/12/2026, lot A) : commandes clients et fournisseurs, plus de lecture de tables.
$GLOBALS['DB_ROWS'] = static function ($sql, $a) { if (preg_match('/client_order|material_order/', $sql)) { throw new RuntimeException('lecture SQL des commandes'); } return []; };
$GLOBALS['DB_ROW'] = $GLOBALS['DB_ROWS'];
$dmT = static fn (?string $d): string => $d ? date('d/m', strtotime($d)) : '';
PanelApi::$sonde = ['~/shops/4/client-orders\?date_from=2026-11-19$~' => [
    ['pick_up_datetime' => '2026-12-10 10:00:00', 'order_status' => 'picked_up', 'issuing_timestamp' => '2026-12-10 10:05:00'],
    ['pick_up_datetime' => '2026-12-15 11:00:00', 'order_status' => 'new', 'issuing_timestamp' => null, 'non_collection_id_reason' => null],
    ['pick_up_datetime' => '2026-12-22 09:00:00', 'order_status' => 'new', 'issuing_timestamp' => null]],
  '~/consultant/shops/4/material-orders$~' => ['orders' => [['order_date' => '2026-12-12'], ['order_date' => '2026-12-16']], 'suppliers' => [], 'summary' => []]];
$oc = viOutilLire('commandes', 4, '4', '2026-12-19', $dmT);
verifie('outils : commandes clients par /shops/{s}/client-orders, une passée encore ouverte', $oc['etat'] === 'att' && str_starts_with($oc['texte'], '3 commandes encodées sur 30 jours · 1 passée encore ouverte · la dernière pour le 22/12'), json_encode($oc, JSON_UNESCAPED_UNICODE));
$of = viOutilLire('fournisseurs', 4, '4', '2026-12-19', $dmT);
verifie('outils : commandes fournisseurs par /consultant/shops/{s}/material-orders', $of['etat'] === 'ok' && $of['texte'] === '2 commandes fournisseur en cours au panel · la dernière passée le 16/12', json_encode($of, JSON_UNESCAPED_UNICODE));
PanelApi::$sonde = [];
$o0 = viOutilLire('fournisseurs', 4, '4', '2026-12-19', $dmT);
verifie('outils : TF Buddy muet, dit tel quel, sans repli sur la base', $o0['etat'] === null && str_contains($o0['texte'], 'TF Buddy ne répond pas'), json_encode($o0, JSON_UNESCAPED_UNICODE));
unset($GLOBALS['DB_ROW']);
PanelApi::$on = false;
unset($GLOBALS['DB_ROWS']);

// --- le lien de visio dans l'ordre du jour -------------------------------------------
echo "Lien de visio\n";
$vv = ['prevu_le' => '2026-12-16', 'debut_h' => '09:30', 'duree_min' => 120, 'type_code' => 'bilan', 'consultant_nom' => 'Sam V.', 'mode' => 'visio', 'visio_lien' => 'https://meet.google.com/abc-defg-hij'];
$r = suRendre(suAvecVisio(suModeles()['annonce']['textes']['fr']), suVarsVisite($vv, 'fr', ['points' => []]) + ['magasin' => 'Halle', 'lien' => 'https://x.test/suivi/'], 'fr');
verifie('l’ordre du jour en visio donne le lien', str_contains($r['texte'], 'La visite se fait en visioconférence : https://meet.google.com/abc-defg-hij') && str_contains($r['html'], 'href="https://meet.google.com/abc-defg-hij"'), $r['texte']);
$r = suRendre(suModeles()['annonce']['textes']['fr'], suVarsVisite(['mode' => 'sur_place', 'visio_lien' => null] + $vv, 'fr', ['points' => []]) + ['magasin' => 'Halle', 'lien' => 'https://x.test/suivi/'], 'fr');
verifie('sur place, rien sur la visio', !str_contains($r['texte'], 'visioconférence') && !str_contains($r['texte'], '{visio}'), $r['texte']);
verifie('une visio sans lien ne dit rien', suVarsVisite(['visio_lien' => ''] + $vv, 'fr', ['points' => []])['visio'] === '');
$m = suAvecVisio(['sujet' => 'x', 'corps' => "Bonjour,\n\nType : {type}.\n\nÀ bientôt"]);
verifie('un modèle réglé sans {visio} le reçoit après le type', $m['corps'] === "Bonjour,\n\nType : {type}.\n\n{visio}\n\nÀ bientôt", $m['corps']);
verifie('sans {type}, {visio} va à la fin', suAvecVisio(['sujet' => 'x', 'corps' => "A\n\nB"])['corps'] === "A\n\nB\n\n{visio}");
verifie('un modèle qui a déjà {visio} ne change pas', suAvecVisio(['sujet' => 'x', 'corps' => "A {visio}"])['corps'] === 'A {visio}');
verifie('les quatre langues du modèle livré ont {visio}', count(array_filter(['fr', 'nl', 'en', 'de'], fn ($l) => str_contains(suModelesDefaut()['annonce']['textes'][$l]['corps'], '{visio}'))) === 4);
verifie('le modèle livré est déjà ce que suAvecVisio produit', array_reduce(['fr', 'nl', 'en', 'de'], fn ($c, $l) => $c && suAvecVisio(suModelesDefaut()['annonce']['textes'][$l]) === suModelesDefaut()['annonce']['textes'][$l], true));
verifie('la variable {visio} est déclarée', in_array('visio', suModelesDefaut()['annonce']['vars'], true));
foreach (['nl' => 'Het bezoek gebeurt via videoconferentie: ', 'en' => 'The visit takes place by video call: ', 'de' => 'Der Besuch findet per Videokonferenz statt: '] as $l => $ph) {
    verifie("la phrase de visio en $l", suVarsVisite($vv, $l, ['points' => []])['visio'] === $ph . 'https://meet.google.com/abc-defg-hij');
}
verifie('le modèle servi à l’envoi contient {visio}', str_contains(suModele('annonce', 'nl')['corps'], '{visio}'));

// --- Qui fait quoi : une visio reste annoncée ----------------------------------------
echo "\nQui fait quoi et la visio\n";
ensureSuivi();
$ECRITS = []; $CORPS = ['types' => ['msp' => false, 'flash' => false]]; http_response_code(200);
$r = wr_suivi_regles();
verifie('rendre une visio inopinée est refusé', http_response_code() === 422 && ($r['error'] ?? '') === 'Une visio est toujours annoncée', json_encode($r));
verifie('rien n’est écrit après le refus (même pas l’autre type)', $ECRITS === [], implode(',', $ECRITS));
$ECRITS = []; $CORPS = ['types' => ['msp' => true, 'flash' => false]]; http_response_code(200);
try { $r = wr_suivi_regles(); } catch (Throwable $e) { $r = ['exception' => $e->getMessage()]; }
verifie('annoncer une visio n’est pas refusé', http_response_code() === 200 && !isset($r['error']) && in_array('suiviRegles', $ECRITS, true), json_encode($r));

// Un mode ou un lien de visio changé après l'ordre du jour : l'ordre du jour repart, à jour (Sam, 09/12/2026).
$SMTP_ON = true; $PARTIS = [];
$REGLAGES['suiviRegles'] = ['magasins' => ['2' => ['email' => 'franchise@example.test', 'langue' => 'fr']]];
$avant = ['id' => 7, 'shop_id' => '2', 'statut' => 'planifiee', 'prevu_le' => '2026-12-16', 'debut_h' => '09:30', 'duree_min' => 120, 'type_code' => 'reguliere', 'consultant_nom' => 'Consultant A', 'annoncee' => 1, 'odj_envoye_le' => '2026-12-09 08:00:00', 'mode' => 'visio', 'visio_lien' => 'https://meet.google.com/abc-defg-hij'];
$apres = ['visio_lien' => 'https://meet.google.com/xyz-xyzx-xyz'] + $avant;
$r = suApresChangement($avant, $apres);
verifie('un lien changé après l’ordre du jour le fait repartir avec le nouveau lien', ($r['envoye'] ?? false) === true && count($PARTIS) === 1 && str_contains($PARTIS[0]['html'], 'https://meet.google.com/xyz-xyzx-xyz') && !str_contains($PARTIS[0]['html'], 'abc-defg-hij'), json_encode($r));
$PARTIS = [];
$r = suApresChangement($avant, ['mode' => 'sur_place', 'visio_lien' => null] + $avant);
verifie('repasser sur place après l’ordre du jour le fait repartir, sans lien', count($PARTIS) === 1 && !str_contains($PARTIS[0]['html'], 'visioconférence'), json_encode($r));
$PARTIS = [];
$r = suApresChangement(['odj_envoye_le' => null] + $avant, ['odj_envoye_le' => null] + $apres);
verifie('avant l’ordre du jour, rien ne part (il partira à J−n avec le lien)', $r === null && $PARTIS === []);
$PARTIS = [];
$r = suApresChangement($avant, $avant);
verifie('sans changement, rien ne part', $r === null && $PARTIS === []);
$PARTIS = [];
$r = suApresChangement($avant, ['visio_lien' => 'https://meet.google.com/xyz-xyzx-xyz', 'prevu_le' => '2026-12-17'] + $avant);
verifie('lien et date changés ensemble : un seul courriel, l’ordre du jour à jour', count($PARTIS) === 1 && str_contains($PARTIS[0]['html'], 'xyz-xyzx-xyz'), json_encode($r));
$SMTP_ON = false; unset($REGLAGES['suiviRegles']);

// --- les photos à envoyer avant une visio (lot 2, Task 7) -------------------------------
echo "\nPhotos avant la visio\n";
$ckPhotos = [['id' => 'produit', 'nom' => 'Produit', 'points' => [
    ['ref' => 'pain', 'libelle' => 'Pain blanc — tête, croûte, cuisson', 'libelle_nl' => 'Wit brood', 'photo' => true],
    ['ref' => 'sables', 'libelle' => 'Sablés — fraîcheur', 'photo' => false],
    ['ref' => 'frigo', 'libelle' => 'Frigo vitrine ≤ 4 °C', 'photo' => true, 'photoExigee' => true],
    ['ref' => 'affiche', 'libelle' => 'Affiche en place', 'type' => 'aucune', 'photo' => true]]]];
$vph = ['id' => 31, 'shop_id' => '2', 'statut' => 'planifiee', 'prevu_le' => '2026-12-16', 'debut_h' => '09:30', 'duree_min' => 90, 'type_code' => 'reguliere', 'consultant_nom' => 'Consultant A',
    'mode' => 'visio', 'visio_lien' => 'https://meet.google.com/abc-defg-hij', 'checklist' => json_encode($ckPhotos)];
$VISITES = [31 => $vph, 32 => ['id' => 32, 'mode' => 'sur_place'] + $vph, 33 => ['id' => 33, 'statut' => 'terminee'] + $vph];
$REGLAGES['visitesJeton'] = 'jeton-de-test';
$DB_ROWS = static fn (string $sql, array $a): array => str_contains($sql, 'con_visite_photo') ? array_map(static fn ($p) => ['point_ref' => $p['point_ref']], array_filter($GLOBALS['PHOTOS'], static fn ($p) => $p['visite_id'] === (int) $a[0] && $p['genre'] === 'avant_visio')) : [];
$PHOTOS = [['id' => 1, 'client_id' => 'x1', 'visite_id' => 31, 'point_ref' => 'pain', 'genre' => 'avant_visio', 'par' => 'franchise']];
$ph = suPhotosAvantVisio($vph, 'fr');
verifie('visio : photos à envoyer, une reçue', array_column($ph, 'ref') === ['pain', 'frigo', 'affiche'] && array_column($ph, 'recue') === [true, false, false]
    && $ph[0]['libelle'] === 'Pain blanc — tête, croûte, cuisson', json_encode($ph));
verifie('visio : le libellé suit la langue du magasin', suPhotosAvantVisio($vph, 'nl')[0]['libelle'] === 'Wit brood' && suPhotosAvantVisio($vph, 'nl')[1]['libelle'] === 'Frigo vitrine ≤ 4 °C');
$cle = ['shop' => '2', 'jeton' => suJeton('2')];

$CORPS = $cle + ['visite' => 32, 'ref' => 'pain', 'data' => 'data:image/png;base64,AAAA', 'client_id' => 'c1']; http_response_code(200);
$r = wr_suivi_franchise_photo_visio();
verifie('visio : photo refusée hors visio (409)', http_response_code() === 409 && count($PHOTOS) === 1, json_encode($r) . ' ' . http_response_code());
$CORPS['visite'] = 33; http_response_code(200); $r = wr_suivi_franchise_photo_visio();
verifie('visio : photo refusée pour une visite déjà faite (409)', http_response_code() === 409 && count($PHOTOS) === 1, json_encode($r));
$CORPS = ['jeton' => 'faux'] + $CORPS; $CORPS['visite'] = 31; http_response_code(200); $r = wr_suivi_franchise_photo_visio();
verifie('visio : photo refusée sans bon lien (403)', http_response_code() === 403 && count($PHOTOS) === 1);
$CORPS = $cle + ['visite' => 31, 'ref' => 'sables', 'data' => 'data:image/png;base64,AAAA', 'client_id' => 'c2']; http_response_code(200); $r = wr_suivi_franchise_photo_visio();
verifie('visio : un point sans photo est inconnu (404)', http_response_code() === 404 && count($PHOTOS) === 1);
$CORPS['visite'] = 99; $CORPS['ref'] = 'frigo'; http_response_code(200); $r = wr_suivi_franchise_photo_visio();
verifie('visio : une visite inconnue (404)', http_response_code() === 404 && count($PHOTOS) === 1);
$CORPS = $cle + ['visite' => 31, 'ref' => 'frigo', 'data' => 'data:image/png;base64,AAAA', 'client_id' => 'c3']; http_response_code(200);
$r = wr_suivi_franchise_photo_visio(); $r2 = wr_suivi_franchise_photo_visio();
verifie('visio : même client_id, une seule photo', ($r['ok'] ?? false) && ($r2['deja'] ?? false) && count($PHOTOS) === 2 && $PHOTOS[1]['genre'] === 'avant_visio' && $PHOTOS[1]['point_ref'] === 'frigo' && $PHOTOS[1]['par'] === 'franchise', json_encode($PHOTOS));
verifie('visio : la photo reçue est comptée', array_column(suPhotosAvantVisio($vph, 'fr'), 'recue') === [true, true, false]);

$vars = suVarsVisite($vph, 'fr', ['points' => []]);
verifie('annonce : {photos} dit combien, puis une ligne par photo', $vars['photos'] === "Avant la visio, envoyez ces 3 photos sur votre page (le lien en bas de ce courriel) :\n· Pain blanc — tête, croûte, cuisson\n· Frigo vitrine ≤ 4 °C\n· Affiche en place", $vars['photos']);
$vars['magasin'] = 'Corbais'; $vars['lien'] = 'https://x.test/suivi/';
$r = suRendre(suModele('annonce', 'fr'), $vars, 'fr');
verifie('annonce : {photos} listé en visio', str_contains($r['texte'], "ces 3 photos") && str_contains($r['texte'], "\n· Frigo vitrine ≤ 4 °C") && str_contains($r['html'], '· Frigo vitrine'), $r['texte']);
$vs = suVarsVisite(['mode' => 'sur_place', 'visio_lien' => null] + $vph, 'fr', ['points' => []]) + ['magasin' => 'Corbais', 'lien' => 'https://x.test/suivi/'];
$r = suRendre(suModele('annonce', 'fr'), $vs, 'fr');
verifie('annonce : {photos} vide sur place', $vs['photos'] === '' && !str_contains($r['texte'], 'photos') && !str_contains($r['texte'], '{photos}'), $r['texte']);
verifie('annonce : un modèle réglé avant reçoit {photos} après {visio}', suAvecPhotos(['sujet' => 'x', 'corps' => "A {type}\n\n{visio}\n\nB"])['corps'] === "A {type}\n\n{visio}\n\n{photos}\n\nB"
    && suAvecPhotos(['sujet' => 'x', 'corps' => 'A {photos}'])['corps'] === 'A {photos}');
verifie('annonce : les quatre langues du modèle livré ont {photos}, et la variable est déclarée', count(array_filter(['fr', 'nl', 'en', 'de'], fn ($l) => str_contains(suModelesDefaut()['annonce']['textes'][$l]['corps'], '{photos}'))) === 4 && in_array('photos', suModelesDefaut()['annonce']['vars'], true));
foreach (['nl', 'en', 'de'] as $l) { verifie("annonce : la phrase des photos en $l", str_contains(suVarsVisite($vph, $l, ['points' => []])['photos'], ' 3 '), suVarsVisite($vph, $l, ['points' => []])['photos']); }
verifie('annonce : en anglais, les photos s’envoient « via your page »', str_contains(suVarsVisite($vph, 'en', ['points' => []])['photos'], 'via your page'));

// --- un client_id rejoué depuis un autre magasin (revue finale du lot 2) ---------------------
echo "\nclient_id rejoué\n";
// La base vue par les deux routes : une photo par son client_id (comme con_visite_photo), un point du plan d'action par id et magasin.
$PLANS = [51 => ['id' => 51, 'shop_id' => '4', 'statut' => 'ouvert', 'point_ref' => 'vitrine', 'titre' => 'Vitrine pleine'], 52 => ['id' => 52, 'shop_id' => '2', 'statut' => 'ouvert', 'point_ref' => 'sol', 'titre' => 'Sol propre']];
$DB_ROW = static function (string $sql, array $a): ?array {
    if (str_contains($sql, 'FROM con_visite_photo WHERE client_id')) {
        foreach ($GLOBALS['PHOTOS'] as $p) { if ($p['client_id'] === $a[0]) { return $p; } }
        return null;
    }
    if (str_contains($sql, 'FROM con_visite_action WHERE id = ? AND shop_id = ?')) { $p = $GLOBALS['PLANS'][(int) $a[0]] ?? null; return $p !== null && $p['shop_id'] === $a[1] ? $p : null; }
    if (str_contains($sql, 'FROM con_visite_action WHERE id = ?')) { return $GLOBALS['PLANS'][(int) $a[0]] ?? null; }
    return null;
};
// Halle (4) a sa visio ; Corbais (2) a envoyé « c3 » (frigo, visite 31) plus haut.
$VISITES[41] = ['id' => 41, 'shop_id' => '4'] + $vph;
$cle4 = ['shop' => '4', 'jeton' => suJeton('4')];
$n = count($PHOTOS);
$CORPS = $cle4 + ['visite' => 41, 'ref' => 'frigo', 'data' => 'data:image/png;base64,AAAA', 'client_id' => 'c3']; http_response_code(200);
$r = wr_suivi_franchise_photo_visio();
verifie('photo-visio : le client_id d’un autre magasin → 409, rien de sa photo', http_response_code() === 409 && !isset($r['photo']) && !str_contains(json_encode($r), 'uploads')
    && count($PHOTOS) === $n, json_encode($r) . ' ' . http_response_code());
$CORPS = $cle + ['visite' => 31, 'ref' => 'pain', 'data' => 'data:image/png;base64,AAAA', 'client_id' => 'c3']; http_response_code(200);
$r = wr_suivi_franchise_photo_visio();
verifie('photo-visio : le même client_id pour un autre point → 409', http_response_code() === 409 && !isset($r['photo']) && count($PHOTOS) === $n, json_encode($r));
$CORPS = $cle + ['visite' => 31, 'ref' => 'frigo', 'data' => 'data:image/png;base64,AAAA', 'client_id' => 'c3']; http_response_code(200);
$r = wr_suivi_franchise_photo_visio();
verifie('photo-visio : rejoué par le même magasin pour le même point → la même photo', http_response_code() === 200 && ($r['deja'] ?? false) === true && ($r['photo']['id'] ?? 0) === 2
    && count($PHOTOS) === $n, json_encode($r));

// La correction : Corbais envoie la photo de son point 52 (« fr-1 ») ; Halle la rejoue pour son point 51.
$CORPS = $cle + ['plan' => 52, 'data' => 'data:image/png;base64,AAAA', 'client_id' => 'fr-1', 'commentaire' => '']; http_response_code(200);
$r = wr_suivi_franchise_correction();
$n = count($PHOTOS);
verifie('correction : la photo du magasin part', ($r['ok'] ?? false) === true && $PHOTOS[$n - 1]['client_id'] === 'fr-1' && $PHOTOS[$n - 1]['shop_id'] === '2' && $PHOTOS[$n - 1]['plan_id'] === 52, json_encode($r));
$CORPS = $cle4 + ['plan' => 51, 'data' => 'data:image/png;base64,AAAA', 'client_id' => 'fr-1', 'commentaire' => '']; http_response_code(200);
$r = wr_suivi_franchise_correction();
verifie('correction : le client_id d’un autre magasin → 409, son point reste ouvert, rien de l’autre photo', http_response_code() === 409 && !isset($r['plan']) && !isset($r['photo'])
    && !str_contains(json_encode($r), 'uploads') && count($PHOTOS) === $n, json_encode($r) . ' ' . http_response_code());
$CORPS = $cle + ['plan' => 52, 'data' => 'data:image/png;base64,AAAA', 'client_id' => 'fr-1', 'commentaire' => '']; http_response_code(200);
$r = wr_suivi_franchise_correction();
verifie('correction : rejouée par le même magasin pour le même point → la même photo, aucune en plus', http_response_code() === 200 && ($r['ok'] ?? false) === true && count($PHOTOS) === $n, json_encode($r));
unset($DB_ROWS, $DB_ROW, $VISITES[41]);

echo "\n$ok réussi(s), $ko en échec\n";
exit($ko === 0 ? 0 : 1);
