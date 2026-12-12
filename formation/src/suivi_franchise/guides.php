<?php

namespace SuiviFranchise;

/* Suivi franchisé (12/12/2026) : recopié TEL QUEL de atelier-espace-candidat/app/crm/api/lib/guides.php dans l'espace de noms
 * SuiviFranchise (fonctions du CRM redéfinies par socle.php) ; seules différences : les tables renommées (for_…), et
 * les lectures du CRM remplacées par le dossier du suivi (for_sf_dossiers, for_sf_etapes, for_fmt_designations,
 * for_sf_fil) ou l'API du CRM (sf_crm) — chacune marquée d'un commentaire. */

/**
 * Suivi candidat franchisé → « Guides » (client, 5 nov. 2026 ; maquette validée : « 1 oui 2 oui 3
 * propose ») : un écran pour ce qui suit la signature — par dossier (qui fait quoi après la signature
 * du DIP puis du contrat, documents PDF, liens, formateurs, pack de signature), le contenu du Guide
 * pré-ouverture (sections, démarches avec qui / échéance / preuve, reliées au countdown), les
 * formations et compétences (formation.php : critères « Réussi si… », heures, renouvellement…) et
 * l'examen : journée test, attestation, équipe formée, renouvellements.
 *
 * Tables : for_gd_equipe (les collaborateurs du franchisé et la validation de leur plan),
 * for_gd_recyclages (renouvellements faits), for_gd_rappels (rappels envoyés).
 * Réglages : guide_preouverture (sections et points, JSON ; absent = GD_SECTIONS_DEFAUT),
 * guides_regles {examen, theorique, formation, ouverture, equipe} (les règles du parcours : toutes vraies par défaut).
 * « formation » (client, 12 déc. 2026 : « Bloquer la validation ») : l'étape « Formation » attend chaque bloc d'avant
 * l'ouverture (un point de phase « pre ») validé et signé, ses points bloquants de cette phase réussis — gd_etat → formation.
 *
 * Depuis le lot 4b de la fusion « Manuel du réseau » (06/11/2026), les sections et points du Guide pré-ouverture
 * s'éditent dans le Cockpit › Formation (Manuel du réseau › Pré-ouverture) : gd_guide() les y lit ; le réglage local
 * et GD_SECTIONS_DEFAUT ne servent plus qu'en repli (Cockpit jamais lu). Depuis le lot 6, PUT|DELETE
 * /guides/preouverture répondent 410 « s'édite désormais dans le Cockpit (Manuel du réseau) » (mo_retire).
 */

require_once __DIR__ . '/formation.php';

const GD_QUI = [
    'franchise' => ['Franchisé', 'Franchisenemer'],
    'atelier' => ['L’Atelier By', 'L’Atelier By'],
    'ensemble' => ['Ensemble', 'Samen'],
    'formateurs' => ['Formateurs', 'Opleiders'],
];

/** Les profils de l'équipe (les plans de formation par profil du guide des formations). */
const GD_PROFILS = [
    'gerant' => ['Gérant (le franchisé)', 'Zaakvoerder (de franchisenemer)'],
    'vendeur' => ['Vendeur ou vendeuse', 'Verkoper of verkoopster'],
    'etudiant' => ['Étudiant ou flexi-job', 'Student of flexi-job'],
    'multi' => ['Plusieurs boutiques', 'Meerdere winkels'],
];

