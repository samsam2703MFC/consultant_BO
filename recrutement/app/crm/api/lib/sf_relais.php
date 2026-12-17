<?php
/**
 * Relais du Suivi franchisé (plan 3, 12 déc. 2026) : les API des deux applications — celle du franchisé (/app/*)
 * et celle des formateurs (/formation-app/*) — passent au cockpit, qui les porte désormais.
 *
 * ÉTEINT d'office : tant que le réglage `sf_apps_cockpit` n'est pas '1', sf_relais() rend false et le CRM répond
 * lui-même, comme avant. Le plan 4 l'allume en même temps que `sf.actif` côté cockpit.
 *
 * Allumé : la requête part TOUJOURS par le serveur lui-même (127.0.0.1, même nom d'hôte, certificat vérifié en
 * https) — le cockpit ne croit X-Forwarded-For que d'une requête locale qui porte le jeton de service : par
 * l'adresse publique, tous les téléphones partageraient une seule limite d'essais de PIN. Le cookie `cdn_app`,
 * l'adresse du client, le User-Agent et les fichiers (PDF, photos) passent tels quels ; le Set-Cookie du cockpit est remis au
 * chemin de l'API du CRM (le téléphone garde sa session). Cockpit injoignable : 502 JSON, en 20 s au plus (45 s pour
 * les trois routes qui fabriquent un PDF ou un gros dossier, sf_relais_delai).
 * Renforcé au plan 4 : seules GET, POST, DELETE et HEAD passent (405 sinon, rien ne part) ; une requête de forme douteuse
 * reçoit 400 (jamais les routes /app/* du CRM) ; la session du CRM est libérée dès que le relais est retenu, après ce
 * contrôle (un relais lent ne bloque pas les autres requêtes du même navigateur) ;
 * `X-Content-Type-Options` du cockpit est rendu ; en HEAD, ni corps ni Content-Length.
 * Journal : la méthode, le chemin (sans la requête) et le code — jamais une donnée personnelle.
 */

/** Les méthodes que les deux applications emploient (et HEAD) : les seules relayées. */
const SF_RELAIS_METHODES = ['GET', 'POST', 'DELETE', 'HEAD'];

/** Les routes lentes (PDF du dossier, rapport et attestation de formation) : 45 s au lieu de 20. */
const SF_RELAIS_LENTES = ['/app/projet', '/formation-app/rapport', '/formation-app/attestation'];

function sf_relais_actif(): bool
{
    return setting('sf_apps_cockpit') === '1';
}

/**
 * Le cockpit porte les deux applications (même réglage que le relais) : c'est LUI qui fait les passes quotidiennes
 * (rappels J-7 / J-1 / matin, retards, renouvellements). cdn_passe() et gd_passe() du CRM rendent alors tout de
 * suite — sinon chaque rappel partirait deux fois, un par côté.
 */
function sf_passes_au_cockpit(): bool
{
    return sf_relais_actif();
}

