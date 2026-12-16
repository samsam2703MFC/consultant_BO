<?php
/**
 * Suivi candidat franchisé → « Guides » (client, 5 nov. 2026 ; maquette validée : « 1 oui 2 oui 3
 * propose ») : un écran pour ce qui suit la signature — par dossier (qui fait quoi après la signature
 * du DIP puis du contrat, documents PDF, liens, formateurs, pack de signature), le contenu du Guide
 * pré-ouverture (sections, démarches avec qui / échéance / preuve, reliées au countdown), les
 * formations et compétences (formation.php : critères « Réussi si… », heures, renouvellement…) et
 * l'examen : journée test, attestation, équipe formée, renouvellements.
 *
 * Tables : crm_gd_equipe (les collaborateurs du franchisé et la validation de leur plan),
 * crm_gd_recyclages (renouvellements faits), crm_gd_rappels (rappels envoyés).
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
    $fait = true;
    fmt_schema();
    if (setting('guides_schema_v') === '1') return;
    $pdo = db();
    $t = 'CHARACTER SET utf8mb4';
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_gd_equipe (
        id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190) NOT NULL, nom VARCHAR(190) NOT NULL,
        profil VARCHAR(20) NOT NULL DEFAULT 'vendeur', valide_le DATE NULL, valide_par VARCHAR(160) NULL,
        cree_le DATETIME NOT NULL, KEY k_gd_eq (prospect)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_gd_recyclages (
        id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190) NOT NULL, item VARCHAR(60) NOT NULL,
        le DATE NOT NULL, reussi TINYINT(1) NOT NULL DEFAULT 1, par VARCHAR(160) NULL, com VARCHAR(500) NULL,
        cree_le DATETIME NOT NULL, KEY k_gd_rec (prospect, item)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_gd_rappels (
        prospect VARCHAR(190) NOT NULL, item VARCHAR(60) NOT NULL, echeance DATE NOT NULL, envoye_le DATETIME NOT NULL,
        PRIMARY KEY (prospect, item, echeance)) $t");
    try { $pdo->exec('ALTER TABLE crm_fmt_formateurs ADD COLUMN envoye_le DATETIME NULL'); } catch (Throwable $e) { /* déjà là */ }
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
    require_once __DIR__ . '/manuel.php';
    $p = mo_ref_guides()['preouverture'] ?? null;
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
    foreach (db()->query('SELECT id, titre FROM crm_cdn_modele') as $r) $out[gd_cle_titre((string) $r['titre'])] = (int) $r['id'];
    return $out;
}

/** Les points à trancher du Guide (annexe 2) : les « [À CONFIRMER] » restés dans son texte. */
function gd_a_trancher(): array
{
    try {
        $st = db()->prepare("SELECT body FROM crm_doc_templates WHERE code = 'guide-pre-ouverture-annexe-2' AND active = 1 LIMIT 1");
        $st->execute();
        $b = (string) $st->fetchColumn();
    } catch (Throwable $e) { return []; }
    // Une ligne par point : la cellule (ou la phrase) qui porte la mention, sans la mention.
    $txt = preg_replace(['#</t[dh]>\s*<t[dh][^>]*>#i', '#<br\s*/?>|</p>|</tr>|</li>|</h\d>#i'], [' | ', "\n"], $b);
    $txt = html_entity_decode(strip_tags((string) $txt), ENT_QUOTES, 'UTF-8');
    $out = [];
    foreach (preg_split('/\n+/u', $txt) as $l) {
        if (!str_contains($l, '[À CONFIRMER]') || str_contains($l, '(mentionnées [À CONFIRMER])')) continue;
        $avant = trim(preg_replace('/\s+/u', ' ', explode('[À CONFIRMER]', $l)[0]), " |:;,.\t");
        $avant = trim(preg_replace('/^.*\|/u', '', $avant));
        if ($avant === '') continue;
        $out[] = mb_strlen($avant) > 110 ? mb_substr($avant, 0, 108) . '…' : $avant;
    }
    return array_values(array_unique($out));
}

/* ---------------- un dossier : ses dates, son countdown, son guide imprimé ---------------- */

/**
 * Le countdown d'un candidat : projet {pin, ouverture, consultant, lien?} + points (ou null). Basculé (plan 4) : le
 * dossier du Suivi franchisé au cockpit (GET integration/guide/{cand}, sf_guide_dossier), pour la fiche passée de ce
 * nom — son lien direct, son PIN, son ouverture, son consultant et ses points ; pas passée ou cockpit muet : null.
 */
function gd_countdown(string $prospect): ?array
{
    require_once __DIR__ . '/sf_cockpit.php';
    if (sf_bascule_active()) {
        $id = sf_fiche_passee($prospect);
        $g = $id !== null ? sf_guide_dossier($id) : null;
        return $g === null ? null : ['projet' => ['pin' => $g['pin'], 'ouverture' => $g['ouverture'], 'consultant' => $g['consultant']['nom'], 'lien' => $g['lien']], 'points' => $g['points']];
    }
    // éteint seulement : le countdown du CRM (crm_cdn_*).
    require_once __DIR__ . '/countdown.php';
    cdn_schema();
    $st = db()->prepare('SELECT * FROM crm_cdn_projets WHERE prospect = ? AND archive = 0 LIMIT 1');
    $st->execute([$prospect]);
    $pr = $st->fetch();
    if (!$pr) return null;
    $q = db()->prepare('SELECT * FROM crm_cdn_points WHERE projet_id = ? ORDER BY position, id');
    $q->execute([(int) $pr['id']]);
    $pts = array_map(fn ($r) => cdn_point_out($r, $pr['ouverture'] ?: null), $q->fetchAll());
    return ['projet' => $pr, 'points' => $pts];
}

/** Une date AAAA-MM-JJ décalée de `$j` jours (la règle de cdn_plus, sans le module du countdown). */
function gd_jours(string $date, int $j): string { return (new DateTimeImmutable($date))->modify(($j >= 0 ? '+' : '') . $j . ' days')->format('Y-m-d'); }

function gd_date_courte(?string $d, string $lang): string
{
    if (!$d) return '';
    $ts = strtotime($d);
    return $ts ? date('d/m/Y', $ts) : '';
}

