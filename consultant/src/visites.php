<?php
declare(strict_types=1);

// L'évaluation rapide de fin de visite : les six axes, le contrôle de ce qu'envoie la tablette.
require_once __DIR__ . '/visites_evaluation.php';
// L'équipe en poste, lue au planning et notée pendant la visite.
require_once __DIR__ . '/visites_equipe.php';
// L'audit des outils de gestion : la liste, le contrôle de ce qu'envoie la tablette, ce que le cockpit en lit tout seul.
require_once __DIR__ . '/visites_outils.php';
// Les formulaires dans TF Buddy (lot 2, 10/12/2026) : con_controle, les tâches en cache, les points résolus sans réseau.
require_once __DIR__ . '/visites_tfb.php';
// Le rapport automatique (lot 3, 10/12/2026) : l'accord d'enregistrement, les tranches d'audio, leur transcription.
require_once __DIR__ . '/visites_audio.php';
// Les questions écrites d'un type, mises en forme ou proposées par Claude (17/12/2026, assistant des types, étape 2).
require_once __DIR__ . '/visites_questions_ia.php';

/**
 * Visites terrain — l'application du consultant (PWA `visites/`).
 *
 * Trois acteurs, un seul serveur : le consultant planifie et fait la visite
 * (agenda, fiche, tableau de bord de la boutique, checklist, review, plan
 * d'action), le franchisé reçoit ses actions et envoie la photo de la
 * correction, l'admin (Sam) valide ou renvoie, escalade, et lit la synthèse.
 *
 * Ce que l'API existante fournit déjà, on le relit — jamais recopié :
 *   CA de la semaine et objectif   /exploitation/jour     (ERP, 🟢 API)
 *   note et avis Google            /reputation            (Google, 🟢 API)
 *   non-conformités du panel       /pwa/tasks/nc          (panel, 🟢 API)
 *   notifications                  push.php (pushDiffuser), Smtp
 * Ce qui n'existait pas vit ici : la visite, ses points, ses photos, le plan
 * d'action et ses transitions, le rapport mystery shopper, l'effectif.
 *
 * Toutes les écritures portent un `client_id` posé par l'appareil : la file
 * hors-ligne de l'application rejoue sans doublon.
 */

const VI_STATUTS_VISITE = ['planifiee', 'confirmee', 'en_cours', 'terminee', 'annulee'];
const VI_MOTIFS         = ['reguliere', 'asap', 'due', 'revisite'];
const VI_MODULES        = ['produit', 'hygiene', 'visuel', 'planogramme', 'assortiment', 'msp'];
const VI_PRIORITES      = ['P0', 'P1', 'P2'];
const VI_ASSIGNES       = ['franchise', 'equipe', 'consultant', 'admin'];
// « propose » : un point écrit sur la tablette, qui attend l'envoi du rapport au bureau ;
// « interne » : un point que le bureau a gardé pour lui à l'envoi (suivi.php).
const VI_STATUTS_PLAN   = ['ouvert', 'attente', 'valide', 'reprendre', 'ferme', 'escalade', 'propose', 'interne'];
// Deux signatures en fin de visite (26/10/2026) : « signature » le franchisé, « sig_consultant » le consultant.
const VI_GENRES_PHOTO   = ['jour_facade', 'jour_interieur', 'jour_arriere', 'point', 'avant', 'apres', 'correction', 'msp', 'signature', 'sig_consultant', 'avant_visio', 'preuve'];
const VI_ROLES          = ['consultant', 'franchise', 'admin'];

/**
 * Ce que seule la présence sur place donne — et que la review recueille :
 * voir la réalité (l'énergie de l'équipe, l'exécution face au protocole, le
 * client qui sort satisfait ou non), nommer le vrai problème quand le chiffre
 * ou la qualité baisse, et une recommandation qui a du crédit parce qu'elle
 * a été vue, mesurée, touchée.
 */
const VI_EXECUTION = ['', 'standards', 'raccourcis', 'ecarts'];        // standards appliqués / quelques raccourcis / écarts fréquents
const VI_CLIENTS   = ['', 'satisfaits', 'mitiges', 'insatisfaits'];     // ce qu'on voit à la sortie
function viCausesDiag(): array
{
    return ['production' => 'Production mal synchronisée', 'equipe' => 'Équipe démotivée', 'decor' => 'Décor, ambiance qui n’invite pas',
        'prix' => 'Prix mal positionnés', 'appro' => 'Approvisionnement, ruptures', 'accueil' => 'Accueil, vente', 'hygiene' => 'Hygiène, propreté', 'autre' => 'Autre'];
}

/**
 * Qui peut faire passer un plan d'action d'un statut à l'autre. Le franchisé
 * ne fait qu'envoyer sa correction ; l'admin valide, renvoie, escalade, ferme ;
 * le consultant crée, confirme sur place (ferme), escalade — et peut valider
 * lui-même une correction vue en boutique.
 */
const VI_TRANSITIONS = [
    'franchise'  => ['ouvert' => ['attente'], 'reprendre' => ['attente']],
    'admin'      => ['ouvert' => ['escalade', 'ferme', 'attente'], 'attente' => ['valide', 'reprendre'],
                     'reprendre' => ['escalade', 'attente'], 'valide' => ['ferme'], 'escalade' => ['ouvert', 'ferme']],
    'consultant' => ['ouvert' => ['escalade', 'ferme', 'attente'], 'attente' => ['valide', 'reprendre'],
                     'reprendre' => ['escalade', 'attente'], 'valide' => ['ferme'], 'escalade' => ['ouvert', 'ferme']],
];

/* --- tables ------------------------------------------------------------------ */

