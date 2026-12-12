<?php
declare(strict_types=1);

/*
 * Développement → Agences (client, oct. 2026 : « une section agence — contact
 * avec agences immo et developers, récupérer via mail les infos, en faire des
 * newsletters pour les nouvelles localisations »).
 *
 *  - crm_agences : l'agence immobilière ou le promoteur (nom, type, site,
 *    domaine des e-mails, zone couverte, statut, notes) ;
 *  - crm_agence_contacts : ses personnes (e-mail, téléphone, langue) — ce sont
 *    elles qui reçoivent la newsletter « nouvelles localisations »
 *    (`nl_choix` = choix de l'équipe, `nl_stop` = désinscription, comme les
 *    candidats) ;
 *  - crm_agence_biens : les locaux proposés (adresse, CP, surface, loyer,
 *    prix, lien, statut proposé → à étudier → visité → retenu / refusé), nés
 *    à la main ou d'un e-mail reçu (`msg_id`), reliés à l'emplacement créé
 *    (`opp_id`).
 *
 * Les e-mails ne sont PAS recopiés : ceux que la relève IMAP range dans
 * crm_messages appartiennent à l'agence dont un contact a l'adresse, ou dont
 * le domaine est celui de l'agence (jamais un domaine public : gmail.com…).
 */

const AG_TYPES = ['agence', 'promoteur', 'autre'];
const AG_STATUTS = ['actif', 'a_contacter', 'pause'];
const AG_BIEN_STATUTS = ['propose', 'a_etudier', 'visite', 'retenu', 'refuse'];
/** Les domaines d'e-mail partagés par tout le monde : jamais celui d'une agence. */
const AG_DOMAINES_PUBLICS = ['gmail.com', 'googlemail.com', 'hotmail.com', 'hotmail.be', 'hotmail.fr', 'outlook.com', 'outlook.be', 'outlook.fr',
    'live.com', 'live.be', 'live.fr', 'msn.com', 'yahoo.com', 'yahoo.fr', 'yahoo.be', 'icloud.com', 'me.com', 'mac.com', 'skynet.be', 'telenet.be',
    'proximus.be', 'scarlet.be', 'voo.be', 'orange.fr', 'free.fr', 'sfr.fr', 'wanadoo.fr', 'gmx.com', 'gmx.net', 'gmx.de', 'web.de', 'protonmail.com', 'proton.me'];