/**
 * Le programme de fidélité du Réseau, lu dans le module Marketing du Cockpit : GET /fidelite/programme (jeton de
 * service ; règles de la carte à points et du Bingo, saisons), gardé 30 min (crm_nl_cache) et rendu tel quel quand le
 * Cockpit se tait ; Cockpit muet il y a moins de 5 min (MO_REF_ECHEC) : la copie seule. null = jamais lu.
 */
function gd_fidelite_lire(): ?array
{
    static $p = false;
    if ($p !== false) return $p;
    require_once __DIR__ . '/manuel.php';
    require_once __DIR__ . '/newsletters.php';
    $d = null;
    $echec = json_decode((string) (setting(MO_REF_ECHEC) ?? ''), true);
    if (is_array($echec) && (int) ($echec['at'] ?? 0) > time() - MO_REF_FRAIS_S) {
        try {
            $st = db()->prepare('SELECT data FROM crm_nl_cache WHERE cle = ?');
            $st->execute(['cockpit:/fidelite/programme']);
            $d = json_decode((string) ($st->fetchColumn() ?: ''), true);
        } catch (Throwable $e) { $d = null; }
    } else {
        $err = null;
        try { $d = nl_cockpit_get('/fidelite/programme', $err, false, 12); } catch (Throwable $e) { $d = null; }
    }
    return $p = (is_array($d) && isset($d['seuilEuros'], $d['tousLes'])) ? $d : null;
}

/**
 * Guide pré-ouverture, annexe 2 § 2 (DIP v64) : le programme de fidélité du Réseau (gd_fidelite_lire) — la carte à
 * points, les cartes Bingo de saison et la saison où tombe l'ouverture du dossier (sinon celle d'aujourd'hui), avec ses
 * bons et ses semaines (thèmes en français : le module n'a pas de NL). Montants TVA comprise. '' = jamais lu.
 */
/** Un texte du guide {fr, nl} dans la langue du document : le NL du module, sinon sa traduction connue (doc_nl). */
function gd_dans(array $t, bool $nl): string
{
    if (!$nl) return (string) ($t['fr'] ?? '');
    return trim((string) ($t['nl'] ?? '')) !== '' ? (string) $t['nl'] : doc_nl((string) ($t['fr'] ?? ''));
}

