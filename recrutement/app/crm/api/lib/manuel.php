<?php
declare(strict_types=1);

/**
 * Manuel opératoire (client, 4 nov. 2026 : « rajouter dans le CRM le module Manuel
 * opératoire qui reprend les SOP opérationnelles, intégré dans le rail, avec édition ;
 * l'output sera sur une application tablette ; renvoyer du manuel vers les formations
 * et le guide de formation » ; trois maquettes, « combine les 3, édition dans le CRM »).
 *
 * - Les procédures (SOP) s'écrivent DANS LE CRM : brouillon → « Publier » (version
 *   v1, v2…). La tablette ne lit QUE la version publiée (un instantané figé, colonne
 *   `publie`) : corriger un brouillon ne change rien au magasin avant la publication.
 * - Rangement : quatre parties (Pré-ouverture · Ouverture · Opérationnel · Formation
 *   continue) → chapitres → procédures ; et pour la journée du magasin, des postes
 *   (Vente, Production, Traiteur, Responsable) et un moment (avant l'ouverture,
 *   service, après chaque rush, fermeture, chaque semaine, au besoin).
 * - Une procédure = des étapes (titre, consigne, point critique, durée, photo, vidéo,
 *   formation liée à l'étape) + des formations liées à toute la procédure. Les
 *   formations (FO-01…FO-53) et leur paragraphe du manuel (« MO §7.5 ») sont lus au
 *   Cockpit (consultant_BO, `/formation/v25`) ; le guide de formation est la fiche du
 *   Cockpit (`/formation/#/manuel/formation/FO-xx`).
 * - Tablette : une app (`/manuel/`), un code PIN par MAGASIN (comme l'app du
 *   countdown), « Ma journée » du poste choisi, le classeur, le pas à pas, la
 *   signature de fin. Routes publiques `/mo/*` (jeton de l'appareil).
 * - Reprise des procédures du panel TF Buddy (7 en production) en brouillon, par le
 *   Cockpit (`/formation/referentiel`, `/formation/procedure?id=`), à la demande.
 */

const MO_PARTIES = ['preouverture' => 'Pré-ouverture', 'ouverture' => 'Ouverture', 'operationnel' => 'Opérationnel', 'formation' => 'Formation continue'];
const MO_POSTES = ['vente' => 'Vente', 'production' => 'Production', 'traiteur' => 'Traiteur', 'responsable' => 'Responsable'];
const MO_MOMENTS = ['avant' => 'Avant l’ouverture', 'service' => 'Pendant le service', 'rush' => 'Après chaque rush', 'fermeture' => 'Fermeture', 'semaine' => 'Chaque semaine', 'besoin' => 'Au besoin'];
const MO_MAX_MEDIA = 3 * 1024 * 1024;
const MO_MAX_ETAPES = 40;

/** Chapitres de départ, tirés du référentiel v25 (domaines D1–D8 et leurs formations). */
const MO_CHAPITRES_2026_11 = [
    ['preouverture', 'Identité & culture', 'Notre histoire, mission et vision, valeurs, culture d’entreprise.', ['FO-31', 'FO-06']],
    ['preouverture', 'Préparer l’ouverture', 'Modèle de franchise, étude de marché, bouclage financier, lecture du manuel, outils, stage immersif.', ['FO-32', 'FO-33', 'FO-34', 'FO-35', 'FO-36', 'FO-37']],
    ['preouverture', 'Image & design', 'Identité visuelle, aménagement et design, packaging et print.', ['FO-04', 'FO-20', 'FO-43']],
    ['ouverture', 'Lancement du magasin', 'Stratégie d’ouverture J-90 → J, vitrine, plannings, casse et invendus.', ['FO-38', 'FO-20', 'FO-24', 'FO-27']],
    ['operationnel', 'Ouverture & fermeture', 'Routines AC-01, AC-02, AC-03 : équipements, HACCP, vitrine, propreté, sécurisation.', ['FO-01', 'FO-02']],
    ['operationnel', 'Expérience client', 'Promesse client, accueil et service, fidélisation, réclamations.', ['FO-01', 'FO-04', 'FO-13', 'FO-18', 'FO-19']],
    ['operationnel', 'Production & cuissons', 'Pain, pâtisserie, viennoiserie, cuisson, traiteur : recettes et fiches techniques.', ['FO-03', 'FO-07', 'FO-08', 'FO-09', 'FO-10', 'FO-12']],
    ['operationnel', 'Stocks & approvisionnement', 'Inventaire, réception ProdAtelier, casse, valorisation.', ['FO-25', 'FO-26', 'FO-27']],
    ['operationnel', 'Hygiène & conformité', 'HACCP, contrôle qualité, allergènes, sécurité, gestion de crise.', ['FO-02', 'FO-16', 'FO-44']],
    ['operationnel', 'Caisse & gestion', 'Caisse et paiements, pilotage de l’activité, obligations du franchisé.', ['FO-14', 'FO-05']],
    ['operationnel', 'Communication & digital', 'Communication locale, réseaux sociaux, click & collect, webshop, livraison.', ['FO-43', 'FO-45', 'FO-46', 'FO-47']],
    ['formation', 'Ressources humaines', 'Recrutement, intégration, formation, management et évaluation.', ['FO-29', 'FO-30', 'FO-06']],
    ['formation', 'Formation continue', 'Master class, veille, gestion financière avancée, multi-boutique, animation commerciale.', ['FO-39', 'FO-40', 'FO-41', 'FO-42', 'FO-45']],
];

/**
 * Trois routines du référentiel posées EN BROUILLON (rien ne part sur les tablettes
 * avant « Publier ») : AC-01 « équipements, HACCP matinale, vitrine, propreté,
 * briefing 5 min », AC-02 « inventaire, comptage caisse, nettoyage deep,
 * sécurisation », AC-03 « sécurisation finale ». À relire et compléter.
 */
const MO_PROCEDURES_2026_11 = [
    ['AC-01', 'Ouverture du magasin', 'Ouverture & fermeture', 'avant', '06:30', 25, ['vente', 'responsable'], 'Le vendeur d’ouverture',
        'Un magasin prêt, propre et sûr à l’heure d’ouverture : équipements en marche, températures relevées, vitrine en place, équipe briefée.',
        [['Équipements', 'Désactiver l’alarme, allumer l’éclairage puis les équipements dans l’ordre : fours, vitrines froides, machine à café.', '', 3, ''],
         ['Températures', 'Relever la température de chaque frigo et vitrine froide sur la fiche HACCP du matin.', 'Au-dessus de 4 °C : retirer les produits et prévenir le responsable.', 3, 'FO-02'],
         ['Vitrine', 'Mettre en place la vitrine selon le plan du jour : FIFO, étiquettes prix et allergènes.', '', 6, 'FO-20'],
         ['Recuisson', 'Recuire les viennoiseries du matin selon la fiche technique (procédure Recuisson).', '', 8, ''],
         ['Propreté', 'Contrôler la propreté du magasin : 0 trace, 0 poussière, 0 odeur.', '', 2, ''],
         ['Caisse', 'Ouvrir la caisse et compter le fond de caisse.', 'Écart constaté : le noter avant la première vente.', 2, 'FO-14'],
         ['Briefing', 'Briefing de 5 minutes avec l’équipe : objectif du jour, produit à mettre en avant.', '', 5, 'FO-01']],
        ['FO-01']],
    ['AC-02', 'Fermeture du magasin', 'Ouverture & fermeture', 'fermeture', '18:30', 30, ['vente', 'responsable'], 'Le vendeur de fermeture',
        'Un magasin fermé proprement : invendus comptés, caisse clôturée, nettoyage approfondi, prêt pour l’ouverture du lendemain.',
        [['Invendus', 'Compter et enregistrer les invendus et la casse du jour.', '', 6, 'FO-27'],
         ['Caisse', 'Clôturer la caisse : comptage, ticket de clôture, écart noté.', 'Écart de plus de 0,5 % : prévenir le responsable.', 8, 'FO-14'],
         ['Nettoyage', 'Nettoyage approfondi : vitrines, comptoirs, sols, zones de production.', '', 12, 'FO-02'],
         ['Sécurisation', 'Éteindre les équipements qui doivent l’être, vérifier les frigos, fermer et activer l’alarme.', '', 4, '']],
        ['FO-01', 'FO-02']],
    ['AC-03', 'Sécurisation finale', 'Ouverture & fermeture', 'fermeture', '19:00', 5, ['responsable'], 'Le responsable',
        'Le dernier contrôle avant de quitter le magasin.',
        [['Contrôle', 'Faire le tour : portes, fenêtres, équipements, frigos fermés et en marche.', '', 3, ''],
         ['Alarme', 'Activer l’alarme et fermer à clé.', '', 2, '']],
        []],
];

/* ---------------------------------------------------------------- schéma */

