<?php
declare(strict_types=1);

/**
 * La connexion commune des consultants, côté cockpit (12/12/2026, spec
 * docs/superpowers/specs/2026-12-12-connexion-commune-design.md) : l'envoi du SMS, le code, le lien, le passage d'un
 * portail à l'autre, et la matrice des accès. Les tables et la session sont dans erp_connexion.php (copie commune).
 *
 *   POST /acces/telephone {telephone, retour?}   un SMS (code + lien) ; réponse identique, compte ou non
 *   POST /acces/code {telephone, code}           la session (24 h), cookie erp_s
 *   POST /acces/lien {l}                         idem, par le lien du SMS (la page le POSTE : un GET ne consomme rien)
 *   GET  /acces/aller?vers=<portail>             302 vers le portail (ticket d'une minute s'il est sur un autre hôte)
 *   GET|POST /acces/comptes, PUT /acces/comptes/{id}, POST /acces/comptes/{id}/sms|sortir, PUT /acces/reglages
 *                                                la matrice (administrateur, ou l'ancien mot de passe du siège)
 */

require_once __DIR__ . '/erp_connexion.php';

const CONNEXION_CODE_TTL = 900;   // 15 min
const CONNEXION_CODE_ESSAIS = 5;
const CONNEXION_SMS_DEBUT = "L'Atelier By : votre code de connexion";
const CONNEXION_NOMS = ['marketing' => 'Marketing', 'recrutement' => 'Recrutement', 'formation' => 'Formation',
    'ouvertures' => 'Ouvertures', 'pilotage' => 'Pilotage', 'agents' => 'Agents IA', 'commercial' => 'Commercial',
    'invest' => 'Investisseurs'];

function connexionPdo(): PDO
{
    $pdo = $GLOBALS['connexion_pdo'] ?? Db::pdo();
    erpc_schema($pdo);
    static $seme = false;   // une fois par requête
    if (!$seme) {
        $seme = true;
        try { connexionOuverturesSemer($pdo); } catch (Throwable $e) { error_log('connexion : semis du portail Ouvertures — ' . $e->getMessage()); }   // ne bloque rien
    }
    return $pdo;
}

/**
 * Le portail Ouvertures (16/12/2026) sort de Formation : une seule fois (réglage `ouvertures_seme`), chaque compte qui a
 * Formation reçoit aussi Ouvertures, pour que personne ne perde la pré-ouverture le jour de la séparation. Ensuite la
 * matrice décide seule : un Ouvertures retiré n'est jamais rendu. Rend le nombre de comptes complétés.
 */
function connexionOuverturesSemer(PDO $pdo): int
{
    if (erpc_reglage($pdo, 'ouvertures_seme') === '1') { return 0; }
    // Le réglage d'abord : un semis interrompu ne recommence pas (il rendrait Ouvertures à un compte qui l'a perdu depuis).
    erpc_reglage_ecrire($pdo, 'ouvertures_seme', '1', 'Système');
    $n = 0;
    foreach ($pdo->query('SELECT id, portails FROM erp_comptes')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $p = explode(',', (string) $r['portails']);
        if (!in_array('formation', $p, true) || in_array('ouvertures', $p, true)) { continue; }
        $p[] = 'ouvertures';
        $p = array_values(array_unique(array_merge(array_intersect(ERPC_PORTAILS, $p), array_diff($p, ERPC_PORTAILS))));
        $pdo->prepare('UPDATE erp_comptes SET portails = ? WHERE id = ?')->execute([implode(',', array_filter($p, 'strlen')), (int) $r['id']]);
        $n++;
    }
    connexionJournal('Système', "Portail Ouvertures : ouvert aux comptes de Formation ($n)");
    return $n;
}

function connexionJournal(string $qui, string $msg): void
{
    try { if (function_exists('journalAdd') && !isset($GLOBALS['connexion_pdo'])) { journalAdd($qui, 'Sécurité', null, $msg); } } catch (Throwable $e) { /* le journal ne bloque rien */ }
}

function connexionIp(): string { return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64); }

/** Les freins : combien d'essais pour cette clé depuis $secondes. */
function connexionEssais(string $cle, int $secondes): int
{
    $st = connexionPdo()->prepare('SELECT COUNT(*) FROM erp_connexion_essais WHERE cle = ? AND quand > ?');
    $st->execute([$cle, time() - $secondes]);
    return (int) $st->fetchColumn();
}

