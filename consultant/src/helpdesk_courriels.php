<?php
declare(strict_types=1);

require_once __DIR__ . '/../../panel/src/boite_protocole.php';

/*
 * LA BOÎTE helpdesk@atelierby.be, LUE EN IMAP (18/12/2026, Sam : « une capture d'écran comme preuve de finition ou liée à un
 * mail (helpdesk@atelierby.be) », puis « Coder avec les recos » ; maquettes docs/maquettes/visio-sujets, recommandation 4).
 *
 * Préfixe `hdc`, table `con_hdk_courriel`. L'horloge du helpdesk (bin/helpdesk_cron.sh, toutes les 10 minutes) appelle
 * GET /helpdesk/courriels/cron?jeton= : les courriels arrivés depuis le dernier passage (le dernier UID lu est gardé, et
 * UIDVALIDITY avec lui) sont rangés — expéditeur, objet, date, un extrait du texte, le nom des pièces jointes ; jamais le
 * courriel entier. Un « PA-1042 » dans l'objet le rattache d'office à cette action (proposé en premier sur « Terminer
 * l'action ») ; l'expéditeur reconnu (l'adresse d'un magasin dans Qui fait quoi, ou d'un participant d'une visio) donne
 * le magasin. Il ne devient la preuve d'une action que par le geste du consultant (POST /plans/{id}/terminer).
 *
 * Accès dans erp_cles (par erpCle, jamais en SQL) : helpdesk_imap_serveur (défaut ssl0.ovh.net:993:ssl),
 * helpdesk_imap_utilisateur, helpdesk_imap_mot_de_passe. Sans eux, rien n'est lu (« boîte non configurée ») et la preuve
 * par capture d'écran marche seule. La boîte est ouverte en lecture (EXAMINE) : rien n'y est marqué lu, déplacé ni effacé.
 */

const HDC_PAR_PASSAGE = 50;          // courriels lus au plus par passage
const HDC_EXTRAIT = 600;             // caractères gardés du texte
const HDC_PREMIER_JOURS = 14;        // au premier passage : les 14 derniers jours