/** Le contenu du guide par défaut : [k, titre FR, titre NL, intro FR, intro NL, type, points [k, FR, NL, qui, J-, preuve FR, preuve NL]]. */
const GD_SECTIONS_DEFAUT = [
    ['admin', 'Démarches administratives et légales', 'Administratieve en wettelijke stappen',
        'Avant d’ouvrir, votre société doit être en ordre auprès de la BCE, de la TVA et de l’AFSCA. Chaque point a une preuve à garder : votre consultant la vérifie à la journée test.',
        'Vóór de opening moet uw vennootschap in orde zijn bij de KBO, de btw en het FAVV. Bij elk punt hoort een bewijs om te bewaren: uw consulent controleert het op de testdag.', 'points', [
        ['bce', 'Inscription à la BCE (guichet d’entreprise)', 'Inschrijving in de KBO (ondernemingsloket)', 'franchise', 90, 'Extrait BCE', 'Uittreksel KBO'],
        ['tva', 'Numéro de TVA activé', 'Btw-nummer geactiveerd', 'franchise', 85, 'Attestation', 'Attest'],
        ['banque', 'Compte bancaire professionnel', 'Professionele bankrekening', 'franchise', 90, 'Attestation bancaire', 'Bankattest'],
        ['secsoc', 'Affiliation à un secrétariat social', 'Aansluiting bij een sociaal secretariaat', 'franchise', 60, 'Contrat', 'Contract'],
        ['onss', 'Inscription comme employeur à l’ONSS', 'Inschrijving als werkgever bij de RSZ', 'franchise', 45, 'Numéro ONSS', 'RSZ-nummer'],
        ['afsca', 'Enregistrement et autorisation AFSCA', 'Registratie en toelating FAVV', 'franchise', 45, 'Autorisation', 'Toelating'],
        ['rc', 'Assurance responsabilité civile exploitation', 'Verzekering burgerlijke aansprakelijkheid uitbating', 'franchise', 30, 'Police', 'Polis'],
        ['incendie', 'Assurance incendie et dégâts des eaux', 'Brand- en waterschadeverzekering', 'franchise', 30, 'Police', 'Polis'],
        ['at', 'Assurance accidents du travail', 'Arbeidsongevallenverzekering', 'franchise', 30, 'Police', 'Polis'],
        ['energie', 'Contrats d’énergie et compteurs au nom de la société', 'Energiecontracten en meters op naam van de vennootschap', 'franchise', 60, '', ''],
        ['dechets', 'Contrat de collecte des déchets', 'Contract voor afvalophaling', 'franchise', 30, 'Contrat', 'Contract'],
        ['incendie_eq', 'Extincteurs et couverture anti-feu', 'Brandblussers en blusdeken', 'franchise', 38, 'Facture', 'Factuur'],
        ['reglement', 'Règlement de travail', 'Arbeidsreglement', 'franchise', 20, 'Règlement signé', 'Getekend reglement'],
        ['repas', 'Contrat chèques-repas (Monizze…)', 'Contract maaltijdcheques (Monizze…)', 'franchise', 22, '', ''],
        ['unisono', 'Unisono (diffusion de musique)', 'Unisono (muziek in de winkel)', 'franchise', 15, 'Déclaration', 'Aangifte'],
        ['affichage', 'Affichages obligatoires (prix, allergènes, horaires, tabac)', 'Verplichte aanplakking (prijzen, allergenen, openingsuren, tabak)', 'ensemble', 7, 'Photo', 'Foto'],
    ]],
    ['equipe', 'Recruter et former son équipe', 'Uw team aanwerven en opleiden',
        'L’ouverture attend que chaque collaborateur ait validé son plan de formation (guide des formations et compétences, plans par profil).',
        'De opening wacht tot elke medewerker zijn opleidingsplan gevalideerd heeft (gids voor opleidingen en competenties, plannen per profiel).', 'points', [
        ['besoin', 'Définir l’équipe : postes, profils et horaires', 'Het team bepalen: functies, profielen en uurroosters', 'ensemble', 60, '', ''],
        ['offres', 'Publier les offres d’emploi', 'De vacatures publiceren', 'franchise', 55, '', ''],
        ['entretiens', 'Séances de recrutement des collaborateurs', 'Rekruteringsgesprekken met de medewerkers', 'ensemble', 52, '', ''],
        ['contrats', 'Contrats de travail signés', 'Arbeidsovereenkomsten getekend', 'franchise', 30, 'Contrats', 'Contracten'],
        ['dimona', 'Déclarations Dimona avant le premier jour', 'Dimona-aangiftes vóór de eerste dag', 'franchise', 10, 'Accusés Dimona', 'Ontvangstbewijzen Dimona'],
        ['uniformes', 'Commande des uniformes', 'Bestelling van de uniformen', 'atelier', 33, '', ''],
        ['plans', 'Plan de formation de chaque collaborateur', 'Opleidingsplan van elke medewerker', 'formateurs', 20, '', ''],
        ['formation', 'Formation des collaborateurs', 'Opleiding van de medewerkers', 'formateurs', 10, 'Plans validés', 'Gevalideerde plannen'],
    ]],
    ['commandes', 'Commandes et stock de départ', 'Bestellingen en startvoorraad',
        'Les commandes à long délai partent les premières ; le stock de départ arrive les derniers jours.',
        'Bestellingen met een lange levertijd gaan eerst; de startvoorraad komt de laatste dagen.', 'points', [
        ['froid', 'Chambre froide : confirmation de commande', 'Koelcel: bevestiging van de bestelling', 'franchise', 61, 'Bon de commande', 'Bestelbon'],
        ['cuisine', 'Mobilier de cuisine : livraison', 'Keukenmeubilair: levering', 'franchise', 46, '', ''],
        ['tpe', 'Terminal de paiement : commande', 'Betaalterminal: bestelling', 'franchise', 47, '', ''],
        ['caisse', 'Caisse : livraison et installation', 'Kassa: levering en installatie', 'atelier', 25, '', ''],
        ['entretien', 'Produits et matériel d’entretien', 'Schoonmaakproducten en -materiaal', 'franchise', 18, '', ''],
        ['materiel', 'Petit matériel de cuisine', 'Klein keukenmateriaal', 'franchise', 17, '', ''],
        ['disposables', 'Emballages et disposables', 'Verpakkingen en wegwerpartikelen', 'franchise', 10, '', ''],
        ['matieres', 'Premier stock de matières premières', 'Eerste voorraad grondstoffen', 'franchise', 5, 'Bons de livraison', 'Leveringsbonnen'],
        ['boissons', 'Stock de départ des boissons', 'Startvoorraad dranken', 'franchise', 5, '', ''],
    ]],
    ['ouverture', 'Journée test, soft opening, ouverture', 'Testdag, soft opening, opening',
        'La journée test est aussi l’examen de fin de formation (bloc 10) : l’ouverture attend l’attestation de fin de formation.',
        'De testdag is ook het examen van einde opleiding (blok 10): de opening wacht op het attest van einde opleiding.', 'points', [
        ['essais', 'Essai de tous les appareils', 'Test van alle toestellen', 'ensemble', 15, '', ''],
        ['test', 'Journée test et examen (bloc 10)', 'Testdag en examen (blok 10)', 'formateurs', 7, 'Fiche du bloc 10 signée', 'Getekende fiche van blok 10'],
        ['soft', 'Soft opening', 'Soft opening', 'ensemble', 3, '', ''],
        ['conformite', 'Vérification de la conformité du Point de Vente', 'Controle van de conformiteit van het Verkooppunt', 'atelier', 2, 'Bordereau de contrôle', 'Controleformulier'],
        ['ouvrir', 'Ouverture du Point de Vente', 'Opening van het Verkooppunt', 'ensemble', 0, '', ''],
    ]],
    ['contacts', 'Contacts utiles', 'Nuttige contacten',
        'Votre consultant et vos formateurs sont repris ci-dessous ; gardez ce guide à portée de main.',
        'Uw consulent en uw opleiders staan hieronder; houd deze gids bij de hand.', 'contacts', [
        ['qualite', 'Service qualité du réseau', 'Kwaliteitsdienst van het netwerk', 'atelier', null, '', ''],
        ['informatique', 'Support informatique (caisse, TF Buddy)', 'Informaticasupport (kassa, TF Buddy)', 'atelier', null, '', ''],
        ['architecte', 'Architecte du réseau', 'Architect van het netwerk', 'atelier', null, '', ''],
        ['comptable', 'Votre comptable', 'Uw boekhouder', 'franchise', null, '', ''],
    ]],
];