function connexionNoter(string $cle): void
{
    $pdo = connexionPdo();
    $pdo->prepare('INSERT INTO erp_connexion_essais (cle, quand) VALUES (?, ?)')->execute([$cle, time()]);
    if (random_int(1, 50) === 1) { $pdo->prepare('DELETE FROM erp_connexion_essais WHERE quand < ?')->execute([time() - 172800]); }
}

/**
 * L'adresse absolue de la page de connexion du cockpit, celle du lien du SMS : JAMAIS lue dans l'en-tête Host de la
 * requête (relecture du 12/12/2026 : un Host forgé enverrait au consultant un lien vers un autre site, qui volerait le
 * jeton). La configuration (cockpitUrl absolue), sinon l'adresse publiée du cockpit (pil_api_url d'erp_cles) ; l'hôte de
 * la requête seulement en local (localhost, 127.0.0.1). '' : inconnue, et aucun SMS ne part.
 */
function connexionPage(): string
{
    $c = connexionCockpitAbsolu();
    if ($c !== '') { return $c . 'connexion/'; }
    $c = function_exists('accesCockpit') ? (accesCockpit() ?? '/') : '/';
    if (preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', erpc_hote())) { return 'http://' . erpc_hote() . rtrim($c, '/') . '/connexion/'; }
    return '';
}

/**
 * L'adresse absolue du cockpit, finie par « / » : la configuration (cockpitUrl absolue), sinon l'adresse publiée
 * (pil_api_url d'erp_cles, https) ; '' si inconnue. Jamais l'en-tête Host. Elle sert au lien du SMS et à l'« aller »
 * que le Marketing reçoit (18/12/2026) : le Marketing est servi sur l'adresse IP, où la connexion d'atelierby.be ne vaut pas.
 */
function connexionCockpitAbsolu(): string
{
    $c = function_exists('accesCockpit') ? (accesCockpit() ?? '/') : '/';
    if (preg_match('#^https?://[^/\s"\'<>]+#i', $c)) { return rtrim($c, '/') . '/'; }
    $pil = function_exists('erpCle') ? erpCle('pil_api_url') : '';
    if (preg_match('#^(https://[a-z0-9.-]+(?::\d+)?(?:/[^\s"\'<>]*)?)/api/cockpit/?$#i', $pil, $m)) { return rtrim($m[1], '/') . '/'; }
    return '';
}

/** Le texte FIXE du SMS (spec). */
function connexionTexteSms(string $code, string $lien): string
{
    return CONNEXION_SMS_DEBUT . ' est ' . substr($code, 0, 3) . ' ' . substr($code, 3) . '. Ou ouvrez : ' . $lien
        . ' — valable 15 min, ne le partagez pas.';
}

/** Le SMS part par le CRM (SMSAPI, route d'intégration, jeton de service). Les tests le remplacent. */
function connexionSmsEnvoyer(string $tel, string $texte): bool
{
    if (is_callable($GLOBALS['connexion_sms_test'] ?? null)) { return (bool) ($GLOBALS['connexion_sms_test'])($tel, $texte); }
    $base = rtrim(erpCle('rec_api_url'), '/');
    $tok = erpCle('erp_jeton_service');
    if ($base === '' || $tok === '' || !preg_match('#^https?://#i', $base)) { error_log('connexion : SMS impossible (adresse du Recrutement ou jeton de service absent)'); return false; }
    $url = $base . '/v1/integration/recrutement/sms-connexion';
    $corps = json_encode(['telephone' => $tel, 'texte' => $texte], JSON_UNESCAPED_UNICODE);
    $essai = static function (array $opts = []) use ($url, $tok, $corps): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, $opts + [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $corps, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-Service-Token: ' . $tok]]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, is_string($raw) ? $raw : ''];
    };
    [$code, $raw] = $essai();
    if ($code === 0) {   // même serveur : l'adresse publique peut ne pas répondre (NAT en épingle)
        $p = parse_url($url);
        $hote = (string) ($p['host'] ?? '');
        $port = (int) ($p['port'] ?? (($p['scheme'] ?? '') === 'https' ? 443 : 80));
        if ($hote !== '' && !filter_var($hote, FILTER_VALIDATE_IP)) { [$code, $raw] = $essai([CURLOPT_RESOLVE => ["$hote:$port:127.0.0.1"]]); }
    }
    $j = json_decode($raw, true);
    if ($code !== 200 || empty($j['ok'])) { error_log('connexion : SMS non parti (HTTP ' . $code . ') ' . substr((string) ($j['error'] ?? ''), 0, 200)); return false; }
    return true;
}

/** Envoie la réponse JSON et ferme la connexion ; le travail qui suit (le SMS) ne retarde pas la réponse. CLI : rien. */
function connexionRepondreAvant(array $reponse): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) { return; }
    ignore_user_abort(true);
    $j = json_encode($reponse, JSON_UNESCAPED_UNICODE);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Length: ' . strlen($j));
    header('Connection: close');
    echo $j;
    while (ob_get_level() > 0) { ob_end_flush(); }
    flush();
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
}