function gd_fidelite_html(?array $p, string $lang, ?string $ref = null): string
{
    if (!$p) return '';
    $nl = $lang === 'nl';
    $e = fn ($x) => htmlspecialchars((string) $x, ENT_NOQUOTES, 'UTF-8');
    $eur = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', $nl ? '.' : ' '), '0'), ',') . ' €';
    $tr = '<tr style="page-break-inside:avoid;break-inside:avoid">';
    $ligne = fn ($a, $b) => $tr . '<td style="width:52mm"><strong>' . $a . '</strong></td><td>' . $b . "</td></tr>\n";
    $bons = array_values(array_filter(array_map('floatval', (array) ($p['bons'] ?? [])), fn ($v) => $v > 0));
    $bonsTxt = !$bons ? '' : (count(array_unique($bons)) === 1 ? ($nl ? 'een bon van ' : 'un bon de ') . $eur($bons[0])
        : ($nl ? 'een bon van ' : 'un bon de ') . implode(', ', array_map($eur, $bons)) . ($nl ? ' (in die volgorde)' : ' (dans cet ordre)'));
    $sb = $p['superBon'] ?? null; $pal = $p['palier'] ?? null; $mul = (float) ($p['multiplicateurCase'] ?? 1);
    $h = '<p>' . ($nl ? 'Het Verkooppunt neemt vanaf de opening deel aan het getrouwheidsprogramma van het Netwerk, gemeenschappelijk voor alle winkels. Het berust op twee mechanismen: een permanente puntenkaart, die doet consumeren, en een Bingokaart per seizoen, die doet terugkomen.'
        : 'Le Point de Vente participe dès son ouverture au programme de fidélité du Réseau, commun à toutes les boutiques. Il repose sur deux mécanismes : une carte à points permanente, qui fait consommer, et une carte Bingo par saison, qui fait revenir.') . "</p>\n";
    $h .= '<h3>' . ($nl ? 'De puntenkaart' : 'La carte à points') . "</h3>\n<table>";
    $h .= $ligne($nl ? 'Punten verdienen' : 'Gagner des points', $nl ? 'Eén punt per euro aankoop.' : 'Un point par euro d’achat.');
    if ($mul > 1) $h .= $ligne($nl ? 'Extra punten' : 'Points multipliés', ($nl ? '×' . $e(rtrim(rtrim(number_format($mul, 1, ',', ''), '0'), ',')) . ' op de aankopen van de week zodra het Bingovakje van de week is aangekruist (tot zondag).'
        : '×' . $e(rtrim(rtrim(number_format($mul, 1, ',', ''), '0'), ',')) . ' sur les achats de la semaine, une fois la case Bingo de la semaine cochée (jusqu’au dimanche).'));
    if ($pal && (int) $pal['points'] > 0) $h .= $ligne($nl ? 'Inruilen' : 'Échanger', ($nl ? 'Een bon van ' : 'Un bon de ') . $eur($pal['valeur']) . ($nl ? ' per ' : ' tous les ') . (int) $pal['points'] . ($nl ? ' punten.' : ' points.'));
    $h .= "</table>\n<h3>" . ($nl ? 'De Bingokaarten per seizoen' : 'Les cartes Bingo de saison') . "</h3>\n<table>";
    $saisons = array_values(array_filter((array) ($p['saisons'] ?? []), fn ($x) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($x['du'] ?? ''))));
    $nSem = $saisons ? count($saisons[0]['semaines'] ?? []) : 13;
    $h .= $ligne($nl ? 'Eén kaart per seizoen' : 'Une carte par saison', $nl ? 'Vier kaarten per jaar, één per seizoen van ' . $nSem . ' weken.' : 'Quatre cartes par an, une par saison de ' . $nSem . ' semaines.');
    $h .= $ligne($nl ? 'Het vakje van de week' : 'La case de la semaine', $nl ? 'Aangekruist vanaf ' . $eur($p['seuilEuros']) . ' aankopen van maandag tot zondag, in alle winkels van het Netwerk; hoogstens één vakje per week.'
        : 'Cochée dès ' . $eur($p['seuilEuros']) . ' d’achats du lundi au dimanche, dans toutes les boutiques du Réseau ; une case par semaine au plus.');
    if ($bonsTxt !== '') $h .= $ligne($nl ? 'De bons' : 'Les bons', ($nl ? 'Telkens ' . (int) $p['tousLes'] . ' aangekruiste vakjes: ' : 'Toutes les ' . (int) $p['tousLes'] . ' cases cochées : ') . $bonsTxt
        . ($sb && (float) $sb['valeur'] > 0 ? ($nl ? '; alle ' . $nSem . ' vakjes aangekruist: de superbon van ' : ' ; les ' . $nSem . ' cases cochées : le super bon de ') . $eur($sb['valeur']) . (!empty($sb['provisoire']) ? ($nl ? ' (voorlopige waarde)' : ' (valeur provisoire)') : '') : '') . '.');
    if ((int) ($p['validite'] ?? 0) > 0) $h .= $ligne($nl ? 'Geldigheid' : 'Validité', ($nl ? 'Elke bon is ' . (int) $p['validite'] . ' dagen geldig.' : 'Chaque bon est valable ' . (int) $p['validite'] . ' jours.'));
    $h .= "</table>\n";
    // La saison de l'ouverture (sinon d'aujourd'hui).
    $jour = $ref && preg_match('/^\d{4}-\d{2}-\d{2}/', $ref) ? substr($ref, 0, 10) : date('Y-m-d');
    $sa = null;
    foreach ($saisons as $x) {
        $fin = (new DateTimeImmutable($x['du']))->modify('+' . (7 * max(1, count($x['semaines'] ?? [])) - 1) . ' days')->format('Y-m-d');
        if ($x['du'] <= $jour && $jour <= $fin) { $sa = $x + ['fin' => $fin]; break; }
        if ($x['du'] > $jour && !$sa) { $sa = $x + ['fin' => $fin]; break; }
    }
    if ($sa) {
        $nom = (string) $sa['nom'];
        if ($nl) $nom = strtr($nom, ['Hiver' => 'Winter', 'Printemps' => 'Lente', 'Été' => 'Zomer', 'Automne' => 'Herfst']);
        $d = fn ($x) => (new DateTimeImmutable($x))->format('d/m/Y');
        $h .= '<h3>' . ($nl ? 'Seizoen ' : 'Saison ') . $e($nom) . "</h3>\n<p>" . ($nl ? 'Van ' . $d($sa['du']) . ' tot ' . $d($sa['fin']) . '.' : 'Du ' . $d($sa['du']) . ' au ' . $d($sa['fin']) . '.')
            . (array_filter((array) $sa['bons']) ? ($nl ? ' Bons van het seizoen: ' : ' Bons de la saison : ') . $e(implode(', ', array_map(fn ($x) => $nl ? doc_nl((string) $x) : $x, array_filter((array) $sa['bons'])))) . '.' : '')
            . (!empty($sa['aValider']) ? ($nl ? ' Voorgestelde thema’s, nog te bevestigen door het Netwerk.' : ' Thèmes proposés, à confirmer par le Réseau.') : '') . "</p>\n";
        if (!$nl && !empty($sa['semaines'])) {
            // Deux colonnes de semaines (1 à 7 | 8 à 13) : un tableau serré.
            $cel = function ($k) use ($sa, $e) {
                if (!isset($sa['semaines'][$k])) return '<td style="border:0"></td><td style="border:0"></td>';
                $w = $sa['semaines'][$k];
                $du = (new DateTimeImmutable($sa['du']))->modify('+' . (7 * $k) . ' days')->format('d/m');
                return '<td style="white-space:nowrap;width:16mm;padding:1mm 1.5mm">' . ($k + 1) . ' · ' . $du . '</td><td style="padding:1mm 1.5mm">' . $e($w['titre'])
                    . (trim((string) ($w['sous'] ?? '')) !== '' ? '<br><span style="color:#7A736A;font-size:7.5pt">' . $e($w['sous']) . '</span>' : '') . '</td>';
            };
            $moitie = (int) ceil(count($sa['semaines']) / 2);
            $h .= '<table style="font-size:8.5pt;line-height:1.3"><thead><tr><td><strong>Semaine</strong></td><td><strong>Thème</strong></td><td><strong>Semaine</strong></td><td><strong>Thème</strong></td></tr></thead>' . "\n";
            for ($k = 0; $k < $moitie; $k++) $h .= $tr . $cel($k) . $cel($k + $moitie) . "</tr>\n";
            $h .= "</table>\n";
        }
    }
    return $h . '<p style="font-size:9pt;color:#5C5852">' . ($nl ? 'Bedragen inclusief btw. De waarden worden vastgelegd door het Netwerk, dat ze van seizoen tot seizoen kan aanpassen.'
        : 'Montants TVA comprise. Les valeurs sont fixées par le Réseau, qui peut les adapter d’une saison à l’autre.') . '</p>';
}

/**
 * Les sections du Guide pré-ouverture imprimé pour CE dossier (data-guide="preouverture") et son
 * rétro-planning lu dans le countdown (data-guide="retroplanning"). Mise en page en tableaux et en
 * mm (wkhtmltopdf) ; chaque ligne de tableau d'un seul tenant, le titre gardé avec son tableau.
 */
