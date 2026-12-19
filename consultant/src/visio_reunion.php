<?php
declare(strict_types=1);

require_once __DIR__ . '/../../shared/src/doc.php';
require_once __DIR__ . '/../../panel/src/doc_magasin.php';

/*
 * LA VISIO : LE LIEN PARTAGÉ, LES SUJETS DU HELPDESK, LE COMPTE RENDU, LE PLAN D'ACTION ET LA PREUVE DE FIN
 * (18/12/2026, Sam : « pour les visites en visio : un lien partagé avec la personne (envoyé par mail) », « dans ce lien elle
 * doit voir les topics encodés (reprendre le même que le helpdesk) », « à la fin de la visio on génère un PDF qui est envoyé
 * aux participants avec les tâches du helpdesk », « noter si la tâche est pour le franchisé ou le franchiseur … repris dans le
 * plan d'action », « une capture d'écran comme preuve de finition ou liée à un mail (helpdesk@atelierby.be) … un mail de
 * confirmation », puis « Coder avec les recos » ; maquettes docs/maquettes/visio-sujets).
 *
 * Préfixe `vio`. Les choix tranchés (« À trancher » du LISEZMOI, les recommandations) :
 *  1. un lien PAR PARTICIPANT (con_visio_participant.jeton, 32 caractères tirés au sort), qui ne montre que cette visio :
 *     ni rapports ni chiffres du magasin ; retiré, son lien ne s'ouvre plus. « Mon suivi » garde son lien à lui ;
 *  2. une action du franchiseur (pour = franchiseur) n'attend pas de photo du franchisé : il la LIT sur sa page, c'est le
 *     consultant qui la termine, avec sa preuve ;
 *  3. le plan de développement (con_plan_action) n'est pas touché : le plan d'action est celui des points de visite
 *     (con_visite_action) ;
 *  4. la boîte helpdesk@atelierby.be est lue en IMAP (src/helpdesk_courriels.php), ses accès dans erp_cles ; sans eux,
 *     rien n'est lu et la preuve par capture d'écran marche seule ;
 *  5. la confirmation d'une action terminée part à tous les participants de la visio ;
 *  6. à la création, toutes les demandes ouvertes du magasin sont cochées.
 *
 * Les sujets sont les demandes du helpdesk de TF Buddy (lues par son API, jamais en SQL) ; la réponse et le statut de
 * chaque sujet y repartent (PATCH /cases/{id}/reply, /status, compte administrateur du cockpit). Les actions décidées
 * entrent dans le plan d'action du magasin (con_visite_action) : une structure, celle des visites sur place.
 */

const VIO_ROLES = ['franchise' => 'Franchisé', 'copie' => 'En copie', 'consultant' => 'Consultant', 'invite' => 'Invité'];
const VIO_POUR = ['franchise' => 'Franchisé', 'franchiseur' => 'Franchiseur'];
const VIO_STATUTS_CR = ['IN_PROGRESS' => 'En cours', 'RESOLVED' => 'Résolue'];
const VIO_DELAIS = ['P0' => 2, 'P1' => 7, 'P2' => 14];   // par défaut ; ceux de Qui fait quoi (suRegles › delais) l'emportent
const VIO_PARTICIPANTS_MAX = 20;
const VIO_ACTIONS_MAX = 12;           // par sujet
const VIO_DEMANDES_MAX = 15;          // demandes envoyées depuis la page d'une même visio, par participant
const VIO_EXPEDITEUR = 'helpdesk@atelierby.be';
/**
 * La page du lien en néerlandais (18/12/2026, Sam : « traduire la page du lien en néerlandais »). Elle parle la langue du
 * magasin (suLangue, « Qui fait quoi ») au franchisé et à son équipe, le français au consultant ; « FR · NL » en haut la
 * change (?l=, gardé par le navigateur). L'anglais et l'allemand du magasin : le français. Le courriel et le PDF : français.
 */
const VIO_LANGUES = ['fr', 'nl'];
const VIO_DOMAINES_NL = ['strategy' => 'Strategie', 'product' => 'Product', 'operational_activities' => 'Operationele activiteiten',
    'sales' => 'Verkoop', 'app_development' => 'Applicatie', 'social_media' => 'Sociale media'];
const VIO_STATUTS_NL = ['NEW' => 'Nieuw', 'IN_PROGRESS' => 'In behandeling', 'RESOLVED' => 'Opgelost', 'CLOSED' => 'Gesloten', 'CANCELLED' => 'Geannuleerd'];

function vioTables(): void
{
    static $fait = false;
    if ($fait) { return; }
    if (function_exists('ensureVisites')) { ensureVisites(); }
    if (function_exists('hdkTable')) { hdkTable(); }
    Db::exec('CREATE TABLE IF NOT EXISTS con_visio_participant (
        id INT AUTO_INCREMENT PRIMARY KEY,
        visite_id INT NOT NULL,
        email VARCHAR(190) NOT NULL,
        nom VARCHAR(120) NOT NULL DEFAULT \'\',
        role VARCHAR(12) NOT NULL DEFAULT \'invite\',
        vient VARCHAR(80) NOT NULL DEFAULT \'\',
        jeton CHAR(32) NOT NULL,
        envoye_le DATETIME NULL,
        retire_le DATETIME NULL,
        cree_le DATETIME NOT NULL,
        UNIQUE KEY u_jeton (jeton),
        UNIQUE KEY u_visite_email (visite_id, email),
        KEY k_visite (visite_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS con_visio_sujet (
        id INT AUTO_INCREMENT PRIMARY KEY,
        visite_id INT NOT NULL,
        case_id INT NOT NULL,
        case_ref VARCHAR(40) NOT NULL DEFAULT \'\',
        titre VARCHAR(255) NOT NULL DEFAULT \'\',
        domaine VARCHAR(40) NOT NULL DEFAULT \'\',
        coche TINYINT NOT NULL DEFAULT 1,
        source VARCHAR(12) NOT NULL DEFAULT \'helpdesk\',
        arrive_le DATETIME NULL,
        par VARCHAR(120) NOT NULL DEFAULT \'\',
        cr TEXT NULL,
        reponse_envoyee TEXT NULL,
        statut_envoye VARCHAR(16) NULL,
        cree_le DATETIME NOT NULL,
        UNIQUE KEY u_visite_case (visite_id, case_id),
        KEY k_visite (visite_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    foreach (['cr_envoye_le DATETIME NULL', 'cr_par VARCHAR(120) NULL'] as $c) { vioColonne('con_visite', $c); }
    // L'action du plan, pour le franchisé ou le franchiseur (lequel des consultants), et sa preuve de fin.
    foreach (['pour VARCHAR(12) NULL', 'consultant_id VARCHAR(32) NULL', 'qui_nom VARCHAR(120) NULL', 'preuve_courriel_id INT NULL',
        'preuve_le DATETIME NULL', 'preuve_par VARCHAR(120) NULL', 'confirme_le DATETIME NULL'] as $c) { vioColonne('con_visite_action', $c); }
    $fait = true;
}

function vioColonne(string $table, string $def): void
{
    if (function_exists('suColonne')) { suColonne($table, $def); return; }
    try { Db::exec('ALTER TABLE `' . $table . '` ADD COLUMN ' . $def); } catch (Throwable $e) { /* déjà là */ }
}

/* --- petites règles (fonctions pures) ----------------------------------------------------------------- */

/** Les délais du plan par priorité, en jours : ceux de Qui fait quoi (P0 2, P1 7, P2 14 par défaut). */
function vioDelais(): array
{
    $d = function_exists('suRegles') ? (array) (suRegles()['delais'] ?? []) : [];
    $out = [];
    foreach (VIO_DELAIS as $p => $j) { $x = (int) ($d[strtolower($p)] ?? 0); $out[$p] = $x > 0 && $x <= 365 ? $x : $j; }
    return $out;
}

/** L'échéance d'une action : la date de base + le délai de sa priorité. */
function vioEcheance(string $prio, string $base, ?array $delais = null): string
{
    $D = $delais ?? vioDelais();
    $j = $D[$prio] ?? $D['P1'];
    return date('Y-m-d', strtotime($base . ' +' . $j . ' days'));
}

/** Le numéro d'une action du plan, celui du PDF, des courriels et de l'objet d'un courriel transféré : « PA-1042 ». */
function vioNumero(int $id): string { return 'PA-' . $id; }

/** Le numéro d'action lu dans un texte (l'objet d'un courriel) : l'id, ou null. */
function vioNumeroDans(string $t): ?int
{
    return preg_match('/\bPA[\s-]?(\d{1,9})\b/i', $t, $m) ? (int) $m[1] : null;
}

/** Une adresse de courriel propre (minuscules), ou null. */
function vioEmail(mixed $e): ?string
{
    $e = strtolower(trim((string) $e));
    return $e !== '' && mb_strlen($e) <= 190 && filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : null;
}

/**
 * Une action décidée en visio, nettoyée : {cle, pour, qui, quiNom, titre, priorite, echeance}, ou null si elle n'a pas de
 * texte. Pour le franchiseur : un des consultants ($consultants : [{id, nom}]) ; pour le franchisé : lui ou son équipe.
 */
function vioActionNorme(array $a, array $consultants, string $base): ?array
{
    $titre = mb_substr(trim((string) ($a['titre'] ?? '')), 0, 190);
    if ($titre === '') { return null; }
    $cle = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($a['cle'] ?? ''))) ?: substr(sha1($titre), 0, 10);
    $pour = isset(VIO_POUR[$a['pour'] ?? '']) ? (string) $a['pour'] : 'franchise';
    $prio = in_array($a['priorite'] ?? '', ['P0', 'P1', 'P2'], true) ? (string) $a['priorite'] : 'P1';
    $ech = is_string($a['echeance'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $a['echeance']) ? $a['echeance'] : vioEcheance($prio, $base);
    $qui = (string) ($a['qui'] ?? '');
    if ($pour === 'franchiseur') {
        $c = null;
        foreach ($consultants as $x) { if ((string) $x['id'] === $qui) { $c = $x; break; } }
        $qui = $c !== null ? (string) $c['id'] : '';
        $quiNom = $c !== null ? (string) $c['nom'] : 'Un consultant';
    } else {
        $qui = $qui === 'equipe' ? 'equipe' : 'franchise';
        $quiNom = $qui === 'equipe' ? 'L’équipe' : 'Le franchisé';
    }
    return ['cle' => substr($cle, 0, 20), 'pour' => $pour, 'qui' => $qui, 'quiNom' => $quiNom, 'titre' => $titre, 'priorite' => $prio, 'echeance' => $ech];
}

/** Le compte rendu d'un sujet, nettoyé : {reponse, statut, actions}. */
function vioCrNorme(array $cr, array $consultants, string $base): array
{
    $acts = [];
    foreach (array_slice(is_array($cr['actions'] ?? null) ? $cr['actions'] : [], 0, VIO_ACTIONS_MAX) as $a) {
        if (is_array($a) && ($n = vioActionNorme($a, $consultants, $base)) !== null) { $acts[$n['cle']] = $n; }
    }
    return ['reponse' => mb_substr(trim((string) ($cr['reponse'] ?? '')), 0, 5000),
        'statut' => isset(VIO_STATUTS_CR[$cr['statut'] ?? '']) ? (string) $cr['statut'] : 'IN_PROGRESS', 'actions' => array_values($acts)];
}

/** La colonne `assigne` du plan pour une action de visio (franchise, equipe, consultant). */
function vioAssigne(array $a): string
{
    return $a['pour'] === 'franchiseur' ? 'consultant' : ($a['qui'] === 'equipe' ? 'equipe' : 'franchise');
}

/** Les sujets qu'un formulaire propose : ceux du helpdesk du dashboard, sans ceux que le panel crée seul. */
function vioDomaines(): array
{
    return array_diff_key(HDK_DOMAINES, ['webshop_billing_vat_conflict' => true]);
}

/** La visio est-elle en cours ? De 15 minutes avant le début à 30 minutes après la fin prévue, ou « en cours » sur la tablette. */
function vioEnCours(array $v, ?int $maintenant = null): bool
{
    $t = $maintenant ?? time();
    if (($v['statut'] ?? '') === 'en_cours') { return true; }
    if (in_array($v['statut'] ?? '', ['terminee', 'annulee'], true)) { return false; }
    $debut = strtotime((string) $v['prevu_le'] . ' ' . ((string) ($v['debut_h'] ?? '') ?: '09:00'));
    if ($debut === false) { return false; }
    return $t >= $debut - 15 * 60 && $t <= $debut + ((int) ($v['duree_min'] ?? 60) + 30) * 60;
}

/* --- lectures --------------------------------------------------------------------------------------- */

function vioVisite(string $id): ?array
{
    vioTables();
    $v = viVisiteParId($id);
    return $v !== null && ($v['mode'] ?? '') === 'visio' ? $v : null;
}

/** Les participants d'une visio (sans les retirés). */
function vioParticipants(int $visiteId, bool $retires = false): array
{
    return Db::rows('SELECT * FROM con_visio_participant WHERE visite_id = ?' . ($retires ? '' : ' AND retire_le IS NULL') . ' ORDER BY FIELD(role, \'franchise\', \'copie\', \'consultant\', \'invite\'), id', [$visiteId]);
}

/** Ce que l'écran voit d'un participant : jamais son jeton (son lien est personnel ; R31, Trooper). */
function vioParticipantVue(array $p): array
{
    return ['email' => (string) $p['email'], 'nom' => (string) $p['nom'], 'role' => (string) $p['role'], 'roleNom' => VIO_ROLES[$p['role']] ?? 'Invité',
        'vient' => (string) $p['vient'], 'envoyeLe' => $p['envoye_le'] ?? null];
}

/** Les sujets gardés d'une visio. */
function vioSujets(int $visiteId, bool $cochesSeuls = false): array
{
    return Db::rows('SELECT * FROM con_visio_sujet WHERE visite_id = ?' . ($cochesSeuls ? ' AND coche = 1' : '') . ' ORDER BY (arrive_le IS NOT NULL), arrive_le, id', [$visiteId]);
}

/** Le participant d'un lien, actif, et sa visio ; ou null. */
function vioParJeton(string $jeton): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $jeton)) { return null; }
    vioTables();
    $p = Db::row('SELECT * FROM con_visio_participant WHERE jeton = ? AND retire_le IS NULL', [$jeton]);
    if ($p === null) { return null; }
    $v = viVisiteParId((string) (int) $p['visite_id']);
    if ($v === null || ($v['mode'] ?? '') !== 'visio' || ($v['statut'] ?? '') === 'annulee') { return null; }
    return ['p' => $p, 'v' => $v];
}

