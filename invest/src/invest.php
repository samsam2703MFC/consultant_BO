<?php
declare(strict_types=1);

/*
 * L'espace investisseurs (02/01/2027, Sam : « push and wire that in the new dossier in the repo ( invest ), wire the datas
 * needed from crm » ; maquette validée : recrutement/docs/maquettes/investisseurs/).
 *
 *   /invest/            page publique, demande d'accès
 *   /invest/espace/     un investisseur connecté : ses placements, les magasins, la marque, ce qui reste à financer
 *   /invest/candidat/   un candidat connecté : son parcours, sa présentation, ses investisseurs
 *   /invest/gestion/    le siège : ce qui est publié, les conditions, les comptes, les prêts, les accords écrits
 *
 * D'où viennent les données :
 *   - emplacements, candidats, étapes, budgets : le CRM, par GET /v1/integration/recrutement/investissements (jeton de
 *     service), JAMAIS par ses tables crm_* ;
 *   - ventes et coûts des magasins ouverts : l'API de TF Buddy, par les fonctions du Pilotage (mstVentes, ep_analyse_pnl_mois) ;
 *   - comptes, prêts, actions, accords, présentations : les tables inv_* (ce module seul les lit et les écrit).
 *
 * Droits, tous vérifiés ICI : un investisseur ne reçoit que ce qu'il a le droit de voir (investVisibles), un candidat que
 * son emplacement, et la gestion exige une session du siège même quand le cockpit est ouvert.
 */

require_once __DIR__ . '/invest_regles.php';
require_once __DIR__ . '/invest_gestion.php';

const INVEST_SCHEMA = 2;
const INVEST_COOKIE = 'inv_s';
const INVEST_SESSION_S = 43200;          // douze heures
const INVEST_INVITATION_J = 14;
const INVEST_ESSAIS = 8;
const INVEST_CODE_S = 600;              // un code par SMS : dix minutes, cinq essais, un nouveau après une minute
const INVEST_CODE_ESSAIS = 5;
const INVEST_CODE_ATTENTE_S = 60;
const INVEST_CODES_HEURE = 5;
const INVEST_CODES_JOUR = 15;
const INVEST_FICHIER_MAX = 8388608;      // 8 Mo, en base : jamais sous une adresse publique
// Les vues du magasin dans « La marque » : une image par place. En base seulement : le dépôt est public, l'espace ne l'est pas.
const INVEST_VUES = ['ensemble', 'atelier', 'comptoir', 'table', 'porte'];
const INVEST_MIMES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

function investTables(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    if ((int) setting('investSchema', 0) >= INVEST_SCHEMA) { return; }
    $fin = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    foreach ([
        'inv_compte (id INT AUTO_INCREMENT PRIMARY KEY, role VARCHAR(12) NOT NULL, candidat_id INT NULL, nom VARCHAR(120) NOT NULL,
            affiche VARCHAR(80) NOT NULL DEFAULT \'\', description VARCHAR(120) NOT NULL DEFAULT \'\', email VARCHAR(160) NOT NULL,
            telephone VARCHAR(40) NOT NULL DEFAULT \'\', mdp_hash VARCHAR(255) NULL, invitation_hash CHAR(64) NULL, invitation_fin DATETIME NULL,
            actif TINYINT NOT NULL DEFAULT 1, essais INT NOT NULL DEFAULT 0, bloque_fin DATETIME NULL, derniere_le DATETIME NULL,
            cree_le DATETIME NOT NULL, cree_par VARCHAR(120) NOT NULL DEFAULT \'\', UNIQUE KEY uq_inv_compte_email (email), KEY idx_inv_compte_cand (candidat_id)',
        'inv_demande (id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(120) NOT NULL, telephone VARCHAR(40) NOT NULL, email VARCHAR(160) NOT NULL,
            montant VARCHAR(20) NOT NULL, region VARCHAR(20) NOT NULL, statut VARCHAR(12) NOT NULL DEFAULT \'nouvelle\', compte_id INT NULL,
            ip_hash CHAR(32) NOT NULL DEFAULT \'\', cree_le DATETIME NOT NULL, traite_le DATETIME NULL, traite_par VARCHAR(120) NULL, KEY idx_inv_demande_ip (ip_hash, cree_le)',
        'inv_projet (opp_id INT PRIMARY KEY, publie TINYINT NOT NULL DEFAULT 0, ouverture DATE NULL, parking INT NULL, point_fort VARCHAR(600) NOT NULL DEFAULT \'\',
            point_suivre VARCHAR(600) NOT NULL DEFAULT \'\', avis_candidat_id INT NULL, shop_id VARCHAR(20) NULL, maj_le DATETIME NOT NULL, maj_par VARCHAR(120) NOT NULL DEFAULT \'\'',
        'inv_placement (id INT AUTO_INCREMENT PRIMARY KEY, compte_id INT NOT NULL, nature VARCHAR(8) NOT NULL, opp_id INT NULL, shop_id VARCHAR(20) NULL,
            libelle VARCHAR(120) NOT NULL DEFAULT \'\', montant DECIMAL(12,2) NOT NULL, taux DECIMAL(5,2) NULL, duree INT NULL, nb_actions INT NULL,
            prix_action DECIMAL(12,2) NULL, statut VARCHAR(10) NOT NULL DEFAULT \'interet\', incognito TINYINT NOT NULL DEFAULT 0, debut DATE NULL,
            cree_le DATETIME NOT NULL, maj_le DATETIME NULL, maj_par VARCHAR(120) NULL, KEY idx_inv_placement_compte (compte_id), KEY idx_inv_placement_opp (opp_id)',
        'inv_paiement (id INT AUTO_INCREMENT PRIMARY KEY, placement_id INT NOT NULL, le DATE NOT NULL, genre VARCHAR(10) NOT NULL, montant DECIMAL(12,2) NOT NULL,
            cree_le DATETIME NOT NULL, cree_par VARCHAR(120) NOT NULL DEFAULT \'\', KEY idx_inv_paiement_placement (placement_id)',
        'inv_presentation (candidat_id INT PRIMARY KEY, brouillon MEDIUMTEXT NOT NULL, statut VARCHAR(10) NOT NULL DEFAULT \'brouillon\', publie MEDIUMTEXT NULL,
            motif VARCHAR(600) NOT NULL DEFAULT \'\', accord_le DATETIME NULL, envoye_le DATETIME NULL, publie_le DATETIME NULL, publie_par VARCHAR(120) NULL, maj_le DATETIME NOT NULL',
        'inv_creneau (id INT AUTO_INCREMENT PRIMARY KEY, opp_id INT NOT NULL, debut DATETIME NOT NULL, lieu VARCHAR(160) NOT NULL, compte_id INT NULL, pris_le DATETIME NULL,
            cree_le DATETIME NOT NULL, KEY idx_inv_creneau_opp (opp_id, debut)',
        'inv_magasin (shop_id VARCHAR(20) PRIMARY KEY, accord TINYINT NOT NULL DEFAULT 0, accord_le DATE NULL, maj_le DATETIME NOT NULL, maj_par VARCHAR(120) NOT NULL DEFAULT \'\'',
        'inv_rapport (id INT AUTO_INCREMENT PRIMARY KEY, shop_id VARCHAR(20) NOT NULL, mois CHAR(7) NOT NULL, resume VARCHAR(1500) NOT NULL DEFAULT \'\', actions VARCHAR(1500) NOT NULL DEFAULT \'\',
            publie TINYINT NOT NULL DEFAULT 0, maj_le DATETIME NOT NULL, maj_par VARCHAR(120) NOT NULL DEFAULT \'\', UNIQUE KEY uq_inv_rapport (shop_id, mois)',
        'inv_document (id INT AUTO_INCREMENT PRIMARY KEY, cible VARCHAR(10) NOT NULL, ref VARCHAR(20) NOT NULL DEFAULT \'\', titre VARCHAR(160) NOT NULL, description VARCHAR(200) NOT NULL DEFAULT \'\',
            mime VARCHAR(40) NOT NULL, taille INT NOT NULL, contenu MEDIUMBLOB NOT NULL, cree_le DATETIME NOT NULL, cree_par VARCHAR(120) NOT NULL DEFAULT \'\', KEY idx_inv_document_cible (cible, ref)',
        'inv_code (id INT AUTO_INCREMENT PRIMARY KEY, compte_id INT NOT NULL, jeton_hash CHAR(64) NOT NULL, code_hash CHAR(64) NOT NULL, mdp_hash VARCHAR(255) NULL, invitation_hash CHAR(64) NULL,
            essais INT NOT NULL DEFAULT 0, fin DATETIME NOT NULL, clos TINYINT NOT NULL DEFAULT 0, cree_le DATETIME NOT NULL, UNIQUE KEY uq_inv_code_jeton (jeton_hash), KEY idx_inv_code_compte (compte_id, cree_le)',
    ] as $t) { Db::exec('CREATE TABLE IF NOT EXISTS ' . $t . $fin); }
    $col = array_column(Db::rows("SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inv_demande'"), 'c');
    foreach (['suite_hash' => 'CHAR(64) NULL', 'reponses' => 'TEXT NULL', 'proposition' => 'VARCHAR(10) NULL', 'rappel' => 'TINYINT NOT NULL DEFAULT 0'] as $k => $t) {
        if (!in_array($k, $col, true)) { Db::exec("ALTER TABLE inv_demande ADD COLUMN $k $t"); }
    }
    settingEcrire('investSchema', INVEST_SCHEMA);
}