const GD_REGLES_DEFAUT = ['examen' => true, 'theorique' => true, 'formation' => true, 'ouverture' => true, 'equipe' => true];

function gd_schema(): void
{
    static $fait = false;
    if ($fait) return;
    sf_exiger_migration();   // jamais une table for_* tant que son ancien nom est une vraie table (migration 008)
    $fait = true;
    fmt_schema();
    if (setting('guides_schema_v') === '1') return;
    $pdo = db();
    $t = 'CHARACTER SET utf8mb4';
    $pdo->exec("CREATE TABLE IF NOT EXISTS for_gd_equipe (
        id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190) NOT NULL, nom VARCHAR(190) NOT NULL,
        profil VARCHAR(20) NOT NULL DEFAULT 'vendeur', valide_le DATE NULL, valide_par VARCHAR(160) NULL,
        cree_le DATETIME NOT NULL, KEY k_gd_eq (prospect)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS for_gd_recyclages (
        id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190) NOT NULL, item VARCHAR(60) NOT NULL,
        le DATE NOT NULL, reussi TINYINT(1) NOT NULL DEFAULT 1, par VARCHAR(160) NULL, com VARCHAR(500) NULL,
        cree_le DATETIME NOT NULL, KEY k_gd_rec (prospect, item)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS for_gd_rappels (
        prospect VARCHAR(190) NOT NULL, item VARCHAR(60) NOT NULL, echeance DATE NOT NULL, envoye_le DATETIME NOT NULL,
        PRIMARY KEY (prospect, item, echeance)) $t");
    try { $pdo->exec('ALTER TABLE for_fmt_formateurs ADD COLUMN envoye_le DATETIME NULL'); } catch (\Throwable $e) { /* déjà là */ }
    setting_put('guides_schema_v', '1');
}

/* ---------------- contenu du Guide pré-ouverture ---------------- */

function gd_txt($v, int $max = 300): array
{
    if (is_string($v)) return ['fr' => mb_substr(trim($v), 0, $max), 'nl' => ''];
    return ['fr' => mb_substr(trim((string) ($v['fr'] ?? '')), 0, $max), 'nl' => mb_substr(trim((string) ($v['nl'] ?? '')), 0, $max)];
}

function gd_defaut(): array
{
    $out = [];
    foreach (GD_SECTIONS_DEFAUT as [$k, $tf, $tn, $if, $in, $type, $pts]) {
        $out[] = ['k' => $k, 'titre' => ['fr' => $tf, 'nl' => $tn], 'intro' => ['fr' => $if, 'nl' => $in], 'type' => $type,
            'points' => array_map(fn ($p) => ['k' => $p[0], 'titre' => ['fr' => $p[1], 'nl' => $p[2]], 'qui' => $p[3], 'j' => $p[4], 'preuve' => ['fr' => $p[5], 'nl' => $p[6]]], $pts)];
    }
    return $out;
}

/**
 * Les sections du guide, nettoyées. Depuis le lot 4b de la fusion « Manuel du réseau » (06/11/2026), le Cockpit ›
 * Formation est l'éditeur du Guide pré-ouverture : ses sections et ses points (GET /formation/ref → preouverture,
 * lus par mo_ref_guides, copie gardée quand le Cockpit est muet) servent d'abord. Repli quand le Cockpit ne les a
 * jamais rendus : le réglage local (guide_preouverture), sinon le contenu de départ.
 */
function gd_guide(): array
{
    static $memo = null;
    if ($memo !== null) return $memo;
    $c = gd_guide_cockpit();
    if ($c) return $memo = $c;
    $r = json_decode((string) (setting('guide_preouverture') ?? ''), true);
    return $memo = (is_array($r) && isset($r['sections']) ? gd_nettoyer((array) $r['sections']) : gd_defaut());
}