/** Un nouveau code pour ce compte (les précédents meurent) ; le SMS part. Rend vrai si SMSAPI l'a pris. */
function connexionEnvoyerCode(array $compte, string $retour = ''): bool
{
    $page = connexionPage();
    if ($page === '') { error_log('connexion : SMS non envoyé — adresse du cockpit inconnue (cockpitUrl ou pil_api_url)'); return false; }
    $pdo = connexionPdo();
    // Un nouveau SMS ne tue pas les précédents (un inconnu ne doit pas pouvoir couper le code d'un consultant) : trois
    // codes vivants au plus, le plus ancien meurt.
    $st = $pdo->prepare('SELECT id FROM erp_connexion_codes WHERE compte_id = ? AND utilise_le IS NULL AND expire > ? ORDER BY id DESC');
    $st->execute([$compte['id'], time()]);
    foreach (array_slice($st->fetchAll(PDO::FETCH_COLUMN), 2) as $vieux) {
        $pdo->prepare('UPDATE erp_connexion_codes SET utilise_le = ? WHERE id = ?')->execute([erpc_maintenant(), (int) $vieux]);
    }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $lien = erpc_aleatoire(16);
    $pdo->prepare('INSERT INTO erp_connexion_codes (compte_id, code_hash, lien_hash, expire, cree_le, ip, retour) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$compte['id'], hash('sha256', $code), hash('sha256', $lien), time() + CONNEXION_CODE_TTL, erpc_maintenant(),
            connexionIp(), $retour !== '' ? substr($retour, 0, 500) : null]);
    return connexionSmsEnvoyer((string) $compte['telephone'], connexionTexteSms($code, $page . '?l=' . $lien));
}

/**
 * ?retour= : gardé s'il est un chemin de cet hôte, une adresse de cet hôte, ou une adresse https d'un hôte du même
 * domaine que le cookie (18/12/2026 : demandée depuis crm.atelierby.be, la connexion y ramène). Jamais un autre site.
 */
function connexionRetour(string $r): string
{
    $r = trim($r);
    if ($r === '' || strlen($r) > 500 || preg_match('#[\s"\'<>\\\\]#', $r)) { return ''; }
    if (preg_match('#^/(?!/)#', $r)) { return $r; }
    if (!preg_match('#^https?://#i', $r)) { return ''; }
    $u = parse_url($r);
    $h = strtolower((string) ($u['host'] ?? ''));
    if ($h === '' || isset($u['user']) || isset($u['pass'])) { return ''; }
    if ($h === preg_replace('/:\d+$/', '', erpc_hote())) { return $r; }
    return strtolower((string) ($u['scheme'] ?? '')) === 'https' && erpc_meme_domaine($h) ? $r : '';
}

/** La session ouverte : la réponse rendue à la page (nom, portails permis, retour). */
function connexionOuvrir(array $compte, ?string $retour): array
{
    erpc_session_ouvrir(connexionPdo(), $compte['id'], time() + ERPC_SESSION);
    connexionJournal($compte['nom'], 'Connexion par SMS');
    return ['ok' => true, 'nom' => $compte['nom'], 'prenom' => explode(' ', trim((string) $compte['nom']))[0],
        'portails' => connexionPortailsDe($compte), 'admin' => $compte['admin'], 'retour' => connexionRetour((string) $retour),
        'dernier' => $compte['dernier_portail'] ?? null];
}

/** Les portails (accesPortails) que ce compte a le droit d'ouvrir, dans l'ordre. */
function connexionPortailsDe(?array $compte): array
{
    $tous = function_exists('accesPortails') ? accesPortails() : [];
    if ($compte === null) { return $tous; }
    return array_values(array_filter($tous, static fn (array $p): bool => erpc_permis($compte, (string) $p['cle'])));
}