/**
 * Le formulaire du helpdesk sur la page du lien : le réglage du type de la visite, lu à chaque ouverture (18/12/2026, Sam),
 * et, pour un participant ($p), seulement s'il est consultant — « c'est le consultant qui remplit le helpdesk, donc le
 * franchisé a seulement la vue » (18/12/2026, Sam). Sans $p : le réglage du type seul.
 */
function vioFormulaireHelpdesk(array $v, ?array $p = null): bool
{
    if ($p !== null && ($p['role'] ?? '') !== 'consultant') { return false; }
    $t = function_exists('vcType') ? vcType((string) ($v['type_code'] ?? '')) : null;
    return $t === null || !empty($t['formulaireHelpdesk']);
}

function vioLien(string $jeton): string { return rtrim(rapBaseUrl(), '/') . '/reunion/?j=' . $jeton; }

/** Les demandes du helpdesk d'un magasin, comme le magasin les voit (sans les tâches des consultants) ; null si TF Buddy ne répond pas. */
function vioDemandesMagasin(string $shop): ?array
{
    $r = PanelApi::get('/shops/' . (int) $shop . '/cases');
    if (!is_array($r) && hdkAdmin()) { $r = PanelApi::get('/shops/' . (int) $shop . '/cases'); }
    if (!is_array($r)) { return null; }
    $D = array_values(array_filter(array_map('hdkDemande', array_values(array_filter(PanelApi::liste($r) ?: (array_is_list($r) ? $r : []), 'is_array'))),
        static fn ($d) => $d['shop'] === '' || $d['shop'] === (string) (int) $shop));
    return hdkFiltrerMagasin(hdkStatutsPoses($D));
}

/** L'âge d'une demande, en jours. */
function vioAge(string $cree): ?int
{
    $t = strtotime($cree);
    return $t === false ? null : max(0, (int) floor((time() - $t) / 86400));
}

/** Les participants proposés : le franchisé et la copie de Qui fait quoi, le consultant de la visite. */
function vioParticipantsDefaut(string $shop, string $consultantId): array
{
    $out = [];
    $regle = suMagasinRegle($shop);
    $mag = viMagasins()[$shop] ?? null;
    $out[] = ['email' => vioEmail(suAdresse($shop, $regle)['email'] ?? '') ?? '', 'nom' => trim((string) ($mag['fr'] ?? '')) ?: 'Franchisé · ' . suCourt($shop),
        'role' => 'franchise', 'vient' => 'Qui fait quoi'];
    foreach ($regle['copie'] as $id) {
        $out[] = ['email' => vioEmail(suPersonneEmail((string) $id)) ?? '', 'nom' => suPersonneNom((string) $id), 'role' => 'copie', 'vient' => 'Qui fait quoi · copie'];
    }
    if ($consultantId !== '') {
        $e = null;
        foreach (viConsultants() as $c) { if ($c['id'] === $consultantId) { $e = vioEmail($c['email'] ?? ''); } }
        $out[] = ['email' => $e ?? '', 'nom' => viConsultantNom($consultantId), 'role' => 'consultant', 'vient' => 'la visite'];
    }
    // Une adresse une fois ; une personne sans adresse reste dite (« adresse inconnue »), elle ne part pas.
    $vu = []; $res = [];
    foreach ($out as $p) {
        if ($p['email'] !== '' && isset($vu[$p['email']])) { continue; }
        if ($p['email'] !== '') { $vu[$p['email']] = true; }
        $res[] = $p + ['roleNom' => VIO_ROLES[$p['role']], 'envoyeLe' => null];
    }
    return $res;
}

/**
 * GET /visio/preparer?shop=&visite=&consultant= — l'étape 2 en visio : les participants (gardés, sinon proposés) et les
 * sujets (les demandes du helpdesk du magasin ; à la création, toutes les ouvertes cochées).
 */
function ep_visio_preparer(): array
{
    vioTables();
    $vid = (int) ($_GET['visite'] ?? 0);
    $v = $vid > 0 ? viVisiteParId((string) $vid) : null;
    $shop = $v !== null ? (string) $v['shop_id'] : trim((string) ($_GET['shop'] ?? ''));
    if (!isset(viMagasins()[$shop])) { http_response_code(422); return ['error' => 'magasin inconnu']; }
    $cons = $v !== null ? (string) $v['consultant_id'] : mb_substr(trim((string) ($_GET['consultant'] ?? '')), 0, 32);
    $gardes = $v !== null ? vioParticipants((int) $v['id']) : [];
    $parts = $gardes !== [] ? array_map('vioParticipantVue', $gardes) : vioParticipantsDefaut($shop, $cons);
    $S = $v !== null ? vioSujets((int) $v['id']) : [];
    $parCase = []; foreach ($S as $s) { $parCase[(int) $s['case_id']] = $s; }
    $D = vioDemandesMagasin($shop);
    $sujets = [];
    foreach ($D ?? [] as $d) {
        $g = $parCase[$d['id']] ?? null;
        if (!$d['ouverte'] && $g === null) { continue; }
        $sujets[] = ['id' => $d['id'], 'ref' => $d['ref'], 'domaine' => $d['domaine'], 'domaineNom' => $d['domaineNom'], 'titre' => $d['titre'],
            'statut' => $d['statut'], 'statutNom' => $d['statutNom'], 'age' => vioAge($d['cree']),
            'coche' => $g !== null ? (bool) $g['coche'] : ($S === [] && $d['ouverte']), 'source' => $g['source'] ?? 'helpdesk'];
        unset($parCase[$d['id']]);
    }
    // Un sujet gardé que TF Buddy ne rend plus (lecture en panne, demande effacée) reste, sous ce qu'on en sait.
    foreach ($parCase as $s) {
        $sujets[] = ['id' => (int) $s['case_id'], 'ref' => (string) $s['case_ref'], 'domaine' => (string) $s['domaine'], 'domaineNom' => HDK_DOMAINES[$s['domaine']] ?? (string) $s['domaine'],
            'titre' => (string) $s['titre'], 'statut' => '', 'statutNom' => '', 'age' => null, 'coche' => (bool) $s['coche'], 'source' => (string) $s['source']];
    }
    return ['magasin' => ['id' => $shop, 'court' => suCourt($shop)], 'participants' => $parts, 'sujets' => $sujets, 'domaines' => vioDomaines(),
        'roles' => VIO_ROLES, 'odjEnvoye' => $v['odj_envoye_le'] ?? null,
        'erreur' => $D === null ? 'Les demandes du helpdesk n’ont pas pu être lues (' . (PanelApi::$lastError ?? 'pas de réponse') . ').' : null];
}

/* --- écrire les participants et les sujets ---------------------------------------------------------------- */

/**
 * PUT /visites/{id}/visio {participants: [{nom, email, role, vient}], sujets: [{id, ref, titre, domaine, coche}]} — gardés ;
 * un participant absent de l'envoi est retiré (son lien ne s'ouvre plus) ; si l'ordre du jour est déjà parti, un participant
 * nouveau reçoit tout de suite son lien.
 */