function ensureVisites(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    Db::exec('CREATE TABLE IF NOT EXISTS con_visite (
        id INT AUTO_INCREMENT PRIMARY KEY,
        client_id VARCHAR(40) NULL,
        shop_id VARCHAR(32) NOT NULL,
        consultant_id VARCHAR(32) NOT NULL DEFAULT \'\',
        consultant_nom VARCHAR(120) NOT NULL DEFAULT \'\',
        prevu_le DATE NOT NULL,
        debut_h VARCHAR(5) NOT NULL DEFAULT \'09:00\',
        duree_min SMALLINT NOT NULL DEFAULT 90,
        motif VARCHAR(12) NOT NULL DEFAULT \'reguliere\',
        statut VARCHAR(12) NOT NULL DEFAULT \'planifiee\',
        commence_a DATETIME NULL,
        termine_a DATETIME NULL,
        sentiment TINYINT NULL,
        meteo TINYINT NULL,
        positif TEXT NULL,
        notes TEXT NULL,
        execution VARCHAR(12) NULL,
        clients VARCHAR(12) NULL,
        causes TEXT NULL,
        diagnostic TEXT NULL,
        reco TEXT NULL,
        cree_le DATETIME NOT NULL,
        maj_le DATETIME NOT NULL,
        UNIQUE KEY u_client (client_id),
        KEY k_shop (shop_id, prevu_le),
        KEY k_cons (consultant_id, prevu_le)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS con_visite_point (
        id INT AUTO_INCREMENT PRIMARY KEY,
        visite_id INT NOT NULL,
        module VARCHAR(12) NOT NULL,
        point_ref VARCHAR(60) NOT NULL,
        libelle VARCHAR(190) NOT NULL DEFAULT \'\',
        etat VARCHAR(4) NOT NULL DEFAULT \'\',
        note TINYINT NULL,
        valeur SMALLINT NULL,
        commentaire TEXT NULL,
        causes TEXT NULL,
        reponse TEXT NULL,
        maj_le DATETIME NOT NULL,
        UNIQUE KEY u_point (visite_id, point_ref)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS con_visite_photo (
        id INT AUTO_INCREMENT PRIMARY KEY,
        client_id VARCHAR(40) NULL,
        visite_id INT NULL,
        shop_id VARCHAR(32) NOT NULL,
        plan_id INT NULL,
        point_ref VARCHAR(60) NULL,
        genre VARCHAR(20) NOT NULL DEFAULT \'point\',
        chemin VARCHAR(255) NOT NULL,
        prise_a DATETIME NOT NULL,
        lat DECIMAL(9,6) NULL,
        lng DECIMAL(9,6) NULL,
        largeur SMALLINT NULL,
        hauteur SMALLINT NULL,
        octets INT NULL,
        par VARCHAR(20) NOT NULL DEFAULT \'consultant\',
        UNIQUE KEY u_client (client_id),
        KEY k_visite (visite_id),
        KEY k_shop (shop_id, prise_a),
        KEY k_plan (plan_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS con_visite_action (
        id INT AUTO_INCREMENT PRIMARY KEY,
        client_id VARCHAR(40) NULL,
        shop_id VARCHAR(32) NOT NULL,
        visite_id INT NULL,
        point_ref VARCHAR(60) NULL,
        titre VARCHAR(190) NOT NULL,
        detail TEXT NULL,
        priorite CHAR(2) NOT NULL DEFAULT \'P1\',
        assigne VARCHAR(12) NOT NULL DEFAULT \'franchise\',
        echeance DATE NULL,
        statut VARCHAR(12) NOT NULL DEFAULT \'ouvert\',
        retour TEXT NULL,
        escalade_motif TEXT NULL,
        photo_id INT NULL,
        cree_par VARCHAR(120) NOT NULL DEFAULT \'\',
        cree_le DATETIME NOT NULL,
        maj_le DATETIME NOT NULL,
        ferme_le DATETIME NULL,
        UNIQUE KEY u_client (client_id),
        KEY k_shop (shop_id, statut),
        KEY k_visite (visite_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    // Une action peut servir une campagne marketing : le plan d'action du
    // franchisé montre alors les clients de la campagne face au N-1 et à
    // l'objectif. Colonne ajoutée après coup, sur une table déjà en place.
    try {
        $col = Db::row("SELECT COUNT(*) n FROM information_schema.columns
                         WHERE table_schema = DATABASE() AND table_name = 'con_visite_action' AND column_name = 'campagne_id'");
        if ((int) ($col['n'] ?? 0) === 0) { Db::exec('ALTER TABLE con_visite_action ADD COLUMN campagne_id INT NULL'); }
    } catch (PDOException $e) { /* base sans information_schema (banc) : la colonne est dans le CREATE */ }
    Db::exec('CREATE TABLE IF NOT EXISTS con_visite_action_evt (
        id INT AUTO_INCREMENT PRIMARY KEY,
        plan_id INT NOT NULL,
        quand DATETIME NOT NULL,
        qui VARCHAR(120) NOT NULL DEFAULT \'\',
        de_statut VARCHAR(12) NULL,
        vers_statut VARCHAR(12) NOT NULL,
        commentaire TEXT NULL,
        photo_id INT NULL,
        KEY k_plan (plan_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS con_msp (
        id INT AUTO_INCREMENT PRIMARY KEY,
        shop_id VARCHAR(32) NOT NULL,
        mois CHAR(7) NOT NULL,
        total DECIMAL(5,1) NULL,
        rubriques TEXT NULL,
        commentaires TEXT NULL,
        fichier VARCHAR(255) NULL,
        par VARCHAR(120) NOT NULL DEFAULT \'\',
        le DATETIME NOT NULL,
        UNIQUE KEY u_mois (shop_id, mois)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS con_equipe_releve (
        id INT AUTO_INCREMENT PRIMARY KEY,
        shop_id VARCHAR(32) NOT NULL,
        releve_le DATE NOT NULL,
        effectif TINYINT NULL,
        prevu TINYINT NULL,
        departs TINYINT NULL,
        par VARCHAR(120) NOT NULL DEFAULT \'\',
        KEY k_shop (shop_id, releve_le)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    // Les colonnes de la review arrivées après la table : ajoutées si elles manquent.
    $manque = true;
    try { $manque = Db::row("SHOW COLUMNS FROM con_visite LIKE 'reco'") === null; } catch (Throwable $e) { /* pas MySQL : on tente l'ajout */ }
    if ($manque) {
        foreach (['execution VARCHAR(12) NULL', 'clients VARCHAR(12) NULL', 'causes TEXT NULL', 'diagnostic TEXT NULL', 'reco TEXT NULL'] as $col) {
            try { Db::exec('ALTER TABLE con_visite ADD COLUMN ' . $col); } catch (Throwable $e) { /* déjà là */ }
        }
    }
    // La météo du franchisé en fin de contrôle (12/10/2026) : 1 orage … 5 grand soleil.
    $sansMeteo = true;
    try { $sansMeteo = Db::row("SHOW COLUMNS FROM con_visite LIKE 'meteo'") === null; } catch (Throwable $e) { /* pas MySQL : on tente l'ajout */ }
    if ($sansMeteo) { try { Db::exec('ALTER TABLE con_visite ADD COLUMN meteo TINYINT NULL'); } catch (Throwable $e) { /* déjà là */ } }
    // La réponse d'une question générique (26/10/2026, src/visites_questions.php) : le choix, les choix, le nombre, le texte.
    $sansReponse = true;
    try { $sansReponse = Db::row("SHOW COLUMNS FROM con_visite_point LIKE 'reponse'") === null; } catch (Throwable $e) { /* pas MySQL : on tente l'ajout */ }
    if ($sansReponse) { try { Db::exec('ALTER TABLE con_visite_point ADD COLUMN reponse TEXT NULL AFTER causes'); } catch (Throwable $e) { /* déjà là */ } }
    // Le score de la visite, figé quand elle se termine (26/10/2026) : changer un poids ne réécrit pas l'historique.
    $sansScore = true;
    try { $sansScore = Db::row("SHOW COLUMNS FROM con_visite LIKE 'score'") === null; } catch (Throwable $e) { /* pas MySQL : on tente l'ajout */ }
    if ($sansScore) { try { Db::exec('ALTER TABLE con_visite ADD COLUMN score TEXT NULL'); } catch (Throwable $e) { /* déjà là */ } }
    // L'évaluation rapide de fin de visite (05/11/2026) : six notes de 1 à 5 et leur commentaire, en JSON (viEvaluation).
    $sansEval = true;
    try { $sansEval = Db::row("SHOW COLUMNS FROM con_visite LIKE 'evaluation'") === null; } catch (Throwable $e) { /* pas MySQL : on tente l'ajout */ }
    if ($sansEval) { try { Db::exec('ALTER TABLE con_visite ADD COLUMN evaluation TEXT NULL'); } catch (Throwable $e) { /* déjà là */ } }
    // Les repères posés sur une photo à la tablette (05/11/2026, comme dans Contrôle des tâches) : cadres numérotés, gravité, remarque.
    $sansRep = true;
    try { $sansRep = Db::row("SHOW COLUMNS FROM con_visite_photo LIKE 'reperes'") === null; } catch (Throwable $e) { /* pas MySQL : on tente l'ajout */ }
    if ($sansRep) { try { Db::exec('ALTER TABLE con_visite_photo ADD COLUMN reperes TEXT NULL'); } catch (Throwable $e) { /* déjà là */ } }
    // L'équipe en poste notée pendant la visite (05/11/2026) : JSON (viPersonnel).
    $sansPers = true;
    try { $sansPers = Db::row("SHOW COLUMNS FROM con_visite LIKE 'personnel'") === null; } catch (Throwable $e) { /* pas MySQL : on tente l'ajout */ }
    if ($sansPers) { try { Db::exec('ALTER TABLE con_visite ADD COLUMN personnel TEXT NULL'); } catch (Throwable $e) { /* déjà là */ } }
    // L'audit des outils de gestion (17/11/2026) : le verdict de chaque outil, sa remarque, le rappel lu, en JSON (viOutils).
    $sansOutils = true;
    try { $sansOutils = Db::row("SHOW COLUMNS FROM con_visite LIKE 'outils'") === null; } catch (Throwable $e) { /* pas MySQL : on tente l'ajout */ }
    if ($sansOutils) { try { Db::exec('ALTER TABLE con_visite ADD COLUMN outils TEXT NULL'); } catch (Throwable $e) { /* déjà là */ } }
    // Le jeton de l'horloge : lu en base par bin/visites_cron.sh à chaque appel.
    Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = value',
        ['visitesJeton', json_encode(bin2hex(random_bytes(24)))]);
    // Le suivi des franchisés (rapport, préparation, annoncée) ajoute ses colonnes à la visite.
    if (function_exists('ensureSuivi')) { ensureSuivi(); }
}

function viSettingSet(string $cle, mixed $valeur): void
{
    Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
        [$cle, json_encode($valeur, JSON_UNESCAPED_UNICODE)]);
}

/* --- référentiels ------------------------------------------------------------ */

/** La checklist par défaut : cinq modules, des points nommés, une cible. */
function viChecklistDefaut(): array
{
    return [
        ['id' => 'produit', 'nom' => 'Produit', 'points' => [
            ['ref' => 'pain', 'libelle' => 'Pain blanc — tête, croûte, cuisson', 'photo' => true],
            ['ref' => 'viennoiserie', 'libelle' => 'Croissants — feuilletage, température', 'photo' => true],
            ['ref' => 'sables', 'libelle' => 'Sablés et biscuits — fraîcheur', 'photo' => false],
            ['ref' => 'tartes', 'libelle' => 'Tartes — aspect, fraîcheur', 'photo' => true],
            ['ref' => 'sandwiches', 'libelle' => 'Sandwiches — garniture, fraîcheur', 'photo' => false]]],
        ['id' => 'hygiene', 'nom' => 'Hygiène', 'points' => [
            ['ref' => 'sol', 'libelle' => 'Sol zone production propre', 'photo' => false],
            ['ref' => 'frigo', 'libelle' => 'Frigo vitrine ≤ 4 °C (photo du thermomètre)', 'photo' => true],
            ['ref' => 'arriere', 'libelle' => 'Zone arrière et réserve', 'photo' => true],
            ['ref' => 'sanitaires', 'libelle' => 'Sanitaires, lave-mains, savon', 'photo' => false],
            ['ref' => 'tenues', 'libelle' => 'Tenues, cheveux, gants', 'photo' => false]]],
        ['id' => 'visuel', 'nom' => 'Visuel', 'points' => [
            ['ref' => 'facade', 'libelle' => 'Façade, enseigne, vitrine', 'photo' => true],
            ['ref' => 'interieur', 'libelle' => 'Intérieur, propreté visible, éclairage', 'photo' => true],
            ['ref' => 'prix', 'libelle' => 'Affichage des prix complet', 'photo' => false],
            ['ref' => 'plv', 'libelle' => 'PLV et promotions du moment en place', 'photo' => false]]],
        ['id' => 'planogramme', 'nom' => 'Planogramme', 'points' => [
            ['ref' => 'comptoir_pains', 'libelle' => 'Comptoir pains', 'photo' => true, 'pct' => true],
            ['ref' => 'comptoir_viennoiserie', 'libelle' => 'Comptoir viennoiserie', 'photo' => true, 'pct' => true],
            ['ref' => 'comptoir_tartes', 'libelle' => 'Comptoir tartes et sablés', 'photo' => true, 'pct' => true]]],
        // L'assortiment se contrôle après le planogramme : le comptoir dit où
        // chaque référence va, l'assortiment dit lesquelles doivent y être. Ce
        // que le cockpit sait déjà (obligatoires sans place, obligatoires
        // jamais passées en caisse) s'affiche au-dessus du module ; ces points
        // enregistrent ce que seul l'oeil sur place peut constater.
        ['id' => 'assortiment', 'nom' => 'Assortiment', 'points' => [
            ['ref' => 'obligatoires', 'libelle' => 'Références obligatoires toutes présentes en rayon', 'photo' => true],
            ['ref' => 'ruptures', 'libelle' => 'Ruptures du jour — cause connue, parade en place', 'photo' => false],
            ['ref' => 'etiquettes', 'libelle' => 'Étiquettes et prix conformes au référentiel', 'photo' => true]]],
        ['id' => 'msp', 'nom' => 'Mystery shopper', 'points' => [
            ['ref' => 'msp_hygiene', 'libelle' => 'Hygiène : ce que le rapport a relevé est corrigé', 'photo' => false],
            ['ref' => 'msp_accueil', 'libelle' => 'Accueil : conforme au rapport', 'photo' => false],
            ['ref' => 'msp_ambiance', 'libelle' => 'Ambiance : bruit, musique, propreté visible', 'photo' => false]]],
    ];
}

function viCausesPlano(): array
{
    return ['deplace' => 'Produits déplacés', 'vide' => 'Emplacements vides', 'surstock' => 'Surstock', 'promo' => 'Promo en cours', 'rupture' => 'Rupture'];
}

/** Le formulaire TF Buddy de la régulière (lot 2), lu dans le réglage `visitesTypes` sans vcTypes ; null si elle n'en a pas. */
function viFormulaireReguliere(): ?array
{
    foreach ((array) setting('visitesTypes', null) as $t) {
        if (is_array($t) && ($t['code'] ?? null) === 'reguliere') { $f = vtFormulaireNormalise($t['formulaire'] ?? null); return $f !== [] ? $f : null; }
    }
    return null;
}

/** La checklist de la régulière pour la tablette et le score : son formulaire TF Buddy s'il en a un (sans réseau), sinon la liste standard. */
function viChecklist(): array
{
    $f = viFormulaireReguliere();
    return $f !== null ? vtChecklist($f) : viChecklistStandard();
}

/**
 * La liste standard de la régulière (`visitesChecklist`, sinon la liste livrée) : ce que les réglages montrent et écrivent.
 * Elle reste telle quelle quand la régulière a un formulaire TF Buddy, et reprend la main s'il est retiré.
 */
function viChecklistStandard(): array
{
    $c = setting('visitesChecklist', null);
    $cl = is_array($c) && $c ? $c : viChecklistDefaut();
    // Chaque question avec son type (l'ancien `pct` en devient un), et le néerlandais livré là où il manque.
    $out = [];
    foreach ($cl as $m) { if (is_array($m) && ($m['id'] ?? '') !== '') { $out[] = viModuleNormalise($m, (string) $m['id']); } }
    return viAvecNl($out);
}

/** Les questions des photos du jour (src/visites_questions.php, viPhotosNormalise), communes à tous les types. */
function viPhotos(): array
{
    return viPhotosNormalise(setting('visitesPhotos', null));
}

/** La charte de communication (src/visites_questions.php, viCharteNormalise) : un support par question, Oui / Non et photo. */
function viCharte(): array
{
    return viCharteNormalise(setting('visitesCharte', null));
}

function viSeuilsDefaut(): array
{
    return [
        'p0Jours' => 3,        // un P0 ouvert plus longtemps : rouge
        'escaladeJours' => 2,  // au-delà de l'échéance : escalade automatique
        'googleCible' => 4.5,  // sous la cible : orange ; sous cible − googleRouge : rouge
        'googleRouge' => 0.5,
        'planoOrange' => 80,   // conformité planogramme en %
        'planoRouge' => 60,
        'caOrange' => 10,      // CA de la semaine sous l'objectif de x % : orange…
        'caSeul' => false,     // …seulement si ce réglage est vrai (sinon le CA colore la carte)
        'mspAlerte' => 12,     // une rubrique MSP sous ce score /20 : rouge
        'b2bMax' => 40,        // la part B2B du CA au plus (%), lue à la visite (structure du CA par canal)
        'etapeAuto' => true,   // contrôle guidé : une étape remplie (photos, checklist, contrôles du jour) passe d'elle-même à la suivante
        // Contrôle guidé : les étapes bloquantes, étape par étape (clé → vrai/faux ; « mod:* » pour les modules de checklist
        // sans réglage propre). Une étape bloquante pas encore remplie empêche d'aller plus loin. Vide : les choix livrés
        // (visites.js, BLOQUE_DEFAUT). Les étapes à lire ne bloquent jamais.
        'etapesBloquantes' => [],
        // Contrôle guidé : le sens de la visite, l'ordre des six temps (clés séparées par des virgules ; vide : extérieur,
        // intérieur, suivi de projet, analyse, développement, météo et fin). Réglé par glisser-déposer.
        'ordreTemps' => '',
        'visiteJours' => 7,    // fréquence de visite par défaut
        'rappelJ1' => '18:00',
        'rappelJour' => '07:00',
        'syntheseHeure' => '07:00',
        'mails' => false,      // les mails (rappels, synthèse) ne partent que si vrai
        'mailSynthese' => '',
        'invitations' => true, // l'invitation .ics au consultant quand une visite est planifiée, déplacée, annulée (SMTP requis)
        'notePanel' => false,  // à la clôture d'une visite, une note de type VISIT déposée dans le panel
    ];
}

function viSeuils(): array
{
    $s = setting('visitesSeuils', []);
    return array_merge(viSeuilsDefaut(), is_array($s) ? $s : []);
}

/** La fréquence de visite par boutique (jours), sinon le défaut. */
function viFrequence(string $shop): int
{
    // Le cadre de visite (visites_cadre.php) dit combien de visites par mois : il prime sur la fréquence en jours.
    if (function_exists('vcFrequenceJours') && ($j = vcFrequenceJours($shop)) !== null) { return $j; }
    $f = setting('visitesFrequence', []);
    $v = is_array($f) ? (int) ($f[$shop] ?? 0) : 0;
    return $v > 0 ? $v : (int) viSeuils()['visiteJours'];
}

/* --- lectures de l'existant --------------------------------------------------- */

function viMagasins(): array
{
    static $m = null;
    if ($m !== null) { return $m; }
    $m = [];
    foreach (ep_stores() as $s) {
        if (($s['status'] ?? '') !== 'Ouvert') { continue; }
        $nom = (string) $s['nom'];
        $court = str_contains($nom, ' - ') ? trim(substr($nom, strrpos($nom, ' - ') + 3)) : $nom;
        $m[(string) $s['id']] = ['id' => (string) $s['id'], 'nom' => $nom, 'court' => $court, 'ville' => (string) ($s['zone'] ?? ''), 'fr' => (string) ($s['fr'] ?? '')];
    }
    return $m;
}

function viConsultants(): array
{
    static $c = null;
    if ($c !== null) { return $c; }
    $c = [];
    try {
        foreach (ep_consultants() as $x) { $c[] = ['id' => (string) $x['id'], 'nom' => (string) $x['nom'], 'email' => $x['email'] ?? null]; }
    } catch (Throwable $e) { $c = []; }
    return $c;
}

function viConsultantNom(string $id): string
{
    foreach (viConsultants() as $c) { if ($c['id'] === $id) { return $c['nom']; } }
    return $id;
}

/** CA de la semaine en cours, par boutique : somme des jours passés et du jour. */
function viCa(): array
{
    static $ca = null;
    if ($ca !== null) { return $ca; }
    $ca = [];
    try {
        $j = ep_exploitation_jour();
        foreach ($j['magasins'] ?? [] as $m) {
            $tot = 0.0; $obj = 0.0; $jours = 0; $serie = [];
            foreach ($m['semaine'] ?? [] as $d) {
                $vu = !empty($d['passe']) || !empty($d['aujourdhui']);
                $serie[] = ['date' => $d['date'], 'ca' => $d['ca'] ?? null, 'objectif' => $d['objectif'] ?? null, 'vu' => $vu, 'ouvert' => $d['ouvert'] ?? true];
                if ($vu && !empty($d['ouvert'])) { $tot += (float) ($d['ca'] ?? 0); $obj += (float) ($d['objectif'] ?? 0); $jours++; }
            }
            $ca[(string) $m['shopId']] = ['ca' => round($tot), 'objectif' => round($obj), 'jours' => $jours,
                'pct' => $obj > 0 ? round(($tot - $obj) / $obj * 100) : null,
                'caDelta' => $m['caDelta'] ?? null, 'serie' => $serie, 'source' => 'api'];
        }
    } catch (Throwable $e) { /* l'ERP est absent : les cartes le disent */ }
    return $ca;
}

function viGoogle(): array
{
    static $g = null;
    if ($g !== null) { return $g; }
    $g = [];
    try {
        $r = ep_reputation();
        $limite = date('Y-m-d', strtotime('-30 days'));
        foreach ($r['magasins'] ?? [] as $m) {
            $faibles = 0; $derniers = [];
            foreach ($m['derniers'] ?? [] as $d) {
                if ((int) ($d['note'] ?? 5) <= 2 && (string) ($d['le'] ?? '') >= $limite) { $faibles++; }
                // Le texte Google n'est pas recopié : la note, la date, un extrait court.
                $derniers[] = ['note' => $d['note'] ?? null, 'le' => $d['le'] ?? null, 'extrait' => mb_substr((string) ($d['texte'] ?? ''), 0, 90)];
            }
            $g[(string) $m['id']] = ['note' => $m['note'] ?? null, 'avis' => $m['avis'] ?? null, 'faibles' => $faibles,
                'derniers' => array_slice($derniers, 0, 5), 'synchro' => $m['synchro'] ?? null, 'cible' => $r['cible'] ?? 4.5, 'source' => 'api'];
        }
    } catch (Throwable $e) { /* pas de réputation : rien */ }
    return $g;
}

/** Les non-conformités du panel sur 30 jours — un appel au panel, à la demande. */
function viNc(string $shop): array
{
    $sauve = $_GET;
    $_GET = ['shop' => $shop, 'du' => date('Y-m-d', strtotime('-30 days')), 'au' => date('Y-m-d')];
    try {
        $r = ep_pwa_tasks_nc();
    } catch (Throwable $e) {
        $r = ['indispo' => true];
    } finally { $_GET = $sauve; }
    if (!empty($r['indispo']) || !isset($r['nc'])) { return ['indispo' => true, 'ouvertes' => null, 'total' => null, 'liste' => []]; }
    $ouvertes = 0; $liste = [];
    foreach ($r['nc'] as $n) {
        $suite = $n['suite'] ?? null;
        $corrigee = is_array($suite) && !empty($suite['conforme']);
        if (!$corrigee) { $ouvertes++; }
        $liste[] = ['tache' => $n['tache'] ?? '', 'jour' => $n['jour'] ?? null, 'note' => $n['note'] ?? null,
            'recidive' => $n['recidive'] ?? null, 'corrigee' => $corrigee, 'commentaire' => mb_substr((string) ($n['comment'] ?? ''), 0, 120)];
    }
    return ['indispo' => false, 'ouvertes' => $ouvertes, 'total' => count($r['nc']), 'seuil' => $r['seuil'] ?? 4,
        'liste' => array_slice(array_reverse($liste), 0, 6), 'source' => 'api'];
}

/* --- lectures locales --------------------------------------------------------- */

function viVisiteLigne(array $v): array
{
    return ['id' => (int) $v['id'], 'client_id' => $v['client_id'], 'shop' => (string) $v['shop_id'],
        'consultant' => $v['consultant_id'], 'consultantNom' => $v['consultant_nom'],
        'prevu_le' => $v['prevu_le'], 'debut_h' => $v['debut_h'], 'duree_min' => (int) $v['duree_min'],
        'motif' => $v['motif'], 'statut' => $v['statut'], 'commence_a' => $v['commence_a'], 'termine_a' => $v['termine_a'],
        'sentiment' => $v['sentiment'] !== null ? (int) $v['sentiment'] : null, 'positif' => $v['positif'], 'notes' => $v['notes'],
        'meteo' => isset($v['meteo']) && $v['meteo'] !== null ? (int) $v['meteo'] : null,
        'execution' => $v['execution'] ?? null, 'clients' => $v['clients'] ?? null,
        'causes' => !empty($v['causes']) ? (json_decode((string) $v['causes'], true) ?: []) : [],
        'diagnostic' => $v['diagnostic'] ?? null, 'reco' => $v['reco'] ?? null,
        'type' => (string) (($v['type_code'] ?? '') ?: 'reguliere'), 'ics_seq' => (int) ($v['ics_seq'] ?? 0),
        'maj_le' => $v['maj_le'],
        // Sur place ou en visio, le lien de la visio, la checklist gardée en copie à la création (visites_cadre.php, vcChecklistAGeler).
        'mode' => (string) (($v['mode'] ?? '') ?: 'sur_place'), 'visioLien' => ($v['visio_lien'] ?? '') !== '' ? ($v['visio_lien'] ?? null) : null,
        'checklist' => !empty($v['checklist']) ? (json_decode((string) $v['checklist'], true) ?: null) : null,
        // Le score figé à la fin de la visite (viScoreFiger) : la tablette le compare à celui de la visite en cours, avant de signer.
        'score' => !empty($v['score']) ? (json_decode((string) $v['score'], true) ?: null) : null,
        // Le suivi des franchisés : annoncée ou inopinée, la préparation envoyée sur la tablette, le rapport.
        'annoncee' => function_exists('suAnnoncee') ? suAnnoncee($v) : true,
        'prep' => !empty($v['prep_envoyee_le']) && function_exists('suPrep') ? suPrep($v) : null, 'prepEnvoyeeLe' => $v['prep_envoyee_le'] ?? null,
        'odjEnvoyeLe' => $v['odj_envoye_le'] ?? null, 'rapportStatut' => $v['rapport_statut'] ?? null,
        'rapportEnvoyeLe' => $v['rapport_envoye_le'] ?? null, 'rapportLuLe' => $v['rapport_lu_le'] ?? null,
        // Le CA sous le budget, noté avec le franchisé : pourquoi, trois pistes, l'horizon (visites_kpi.php, /visites/budget).
        'budgetCa' => !empty($v['budget_ca']) ? (json_decode((string) $v['budget_ca'], true) ?: null) : null,
        // L'évaluation rapide de fin de visite : six notes de 1 à 5, leur commentaire (viEvaluation).
        'evaluation' => !empty($v['evaluation']) ? (json_decode((string) $v['evaluation'], true) ?: null) : null,
        // L'équipe en poste, notée pendant la visite (viPersonnel) : interne au bureau.
        'personnel' => !empty($v['personnel']) ? (json_decode((string) $v['personnel'], true) ?: null) : null,
        // L'audit des outils de gestion (viOutils) : il part dans le rapport, avec le rappel.
        'outils' => !empty($v['outils']) ? (json_decode((string) $v['outils'], true) ?: null) : null,
        // Le rapport automatique (lot 3, 10/12/2026, visites_audio.php) : figé à la création ; l'accord d'enregistrement, l'état
        // de la transcription et les tranches d'audio reçues. Sans rapport automatique : false, et un accord vide.
        'rapportAuto' => !empty($v['rapport_auto']),
        'enreg' => function_exists('vaEnreg') ? vaEnreg($v) : ['accordLe' => null, 'accordPar' => null, 'statut' => null, 'tranches' => 0]];
}

/**
 * Le CA sous le budget, noté pendant la visite (26/10/2026) : le pourquoi (le consultant avec le franchisé), les trois
 * pistes de développement du franchisé, l'horizon (le mois prochain ou la fin du trimestre) et son échéance, les
 * écarts au moment de la note. null efface.
 */
function viBudgetCa(mixed $x, string $qui): ?array
{
    if (!is_array($x)) { return null; }
    $pistes = array_pad(array_slice(array_map(static fn ($p): string => mb_substr(trim((string) $p), 0, 190), array_values((array) ($x['pistes'] ?? []))), 0, 3), 3, '');
    $ecarts = [];
    foreach ((array) ($x['ecarts'] ?? []) as $k => $e) {
        if (in_array($k, ['semaine', 'mois', 'trimestre', 'annee'], true) && is_numeric($e)) { $ecarts[$k] = round((float) $e, 1); }
    }
    $out = ['pourquoi' => mb_substr(trim((string) ($x['pourquoi'] ?? '')), 0, 2000), 'pistes' => $pistes,
        'horizon' => in_array($x['horizon'] ?? null, ['mois', 'trimestre'], true) ? (string) $x['horizon'] : null,
        'echeance' => viDate($x['echeance'] ?? null), 'ecarts' => $ecarts, 'arrete' => viDate($x['arrete'] ?? null),
        'qui' => mb_substr($qui, 0, 120), 'le' => date('Y-m-d H:i:s')];
    $out['complet'] = $out['pourquoi'] !== '' && count(array_filter($pistes, static fn (string $p): bool => $p !== '')) === 3 && $out['horizon'] !== null;
    return $out;
}

function viPointLigne(array $p): array
{
    return ['visite_id' => (int) $p['visite_id'], 'module' => $p['module'], 'ref' => $p['point_ref'], 'libelle' => $p['libelle'],
        'etat' => $p['etat'], 'note' => $p['note'] !== null ? (int) $p['note'] : null, 'valeur' => $p['valeur'] !== null ? (int) $p['valeur'] : null,
        'commentaire' => $p['commentaire'], 'causes' => $p['causes'] ? (json_decode((string) $p['causes'], true) ?: []) : [],
        'reponse' => isset($p['reponse']) && $p['reponse'] !== null && $p['reponse'] !== '' ? json_decode((string) $p['reponse'], true) : null, 'maj_le' => $p['maj_le']];
}

function viPhotoLigne(array $p): array
{
    return ['id' => (int) $p['id'], 'client_id' => $p['client_id'], 'visite_id' => $p['visite_id'] !== null ? (int) $p['visite_id'] : null,
        'shop' => (string) $p['shop_id'], 'plan_id' => $p['plan_id'] !== null ? (int) $p['plan_id'] : null, 'ref' => $p['point_ref'],
        'genre' => $p['genre'], 'chemin' => $p['chemin'], 'prise_a' => $p['prise_a'], 'par' => $p['par'],
        // Les repères posés à la tablette : [{ n, x, y, l, h (fractions de la photo), niveau, txt }].
        'reperes' => !empty($p['reperes']) ? (json_decode((string) $p['reperes'], true) ?: []) : []];
}

function viPlanLigne(array $p): array
{
    $auj = date('Y-m-d');
    $ouvert = in_array($p['statut'], ['ouvert', 'reprendre', 'escalade'], true);
    $retard = $ouvert && $p['echeance'] !== null && $p['echeance'] < $auj
        ? (int) ((strtotime($auj) - strtotime((string) $p['echeance'])) / 86400) : 0;
    return ['id' => (int) $p['id'], 'client_id' => $p['client_id'], 'shop' => (string) $p['shop_id'],
        'visite_id' => $p['visite_id'] !== null ? (int) $p['visite_id'] : null, 'ref' => $p['point_ref'],
        'titre' => $p['titre'], 'detail' => $p['detail'], 'priorite' => $p['priorite'], 'assigne' => $p['assigne'],
        'echeance' => $p['echeance'], 'statut' => $p['statut'], 'retour' => $p['retour'], 'escalade_motif' => $p['escalade_motif'],
        'photo_id' => $p['photo_id'] !== null ? (int) $p['photo_id'] : null, 'cree_par' => $p['cree_par'], 'cree_le' => $p['cree_le'],
        'maj_le' => $p['maj_le'], 'ferme_le' => $p['ferme_le'], 'retard' => $retard,
        'campagne_id' => isset($p['campagne_id']) && $p['campagne_id'] !== null ? (int) $p['campagne_id'] : null,
        'age' => (int) ((time() - strtotime((string) $p['cree_le'])) / 86400),
        // Décidée en visio (18/12/2026, visio_reunion.php) : pour le franchisé ou le franchiseur, qui, son numéro PA-n.
        'pour' => ($p['pour'] ?? null) === 'franchiseur' ? 'franchiseur' : 'franchise', 'qui' => ($p['qui_nom'] ?? null) ?: null,
        'numero' => 'PA-' . (int) $p['id'], 'preuveLe' => $p['preuve_le'] ?? null];
}

function viPlans(?string $shop, int $joursFermes = 90): array
{
    $limite = date('Y-m-d H:i:s', strtotime("-{$joursFermes} days"));
    $sql = 'SELECT * FROM con_visite_action WHERE (statut <> \'ferme\' OR maj_le >= ?)';
    $args = [$limite];
    if ($shop !== null) { $sql .= ' AND shop_id = ?'; $args[] = $shop; }
    $sql .= ' ORDER BY FIELD(priorite, \'P0\', \'P1\', \'P2\'), echeance, id';
    return array_map('viPlanLigne', Db::rows($sql, $args));
}

function viMsp(?string $shop, int $n = 3): array
{
    // Un seul encodage du client mystère (24/10/2026) : la table du scoring, un rapport par passage.
    // Les rapports mensuels d'avant (con_msp) complètent les mois qu'elle n'a pas.
    $out = function_exists('suMspPourVisites') ? suMspPourVisites($shop, $n) : [];
    $sql = 'SELECT * FROM con_msp' . ($shop !== null ? ' WHERE shop_id = ?' : '') . ' ORDER BY mois DESC';
    foreach (Db::rows($sql, $shop !== null ? [$shop] : []) as $r) {
        $s = (string) $r['shop_id'];
        if (count($out[$s] ?? []) >= $n || in_array($r['mois'], array_column($out[$s] ?? [], 'mois'), true)) { continue; }
        $out[$s][] = ['id' => (int) $r['id'], 'shop' => $s, 'mois' => $r['mois'], 'total' => $r['total'] !== null ? (float) $r['total'] : null,
            'rubriques' => $r['rubriques'] ? (json_decode((string) $r['rubriques'], true) ?: []) : [],
            'commentaires' => $r['commentaires'], 'fichier' => $r['fichier'], 'par' => $r['par'], 'le' => $r['le'], 'source' => 'mois'];
    }
    foreach ($out as &$l) { usort($l, static fn ($a, $b) => strcmp((string) $b['mois'], (string) $a['mois'])); }
    unset($l);
    return $out;
}

function viEquipe(?string $shop): array
{
    $sql = 'SELECT * FROM con_equipe_releve' . ($shop !== null ? ' WHERE shop_id = ?' : '') . ' ORDER BY releve_le DESC, id DESC';
    $out = [];
    foreach (Db::rows($sql, $shop !== null ? [$shop] : []) as $r) {
        $s = (string) $r['shop_id'];
        if (isset($out[$s])) { continue; }
        $out[$s] = ['effectif' => $r['effectif'] !== null ? (int) $r['effectif'] : null, 'prevu' => $r['prevu'] !== null ? (int) $r['prevu'] : null,
            'departs' => $r['departs'] !== null ? (int) $r['departs'] : null, 'releve_le' => $r['releve_le'], 'par' => $r['par'], 'source' => 'local'];
    }
    return $out;
}

/** Conformité planogramme de la dernière visite terminée : moyenne des % saisis. */
function viPlano(string $shop): ?array
{
    $v = Db::row('SELECT id, prevu_le FROM con_visite WHERE shop_id = ? AND statut = \'terminee\' ORDER BY prevu_le DESC, id DESC LIMIT 1', [$shop]);
    if ($v === null) { return null; }
    $pts = Db::rows('SELECT valeur, causes FROM con_visite_point WHERE visite_id = ? AND module = \'planogramme\' AND valeur IS NOT NULL', [(int) $v['id']]);
    if (!$pts) { return null; }
    $sum = 0; $ruptures = 0;
    foreach ($pts as $p) { $sum += (int) $p['valeur']; if (str_contains((string) $p['causes'], 'rupture')) { $ruptures++; } }
    return ['pct' => (int) round($sum / count($pts)), 'ruptures' => $ruptures, 'le' => $v['prevu_le'], 'source' => 'local'];
}

/** Le feu de la boutique, et pourquoi — la première règle qui s'applique gagne. */
function viFeu(string $shop, array $ca, array $google, array $plans, ?array $plano, array $msp, ?string $derniereVisite, ?string $prochaine): array
{
    $s = viSeuils();
    $rouge = []; $orange = [];
    $auj = date('Y-m-d');
    foreach ($plans as $p) {
        if ($p['shop'] !== $shop || !in_array($p['statut'], ['ouvert', 'reprendre', 'escalade'], true)) { continue; }
        if ($p['priorite'] === 'P0' && $p['statut'] === 'escalade') { $rouge[] = 'P0 escaladé : ' . $p['titre']; }
        elseif ($p['priorite'] === 'P0' && $p['age'] > (int) $s['p0Jours']) { $rouge[] = 'P0 ouvert depuis ' . $p['age'] . ' j : ' . $p['titre']; }
        elseif ($p['priorite'] === 'P0') { $orange[] = 'P0 ouvert : ' . $p['titre']; }
        elseif ($p['priorite'] === 'P1') { $orange[] = 'P1 ouvert : ' . $p['titre']; }
    }
    $g = $google[$shop] ?? null;
    if ($g && $g['note'] !== null) {
        $cible = (float) ($s['googleCible'] ?? 4.5);
        if ((float) $g['note'] < $cible - (float) $s['googleRouge']) { $rouge[] = 'Google ' . number_format((float) $g['note'], 1, ',', '') . ' sous ' . number_format($cible - (float) $s['googleRouge'], 1, ',', ''); }
        elseif ((float) $g['note'] < $cible) { $orange[] = 'Google ' . number_format((float) $g['note'], 1, ',', '') . ' sous la cible ' . number_format($cible, 1, ',', ''); }
        if ($g['faibles'] >= 2) { $orange[] = $g['faibles'] . ' avis ≤ 2/5 sur 30 jours'; }
    }
    if ($plano) {
        if ($plano['pct'] < (int) $s['planoRouge']) { $rouge[] = 'Planogramme ' . $plano['pct'] . ' %'; }
        elseif ($plano['pct'] < (int) $s['planoOrange']) { $orange[] = 'Planogramme ' . $plano['pct'] . ' %'; }
    }
    $m = $msp[$shop][0] ?? null;
    if ($m) {
        foreach ($m['rubriques'] as $nom => $val) {
            if (is_numeric($val) && (float) $val < (float) $s['mspAlerte']) { $rouge[] = 'MSP ' . $nom . ' ' . $val . '/20'; }
        }
    }
    $c = $ca[$shop] ?? null;
    if ($c && $c['pct'] !== null && $c['pct'] <= -(int) $s['caOrange'] && !empty($s['caSeul'])) { $orange[] = 'CA ' . $c['pct'] . ' % vs objectif'; }
    $due = null;
    if ($prochaine === null) {
        $freq = viFrequence($shop);
        $ref = $derniereVisite ?? null;
        if ($ref === null || strtotime($ref) < strtotime("-{$freq} days")) {
            $due = $ref === null ? 'jamais visitée' : 'visite due depuis ' . (int) ((time() - strtotime($ref)) / 86400 - $freq) . ' j';
            $orange[] = $due;
        }
    }
    $feu = $rouge ? 'rouge' : ($orange ? 'orange' : 'vert');
    return ['feu' => $feu, 'motifs' => array_values(array_unique(array_merge($rouge, $orange))), 'due' => $due];
}

/* --- l'application ------------------------------------------------------------ */

function viRole(): array
{
    $role = (string) ($_GET['role'] ?? '');
    $shop = trim((string) ($_GET['shop'] ?? ''));
    if ($shop !== '' && $role === '') { $role = 'franchise'; }
    if (!in_array($role, VI_ROLES, true)) { $role = 'consultant'; }
    return [$role, $shop !== '' ? $shop : null, trim((string) ($_GET['id'] ?? ''))];
}

/**
 * GET /visites/campagnes?shop=3 — les campagnes marketing du magasin, avec leur
 * objectif de CLIENTS : le N-1 aligné au même jour de semaine (−364 jours),
 * l'objectif (le « + x % » de la campagne, par le calcul marketing
 * mktEffetAttendu — la même cible que la note et que Budget × Campagnes), et
 * les clients faits, jour par jour. C'est la carte « Objectif de campagne »
 * du plan d'action, et le graphique de chaque action liée à une campagne.
 *
 * Fenêtre : finies depuis moins de 60 jours, en cours, ou qui commencent dans
 * les 30 jours — jamais les brouillons. Le calcul lit le panel : gardé
 * 20 minutes dans ceo_app_setting, par magasin.
 */
function ep_visites_campagnes(): array
{
    $shop = trim((string) ($_GET['shop'] ?? ''));
    if ($shop === '' || !isset(viMagasins()[$shop])) { http_response_code(404); return ['error' => 'magasin inconnu']; }
    $auj = date('Y-m-d');
    $cle = 'viCamp|' . $shop;
    if (($_GET['force'] ?? '') !== '1') {
        $c = setting($cle, null);
        if (is_array($c) && isset($c['val']) && ($c['val']['aujourdhui'] ?? '') === $auj && time() - (int) ($c['quand'] ?? 0) < 1200) {
            return $c['val'] + ['cache' => true];
        }
    }
    $val = viCampagnesDe($shop, $auj);
    if (empty($val['indispo'])) {
        try {
            Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
                [$cle, json_encode(['quand' => time(), 'val' => $val], JSON_UNESCAPED_UNICODE)]);
        } catch (PDOException $e) { /* sans cache, on recalcule la prochaine fois */ }
    }
    return $val;
}

function viCampagnesDe(string $shop, string $auj): array
{
    $out = ['shop' => $shop, 'aujourdhui' => $auj, 'campagnes' => [], 'motifs' => []];
    // Les campagnes qui entourent la visite (commencées dans 30 jours au plus, finies il y a 60 jours au plus, ni
    // brouillon ni annulée ni archivée), lues au module Marketing (marketing/src/campagnes.php, 21/11/2026).
    [$toutes, $err] = campagnesModule();
    if ($toutes === null) { $out['indispo'] = true; $out['motifs'][] = 'module Marketing muet : ' . $err; return $out; }
    $avant = mesDecale($auj, 30); $apres = mesDecale($auj, -60);
    $camps = array_values(array_filter($toutes, static fn ($c) => is_array($c)
        && ($c['starts_on'] ?? null) !== null && ($c['ends_on'] ?? null) !== null
        && $c['starts_on'] <= $avant && $c['ends_on'] >= $apres
        && !in_array((string) ($c['status_code'] ?? ''), ['draft', 'cancelled', 'canceled', 'archived'], true)));
    usort($camps, static fn ($a, $b) => [$a['starts_on'], (int) $a['id']] <=> [$b['starts_on'], (int) $b['id']]);
    ensureCampagneObjectifs();
    // Le budget du magasin, pour dire « objectif à fixer » avec un chiffre.
    $budgets = [];
    try {
        foreach (Db::rows('SELECT year, month, revenue_budget, ca_theorique FROM con_shop_month_perf WHERE shop_id = ?', [$shop]) as $r) {
            $budgets[(int) $r['year']][(int) $r['month'] - 1] = ['budget' => $r['revenue_budget'] !== null ? (float) $r['revenue_budget'] : null,
                'theorique' => $r['ca_theorique'] !== null ? (float) $r['ca_theorique'] : null];
        }
    } catch (PDOException $e) { /* sans budget */ }
    foreach ($camps as $c) {
        $id = (int) $c['id'];
        // Le périmètre : les magasins de la campagne, ou tout le réseau.
        $perim = campagneShopIds($c);   // ses boutiques, rendues par la liste du module
        if ($perim === null) { $out['indispo'] = true; $out['motifs'][] = 'module Marketing : les boutiques des campagnes manquent'; return $out; }
        if ($perim !== [] && !in_array($shop, $perim, true)) { continue; }
        $du = (string) $c['starts_on']; $au = (string) $c['ends_on'];
        $motifs = [];
        $reel = $du <= $auj ? (mesSeriesJour([$shop], $du, min($au, $auj), $motifs)[$shop] ?? []) : [];
        $n1 = mesSeriesJour([$shop], mesDecale($du, -364), mesDecale($au, -364), $motifs)[$shop] ?? [];
        $effet = mktEffetAttendu($id, $du, $au, [$shop]);
        $o = Db::row('SELECT objectif FROM mar_campagne_objectif WHERE campagne_id = ? AND shop_id = ?', [$id, $shop]);
        $an = (int) substr($du, 0, 4);
        $bud = substr($du, 0, 4) === substr($au, 0, 4) && isset($budgets[$an])
            ? budgetSurFenetre($budgets[$an] + array_fill(0, 12, ['budget' => null, 'theorique' => null]), $du, $au) : ['montant' => null];
        $out['campagnes'][] = viCampagneCalcul(
            ['id' => $id, 'nom' => (string) $c['name'], 'type' => (string) ($c['type_label'] ?? ''), 'debut' => $du, 'fin' => $au],
            $reel, $n1, $effet['magasins'][$shop] ?? [], isset($effet['entete']['pct']) ? (float) $effet['entete']['pct'] : null,
            $o !== null && $o['objectif'] !== null ? (float) $o['objectif'] : null, $bud['montant'] ?? null, $auj);
        foreach ($motifs as $m) { if (!in_array($m, $out['motifs'], true)) { $out['motifs'][] = $m; } }
    }
    return $out;
}

/**
 * Une campagne vue du magasin : clients faits, N-1 aligné, objectif, jour par
 * jour. Pur — les lectures sont faites par l'appelant, le banc le vérifie.
 */
function viCampagneCalcul(array $c, array $reel, array $n1, array $ef, ?float $pct, ?float $objectifCA, ?float $budget, string $auj): array
{
    $du = $c['debut']; $au = $c['fin'];
    $nb = mesJours($du, $au);
    $statut = $auj < $du ? 'avenir' : ($auj > $au ? 'close' : 'encours');
    $serie = []; $totR = 0; $totN = 0; $n1Ecoule = 0; $caR = 0.0; $caN = 0.0; $nR = 0;
    for ($i = 0; $i < $nb; $i++) {
        $d = mesDecale($du, $i); $dn = mesDecale($d, -364);
        $r = $reel[$d] ?? null; $n = $n1[$dn] ?? null;
        $t = $r !== null ? (int) $r['tickets'] : null;
        $tn = $n !== null ? (int) $n['tickets'] : null;
        if ($t !== null) { $totR += $t; $caR += (float) $r['ca']; $nR++; $n1Ecoule += (int) $tn; }
        if ($tn !== null) { $totN += $tn; $caN += (float) $n['ca']; }
        $serie[] = ['date' => $d, 'tickets' => $t, 'n1' => $tn];
    }
    $prevus = isset($ef['clientsPrevus']) ? (int) $ef['clientsPrevus'] : null;
    $a1 = isset($ef['clientsA1']) ? (int) $ef['clientsA1'] : ($totN > 0 ? $totN : null);
    $panier = isset($ef['panier']) ? (float) $ef['panier'] : null;
    return ['id' => (int) $c['id'], 'nom' => $c['nom'], 'court' => preg_replace('/\s+[-–]\s+.*$/u', '', $c['nom']), 'type' => $c['type'],
        'debut' => $du, 'fin' => $au, 'nbJours' => $nb, 'statut' => $statut,
        'jourCourant' => $statut === 'encours' ? mesJours($du, $auj) : ($statut === 'close' ? $nb : 0),
        'pct' => $pct, 'clientsJour' => $ef['clientsJour'] ?? null,
        'clientsA1' => $a1, 'clientsA1Source' => $ef['clientsA1Source'] ?? ($totN > 0 ? 'serie' : null),
        'clientsPrevus' => $pct !== null ? $prevus : null,
        'objectifJour' => $pct !== null && $prevus !== null && $nb > 0 ? round($prevus / $nb, 1) : null,
        'reel' => $nR > 0 ? $totR : null, 'joursReel' => $nR, 'n1Ecoule' => $nR > 0 ? $n1Ecoule : null,
        'caReel' => $nR > 0 ? round($caR, 2) : null, 'caN1' => isset($ef['base']) ? (float) $ef['base'] : ($totN > 0 ? round($caN, 2) : null),
        'objectifCA' => $objectifCA, 'budget' => $budget, 'panier' => $panier,
        // Sans « + x % » : ce que le budget demanderait, pour que l'écran propose un chiffre.
        'clientsBudget' => $pct === null && $budget !== null && $panier > 0 ? (int) round($budget / $panier) : null,
        'serie' => $serie];
}

/**
 * GET /visites/app — tout ce que l'application affiche, en une lecture : les
 * boutiques et leur feu, les visites de la fenêtre (90 jours en arrière, 21
 * devant), les plans d'action, les photos, la checklist, les seuils. Un seul
 * appel = une seule chose à garder hors-ligne.
 */
/**
 * L'état des boutiques — le feu et pourquoi, la dernière et la prochaine
 * visite, les plans ouverts — avec ce qui a servi à le calculer. Lu par
 * l'application terrain, la gestion des consultants et la fiche franchisé.
 */
function viBoutiquesEtat(?string $shop, string $du, string $au): array
{
    $mags = viMagasins();
    $ca = viCa(); $google = viGoogle();
    $plans = viPlans($shop);
    $msp = viMsp($shop); $equipe = viEquipe($shop);
    $sql = 'SELECT * FROM con_visite WHERE prevu_le BETWEEN ? AND ?' . ($shop !== null ? ' AND shop_id = ?' : '') . ' ORDER BY prevu_le, debut_h';
    $visites = array_map('viVisiteLigne', Db::rows($sql, $shop !== null ? [$du, $au, $shop] : [$du, $au]));
    $auj = date('Y-m-d');
    $boutiques = [];
    foreach ($mags as $m) {
        // La clé du tableau redevient un entier en PHP : la boutique porte son identifiant en chaîne.
        $sid = (string) $m['id'];
        if ($shop !== null && $sid !== $shop) { continue; }
        $derniere = null; $prochaine = null; $enCours = null; $annoncee = null;
        foreach ($visites as $v) {
            if ($v['shop'] !== $sid) { continue; }
            if ($v['statut'] === 'terminee' && ($derniere === null || $v['prevu_le'] > $derniere['prevu_le'])) { $derniere = $v; }
            if (in_array($v['statut'], ['planifiee', 'confirmee'], true) && $v['prevu_le'] >= $auj && ($prochaine === null || $v['prevu_le'] < $prochaine['prevu_le'])) { $prochaine = $v; }
            if (in_array($v['statut'], ['planifiee', 'confirmee'], true) && $v['prevu_le'] >= $auj && !empty($v['annoncee']) && ($annoncee === null || $v['prevu_le'] < $annoncee['prevu_le'])) { $annoncee = $v; }
            if ($v['statut'] === 'en_cours') { $enCours = $v; }
        }
        $plano = viPlano($sid);
        $feu = viFeu($sid, $ca, $google, $plans, $plano, $msp, $derniere['prevu_le'] ?? null, $prochaine['prevu_le'] ?? null);
        $ouverts = array_values(array_filter($plans, fn ($p) => $p['shop'] === $sid && in_array($p['statut'], ['ouvert', 'reprendre', 'escalade', 'attente'], true)));
        $boutiques[] = array_merge($m, [
            'feu' => $feu['feu'], 'motifs' => $feu['motifs'], 'due' => $feu['due'],
            'ca' => $ca[$sid] ?? null, 'google' => $google[$sid] ?? null, 'plano' => $plano,
            'equipe' => $equipe[$sid] ?? null, 'msp' => $msp[$sid][0] ?? null,
            'plansOuverts' => count($ouverts), 'p0' => count(array_filter($ouverts, fn ($p) => $p['priorite'] === 'P0')),
            'derniereVisite' => $derniere ? ['id' => $derniere['id'], 'le' => $derniere['prevu_le'], 'consultant' => $derniere['consultantNom'], 'type' => $derniere['type'],
                'causes' => $derniere['causes'], 'reco' => $derniere['reco'], 'diagnostic' => $derniere['diagnostic'], 'execution' => $derniere['execution'], 'clients' => $derniere['clients'], 'positif' => $derniere['positif']] : null,
            'prochaineVisite' => $prochaine ? ['id' => $prochaine['id'], 'le' => $prochaine['prevu_le'], 'h' => $prochaine['debut_h'], 'consultant' => $prochaine['consultantNom'], 'type' => $prochaine['type'], 'annoncee' => !empty($prochaine['annoncee'])] : null,
            'prochaineAnnoncee' => $annoncee ? ['id' => $annoncee['id'], 'le' => $annoncee['prevu_le'], 'h' => $annoncee['debut_h'], 'consultant' => $annoncee['consultantNom'], 'type' => $annoncee['type'], 'annoncee' => true] : null,
            'visiteEnCours' => $enCours ? $enCours['id'] : null, 'frequence' => viFrequence($sid),
        ]);
    }
    return ['boutiques' => $boutiques, 'visites' => $visites, 'plans' => $plans, 'msp' => $msp, 'equipe' => $equipe, 'ca' => $ca, 'google' => $google];
}

function ep_visites_app(): array
{
    ensureVisites();
    if (function_exists('ensureVisitesCadre')) { ensureVisitesCadre(); }
    [$role, $shop, $id] = viRole();
    $mags = viMagasins();
    if ($shop !== null && !isset($mags[$shop])) { http_response_code(404); return ['error' => 'magasin inconnu']; }
    $du = date('Y-m-d', strtotime('-90 days')); $au = date('Y-m-d', strtotime('+21 days'));
    $e = viBoutiquesEtat($shop, $du, $au);
    $visites = $e['visites'];
    $ids = array_map(fn ($v) => $v['id'], $visites);
    $points = [];
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $points = array_map('viPointLigne', Db::rows("SELECT * FROM con_visite_point WHERE visite_id IN ($in)", $ids));
    }
    $sqlP = 'SELECT * FROM con_visite_photo WHERE prise_a >= ?' . ($shop !== null ? ' AND shop_id = ?' : '') . ' ORDER BY prise_a DESC';
    $photos = array_map('viPhotoLigne', Db::rows($sqlP, $shop !== null ? [$du . ' 00:00:00', $shop] : [$du . ' 00:00:00']));
    // Le cadre de visite : les types (la liste déroulante, chacun avec sa checklist et ses tâches), le cadre, les tâches des visites.
    $types = function_exists('vcTypes') ? vcTypes() : [];
    $taches = function_exists('vcTachesDesVisites') && $ids ? vcTachesDesVisites($ids) : [];
    if ($role === 'franchise') { [$e, $visites, $points, $photos, $taches] = viPourFranchise($e, $visites, $points, $photos, $taches); }
    return ['role' => $role, 'id' => $id, 'shop' => $shop, 'maintenant' => date('Y-m-d H:i'),
        'boutiques' => $e['boutiques'], 'consultants' => array_map(fn ($c) => $c + ['profil' => function_exists('vcProfilDe') ? vcProfilDe($c['id']) : '', 'profilNom' => function_exists('vcProfilDe') ? vcProfilNom(vcProfilDe($c['id'])) : ''], viConsultants()),
        'visites' => $visites, 'points' => $points, 'photos' => $photos, 'plans' => $e['plans'],
        'msp' => $e['msp'], 'equipe' => $e['equipe'], 'checklist' => viChecklist(), 'photosQuestions' => viPhotos(), 'charte' => viCharte(), 'types' => $types, 'cadre' => function_exists('vcCadre') ? vcCadre() : [], 'taches' => $taches,
        // Les délais de correction des points (13/11/2026) : ceux des règles du réseau (Suivi › Qui fait quoi), proposés par la tablette.
        'delaisPoints' => (static function (): array { $d = function_exists('suRegles') ? (suRegles()['delais'] ?? []) : []; return ['P0' => (int) ($d['p0'] ?? 2), 'P1' => (int) ($d['p1'] ?? 7), 'P2' => (int) ($d['p2'] ?? 14)]; })(),
        'causes' => viCausesPlano(), 'causesDiag' => viCausesDiag(), 'seuils' => viSeuils(),
        // Les repères sur photo (05/11/2026) : le barème de gravité du Contrôle des tâches (réglage « signalement »), ses couleurs.
        'reperesNiveaux' => viReperesNiveaux(),
        // Bilingue (26/10/2026) : la langue de chaque magasin (Qui fait quoi, sinon sa région) ouvre la checklist en FR ou en NL.
        'langues' => function_exists('suLangue') ? (object) array_map(static fn ($id) => suLangue((string) $id), array_combine(array_keys($mags), array_keys($mags)) ?: []) : (object) [],
        'typesReponse' => VI_TYPES_REPONSE,
        'frequence' => setting('visitesFrequence', []) ?: (object) [],
        // Les photos types des rayons : le comptoir attendu, en face de la photo rendue et des points « Comptoir … ».
        'rayons' => function_exists('rvListe') ? rvListe() : [],
        'reseau' => viReseau($e['boutiques']),
        // Le délai d'envoi du rapport par le bureau, que la fin de visite annonce (suivi.php).
        'delaiRapport' => function_exists('suRegles') ? (int) suRegles()['delais']['rapportHeures'] : null];
}

/**
 * Ce que l'application montre au franchisé (dashboard magasin, visites/?shop=) :
 * ni les points proposés ou gardés en interne, ni les visites inopinées à venir,
 * ni la préparation et les notes du consultant ; la review d'une visite ne se lit
 * qu'une fois son rapport envoyé (ou pour les visites d'avant le circuit).
 */
function viPourFranchise(array $e, array $visites, array $points, array $photos, array $taches): array
{
    $auj = date('Y-m-d');
    $e['plans'] = array_values(array_filter($e['plans'], static fn ($p) => !in_array($p['statut'], ['propose', 'interne'], true)));
    $caches = [];
    $visites = array_values(array_filter(array_map(static function (array $v) use ($auj, &$caches): ?array {
        if (in_array($v['statut'], ['planifiee', 'confirmee', 'en_cours'], true) && $v['prevu_le'] >= $auj && empty($v['annoncee'])) { $caches[] = $v['id']; return null; }
        $v['prep'] = null; $v['notes'] = null; $v['meteo'] = null; $v['personnel'] = null;
        if (($v['rapportStatut'] ?? null) === 'brouillon') {
            foreach (['positif', 'diagnostic', 'reco', 'execution', 'clients', 'sentiment', 'evaluation', 'outils'] as $k) { $v[$k] = null; }
            $v['causes'] = [];
        }
        return $v;
    }, $visites)));
    $points = array_values(array_filter($points, static fn ($p) => !in_array($p['visite_id'], $caches, true)));
    $photos = array_values(array_filter($photos, static fn ($p) => !in_array($p['genre'], ['signature', 'sig_consultant'], true) && !in_array($p['visite_id'], $caches, true)));
    $taches = [];
    foreach ($e['boutiques'] as &$b) {
        $b['prochaineVisite'] = $b['prochaineAnnoncee'] ?? null;
        if (!empty($b['derniereVisite'])) {
            $dv = null; foreach ($visites as $v) { if ($v['id'] === $b['derniereVisite']['id']) { $dv = $v; } }
            if ($dv === null || ($dv['rapportStatut'] ?? null) === 'brouillon') { foreach (['causes', 'reco', 'diagnostic', 'execution', 'clients', 'positif'] as $k) { $b['derniereVisite'][$k] = $k === 'causes' ? [] : null; } }
            else { $b['derniereVisite']['diagnostic'] = $dv['diagnostic']; }
        }
    }
    unset($b);
    return [$e, $visites, $points, $photos, $taches];
}

/** Les moyennes du réseau, pour situer une boutique. */
function viReseau(array $boutiques): array
{
    $ca = 0; $obj = 0; $notes = []; $planos = [];
    foreach ($boutiques as $b) {
        if ($b['ca']) { $ca += $b['ca']['ca']; $obj += $b['ca']['objectif']; }
        if ($b['google'] && $b['google']['note'] !== null) { $notes[] = (float) $b['google']['note']; }
        if ($b['plano']) { $planos[] = $b['plano']['pct']; }
    }
    return ['caPct' => $obj > 0 ? round(($ca - $obj) / $obj * 100) : null,
        'google' => $notes ? round(array_sum($notes) / count($notes), 2) : null,
        'plano' => $planos ? (int) round(array_sum($planos) / count($planos)) : null, 'boutiques' => count($boutiques)];
}

/**
 * GET /visites/boutique/{shop} — ce qui coûte un appel au panel (les
 * non-conformités) et l'historique de trois mois : lu à l'ouverture du tableau
 * de bord, pas dans la lecture de départ.
 */
function ep_visites_boutique(string $shop): array
{
    ensureVisites();
    $mags = viMagasins();
    if (!isset($mags[$shop])) { http_response_code(404); return ['error' => 'magasin inconnu']; }
    $du = date('Y-m-d', strtotime('-92 days'));
    $visites = array_map('viVisiteLigne', Db::rows('SELECT * FROM con_visite WHERE shop_id = ? AND prevu_le >= ? AND statut = \'terminee\' ORDER BY prevu_le DESC', [$shop, $du]));
    $parMois = [];
    foreach (Db::rows('SELECT DATE_FORMAT(cree_le, \'%Y-%m\') mois, statut, COUNT(*) n FROM con_visite_action WHERE shop_id = ? AND cree_le >= ? GROUP BY mois, statut', [$shop, $du . ' 00:00:00']) as $r) {
        $parMois[$r['mois']][$r['statut']] = (int) $r['n'];
    }
    $planoParVisite = [];
    foreach ($visites as $v) {
        $pts = Db::rows('SELECT valeur FROM con_visite_point WHERE visite_id = ? AND module = \'planogramme\' AND valeur IS NOT NULL', [$v['id']]);
        if ($pts) { $planoParVisite[] = ['le' => $v['prevu_le'], 'pct' => (int) round(array_sum(array_map(fn ($p) => (int) $p['valeur'], $pts)) / count($pts))]; }
    }
    $photosJour = array_map('viPhotoLigne', Db::rows('SELECT * FROM con_visite_photo WHERE shop_id = ? AND genre LIKE \'jour_%\' AND prise_a >= ? ORDER BY prise_a DESC LIMIT 30', [$shop, $du . ' 00:00:00']));
    return ['shop' => $shop, 'nc' => viNc($shop), 'msp' => viMsp($shop, 4)[$shop] ?? [], 'equipe' => viEquipe($shop)[$shop] ?? null,
        'visites' => $visites, 'plansParMois' => $parMois, 'planoParVisite' => array_reverse($planoParVisite), 'photosJour' => $photosJour,
        'ca' => viCa()[$shop] ?? null, 'google' => viGoogle()[$shop] ?? null, 'lu' => date('Y-m-d H:i')];
}

/* --- écritures : visites ------------------------------------------------------ */

function viDate(?string $d): ?string { return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null; }
function viHeure(?string $h): ?string { return is_string($h) && preg_match('/^\d{2}:\d{2}$/', $h) ? $h : null; }
function viQui(array $b): string { return mb_substr(trim((string) ($b['qui'] ?? 'consultant')), 0, 120); }

function viVisiteParId(string $id): ?array
{
    $v = ctype_digit($id) ? Db::row('SELECT * FROM con_visite WHERE id = ?', [(int) $id]) : null;
    if ($v === null) { $v = Db::row('SELECT * FROM con_visite WHERE client_id = ?', [$id]); }
    return $v;
}

/** Le lien d'une visio : null si vide, l'adresse nettoyée si c'est une adresse http(s) de 500 caractères au plus, sinon refus. */
function viVisioLien(mixed $u): ?string
{
    $u = trim((string) $u);
    if ($u === '') { return null; }
    if (mb_strlen($u) > 500 || !preg_match('#^https?://[^\s/$.?\#][^\s]*$#i', $u) || filter_var($u, FILTER_VALIDATE_URL) === false) { throw new InvalidArgumentException('Lien de visio invalide'); }
    return $u;
}

/**
 * Le mode d'une visite : celui du type s'il est sur place ou en visio ; au choix, ce que le consultant demande (sur place
 * par défaut). Une visio est toujours annoncée : le lien part dans l'invitation.
 */
function viModeVisite(array $type, mixed $demande, bool $annoncee): string
{
    $mode = function_exists('vcModeNormalise') ? vcModeNormalise($type['mode'] ?? null) : 'sur_place';
    if ($mode === 'au_choix') { $mode = $demande === 'visio' ? 'visio' : 'sur_place'; }
    if ($mode === 'visio' && !$annoncee) { throw new InvalidArgumentException('Une visio est toujours annoncée'); }
    return $mode;
}

/** POST /visites — planifier (rejouable : même client_id, même visite). */
function wr_visites_post(): array
{
    ensureVisites();
    $b = body();
    $shop = trim((string) ($b['shop'] ?? ''));
    if (!isset(viMagasins()[$shop])) { http_response_code(422); return ['error' => 'magasin inconnu']; }
    $date = viDate($b['prevu_le'] ?? null);
    if ($date === null) { http_response_code(422); return ['error' => 'date requise (AAAA-MM-JJ)']; }
    $motif = in_array($b['motif'] ?? '', VI_MOTIFS, true) ? $b['motif'] : 'reguliere';
    // Le type de visite (la liste déroulante) : sa checklist, ses tâches et, à défaut d'une durée donnée, sa durée.
    if (function_exists('ensureVisitesCadre')) { ensureVisitesCadre(); }
    $type = function_exists('vcTypeCode') ? vcTypeCode($b['type'] ?? $b['type_code'] ?? 'reguliere') : 'reguliere';
    $typeDef = function_exists('vcType') ? vcType($type) : null;
    $duree = isset($b['duree_min']) && (int) $b['duree_min'] > 0 ? (int) $b['duree_min'] : (int) ($typeDef['duree'] ?? 90);
    // Le mode (sur place, visio) et son lien : refus avant toute écriture.
    $annoncee = array_key_exists('annoncee', $b) && $b['annoncee'] !== null && $b['annoncee'] !== '' ? (bool) $b['annoncee'] : (bool) ($typeDef['annoncee'] ?? true);
    try { $mode = viModeVisite($typeDef ?? [], $b['mode'] ?? null, $annoncee); $lien = $mode === 'visio' ? viVisioLien($b['visio_lien'] ?? null) : null; }
    catch (InvalidArgumentException $e) { http_response_code(422); return ['error' => $e->getMessage()]; }
    $gele = $typeDef !== null && function_exists('vcChecklistAGeler') ? vcChecklistAGeler($typeDef) : null;
    $cid = mb_substr(trim((string) ($b['client_id'] ?? '')), 0, 40) ?: null;
    $cons = mb_substr(trim((string) ($b['consultant'] ?? '')), 0, 32);
    $consNom = mb_substr(trim((string) ($b['consultant_nom'] ?? '')), 0, 120) ?: viConsultantNom($cons);
    $now = date('Y-m-d H:i:s');
    if ($cid !== null && ($ex = Db::row('SELECT id FROM con_visite WHERE client_id = ?', [$cid])) !== null) {
        return ['ok' => true, 'visite' => viVisiteLigne(Db::row('SELECT * FROM con_visite WHERE id = ?', [(int) $ex['id']])), 'deja' => true];
    }
    Db::exec('INSERT INTO con_visite (client_id, shop_id, consultant_id, consultant_nom, prevu_le, debut_h, duree_min, motif, type_code, mode, visio_lien, checklist, statut, cree_le, maj_le) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$cid, $shop, $cons, $consNom, $date, viHeure($b['debut_h'] ?? null) ?? '09:00', max(15, min(480, $duree)), $motif, $type, $mode, $lien,
            $gele !== null ? json_encode($gele, JSON_UNESCAPED_UNICODE) : null, 'planifiee', $now, $now]);
    $id = (int) Db::pdo()->lastInsertId();
    // Annoncée ou inopinée : celle du type, sauf choix contraire à la planification.
    if (array_key_exists('annoncee', $b) && $b['annoncee'] !== null && $b['annoncee'] !== '') {
        try { Db::exec('UPDATE con_visite SET annoncee = ? WHERE id = ?', [(bool) $b['annoncee'] ? 1 : 0, $id]); } catch (Throwable $e) { /* colonne absente : le type décide */ }
    }
    // Le rapport automatique (lot 3, 10/12/2026) : celui du type, figé à la création ; ni un autre type choisi ensuite, ni le
    // type modifié ne le changent.
    if (!empty($typeDef['rapportAuto'])) {
        try { Db::exec('UPDATE con_visite SET rapport_auto = 1 WHERE id = ?', [$id]); } catch (Throwable $e) { /* colonne absente : sans rapport automatique */ }
    }
    journalAdd($consNom ?: 'Consultant', 'Visite', null, 'Visite planifiée : ' . viMagasins()[$shop]['court'] . ' le ' . $date . ($typeDef ? ' (' . $typeDef['nom'] . ')' : ''));
    // Les tâches du type entrent dans la liste du consultant, l'invitation .ics part (réglage).
    $suite = function_exists('vcApresPlanification') ? vcApresPlanification($id) : null;
    return ['ok' => true, 'visite' => viVisiteLigne(Db::row('SELECT * FROM con_visite WHERE id = ?', [$id])), 'suite' => $suite];
}

/** PUT /visites/{id} — statut, créneau, début, fin, sentiment, météo du franchisé, notes. */
function wr_visites_put(string $id): array
{
    ensureVisites();
    $v = viVisiteParId($id);
    if ($v === null) { http_response_code(404); return ['error' => 'visite inconnue']; }
    $b = body();
    $set = []; $args = [];
    if (isset($b['statut'])) {
        if (!in_array($b['statut'], VI_STATUTS_VISITE, true)) { http_response_code(422); return ['error' => 'statut inconnu']; }
        $set[] = 'statut = ?'; $args[] = $b['statut'];
        if ($b['statut'] === 'en_cours' && $v['commence_a'] === null) { $set[] = 'commence_a = ?'; $args[] = date('Y-m-d H:i:s'); }
        if ($b['statut'] === 'terminee') { $set[] = 'termine_a = ?'; $args[] = date('Y-m-d H:i:s'); }
    }
    if (($d = viDate($b['prevu_le'] ?? null)) !== null) { $set[] = 'prevu_le = ?'; $args[] = $d; }
    if (($h = viHeure($b['debut_h'] ?? null)) !== null) { $set[] = 'debut_h = ?'; $args[] = $h; }
    if (isset($b['duree_min'])) { $set[] = 'duree_min = ?'; $args[] = max(15, min(480, (int) $b['duree_min'])); }
    if (array_key_exists('sentiment', $b)) { $s = (int) $b['sentiment']; $set[] = 'sentiment = ?'; $args[] = $s >= 1 && $s <= 5 ? $s : null; }
    if (array_key_exists('meteo', $b)) { $m = (int) $b['meteo']; $set[] = 'meteo = ?'; $args[] = $m >= 1 && $m <= 5 ? $m : null; }
    if (array_key_exists('positif', $b)) { $set[] = 'positif = ?'; $args[] = mb_substr((string) $b['positif'], 0, 2000); }
    if (array_key_exists('notes', $b)) { $set[] = 'notes = ?'; $args[] = mb_substr((string) $b['notes'], 0, 4000); }
    if (array_key_exists('execution', $b)) { $set[] = 'execution = ?'; $args[] = in_array($b['execution'], VI_EXECUTION, true) && $b['execution'] !== '' ? $b['execution'] : null; }
    if (array_key_exists('clients', $b)) { $set[] = 'clients = ?'; $args[] = in_array($b['clients'], VI_CLIENTS, true) && $b['clients'] !== '' ? $b['clients'] : null; }
    if (array_key_exists('causes', $b)) { $c = is_array($b['causes']) ? array_values(array_intersect(array_map('strval', $b['causes']), array_keys(viCausesDiag()))) : []; $set[] = 'causes = ?'; $args[] = $c ? json_encode($c) : null; }
    if (array_key_exists('diagnostic', $b)) { $set[] = 'diagnostic = ?'; $args[] = mb_substr((string) $b['diagnostic'], 0, 4000) ?: null; }
    if (array_key_exists('reco', $b)) { $set[] = 'reco = ?'; $args[] = mb_substr((string) $b['reco'], 0, 4000) ?: null; }
    if (isset($b['consultant'])) { $set[] = 'consultant_id = ?'; $args[] = mb_substr((string) $b['consultant'], 0, 32); $set[] = 'consultant_nom = ?'; $args[] = viConsultantNom((string) $b['consultant']); }
    $avantVisite = in_array($v['statut'], ['planifiee', 'confirmee'], true);
    $typeChange = false; $typeDef = null; $typeCode = (string) (($v['type_code'] ?? '') ?: 'reguliere');
    if (isset($b['type']) && function_exists('vcTypeCode')) {
        if (function_exists('ensureVisitesCadre')) { ensureVisitesCadre(); }
        $typeCode = vcTypeCode($b['type']); $set[] = 'type_code = ?'; $args[] = $typeCode;
        $typeChange = $typeCode !== (string) (($v['type_code'] ?? '') ?: 'reguliere');
        // Avant la visite, un autre type regèle la checklist ; une visite commencée garde la sienne.
        if ($typeChange && $avantVisite && function_exists('vcType') && ($td = vcType($typeCode)) !== null) {
            $g = vcChecklistAGeler($td); $set[] = 'checklist = ?'; $args[] = $g !== null ? json_encode($g, JSON_UNESCAPED_UNICODE) : null;
        }
    }
    // Le mode et le lien : refus avant toute écriture (une visio est toujours annoncée, le lien est une adresse http(s)).
    if (function_exists('vcType') && (array_key_exists('mode', $b) || array_key_exists('visio_lien', $b) || array_key_exists('annoncee', $b) || ($typeChange && $avantVisite))) {
        $td = vcType($typeCode) ?? [];
        $annoncee = array_key_exists('annoncee', $b) ? ($b['annoncee'] === null || $b['annoncee'] === '' ? (bool) ($td['annoncee'] ?? true) : (bool) $b['annoncee'])
            : (($v['annoncee'] ?? null) !== null && $v['annoncee'] !== '' ? (bool) (int) $v['annoncee'] : (bool) ($td['annoncee'] ?? true));
        try {
            $mode = viModeVisite($td, array_key_exists('mode', $b) ? $b['mode'] : ($v['mode'] ?? null), $annoncee);
            $lien = $mode === 'visio' ? viVisioLien(array_key_exists('visio_lien', $b) ? $b['visio_lien'] : ($v['visio_lien'] ?? null)) : null;
        } catch (InvalidArgumentException $e) { http_response_code(422); return ['error' => $e->getMessage()]; }
        $set[] = 'mode = ?'; $args[] = $mode; $set[] = 'visio_lien = ?'; $args[] = $lien;
    }
    if (array_key_exists('annoncee', $b)) { $set[] = 'annoncee = ?'; $args[] = $b['annoncee'] === null || $b['annoncee'] === '' ? null : ((bool) $b['annoncee'] ? 1 : 0); }
    if (array_key_exists('budgetCa', $b)) { $bc = viBudgetCa($b['budgetCa'], viQui($b)); $set[] = 'budget_ca = ?'; $args[] = $bc !== null ? json_encode($bc, JSON_UNESCAPED_UNICODE) : null; }
    if (array_key_exists('personnel', $b)) { $pe = viPersonnel($b['personnel'], viQui($b)); $set[] = 'personnel = ?'; $args[] = $pe !== null ? json_encode($pe, JSON_UNESCAPED_UNICODE) : null; }
    if (array_key_exists('evaluation', $b)) { $ev = viEvaluation($b['evaluation'], viQui($b)); $set[] = 'evaluation = ?'; $args[] = $ev !== null ? json_encode($ev, JSON_UNESCAPED_UNICODE) : null; }
    if (array_key_exists('outils', $b)) { $og = viOutils($b['outils'], viQui($b)); $set[] = 'outils = ?'; $args[] = $og !== null ? json_encode($og, JSON_UNESCAPED_UNICODE) : null; }
    if (!$set) { return ['ok' => true, 'visite' => viVisiteLigne($v)]; }
    $set[] = 'maj_le = ?'; $args[] = date('Y-m-d H:i:s'); $args[] = (int) $v['id'];
    Db::exec('UPDATE con_visite SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
    // Le rapport automatique (lot 3, Ruling L) : un champ proposé par l'IA que la tablette corrige est validé, à son nom.
    if (function_exists('vaReluApresEcriture') && function_exists('suRapportContenu')) { vaReluApresEcriture((int) $v['id'], array_keys($b), viQui($b)); }
    // Déplacée, annulée, terminée : les tâches du type suivent, l'agenda est prévenu, la note part au panel (réglage).
    $apres = Db::row('SELECT * FROM con_visite WHERE id = ?', [(int) $v['id']]);
    $suite = function_exists('vcApresChangement') && $apres !== null ? vcApresChangement($v, $apres) : null;
    if ($suite !== null && (!empty($suite['taches']) || !empty($suite['invitation']))) { $apres = Db::row('SELECT * FROM con_visite WHERE id = ?', [(int) $v['id']]); }
    if (($b['statut'] ?? '') === 'terminee') {
        journalAdd($v['consultant_nom'] ?: 'Consultant', 'Visite', null, 'Visite terminée : ' . (viMagasins()[(string) $v['shop_id']]['court'] ?? $v['shop_id'])
            . (!empty($b['reco']) ? ' — ' . mb_substr((string) $b['reco'], 0, 160) : ''));
        viScoreFiger((int) $v['id']);
        // Le brouillon du rapport part au bureau : c'est lui qui l'adapte et l'envoie (suivi.php).
        if ($v['statut'] !== 'terminee' && function_exists('suApresTerminee')) { suApresTerminee($v); $apres = Db::row('SELECT * FROM con_visite WHERE id = ?', [(int) $v['id']]); }
    }
    return ['ok' => true, 'visite' => viVisiteLigne($apres ?? Db::row('SELECT * FROM con_visite WHERE id = ?', [(int) $v['id']])), 'suite' => $suite];
}

/**
 * DELETE /visites/{id} — effacer une visite (11/11/2026, demande de Sam), à n'importe quelle étape : la visite et tout ce
 * qu'elle a produit — ses réponses, ses photos (fichiers compris), les points nés pendant elle et leur historique, les
 * tâches de son type, son enregistrement (sa ligne de con_visite_transcription et son dossier d'audio, lot 3). Une
 * visite à venir est d'abord annulée comme par PUT statut annulee : l'agenda du consultant reçoit l'annulation et le
 * franchisé d'une visite annoncée qui avait reçu l'ordre du jour est prévenu. Sans retour possible : l'écran le demande
 * avant. Rend ce qui a été effacé.
 */
function wr_visites_delete(string $id): array
{
    ensureVisites();
    if (function_exists('ensureVisitesCadre')) { ensureVisitesCadre(); }
    $v = viVisiteParId($id);
    if ($v === null) { http_response_code(404); return ['error' => 'visite inconnue']; }
    $vid = (int) $v['id']; $qui = viQui(body() + ['qui' => 'Bureau']);
    $court = viMagasins()[(string) $v['shop_id']]['court'] ?? (string) $v['shop_id'];
    // À venir : prévenir avant d'effacer. Passée sans avoir été faite, ou déjà faite, personne n'attend plus rien.
    $suite = null;
    if (in_array($v['statut'], ['planifiee', 'confirmee'], true) && (string) $v['prevu_le'] >= date('Y-m-d') && function_exists('vcApresChangement')) {
        try { $suite = vcApresChangement($v, ['statut' => 'annulee'] + $v); } catch (Throwable $e) { $suite = ['erreur' => $e->getMessage()]; }
    }
    $plans = array_map(static fn (array $r): int => (int) $r['id'], Db::rows('SELECT id FROM con_visite_action WHERE visite_id = ?', [$vid]));
    $inP = implode(',', array_fill(0, count($plans), '?'));
    $photos = Db::rows('SELECT id, chemin FROM con_visite_photo WHERE visite_id = ?' . ($plans ? " OR plan_id IN ($inP)" : ''), array_merge([$vid], $plans));
    $phIds = array_map(static fn (array $r): int => (int) $r['id'], $photos);
    $inF = implode(',', array_fill(0, count($phIds), '?'));
    $n = ['reponses' => 0, 'photos' => count($phIds), 'points' => count($plans), 'taches' => 0];
    // Le rapport automatique (lot 3) : la table avant la transaction (un CREATE TABLE y validerait tout sous MySQL).
    if (function_exists('ensureVisitesAudio')) { ensureVisitesAudio(); }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        if ($plans) {
            Db::exec("DELETE FROM con_visite_action_evt WHERE plan_id IN ($inP)", $plans);
            Db::exec('DELETE FROM con_visite_action WHERE visite_id = ?', [$vid]);
        }
        if ($phIds) {
            // Une photo de cette visite peut servir de preuve à un point d'une autre : le point reste, sans la photo.
            Db::exec("UPDATE con_visite_action SET photo_id = NULL WHERE photo_id IN ($inF)", $phIds);
            Db::exec("UPDATE con_visite_action_evt SET photo_id = NULL WHERE photo_id IN ($inF)", $phIds);
            Db::exec("DELETE FROM con_visite_photo WHERE id IN ($inF)", $phIds);
        }
        $n['reponses'] = Db::exec('DELETE FROM con_visite_point WHERE visite_id = ?', [$vid]);
        if (function_exists('ensureVisitesCadre')) { $n['taches'] = Db::exec('DELETE FROM con_consultant_tache WHERE visite_id = ?', [$vid]); }
        // Les contrôles qualité de la visite (26/11/2026) restent ceux du magasin, détachés.
        if (function_exists('aqDetacherVisites')) { aqDetacherVisites('visite_id = ?', [$vid]); }
        if (function_exists('ensureVisitesAudio')) { Db::exec('DELETE FROM con_visite_transcription WHERE visite_id = ?', [$vid]); }
        Db::exec('DELETE FROM con_visite WHERE id = ?', [$vid]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        http_response_code(500);
        return ['error' => 'visite non effacée : ' . $e->getMessage()];
    }
    // L'audio de la visite (prive/visites-audio/<visite>/), une fois la base à jour.
    if (function_exists('vaEffacer')) { vaEffacer($vid); }
    // Les fichiers, une fois la base à jour : seulement ceux rangés sous uploads/visites/.
    foreach ($photos as $p) {
        $chemin = (string) $p['chemin'];
        if (preg_match('#^uploads/visites/[\w-]+/[\w.-]+$#', $chemin) === 1 && is_file(__DIR__ . '/../../public/' . $chemin)) { @unlink(__DIR__ . '/../../public/' . $chemin); }
    }
    $prevenus = [];
    if (!empty($suite['invitation']['envoye'])) { $prevenus[] = 'annulation à l’agenda du consultant'; }
    if (!empty($suite['franchise']['envoye'])) { $prevenus[] = 'franchisé prévenu de l’annulation'; }
    journalAdd($qui, 'Visite', null, 'Visite effacée : ' . $court . ' du ' . $v['prevu_le'] . ' (' . (($v['type_code'] ?? '') ?: 'reguliere') . ', ' . ($v['consultant_nom'] ?: 'sans consultant') . ', ' . $v['statut'] . ')'
        . ' · ' . $n['reponses'] . ' réponse(s), ' . $n['photos'] . ' photo(s), ' . $n['points'] . ' point(s), ' . $n['taches'] . ' tâche(s)' . ($prevenus ? ' · ' . implode(', ', $prevenus) : ''));
    return ['ok' => true, 'efface' => $n + ['id' => $vid, 'shop' => (string) $v['shop_id'], 'court' => $court], 'suite' => $suite];
}

/*
 * La remise à zéro des visites (19/11/2026, Sam : « mettre à zéro, effacer toutes les visites aux franchisés, c'étaient
 * des tests »). GET /visites/remise-a-zero compte ce qui partirait ; POST l'efface, avec { confirmer: "EFFACER",
 * attendu: <le nombre de visites compté> }. Tout part, comme par DELETE /visites/{id} pour chacune : les visites, leurs
 * réponses, leurs photos (fichiers compris, et les photos de correction de leurs points), les points nés pendant elles et
 * leur historique, leurs tâches, les missions du helpdesk qui leur étaient confiées, leurs transcriptions et leur audio
 * (lot 3). SANS PRÉVENIR PERSONNE (choix de Sam) : ni annulation dans l'agenda du consultant, ni courriel au franchisé.
 * Restent : les points nés hors visite (client mystère, hors visite) — une photo effacée qui leur servait de preuve en est
 * détachée —, le client mystère, le fil du franchisé, les réglages et le journal. Le compteur des numéros de visite n'est pas remis à 1 : une tablette qui
 * garde une visite effacée écrirait sinon dans la nouvelle visite du même numéro.
 */

/** Ce que la remise à zéro toucherait : les visites (jusqu'à `max`), leurs points, leurs photos (id => chemin). */
function viRemiseCible(): array
{
    ensureVisites();
    if (function_exists('ensureVisitesCadre')) { ensureVisitesCadre(); }
    if (function_exists('hdkTable')) { hdkTable(); }
    $max = (int) (Db::row('SELECT MAX(id) m FROM con_visite')['m'] ?? 0);
    $plans = array_map(static fn (array $r): int => (int) $r['id'], Db::rows('SELECT id FROM con_visite_action WHERE visite_id IS NOT NULL AND visite_id <= ?', [$max]));
    $dePlan = array_flip($plans);
    $photos = [];
    foreach (Db::rows('SELECT id, chemin FROM con_visite_photo WHERE visite_id IS NOT NULL AND visite_id <= ?', [$max]) as $p) { $photos[(int) $p['id']] = (string) $p['chemin']; }
    foreach (Db::rows('SELECT id, chemin, plan_id FROM con_visite_photo WHERE visite_id IS NULL AND plan_id IS NOT NULL') as $p) {
        if (isset($dePlan[(int) $p['plan_id']])) { $photos[(int) $p['id']] = (string) $p['chemin']; }
    }
    return ['max' => $max, 'plans' => $plans, 'photos' => $photos];
}

/** Le compte de la remise à zéro, sans rien toucher. */
function viRemiseCompte(?array $c = null): array
{
    $c ??= viRemiseCible(); $max = $c['max'];
    $n = static function (string $sql, array $a = []): int { try { return (int) (Db::row($sql, $a)['n'] ?? 0); } catch (Throwable $e) { return 0; } };
    $par = [];
    foreach (Db::rows('SELECT statut, COUNT(*) n FROM con_visite WHERE id <= ? GROUP BY statut', [$max]) as $r) { $par[(string) $r['statut']] = (int) $r['n']; }
    $bornes = Db::row('SELECT MIN(prevu_le) du, MAX(prevu_le) au, COUNT(DISTINCT shop_id) mags FROM con_visite WHERE id <= ?', [$max]) ?? [];
    return ['visites' => array_sum($par), 'parStatut' => $par, 'magasins' => (int) ($bornes['mags'] ?? 0), 'du' => $bornes['du'] ?? null, 'au' => $bornes['au'] ?? null,
        'rapports' => $n('SELECT COUNT(*) n FROM con_visite WHERE id <= ? AND rapport_envoye_le IS NOT NULL', [$max]),
        'reponses' => $n('SELECT COUNT(*) n FROM con_visite_point WHERE visite_id <= ?', [$max]), 'photos' => count($c['photos']), 'points' => count($c['plans']),
        'taches' => function_exists('ensureVisitesCadre') ? $n('SELECT COUNT(*) n FROM con_consultant_tache WHERE visite_id IS NOT NULL AND visite_id <= ?', [$max]) : 0,
        'missions' => function_exists('hdkTable') ? $n('SELECT COUNT(*) n FROM con_hdk_mission WHERE visite_id <= ?', [$max]) : 0];
}

/** GET /visites/remise-a-zero */
function ep_visites_remise(): array
{
    return ['ok' => true, 'compte' => viRemiseCompte(), 'confirmer' => 'EFFACER'];
}

/** POST /visites/remise-a-zero — { confirmer: "EFFACER", attendu: n, qui } */
function wr_visites_remise(): array
{
    $b = body();
    if (($b['confirmer'] ?? '') !== 'EFFACER') { http_response_code(400); return ['error' => 'confirmation manquante : tapez EFFACER']; }
    $c = viRemiseCible(); $compte = viRemiseCompte($c);
    if (!isset($b['attendu']) || (int) $b['attendu'] !== $compte['visites']) {
        http_response_code(409);
        return ['error' => 'le nombre de visites a changé depuis le compte (' . $compte['visites'] . ' maintenant) : recomptez', 'compte' => $compte];
    }
    $qui = viQui($b + ['qui' => 'Bureau']);
    $max = $c['max'];
    $parLots = static function (string $sql, array $ids): int {
        $n = 0;
        foreach (array_chunk($ids, 500) as $lot) { $n += (int) Db::exec(sprintf($sql, implode(',', array_fill(0, count($lot), '?'))), $lot); }
        return $n;
    };
    $phIds = array_keys($c['photos']);
    if (function_exists('ensureVisitesAudio')) { ensureVisitesAudio(); }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        // Une photo effacée qui servait de preuve à un point qui reste (né hors visite) : le point reste, sans la photo.
        $parLots('UPDATE con_visite_action SET photo_id = NULL WHERE photo_id IN (%s)', $phIds);
        $parLots('UPDATE con_visite_action_evt SET photo_id = NULL WHERE photo_id IN (%s)', $phIds);
        $parLots('DELETE FROM con_visite_action_evt WHERE plan_id IN (%s)', $c['plans']);
        $parLots('DELETE FROM con_visite_action WHERE id IN (%s)', $c['plans']);
        $parLots('DELETE FROM con_visite_photo WHERE id IN (%s)', $phIds);
        Db::exec('DELETE FROM con_visite_point WHERE visite_id <= ?', [$max]);
        if (function_exists('ensureVisitesCadre')) { Db::exec('DELETE FROM con_consultant_tache WHERE visite_id IS NOT NULL AND visite_id <= ?', [$max]); }
        if (function_exists('hdkTable')) { Db::exec('DELETE FROM con_hdk_mission WHERE visite_id <= ?', [$max]); }
        if (function_exists('aqDetacherVisites')) { aqDetacherVisites('visite_id <= ?', [$max]); }
        if (function_exists('ensureVisitesAudio')) { Db::exec('DELETE FROM con_visite_transcription WHERE visite_id <= ?', [$max]); }
        Db::exec('DELETE FROM con_visite WHERE id <= ?', [$max]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        http_response_code(500);
        return ['error' => 'rien n’a été effacé : ' . $e->getMessage()];
    }
    // L'audio des visites effacées (prive/visites-audio/<visite>/), une fois la base à jour.
    if (function_exists('vaDossiersVisites')) { foreach (array_keys(vaDossiersVisites()) as $id) { if ($id <= $max) { vaEffacer($id); } } }
    // Les fichiers, une fois la base à jour : seulement ceux rangés sous uploads/visites/.
    $fichiers = 0;
    foreach ($c['photos'] as $chemin) {
        $f = __DIR__ . '/../../public/' . $chemin;
        if (preg_match('#^uploads/visites/[\w-]+/[\w.-]+$#', $chemin) === 1 && is_file($f) && @unlink($f)) { $fichiers++; }
    }
    journalAdd($qui, 'Visite', null, 'Remise à zéro des visites (sans prévenir personne) : ' . $compte['visites'] . ' visite(s) de ' . $compte['magasins'] . ' magasin(s)'
        . ($compte['du'] ? ' du ' . $compte['du'] . ' au ' . $compte['au'] : '') . ' · ' . $compte['reponses'] . ' réponse(s), ' . $compte['photos'] . ' photo(s), '
        . $compte['points'] . ' point(s), ' . $compte['taches'] . ' tâche(s), ' . $compte['missions'] . ' mission(s) du helpdesk, ' . $compte['rapports'] . ' rapport(s) envoyé(s)');
    return ['ok' => true, 'efface' => $compte + ['fichiers' => $fichiers], 'reste' => viRemiseCompte()];
}

/** La checklist d'une visite : sa copie gelée, sinon celle de son type, la standard pour la régulière (vcTypes). */
function viChecklistVisite(array $v): array
{
    // La copie gardée à la création d'abord : modifier le type ensuite ne change pas une visite déjà planifiée.
    $copie = $v['checklist'] ?? null;
    if (is_string($copie) && $copie !== '') { $copie = json_decode($copie, true); }
    if (is_array($copie) && $copie !== []) { return $copie; }
    $code = (string) (($v['type_code'] ?? '') ?: 'reguliere');
    foreach (function_exists('vcTypes') ? vcTypes() : [] as $t) { if (($t['code'] ?? '') === $code) { return (array) ($t['checklist'] ?? []); } }
    return viChecklist();
}

/** Une visite de suivi de plan ou une revisite ne porte qu'une partie des questions : pas de score, pas de comparaison. */
function viTypeDynamique(array $v): bool
{
    $code = (string) (($v['type_code'] ?? '') ?: 'reguliere');
    foreach (function_exists('vcTypes') ? vcTypes() : [] as $t) { if (($t['code'] ?? '') === $code) { return !empty($t['dynamique']); } }
    return false;
}

/** Le score d'une visite : figé s'il l'a été, sinon calculé ; null pour un suivi ou une revisite. */
function viScoreVisite(array $v, bool $fige = true): ?array
{
    if (viTypeDynamique($v)) { return null; }
    if ($fige && !empty($v['score']) && is_array($x = json_decode((string) $v['score'], true))) { return $x; }
    $pts = array_map('viPointLigne', Db::rows('SELECT * FROM con_visite_point WHERE visite_id = ?', [(int) $v['id']]));
    // Les photos du jour comptent avec la checklist, en tête, la charte de communication à la suite (la tablette fait
    // de même, visites.js scoreDe).
    $s = viScore(array_merge([viPhotos()], viChecklistVisite($v), [viCharte()]), $pts);
    return $s['score'] === null ? null : $s;
}

/** Fige le score d'une visite terminée (à la fin, et quand une réponse arrive ensuite). */
function viScoreFiger(int $id): void
{
    $v = Db::row('SELECT * FROM con_visite WHERE id = ?', [$id]);
    if ($v === null) { return; }
    $s = viScoreVisite($v, false);
    Db::exec('UPDATE con_visite SET score = ? WHERE id = ?', [$s ? json_encode($s + ['le' => date('Y-m-d H:i')], JSON_UNESCAPED_UNICODE) : null, $id]);
}

/**
 * La visite terminée d'avant, du même type (une visite d'hygiène se compare à la dernière visite d'hygiène, pas à un
 * bilan : ce ne sont pas les mêmes questions), avec son score.
 */
function viScorePrecedent(array $v): ?array
{
    $code = (string) (($v['type_code'] ?? '') ?: 'reguliere');
    foreach (Db::rows('SELECT * FROM con_visite WHERE shop_id = ? AND statut = \'terminee\' AND id <> ? AND prevu_le <= ? AND COALESCE(NULLIF(type_code, \'\'), \'reguliere\') = ?
        ORDER BY prevu_le DESC, id DESC LIMIT 12', [(string) $v['shop_id'], (int) $v['id'], (string) $v['prevu_le'], $code]) as $x) {
        $s = viScoreVisite($x);
        if ($s !== null) { return ['id' => (int) $x['id'], 'le' => (string) $x['prevu_le'], 'score' => $s]; }
    }
    return null;
}

/** PUT /visites/{id}/points — un lot de points de checklist (idempotent). */
function wr_visites_points_put(string $id): array
{
    ensureVisites();
    $v = viVisiteParId($id);
    if ($v === null) { http_response_code(404); return ['error' => 'visite inconnue']; }
    $b = body();
    $pts = is_array($b['points'] ?? null) ? $b['points'] : [];
    $n = 0;
    foreach ($pts as $p) {
        $ref = preg_replace('/[^\w-]/', '', (string) ($p['ref'] ?? ''));
        // Le module est celui de la checklist du type de la visite : un code court, pas seulement ceux de la liste standard.
        $module = preg_match('/^[a-z0-9_]{1,12}$/', (string) ($p['module'] ?? '')) ? (string) $p['module'] : null;
        if ($ref === '' || $module === null) { continue; }
        $etat = in_array($p['etat'] ?? '', ['', 'ok', 'ko', 'na'], true) ? (string) ($p['etat'] ?? '') : '';
        $note = isset($p['note']) && (int) $p['note'] >= 1 && (int) $p['note'] <= 5 ? (int) $p['note'] : null;
        $valeur = isset($p['valeur']) && $p['valeur'] !== '' && $p['valeur'] !== null ? max(0, min(100, (int) $p['valeur'])) : null;
        $causes = is_array($p['causes'] ?? null) ? array_values(array_intersect(array_map('strval', $p['causes']), array_keys(viCausesPlano()))) : [];
        Db::exec('INSERT INTO con_visite_point (visite_id, module, point_ref, libelle, etat, note, valeur, commentaire, causes, reponse, maj_le) VALUES (?,?,?,?,?,?,?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE module = VALUES(module), libelle = VALUES(libelle), etat = VALUES(etat), note = VALUES(note), valeur = VALUES(valeur),
                  commentaire = VALUES(commentaire), causes = VALUES(causes), reponse = VALUES(reponse), maj_le = VALUES(maj_le)',
            [(int) $v['id'], $module, mb_substr($ref, 0, 60), mb_substr((string) ($p['libelle'] ?? ''), 0, 190), $etat, $note, $valeur,
             mb_substr((string) ($p['commentaire'] ?? ''), 0, 1000) ?: null, $causes ? json_encode($causes) : null, viReponseNormalise($p['reponse'] ?? null), date('Y-m-d H:i:s')]);
        $n++;
    }
    Db::exec('UPDATE con_visite SET maj_le = ? WHERE id = ?', [date('Y-m-d H:i:s'), (int) $v['id']]);
    // Une réponse arrivée après la fin (la file hors ligne) : le score figé se recalcule.
    if ($v['statut'] === 'terminee') {
        viScoreFiger((int) $v['id']);
        // Et ses revues de tâche dans TF Buddy suivent, au prochain passage du cron (lot A, visites_tfb_sync.php).
        if (function_exists('vsySynchroniser')) { vsySynchroniser((int) $v['id']); }
    }
    return ['ok' => true, 'points' => $n,
        'liste' => array_map('viPointLigne', Db::rows('SELECT * FROM con_visite_point WHERE visite_id = ?', [(int) $v['id']]))];
}

/**
 * POST /visites/photos — une photo (data-URL JPEG/PNG/WebP, 2 Mo au plus,
 * déjà réduite par l'appareil). Rattachée à une visite, un point, un plan
 * d'action ou simplement à la boutique (photo du jour).
 */
function wr_visites_photos_post(): array
{
    ensureVisites();
    return viPhotoEnregistrer(body());
}

/** Une photo enregistrée — par l'application (POST /visites/photos) ou par la page du franchisé (suivi.php). */
function viPhotoEnregistrer(array $b): array
{
    $cid = mb_substr(trim((string) ($b['client_id'] ?? '')), 0, 40) ?: null;
    if ($cid !== null && ($ex = Db::row('SELECT * FROM con_visite_photo WHERE client_id = ?', [$cid])) !== null) {
        return ['ok' => true, 'photo' => viPhotoLigne($ex), 'deja' => true];
    }
    $shop = trim((string) ($b['shop'] ?? ''));
    $visite = null;
    if (!empty($b['visite_id'])) {
        $visite = viVisiteParId((string) $b['visite_id']);
        if ($visite === null) { http_response_code(404); return ['error' => 'visite inconnue']; }
        $shop = (string) $visite['shop_id'];
    }
    if (!isset(viMagasins()[$shop])) { http_response_code(422); return ['error' => 'magasin inconnu']; }
    $genre = in_array($b['genre'] ?? '', VI_GENRES_PHOTO, true) ? $b['genre'] : 'point';
    $data = (string) ($b['data'] ?? '');
    if (!preg_match('#^data:([\w/+.-]+);base64,(.+)$#s', $data, $m)) { http_response_code(422); return ['error' => 'image illisible (data-URL attendue)']; }
    $bin = base64_decode($m[2], true);
    if ($bin === false || strlen($bin) < 64) { http_response_code(422); return ['error' => 'image illisible']; }
    if (strlen($bin) > 2 * 1024 * 1024) { http_response_code(413); return ['error' => 'photo trop lourde — 2 Mo au maximum']; }
    $info = @getimagesizefromstring($bin);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
    if ($ext === null) { http_response_code(415); return ['error' => 'format non accepté — JPEG, PNG ou WebP']; }
    $dossier = __DIR__ . '/../../public/uploads/visites/' . preg_replace('/[^\w-]/', '', $shop);
    if (!is_dir($dossier) && !@mkdir($dossier, 0775, true) && !is_dir($dossier)) { http_response_code(500); return ['error' => 'dossier des photos impossible à créer']; }
    $nom = date('Ymd-His') . '-' . substr(bin2hex(random_bytes(6)), 0, 10) . '.' . $ext;
    if (@file_put_contents($dossier . '/' . $nom, $bin) === false) { http_response_code(500); return ['error' => 'écriture de la photo impossible']; }
    $chemin = 'uploads/visites/' . preg_replace('/[^\w-]/', '', $shop) . '/' . $nom;
    $prise = isset($b['prise_a']) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', (string) $b['prise_a']) ? str_replace('T', ' ', substr((string) $b['prise_a'], 0, 16)) . ':00' : date('Y-m-d H:i:s');
    $lat = isset($b['lat']) && is_numeric($b['lat']) ? round((float) $b['lat'], 6) : null;
    $lng = isset($b['lng']) && is_numeric($b['lng']) ? round((float) $b['lng'], 6) : null;
    $planId = !empty($b['plan_id']) ? (int) $b['plan_id'] : null;
    Db::exec('INSERT INTO con_visite_photo (client_id, visite_id, shop_id, plan_id, point_ref, genre, chemin, prise_a, lat, lng, largeur, hauteur, octets, par) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$cid, $visite ? (int) $visite['id'] : null, $shop, $planId, mb_substr(preg_replace('/[^\w-]/', '', (string) ($b['ref'] ?? '')), 0, 60) ?: null,
         $genre, $chemin, $prise, $lat, $lng, $info[0] ?? null, $info[1] ?? null, strlen($bin), in_array($b['par'] ?? '', VI_ROLES, true) ? $b['par'] : 'consultant']);
    $id = (int) Db::pdo()->lastInsertId();
    return ['ok' => true, 'photo' => viPhotoLigne(Db::row('SELECT * FROM con_visite_photo WHERE id = ?', [$id]))];
}

/** Le barème des repères : celui du Contrôle des tâches (réglage « signalement »), sinon le barème livré. */
function viReperesNiveaux(): array
{
    $sig = setting('signalement', []);
    $l = is_array($sig) && !empty($sig['niveaux']) ? $sig['niveaux'] : (function_exists('signalementDefaut') ? signalementDefaut()['niveaux'] : []);
    return array_values(array_map(static fn ($n) => ['n' => (int) $n['n'], 'nom' => (string) $n['nom'], 'couleur' => (string) ($n['couleur'] ?? '#B0792A')], array_filter((array) $l, 'is_array')));
}

/**
 * PUT /visites/photos/{id}/reperes — les repères d'une photo de la tablette (05/11/2026) : { reperes: [{ x, y, l, h,
 * niveau, txt }] }, la photo par son id ou son client_id (une photo prise hors ligne n'a pas encore d'id). Une liste
 * vide efface. Les cadres sont bornés comme ceux du Contrôle des tâches (annotationNormalise).
 */
function wr_visites_photo_reperes(string $id): array
{
    ensureVisites();
    $p = ctype_digit($id) ? Db::row('SELECT * FROM con_visite_photo WHERE id = ?', [(int) $id]) : null;
    $p = $p ?? Db::row('SELECT * FROM con_visite_photo WHERE client_id = ?', [mb_substr($id, 0, 40)]);
    if ($p === null) { http_response_code(404); return ['error' => 'photo inconnue']; }
    $b = body();
    $liste = annotationNormalise(is_array($b['reperes'] ?? null) ? $b['reperes'] : []);
    Db::exec('UPDATE con_visite_photo SET reperes = ? WHERE id = ?', [$liste ? json_encode($liste, JSON_UNESCAPED_UNICODE) : null, (int) $p['id']]);
    return ['ok' => true, 'n' => count($liste), 'photo' => viPhotoLigne(Db::row('SELECT * FROM con_visite_photo WHERE id = ?', [(int) $p['id']]))];
}

/* --- écritures : plans d'action ---------------------------------------------- */

function viPlanParId(string $id): ?array
{
    $p = ctype_digit($id) ? Db::row('SELECT * FROM con_visite_action WHERE id = ?', [(int) $id]) : null;
    if ($p === null) { $p = Db::row('SELECT * FROM con_visite_action WHERE client_id = ?', [$id]); }
    return $p;
}

/** Prévenir qui de droit : push sur l'abonnement de la boutique, du consultant ou de l'admin. */
function viNotifier(string $cible, string $titre, string $corps, string $url, string $tag): void
{
    try {
        if (function_exists('pushDiffuser')) { pushDiffuser($cible, ['titre' => $titre, 'corps' => $corps, 'url' => $url, 'tag' => $tag]); }
    } catch (Throwable $e) { /* une notification qui ne part pas ne bloque rien */ }
}

/** POST /plans — un plan ou un lot (depuis la review). */
function wr_plans_post(): array
{
    ensureVisites();
    $b = body();
    $lot = is_array($b['plans'] ?? null) ? $b['plans'] : [$b];
    $qui = viQui($b);
    $out = []; $nouveaux = [];
    foreach ($lot as $p) {
        $shop = trim((string) ($p['shop'] ?? ''));
        $visite = !empty($p['visite_id']) ? viVisiteParId((string) $p['visite_id']) : null;
        if ($visite) { $shop = (string) $visite['shop_id']; }
        $titre = mb_substr(trim((string) ($p['titre'] ?? '')), 0, 190);
        if (!isset(viMagasins()[$shop]) || $titre === '') { continue; }
        $cid = mb_substr(trim((string) ($p['client_id'] ?? '')), 0, 40) ?: null;
        if ($cid !== null && ($ex = Db::row('SELECT * FROM con_visite_action WHERE client_id = ?', [$cid])) !== null) { $out[] = viPlanLigne($ex); continue; }
        $prio = in_array($p['priorite'] ?? '', VI_PRIORITES, true) ? $p['priorite'] : 'P1';
        $ass = in_array($p['assigne'] ?? '', VI_ASSIGNES, true) ? $p['assigne'] : 'franchise';
        $now = date('Y-m-d H:i:s');
        $camp = (int) ($p['campagne_id'] ?? 0) > 0 ? (int) $p['campagne_id'] : null;
        // Écrit sur la tablette, un point est PROPOSÉ : il attend que le bureau envoie le rapport.
        $statut = ($p['statut'] ?? $b['statut'] ?? '') === 'propose' ? 'propose' : 'ouvert';
        Db::exec('INSERT INTO con_visite_action (client_id, shop_id, visite_id, point_ref, titre, detail, priorite, assigne, echeance, statut, cree_par, cree_le, maj_le, campagne_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$cid, $shop, $visite ? (int) $visite['id'] : null, mb_substr(preg_replace('/[^\w-]/', '', (string) ($p['ref'] ?? '')), 0, 60) ?: null,
             $titre, mb_substr((string) ($p['detail'] ?? ''), 0, 2000) ?: null, $prio, $ass, viDate($p['echeance'] ?? null), $statut, $qui, $now, $now, $camp]);
        $id = (int) Db::pdo()->lastInsertId();
        Db::exec('INSERT INTO con_visite_action_evt (plan_id, quand, qui, de_statut, vers_statut, commentaire) VALUES (?,?,?,?,?,?)', [$id, $now, $qui, null, $statut, $statut === 'propose' ? 'proposé en visite' : 'créé']);
        $ligne = viPlanLigne(Db::row('SELECT * FROM con_visite_action WHERE id = ?', [$id]));
        $out[] = $ligne;
        if ($statut === 'ouvert') { $nouveaux[$shop][] = $ligne; }
    }
    foreach ($nouveaux as $shop => $ls) {
        $shop = (string) $shop;
        $court = viMagasins()[$shop]['court'] ?? $shop;
        $p0 = count(array_filter($ls, fn ($l) => $l['priorite'] === 'P0'));
        viNotifier($shop, 'Plan d’action — ' . $court, count($ls) . ' action' . (count($ls) > 1 ? 's' : '') . ($p0 ? ' dont ' . $p0 . ' P0' : '') . ' : ' . $ls[0]['titre'],
            'dashboard/?shop=' . rawurlencode($shop) . '&vue=actions', 'plan-' . $shop);
        journalAdd($qui, 'Plan d’action', null, count($ls) . ' action(s) pour ' . $court);
    }
    return ['ok' => true, 'plans' => $out];
}

/** PUT /plans/{id} — transition de statut (selon le rôle), ou correction du contenu. */
function wr_plans_put(string $id): array
{
    ensureVisites();
    $p = viPlanParId($id);
    if ($p === null) { http_response_code(404); return ['error' => 'plan inconnu']; }
    $b = body();
    $role = in_array($b['role'] ?? '', VI_ROLES, true) ? $b['role'] : 'consultant';
    $qui = viQui($b);
    $now = date('Y-m-d H:i:s');
    $set = []; $args = [];
    // Contenu : titre, détail, priorité, assigné, échéance — consultant et admin.
    if ($role !== 'franchise') {
        if (isset($b['titre']) && trim((string) $b['titre']) !== '') { $set[] = 'titre = ?'; $args[] = mb_substr(trim((string) $b['titre']), 0, 190); }
        if (array_key_exists('detail', $b)) { $set[] = 'detail = ?'; $args[] = mb_substr((string) $b['detail'], 0, 2000) ?: null; }
        if (in_array($b['priorite'] ?? '', VI_PRIORITES, true)) { $set[] = 'priorite = ?'; $args[] = $b['priorite']; }
        if (in_array($b['assigne'] ?? '', VI_ASSIGNES, true)) { $set[] = 'assigne = ?'; $args[] = $b['assigne']; }
        if (array_key_exists('echeance', $b)) { $set[] = 'echeance = ?'; $args[] = viDate($b['echeance'] ?? null); }
        if (array_key_exists('campagne_id', $b)) { $set[] = 'campagne_id = ?'; $args[] = (int) $b['campagne_id'] > 0 ? (int) $b['campagne_id'] : null; }
    }
    $photoId = null;
    if (!empty($b['photo_client_id'])) {
        $ph = Db::row('SELECT id FROM con_visite_photo WHERE client_id = ?', [mb_substr((string) $b['photo_client_id'], 0, 40)]);
        $photoId = $ph ? (int) $ph['id'] : null;
    } elseif (!empty($b['photo_id'])) { $photoId = (int) $b['photo_id']; }
    if ($photoId !== null) { $set[] = 'photo_id = ?'; $args[] = $photoId; Db::exec('UPDATE con_visite_photo SET plan_id = ? WHERE id = ?', [(int) $p['id'], $photoId]); }
    $vers = (string) ($b['statut'] ?? '');
    // Une action du franchiseur (décidée en visio) : le franchisé la lit, il ne la corrige pas (visio_reunion.php).
    if ($role === 'franchise' && ($p['pour'] ?? null) === 'franchiseur' && ($vers !== '' || $photoId !== null)) {
        http_response_code(409);
        return ['error' => 'cette action est au franchiseur : le consultant la termine', 'plan' => viPlanLigne($p)];
    }
    if ($vers !== '') {
        if (!in_array($vers, VI_STATUTS_PLAN, true)) { http_response_code(422); return ['error' => 'statut inconnu']; }
        $permis = VI_TRANSITIONS[$role][$p['statut']] ?? [];
        if ($vers !== $p['statut'] && !in_array($vers, $permis, true)) {
            http_response_code(409);
            return ['error' => 'passage ' . $p['statut'] . ' → ' . $vers . ' refusé pour ' . $role, 'plan' => viPlanLigne($p)];
        }
        if ($vers !== $p['statut']) {
            $set[] = 'statut = ?'; $args[] = $vers;
            if ($vers === 'ferme') { $set[] = 'ferme_le = ?'; $args[] = $now; }
            if ($vers === 'reprendre') { $set[] = 'retour = ?'; $args[] = mb_substr((string) ($b['retour'] ?? $b['commentaire'] ?? ''), 0, 1000) ?: null; }
            if ($vers === 'escalade') { $set[] = 'escalade_motif = ?'; $args[] = mb_substr((string) ($b['escalade_motif'] ?? $b['commentaire'] ?? ''), 0, 1000) ?: null; }
            Db::exec('INSERT INTO con_visite_action_evt (plan_id, quand, qui, de_statut, vers_statut, commentaire, photo_id) VALUES (?,?,?,?,?,?,?)',
                [(int) $p['id'], $now, $qui, $p['statut'], $vers, mb_substr((string) ($b['commentaire'] ?? $b['retour'] ?? ''), 0, 1000) ?: null, $photoId]);
        }
    }
    if (!$set) { return ['ok' => true, 'plan' => viPlanLigne($p)]; }
    $set[] = 'maj_le = ?'; $args[] = $now; $args[] = (int) $p['id'];
    Db::exec('UPDATE con_visite_action SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
    $shop = (string) $p['shop_id']; $court = viMagasins()[$shop]['court'] ?? $shop;
    if ($vers !== '' && $vers !== $p['statut']) {
        $t = $p['titre'];
        if ($vers === 'attente')   { viNotifier('admin', 'Correction reçue — ' . $court, $t . ' : photo à valider', 'visites/?role=admin', 'valider-' . $p['id']); }
        if ($vers === 'reprendre') { viNotifier($shop, 'À reprendre — ' . $court, $t . ($b['retour'] ?? '' ? ' : ' . $b['retour'] : ''), 'dashboard/?shop=' . rawurlencode($shop) . '&vue=actions', 'plan-' . $p['id']); }
        if ($vers === 'valide')    { viNotifier($shop, 'Correction validée — ' . $court, $t, 'dashboard/?shop=' . rawurlencode($shop) . '&vue=actions', 'plan-' . $p['id']); }
        if ($vers === 'escalade')  { viNotifier('admin', 'Escalade — ' . $court, $p['priorite'] . ' ' . $t, 'visites/?role=admin', 'escalade-' . $p['id']); }
        journalAdd($qui, 'Plan d’action', null, $court . ' : « ' . $t . ' » ' . $p['statut'] . ' → ' . $vers);
        // Une action d'une visio validée ou fermée : la confirmation aux participants (une fois).
        if (function_exists('vioApresTransition')) { vioApresTransition($p, $vers); }
    }
    return ['ok' => true, 'plan' => viPlanLigne(Db::row('SELECT * FROM con_visite_action WHERE id = ?', [(int) $p['id']]))];
}

/* --- écritures : MSP, équipe, réglages ---------------------------------------- */

/** POST /msp — le rapport mystery shopper du mois (score, rubriques, PDF facultatif). */
function wr_msp_post(): array
{
    ensureVisites();
    $b = body();
    $shop = trim((string) ($b['shop'] ?? ''));
    if (!isset(viMagasins()[$shop])) { http_response_code(422); return ['error' => 'magasin inconnu']; }
    $mois = (string) ($b['mois'] ?? date('Y-m'));
    if (!preg_match('/^\d{4}-\d{2}$/', $mois)) { http_response_code(422); return ['error' => 'mois attendu AAAA-MM']; }
    // Un seul encodage (24/10/2026) : le rapport entre dans la table du scoring, un passage rangé dans son trimestre.
    // L'ancienne écriture dans con_msp, jamais atteinte, est retirée (19/11/2026) : con_msp ne se lit plus que pour
    // l'historique d'avant.
    if (!function_exists('suMspEnregistrer')) { http_response_code(503); return ['error' => 'le module Suivi des franchisés n’est pas chargé']; }
    $rub = [];
    foreach (is_array($b['rubriques'] ?? null) ? $b['rubriques'] : [] as $k => $v) { if (is_numeric($v)) { $rub[(string) $k] = (float) $v; } }
    if ($rub === []) { http_response_code(422); return ['error' => 'au moins une rubrique notée sur 20']; }
    $r = suMspEnregistrer($shop, $mois === date('Y-m') ? date('Y-m-d') : $mois . '-01', null, null, $rub, (string) ($b['commentaires'] ?? ''), $b['fichier'] ?? null, true, viQui($b));
    return !empty($r['error']) ? $r : ['ok' => true, 'msp' => viMsp($shop, 4)[$shop] ?? []];
}

/** DELETE /msp/{id} */
function wr_msp_delete(int $id): array
{
    ensureVisites();
    Db::exec('DELETE FROM con_msp WHERE id = ?', [$id]);
    return ['ok' => true];
}

/** PUT /equipe/{shop} — un relevé d'effectif. */
function wr_equipe_put(string $shop): array
{
    ensureVisites();
    if (!isset(viMagasins()[$shop])) { http_response_code(422); return ['error' => 'magasin inconnu']; }
    $b = body();
    $n = fn ($k) => isset($b[$k]) && $b[$k] !== '' && is_numeric($b[$k]) ? max(0, min(99, (int) $b[$k])) : null;
    Db::exec('INSERT INTO con_equipe_releve (shop_id, releve_le, effectif, prevu, departs, par) VALUES (?,?,?,?,?,?)',
        [$shop, viDate($b['releve_le'] ?? null) ?? date('Y-m-d'), $n('effectif'), $n('prevu'), $n('departs'), viQui($b)]);
    return ['ok' => true, 'equipe' => viEquipe($shop)[$shop] ?? null];
}

/** La checklist envoyée aux réglages, normalisée : les modules connus, chacun avec ses questions (src/visites_questions.php). */
function viChecklistEnvoyee(mixed $x): array
{
    $cl = [];
    foreach (is_array($x) ? $x : [] as $m) {
        $id = is_array($m) && in_array($m['id'] ?? '', VI_MODULES, true) ? $m['id'] : null;
        if ($id === null) { continue; }
        // Type de réponse, choix, bornes, libellés FR et NL : src/visites_questions.php.
        $cl[] = viModuleNormalise($m, $id);
    }
    return $cl;
}

/** PUT /visites/reglages — checklist, seuils, fréquences. */
function wr_visites_reglages_put(): array
{
    ensureVisites();
    $b = body();
    $form = isset($b['checklist']) ? viFormulaireReguliere() : null;
    // La régulière qui a son formulaire TF Buddy (lot 2, 10/12/2026) : sa checklist se règle dans Types de visite. Les réglages
    // renvoient à chaque enregistrement la liste qu'ils ont reçue (la standard, ou la résolue lue avant elle) : elle passe
    // sans rien écrire ; une checklist changée est refusée, rien n'est écrit.
    if ($form !== null) {
        $lue = static fn (mixed $x): array => viAvecNl(viChecklistEnvoyee($x));
        $envoi = $lue($b['checklist']);
        if ($envoi != $lue(viChecklistStandard()) && $envoi != $lue(viChecklist())) {
            http_response_code(422); return ['error' => 'Le formulaire de la Régulière se règle dans Types de visite'];
        }
    }
    elseif (isset($b['checklist'])) {
        $cl = viChecklistEnvoyee($b['checklist']);
        viSettingSet('visitesChecklist', $cl ?: viChecklistDefaut());
    }
    // Les questions des photos du jour : trois, fixes ; leur type, leurs libellés, leur score se règlent.
    if (isset($b['photos']) && is_array($b['photos'])) { viSettingSet('visitesPhotos', viPhotosNormalise($b['photos'])); }
    // La charte de communication : les supports s'ajoutent et se retirent ; chacun reste Oui / Non avec photo exigée.
    if (isset($b['charte']) && is_array($b['charte'])) { viSettingSet('visitesCharte', viCharteNormalise($b['charte'])); }
    if (isset($b['seuils']) && is_array($b['seuils'])) {
        $s = viSeuils(); $d = viSeuilsDefaut();
        foreach ($d as $k => $v) {
            if (!array_key_exists($k, $b['seuils'])) { continue; }
            $x = $b['seuils'][$k];
            if (is_array($v)) {
                $m = [];
                foreach (is_array($x) ? $x : [] as $kk => $vv) { if (is_string($kk) && preg_match('/^[a-z0-9_:*\-]{1,48}$/', $kk) === 1) { $m[$kk] = (bool) $vv; } }
                $s[$k] = $m;
            }
            elseif (is_bool($v)) { $s[$k] = (bool) $x; }
            elseif (is_int($v)) { $s[$k] = max(0, (int) $x); }
            elseif (is_float($v)) { $s[$k] = (float) $x; }
            else { $s[$k] = mb_substr(trim((string) $x), 0, 190); }
        }
        if (!empty($s['mailSynthese']) && !filter_var($s['mailSynthese'], FILTER_VALIDATE_EMAIL)) { http_response_code(422); return ['error' => 'adresse de synthèse invalide']; }
        viSettingSet('visitesSeuils', $s);
    }
    if (isset($b['frequence']) && is_array($b['frequence'])) {
        $f = [];
        foreach ($b['frequence'] as $shop => $j) { if (isset(viMagasins()[(string) $shop]) && (int) $j > 0) { $f[(string) $shop] = min(90, (int) $j); } }
        viSettingSet('visitesFrequence', $f);
    }
    return ['ok' => true, 'checklist' => viChecklistStandard(), 'photos' => viPhotos(), 'charte' => viCharte(), 'seuils' => viSeuils(), 'frequence' => setting('visitesFrequence', []) ?: (object) []];
}

/* --- synthèse et horloge ------------------------------------------------------- */

/** GET /visites/synthese — la synthèse réseau de Sam, du jour. */
function ep_visites_synthese(): array
{
    ensureVisites();
    $sauve = $_GET; $_GET = ['role' => 'admin'];
    try { $app = ep_visites_app(); } finally { $_GET = $sauve; }
    $auj = date('Y-m-d'); $lundi = date('Y-m-d', strtotime('monday this week'));
    $plans = $app['plans'];
    $enCours = array_filter($plans, fn ($p) => in_array($p['statut'], ['ouvert', 'reprendre', 'escalade'], true));
    $attente = array_filter($plans, fn ($p) => $p['statut'] === 'attente');
    $fermes = array_filter($plans, fn ($p) => $p['statut'] === 'ferme' && (string) $p['ferme_le'] >= $lundi);
    $compte = fn ($prio) => count(array_filter($enCours, fn ($p) => $p['priorite'] === $prio));
    $escalades = []; $actions = [];
    $mags = viMagasins();
    foreach ($enCours as $p) {
        $court = $mags[$p['shop']]['court'] ?? $p['shop'];
        if ($p['priorite'] === 'P0' && ($p['retard'] > 0 || $p['statut'] === 'escalade')) {
            $escalades[] = ['feu' => 'rouge', 'shop' => $p['shop'], 'titre' => $court . ' — ' . $p['priorite'] . ' ' . $p['titre'], 'detail' => ($p['retard'] ? 'échéance dépassée de ' . $p['retard'] . ' j' : 'escaladé') . ($p['photo_id'] ? '' : ' · aucune photo')];
            $actions[] = 'Appeler le franchisé de ' . $court . ' (' . $p['titre'] . ')';
        }
    }
    foreach ($attente as $p) {
        $j = (int) ((time() - strtotime((string) $p['maj_le'])) / 86400);
        $court = $mags[$p['shop']]['court'] ?? $p['shop'];
        if ($j >= 2) { $escalades[] = ['feu' => 'orange', 'shop' => $p['shop'], 'titre' => $court . ' — correction reçue, pas encore validée', 'detail' => 'en attente admin depuis ' . $j . ' j']; }
        $actions[] = 'Valider la photo de ' . $court . ' (' . $p['titre'] . ')';
    }
    foreach ($app['boutiques'] as $b) {
        if ($b['due']) { $actions[] = 'Planifier ' . $b['court'] . ' (' . $b['due'] . ')'; }
        if ($b['google'] && $b['google']['faibles'] >= 2) { $escalades[] = ['feu' => 'orange', 'shop' => $b['id'], 'titre' => $b['court'] . ' — ' . $b['google']['faibles'] . ' avis ≤ 2/5 sur 30 jours', 'detail' => 'à lire avant la prochaine visite']; }
        if ($b['prochaineVisite'] && $b['prochaineVisite']['le'] === $auj) { $actions[] = 'Visite aujourd’hui : ' . $b['court'] . ' ' . $b['prochaineVisite']['h'] . ' (' . $b['prochaineVisite']['consultant'] . ')'; }
    }
    $semaine = []; $nbVisites = 0; $checklists = 0;
    foreach ($app['visites'] as $v) {
        if ($v['prevu_le'] < $lundi || $v['statut'] === 'annulee') { continue; }
        $semaine[$v['consultantNom'] ?: 'Sans consultant'] = ($semaine[$v['consultantNom'] ?: 'Sans consultant'] ?? 0) + 1;
        $nbVisites++;
        if ($v['statut'] === 'terminee') { $checklists++; }
    }
    $photos = count(array_filter($app['photos'], fn ($p) => (string) $p['prise_a'] >= $lundi));
    return ['date' => $auj, 'boutiques' => $app['boutiques'], 'reseau' => $app['reseau'],
        'compteurs' => ['enCours' => count($enCours), 'p0' => $compte('P0'), 'p1' => $compte('P1'), 'p2' => $compte('P2'), 'attente' => count($attente), 'fermes' => count($fermes)],
        'escalades' => $escalades, 'actions' => array_slice(array_values(array_unique($actions)), 0, 8),
        'consultants' => $semaine, 'visitesSemaine' => $nbVisites, 'checklists' => $checklists, 'photosSemaine' => $photos];
}

function viSyntheseHtml(array $s): string
{
    $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    // Le feu en toutes lettres, point de couleur devant (design system : pas d'emoji).
    $feu = ['vert' => '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#3f7a52;margin-right:5px"></span>vert', 'orange' => '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#B0792A;margin-right:5px"></span>orange', 'rouge' => '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#A32014;margin-right:5px"></span>rouge'];
    $h = '<h2 style="font-family:Gotham,Helvetica,Arial,sans-serif">Synthèse réseau — ' . $e(date('d/m/Y', strtotime($s['date']))) . '</h2>';
    $c = $s['compteurs'];
    $h .= '<p>Plans d’action en cours : <b>' . $c['enCours'] . '</b> (' . $c['p0'] . ' P0 · ' . $c['p1'] . ' P1 · ' . $c['p2'] . ' P2) · en attente de validation : <b>' . $c['attente'] . '</b> · fermés cette semaine : <b>' . $c['fermes'] . '</b></p>';
    $h .= '<table cellpadding="6" style="border-collapse:collapse;font-size:13px"><tr style="text-align:left"><th>Boutique</th><th>Feu</th><th>Dernière visite</th><th>CA semaine</th><th>Google</th><th>Planogramme</th><th>Actions</th><th>Signal</th></tr>';
    foreach ($s['boutiques'] as $b) {
        $h .= '<tr style="border-top:1px solid #e6e0d8"><td><b>' . $e($b['court']) . '</b></td><td>' . $feu[$b['feu']] . '</td><td>' . $e($b['derniereVisite'] ? $b['derniereVisite']['le'] . ' · ' . $b['derniereVisite']['consultant'] : '—') . '</td>'
            . '<td>' . ($b['ca'] ? number_format($b['ca']['ca'], 0, ',', ' ') . ' € · ' . ($b['ca']['pct'] !== null ? $b['ca']['pct'] . ' %' : '') : '—') . '</td>'
            . '<td>' . ($b['google'] && $b['google']['note'] !== null ? number_format((float) $b['google']['note'], 1, ',', '') . ' (' . $b['google']['avis'] . ')' : '—') . '</td>'
            . '<td>' . ($b['plano'] ? $b['plano']['pct'] . ' %' : '—') . '</td><td>' . $b['plansOuverts'] . ($b['p0'] ? ' · ' . $b['p0'] . ' P0' : '') . '</td>'
            . '<td>' . $e(implode(' · ', array_slice($b['motifs'], 0, 2))) . '</td></tr>';
    }
    $h .= '</table>';
    if ($s['escalades']) { $h .= '<h3>Escalades possibles</h3><ul>'; foreach ($s['escalades'] as $x) { $h .= '<li>' . $feu[$x['feu']] . ' ' . $e($x['titre']) . ' — <i>' . $e($x['detail']) . '</i></li>'; } $h .= '</ul>'; }
    $diags = array_filter($s['boutiques'], fn ($b) => !empty($b['derniereVisite']['reco']) || !empty($b['derniereVisite']['causes']));
    if ($diags) {
        $h .= '<h3>Vu sur place — le vrai problème</h3><ul>';
        foreach ($diags as $b) { $dv = $b['derniereVisite']; $h .= '<li><b>' . $e($b['court']) . '</b> (' . $e($dv['le']) . ', ' . $e($dv['consultant']) . ') : ' . $e(implode(', ', array_map(fn ($c) => viCausesDiag()[$c] ?? $c, $dv['causes'] ?? []))) . ($dv['reco'] ? ' — « ' . $e($dv['reco']) . ' »' : '') . '</li>'; }
        $h .= '</ul>';
    }
    if ($s['actions']) { $h .= '<h3>Actions requises aujourd’hui</h3><ol>'; foreach ($s['actions'] as $a) { $h .= '<li>' . $e($a) . '</li>'; } $h .= '</ol>'; }
    $h .= '<p style="color:#7a736a;font-size:12px">Cette semaine : ' . $s['visitesSemaine'] . ' visites · ' . $s['checklists'] . ' terminées · ' . $s['photosSemaine'] . ' photos.</p>';
    return $h;
}

/**
 * L'horloge (toutes les 5 minutes par bin/visites_cron.sh) : escalade
 * automatique des P0 dépassés, rappels J-1 et jour J, synthèse du matin.
 * Chaque tâche journalière marque sa date dans `visitesCron` : elle ne
 * s'exécute qu'une fois par jour, même si le cron appelle plus souvent.
 */
function viHorloge(bool $force = false): array
{
    ensureVisites();
    $s = viSeuils();
    $etat = setting('visitesCron', []); if (!is_array($etat)) { $etat = []; }
    $auj = date('Y-m-d'); $heure = date('H:i');
    $fait = ['escalades' => 0, 'rappelsJ1' => 0, 'rappelsJour' => 0, 'synthese' => false, 'mails' => 0];
    $mags = viMagasins();
    // 1. Un P0 (ou P1) ouvert dont l'échéance est dépassée de `escaladeJours` : escaladé, l'admin prévenu.
    $limite = date('Y-m-d', strtotime('-' . (int) $s['escaladeJours'] . ' days'));
    foreach (Db::rows('SELECT * FROM con_visite_action WHERE statut IN (\'ouvert\', \'reprendre\') AND priorite = \'P0\' AND echeance IS NOT NULL AND echeance < ?', [$limite]) as $p) {
        $now = date('Y-m-d H:i:s');
        Db::exec('UPDATE con_visite_action SET statut = \'escalade\', escalade_motif = ?, maj_le = ? WHERE id = ?', ['échéance dépassée (automatique)', $now, (int) $p['id']]);
        Db::exec('INSERT INTO con_visite_action_evt (plan_id, quand, qui, de_statut, vers_statut, commentaire) VALUES (?,?,?,?,?,?)', [(int) $p['id'], $now, 'horloge', $p['statut'], 'escalade', 'échéance dépassée']);
        $court = $mags[(string) $p['shop_id']]['court'] ?? $p['shop_id'];
        viNotifier('admin', 'Escalade automatique — ' . $court, 'P0 « ' . $p['titre'] . ' » : échéance dépassée', 'visites/?role=admin', 'escalade-' . $p['id']);
        $fait['escalades']++;
    }
    $mails = !empty($s['mails']) && class_exists('Smtp') && Smtp::configured();
    // 2. Rappel J-1, le soir : consultant et franchisé.
    if (($force || $heure >= (string) $s['rappelJ1']) && ($etat['j1'] ?? '') !== $auj) {
        $demain = date('Y-m-d', strtotime('+1 day'));
        foreach (Db::rows('SELECT * FROM con_visite WHERE prevu_le = ? AND statut IN (\'planifiee\', \'confirmee\')', [$demain]) as $v) {
            $shop = (string) $v['shop_id']; $court = $mags[$shop]['court'] ?? $shop;
            $ouverts = Db::rows('SELECT priorite, titre FROM con_visite_action WHERE shop_id = ? AND statut IN (\'ouvert\', \'reprendre\', \'escalade\') ORDER BY FIELD(priorite, \'P0\', \'P1\', \'P2\') LIMIT 2', [$shop]);
            $suite = $ouverts ? ' — ' . implode(', ', array_map(fn ($o) => $o['priorite'] . ' ' . $o['titre'], $ouverts)) : '';
            viNotifier('c:' . $v['consultant_id'], 'Demain ' . $v['debut_h'] . ' — ' . $court, 'Visite prévue' . $suite, 'visites/?role=consultant&id=' . rawurlencode((string) $v['consultant_id']) . '#fiche/' . $v['id'], 'j1-' . $v['id']);
            // Une visite inopinée ne prévient pas le magasin.
            if (!function_exists('suAnnoncee') || suAnnoncee($v)) { viNotifier($shop, 'Visite demain ' . $v['debut_h'], $v['consultant_nom'] . ' passe demain' . ($ouverts ? ' — préparez : ' . $ouverts[0]['titre'] : ''), 'dashboard/?shop=' . rawurlencode($shop) . '&vue=actions', 'j1-' . $v['id']); }
            $fait['rappelsJ1']++;
            if ($mails) {
                foreach (viConsultants() as $c) {
                    if ($c['id'] === (string) $v['consultant_id'] && !empty($c['email'])) {
                        try { if (Smtp::envoyer($c['email'], 'Demain ' . $v['debut_h'] . ' — visite ' . $court, '<p>Visite prévue demain ' . $v['debut_h'] . ' à ' . htmlspecialchars($court) . '.' . htmlspecialchars($suite) . '</p>')) { $fait['mails']++; } } catch (Throwable $e) { /* le push a déjà prévenu */ }
                    }
                }
            }
        }
        $etat['j1'] = $auj;
    }
    // 3. Le matin : rappel du jour et synthèse.
    if (($force || $heure >= (string) $s['rappelJour']) && ($etat['jour'] ?? '') !== $auj) {
        foreach (Db::rows('SELECT * FROM con_visite WHERE prevu_le = ? AND statut IN (\'planifiee\', \'confirmee\')', [$auj]) as $v) {
            $shop = (string) $v['shop_id']; $court = $mags[$shop]['court'] ?? $shop;
            viNotifier('c:' . $v['consultant_id'], 'Aujourd’hui ' . $v['debut_h'] . ' — ' . $court, 'Ouvrez la fiche avant d’entrer', 'visites/?role=consultant&id=' . rawurlencode((string) $v['consultant_id']) . '#fiche/' . $v['id'], 'jour-' . $v['id']);
            $fait['rappelsJour']++;
        }
        $etat['jour'] = $auj;
    }
    if (($force || $heure >= (string) $s['syntheseHeure']) && ($etat['synthese'] ?? '') !== $auj) {
        $synt = ep_visites_synthese();
        viNotifier('admin', 'Synthèse du ' . date('d/m'), $synt['compteurs']['enCours'] . ' plans en cours · ' . $synt['compteurs']['attente'] . ' à valider · ' . count($synt['escalades']) . ' escalade(s)', 'visites/?role=admin#synthese', 'synthese-' . $auj);
        if ($mails && !empty($s['mailSynthese'])) {
            try { if (Smtp::envoyer((string) $s['mailSynthese'], 'Synthèse réseau — ' . date('d/m/Y'), viSyntheseHtml($synt))) { $fait['mails']++; } } catch (Throwable $e) { /* la page reste */ }
        }
        $fait['synthese'] = true;
        $etat['synthese'] = $auj;
    }
    // Le suivi des franchisés : ordre du jour des visites annoncées, rapports en retard, relances.
    if (function_exists('suHorloge')) { try { suHorloge($fait); } catch (Throwable $e) { $fait['suiviErreur'] = $e->getMessage(); } }
    // L'audit des fournisseurs : relances des franchisés qui n'ont pas répondu, clôture à la date dite (src/audits.php).
    if (function_exists('auHorloge')) { try { auHorloge($fait); } catch (Throwable $e) { $fait['auditsErreur'] = $e->getMessage(); } }
    $etat['dernier'] = date('Y-m-d H:i:s');
    viSettingSet('visitesCron', $etat);
    return ['ok' => true, 'fait' => $fait, 'etat' => $etat];
}

/** GET /visites/cron?jeton= — l'entrée du cron. */
function ep_visites_cron(): array
{
    ensureVisites();
    $jeton = (string) ($_GET['jeton'] ?? '');
    if ($jeton === '' || !hash_equals((string) setting('visitesJeton', ''), $jeton)) { http_response_code(403); return ['error' => 'jeton invalide']; }
    $r = viHorloge(false);
    // Les revues de tâche des visites terminées, dans TF Buddy (lot A, visites_tfb_sync.php).
    if (function_exists('vsyCron')) { $r['tfb'] = vsyCron(); }
    return $r;
}

/** POST /visites/tick — l'horloge, tout de suite, depuis le cockpit. */
function wr_visites_tick(): array
{
    return viHorloge((bool) (body()['force'] ?? false));
}

/** Les réglages tels que le cockpit les montre, avec l'adresse du cron. */
function ep_visites_reglages(): array
{
    ensureVisites();
    return ['checklist' => viChecklistStandard(), 'photos' => viPhotos(), 'charte' => viCharte(), 'seuils' => viSeuils(), 'frequence' => setting('visitesFrequence', []) ?: (object) [],
        'types' => function_exists('vcTypesCourts') ? vcTypesCourts() : [], 'cadre' => function_exists('vcCadre') ? vcCadre() : [],
        'cron' => setting('visitesCron', []) ?: (object) [], 'cronUrl' => rtrim(rapBaseUrl(), '/') . '/api/cockpit/visites/cron?jeton=' . rawurlencode((string) setting('visitesJeton', '')),
        'smtp' => class_exists('Smtp') && Smtp::configured(), 'magasins' => array_values(viMagasins()), 'consultants' => viConsultants()];
}