/** La requête du CRM est-elle en https ? (la sienne : un X-Forwarded-Proto envoyé par le client ne compte pas) */
function sf_relais_https(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

/**
 * Set-Cookie du cockpit remis au CRM : Path = $chemin (posé s'il manquait), Domain du cockpit retiré (le navigateur
 * refuserait un cookie d'un autre domaine), Secure posé en https et retiré en http ; le reste tel quel.
 */
function sf_relais_cookie(string $setCookie, string $chemin, bool $https): string
{
    $attrs = array_map('trim', explode(';', $setCookie));
    $out = [array_shift($attrs)];
    $avecPath = false;
    foreach ($attrs as $a) {
        if ($a === '') continue;
        $i = strpos($a, '=');
        $nom = trim($i === false ? $a : substr($a, 0, $i));
        $min = strtolower($nom);
        if ($min === 'path') { $out[] = $nom . '=' . $chemin; $avecPath = true; continue; }
        if ($min === 'domain' || $min === 'secure') continue;
        $out[] = $a;
    }
    if (!$avecPath) $out[] = 'Path=' . $chemin;
    if ($https) $out[] = 'Secure';
    return implode('; ', $out);
}

/**
 * Où se connecter pour atteindre $url par le serveur lui-même — la règle de nl_http_get :
 * https par nom = même adresse, résolue en 127.0.0.1 (certificat vérifié) ; http = 127.0.0.1 et l'en-tête Host
 * d'origine ; déjà local = telle quelle ; https par adresse IP = pas de route locale vérifiable (erreur).
 * → ['url' => cible, 'entetes' => en-têtes à ajouter, 'resoudre' => CURLOPT_RESOLVE, 'erreur' => ?string]
 */
function sf_relais_cible(string $url): array
{
    $p = parse_url($url);
    $schema = strtolower((string) ($p['scheme'] ?? ''));
    $hote = (string) ($p['host'] ?? '');
    $r = ['url' => $url, 'entetes' => [], 'resoudre' => [], 'erreur' => null];
    if (($schema !== 'http' && $schema !== 'https') || $hote === '') { $r['erreur'] = 'adresse du cockpit illisible'; return $r; }
    if (in_array(trim($hote, '[]'), ['127.0.0.1', 'localhost', '::1'], true)) return $r;
    $port = (int) ($p['port'] ?? ($schema === 'https' ? 443 : 80));
    if ($schema === 'https') {
        if (filter_var(trim($hote, '[]'), FILTER_VALIDATE_IP)) { $r['erreur'] = 'adresse IP en https'; return $r; }
        $r['resoudre'] = [$hote . ':' . $port . ':127.0.0.1'];
        return $r;
    }
    $r['url'] = (string) preg_replace('#^http://[^/]+#i', 'http://127.0.0.1:' . $port, $url);
    $r['entetes'] = ['Host: ' . $hote . (isset($p['port']) ? ':' . $port : '')];
    return $r;
}

/**
 * Une requête au cockpit, par le serveur lui-même (sf_relais_cible), sans suivre les redirections ni passer par un
 * proxy. → ['code' => int, 'entetes' => [nom en minuscules => [valeurs]], 'corps' => string, 'erreur' => ?string]
 */
function sf_relais_requete(string $method, string $url, array $entetes, string $corps, int $delai = 20): array
{
    $c = sf_relais_cible($url);
    if ($c['erreur'] !== null) return ['code' => 0, 'entetes' => [], 'corps' => '', 'erreur' => $c['erreur']];
    $entetes = array_values(array_filter($entetes, fn ($h) => stripos(ltrim((string) $h), 'host:') !== 0));
    $h = [];
    $ch = curl_init($c['url']);
    $o = [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => $delai, CURLOPT_CONNECTTIMEOUT => min(5, $delai),
        CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*',
        CURLOPT_PATH_AS_IS => true,   // cURL ne réécrit jamais le chemin (pas de « .. » retiré en route)
        CURLOPT_HTTPHEADER => array_merge($entetes, $c['entetes'], ['Expect:']),
        CURLOPT_HEADERFUNCTION => function ($ch, string $ligne) use (&$h): int {
            if (preg_match('#^HTTP/#', $ligne)) $h = [];   // 100 Continue puis la vraie réponse : on ne garde que la dernière
            elseif (($i = strpos($ligne, ':')) !== false) $h[strtolower(trim(substr($ligne, 0, $i)))][] = trim(substr($ligne, $i + 1));
            return strlen($ligne);
        },
    ];
    if ($c['resoudre']) $o[CURLOPT_RESOLVE] = $c['resoudre'];
    if ($method === 'HEAD') $o[CURLOPT_NOBODY] = true;
    elseif ($corps !== '' || in_array($method, ['POST', 'PUT', 'PATCH'], true)) $o[CURLOPT_POSTFIELDS] = $corps;   // POST vide : Content-Length: 0
    curl_setopt_array($ch, $o);
    $b = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = $b === false ? (curl_error($ch) ?: 'échec') : null;
    curl_close($ch);
    if ($err !== null) return ['code' => 0, 'entetes' => [], 'corps' => '', 'erreur' => $err];
    return ['code' => $code, 'entetes' => $h, 'corps' => (string) $b, 'erreur' => null];
}

/**
 * Chemin du cookie de l'app au CRM : celui de l'API (tout jusqu'à « /api », comme index.php le coupe) + « /app/ ».
 * L'en-tête Set-Cookie est écrit à la main (setcookie() refuserait « ; », « , », espace…) : un chemin qui n'est pas
 * fait de lettres, chiffres, « / », « _ », « . », « - » (« /crm/api/x;Domain=…;q=/api/app/… ») ne sert jamais — il
 * ajouterait des attributs au cookie du téléphone ; c'est alors « /crm/api/app/ ».
 */
function sf_relais_chemin_cookie(): string
{
    $uri = explode('?', (string) ($_SERVER['REQUEST_URI'] ?? '/'), 2)[0];
    $chemin = (preg_match('#^(.*/api)#', $uri, $m) ? $m[1] : '') . '/app/';
    return preg_match('#^/[A-Za-z0-9/_.-]+$#D', $chemin) && str_ends_with($chemin, '/app/') ? $chemin : '/crm/api/app/';
}

/**
 * Seule forme relayée : /app/<segment>… ou /formation-app/<segment>…, chaque segment fait de lettres, chiffres,
 * « _ » et « - » — ni « . » ni « .. », ni « % », ni segment vide. Toutes les routes des deux applications ont cette
 * forme (/app/pieces/7, /app/examen/commencer, /formation-app/vue…). index.php coupe le chemin au DERNIER « /api »
 * de l'adresse brute : sans ce contrôle, « …/api/app/../../X » atteindrait n'importe quelle route du cockpit, depuis
 * 127.0.0.1 et avec le jeton de service.
 */
function sf_relais_chemin_ok(string $path): bool
{
    return (bool) preg_match('#^/(?:app|formation-app)(?:/[A-Za-z0-9_-]+)+$#D', $path);
}

/** Le délai d'attente du cockpit pour un chemin relayé, en secondes : 45 pour SF_RELAIS_LENTES, 20 ailleurs. */
function sf_relais_delai(string $path): int
{
    return in_array($path, SF_RELAIS_LENTES, true) ? 45 : 20;
}

/** 502 JSON, rien n'est envoyé au cockpit ; journal : méthode, chemin, code et une courte raison. */
function sf_relais_injoignable(string $method, string $path, string $raison): bool
{
    error_log('crm sf-relais: ' . $method . ' ' . $path . ' → 502 (' . $raison . ')');
    http_response_code(502);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"error":"suivi_franchise_injoignable"}';
    return true;
}

