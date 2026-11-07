<?php
declare(strict_types=1);

/*
 * Développement → Agences : PROSPECTION (client, 1er nov. 2026 : « récupérer les
 * agences immobilières et créer les fiches ; leur envoyer un mail type, en français
 * ou en néerlandais, avec une annexe — brochure de présentation et ce qu'on cherche
 * comme emplacement » ; « même pour toute la Belgique »).
 *
 *  1. Recherche : Google Places (la clé du Scouting), « agence immobilière à <commune> »
 *     / « immokantoor in <commune> », type real_estate_agency, commune par commune —
 *     l'écran envoie les communes (table bpost) par petits lots. Résultats rangés dans
 *     crm_agence_pistes (une ligne par fiche Google, jamais en double) ; chaque commune
 *     cherchée est notée (crm_agence_recherches) : une recherche « toute la Belgique »
 *     reprend où elle s'est arrêtée. RIEN n'est créé sans clic.
 *  2. E-mail : Google ne le donne pas — le serveur lit la page d'accueil du site de
 *     l'agence (puis sa page contact) et garde l'adresse la plus probable (même domaine,
 *     info@/contact@ d'abord). Lecture prudente : http(s) seulement, adresse publique
 *     seulement (pas de réseau interne), 6 s et 600 Ko au plus par page.
 *  3. Création : une fiche d'agence (statut « à contacter ») + un contact « Agence »
 *     (e-mail, téléphone, langue déduite du code postal : Flandre → NL, sinon FR).
 *  4. Envoi : un e-mail type FR ou NL (selon la langue du contact), la brochure PDF
 *     de SA langue jointe (générée ici : présentation, critères, emplacements
 *     recherchés à jour), tracé dans le fil de l'agence ; les réponses arrivent par la
 *     relève IMAP, rangées sur l'agence (domaine / adresse).
 */

const AGP_UA = 'Mozilla/5.0 (compatible; AtelierBy-CRM/1.0; +https://www.atelierby.be)';