/** Le guide du Cockpit dans la forme du CRM (k, titre {fr, nl}, intro {fr, nl}, type, points), ou null. */
function gd_guide_cockpit(): ?array
{
    $p = mo_ref_guides()['preouverture'] ?? null;   // le référentiel du portail Formation, lu sur place (socle.php)
    if (!is_array($p) || !($p['sections'] ?? null)) return null;
    $s = array_map(fn ($x) => ['k' => $x['cle'], 'titre' => ['fr' => $x['fr'], 'nl' => $x['nl']], 'intro' => ['fr' => $x['intro_fr'], 'nl' => $x['intro_nl']], 'type' => $x['type'],
        'points' => array_map(fn ($q) => ['k' => $q['cle'], 'titre' => ['fr' => $q['fr'], 'nl' => $q['nl']], 'qui' => $q['qui'], 'j' => $q['j'],
            'preuve' => ['fr' => $q['preuve_fr'], 'nl' => $q['preuve_nl']]], $x['points'])], $p['sections']);
    return gd_nettoyer($s) ?: null;
}

function gd_nettoyer(array $sections): array
{
    $out = [];
    $vus = [];
    foreach (array_slice($sections, 0, 20) as $s) {
        if (!is_array($s)) continue;
        $k = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($s['k'] ?? ''))) ?: 's' . count($out);
        if (isset($vus[$k])) $k .= count($out);
        $vus[$k] = true;
        $pts = [];
        $vp = [];
        foreach (array_slice((array) ($s['points'] ?? []), 0, 60) as $p) {
            if (!is_array($p)) continue;
            $titre = gd_txt($p['titre'] ?? '', 190);
            if ($titre['fr'] === '') continue;
            $pk = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($p['k'] ?? ''))) ?: 'p' . count($pts);
            if (isset($vp[$pk])) $pk .= count($pts);
            $vp[$pk] = true;
            $j = $p['j'] ?? null;
            $pts[] = ['k' => $pk, 'titre' => $titre, 'qui' => isset(GD_QUI[$p['qui'] ?? '']) ? (string) $p['qui'] : 'franchise',
                'j' => $j === null || $j === '' ? null : max(-60, min(400, (int) $j)), 'preuve' => gd_txt($p['preuve'] ?? '', 120)];
        }
        $out[] = ['k' => $k, 'titre' => gd_txt($s['titre'] ?? '', 120), 'intro' => gd_txt($s['intro'] ?? '', 1200),
            'type' => ($s['type'] ?? '') === 'contacts' ? 'contacts' : 'points', 'points' => $pts];
    }
    return $out;
}

/** Normalisation d'un titre pour retrouver un point du countdown. */
function gd_cle_titre(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ô' => 'o', 'û' => 'u', 'ç' => 'c', '’' => "'"]);
    return preg_replace('/[^a-z0-9]+/', ' ', $s);
}

/** Les points du modèle du countdown, par titre normalisé : id. */
function gd_modele_titres(): array
{
    require_once __DIR__ . '/countdown.php';
    cdn_schema();
    $out = [];
    foreach (db()->query('SELECT id, titre FROM for_cdn_modele') as $r) $out[gd_cle_titre((string) $r['titre'])] = (int) $r['id'];
    return $out;
}

/* gd_a_trancher : restée au CRM (elle lit les modèles des documents). */

/* ---------------- un dossier : ses dates, son countdown, son guide imprimé ---------------- */

/** Le countdown d'un candidat : projet + points (ou null). */
function gd_countdown(string $prospect): ?array
{
    require_once __DIR__ . '/countdown.php';
    cdn_schema();
    $st = db()->prepare('SELECT * FROM for_cdn_projets WHERE prospect = ? AND archive = 0 LIMIT 1');
    $st->execute([$prospect]);
    $pr = $st->fetch();
    if (!$pr) return null;
    $q = db()->prepare('SELECT * FROM for_cdn_points WHERE projet_id = ? ORDER BY position, id');
    $q->execute([(int) $pr['id']]);
    $pts = array_map(fn ($r) => cdn_point_out($r, $pr['ouverture'] ?: null), $q->fetchAll());
    return ['projet' => $pr, 'points' => $pts];
}

/* gd_date_courte, gd_fidelite_lire, gd_dans, gd_fidelite_html, gd_html : restés au CRM (le Guide pré-ouverture généré). */

/* ---------------- les dossiers signés (onglet « Par dossier ») ---------------- */

function gd_etape_dip(): ?int
{
    // Les étapes du suivi (for_sf_etapes, après la signature) au lieu de celles du CRM.
    try { $noms = db()->query('SELECT nom FROM for_sf_etapes ORDER BY position, id')->fetchAll(\PDO::FETCH_COLUMN); } catch (\Throwable $e) { return null; }
    foreach ($noms as $i => $n) if (preg_match('/\bdip\b/i', (string) $n)) return (int) $i;
    return null;
}

/** Index de la première étape dont le nom correspond au motif (journée test, ouverture…). */
function gd_etape(string $motif): ?int
{
    try { $noms = db()->query('SELECT nom FROM for_sf_etapes ORDER BY position, id')->fetchAll(\PDO::FETCH_COLUMN); } catch (\Throwable $e) { return null; }
    foreach ($noms as $i => $n) if (preg_match($motif, (string) $n)) return (int) $i;
    return null;
}

/** L'équipe d'un candidat. */
function gd_equipe(string $prospect): array
{
    gd_schema();
    $st = db()->prepare('SELECT id, nom, profil, valide_le, valide_par FROM for_gd_equipe WHERE prospect = ? ORDER BY id');
    $st->execute([$prospect]);
    return array_map(fn ($r) => ['id' => (int) $r['id'], 'nom' => (string) $r['nom'], 'profil' => (string) $r['profil'],
        'valideLe' => (string) ($r['valide_le'] ?? ''), 'validePar' => (string) ($r['valide_par'] ?? '')], $st->fetchAll());
}