/** L'identité de la session erp_s, dans la forme d'accesIdentite, ou null. */
function connexionIdentite(): ?array
{
    try { $c = erpc_session(connexionPdo()); } catch (Throwable $e) { return null; }
    if ($c === null) { return null; }
    return ['role' => 'siege', 'source' => 'telephone', 'nom' => (string) $c['nom'], 'compteId' => $c['id'], 'portails' => $c['portails'],
        'admin' => $c['admin'], 'shops' => null, 'bo' => null, 'csrf' => null, 'compte' => $c];
}

/** Le portail d'une route de l'API du cockpit. */
function connexionPortailDe(string $path): string
{
    // Les compteurs des écrans (17/12/2026, src/usage_portails.php) : chaque portail compte ses écrans et déclare son
    // rail, quelle que soit la méthode — commun à tout le siège. La lecture (/ecrans/vues) reste au Pilotage.
    if ($path === '/ecrans/vue' || $path === '/ecrans/rail') { return 'commun'; }
    // Le suivi des ouvertures (16/12/2026) : son API vit sous /formation/suivi-franchise, son portail est Ouvertures.
    if ($path === '/formation/suivi-franchise' || str_starts_with($path, '/formation/suivi-franchise/')) { return 'ouvertures'; }
    if ($path === '/formation' || str_starts_with($path, '/formation/')) { return 'formation'; }
    foreach (['/commercial', '/prospection'] as $p) { if ($path === $p || str_starts_with($path, $p . '/')) { return 'commercial'; } }
    if ($path === '/scouting/demarchage') { return 'commercial'; }
    // Les Investisseurs (02/01/2027) : seule la gestion du siège compte pour ce portail. Les pages des investisseurs et
    // des candidats ont leur propre session (cookie inv_s) et passent avant la garde du cockpit.
    if ($path === '/invest/gestion' || str_starts_with($path, '/invest/gestion/')) { return 'invest'; }
    return 'pilotage';
}

function connexionFermeture(): bool
{
    static $memo = null;   // une lecture par requête (les tests, qui changent la base en cours de route, relisent)
    if ($memo !== null && !isset($GLOBALS['connexion_pdo'])) { return $memo; }
    try { return $memo = erpc_fermeture(connexionPdo()); } catch (Throwable $e) { return false; }
}

function connexionTelephoneSeule(): bool
{
    try { return erpc_telephone_seule(connexionPdo()); } catch (Throwable $e) { return false; }
}

/** Où mène « aller vers <portail> » : l'adresse du portail (+ ticket s'il est sur un autre hôte), ou la connexion. */
function connexionAllerCible(string $vers): string
{
    $page = connexionPage();
    $id = connexionIdentite();
    if ($id === null) { return $page . '?retour=' . rawurlencode((erpc_https() ? 'https://' : 'http://') . erpc_hote() . (string) ($_SERVER['REQUEST_URI'] ?? '/')); }
    $cible = null;
    foreach (connexionPortailsDe($id['compte']) as $p) { if ($p['cle'] === $vers) { $cible = $p; } }
    if ($cible === null || empty($cible['url'])) { return $page . '?choix=1'; }
    $url = (string) $cible['url'];
    connexionPdo()->prepare('UPDATE erp_comptes SET dernier_portail = ? WHERE id = ?')->execute([$vers, $id['compteId']]);
    // Le Recrutement et le Marketing tiennent leur propre session : toujours un ticket. Les autres portails sont des pages
    // du cockpit : sur le même hôte, le cookie erp_s suffit.
    $h = parse_url($url, PHP_URL_HOST);
    $memeHote = !is_string($h) || strtolower($h) === preg_replace('/:\d+$/', '', erpc_hote());
    if ($memeHote && !in_array($vers, ['recrutement', 'marketing'], true)) { return $url; }
    $t = erpc_ticket_creer(connexionPdo(), $id['compteId'], (int) $id['compte']['session_expire'], (int) $id['compte']['session_id']);
    return $url . (str_contains($url, '?') ? '&' : '?') . 'erp_ticket=' . $t;
}

/** Qui peut tenir la matrice : un administrateur connecté par SMS, ou l'ancien mot de passe du siège tant qu'il vaut. */
function connexionAdmin(): ?string
{
    $id = connexionIdentite();
    if ($id !== null) { return $id['admin'] ? $id['nom'] : null; }
    if (!connexionTelephoneSeule() && function_exists('authOk') && authOk()) { return 'Siège'; }
    return null;
}

