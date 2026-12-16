<?php
/**
 * Diagnostic de la bascule du Suivi franchisé (plan 4) — LECTURE SEULE, aucune donnée personnelle (des états, des
 * codes et des nombres : jamais un nom, une adresse e-mail ni le jeton de service).
 * Envoyé sur stdin par le workflow « Recrutement — diagnostic de la bascule du Suivi franchisé »
 * (.github/workflows/recrutement-diag-sf-bascule.yml) ; charge l'API du CRM déployée en bibliothèque (CRM_CLI_LIB=1,
 * CRM_API_DIR, défaut /var/www/crm/public/api). En local, contre un faux cockpit : COCKPIT_BASE et DB_* (voir
 * tools/test-sf-bascule.php).
 *  1. L'adresse du cockpit (pil_api_url) et la route que prendra le relais (https par nom ⇒ ok ; https par IP ⇒ 502
 *     permanent : le relais refuse une adresse IP en https).
 *  2. GET integration/etat du cockpit (joignable, sf.actif, migration, adresse du CRM connue).
 *  3. GET formation/suivi-franchise/app/projet SANS session, par le chemin du relais (sf_relais_requete + jeton) :
 *     503 tant que sf.actif ≠ 1, 401 « acces » ensuite.
 *  4. L'interrupteur du CRM (sf_apps_cockpit), le dernier rattrapage horaire et les dernières passes du CRM (qui le portent).
 *  5. Les fiches signées pas encore passées au Suivi franchisé (la règle du rattrapage), les refus gardés.
 *  6. Les limites de PHP (post_max_size, upload_max_filesize, max_execution_time) : en ligne de commande et au serveur web.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
require_once "$api/lib/sf_cockpit.php";

/** La forme d'une adresse, sans la recopier en entier : absente · https par nom · https par adresse IP · http · illisible. */
function diag_forme(string $url): string
{
    if (trim($url) === '') return 'absente';
    $p = parse_url(trim($url));
    $schema = strtolower((string) ($p['scheme'] ?? ''));
    $hote = trim((string) ($p['host'] ?? ''), '[]');
    if ($hote === '' || !in_array($schema, ['http', 'https'], true)) return 'illisible';
    $ip = (bool) filter_var($hote, FILTER_VALIDATE_IP);
    return $schema . ($ip ? ' par adresse IP' : ' par nom') . ' (' . $hote . ')';
}

$pdo = db();
$jeton = null;
try { $jeton = cles_lire($pdo, 'erp_jeton_service'); } catch (Throwable $e) { $jeton = null; }
// Lecture seule : cles_jeton_service() créerait le jeton s'il manquait ; ici on dit seulement qu'il manque.

echo "— 1. Adresse du cockpit —\n";
$pil = trim((string) setting('pil_api_url'));
echo '  pil_api_url : ' . diag_forme($pil) . "\n";
$base = nl_cockpit_base();
$source = trim((string) getenv('COCKPIT_BASE')) !== '' ? 'COCKPIT_BASE (environnement)'
    : ($pil !== '' && rtrim($pil, '/') === $base ? 'pil_api_url' : (trim((string) setting('cockpit_api')) !== '' ? 'cockpit_api' : 'défaut du CRM'));
echo '  Adresse employée par le CRM : ' . diag_forme($base) . ' — source : ' . $source . "\n";
if ($pil !== '' && $source !== 'pil_api_url' && $source !== 'COCKPIT_BASE (environnement)') {
    echo "  (pil_api_url n'est retenue qu'en https par un nom de domaine)\n";
}
$cible = sf_relais_cible($base . '/formation/suivi-franchise/app/projet');
if ($cible['erreur'] === 'adresse IP en https') {
    echo "  Route du relais : 502 PERMANENT — une adresse IP en https n'a pas de route locale vérifiable ; publiez pil_api_url en https par nom.\n";
} elseif ($cible['erreur'] !== null) {
    echo '  Route du relais : 502 PERMANENT — ' . $cible['erreur'] . "\n";
} elseif ($cible['resoudre']) {
    echo "  Route du relais : ok — même nom, résolu en 127.0.0.1, certificat vérifié\n";
} elseif ($cible['entetes']) {
    echo "  Route du relais : ok — http par 127.0.0.1, Host d'origine gardé\n";
} else {
    echo "  Route du relais : ok — adresse déjà locale\n";
}
echo '  Jeton de service (erp_jeton_service) : ' . ($jeton !== null ? 'présent' : 'ABSENT — rien ne partira au cockpit') . "\n";