function gd_html(string $prospect, string $lang): array
{
    $nl = $lang === 'nl';
    $L = $nl ? 1 : 0;
    $e = fn ($x) => htmlspecialchars((string) $x, ENT_NOQUOTES, 'UTF-8');
    $cd = $prospect !== '' ? gd_countdown($prospect) : null;
    $ouv = $cd['projet']['ouverture'] ?? null;
    $parTitre = [];
    foreach ($cd['points'] ?? [] as $p) $parTitre[gd_cle_titre($p['titre'])] = $p;
    $T = $nl ? ['point' => 'Stap', 'qui' => 'Wie', 'quand' => 'Uiterlijk', 'preuve' => 'Bewijs', 'etat' => 'Stand', 'fait' => 'gedaan op', 'afaire' => 'te doen',
        'role' => 'Rol', 'contact' => 'Contact', 'consultant' => 'Uw consulent', 'formateur' => 'Opleider', 'bloc' => 'blok', 'ouv' => 'Voorziene opening',
        'rp' => 'Uw kalender (aftelling naar de opening)', 'rpp' => 'De punten van uw aftelling naar de opening, op datum. De app geeft de bijgewerkte stand.', 'date' => 'Datum', 'pt' => 'Punt', 'fin' => 'J']
        : ['point' => 'Étape', 'qui' => 'Qui', 'quand' => 'Avant le', 'preuve' => 'Preuve', 'etat' => 'État', 'fait' => 'fait le', 'afaire' => 'à faire',
        'role' => 'Rôle', 'contact' => 'Contact', 'consultant' => 'Votre consultant', 'formateur' => 'Formateur', 'bloc' => 'bloc', 'ouv' => 'Ouverture prévue',
        'rp' => 'Votre calendrier (compte à rebours d’ouverture)', 'rpp' => 'Les points de votre compte à rebours d’ouverture, par date. L’application donne l’état à jour.', 'date' => 'Date', 'pt' => 'Point', 'fin' => 'J'];
    $th = fn (...$c) => '<thead><tr>' . implode('', array_map(fn ($x) => '<td><strong>' . $x . '</strong></td>', $c)) . '</tr></thead>';
    $tr = '<tr style="page-break-inside:avoid;break-inside:avoid">';
    $h = '';
    if ($ouv) $h .= '<p><strong>' . $T['ouv'] . ' :</strong> ' . $e(fmt_date_longue((string) $ouv, $lang)) . '</p>' . "\n";
    $no = 0;
    foreach (gd_guide() as $s) {
        $no++;
        $titre = gd_dans($s['titre'], $nl);
        $intro = gd_dans($s['intro'], $nl);
        $h .= '<div style="page-break-inside:avoid;break-inside:avoid"><h2>' . $no . '. ' . $e($titre) . "</h2>\n" . ($intro !== '' ? '<p>' . $e($intro) . "</p>\n" : '') . '</div>';
        if ($s['type'] === 'contacts') {
            $h .= '<table>' . $th($T['role'], $T['contact']);
            if ($cd && trim((string) $cd['projet']['consultant']) !== '') $h .= $tr . '<td>' . $T['consultant'] . '</td><td>' . $e($cd['projet']['consultant']) . '</td></tr>';
            if ($prospect !== '') {
                $vus = [];
                foreach (fmt_noms($prospect) as $n => $x) if ($x['nom'] !== '') $vus[$x['nom']][] = $n;
                foreach ($vus as $nom => $ns) {
                    // L'e-mail du formateur : celui du CRM, éteint seulement (basculé, il vit au cockpit).
                    $f = sf_bascule_active() ? null : fmt_formateur($nom);
                    $h .= $tr . '<td>' . $T['formateur'] . ' · ' . $T['bloc'] . ' ' . implode(', ', $ns) . '</td><td>' . $e($nom) . ($f && $f['email'] ? '<br>' . $e($f['email']) : '') . '</td></tr>';
                }
            }
            foreach ($s['points'] as $p) $h .= $tr . '<td>' . $e(gd_dans($p['titre'], $nl)) . '</td><td>' . $e(gd_dans($p['preuve'], $nl)) . '</td></tr>';
            $h .= "</table>\n";
            continue;
        }
        $h .= '<table>' . $th($T['point'], $T['qui'], $T['quand'], $T['preuve'], $T['etat']);
        foreach ($s['points'] as $p) {
            $quand = $p['j'] === null ? '' : ($ouv ? gd_date_courte(gd_jours((string) $ouv, -$p['j']), $lang) : ($p['j'] === 0 ? $T['fin'] : 'J-' . $p['j']));
            $lie = $parTitre[gd_cle_titre($p['titre']['fr'])] ?? null;
            $etat = $lie ? ($lie['statut'] === 'done' ? '✓ ' . $T['fait'] . ' ' . gd_date_courte((string) $lie['faitLe'], $lang) : $T['afaire']) : '';
            $h .= $tr . '<td>' . $e(gd_dans($p['titre'], $nl)) . '</td><td>' . $e(GD_QUI[$p['qui']][$L]) . '</td><td style="white-space:nowrap">' . $e($quand)
                . '</td><td>' . $e(gd_dans($p['preuve'], $nl)) . '</td><td>' . $e($etat) . "</td></tr>\n";
        }
        $h .= "</table>\n";
    }
    // Le rétro-planning du dossier : le code QR de son app (lien direct, PIN compris), puis ses points du countdown, par date.
    $rp = '';
    $pin = (string) ($cd['projet']['pin'] ?? '');
    if ($cd && is_string($cd['projet']['lien'] ?? null)) $lien = $cd['projet']['lien'];   // basculé : le lien direct du cockpit
    elseif ($cd && preg_match('/^\d{6}$/', $pin) && function_exists('cdn_lien_direct')) {
        $lien = cdn_lien_direct($pin);
    }
    if (isset($lien) && preg_match('#^https?://#', $lien) && preg_match('/^\d{6}$/', $pin)) {
        $Q = $nl ? ['t' => 'Uw retroplanning op uw telefoon', 'p' => 'Scan deze QR-code: de app opent op uw dossier (tijdlijn, agenda, documenten) en geeft altijd de bijgewerkte stand.',
                'adr' => 'Adres', 'pin' => 'Pincode']
            : ['t' => 'Votre rétro-planning sur votre téléphone', 'p' => 'Scannez ce code QR : l’application s’ouvre sur votre dossier (frise, agenda, documents) et donne toujours l’état à jour.',
                'adr' => 'Adresse', 'pin' => 'Code PIN'];
        $rp .= '<table style="page-break-inside:avoid;break-inside:avoid;width:100%;border-collapse:collapse;margin:0 0 6mm"><tr>'
            . '<td style="width:36mm;vertical-align:top;padding:0 5mm 0 0;border:0"><img data-qr="' . htmlspecialchars($lien, ENT_QUOTES, 'UTF-8') . '" alt="QR" style="width:32mm;height:32mm;display:block" /></td>'
            . '<td style="vertical-align:middle;border:0"><p style="margin:0 0 2mm"><strong>' . $Q['t'] . '</strong></p><p style="margin:0 0 2mm">' . $Q['p'] . '</p>'
            . '<p style="margin:0;font-size:9pt">' . $Q['adr'] . ($nl ? ': ' : ' : ') . $e((string) preg_replace('/#.*$/s', '', $lien)) . ' · ' . $Q['pin'] . ($nl ? ': ' : ' : ') . substr($pin, 0, 3) . ' ' . substr($pin, 3) . '</p></td></tr></table>' . "\n";
    }
    if ($cd && $cd['points']) {
        $pts = array_values(array_filter($cd['points'], fn ($p) => $p['date'] && $p['statut'] !== 'na'));
        usort($pts, fn ($a, $b) => strcmp((string) $a['date'], (string) $b['date']));
        if ($pts) {
            if ($nl) doc_nl_charger(array_column($pts, 'titre'));
            $resp = ['franchise' => GD_QUI['franchise'][$L], 'atelier' => GD_QUI['atelier'][$L], 'ensemble' => GD_QUI['ensemble'][$L]];
            $rp .= '<div style="page-break-inside:avoid;break-inside:avoid"><h2>' . $T['rp'] . "</h2>\n<p>" . $T['rpp'] . "</p></div>\n<table>" . $th($T['date'], $T['pt'], $T['qui'], $T['etat']);
            foreach ($pts as $p) {
                $rp .= $tr . '<td style="white-space:nowrap">' . gd_date_courte($p['date'], $lang) . '</td><td>' . $e($nl ? doc_nl((string) $p['titre']) : $p['titre']) . '</td><td>' . $e($resp[$p['resp']] ?? '') . '</td><td>'
                    . ($p['statut'] === 'done' ? '✓' : '') . "</td></tr>\n";
            }
            $rp .= "</table>\n";
        }
    }
    // Annexe 1, « De la signature à l'ouverture » : les points du guide (module Formations), du plus lointain à l'ouverture
    // (J = le jour de l'ouverture ; NL : D), datés quand le dossier a une date d'ouverture. Les contacts n'y sont pas.
    $cal = [];
    foreach (gd_guide() as $si => $s) {
        if ($s['type'] === 'contacts') continue;
        $theme = gd_dans($s['titre'], $nl);
        foreach ($s['points'] as $pi => $p) if ($p['j'] !== null) $cal[] = ['j' => (int) $p['j'], 'o' => $si * 1000 + $pi, 'titre' => gd_dans($p['titre'], $nl),
            'qui' => GD_QUI[$p['qui']][$L] ?? '', 'theme' => $theme];
    }
    usort($cal, fn ($a, $b) => $b['j'] <=> $a['j'] ?: $a['o'] <=> $b['o']);
    $ca = '';
    if ($cal) {
        $J = $nl ? 'D' : 'J';
        $ca = '<div style="page-break-inside:avoid;break-inside:avoid"><h3>' . ($nl ? 'De details, punt per punt' : 'Le détail, point par point') . "</h3>\n<p>"
            . ($nl ? 'De punten van de gids vóór de opening, van de verste tot de opening (D = de dag van de opening)' . ($ouv ? ', gedateerd volgens de voorziene opening' : '') . '.'
                : 'Les points du guide pré-ouverture, du plus lointain à l’ouverture (J = le jour de l’ouverture)' . ($ouv ? ', datés d’après l’ouverture prévue' : '') . '.') . "</p></div>\n"
            . '<table>' . $th($nl ? 'Wanneer' : 'Quand', $T['point'], $T['qui'], $nl ? 'Thema' : 'Thème');
        foreach ($cal as $c) {
            $rel = $c['j'] === 0 ? $J : $J . '-' . $c['j'];
            $quand = $ouv ? gd_date_courte(gd_jours((string) $ouv, -$c['j']), $lang) . ' (' . $rel . ')' : $rel;
            $ca .= $tr . '<td style="white-space:nowrap">' . $e($quand) . '</td><td>' . $e($c['titre']) . '</td><td>' . $e($c['qui']) . '</td><td>' . $e($c['theme']) . "</td></tr>\n";
        }
        $ca .= "</table>\n";
    }
    $fid = gd_fidelite_html(gd_fidelite_lire(), $lang, $ouv ? (string) $ouv : null);
    return ['preouverture' => $h, 'retroplanning' => $rp, 'calendrier' => $ca, 'fidelite' => $fid] + ($nl ? ['manquants' => doc_nl_manquants()] : []);
}