function agp_schema(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    if (setting('agences_prospection_v') === '2') return;
    db()->exec("CREATE TABLE IF NOT EXISTS crm_agence_pistes (
        place_id VARCHAR(190) NOT NULL PRIMARY KEY,
        nom VARCHAR(190) NOT NULL DEFAULT '',
        adresse VARCHAR(255) NULL, cp VARCHAR(10) NULL, ville VARCHAR(80) NULL, province VARCHAR(40) NULL,
        lang CHAR(2) NOT NULL DEFAULT 'fr',
        site VARCHAR(255) NULL, domaine VARCHAR(120) NULL, telephone VARCHAR(40) NULL,
        note DECIMAL(2,1) NULL, avis INT NULL, lat DECIMAL(9,6) NULL, lng DECIMAL(9,6) NULL,
        email VARCHAR(190) NULL, email_etat VARCHAR(10) NOT NULL DEFAULT '', emails_autres VARCHAR(500) NULL,
        requete VARCHAR(120) NULL,
        agence_id INT UNSIGNED NULL, ecarte TINYINT(1) NOT NULL DEFAULT 0,
        trouve_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        maj_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY (province), KEY (domaine), KEY (agence_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS crm_agence_recherches (
        cle VARCHAR(160) NOT NULL PRIMARY KEY,
        cp VARCHAR(10) NULL, commune VARCHAR(120) NOT NULL DEFAULT '',
        n INT NOT NULL DEFAULT 0, erreur VARCHAR(255) NULL,
        le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    foreach (['place_id' => "ADD COLUMN place_id VARCHAR(190) NULL",
        'email_etat' => "ADD COLUMN email_etat VARCHAR(10) NOT NULL DEFAULT ''",
        'email_cherche_le' => "ADD COLUMN email_cherche_le DATETIME NULL"] as $col => $sql) {
        try { db()->exec("ALTER TABLE crm_agences $sql"); } catch (Throwable $e) { /* déjà là */ }
    }
    try { db()->exec("ALTER TABLE crm_agence_contacts ADD COLUMN prospecte_le DATETIME NULL"); } catch (Throwable $e) { /* déjà là */ }
    setting_put('agences_prospection_v', '2');
}

/** Langue d'une agence d'après son code postal : Flandre (1500-3999, 8000-9999) → NL, sinon FR (Bruxelles compris). */
function agp_lang_cp(string $cp): string
{
    $n = (int) preg_replace('/\D/', '', $cp);
    return ($n >= 1500 && $n <= 3999) || ($n >= 8000 && $n <= 9999) ? 'nl' : 'fr';
}

/* ------------------------------------------------------------------ Google */

function agp_google_cle(): string
{
    require_once __DIR__ . '/scouting/socle.php';
    return (string) (GoogleApi::config()['cle'] ?? '');
}

/** Une page de résultats de Google Places pour une recherche. [places, nextToken, erreur] */
function agp_google(string $texte, string $lang, ?string $token): array
{
    $cle = agp_google_cle();
    if ($cle === '') return [[], null, 'Clé Google absente (Paramètres → Intégrations → Étude de faisabilité).'];
    $base = getenv('GOOGLE_PLACES_BASE') ?: 'https://places.googleapis.com/v1';
    $corps = ['textQuery' => $texte, 'languageCode' => $lang, 'regionCode' => 'BE', 'includedType' => 'real_estate_agency',
        'strictTypeFiltering' => true, 'pageSize' => 20];
    if ($token) $corps['pageToken'] = $token;
    $champs = 'places.id,places.displayName,places.formattedAddress,places.addressComponents,places.websiteUri,'
        . 'places.nationalPhoneNumber,places.rating,places.userRatingCount,places.location,places.businessStatus,nextPageToken';
    $ch = curl_init(rtrim($base, '/') . '/places:searchText');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['X-Goog-Api-Key: ' . $cle, 'X-Goog-FieldMask: ' . $champs, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($corps, JSON_UNESCAPED_UNICODE)]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return [[], null, 'Google injoignable' . ($err ? " ($err)" : '')];
    $j = json_decode((string) $raw, true);
    if ($code !== 200 || !is_array($j)) {
        $m = is_array($j) ? (string) ($j['error']['message'] ?? '') : '';
        return [[], null, 'Google : ' . ($m !== '' ? mb_substr($m, 0, 200) : "HTTP $code")];
    }
    return [(array) ($j['places'] ?? []), isset($j['nextPageToken']) ? (string) $j['nextPageToken'] : null, null];
}

/** Une fiche Google ramenée à une piste (null = hors Belgique ou fermée). */
function agp_piste_de(array $p): ?array
{
    $id = (string) ($p['id'] ?? '');
    if ($id === '' || ($p['businessStatus'] ?? '') === 'CLOSED_PERMANENTLY') return null;
    $cp = ''; $ville = ''; $pays = '';
    foreach ((array) ($p['addressComponents'] ?? []) as $c) {
        $t = (array) ($c['types'] ?? []);
        if (in_array('postal_code', $t, true)) $cp = (string) ($c['longText'] ?? '');
        if (in_array('locality', $t, true)) $ville = (string) ($c['longText'] ?? '');
        if (in_array('country', $t, true)) $pays = (string) ($c['shortText'] ?? '');
    }
    if ($pays !== '' && $pays !== 'BE') return null;
    $site = (string) ($p['websiteUri'] ?? '');
    return ['place_id' => $id, 'nom' => mb_substr(trim((string) ($p['displayName']['text'] ?? '')), 0, 190),
        'adresse' => mb_substr((string) ($p['formattedAddress'] ?? ''), 0, 255), 'cp' => mb_substr($cp, 0, 10), 'ville' => mb_substr($ville, 0, 80),
        'province' => $cp !== '' && function_exists('be_province') ? be_province($cp) : '', 'lang' => agp_lang_cp($cp),
        'site' => mb_substr($site, 0, 255), 'domaine' => $site !== '' ? ag_domaine_de($site) : '',
        'telephone' => mb_substr((string) ($p['nationalPhoneNumber'] ?? ''), 0, 40),
        'note' => isset($p['rating']) ? (float) $p['rating'] : null, 'avis' => isset($p['userRatingCount']) ? (int) $p['userRatingCount'] : null,
        'lat' => isset($p['location']['latitude']) ? (float) $p['location']['latitude'] : null,
        'lng' => isset($p['location']['longitude']) ? (float) $p['location']['longitude'] : null];
}

/**
 * POST /agences/recherche {communes: [{cp, nom}], deja?: bool}
 * Cherche chaque commune (3 pages au plus, 60 agences). Une commune cherchée il y a
 * moins de 30 jours est passée, sauf `deja` (forcer).
 */
function agp_rechercher(array $b): array
{
    agp_schema();
    if (agp_google_cle() === '') return ['error' => 'google', 'message' => 'Clé Google absente : Paramètres → Intégrations → « Étude de faisabilité (Scouting) ».', 'code' => 400];
    $communes = array_slice(array_values(array_filter((array) ($b['communes'] ?? []), 'is_array')), 0, 8);
    $forcer = !empty($b['forcer']);
    $res = ['communes' => [], 'nouvelles' => 0, 'trouvees' => 0, 'erreurs' => []];
    $ins = db()->prepare('INSERT INTO crm_agence_pistes (place_id, nom, adresse, cp, ville, province, lang, site, domaine, telephone, note, avis, lat, lng, requete)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE nom = VALUES(nom), adresse = VALUES(adresse), cp = VALUES(cp), ville = VALUES(ville), province = VALUES(province),
          site = COALESCE(VALUES(site), site), domaine = COALESCE(VALUES(domaine), domaine), telephone = COALESCE(VALUES(telephone), telephone),
          note = VALUES(note), avis = VALUES(avis), lat = VALUES(lat), lng = VALUES(lng), maj_le = NOW()');
    $vu = db()->prepare('SELECT le FROM crm_agence_recherches WHERE cle = ?');
    foreach ($communes as $c) {
        $nom = trim((string) ($c['nom'] ?? ''));
        $cp = preg_replace('/\D/', '', (string) ($c['cp'] ?? ''));
        if ($nom === '') continue;
        $cle = mb_substr(mb_strtolower($nom) . '|' . $cp, 0, 160);
        $vu->execute([$cle]);
        $le = $vu->fetchColumn();
        if (!$forcer && $le && strtotime((string) $le) > time() - 30 * 86400) { $res['communes'][] = ['nom' => $nom, 'cp' => $cp, 'passee' => true]; continue; }
        $lang = agp_lang_cp($cp);
        $texte = $lang === 'nl' ? "immokantoor in $nom" : "agence immobilière à $nom";
        $n = 0; $nouv = 0; $err = null; $token = null;
        for ($page = 0; $page < 3; $page++) {
            [$places, $token, $err] = agp_google($texte . ($cp !== '' ? " $cp" : '') . ', Belgique', $lang, $token);
            if ($err) break;
            foreach ($places as $p) {
                $x = agp_piste_de(is_array($p) ? $p : []);
                if ($x === null) continue;
                $ins->execute([$x['place_id'], $x['nom'], $x['adresse'] ?: null, $x['cp'] ?: null, $x['ville'] ?: null, $x['province'] ?: null, $x['lang'],
                    $x['site'] ?: null, $x['domaine'] ?: null, $x['telephone'] ?: null, $x['note'], $x['avis'], $x['lat'], $x['lng'], mb_substr($texte, 0, 120)]);
                $n++;
                if ($ins->rowCount() === 1) $nouv++;
            }
            if (!$token || count($places) < 20) break;
            usleep(1_500_000);   // Google n'active le jeton de page suivante qu'après un court délai
        }
        db()->prepare('INSERT INTO crm_agence_recherches (cle, cp, commune, n, erreur, le) VALUES (?,?,?,?,?,NOW())
            ON DUPLICATE KEY UPDATE n = VALUES(n), erreur = VALUES(erreur), le = NOW()')->execute([$cle, $cp ?: null, mb_substr($nom, 0, 120), $n, $err ? mb_substr($err, 0, 255) : null]);
        $res['communes'][] = ['nom' => $nom, 'cp' => $cp, 'n' => $n, 'nouvelles' => $nouv, 'erreur' => $err];
        $res['trouvees'] += $n; $res['nouvelles'] += $nouv;
        if ($err) { $res['erreurs'][] = "$nom : $err"; if (str_contains($err, 'Clé') || str_contains($err, 'API key') || str_contains($err, 'PERMISSION')) break; }
    }
    return ['ok' => true] + $res;
}

/** GET /agences/pistes — tout ce que Google a donné, avec la fiche d'agence déjà connue. */
function agp_pistes(): array
{
    agp_schema();
    $parDom = []; $parNom = []; $parPlace = [];
    foreach (db()->query('SELECT id, nom, domaine, place_id FROM crm_agences')->fetchAll() as $a) {
        if ((string) ($a['domaine'] ?? '') !== '') $parDom[(string) $a['domaine']] = (int) $a['id'];
        $parNom[mb_strtolower(trim((string) $a['nom']))] = (int) $a['id'];
        if ((string) ($a['place_id'] ?? '') !== '') $parPlace[(string) $a['place_id']] = (int) $a['id'];
    }
    $out = [];
    foreach (db()->query('SELECT * FROM crm_agence_pistes ORDER BY province, ville, nom')->fetchAll() as $r) {
        $pid = (string) $r['place_id'];
        $ag = $r['agence_id'] !== null ? (int) $r['agence_id'] : ($parPlace[$pid] ?? (($r['domaine'] ?? '') !== '' ? ($parDom[(string) $r['domaine']] ?? null) : null) ?? ($parNom[mb_strtolower(trim((string) $r['nom']))] ?? null));
        $out[] = ['id' => $pid, 'nom' => (string) $r['nom'], 'adresse' => (string) ($r['adresse'] ?? ''), 'cp' => (string) ($r['cp'] ?? ''),
            'ville' => (string) ($r['ville'] ?? ''), 'province' => (string) ($r['province'] ?? ''), 'lang' => (string) $r['lang'],
            'site' => (string) ($r['site'] ?? ''), 'telephone' => (string) ($r['telephone'] ?? ''),
            'note' => $r['note'] !== null ? (float) $r['note'] : null, 'avis' => $r['avis'] !== null ? (int) $r['avis'] : null,
            'email' => (string) ($r['email'] ?? ''), 'emailEtat' => (string) $r['email_etat'], 'emailsAutres' => (string) ($r['emails_autres'] ?? ''),
            'agenceId' => $ag, 'creee' => $r['agence_id'] !== null, 'ecarte' => (bool) $r['ecarte'], 'trouveLe' => (string) $r['trouve_le']];
    }
    $rech = db()->query('SELECT COUNT(*) n, MAX(le) dernier, SUM(erreur IS NOT NULL) erreurs FROM crm_agence_recherches')->fetch() ?: [];
    $faites = array_map(fn ($x) => ['commune' => (string) $x['commune'], 'cp' => (string) ($x['cp'] ?? ''), 'n' => (int) $x['n'], 'le' => (string) $x['le'], 'erreur' => (string) ($x['erreur'] ?? '')],
        db()->query('SELECT commune, cp, n, le, erreur FROM crm_agence_recherches')->fetchAll());
    return ['pistes' => $out, 'recherches' => ['n' => (int) ($rech['n'] ?? 0), 'dernier' => (string) ($rech['dernier'] ?? ''), 'erreurs' => (int) ($rech['erreurs'] ?? 0), 'communes' => $faites],
        'google' => agp_google_cle() !== ''];
}

/* --------------------------------------------------- l'e-mail sur le site */

/** Une adresse IP publique ? (pas de réseau interne, de boucle locale ni de plage réservée) */
function agp_ip_publique(string $ip): bool
{
    return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

/** Lit une page publique (http/https, IP publique, redirections suivies à la main, 6 s, 600 Ko). [corps, url finale] */
function agp_lire_page(string $url, int $sauts = 3): array
{
    for ($i = 0; $i <= $sauts; $i++) {
        $u = parse_url($url);
        $sch = strtolower((string) ($u['scheme'] ?? ''));
        $host = strtolower((string) ($u['host'] ?? ''));
        if (!in_array($sch, ['http', 'https'], true) || $host === '') return [null, $url];
        $port = (int) ($u['port'] ?? ($sch === 'https' ? 443 : 80));
        if (!in_array($port, [80, 443], true) && getenv('AGP_LOCAL_OK') !== '1') return [null, $url];
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) return [null, $url];
        // jamais le réseau interne (AGP_LOCAL_OK : essais locaux seulement, variable du serveur)
        if (getenv('AGP_LOCAL_OK') !== '1' && array_filter($ips, fn ($ip) => !agp_ip_publique($ip))) return [null, $url];
        $corps = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_USERAGENT => AGP_UA, CURLOPT_ENCODING => '',
            CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $ips[0]], CURLOPT_HEADER => false,
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml', 'Accept-Language: fr-BE,fr;q=0.9,nl;q=0.8'],
            CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$corps) { $corps .= $d; return strlen($corps) > 600_000 ? 0 : strlen($d); }]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $loc = (string) (curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?: '');
        curl_close($ch);
        if ($code >= 300 && $code < 400 && $loc !== '') { $url = $loc; continue; }
        return [$code >= 200 && $code < 300 && $corps !== '' ? $corps : null, $url];
    }
    return [null, $url];
}

/** Les adresses e-mail d'une page (mailto:, texte, « [at] »), filtrées. */
function agp_emails_de(string $html): array
{
    $t = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = (string) preg_replace('/\s*[\[\(]\s*(?:at|arobase|apenstaartje)\s*[\]\)]\s*/i', '@', $t);
    $t = (string) preg_replace('/\s*[\[\(]\s*(?:dot|point|punt)\s*[\]\)]\s*/i', '.', $t);
    preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,24}/i', $t, $m);
    $out = [];
    foreach ($m[0] as $e) {
        $e = strtolower(trim($e, " .-_"));
        if (preg_match('/\.(png|jpe?g|gif|webp|svg|css|js)$/', $e)) continue;
        if (preg_match('/@(sentry|wixpress|example|domain|email|yourdomain|votredomaine|godaddy|placeholder|test)\./', $e)) continue;
        if (preg_match('/^(no-?reply|noreply|donotreply|privacy|gdpr|dpo|webmaster|postmaster)@/', $e)) continue;
        if (!filter_var($e, FILTER_VALIDATE_EMAIL)) continue;
        $out[$e] = true;
    }
    return array_keys($out);
}

/** Classe les adresses : même domaine que le site, puis info@/contact@… */
function agp_meilleure(array $emails, string $domaine): array
{
    usort($emails, function ($a, $b) use ($domaine) {
        $s = function ($e) use ($domaine) {
            $d = substr($e, strrpos($e, '@') + 1);
            $l = substr($e, 0, strrpos($e, '@'));
            $v = 0;
            if ($domaine !== '' && ($d === $domaine || str_ends_with($d, '.' . $domaine))) $v += 10;
            if (preg_match('/^(info|contact|agence|immo|bureau|office|kantoor|accueil|hello|welcome)/', $l)) $v += 5;
            if (in_array($d, AG_DOMAINES_PUBLICS, true)) $v -= 2;
            return $v;
        };
        return $s($b) <=> $s($a);
    });
    return $emails;
}

/** L'e-mail d'un site : accueil, puis jusqu'à deux pages « contact ». [email, autres, état] */
function agp_email_du_site(string $site): array
{
    if ($site === '') return ['', [], 'absent'];
    if (!preg_match('#^https?://#i', $site)) $site = 'https://' . $site;
    $dom = ag_domaine_de($site);
    [$html, $final] = agp_lire_page($site);
    if ($html === null) return ['', [], 'erreur'];
    $emails = agp_emails_de($html);
    if (!$emails || ($dom !== '' && !array_filter($emails, fn ($e) => str_ends_with($e, '@' . $dom) || str_ends_with($e, '.' . $dom)))) {
        preg_match_all('#href=["\']([^"\'\#]+)["\']#i', $html, $mm);
        $liens = [];
        $base = parse_url($final);
        foreach ($mm[1] as $h) {
            if (!preg_match('/contact|kontakt|contacteer|nous-joindre|joindre|over-ons|a-propos|about|bureau|agence/i', $h)) continue;
            if (preg_match('#^(mailto|tel|javascript):#i', $h)) continue;
            if (str_starts_with($h, '//')) $h = ($base['scheme'] ?? 'https') . ':' . $h;
            elseif (str_starts_with($h, '/')) $h = ($base['scheme'] ?? 'https') . '://' . ($base['host'] ?? '') . (isset($base['port']) ? ':' . $base['port'] : '') . $h;
            elseif (!preg_match('#^https?://#i', $h)) $h = rtrim($final, '/') . '/' . $h;
            if (strtolower((string) parse_url($h, PHP_URL_HOST)) !== strtolower((string) ($base['host'] ?? ''))) continue;
            $liens[$h] = true;
            if (count($liens) >= 2) break;
        }
        foreach (array_keys($liens) as $l) {
            [$h2] = agp_lire_page($l, 2);
            if ($h2 !== null) $emails = array_values(array_unique(array_merge($emails, agp_emails_de($h2))));
        }
    }
    if (!$emails) return ['', [], 'absent'];
    $emails = agp_meilleure($emails, $dom);
    return [$emails[0], array_slice($emails, 1, 4), 'trouve'];
}

/** POST /agences/pistes/emails {ids} — cherche l'e-mail de 6 pistes au plus. */
function agp_chercher_emails(array $b): array
{
    agp_schema();
    $ids = array_slice(array_values(array_filter(array_map('strval', (array) ($b['ids'] ?? [])))), 0, 6);
    if (!$ids) return ['ok' => true, 'resultats' => []];
    $q = db()->prepare('SELECT place_id, site FROM crm_agence_pistes WHERE place_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $q->execute($ids);
    $up = db()->prepare('UPDATE crm_agence_pistes SET email = ?, emails_autres = ?, email_etat = ?, maj_le = NOW() WHERE place_id = ?');
    $out = [];
    foreach ($q->fetchAll() as $r) {
        $site = (string) ($r['site'] ?? '');
        [$e, $autres, $etat] = $site === '' ? ['', [], 'sans_site'] : agp_email_du_site($site);
        $up->execute([$e ?: null, $autres ? mb_substr(implode(', ', $autres), 0, 500) : null, $etat, (string) $r['place_id']]);
        $out[] = ['id' => (string) $r['place_id'], 'email' => $e, 'emailsAutres' => implode(', ', $autres), 'emailEtat' => $etat];
    }
    return ['ok' => true, 'resultats' => $out];
}

/**
 * POST /agences/emails-manquants {ids} — les fiches d'agence qui n'ont AUCUN e-mail (ni sur la fiche, ni sur un contact) :
 * lit leur site (celui de la fiche, sinon celui de la piste Google qui l'a créée), 6 au plus par appel. Trouvé → l'e-mail
 * de la fiche s'il est vide, et le premier contact sans adresse (sinon un contact « Agence » créé). État gardé sur la fiche
 * (`email_etat` : trouve · absent · erreur · sans_site) : une agence déjà lue n'est pas relue sans « Refaire ».
 */
function agp_emails_manquants(array $b): array
{
    agp_schema();
    $ids = array_slice(array_values(array_filter(array_map('intval', (array) ($b['ids'] ?? [])))), 0, 6);
    if (!$ids) return ['ok' => true, 'resultats' => []];
    $pdo = db();
    $st = $pdo->query('SELECT a.id, a.site, a.email, a.place_id, a.cp, (SELECT p.site FROM crm_agence_pistes p WHERE p.agence_id = a.id OR p.place_id = a.place_id LIMIT 1) AS site_piste
        FROM crm_agences a WHERE a.id IN (' . implode(',', $ids) . ')');
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $aid = (int) $a['id'];
        $deja = $pdo->prepare("SELECT COUNT(*) FROM crm_agence_contacts WHERE agence_id = ? AND email IS NOT NULL AND email <> ''");
        $deja->execute([$aid]);
        if ((int) $deja->fetchColumn() > 0) { $out[] = ['id' => $aid, 'email' => '', 'emailEtat' => 'deja']; continue; }
        $site = trim((string) ($a['site'] ?? '')) ?: trim((string) ($a['site_piste'] ?? ''));
        // L'adresse générale de la fiche passe d'abord : seul son contact n'en avait pas.
        $fiche = strtolower(trim((string) $a['email']));
        [$e, $autres, $etat] = $fiche !== '' ? [$fiche, [], 'fiche'] : ($site === '' ? ['', [], 'sans_site'] : agp_email_du_site($site));
        $pdo->prepare('UPDATE crm_agences SET email_etat = ?, email_cherche_le = NOW() WHERE id = ?')->execute([$etat === 'fiche' ? 'trouve' : $etat, $aid]);
        if ($e !== '') {
            $pdo->prepare("UPDATE crm_agences SET email = COALESCE(NULLIF(email, ''), ?), site = COALESCE(NULLIF(site, ''), ?), domaine = COALESCE(NULLIF(domaine, ''), ?) WHERE id = ?")
                ->execute([$e, $site ?: null, ag_domaine_de($site ?: $e) ?: null, $aid]);
            $c = $pdo->prepare("SELECT id FROM crm_agence_contacts WHERE agence_id = ? AND (email IS NULL OR email = '') ORDER BY id LIMIT 1");
            $c->execute([$aid]);
            $cid = (int) ($c->fetchColumn() ?: 0);
            if ($cid) $pdo->prepare('UPDATE crm_agence_contacts SET email = ? WHERE id = ?')->execute([$e, $cid]);
            else $pdo->prepare('INSERT INTO crm_agence_contacts (agence_id, prenom, nom, fonction, email, lang) VALUES (?,?,?,?,?,?)')
                ->execute([$aid, '', '', 'Agence', $e, agp_lang_cp((string) ($a['cp'] ?? '')) === 'nl' ? 'nl' : 'fr']);
        }
        $out[] = ['id' => $aid, 'email' => $e, 'emailsAutres' => implode(', ', $autres), 'emailEtat' => $etat];
    }
    $n = count(array_filter($out, fn ($r) => $r['email'] !== ''));
    if ($n && function_exists('audit_log')) audit_log('agences_emails', 'agences', (string) $n, ['source' => 'site']);
    return ['ok' => true, 'resultats' => $out];
}

/** POST /agences/pistes/maj {id, email?, ecarte?} — corrige l'e-mail d'une piste ou l'écarte. */
function agp_piste_maj(array $b): array
{
    agp_schema();
    $id = (string) ($b['id'] ?? '');
    if ($id === '') return ['error' => 'id', 'code' => 422];
    if (array_key_exists('email', $b)) {
        $e = strtolower(trim((string) $b['email']));
        if ($e !== '' && !filter_var($e, FILTER_VALIDATE_EMAIL)) return ['error' => 'email', 'message' => 'Adresse e-mail illisible.', 'code' => 422];
        db()->prepare("UPDATE crm_agence_pistes SET email = ?, email_etat = ?, maj_le = NOW() WHERE place_id = ?")->execute([$e ?: null, $e !== '' ? 'manuel' : 'absent', $id]);
    }
    if (array_key_exists('ecarte', $b)) db()->prepare('UPDATE crm_agence_pistes SET ecarte = ? WHERE place_id = ?')->execute([!empty($b['ecarte']) ? 1 : 0, $id]);
    return ['ok' => true];
}

/** POST /agences/pistes/creer {ids} — une fiche d'agence + son contact par piste ; une agence déjà connue n'est pas recréée. */
function agp_creer(array $b): array
{
    agp_schema();
    $ids = array_slice(array_values(array_filter(array_map('strval', (array) ($b['ids'] ?? [])))), 0, 200);
    if (!$ids) return ['ok' => true, 'creees' => 0, 'deja' => 0];
    $pistes = agp_pistes()['pistes'];
    $par = (string) (crm_current_user()['name'] ?? '');
    $creees = 0; $deja = 0; $sansEmail = 0;
    $pdo = db();
    foreach ($pistes as $p) {
        if (!in_array($p['id'], $ids, true)) continue;
        if ($p['agenceId']) { $deja++; $pdo->prepare('UPDATE crm_agence_pistes SET agence_id = ? WHERE place_id = ?')->execute([$p['agenceId'], $p['id']]); continue; }
        $note = 'Trouvée sur Google le ' . date('d/m/Y') . ($p['note'] !== null ? ' · note ' . str_replace('.', ',', (string) $p['note']) . ($p['avis'] ? " ({$p['avis']} avis)" : '') : '') . '.';
        $pdo->prepare('INSERT INTO crm_agences (nom, type, site, domaine, email, telephone, adresse, cp, ville, zone, statut, notes, par, place_id)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([mb_substr($p['nom'] ?: 'Agence', 0, 160), 'agence', $p['site'] ?: null,
            ($p['site'] !== '' ? ag_domaine_de($p['site']) : '') ?: ($p['email'] !== '' ? ag_domaine_de($p['email']) : '') ?: null,
            $p['email'] ?: null, $p['telephone'] ?: null, $p['adresse'] ?: null, $p['cp'] ?: null, $p['ville'] ?: null,
            $p['province'] ?: null, 'a_contacter', $note, $par, $p['id']]);
        $aid = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO crm_agence_contacts (agence_id, prenom, nom, fonction, email, telephone, lang) VALUES (?,?,?,?,?,?,?)')
            ->execute([$aid, '', '', 'Agence', $p['email'] ?: null, $p['telephone'] ?: null, $p['lang'] === 'nl' ? 'nl' : 'fr']);
        $pdo->prepare('UPDATE crm_agence_pistes SET agence_id = ? WHERE place_id = ?')->execute([$aid, $p['id']]);
        $creees++;
        if ($p['email'] === '') $sansEmail++;
    }
    if ($creees && function_exists('audit_log')) audit_log('agences_creees', 'agences', (string) $creees, ['source' => 'google']);
    return ['ok' => true, 'creees' => $creees, 'deja' => $deja, 'sansEmail' => $sansEmail];
}

/* ------------------------------------------- modèle d'e-mail et brochure */

function agp_modele_defaut(): array
{
    return [
        'mail' => [
            'fr' => ['objet' => 'Recherche de locaux commerciaux — L’Atelier By',
                'texte' => "{salutation}\n\nL’Atelier By est un réseau belge de boulangeries-pâtisseries artisanales (sucré, salé, à emporter) qui se développe en franchise. Nous avons des candidats franchisés partout en Belgique et recherchons des locaux commerciaux pour nos prochaines ouvertures, notamment dans votre région ({ville}).\n\nCe que nous cherchons : une surface commerciale de 150 à 200 m², avec au moins 10 places de parking, pour un loyer de 48 000 € par an au maximum.\n\nVous trouverez en pièce jointe nos critères en détail (deux pages, avec des visuels de nos boutiques).\n\nSi vous avez un bien qui pourrait convenir, aujourd’hui ou plus tard, répondez simplement à cet e-mail avec l’adresse, la surface, le loyer et quelques photos.\n\nMerci d’avance et belle journée,\n\n{moi}\nL’Atelier By\n\nSi vous ne souhaitez plus recevoir nos messages, répondez simplement « STOP »."],
            'nl' => ['objet' => 'Op zoek naar handelspanden — L’Atelier By',
                'texte' => "{salutation}\n\nL’Atelier By is een Belgisch netwerk van ambachtelijke bakkerijen en patisserieën (zoet, hartig, om mee te nemen) dat groeit via franchising. Wij hebben franchisekandidaten in heel België en zoeken handelspanden voor onze volgende openingen, onder meer in uw regio ({ville}).\n\nWat wij zoeken: een handelsoppervlakte van 150 tot 200 m², met minstens 10 parkeerplaatsen, voor een huurprijs van maximaal € 48.000 per jaar.\n\nIn bijlage vindt u onze criteria in detail (twee pagina’s, met beelden van onze winkels).\n\nHeeft u een pand dat zou kunnen passen, nu of later? Beantwoord dan gewoon deze e-mail met het adres, de oppervlakte, de huurprijs en enkele foto’s.\n\nAlvast bedankt en een fijne dag,\n\n{moi}\nL’Atelier By\n\nWenst u geen berichten meer van ons te ontvangen? Antwoord dan gewoon “STOP”."],
        ],
        // Le SMS qui suit l'e-mail (client, 1er nov. 2026 : « Bonjour, je vous ai envoyé un mail ; si pas
        // visible, aller voir dans vos spams. Merci, Pierre »). Tout en GSM-7 (apostrophe droite) : 1 SMS.
        'sms' => [
            'fr' => ['texte' => "Bonjour, je vous ai envoyé un e-mail. S'il n'est pas visible, regardez dans vos spams. Merci, Pierre"],
            'nl' => ['texte' => 'Goedendag, ik heb u een e-mail gestuurd. Niet gezien? Kijk dan even in uw spam. Bedankt, Pierre'],
        ],
        // La brochure de deux pages A4 (client, 2 nov. 2026 : « qui nous sommes, des emplacements entre
        // 100 et 150 m² si possible casco, un parking de min 15 places, des candidats dans toute la
        // Belgique, des photos de l'intérieur et de l'extérieur de nos boulangeries, le site, Facebook
        // et Instagram »). Critères : une ligne « Libellé : valeur » par case.
        'brochure' => [
            'fr' => ['titre' => 'Nous recherchons des locaux commerciaux',
                'intro' => 'L’Atelier By est un réseau belge de boulangeries-pâtisseries artisanales : du sucré, du salé et des produits à emporter, préparés chaque jour selon notre savoir-faire. Nous ouvrons de nouveaux points de vente en franchise et cherchons pour cela des locaux commerciaux, partout en Belgique.',
                'criteres' => "Surface : 100 à 150 m²\nÉtat : casco de préférence\nParking : 15 places minimum\nSituation : vitrine bien visible, sur un axe passant\nTechnique : extraction et four possibles, raccordement électrique suffisant\nBail : bail commercial ; reprise de fonds de commerce envisageable",
                'candidats' => 'Nous avons des candidats franchisés dans toute la Belgique : un bon emplacement trouve rapidement son exploitant.',
                'conclusion' => 'Vous avez un bien qui correspond, ou qui s’en approche ? Envoyez-nous simplement l’adresse, la surface, le loyer et quelques photos : nous revenons vers vous rapidement.',
                'contact' => ''],
            'nl' => ['titre' => 'Wij zoeken handelspanden',
                'intro' => 'L’Atelier By is een Belgisch netwerk van ambachtelijke bakkerijen en patisserieën: zoet, hartig en producten om mee te nemen, elke dag bereid volgens onze knowhow. Wij openen nieuwe verkooppunten in franchise en zoeken daarvoor handelspanden, overal in België.',
                'criteres' => "Oppervlakte: 100 tot 150 m²\nStaat: bij voorkeur casco\nParking: minstens 15 plaatsen\nLigging: goed zichtbare etalage, op een drukke as\nTechniek: afzuiging en oven mogelijk, voldoende elektrische aansluiting\nHuur: handelshuur; overname van een handelszaak is bespreekbaar",
                'candidats' => 'Wij hebben franchisekandidaten in heel België: een goede locatie vindt snel een uitbater.',
                'conclusion' => 'Heeft u een pand dat overeenstemt of in de buurt komt? Stuur ons gewoon het adres, de oppervlakte, de huurprijs en enkele foto’s: wij nemen snel contact met u op.',
                'contact' => ''],
        ],
        // Liens de la brochure (vides = pas affichés) et photos choisies (refs des Fichiers ; vide = d'office).
        'liens' => ['site' => 'https://atelierby.be', 'franchise' => 'https://franchise.atelierby.be', 'facebook' => '', 'instagram' => ''],
        'photos' => [],
        // La brochure jointe (client, 5 nov. 2026 : « ce sont les annexes pour l'envoi aux agences
        // immobilières ») : « fichier » = le PDF de la marque « Emplacements » (lib/agences/emplacements-
        // fr|nl.pdf), « crm » = la brochure composée par le CRM ci-dessus.
        'source' => 'fichier',
    ];
}

/** Textes par défaut des versions précédentes : un réglage qui les porte encore prend le nouveau défaut
 *  (on ne repasse jamais derrière un texte écrit par le client). */
const AGP_ANCIENS = [
    'mail' => [
        'fr' => ['texte' => ["{salutation}\n\nL’Atelier By est un réseau belge de boulangeries-pâtisseries artisanales (sucré, salé, à emporter) qui se développe en franchise. Nous avons des candidats franchisés partout en Belgique et recherchons des locaux commerciaux pour nos prochaines ouvertures, notamment dans votre région ({ville}).\n\nCe que nous cherchons : une surface de 100 à 150 m², de préférence en casco, avec un parking d’au moins 15 places.\n\nVous trouverez en pièce jointe notre présentation (deux pages, avec des photos de nos boulangeries) et les villes où nous cherchons.\n\nSi vous avez un bien qui pourrait convenir, aujourd’hui ou plus tard, répondez simplement à cet e-mail avec l’adresse, la surface, le loyer et quelques photos.\n\nMerci d’avance et belle journée,\n\n{moi}\nL’Atelier By\n\nSi vous ne souhaitez plus recevoir nos messages, répondez simplement « STOP ».", "{salutation}\n\nL’Atelier By, réseau belge de boulangeries artisanales en franchise, recherche des locaux commerciaux pour ses prochaines ouvertures, notamment dans votre région ({ville}).\n\nVous trouverez en pièce jointe notre présentation et ce que nous cherchons : surface, emplacement et les villes où nous souhaitons nous implanter.\n\nSi vous avez un bien qui pourrait convenir, aujourd’hui ou plus tard, il vous suffit de répondre à cet e-mail avec l’adresse, la surface, le loyer et quelques photos.\n\nMerci d’avance et belle journée,\n\n{moi}\nL’Atelier By\n\nSi vous ne souhaitez plus recevoir nos messages, répondez simplement « STOP »."]],
        'nl' => ['texte' => ["{salutation}\n\nL’Atelier By is een Belgisch netwerk van ambachtelijke bakkerijen en patisserieën (zoet, hartig, om mee te nemen) dat groeit via franchising. Wij hebben franchisekandidaten in heel België en zoeken handelspanden voor onze volgende openingen, onder meer in uw regio ({ville}).\n\nWat wij zoeken: een oppervlakte van 100 tot 150 m², bij voorkeur casco, met een parking van minstens 15 plaatsen.\n\nIn bijlage vindt u onze voorstelling (twee pagina’s, met foto’s van onze bakkerijen) en de steden waar wij zoeken.\n\nHeeft u een pand dat zou kunnen passen, nu of later? Beantwoord dan gewoon deze e-mail met het adres, de oppervlakte, de huurprijs en enkele foto’s.\n\nAlvast bedankt en een fijne dag,\n\n{moi}\nL’Atelier By\n\nWenst u geen berichten meer van ons te ontvangen? Antwoord dan gewoon “STOP”.", "{salutation}\n\nL’Atelier By, een Belgisch netwerk van ambachtelijke bakkerijen in franchise, zoekt handelspanden voor zijn volgende openingen, onder meer in uw regio ({ville}).\n\nIn bijlage vindt u onze voorstelling en wat wij zoeken: oppervlakte, ligging en de steden waar wij ons willen vestigen.\n\nHeeft u een pand dat zou kunnen passen, nu of later? Beantwoord dan gewoon deze e-mail met het adres, de oppervlakte, de huurprijs en enkele foto’s.\n\nAlvast bedankt en een fijne dag,\n\n{moi}\nL’Atelier By\n\nWenst u geen berichten meer van ons te ontvangen? Antwoord dan gewoon “STOP”."]],
    ],
    'brochure' => [
        'fr' => ['intro' => ['L’Atelier By est un réseau belge de boulangeries artisanales (sucré, salé, à emporter) qui se développe en franchise. Pour nos prochaines ouvertures, nous recherchons des locaux commerciaux et serions heureux de recevoir vos propositions.'],
            'criteres' => ["Surface commerciale de 70 à 150 m², au rez-de-chaussée\nVitrine sur rue, dans un axe passant : centre-ville, place, rue commerçante, entrée de ville\nPossibilité d’extraction et d’installation d’un four (raccordement électrique suffisant)\nStationnement ou arrêt facile à proximité\nBail commercial ; une reprise de fonds de commerce est envisageable"]],
        'nl' => ['intro' => ['L’Atelier By is een Belgisch netwerk van ambachtelijke bakkerijen (zoet, hartig, om mee te nemen) dat groeit via franchising. Voor onze volgende openingen zoeken wij handelspanden en ontvangen wij graag uw voorstellen.'],
            'criteres' => ["Handelsoppervlakte van 70 tot 150 m², op de gelijkvloerse verdieping\nEtalage aan de straat, op een drukke ligging: centrum, plein, winkelstraat, invalsweg\nMogelijkheid tot afzuiging en plaatsing van een oven (voldoende elektrische aansluiting)\nParkeren of kort stoppen in de buurt\nHandelshuur; overname van een handelszaak is bespreekbaar"]],
    ],
];

/** Le modèle réglé (réglage `agences_prospection`), complété par les défauts. */
function agp_modele(): array
{
    $d = agp_modele_defaut();
    $r = json_decode((string) (setting('agences_prospection') ?? ''), true);
    if (!is_array($r)) return $d + ['defaut' => true];
    foreach (['mail', 'sms', 'brochure'] as $bloc) foreach (['fr', 'nl'] as $l) foreach (array_keys($d[$bloc][$l]) as $k) {
        $v = $r[$bloc][$l][$k] ?? null;
        if (is_string($v) && in_array($v, AGP_ANCIENS[$bloc][$l][$k] ?? [], true)) continue;
        if (is_string($v) && trim($v) !== '') $d[$bloc][$l][$k] = $v;
        elseif ($k === 'contact' && is_string($v)) $d[$bloc][$l][$k] = $v;
    }
    foreach (array_keys($d['liens']) as $k) if (isset($r['liens'][$k]) && is_string($r['liens'][$k])) $d['liens'][$k] = $r['liens'][$k];
    if (isset($r['photos']) && is_array($r['photos'])) $d['photos'] = array_values(array_filter($r['photos'], 'is_string'));
    if (in_array($r['source'] ?? '', ['fichier', 'crm'], true)) $d['source'] = (string) $r['source'];
    return $d;
}

/** Une adresse de lien acceptable (http/https), sinon ''. */
function agp_url(string $u): string
{
    $u = trim($u);
    if ($u === '') return '';
    if (!preg_match('#^https?://#i', $u)) $u = 'https://' . $u;
    return filter_var($u, FILTER_VALIDATE_URL) ? mb_substr($u, 0, 300) : '';
}

function agp_modele_ecrire(array $b): array
{
    $d = agp_modele_defaut();
    $out = [];
    foreach (['mail', 'sms', 'brochure'] as $bloc) foreach (['fr', 'nl'] as $l) foreach (array_keys($d[$bloc][$l]) as $k) {
        $out[$bloc][$l][$k] = mb_substr(trim((string) ($b[$bloc][$l][$k] ?? '')), 0, 6000);
    }
    foreach (array_keys($d['liens']) as $k) $out['liens'][$k] = agp_url((string) ($b['liens'][$k] ?? ''));
    $out['source'] = ($b['source'] ?? '') === 'crm' ? 'crm' : 'fichier';
    $out['photos'] = array_slice(array_values(array_filter(array_map('strval', (array) ($b['photos'] ?? [])), fn ($x) => preg_match('/^(pf|lf|om):[0-9a-z:]+$/', $x))), 0, 7);
    setting_put('agences_prospection', json_encode($out, JSON_UNESCAPED_UNICODE));
    return ['ok' => true] + agp_modele();
}

/** Les emplacements recherchés : actifs, libres (ni archivés ni attribués), Disponible ou Prospection. */
function agp_emplacements(): array
{
    $rows = db()->query("SELECT id, city, spot, surface, postal_code FROM crm_cd_opportunities
                          WHERE archived = 0 AND assigned_candidate_id IS NULL AND kind IN ('avail','prospect') ORDER BY city, id")->fetchAll();
    $zones = [];
    try {
        foreach (db()->query('SELECT opp_id, cp FROM crm_opp_zone_cp ORDER BY cp')->fetchAll() as $z) $zones[(int) $z['opp_id']][] = (string) $z['cp'];
    } catch (Throwable $e) { /* table absente */ }
    return array_map(fn ($r) => ['ville' => trim((string) $r['city']), 'secteur' => trim((string) ($r['spot'] ?? '')), 'surface' => trim((string) ($r['surface'] ?? '')),
        'cp' => trim((string) ($r['postal_code'] ?? '')), 'zone' => $zones[(int) $r['id']] ?? []], $rows);
}

/**
 * Les photos de nos boulangeries que la brochure peut montrer : les images des Fichiers des
 * emplacements « Ouvert » (dossier Photos, photo de l'emplacement) et du projet « Réseau » (0),
 * avec leur vue (extérieur, intérieur…) quand elle est posée. Jamais celles d'un emplacement à
 * l'étude ou d'un candidat.
 */
function agp_photos_dispo(): array
{
    $pdo = db();
    $opps = [0 => 'Réseau'];
    foreach ($pdo->query("SELECT id, city FROM crm_cd_opportunities WHERE kind = 'open' ORDER BY city, id")->fetchAll() as $o) $opps[(int) $o['id']] = trim((string) $o['city']);
    $vues = function_exists('proj_vues') ? proj_vues() : [];
    $out = [];
    foreach ($opps as $id => $ville) {
        try { $ents = proj_entrees($pdo, $id, proj_uploads()); } catch (Throwable $e) { continue; }
        foreach ($ents as $e) {
            if ($e['_disque'] === null || !preg_match('#^image/(jpeg|png|webp)$#', (string) $e['mime'])) continue;
            if ($e['dossier'] !== 'photos' && !preg_match('/^om:\d+:photo$/', (string) $e['ref'])) continue;
            $out[] = ['ref' => (string) $e['ref'], 'opp' => $id, 'ville' => $id ? $ville : '', 'nom' => (string) $e['nom'], 'vue' => (string) ($vues[$e['ref']] ?? '')];
        }
    }
    $rang = ['exterieur' => 0, 'interieur' => 1, 'situation' => 3, '' => 2];
    usort($out, fn ($a, $b) => ($rang[$a['vue']] ?? 4) <=> ($rang[$b['vue']] ?? 4));
    return $out;
}

/** Une image recadrée au format demandé et réduite (JPEG), en data: — wkhtmltopdf ne connaît pas
 *  object-fit. Sans GD : l'image telle quelle. */
function agp_img(string $octets, int $l, int $h): ?string
{
    if ($octets === '') return null;
    if (!function_exists('imagecreatefromstring')) {
        $f = new finfo(FILEINFO_MIME_TYPE);
        return 'data:' . ($f->buffer($octets) ?: 'image/jpeg') . ';base64,' . base64_encode($octets);
    }
    $im = @imagecreatefromstring($octets);
    if (!$im) return null;
    $w = imagesx($im); $hh = imagesy($im);
    $r = $l / $h;
    if ($w / $hh > $r) { $cw = (int) round($hh * $r); $ch = $hh; $x = (int) (($w - $cw) / 2); $y = 0; }
    else { $cw = $w; $ch = (int) round($w / $r); $x = 0; $y = (int) (($hh - $ch) / 2); }
    $dst = imagecreatetruecolor($l, $h);
    imagecopyresampled($dst, $im, 0, 0, $x, $y, $l, $h, $cw, $ch);
    ob_start(); imagejpeg($dst, null, 80); $j = (string) ob_get_clean();
    imagedestroy($im); imagedestroy($dst);
    return 'data:image/jpeg;base64,' . base64_encode($j);
}

/** Les photos de produits livrées avec le CRM (img/agences), quand il n'y a pas assez de photos. */
function agp_produits(): array
{
    $d = function_exists('docpdf_public') ? docpdf_public() : null;
    $out = [];
    foreach (['croissant', 'bread-1', 'savoury-tart', 'cake', 'sandwiches', 'cupcake'] as $n) {
        $f = ($d ?? '') . '/img/agences/' . $n . '.jpg';
        if ($d && is_file($f)) $out[] = (string) file_get_contents($f);
    }
    return $out;
}

/** La brochure (deux pages A4) dans une langue. */
function agp_brochure_html(string $lang): string
{
    $lang = $lang === 'nl' ? 'nl' : 'fr';
    $mod = agp_modele();
    $m = $mod['brochure'][$lang];
    $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $T = $lang === 'nl'
        ? ['qui' => 'Wie zijn wij', 'cherche' => 'Wat wij zoeken', 'ou' => 'Waar wij zoeken', 'ville' => 'Stad', 'secteur' => 'Zone', 'surface' => 'Oppervlakte', 'zone' => 'Postcodes',
           'contact' => 'Contact', 'aucun' => 'Overal in België: neem contact met ons op voor de actuele lijst.', 'autres' => 'en ook', 'boul' => 'Onze bakkerijen', 'prod' => 'Onze producten',
           'exterieur' => 'Buitenkant', 'interieur' => 'Binnenkant', 'situation' => 'Ligging', 'suivre' => 'Volg ons', 'site' => 'Website', 'franchise' => 'Franchise', 'facebook' => 'Facebook', 'instagram' => 'Instagram',
           'pied' => 'L’Atelier By · ambachtelijke bakkerijen in franchise', 'kicker' => 'Franchise · België']
        : ['qui' => 'Qui sommes-nous', 'cherche' => 'Ce que nous cherchons', 'ou' => 'Où nous cherchons', 'ville' => 'Ville', 'secteur' => 'Secteur', 'surface' => 'Surface', 'zone' => 'Codes postaux',
           'contact' => 'Contact', 'aucun' => 'Partout en Belgique : contactez-nous pour la liste à jour.', 'autres' => 'et aussi', 'boul' => 'Nos boulangeries', 'prod' => 'Nos produits',
           'exterieur' => 'Extérieur', 'interieur' => 'Intérieur', 'situation' => 'Situation', 'suivre' => 'Suivez-nous', 'site' => 'Site', 'franchise' => 'Franchise', 'facebook' => 'Facebook', 'instagram' => 'Instagram',
           'pied' => 'L’Atelier By · boulangeries artisanales en franchise', 'kicker' => 'Franchise · Belgique'];

    // Critères : « Libellé : valeur » → une case ; sans « : », la ligne entière.
    $cases = [];
    foreach (array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $m['criteres']) ?: []))) as $c) {
        if (preg_match('/^([^:]{2,30}?)\s*:\s*(.+)$/u', $c, $x)) $cases[] = [$x[1], $x[2]];
        else $cases[] = ['', $c];
    }
    $grille = '';
    foreach (array_chunk($cases, 2) as $paire) {
        $grille .= '<tr>';
        foreach ([0, 1] as $k) {
            $c = $paire[$k] ?? null;
            $grille .= $c ? '<td class="case"><div class="lab">' . $e($c[0]) . '</div><div class="val">' . $e($c[1]) . '</div></td>' : '<td></td>';
        }
        $grille .= '</tr>';
    }

    // Photos : produits sur la page 1 (3), nos boulangeries sur la page 2 (4) — à défaut, des produits.
    $produits = agp_produits();
    $dispo = agp_photos_dispo();
    $parRef = []; foreach ($dispo as $d) $parRef[$d['ref']] = $d;
    $choix = array_values(array_filter(array_map(fn ($r) => $parRef[$r] ?? null, $mod['photos'])));
    if (!$choix) $choix = array_slice($dispo, 0, 4);
    $choix = array_slice($choix, 0, 4);
    $bande = '';
    foreach (array_slice($produits, 0, 3) as $o) { $u = agp_img($o, 580, 380); if ($u) $bande .= '<td class="ph"><img src="' . $u . '" width="100%" style="height:38mm"></td>'; }
    $grilleP = []; $nosPhotos = 0;
    foreach ($choix as $c) {
        $p = proj_trouver(db(), $c['ref'], proj_uploads());
        $u = $p ? (string) @file_get_contents((string) $p['_disque']) : '';
        if ($u === '' || !agp_img($u, 30, 20)) continue;
        $nosPhotos++;
        $leg = trim(($T[$c['vue']] ?? '') . ($c['ville'] !== '' ? ' · ' . $c['ville'] : ''), ' ·');
        $grilleP[] = [$u, $leg];
    }
    foreach (array_slice($produits, 3) as $o) { if (count($grilleP) >= 4) break; $grilleP[] = [$o, '']; }
    // Où nous cherchons : dix villes au plus dans le tableau, les autres nommées dessous ; les
    // photos rapetissent quand le tableau s'allonge (la page 2 reste UNE page).
    $emps = agp_emplacements();
    $nLignes = min(10, count($emps));
    $hPhoto = $nLignes > 6 ? 30 : ($nLignes > 3 ? 36 : 42);
    $grilleH = '';
    foreach (array_chunk($grilleP, 2) as $paire) {
        $grilleH .= '<tr>';
        foreach ([0, 1] as $k) {
            $p = $paire[$k] ?? null;
            $grilleH .= $p ? '<td class="ph2"><img src="' . agp_img($p[0], 880, $hPhoto * 10) . '" width="100%" style="height:' . $hPhoto . 'mm">' . ($p[1] !== '' ? '<div class="leg">' . $e($p[1]) . '</div>' : '') . '</td>' : '<td></td>';
        }
        $grilleH .= '</tr>';
    }

    $lignes = '';
    foreach (array_slice($emps, 0, 10) as $o) {
        $z = $o['zone'];
        $zt = $z ? implode(', ', array_slice($z, 0, 10)) . (count($z) > 10 ? ' …' : '') : ($o['cp'] !== '' ? $o['cp'] : '');
        $lignes .= '<tr><td><strong>' . $e($o['ville']) . '</strong></td><td>' . $e($o['secteur'] ?: '—') . '</td><td style="white-space:nowrap">' . $e($o['surface'] ?: '—') . '</td><td class="cp">' . $e($zt ?: '—') . '</td></tr>';
    }
    $reste = array_slice($emps, 10);
    $resteH = $reste ? '<p class="reste">' . $T['autres'] . ' : ' . $e(implode(', ', array_unique(array_map(fn ($o) => $o['ville'], $reste)))) . '</p>' : '';

    $contact = trim((string) $m['contact']);
    if ($contact === '') {
        $nom = (string) (setting('smtp_from_name') ?: 'L’Atelier By');
        $contact = $nom . "\n" . (string) (setting('smtp_from') ?? '');
    }
    $liens = '';
    foreach (['site', 'franchise', 'facebook', 'instagram'] as $k) {
        $u = agp_url((string) ($mod['liens'][$k] ?? ''));
        if ($u === '') continue;
        $aff = preg_replace('#^https?://(www\.)?#i', '', rtrim($u, '/'));
        $liens .= '<td class="lien"><div class="lab">' . $T[$k] . '</div><a href="' . $e($u) . '">' . $e($aff) . '</a></td>';
    }

    $css = 'body{font-family:Helvetica,Arial,sans-serif;color:#1D1D1F;font-size:10pt;line-height:1.45;margin:0}'
        . '.pg{padding:2mm 15mm 0;height:258mm;box-sizing:border-box;position:relative;overflow:hidden}.pg2{page-break-before:always}'
        . '.tete{width:100%;border-collapse:collapse;border-bottom:2px solid #8D1D2C;margin-bottom:5mm}.tete td{padding:0 0 3mm;vertical-align:bottom}'
        . '.logo{height:14mm}.kicker{text-align:right;font-size:8pt;color:#86868B;text-transform:uppercase;letter-spacing:.12em}'
        . 'h1{font-size:22pt;line-height:1.15;margin:0 0 4mm;font-weight:600}'
        . 'h2{font-size:10pt;color:#8D1D2C;margin:6mm 0 2.5mm;font-weight:600;text-transform:uppercase;letter-spacing:.08em}'
        . 'p{margin:0 0 2.5mm}'
        . '.photos{width:100%;border-collapse:separate;border-spacing:2.5mm 0;margin:4mm -2.5mm 0}.ph{width:33.3%;padding:0}.ph img{display:block;border-radius:2mm}'
        . '.crit{width:100%;border-collapse:separate;border-spacing:2.5mm;margin:0 -2.5mm}.case{width:50%;background:#F8F8FA;border:1px solid #E5E5EA;border-radius:2mm;padding:3mm 4mm;vertical-align:top}'
        . '.lab{font-size:7.5pt;color:#86868B;text-transform:uppercase;letter-spacing:.08em;margin-bottom:.8mm}.val{font-size:11pt;font-weight:600;line-height:1.25}'
        . '.cand{margin-top:5mm;background:#8D1D2C;color:#fff;border-radius:2mm;padding:5mm 6mm;font-size:12.5pt;font-weight:600;line-height:1.35}'
        . 'table.ou{width:100%;border-collapse:collapse;font-size:9pt}table.ou th{text-align:left;font-size:7.5pt;color:#86868B;text-transform:uppercase;letter-spacing:.06em;border-bottom:1px solid #E5E5EA;padding:1.6mm 2mm}'
        . 'table.ou td{border-bottom:1px solid #E5E5EA;padding:1.7mm 2mm;vertical-align:top}table.ou tr{page-break-inside:avoid}.cp{font-size:8pt;color:#5A5A5F}.reste{font-size:8.5pt;color:#5A5A5F;margin-top:2mm}'
        . '.galerie{width:100%;border-collapse:separate;border-spacing:2.5mm;margin:0 -2.5mm}.ph2{width:50%;padding:0;vertical-align:top}.ph2 img{display:block;border-radius:2mm}.leg{font-size:8pt;color:#5A5A5F;margin-top:1mm}'
        . '.fin{margin-top:4mm;background:#F8F8FA;border-left:3px solid #8D1D2C;padding:3.5mm 5mm}.contact{white-space:pre-line;margin-top:2mm;font-weight:600}'
        . '.liens{width:100%;border-collapse:collapse;margin-top:4mm}.lien{padding:2mm 3mm 0 0;vertical-align:top}.lien a{color:#8D1D2C;text-decoration:none;font-weight:600;font-size:9.5pt}'
        . '.pied{position:absolute;left:15mm;right:15mm;bottom:0;font-size:7.5pt;color:#86868B;border-top:1px solid #E5E5EA;padding-top:2mm}';
    $tete = '<table class="tete"><tr><td><img class="logo" src="img/logo.png" alt="L’Atelier By"></td><td class="kicker">' . $T['kicker'] . '</td></tr></table>';
    $pied = '<div class="pied">' . $T['pied'] . ' · ' . date('d/m/Y') . '</div>';
    return '<!DOCTYPE html><html lang="' . $lang . '"><head><meta charset="utf-8"><title>' . $e($m['titre']) . '</title><style>' . $css . '</style></head><body>'
        // page 1 : qui nous sommes, ce que nous cherchons, nos candidats
        . '<div class="pg">' . $tete
        . '<h1>' . $e($m['titre']) . '</h1>'
        . '<h2>' . $T['qui'] . '</h2><p>' . nl2br($e($m['intro'])) . '</p>'
        . ($bande !== '' ? '<table class="photos"><tr>' . $bande . '</tr></table>' : '')
        . '<h2>' . $T['cherche'] . '</h2><table class="crit">' . $grille . '</table>'
        . (trim((string) $m['candidats']) !== '' ? '<div class="cand">' . nl2br($e($m['candidats'])) . '</div>' : '')
        . $pied . '</div>'
        // page 2 : où nous cherchons, nos boulangeries, contact et liens
        . '<div class="pg pg2">' . $tete
        . '<h2 style="margin-top:0">' . $T['ou'] . '</h2>'
        . ($lignes !== '' ? '<table class="ou"><thead><tr><th>' . $T['ville'] . '</th><th>' . $T['secteur'] . '</th><th>' . $T['surface'] . '</th><th>' . $T['zone'] . '</th></tr></thead><tbody>' . $lignes . '</tbody></table>' . $resteH : '<p>' . $T['aucun'] . '</p>')
        . ($grilleH !== '' ? '<h2>' . ($nosPhotos >= 2 ? $T['boul'] : $T['prod']) . '</h2><table class="galerie">' . $grilleH . '</table>' : '')
        . '<div class="fin">' . nl2br($e($m['conclusion'])) . '<div class="contact">' . $T['contact'] . ' : ' . $e($contact) . '</div></div>'
        . ($liens !== '' ? '<table class="liens"><tr>' . $liens . '</tr></table>' : '')
        . $pied . '</div>'
        . '</body></html>';
}

