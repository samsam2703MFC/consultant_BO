<?php
// ============================================================================
//  Trooper — la base : configuration, connexion, réglages, réponses JSON.
//
//  La configuration est celle de « wsm projet » : un fichier config.php à
//  côté du site (Apache : SetEnv PROJET_CONFIG), qui rend
//  ['dsn' => 'mysql:…', 'user' => …, 'pass' => …]. Le worker (CLI) et les
//  tests la reçoivent par TROOPER_CONFIG. Les données qui ne vont pas en base
//  (instantanés des dépôts) vont dans <dossier du projet>/donnees.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || define('TROOPER', 1);

const TR_SCHEMA_VERSION = 11;   // 11 : les dépôts versés dans consultant_BO (marketing, signage, social) inactifs   // 10 : les dépenses des boutiques hors conversation (pubs des posts, rédaction du module Social)   // 9 : le community manager des boutiques (client, boutique des conversations)   // 8 : les contrôles automatiques   // 7 : les rapports des postes   // 6 : la fiche et la formation des postes   // 5 : les personnes, l'accès et les sessions (29/11/2026)

/**
 * Deux maisons pour le même code :
 *  - WSB (« wsm projet trooper ») : config.php à côté du site (PROJET_CONFIG, ou TROOPER_CONFIG pour le worker et les
 *    tests), tout le projet derrière le mot de passe Apache ;
 *  - consultant_BO (le cockpit de L'Atelier By, dossier trooper/) : la base du cockpit (shared/src/Db.php), les clés
 *    d'erp_cles, la connexion du siège (cookie cockpit_s). Reconnu quand shared/src/Db.php est deux dossiers plus haut.
 */
function tr_cockpit(): bool {
    static $c = null;
    if ($c === null) $c = !(getenv('TROOPER_CONFIG') || getenv('PROJET_CONFIG') || isset($_SERVER['PROJET_CONFIG']) || isset($_SERVER['REDIRECT_PROJET_CONFIG']))
        && is_file(tr_racine_cockpit() . '/shared/src/Db.php');
    return $c;
}
function tr_racine_cockpit(): string { return dirname(__DIR__, 2); }

function tr_config(): array {
    static $c = null;
    if ($c !== null) return $c;
    if (tr_cockpit()) {
        require_once tr_racine_cockpit() . '/shared/src/Db.php';
        require_once tr_racine_cockpit() . '/shared/src/erp_cles.php';
        return $c = ['_fichier' => '', 'cockpit' => true,
            'donnees' => (string) (getenv('TROOPER_DONNEES') ?: '/var/lib/consulant_bo/prive/trooper')];
    }
    $f = (string) (getenv('TROOPER_CONFIG') ?: getenv('PROJET_CONFIG') ?: ($_SERVER['PROJET_CONFIG'] ?? $_SERVER['REDIRECT_PROJET_CONFIG'] ?? ''));
    if ($f === '' || !is_file($f)) throw new RuntimeException('configuration introuvable (PROJET_CONFIG)');
    $c = require $f;
    if (!is_array($c) || empty($c['dsn'])) throw new RuntimeException('configuration invalide');
    $c['_fichier'] = $f;
    return $c;
}

/** Le dossier du projet sur le serveur WSB (/srv/webshops/projets/trooper). */
function tr_dossier_projet(): string { return tr_cockpit() ? tr_racine_cockpit() : dirname(tr_config()['_fichier']); }

/** Les données hors base : instantanés des dépôts, journaux des workers. */
function tr_donnees(string $sous = ''): string {
    $d = (string) (tr_config()['donnees'] ?? (tr_dossier_projet() . '/donnees'));
    if ($sous !== '') $d .= '/' . $sous;
    if (!is_dir($d)) @mkdir($d, 0770, true);
    return $d;
}