function hdcTables(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS con_hdk_courriel (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cle VARCHAR(190) NOT NULL,
        de VARCHAR(190) NOT NULL DEFAULT \'\',
        de_nom VARCHAR(190) NOT NULL DEFAULT \'\',
        sujet VARCHAR(255) NOT NULL DEFAULT \'\',
        recu_le DATETIME NOT NULL,
        extrait TEXT NULL,
        pieces TEXT NULL,
        pa_lu INT NULL,
        pa_id INT NULL,
        shop_id VARCHAR(32) NULL,
        cree_le DATETIME NOT NULL,
        UNIQUE KEY u_cle (cle),
        KEY k_shop (shop_id, recu_le),
        KEY k_pa (pa_lu)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/** Les accès de la boîte : null tant qu'ils ne sont pas tous dans erp_cles. */
function hdcAcces(): ?array
{
    if (!function_exists('erpCle')) { return null; }
    $u = trim((string) erpCle('helpdesk_imap_utilisateur'));
    $m = (string) erpCle('helpdesk_imap_mot_de_passe');
    if ($u === '' || $m === '') { return null; }
    return ['serveur' => bmServeur((string) erpCle('helpdesk_imap_serveur'), 'ssl0.ovh.net:993:ssl'), 'utilisateur' => $u, 'mdp' => $m];
}

function hdcActif(): bool { return hdcAcces() !== null; }

/** Le magasin d'un expéditeur : l'adresse d'un magasin (Qui fait quoi, carnet), sinon d'un participant d'une visio. */
function hdcMagasinDe(string $email, ?array $carnet = null): ?string
{
    $email = strtolower(trim($email));
    if ($email === '') { return null; }
    $carnet = $carnet ?? hdcCarnet();
    return $carnet[$email] ?? null;
}

/** [adresse => magasin] : les adresses des magasins, puis celles des participants (franchisé, copie) des visios. */
function hdcCarnet(): array
{
    $c = [];
    foreach (array_keys(viMagasins()) as $shop) {
        $e = strtolower((string) (suAdresse((string) $shop)['email'] ?? ''));
        if ($e !== '') { $c[$e] = (string) $shop; }
    }
    try {
        foreach (Db::rows('SELECT p.email, v.shop_id FROM con_visio_participant p JOIN con_visite v ON v.id = p.visite_id WHERE p.role IN (\'franchise\', \'copie\') ORDER BY p.id') as $r) {
            $e = strtolower((string) $r['email']);
            if (!isset($c[$e])) { $c[$e] = (string) $r['shop_id']; }
        }
    } catch (Throwable $e) { /* pas encore de visio */ }
    return $c;
}

/**
 * Un courriel brut → la ligne à garder : {cle, de, de_nom, sujet, recu_le, extrait, pieces, pa_lu}. Pure (testée).
 * $date : l'INTERNALDATE (« 18-Dec-2026 14:31:00 +0100 ») ; la clé : le Message-ID, sinon un condensé.
 */
function hdcLire(string $brut, string $date = ''): array
{
    $lu = bmMimeLire($brut);
    $h = $lu['entetes'];
    $de = bmAdresses((string) ($h['from'] ?? ''))[0] ?? ['nom' => '', 'adresse' => ''];
    $sujet = mb_substr(trim(bmEntete((string) ($h['subject'] ?? ''))), 0, 255);
    $c = bmMimeContenu($lu);
    $texte = trim((string) preg_replace('/[ \t]+/', ' ', (string) preg_replace("/\r\n?/", "\n", $c['texte'])));
    $t = strtotime($date !== '' ? $date : (string) ($h['date'] ?? ''));
    $mid = trim((string) ($h['message-id'] ?? ''), " <>\t");
    return ['cle' => mb_substr($mid !== '' ? 'mid:' . $mid : 'h:' . sha1($brut), 0, 190), 'de' => mb_substr(strtolower((string) $de['adresse']), 0, 190),
        'de_nom' => mb_substr((string) $de['nom'], 0, 190), 'sujet' => $sujet, 'recu_le' => date('Y-m-d H:i:s', $t !== false ? $t : time()),
        'extrait' => mb_substr($texte, 0, HDC_EXTRAIT), 'pieces' => array_map(static fn ($p) => ['nom' => (string) $p['nom'], 'type' => (string) $p['type'], 'taille' => (int) $p['taille']], $c['pieces']),
        'pa_lu' => vioNumeroDans($sujet)];
}

/** Range un courriel lu (une fois, par sa clé). Rend l'id, ou null s'il était déjà là. */
function hdcRanger(array $m, array $carnet): ?int
{
    hdcTables();
    if (Db::row('SELECT id FROM con_hdk_courriel WHERE cle = ?', [$m['cle']]) !== null) { return null; }
    // Un PA-n qui n'existe pas n'est pas gardé comme rattachement.
    $pa = $m['pa_lu'] !== null && Db::row('SELECT id FROM con_visite_action WHERE id = ?', [$m['pa_lu']]) !== null ? $m['pa_lu'] : null;
    $shop = hdcMagasinDe($m['de'], $carnet);
    if ($shop === null && $pa !== null) { $shop = (string) (Db::row('SELECT shop_id FROM con_visite_action WHERE id = ?', [$pa])['shop_id'] ?? '') ?: null; }
    Db::exec('INSERT INTO con_hdk_courriel (cle, de, de_nom, sujet, recu_le, extrait, pieces, pa_lu, shop_id, cree_le) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$m['cle'], $m['de'], $m['de_nom'], $m['sujet'], $m['recu_le'], $m['extrait'], json_encode($m['pieces'], JSON_UNESCAPED_UNICODE), $pa, $shop, date('Y-m-d H:i:s')]);
    return (int) Db::pdo()->lastInsertId();
}

/** Un passage : les nouveaux courriels de la boîte. Rend {lus, ranges, motif?}. */
function hdcReleve(): array
{
    hdcTables();
    $a = hdcAcces();
    if ($a === null) { return ['lus' => 0, 'ranges' => 0, 'motif' => 'boîte non configurée (helpdesk_imap_* dans les clés)']; }
    try {
        $imap = BmImap::ouvrir($a['serveur'], $a['utilisateur'], $a['mdp']);
        $imap->ouvrirDossier('INBOX', true);
        $val = (int) ($imap->infos['uidvalidity'] ?? 0);
        $etat = setting('helpdeskCourrielsEtat', []);
        $etat = is_array($etat) ? $etat : [];
        $dernier = (int) ($etat['validite'] ?? -1) === $val ? (int) ($etat['uid'] ?? 0) : 0;
        $uids = $dernier > 0 ? $imap->chercher(['UID ' . ($dernier + 1) . ':*'])
            : $imap->chercher(['SINCE ', ['ch' => date('d-M-Y', strtotime('-' . HDC_PREMIER_JOURS . ' days'))]]);
        $uids = array_values(array_filter($uids, static fn ($u) => $u > $dernier));
        $uids = array_slice($uids, 0, HDC_PAR_PASSAGE);
        $carnet = hdcCarnet();
        $ranges = 0; $max = $dernier;
        foreach ($imap->lire($uids, 'UID INTERNALDATE BODY.PEEK[]') as $uid => $l) {
            $max = max($max, (int) $uid);
            $brut = (string) ($l['BODY[]'] ?? '');
            if ($brut === '') { continue; }
            try { if (hdcRanger(hdcLire($brut, (string) ($l['INTERNALDATE'] ?? '')), $carnet) !== null) { $ranges++; } }
            catch (Throwable $e) { error_log('helpdesk@ : courriel ' . $uid . ' illisible : ' . $e->getMessage()); }
        }
        settingEcrire('helpdeskCourrielsEtat', ['validite' => $val, 'uid' => $max, 'le' => date('c')]);
        return ['lus' => count($uids), 'ranges' => $ranges];
    } catch (Throwable $e) {
        // Jamais le mot de passe : seul le message du serveur, qui ne le contient pas.
        error_log('helpdesk@ : relève impossible : ' . $e->getMessage());
        return ['lus' => 0, 'ranges' => 0, 'motif' => $e->getMessage()];
    }
}

/** GET /helpdesk/courriels/cron?jeton= — l'horloge (bin/helpdesk_cron.sh), le jeton des visites. */
function ep_helpdesk_courriels_cron(): array
{
    $jeton = (string) ($_GET['jeton'] ?? '');
    if ($jeton === '' || !hash_equals((string) setting('visitesJeton', ''), $jeton)) { http_response_code(403); return ['error' => 'jeton invalide']; }
    return hdcReleve();
}

function hdcVue(array $c): array
{
    return ['id' => (int) $c['id'], 'de' => (string) $c['de'], 'deNom' => (string) $c['de_nom'], 'sujet' => (string) $c['sujet'], 'recuLe' => (string) $c['recu_le'],
        'extrait' => (string) $c['extrait'], 'pieces' => json_decode((string) ($c['pieces'] ?? '[]'), true) ?: [],
        'paLu' => $c['pa_lu'] !== null ? (int) $c['pa_lu'] : null, 'paId' => $c['pa_id'] !== null ? (int) $c['pa_id'] : null, 'shop' => $c['shop_id']];
}

/**
 * GET /helpdesk/courriels?plan=&shop= — les courriels à proposer comme preuve d'une action : ceux qui portent son numéro
 * d'abord (rattachés d'office), puis ceux du magasin pas encore preuve d'une autre action, les 60 derniers jours.
 */
function ep_helpdesk_courriels(): array
{
    hdcTables();
    $plan = (int) ($_GET['plan'] ?? 0);
    $shop = trim((string) ($_GET['shop'] ?? ''));
    if ($plan > 0 && ($p = viPlanParId((string) $plan)) !== null) { $shop = (string) $p['shop_id']; }
    $depuis = date('Y-m-d H:i:s', strtotime('-60 days'));
    $L = Db::rows('SELECT * FROM con_hdk_courriel WHERE (pa_lu = ? OR (shop_id = ? AND (pa_id IS NULL OR pa_id = ?))) AND recu_le >= ? ORDER BY (pa_lu = ?) DESC, recu_le DESC LIMIT 40',
        [$plan, $shop, $plan, $depuis, $plan]);
    $etat = setting('helpdeskCourrielsEtat', []);
    return ['actif' => hdcActif(), 'adresse' => vioExpediteurAdresse(), 'releve' => is_array($etat) ? ($etat['le'] ?? null) : null,
        'courriels' => array_map('hdcVue', $L)];
}