echo "— 2. GET integration/etat —\n";
$etatActif = null;
if ($jeton === null) {
    echo "  Pas appelé (jeton de service absent)\n";
} else {
    $r = sf_cockpit('GET', 'etat');
    $j = $r['code'] === 200 ? $r['json'] : null;
    if ($j === null) {
        echo '  Code ' . $r['code'] . ' — ' . sf_cause_etat(['code' => $r['code'], 'erreur' => $r['erreur']]) . "\n";
    } else {
        $etatActif = ($j['actif'] ?? null) === true;
        echo '  Code 200 — sf.actif : ' . ($etatActif ? 'oui' : 'non') . ' · migration 008 : ' . (($j['migration'] ?? null) === true ? 'faite' : 'PAS FAITE')
            . ' · adresse du CRM connue du cockpit : ' . (is_string($j['crmUrl'] ?? null) && $j['crmUrl'] !== '' ? 'oui, ' . diag_forme($j['crmUrl']) : 'NON') . "\n";
    }
}

echo "— 3. GET app/projet sans session, par le chemin du relais —\n";
if ($jeton === null || $cible['erreur'] !== null) {
    echo "  Pas appelé (" . ($jeton === null ? 'jeton de service absent' : 'pas de route') . ")\n";
} else {
    $r = sf_relais_requete('GET', $base . '/formation/suivi-franchise/app/projet', ['X-Service-Token: ' . $jeton, 'Accept: application/json'], '', 8);
    if ($r['erreur'] !== null || $r['code'] < 100) {
        echo "  Injoignable — le relais rendrait 502\n";
    } else {
        $j = json_decode($r['corps'], true);
        $err = is_array($j) && is_string($j['error'] ?? null) ? $j['error'] : '';
        echo '  Code ' . $r['code'] . ($err !== '' ? ' « ' . $err . ' »' : '');
        if ($r['code'] === 503) echo $etatActif === true ? " — ATTENTION : le cockpit dit sf.actif = 1 mais l'application répond 503\n" : " — attendu tant que sf.actif ≠ 1\n";
        elseif ($r['code'] === 401 && $err === 'acces') echo $etatActif === false ? " — ATTENTION : 401 alors que sf.actif ≠ 1\n" : " — attendu une fois sf.actif = 1\n";
        else echo " — ATTENTION : inattendu (503 tant que sf.actif ≠ 1, 401 « acces » ensuite)\n";
    }
}

echo "— 4. Interrupteur du CRM —\n";
$sw = setting('sf_apps_cockpit');
echo '  sf_apps_cockpit : ' . ($sw === null ? 'absent (éteint)' : ($sw === '1' ? '1 (basculé : relais, passes et écrans au cockpit)' : $sw . ' (éteint)')) . "\n";
$der = setting('sf_rattrapage_last');
echo '  Dernier rattrapage horaire : ' . ($der !== null ? $der : 'jamais') . "\n";
// Le rattrapage horaire tourne dans crm_passes : par le cron (/cron/fetch) s'il est installé, sinon par « ↻ Rafraîchir ».
// Basculé, le CRM ne fait plus ses passes du countdown et des guides : ces dates restent au jour de la bascule.
echo '  Passes quotidiennes du CRM : countdown ' . (setting('cdn_passe_le') ?? 'jamais') . ' · guides ' . (setting('guides_passe_le') ?? 'jamais') . "\n";
echo '  Passes du CRM : cron ' . (setting('cron_last_run') ?? 'jamais') . ' · « ↻ Rafraîchir » ' . (setting('passes_last_run') ?? 'jamais') . "\n";