function mo_schema(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    if (setting('mo_schema_v') === '1') return;
    $pdo = db();
    $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_mo_chapitres (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, partie VARCHAR(16) NOT NULL DEFAULT 'operationnel',
        nom VARCHAR(160) NOT NULL, description TEXT NULL, formations TEXT NULL, position INT NOT NULL DEFAULT 0,
        maj_le DATETIME NULL) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_mo_procedures (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(20) NOT NULL, titre VARCHAR(190) NOT NULL DEFAULT '',
        partie VARCHAR(16) NOT NULL DEFAULT 'operationnel', chapitre_id INT UNSIGNED NULL,
        objectif TEXT NULL, qui VARCHAR(190) NOT NULL DEFAULT '', postes VARCHAR(120) NOT NULL DEFAULT '',
        moment VARCHAR(16) NOT NULL DEFAULT '', heure VARCHAR(5) NOT NULL DEFAULT '', duree INT NULL,
        signe_par VARCHAR(160) NOT NULL DEFAULT '', etapes MEDIUMTEXT NULL, formations TEXT NULL,
        competence VARCHAR(160) NOT NULL DEFAULT '', position INT NOT NULL DEFAULT 0,
        version INT NOT NULL DEFAULT 0, publie MEDIUMTEXT NULL, publie_le DATETIME NULL, publie_par VARCHAR(160) NULL,
        source VARCHAR(40) NOT NULL DEFAULT 'crm', cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        maj_le DATETIME NULL, maj_par VARCHAR(160) NULL,
        UNIQUE KEY u_code (code), KEY k_chap (chapitre_id)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_mo_medias (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, procedure_id INT UNSIGNED NOT NULL, nom VARCHAR(190) NOT NULL DEFAULT '',
        mime VARCHAR(40) NOT NULL, taille INT NOT NULL DEFAULT 0, data MEDIUMBLOB NOT NULL,
        cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, cree_par VARCHAR(160) NULL, KEY k_proc (procedure_id)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_mo_magasins (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(120) NOT NULL, store_id INT NULL,
        pin CHAR(6) NULL, pin_le DATETIME NULL, archive TINYINT(1) NOT NULL DEFAULT 0,
        cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, cree_par VARCHAR(160) NULL, UNIQUE KEY u_pin (pin)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_mo_acces (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, magasin_id INT UNSIGNED NOT NULL, appareil VARCHAR(190) NULL,
        token_hash CHAR(64) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, last_seen DATETIME NULL,
        revoque TINYINT(1) NOT NULL DEFAULT 0, UNIQUE KEY u_token (token_hash), KEY k_mag (magasin_id)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_mo_pin_essais (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ip_hash CHAR(64) NOT NULL, ok TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY k_ip (ip_hash, created_at), KEY k_at (created_at)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_mo_execs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, magasin_id INT UNSIGNED NOT NULL, procedure_id INT UNSIGNED NOT NULL,
        version INT NOT NULL DEFAULT 0, poste VARCHAR(16) NOT NULL DEFAULT '', jour DATE NOT NULL,
        debut DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, fin DATETIME NULL, etape INT NOT NULL DEFAULT 0,
        signe VARCHAR(120) NOT NULL DEFAULT '', statut VARCHAR(8) NOT NULL DEFAULT 'encours',
        KEY k_jour (magasin_id, jour), KEY k_proc (procedure_id, jour)) $t");
    setting_put('mo_schema_v', '1');
}

/** Les chapitres et les trois routines de départ : posés UNE fois (drapeau), jamais par-dessus. */
function mo_semer(): void
{
    if (setting('mo_seed_2026_11') === '1') return;
    $pdo = db();
    if ((int) $pdo->query('SELECT COUNT(*) FROM crm_mo_chapitres')->fetchColumn() === 0) {
        $ins = $pdo->prepare('INSERT INTO crm_mo_chapitres (partie, nom, description, formations, position, maj_le) VALUES (?,?,?,?,?, NOW())');
        foreach (MO_CHAPITRES_2026_11 as $i => [$partie, $nom, $desc, $fo]) $ins->execute([$partie, $nom, $desc, json_encode($fo), $i]);
    }
    $chap = $pdo->query('SELECT nom, id FROM crm_mo_chapitres')->fetchAll(PDO::FETCH_KEY_PAIR);
    $ins = $pdo->prepare('INSERT IGNORE INTO crm_mo_procedures (code, titre, partie, chapitre_id, objectif, qui, postes, moment, heure, duree, signe_par, etapes, formations, source, maj_le, maj_par)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?, NOW(), ?)');
    foreach (MO_PROCEDURES_2026_11 as [$code, $titre, $chapNom, $moment, $heure, $duree, $postes, $signe, $obj, $etapes, $fo]) {
        $et = array_map(fn ($e) => ['titre' => $e[0], 't' => $e[1], 'crit' => $e[2], 'duree' => $e[3], 'fo' => $e[4], 'media' => null, 'video' => ''], $etapes);
        $ins->execute([$code, $titre, 'operationnel', $chap[$chapNom] ?? null, $obj, $signe, implode(',', $postes), $moment, $heure, $duree, $signe,
            json_encode($et, JSON_UNESCAPED_UNICODE), json_encode($fo), 'referentiel', 'Manuel (départ)']);
    }
    setting_put('mo_seed_2026_11', '1');
}

/* ---------------------------------------------------------------- lecture */

function mo_json(?string $s): array { $d = $s ? json_decode($s, true) : null; return is_array($d) ? $d : []; }
function mo_auj(): string { return (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d'); }
function mo_txt($v, int $max): string { return mb_substr(trim((string) $v), 0, $max); }
function mo_code_fo($v): string { $s = strtoupper(trim((string) $v)); return preg_match('/^FO-\d{1,3}$/', $s) ? $s : ''; }

/** Une étape propre : texte borné, durée entière, formation « FO-n », média = id, vidéo https. */
function mo_etape_propre($e): ?array
{
    if (!is_array($e)) return null;
    $video = trim((string) ($e['video'] ?? ''));
    if ($video !== '' && !preg_match('#^https://[^\s]{4,490}$#', $video)) $video = '';
    $d = $e['duree'] ?? null;
    $out = [
        'titre' => mo_txt($e['titre'] ?? '', 80), 't' => mo_txt($e['t'] ?? '', 2000), 'crit' => mo_txt($e['crit'] ?? '', 500),
        'duree' => is_numeric($d) && (int) $d > 0 ? min(600, (int) $d) : null, 'fo' => mo_code_fo($e['fo'] ?? ''),
        'media' => isset($e['media']) && is_numeric($e['media']) && (int) $e['media'] > 0 ? (int) $e['media'] : null, 'video' => $video,
    ];
    return ($out['t'] === '' && $out['titre'] === '' && !$out['media']) ? null : $out;
}

function mo_postes_propres($v): array
{
    $l = is_array($v) ? $v : explode(',', (string) $v);
    return array_values(array_unique(array_filter(array_map(fn ($p) => trim((string) $p), $l), fn ($p) => isset(MO_POSTES[$p]))));
}

/** Ce que la tablette lit : la procédure figée au moment de « Publier ». */
function mo_instantane(array $r, array $chapitres): array
{
    return [
        'code' => (string) $r['code'], 'titre' => (string) $r['titre'], 'partie' => (string) $r['partie'],
        'chapitreId' => $r['chapitre_id'] !== null ? (int) $r['chapitre_id'] : null,
        'chapitre' => (string) ($chapitres[(int) ($r['chapitre_id'] ?? 0)] ?? ''),
        'objectif' => (string) ($r['objectif'] ?? ''), 'qui' => (string) $r['qui'], 'postes' => mo_postes_propres($r['postes']),
        'moment' => (string) $r['moment'], 'heure' => (string) $r['heure'], 'duree' => $r['duree'] !== null ? (int) $r['duree'] : null,
        'signePar' => (string) $r['signe_par'], 'etapes' => array_values(array_filter(array_map('mo_etape_propre', mo_json($r['etapes'])))),
        'formations' => array_values(array_filter(array_map('mo_code_fo', mo_json($r['formations'])))), 'competence' => (string) $r['competence'],
    ];
}

function mo_noms_chapitres(): array
{
    return db()->query('SELECT id, nom FROM crm_mo_chapitres')->fetchAll(PDO::FETCH_KEY_PAIR);
}

function mo_proc_out(array $r, array $chapitres): array
{
    $brouillon = mo_instantane($r, $chapitres);
    $pub = $r['publie'] ? mo_json($r['publie']) : null;
    $comparer = static function (?array $a): string {
        if (!$a) return '';
        unset($a['chapitre'], $a['version'], $a['publieLe']);
        return json_encode($a, JSON_UNESCAPED_UNICODE);
    };
    return $brouillon + [
        'id' => (int) $r['id'], 'version' => (int) $r['version'], 'publie' => $pub !== null,
        'modifie' => $pub !== null && $comparer($brouillon) !== $comparer($pub),
        'publieLe' => $r['publie_le'], 'publiePar' => (string) ($r['publie_par'] ?? ''), 'source' => (string) $r['source'],
        'majLe' => $r['maj_le'], 'majPar' => (string) ($r['maj_par'] ?? ''), 'position' => (int) $r['position'],
    ];
}

/** Les formations FO du Cockpit (référentiel v25) : nom, paragraphe du manuel, fréquence, qui forme (le rôle, jamais un nom). */
function mo_formations(?string &$err = null): array
{
    require_once __DIR__ . '/newsletters.php';
    $err = null;
    $d = null;
    try { $d = nl_cockpit_get('/formation/v25', $err, false, 20); } catch (Throwable $e) { $err = $e->getMessage(); }
    $out = [];
    foreach ((array) ($d['formations'] ?? []) as $f) {
        $code = mo_code_fo($f['code'] ?? '');
        if ($code === '') continue;
        $role = static fn ($s) => trim(preg_replace('/\s*\([^)]*\)/', '', (string) $s));
        $mo = (string) ($f['procedure'] ?? '');
        $out[$code] = [
            'code' => $code, 'nom' => (string) ($f['nom'] ?? $code),
            'mo' => preg_match('/MO\s*§\s*[\d.x]+/u', $mo, $m) ? str_replace(' ', '', $m[0]) : '',
            'frequence' => (string) ($f['frequence'] ?? ''), 'qui' => $role($f['controleur'] ?? ''), 'par' => $role($f['executant'] ?? ''),
        ];
    }
    return $out;
}

/** Le guide de formation (fiche du Cockpit) : son adresse de base. */
function mo_guide_base(): string
{
    require_once __DIR__ . '/newsletters.php';
    $b = nl_cockpit_base();
    return preg_replace('#/api/cockpit/?$#', '', rtrim($b, '/')) . '/formation/';
}

/**
 * La tablette du magasin a DÉMÉNAGÉ dans le Cockpit (lot 5 de la fusion « Manuel du réseau », 6 nov. 2026) : une
 * seule tablette par magasin, ouverte par le PIN du MAGASIN (le même : les magasins du CRM y sont repris avec leur
 * PIN), puis le PIN de l'employé. Son adresse : le module Formation du Cockpit + sop/tablette.html.
 */
function mo_tablette_cockpit(): string
{
    return mo_guide_base() . 'sop/tablette.html';
}

/**
 * GET /mo/demenage (publique) — où aller. Un appareil qui a encore sa session du CRM (jeton ou cookie) connaît son
 * magasin : le lien pré-choisit sa boutique (?shop=). Rien n'est ouvert ni écrit ici.
 */
function mo_demenage(): array
{
    $url = mo_tablette_cockpit();
    $nom = null;
    $shop = null;
    $tok = trim((string) ($_SERVER['HTTP_X_APP_TOKEN'] ?? '')) ?: trim((string) ($_COOKIE['mo_app'] ?? ''));
    if ($tok !== '' && strlen($tok) <= 200) {
        $st = db()->prepare('SELECT m.nom, m.store_id FROM crm_mo_acces a JOIN crm_mo_magasins m ON m.id = a.magasin_id
            WHERE a.token_hash = ? AND a.revoque = 0 AND m.archive = 0 LIMIT 1');
        $st->execute([mo_hash($tok)]);
        if ($r = $st->fetch()) { $nom = (string) $r['nom']; $shop = $r['store_id'] !== null ? (int) $r['store_id'] : null; }
    }
    return ['tablette' => $url, 'lien' => $url . ($shop !== null ? '?shop=' . $shop : ''), 'magasin' => $nom];
}

/* ---------------------------------------------------------------- Manuel du réseau (lu dans le Cockpit) */

/*
 * Le Cockpit › Formation est l'ÉDITEUR UNIQUE des standards (SOP), de leur classement
 * (8 domaines D1–D8 du référentiel v25 → 36 sous-catégories) et de la correspondance des
 * compétences (client, 6 nov. 2026). Le CRM LIT ce référentiel par `GET /formation/ref`
 * de l'API du Cockpit (adresse : nl_cockpit_base(), COCKPIT_BASE pour un faux Cockpit
 * en essai) et garde la dernière copie lisible en réglage : Cockpit muet, l'écran sert
 * cette copie avec `perime: true` et la raison.
 */
const MO_REF_REGLAGE = 'manuel_referentiel';
/** Une copie de moins de 5 minutes sert telle quelle (« ↻ » relit le Cockpit tout de suite). */
const MO_REF_FRAIS_S = 300;
/** svalue de crm_settings est un TEXT (64 Ko) : au-delà, la copie est compressée. */
const MO_REF_MAX_BRUT = 60000;
/** La dernière tentative ratée ({at, erreur}) : pas de nouvel appel au Cockpit avant MO_REF_FRAIS_S (sauf « ↻ »). */
const MO_REF_ECHEC = 'manuel_referentiel_echec';

/** La dernière copie lisible gardée en réglage : ['lu' => date ISO 8601 (heure de Bruxelles), 'ref' => array] ou null. */
function mo_ref_copie(): ?array
{
    $s = (string) (setting(MO_REF_REGLAGE) ?? '');
    if ($s === '') return null;
    if (str_starts_with($s, 'gz:')) {
        $z = base64_decode(substr($s, 3), true);
        $s = ($z !== false && function_exists('gzinflate')) ? (string) @gzinflate($z) : '';
    }
    $d = json_decode($s, true);
    return is_array($d) && is_array($d['ref'] ?? null) && mo_ref_valide($d['ref']) ? ['lu' => (string) ($d['lu'] ?? ''), 'ref' => $d['ref']] : null;
}

function mo_ref_garder(array $ref, string $lu): void
{
    $json = json_encode(['lu' => $lu, 'ref' => $ref], JSON_UNESCAPED_UNICODE);
    if ($json === false) return;
    if (strlen($json) > MO_REF_MAX_BRUT) {
        if (!function_exists('gzdeflate')) { error_log('crm api: manuel référentiel trop gros pour le réglage (' . strlen($json) . ' o, sans zlib)'); return; }
        $json = 'gz:' . base64_encode((string) gzdeflate($json, 9));
        if (strlen($json) > 65000) { error_log('crm api: manuel référentiel trop gros pour le réglage (' . strlen($json) . ' o compressé)'); return; }
    }
    try { setting_put(MO_REF_REGLAGE, $json); } catch (Throwable $e) { error_log('crm api: manuel référentiel non gardé — ' . $e->getMessage()); }
}

/** Un référentiel lisible : des domaines et une liste de standards. */
function mo_ref_valide($d): bool
{
    return is_array($d) && is_array($d['domaines'] ?? null) && $d['domaines'] && is_array($d['standards'] ?? null);
}

/**
 * Le référentiel remis dans la forme du contrat (06/11/2026) : chaque champ attendu est là,
 * avec son type ; un `lien` qui n'est pas relatif au module Formation est retiré (il part
 * dans un href).
 */
function mo_ref_normaliser(array $d): array
{
    $s = static fn ($v): string => is_scalar($v) ? trim((string) $v) : '';
    $n = static fn ($v): ?string => (is_scalar($v) && trim((string) $v) !== '') ? trim((string) $v) : null;
    $l = static fn ($v): array => is_array($v) ? array_values(array_filter(array_map(static fn ($x) => is_scalar($x) ? trim((string) $x) : '', $v), static fn ($x) => $x !== '')) : [];
    $objets = static fn ($v): array => is_array($v) ? array_values(array_filter($v, 'is_array')) : [];
    $lien = static function ($v) use ($s): string {
        $x = $s($v);
        if ($x === '' || str_starts_with($x, '//') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $x)) return '';
        return preg_match('~^[#\w./?=&%\-]+$~u', $x) ? $x : '';
    };
    $m = is_array($d['manques'] ?? null) ? $d['manques'] : [];
    return [
        'version' => $s($d['version'] ?? ''),
        'phases' => array_map(static fn ($p) => ['cle' => $s($p['cle'] ?? ''), 'fr' => $s($p['fr'] ?? ''), 'nl' => $n($p['nl'] ?? null)], $objets($d['phases'] ?? [])),
        'postes' => array_map(static fn ($p) => ['code' => $s($p['code'] ?? ''), 'fr' => $s($p['fr'] ?? ''), 'nl' => $n($p['nl'] ?? null)], $objets($d['postes'] ?? [])),
        'domaines' => array_map(static fn ($dm) => [
            'code' => $s($dm['code'] ?? ''), 'fr' => $s($dm['fr'] ?? ''), 'nl' => $n($dm['nl'] ?? null),
            'souscats' => array_map(static fn ($sc) => [
                'cle' => $s($sc['cle'] ?? ''), 'fr' => $s($sc['fr'] ?? ''), 'nl' => $n($sc['nl'] ?? null), 'description' => $s($sc['description'] ?? ''),
                'competences' => $l($sc['competences'] ?? []), 'formations' => $l($sc['formations'] ?? []), 'checklists' => $l($sc['checklists'] ?? []),
            ], $objets($dm['souscats'] ?? [])),
        ], $objets($d['domaines'] ?? [])),
        'standards' => array_values(array_map(static fn ($st) => [
            'id' => $s($st['id'] ?? ''), 'code' => $s($st['code'] ?? ''), 'fr' => $s($st['fr'] ?? ''), 'nl' => $n($st['nl'] ?? null),
            'statut' => $s($st['statut'] ?? ''), 'version' => $s($st['version'] ?? ''), 'souscat' => $s($st['souscat'] ?? ''),
            'phases' => $l($st['phases'] ?? []), 'postes' => $l($st['postes'] ?? []), 'competences' => $l($st['competences'] ?? []),
            'formations' => $l($st['formations'] ?? []), 'checklists' => $l($st['checklists'] ?? []), 'moment' => $s($st['moment'] ?? ''),
            'lien' => $lien($st['lien'] ?? ''),
        ], array_filter($objets($d['standards'] ?? []), static fn ($st) => $s($st['id'] ?? '') !== ''))),
        'formations' => array_map(static fn ($f) => ['code' => $s($f['code'] ?? ''), 'fr' => $s($f['fr'] ?? ''), 'nl' => $n($f['nl'] ?? null),
            'controleur' => $s($f['controleur'] ?? ''), 'frequence' => $s($f['frequence'] ?? '')], $objets($d['formations'] ?? [])),
        'competences' => array_map(static function ($c) use ($s, $n, $l) {
            $p = is_array($c['panel'] ?? null) ? $c['panel'] : null;
            return ['code' => $s($c['code'] ?? ''), 'famille' => $s($c['famille'] ?? ''), 'fr' => $s($c['fr'] ?? ''), 'nl' => $n($c['nl'] ?? null),
                'description' => $s($c['description'] ?? ''), 'formation' => $s($c['formation'] ?? ''), 'standards' => $l($c['standards'] ?? []),
                'panel' => $p ? ['id' => is_numeric($p['id'] ?? null) ? (int) $p['id'] : null, 'nom' => $s($p['nom'] ?? ''), 'etat' => $s($p['etat'] ?? 'aucun') ?: 'aucun'] : null];
        }, $objets($d['competences'] ?? [])),
        'plans' => array_map(static fn ($p) => ['code' => $s($p['code'] ?? ''), 'fr' => $s($p['fr'] ?? '')], $objets($d['plans'] ?? [])),
        'manques' => ['competencesSansStandard' => $l($m['competencesSansStandard'] ?? []), 'standardsSansCompetence' => $l($m['standardsSansCompetence'] ?? []),
            'standardsSansSouscat' => $l($m['standardsSansSouscat'] ?? [])],
        'formationUrl' => $s($d['formationUrl'] ?? ''),
        // Les deux guides édités dans le Cockpit (lot 4b) ; null quand le Cockpit ne les rend pas encore.
        'preouverture' => mo_ref_norm_preouverture($d['preouverture'] ?? null),
        'blocs' => mo_ref_norm_blocs($d['blocs'] ?? null),
        'poles' => mo_ref_norm_poles($d['poles'] ?? null),
    ];
}

/** Le Guide pré-ouverture du Cockpit : {sections: [{cle, type, fr, nl, intro_fr, intro_nl, points: [{cle, fr, nl, qui, j, preuve_fr, preuve_nl}]}]} ou null. */
function mo_ref_norm_preouverture($p): ?array
{
    $s = static fn ($v): string => is_scalar($v) ? trim((string) $v) : '';
    if (!is_array($p) || !is_array($p['sections'] ?? null) || !$p['sections']) return null;
    $out = [];
    foreach ($p['sections'] as $x) {
        if (!is_array($x) || $s($x['cle'] ?? '') === '' || $s($x['fr'] ?? '') === '') continue;
        $pts = [];
        foreach (is_array($x['points'] ?? null) ? $x['points'] : [] as $q) {
            if (!is_array($q) || $s($q['fr'] ?? '') === '') continue;
            $j = $q['j'] ?? null;
            $pts[] = ['cle' => $s($q['cle'] ?? ''), 'fr' => $s($q['fr']), 'nl' => $s($q['nl'] ?? ''), 'qui' => $s($q['qui'] ?? 'franchise'),
                'j' => is_numeric($j) ? (int) $j : null, 'preuve_fr' => $s($q['preuve_fr'] ?? ''), 'preuve_nl' => $s($q['preuve_nl'] ?? '')];
        }
        $out[] = ['cle' => $s($x['cle']), 'type' => ($x['type'] ?? '') === 'contacts' ? 'contacts' : 'points', 'fr' => $s($x['fr']), 'nl' => $s($x['nl'] ?? ''),
            'intro_fr' => $s($x['intro_fr'] ?? ''), 'intro_nl' => $s($x['intro_nl'] ?? ''), 'points' => $pts];
    }
    return $out ? ['sections' => $out] : null;
}

/** Les blocs du Guide des formations du Cockpit : [{n, fr, nl, role, role_nl, fo, heures, items: [...]}] ou null. */
function mo_ref_norm_blocs($b): ?array
{
    $s = static fn ($v): string => is_scalar($v) ? trim((string) $v) : '';
    if (!is_array($b) || !$b) return null;
    $out = [];
    foreach ($b as $x) {
        if (!is_array($x) || !is_numeric($x['n'] ?? null)) continue;
        $items = [];
        foreach (is_array($x['items'] ?? null) ? $x['items'] : [] as $it) {
            if (!is_array($it) || $s($it['id'] ?? '') === '') continue;
            $items[] = ['id' => $s($it['id']), 'fr' => $s($it['fr'] ?? ''), 'nl' => $s($it['nl'] ?? ''), 'dfr' => $s($it['dfr'] ?? ''), 'dnl' => $s($it['dnl'] ?? ''),
                'fo' => $s($it['fo'] ?? ''), 'phase' => $s($it['phase'] ?? 'pre'), 'bloq' => !empty($it['bloq']), 'poles' => !empty($it['poles']),
                'critere_fr' => $s($it['critere_fr'] ?? ''), 'critere_nl' => $s($it['critere_nl'] ?? ''), 'critere_propose' => !empty($it['critere_propose']),
                'renouvellement' => is_numeric($it['renouvellement'] ?? null) ? (int) $it['renouvellement'] : 0, 'heures' => $s($it['heures'] ?? ''),
                'fiche' => $s($it['fiche'] ?? ''), 'fiche_nom' => $s($it['fiche_nom'] ?? ''), 'video' => $s($it['video'] ?? ''),
                'profils' => is_array($it['profils'] ?? null) ? array_values(array_map('strval', array_filter($it['profils'], 'is_scalar'))) : []];
        }
        $out[] = ['n' => (int) $x['n'], 'fr' => $s($x['fr'] ?? ''), 'nl' => $s($x['nl'] ?? ''), 'role' => $s($x['role'] ?? ''), 'role_nl' => $s($x['role_nl'] ?? ''),
            'fo' => $s($x['fo'] ?? ''), 'heures' => is_numeric($x['heures'] ?? null) ? (float) $x['heures'] : 0.0, 'items' => $items];
    }
    return $out ?: null;
}

/** Les 5 pôles du Cockpit : {fr: [5], nl: [5], repere} ou null. */
function mo_ref_norm_poles($p): ?array
{
    if (!is_array($p) || !is_array($p['fr'] ?? null) || count($p['fr']) !== 5) return null;
    $l = static fn ($v): array => array_map(static fn ($x) => is_scalar($x) ? trim((string) $x) : '', array_values(array_pad(is_array($v) ? array_slice($v, 0, 5) : [], 5, '')));
    return ['fr' => $l($p['fr']), 'nl' => $l($p['nl'] ?? []), 'repere' => is_numeric($p['repere'] ?? null) ? (float) $p['repere'] : 4.0];
}

/**
 * Le référentiel du réseau, pour l'écran « Manuel du réseau » et les Guides : la copie du
 * Cockpit (fraîche, sinon la dernière lisible avec `perime` et `erreur`), et
 * `cockpitFormation` = l'adresse du module Formation du Cockpit (pour les liens « Modifier
 * dans le Cockpit ↗ » : cockpitFormation + le `lien` du standard).
 */
function mo_referentiel(bool $frais = false): array
{
    require_once __DIR__ . '/newsletters.php';
    $sortie = static function (?array $ref, string $lu, bool $perime, string $erreur): array {
        return array_merge(mo_ref_normaliser($ref ?? []), [
            'disponible' => $ref !== null, 'perime' => $perime, 'erreur' => $erreur, 'lu' => $lu, 'cockpitFormation' => mo_guide_base(),
        ]);
    };
    $copie = mo_ref_copie();
    if (!$frais && $copie && ($t = strtotime($copie['lu'])) && $t > time() - MO_REF_FRAIS_S) return $sortie($copie['ref'], $copie['lu'], false, '');
    // Cockpit muet il y a moins de cinq minutes : la copie sert sans nouvel appel (les guides, l'application des
    // formateurs et les documents lisent ce référentiel : ils n'attendent pas douze secondes à chaque requête).
    $echec = json_decode((string) (setting(MO_REF_ECHEC) ?? ''), true);
    if (!$frais && is_array($echec) && (int) ($echec['at'] ?? 0) > time() - MO_REF_FRAIS_S) {
        $err = (string) ($echec['erreur'] ?? '') ?: 'Cockpit muet';
        return $copie ? $sortie($copie['ref'], $copie['lu'], true, $err) : $sortie(null, '', true, $err);
    }
    $err = null;
    $d = null;
    try { $d = nl_cockpit_get('/formation/ref', $err, true, 12); } catch (Throwable $e) { $err = $e->getMessage(); }
    if ($err === null && mo_ref_valide($d)) {
        $ref = mo_ref_normaliser($d);
        $lu = (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('c');
        mo_ref_garder($ref, $lu);
        if ($echec) { try { db()->prepare('DELETE FROM crm_settings WHERE skey = ?')->execute([MO_REF_ECHEC]); } catch (Throwable $e) { /* */ } }
        return $sortie($ref, $lu, false, '');
    }
    // nl_cockpit_get ajoute « — chiffres du … » quand il rend son propre cache : la date dite ici est celle de la copie.
    $err = preg_replace('/ — chiffres du .*$/u', '', (string) ($err ?? '')) ?: 'Cockpit : référentiel illisible (ni domaines ni standards)';
    try { setting_put(MO_REF_ECHEC, json_encode(['at' => time(), 'erreur' => mb_substr($err, 0, 300)], JSON_UNESCAPED_UNICODE)); } catch (Throwable $e) { /* */ }
    if ($copie) return $sortie($copie['ref'], $copie['lu'], true, $err);
    if (mo_ref_valide($d)) return $sortie(mo_ref_normaliser($d), '', true, $err);
    return $sortie(null, '', true, $err);
}

/**
 * Les deux guides édités dans le Cockpit (lot 4b) : le Guide pré-ouverture (`preouverture`), les blocs du Guide des
 * formations et compétences (`blocs`) et les 5 pôles (`poles`), lus dans le référentiel du Cockpit (sa copie fraîche,
 * sinon la dernière lisible). Une lecture par requête. Chaque partie vaut null quand le Cockpit ne l'a jamais
 * rendue : guides.php et formation.php servent alors leurs données locales (repli).
 * Rend aussi d'où viennent les données : lu, perime, erreur, cockpitFormation.
 */
function mo_ref_guides(): array
{
    static $g = null;
    if ($g !== null) return $g;
    $r = null;
    try { $r = mo_referentiel(false); } catch (Throwable $e) { error_log('crm api: guides du Cockpit illisibles — ' . $e->getMessage()); }
    $ok = is_array($r) && !empty($r['disponible']);
    return $g = [
        'preouverture' => $ok ? ($r['preouverture'] ?? null) : null,
        'blocs' => $ok ? ($r['blocs'] ?? null) : null,
        'poles' => $ok ? ($r['poles'] ?? null) : null,
        'lu' => (string) ($r['lu'] ?? ''), 'perime' => (bool) ($r['perime'] ?? true), 'erreur' => (string) ($r['erreur'] ?? ''),
        'cockpitFormation' => (string) ($r['cockpitFormation'] ?? ''),
    ];
}

/** D'où vient un guide, pour l'écran : `cockpit` (le référentiel du Cockpit) ou `local` (repli : le Cockpit ne l'a jamais rendu). */
function mo_ref_guides_source(string $partie): array
{
    $g = mo_ref_guides();
    return ['source' => $g[$partie] !== null ? 'cockpit' : 'local', 'lu' => $g['lu'], 'perime' => $g['perime'], 'erreur' => $g['erreur'], 'cockpitFormation' => $g['cockpitFormation']];
}

function mo_magasins(): array
{
    $pdo = db();
    $mags = $pdo->query('SELECT id, nom, store_id, pin, pin_le, archive, cree_le FROM crm_mo_magasins ORDER BY archive, nom')->fetchAll();
    $acc = $pdo->query('SELECT id, magasin_id, appareil, created_at, last_seen FROM crm_mo_acces WHERE revoque = 0 ORDER BY id DESC')->fetchAll();
    $st = $pdo->prepare("SELECT magasin_id, COUNT(*) FROM crm_mo_execs WHERE jour = ? AND statut = 'fait' GROUP BY magasin_id");
    $st->execute([mo_auj()]);
    $faits = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    return array_map(static function ($m) use ($acc, $faits) {
        $id = (int) $m['id'];
        return ['id' => $id, 'nom' => (string) $m['nom'], 'storeId' => $m['store_id'] !== null ? (int) $m['store_id'] : null,
            'pin' => (string) $m['pin'], 'pinLe' => $m['pin_le'], 'archive' => (int) $m['archive'] === 1, 'creeLe' => $m['cree_le'],
            'appareils' => array_values(array_map(fn ($a) => ['id' => (int) $a['id'], 'appareil' => (string) $a['appareil'], 'depuis' => $a['created_at'], 'vu' => $a['last_seen']],
                array_filter($acc, fn ($a) => (int) $a['magasin_id'] === $id))),
            'faitsAujourdhui' => (int) ($faits[$id] ?? 0)];
    }, $mags);
}

/** Ce que l'écran du CRM lit en une fois. */
function mo_vue(): array
{
    mo_schema();
    mo_semer();
    $pdo = db();
    $chap = $pdo->query('SELECT * FROM crm_mo_chapitres ORDER BY FIELD(partie, \'preouverture\', \'ouverture\', \'operationnel\', \'formation\'), position, id')->fetchAll();
    $noms = array_column($chap, 'nom', 'id');
    $procs = array_map(fn ($r) => mo_proc_out($r, $noms), $pdo->query('SELECT * FROM crm_mo_procedures ORDER BY position, code')->fetchAll());
    $st = $pdo->prepare("SELECT e.procedure_id, e.poste, e.fin, e.signe, m.nom FROM crm_mo_execs e JOIN crm_mo_magasins m ON m.id = e.magasin_id WHERE e.jour = ? AND e.statut = 'fait' ORDER BY e.fin");
    $st->execute([mo_auj()]);
    $faits = [];
    foreach ($st->fetchAll() as $e) $faits[(int) $e['procedure_id']][] = ['magasin' => (string) $e['nom'], 'fin' => $e['fin'], 'signe' => (string) $e['signe'], 'poste' => (string) $e['poste']];
    $err = null;
    $fo = mo_formations($err);
    $tfb = $pdo->query("SELECT COUNT(*) FROM crm_mo_procedures WHERE source LIKE 'tfbuddy:%'")->fetchColumn();
    return [
        'parties' => MO_PARTIES, 'postes' => MO_POSTES, 'moments' => MO_MOMENTS,
        'chapitres' => array_map(fn ($c) => ['id' => (int) $c['id'], 'partie' => (string) $c['partie'], 'nom' => (string) $c['nom'],
            'description' => (string) ($c['description'] ?? ''), 'formations' => array_values(array_filter(array_map('mo_code_fo', mo_json($c['formations'])))),
            'position' => (int) $c['position']], $chap),
        'procedures' => $procs, 'faits' => (object) $faits,
        'formations' => (object) $fo, 'formationsErreur' => $err ?? '', 'guide' => mo_guide_base(),
        'magasins' => mo_magasins(), 'tfbuddy' => ['repris' => (int) $tfb, 'fait' => setting('mo_tfbuddy_le') ?? ''],
        'appUrl' => mo_app_url(), 'tablette' => mo_tablette_cockpit(),
    ];
}

function mo_app_url(): string
{
    $base = rtrim((string) setting('crm_public_url'), '/');
    return ($base !== '' ? $base : '') . '/manuel/';
}

/* ---------------------------------------------------------------- écriture */

function mo_code_libre(): string
{
    $n = 1;
    foreach (db()->query("SELECT code FROM crm_mo_procedures WHERE code LIKE 'SOP-%'")->fetchAll(PDO::FETCH_COLUMN) as $c) {
        if (preg_match('/^SOP-(\d+)$/', (string) $c, $m)) $n = max($n, (int) $m[1] + 1);
    }
    return 'SOP-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT);
}

function mo_proc_lire(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM crm_mo_procedures WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Enregistre le brouillon (clé absente = conservée). */
function mo_proc_maj(int $id, array $b, string $par): array
{
    $r = mo_proc_lire($id);
    if (!$r) return ['code' => 404, 'error' => 'introuvable'];
    $set = []; $v = [];
    $poser = static function (string $col, $val) use (&$set, &$v) { $set[] = "$col = ?"; $v[] = $val; };
    if (array_key_exists('code', $b)) {
        $c = strtoupper(preg_replace('/[^A-Za-z0-9\-.]/', '', (string) $b['code']));
        if ($c === '' || strlen($c) > 20) return ['code' => 422, 'error' => 'code', 'message' => 'Le code (ex. AC-01, SOP-12) est obligatoire.'];
        $st = db()->prepare('SELECT id FROM crm_mo_procedures WHERE code = ? AND id <> ?');
        $st->execute([$c, $id]);
        if ($st->fetchColumn()) return ['code' => 409, 'error' => 'code_pris', 'message' => "Le code $c est déjà pris par une autre procédure."];
        $poser('code', $c);
    }
    if (array_key_exists('titre', $b)) $poser('titre', mo_txt($b['titre'], 190));
    if (array_key_exists('partie', $b) && isset(MO_PARTIES[(string) $b['partie']])) $poser('partie', (string) $b['partie']);
    if (array_key_exists('chapitreId', $b)) $poser('chapitre_id', is_numeric($b['chapitreId']) && (int) $b['chapitreId'] > 0 ? (int) $b['chapitreId'] : null);
    if (array_key_exists('objectif', $b)) $poser('objectif', mo_txt($b['objectif'], 3000));
    if (array_key_exists('qui', $b)) $poser('qui', mo_txt($b['qui'], 190));
    if (array_key_exists('postes', $b)) $poser('postes', implode(',', mo_postes_propres($b['postes'])));
    if (array_key_exists('moment', $b)) $poser('moment', isset(MO_MOMENTS[(string) $b['moment']]) ? (string) $b['moment'] : '');
    if (array_key_exists('heure', $b)) $poser('heure', preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $b['heure']) ? (string) $b['heure'] : '');
    if (array_key_exists('duree', $b)) $poser('duree', is_numeric($b['duree']) && (int) $b['duree'] > 0 ? min(600, (int) $b['duree']) : null);
    if (array_key_exists('signePar', $b)) $poser('signe_par', mo_txt($b['signePar'], 160));
    if (array_key_exists('competence', $b)) $poser('competence', mo_txt($b['competence'], 160));
    if (array_key_exists('position', $b) && is_numeric($b['position'])) $poser('position', (int) $b['position']);
    if (array_key_exists('etapes', $b)) {
        $et = array_values(array_filter(array_map('mo_etape_propre', is_array($b['etapes']) ? $b['etapes'] : [])));
        if (count($et) > MO_MAX_ETAPES) return ['code' => 422, 'error' => 'etapes', 'message' => 'Au plus ' . MO_MAX_ETAPES . ' étapes.'];
        $poser('etapes', json_encode($et, JSON_UNESCAPED_UNICODE));
    }
    if (array_key_exists('formations', $b)) {
        $fo = array_values(array_unique(array_filter(array_map('mo_code_fo', is_array($b['formations']) ? $b['formations'] : []))));
        $poser('formations', json_encode($fo));
    }
    if ($set) {
        $set[] = 'maj_le = NOW()'; $set[] = 'maj_par = ?'; $v[] = $par; $v[] = $id;
        db()->prepare('UPDATE crm_mo_procedures SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($v);
    }
    return ['ok' => true, 'procedure' => mo_proc_out(mo_proc_lire($id), mo_noms_chapitres())];
}

function mo_publier(int $id, string $par): array
{
    $r = mo_proc_lire($id);
    if (!$r) return ['code' => 404, 'error' => 'introuvable'];
    $snap = mo_instantane($r, mo_noms_chapitres());
    if (trim($snap['titre']) === '') return ['code' => 422, 'error' => 'titre', 'message' => 'Donnez un titre à la procédure avant de la publier.'];
    if (!$snap['etapes']) return ['code' => 422, 'error' => 'etapes', 'message' => 'Une procédure sans étape ne part pas sur les tablettes.'];
    $version = (int) $r['version'] + 1;
    $snap['version'] = $version;
    $snap['publieLe'] = date('Y-m-d H:i:s');
    db()->prepare('UPDATE crm_mo_procedures SET publie = ?, version = ?, publie_le = NOW(), publie_par = ? WHERE id = ?')
        ->execute([json_encode($snap, JSON_UNESCAPED_UNICODE), $version, $par, $id]);
    audit_log('manuel_publier', 'manuel', (string) $r['code'], ['version' => $version]);
    return ['ok' => true, 'procedure' => mo_proc_out(mo_proc_lire($id), mo_noms_chapitres())];
}

/** Une photo envoyée en data: (réduite dans le navigateur) — reconnue à sa signature. */
function mo_media_deposer(int $proc, string $data, string $nom, string $par): array
{
    if (!mo_proc_lire($proc)) return ['code' => 404, 'error' => 'introuvable'];
    if (!preg_match('#^data:image/[a-z+.-]+;base64,(.+)$#s', $data, $m)) return ['code' => 422, 'error' => 'format', 'message' => 'Image illisible.'];
    $bin = base64_decode($m[1], true);
    if ($bin === false || strlen($bin) < 64) return ['code' => 422, 'error' => 'format', 'message' => 'Image illisible.'];
    if (strlen($bin) > MO_MAX_MEDIA) return ['code' => 413, 'error' => 'taille', 'message' => 'Image trop lourde (3 Mo au plus).'];
    $mime = str_starts_with($bin, "\xFF\xD8\xFF") ? 'image/jpeg' : (str_starts_with($bin, "\x89PNG") ? 'image/png' : (substr($bin, 0, 4) === 'RIFF' && substr($bin, 8, 4) === 'WEBP' ? 'image/webp' : ''));
    if ($mime === '') return ['code' => 422, 'error' => 'format', 'message' => 'JPEG, PNG ou WebP seulement.'];
    db()->prepare('INSERT INTO crm_mo_medias (procedure_id, nom, mime, taille, data, cree_par) VALUES (?,?,?,?,?,?)')
        ->execute([$proc, mo_txt($nom, 190) ?: 'photo', $mime, strlen($bin), $bin, $par]);
    return ['ok' => true, 'id' => (int) db()->lastInsertId()];
}

function mo_media_servir(int $id, ?callable $autorise = null): void
{
    $st = db()->prepare('SELECT procedure_id, mime, data FROM crm_mo_medias WHERE id = ?');
    $st->execute([$id]);
    $m = $st->fetch();
    if (!$m || ($autorise && !$autorise((int) $m['procedure_id'], $id))) out(['error' => 'introuvable'], 404);
    header('Content-Type: ' . $m['mime']);
    header('Content-Length: ' . strlen((string) $m['data']));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=86400');
    echo $m['data'];
    exit;
}

/* ---------------------------------------------------------------- reprise TF Buddy */

/**
 * Les procédures opérationnelles du panel TF Buddy (lues par le Cockpit) deviennent
 * des BROUILLONS du manuel : description → objectif, chaque section qui a un contenu
 * → une étape. Une procédure déjà reprise (source tfbuddy:<id>) n'est pas recréée.
 */
function mo_import_tfbuddy(string $par): array
{
    require_once __DIR__ . '/newsletters.php';
    $err = null;
    $ref = nl_cockpit_get('/formation/referentiel', $err, true, 40);
    if (!is_array($ref) || !isset($ref['procedures'])) return ['code' => 502, 'error' => 'cockpit', 'message' => 'Procédures du panel illisibles : ' . ($err ?: 'réponse vide') . '.'];
    $pdo = db();
    $chap = array_change_key_case($pdo->query('SELECT nom, id FROM crm_mo_chapitres')->fetchAll(PDO::FETCH_KEY_PAIR));
    $chapDe = static function (string $cat, string $sous) use ($chap): array {
        $c = mb_strtolower($cat . ' ' . $sous);
        $n = match (true) {
            str_contains($c, 'caisse') => 'caisse & gestion',
            str_contains($c, 'hygi') || str_contains($c, 'sécurité') || str_contains($c, 'conformit') => 'hygiène & conformité',
            str_contains($c, 'cuisson') || str_contains($c, 'production') || str_contains($c, 'traiteur') => 'production & cuissons',
            str_contains($c, 'formation') => 'formation continue',
            default => 'expérience client',
        };
        return [$chap[$n] ?? null, $n === 'formation continue' ? 'formation' : 'operationnel'];
    };
    $deja = 0; $faites = []; $erreurs = [];
    $ins = $pdo->prepare('INSERT INTO crm_mo_procedures (code, titre, partie, chapitre_id, objectif, etapes, formations, source, maj_le, maj_par) VALUES (?,?,?,?,?,?,?,?, NOW(), ?)');
    foreach ((array) $ref['procedures'] as $p) {
        $pid = (int) ($p['id'] ?? 0);
        if ($pid <= 0) continue;
        $st = $pdo->prepare('SELECT id FROM crm_mo_procedures WHERE source = ?');
        $st->execute(['tfbuddy:' . $pid]);
        if ($st->fetchColumn()) { $deja++; continue; }
        $e2 = null;
        $fiche = nl_cockpit_get('/formation/procedure?id=' . $pid, $e2, true, 25);
        $etapes = [];
        foreach ((array) ($fiche['sections'] ?? []) as $s) {
            $txt = trim((string) ($s['contenu'] ?? ''));
            if (mb_strlen($txt) < 4) continue;   // sections laissées à « 1 » dans le panel
            $etapes[] = ['titre' => mo_txt($s['titre'] ?? '', 80), 't' => mo_txt($txt, 2000), 'crit' => '', 'duree' => null, 'fo' => '', 'media' => null, 'video' => ''];
        }
        [$cid, $partie] = $chapDe((string) ($p['categorie'] ?? ''), (string) ($p['sousCategorie'] ?? ''));
        try {
            $ins->execute(['TFB-' . $pid, mo_txt($p['titre'] ?? ('Procédure ' . $pid), 190), $partie, $cid, mo_txt($p['description'] ?? '', 3000),
                json_encode($etapes, JSON_UNESCAPED_UNICODE), '[]', 'tfbuddy:' . $pid, $par]);
            $faites[] = 'TFB-' . $pid . ' ' . mo_txt($p['titre'] ?? '', 80);
        } catch (Throwable $e) { $erreurs[] = 'TFB-' . $pid . ' : ' . $e->getMessage(); }
    }
    setting_put('mo_tfbuddy_le', date('Y-m-d H:i:s'));
    audit_log('manuel_import_tfbuddy', 'manuel', '', ['reprises' => count($faites), 'deja' => $deja]);
    return ['ok' => true, 'reprises' => $faites, 'deja' => $deja, 'erreurs' => $erreurs];
}

/* ---------------------------------------------------------------- magasins et PIN */

function mo_hash(string $tok): string { return hash('sha256', 'mo:' . $tok); }

function mo_pin_neuf(int $magasin): string
{
    $pdo = db();
    for ($i = 0; $i < 40; $i++) {
        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        if (preg_match('/^(\d)\1{5}$/', $pin) || str_contains('0123456789', $pin) || str_contains('9876543210', $pin)) continue;
        try {
            $pdo->prepare('UPDATE crm_mo_magasins SET pin = ?, pin_le = NOW() WHERE id = ?')->execute([$pin, $magasin]);
            $pdo->prepare('UPDATE crm_mo_acces SET revoque = 1 WHERE magasin_id = ?')->execute([$magasin]);
            return $pin;
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') throw $e;
        }
    }
    throw new RuntimeException('PIN : aucun code libre');
}

/** L'ouverture par le PIN du magasin d'avant le lot 5 — plus appelée : POST /mo/connexion renvoie au Cockpit (mo_app_route). */
function mo_pin_connexion(string $pin): array
{
    $pdo = db();
    $ip = hash('sha256', 'mo-ip:' . (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $pdo->exec('DELETE FROM crm_mo_pin_essais WHERE created_at < (NOW() - INTERVAL 7 DAY)');
    $n = static function (string $where, array $v) use ($pdo): int { $st = $pdo->prepare("SELECT COUNT(*) FROM crm_mo_pin_essais WHERE ok = 0 AND $where"); $st->execute($v); return (int) $st->fetchColumn(); };
    if ($n('ip_hash = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)', [$ip]) >= 5) out(['error' => 'essais', 'message' => 'Trop d’essais : réessayez dans 15 minutes.'], 429);
    if ($n('created_at > (NOW() - INTERVAL 1 HOUR)', []) >= 10 || $n('created_at > (NOW() - INTERVAL 1 DAY)', []) >= 50) {
        out(['error' => 'essais', 'message' => 'Connexion momentanément suspendue : réessayez dans une heure.'], 429);
    }
    $pin = preg_replace('/\D/', '', $pin);
    $m = null;
    if (strlen($pin) === 6) {
        $st = $pdo->prepare('SELECT id, archive FROM crm_mo_magasins WHERE pin = ? LIMIT 1');
        $st->execute([$pin]);
        $m = $st->fetch() ?: null;
    }
    $pdo->prepare('INSERT INTO crm_mo_pin_essais (ip_hash, ok) VALUES (?, ?)')->execute([$ip, $m && (int) $m['archive'] === 0 ? 1 : 0]);
    if (!$m) { usleep(400000); out(['error' => 'pin', 'message' => 'Code PIN inconnu.'], 401); }
    if ((int) $m['archive'] === 1) out(['error' => 'archive', 'message' => 'Cette tablette n’est plus active.'], 401);
    $tok = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $appareil = preg_match('/iPad/', $ua) ? 'iPad' : (preg_match('/iPhone/', $ua) ? 'iPhone' : (preg_match('/Android/', $ua) ? 'Android' : (preg_match('/Macintosh/', $ua) ? 'Mac / iPad' : (preg_match('/Windows/', $ua) ? 'Windows' : 'Navigateur'))));
    $pdo->prepare('INSERT INTO crm_mo_acces (magasin_id, appareil, token_hash, last_seen) VALUES (?,?,?, NOW())')->execute([(int) $m['id'], $appareil, mo_hash($tok)]);
    return ['magasin' => (int) $m['id'], 'tok' => $tok];
}

function mo_app_acces(): array
{
    $tok = trim((string) ($_SERVER['HTTP_X_APP_TOKEN'] ?? '')) ?: trim((string) ($_COOKIE['mo_app'] ?? ''));
    if ($tok === '' || strlen($tok) > 200) out(['error' => 'acces', 'message' => 'Saisissez le code PIN du magasin.'], 401);
    $st = db()->prepare('SELECT a.*, m.archive, m.nom FROM crm_mo_acces a JOIN crm_mo_magasins m ON m.id = a.magasin_id WHERE a.token_hash = ? LIMIT 1');
    $st->execute([mo_hash($tok)]);
    $a = $st->fetch();
    if (!$a || (int) $a['revoque'] === 1 || (int) $a['archive'] === 1) out(['error' => 'acces', 'message' => 'Session terminée : saisissez le code PIN du magasin.'], 401);
    if (!$a['last_seen'] || strtotime((string) $a['last_seen']) < time() - 600) db()->prepare('UPDATE crm_mo_acces SET last_seen = NOW() WHERE id = ?')->execute([(int) $a['id']]);
    return ['acces' => (int) $a['id'], 'magasin' => (int) $a['magasin_id'], 'nom' => (string) $a['nom']];
}

/** Ce que la tablette affiche : les procédures PUBLIÉES, les chapitres, les formations citées, la journée du magasin. */
function mo_app_etat(int $magasin, string $nom): array
{
    $pdo = db();
    $procs = [];
    foreach ($pdo->query('SELECT id, publie FROM crm_mo_procedures WHERE publie IS NOT NULL ORDER BY position, code')->fetchAll() as $r) {
        $s = mo_json($r['publie']);
        if ($s) $procs[] = ['id' => (int) $r['id']] + $s;
    }
    $chap = $pdo->query('SELECT id, partie, nom FROM crm_mo_chapitres ORDER BY position, id')->fetchAll();
    $err = null;
    $toutes = mo_formations($err);
    $citees = [];
    foreach ($procs as $p) {
        foreach ($p['formations'] ?? [] as $c) $citees[$c] = true;
        foreach ($p['etapes'] ?? [] as $e) if (!empty($e['fo'])) $citees[$e['fo']] = true;
    }
    $fo = [];
    foreach (array_keys($citees) as $c) $fo[$c] = $toutes[$c] ?? ['code' => $c, 'nom' => $c, 'mo' => '', 'frequence' => '', 'qui' => '', 'par' => ''];
    $st = $pdo->prepare('SELECT id, procedure_id, poste, statut, etape, debut, fin, signe, version FROM crm_mo_execs WHERE magasin_id = ? AND jour = ? ORDER BY id');
    $st->execute([$magasin, mo_auj()]);
    return [
        'magasin' => ['id' => $magasin, 'nom' => $nom], 'jour' => mo_auj(),
        'parties' => MO_PARTIES, 'postes' => MO_POSTES, 'moments' => MO_MOMENTS,
        'chapitres' => array_map(fn ($c) => ['id' => (int) $c['id'], 'partie' => (string) $c['partie'], 'nom' => (string) $c['nom']], $chap),
        'procedures' => $procs, 'formations' => (object) $fo, 'guide' => mo_guide_base(),
        'execs' => array_map(fn ($e) => ['id' => (int) $e['id'], 'procedureId' => (int) $e['procedure_id'], 'poste' => (string) $e['poste'],
            'statut' => (string) $e['statut'], 'etape' => (int) $e['etape'], 'debut' => $e['debut'], 'fin' => $e['fin'], 'signe' => (string) $e['signe'],
            'version' => (int) $e['version']], $st->fetchAll()),
    ];
}

/** Une procédure suivie sur la tablette : l'étape en cours, puis « fait » et la signature. */
function mo_app_exec(int $magasin, array $b): array
{
    $pid = (int) ($b['procedureId'] ?? 0);
    $st = db()->prepare('SELECT version, publie FROM crm_mo_procedures WHERE id = ? AND publie IS NOT NULL');
    $st->execute([$pid]);
    $p = $st->fetch();
    if (!$p) out(['error' => 'introuvable', 'message' => 'Procédure retirée des tablettes.'], 404);
    $poste = isset(MO_POSTES[(string) ($b['poste'] ?? '')]) ? (string) $b['poste'] : '';
    $etape = max(0, min(MO_MAX_ETAPES, (int) ($b['etape'] ?? 0)));
    $fin = !empty($b['fin']);
    $signe = mo_txt($b['signe'] ?? '', 120);
    if ($fin && $signe === '') out(['error' => 'signe', 'message' => 'Indiquez qui a fait la procédure.'], 422);
    $pdo = db();
    $st = $pdo->prepare("SELECT id FROM crm_mo_execs WHERE magasin_id = ? AND procedure_id = ? AND poste = ? AND jour = ? AND statut = 'encours' ORDER BY id DESC LIMIT 1");
    $st->execute([$magasin, $pid, $poste, mo_auj()]);
    $id = (int) ($st->fetchColumn() ?: 0);
    if (!$id) {
        $pdo->prepare('INSERT INTO crm_mo_execs (magasin_id, procedure_id, version, poste, jour, etape) VALUES (?,?,?,?,?,?)')
            ->execute([$magasin, $pid, (int) $p['version'], $poste, mo_auj(), $etape]);
        $id = (int) $pdo->lastInsertId();
    }
    if ($fin) $pdo->prepare("UPDATE crm_mo_execs SET etape = ?, statut = 'fait', fin = NOW(), signe = ? WHERE id = ?")->execute([$etape, $signe, $id]);
    else $pdo->prepare('UPDATE crm_mo_execs SET etape = ? WHERE id = ?')->execute([$etape, $id]);
    return ['ok' => true, 'id' => $id];
}

/* ---------------------------------------------------------------- routes */

/**
 * Les routes de la tablette (publiques : le jeton de l'appareil, pas de session du CRM). Depuis le lot 5 (6 nov. 2026)
 * la tablette est celle du Cockpit : plus AUCUNE nouvelle session ici (POST /mo/connexion → 410 et l'adresse du
 * Cockpit) ; /mo/demenage dit où aller ; les autres routes restent pour les appareils encore ouverts.
 */
function mo_app_route(string $method, string $path): ?array
{
    mo_schema();
    if ($method === 'GET' && $path === '/mo/demenage') return mo_demenage();
    if ($method === 'POST' && $path === '/mo/connexion') {
        out(['error' => 'demenage', 'message' => 'La tablette du magasin est maintenant dans le Cockpit (même PIN du magasin).', 'tablette' => mo_tablette_cockpit()], 410);
    }
    if ($method === 'POST' && $path === '/mo/deconnexion') {
        $tok = trim((string) ($_SERVER['HTTP_X_APP_TOKEN'] ?? '')) ?: trim((string) ($_COOKIE['mo_app'] ?? ''));
        if ($tok !== '') db()->prepare('UPDATE crm_mo_acces SET revoque = 1 WHERE token_hash = ?')->execute([mo_hash($tok)]);
        $chemin = preg_replace('#/mo/deconnexion$#', '/mo/', (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
        setcookie('mo_app', '', ['expires' => time() - 3600, 'path' => $chemin]);
        return ['ok' => true];
    }
    $a = mo_app_acces();
    if ($method === 'GET' && $path === '/mo/etat') return mo_app_etat($a['magasin'], $a['nom']);
    if ($method === 'POST' && $path === '/mo/exec') { mo_app_exec($a['magasin'], body()); return mo_app_etat($a['magasin'], $a['nom']); }
    if ($method === 'GET' && preg_match('#^/mo/medias/(\d+)$#', $path, $m)) {
        // Seules les photos d'une procédure PUBLIÉE, citées par sa version publiée.
        mo_media_servir((int) $m[1], static function (int $proc, int $id): bool {
            $st = db()->prepare('SELECT publie FROM crm_mo_procedures WHERE id = ? AND publie IS NOT NULL');
            $st->execute([$proc]);
            $s = mo_json((string) ($st->fetchColumn() ?: ''));
            foreach ($s['etapes'] ?? [] as $e) if ((int) ($e['media'] ?? 0) === $id) return true;
            return false;
        });
    }
    return null;
}

/** Les routes du CRM (session de consultant exigée). */
function manuel_route(string $method, string $path, array $user): ?array
{
    mo_schema();
    $par = (string) ($user['name'] ?? '') ?: 'CRM';
    $rendre = static function (array $r): array { if (isset($r['code'])) http_response_code((int) $r['code']); unset($r['code']); return $r; };
    if ($method === 'GET' && $path === '/manuel') return mo_vue();
    // Le Manuel du réseau : le référentiel lu dans le Cockpit (l'écran ne lit plus que lui ; les routes d'édition ci-dessous restent).
    if ($method === 'GET' && $path === '/manuel/referentiel') return mo_referentiel(($_GET['frais'] ?? '') === '1');
    if ($method === 'POST' && $path === '/manuel/procedures') {
        mo_semer();
        $b = body();
        $code = mo_code_libre();
        $partie = isset(MO_PARTIES[(string) ($b['partie'] ?? '')]) ? (string) $b['partie'] : 'operationnel';
        $chap = is_numeric($b['chapitreId'] ?? null) && (int) $b['chapitreId'] > 0 ? (int) $b['chapitreId'] : null;
        db()->prepare("INSERT INTO crm_mo_procedures (code, titre, partie, chapitre_id, etapes, formations, maj_le, maj_par) VALUES (?,?,?,?, '[]', '[]', NOW(), ?)")
            ->execute([$code, mo_txt($b['titre'] ?? 'Nouvelle procédure', 190), $partie, $chap, $par]);
        return ['ok' => true, 'procedure' => mo_proc_out(mo_proc_lire((int) db()->lastInsertId()), mo_noms_chapitres())];
    }
    if (preg_match('#^/manuel/procedures/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        if ($method === 'GET') { $r = mo_proc_lire($id); if (!$r) out(['error' => 'introuvable'], 404); return ['procedure' => mo_proc_out($r, mo_noms_chapitres())]; }
        if ($method === 'PUT') return $rendre(mo_proc_maj($id, body(), $par));
        if ($method === 'DELETE') {
            $r = mo_proc_lire($id);
            if (!$r) out(['error' => 'introuvable'], 404);
            db()->prepare('DELETE FROM crm_mo_procedures WHERE id = ?')->execute([$id]);
            db()->prepare('DELETE FROM crm_mo_medias WHERE procedure_id = ?')->execute([$id]);
            audit_log('manuel_supprimer', 'manuel', (string) $r['code']);
            return ['ok' => true];
        }
    }
    if ($method === 'POST' && preg_match('#^/manuel/procedures/(\d+)/publier$#', $path, $m)) return $rendre(mo_publier((int) $m[1], $par));
    if ($method === 'POST' && preg_match('#^/manuel/procedures/(\d+)/retirer$#', $path, $m)) {
        db()->prepare('UPDATE crm_mo_procedures SET publie = NULL WHERE id = ?')->execute([(int) $m[1]]);
        $r = mo_proc_lire((int) $m[1]);
        if (!$r) out(['error' => 'introuvable'], 404);
        audit_log('manuel_retirer', 'manuel', (string) $r['code']);
        return ['ok' => true, 'procedure' => mo_proc_out($r, mo_noms_chapitres())];
    }
    if ($method === 'POST' && preg_match('#^/manuel/procedures/(\d+)/dupliquer$#', $path, $m)) {
        $r = mo_proc_lire((int) $m[1]);
        if (!$r) out(['error' => 'introuvable'], 404);
        $code = mo_code_libre();
        db()->prepare('INSERT INTO crm_mo_procedures (code, titre, partie, chapitre_id, objectif, qui, postes, moment, heure, duree, signe_par, etapes, formations, competence, maj_le, maj_par)
            SELECT ?, CONCAT(titre, \' (copie)\'), partie, chapitre_id, objectif, qui, postes, moment, heure, duree, signe_par, etapes, formations, competence, NOW(), ? FROM crm_mo_procedures WHERE id = ?')
            ->execute([$code, $par, (int) $m[1]]);
        return ['ok' => true, 'procedure' => mo_proc_out(mo_proc_lire((int) db()->lastInsertId()), mo_noms_chapitres())];
    }
    // Aperçu tablette depuis le CRM : le BROUILLON sous la forme que lit la tablette.
    if ($method === 'GET' && preg_match('#^/manuel/procedures/(\d+)/apercu$#', $path, $m)) {
        $r = mo_proc_lire((int) $m[1]);
        if (!$r) out(['error' => 'introuvable'], 404);
        $err = null;
        return ['procedure' => ['id' => (int) $r['id']] + mo_instantane($r, mo_noms_chapitres()), 'formations' => (object) mo_formations($err), 'guide' => mo_guide_base(),
            'parties' => MO_PARTIES, 'postes' => MO_POSTES, 'moments' => MO_MOMENTS];
    }
    if ($method === 'POST' && $path === '/manuel/medias') {
        $b = body();
        return $rendre(mo_media_deposer((int) ($b['procedureId'] ?? 0), (string) ($b['data'] ?? ''), (string) ($b['nom'] ?? ''), $par));
    }
    if ($method === 'GET' && preg_match('#^/manuel/medias/(\d+)$#', $path, $m)) mo_media_servir((int) $m[1]);
    if ($method === 'POST' && $path === '/manuel/import-tfbuddy') return $rendre(mo_import_tfbuddy($par));
    // Chapitres
    if ($method === 'POST' && $path === '/manuel/chapitres') {
        $b = body();
        $nom = mo_txt($b['nom'] ?? '', 160);
        if ($nom === '') out(['error' => 'nom', 'message' => 'Nommez le chapitre.'], 422);
        $partie = isset(MO_PARTIES[(string) ($b['partie'] ?? '')]) ? (string) $b['partie'] : 'operationnel';
        $pos = (int) db()->query('SELECT COALESCE(MAX(position), 0) + 1 FROM crm_mo_chapitres')->fetchColumn();
        db()->prepare("INSERT INTO crm_mo_chapitres (partie, nom, description, formations, position, maj_le) VALUES (?,?, '', '[]', ?, NOW())")->execute([$partie, $nom, $pos]);
        return ['ok' => true, 'id' => (int) db()->lastInsertId()];
    }
    if (preg_match('#^/manuel/chapitres/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        if ($method === 'PUT') {
            $b = body(); $set = []; $v = [];
            if (array_key_exists('nom', $b)) { $n = mo_txt($b['nom'], 160); if ($n === '') out(['error' => 'nom'], 422); $set[] = 'nom = ?'; $v[] = $n; }
            if (array_key_exists('partie', $b) && isset(MO_PARTIES[(string) $b['partie']])) { $set[] = 'partie = ?'; $v[] = (string) $b['partie']; }
            if (array_key_exists('description', $b)) { $set[] = 'description = ?'; $v[] = mo_txt($b['description'], 1000); }
            if (array_key_exists('formations', $b)) { $set[] = 'formations = ?'; $v[] = json_encode(array_values(array_unique(array_filter(array_map('mo_code_fo', (array) $b['formations']))))); }
            if (array_key_exists('position', $b) && is_numeric($b['position'])) { $set[] = 'position = ?'; $v[] = (int) $b['position']; }
            if ($set) { $v[] = $id; db()->prepare('UPDATE crm_mo_chapitres SET ' . implode(', ', $set) . ', maj_le = NOW() WHERE id = ?')->execute($v); }
            return ['ok' => true];
        }
        if ($method === 'DELETE') {
            $st = db()->prepare('SELECT COUNT(*) FROM crm_mo_procedures WHERE chapitre_id = ?');
            $st->execute([$id]);
            if ((int) $st->fetchColumn() > 0) out(['error' => 'non_vide', 'message' => 'Ce chapitre contient encore des procédures : déplacez-les d’abord.'], 409);
            db()->prepare('DELETE FROM crm_mo_chapitres WHERE id = ?')->execute([$id]);
            return ['ok' => true];
        }
    }
    // Magasins (tablettes) et leur PIN
    if ($method === 'GET' && $path === '/manuel/boutiques') {
        require_once __DIR__ . '/newsletters.php';
        $err = null;
        $d = null;
        try { $d = nl_cockpit_get('/stores', $err, false, 20); } catch (Throwable $e) { $err = $e->getMessage(); }
        $l = [];
        foreach ((array) ($d['stores'] ?? $d ?? []) as $s) {
            if (!is_array($s) || !isset($s['id'])) continue;
            $l[] = ['id' => (int) $s['id'], 'nom' => (string) ($s['name'] ?? $s['nom'] ?? ('Boutique ' . $s['id'])), 'statut' => (string) ($s['status'] ?? $s['statut'] ?? '')];
        }
        return ['boutiques' => $l, 'erreur' => $err ?? ''];
    }
    if ($method === 'POST' && $path === '/manuel/magasins') {
        $b = body();
        $nom = mo_txt($b['nom'] ?? '', 120);
        if ($nom === '') out(['error' => 'nom', 'message' => 'Nommez le magasin.'], 422);
        db()->prepare('INSERT INTO crm_mo_magasins (nom, store_id, cree_par) VALUES (?,?,?)')->execute([$nom, is_numeric($b['storeId'] ?? null) ? (int) $b['storeId'] : null, $par]);
        $id = (int) db()->lastInsertId();
        mo_pin_neuf($id);
        audit_log('manuel_magasin', 'manuel', $nom);
        return ['ok' => true, 'magasins' => mo_magasins()];
    }
    if (preg_match('#^/manuel/magasins/(\d+)$#', $path, $m) && $method === 'PUT') {
        $b = body(); $set = []; $v = [];
        if (array_key_exists('nom', $b)) { $n = mo_txt($b['nom'], 120); if ($n === '') out(['error' => 'nom'], 422); $set[] = 'nom = ?'; $v[] = $n; }
        if (array_key_exists('archive', $b)) { $set[] = 'archive = ?'; $v[] = !empty($b['archive']) ? 1 : 0; }
        if ($set) { $v[] = (int) $m[1]; db()->prepare('UPDATE crm_mo_magasins SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($v); }
        if (!empty($b['archive'])) db()->prepare('UPDATE crm_mo_acces SET revoque = 1 WHERE magasin_id = ?')->execute([(int) $m[1]]);
        return ['ok' => true, 'magasins' => mo_magasins()];
    }
    if ($method === 'POST' && preg_match('#^/manuel/magasins/(\d+)/pin$#', $path, $m)) {
        mo_pin_neuf((int) $m[1]);
        audit_log('manuel_pin', 'manuel', (string) $m[1]);
        return ['ok' => true, 'magasins' => mo_magasins()];
    }
    if ($method === 'DELETE' && preg_match('#^/manuel/acces/(\d+)$#', $path, $m)) {
        db()->prepare('UPDATE crm_mo_acces SET revoque = 1 WHERE id = ?')->execute([(int) $m[1]]);
        return ['ok' => true, 'magasins' => mo_magasins()];
    }
    return null;
}