function tr_pdo(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $c = tr_config();
    if (!empty($c['cockpit'])) $pdo = Db::pdo();
    else $pdo = new PDO($c['dsn'], (string) ($c['user'] ?? ''), (string) ($c['pass'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if (tr_mysql($pdo)) $pdo->exec("SET NAMES utf8mb4");
    else { $pdo->exec('PRAGMA journal_mode=WAL'); $pdo->exec('PRAGMA busy_timeout=5000'); }
    require_once __DIR__ . '/schema.php';
    tr_schema_a_jour($pdo);
    return $pdo;
}

function tr_mysql(?PDO $pdo = null): bool {
    return ($pdo ?? tr_pdo())->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
}

function tr_maintenant(): string { return date('Y-m-d H:i:s'); }

function tr_q(string $sql, array $p = []): PDOStatement {
    $st = tr_pdo()->prepare($sql);
    $st->execute($p);
    return $st;
}
function tr_un(string $sql, array $p = []): ?array { $r = tr_q($sql, $p)->fetch(); return $r === false ? null : $r; }
function tr_tous(string $sql, array $p = []): array { return tr_q($sql, $p)->fetchAll(); }
function tr_val(string $sql, array $p = []) { $r = tr_q($sql, $p)->fetchColumn(); return $r === false ? null : $r; }

function tr_inserer(string $table, array $ligne): int {
    $cols = array_keys($ligne);
    tr_q('INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($ligne));
    return (int) tr_pdo()->lastInsertId();
}

function tr_maj(string $table, int $id, array $ligne): void {
    if (!$ligne) return;
    $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($ligne)));
    tr_q("UPDATE $table SET $set WHERE id = ?", [...array_values($ligne), $id]);
}

// ---------------------------------------------------------------------------
//  Réglages : une ligne par clé. Les secrets ne repartent jamais vers la page
//  (tr_reglages_publics les masque), ni vers Claude.
// ---------------------------------------------------------------------------
const TR_REGLAGES_DEFAUT = [
    // Économe depuis le 29/11/2026 (Sam, Console : 24 $ en un mois, 15 $ en un jour : « une utilisation pareille est
    // beaucoup de trop ») : Sonnet 5.5 (4 fois moins cher que Fable 5.2), effort Élevé, 3 sous-agents, 3 $ par jour.
    'modele.auto'      => '0',                 // 1 : toujours le plus puissant (Fable 5.2)
    'modele.choisi'    => 'claude-fable-5-2',  // quand modele.auto = 0 (Fable 5.2 depuis le 03/12/2026)
    'modele.secours'   => 'claude-opus-5-5',
    'effort'           => 'high',              // « Élevé » (Extra = xhigh, à choisir dans la roue)
    'effort.auto'      => '1',                 // rapide pour un simple échange, l'effort réglé pour le travail (28/11/2026)
    'sousagents.max'   => '3',
    'budget.audit'     => '15',                // EUROS, plafond À PART de l'analyse complète et de l'audit, lancés par le PDG seul
    'budget.jour'      => '3',                 // EUROS par jour, plafond (29/11/2026, Sam : « ça doit me coûter max 3 € par jour ») ; 0 = sans limite
    'web'              => '1',                 // recherche web côté Claude
    'voix.nom'         => '',
    'voix.hauteur'     => '1',                 // « tonalité robot » : multiplie la hauteur du design
    'voix.vitesse'     => '1',
    'voix.bips'        => '0.5',
    'mains_libres'     => '0',
    'voix.moteur'      => 'elevenlabs',        // ElevenLabs si une clé et une voix sont réglées, sinon le navigateur
    'voix.robot'       => '0.25',              // l'effet robot (Web Audio) : 0 = voix nue, 1 = très métallique
    'voix.elevenlabs_modele' => 'eleven_flash_v2_5',   // Flash : deux fois plus rapide que Multilingual (0,3 s / 0,6 s)
    'ecoute.moteur'    => 'scribe',            // la dictée : ElevenLabs Scribe si la clé est là, sinon le téléphone
    'ecoute.mots'      => '',                  // les mots que Scribe doit reconnaître (noms de magasins, de franchisés…)
    // La dictée relue par Claude (02/01/2027, Sam : « la nouvelle version de claude transcrit bcp mieux ») : Scribe
    // entend, Haiku relit (ponctuation, « euh » retirés, chiffres, noms de la maison) — jamais le sens.
    'ecoute.relecture' => '1',
    'ecoute.relecture_modele' => 'claude-haiku-5-5',
    'ecoute.direct'    => '1',                 // le texte en direct pendant qu'on parle (la dictée du navigateur, en plus de Scribe)
    'langue'           => 'fr-FR',             // le drapeau de l'en-tête : fr-FR | pl-PL | en-GB (TR_LANGUES)
    // Le community manager des boutiques (04/12/2026, Sam : « 100 € par boutique par mois, mettre une jauge et un coefficient :
    // montré 100 et en fait le coût est 50 ») : le budget MONTRÉ à la boutique, et le coefficient qui le divise (coût réel au plus).
    // Le soir même, avec la pub des posts : « plafond 100 €, en euros, qui reprend les posts + les tokens de Trooper », puis
    // « mettre le plafond à 500 euros par mois (en vrai à 100 euros par mois) » : 500 montrés, coefficient 5.
    'boutique.budget_mois' => '500',
    'boutique.coef'        => '5',
];

function tr_reglage(string $cle, ?string $defaut = null): ?string {
    $v = tr_val('SELECT val FROM ai_tro_reglages WHERE cle = ?', [$cle]);
    if ($v === null) $v = $defaut ?? (TR_REGLAGES_DEFAUT[$cle] ?? null);
    return $v === null ? null : (string) $v;
}

function tr_reglage_ecrire(string $cle, ?string $val, bool $secret = false): void {
    if ($val === null) { tr_q('DELETE FROM ai_tro_reglages WHERE cle = ?', [$cle]); return; }
    $n = (int) tr_val('SELECT COUNT(*) FROM ai_tro_reglages WHERE cle = ?', [$cle]);
    if ($n) tr_q('UPDATE ai_tro_reglages SET val = ?, secret = ?, maj = ? WHERE cle = ?', [$val, $secret ? 1 : 0, tr_maintenant(), $cle]);
    else tr_q('INSERT INTO ai_tro_reglages (cle, val, secret, maj) VALUES (?,?,?,?)', [$cle, $val, $secret ? 1 : 0, tr_maintenant()]);
}

/** Les réglages tels que la page les voit : un secret devient « réglé » ou rien. */
/** Les réglages internes (caches, listes) que la page n'affiche pas : l'état passait à 52 Ko avec les mots de Scribe. */
const TR_REGLAGES_INTERNES = ['ecoute.mots_auto', 'ecoute.mots_auto_compte', 'credit.cache', 'modele.liste', 'ds.cache', 'logos.franchise', 'objectif.jour', 'ouverture.jour', 'projection.jour'];

function tr_reglages_publics(): array {
    $out = TR_REGLAGES_DEFAUT;
    foreach (tr_tous('SELECT cle, val, secret FROM ai_tro_reglages') as $r) {
        if (in_array($r['cle'], TR_REGLAGES_INTERNES, true) || str_starts_with((string) $r['cle'], 'btq.') || str_starts_with((string) $r['cle'], 'direct.')) continue;   // btq. : les boutiques (src/boutiques.php) ; direct. : « En direct » (src/direct.php)
        $out[$r['cle']] = (int) $r['secret'] ? ($r['val'] !== '' ? '••••' . substr((string) $r['val'], -4) : '') : (string) $r['val'];
    }
    return $out;
}

// ---------------------------------------------------------------------------
//  Requêtes HTTP de la page
// ---------------------------------------------------------------------------
function tr_json($data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    // Une valeur mal encodée faisait rendre false à json_encode : un 200 vide, et la page affichait « hors ligne »
    // sans dire pourquoi (28/11/2026). Les caractères invalides sont remplacés ; si rien n'y fait, une vraie erreur 500.
    $j = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    if ($j === false) { http_response_code(500); $j = '{"erreur":"réponse illisible : ' . addslashes(json_last_error_msg()) . '"}'; }
    echo $j;
    exit;
}

function tr_erreur(string $message, int $code = 400): never { tr_json(['erreur' => $message], $code); }

/** Le corps JSON d'un POST. Un POST sans l'en-tête X-Trooper est refusé : un
 *  formulaire d'un autre site ne peut pas le poser sans permission (CORS). */
function tr_entree(): array {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') return $_GET;
    if (($_SERVER['HTTP_X_TROOPER'] ?? '') !== '1') tr_erreur('requête refusée', 403);
    $b = json_decode((string) file_get_contents('php://input'), true);
    return is_array($b) ? $b : [];
}

// ---------------------------------------------------------------------------
//  La connexion (consultant_BO seulement ; sur WSB, Apache demande le mot de passe du projet).
//  Le mot de passe du SIÈGE du cockpit et son cookie signé (shared/src/auth.php : cockpit_s, 30 jours) :
//  même format, même secret — connecté au cockpit, connecté à Troop, et réciproquement. Troop ne crée jamais ce
//  mot de passe : il se définit dans le cockpit (page de connexion, preuve du compte ERP).
// ---------------------------------------------------------------------------
const TR_COOKIE_SIEGE = 'cockpit_s';
function tr_reglage_cockpit(string $cle): ?string {
    try { $v = tr_val('SELECT value FROM ceo_app_setting WHERE `key` = ?', [$cle]); } catch (Throwable $e) { return null; }
    if ($v === null) return null;
    $d = json_decode((string) $v, true);
    return is_string($d) ? $d : (is_scalar($d) ? (string) $d : null);
}
/** La connexion du siège est-elle exigée ? Sam, 28/11/2026 : « retire le mot de passe pour le moment ».
 *  Retirée par défaut ; pour la remettre : TR_CONNEXION_EXIGEE = true (ou TROOPER_CONNEXION=1 dans l'environnement). */
const TR_CONNEXION_EXIGEE = false;
function tr_connexion_exigee(): bool {
    $e = getenv('TROOPER_CONNEXION');
    return $e !== false && $e !== '' ? $e === '1' : TR_CONNEXION_EXIGEE;
}

function tr_connecte(): bool {
    if (!tr_cockpit() || !tr_connexion_exigee()) return true;
    return tr_siege_valide();
}
/** Le cookie du siège du cockpit (cockpit_s) est-il là et valide ? (Le PDG, quel que soit le réglage de connexion.) */
function tr_siege_valide(): bool {
    if (!tr_cockpit()) return false;
    $secret = (string) tr_reglage_cockpit('authSecret');
    $c = (string) ($_COOKIE[TR_COOKIE_SIEGE] ?? '');
    if ($secret === '' || $c === '' || !str_contains($c, '.')) return false;
    [$exp, $sig] = explode('.', $c, 2);
    return ctype_digit($exp) && (int) $exp >= time() && hash_equals(hash_hmac('sha256', $exp, $secret), $sig);
}
function tr_connecter(string $mdp): string {
    $hash = (string) tr_reglage_cockpit('authPasswordHash');
    $secret = (string) tr_reglage_cockpit('authSecret');
    if ($hash === '' || $secret === '') return 'Le mot de passe du siège n\'est pas encore créé : ouvre le cockpit, page de connexion (preuve du compte ERP).';
    $n = (int) tr_reglage('connexion.echecs', '0'); $quand = (int) tr_reglage('connexion.dernier', '0');
    if ($n >= 5 && time() - $quand < 900) return 'Trop d\'essais. Réessaie dans un quart d\'heure.';
    if (!password_verify($mdp, $hash)) {
        tr_reglage_ecrire('connexion.echecs', (string) ($n + 1)); tr_reglage_ecrire('connexion.dernier', (string) time());
        usleep(500000);
        return 'Mot de passe incorrect.';
    }
    tr_reglage_ecrire('connexion.echecs', '0');
    $exp = time() + 2592000;
    setcookie(TR_COOKIE_SIEGE, $exp . '.' . hash_hmac('sha256', (string) $exp, $secret), ['expires' => $exp, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => (($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')]);
    return '';
}

/** Une page de l'API : exceptions → JSON propre, jamais de trace. */
function tr_api(callable $f): void {
    try { $f(); }
    catch (Throwable $e) {
        error_log('trooper: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        tr_erreur('erreur du serveur : ' . tr_sans_secret($e->getMessage()), 500);
    }
}

/** Ce qui ressemble à une clé ne sort pas (messages d'erreur, journaux, outils). */
function tr_sans_secret(string $s): string {
    return (string) preg_replace([
        '/sk-ant-[A-Za-z0-9_\-]{8,}/', '/gh[pousr]_[A-Za-z0-9]{20,}/', '/github_pat_[A-Za-z0-9_]{20,}/',
        '/sk_(live|test)_[A-Za-z0-9]{10,}/', '/(?i)(bearer|token|password|passwd|secret|api[_-]?key)(["\'\s:=]+)[^\s"\'<>,;]{8,}/',
    ], ['sk-ant-[masqué]', 'gh_[masqué]', 'github_pat_[masqué]', 'sk_$1_[masqué]', '$1$2[masqué]'], $s);
}

/**
 * Signe de vie pendant les longues attentes (Claude qui réfléchit, un outil lent) : api/parler.php range dans
 * $GLOBALS['TR_SIGNE_DE_VIE'] une fonction qui écrit un commentaire SSE, toutes les 10 secondes au plus. Sans lui,
 * un relais (proxy, opérateur mobile) coupait le flux resté muet et le téléphone affichait « network error »
 * (28/11/2026). Ailleurs (worker, tests), rien.
 */
function tr_signe_de_vie(): void {
    static $dernier = 0;
    $f = $GLOBALS['TR_SIGNE_DE_VIE'] ?? null;
    if (!is_callable($f) || time() - $dernier < 10) return;
    $dernier = time();
    $f();
}
/** Les options curl qui appellent le signe de vie pendant le transfert (à ajouter à curl_setopt_array). */
function tr_curl_vivant(): array {
    // CURLOPT_XFERINFOFUNCTION n'existe qu'à partir de PHP 8.2 : le serveur du cockpit est plus ancien (28/11/2026,
    // « Undefined constant CURLOPT_XFERINFOFUNCTION »). CURLOPT_PROGRESSFUNCTION existe partout, même signature.
    $opt = defined('CURLOPT_XFERINFOFUNCTION') ? constant('CURLOPT_XFERINFOFUNCTION') : CURLOPT_PROGRESSFUNCTION;
    return [CURLOPT_NOPROGRESS => false, $opt => function () { tr_signe_de_vie(); return 0; }];
}

function tr_couper(string $s, int $max): string {
    return mb_strlen($s) <= $max ? $s : mb_substr($s, 0, $max) . "\n… [coupé : " . (mb_strlen($s) - $max) . ' caractères de plus]';
}

/**
 * Les langues de Troop (02/01/2027, Sam : « met le choix de la langue au-dessus (drop flag) french polish and
 * english ») : le drapeau de l'en-tête de la page écrit le réglage `langue`, et CETTE table dit tout ce qui en
 * dépend — la dictée de Scribe (`scribe`, code ISO 639-3 d'ElevenLabs), la dictée du navigateur et la voix (la clé
 * elle-même, `fr-FR`…), et la langue dans laquelle Troop RÉPOND (`consigne`, une ligne du protocole).
 * Trois langues seulement : le néerlandais reste aux posts des magasins, il n'est pas une langue de l'écran.
 */
const TR_LANGUES = [
    'fr-FR' => ['scribe' => 'fra', 'court' => 'FR', 'drapeau' => '🇫🇷', 'nom' => 'Français', 'en_fr' => 'français',
                'consigne' => ''],
    'pl-PL' => ['scribe' => 'pol', 'court' => 'PL', 'drapeau' => '🇵🇱', 'nom' => 'Polski', 'en_fr' => 'polonais',
                'consigne' => 'LA LANGUE : le PDG a choisi le POLONAIS sur son écran. Tu lui réponds en polonais, à l\'écrit comme à l\'oral, même s\'il t\'écrit en français. Les noms propres de la maison (magasins, produits, franchisés, fournisseurs) gardent leur orthographe d\'origine.'],
    'en-GB' => ['scribe' => 'eng', 'court' => 'EN', 'drapeau' => '🇬🇧', 'nom' => 'English', 'en_fr' => 'anglais',
                'consigne' => 'LA LANGUE : le PDG a choisi l\'ANGLAIS sur son écran. Tu lui réponds en anglais, à l\'écrit comme à l\'oral, même s\'il t\'écrit en français. Les noms propres de la maison (magasins, produits, franchisés, fournisseurs) gardent leur orthographe d\'origine.'],
];

/**
 * La langue choisie : celle que la demande porte (`?l=`, posée par tr_langue_poser), sinon le réglage `langue`,
 * sinon le français. $l force une langue ; un code inconnu retombe sur fr-FR.
 */
function tr_langue(?string $l = null): string {
    $l = trim((string) ($l ?? $GLOBALS['TR_LANGUE'] ?? tr_reglage('langue', 'fr-FR')));
    if (isset(TR_LANGUES[$l])) return $l;
    foreach (TR_LANGUES as $cle => $d) if (strcasecmp(substr($l, 0, 2), substr($cle, 0, 2)) === 0) return $cle;
    return 'fr-FR';
}

/** La langue de CETTE demande (l'en-tête de la page la porte sur chaque appel) : vaut pour tout ce qui suit. */
function tr_langue_poser(?string $l): void { $GLOBALS['TR_LANGUE'] = tr_langue($l); }

/** Un champ de la langue choisie : tr_langue_champ('scribe') = 'fra' | 'pol' | 'eng'. */
function tr_langue_champ(string $champ, ?string $l = null): string {
    return (string) (TR_LANGUES[tr_langue($l)][$champ] ?? TR_LANGUES['fr-FR'][$champ] ?? '');
}