function investErreur(int $code, string $m, array $plus = []): array { http_response_code($code); return ['error' => $m, 'message' => $m] + $plus; }

function investReglages(): array
{
    $r = setting('investReglages');
    return array_merge(investReglagesDefaut(), is_array($r) ? array_intersect_key($r, investReglagesDefaut()) : []);
}

/* --- la session d'un investisseur ou d'un candidat ---------------------------------------------------------------------- */

/** Le secret des sessions, dans erp_cles ; créé au premier besoin. */
function investSecret(): string
{
    static $s = null;
    if ($s !== null) { return $s; }
    $s = erpCle('pil_invest_session');
    if (strlen($s) < 32) { erpCleEcrire('pil_invest_session', bin2hex(random_bytes(32)), true, 'Espace investisseurs', 'pil'); $s = erpCle('pil_invest_session'); }
    if (strlen($s) < 32) { throw new RuntimeException('secret des sessions investisseurs illisible'); }
    return $s;
}

/** La signature tient au mot de passe et au mobile : changer l'un des deux ferme toutes les sessions du compte. */
function investSigne(int $fin, array $c): string { return hash_hmac('sha256', 'invest2|' . $c['id'] . '|' . $fin . '|' . $c['mdp_hash'] . '|' . $c['telephone'], investSecret()); }

function investCookie(string $v, int $fin): void
{
    setcookie(INVEST_COOKIE, $v, ['expires' => $fin, 'path' => '/invest/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https']);
}

/** Le compte connecté, ou null. */
function investMoi(): ?array
{
    if (!preg_match('/^(\d{1,9})\.(\d{10})\.([a-f0-9]{64})$/', (string) ($_COOKIE[INVEST_COOKIE] ?? ''), $m) || (int) $m[2] < time()) { return null; }
    $c = Db::row('SELECT * FROM inv_compte WHERE id = ? AND actif = 1', [(int) $m[1]]);
    return $c !== null && $c['mdp_hash'] !== null && hash_equals(investSigne((int) $m[2], $c), $m[3]) ? $c : null;
}

function investOuvrir(array $c): array
{
    $fin = time() + INVEST_SESSION_S;
    investCookie($c['id'] . '.' . $fin . '.' . investSigne($fin, $c), $fin);
    Db::exec('UPDATE inv_compte SET essais = 0, bloque_fin = NULL, derniere_le = NOW() WHERE id = ?', [(int) $c['id']]);
    return ['ok' => true, 'vers' => $c['role'] === 'candidat' ? '../candidat/' : '../espace/'];
}

function investConnexion(array $b): array
{
    $email = mb_strtolower(trim(is_string($b['email'] ?? null) ? $b['email'] : '')); $mdp = is_string($b['motDePasse'] ?? null) ? $b['motDePasse'] : '';
    $non = static fn (): array => investErreur(401, 'E-mail ou mot de passe incorrect.');
    $c = $email === '' || mb_strlen($email) > 160 ? null : Db::row('SELECT * FROM inv_compte WHERE email = ? AND actif = 1', [$email]);
    // Le même temps de réponse pour une adresse inconnue.
    if ($c === null || $c['mdp_hash'] === null) { password_verify($mdp, '$2y$10$abcdefghijklmnopqrstuuWb0Yw6bGf1xg5d4nRkTzqJb2m7Gq6yK'); return $non(); }
    if ($c['bloque_fin'] !== null && strtotime((string) $c['bloque_fin']) > time()) { return investErreur(429, 'Trop d’essais. Réessayez dans un quart d’heure.'); }
    if (!password_verify($mdp, (string) $c['mdp_hash'])) {
        $fin = date('Y-m-d H:i:s', time() + 900);
        // `bloque_fin` d'abord : MySQL lit les colonnes déjà changées par la même requête.
        Db::exec('UPDATE inv_compte SET bloque_fin = IF(essais + 1 >= ' . INVEST_ESSAIS . ', ?, NULL), essais = IF(essais + 1 >= ' . INVEST_ESSAIS . ', 0, essais + 1) WHERE id = ?', [$fin, (int) $c['id']]);
        return $non();
    }
    return investEnvoyerCode($c);
}

/**
 * La seconde étape (02/01/2027, Sam : « faire la validation par SMS aussi, donnée sensible ») : un code part au mobile du
 * compte, et la session ne s'ouvre qu'avec lui. Jamais de code ni de jeton en clair dans la base. `$mdp` : le mot de passe
 * choisi depuis un lien d'invitation, posé seulement une fois le code juste (un lien volé ne suffit pas).
 */