function wr_visio_put(string $id): array
{
    vioTables();
    $v = vioVisite($id);
    if ($v === null) { http_response_code(404); return ['error' => 'visio inconnue']; }
    $b = body();
    $vid = (int) $v['id']; $now = date('Y-m-d H:i:s');
    if (is_array($b['participants'] ?? null)) {
        $vus = [];
        foreach (array_slice($b['participants'], 0, VIO_PARTICIPANTS_MAX) as $p) {
            if (!is_array($p) || ($e = vioEmail($p['email'] ?? '')) === null || isset($vus[$e])) { continue; }
            $vus[$e] = true;
            $nom = mb_substr(trim((string) ($p['nom'] ?? '')), 0, 120) ?: $e;
            $role = isset(VIO_ROLES[$p['role'] ?? '']) ? (string) $p['role'] : 'invite';
            $vient = mb_substr(trim((string) ($p['vient'] ?? '')), 0, 80) ?: 'ajouté';
            $ex = Db::row('SELECT * FROM con_visio_participant WHERE visite_id = ? AND email = ?', [$vid, $e]);
            if ($ex === null) {
                Db::exec('INSERT INTO con_visio_participant (visite_id, email, nom, role, vient, jeton, cree_le) VALUES (?,?,?,?,?,?,?)', [$vid, $e, $nom, $role, $vient, bin2hex(random_bytes(16)), $now]);
            } else {
                // Revenu après un retrait : un nouveau lien (l'ancien a pu circuler), à renvoyer.
                $revient = $ex['retire_le'] !== null;
                Db::exec('UPDATE con_visio_participant SET nom = ?, role = ?, vient = ?, retire_le = NULL' . ($revient ? ', envoye_le = NULL, jeton = ?' : '') . ' WHERE id = ?',
                    array_merge([$nom, $role, $vient], $revient ? [bin2hex(random_bytes(16))] : [], [(int) $ex['id']]));
            }
        }
        foreach (vioParticipants($vid) as $p) {
            if (!isset($vus[$p['email']])) { Db::exec('UPDATE con_visio_participant SET retire_le = ? WHERE id = ?', [$now, (int) $p['id']]); }
        }
    }
    if (is_array($b['sujets'] ?? null)) {
        foreach (array_slice($b['sujets'], 0, 200) as $s) {
            if (!is_array($s) || (int) ($s['id'] ?? 0) <= 0) { continue; }
            $cid = (int) $s['id'];
            $ex = Db::row('SELECT id FROM con_visio_sujet WHERE visite_id = ? AND case_id = ?', [$vid, $cid]);
            $coche = !empty($s['coche']) ? 1 : 0;
            if ($ex !== null) { Db::exec('UPDATE con_visio_sujet SET coche = ? WHERE id = ?', [$coche, (int) $ex['id']]); continue; }
            Db::exec('INSERT INTO con_visio_sujet (visite_id, case_id, case_ref, titre, domaine, coche, source, cree_le) VALUES (?,?,?,?,?,?,?,?)',
                [$vid, $cid, mb_substr((string) ($s['ref'] ?? ''), 0, 40), mb_substr(trim((string) ($s['titre'] ?? '')), 0, 255),
                 isset(HDK_DOMAINES[$s['domaine'] ?? '']) ? (string) $s['domaine'] : '', $coche, ($s['source'] ?? '') === 'ajout' ? 'ajout' : 'helpdesk', $now]);
        }
    }
    $out = ['ok' => true, 'participants' => array_map('vioParticipantVue', vioParticipants($vid))];
    // Les sujets cochés sont rattachés à la réunion de TF Buddy, l'ordre du jour de la réunion suit (lot A ; jamais bloquant).
    if (is_array($b['sujets'] ?? null) && function_exists('vsySynchroniser')) { $out['tfb'] = vsySynchroniser($vid); }
    // L'ordre du jour déjà parti : les nouveaux reçoivent leur lien maintenant ; les autres l'ont déjà.
    if (!empty($v['odj_envoye_le']) && in_array($v['statut'], ['planifiee', 'confirmee', 'en_cours'], true)) {
        $out['invitations'] = vioInviter(viVisiteParId((string) $vid), false);
        $out['participants'] = array_map('vioParticipantVue', vioParticipants($vid));
    }
    journalAdd(viQui($b) ?: 'Cockpit', 'Visite', null, 'Visio de ' . suCourt((string) $v['shop_id']) . ' du ' . $v['prevu_le'] . ' : ' . count($out['participants']) . ' participant(s), '
        . count(vioSujets($vid, true)) . ' sujet(s)');
    return $out;
}

/**
 * POST /visio/sujet {shop, visite?, domaine, titre, description, qui} — « + Ajouter un sujet » : une demande du helpdesk
 * créée au nom du magasin (compte administrateur du cockpit), d'origine « Réunion visio » ; cochée dans la visio si elle
 * est donnée. Sans réponse de TF Buddy : « issue incertaine », jamais renvoyée.
 */
function wr_visio_sujet(): array
{
    vioTables();
    $b = body();
    $v = !empty($b['visite']) ? vioVisite((string) $b['visite']) : null;
    $shop = $v !== null ? (string) $v['shop_id'] : trim((string) ($b['shop'] ?? ''));
    if (!isset(viMagasins()[$shop]) || !ctype_digit($shop)) { http_response_code(422); return ['ok' => false, 'error' => 'magasin inconnu']; }
    if (!hdkAdmin()) { http_response_code(503); return ['ok' => false, 'error' => 'Le compte administrateur du cockpit (Paramètres › ERP) n’est pas configuré.']; }
    $qui = viQui($b);
    $p = hdkPreparer(['domaine' => $b['domaine'] ?? '', 'titre' => $b['titre'] ?? '', 'description' => $b['description'] ?? ''], (int) $shop);
    if (!$p['ok']) { return $p; }
    $p['corps']['description'] .= "\n\n— Sujet ajouté pour la visio" . ($v !== null ? ' du ' . date('d/m/Y', strtotime((string) $v['prevu_le'])) : '') . ' par ' . $qui . '.';
    $r = hdkEnvoi('POST', '/cases', $p['corps']);
    if (!$r['ok']) { return hdkEchecDemande($r); }
    $c = is_array($r['res']) ? (vrcDeballer($r['res'], ['data', 'case']) ?? $r['res']) : [];
    $s = hdkSuivre($c, (int) $shop, $p['suivi'], 'Visio');
    vioOrigine($s['id'], $qui);
    $sujet = ['id' => $s['id'], 'ref' => $s['ref'], 'domaine' => $p['suivi']['domaine'], 'domaineNom' => HDK_DOMAINES[$p['suivi']['domaine']], 'titre' => $p['suivi']['titre'],
        'statut' => 'NEW', 'statutNom' => HDK_STATUTS['NEW'], 'age' => 0, 'coche' => true, 'source' => 'ajout'];
    if ($v !== null && $s['id'] > 0) {
        Db::exec('INSERT INTO con_visio_sujet (visite_id, case_id, case_ref, titre, domaine, coche, source, par, cree_le) VALUES (?,?,?,?,?,?,?,?,?)',
            [(int) $v['id'], $s['id'], $s['ref'], $sujet['titre'], $sujet['domaine'], 1, 'ajout', $qui, date('Y-m-d H:i:s')]);
        if (function_exists('vsySynchroniser')) { vsySynchroniser((int) $v['id']); }
    }
    return ['ok' => true, 'sujet' => $sujet];
}

/** L'origine « Réunion visio » posée sur la demande (Demandes des franchisés › Origine). */
function vioOrigine(int $caseId, string $par): void
{
    if ($caseId <= 0) { return; }
    try { Db::exec('UPDATE con_hdk_demande SET origine = ?, origine_par = ?, origine_le = ? WHERE case_id = ?', ['reunion_visio', mb_substr($par, 0, 120), date('Y-m-d H:i:s'), $caseId]); }
    catch (Throwable $e) { error_log('visio : origine de la demande ' . $caseId . ' non posée : ' . $e->getMessage()); }
}

/* --- le courriel de chaque participant ---------------------------------------------------------------- */