/**
 * Relaie /app/* et /formation-app/* au cockpit quand le relais est allumé : rend true (réponse envoyée), sinon false
 * (le CRM répond lui-même). Le préfixe est regardé d'abord (rien n'est lu pour une autre route), puis le réglage : éteint,
 * le CRM répond à tout, comme avant. Allumé, la forme stricte du chemin (sf_relais_chemin_ok) et de la requête est contrôlée
 * AVANT de libérer la session : une requête forgée reçoit 400 `chemin` — elle ne retombe jamais dans les routes /app/* du
 * CRM lui-même (qui liraient et écriraient, par les vues crm_cdn_*, les tables du cockpit sans passer par lui).
 */
function sf_relais(string $method, string $path): bool
{
    if (!preg_match('#^/(?:app|formation-app)/#', $path)) return false;
    if (!sf_relais_actif()) return false;
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    // La requête vient après « ? » : elle ne peut pas changer le chemin ; on refuse quand même ce qui n'a rien à y
    // faire (espace, caractère de contrôle, « # » qui couperait l'adresse).
    if (!sf_relais_chemin_ok($path) || preg_match('/[^\x21-\x7E]|#/', $qs)) {
        error_log('crm sf-relais: ' . $method . ' (chemin refusé) → 400');
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo '{"error":"chemin"}';
        return true;
    }
    // Retenu : la session du CRM (crm_sid, ouverte par index.php) n'a rien à faire ici — sans cela, elle resterait
    // verrouillée pendant toute l'attente du cockpit et bloquerait les autres requêtes du même navigateur.
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if (!in_array($method, SF_RELAIS_METHODES, true)) {
        error_log('crm sf-relais: ' . $method . ' ' . $path . ' → 405');
        http_response_code(405);
        header('Allow: ' . implode(', ', SF_RELAIS_METHODES));
        header('Content-Type: application/json; charset=utf-8');
        echo '{"error":"methode"}';
        return true;
    }

    $url = nl_cockpit_base() . '/formation/suivi-franchise' . $path . ($qs !== '' ? '?' . $qs : '');
    $propre = fn ($v): string => str_replace(["\r", "\n"], '', trim((string) $v));

    $entetes = [];
    $type = $propre($_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
    if ($type !== '') $entetes[] = 'Content-Type: ' . $type;
    // Seul le cookie de l'app passe (jamais la session du CRM ni un autre cookie du domaine).
    foreach (explode(';', (string) ($_SERVER['HTTP_COOKIE'] ?? '')) as $kv) {
        if (preg_match('/^\s*cdn_app=(.*)$/s', $kv, $m)) { $entetes[] = 'Cookie: cdn_app=' . $propre($m[1]); break; }
    }
    $tok = $propre($_SERVER['HTTP_X_APP_TOKEN'] ?? '');
    if ($tok !== '') $entetes[] = 'X-App-Token: ' . $tok;
    // Le navigateur du téléphone : le cockpit en tire le nom de l'appareil (« iPhone / iPad », « Android »…) des
    // appareils connectés. 300 caractères au plus, sans caractère de contrôle.
    $ua = trim(mb_substr((string) preg_replace('/[\x00-\x1F\x7F]/', '', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 300, 'UTF-8'));
    if ($ua !== '') $entetes[] = 'User-Agent: ' . $ua;
    // L'adresse vue par le CRM, une seule, nue : jamais celle qu'un client aurait mise dans son propre X-Forwarded-For.
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''), '[] ');
    if (filter_var($ip, FILTER_VALIDATE_IP)) $entetes[] = 'X-Forwarded-For: ' . $ip;
    $entetes[] = 'X-Forwarded-Proto: ' . (sf_relais_https() ? 'https' : 'http');
    // Sans jeton, le cockpit ne croirait pas X-Forwarded-For : tous les téléphones partageraient la limite d'essais
    // de PIN de 127.0.0.1. Une requête qui ne peut pas porter sa preuve ne part pas.
    try { $jeton = $propre(cles_jeton_service(db())); } catch (Throwable $e) { $jeton = ''; }
    if ($jeton === '') return sf_relais_injoignable($method, $path, 'jeton');
    $entetes[] = 'X-Service-Token: ' . $jeton;

    $r = sf_relais_requete($method, $url, $entetes, $method === 'HEAD' ? '' : (string) file_get_contents('php://input'), sf_relais_delai($path));
    if ($r['erreur'] !== null || $r['code'] < 100) return sf_relais_injoignable($method, $path, (string) $r['erreur']);

    http_response_code($r['code']);
    foreach (['content-type' => 'Content-Type', 'content-disposition' => 'Content-Disposition', 'cache-control' => 'Cache-Control',
              'x-content-type-options' => 'X-Content-Type-Options'] as $k => $nom) {
        if (isset($r['entetes'][$k][0])) header($nom . ': ' . $r['entetes'][$k][0]);
    }
    $chemin = sf_relais_chemin_cookie();
    foreach ($r['entetes']['set-cookie'] ?? [] as $sc) header('Set-Cookie: ' . sf_relais_cookie($sc, $chemin, sf_relais_https()), false);
    error_log('crm sf-relais: ' . $method . ' ' . $path . ' → ' . $r['code']);
    if ($method === 'HEAD') return true;   // ni corps ni Content-Length : celui d'une réponse vide serait faux
    header('Content-Length: ' . strlen($r['corps']));
    echo $r['corps'];
    return true;
}