function investEnvoyerCode(array $c, ?string $mdp = null, ?string $invitation = null): array
{
    $id = (int) $c['id']; $tel = investMobile($c['telephone']);
    if ($tel === null) { return investErreur(403, 'Votre numéro de mobile manque dans votre compte. Appelez-nous, nous l’ajoutons.'); }
    Db::exec('DELETE FROM inv_code WHERE cree_le < NOW() - INTERVAL 2 DAY');
    $n = Db::row('SELECT COUNT(*) AS jour, COALESCE(SUM(cree_le > NOW() - INTERVAL 1 HOUR), 0) AS heure, MIN(TIMESTAMPDIFF(SECOND, cree_le, NOW())) AS age FROM inv_code WHERE compte_id = ? AND cree_le > NOW() - INTERVAL 1 DAY', [$id]);
    if ((int) $n['heure'] >= INVEST_CODES_HEURE || (int) $n['jour'] >= INVEST_CODES_JOUR) { return investErreur(429, 'Trop de codes demandés. Réessayez dans une heure, ou appelez-nous.'); }
    if ($n['age'] !== null && (int) $n['age'] < INVEST_CODE_ATTENTE_S) { return investErreur(429, 'Un code vient de partir. Attendez une minute avant d’en demander un autre.'); }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT); $j = bin2hex(random_bytes(24));
    Db::exec('UPDATE inv_code SET clos = 1 WHERE compte_id = ?', [$id]);
    Db::exec('INSERT INTO inv_code (compte_id, jeton_hash, code_hash, mdp_hash, invitation_hash, fin, cree_le) VALUES (?,?,?,?,?,NOW() + INTERVAL ' . INVEST_CODE_S . ' SECOND,NOW())', [$id, hash('sha256', $j), investCodeHash($j, $code), $mdp, $invitation]);
    if (!connexionSmsEnvoyer($tel, investTexteSms($code))) {
        Db::exec('DELETE FROM inv_code WHERE jeton_hash = ?', [hash('sha256', $j)]);
        return investErreur(502, 'Le SMS n’est pas parti. Réessayez dans un instant, ou appelez-nous.');
    }
    return ['ok' => true, 'etape' => 'code', 'jeton' => $j, 'numero' => substr($tel, -2), 'attente' => INVEST_CODE_ATTENTE_S];
}

/** Le code haché avec le secret du serveur : une copie de la base ne donne pas un code à six chiffres. */
function investCodeHash(string $jeton, string $code): string { return hash_hmac('sha256', 'code|' . $jeton . '|' . $code, investSecret()); }

/** L'étape en cours d'un jeton : la ligne du code et son compte ouvert, ou null. */
function investEtapeCode(array $b): ?array
{
    $j = is_string($b['jeton'] ?? null) && preg_match('/^[a-f0-9]{48}$/', $b['jeton']) ? $b['jeton'] : null;
    $k = $j === null ? null : Db::row('SELECT * FROM inv_code WHERE jeton_hash = ? AND clos = 0 AND cree_le > NOW() - INTERVAL 1 HOUR', [hash('sha256', $j)]);
    $c = $k === null ? null : Db::row('SELECT * FROM inv_compte WHERE id = ? AND actif = 1', [(int) $k['compte_id']]);
    return $c === null ? null : ['jeton' => $j, 'code' => $k, 'compte' => $c];
}

function investVerifierCode(array $b): array
{
    $e = investEtapeCode($b); $code = (string) preg_replace('/\s/', '', is_string($b['code'] ?? null) ? $b['code'] : '');
    if ($e === null) { return investErreur(403, 'Recommencez la connexion.', ['recommencer' => true]); }
    if (!preg_match('/^\d{6}$/', $code)) { return investErreur(422, 'Le code a six chiffres.'); }
    $id = (int) $e['code']['id'];
    // L'essai se compte AVANT la comparaison, en une requête : des envois en parallèle ne donnent pas plus de cinq essais.
    if (Db::exec('UPDATE inv_code SET essais = essais + 1 WHERE id = ? AND clos = 0 AND fin > NOW() AND essais < ' . INVEST_CODE_ESSAIS, [$id]) !== 1) { return investErreur(403, 'Ce code ne vaut plus. Demandez-en un nouveau.'); }
    if (!hash_equals((string) $e['code']['code_hash'], investCodeHash($e['jeton'], $code))) {
        $r = INVEST_CODE_ESSAIS - (int) Db::row('SELECT essais FROM inv_code WHERE id = ?', [$id])['essais'];
        return investErreur(401, $r > 0 ? "Ce n’est pas le bon code. Encore $r essai" . ($r > 1 ? 's.' : '.') : 'Ce n’est pas le bon code. Demandez-en un nouveau.');
    }
    if (Db::exec('UPDATE inv_code SET clos = 1 WHERE id = ? AND clos = 0', [$id]) !== 1) { return investErreur(403, 'Ce code a déjà servi.', ['recommencer' => true]); }
    $c = $e['compte'];
    if ($e['code']['mdp_hash'] !== null) {
        if (Db::exec('UPDATE inv_compte SET mdp_hash = ?, invitation_hash = NULL, invitation_fin = NULL WHERE id = ? AND invitation_hash = ?', [$e['code']['mdp_hash'], (int) $c['id'], $e['code']['invitation_hash']]) !== 1) { return investErreur(403, 'Ce lien a déjà servi.', ['recommencer' => true]); }
        $c['mdp_hash'] = $e['code']['mdp_hash'];
    }
    return investOuvrir($c);
}

/** Un nouveau code : même étape, l'ancien ne vaut plus. */
function investRenvoyerCode(array $b): array
{
    $e = investEtapeCode($b);
    return $e === null ? investErreur(403, 'Recommencez la connexion.', ['recommencer' => true]) : investEnvoyerCode($e['compte'], $e['code']['mdp_hash'], $e['code']['invitation_hash']);
}

/** L'invitation : un jeton à usage unique, gardé haché, dont le lien ne part que vers la personne. */
function investInviter(int $id): string
{
    $j = bin2hex(random_bytes(24));
    Db::exec('UPDATE inv_compte SET invitation_hash = ?, invitation_fin = ? WHERE id = ?', [hash('sha256', $j), date('Y-m-d H:i:s', time() + INVEST_INVITATION_J * 86400), $id]);
    return $j;
}

function investChoisirMdp(array $b): array
{
    $j = is_string($b['jeton'] ?? null) ? $b['jeton'] : ''; $mdp = is_string($b['motDePasse'] ?? null) ? $b['motDePasse'] : '';
    if (($m = investMdpRefus($mdp)) !== null) { return investErreur(422, $m); }
    $c = preg_match('/^[a-f0-9]{48}$/', $j) ? Db::row('SELECT * FROM inv_compte WHERE invitation_hash = ? AND actif = 1', [hash('sha256', $j)]) : null;
    if ($c === null || strtotime((string) $c['invitation_fin']) < time()) { return investErreur(403, 'Ce lien ne vaut plus. Demandez-en un nouveau à L’Atelier By.'); }
    return investEnvoyerCode($c, password_hash($mdp, PASSWORD_DEFAULT), hash('sha256', $j));
}

/* --- les textes et les photos de la page d'appel, tenus dans le CMS de la landing ---------------------------------------- */

/** Une lecture du site de la landing, sur ce serveur. */
function investLanding(string $chemin): ?string
{
    if (is_callable($GLOBALS['invest_landing_test'] ?? null)) { return ($GLOBALS['invest_landing_test'])($chemin); }
    $ch = curl_init(rtrim((string) (getenv('INVEST_LANDING_URL') ?: 'http://127.0.0.1/landing'), '/') . '/' . $chemin);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_FOLLOWLOCATION => false]);
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return $code === 200 && is_string($r) ? $r : null;
}

/**
 * Ce que dit le CMS (Investisseurs › Textes & photos), par son API publique, gardé une minute ; l'aperçu du CMS relit tout de
 * suite. CMS muet : la dernière lecture, sinon les textes de la page. Les montants et les risques n'y sont jamais.
 */