/** L'état de formation d'un candidat pour les règles du parcours (journée test, ouverture). */
function gd_etat(string $prospect): array
{
    gd_schema();
    $vals = fmt_validations($prospect);
    $b10 = null;
    foreach (fmt_blocs() as $b) if ($b['n'] === 10) $b10 = $b;
    $v10 = $vals[10] ?? null;
    $ex = ['valideLe' => $v10 ? (string) $v10['valide_le'] : '', 'reussi' => false, 'rates' => 0];
    if ($v10 && $b10) {
        $ok = true;
        foreach ($b10['items'] as $it) {
            $r = (array) ($v10['items'][$it['id']] ?? []);
            if (fmt_bloq_de($r, $it) && fmt_etat_point($r) !== 'acquis') { $ok = false; $ex['rates']++; }
        }
        $ex['reussi'] = $ok;
    }
    $fo = gd_formation_pre($vals);
    $et = fmt_etat_formation($prospect, $vals);
    $eq = gd_equipe($prospect);
    $nv = count(array_filter($eq, fn ($x) => $x['valideLe'] !== ''));
    require_once __DIR__ . '/examens.php';
    $th = exm_etat($prospect);
    return ['regles' => gd_regles(), 'examen' => $ex, 'theorique' => ['ouvert' => $th['ouvert'], 'reussi' => $th['reussi'], 'reussiLe' => $th['reussiLe'], 'aRefaire' => $th['aRefaire'],
        'essaisFaits' => $th['essaisFaits'], 'essais' => $th['essais'], 'banque' => $th['banque']], 'formation' => $fo, 'attestation' => ['complet' => $et['complet'], 'manque' => $et['manque']],
        'equipe' => ['n' => count($eq), 'valides' => $nv]];
}

/**
 * Les blocs d'avant l'ouverture (un point de phase « pre ») : validés et signés, leurs points bloquants « pre » réussis.
 * `$vals` = fmt_validations(<dossier>). Rend {requis, valides, manque: [n° de bloc]}.
 */
function gd_formation_pre(array $vals): array
{
    $fo = ['requis' => 0, 'valides' => 0, 'manque' => []];
    foreach (fmt_blocs() as $b) {
        $pre = array_values(array_filter($b['items'], fn ($it) => ($it['phase'] ?? 'pre') === 'pre'));
        if (!$pre) continue;
        $fo['requis']++;
        $v = $vals[$b['n']] ?? null;
        $ok = $v && (string) ($v['valide_le'] ?? '') !== '';
        if ($ok) foreach ($pre as $it) {
            $r = (array) ($v['items'][$it['id']] ?? []);
            if (fmt_bloq_de($r, $it) && fmt_etat_point($r) !== 'acquis') { $ok = false; break; }
        }
        if ($ok) $fo['valides']++; else $fo['manque'][] = (int) $b['n'];
    }
    return $fo;
}

function gd_regles(): array
{
    $r = json_decode((string) (setting('guides_regles') ?? ''), true);
    $out = GD_REGLES_DEFAUT;
    if (is_array($r)) foreach ($out as $k => $v) if (array_key_exists($k, $r)) $out[$k] = (bool) $r[$k];
    return $out;
}

/**
 * Les documents du CRM d'un dossier (au CRM : legal_suivi et la table de ses documents) : la route d'intégration
 * `dossier-documents?cand=<id>` — {contratSigneLe, dipValide, remise, packLe, docs: {dip, contrat…},
 * pieces: {sorte: {id, le, nom}}, documents: [{code, nom, le, id}]}. `$prelire` = les dossiers à lire d'un seul appel
 * (`dossier-documents?cands=1,2,…` → {<id>: {…}}). Lu une fois par requête ; un CRM muet n'est tenté qu'une fois par
 * requête (ensuite []). `$cand = -1` remet la mémoire à zéro (essais).
 */
function gd_documents_crm(int $cand, array $prelire = []): array
{
    static $memo = [];
    static $muet = false;
    if ($cand === -1) { $memo = []; $muet = false; return []; }
    $ids = array_values(array_unique(array_filter(array_map('intval', array_merge($prelire, [$cand])), fn ($i) => $i > 0 && !array_key_exists($i, $memo))));
    if ($ids && !$muet) {
        $r = count($ids) > 1 ? sf_crm('GET', 'dossier-documents?cands=' . implode(',', $ids)) : sf_crm('GET', 'dossier-documents?cand=' . $ids[0]);
        if ($r === null) $muet = true;   // muet (réseau, 5xx) : plus tenté dans la requête
        elseif (isset($r['_http'])) foreach ($ids as $i) $memo[$i] = [];   // refus du CRM (introuvable, homonyme…) : il a répondu
        elseif (count($ids) > 1) foreach ($ids as $i) $memo[$i] = is_array($r[(string) $i] ?? $r[$i] ?? null) ? ($r[(string) $i] ?? $r[$i]) : [];
        else $memo[$ids[0]] = is_array($r) ? $r : [];
    }
    return $cand > 0 ? ($memo[$cand] ?? []) : [];
}