echo "— 5. Fiches signées —\n";
try {
    $sig = proj_etape_signature($pdo);
    echo '  Étape « Signature » du CRM : ' . ($sig !== null ? 'n° ' . ($sig + 1) : 'INTROUVABLE (aucune fiche ne passera)') . "\n";
    $etape = $sig !== null ? 'c.stage_idx >= ' . (int) $sig : '0 = 1';
    $sql = "SELECT c.id, c.name, c.stage_idx, c.stage_dates, c.suivi_franchise_le FROM crm_candidates c WHERE c.closed = 0 AND ($etape%s)";
    try { $rows = $pdo->query(sprintf($sql, " OR EXISTS (SELECT 1 FROM crm_documents d WHERE d.prospect = c.name AND d.piece = 'contrat-docusign')"))->fetchAll(PDO::FETCH_ASSOC); }
    catch (Throwable $e) { $rows = $pdo->query(sprintf($sql, ''))->fetchAll(PDO::FETCH_ASSOC); }
    $refus = sf_refus_lire();
    $sans = 0; $marquees = 0; $ecartees = 0;
    foreach ($rows as $c) {
        if (sf_signe_le($pdo, $c) === null) continue;
        if ($c['suivi_franchise_le'] !== null && $c['suivi_franchise_le'] !== '') { $marquees++; continue; }
        $sans++;
        if (isset($refus[(string) $c['id']])) $ecartees++;
    }
    echo "  Fiches ouvertes signées déjà passées (suivi_franchise_le) : $marquees\n";
    echo "  Fiches ouvertes signées PAS encore passées : $sans" . ($ecartees > 0 ? " (dont $ecartees écartées par un refus du cockpit, à relancer depuis la fiche)" : '') . "\n";
    $parErreur = array_count_values(array_map('strval', array_values($refus)));
    ksort($parErreur);
    echo '  Refus gardés (sf_rattrapage_refus) : ' . (count($refus) === 0 ? 'aucun' : implode(' · ', array_map(fn ($k, $n) => "$k $n", array_keys($parErreur), $parErreur))) . "\n";
} catch (Throwable $e) {
    echo '  Illisible : ' . (str_contains($e->getMessage(), 'suivi_franchise_le') ? 'colonne suivi_franchise_le absente (CRM pas encore à jour)' : get_class($e)) . "\n";
}

echo "— 6. Limites de PHP —\n";
$cles = ['post_max_size', 'upload_max_filesize', 'max_execution_time'];
echo '  En ligne de commande (' . PHP_VERSION . ') : ' . implode(' · ', array_map(fn ($k) => $k . '=' . (string) ini_get($k), $cles)) . "\n";
// Le serveur web lit ses propres fichiers (apache2, fpm) : php.ini puis conf.d/*.ini, le dernier l'emporte.
$web = glob('/etc/php/*/{apache2,fpm}', GLOB_BRACE) ?: [];
if (!$web) echo "  Serveur web : aucun /etc/php/*/apache2 ni fpm sur cette machine\n";
foreach ($web as $dir) {
    $v = [];
    foreach (array_merge(["$dir/php.ini"], glob("$dir/conf.d/*.ini") ?: []) as $f) {
        $ini = @parse_ini_file($f, false, INI_SCANNER_RAW);
        if (!is_array($ini)) continue;
        foreach ($cles as $k) if (isset($ini[$k])) $v[$k] = (string) $ini[$k];
    }
    echo '  Serveur web ' . substr($dir, strlen('/etc/php/')) . ' : ' . implode(' · ', array_map(fn ($k) => $k . '=' . ($v[$k] ?? '(défaut)'), $cles)) . "\n";
}
echo "  (le relais attend le cockpit 20 s, 45 s pour /app/projet et les PDF de formation ; l'attente de cURL ne compte pas dans max_execution_time sous Linux)\n";