function investCms(bool $frais = false): array
{
    $g = setting('investCms'); $vide = ['textes' => [], 'photos' => []]; $avant = is_array($g['r'] ?? null) ? $g['r'] : $vide;
    if (!$frais && is_array($g) && time() - (int) ($g['le'] ?? 0) < 60) { return $avant; }
    $d = json_decode((string) investLanding('lp_api.php?r=invest_page'), true); $r = $avant;
    if (is_array($d['fr'] ?? null) && is_array($d['photos'] ?? null)) {
        $r = $vide;
        foreach ($d['fr'] as $k => $v) { if (is_string($v) && preg_match('/^[a-z0-9_.]{2,60}$/', (string) $k)) { $r['textes'][$k] = mb_substr($v, 0, 1500); } }
        foreach ($d['photos'] as $p) {
            if (!is_array($p) || !preg_match('#^img/(?:uploads|invest)/[A-Za-z0-9][A-Za-z0-9._-]*\.(?:webp|jpe?g|png)$#i', (string) ($p['image_path'] ?? ''))) { continue; }
            $r['photos'][] = ['id' => (int) $p['id'], 'slot' => (string) $p['slot'], 'chemin' => $p['image_path'], 'alt' => mb_substr((string) ($p['caption_fr'] ?? ''), 0, 160)];
        }
    }
    settingEcrire('investCms', ['le' => time(), 'r' => $r]);
    return $r;
}

/** Une photo du CMS : l'hôte des investisseurs n'ouvre que /invest/, elle passe donc par ici. Seulement une photo de la page. */
function investPhoto(int $id): array
{
    foreach (investCms()['photos'] as $p) {
        if ($p['id'] !== $id || ($c = investLanding($p['chemin'])) === null) { continue; }
        $i = @getimagesizefromstring($c);
        if ($i === false || !in_array($i['mime'], ['image/webp', 'image/jpeg', 'image/png'], true)) { break; }
        header('Content-Type: ' . $i['mime']); header('X-Content-Type-Options: nosniff'); header('Cache-Control: public, max-age=86400'); header('Content-Length: ' . strlen($c));
        echo $c; exit;
    }
    return investErreur(404, 'Photo introuvable.');
}

/* --- les données -------------------------------------------------------------------------------------------------------- */

/** Les emplacements et leur candidat, lus au CRM (gardés cinq minutes). CRM muet : la dernière lecture, et `muet`. */
function investCrm(bool $relire = false): array
{
    static $memo = null;
    if ($memo !== null && !$relire) { return $memo; }
    $g = setting('investCrm');
    $ok = is_array($g) && is_array($g['r']['emplacements'] ?? null);
    if ($ok && !$relire && time() - (int) $g['le'] < 300) { return $memo = $g['r'] + ['muet' => false]; }
    $r = erpLireRecrutement('investissements');
    if (!is_array($r['emplacements'] ?? null)) { return $memo = ($ok ? $g['r'] : ['etapes' => [], 'emplacements' => [], 'lu' => null]) + ['muet' => true]; }
    settingEcrire('investCrm', ['le' => time(), 'r' => $r]);
    return $memo = $r + ['muet' => false];
}

/** [opp_id => emplacement du CRM]. */
function investEmplacements(): array { return array_column(investCrm()['emplacements'], null, 'id'); }

/** Les chiffres réels des magasins ouverts, sur vingt-quatre mois clos : ventes hors TVA, coûts, objectifs mesurés. */
function investMagasinsCalcul(): array
{
    $fin = date('Y-m', strtotime(date('Y-m-01') . ' -1 month')); $mois = investMois($fin, 24);
    $mags = viMagasins(); $sids = array_map('strval', array_keys($mags));
    $ventes = mstVentes($sids, $mois); $couts = [];
    if (class_exists('PanelApi') && PanelApi::configured()) {
        $get = $_GET; $_GET = ['tous' => 1, 'du' => $mois[0], 'au' => $fin];
        try { foreach (ep_analyse_pnl_mois()['magasins'] ?? [] as $x) { foreach ($x['mois'] as $c) { $couts[(string) $x['id']][(string) $c['mois']] = $c; } } }
        finally { $_GET = $get; }
    }
    $google = mstGoogle(); [$taches] = mstTaches($fin, []); $visites = mstVisitesScore([$fin]); $budgets = mstBudgets(investMois($fin, 12));
    $out = []; $complet = true;
    foreach ($mags as $sid => $m) {
        $sid = (string) $sid; $serie = []; $ttc = [];
        foreach ($mois as $f) {
            $v = $ventes[$sid][$f] ?? null;
            if ($v === null) { $complet = false; continue; }
            $x = investMoisMagasin((float) $v['ht'], $couts[$sid][$f] ?? null);
            if ($x !== null) { $serie[$f] = $x; $ttc[$f] = (float) $v['ttc']; }
        }
        $t = $taches[$sid] ?? null;
        $out[] = ['id' => $sid, 'nom' => $m['court'], 'serie' => $serie, 'ttc' => $ttc, 'budget' => $budgets[$sid] ?? [],
            'mesures' => ['google' => $google[$sid]['note'] ?? null, 'taches' => $t !== null && $t['attendues'] > 0 ? round($t['faites'] / $t['attendues'] * 100, 1) : null,
                'visite' => isset($visites[$sid][$fin]) ? (float) $visites[$sid][$fin]['score'] : null]];
    }
    return ['fin' => $fin, 'magasins' => $out, 'complet' => $complet && $out !== []];
}

function investMagasins(bool $relire = false): array
{
    return rcServi('investChiffres', 'investMagasinsCalcul', static fn (array $r): int => $r['complet'] ? 43200 : 600, $relire, null, 86400);
}

/** Les placements (tous, ou d'un compte), paiements joints, en types du front. */
function investPlacements(?int $compte = null): array
{
    $pai = [];
    foreach (Db::rows('SELECT * FROM inv_paiement ORDER BY le, id') as $x) { $pai[(int) $x['placement_id']][] = ['id' => (int) $x['id'], 'le' => $x['le'], 'genre' => $x['genre'], 'montant' => (float) $x['montant']]; }
    $emp = investEmplacements(); $proj = array_column(Db::rows('SELECT opp_id, shop_id FROM inv_projet'), 'shop_id', 'opp_id');
    $out = [];
    foreach (Db::rows('SELECT * FROM inv_placement' . ($compte !== null ? ' WHERE compte_id = ' . $compte : '') . ' ORDER BY id') as $p) {
        $opp = $p['opp_id'] !== null ? (int) $p['opp_id'] : null;
        $out[] = ['id' => (int) $p['id'], 'compteId' => (int) $p['compte_id'], 'nature' => $p['nature'], 'oppId' => $opp,
            'shopId' => $p['shop_id'] ?? ($opp !== null ? ($proj[$opp] ?? null) : null), 'libelle' => $p['nature'] === 'actions' ? 'La marque' : ((string) $p['libelle'] ?: (string) ($emp[$opp]['ville'] ?? 'Magasin')),
            'montant' => (float) $p['montant'], 'taux' => $p['taux'] !== null ? (float) $p['taux'] : null, 'duree' => $p['duree'] !== null ? (int) $p['duree'] : null,
            'nbActions' => $p['nb_actions'] !== null ? (int) $p['nb_actions'] : null, 'prixAction' => $p['prix_action'] !== null ? (float) $p['prix_action'] : null,
            'statut' => $p['statut'], 'incognito' => (bool) $p['incognito'], 'debut' => $p['debut'], 'paiements' => $pai[(int) $p['id']] ?? []];
    }
    return $out;
}

function investPresentations(): array
{
    $out = [];
    foreach (Db::rows('SELECT * FROM inv_presentation') as $r) {
        $r['brouillon'] = json_decode((string) $r['brouillon'], true) ?: []; $r['publie'] = $r['publie'] !== null ? json_decode((string) $r['publie'], true) : null;
        $out[(int) $r['candidat_id']] = $r;
    }
    return $out;
}