/** Le PDF « Emplacements » de la marque dans une langue, null s'il manque. */
function agp_brochure_fichier(string $lang): ?string
{
    $f = __DIR__ . '/agences/emplacements-' . ($lang === 'nl' ? 'nl' : 'fr') . '.pdf';
    return is_file($f) ? (string) file_get_contents($f) : null;
}

/** La source de la brochure à joindre : $source forcée, sinon le réglage ; « fichier » sans fichier = « crm ». */
function agp_brochure_source(string $lang, string $source = ''): string
{
    $s = in_array($source, ['fichier', 'crm'], true) ? $source : (string) (agp_modele()['source'] ?? 'fichier');
    return $s === 'fichier' && agp_brochure_fichier($lang) === null ? 'crm' : $s;
}

/** Le PDF de la brochure (gardé le temps d'un envoi : même texte = même fichier). [pdf, erreur] */
function agp_brochure_pdf(string $lang, string $source = ''): array
{
    static $cache = [];
    if (agp_brochure_source($lang, $source) === 'fichier') return [agp_brochure_fichier($lang), null];
    $html = agp_brochure_html($lang);
    $k = sha1($html);
    if (isset($cache[$k])) return [$cache[$k], null];
    $f = sys_get_temp_dir() . '/crm-brochure-agences-' . $k . '.pdf';
    if (is_file($f) && filesize($f) > 500) return [$cache[$k] = (string) file_get_contents($f), null];
    $err = null;
    $pdf = docpdf_rendre(docpdf_integrer($html), $err);
    if ($pdf === null) return [null, $err ?: 'PDF impossible'];
    @file_put_contents($f, $pdf);
    return [$cache[$k] = $pdf, null];
}

