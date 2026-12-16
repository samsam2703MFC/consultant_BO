<?php
/**
 * Faux cockpit pour tools/test-sf-bascule.php (routeur de `php -S`, jamais sous Apache) : imite les routes
 * d'intégration du Suivi franchisé (`/formation/suivi-franchise/integration/*`).
 *   - sans le bon jeton (SF_FAUX_JETON) : 401 {"error":"jeton de service"}, comme le vrai ;
 *   - GET etat : {actif, migration, crmUrl}, servi même éteint (état lu dans le fichier SF_FAUX_ETAT) ;
 *   - GET dossiers/{n} : le dossier du fichier d'état, sinon 404 — comme le vrai (sf_dossier_lire), il porte son
 *     `id` ; un dossier sans `id` dans le fichier imite un cockpit d'avant (le CRM retombe sur la page des dossiers) ;
 *   - POST dossiers : le passage de relais (sf_dossier_recevoir) — 409 inactif cockpit éteint, 422 candidat, refus imposés
 *     par le fichier d'état (`refus` {candId: [code, erreur]}, `refusTous` [code, erreur]) ; sinon le dossier est créé
 *     une fois (`recus`), puis rendu à l'identique, `cree` faux ;
 *   - GET guide/{n}, formateurs/{n} : `guides` / `formateurs` du fichier d'état, sinon 404 (un guide porte points, lien,
 *     pin, ouverture et consultant {nom, email, telephone}, comme le vrai) ; GET emplacement/{n} :
 *     `emplacements`, sinon {ouverture: null, countdownId: null} — comme le vrai (sf_guide_lire, sf_formateurs_lire,
 *     sf_emplacement_lire) ;
 *   - DELETE dossiers/{n} et PUT dossiers/{n} {nom} : ce que le CRM demande (sf_dossier_supprimer, sf_dossier_maj) — un
 *     dossier de `existants` [candId…] : DELETE le retire, 200 {ok} ; PUT rend 200 {ok, id} ; inconnu : 404 introuvable ;
 *     refus imposés par `refusDemande` {candId: [code, erreur]} (PUT et DELETE) ; DELETE inconnu avec `?nom=` (l'effacement
 *     RGPD, sf_par_nom_supprimer) : 409 homonyme si `nomsDossiers` [nom…] le porte, sinon noté dans `effacesParNom` et
 *     200 {ok, sansDossier} ;
 *   - GET /formation/suivi-franchise/app/projet (la route publique de l'application, sans session) : 503
 *     suivi_franchise_eteint tant que `actif` est faux, 401 acces ensuite — comme le vrai (sfRoutePublique, app_route) ;
 *   - echo : rend ce qu'il a reçu ; lent : attend 3 s.
 * Chaque requête reçue est notée, une ligne JSON, dans SF_FAUX_JOURNAL.
 */
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }

$chemin = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// L'API du cockpit vit sous « /api/cockpit » (l'adresse de nl_cockpit_base) ou à la racine : les deux sont servies.
$chemin = (string) preg_replace('#^/api/cockpit(?=/)#', '', $chemin);
$methode = $_SERVER['REQUEST_METHOD'] ?? '';
$corps = (string) file_get_contents('php://input');
$recu = [
    'methode' => $methode,
    'uri' => $_SERVER['REQUEST_URI'] ?? '',
    'jeton' => $_SERVER['HTTP_X_SERVICE_TOKEN'] ?? null,
    'contentType' => $_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? null),
    'accept' => $_SERVER['HTTP_ACCEPT'] ?? null,
    'corps' => $corps,
];
if (($j = getenv('SF_FAUX_JOURNAL')) !== false && $j !== '') file_put_contents($j, json_encode($recu, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);

header('Content-Type: application/json; charset=utf-8');
if ($chemin === '/formation/suivi-franchise/app/projet') {
    $e = json_decode((string) @file_get_contents((string) getenv('SF_FAUX_ETAT')), true);
    if (!(is_array($e) && ($e['actif'] ?? false))) { http_response_code(503); echo '{"error":"suivi_franchise_eteint"}'; exit; }
    http_response_code(401); echo '{"error":"acces","message":"Saisissez votre code PIN."}'; exit;
}
$p = '/formation/suivi-franchise/integration';
if (!str_starts_with($chemin, "$p/")) { http_response_code(404); echo '{"error":"Route inconnue"}'; exit; }
$jeton = (string) ($_SERVER['HTTP_X_SERVICE_TOKEN'] ?? '');
if ($jeton === '' || !hash_equals((string) getenv('SF_FAUX_JETON'), $jeton)) { http_response_code(401); echo '{"error":"jeton de service"}'; exit; }

$etat = json_decode((string) @file_get_contents((string) getenv('SF_FAUX_ETAT')), true);
$etat = is_array($etat) ? $etat : [];
$reste = substr($chemin, strlen($p));

if ($methode === 'GET' && $reste === '/etat') {
    echo json_encode(['actif' => (bool) ($etat['actif'] ?? false), 'migration' => (bool) ($etat['migration'] ?? false), 'crmUrl' => 'https://crm.test/crm']);
    exit;
}
if ($methode === 'GET' && preg_match('#^/dossiers/(\d+)$#', $reste, $m)) {
    $d = $etat['dossiers'][$m[1]] ?? null;
    if (!is_array($d)) { http_response_code(404); echo '{"error":"Dossier inconnu"}'; exit; }
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}
// Les lectures du CRM basculé (sf_guide_lire, sf_formateurs_lire, sf_emplacement_lire) : le fichier d'état, `guides`,
// `formateurs`, `emplacements` par n° ; guide et formateurs inconnus = 404, emplacement inconnu = sans countdown (comme le vrai).
if ($methode === 'GET' && preg_match('#^/(guide|formateurs)/(\d+)$#', $reste, $m)) {
    $d = $etat[$m[1] === 'guide' ? 'guides' : 'formateurs'][$m[2]] ?? null;
    if (!is_array($d)) { http_response_code(404); echo '{"error":"Dossier inconnu"}'; exit; }
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}
if ($methode === 'GET' && preg_match('#^/emplacement/(\d+)$#', $reste, $m)) {
    echo json_encode($etat['emplacements'][$m[1]] ?? ['ouverture' => null, 'countdownId' => null]);
    exit;
}
if ($methode === 'POST' && $reste === '/dossiers') {
    // Le passage de relais (sf_dossier_recevoir) : refus imposés par le fichier d'état (`refus` : {candId: [code, erreur]},
    // ou `refusTous` : [code, erreur]), sinon le dossier est créé une fois puis rendu à l'identique (idempotent sur candId).
    $c = json_decode($corps, true);
    $cand = is_array($c) ? (int) ($c['candId'] ?? 0) : 0;
    if (!($etat['actif'] ?? false)) { http_response_code(409); echo '{"error":"inactif"}'; exit; }
    if ($cand <= 0 || trim((string) ($c['nom'] ?? '')) === '') { http_response_code(422); echo '{"error":"candidat"}'; exit; }
    $refus = $etat['refus'][(string) $cand] ?? ($etat['refusTous'] ?? null);
    if (is_array($refus)) { http_response_code((int) $refus[0]); echo json_encode(['error' => $refus[1]]); exit; }
    $f = fopen((string) getenv('SF_FAUX_ETAT'), 'c+');
    flock($f, LOCK_EX);
    $e = json_decode((string) stream_get_contents($f), true);
    $e = is_array($e) ? $e : [];
    $cree = !isset($e['recus'][(string) $cand]);
    if ($cree) $e['recus'][(string) $cand] = ['id' => 100 + $cand, 'pin' => sprintf('%06d', 400000 + $cand), 'countdownId' => 900 + $cand];
    ftruncate($f, 0); rewind($f); fwrite($f, json_encode($e)); fflush($f);
    flock($f, LOCK_UN); fclose($f);
    $d = $e['recus'][(string) $cand];
    echo json_encode(['id' => $d['id'], 'cree' => $cree, 'pin' => $d['pin'], 'lien' => 'https://crm.test/crm/app/#pin=' . $d['pin'], 'countdownId' => $d['countdownId']]);
    exit;
}
// Ce que demande le CRM basculé (effacement, recommencement, remise au DIP, renommage) : sf_dossier_supprimer, sf_dossier_maj.
if (($methode === 'DELETE' || $methode === 'PUT') && preg_match('#^/dossiers/(\d+)$#', $reste, $m)) {
    $refus = $etat['refusDemande'][$m[1]] ?? null;
    if (is_array($refus)) { http_response_code((int) $refus[0]); echo json_encode(['error' => $refus[1]]); exit; }
    $f = fopen((string) getenv('SF_FAUX_ETAT'), 'c+');
    flock($f, LOCK_EX);
    $e = json_decode((string) stream_get_contents($f), true);
    $e = is_array($e) ? $e : [];
    $ex = array_map('strval', $e['existants'] ?? []);
    $connu = in_array($m[1], $ex, true);
    $nom = trim((string) ($_GET['nom'] ?? ''));
    $sortie = null;
    if ($connu && $methode === 'DELETE') {
        $e['existants'] = array_values(array_diff($ex, [$m[1]]));
    } elseif (!$connu && $methode === 'DELETE' && $nom !== '') {
        if (in_array($nom, $e['nomsDossiers'] ?? [], true)) $sortie = [409, ['error' => 'homonyme']];
        else { $e['effacesParNom'][] = $nom; $sortie = [200, ['ok' => true, 'sansDossier' => true]]; }
    }
    ftruncate($f, 0); rewind($f); fwrite($f, json_encode($e)); fflush($f);
    flock($f, LOCK_UN); fclose($f);
    if ($sortie !== null) { http_response_code($sortie[0]); echo json_encode($sortie[1]); exit; }
    if (!$connu) { http_response_code(404); echo '{"error":"introuvable"}'; exit; }
    echo json_encode($methode === 'PUT' ? ['ok' => true, 'id' => 100 + (int) $m[1]] : ['ok' => true]);
    exit;
}
if ($reste === '/echo') { echo json_encode($recu, JSON_UNESCAPED_UNICODE); exit; }
if ($reste === '/lent') { sleep(3); echo '{"trop":"tard"}'; exit; }
http_response_code(404);
echo '{"error":"Route inconnue"}';