/** Les documents d'une cible, sans leur contenu. */
function investDocuments(string $cible, string $ref = ''): array
{
    return array_map(static fn (array $d): array => ['id' => (int) $d['id'], 'titre' => $d['titre'], 'description' => $d['description'], 'le' => substr((string) $d['cree_le'], 0, 10)],
        Db::rows('SELECT id, titre, description, cree_le FROM inv_document WHERE cible = ? AND ref = ? ORDER BY id DESC', [$cible, $ref]));
}

/** Ce qu'un visiteur sans compte voit d'un emplacement publié : la ville, la province, ce qui est réuni. Rien d'autre. */
function investProjetPublic(array $e, array $P, array $R, array $placements): array
{
    $c = $e['candidat'];
    return ['id' => $e['id'], 'ville' => $e['ville'], 'province' => $e['province'], 'ouverture' => $P['ouverture'] ?? $e['ouverture'],
        'lat' => $e['lat'] !== null ? round($e['lat'], 2) : null, 'lng' => $e['lng'] !== null ? round($e['lng'], 2) : null,
        'candidat' => $c !== null && !$c['ferme'], 'reuni' => investReuni($R, $placements)];
}

/** Le même emplacement pour un investisseur : plus le lieu, les chiffres, et le candidat s'il a accepté d'être montré. */
function investProjetEspace(array $e, array $P, array $R, array $placements, array $comptes, array $pres, int $moi, int $nbEtapes, array $etapes): array
{
    $c = $e['candidat']; $pub = $c !== null && !$c['ferme'] ? ($pres[$c['id']]['publie'] ?? null) : null;
    $inv = [];
    foreach ($placements as $p) {
        if (!in_array($p['statut'], ['contrat', 'en_cours'], true)) { continue; }
        $q = $comptes[$p['compteId']] ?? null; $cache = $p['incognito'] && $p['compteId'] !== $moi;
        $inv[] = ['nom' => $cache ? null : ($p['compteId'] === $moi ? 'Vous' : ((string) ($q['affiche'] ?? '') ?: null)), 'description' => $cache ? '' : (string) ($q['description'] ?? ''), 'montant' => $p['montant']];
    }
    return ['lieu' => $e['lieu'], 'cp' => $e['cp'], 'surface' => $e['surface'], 'score' => $e['score'], 'menages' => $e['menages'], 'concurrents' => $e['concurrents'],
        'parking' => isset($P['parking']) ? (int) $P['parking'] : null, 'ca' => $e['ca'], 'caSource' => $e['caSource'], 'loyer' => $e['loyer'], 'charges' => $e['charges'], 'budget' => $e['budget'],
        'investisseurs' => $inv, 'attente' => $c !== null && !$c['ferme'] && $pub === null,
        'presentation' => $pub === null ? null : ['prenom' => $c['prenom'], 'etape' => $c['etape'], 'nbEtapes' => $nbEtapes, 'etapeNom' => $etapes[$c['etape'] - 1] ?? '',
            // L'avis de l'équipe porte sur UN candidat : il ne passe pas au suivant.
            'pointFort' => (int) ($P['avis_candidat_id'] ?? 0) === $c['id'] ? (string) $P['point_fort'] : '', 'pointSuivre' => (int) ($P['avis_candidat_id'] ?? 0) === $c['id'] ? (string) $P['point_suivre'] : '',
            'cv' => investDocuments('candidat', (string) $c['id'])[0]['id'] ?? null] + $pub,
        'creneaux' => $pub === null ? [] : investCreneaux($e['id'], $moi),
        'documents' => investDocuments('projet', (string) $e['id'])] + investProjetPublic($e, $P, $R, $placements);
}

/** Les moments proposés pour rencontrer le candidat : les libres, et le mien. */
function investCreneaux(int $opp, int $moi): array
{
    return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'debut' => $r['debut'], 'lieu' => $r['lieu'], 'moi' => (int) $r['compte_id'] === $moi],
        Db::rows('SELECT * FROM inv_creneau WHERE opp_id = ? AND debut > NOW() AND (compte_id IS NULL OR compte_id = ?) ORDER BY debut', [$opp, $moi]));
}

/** Les emplacements publiés, avec leurs placements : [emplacement, ligne inv_projet, placements]. */
function investPublies(): array
{
    $emp = investEmplacements(); $pl = [];
    foreach (investPlacements() as $p) { if ($p['oppId'] !== null) { $pl[$p['oppId']][] = $p; } }
    $out = [];
    foreach (Db::rows('SELECT * FROM inv_projet WHERE publie = 1 ORDER BY opp_id') as $P) { $id = (int) $P['opp_id']; if (isset($emp[$id])) { $out[$id] = [$emp[$id], $P, $pl[$id] ?? []]; } }
    return $out;
}

/** Les actions déjà vendues (au contrat ou payées). */
function investActionsVendues(): int
{
    return (int) (Db::row("SELECT COALESCE(SUM(nb_actions), 0) AS n FROM inv_placement WHERE nature = 'actions' AND statut IN ('contrat', 'en_cours')")['n'] ?? 0);
}

/** Le reste à vendre aux investisseurs : au plus 100 % moins la part d'Asima. null : actions pas encore fixées. */
function investActionsReste(array $R): ?int
{
    return $R['nbActions'] === null || $R['prixAction'] === null ? null : max(0, (int) floor($R['nbActions'] * (100 - $R['partAsima']) / 100) - investActionsVendues());
}

/** Les magasins ouverts tels que CET investisseur a le droit de les voir. */
function investVueMagasins(array $R, array $mesPlacements): array
{
    $D = investMagasins(); $fin = $D['fin'];
    $mags = array_values(array_filter($D['magasins'], static fn (array $m): bool => $m['serie'] !== []));
    $prets = [];
    foreach ($mesPlacements as $p) { if ($p['nature'] === 'pret' && $p['statut'] === 'en_cours' && $p['shopId'] !== null) { $prets[] = (string) $p['shopId']; } }
    $accords = array_map('strval', array_column(Db::rows('SELECT shop_id FROM inv_magasin WHERE accord = 1'), 'shop_id'));
    $V = investVisibles(array_column($mags, 'id'), $accords, $prets);
    $m12 = investMois($fin, 12); $avant = array_slice(investMois($fin, 24), 0, 12); $vues = []; $ventes = 0.0; $n = 0; $ventesAvant = 0.0; $caches0 = 0;
    foreach ($mags as $m) {
        $c = investCompte($m['serie'], $m12); $c0 = investCompte($m['serie'], $avant);
        $ventes += $c['ca'] ?? 0; $n += $c['mois'] ?? 0; $ventesAvant += $c0['ca'] ?? 0;
        if (!in_array($m['id'], $V['montres'], true)) { if ($c0 !== null) { $caches0++; } continue; }
        $pret = in_array($m['id'], $prets, true); $cm = investCompte($m['serie'], [$fin]);
        $val = []; foreach ([12, 9, 6, 3, 0] as $r) { $f = date('Y-m', strtotime($fin . '-01 -' . $r . ' months')); $val[] = ['mois' => $f, 'valeur' => investValeur($m['serie'], $f, (float) $R['multiple'])]; }
        $vues[] = ['id' => $m['id'], 'nom' => $m['nom'], 'pret' => $pret, 'compte' => $c, 'compteMois' => $cm, 'valeur' => $val, 'score' => investScore($m['mesures']), 'mesures' => $m['mesures'],
            'objectifs' => investObjectifs($R, $cm, $m['ttc'][$fin] ?? null, $m['budget'][$fin] ?? null, $m['mesures']),
            // Le rapport complet : seulement là où il a prêté.
            'ventes' => $pret ? array_map(static fn (string $f): array => ['mois' => $f, 'ca' => $m['serie'][$f]['ca'] ?? null], $m12) : null,
            'rapports' => $pret ? Db::rows('SELECT mois, resume, actions FROM inv_rapport WHERE shop_id = ? AND publie = 1 ORDER BY mois DESC LIMIT 12', [$m['id']]) : null,
            'documents' => $pret ? investDocuments('magasin', $m['id']) : []];
    }
    return ['fin' => $fin, 'magasins' => $vues, 'nbMagasins' => count($mags), 'nbCaches' => count($V['caches']),
        'reseau' => $V['total'] && $mags !== [] ? ['ventes' => round($ventes, 2), 'moisMagasins' => $n, 'redevances' => investRedevances($R, $ventes, $n),
            // L'année d'avant ne se montre pas si elle trahit un seul magasin caché.
            'ventesAvant' => $caches0 !== 1 && $ventesAvant > 0 ? round($ventesAvant, 2) : null] : null];
}