function agp_brochure_nom(string $lang, string $source = ''): string
{
    if (agp_brochure_source($lang, $source) === 'fichier') return $lang === 'nl' ? 'L’Atelier By - Locaties.pdf' : 'L’Atelier By - Emplacements.pdf';
    return $lang === 'nl' ? 'L’Atelier By - Gezochte handelspanden.pdf' : 'L’Atelier By - Locaux recherchés.pdf';
}

/* ------------------------------------------------------------------- envoi */

/** Objet et texte d'un contact, dans sa langue. */
function agp_composer(array $c, array $modele, string $moi, string $forcer = '', ?array $mail = null, array $extra = []): array
{
    // L'assistant d'expansion écrit dans la langue du LIEU (forcer) et peut retoucher le texte (mail).
    $lang = in_array($forcer, ['fr', 'nl'], true) ? $forcer : (($c['lang'] ?? '') === 'nl' ? 'nl' : 'fr');
    $mm = $mail && trim((string) ($mail['texte'] ?? '')) !== '' ? ['objet' => (string) ($mail['objet'] ?? $modele['mail'][$lang]['objet']), 'texte' => (string) $mail['texte']] : $modele['mail'][$lang];
    $prenom = trim((string) ($c['prenom'] ?? ''));
    $sal = $lang === 'nl' ? ($prenom !== '' ? "Beste $prenom," : 'Geachte heer, mevrouw,') : ($prenom !== '' ? "Bonjour $prenom," : 'Madame, Monsieur,');
    $vars = ['{salutation}' => $sal, '{prenom}' => $prenom, '{nom}' => (string) ($c['nom'] ?? ''), '{agence}' => (string) ($c['agence'] ?? ''),
        '{ville}' => (string) ($c['ville'] ?? ''), '{moi}' => $moi] + $extra;
    $nettoie = fn ($s) => trim((string) preg_replace(['/\s*\(\s*\)/u', '/[ \t]+\n/'], ['', "\n"], $s));
    return [$lang, $nettoie(strtr((string) $mm['objet'], $vars)), $nettoie(strtr((string) $mm['texte'], $vars))];
}