/* ---------------- les dossiers signés (onglet « Par dossier ») ---------------- */

function gd_etape_dip(): ?int
{
    try { $noms = db()->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN); } catch (Throwable $e) { return null; }
    foreach ($noms as $i => $n) if (preg_match('/\bdip\b/i', (string) $n)) return (int) $i;
    return null;
}

/** Index de la première étape dont le nom correspond au motif (journée test, ouverture…). */
function gd_etape(string $motif): ?int
{
    try { $noms = db()->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN); } catch (Throwable $e) { return null; }
    foreach ($noms as $i => $n) if (preg_match($motif, (string) $n)) return (int) $i;
    return null;
}

/** L'équipe d'un candidat. */
function gd_equipe(string $prospect): array
{
    gd_schema();
    $st = db()->prepare('SELECT id, nom, profil, valide_le, valide_par FROM crm_gd_equipe WHERE prospect = ? ORDER BY id');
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
    // Les blocs d'avant l'ouverture (un point de phase « pre ») : validés et signés, leurs points bloquants « pre » réussis.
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
    $et = fmt_etat_formation($prospect, $vals);
    $eq = gd_equipe($prospect);
    $nv = count(array_filter($eq, fn ($x) => $x['valideLe'] !== ''));
    require_once __DIR__ . '/examens.php';
    $th = exm_etat($prospect);
    return ['regles' => gd_regles(), 'examen' => $ex, 'theorique' => ['ouvert' => $th['ouvert'], 'reussi' => $th['reussi'], 'reussiLe' => $th['reussiLe'], 'aRefaire' => $th['aRefaire'],
        'essaisFaits' => $th['essaisFaits'], 'essais' => $th['essais'], 'banque' => $th['banque']], 'formation' => $fo, 'attestation' => ['complet' => $et['complet'], 'manque' => $et['manque']],
        'equipe' => ['n' => count($eq), 'valides' => $nv]];
}