/** Les derniers documents générés d'un candidat, par code de modèle : [code => [id, nom, le, lang]]. */
function gd_docs(string $prospect, array $codes): array
{
    $out = [];
    if (!$codes) return $out;
    $d = sf_dossier($prospect);
    if (!$d) return $out;
    $docs = array_values(array_filter((array) (gd_documents_crm((int) $d['cand_id'])['documents'] ?? []), 'is_array'));
    usort($docs, fn ($a, $b) => strcmp((string) ($a['le'] ?? ''), (string) ($b['le'] ?? '')));
    foreach ($docs as $r) if (in_array((string) ($r['code'] ?? ''), $codes, true)) $out[(string) $r['code']] = ['id' => (int) ($r['id'] ?? 0), 'nom' => (string) ($r['nom'] ?? ''), 'le' => (string) ($r['le'] ?? '')];
    return $out;
}

function gd_dossiers(): array
{
    gd_schema();
    require_once __DIR__ . '/countdown.php';
    ensureSuiviFranchise();
    $pdo = db();
    // Les étapes du suivi (for_sf_etapes) : tout dossier du suivi a passé la signature (au CRM : proj_etape_signature).
    $dip = gd_etape_dip();
    $sig = null;
    $stages = $pdo->query('SELECT nom FROM for_sf_etapes ORDER BY position, id')->fetchAll(\PDO::FETCH_COLUMN);
    $projets = [];
    foreach ($pdo->query('SELECT * FROM for_cdn_projets WHERE archive = 0') as $pr) $projets[(string) $pr['prospect']] = $pr;
    $formateurs = [];
    foreach ($pdo->query('SELECT nom, email, token, envoye_le FROM for_fmt_formateurs') as $f) $formateurs[mb_strtolower((string) $f['nom'])] = $f;
    $reseau = fmt_reseau();   // défaut du réseau : celui du CRM (voir fmt_noms)
    $guideCodes = ['guide-pre-ouverture', 'guide-pre-ouverture-annexe-1', 'guide-pre-ouverture-annexe-2', 'guide-formations-competences'];
    $out = [];
    $lignes = $pdo->query("SELECT id, cand_id, nom AS name, email, telephone AS phone, lang, ville AS zone, etape_idx AS stage_idx, etape_dates AS stage_dates,
            signe_le, statut, motif FROM for_sf_dossiers ORDER BY nom")->fetchAll();
    // Un seul appel au CRM pour tous les dossiers affichés (dossier-documents?cands=…).
    gd_documents_crm(0, array_map(fn ($c) => (int) $c['cand_id'], array_filter($lignes, fn ($c) => (string) $c['statut'] !== 'arrete')));
    foreach ($lignes as $c) {
        $nom = (string) $c['name'];
        $abouti = (string) $c['statut'] === 'abouti';
        if ((string) $c['statut'] === 'arrete') continue;
        // Les documents et pièces signées du CRM (au CRM : legal_suivi), par la route d'intégration.
        $doc = gd_documents_crm((int) $c['cand_id']);
        $pieces = (array) ($doc['pieces'] ?? []);
        $genere = (array) ($doc['docs'] ?? []);
        foreach ((array) ($doc['documents'] ?? []) as $r) {
            $k = ['dip' => 'dip', 'dip-annexe-7' => 'contrat'][(string) ($r['code'] ?? '')] ?? null;
            if ($k !== null && !isset($doc['docs']) && (string) ($r['le'] ?? '') > (string) ($genere[$k] ?? '')) $genere[$k] = (string) $r['le'];
        }
        $pr = $projets[$nom] ?? null;
        $cd = $pr ? gd_countdown($nom) : null;
        $pts = $cd['points'] ?? [];
        $vals = fmt_validations($nom);
        $noms = fmt_noms($nom, $reseau);
        $forms = [];
        foreach (fmt_blocs() as $b) {
            $fn = $noms[$b['n']]['nom'];
            $f = $fn !== '' ? ($formateurs[mb_strtolower($fn)] ?? null) : null;
            $forms[] = ['n' => $b['n'], 'titre' => $b['fr'], 'nom' => $fn, 'email' => (string) ($f['email'] ?? ''), 'lien' => $f ? fmt_app_url('f', (string) $f['token']) : '',
                'envoyeLe' => (string) ($f['envoye_le'] ?? ''), 'valideLe' => isset($vals[$b['n']]) ? (string) $vals[$b['n']]['valide_le'] : ''];
        }
        // Démarches du guide (section « admin ») faites dans le countdown.
        $parTitre = [];
        foreach ($pts as $p) $parTitre[gd_cle_titre($p['titre'])] = $p;
        $adminN = 0; $adminFait = 0;
        foreach (gd_guide() as $s) if ($s['k'] === 'admin') foreach ($s['points'] as $p) { $adminN++; if (($parTitre[gd_cle_titre($p['titre']['fr'])]['statut'] ?? '') === 'done') $adminFait++; }
        $et = fmt_etat_formation($nom, $vals);
        $etat = gd_etat($nom);
        $tok = fmt_jeton_candidat($nom);
        $out[] = [
            'nom' => $nom, 'email' => (string) $c['email'], 'telephone' => (string) ($c['phone'] ?? ''), 'lang' => (string) ($c['lang'] ?: 'fr'), 'zone' => (string) $c['zone'],
            'etape' => (int) $c['stage_idx'], 'etapeNom' => (string) ($stages[(int) $c['stage_idx']] ?? ''),
            'dip' => ['genere' => (string) ($genere['dip'] ?? ''), 'remise' => (string) ($doc['remise'] ?? ''), 'valide' => (string) ($doc['dipValide'] ?? ''),
                'signe' => (string) ($pieces['dip-docusign']['le'] ?? ''), 'accuse' => (string) ($pieces['dip-remise']['le'] ?? '')],
            'contrat' => ['genere' => (string) ($genere['contrat'] ?? ''), 'signe' => (string) ($pieces['contrat-docusign']['le'] ?? ($doc['contratSigneLe'] ?? '')),
                'signeId' => (int) ($pieces['contrat-docusign']['id'] ?? 0), 'valide' => (string) ($c['signe_le'] ?? ''),
                'aSigne' => true],
            'countdown' => $pr ? ['id' => (int) $pr['id'], 'ouverture' => (string) ($pr['ouverture'] ?? ''), 'pin' => (string) ($pr['pin'] ?? ''), 'consultant' => (string) ($pr['consultant'] ?? ''),
                'faits' => count(array_filter($pts, fn ($p) => $p['statut'] === 'done')), 'total' => count($pts), 'adresse' => cdn_app_url()] : null,
            'admin' => ['n' => $adminN, 'faits' => $adminFait],
            'guides' => (object) gd_docs($nom, $guideCodes), 'packLe' => (string) ($doc['packLe'] ?? ''),
            'lienCandidat' => fmt_app_url('c', $tok), 'formateurs' => $forms,
            'formation' => ['complet' => $et['complet'], 'manque' => $et['manque'], 'valides' => count($vals)],
            'examen' => $etat['examen'], 'theorique' => $etat['theorique'], 'equipe' => gd_equipe($nom),
        ];
    }
    return ['dossiers' => $out, 'regles' => gd_regles(), 'etapes' => ['dip' => $dip, 'signature' => $sig, 'examen' => gd_etape('/\bexamen\b|journ[ée]e test/i'), 'formation' => gd_etape('/\bformation\b/i'), 'ouverture' => gd_etape('/^\s*ouverture\b/i')]];
}

/* gd_pack_textes, gd_pack : restés au CRM (pack de signature : documents générés et messagerie du CRM). */

/* ---------------- renouvellements ---------------- */

function gd_plus_mois(string $d, int $mois): string
{
    $dt = new \DateTimeImmutable(substr($d, 0, 10));
    return $dt->modify('+' . $mois . ' months')->format('Y-m-d');
}

/** Les renouvellements à venir (et dépassés) des candidats suivis. */
function gd_renouvellements(): array
{
    gd_schema();
    $items = [];
    foreach (fmt_blocs() as $b) foreach ($b['items'] as $it) if ((int) ($it['renouv'] ?? 0) > 0) $items[$it['id']] = $it + ['bloc' => $b['n']];
    if (!$items) return [];
    $rec = [];
    foreach (db()->query('SELECT prospect, item, MAX(le) le FROM for_gd_recyclages WHERE reussi = 1 GROUP BY prospect, item') as $r) $rec[(string) $r['prospect']][(string) $r['item']] = (string) $r['le'];
    $out = [];
    $auj = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Brussels')))->format('Y-m-d');
    foreach (fmt_candidats() as $p => $c) {
        $vals = fmt_validations($p);
        $noms = fmt_noms($p);
        foreach ($items as $id => $it) {
            $v = $vals[$it['bloc']] ?? null;
            if (!$v || fmt_etat_point((array) ($v['items'][$id] ?? [])) !== 'acquis') continue;
            $base = $rec[$p][$id] ?? substr((string) $v['valide_le'], 0, 10);
            $ech = gd_plus_mois($base, (int) $it['renouv']);
            $out[] = ['prospect' => $p, 'email' => (string) $c['email'], 'item' => $id, 'titre' => $it['fr'], 'bloc' => $it['bloc'], 'mois' => (int) $it['renouv'],
                'derniere' => $base, 'echeance' => $ech, 'jours' => (int) round((strtotime($ech) - strtotime($auj)) / 86400), 'formateur' => $noms[$it['bloc']]['nom']];
        }
    }
    usort($out, fn ($a, $b) => strcmp($a['echeance'], $b['echeance']));
    return $out;
}

/** Une fois par jour : rappel par e-mail au franchisé et à l'équipe 30 jours avant chaque échéance. */
function gd_passe(): array
{
    if (setting('actif') !== '1') return ['actif' => false];   // le CRM fait encore les rappels : jamais deux fois
    $auj = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Brussels')))->format('Y-m-d');
    if (setting('guides_passe_le') === $auj) return ['passe' => false];
    setting_put('guides_passe_le', $auj);
    gd_schema();
    $equipe = array_values(array_filter(array_map('trim', explode(',', (string) setting('lead_mail_to')))));
    $n = 0;
    foreach (gd_renouvellements() as $r) {
        if ($r['jours'] > 30) continue;
        $ins = db()->prepare('INSERT IGNORE INTO for_gd_rappels (prospect, item, echeance, envoye_le) VALUES (?,?,?,NOW())');
        $ins->execute([$r['prospect'], $r['item'], $r['echeance']]);
        if ($ins->rowCount() === 0) continue;
        $quand = date('d/m/Y', strtotime($r['echeance']));
        $txt = "Bonjour,\n\nLa formation « {$r['titre']} » de {$r['prospect']} est à renouveler avant le $quand (tous les {$r['mois']} mois)."
            . ($r['formateur'] !== '' ? "\nFormateur du bloc {$r['bloc']} : {$r['formateur']}." : '') . "\n\nL'équipe L'Atelier By";
        $err = null;
        foreach (array_unique(array_filter(array_merge([$r['email']], $equipe))) as $to) {
            if (filter_var($to, FILTER_VALIDATE_EMAIL) && smtp_send($to, '[Formation] À renouveler : ' . $r['titre'] . ' — ' . $r['prospect'], $txt, $err)) $n++;
        }
    }
    return ['passe' => true, 'mails' => $n];
}

/* ---------------- routes du CRM ---------------- */

function guides_route(string $method, string $path, array $user): ?array
{
    gd_schema();
    $qui = (string) ($user['name'] ?? $user['email'] ?? '');
    if ($method === 'GET' && $path === '/guides') {
        // aTrancher : gd_a_trancher est restée au CRM (elle lit les modèles des documents).
        return gd_dossiers() + ['guide' => gd_guide(), 'aTrancher' => [], 'modele' => array_keys(gd_modele_titres()),
            'renouvellements' => gd_renouvellements(), 'qui' => GD_QUI, 'profils' => GD_PROFILS,
            // D'où vient le Guide pré-ouverture : le Cockpit (l'éditeur), ou le repli local quand il ne l'a jamais rendu.
            'guideSource' => mo_ref_guides_source('preouverture')];
    }
    if ($method === 'GET' && $path === '/guides/etat') return gd_etat(mb_substr(trim((string) ($_GET['prospect'] ?? '')), 0, 190));
    // GET /guides/html (gd_html) et PUT|DELETE /guides/preouverture (410, mo_retire) : restés au CRM.
    $b = in_array($method, ['POST', 'PUT', 'DELETE'], true) ? body() : [];
    if ($method === 'PUT' && $path === '/guides/regles') {
        $r = gd_regles();
        foreach ($r as $k => $v) if (array_key_exists($k, $b)) $r[$k] = (bool) $b[$k];
        setting_put('guides_regles', json_encode($r));
        audit_log('guides_regles', 'guide', 'regles', $r);
        return ['ok' => true, 'regles' => $r];
    }
    $prospect = mb_substr(trim((string) ($b['prospect'] ?? '')), 0, 190);
    // POST /guides/pack (gd_pack) : resté au CRM.
    if ($method === 'POST' && $path === '/guides/equipe') {
        $nom = mb_substr(trim((string) ($b['nom'] ?? '')), 0, 190);
        $profil = isset(GD_PROFILS[$b['profil'] ?? '']) ? (string) $b['profil'] : 'vendeur';
        if ($prospect === '' || $nom === '') return ['error' => 'nom', '_code' => 422];
        db()->prepare('INSERT INTO for_gd_equipe (prospect, nom, profil, cree_le) VALUES (?,?,?,NOW())')->execute([$prospect, $nom, $profil]);
        return ['ok' => true, 'equipe' => gd_equipe($prospect)];
    }
    if (preg_match('#^/guides/equipe/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        $st = db()->prepare('SELECT prospect FROM for_gd_equipe WHERE id = ?');
        $st->execute([$id]);
        $p = (string) $st->fetchColumn();
        if ($p === '') return ['error' => 'introuvable', '_code' => 404];
        if ($method === 'DELETE') { db()->prepare('DELETE FROM for_gd_equipe WHERE id = ?')->execute([$id]); return ['ok' => true, 'equipe' => gd_equipe($p)]; }
        if ($method === 'PUT') {
            if (array_key_exists('nom', $b) && trim((string) $b['nom']) !== '') db()->prepare('UPDATE for_gd_equipe SET nom = ? WHERE id = ?')->execute([mb_substr(trim((string) $b['nom']), 0, 190), $id]);
            if (isset(GD_PROFILS[$b['profil'] ?? ''])) db()->prepare('UPDATE for_gd_equipe SET profil = ? WHERE id = ?')->execute([(string) $b['profil'], $id]);
            if (array_key_exists('valide', $b)) {
                if ($b['valide']) db()->prepare('UPDATE for_gd_equipe SET valide_le = CURDATE(), valide_par = ? WHERE id = ?')->execute([mb_substr($qui, 0, 160), $id]);
                else db()->prepare('UPDATE for_gd_equipe SET valide_le = NULL, valide_par = NULL WHERE id = ?')->execute([$id]);
                audit_log('guides_equipe', 'candidate', $p, ['id' => $id, 'valide' => (bool) $b['valide']]);
            }
            return ['ok' => true, 'equipe' => gd_equipe($p)];
        }
    }
    if ($method === 'POST' && $path === '/guides/recyclage') {
        $item = mb_substr(trim((string) ($b['item'] ?? '')), 0, 60);
        $le = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($b['le'] ?? '')) ? (string) $b['le'] : date('Y-m-d');
        if ($prospect === '' || $item === '') return ['error' => 'item', '_code' => 422];
        db()->prepare('INSERT INTO for_gd_recyclages (prospect, item, le, reussi, par, com, cree_le) VALUES (?,?,?,?,?,?,NOW())')
            ->execute([$prospect, $item, $le, !array_key_exists('reussi', $b) || $b['reussi'] ? 1 : 0, mb_substr($qui, 0, 160), mb_substr(trim((string) ($b['com'] ?? '')), 0, 500)]);
        audit_log('guides_recyclage', 'candidate', $prospect, ['item' => $item, 'le' => $le]);
        return ['ok' => true, 'renouvellements' => gd_renouvellements()];
    }
    return null;
}