/** POST /agences/envoi {contacts: [ids], brochure: bool, apercu?: bool} — 10 contacts au plus par appel. */
function agp_envoyer(array $b): array
{
    agp_schema();
    $apercu = !empty($b['apercu']);
    if (!$apercu && !smtp_configured()) return ['error' => 'no_smtp', 'message' => "Connectez l'e-mail (Paramètres → Intégrations) avant d'envoyer.", 'code' => 400];
    $ids = array_slice(array_values(array_filter(array_map('intval', (array) ($b['contacts'] ?? [])))), 0, 10);
    if (!$ids) return ['error' => 'personne', 'message' => 'Choisissez au moins un contact.', 'code' => 422];
    $brochure = !array_key_exists('brochure', $b) || !empty($b['brochure']);
    // Suivi (7 nov. 2026) : la brochure en LIEN personnel au lieu du PDF joint, et la demande d'accusé de lecture.
    $lien = $brochure && !empty($b['lien']);
    $accuse = !empty($b['accuse']);
    require_once __DIR__ . '/agences_suivi.php';
    ags_schema();
    // Le SMS « je vous ai envoyé un e-mail » : seulement après un e-mail PARTI, vers un mobile.
    $avecSms = !empty($b['sms']) && sms_configured();
    if ($avecSms && function_exists('msgs_canal_sms')) msgs_canal_sms();
    $modele = agp_modele();
    $moi = (string) (crm_current_user()['name'] ?? '');
    $forcer = in_array((string) ($b['lang'] ?? ''), ['fr', 'nl'], true) ? (string) $b['lang'] : '';
    $mail = is_array($b['mail'] ?? null) ? $b['mail'] : null;
    $extra = [];
    foreach ((array) ($b['vars'] ?? []) as $k => $v) if (preg_match('/^\{[a-z_]+\}$/', (string) $k)) $extra[(string) $k] = mb_substr((string) $v, 0, 120);
    $expId = (int) ($b['expansionId'] ?? 0);
    if ($expId > 0) require_once __DIR__ . '/expansion.php';
    // une relance de l'Assistant expansion (5. Retours) : la date du premier envoi reste, `relance_le` est posée
    $relance = $expId > 0 && !empty($b['relance']);
    $smsForce = trim((string) ($b['smsTexte'] ?? ''));
    $q = db()->prepare('SELECT c.*, a.nom AS agence, a.ville AS ville, a.id AS aid, a.statut AS astatut, a.telephone AS atel FROM crm_agence_contacts c JOIN crm_agences a ON a.id = c.agence_id
        WHERE c.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $q->execute($ids);
    $res = ['ok' => true, 'resultats' => []];
    foreach ($q->fetchAll() as $c) {
        [$lang, $o, $t] = agp_composer($c, $modele, $moi, $forcer, $mail, $extra);
        $jeton = bin2hex(random_bytes(16));
        if ($lien) $t = ags_texte_avec_lien($t, $lang, $apercu ? ags_url(str_repeat('0', 32)) : ags_url($jeton));
        else $t = str_replace("\n\n{brochure}", '', str_replace('{brochure}', '', $t));
        $a = strtolower(trim((string) ($c['email'] ?? '')));
        $r = ['id' => (int) $c['id'], 'agence' => (string) $c['agence'], 'email' => $a, 'lang' => $lang];
        $smsTxt = $smsForce !== '' ? $smsForce : trim((string) ($modele['sms'][$lang]['texte'] ?? ''));
        $num = sms_e164((string) (($c['telephone'] ?? '') ?: ($c['atel'] ?? '')));
        $smsEtat = $num === '' ? 'sans_numero' : (sms_mobile($num) ? 'pret' : 'fixe');
        if ($apercu) { $res['resultats'][] = $r + ['objet' => $o, 'texte' => $t, 'smsTexte' => $smsTxt, 'smsNum' => $num, 'smsEtat' => $smsEtat, 'lien' => $lien, 'accuse' => $accuse]; continue; }
        if ($a === '' || !filter_var($a, FILTER_VALIDATE_EMAIL)) { $res['resultats'][] = $r + ['statut' => 'sans_email']; continue; }
        if ((string) ($c['nl_stop'] ?? '') !== '' || (string) ($c['nl_choix'] ?? '') === 'non') { $res['resultats'][] = $r + ['statut' => 'exclu']; continue; }
        $pj = [];
        if ($brochure && !$lien) {
            [$pdf, $perr] = agp_brochure_pdf($lang);
            if ($pdf === null) { $res['resultats'][] = $r + ['statut' => 'echec', 'erreur' => 'Brochure : ' . $perr]; continue; }
            $pj[] = ['filename' => agp_brochure_nom($lang), 'mime' => 'application/pdf', 'data' => $pdf];
        }
        $err = null;
        $GLOBALS['smtp_entetes_suivants'] = ags_entetes($jeton, $accuse);
        $ok = smtp_send($a, $o, $t, $err, $pj, function_exists('text_to_email_html') ? text_to_email_html($t) : null);
        $GLOBALS['smtp_entetes_suivants'] = [];
        $msgRow = null;
        try {
            db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, error, tags, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([null, 'sortant', 'email', $a, setting('smtp_from'), $o, $t . ($pj ? "\n\n📎 " . $pj[0]['filename'] : ''), $ok ? 'envoye' : 'echec', $ok ? null : ($err ?: 'échec SMTP'),
                    mb_substr('Agence,' . str_replace(',', ' ', (string) $c['agence']) . ',Prospection' . ($relance ? ',Relance' : ''), 0, 255), $moi]);
            $msgRow = (int) db()->lastInsertId();
        } catch (Throwable $e) { /* la trace ne doit pas interrompre l'envoi */ }
        if ($ok) ags_noter_envoi($jeton, $msgRow, $c, $lang, $o, (string) ($extra['{lieu}'] ?? ($c['ville'] ?? '')), $accuse, $lien, $expId);
        if ($ok) {
            db()->prepare('UPDATE crm_agence_contacts SET prospecte_le = NOW() WHERE id = ?')->execute([(int) $c['id']]);
            db()->prepare("UPDATE crm_agences SET statut = IF(statut = 'a_contacter', 'actif', statut), updated_at = NOW() WHERE id = ?")->execute([(int) $c['aid']]);
        }
        $sms = null;
        if ($ok && $avecSms && $smsTxt !== '') {
            if ($smsEtat !== 'pret') $sms = $smsEtat;
            else {
                $s = sms_api_send($num, $smsTxt, false, true);
                $sms = $s['ok'] ? 'envoye' : 'echec';
                if ($s['ok']) {
                    // la copie de supervision, comme tous les SMS du CRM
                    $bcc = sms_copie_numero(db());
                    if ($bcc !== '' && $bcc !== $num) sms_api_send($bcc, sms_copie_texte((string) $c['agence'], $num, $smsTxt));
                }
                try {
                    // dans le fil de l'agence (rangé par l'adresse du contact)
                    db()->prepare("INSERT INTO crm_messages (prospect, direction, channel, to_addr, subject, body, status, error, tags, created_by) VALUES (NULL,'sortant','sms',?,?,?,?,?,?,?)")
                        ->execute([$a, mb_substr('SMS envoyé au ' . $num, 0, 255), $smsTxt, $s['ok'] ? 'envoye' : 'echec', $s['ok'] ? null : (string) ($s['error'] ?? 'échec'),
                            mb_substr('Agence,' . str_replace(',', ' ', (string) $c['agence']) . ',SMS', 0, 255), $moi]);
                    if ($s['ok'] && function_exists('sms_suivi_poser')) sms_suivi_poser(db(), (int) db()->lastInsertId(), $s);
                } catch (Throwable $e) { /* la trace ne doit pas interrompre l'envoi */ }
            }
        }
        if ($expId > 0 && $relance) { if ($ok && function_exists('exp_agence_relance')) exp_agence_relance($expId, (int) $c['id']); }
        elseif ($expId > 0 && function_exists('exp_agence_noter')) exp_agence_noter($expId, (int) $c['aid'], (int) $c['id'], $ok ? 'envoye' : 'echec', $sms);
        $res['resultats'][] = $r + ['statut' => $ok ? 'envoye' : 'echec', 'erreur' => $ok ? null : ($err ?: 'échec SMTP'), 'sms' => $sms, 'smsNum' => $num];
    }
    return $res;
}

/** Les routes de la prospection. null = route inconnue. */
function agences_prospection_route(string $method, string $path): ?array
{
    $code = static function (array $r): array { if (isset($r['code'])) { http_response_code((int) $r['code']); unset($r['code']); } return $r; };
    if ($method === 'POST' && $path === '/agences/recherche') return $code(agp_rechercher(body()));
    if ($method === 'GET' && $path === '/agences/pistes') return agp_pistes();
    if ($method === 'POST' && $path === '/agences/pistes/emails') return $code(agp_chercher_emails(body()));
    if ($method === 'POST' && $path === '/agences/emails-manquants') return $code(agp_emails_manquants(body()));
    if ($method === 'POST' && $path === '/agences/pistes/maj') return $code(agp_piste_maj(body()));
    if ($method === 'POST' && $path === '/agences/pistes/creer') return $code(agp_creer(body()));
    if ($path === '/agences/modele') {
        if ($method === 'GET') { try { $ph = agp_photos_dispo(); } catch (Throwable $e) { $ph = []; } return agp_modele() + ['emplacements' => agp_emplacements(), 'photosDispo' => $ph,
            'fichiers' => ['fr' => agp_brochure_fichier('fr') !== null, 'nl' => agp_brochure_fichier('nl') !== null]]; }
        if ($method === 'PUT') return agp_modele_ecrire(body());
    }
    if ($method === 'POST' && $path === '/agences/envoi') return $code(agp_envoyer(body()));
    if ($method === 'GET' && $path === '/agences/sms-pret') return ['pret' => sms_configured()];
    if ($method === 'GET' && $path === '/agences/brochure') {
        $lang = ($_GET['lang'] ?? '') === 'nl' ? 'nl' : 'fr';
        if (!empty($_GET['html'])) { header('Content-Type: text/html; charset=utf-8'); header('Content-Security-Policy: sandbox'); echo docpdf_integrer(agp_brochure_html($lang)); exit; }
        $src = (string) ($_GET['source'] ?? '');
        [$pdf, $err] = agp_brochure_pdf($lang, $src);
        if ($pdf === null) { http_response_code(500); return ['error' => 'pdf', 'message' => 'Brochure : ' . $err]; }
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . (!empty($_GET['dl']) ? 'attachment' : 'inline') . "; filename*=UTF-8''" . rawurlencode(agp_brochure_nom($lang, $src)));
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }
    return null;
}