/** Tout ce que l'espace d'un investisseur affiche. */
function investEspace(array $moi): array
{
    $R = investReglages(); $crm = investCrm(); $id = (int) $moi['id']; $mes = investPlacements($id);
    $comptes = array_column(Db::rows('SELECT id, affiche, description FROM inv_compte'), null, 'id'); $pres = investPresentations(); $projets = [];
    foreach (investPublies() as [$e, $P, $pl]) { $projets[] = investProjetEspace($e, $P, $R, $pl, $comptes, $pres, $id, count($crm['etapes']), $crm['etapes']); }
    $auj = date('Y-m-d'); $vendues = investActionsVendues();
    return ['moi' => ['nom' => $moi['nom'], 'affiche' => $moi['affiche'], 'description' => $moi['description']], 'reglages' => $R, 'aujourdhui' => $auj,
        'situation' => investSituation($mes, $R['prixAction'], $auj),
        'placements' => array_map(static fn (array $p): array => $p + ['prochain' => investProchain($p, $auj), 'echeancier' => $p['nature'] === 'pret' ? investEcheancier($p) : []], array_values(array_filter($mes, static fn (array $p): bool => $p['statut'] !== 'annule'))),
        'projets' => $projets, 'magasins' => investVueMagasins($R, $mes),
        'actions' => ['vendues' => $vendues, 'reste' => investActionsReste($R)],
        'documents' => ['compte' => investDocuments('compte', (string) $id), 'type' => investDocuments('type'), 'marque' => investDocuments('marque')], 'vues' => (object) investVues(),
        'crmMuet' => $crm['muet']];
}

/** L'emplacement du candidat connecté. */
function investEmplacementDe(int $cand): ?array
{
    foreach (investEmplacements() as $e) { if (($e['candidat']['id'] ?? 0) === $cand) { return $e; } }
    return null;
}

/** Tout ce que l'espace d'un candidat affiche. Il voit le nom de ses investisseurs, même incognito (décision de Sam). */
function investCandidat(array $moi): array
{
    $R = investReglages(); $crm = investCrm(); $cid = (int) $moi['candidat_id']; $e = investEmplacementDe($cid); $p = investPresentations()[$cid] ?? null;
    $inv = []; $rdv = []; $reuni = null;
    if ($e !== null) {
        $pl = array_values(array_filter(investPlacements(), static fn (array $x): bool => $x['oppId'] === $e['id'] && !in_array($x['statut'], ['annule', 'termine'], true)));
        $noms = array_column(Db::rows('SELECT id, nom, description FROM inv_compte'), null, 'id');
        foreach ($pl as $x) { $inv[] = ['nom' => $noms[$x['compteId']]['nom'] ?? '', 'description' => $noms[$x['compteId']]['description'] ?? '', 'montant' => $x['montant'], 'statut' => $x['statut'], 'incognito' => $x['incognito']]; }
        $rdv = Db::rows('SELECT c.debut, c.lieu, k.nom FROM inv_creneau c JOIN inv_compte k ON k.id = c.compte_id WHERE c.opp_id = ? AND c.debut > NOW() ORDER BY c.debut', [$e['id']]);
        $reuni = investReuni($R, $pl);
    }
    return ['moi' => ['nom' => $moi['nom']], 'etapes' => $crm['etapes'], 'crmMuet' => $crm['muet'],
        'projet' => $e === null ? null : ['ville' => $e['ville'], 'lieu' => $e['lieu'], 'province' => $e['province'], 'etape' => $e['candidat']['etape'], 'ouverture' => Db::row('SELECT ouverture FROM inv_projet WHERE opp_id = ?', [$e['id']])['ouverture'] ?? $e['ouverture'], 'reuni' => $reuni],
        'presentation' => ['statut' => $p['statut'] ?? 'brouillon', 'motif' => $p['motif'] ?? '', 'contenu' => $p['brouillon'] ?? [], 'enLigne' => ($p['publie'] ?? null) !== null, 'accord' => ($p['accord_le'] ?? null) !== null],
        'cv' => investDocuments('candidat', (string) $cid)[0] ?? null, 'investisseurs' => $inv, 'rencontres' => $rdv, 'rendezVous' => array_values(array_filter($e['candidat']['rendezVous'] ?? [], static fn (array $r): bool => $r['debut'] > date('Y-m-d H:i:s')))];
}

/* --- les fichiers ------------------------------------------------------------------------------------------------------- */

/** Le fichier envoyé (champ `fichier`) : [contenu, mime, null] ou [null, null, message]. Le type se lit dans le contenu. */
function investFichierRecu(array $mimes): array
{
    $f = $_FILES['fichier'] ?? null;
    if (!is_array($f) || is_array($f['error'] ?? null) || (int) $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) { return [null, null, 'Le fichier n’est pas arrivé (8 Mo au plus).']; }
    if ((int) $f['size'] <= 0 || (int) $f['size'] > INVEST_FICHIER_MAX) { return [null, null, 'Le fichier dépasse 8 Mo.']; }
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file((string) $f['tmp_name']);
    return in_array($mime, $mimes, true) ? [(string) file_get_contents((string) $f['tmp_name']), $mime, null] : [null, null, 'Format refusé.'];
}

function investDocumentEcrire(string $cible, string $ref, string $titre, string $desc, string $contenu, string $mime, string $par): int
{
    Db::exec('INSERT INTO inv_document (cible, ref, titre, description, mime, taille, contenu, cree_le, cree_par) VALUES (?,?,?,?,?,?,?,NOW(),?)', [$cible, $ref, $titre, $desc, $mime, strlen($contenu), $contenu, $par]);
    return (int) Db::pdo()->lastInsertId();
}

/** Les vues déposées : place => numéro du document. */
function investVues(): array
{
    return array_map('intval', array_column(Db::rows("SELECT id, ref FROM inv_document WHERE cible = 'vue' ORDER BY id"), 'id', 'ref'));
}

/** Ce document est-il lisible par ce compte ? */
function investDocumentPermis(array $d, array $moi): bool
{
    $ref = (string) $d['ref'];
    if ($moi['role'] === 'candidat') { return $d['cible'] === 'candidat' && $ref === (string) $moi['candidat_id']; }
    switch ($d['cible']) {
        case 'type': case 'marque': case 'vue': return true;
        case 'compte': return $ref === (string) $moi['id'];
        case 'projet': return isset(investPublies()[(int) $ref]);
        case 'magasin': foreach (investPlacements((int) $moi['id']) as $p) { if ($p['nature'] === 'pret' && $p['statut'] === 'en_cours' && (string) $p['shopId'] === $ref) { return true; } } return false;
        case 'candidat':
            if ((investPresentations()[(int) $ref]['publie'] ?? null) === null) { return false; }
            foreach (investPublies() as [$e]) { if (($e['candidat']['id'] ?? 0) === (int) $ref && !$e['candidat']['ferme']) { return true; } }
            return false;
    }
    return false;
}