function connexionCompteSortie(array $c): array
{
    return ['id' => $c['id'], 'nom' => $c['nom'], 'telephone' => $c['telephone'], 'email' => $c['email'], 'portails' => $c['portails'],
        'admin' => $c['admin'], 'actif' => $c['actif'], 'derniereConnexion' => $c['derniere_connexion'], 'creeLe' => $c['cree_le'],
        'etat' => !$c['actif'] ? 'desactive' : ($c['derniere_connexion'] ? 'actif' : 'attente')];
}

/** Lecture et contrôle d'une fiche de la matrice ; [erreur|null, valeurs]. */
function connexionLireFiche(array $b, ?array $avant): array
{
    $v = [];
    $v['nom'] = array_key_exists('nom', $b) ? trim(mb_substr((string) $b['nom'], 0, 120)) : ($avant['nom'] ?? '');
    $v['telephone'] = array_key_exists('telephone', $b) ? erpc_telephone((string) $b['telephone']) : ($avant['telephone'] ?? '');
    $v['email'] = array_key_exists('email', $b) ? strtolower(trim((string) $b['email'])) : ($avant['email'] ?? '');
    $v['portails'] = array_key_exists('portails', $b) ? array_values(array_intersect(ERPC_PORTAILS, (array) $b['portails'])) : ($avant['portails'] ?? []);
    $v['admin'] = array_key_exists('admin', $b) ? (bool) $b['admin'] : (bool) ($avant['admin'] ?? false);
    $v['actif'] = array_key_exists('actif', $b) ? (bool) $b['actif'] : (bool) ($avant['actif'] ?? true);
    if ($v['nom'] === '') { return ['Le nom est obligatoire.', $v]; }
    if ($v['telephone'] === '') { return ['Ce numéro de mobile n’est pas valable.', $v]; }
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) { return ['Cette adresse e-mail n’est pas valable.', $v]; }
    return [null, $v];
}

function connexionRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/acces/')) { return null; }
    // Une écriture ne vient que des pages du cockpit, en JSON : un formulaire d'un autre site (CSRF, même un voisin
    // *.atelierby.be à qui SameSite=Lax laisse passer le cookie) ne peut pas poser cet en-tête sans CORS.
    if (in_array($method, ['POST', 'PUT', 'DELETE'], true) && !str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '')), 'application/json')) {
        http_response_code(415);
        return ['error' => 'Requête refusée (JSON attendu).'];
    }
    $b = in_array($method, ['POST', 'PUT'], true) ? body() : [];

    // La page d'accueil (02/01/2027, Sam : « mettre une page d'accueil avec l'accès à tous les portails ») : les portes,
    // telles qu'accesPortails() les définit. Ouverte, sans session, comme toutes les routes /acces/* : elle ne rend que ce
    // qui est déjà public — le nom, le rôle et l'adresse de chaque portail. Jamais qui a accès à quoi : la page ne sait pas
    // qui la lit, et chaque portail garde sa propre porte. Un portail dont l'adresse est inconnue n'est pas rendu.
    if ($method === 'GET' && $path === '/acces/portails') {
        $tous = function_exists('accesPortails') ? accesPortails() : [];
        return ['portails' => array_values(array_filter($tous, static fn (array $p): bool => !empty($p['url'])))];
    }

    if ($method === 'POST' && $path === '/acces/telephone') {
        $tel = erpc_telephone((string) ($b['telephone'] ?? ''));
        if ($tel === '') { http_response_code(422); return ['error' => 'Ce numéro de mobile n’est pas valable.']; }
        $ip = 'ip:' . connexionIp();
        if (connexionEssais($ip, 900) >= 20) { http_response_code(429); return ['error' => 'Trop de demandes depuis cet appareil. Réessayez dans un quart d’heure.']; }
        connexionNoter($ip);
        $reponse = ['ok' => true, 'message' => 'Si ce numéro a un accès, un SMS de connexion vient de partir.'];
        // Les freins par numéro ET par adresse : un inconnu ailleurs ne bloque pas les SMS du consultant ; 20 par jour
        // et par numéro au plus, toutes adresses confondues (le coût des SMS).
        $cle = 't:' . $tel . '|' . connexionIp();
        $freine = connexionEssais($cle, 900) >= 3 || connexionEssais($cle, 86400) >= 10 || connexionEssais('tj:' . $tel, 86400) >= 20;
        if (!$freine) { connexionNoter($cle); connexionNoter('tj:' . $tel); }
        $compte = $freine ? null : erpc_compte_par_tel(connexionPdo(), $tel);
        $retour = connexionRetour((string) ($b['retour'] ?? ''));
        // La réponse part AVANT le SMS : sa durée ne dit pas si le numéro a un compte.
        connexionRepondreAvant($reponse);
        if ($compte !== null && $compte['actif']) { connexionEnvoyerCode($compte, $retour); }
        if (PHP_SAPI !== 'cli') { exit; }
        return $reponse;
    }

    if ($method === 'POST' && $path === '/acces/code') {
        $ip = 'c:' . connexionIp();
        if (connexionEssais($ip, 900) >= 20) { http_response_code(429); return ['error' => 'Trop d’essais depuis cet appareil. Réessayez dans un quart d’heure.']; }
        $pdo = connexionPdo();
        $compte = erpc_compte_par_tel($pdo, (string) ($b['telephone'] ?? ''));
        $code = preg_replace('/\D/', '', (string) ($b['code'] ?? '')) ?? '';
        connexionNoter($ip);
        if ($compte !== null && $compte['actif'] && strlen($code) === 6) {
            // Chaque essai est compté AVANT de comparer, d'un seul UPDATE (relecture : des requêtes en parallèle lisaient
            // toutes « 0 essai ») ; un code à 5 essais est mort, même juste. Le code juste n'ouvre qu'une session.
            $st = $pdo->prepare('SELECT * FROM erp_connexion_codes WHERE compte_id = ? AND utilise_le IS NULL AND expire > ? ORDER BY id DESC');
            $st->execute([$compte['id'], time()]);
            foreach ($st->fetchAll() as $ligne) {
                $u = $pdo->prepare('UPDATE erp_connexion_codes SET essais = essais + 1 WHERE id = ? AND utilise_le IS NULL AND essais < ?');
                $u->execute([$ligne['id'], CONNEXION_CODE_ESSAIS]);
                if ($u->rowCount() !== 1) { continue; }
                if (hash_equals((string) $ligne['code_hash'], hash('sha256', $code))) {
                    $c = $pdo->prepare('UPDATE erp_connexion_codes SET utilise_le = ? WHERE id = ? AND utilise_le IS NULL');
                    $c->execute([erpc_maintenant(), $ligne['id']]);
                    if ($c->rowCount() === 1) { return connexionOuvrir($compte, $ligne['retour'] ?? ''); }
                }
            }
            $pdo->prepare('UPDATE erp_connexion_codes SET utilise_le = ? WHERE compte_id = ? AND utilise_le IS NULL AND essais >= ?')
                ->execute([erpc_maintenant(), $compte['id'], CONNEXION_CODE_ESSAIS]);
        }
        usleep(isset($GLOBALS['connexion_pdo']) ? 0 : 400000);
        http_response_code(401);
        return ['error' => 'Code incorrect ou expiré.'];
    }

    if ($method === 'POST' && $path === '/acces/lien') {
        $l = (string) ($b['l'] ?? '');
        $ligne = null;
        if (preg_match('/^[A-Za-z0-9_-]{16,40}$/', $l)) {
            $pdo = connexionPdo();
            $st = $pdo->prepare('UPDATE erp_connexion_codes SET utilise_le = ? WHERE lien_hash = ? AND utilise_le IS NULL AND expire > ?');
            $st->execute([erpc_maintenant(), hash('sha256', $l), time()]);
            if ($st->rowCount() === 1) {
                $st = $pdo->prepare('SELECT * FROM erp_connexion_codes WHERE lien_hash = ?');
                $st->execute([hash('sha256', $l)]);
                $ligne = $st->fetch() ?: null;
            }
        }
        $compte = $ligne ? erpc_compte(connexionPdo(), (int) $ligne['compte_id']) : null;
        if ($compte === null || !$compte['actif']) { http_response_code(401); return ['error' => 'Ce lien n’est plus valable (déjà utilisé, ou plus de 15 minutes). Demandez un nouveau SMS.']; }
        return connexionOuvrir($compte, $ligne['retour'] ?? '');
    }

    // L'échange du ticket par un portail qui tient sa propre session sur une autre base (l'application Marketing,
    // 12/12/2026) : serveur à serveur, au jeton de service entre portails SEUL (jamais un navigateur). Le jeton est
    // vérifié avant tout, puis le portail : ni l'un ni l'autre ne consomme le ticket. Rend le compte sans son téléphone,
    // et la fin de la session d'origine, que la session du portail ne dépasse pas.
    if ($method === 'POST' && $path === '/acces/ticket') {
        if (!function_exists('erpJetonServiceOk') || !erpJetonServiceOk()) { http_response_code(401); return ['error' => 'jeton']; }
        $portail = (string) ($b['portail'] ?? '');
        if (!in_array($portail, ERPC_PORTAILS, true)) { http_response_code(422); return ['error' => 'portail inconnu']; }
        $e = erpc_ticket_echanger(connexionPdo(), (string) ($b['ticket'] ?? ''));
        if ($e === null) { http_response_code(401); return ['error' => 'ticket']; }
        if (!erpc_permis($e['compte'], $portail)) { http_response_code(403); return ['error' => 'portail', 'message' => 'Vous n’avez pas accès à ce portail.']; }
        // Le sélecteur des portails du Marketing (12/12/2026, Sam : « manque drop list ») : les portails permis au compte, et
        // l'adresse d'« aller » du cockpit vue du navigateur (même serveur), par où chaque lien passe ; null si inconnue.
        // Absolue (18/12/2026) : relative, elle se lisait sur l'adresse IP du Marketing, où la connexion ne vaut pas.
        $c = connexionCockpitAbsolu() ?: (function_exists('accesCockpit') ? accesCockpit() : null);
        return ['ok' => true, 'compteId' => $e['compte']['id'], 'nom' => (string) $e['compte']['nom'], 'sessionExpire' => $e['session_expire'],
            'portails' => array_values(array_filter(ERPC_PORTAILS, static fn (string $k): bool => erpc_permis($e['compte'], $k))),
            'aller' => $c !== null ? $c . 'api/cockpit/acces/aller' : null];
    }

    if ($method === 'GET' && $path === '/acces/aller') {
        $cible = connexionAllerCible((string) ($_GET['vers'] ?? ''));
        if (PHP_SAPI !== 'cli') { header('Location: ' . $cible, true, 302); header('Content-Type: text/plain; charset=utf-8'); echo 'Redirection'; exit; }
        return ['url' => $cible];
    }

    if ($path === '/acces/comptes' || str_starts_with($path, '/acces/comptes/') || $path === '/acces/reglages') {
        $qui = connexionAdmin();
        if ($qui === null) { http_response_code(connexionIdentite() === null ? 401 : 403); return ['error' => 'Réservé aux administrateurs.']; }
        return connexionMatrice($method, $path, $b, $qui);
    }
    return null;
}