function gd_regles(): array
{
    $r = json_decode((string) (setting('guides_regles') ?? ''), true);
    $out = GD_REGLES_DEFAUT;
    if (is_array($r)) foreach ($out as $k => $v) if (array_key_exists($k, $r)) $out[$k] = (bool) $r[$k];
    return $out;
}

/** Les derniers documents générés d'un candidat, par code de modèle : [code => [id, nom, le, lang]]. */
function gd_docs(string $prospect, array $codes): array
{
    $out = [];
    if (!$codes) return $out;
    try {
        $in = implode(',', array_fill(0, count($codes), '?'));
        $st = db()->prepare("SELECT d.id, d.name, d.created_at, t.code FROM crm_documents d JOIN crm_doc_templates t ON t.id = d.template_id
            WHERE d.prospect = ? AND t.code IN ($in) ORDER BY d.created_at, d.id");
        $st->execute(array_merge([$prospect], $codes));
        foreach ($st->fetchAll() as $r) $out[(string) $r['code']] = ['id' => (int) $r['id'], 'nom' => (string) $r['name'], 'le' => (string) $r['created_at']];
    } catch (Throwable $e) { /* pas de modèles */ }
    return $out;
}

function gd_dossiers(): array
{
    gd_schema();
    require_once __DIR__ . '/countdown.php';
    require_once __DIR__ . '/projets.php';
    require_once __DIR__ . '/legal.php';
    $pdo = db();
    $dip = gd_etape_dip();
    $sig = proj_etape_signature($pdo);
    $stages = $pdo->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN);
    $suivi = legal_suivi();
    $docsL = (array) $suivi['docs'];
    $pieces = (array) $suivi['pieces'];
    $remise = (array) $suivi['remise'];
    $projets = [];
    foreach ($pdo->query('SELECT * FROM crm_cdn_projets WHERE archive = 0') as $pr) $projets[(string) $pr['prospect']] = $pr;
    $packs = [];
    try {
        foreach ($pdo->query("SELECT prospect, MAX(created_at) le FROM crm_messages WHERE tags LIKE '%Pack signature%' AND status IN ('envoye','sent') GROUP BY prospect") as $r) $packs[(string) $r['prospect']] = (string) $r['le'];
    } catch (Throwable $e) { /* colonne absente */ }
    $formateurs = [];
    foreach ($pdo->query('SELECT nom, email, token, envoye_le FROM crm_fmt_formateurs') as $f) $formateurs[mb_strtolower((string) $f['nom'])] = $f;
    $reseau = (array) (doc_termes_lire()['reseau'] ?? []);
    $guideCodes = ['guide-pre-ouverture', 'guide-pre-ouverture-annexe-1', 'guide-pre-ouverture-annexe-2', 'guide-formations-competences'];
    $out = [];
    foreach ($pdo->query('SELECT id, name, email, phone, lang, zone, stage_idx, stage_dates, closed, closure_reason FROM crm_candidates ORDER BY name') as $c) {
        $nom = (string) $c['name'];
        $abouti = (int) $c['closed'] === 1 && preg_match('/abouti|ouverte/i', (string) $c['closure_reason']) === 1;
        if ((int) $c['closed'] === 1 && !$abouti) continue;
        $dedans = ($dip !== null && (int) $c['stage_idx'] >= $dip) || isset($docsL[$nom]) || isset($projets[$nom]);
        if (!$dedans) continue;
        $dates = json_decode((string) ($c['stage_dates'] ?? ''), true) ?: [];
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
            'dip' => ['genere' => (string) ($docsL[$nom]['dip'] ?? ''), 'remise' => (string) ($remise[$nom] ?? ''), 'valide' => $dip !== null ? (string) ($dates[$dip] ?? '') : '',
                'signe' => (string) ($pieces[$nom]['dip-docusign']['le'] ?? ''), 'accuse' => (string) ($pieces[$nom]['dip-remise']['le'] ?? '')],
            'contrat' => ['genere' => (string) ($docsL[$nom]['contrat'] ?? ''), 'signe' => (string) ($pieces[$nom]['contrat-docusign']['le'] ?? ''),
                'signeId' => (int) ($pieces[$nom]['contrat-docusign']['id'] ?? 0), 'valide' => $sig !== null ? (string) ($dates[$sig] ?? '') : '',
                'aSigne' => $sig !== null && ((int) $c['stage_idx'] > $sig || $abouti)],
            'countdown' => $pr ? ['id' => (int) $pr['id'], 'ouverture' => (string) ($pr['ouverture'] ?? ''), 'pin' => (string) ($pr['pin'] ?? ''), 'consultant' => (string) ($pr['consultant'] ?? ''),
                'faits' => count(array_filter($pts, fn ($p) => $p['statut'] === 'done')), 'total' => count($pts), 'adresse' => cdn_app_url()] : null,
            'admin' => ['n' => $adminN, 'faits' => $adminFait],
            'guides' => (object) gd_docs($nom, $guideCodes), 'packLe' => $packs[$nom] ?? '',
            'lienCandidat' => fmt_app_url('c', $tok), 'formateurs' => $forms,
            'formation' => ['complet' => $et['complet'], 'manque' => $et['manque'], 'valides' => count($vals)],
            'examen' => $etat['examen'], 'theorique' => $etat['theorique'], 'equipe' => gd_equipe($nom),
        ];
    }
    return ['dossiers' => $out, 'regles' => gd_regles(), 'etapes' => ['dip' => $dip, 'signature' => $sig, 'examen' => gd_etape('/\bexamen\b|journ[ée]e test/i'), 'formation' => gd_etape('/\bformation\b/i'), 'ouverture' => gd_etape('/^\s*ouverture\b/i')]];
}

/* ---------------- pack de signature ---------------- */