function investDocumentServir(array $d): never
{
    header('Content-Type: ' . $d['mime']); header('Content-Length: ' . strlen((string) $d['contenu'])); header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store'); header("Content-Security-Policy: sandbox; default-src 'none'");
    header('Content-Disposition: inline; filename="document-' . (int) $d['id'] . '.' . (INVEST_MIMES[$d['mime']] ?? 'bin') . '"');
    echo $d['contenu'];
    exit;
}

/* --- les routes --------------------------------------------------------------------------------------------------------- */

/** La demande d'accès de la page publique. Cinq par heure et par adresse ; un champ caché rempli = un robot. */
function investDemander(array $b): array
{
    $t = static fn (string $k, int $n): string => mb_substr(trim(is_scalar($b[$k] ?? '') ? (string) ($b[$k] ?? '') : ''), 0, $n);
    if ($t('site', 50) !== '') { return ['ok' => true]; }
    [$nom, $tel, $email] = [$t('nom', 120), $t('telephone', 40), mb_strtolower($t('email', 160))];
    if (mb_strlen($nom) < 2 || !preg_match('/\d{6,}/', (string) preg_replace('/\D/', '', $tel)) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) { return investErreur(422, 'Vérifiez le nom, le téléphone et l’e-mail.'); }
    if (empty($b['risque'])) { return investErreur(422, 'Cochez la phrase sur le risque.'); }
    $q = investReglages()['questionnaire'];
    $montant = in_array($b['montant'] ?? '', ['moins', 'un', 'plusieurs', 'marque'], true) ? $b['montant'] : '';   // plus demandé sur la page
    $region = in_array($b['region'] ?? '', ['toute', 'wallonie', 'bruxelles', 'flandre'], true) ? $b['region'] : ($q ? '' : 'toute');
    $ip = substr(hash_hmac('sha256', 'ip|' . ($_SERVER['REMOTE_ADDR'] ?? ''), investSecret()), 0, 32);
    if ((int) Db::row('SELECT COUNT(*) AS n FROM inv_demande WHERE ip_hash = ? AND cree_le > NOW() - INTERVAL 1 HOUR', [$ip])['n'] >= 5) { return investErreur(429, 'Trop de demandes. Réessayez dans une heure.'); }
    $j = $q ? bin2hex(random_bytes(24)) : null;
    Db::exec('INSERT INTO inv_demande (nom, telephone, email, montant, region, ip_hash, suite_hash, cree_le) VALUES (?,?,?,?,?,?,?,NOW())', [$nom, $tel, $email, $montant, $region, $ip, $j === null ? null : hash('sha256', $j)]);
    return ['ok' => true] + ($j === null ? [] : ['suite' => $j]);
}

/** Les réponses du questionnaire, pour une demande faite il y a moins d'un jour. Rend ce qui colle aux réponses. */
function investQuestionnaire(array $b): array
{
    $R = investReglages();
    if (!$R['questionnaire']) { return investErreur(404, 'Le questionnaire n’est pas ouvert.'); }
    $j = is_string($b['suite'] ?? null) && preg_match('/^[a-f0-9]{48}$/', $b['suite']) ? $b['suite'] : '';
    $d = $j === '' ? null : Db::row("SELECT id FROM inv_demande WHERE suite_hash = ? AND statut = 'nouvelle' AND cree_le > NOW() - INTERVAL 1 DAY", [hash('sha256', $j)]);
    if ($d === null) { return investErreur(403, 'Votre demande est bien arrivée. Nous vous téléphonons.'); }
    $r = investReponses($b['reponses'] ?? null);
    if ($r === null) { return investErreur(422, 'Il manque une réponse.'); }
    $p = investProposition($r, (bool) investActionsReste($R));
    Db::exec('UPDATE inv_demande SET reponses = ?, proposition = ?, rappel = GREATEST(rappel, ?) WHERE id = ?', [json_encode($r, JSON_UNESCAPED_UNICODE), $p, empty($b['rappel']) ? 0 : 1, (int) $d['id']]);
    return ['ok' => true, 'proposition' => $p];
}

/** L'intérêt d'un investisseur : un seul par magasin (et un pour la marque). Il n'engage à rien et ne compte pas comme réuni. */
function investInteret(array $moi, array $b): array
{
    $R = investReglages(); $id = (int) $moi['id']; $actions = ($b['nature'] ?? '') === 'actions'; $opp = $actions ? null : (int) ($b['oppId'] ?? 0);
    if ($actions) {
        $n = (int) ($b['nbActions'] ?? 0); $reste = investActionsReste($R);
        if ($reste === null) { return investErreur(409, 'Le prix de l’action n’est pas encore fixé.'); }
        if ($n < 1 || $n > $reste || $n * $R['prixAction'] < $R['min']) { return investErreur(422, 'Ce nombre d’actions n’est pas possible.'); }
        $montant = $n * $R['prixAction'];
    } else {
        $P = investPublies()[$opp] ?? null;
        if ($P === null) { return investErreur(404, 'Ce magasin n’est plus proposé.'); }
        $reste = investReuni($R, $P[2])['reste']; $montant = is_numeric($b['montant'] ?? null) ? round((float) $b['montant'], 2) : 0.0; $n = null;
        if ($reste <= 0) { return investErreur(409, 'Ce magasin est complet.'); }
        if ($montant > $reste || $montant < min((float) $R['min'], $reste)) { return investErreur(422, 'Ce montant n’est pas possible pour ce magasin.'); }
    }
    foreach (investPlacements($id) as $p) {
        if ($p['statut'] === 'interet' && $p['nature'] === ($actions ? 'actions' : 'pret') && $p['oppId'] === $opp) { return investErreur(409, 'Votre intérêt est déjà signalé.'); }
    }
    Db::exec('INSERT INTO inv_placement (compte_id, nature, opp_id, libelle, montant, taux, duree, nb_actions, prix_action, statut, incognito, cree_le) VALUES (?,?,?,?,?,?,?,?,?,\'interet\',?,NOW())',
        [$id, $actions ? 'actions' : 'pret', $opp, $actions ? '' : (string) investEmplacements()[$opp]['ville'], $montant, $actions ? null : $R['taux'], $actions ? null : $R['duree'], $n, $actions ? $R['prixAction'] : null, empty($b['incognito']) ? 0 : 1]);
    return ['ok' => true];
}

/** Prendre un moment avec un candidat ; celui qu'il avait pour ce magasin se libère. Le premier arrivé l'a. */
function investPrendreCreneau(array $moi, int $cr): array
{
    $c = Db::row('SELECT * FROM inv_creneau WHERE id = ?', [$cr]); $P = $c !== null ? (investPublies()[(int) $c['opp_id']] ?? null) : null;
    $cand = $P[0]['candidat'] ?? null;
    if ($c === null || $cand === null || $cand['ferme'] || (investPresentations()[$cand['id']]['publie'] ?? null) === null) { return investErreur(404, 'Ce moment n’est plus proposé.'); }
    if (Db::exec('UPDATE inv_creneau SET compte_id = ?, pris_le = NOW() WHERE id = ? AND compte_id IS NULL AND debut > NOW()', [(int) $moi['id'], $cr]) !== 1) { return investErreur(409, 'Ce moment vient d’être pris.'); }
    Db::exec('UPDATE inv_creneau SET compte_id = NULL, pris_le = NULL WHERE opp_id = ? AND compte_id = ? AND id <> ? AND debut > NOW()', [(int) $c['opp_id'], (int) $moi['id'], $cr]);
    return ['ok' => true];
}