function connexionComptes(): array
{
    $rows = connexionPdo()->query('SELECT * FROM erp_comptes ORDER BY nom')->fetchAll();
    return array_map(static fn ($r) => connexionCompteSortie(erpc_ligne($r)), $rows);
}

function connexionAdminsActifs(int $sauf = 0): int
{
    $st = connexionPdo()->prepare('SELECT COUNT(*) FROM erp_comptes WHERE admin = 1 AND actif = 1 AND id <> ?');
    $st->execute([$sauf]);
    return (int) $st->fetchColumn();
}

function connexionMatrice(string $method, string $path, array $b, string $qui): array
{
    $pdo = connexionPdo();
    $etat = static function () use ($pdo): array {
        $sms = (int) $pdo->query('SELECT COUNT(*) FROM erp_comptes WHERE admin = 1 AND actif = 1 AND derniere_connexion IS NOT NULL')->fetchColumn();
        return ['comptes' => connexionComptes(), 'portails' => array_map(static fn ($k) => ['cle' => $k, 'nom' => CONNEXION_NOMS[$k]], ERPC_PORTAILS),
            'telephoneSeule' => erpc_telephone_seule($pdo), 'adminConnecteParSms' => $sms > 0, 'fermeture' => erpc_fermeture($pdo)];
    };
    if ($method === 'GET' && $path === '/acces/comptes') { return $etat() + ['moi' => $qui]; }

    if ($method === 'PUT' && $path === '/acces/reglages') {
        $oui = !empty($b['telephoneSeule']);
        if ($oui && !$etat()['adminConnecteParSms']) {
            http_response_code(409);
            return ['error' => 'Un administrateur doit d’abord s’être connecté par SMS : sinon personne ne pourrait plus entrer.'];
        }
        erpc_reglage_ecrire($pdo, 'telephone_seule', $oui ? '1' : '0', $qui);
        connexionJournal($qui, $oui ? 'Anciennes connexions du siège retirées (téléphone seul)' : 'Anciennes connexions du siège rétablies');
        return $etat();
    }

    if ($method === 'POST' && $path === '/acces/comptes') {
        [$err, $v] = connexionLireFiche($b, null);
        if ($err) { http_response_code(422); return ['error' => $err]; }
        if (erpc_compte_par_tel($pdo, $v['telephone'])) { http_response_code(409); return ['error' => 'Ce numéro a déjà un accès.']; }
        $pdo->prepare('INSERT INTO erp_comptes (nom, telephone, email, portails, admin, actif, cree_le, cree_par, maj_le, maj_par) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$v['nom'], $v['telephone'], $v['email'], implode(',', $v['portails']), $v['admin'] ? 1 : 0, $v['actif'] ? 1 : 0,
                erpc_maintenant(), $qui, erpc_maintenant(), $qui]);
        $id = (int) $pdo->lastInsertId();
        connexionJournal($qui, 'Accès créé : ' . $v['nom'] . ' (' . implode(', ', $v['portails']) . ($v['admin'] ? ', administrateur' : '') . ')');
        $r = $etat() + ['id' => $id];
        if (!empty($b['envoyerSms'])) { $r['sms'] = connexionEnvoyerCode(erpc_compte($pdo, $id)); }
        return $r;
    }

    if (!preg_match('#^/acces/comptes/(\d+)(/sms|/sortir)?$#', $path, $m)) { http_response_code(404); return ['error' => 'route inconnue']; }
    $avant = erpc_compte($pdo, (int) $m[1]);
    if ($avant === null) { http_response_code(404); return ['error' => 'Compte inconnu.']; }
    $sous = $m[2] ?? '';

    if ($method === 'POST' && $sous === '/sms') {
        if (!$avant['actif']) { http_response_code(409); return ['error' => 'Ce compte est désactivé.']; }
        $cle = 'adm:' . $avant['telephone'];   // le compteur de l'administrateur, à part de celui des inconnus
        if (connexionEssais($cle, 900) >= 3) { http_response_code(429); return ['error' => 'Trois SMS sont déjà partis vers ce numéro ce dernier quart d’heure.']; }
        connexionNoter($cle);
        $ok = connexionEnvoyerCode($avant);
        connexionJournal($qui, 'SMS de connexion envoyé à ' . $avant['nom']);
        return $etat() + ['sms' => $ok];
    }
    if ($method === 'POST' && $sous === '/sortir') {
        $n = erpc_sorties($pdo, $avant['id']);
        connexionJournal($qui, 'Sessions fermées partout : ' . $avant['nom'] . " ($n)");
        return $etat() + ['fermees' => $n];
    }
    if ($method === 'PUT' && $sous === '') {
        [$err, $v] = connexionLireFiche($b, $avant);
        if ($err) { http_response_code(422); return ['error' => $err]; }
        $autre = erpc_compte_par_tel($pdo, $v['telephone']);
        if ($autre && $autre['id'] !== $avant['id']) { http_response_code(409); return ['error' => 'Ce numéro a déjà un accès.']; }
        if ($avant['admin'] && $avant['actif'] && (!$v['admin'] || !$v['actif']) && connexionAdminsActifs($avant['id']) === 0) {
            http_response_code(409);
            return ['error' => 'C’est le dernier administrateur actif : nommez-en un autre d’abord.'];
        }
        $pdo->prepare('UPDATE erp_comptes SET nom = ?, telephone = ?, email = ?, portails = ?, admin = ?, actif = ?, maj_le = ?, maj_par = ? WHERE id = ?')
            ->execute([$v['nom'], $v['telephone'], $v['email'], implode(',', $v['portails']), $v['admin'] ? 1 : 0, $v['actif'] ? 1 : 0,
                erpc_maintenant(), $qui, $avant['id']]);
        if (!$v['actif'] || $v['telephone'] !== $avant['telephone']) { erpc_sorties($pdo, $avant['id']); }
        $diff = [];
        foreach (['nom', 'telephone', 'email', 'admin', 'actif'] as $k) { if ($v[$k] !== $avant[$k]) { $diff[] = $k; } }
        if ($v['portails'] !== $avant['portails']) { $diff[] = 'portails : ' . (implode(', ', $v['portails']) ?: 'aucun'); }
        if ($diff) { connexionJournal($qui, 'Accès modifié : ' . $v['nom'] . ' — ' . implode(' · ', $diff)); }
        return $etat();
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