function gd_pack_textes(string $lang): array
{
    return $lang === 'nl' ? [
        'objet' => 'Uw dossier na de ondertekening — {nom}',
        'corps' => "Beste {prenom},\n\nProficiat met de ondertekening van uw franchiseovereenkomst! U vindt in bijlage de documenten voor de voorbereiding van uw opening.\n\n{docs}\n{acces}\nUw consulent volgt u tot de opening.\n\nTot binnenkort,\nHet team van L'Atelier By",
        'docs' => 'In bijlage:', 'cd' => "👉 Uw aftelling naar de opening: {lien}\nUw pincode: {pin}", 'fmt' => '👉 Uw opleidingsapp: {lien}',
        'sms' => 'Beste {prenom}, uw documenten en toegang voor de opening van L\'Atelier By staan in uw mailbox. Kijk ook bij uw spam.',
    ] : [
        'objet' => 'Votre dossier après la signature — {nom}',
        'corps' => "Bonjour {prenom},\n\nFélicitations pour la signature de votre contrat de franchise ! Vous trouverez en pièces jointes les documents pour préparer votre ouverture.\n\n{docs}\n{acces}\nVotre consultant vous suit jusqu'à l'ouverture.\n\nÀ très bientôt,\nL'équipe L'Atelier By",
        'docs' => 'En pièces jointes :', 'cd' => "👉 Votre compte à rebours d'ouverture : {lien}\nVotre code PIN : {pin}", 'fmt' => '👉 Votre application de formation : {lien}',
        'sms' => 'Bonjour {prenom}, vos documents et accès pour l\'ouverture L\'Atelier By sont dans votre boîte mail. Pensez à vérifier vos spams.',
    ];
}