function vioE(mixed $v): string { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** « jeudi 18 décembre » ; en néerlandais « donderdag 18 december ». */
function vioJour(string $date, string $l = 'fr'): string
{
    $j = $l === 'nl' ? ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag']
        : ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $m = $l === 'nl' ? ['', 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december']
        : ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $t = strtotime($date);
    return $t === false ? $date : $j[(int) date('w', $t)] . ' ' . (int) date('j', $t) . ' ' . $m[(int) date('n', $t)];
}

/** L'heure de fin : « 15:00 » pour 14:00 et 60 minutes. */
function vioFin(string $debut, int $duree): string
{
    $t = strtotime('2000-01-01 ' . ($debut ?: '09:00'));
    return $t === false ? '' : date('H:i', $t + $duree * 60);
}

/** Le courriel d'un participant : son lien, les sujets, « Voir les sujets et rejoindre la visio ». */
function vioCourrielInvitation(array $v, array $p, array $sujets): array
{
    $court = suCourt((string) $v['shop_id']);
    $quand = vioJour((string) $v['prevu_le']) . ' à ' . (string) $v['debut_h'];
    $sujet = 'Visio ' . $court . ' · ' . $quand;
    $form = vioFormulaireHelpdesk($v, $p);
    $liste = $sujets === [] ? docMailP($form ? 'Aucun sujet n’est encore inscrit : vous pouvez en ajouter un depuis la page.' : 'Aucun sujet n’est encore inscrit.')
        : '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:0 0 14px">'
          . implode('', array_map(static fn ($s) => '<tr><td style="padding:6px 12px 6px 0;border-bottom:1px solid ' . DOC_LINE . ';font-family:' . DOC_FONT . ';font-size:12px;color:' . DOC_MUTED . ';white-space:nowrap">'
            . vioE($s['case_ref']) . '</td><td style="padding:6px 0;border-bottom:1px solid ' . DOC_LINE . ';font-family:' . DOC_FONT . ';font-size:13px;color:' . DOC_INK . '">' . vioE($s['titre'])
            . ($s['domaine'] !== '' ? '<br><span style="font-size:11px;color:' . DOC_MUTED . '">' . vioE(HDK_DOMAINES[$s['domaine']] ?? $s['domaine']) . '</span>' : '') . '</td></tr>', $sujets))
          . '</table>';
    $corps = docMailP('Bonjour ' . vioE($p['nom']) . ',')
        . docMailP(vioE((string) ($v['consultant_nom'] ?: 'Votre consultant')) . ' vous attend en visio avec ' . vioE($court) . ' le <b>' . vioE($quand) . '</b> (' . (int) $v['duree_min'] . ' min).')
        . docMailP('Les sujets de la visio :') . $liste
        . docMailBouton('Voir les sujets et rejoindre la visio', vioLien((string) $p['jeton']))
        . ($form ? docMailP('Une question de plus ? Elle se pose depuis cette page, avant ou pendant la visio, avec le formulaire du helpdesk.') : '');
    return ['sujet' => $sujet, 'html' => docMail(['sujet' => $sujet, 'titre' => 'Visio du ' . $quand, 'corps' => $corps,
        'pied' => docMailPied('Vous recevez ce courriel parce que vous participez à cette visio. Ce lien est personnel : il n’ouvre que cette réunion.')])];
}

/**
 * Le lien à chaque participant : ceux qui ne l'ont pas encore (ou tous, $tous : l'ordre du jour renvoyé, la visio changée).
 * Rend {envoye (au moins un), a, n, envoyes, refus: [{a, motif}], motif}.
 */
function vioInviter(array $v, bool $tous): array
{
    $vid = (int) $v['id'];
    $P = array_values(array_filter(vioParticipants($vid), static fn ($p) => $tous || $p['envoye_le'] === null));
    if ($P === []) { return ['envoye' => false, 'n' => 0, 'envoyes' => [], 'refus' => [], 'motif' => 'personne à prévenir', 'a' => '']; }
    if (!class_exists('Smtp') || !Smtp::configured()) { return ['envoye' => false, 'n' => 0, 'envoyes' => [], 'refus' => [], 'motif' => 'SMTP non configuré (Paramètres)', 'a' => '']; }
    $sujets = vioSujets($vid, true);
    $ok = []; $refus = [];
    foreach ($P as $p) {
        $m = vioCourrielInvitation($v, $p, $sujets);
        try { $r = Smtp::envoyer((string) $p['email'], $m['sujet'], $m['html']); } catch (Throwable $e) { $r = false; Smtp::$lastError = $e->getMessage(); }
        if ($r) { $ok[] = (string) $p['email']; Db::exec('UPDATE con_visio_participant SET envoye_le = ? WHERE id = ?', [date('Y-m-d H:i:s'), (int) $p['id']]); }
        else { $refus[] = ['a' => (string) $p['email'], 'motif' => Smtp::$lastError ?? 'envoi refusé']; }
    }
    if ($ok !== []) { journalAdd('Cockpit', 'Visite', null, 'Visio de ' . suCourt((string) $v['shop_id']) . ' du ' . $v['prevu_le'] . ' : lien envoyé à ' . implode(', ', $ok)); }
    return ['envoye' => $ok !== [], 'n' => count($ok), 'envoyes' => $ok, 'refus' => $refus, 'a' => implode(', ', $ok),
        'motif' => $ok === [] ? ($refus[0]['motif'] ?? 'envoi refusé') : null];
}

/**
 * L'ordre du jour d'une visio qui a ses participants (appelé par suOdjEnvoyer) : un courriel par participant, avec son lien,
 * à la place de l'ordre du jour du franchisé. Rien de gardé pour cette visio : null (l'ordre du jour d'avant part).
 * Déjà parti : il repart à tous (un renvoi, ou la visio a changé).
 */
function vioOdjVisio(array $v): ?array
{
    if (($v['mode'] ?? '') !== 'visio') { return null; }
    vioTables();
    if (vioParticipants((int) $v['id']) === []) { return null; }
    $r = vioInviter($v, !empty($v['odj_envoye_le']));
    if ($r['envoye']) { Db::exec('UPDATE con_visite SET odj_envoye_le = ? WHERE id = ?', [date('Y-m-d H:i:s'), (int) $v['id']]); }
    return $r + ['langue' => 'fr', 'participants' => true];
}

/* --- la page du lien (sans session : le jeton du participant est sa clé) --------------------------------- */

function vioRoutePublique(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/visio/reunion')) { return null; }
    if ($method === 'GET' && $path === '/visio/reunion') { return ep_visio_reunion(); }
    if ($method === 'POST' && $path === '/visio/reunion/demande') { return wr_visio_reunion_demande(); }
    if ($method === 'POST' && $path === '/visio/reunion/photo-visio') { return wr_visio_reunion_photo(); }
    if ($method === 'GET' && $path === '/visio/reunion/pdf') { return ep_visio_reunion_pdf(); }
    http_response_code(404);
    return ['error' => 'Route inconnue'];
}

function vioLienRefus(?string $l = null): array
{
    http_response_code(403);
    return ['error' => 'lien', 'message' => vioT('lien', $l ?? 'fr')];
}

/** La langue de la page : celle demandée (?l=, « FR · NL »), sinon le français au consultant, la langue du magasin aux autres. */
function vioLangue(array $p, array $v, mixed $demandee = null): string
{
    if (is_string($demandee) && in_array($demandee, VIO_LANGUES, true)) { return $demandee; }
    if (($p['role'] ?? '') === 'consultant') { return 'fr'; }
    $l = function_exists('suLangue') ? suLangue((string) $v['shop_id']) : 'fr';
    return in_array($l, VIO_LANGUES, true) ? $l : 'fr';
}

/** Les phrases que le serveur rend à la page du lien. */
function vioT(string $k, string $l): string
{
    static $d = [
        'lien' => ['fr' => 'Ce lien n’est pas (ou plus) valable. Demandez-le à votre consultant.', 'nl' => 'Deze link is niet (meer) geldig. Vraag hem aan uw consultant.'],
        'relu' => ['fr' => 'Les sujets n’ont pas pu être relus dans le helpdesk : ce qui s’affiche est ce que la visio en garde.',
            'nl' => 'De onderwerpen konden niet opnieuw uit de helpdesk gelezen worden: u ziet wat de videoconferentie ervan bewaart.'],
        'close' => ['fr' => 'La visio est close : votre demande passe par votre dashboard (Assistance).',
            'nl' => 'De videoconferentie is afgesloten: stuur uw vraag via uw dashboard (Assistance).'],
        'sansForm' => ['fr' => 'Le formulaire du helpdesk n’est pas ouvert pour cette visio : votre demande passe par votre dashboard (Assistance).',
            'nl' => 'Het helpdeskformulier is niet open voor deze videoconferentie: stuur uw vraag via uw dashboard (Assistance).'],
        'vue' => ['fr' => 'Les demandes de cette visio sont inscrites par votre consultant : la vôtre passe par votre dashboard (Assistance).',
            'nl' => 'De vragen van deze videoconferentie worden door uw consultant ingevoerd: stuur de uwe via uw dashboard (Assistance).'],
        'max' => ['fr' => 'Vous avez déjà envoyé %d demandes depuis cette visio.', 'nl' => 'U hebt al %d vragen verstuurd vanuit deze videoconferentie.'],
        'photos' => ['fr' => 'les photos sont envoyées par le magasin', 'nl' => 'de foto’s worden door de winkel verstuurd'],
        'pdf' => ['fr' => 'Le compte rendu n’est pas encore envoyé.', 'nl' => 'Het verslag is nog niet verstuurd.'],
        'Un consultant' => ['nl' => 'Een consultant'], 'L’équipe' => ['nl' => 'Het team'], 'Le franchisé' => ['nl' => 'De franchisenemer'],
    ];
    return $d[$k][$l] ?? $d[$k]['fr'] ?? $k;
}

/** Un sujet tel que la page le montre : au format du helpdesk (domaine, référence, demande, statut, réponse, date limite). */
function vioSujetVue(array $s, ?array $d, ?array $ech): array
{
    $desc = $d !== null ? (string) preg_replace('/\n\n— (URGENT|Passage du consultant|Sujet ajouté|Envoyée depuis la visio|Photos :).*$/s', '', $d['description']) : '';
    return ['id' => (int) $s['case_id'], 'ref' => $d['ref'] ?? (string) $s['case_ref'], 'domaine' => $d['domaine'] ?? (string) $s['domaine'],
        'domaineNom' => $d['domaineNom'] ?? (HDK_DOMAINES[$s['domaine']] ?? ''), 'titre' => $d['titre'] ?? (string) $s['titre'], 'description' => mb_substr(trim($desc), 0, 2000),
        'statut' => $d['statut'] ?? '', 'statutNom' => $d['statutNom'] ?? '', 'reponse' => $d['reponse'] ?? '', 'reponseLe' => $d['reponseLe'] ?? null,
        'echeance' => $ech['echeance'] ?? null, 'cree' => $d !== null && $d['cree'] !== '' ? substr($d['cree'], 0, 10) : null,
        'ajoutPar' => $s['source'] === 'ajout' && $s['par'] !== '' ? (string) $s['par'] : null, 'arrive' => $s['arrive_le'] !== null ? substr((string) $s['arrive_le'], 11, 5) : null,
        'par' => $s['arrive_le'] !== null ? (string) $s['par'] : null];
}

/** GET /visio/reunion?j= — la page d'un participant : la visio, les participants, les sujets, le formulaire, les photos. */
function ep_visio_reunion(): array
{
    $x = vioParJeton((string) ($_GET['j'] ?? ''));
    if ($x === null) { return vioLienRefus(in_array($_GET['l'] ?? '', VIO_LANGUES, true) ? (string) $_GET['l'] : null); }
    ['p' => $p, 'v' => $v] = $x;
    $l = vioLangue($p, $v, $_GET['l'] ?? null);
    $vid = (int) $v['id']; $shop = (string) $v['shop_id'];
    $S = vioSujets($vid, true);
    $D = vioDemandesMagasin($shop);
    $parId = []; foreach ($D ?? [] as $d) { $parId[$d['id']] = $d; }
    $E = hdkEcheances(array_map(static fn ($s) => (int) $s['case_id'], $S));
    $sujets = array_map(static fn ($s) => vioSujetVue($s, $parId[(int) $s['case_id']] ?? null, $E[(int) $s['case_id']] ?? null), $S);
    if ($l === 'nl') {
        $sujets = array_map(static fn ($s) => ['domaineNom' => VIO_DOMAINES_NL[$s['domaine']] ?? $s['domaineNom'],
            'statutNom' => VIO_STATUTS_NL[$s['statut']] ?? $s['statutNom']] + $s, $sujets);
    }
    $crEnvoye = $v['cr_envoye_le'] ?? null;
    $out = ['langue' => $l, 'visite' => ['le' => $v['prevu_le'], 'jour' => vioJour((string) $v['prevu_le'], $l), 'heure' => $v['debut_h'],
            'type' => function_exists('suTypeNom') ? suTypeNom((string) ($v['type_code'] ?? ''), $l) : '', 'fin' => vioFin((string) $v['debut_h'], (int) $v['duree_min']),
            'duree' => (int) $v['duree_min'], 'lien' => $v['visio_lien'] ?? null, 'consultant' => $v['consultant_nom'] ?? '', 'magasin' => suCourt($shop),
            'enCours' => vioEnCours($v), 'terminee' => ($v['statut'] ?? '') === 'terminee' || $crEnvoye !== null, 'crEnvoyeLe' => $crEnvoye],
        'moi' => ['nom' => (string) $p['nom'], 'role' => (string) $p['role']],
        'participants' => array_map(static fn ($q) => ['nom' => (string) $q['nom'], 'roleNom' => VIO_ROLES[$q['role']] ?? 'Invité', 'moi' => (int) $q['id'] === (int) $p['id']], vioParticipants($vid)),
        'sujets' => $sujets, 'domaines' => $l === 'nl' ? array_intersect_key(VIO_DOMAINES_NL, vioDomaines()) + vioDomaines() : vioDomaines(), 'formulaire' => $crEnvoye === null && vioFormulaireHelpdesk($v, $p),
        'lu' => date('c'), 'erreur' => $D === null ? vioT('relu', $l) : null];
    // Les photos à envoyer avant la visio (lot 2) : pour le magasin, pas pour un consultant.
    $out['photos'] = $p['role'] !== 'consultant' && in_array($v['statut'], ['planifiee', 'confirmee', 'en_cours'], true) && function_exists('suPhotosAvantVisio')
        ? array_map(static fn ($ph) => ['ref' => $ph['ref'], 'libelle' => $ph['libelle'], 'recue' => (bool) $ph['recue']], suPhotosAvantVisio($v, $l)) : [];
    // Après la visio : le compte rendu et les actions du plan décidées (en lecture).
    if ($crEnvoye !== null) {
        $out['actions'] = array_map(static fn ($a) => ['qui' => vioT($a['qui'], $l)] + $a, array_map('vioActionVue', Db::rows('SELECT * FROM con_visite_action WHERE visite_id = ? AND statut NOT IN (\'propose\', \'interne\') ORDER BY FIELD(priorite, \'P0\', \'P1\', \'P2\'), id', [$vid])));
    }
    return $out;
}

/** Une action du plan, telle que la visio la montre (page du lien, compte rendu, PDF). */
function vioActionVue(array $a): array
{
    $statut = (string) $a['statut'];
    $etat = function_exists('pafEtat') ? pafEtat($statut) : (in_array($statut, ['valide', 'ferme'], true) ? 'fait' : ($statut === 'attente' ? 'encours' : 'afaire'));
    $pour = (string) ($a['pour'] ?? '') ?: (in_array($a['assigne'] ?? '', ['consultant', 'admin'], true) ? 'franchiseur' : 'franchise');
    $qui = trim((string) ($a['qui_nom'] ?? '')) ?: ($pour === 'franchiseur' ? 'Un consultant' : (($a['assigne'] ?? '') === 'equipe' ? 'L’équipe' : 'Le franchisé'));
    return ['id' => (int) $a['id'], 'numero' => vioNumero((int) $a['id']), 'titre' => (string) $a['titre'], 'pour' => $pour, 'pourNom' => VIO_POUR[$pour],
        'qui' => $qui, 'priorite' => (string) $a['priorite'], 'echeance' => $a['echeance'] ?? null, 'statut' => $statut, 'etat' => $etat,
        'sujet' => preg_match('/^hdk-(\d+)$/', (string) ($a['point_ref'] ?? ''), $m) ? (int) $m[1] : null,
        'preuve' => ($a['preuve_le'] ?? null) !== null ? ['le' => $a['preuve_le'], 'par' => (string) ($a['preuve_par'] ?? ''), 'courriel' => ($a['preuve_courriel_id'] ?? null) !== null] : null,
        'confirmeLe' => $a['confirme_le'] ?? null];
}

/**
 * POST /visio/reunion/demande {j, domaine, titre, description, passage, urgent, photos[]} — le formulaire du helpdesk du
 * dashboard, tel quel (hdkPreparer, POST /cases, hdkSuivre) ; la demande devient en plus un sujet de cette visio, d'origine
 * « Réunion visio », avec l'heure d'arrivée et qui l'a envoyée. Plus de formulaire une fois le compte rendu parti.
 */
function wr_visio_reunion_demande(): array
{
    $b = body();
    $x = vioParJeton((string) ($b['j'] ?? ''));
    $lb = in_array($b['l'] ?? '', VIO_LANGUES, true) ? (string) $b['l'] : null;
    if ($x === null) { return vioLienRefus($lb); }
    ['p' => $p, 'v' => $v] = $x;
    $l = vioLangue($p, $v, $lb);
    if (!empty($v['cr_envoye_le'])) { http_response_code(409); return ['ok' => false, 'error' => vioT('close', $l)]; }
    if (($p['role'] ?? '') !== 'consultant') { http_response_code(409); return ['ok' => false, 'error' => vioT('vue', $l)]; }
    if (!vioFormulaireHelpdesk($v, $p)) { http_response_code(409); return ['ok' => false, 'error' => vioT('sansForm', $l)]; }
    $vid = (int) $v['id']; $shop = (int) $v['shop_id'];
    $n = (int) (Db::row('SELECT COUNT(*) n FROM con_visio_sujet WHERE visite_id = ? AND source = \'reunion\' AND par = ?', [$vid, (string) $p['nom']])['n'] ?? 0);
    if ($n >= VIO_DEMANDES_MAX) { http_response_code(429); return ['ok' => false, 'error' => sprintf(vioT('max', $l), VIO_DEMANDES_MAX)]; }
    $pr = hdkPreparer($b, $shop);
    if (!$pr['ok']) { return $pr; }
    $pr['corps']['description'] .= "\n\n— Envoyée depuis la visio du " . date('d/m/Y', strtotime((string) $v['prevu_le'])) . ' par ' . $p['nom'] . '.';
    hdkAdmin();
    $r = hdkEnvoi('POST', '/cases', $pr['corps']);
    if (!$r['ok']) { return hdkEchecDemande($r); }
    $c = is_array($r['res']) ? (vrcDeballer($r['res'], ['data', 'case']) ?? $r['res']) : [];
    $s = hdkSuivre($c, $shop, $pr['suivi'], 'Visio · ' . $p['nom']);
    vioOrigine($s['id'], (string) $p['nom']);
    if ($s['id'] > 0) {
        $now = date('Y-m-d H:i:s');
        if (Db::row('SELECT id FROM con_visio_sujet WHERE visite_id = ? AND case_id = ?', [$vid, $s['id']]) === null) {
            Db::exec('INSERT INTO con_visio_sujet (visite_id, case_id, case_ref, titre, domaine, coche, source, arrive_le, par, cree_le) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$vid, $s['id'], $s['ref'], $pr['suivi']['titre'], $pr['suivi']['domaine'], 1, 'reunion', $now, mb_substr((string) $p['nom'], 0, 120), $now]);
        }
        viNotifier('c:' . $v['consultant_id'], 'Sujet de visio — ' . suCourt((string) $shop), $pr['suivi']['titre'] . ' · ' . $p['nom'], '#/franchises', 'visio-' . $vid);
    }
    return ['ok' => true, 'id' => $s['id'], 'ref' => $s['ref']];
}

/** POST /visio/reunion/photo-visio {j, ref, data, client_id} — une photo à envoyer avant la visio (le geste de « Mon suivi »). */
function wr_visio_reunion_photo(): array
{
    $b = body();
    $x = vioParJeton((string) ($b['j'] ?? ''));
    $lb = in_array($b['l'] ?? '', VIO_LANGUES, true) ? (string) $b['l'] : null;
    if ($x === null) { return vioLienRefus($lb); }
    if ($x['p']['role'] === 'consultant') { http_response_code(403); return ['error' => vioT('photos', vioLangue($x['p'], $x['v'], $lb))]; }
    return suPhotoVisioDuMagasin((string) $x['v']['shop_id'], ['visite' => (int) $x['v']['id'], 'ref' => $b['ref'] ?? '', 'data' => $b['data'] ?? '', 'client_id' => $b['client_id'] ?? null]);
}

/** GET /visio/reunion/pdf?j= — le compte rendu, une fois envoyé. */
function ep_visio_reunion_pdf(): array
{
    $x = vioParJeton((string) ($_GET['j'] ?? ''));
    if ($x === null) { return vioLienRefus(); }
    if (empty($x['v']['cr_envoye_le'])) { http_response_code(404); return ['error' => vioT('pdf', vioLangue($x['p'], $x['v'], $_GET['l'] ?? null))]; }
    vioSortiePdf($x['v']);
}

/* --- le compte rendu, au bureau --------------------------------------------------------------------------- */

/** Les photos d'une demande envoyée par le formulaire (con_hdk_demande.photos) : leurs adresses. */
function vioPhotosDemandes(array $caseIds): array
{
    if ($caseIds === []) { return []; }
    $out = [];
    try {
        foreach (Db::rows('SELECT case_id, photos FROM con_hdk_demande WHERE case_id IN (' . implode(',', array_map('intval', $caseIds)) . ')') as $r) {
            $l = json_decode((string) ($r['photos'] ?? ''), true);
            $out[(int) $r['case_id']] = is_array($l) ? array_values(array_filter(array_map('strval', $l), static fn ($c) => str_starts_with($c, 'uploads/helpdesk/'))) : [];
        }
    } catch (Throwable $e) { /* pas de suivi : sans photos */ }
    return $out;
}

/** L'état du compte rendu d'une visio : la visite, les participants, les sujets et leur compte rendu, les actions. */
function vioCompteRendu(array $v, bool $lireHelpdesk = true): array
{
    $vid = (int) $v['id']; $shop = (string) $v['shop_id'];
    $S = vioSujets($vid, true);
    $D = $lireHelpdesk ? vioDemandesMagasin($shop) : null;
    $parId = []; foreach ($D ?? [] as $d) { $parId[$d['id']] = $d; }
    $PH = vioPhotosDemandes(array_map(static fn ($s) => (int) $s['case_id'], $S));
    $cons = array_map(static fn ($c) => ['id' => $c['id'], 'nom' => $c['nom']], viConsultants());
    $base = (string) ($v['prevu_le'] ?? date('Y-m-d'));
    $sujets = [];
    foreach ($S as $s) {
        $vue = vioSujetVue($s, $parId[(int) $s['case_id']] ?? null, null);
        $cr = vioCrNorme(json_decode((string) ($s['cr'] ?? ''), true) ?: [], $cons, $base);
        $sujets[] = $vue + ['photos' => $PH[(int) $s['case_id']] ?? [], 'cr' => $cr,
            'envoye' => ['reponse' => $s['reponse_envoyee'] !== null && $s['reponse_envoyee'] === $cr['reponse'] && $cr['reponse'] !== '', 'statut' => $s['statut_envoye'] !== null && $s['statut_envoye'] === $cr['statut']]];
    }
    $acts = array_map('vioActionVue', Db::rows('SELECT * FROM con_visite_action WHERE visite_id = ? AND client_id LIKE ? ORDER BY id', [$vid, 'vio-' . $vid . '-%']));
    return ['visite' => ['id' => $vid, 'shop' => $shop, 'court' => suCourt($shop), 'le' => $v['prevu_le'], 'jour' => vioJour((string) $v['prevu_le']), 'heure' => $v['debut_h'],
            'fin' => vioFin((string) $v['debut_h'], (int) $v['duree_min']), 'consultant' => $v['consultant_nom'] ?? '', 'consultantId' => (string) ($v['consultant_id'] ?? ''),
            'type' => function_exists('suTypeNom') ? suTypeNom((string) ($v['type_code'] ?? ''), 'fr') : '', 'lien' => $v['visio_lien'] ?? null,
            'statut' => $v['statut'], 'crEnvoyeLe' => $v['cr_envoye_le'] ?? null],
        'participants' => array_map('vioParticipantVue', vioParticipants($vid)), 'sujets' => $sujets, 'actions' => $acts,
        'consultants' => $cons, 'delais' => vioDelais(), 'statuts' => VIO_STATUTS_CR, 'pour' => VIO_POUR,
        'expediteur' => vioExpediteurAdresse(), 'courrielsActifs' => function_exists('hdcActif') && hdcActif(),
        'erreur' => $lireHelpdesk && $D === null ? 'Le helpdesk n’a pas pu être relu (' . (PanelApi::$lastError ?? 'pas de réponse') . ').' : null];
}

/** GET /visites/{id}/visio/compte-rendu */
function ep_visio_compte_rendu(string $id): array
{
    $v = vioVisite($id);
    if ($v === null) { http_response_code(404); return ['error' => 'visio inconnue']; }
    return vioCompteRendu($v);
}

/** PUT /visites/{id}/visio/compte-rendu {sujets: [{id, reponse, statut, actions: [...]}]} — le brouillon, gardé. */
function wr_visio_compte_rendu_put(string $id): array
{
    $v = vioVisite($id);
    if ($v === null) { http_response_code(404); return ['error' => 'visio inconnue']; }
    if (!empty($v['cr_envoye_le'])) { http_response_code(409); return ['error' => 'Le compte rendu est déjà envoyé.']; }
    $b = body();
    $cons = array_map(static fn ($c) => ['id' => $c['id'], 'nom' => $c['nom']], viConsultants());
    foreach (is_array($b['sujets'] ?? null) ? $b['sujets'] : [] as $s) {
        if (!is_array($s) || (int) ($s['id'] ?? 0) <= 0) { continue; }
        $cr = vioCrNorme($s, $cons, (string) $v['prevu_le']);
        Db::exec('UPDATE con_visio_sujet SET cr = ? WHERE visite_id = ? AND case_id = ?', [json_encode($cr, JSON_UNESCAPED_UNICODE), (int) $v['id'], (int) $s['id']]);
    }
    return ['ok' => true] + vioCompteRendu($v, false);
}

/**
 * POST /visites/{id}/visio/compte-rendu/envoyer — la fin de la visio : chaque réponse et chaque statut repartent dans le
 * helpdesk, chaque action entre dans le plan d'action du magasin (client_id `vio-<visite>-<clé>` : rejouée, la même
 * action), le PDF part à chaque participant. Rejouable : ce qui est parti ne repart pas ; un refus du helpdesk arrête là et
 * le dit (relancer reprend où il en était). Une fois tout parti : 409.
 */
function wr_visio_compte_rendu_envoyer(string $id): array
{
    $v = vioVisite($id);
    if ($v === null) { http_response_code(404); return ['error' => 'visio inconnue']; }
    if (!empty($v['cr_envoye_le'])) { http_response_code(409); return ['error' => 'Le compte rendu est déjà envoyé (' . $v['cr_envoye_le'] . ').']; }
    $b = body(); $qui = viQui($b) ?: 'Cockpit';
    $vid = (int) $v['id']; $shop = (string) $v['shop_id'];
    $cons = array_map(static fn ($c) => ['id' => $c['id'], 'nom' => $c['nom']], viConsultants());
    $S = vioSujets($vid, true);
    $aEcrire = false;
    foreach ($S as $s) { $cr = vioCrNorme(json_decode((string) ($s['cr'] ?? ''), true) ?: [], $cons, (string) $v['prevu_le']); if ($cr['reponse'] !== '' || $s['statut_envoye'] !== $cr['statut']) { $aEcrire = true; } }
    if ($aEcrire && !hdkAdmin()) { http_response_code(503); return ['error' => 'Le compte administrateur du cockpit (Paramètres › ERP) n’est pas configuré : rien n’est parti.']; }
    $now = date('Y-m-d H:i:s');
    $nouvelles = [];
    foreach ($S as $s) {
        $cid = (int) $s['case_id'];
        $cr = vioCrNorme(json_decode((string) ($s['cr'] ?? ''), true) ?: [], $cons, (string) $v['prevu_le']);
        if ($cr['reponse'] !== '' && $s['reponse_envoyee'] !== $cr['reponse']) {
            $r = hdkEnvoi('PATCH', '/cases/' . $cid . '/reply', ['admin_reply' => $cr['reponse']]);
            if (!$r['ok']) { return vioArret($r, 'la réponse au sujet ' . ($s['case_ref'] ?: $cid)); }
            Db::exec('UPDATE con_visio_sujet SET reponse_envoyee = ? WHERE id = ?', [$cr['reponse'], (int) $s['id']]);
        }
        if ($s['statut_envoye'] !== $cr['statut']) {
            $r = hdkEnvoi('PATCH', '/cases/' . $cid . '/status', ['status' => $cr['statut']]);
            if (!$r['ok']) { return vioArret($r, 'le statut du sujet ' . ($s['case_ref'] ?: $cid)); }
            Db::exec('UPDATE con_visio_sujet SET statut_envoye = ? WHERE id = ?', [$cr['statut'], (int) $s['id']]);
        }
        foreach ($cr['actions'] as $a) {
            $client = 'vio-' . $vid . '-' . $a['cle'];
            if (Db::row('SELECT id FROM con_visite_action WHERE client_id = ?', [$client]) !== null) { continue; }
            Db::exec('INSERT INTO con_visite_action (client_id, shop_id, visite_id, point_ref, titre, detail, priorite, assigne, echeance, statut, cree_par, cree_le, maj_le, pour, consultant_id, qui_nom)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$client, $shop, $vid, 'hdk-' . $cid, $a['titre'], ($s['case_ref'] !== '' ? 'Sujet ' . $s['case_ref'] . ' : ' : '') . mb_substr((string) $s['titre'], 0, 400), $a['priorite'], vioAssigne($a),
                 $a['echeance'], 'ouvert', $qui, $now, $now, $a['pour'], $a['pour'] === 'franchiseur' ? $a['qui'] : null, $a['quiNom']]);
            $pid = (int) Db::pdo()->lastInsertId();
            Db::exec('INSERT INTO con_visite_action_evt (plan_id, quand, qui, de_statut, vers_statut, commentaire) VALUES (?,?,?,?,?,?)', [$pid, $now, $qui, null, 'ouvert', 'décidé en visio']);
            $nouvelles[] = $a + ['id' => $pid];
        }
    }
    $fr = array_values(array_filter($nouvelles, static fn ($a) => $a['pour'] === 'franchise'));
    if ($fr !== []) {
        viNotifier($shop, 'Plan d’action — ' . suCourt($shop), count($fr) . ' action' . (count($fr) > 1 ? 's' : '') . ' de la visio : ' . $fr[0]['titre'], 'dashboard/?shop=' . rawurlencode($shop) . '&vue=actions', 'plan-' . $shop);
    }
    // Le compte rendu est fait : il ne se rouvre plus, même si un courriel ne part pas (il se renvoie d'ici : …/renvoyer).
    Db::exec('UPDATE con_visite SET cr_envoye_le = ?, cr_par = ? WHERE id = ?', [$now, mb_substr($qui, 0, 120), $vid]);
    $v = viVisiteParId((string) $vid);
    $c = vioEnvoyerCompteRendu($v);
    journalAdd($qui, 'Visite', null, 'Compte rendu de la visio de ' . suCourt($shop) . ' du ' . $v['prevu_le'] . ' : ' . count($nouvelles) . ' action(s) au plan, ' . $c['n'] . ' courriel(s)'
        . ($c['pdf'] ? '' : ', sans PDF'));
    return ['ok' => true, 'courriels' => $c, 'nouvelles' => count($nouvelles)] + vioCompteRendu($v, false);
}

/** Un refus du helpdesk pendant l'envoi : rien de plus ne part ; ce qui est parti l'est (relancer reprend). */
function vioArret(array $r, string $quoi): array
{
    $e = hdkEchecDemande($r);
    $e['error'] = 'Arrêté sur ' . $quoi . ' : ' . $e['error'] . ' Ce qui est déjà parti reste ; « Terminer et envoyer » reprend là.';
    return $e;
}

/** POST /visites/{id}/visio/compte-rendu/renvoyer — le courriel du compte rendu, à nouveau, à chaque participant. */
function wr_visio_compte_rendu_renvoyer(string $id): array
{
    $v = vioVisite($id);
    if ($v === null) { http_response_code(404); return ['error' => 'visio inconnue']; }
    if (empty($v['cr_envoye_le'])) { http_response_code(409); return ['error' => 'Le compte rendu n’est pas encore envoyé.']; }
    return ['ok' => true, 'courriels' => vioEnvoyerCompteRendu($v)];
}

/** Le courriel du compte rendu à chaque participant, avec le PDF. Rend {n, envoyes, refus, pdf}. */
function vioEnvoyerCompteRendu(array $v): array
{
    $P = vioParticipants((int) $v['id']);
    $pdf = vioPdf($v);
    if (!class_exists('Smtp') || !Smtp::configured()) { return ['n' => 0, 'envoyes' => [], 'refus' => [['a' => '', 'motif' => 'SMTP non configuré (Paramètres)']], 'pdf' => $pdf !== null]; }
    $A = array_map('vioActionVue', Db::rows('SELECT * FROM con_visite_action WHERE visite_id = ? AND statut NOT IN (\'propose\', \'interne\') ORDER BY FIELD(priorite, \'P0\', \'P1\', \'P2\'), id', [(int) $v['id']]));
    $court = suCourt((string) $v['shop_id']);
    $fichier = dmFichier('Compte-rendu-visio', $court, (string) $v['prevu_le']) . '.pdf';
    $ok = []; $refus = [];
    foreach ($P as $p) {
        $m = vioCourrielCompteRendu($v, $p, $A);
        $pieces = $pdf !== null ? [['nom' => $fichier, 'type' => 'application/pdf', 'contenu' => $pdf]] : [];
        try { $r = Smtp::envoyer((string) $p['email'], $m['sujet'], $m['html'], $pieces, vioExpediteur()); } catch (Throwable $e) { $r = false; Smtp::$lastError = $e->getMessage(); }
        if ($r) { $ok[] = (string) $p['email']; } else { $refus[] = ['a' => (string) $p['email'], 'motif' => Smtp::$lastError ?? 'envoi refusé']; }
    }
    return ['n' => count($ok), 'envoyes' => $ok, 'refus' => $refus, 'pdf' => $pdf !== null];
}

/** Le courriel du compte rendu : les actions du magasin écrites, celles du franchiseur comptées ; « Voir mon plan d'action ». */
function vioCourrielCompteRendu(array $v, array $p, array $A): array
{
    $court = suCourt((string) $v['shop_id']);
    $sujet = 'Compte rendu · visio ' . $court . ' du ' . date('d/m/Y', strtotime((string) $v['prevu_le']));
    $fr = array_values(array_filter($A, static fn ($a) => $a['pour'] === 'franchise'));
    $nb = count($A) - count($fr);
    $liste = $fr === [] ? docMailP('Aucune action n’est au magasin.')
        : '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:0 0 14px">'
          . implode('', array_map(static fn ($a) => '<tr><td style="padding:6px 12px 6px 0;border-bottom:1px solid ' . DOC_LINE . ';font-family:' . DOC_FONT . ';font-size:12px;color:' . DOC_MUTED . ';white-space:nowrap">'
            . vioE($a['numero']) . ' · ' . vioE($a['priorite']) . '</td><td style="padding:6px 0;border-bottom:1px solid ' . DOC_LINE . ';font-family:' . DOC_FONT . ';font-size:13px;color:' . DOC_INK . '">'
            . vioE($a['titre']) . '<br><span style="font-size:11px;color:' . DOC_MUTED . '">' . vioE($a['qui']) . ($a['echeance'] ? ' · avant le ' . vioE(date('d/m', strtotime((string) $a['echeance']))) : '') . '</span></td></tr>', $fr))
          . '</table>';
    $corps = docMailP('Bonjour ' . vioE($p['nom']) . ',')
        . docMailP('Voici le compte rendu de la visio du ' . vioE(vioJour((string) $v['prevu_le'])) . ' avec ' . vioE($court) . ', en PDF joint : les sujets, leur réponse et le plan d’action.')
        . docMailP('<b>Au magasin</b>') . $liste
        . ($nb > 0 ? docMailP($nb . ' action' . ($nb > 1 ? 's sont' : ' est') . ' au franchiseur : vous recevrez une confirmation quand ' . ($nb > 1 ? 'elles seront terminées' : 'elle sera terminée') . '.') : '')
        . docMailBouton('Voir mon plan d’action', vioLien((string) $p['jeton']));
    return ['sujet' => $sujet, 'html' => docMail(['sujet' => $sujet, 'service' => 'Helpdesk', 'titre' => 'Compte rendu de la visio', 'corps' => $corps,
        'pied' => docMailPied('Vous recevez ce courriel parce que vous avez participé à cette visio. Répondre à ce courriel écrit au helpdesk.')])];
}

/* --- le PDF ------------------------------------------------------------------------------------------- */

/** Le compte rendu en HTML, au gabarit des documents (version A, dmDoc). Avant l'envoi : le brouillon, actions sans numéro. */
function vioPdfHtml(array $v): string
{
    $cr = vioCompteRendu($v, false);
    $e = static fn ($x) => dmE($x);
    $dt = static fn ($d) => $d ? date('d/m/Y', strtotime((string) $d)) : '—';
    $envoye = !empty($v['cr_envoye_le']);
    $parts = implode('', array_map(static fn ($p) => '<div>' . dmE($p['nom']) . ' <span class="c-mut">· ' . dmE($p['roleNom']) . '</span></div>', $cr['participants']));
    $corps = '<table class="parties" cellpadding="0" cellspacing="0"><tr><td><div class="lab">Les participants</div>' . ($parts ?: '<div class="c-mut">—</div>') . '</td>'
        . '<td><div class="lab">La visio</div><div>' . $e(ucfirst($cr['visite']['jour'])) . ' · ' . $e($cr['visite']['heure'] . ' – ' . $cr['visite']['fin']) . '</div>'
        . '<div class="c-mut">' . $e($cr['visite']['consultant']) . '</div></td></tr></table>';
    $corps .= '<div class="lab">Les sujets</div><table class="t" cellpadding="0" cellspacing="0"><thead><tr><th style="width:16%">Réf.</th><th style="width:34%">Sujet</th><th>Réponse</th><th style="width:12%">Statut</th></tr></thead><tbody>';
    foreach ($cr['sujets'] as $s) {
        $corps .= '<tr><td>' . $e($s['ref']) . '</td><td>' . $e($s['titre']) . '<span class="sub">' . $e($s['domaineNom']) . ($s['arrive'] ? ' · arrivé à ' . $e($s['arrive']) . ($s['par'] ? ' · ' . $e($s['par']) : '') : '') . '</span></td>'
            . '<td>' . ($s['cr']['reponse'] !== '' ? nl2br($e($s['cr']['reponse'])) : '<span class="c-mut">—</span>') . '</td>'
            . '<td class="' . ($s['cr']['statut'] === 'RESOLVED' ? 'c-ok' : 'c-att') . '">' . $e(VIO_STATUTS_CR[$s['cr']['statut']]) . '</td></tr>';
    }
    if ($cr['sujets'] === []) { $corps .= '<tr><td colspan="4" class="c-mut">Aucun sujet.</td></tr>'; }
    $corps .= '</tbody></table>';
    // Le plan d'action : les actions écrites (envoyé) ou celles du brouillon (aperçu).
    $lignes = [];
    if ($envoye) {
        $refs = []; foreach ($cr['sujets'] as $s) { $refs[$s['id']] = $s['ref']; }
        foreach (Db::rows('SELECT * FROM con_visite_action WHERE visite_id = ? AND statut NOT IN (\'propose\', \'interne\') ORDER BY id', [(int) $v['id']]) as $a) {
            $x = vioActionVue($a);
            $lignes[] = [$x['numero'], $x['titre'], $x['pourNom'], $x['qui'], $x['priorite'], $dt($x['echeance']), $x['sujet'] !== null ? ($refs[$x['sujet']] ?? '') : '', $x['etat'] === 'fait'];
        }
    } else {
        foreach ($cr['sujets'] as $s) { foreach ($s['cr']['actions'] as $a) { $lignes[] = ['—', $a['titre'], VIO_POUR[$a['pour']], $a['quiNom'], $a['priorite'], $dt($a['echeance']), $s['ref'], false]; } }
    }
    $corps .= '<div class="lab" style="margin-top:18px">Le plan d’action</div><table class="t" cellpadding="0" cellspacing="0"><thead><tr><th style="width:4%"></th><th style="width:10%">N°</th><th>Action</th>'
        . '<th style="width:11%">Pour</th><th style="width:15%">Qui</th><th style="width:7%">Prio.</th><th style="width:11%">Échéance</th><th style="width:14%">Sujet</th></tr></thead><tbody>';
    foreach ($lignes as $l) {
        $corps .= '<tr><td>' . ($l[7] ? '<span class="c-ok">✓</span>' : '<span class="c-case"></span>') . '</td><td>' . $e($l[0]) . '</td><td>' . $e($l[1]) . '</td><td>' . $e($l[2]) . '</td><td>' . $e($l[3]) . '</td>'
            . '<td>' . $e($l[4]) . '</td><td>' . $e($l[5]) . '</td><td class="c-mut">' . $e($l[6]) . '</td></tr>';
    }
    if ($lignes === []) { $corps .= '<tr><td colspan="8" class="c-mut">Aucune action décidée.</td></tr>'; }
    $corps .= '</tbody></table>';
    $corps .= '<p class="note">Une action terminée se confirme par courriel de ' . $e(vioExpediteurAdresse()) . ' à chaque participant ; pour y joindre une preuve, transférez-la à cette adresse avec le numéro de l’action (PA-…) dans l’objet.</p>';
    return dmDoc(['lang' => 'fr', 'type' => 'Compte rendu de visio', 'refs' => $cr['visite']['court'] . ' · ' . $dt($v['prevu_le']) . ($envoye ? '' : ' · aperçu'),
        'titre' => 'Compte rendu de visio · ' . $cr['visite']['court'], 'corps' => $corps,
        'pied' => dmPied([], 'Compte rendu de visio · ' . $cr['visite']['court'], 'fr')]);
}

/** Le PDF du compte rendu (octets), ou null sans moteur PDF. */
function vioPdf(array $v): ?string
{
    if (!function_exists('rapPdfRendu')) { return null; }
    $court = suCourt((string) $v['shop_id']);
    try {
        return rapPdfRendu(vioPdfHtml($v), ['magasin' => '', 'rapport' => 'Compte rendu de visio', 'genere' => date('d/m/Y'), 'envoye' => '',
            'piedHtml' => dmPiedHtml(dmPied([], 'Compte rendu de visio · ' . $court, 'fr'), 'fr')]);
    } catch (Throwable $e) { error_log('visio : PDF du compte rendu : ' . $e->getMessage()); return null; }
}

/** Sort le PDF du compte rendu (dmSortie : la page imprimable sans moteur PDF). Puis exit. */
function vioSortiePdf(array $v): never
{
    $court = suCourt((string) $v['shop_id']);
    dmSortie(vioPdfHtml($v), dmFichier('Compte-rendu-visio', $court, (string) $v['prevu_le']), dmPied([], 'Compte rendu de visio · ' . $court, 'fr'), 'fr');
    exit;
}

/** GET /visites/{id}/visio/compte-rendu/pdf — l'aperçu (le brouillon) ou le compte rendu envoyé. */
function ep_visio_compte_rendu_pdf(string $id): array
{
    $v = vioVisite($id);
    if ($v === null) { http_response_code(404); return ['error' => 'visio inconnue']; }
    vioSortiePdf($v);
}

/* --- terminer une action : la preuve, puis la confirmation ------------------------------------------------- */

function vioExpediteurAdresse(): string
{
    $a = function_exists('erpCle') ? vioEmail(erpCle('helpdesk_courriel')) : null;
    return $a ?? VIO_EXPEDITEUR;
}

function vioExpediteur(): string { return 'L’Atelier By · Helpdesk <' . vioExpediteurAdresse() . '>'; }

/**
 * POST /plans/{id}/terminer {capture?: data-URL, courriel?: id, qui} — « Terminer l'action » au cockpit : une preuve
 * obligatoire, la capture d'écran (gardée comme photo de l'action, genre « preuve ») ou un courriel reçu à helpdesk@ (pas
 * déjà rattaché à une autre action). L'action passe « fermée » ; la confirmation part aux participants.
 */
function wr_plans_terminer(string $id): array
{
    vioTables();
    $p = viPlanParId($id);
    if ($p === null) { http_response_code(404); return ['error' => 'action inconnue']; }
    if (in_array($p['statut'], ['ferme', 'propose', 'interne'], true)) { http_response_code(409); return ['error' => 'Cette action ne se termine pas (' . $p['statut'] . ').']; }
    $b = body(); $qui = viQui($b) ?: 'Cockpit';
    $photoId = null; $courrielId = null;
    if (!empty($b['capture'])) {
        $r = viPhotoEnregistrer(['client_id' => mb_substr((string) ($b['client_id'] ?? ''), 0, 40) ?: null, 'shop' => (string) $p['shop_id'], 'plan_id' => (int) $p['id'],
            'ref' => $p['point_ref'], 'genre' => 'preuve', 'data' => (string) $b['capture'], 'par' => 'consultant']);
        if (empty($r['ok'])) { return $r; }
        $photoId = (int) $r['photo']['id'];
    } elseif ((int) ($b['courriel'] ?? 0) > 0) {
        if (function_exists('hdcTables')) { hdcTables(); }
        try { $c = Db::row('SELECT * FROM con_hdk_courriel WHERE id = ?', [(int) $b['courriel']]); } catch (Throwable $e) { $c = null; }
        if ($c === null) { http_response_code(404); return ['error' => 'courriel inconnu']; }
        if ($c['pa_id'] !== null && (int) $c['pa_id'] !== (int) $p['id']) { http_response_code(409); return ['error' => 'Ce courriel prouve déjà l’action ' . vioNumero((int) $c['pa_id']) . '.']; }
        $courrielId = (int) $c['id'];
        Db::exec('UPDATE con_hdk_courriel SET pa_id = ? WHERE id = ?', [(int) $p['id'], $courrielId]);
    } else {
        http_response_code(422);
        return ['error' => 'Une preuve est demandée : une capture d’écran ou un courriel reçu à ' . vioExpediteurAdresse() . '.'];
    }
    $now = date('Y-m-d H:i:s');
    Db::exec('UPDATE con_visite_action SET statut = \'ferme\', ferme_le = ?, maj_le = ?, photo_id = COALESCE(?, photo_id), preuve_courriel_id = ?, preuve_le = ?, preuve_par = ? WHERE id = ?',
        [$now, $now, $photoId, $courrielId, $now, mb_substr($qui, 0, 120), (int) $p['id']]);
    Db::exec('INSERT INTO con_visite_action_evt (plan_id, quand, qui, de_statut, vers_statut, commentaire, photo_id) VALUES (?,?,?,?,?,?,?)',
        [(int) $p['id'], $now, $qui, $p['statut'], 'ferme', $courrielId !== null ? 'terminée · preuve : courriel reçu' : 'terminée · preuve : capture d’écran', $photoId]);
    $p2 = Db::row('SELECT * FROM con_visite_action WHERE id = ?', [(int) $p['id']]);
    $conf = vioConfirmer($p2);
    journalAdd($qui, 'Plan d’action', null, suCourt((string) $p['shop_id']) . ' : « ' . $p['titre'] . ' » ' . $p['statut'] . ' → ferme (' . vioNumero((int) $p['id']) . ', avec preuve)');
    return ['ok' => true, 'plan' => viPlanLigne($p2), 'action' => vioActionVue($p2), 'confirmation' => $conf];
}

/**
 * La confirmation d'une action terminée, de helpdesk@ (Répondre revient au helpdesk), à chaque participant de sa visio ;
 * une action sans participants : au franchisé et au consultant de la visite. Une fois (confirme_le). La capture jointe ;
 * un courriel de preuve, cité. Rend {envoye, n, a, motif}.
 */
function vioConfirmer(array $p): array
{
    vioTables();
    if (!empty($p['confirme_le'])) { return ['envoye' => false, 'n' => 0, 'motif' => 'déjà confirmée le ' . $p['confirme_le']]; }
    $vid = (int) ($p['visite_id'] ?? 0);
    $v = $vid > 0 ? viVisiteParId((string) $vid) : null;
    $dest = [];
    foreach ($vid > 0 ? vioParticipants($vid) : [] as $x) { $dest[(string) $x['email']] = (string) $x['nom']; }
    if ($dest === []) {
        $shop = (string) $p['shop_id'];
        if (($e = vioEmail(suAdresse($shop)['email'] ?? '')) !== null) { $dest[$e] = 'Franchisé · ' . suCourt($shop); }
        if ($v !== null && ($e = vioEmail(suPersonneEmail((string) $v['consultant_id']))) !== null) { $dest[$e] = (string) $v['consultant_nom']; }
    }
    if ($dest === []) { return ['envoye' => false, 'n' => 0, 'motif' => 'personne à prévenir (aucune adresse)']; }
    if (!class_exists('Smtp') || !Smtp::configured()) { return ['envoye' => false, 'n' => 0, 'motif' => 'SMTP non configuré (Paramètres)']; }
    $a = vioActionVue($p);
    $pieces = []; $preuve = 'aucune';
    if (!empty($p['preuve_courriel_id'])) {
        $c = Db::row('SELECT * FROM con_hdk_courriel WHERE id = ?', [(int) $p['preuve_courriel_id']]);
        $preuve = $c !== null ? 'le courriel de ' . ($c['de_nom'] ?: $c['de']) . ' du ' . date('d/m/Y', strtotime((string) $c['recu_le'])) . ', « ' . $c['sujet'] . ' »' : 'un courriel reçu';
    } elseif (!empty($p['photo_id'])) {
        $ph = Db::row('SELECT * FROM con_visite_photo WHERE id = ?', [(int) $p['photo_id']]);
        $abs = $ph !== null ? __DIR__ . '/../../public/' . $ph['chemin'] : '';
        if ($ph !== null && is_file($abs) && filesize($abs) <= 4 * 1024 * 1024) {
            $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
            $pieces[] = ['nom' => vioNumero((int) $p['id']) . '-preuve.' . $ext, 'type' => ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$ext] ?? 'application/octet-stream', 'contenu' => (string) file_get_contents($abs)];
            $preuve = ($ph['genre'] === 'correction' ? 'la photo du magasin' : 'la capture d’écran') . ', jointe';
        }
    }
    $reste = $vid > 0 ? array_map('vioActionVue', Db::rows('SELECT * FROM con_visite_action WHERE visite_id = ? AND id <> ? AND statut NOT IN (\'propose\', \'interne\', \'valide\', \'ferme\') ORDER BY FIELD(priorite, \'P0\', \'P1\', \'P2\'), id', [$vid, (int) $p['id']])) : [];
    $court = suCourt((string) $p['shop_id']);
    $sujet = $a['numero'] . ' terminée · ' . $a['titre'];
    $quand = date('d/m/Y à H:i', strtotime((string) ($p['ferme_le'] ?? $p['maj_le'])));
    $ligne = static fn (string $k, string $val) => '<tr><td style="padding:4px 14px 4px 0;font-family:' . DOC_FONT . ';font-size:12px;color:' . DOC_MUTED . ';white-space:nowrap;vertical-align:top">' . vioE($k) . '</td><td style="padding:4px 0;font-family:' . DOC_FONT . ';font-size:13px;color:' . DOC_INK . '">' . $val . '</td></tr>';
    $corps = docMailP('L’action <b>' . vioE($a['numero']) . '</b> de ' . vioE($court) . ' est terminée.')
        . '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 14px">'
        . $ligne('Action', vioE($a['titre'])) . $ligne('Pour', vioE($a['pourNom'] . ' · ' . $a['qui'])) . $ligne('Terminée', vioE($quand . ($p['preuve_par'] ? ' par ' . $p['preuve_par'] : '')))
        . $ligne('Échéance', vioE($a['echeance'] ? date('d/m/Y', strtotime((string) $a['echeance'])) : '—')) . $ligne('Preuve', vioE($preuve)) . '</table>'
        . ($reste !== [] ? docMailP('Reste ouvert : ' . implode(' ; ', array_map(static fn ($r) => vioE($r['numero'] . ' ' . $r['titre']), array_slice($reste, 0, 8))) . (count($reste) > 8 ? ' …' : '') . '.') : docMailP('Toutes les actions de cette visio sont terminées.'));
    $html = docMail(['sujet' => $sujet, 'service' => 'Helpdesk', 'titre' => 'Action terminée', 'corps' => $corps,
        'pied' => docMailPied('Vous recevez ce courriel parce que vous avez participé à la visio où cette action a été décidée. Répondre à ce courriel écrit au helpdesk.')]);
    $ok = []; $motif = null;
    foreach ($dest as $e => $nom) {
        try { $r = Smtp::envoyer($e, $sujet, $html, $pieces, vioExpediteur()); } catch (Throwable $ex) { $r = false; Smtp::$lastError = $ex->getMessage(); }
        if ($r) { $ok[] = $e; } else { $motif = Smtp::$lastError ?? 'envoi refusé'; }
    }
    if ($ok !== []) { Db::exec('UPDATE con_visite_action SET confirme_le = ? WHERE id = ?', [date('Y-m-d H:i:s'), (int) $p['id']]); }
    return ['envoye' => $ok !== [], 'n' => count($ok), 'a' => implode(', ', $ok), 'motif' => $ok === [] ? $motif : null];
}

/**
 * Une action d'une visio validée ou fermée par le circuit habituel du plan (la photo du franchisé validée, wr_plans_put) :
 * sa preuve est la photo de correction ; la confirmation part de la même façon. Rien pour une action qui n'est pas de visio.
 */
function vioApresTransition(array $p, string $vers): void
{
    if (!in_array($vers, ['valide', 'ferme'], true) || !str_starts_with((string) ($p['client_id'] ?? ''), 'vio-')) { return; }
    try {
        vioTables();
        $x = Db::row('SELECT * FROM con_visite_action WHERE id = ?', [(int) $p['id']]);
        if ($x !== null && empty($x['confirme_le'])) { vioConfirmer($x); }
    } catch (Throwable $e) { error_log('visio : confirmation de ' . vioNumero((int) $p['id']) . ' : ' . $e->getMessage()); }
}

/** Une action du franchiseur ne se corrige pas par le magasin (pas de photo du franchisé : il la lit). */
function vioActionDuFranchiseur(array $p): bool
{
    return ($p['pour'] ?? null) === 'franchiseur';
}

/* --- les routes du cockpit (siège) ---------------------------------------------------------------------- */

function vioRoute(string $method, string $path): ?array
{
    if ($method === 'GET' && $path === '/visio/preparer') { return ep_visio_preparer(); }
    if ($method === 'POST' && $path === '/visio/sujet') { return wr_visio_sujet(); }
    if (preg_match('#^/visites/([\w-]{1,40})/visio$#', $path, $m) && $method === 'PUT') { return wr_visio_put($m[1]); }
    if (preg_match('#^/visites/([\w-]{1,40})/visio/compte-rendu(/pdf|/envoyer|/renvoyer)?$#', $path, $m)) {
        $suite = $m[2] ?? '';
        if ($method === 'GET' && $suite === '') { return ep_visio_compte_rendu($m[1]); }
        if ($method === 'PUT' && $suite === '') { return wr_visio_compte_rendu_put($m[1]); }
        if ($method === 'GET' && $suite === '/pdf') { return ep_visio_compte_rendu_pdf($m[1]); }
        if ($method === 'POST' && $suite === '/envoyer') { return wr_visio_compte_rendu_envoyer($m[1]); }
        if ($method === 'POST' && $suite === '/renvoyer') { return wr_visio_compte_rendu_renvoyer($m[1]); }
    }
    if ($method === 'POST' && preg_match('#^/plans/([\w-]{1,40})/terminer$#', $path, $m)) { return wr_plans_terminer($m[1]); }
    return null;
}