function ag_schema(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    if (setting('agences_schema_v') === '1') return;
    db()->exec("CREATE TABLE IF NOT EXISTS crm_agences (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        nom VARCHAR(160) NOT NULL,
        type VARCHAR(16) NOT NULL DEFAULT 'agence',
        site VARCHAR(255) NULL, domaine VARCHAR(120) NULL,
        email VARCHAR(190) NULL, telephone VARCHAR(40) NULL,
        adresse VARCHAR(255) NULL, cp VARCHAR(10) NULL, ville VARCHAR(80) NULL,
        zone VARCHAR(255) NULL,
        statut VARCHAR(16) NOT NULL DEFAULT 'actif',
        notes TEXT NULL,
        par VARCHAR(160) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY (domaine)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS crm_agence_contacts (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        agence_id INT UNSIGNED NOT NULL,
        prenom VARCHAR(80) NOT NULL DEFAULT '', nom VARCHAR(80) NOT NULL DEFAULT '',
        fonction VARCHAR(120) NULL,
        email VARCHAR(190) NULL, telephone VARCHAR(40) NULL,
        lang CHAR(2) NOT NULL DEFAULT 'fr',
        nl_choix VARCHAR(8) NULL, nl_stop DATETIME NULL,
        notes TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY (agence_id), KEY (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS crm_agence_biens (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        agence_id INT UNSIGNED NOT NULL,
        contact_id INT UNSIGNED NULL,
        titre VARCHAR(190) NOT NULL DEFAULT '',
        adresse VARCHAR(255) NULL, cp VARCHAR(10) NULL, ville VARCHAR(80) NULL,
        surface INT UNSIGNED NULL, loyer INT UNSIGNED NULL, prix INT UNSIGNED NULL,
        lien VARCHAR(500) NULL,
        statut VARCHAR(12) NOT NULL DEFAULT 'propose',
        msg_id INT UNSIGNED NULL, opp_id INT UNSIGNED NULL,
        lat DECIMAL(9,6) NULL, lng DECIMAL(9,6) NULL,
        notes TEXT NULL,
        par VARCHAR(160) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY (agence_id), KEY (statut)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    setting_put('agences_schema_v', '1');
}

function ag_txt($v, int $max): ?string
{
    $s = trim((string) ($v ?? ''));
    return $s === '' ? null : mb_substr($s, 0, $max);
}

function ag_entier($v): ?int
{
    if ($v === null || $v === '') return null;
    $n = (int) preg_replace('/[^\d]/', '', (string) $v);
    return $n > 0 ? $n : null;
}

/** Le domaine d'un e-mail ou d'un site (« https://www.immo-x.be/… » → « immo-x.be »), '' si public. */
function ag_domaine_de(string $s): string
{
    $s = strtolower(trim($s));
    if ($s === '') return '';
    if (str_contains($s, '@')) $d = substr($s, strrpos($s, '@') + 1);
    else { $h = parse_url(preg_match('#^https?://#', $s) ? $s : 'http://' . $s, PHP_URL_HOST); $d = is_string($h) ? $h : ''; }
    $d = preg_replace('/^www\./', '', trim((string) $d, " .>"));
    if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $d)) return '';
    return in_array($d, AG_DOMAINES_PUBLICS, true) ? '' : $d;
}

function ag_json(array $r): array
{
    return ['id' => (int) $r['id'], 'nom' => (string) $r['nom'], 'type' => (string) $r['type'], 'site' => (string) ($r['site'] ?? ''),
        'domaine' => (string) ($r['domaine'] ?? ''), 'email' => (string) ($r['email'] ?? ''), 'telephone' => (string) ($r['telephone'] ?? ''),
        'adresse' => (string) ($r['adresse'] ?? ''), 'cp' => (string) ($r['cp'] ?? ''), 'ville' => (string) ($r['ville'] ?? ''),
        'zone' => (string) ($r['zone'] ?? ''), 'statut' => (string) $r['statut'], 'notes' => (string) ($r['notes'] ?? ''),
        'creeLe' => (string) $r['created_at'], 'majLe' => (string) $r['updated_at']];
}

function ag_contact_json(array $r): array
{
    return ['id' => (int) $r['id'], 'agenceId' => (int) $r['agence_id'], 'prenom' => (string) $r['prenom'], 'nom' => (string) $r['nom'],
        'fonction' => (string) ($r['fonction'] ?? ''), 'email' => (string) ($r['email'] ?? ''), 'telephone' => (string) ($r['telephone'] ?? ''),
        'lang' => (string) $r['lang'], 'nlChoix' => (string) ($r['nl_choix'] ?? ''), 'nlStop' => (string) ($r['nl_stop'] ?? ''),
        'notes' => (string) ($r['notes'] ?? ''), 'prospecteLe' => (string) ($r['prospecte_le'] ?? '')];
}

function ag_bien_json(array $r): array
{
    return ['id' => (int) $r['id'], 'agenceId' => (int) $r['agence_id'], 'contactId' => $r['contact_id'] !== null ? (int) $r['contact_id'] : null,
        'titre' => (string) $r['titre'], 'adresse' => (string) ($r['adresse'] ?? ''), 'cp' => (string) ($r['cp'] ?? ''), 'ville' => (string) ($r['ville'] ?? ''),
        'surface' => $r['surface'] !== null ? (int) $r['surface'] : null, 'loyer' => $r['loyer'] !== null ? (int) $r['loyer'] : null,
        'prix' => $r['prix'] !== null ? (int) $r['prix'] : null, 'lien' => (string) ($r['lien'] ?? ''), 'statut' => (string) $r['statut'],
        'msgId' => $r['msg_id'] !== null ? (int) $r['msg_id'] : null, 'oppId' => $r['opp_id'] !== null ? (int) $r['opp_id'] : null,
        'lat' => $r['lat'] !== null ? (float) $r['lat'] : null, 'lng' => $r['lng'] !== null ? (float) $r['lng'] : null,
        'notes' => (string) ($r['notes'] ?? ''), 'par' => (string) ($r['par'] ?? ''), 'creeLe' => (string) $r['created_at'], 'majLe' => (string) $r['updated_at']];
}

/** Les adresses et le domaine d'une agence : la clé de ses e-mails. */
function ag_cles_mail(int $id): array
{
    $st = db()->prepare('SELECT domaine, email FROM crm_agences WHERE id = ?');
    $st->execute([$id]);
    $a = $st->fetch() ?: [];
    $q = db()->prepare("SELECT LOWER(TRIM(email)) FROM crm_agence_contacts WHERE agence_id = ? AND email IS NOT NULL AND email <> ''");
    $q->execute([$id]);
    $adr = array_values(array_unique(array_filter(array_merge($q->fetchAll(PDO::FETCH_COLUMN), [strtolower(trim((string) ($a['email'] ?? '')))]))));
    return [$adr, (string) ($a['domaine'] ?? '')];
}

/** Le filtre SQL des e-mails d'une agence (adresse d'un contact, ou son domaine). */
function ag_where_mails(array $adr, string $dom, array &$val): string
{
    $c = [];
    if ($adr) {
        $ph = implode(',', array_fill(0, count($adr), '?'));
        $c[] = "LOWER(from_addr) IN ($ph)"; array_push($val, ...$adr);
        $c[] = "LOWER(to_addr) IN ($ph)"; array_push($val, ...$adr);
    }
    if ($dom !== '') { $c[] = 'LOWER(from_addr) LIKE ?'; $val[] = '%@' . $dom; $c[] = 'LOWER(to_addr) LIKE ?'; $val[] = '%@' . $dom; }
    return $c ? '(' . implode(' OR ', $c) . ")" : '0';
}

/** GET /agences — la liste, avec ce qui la fait lire : contacts, biens, e-mails non lus, dernier échange. */
function ag_liste(): array
{
    ag_schema();
    $out = [];
    $biens = [];
    foreach (db()->query('SELECT agence_id, statut, COUNT(*) n FROM crm_agence_biens GROUP BY agence_id, statut')->fetchAll() as $r) {
        $biens[(int) $r['agence_id']][(string) $r['statut']] = (int) $r['n'];
    }
    $contacts = [];
    foreach (db()->query('SELECT * FROM crm_agence_contacts ORDER BY nom, prenom')->fetchAll() as $r) $contacts[(int) $r['agence_id']][] = ag_contact_json($r);
    // Suivi des envois : par agence, le dernier envoi, l'accusé, les ouvertures de la brochure.
    $suivi = [];
    try {
        require_once __DIR__ . '/agences_suivi.php';
        ags_schema();
        foreach (db()->query('SELECT agence_id, MAX(envoye_le) env, MAX(lu_le) lu, SUM(ouvertures + telechargements) ouv, MAX(accuse) acc, MAX(lien) lien FROM crm_agence_suivi GROUP BY agence_id')->fetchAll() as $x)
            $suivi[(int) $x['agence_id']] = ['envoyeLe' => (string) $x['env'], 'luLe' => (string) ($x['lu'] ?? ''), 'ouvertures' => (int) $x['ouv'], 'accuse' => (bool) $x['acc'], 'lien' => (bool) $x['lien']];
    } catch (Throwable $e) { /* sans suivi */ }
    foreach (db()->query('SELECT * FROM crm_agences ORDER BY nom')->fetchAll() as $r) {
        $id = (int) $r['id'];
        $adr = array_values(array_filter(array_map(fn ($c) => strtolower($c['email']), $contacts[$id] ?? [])));
        if (($r['email'] ?? '') !== '') $adr[] = strtolower(trim((string) $r['email']));
        $val = [];
        $w = ag_where_mails(array_values(array_unique($adr)), (string) ($r['domaine'] ?? ''), $val);
        $m = ['n' => 0, 'nonLus' => 0, 'dernier' => ''];
        if ($w !== '0') {
            $q = db()->prepare("SELECT COUNT(*) n, SUM(direction = 'entrant' AND read_at IS NULL) nl, MAX(created_at) d FROM crm_messages WHERE channel = 'email' AND hidden = 0 AND $w");
            $q->execute($val);
            $x = $q->fetch() ?: [];
            $m = ['n' => (int) ($x['n'] ?? 0), 'nonLus' => (int) ($x['nl'] ?? 0), 'dernier' => (string) ($x['d'] ?? '')];
        }
        $out[] = ag_json($r) + ['contacts' => $contacts[$id] ?? [], 'biens' => (object) ($biens[$id] ?? []), 'mails' => $m, 'suivi' => $suivi[$id] ?? null];
    }
    return ['agences' => $out, 'aRattacher' => ag_a_rattacher()];
}

/** GET /agences/{id} — la fiche : contacts, biens, e-mails échangés (100 derniers). */
function ag_fiche(int $id): ?array
{
    ag_schema();
    $st = db()->prepare('SELECT * FROM crm_agences WHERE id = ?');
    $st->execute([$id]);
    $a = $st->fetch();
    if (!$a) return null;
    $q = db()->prepare('SELECT * FROM crm_agence_contacts WHERE agence_id = ? ORDER BY nom, prenom');
    $q->execute([$id]);
    $contacts = array_map('ag_contact_json', $q->fetchAll());
    $q = db()->prepare('SELECT * FROM crm_agence_biens WHERE agence_id = ? ORDER BY FIELD(statut, \'retenu\', \'visite\', \'a_etudier\', \'propose\', \'refuse\'), updated_at DESC');
    $q->execute([$id]);
    $biens = array_map('ag_bien_json', $q->fetchAll());
    [$adr, $dom] = ag_cles_mail($id);
    $val = [];
    $w = ag_where_mails($adr, $dom, $val);
    $mails = [];
    if ($w !== '0') {
        $q = db()->prepare("SELECT id, direction, from_addr, to_addr, subject, body, status, error, tags, read_at, created_by, created_at FROM crm_messages
                             WHERE channel IN ('email','sms') AND hidden = 0 AND $w ORDER BY created_at DESC, id DESC LIMIT 100");
        $q->execute($val);
        foreach ($q->fetchAll() as $r) {
            $mails[] = ['id' => (int) $r['id'], 'sens' => (string) $r['direction'], 'de' => (string) ($r['from_addr'] ?? ''), 'a' => (string) ($r['to_addr'] ?? ''),
                'objet' => (string) ($r['subject'] ?? ''), 'texte' => mb_substr((string) ($r['body'] ?? ''), 0, 20000), 'statut' => (string) $r['status'],
                'erreur' => (string) ($r['error'] ?? ''), 'lu' => $r['direction'] !== 'entrant' || $r['read_at'] !== null, 'par' => (string) ($r['created_by'] ?? ''),
                'le' => (string) $r['created_at']];
        }
    }
    // Suivi des envois (lib/agences_suivi.php) : le dernier envoi de chaque contact, et les évènements de l'agence.
    $suivi = []; $evts = [];
    try {
        require_once __DIR__ . '/agences_suivi.php';
        $suivi = ags_par_contact(array_map(fn ($c) => (int) $c['id'], $contacts));
        $evts = ags_evenements($id);
    } catch (Throwable $e) { /* sans suivi */ }
    foreach ($contacts as &$c) $c['suivi'] = $suivi[(int) $c['id']] ?? null;
    unset($c);
    return ['agence' => ag_json($a), 'contacts' => $contacts, 'biens' => $biens, 'mails' => $mails, 'suivi' => $evts];
}

/** POST /agences (création) et PUT /agences/{id} : les champs présents seulement. */
function ag_enregistrer(?int $id, array $b): array
{
    ag_schema();
    $champs = ['nom' => 160, 'site' => 255, 'email' => 190, 'telephone' => 40, 'adresse' => 255, 'cp' => 10, 'ville' => 80, 'zone' => 255, 'notes' => 5000];
    $set = []; $val = [];
    foreach ($champs as $k => $max) if (array_key_exists($k, $b)) { $set[$k] = ag_txt($b[$k], $max); }
    if (array_key_exists('type', $b)) $set['type'] = in_array($b['type'], AG_TYPES, true) ? $b['type'] : 'agence';
    if (array_key_exists('statut', $b)) $set['statut'] = in_array($b['statut'], AG_STATUTS, true) ? $b['statut'] : 'actif';
    if (isset($set['email']) && $set['email'] !== null && !filter_var($set['email'], FILTER_VALIDATE_EMAIL)) return ['error' => 'email', 'message' => 'Adresse e-mail invalide.', 'code' => 422];
    // le domaine de ses e-mails : saisi, sinon déduit du site ou de l'adresse générale
    if (array_key_exists('domaine', $b) || array_key_exists('site', $b) || array_key_exists('email', $b)) {
        $d = ag_domaine_de((string) ($b['domaine'] ?? ''));
        if ($d === '') $d = ag_domaine_de((string) ($set['site'] ?? ($b['site'] ?? '')));
        if ($d === '') $d = ag_domaine_de((string) ($set['email'] ?? ($b['email'] ?? '')));
        $set['domaine'] = $d !== '' ? $d : null;
    }
    $par = (string) (crm_current_user()['name'] ?? '');
    if ($id === null) {
        if (($set['nom'] ?? null) === null) return ['error' => 'nom', 'message' => 'Le nom de l’agence est requis.', 'code' => 422];
        $set['par'] = $par;
        $cols = array_keys($set);
        db()->prepare('INSERT INTO crm_agences (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($set));
        $id = (int) db()->lastInsertId();
        audit_log('agence_creee', 'agence', (string) $set['nom']);
    } else {
        if (array_key_exists('nom', $set) && $set['nom'] === null) return ['error' => 'nom', 'message' => 'Le nom de l’agence est requis.', 'code' => 422];
        if ($set) {
            $val = array_values($set); $val[] = $id;
            db()->prepare('UPDATE crm_agences SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($set))) . ', updated_at = NOW() WHERE id = ?')->execute($val);
        }
    }
    // des contacts peuvent arriver avec l'agence (création depuis un e-mail)
    foreach ((array) ($b['contacts'] ?? []) as $c) if (is_array($c)) ag_contact_enregistrer($id, null, $c);
    return ag_fiche($id) ?? ['error' => 'not_found', 'code' => 404];
}

function ag_supprimer(int $id): void
{
    ag_schema();
    $st = db()->prepare('SELECT nom FROM crm_agences WHERE id = ?');
    $st->execute([$id]);
    $nom = (string) ($st->fetchColumn() ?: '');
    try { db()->prepare('DELETE p FROM crm_agence_bien_photos p JOIN crm_agence_biens b ON b.id = p.bien_id WHERE b.agence_id = ?')->execute([$id]); } catch (Throwable $e) { /* pas de photos */ }
    try { db()->prepare('DELETE FROM crm_annonces WHERE agence_id = ?')->execute([$id]); db()->prepare('DELETE FROM crm_annonce_sites WHERE agence_id = ?')->execute([$id]); } catch (Throwable $e) { /* pas d'annonces */ }
    db()->prepare('DELETE FROM crm_agence_biens WHERE agence_id = ?')->execute([$id]);
    db()->prepare('DELETE FROM crm_agence_contacts WHERE agence_id = ?')->execute([$id]);
    db()->prepare('DELETE FROM crm_agences WHERE id = ?')->execute([$id]);
    if ($nom !== '') audit_log('agence_supprimee', 'agence', $nom);
}

/** Un contact de l'agence (création ou modification des champs présents). */
function ag_contact_enregistrer(int $agenceId, ?int $id, array $b): array
{
    ag_schema();
    $set = [];
    foreach (['prenom' => 80, 'nom' => 80, 'fonction' => 120, 'telephone' => 40, 'notes' => 2000] as $k => $max) if (array_key_exists($k, $b)) $set[$k] = ag_txt($b[$k], $max);
    if (array_key_exists('email', $b)) {
        $e = strtolower(trim((string) $b['email']));
        if ($e !== '' && !filter_var($e, FILTER_VALIDATE_EMAIL)) return ['error' => 'email', 'message' => 'Adresse e-mail invalide.', 'code' => 422];
        $set['email'] = $e !== '' ? $e : null;
    }
    if (array_key_exists('lang', $b)) $set['lang'] = in_array($b['lang'], ['fr', 'nl', 'en'], true) ? $b['lang'] : 'fr';
    if (array_key_exists('nlChoix', $b)) $set['nl_choix'] = in_array($b['nlChoix'], ['non'], true) ? 'non' : null;
    foreach (['prenom', 'nom'] as $k) if (array_key_exists($k, $set) && $set[$k] === null) $set[$k] = '';
    if ($id === null) {
        if (trim(($set['prenom'] ?? '') . ($set['nom'] ?? '') . ($set['email'] ?? '')) === '') return ['error' => 'vide', 'message' => 'Un nom ou une adresse e-mail.', 'code' => 422];
        if (($set['email'] ?? null) !== null) {
            $q = db()->prepare('SELECT id FROM crm_agence_contacts WHERE agence_id = ? AND LOWER(email) = ?');
            $q->execute([$agenceId, $set['email']]);
            if ($q->fetchColumn()) return ['error' => 'existe', 'message' => 'Ce contact est déjà dans l’agence.', 'code' => 409];
        }
        $set['agence_id'] = $agenceId;
        $cols = array_keys($set);
        db()->prepare('INSERT INTO crm_agence_contacts (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($set));
        $id = (int) db()->lastInsertId();
    } elseif ($set) {
        $val = array_values($set); $val[] = $id;
        db()->prepare('UPDATE crm_agence_contacts SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($set))) . ' WHERE id = ?')->execute($val);
    }
    $q = db()->prepare('SELECT * FROM crm_agence_contacts WHERE id = ?');
    $q->execute([$id]);
    $r = $q->fetch();
    return $r ? ['ok' => true, 'contact' => ag_contact_json($r)] : ['error' => 'not_found', 'code' => 404];
}

/** Un bien proposé (création ou modification des champs présents). */
function ag_bien_enregistrer(int $agenceId, ?int $id, array $b): array
{
    ag_schema();
    $set = [];
    foreach (['titre' => 190, 'adresse' => 255, 'cp' => 10, 'ville' => 80, 'lien' => 500, 'notes' => 5000] as $k => $max) if (array_key_exists($k, $b)) $set[$k] = ag_txt($b[$k], $max);
    foreach (['surface', 'loyer', 'prix'] as $k) if (array_key_exists($k, $b)) $set[$k] = ag_entier($b[$k]);
    foreach (['contactId' => 'contact_id', 'msgId' => 'msg_id', 'oppId' => 'opp_id'] as $k => $col) if (array_key_exists($k, $b)) $set[$col] = (int) $b[$k] > 0 ? (int) $b[$k] : null;
    foreach (['lat', 'lng'] as $k) if (array_key_exists($k, $b)) $set[$k] = is_numeric($b[$k]) ? round((float) $b[$k], 6) : null;
    if (array_key_exists('statut', $b)) $set['statut'] = in_array($b['statut'], AG_BIEN_STATUTS, true) ? $b['statut'] : 'propose';
    if (isset($set['lien']) && $set['lien'] !== null && !preg_match('#^https?://#i', $set['lien'])) $set['lien'] = 'https://' . $set['lien'];
    if (array_key_exists('titre', $set) && $set['titre'] === null) $set['titre'] = '';
    $par = (string) (crm_current_user()['name'] ?? '');
    if ($id === null) {
        if (trim(($set['titre'] ?? '') . ($set['adresse'] ?? '') . ($set['cp'] ?? '') . ($set['ville'] ?? '')) === '') return ['error' => 'vide', 'message' => 'Une adresse, une ville ou un titre.', 'code' => 422];
        $set['agence_id'] = $agenceId; $set['par'] = $par;
        $cols = array_keys($set);
        db()->prepare('INSERT INTO crm_agence_biens (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($set));
        $id = (int) db()->lastInsertId();
        audit_log('agence_bien', 'agence', (string) ($set['titre'] ?? $set['adresse'] ?? ''), ['agence' => $agenceId]);
    } elseif ($set) {
        $val = array_values($set); $val[] = $id;
        db()->prepare('UPDATE crm_agence_biens SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($set))) . ', updated_at = NOW() WHERE id = ?')->execute($val);
    }
    $q = db()->prepare('SELECT * FROM crm_agence_biens WHERE id = ?');
    $q->execute([$id]);
    $r = $q->fetch();
    return $r ? ['ok' => true, 'bien' => ag_bien_json($r)] : ['error' => 'not_found', 'code' => 404];
}

/**
 * Les expéditeurs qui ressemblent à une agence et que le CRM ne connaît pas :
 * e-mails reçus sans fiche candidat ni agence, rangés par domaine, quand le
 * domaine, l'objet ou le texte parlent d'immobilier. Proposés, jamais créés.
 */
function ag_a_rattacher(): array
{
    $mots = 'immo|immobili|vastgoed|real.?estate|realty|promot|projectontwikkel|commercial|cellule|surface|bail|à louer|a louer|te huur|location|vitrine|rez-de-chaussée|handelspand|winkelruimte';
    $connus = [];
    foreach (db()->query("SELECT LOWER(email) e FROM crm_agence_contacts WHERE email IS NOT NULL UNION SELECT LOWER(email) FROM crm_agences WHERE email IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $e) $connus[(string) $e] = true;
    $domConnus = [];
    foreach (db()->query("SELECT domaine FROM crm_agences WHERE domaine IS NOT NULL AND domaine <> ''")->fetchAll(PDO::FETCH_COLUMN) as $d) $domConnus[(string) $d] = true;
    $q = db()->query("SELECT id, from_addr, subject, LEFT(body, 3000) body, created_at FROM crm_messages
                       WHERE direction = 'entrant' AND channel = 'email' AND hidden = 0 AND (prospect IS NULL OR prospect = '')
                         AND (tags IS NULL OR (tags NOT LIKE '%Rebond%' AND tags NOT LIKE '%Retard%'))
                         AND created_at > NOW() - INTERVAL 180 DAY
                       ORDER BY created_at DESC LIMIT 600");
    $par = [];
    foreach ($q->fetchAll() as $r) {
        $de = strtolower(trim((string) $r['from_addr']));
        if ($de === '' || isset($connus[$de]) || preg_match('/mailer-daemon|postmaster|no-?reply|notification/i', $de)) continue;
        $dom = ag_domaine_de($de);
        if ($dom !== '' && isset($domConnus[$dom])) continue;
        if (!preg_match('/(' . $mots . ')/iu', $dom . ' ' . (string) $r['subject'] . ' ' . (string) $r['body'])) continue;
        $k = $dom !== '' ? $dom : $de;
        if (!isset($par[$k])) $par[$k] = ['cle' => $k, 'domaine' => $dom, 'adresses' => [], 'n' => 0, 'dernier' => (string) $r['created_at'], 'objet' => (string) ($r['subject'] ?? '')];
        $par[$k]['n']++;
        if (!in_array($de, $par[$k]['adresses'], true) && count($par[$k]['adresses']) < 5) $par[$k]['adresses'][] = $de;
        if (count($par) >= 40) break;
    }
    return array_values($par);
}

/** POST /agences/{id}/ecrire — un e-mail aux contacts choisis, chacun le sien, tracé dans le fil de l'agence. */
function ag_ecrire(int $id, array $b): array
{
    ag_schema();
    if (!smtp_configured()) return ['error' => 'no_smtp', 'message' => "Connectez l'e-mail (Paramètres → Intégrations) avant d'envoyer.", 'code' => 400];
    $objet = trim((string) ($b['objet'] ?? ''));
    $texte = trim((string) ($b['texte'] ?? ''));
    if ($objet === '' || $texte === '') return ['error' => 'vide', 'message' => 'Objet et texte requis.', 'code' => 422];
    $ids = array_values(array_filter(array_map('intval', (array) ($b['contacts'] ?? []))));
    if (!$ids) return ['error' => 'personne', 'message' => 'Choisissez au moins un contact.', 'code' => 422];
    $st = db()->prepare('SELECT nom FROM crm_agences WHERE id = ?');
    $st->execute([$id]);
    $agence = (string) ($st->fetchColumn() ?: '');
    if ($agence === '') return ['error' => 'not_found', 'code' => 404];
    $q = db()->prepare('SELECT * FROM crm_agence_contacts WHERE agence_id = ? AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $q->execute(array_merge([$id], $ids));
    $par = (string) (crm_current_user()['name'] ?? '');
    $res = ['sent' => 0, 'failed' => 0, 'errors' => [], 'sansEmail' => []];
    foreach ($q->fetchAll() as $c) {
        $qui = trim($c['prenom'] . ' ' . $c['nom']) ?: (string) $c['email'];
        $a = strtolower(trim((string) ($c['email'] ?? '')));
        if ($a === '') { $res['sansEmail'][] = $qui; continue; }
        $vars = ['{prenom}' => (string) $c['prenom'], '{nom}' => (string) $c['nom'], '{agence}' => $agence];
        $o = strtr($objet, $vars); $t = strtr($texte, $vars);
        $err = null;
        $ok = smtp_send($a, $o, $t, $err, [], function_exists('text_to_email_html') ? text_to_email_html($t) : null);
        if ($ok) $res['sent']++; else { $res['failed']++; $res['errors'][] = ['email' => $a, 'error' => $err ?: 'échec SMTP']; }
        try {
            db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, error, tags, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([null, 'sortant', 'email', $a, setting('smtp_from'), $o, $t, $ok ? 'envoye' : 'echec', $ok ? null : ($err ?: 'échec SMTP'),
                    mb_substr('Agence,' . str_replace(',', ' ', $agence), 0, 255), $par]);
        } catch (Throwable $e) { /* la trace ne doit pas interrompre l'envoi */ }
    }
    db()->prepare('UPDATE crm_agences SET updated_at = NOW() WHERE id = ?')->execute([$id]);
    return ['ok' => true] + $res + ['fiche' => ag_fiche($id)];
}

/** Le routeur des Agences. null = route inconnue. */
function agences_route(string $method, string $path): ?array
{
    ag_schema();
    // Prospection : recherche Google, e-mails des sites, brochure, envoi groupé.
    if (preg_match('#^/agences/(recherche|pistes|modele|envoi|brochure|sms-pret|emails-manquants)(/|$)#', $path)) {
        require_once __DIR__ . '/agences_prospection.php';
        agp_schema();
        return agences_prospection_route($method, $path);
    }
    $code = static function (array $r): array { if (isset($r['code'])) { http_response_code((int) $r['code']); unset($r['code']); } return $r; };
    if ($path === '/agences') {
        if ($method === 'GET') return ag_liste();
        if ($method === 'POST') return $code(ag_enregistrer(null, body()));
        return null;
    }
    if (preg_match('#^/agences/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        if ($method === 'GET') { $f = ag_fiche($id); if ($f === null) { http_response_code(404); return ['error' => 'not_found']; } return $f; }
        if ($method === 'PUT') return $code(ag_enregistrer($id, body()));
        if ($method === 'DELETE') { ag_supprimer($id); return ['ok' => true]; }
        return null;
    }
    if ($method === 'POST' && preg_match('#^/agences/(\d+)/contacts$#', $path, $m)) return $code(ag_contact_enregistrer((int) $m[1], null, body()));
    if (preg_match('#^/agences/contacts/(\d+)$#', $path, $m)) {
        if ($method === 'PUT') {
            $q = db()->prepare('SELECT agence_id FROM crm_agence_contacts WHERE id = ?'); $q->execute([(int) $m[1]]);
            $ag = (int) $q->fetchColumn();
            if (!$ag) { http_response_code(404); return ['error' => 'not_found']; }
            return $code(ag_contact_enregistrer($ag, (int) $m[1], body()));
        }
        if ($method === 'DELETE') { db()->prepare('DELETE FROM crm_agence_contacts WHERE id = ?')->execute([(int) $m[1]]); return ['ok' => true]; }
    }
    if ($method === 'POST' && preg_match('#^/agences/(\d+)/biens$#', $path, $m)) return $code(ag_bien_enregistrer((int) $m[1], null, body()));
    if (preg_match('#^/agences/biens/(\d+)$#', $path, $m)) {
        if ($method === 'PUT') {
            $q = db()->prepare('SELECT agence_id FROM crm_agence_biens WHERE id = ?'); $q->execute([(int) $m[1]]);
            $ag = (int) $q->fetchColumn();
            if (!$ag) { http_response_code(404); return ['error' => 'not_found']; }
            return $code(ag_bien_enregistrer($ag, (int) $m[1], body()));
        }
        if ($method === 'DELETE') {
            try { db()->prepare('DELETE FROM crm_agence_bien_photos WHERE bien_id = ?')->execute([(int) $m[1]]); db()->prepare("UPDATE crm_annonces SET statut = 'nouvelle', bien_id = NULL WHERE bien_id = ?")->execute([(int) $m[1]]); } catch (Throwable $e) { /* pas de photos */ }
            db()->prepare('DELETE FROM crm_agence_biens WHERE id = ?')->execute([(int) $m[1]]); return ['ok' => true];
        }
    }
    if ($method === 'POST' && preg_match('#^/agences/(\d+)/ecrire$#', $path, $m)) return $code(ag_ecrire((int) $m[1], body()));
    if ($method === 'POST' && preg_match('#^/agences/(\d+)/lu$#', $path, $m)) {
        [$adr, $dom] = ag_cles_mail((int) $m[1]);
        $val = [];
        $w = ag_where_mails($adr, $dom, $val);
        if ($w !== '0') db()->prepare("UPDATE crm_messages SET read_at = NOW() WHERE direction = 'entrant' AND read_at IS NULL AND channel = 'email' AND $w")->execute($val);
        return ['ok' => true];
    }
    if ($method === 'GET' && $path === '/agences/biens') {
        // le tableau de tous les biens proposés, toutes agences confondues
        $q = db()->query('SELECT b.*, a.nom AS agence, a.type AS agence_type FROM crm_agence_biens b JOIN crm_agences a ON a.id = b.agence_id ORDER BY b.updated_at DESC');
        // la première photo du bien (venue d'une annonce : Biens proposés → Annonces trouvées)
        $photos = [];
        try {
            foreach (db()->query('SELECT bien_id, MIN(id) AS id, COUNT(*) AS n FROM crm_agence_bien_photos GROUP BY bien_id')->fetchAll() as $p) $photos[(int) $p['bien_id']] = [(int) $p['id'], (int) $p['n']];
        } catch (Throwable $e) { /* table pas encore créée */ }
        return ['biens' => array_map(fn ($r) => ag_bien_json($r) + ['agence' => (string) $r['agence'], 'agenceType' => (string) $r['agence_type'],
            'photoId' => $photos[(int) $r['id']][0] ?? null, 'photos' => $photos[(int) $r['id']][1] ?? 0], $q->fetchAll())];
    }
    if ($method === 'GET' && $path === '/agences/contacts') {
        // pour la newsletter « nouvelles localisations » : chaque contact avec son agence
        $q = db()->query('SELECT c.*, a.nom AS agence, a.type AS agence_type, a.statut AS agence_statut, a.ville AS agence_ville, a.cp AS agence_cp, a.telephone AS agence_tel FROM crm_agence_contacts c JOIN crm_agences a ON a.id = c.agence_id ORDER BY a.nom, c.nom');
        return ['contacts' => array_map(fn ($r) => ag_contact_json($r) + ['agence' => (string) $r['agence'], 'agenceType' => (string) $r['agence_type'],
            'agenceStatut' => (string) $r['agence_statut'], 'agenceVille' => (string) ($r['agence_ville'] ?? ''),
            'agenceProvince' => (string) ($r['agence_cp'] ?? '') !== '' && function_exists('be_province') ? be_province((string) $r['agence_cp']) : '',
            'agenceTel' => (string) ($r['agence_tel'] ?? '')], $q->fetchAll())];
    }
    return null;
}