/** Compose (et envoie si demandé) l'e-mail du pack de signature. */
function gd_pack(string $prospect, array $docIds, bool $envoyer, ?string $user): array
{
    $st = db()->prepare('SELECT name, email, lang, zone FROM crm_candidates WHERE name = ? LIMIT 1');
    $st->execute([$prospect]);
    $c = $st->fetch();
    if (!$c) return ['error' => 'introuvable', '_code' => 404];
    // Basculé (plan 4) : le lien et le PIN sont ceux du dossier au Suivi franchisé du cockpit — jamais de pack sans eux.
    require_once __DIR__ . '/sf_cockpit.php';
    $bascule = sf_bascule_active();
    $cd = null;
    if ($bascule) {
        if (sf_fiche_passee($prospect) === null) return ['error' => 'pas_passe', 'message' => 'Envoyez d’abord le dossier au Suivi franchisé.', '_code' => 422];
        $cd = gd_countdown($prospect);
        if ($cd === null || !preg_match('/^\d{6}$/', (string) $cd['projet']['pin']) || !preg_match('#^https?://#', (string) $cd['projet']['lien'])) {
            return ['error' => 'guide', 'message' => 'Le lien et le code PIN du dossier n’ont pas pu être lus au Suivi franchisé : réessayez plus tard.', '_code' => 502];
        }
    }
    $lang = (string) $c['lang'] === 'nl' ? 'nl' : 'fr';
    $T = gd_pack_textes($lang);
    $prenom = trim(explode(' ', trim((string) $c['name']))[0] ?? '');
    $ids = array_values(array_unique(array_filter(array_map('intval', $docIds))));
    $noms = [];
    if ($ids) {
        $q = db()->prepare('SELECT id, name FROM crm_documents WHERE prospect = ? AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $q->execute(array_merge([$prospect], $ids));
        foreach ($q->fetchAll() as $r) $noms[(int) $r['id']] = (string) $r['name'];
        $ids = array_values(array_filter($ids, fn ($i) => isset($noms[$i])));
    }
    $acces = '';
    if ($bascule) {
        // L'application du dossier (lien direct, PIN compris) : son onglet « Compétences » porte la formation.
        $acces .= strtr($T['cd'], ['{lien}' => (string) $cd['projet']['lien'], '{pin}' => (string) $cd['projet']['pin']]) . "\n";
    } else {
        // éteint seulement : le countdown et l'application de formation du CRM.
        $cd = gd_countdown($prospect);
        if ($cd && (string) $cd['projet']['pin'] !== '') $acces .= strtr($T['cd'], ['{lien}' => cdn_app_url(), '{pin}' => (string) $cd['projet']['pin']]) . "\n\n";
        $acces .= strtr($T['fmt'], ['{lien}' => fmt_app_url('c', fmt_jeton_candidat($prospect))]) . "\n";
    }
    $docs = $ids ? $T['docs'] . "\n" . implode("\n", array_map(fn ($i) => '· ' . $noms[$i], $ids)) . "\n" : '';
    $v = ['{prenom}' => $prenom, '{nom}' => (string) $c['name'], '{docs}' => $docs, '{acces}' => $acces];
    $objet = strtr($T['objet'], $v);
    $corps = preg_replace("/\n{3,}/", "\n\n", strtr($T['corps'], $v));
    $sms = strtr($T['sms'], $v);
    if (!$envoyer) return ['ok' => true, 'objet' => $objet, 'corps' => $corps, 'sms' => $sms, 'docs' => array_map(fn ($i) => ['id' => $i, 'nom' => $noms[$i]], $ids), 'email' => (string) $c['email'], 'lang' => $lang];
    if (count($ids) > 10) return ['error' => 'trop', 'message' => 'Dix documents au plus.', '_code' => 422];
    if (!filter_var((string) $c['email'], FILTER_VALIDATE_EMAIL)) return ['error' => 'email', 'message' => 'La fiche n’a pas d’adresse e-mail valide.', '_code' => 422];
    $r = msg_create(['prospect' => $prospect, 'to' => (string) $c['email'], 'subject' => $objet, 'body' => $corps, 'attachDocumentIds' => $ids,
        'tags' => ['Pack signature', 'Guides'], 'lang' => $lang], $user);
    $ok = in_array((string) ($r['status'] ?? ''), ['envoye', 'sent'], true);
    audit_log('guides_pack', 'candidate', $prospect, ['docs' => count($ids), 'statut' => (string) ($r['status'] ?? '')]);
    return ['ok' => $ok, 'statut' => (string) ($r['status'] ?? ''), 'error' => (string) ($r['error'] ?? ''), 'sms' => $sms] + ($ok ? [] : ['_code' => 422]);
}

/* ---------------- renouvellements ---------------- */

function gd_plus_mois(string $d, int $mois): string
{
    $dt = new DateTimeImmutable(substr($d, 0, 10));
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
    foreach (db()->query('SELECT prospect, item, MAX(le) le FROM crm_gd_recyclages WHERE reussi = 1 GROUP BY prospect, item') as $r) $rec[(string) $r['prospect']][(string) $r['item']] = (string) $r['le'];
    $out = [];
    $auj = (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d');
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
    // Le cockpit porte les applications (plan 4) : il fait la passe ; ici, rien — sinon chaque rappel part deux fois.
    require_once __DIR__ . '/sf_relais.php';
    if (sf_passes_au_cockpit()) return ['passe' => false, 'cockpit' => true];
    $auj = (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d');
    if (setting('guides_passe_le') === $auj) return ['passe' => false];
    setting_put('guides_passe_le', $auj);
    gd_schema();
    $equipe = array_values(array_filter(array_map('trim', explode(',', (string) setting('lead_mail_to')))));
    $n = 0;
    foreach (gd_renouvellements() as $r) {
        if ($r['jours'] > 30) continue;
        $ins = db()->prepare('INSERT IGNORE INTO crm_gd_rappels (prospect, item, echeance, envoye_le) VALUES (?,?,?,NOW())');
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
        require_once __DIR__ . '/manuel.php';
        return gd_dossiers() + ['guide' => gd_guide(), 'aTrancher' => gd_a_trancher(), 'modele' => array_keys(gd_modele_titres()),
            'renouvellements' => gd_renouvellements(), 'qui' => GD_QUI, 'profils' => GD_PROFILS,
            // D'où vient le Guide pré-ouverture : le Cockpit (l'éditeur), ou le repli local quand il ne l'a jamais rendu.
            'guideSource' => mo_ref_guides_source('preouverture')];
    }
    if ($method === 'GET' && $path === '/guides/etat') return gd_etat(mb_substr(trim((string) ($_GET['prospect'] ?? '')), 0, 190));
    if ($method === 'GET' && $path === '/guides/html') {
        $p = mb_substr(trim((string) ($_GET['prospect'] ?? '')), 0, 190);
        return gd_html($p, ($_GET['lang'] ?? '') === 'nl' ? 'nl' : 'fr');
    }
    // Lot 6 : le Guide pré-ouverture s'édite dans le Cockpit ; l'écrire ou le remettre au défaut ici répond 410.
    // Le réglage `guide_preouverture` reste en base (repli quand le Cockpit n'a jamais rendu le guide).
    if (($method === 'PUT' || $method === 'DELETE') && $path === '/guides/preouverture') {
        require_once __DIR__ . '/manuel.php';
        return mo_retire('Guide pré-ouverture', 'Pré-ouverture', '#/rfpre') + ['_code' => 410];
    }
    $b = in_array($method, ['POST', 'PUT', 'DELETE'], true) ? body() : [];
    if ($method === 'PUT' && $path === '/guides/regles') {
        $r = gd_regles();
        foreach ($r as $k => $v) if (array_key_exists($k, $b)) $r[$k] = (bool) $b[$k];
        setting_put('guides_regles', json_encode($r));
        audit_log('guides_regles', 'guide', 'regles', $r);
        return ['ok' => true, 'regles' => $r];
    }
    $prospect = mb_substr(trim((string) ($b['prospect'] ?? '')), 0, 190);
    if ($method === 'POST' && $path === '/guides/pack') return gd_pack($prospect, (array) ($b['docs'] ?? []), !empty($b['envoyer']), $qui ?: null);
    if ($method === 'POST' && $path === '/guides/equipe') {
        $nom = mb_substr(trim((string) ($b['nom'] ?? '')), 0, 190);
        $profil = isset(GD_PROFILS[$b['profil'] ?? '']) ? (string) $b['profil'] : 'vendeur';
        if ($prospect === '' || $nom === '') return ['error' => 'nom', '_code' => 422];
        db()->prepare('INSERT INTO crm_gd_equipe (prospect, nom, profil, cree_le) VALUES (?,?,?,NOW())')->execute([$prospect, $nom, $profil]);
        return ['ok' => true, 'equipe' => gd_equipe($prospect)];
    }
    if (preg_match('#^/guides/equipe/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        $st = db()->prepare('SELECT prospect FROM crm_gd_equipe WHERE id = ?');
        $st->execute([$id]);
        $p = (string) $st->fetchColumn();
        if ($p === '') return ['error' => 'introuvable', '_code' => 404];
        if ($method === 'DELETE') { db()->prepare('DELETE FROM crm_gd_equipe WHERE id = ?')->execute([$id]); return ['ok' => true, 'equipe' => gd_equipe($p)]; }
        if ($method === 'PUT') {
            if (array_key_exists('nom', $b) && trim((string) $b['nom']) !== '') db()->prepare('UPDATE crm_gd_equipe SET nom = ? WHERE id = ?')->execute([mb_substr(trim((string) $b['nom']), 0, 190), $id]);
            if (isset(GD_PROFILS[$b['profil'] ?? ''])) db()->prepare('UPDATE crm_gd_equipe SET profil = ? WHERE id = ?')->execute([(string) $b['profil'], $id]);
            if (array_key_exists('valide', $b)) {
                if ($b['valide']) db()->prepare('UPDATE crm_gd_equipe SET valide_le = CURDATE(), valide_par = ? WHERE id = ?')->execute([mb_substr($qui, 0, 160), $id]);
                else db()->prepare('UPDATE crm_gd_equipe SET valide_le = NULL, valide_par = NULL WHERE id = ?')->execute([$id]);
                audit_log('guides_equipe', 'candidate', $p, ['id' => $id, 'valide' => (bool) $b['valide']]);
            }
            return ['ok' => true, 'equipe' => gd_equipe($p)];
        }
    }
    if ($method === 'POST' && $path === '/guides/recyclage') {
        $item = mb_substr(trim((string) ($b['item'] ?? '')), 0, 60);
        $le = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($b['le'] ?? '')) ? (string) $b['le'] : date('Y-m-d');
        if ($prospect === '' || $item === '') return ['error' => 'item', '_code' => 422];
        db()->prepare('INSERT INTO crm_gd_recyclages (prospect, item, le, reussi, par, com, cree_le) VALUES (?,?,?,?,?,?,NOW())')
            ->execute([$prospect, $item, $le, !array_key_exists('reussi', $b) || $b['reussi'] ? 1 : 0, mb_substr($qui, 0, 160), mb_substr(trim((string) ($b['com'] ?? '')), 0, 500)]);
        audit_log('guides_recyclage', 'candidate', $prospect, ['item' => $item, 'le' => $le]);
        return ['ok' => true, 'renouvellements' => gd_renouvellements()];
    }
    return null;
}