function investRouteEspace(string $method, string $r, array $moi): array
{
    $id = (int) $moi['id'];
    if ($method === 'GET' && $r === '') { return investEspace($moi); }
    if ($method === 'POST' && $r === '/interets') { return investInteret($moi, body()); }
    if (preg_match('#^/interets/(\d+)$#', $r, $m)) {
        if ($method === 'DELETE') { return Db::exec("UPDATE inv_placement SET statut = 'annule', maj_le = NOW() WHERE id = ? AND compte_id = ? AND statut = 'interet'", [(int) $m[1], $id]) === 1 ? ['ok' => true] : investErreur(409, 'Cet intérêt ne peut plus être retiré d’ici.'); }
        // Incognito se change à tout moment, prêt en cours compris.
        if ($method === 'PUT') { Db::exec('UPDATE inv_placement SET incognito = ? WHERE id = ? AND compte_id = ?', [empty(body()['incognito']) ? 0 : 1, (int) $m[1], $id]); return ['ok' => true]; }
    }
    if (preg_match('#^/creneaux/(\d+)$#', $r, $m)) {
        if ($method === 'POST') { return investPrendreCreneau($moi, (int) $m[1]); }
        if ($method === 'DELETE') { Db::exec('UPDATE inv_creneau SET compte_id = NULL, pris_le = NULL WHERE id = ? AND compte_id = ?', [(int) $m[1], $id]); return ['ok' => true]; }
    }
    if ($method === 'PUT' && $r === '/profil') {
        $b = body(); $a = trim(is_string($b['affiche'] ?? null) ? $b['affiche'] : ''); $d = trim(is_string($b['description'] ?? null) ? $b['description'] : '');
        if ($a === '' || mb_strlen($a) > 80 || mb_strlen($d) > 120) { return investErreur(422, 'Nom affiché : de 1 à 80 caractères.'); }
        Db::exec('UPDATE inv_compte SET affiche = ?, description = ? WHERE id = ?', [$a, $d, $id]);
        return ['ok' => true];
    }
    return investErreur(404, 'Adresse inconnue.');
}

function investRouteCandidat(string $method, string $r, array $moi): array
{
    $cid = (int) $moi['candidat_id'];
    if ($method === 'GET' && $r === '') { return investCandidat($moi); }
    if ($method === 'PUT' && $r === '/presentation') {
        $b = body(); [$v, $e] = investPresentationValider($b);
        if ($v === null) { return investErreur(422, $e); }
        $envoi = !empty($b['envoyer']);
        if ($envoi && empty($b['accord'])) { return investErreur(422, 'Donnez votre accord pour être montré aux investisseurs.'); }
        if ($envoi && ($v['mot'] === '' || $v['presentation'] === '' || $v['projet'] === '')) { return investErreur(422, 'Il manque votre phrase, votre présentation ou votre projet.'); }
        $s = $envoi ? 'envoye' : 'brouillon'; $now = date('Y-m-d H:i:s'); $le = $envoi ? $now : null;
        Db::exec('INSERT INTO inv_presentation (candidat_id, brouillon, statut, accord_le, envoye_le, maj_le) VALUES (?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE brouillon = VALUES(brouillon), statut = VALUES(statut), motif = \'\', accord_le = COALESCE(VALUES(accord_le), accord_le), envoye_le = COALESCE(VALUES(envoye_le), envoye_le), maj_le = VALUES(maj_le)',
            [$cid, json_encode($v, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $s, $le, $le, $now]);
        return ['ok' => true];
    }
    // Le candidat retire son accord : plus rien de lui n'est montré, tout de suite.
    if ($method === 'DELETE' && $r === '/presentation') {
        Db::exec("UPDATE inv_presentation SET publie = NULL, statut = 'brouillon', accord_le = NULL, publie_le = NULL, maj_le = NOW() WHERE candidat_id = ?", [$cid]);
        return ['ok' => true];
    }
    if ($method === 'POST' && $r === '/cv') {
        [$c, $mime, $e] = investFichierRecu(['application/pdf']);
        if ($c === null) { return investErreur(422, $e === 'Format refusé.' ? 'Le CV doit être un PDF.' : $e); }
        $n = investDocumentEcrire('candidat', (string) $cid, 'CV', '', $c, $mime, $moi['nom']);
        Db::exec("DELETE FROM inv_document WHERE cible = 'candidat' AND ref = ? AND id <> ?", [(string) $cid, $n]);
        return ['ok' => true];
    }
    return investErreur(404, 'Adresse inconnue.');
}

/** Les routes sans session du siège : la page publique, la connexion, l'espace investisseur, l'espace candidat. */
function investRoutePublique(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/invest/') || str_starts_with($path, '/invest/gestion')) { return null; }
    investTables();
    header('Cache-Control: private, no-store');
    if ($path === '/invest/public' && $method === 'GET') {
        // Rien d'un montant ni d'un taux, et pas la liste des magasins : tout cela se lit après la connexion (Sam, 02/01/2027).
        $R = investReglages();
        return ['questionnaire' => $R['questionnaire'], 'actions' => (bool) investActionsReste($R), 'projets' => investPublies() !== [], 'cms' => investCms(isset($_GET['frais']))];
    }
    if ($path === '/invest/demandes' && $method === 'POST') { return investDemander(body()); }
    if ($path === '/invest/questionnaire' && $method === 'POST') { return investQuestionnaire(body()); }
    if ($method === 'GET' && preg_match('#^/invest/photos/(\d{1,9})$#', $path, $m)) { return investPhoto((int) $m[1]); }
    if ($path === '/invest/connexion/code' && $method === 'POST') { return investVerifierCode(body()); }
    if ($path === '/invest/connexion/renvoyer' && $method === 'POST') { return investRenvoyerCode(body()); }
    if ($path === '/invest/connexion' && $method === 'POST') { return investConnexion(body()); }
    if ($path === '/invest/connexion/motdepasse' && $method === 'POST') { return investChoisirMdp(body()); }
    if ($path === '/invest/sortir' && $method === 'POST') { investCookie('', time() - 3600); return ['ok' => true]; }
    $moi = investMoi();
    if ($moi === null) { return investErreur(401, 'Connectez-vous.'); }
    if ($method === 'GET' && preg_match('#^/invest/documents/(\d+)$#', $path, $m)) {
        $d = Db::row('SELECT * FROM inv_document WHERE id = ?', [(int) $m[1]]);
        if ($d === null || !investDocumentPermis($d, $moi)) { return investErreur(404, 'Document introuvable.'); }
        investDocumentServir($d);
    }
    foreach (['espace' => 'investisseur', 'candidat' => 'candidat'] as $s => $role) {
        if ($path !== "/invest/$s" && !str_starts_with($path, "/invest/$s/")) { continue; }
        if ($moi['role'] !== $role) { return investErreur(403, 'Ce compte n’ouvre pas cette page.'); }
        $r = substr($path, strlen("/invest/$s"));
        return $role === 'candidat' ? investRouteCandidat($method, $r, $moi) : investRouteEspace($method, $r, $moi);
    }
    return investErreur(404, 'Adresse inconnue.');
}
