<?php
/*
 * NEWSLETTERS (client, oct. 2026 — maquette B retenue, « plus minimaliste ») :
 *
 *  - des TYPES : nom, récurrence, public, structure en blocs (glisser-déposer) ;
 *  - le CALENDRIER de l'année se DÉDUIT des récurrences : dates fixes (tous les
 *    N mois à partir d'un mois), date unique, ou événements du parcours
 *    (contrat signé, magasin ouvert) + N mois — jamais saisi ;
 *  - une ÉDITION = une occurrence préparée (ses blocs), envoyée dans la langue
 *    de chacun (pas de français en silence), avec un lien de désinscription ;
 *  - les chiffres des magasins viennent du Cockpit (consultant_BO,
 *    GET /stores et /stores/perf), jamais saisis dans le CRM.
 */

const NL_BLOCS = ['titre', 'texte', 'photo', 'video', 'chiffres', 'commande', 'temoignage', 'emplacements', 'bouton', 'document', 'interet', 'separateur'];
// « agences » : les contacts des agences immobilières et promoteurs (Développement → Agences).
const NL_PUBLICS = ['lieu', 'en_cours', 'dormants', 'newsletter', 'signes', 'tous', 'leads', 'agences'];
const NL_INDICATEURS = ['ca', 'evol', 'tickets', 'panier', 'marge', 'b2b'];
const NL_PERIODES = ['mois', '6mois', '12mois'];
const NL_COCKPIT_DEFAUT = 'http://185.180.206.46/consulant_bo/api/cockpit';
const NL_LOT_ENVOI = 40;

function nl_schema(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_nl_types (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nom VARCHAR(160) NOT NULL,
        icone VARCHAR(16) NOT NULL DEFAULT '',
        recurrence TEXT NULL,
        pour TEXT NULL,
        objet VARCHAR(255) NOT NULL DEFAULT '',
        blocs MEDIUMTEXT NULL,
        position INT NOT NULL DEFAULT 0,
        actif TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_nl_editions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        type_id INT NOT NULL,
        cle VARCHAR(80) NOT NULL,
        titre VARCHAR(190) NOT NULL DEFAULT '',
        objet VARCHAR(255) NOT NULL DEFAULT '',
        date_prevue DATE NULL,
        statut VARCHAR(16) NOT NULL DEFAULT 'brouillon',
        blocs MEDIUMTEXT NULL,
        contexte TEXT NULL,
        destinataires MEDIUMTEXT NULL,
        envoyee_le DATETIME NULL,
        envoyes INT NOT NULL DEFAULT 0,
        echecs INT NOT NULL DEFAULT 0,
        created_by VARCHAR(120) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_nl_type_cle (type_id, cle)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Images des newsletters EN BASE, servies par une route publique : une
    // image d'e-mail doit avoir une adresse absolue qui ne casse jamais
    // (le disque du serveur n'est pas toujours inscriptible).
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_nl_images (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cle CHAR(24) NOT NULL,
        mime VARCHAR(40) NOT NULL,
        data MEDIUMBLOB NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_nl_img (cle)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Documents des newsletters (PDF : fiche d'une formule…), EN BASE comme
    // les images, servis par une route publique à clé aléatoire.
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_nl_docs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cle CHAR(24) NOT NULL,
        nom VARCHAR(190) NOT NULL DEFAULT '',
        mime VARCHAR(40) NOT NULL,
        data MEDIUMBLOB NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_nl_doc (cle)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // « Je suis intéressé(e) » : une ligne par adresse, édition et bloc — un
    // second clic ne réactive pas deux fois (et ne renvoie pas d'alerte).
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_nl_interets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(190) NOT NULL,
        edition_id INT NOT NULL,
        bloc_id VARCHAR(24) NOT NULL,
        cand_name VARCHAR(190) NULL,
        at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_nl_interet (email, edition_id, bloc_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_nl_cache (
        cle VARCHAR(80) PRIMARY KEY,
        data MEDIUMTEXT NULL,
        at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ensure_crm_marketing_schema();   // crm_candidates.nl_stop
    if (setting('nl_types_seed') === null) {
        try {
            if ((int) $pdo->query('SELECT COUNT(*) FROM crm_nl_types')->fetchColumn() === 0) {
                foreach (nl_types_defaut() as $i => $t) {
                    $pdo->prepare('INSERT INTO crm_nl_types (nom, icone, recurrence, pour, objet, blocs, position) VALUES (?,?,?,?,?,?,?)')
                        ->execute([$t['nom'], $t['icone'], json_encode($t['recurrence']), json_encode($t['pour']), $t['objet'], json_encode(nl_blocs_propres($t['blocs']), JSON_UNESCAPED_UNICODE), $i]);
                }
            }
            setting_put('nl_types_seed', date('c'));
            // Une base semée avec le bloc d'office n'a pas besoin de la reprise.
            setting_put('nl_commande_2026_10', date('c'));
            setting_put('nl_b2b_2026_10', date('c'));
        } catch (Throwable $e) { error_log('newsletters seed : ' . $e->getMessage()); }
    }
    nl_commande_2026_10($pdo);
    nl_trad_2026_10($pdo);
    nl_b2b_2026_10($pdo);
    nl_agences_2026_10($pdo);
}

/**
 * Le type « Nos nouvelles localisations », pour les agences immobilières et
 * les promoteurs (client, oct. 2026 : « en faire des newsletters pour les
 * nouvelles localisations ») : chaque trimestre, les emplacements libres —
 * là où nous cherchons un local et un franchisé. Posé UNE fois (drapeau),
 * jamais en double (même nom). Textes NL / EN fournis (« ia », à relire).
 */
const NL_AGENCES_TEXTES = [
    ["L'Atelier By cherche ses prochains emplacements", "L'Atelier By zoekt zijn volgende locaties", "L'Atelier By is looking for its next locations"],
    ['Nos nouvelles localisations', 'Onze nieuwe locaties', 'Our new locations'],
    ["Bonjour {prenom},\n\nLe réseau L'Atelier By continue de grandir. Voici les emplacements où nous cherchons aujourd'hui un local commercial et un franchisé : un rez-de-chaussée avec vitrine, de 80 à 150 m², dans un lieu de passage.\n\nVous avez un bien qui correspond, ou un porteur de projet en tête ? Répondez simplement à cet e-mail : nous étudions chaque proposition.",
     "Beste {prenom},\n\nHet L'Atelier By-netwerk blijft groeien. Dit zijn de locaties waar we vandaag een handelspand en een franchisenemer zoeken: een gelijkvloers met etalage, van 80 tot 150 m², op een drukke plek.\n\nHebt u een pand dat past, of kent u iemand met een project? Antwoord gewoon op deze e-mail: we bekijken elk voorstel.",
     "Dear {prenom},\n\nThe L'Atelier By network keeps growing. Here are the locations where we are currently looking for commercial premises and a franchisee: a ground floor with a shop window, from 80 to 150 m², in a busy area.\n\nDo you have a property that fits, or someone with a project in mind? Simply reply to this e-mail: we study every proposal."],
    ['Découvrir le concept', 'Ontdek het concept', 'Discover the concept'],
];

function nl_agences_2026_10(PDO $pdo): void
{
    if (setting('nl_agences_2026_10') !== null) return;
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM crm_nl_types WHERE nom = ?');
        $st->execute(['Nos nouvelles localisations']);
        if (!(int) $st->fetchColumn()) {
            $pos = (int) $pdo->query('SELECT COALESCE(MAX(position), -1) + 1 FROM crm_nl_types')->fetchColumn();
            $blocs = [
                ['type' => 'titre', 'texte' => NL_AGENCES_TEXTES[1][0]],
                ['type' => 'texte', 'texte' => NL_AGENCES_TEXTES[2][0]],
                ['type' => 'emplacements', 'titre' => ''],
                ['type' => 'bouton', 'texte' => NL_AGENCES_TEXTES[3][0], 'url' => 'https://franchise.atelierby.be/'],
            ];
            $pdo->prepare('INSERT INTO crm_nl_types (nom, icone, recurrence, pour, objet, blocs, position) VALUES (?,?,?,?,?,?,?)')
                ->execute(['Nos nouvelles localisations', '🏢', json_encode(['mode' => 'periode', 'tous' => 3, 'mois' => 1, 'jour' => 20]),
                    json_encode(['agences']), NL_AGENCES_TEXTES[0][0], json_encode(nl_blocs_propres($blocs), JSON_UNESCAPED_UNICODE), $pos]);
        }
        setting_put('nl_agences_2026_10', date('c'));
        nl_trad_fournie($pdo, 'nl_agences_trad_2026_10', NL_AGENCES_TEXTES);
    } catch (Throwable $e) { error_log('nl_agences_2026_10 : ' . $e->getMessage()); }
}

/** Les trois types de la demande client (maquette B). */
function nl_types_defaut(): array
{
    $site = 'https://franchise.atelierby.be/';
    return [
        [
            'nom' => 'Contrat signé', 'icone' => '✍️',
            'recurrence' => ['mode' => 'event', 'event' => 'signature', 'apres' => [0]],
            'pour' => ['lieu'],
            'objet' => "L'Atelier By {ville} : le contrat est signé",
            'blocs' => [
                ['type' => 'titre', 'texte' => "L'Atelier By {ville} a trouvé son franchisé"],
                ['type' => 'texte', 'texte' => "Bonjour {prenom},\n\nLe contrat de l'emplacement de {ville} vient d'être signé. Merci sincèrement pour l'intérêt que vous avez porté à ce projet.\n\nD'autres emplacements s'ouvrent : votre projet a toute sa place dans le réseau, et nous serons heureux d'en reparler avec vous."],
                ['type' => 'emplacements', 'titre' => ''],
                ['type' => 'bouton', 'texte' => 'Découvrir les emplacements', 'url' => $site],
            ],
        ],
        [
            'nom' => 'Magasin ouvert', 'icone' => '🥖',
            'recurrence' => ['mode' => 'event', 'event' => 'ouverture', 'apres' => [0, 6]],
            'pour' => ['en_cours'],
            'objet' => "L'Atelier By {ville} a ouvert ses portes",
            'blocs' => [
                ['type' => 'titre', 'texte' => "L'Atelier By {ville} a ouvert ses portes"],
                ['type' => 'photo', 'url' => '', 'legende' => ''],
                ['type' => 'texte', 'texte' => "Bonjour {prenom},\n\nUne nouvelle boulangerie L'Atelier By accueille ses clients à {ville}. Voici comment se passent ses premiers mois."],
                ['type' => 'chiffres', 'storeId' => '', 'periode' => '6mois', 'indicateurs' => ['ca', 'evol', 'panier', 'b2b']],
                ['type' => 'video', 'url' => '', 'titre' => 'Le franchisé raconte ses premiers mois'],
                ['type' => 'bouton', 'texte' => 'Devenir franchisé', 'url' => $site],
            ],
        ],
        [
            'nom' => 'Quoi de neuf chez nos franchisés ?', 'icone' => '📈',
            'recurrence' => ['mode' => 'periode', 'tous' => 6, 'mois' => 4, 'jour' => 15],
            'pour' => ['en_cours', 'newsletter'],
            'objet' => 'Quoi de neuf chez nos franchisés ?',
            'blocs' => [
                ['type' => 'titre', 'texte' => 'Quoi de neuf chez nos franchisés ?'],
                ['type' => 'texte', 'texte' => "Bonjour {prenom},\n\nVoici les nouvelles du réseau L'Atelier By sur les six derniers mois."],
                ['type' => 'chiffres', 'storeId' => '', 'periode' => '6mois', 'indicateurs' => ['ca', 'evol', 'b2b']],
                nl_bloc_cougnous(),
                ['type' => 'temoignage', 'nom' => '', 'lieu' => '', 'probleme' => '', 'solution' => ''],
                ['type' => 'video', 'url' => '', 'titre' => ''],
                ['type' => 'bouton', 'texte' => 'Devenir franchisé', 'url' => $site],
            ],
        ],
    ];
}

/** Le bloc « grosse commande » de la demande client (oct. 2026) : la saison des cougnous. */
function nl_bloc_cougnous(): array
{
    return ['type' => 'commande', 'chiffre' => '110 000', 'unite' => 'cougnous cette année',
        'titre' => 'Les grosses commandes B2B',
        'texte' => "Entreprises, écoles, clubs et comités : pour la Saint-Nicolas et les fêtes, les commandes de cougnous font la saison de nos boutiques.",
        'accroche' => "Vendez les vôtres l'année prochaine.", 'photo' => ''];
}

/**
 * Reprise UNIQUE (drapeau `nl_commande_2026_10`) : le bloc « grosse commande »
 * rejoint la structure du type « Quoi de neuf… » et ses éditions ENCORE EN
 * BROUILLON qui n'en ont pas — avant le bouton final. Rien d'envoyé n'est touché.
 */
/**
 * Reprise UNIQUE (drapeau `nl_b2b_2026_10`, client : « rajouter le % de B2B
 * dans l'augmentation ») : la part du B2B rejoint les blocs de chiffres des
 * types et des éditions ENCORE EN BROUILLON. Rien d'envoyé n'est touché.
 */
function nl_b2b_2026_10(PDO $pdo): void
{
    if (setting('nl_b2b_2026_10') !== null) return;
    try {
        $ajouter = static function (array $blocs): ?array {
            $chg = false;
            foreach ($blocs as &$b) {
                if (($b['type'] ?? '') === 'chiffres' && !in_array('b2b', $b['indicateurs'] ?? [], true)) { $b['indicateurs'][] = 'b2b'; $chg = true; }
            }
            unset($b);
            return $chg ? $blocs : null;
        };
        foreach ($pdo->query('SELECT id, blocs FROM crm_nl_types')->fetchAll() as $t) {
            $n = $ajouter(nl_blocs_propres($t['blocs']));
            if ($n !== null) $pdo->prepare('UPDATE crm_nl_types SET blocs = ?, updated_at = NOW() WHERE id = ?')->execute([json_encode(nl_blocs_propres($n), JSON_UNESCAPED_UNICODE), (int) $t['id']]);
        }
        foreach ($pdo->query("SELECT id, blocs FROM crm_nl_editions WHERE statut = 'brouillon' AND envoyes = 0")->fetchAll() as $ed) {
            $n = $ajouter(nl_blocs_propres($ed['blocs']));
            if ($n !== null) $pdo->prepare('UPDATE crm_nl_editions SET blocs = ?, updated_at = NOW() WHERE id = ?')->execute([json_encode(nl_blocs_propres($n), JSON_UNESCAPED_UNICODE), (int) $ed['id']]);
        }
        setting_put('nl_b2b_2026_10', date('c'));
    } catch (Throwable $e) { error_log('nl_b2b_2026_10 : ' . $e->getMessage()); }
}

function nl_commande_2026_10(PDO $pdo): void
{
    if (setting('nl_commande_2026_10') !== null) return;
    try {
        $inserer = static function (array $blocs): ?array {
            foreach ($blocs as $b) if (($b['type'] ?? '') === 'commande') return null;
            // Après les chiffres du réseau (comme dans la structure semée), à défaut avant le bouton final.
            $at = count($blocs); $apres = null;
            foreach ($blocs as $i => $b) {
                if (($b['type'] ?? '') === 'bouton') $at = $i;
                if (($b['type'] ?? '') === 'chiffres') $apres = $i + 1;
            }
            if ($apres !== null) $at = $apres;
            array_splice($blocs, $at, 0, [nl_bloc_cougnous() + ['id' => 'b' . bin2hex(random_bytes(4))]]);
            return nl_blocs_propres($blocs);
        };
        $st = $pdo->query("SELECT id, blocs FROM crm_nl_types WHERE nom LIKE 'Quoi de neuf%'");
        foreach ($st->fetchAll() as $t) {
            $n = $inserer(nl_blocs_propres($t['blocs']));
            if ($n !== null) $pdo->prepare('UPDATE crm_nl_types SET blocs = ?, updated_at = NOW() WHERE id = ?')->execute([json_encode($n, JSON_UNESCAPED_UNICODE), (int) $t['id']]);
            $e = $pdo->prepare("SELECT id, blocs FROM crm_nl_editions WHERE type_id = ? AND statut = 'brouillon' AND envoyes = 0");
            $e->execute([(int) $t['id']]);
            foreach ($e->fetchAll() as $ed) {
                $n = $inserer(nl_blocs_propres($ed['blocs']));
                if ($n !== null) $pdo->prepare('UPDATE crm_nl_editions SET blocs = ?, updated_at = NOW() WHERE id = ?')->execute([json_encode($n, JSON_UNESCAPED_UNICODE), (int) $ed['id']]);
            }
        }
        setting_put('nl_commande_2026_10', date('c'));
    } catch (Throwable $e) { error_log('nl_commande_2026_10 : ' . $e->getMessage()); }
}

/**
 * NL et EN FOURNIS des textes par défaut des newsletters (crédit IA épuisé en
 * production : sans eux, aucun néerlandophone ne recevait rien). Posés UNE
 * fois (drapeau `nl_trad_2026_10`), origine « ia » à relire dans
 * « 🌐 Traductions », jamais par-dessus une traduction existante. Clé = le
 * français EXACT des blocs semés.
 */
const NL_TRAD_2026_10 = [
    ["L'Atelier By {ville} : le contrat est signé", "L'Atelier By {ville}: het contract is getekend", "L'Atelier By {ville}: the contract is signed"],
    ["L'Atelier By {ville} a trouvé son franchisé", "L'Atelier By {ville} heeft zijn franchisenemer gevonden", "L'Atelier By {ville} has found its franchisee"],
    ["Bonjour {prenom},\n\nLe contrat de l'emplacement de {ville} vient d'être signé. Merci sincèrement pour l'intérêt que vous avez porté à ce projet.\n\nD'autres emplacements s'ouvrent : votre projet a toute sa place dans le réseau, et nous serons heureux d'en reparler avec vous.",
     "Beste {prenom},\n\nHet contract voor de locatie in {ville} is zopas getekend. Hartelijk dank voor de interesse die u in dit project hebt getoond.\n\nEr komen nog andere locaties vrij: uw project heeft zeker een plaats in het netwerk, en we bespreken het graag opnieuw met u.",
     "Dear {prenom},\n\nThe contract for the {ville} location has just been signed. Thank you sincerely for the interest you showed in this project.\n\nOther locations are opening up: your project has its place in the network, and we would be glad to talk about it with you again."],
    ['Découvrir les emplacements', 'Ontdek de locaties', 'Discover the locations'],
    ["L'Atelier By {ville} a ouvert ses portes", "L'Atelier By {ville} heeft zijn deuren geopend", "L'Atelier By {ville} has opened its doors"],
    ["Bonjour {prenom},\n\nUne nouvelle boulangerie L'Atelier By accueille ses clients à {ville}. Voici comment se passent ses premiers mois.",
     "Beste {prenom},\n\nEen nieuwe bakkerij van L'Atelier By verwelkomt haar klanten in {ville}. Zo verlopen haar eerste maanden.",
     "Dear {prenom},\n\nA new L'Atelier By bakery is welcoming its customers in {ville}. Here is how its first months are going."],
    ['Le franchisé raconte ses premiers mois', 'De franchisenemer vertelt over zijn eerste maanden', 'The franchisee talks about the first months'],
    ['Devenir franchisé', 'Franchisenemer worden', 'Become a franchisee'],
    ['Quoi de neuf chez nos franchisés ?', 'Wat is er nieuw bij onze franchisenemers?', "What's new with our franchisees?"],
    ["Bonjour {prenom},\n\nVoici les nouvelles du réseau L'Atelier By sur les six derniers mois.",
     "Beste {prenom},\n\nHier is het nieuws uit het netwerk van L'Atelier By van de voorbije zes maanden.",
     "Dear {prenom},\n\nHere is the news from the L'Atelier By network over the past six months."],
    ['Les grosses commandes B2B', 'De grote B2B-bestellingen', 'Large B2B orders'],
    ['cougnous cette année', 'cougnous (kerstbroden) dit jaar', 'cougnous (Christmas loaves) this year'],
    ['Entreprises, écoles, clubs et comités : pour la Saint-Nicolas et les fêtes, les commandes de cougnous font la saison de nos boutiques.',
     'Bedrijven, scholen, clubs en comités: voor Sinterklaas en de feestdagen maken de bestellingen van cougnous het seizoen van onze winkels.',
     'Companies, schools, clubs and committees: for Saint Nicholas and the holidays, cougnou orders make the season for our shops.'],
    ["Vendez les vôtres l'année prochaine.", 'Verkoop de uwe volgend jaar.', 'Sell yours next year.'],
];


/**
 * NL et EN FOURNIS de l'édition « Tubize » (formule 2, oct. 2026) : crédit IA
 * épuisé, ses 7 textes n'avaient pas de version et ses néerlandophones ne
 * l'auraient pas reçue. Clé = le français EXACT relevé en production
 * (Diagnostic des données → newsletters en préparation). Même règle que
 * NL_TRAD_2026_10 : une fois (drapeau `nl_trad_tubize_2026_10`), origine « ia »
 * à relire, jamais par-dessus une traduction existante.
 */
const NL_TRAD_TUBIZE_2026_10 = [
    ["Tubize - Pourquoi pas ?",
     "Tubize - Waarom niet?",
     "Tubize - Why not?"],
    ["Tubize",
     "Tubize",
     "Tubize"],
    ["Bonjour {prenom},\n\nVous nous aviez contactés pour découvrir nos projets d'ouverture à Tubize.",
     "Beste {prenom},\n\nU nam eerder contact met ons op om meer te weten over onze plannen voor een vestiging in Tubize.",
     "Dear {prenom},\n\nYou contacted us to find out about our plans to open in Tubize."],
    ["Une proposition !",
     "Een voorstel!",
     "A proposal!"],
    ["Une formule où vous n'avez pas besoin d'apport. Nous avançons 50 000 € à votre place. De votre côté, vous signez un crédit bancaire d'environ 130 000 €. Votre garantie envers la banque ne dépasse pas 50 000 € et elle tombe après 3 ans de remboursements. Tous les chiffres sont dans la fiche ci-dessous.",
     "Een formule waarvoor u geen eigen inbreng nodig hebt. Wij schieten € 50.000 in uw plaats voor. Zelf sluit u een bankkrediet af van ongeveer € 130.000. Uw borgstelling tegenover de bank bedraagt niet meer dan € 50.000 en vervalt na 3 jaar aflossingen. Alle cijfers staan in de fiche hieronder.",
     "A formula that requires no personal contribution. We advance €50,000 on your behalf. For your part, you take out a bank loan of around €130,000. Your guarantee to the bank does not exceed €50,000 and it lapses after 3 years of repayments. All the figures are in the sheet below."],
    ["Découvrez ce plan !",
     "Ontdek dit plan!",
     "Discover this plan!"],
    ["Recevez vos cougnous ! Venez nous rencontrer",
     "Ontvang uw cougnous! Kom met ons kennismaken",
     "Get your cougnous! Come and meet us"],
];

function nl_trad_2026_10(PDO $pdo): void
{
    nl_trad_fournie($pdo, 'nl_trad_2026_10', NL_TRAD_2026_10);
    nl_trad_fournie($pdo, 'nl_trad_tubize_2026_10', NL_TRAD_TUBIZE_2026_10);
}

/** Pose UNE fois une liste [fr, nl, en] fournie, sans écraser l'existant. */
function nl_trad_fournie(PDO $pdo, string $drapeau, array $liste): void
{
    if (setting($drapeau) !== null) return;
    try {
        foreach ($liste as [$fr, $nl, $en]) {
            foreach (['nl' => $nl, 'en' => $en] as $l => $txt) {
                if (tr_lookup($pdo, $fr, $l)) continue;
                tr_store($pdo, $fr, $l, $txt, 'ia', 'traduction fournie (oct. 2026)');
            }
        }
        setting_put($drapeau, date('c'));
    } catch (Throwable $e) { error_log("$drapeau : " . $e->getMessage()); }
}

function nl_url($u): string
{
    $u = trim((string) $u);
    return (strlen($u) <= 600 && preg_match('#^https?://[^\s<>"\']+$#i', $u)) ? $u : '';
}

/** Récurrence propre : une · periode (tous N mois depuis un mois) · event (+ N mois). */
function nl_recurrence_propre($v): array
{
    if (is_string($v)) $v = json_decode($v, true);
    if (!is_array($v)) $v = [];
    $mode = in_array($v['mode'] ?? '', ['une', 'periode', 'event'], true) ? $v['mode'] : 'periode';
    if ($mode === 'une') {
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($v['date'] ?? '')) ? (string) $v['date'] : date('Y-m-d');
        return ['mode' => 'une', 'date' => $d];
    }
    if ($mode === 'event') {
        $ev = in_array($v['event'] ?? '', ['signature', 'ouverture'], true) ? $v['event'] : 'signature';
        $apres = [];
        foreach ((array) ($v['apres'] ?? [0]) as $a) {
            $n = (int) $a;
            if ($n >= 0 && $n <= 36 && !in_array($n, $apres, true)) $apres[] = $n;
        }
        sort($apres);
        return ['mode' => 'event', 'event' => $ev, 'apres' => array_slice($apres ?: [0], 0, 6)];
    }
    $tous = in_array((int) ($v['tous'] ?? 6), [1, 2, 3, 4, 6, 12], true) ? (int) $v['tous'] : 6;
    $mois = max(1, min(12, (int) ($v['mois'] ?? 1)));
    $jour = max(1, min(28, (int) ($v['jour'] ?? 15)));
    return ['mode' => 'periode', 'tous' => $tous, 'mois' => $mois, 'jour' => $jour];
}

function nl_pour_propre($v): array
{
    if (is_string($v)) $v = json_decode($v, true);
    $out = array_values(array_intersect(NL_PUBLICS, is_array($v) ? array_map('strval', $v) : []));
    return $out ?: ['en_cours'];
}

/** Blocs propres : types connus, champs bornés, chaque bloc garde son id. */
function nl_blocs_propres($v): array
{
    if (is_string($v)) $v = json_decode($v, true);
    if (!is_array($v)) return [];
    $out = [];
    foreach (array_slice(array_values($v), 0, 40) as $b) {
        if (!is_array($b) || !in_array($b['type'] ?? '', NL_BLOCS, true)) continue;
        $t = (string) $b['type'];
        $id = preg_match('/^[A-Za-z0-9_-]{1,24}$/', (string) ($b['id'] ?? '')) ? (string) $b['id'] : 'b' . bin2hex(random_bytes(4));
        $s = static fn(string $k, int $max): string => mb_substr(trim((string) ($b[$k] ?? '')), 0, $max);
        $x = ['id' => $id, 'type' => $t];
        switch ($t) {
            case 'titre': $x['texte'] = $s('texte', 200); break;
            case 'texte': $x['texte'] = mb_substr(trim((string) ($b['texte'] ?? '')), 0, 6000); break;
            case 'photo': $x['url'] = nl_url($b['url'] ?? ''); $x['legende'] = $s('legende', 300); break;
            case 'video': $x['url'] = nl_url($b['url'] ?? ''); $x['titre'] = $s('titre', 200); $x['image'] = nl_url($b['image'] ?? ''); break;
            case 'chiffres':
                $x['storeId'] = mb_substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($b['storeId'] ?? '')), 0, 20);
                $x['periode'] = in_array($b['periode'] ?? '', NL_PERIODES, true) ? $b['periode'] : '6mois';
                $ind = array_values(array_intersect(NL_INDICATEURS, is_array($b['indicateurs'] ?? null) ? $b['indicateurs'] : []));
                $x['indicateurs'] = $ind ?: ['ca', 'evol'];
                $x['titre'] = $s('titre', 200);
                break;
            case 'temoignage':
                $x['nom'] = $s('nom', 120); $x['lieu'] = $s('lieu', 120);
                $x['probleme'] = $s('probleme', 2000); $x['solution'] = $s('solution', 2000);
                $x['photo'] = nl_url($b['photo'] ?? '');
                break;
            case 'commande':
                $x['chiffre'] = $s('chiffre', 30); $x['unite'] = $s('unite', 80); $x['titre'] = $s('titre', 200);
                $x['texte'] = $s('texte', 2000); $x['accroche'] = $s('accroche', 200); $x['photo'] = nl_url($b['photo'] ?? '');
                break;
            case 'emplacements': $x['titre'] = $s('titre', 200); break;
            case 'bouton': $x['texte'] = $s('texte', 80); $x['url'] = nl_url($b['url'] ?? ''); break;
            case 'document':
                // Un PDF par langue (vide = la version française part).
                $x['libelle'] = $s('libelle', 120); $x['sous'] = $s('sous', 200);
                $x['fichiers'] = []; $x['noms'] = [];
                foreach (['fr', 'nl', 'en'] as $l) {
                    $k = (string) (($b['fichiers'] ?? [])[$l] ?? '');
                    $x['fichiers'][$l] = preg_match('/^[a-f0-9]{24}$/', $k) ? $k : '';
                    $x['noms'][$l] = $x['fichiers'][$l] !== '' ? mb_substr(trim((string) (($b['noms'] ?? [])[$l] ?? '')), 0, 120) : '';
                }
                break;
            case 'interet':
                // « Je suis intéressé(e) » : ce que le clic pose sur la fiche.
                $x['question'] = $s('question', 200); $x['sous'] = $s('sous', 300); $x['bouton'] = $s('bouton', 80);
                $x['oppId'] = max(0, (int) ($b['oppId'] ?? 0));
                $x['formule'] = in_array((int) ($b['formule'] ?? 0), [1, 2, 3], true) ? (int) $b['formule'] : 0;
                foreach (['nouveau', 'rouvrir', 'equipe'] as $o) $x[$o] = !array_key_exists($o, $b) || !empty($b[$o]);
                break;
        }
        $out[] = $x;
    }
    return $out;
}

/** Contexte d'une édition (le lieu de l'événement…) : champs connus, bornés. */
function nl_contexte_propre($v): array
{
    if (is_string($v)) $v = json_decode($v, true);
    if (!is_array($v)) return [];
    $o = [];
    foreach (['lieu' => 190, 'ville' => 120, 'candidat' => 190, 'event' => 20] as $k => $max) {
        if (isset($v[$k]) && trim((string) $v[$k]) !== '') $o[$k] = mb_substr(trim((string) $v[$k]), 0, $max);
    }
    if (!empty($v['oppId']) && (int) $v['oppId'] > 0) $o['oppId'] = (int) $v['oppId'];
    if (!empty($v['candidatId']) && (int) $v['candidatId'] > 0) $o['candidatId'] = (int) $v['candidatId'];
    if (isset($v['storeId']) && preg_match('/^[A-Za-z0-9_-]{1,20}$/', (string) $v['storeId'])) $o['storeId'] = (string) $v['storeId'];
    if (isset($v['mois'])) $o['mois'] = max(0, min(36, (int) $v['mois']));
    return $o;
}

function nl_type_json(array $r): array
{
    return [
        'id' => (int) $r['id'], 'nom' => (string) $r['nom'], 'icone' => (string) $r['icone'],
        'recurrence' => nl_recurrence_propre($r['recurrence'] ?? null), 'pour' => nl_pour_propre($r['pour'] ?? null),
        'objet' => (string) $r['objet'], 'blocs' => nl_blocs_propres($r['blocs'] ?? null),
        'position' => (int) $r['position'], 'actif' => (int) $r['actif'] === 1,
        'creeLe' => (string) $r['created_at'],
    ];
}

function nl_edition_json(array $r): array
{
    $dest = json_decode((string) ($r['destinataires'] ?? ''), true);
    return [
        'id' => (int) $r['id'], 'typeId' => (int) $r['type_id'], 'cle' => (string) $r['cle'],
        'titre' => (string) $r['titre'], 'objet' => (string) $r['objet'],
        'date' => (string) ($r['date_prevue'] ?? ''), 'statut' => (string) $r['statut'],
        'blocs' => nl_blocs_propres($r['blocs'] ?? null), 'contexte' => (object) nl_contexte_propre($r['contexte'] ?? null),
        'envoyeeLe' => (string) ($r['envoyee_le'] ?? ''), 'envoyes' => (int) $r['envoyes'], 'echecs' => (int) $r['echecs'],
        'destinataires' => is_array($dest) ? count($dest) : 0,
        'par' => (string) ($r['created_by'] ?? ''), 'majLe' => (string) ($r['updated_at'] ?? ''),
    ];
}

/* ---------------------------------------------------------------- dates */

/** Une date telle que le CRM l'écrit (« 22 octobre 2026 », 22/10/2026, ISO) → Y-m-d. */
function nl_date_libre(?string $s): ?string
{
    $s = mb_strtolower(trim((string) $s));
    if ($s === '') return null;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) return "$m[1]-$m[2]-$m[3]";
    if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})#', $s, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    $mois = ['janvier' => 1, 'février' => 2, 'fevrier' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6, 'juillet' => 7,
             'août' => 8, 'aout' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'décembre' => 12, 'decembre' => 12];
    if (preg_match('/^(\d{1,2})(?:er)?\s+(\p{L}+)\s+(\d{4})/u', $s, $m) && isset($mois[$m[2]])) return sprintf('%04d-%02d-%02d', $m[3], $mois[$m[2]], $m[1]);
    return null;
}

/** Y-m-d + N mois, jour ramené au dernier du mois (31 janvier + 1 mois = 28/29 février). */
function nl_plus_mois(string $d, int $n): string
{
    [$y, $m, $j] = array_map('intval', explode('-', substr($d, 0, 10)));
    $t = $y * 12 + ($m - 1) + $n;
    $y2 = intdiv($t, 12); $m2 = $t % 12 + 1;
    $max = (int) date('t', mktime(0, 0, 0, $m2, 1, $y2));
    return sprintf('%04d-%02d-%02d', $y2, $m2, min($j, $max));
}

function nl_mois_nom(int $m, string $lang): string
{
    static $n = [
        'fr' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
        'nl' => ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'],
        'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    ];
    return $n[tr_lang($lang)][max(1, min(12, $m)) - 1];
}

/* ------------------------------------------------------------- calendrier */

/** Lieu affiché d'une fiche : son emplacement (« Ville — adresse »), sinon le libellé saisi. */
function nl_lieu_fiche(array $c, array $opps): array
{
    $o = $opps[(int) ($c['opp_id'] ?? 0)] ?? null;
    if ($o) {
        $lieu = trim((string) $o['city']) . (trim((string) $o['spot']) !== '' ? ' — ' . trim((string) $o['spot']) : '');
        return ['lieu' => $lieu, 'ville' => trim((string) $o['city']), 'oppId' => (int) $o['id']];
    }
    $z = trim((string) ($c['zone'] ?? ''));
    return ['lieu' => $z, 'ville' => lieu_ville($z)];
}

/**
 * Les événements du parcours d'où naissent les éditions « événement » :
 * signature = la date de validation de l'étape « Signature » (feuille du
 * parcours) ; ouverture = la clôture « parcours abouti » d'un dossier, ou la
 * date d'ouverture d'un magasin du Cockpit qui n'est relié à aucun dossier.
 */
function nl_evenements(string $event): array
{
    static $memo = [];
    if (isset($memo[$event])) return $memo[$event];
    $pdo = db();
    $opps = [];
    try {
        foreach ($pdo->query('SELECT id, city, spot FROM crm_cd_opportunities')->fetchAll() as $o) $opps[(int) $o['id']] = $o;
    } catch (Throwable $e) { /* sans emplacements : le libellé saisi */ }
    $out = [];
    $cands = $pdo->query('SELECT id, name, zone, opp_id, stage_idx, stage_dates, stage_changed_at, closed, closed_date, closure_reason FROM crm_candidates')->fetchAll();
    if ($event === 'signature') {
        $sig = proj_etape_signature($pdo);
        if ($sig !== null) {
            foreach ($cands as $c) {
                if ((int) $c['stage_idx'] <= $sig && !((int) $c['closed'] === 1 && preg_match('/abouti|ouverte/i', (string) $c['closure_reason']))) continue;
                $dates = json_decode((string) ($c['stage_dates'] ?? ''), true);
                $d = is_array($dates) ? nl_date_libre($dates[(string) $sig] ?? null) : null;
                if (!$d && (int) $c['stage_idx'] === $sig + 1) $d = nl_date_libre($c['stage_changed_at'] ?? null);
                if (!$d) continue;
                $out[] = ['cle' => 'sig:' . (int) $c['id'], 'date' => $d, 'ctx' => nl_lieu_fiche($c, $opps) + ['candidat' => (string) $c['name'], 'candidatId' => (int) $c['id'], 'event' => 'signature']];
            }
        }
    } else {
        $villes = [];
        foreach ($cands as $c) {
            if ((int) $c['closed'] !== 1 || !preg_match('/abouti|ouverte/i', (string) $c['closure_reason'])) continue;
            $d = nl_date_libre($c['closed_date'] ?? null);
            if (!$d) continue;
            $ctx = nl_lieu_fiche($c, $opps) + ['candidat' => (string) $c['name'], 'candidatId' => (int) $c['id'], 'event' => 'ouverture'];
            $mag = nl_magasin_de_ville($ctx['ville']);
            if ($mag) $ctx['storeId'] = (string) $mag['id'];
            $villes[mb_strtolower($ctx['ville'])] = true;
            $out[] = ['cle' => 'ouv:' . (int) $c['id'], 'date' => $d, 'ctx' => $ctx];
        }
        // Magasins du Cockpit ouverts avant le CRM (ou sans dossier) : leur date d'ouverture.
        foreach (nl_cockpit_get('/stores', $err, false, 4) ?: [] as $s) {
            if (!is_array($s) || empty($s['opened']) || ($s['status'] ?? '') === 'Fermé') continue;
            if (!preg_match('/^(\d{4})-(\d{2})/', (string) $s['opened'], $m)) continue;
            if (isset($villes[mb_strtolower(trim((string) ($s['zone'] ?? '')))])) continue;
            $out[] = ['cle' => 'ouvc:' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $s['id']), 'date' => "$m[1]-$m[2]-01",
                      'ctx' => ['lieu' => (string) ($s['nom'] ?? ''), 'ville' => (string) ($s['zone'] ?? ''), 'storeId' => (string) $s['id'], 'event' => 'ouverture']];
        }
    }
    return $memo[$event] = $out;
}

/**
 * Occurrences de l'année : chaque type actif selon sa récurrence, avec
 * l'édition qui lui correspond s'il y en a une. Statut : envoyee · brouillon
 * (édition) ; sinon a_preparer (dans les 14 jours, ou passée depuis moins de
 * 30) · prevue · manquee. Une occurrence antérieure à la création du type
 * (moins 30 jours) n'est pas listée : le calendrier ne reproche pas ce que
 * l'outil ne permettait pas encore.
 */
function nl_occurrences(int $annee): array
{
    nl_schema();
    $pdo = db();
    $types = [];
    foreach ($pdo->query('SELECT * FROM crm_nl_types ORDER BY position, id')->fetchAll() as $r) $types[(int) $r['id']] = $r;
    $eds = [];
    foreach ($pdo->query('SELECT id, type_id, cle, titre, date_prevue, statut, envoyes, envoyee_le FROM crm_nl_editions')->fetchAll() as $e) {
        $eds[(int) $e['type_id'] . '|' . $e['cle']] = $e;
    }
    $auj = date('Y-m-d');
    $tot = static fn(int $j): string => date('Y-m-d', strtotime(($j >= 0 ? '+' : '') . $j . ' days'));
    $out = [];
    $vus = [];
    $ajouter = static function (array $t, string $cle, string $date, string $titre, array $ctx) use (&$out, &$vus, $eds, $auj, $tot) {
        $k = (int) $t['id'] . '|' . $cle;
        $e = $eds[$k] ?? null;
        if (!$e) {
            if ((int) $t['actif'] !== 1) return;
            $depuis = date('Y-m-d', strtotime((string) $t['created_at'] . ' -30 days'));
            if ($date < $depuis) return;
        }
        $vus[$k] = true;
        $statut = $e ? (string) $e['statut'] : ($date < $tot(-30) ? 'manquee' : ($date <= $tot(14) ? 'a_preparer' : 'prevue'));
        $out[] = [
            'typeId' => (int) $t['id'], 'cle' => $cle, 'date' => $e && $e['date_prevue'] ? (string) $e['date_prevue'] : $date,
            'titre' => $e ? (string) $e['titre'] : $titre, 'contexte' => (object) nl_contexte_propre($ctx),
            'statut' => $statut, 'editionId' => $e ? (int) $e['id'] : null,
            'envoyes' => $e ? (int) $e['envoyes'] : 0, 'envoyeeLe' => $e ? (string) ($e['envoyee_le'] ?? '') : '',
        ];
    };
    foreach ($types as $t) {
        $rec = nl_recurrence_propre($t['recurrence']);
        $nom = (string) $t['nom'];
        if ($rec['mode'] === 'une') {
            if ((int) substr($rec['date'], 0, 4) === $annee) $ajouter($t, 'une', $rec['date'], $nom, []);
        } elseif ($rec['mode'] === 'periode') {
            $mois = [];
            for ($k = 0; $k < intdiv(12, $rec['tous']); $k++) $mois[] = (($rec['mois'] - 1 + $k * $rec['tous']) % 12) + 1;
            sort($mois);
            foreach ($mois as $m) {
                $max = (int) date('t', mktime(0, 0, 0, $m, 1, $annee));
                $ajouter($t, sprintf('%04d-%02d', $annee, $m), sprintf('%04d-%02d-%02d', $annee, $m, min($rec['jour'], $max)),
                    $nom . ' — ' . nl_mois_nom($m, 'fr') . ' ' . $annee, []);
            }
        } else {
            foreach (nl_evenements($rec['event']) as $ev) {
                foreach ($rec['apres'] as $a) {
                    $d = nl_plus_mois($ev['date'], $a);
                    if ((int) substr($d, 0, 4) !== $annee) continue;
                    $ou = $ev['ctx']['ville'] !== '' ? $ev['ctx']['ville'] : ($ev['ctx']['lieu'] ?? '');
                    $ajouter($t, $ev['cle'] . ':' . $a, $d, $nom . ($ou !== '' ? ' — ' . $ou : '') . ($a > 0 ? ' · ' . $a . ' mois' : ''), $ev['ctx'] + ['mois' => $a]);
                }
            }
        }
    }
    // Éditions hors calendrier (« ＋ Édition » sur un type) ou dont l'occurrence
    // a disparu (récurrence changée) : elles restent visibles à leur date.
    foreach ($eds as $k => $e) {
        if (isset($vus[$k]) || !isset($types[(int) $e['type_id']])) continue;
        $d = (string) ($e['date_prevue'] ?? '');
        if ((int) substr($d, 0, 4) !== $annee) continue;
        $full = $pdo->prepare('SELECT contexte FROM crm_nl_editions WHERE id = ?');
        $full->execute([(int) $e['id']]);
        $out[] = [
            'typeId' => (int) $e['type_id'], 'cle' => (string) $e['cle'], 'date' => $d, 'titre' => (string) $e['titre'],
            'contexte' => (object) nl_contexte_propre($full->fetchColumn() ?: null), 'statut' => (string) $e['statut'],
            'editionId' => (int) $e['id'], 'envoyes' => (int) $e['envoyes'], 'envoyeeLe' => (string) ($e['envoyee_le'] ?? ''),
        ];
    }
    usort($out, static fn($a, $b) => strcmp($a['date'], $b['date']) ?: ($a['typeId'] <=> $b['typeId']));
    return $out;
}

/** Nombre d'éditions à préparer maintenant (pastille du menu). */
function nl_a_preparer(): int
{
    $n = 0;
    $y = (int) date('Y');
    $annees = [$y];
    if ((int) date('n') === 12) $annees[] = $y + 1;
    if ((int) date('n') === 1) $annees[] = $y - 1;
    foreach ($annees as $a) {
        foreach (nl_occurrences($a) as $o) if ($o['statut'] === 'a_preparer') $n++;
    }
    return $n;
}

/* ---------------------------------------------------------------- Cockpit */

/**
 * L'adresse de l'API du Cockpit (Pilotage). Dans l'ordre : COCKPIT_BASE (essais) ; l'adresse https par nom
 * de domaine que le Cockpit publie lui-même dans erp_cles (pil_api_url, apprise d'une requête https) ; le
 * réglage cockpit_api ; l'adresse d'avant (IP du serveur, http).
 */
function nl_cockpit_base(): string
{
    $env = getenv('COCKPIT_BASE');
    if (is_string($env) && trim($env) !== '') return rtrim(trim($env), '/');
    $pub = trim((string) setting('pil_api_url'));
    if (preg_match('#^https://[a-z0-9.-]+\.[a-z]{2,}(:\d+)?/#i', $pub)) return rtrim($pub, '/');
    $s = trim((string) setting('cockpit_api'));
    return rtrim($s !== '' ? $s : NL_COCKPIT_DEFAUT, '/');
}

/**
 * Lecture du Cockpit, gardée en cache. Cockpit muet : la dernière lecture
 * réussie sert (et $err dit pourquoi elle n'est pas fraîche).
 */
function nl_cockpit_get(string $chemin, ?string &$err = null, bool $frais = false, int $delai = 30)
{
    $err = null;
    nl_schema();
    $cle = 'cockpit:' . $chemin;
    $cache = null;
    try {
        $st = db()->prepare('SELECT data, at FROM crm_nl_cache WHERE cle = ?');
        $st->execute([$cle]);
        $cache = $st->fetch() ?: null;
    } catch (Throwable $e) { /* sans cache */ }
    // Les chiffres sont un instantané MENSUEL (et /stores/perf répond en ~12 s) :
    // un jour de cache (« ↻ » dans l'éditeur relit) ; les magasins, trente minutes.
    $ttl = strpos($chemin, '/perf') !== false ? 86400 : (strpos($chemin, '/exploitation/pro') !== false ? 21600 : 1800);
    if ($cache && !$frais && strtotime((string) $cache['at']) > time() - $ttl) {
        $d = json_decode((string) $cache['data'], true);
        if (is_array($d)) return $d;
    }
    $url = nl_cockpit_base() . $chemin;
    // Le CRM et le Cockpit vivent sur le MÊME serveur (185.180.206.46) : s'y
    // appeler par son adresse publique échoue souvent (« injoignable ») — on
    // retente alors par le serveur lui-même (127.0.0.1, même nom d'hôte), et la
    // route qui a marché est retenue pour la fois suivante.
    $localDabord = setting('cockpit_local') === '1';
    $code = 0; $e1 = $e2 = null;
    $raw = nl_http_get($url, $delai, $localDabord, $code, $e1);
    if ($raw === false) {
        $raw = nl_http_get($url, $delai, !$localDabord, $code, $e2);
        if ($raw !== false) { try { setting_put('cockpit_local', $localDabord ? '0' : '1'); } catch (Throwable $e) { /* retenu la prochaine fois */ } }
        else $err = 'Cockpit injoignable — ' . ($localDabord ? "par le serveur lui-même : $e1 ; par l'adresse publique : $e2" : "par l'adresse publique : $e1 ; par le serveur lui-même : $e2");
    }
    $d = is_string($raw) ? json_decode($raw, true) : null;
    if ($raw !== false && ($code < 200 || $code >= 300)) { $err = 'Cockpit : HTTP ' . $code . ($code === 401 || $code === 403 || $code === 302 ? ' (accès refusé — l\'API demande une connexion)' : ''); $d = null; }
    elseif ($raw !== false && !is_array($d)) { $err = 'Cockpit : réponse illisible' . (str_starts_with(ltrim((string) $raw), '<') ? ' (page HTML — une page de connexion ?)' : ''); }
    // Le motif exact, au journal (« crm api: », montré par le diagnostic des données).
    if ($err) error_log('crm api: cockpit ' . $chemin . ' — ' . $err . ($raw !== false && !is_array($d) ? ' — début : ' . mb_substr(trim((string) $raw), 0, 120) : ''));
    if (is_array($d)) {
        try {
            db()->prepare('INSERT INTO crm_nl_cache (cle, data, at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE data = VALUES(data), at = NOW()')
                ->execute([$cle, json_encode($d, JSON_UNESCAPED_UNICODE)]);
        } catch (Throwable $e) { /* cache best-effort */ }
        return $d;
    }
    if ($cache) {
        $old = json_decode((string) $cache['data'], true);
        if (is_array($old)) { $err .= ' — chiffres du ' . date('d/m H:i', strtotime((string) $cache['at'])); return $old; }
    }
    return null;
}

/**
 * GET d'une adresse du Cockpit. $local : le serveur s'appelle lui-même
 * (127.0.0.1) au lieu de passer par son adresse publique — même chemin, même
 * hôte annoncé. Rend le corps, ou false (et $err) si la connexion échoue.
 */
function nl_http_get(string $url, int $delai, bool $local, int &$code, ?string &$err)
{
    $code = 0; $err = null;
    $p = parse_url($url);
    $schema = (string) ($p['scheme'] ?? 'http');
    $hote = (string) ($p['host'] ?? '');
    $port = (int) ($p['port'] ?? ($schema === 'https' ? 443 : 80));
    if ($local && ($hote === '' || $hote === '127.0.0.1' || $hote === 'localhost')) { $err = 'déjà local'; return false; }
    $cible = $url;
    // Le jeton de service entre portails (erp_cles) : le Cockpit l'accepte à la place d'une session.
    $entetes = ['Accept: application/json'];
    try { $entetes[] = 'X-Service-Token: ' . cles_jeton_service(db()); } catch (Throwable $e) { /* sans jeton : le Cockpit ouvert répond quand même */ }
    $resoudre = null;
    if ($local) {
        if ($schema === 'https') {
            // https : même nom (certificat vérifié), résolu en local. Une adresse
            // IP en https n'a pas de route locale possible.
            if (filter_var($hote, FILTER_VALIDATE_IP)) { $err = 'adresse IP en https'; return false; }
            $resoudre = [$hote . ':' . $port . ':127.0.0.1'];
        } else {
            // http : la résolution forcée ne s'applique pas à une adresse IP —
            // on vise 127.0.0.1 en gardant l'hôte d'origine dans l'en-tête Host.
            $cible = preg_replace('#^http://[^/]+#', 'http://127.0.0.1:' . $port, $url);
            $entetes[] = 'Host: ' . $hote . (isset($p['port']) ? ':' . $port : '');
        }
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($cible);
        $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $delai, CURLOPT_CONNECTTIMEOUT => min(5, $delai),
              CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $entetes];
        if ($resoudre) $o[CURLOPT_RESOLVE] = $resoudre;
        curl_setopt_array($ch, $o);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false) $err = curl_error($ch) ?: 'échec';
        curl_close($ch);
        return $raw;
    }
    if ($resoudre) { $err = 'sans cURL'; return false; }
    $raw = @file_get_contents($cible, false, stream_context_create(['http' => ['timeout' => $delai, 'ignore_errors' => true, 'header' => implode("\r\n", $entetes) . "\r\n"]]));
    if ($raw === false) { $err = 'connexion impossible'; return false; }
    $code = 200;
    foreach ($http_response_header ?? [] as $h) { if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $code = (int) $m[1]; }
    return $raw;
}

/**
 * Part du B2B (clients pro à TVA) d'une boutique sur les 30 DERNIERS JOURS :
 * le Cockpit ne la mesure que par tranches de 30 jours, et seulement depuis
 * août 2026 (pas d'année de comparaison). [caPro, ca] ou null.
 */
function nl_b2b(string $storeId): ?array
{
    $d = nl_cockpit_get('/exploitation/pro?shop=' . rawurlencode($storeId), $err, false, 40);
    $m = is_array($d) ? ($d['mois'] ?? null) : null;
    if (!is_array($m) || (int) ($m['jours'] ?? 0) === 0 || (float) ($m['ca'] ?? 0) <= 0) return null;
    return ['caPro' => (float) ($m['caPro'] ?? 0), 'ca' => (float) $m['ca']];
}

/** Magasin du Cockpit dont la zone est cette ville (« Corbais »), ou null. */
function nl_magasin_de_ville(string $ville): ?array
{
    $v = mb_strtolower(trim($ville));
    if ($v === '') return null;
    foreach (nl_cockpit_get('/stores', $err, false, 4) ?: [] as $s) {
        if (is_array($s) && mb_strtolower(trim((string) ($s['zone'] ?? ''))) === $v) return $s;
    }
    return null;
}

/**
 * Chiffres d'un magasin ('' = tous les magasins) sur une période qui finit au
 * dernier mois connu : CA, tickets, panier, marge nette (%) et l'évolution du
 * CA — face à la même période un an plus tôt quand elle est complète, sinon
 * face à la période qui précède.
 */
function nl_chiffres(array $perf, string $storeId, string $periode, ?int $fin = null): ?array
{
    $n = $periode === 'mois' ? 1 : ($periode === '12mois' ? 12 : 6);
    // Le mois en cours n'est pas fini : il ferait croire à une chute du CA.
    $enCours = (int) date('Y') * 12 + (int) date('n') - 1;
    $parMois = [];
    foreach ($perf as $r) {
        if (!is_array($r) || ($storeId !== '' && (string) ($r['storeId'] ?? '') !== $storeId)) continue;
        if (!isset($r['annee'], $r['mois']) || (float) ($r['ca'] ?? 0) <= 0) continue;
        $k = (int) $r['annee'] * 12 + (int) $r['mois'] - 1;
        if ($k >= $enCours) continue;
        $p = $parMois[$k] ?? ['ca' => 0.0, 'tickets' => 0, 'marge' => 0.0, 'margeCa' => 0.0];
        $p['ca'] += (float) $r['ca'];
        $p['tickets'] += (int) ($r['tickets'] ?? 0);
        if (isset($r['margeNette']) && $r['margeNette'] !== null) { $p['marge'] += (float) $r['margeNette']; $p['margeCa'] += (float) $r['ca']; }
        $parMois[$k] = $p;
    }
    if (!$parMois) return null;
    $L = $fin ?? max(array_keys($parMois));
    $somme = static function (int $de, int $a) use ($parMois): ?array {
        $s = ['ca' => 0.0, 'tickets' => 0, 'marge' => 0.0, 'margeCa' => 0.0, 'mois' => 0];
        for ($k = $de; $k <= $a; $k++) {
            if (!isset($parMois[$k])) continue;
            foreach (['ca', 'tickets', 'marge', 'margeCa'] as $f) $s[$f] += $parMois[$k][$f];
            $s['mois']++;
        }
        return $s['mois'] > 0 ? $s : null;
    };
    $cur = $somme($L - $n + 1, $L);
    if (!$cur) return null;
    $evol = null; $base = null; $ref = null; $refT = null;
    $an = $somme($L - $n + 1 - 12, $L - 12);
    if ($an && $an['mois'] === $cur['mois'] && $an['ca'] > 0) { $ref = $an['ca']; $refT = $an['tickets']; $base = 'an'; }
    else {
        $prec = $somme($L - 2 * $n + 1, $L - $n);
        if ($prec && $prec['mois'] === $cur['mois'] && $prec['ca'] > 0) { $ref = $prec['ca']; $refT = $prec['tickets']; $base = 'prec'; }
    }
    if ($ref) $evol = ($cur['ca'] / $ref - 1) * 100;
    $evolT = ($refT && $cur['tickets'] > 0) ? ($cur['tickets'] / $refT - 1) * 100 : null;
    $evolP = ($refT && $cur['tickets'] > 0) ? (($cur['ca'] / $cur['tickets']) / ($ref / $refT) - 1) * 100 : null;
    return [
        'ca' => $cur['ca'], 'tickets' => $cur['tickets'],
        'panier' => $cur['tickets'] > 0 ? $cur['ca'] / $cur['tickets'] : null,
        'marge' => $cur['margeCa'] > 0 ? $cur['marge'] / $cur['margeCa'] * 100 : null,
        'evol' => $evol, 'base' => $base, 'caRef' => $ref, 'ticketsRef' => $refT ?: null,
        'evolTickets' => $evolT, 'evolPanier' => $evolP, 'margeEur' => $cur['marge'], 'margeCa' => $cur['margeCa'], 'de' => $L - $n + 1, 'a' => $L, 'complet' => $cur['mois'] === $n,
    ];
}

/** Les magasins du Cockpit avec leurs derniers chiffres (sélecteur de l'éditeur, Paramètres). */
function nl_magasins(bool $frais = false): array
{
    $e1 = $e2 = null;
    $stores = nl_cockpit_get('/stores', $e1, $frais);
    $perf = nl_cockpit_get('/stores/perf', $e2, $frais);
    $out = [];
    foreach (is_array($stores) ? $stores : [] as $s) {
        if (!is_array($s) || !isset($s['id'])) continue;
        $c = is_array($perf) ? nl_chiffres($perf, (string) $s['id'], '6mois') : null;
        $out[] = [
            'id' => (string) $s['id'], 'nom' => (string) ($s['nom'] ?? ''), 'zone' => (string) ($s['zone'] ?? ''),
            'franchise' => (string) ($s['fr'] ?? ''), 'statut' => (string) ($s['status'] ?? ''), 'ouvert' => (string) ($s['opened'] ?? ''),
            'dernierMois' => $c ? sprintf('%04d-%02d', intdiv($c['a'], 12), $c['a'] % 12 + 1) : '',
            'ca6' => $c ? round($c['ca']) : null, 'evol6' => $c && $c['evol'] !== null ? round($c['evol'], 1) : null,
        ];
    }
    return ['ok' => is_array($stores), 'base' => nl_cockpit_base(), 'magasins' => $out, 'erreur' => $e1 ?: $e2,
            'perf' => is_array($perf) ? count($perf) : 0];
}

/**
 * Points de vente du réseau, comptés pour le DIP (client, 31 oct. 2026 : « compter les
 * shops actifs via API ») : les boutiques ACTIVES du Cockpit (`/stores`, statut
 * « Ouvert » = `shops.active`) et, parmi elles, celles exploitées sous contrat de
 * franchise — le champ `franchise` de /stores (7 nov. 2026 : plus aucune lecture de la
 * table `shops` du Cockpit). Absent (Cockpit d'avant) = null : la génération garde alors
 * la condition du réseau, et le dit.
 */
function reseau_boutiques(bool $frais = false): array
{
    $err = null;
    $stores = nl_cockpit_get('/stores', $err, $frais, 8);
    if (!is_array($stores)) return ['ok' => false, 'erreur' => $err ?: 'Cockpit injoignable', 'pointsVente' => null, 'franchises' => null, 'boutiques' => []];
    $fr = [];
    foreach ($stores as $st) {
        if (!is_array($st) || !isset($st['id'])) continue;
        if (!array_key_exists('franchise', $st) || $st['franchise'] === null) { $fr = null; break; }
        $fr[(string) $st['id']] = (bool) $st['franchise'];
    }
    $actives = [];
    foreach ($stores as $st) {
        if (!is_array($st) || ($st['status'] ?? '') !== 'Ouvert') continue;
        $id = (string) ($st['id'] ?? '');
        $actives[] = ['nom' => (string) ($st['nom'] ?? $id), 'zone' => (string) ($st['zone'] ?? ''),
                      'franchise' => $fr === null ? null : ($fr[$id] ?? false)];
    }
    $nFr = $fr === null ? null : count(array_filter($actives, fn ($b) => $b['franchise'] === true));
    return ['ok' => true, 'erreur' => $err, 'pointsVente' => count($actives), 'franchises' => $nFr,
            'franchiseLue' => $fr !== null, 'boutiques' => $actives, 'lu' => date('Y-m-d H:i:s')];
}

/* ------------------------------------------------------------------ rendu */

function nl_fixe(string $k, string $lang): string
{
    static $d = [
        'ca'        => ['fr' => "Chiffre d'affaires", 'nl' => 'Omzet', 'en' => 'Revenue'],
        'evol'      => ['fr' => 'Évolution', 'nl' => 'Evolutie', 'en' => 'Growth'],
        'tickets'   => ['fr' => 'Clients servis', 'nl' => 'Klanten', 'en' => 'Customers served'],
        'panier'    => ['fr' => 'Panier moyen', 'nl' => 'Gemiddeld bedrag per klant', 'en' => 'Average basket'],
        'marge'     => ['fr' => 'Marge nette', 'nl' => 'Nettomarge', 'en' => 'Net margin'],
        'ca_reseau' => ['fr' => "Chiffre d'affaires du réseau", 'nl' => 'Omzet van het netwerk', 'en' => 'Network revenue'],
        'evol_ca'   => ['fr' => "Évolution du chiffre d'affaires", 'nl' => 'Evolutie van de omzet', 'en' => 'Revenue growth'],
        'evol_tickets' => ['fr' => 'Évolution des clients servis', 'nl' => 'Evolutie van het aantal klanten', 'en' => 'Growth in customers served'],
        'evol_panier' => ['fr' => 'Évolution du panier moyen', 'nl' => 'Evolutie van het gemiddeld bedrag per klant', 'en' => 'Average basket growth'],
        'b2b'       => ['fr' => 'Part du B2B', 'nl' => 'Aandeel B2B', 'en' => 'B2B share'],
        'b2b_sous'  => ['fr' => "du chiffre d'affaires · 30 derniers jours", 'nl' => 'van de omzet · laatste 30 dagen', 'en' => 'of revenue · last 30 days'],
        'col_evol'  => ['fr' => 'Évolution', 'nl' => 'Evolutie', 'en' => 'Growth'],
        'col_b2b'   => ['fr' => 'Part B2B', 'nl' => 'Aandeel B2B', 'en' => 'B2B share'],
        'note_b2b'  => ['fr' => 'Part B2B : clients professionnels, 30 derniers jours', 'nl' => 'Aandeel B2B: zakelijke klanten, laatste 30 dagen', 'en' => 'B2B share: business customers, last 30 days'],
        'evol_boutiques' => ['fr' => "Évolution du chiffre d'affaires, boutique par boutique", 'nl' => 'Evolutie van de omzet, per winkel', 'en' => 'Revenue growth, shop by shop'],
        'evol_an'   => ['fr' => 'vs même période l’an dernier', 'nl' => 't.o.v. dezelfde periode vorig jaar', 'en' => 'vs same period last year'],
        'evol_prec' => ['fr' => 'vs période précédente', 'nl' => 't.o.v. de vorige periode', 'en' => 'vs previous period'],
        'magasin'   => ['fr' => 'Boutique', 'nl' => 'Winkel', 'en' => 'Shop'],
        'reseau'    => ['fr' => 'Réseau', 'nl' => 'Netwerk', 'en' => 'Network'],
        'defi'      => ['fr' => 'Le défi', 'nl' => 'De uitdaging', 'en' => 'The challenge'],
        'solution'  => ['fr' => 'Ce qui a été fait', 'nl' => 'Wat er gedaan werd', 'en' => 'What was done'],
        'emplacements' => ['fr' => 'Emplacements disponibles', 'nl' => 'Beschikbare locaties', 'en' => 'Available locations'],
        'video'     => ['fr' => '▶ Voir la vidéo', 'nl' => '▶ Bekijk de video', 'en' => '▶ Watch the video'],
        'pourquoi'  => ['fr' => 'Vous recevez cette lettre parce que vous vous êtes intéressé(e) à une franchise L’Atelier By.', 'nl' => 'U ontvangt deze nieuwsbrief omdat u interesse toonde in een franchise van L’Atelier By.', 'en' => 'You are receiving this newsletter because you showed interest in an L’Atelier By franchise.'],
        'pourquoi_agence' => ['fr' => 'Vous recevez cette lettre parce que vous êtes en contact avec L’Atelier By pour ses recherches de locaux commerciaux.', 'nl' => 'U ontvangt deze nieuwsbrief omdat u met L’Atelier By in contact staat voor de zoektocht naar handelspanden.', 'en' => 'You are receiving this newsletter because you are in contact with L’Atelier By about its search for commercial premises.'],
        'stop'      => ['fr' => 'Se désinscrire', 'nl' => 'Uitschrijven', 'en' => 'Unsubscribe'],
        'stop_titre' => ['fr' => 'C’est noté.', 'nl' => 'Genoteerd.', 'en' => 'Done.'],
        'stop_ok'   => ['fr' => 'Vous ne recevrez plus nos newsletters. Les messages qui concernent votre dossier continuent normalement.', 'nl' => 'U ontvangt onze nieuwsbrieven niet meer. Berichten over uw dossier lopen gewoon verder.', 'en' => 'You will no longer receive our newsletters. Messages about your application continue as usual.'],
        'stop_ko'   => ['fr' => 'Ce lien de désinscription n’est pas valable.', 'nl' => 'Deze uitschrijflink is niet geldig.', 'en' => 'This unsubscribe link is not valid.'],
        // Blocs « Document » et « Je suis intéressé(e) », et leurs pages.
        'doc'       => ['fr' => 'Document', 'nl' => 'Document', 'en' => 'Document'],
        'doc_ouvrir' => ['fr' => '📄 Ouvrir', 'nl' => '📄 Openen', 'en' => '📄 Open'],
        'interet_q' => ['fr' => 'Cette proposition vous intéresse ?', 'nl' => 'Interesseert dit voorstel u?', 'en' => 'Interested in this offer?'],
        'interet_sous' => ['fr' => 'Un clic, et nous vous rappelons pour en parler.', 'nl' => 'Eén klik, en we bellen u terug om erover te praten.', 'en' => 'One click, and we will call you back to talk about it.'],
        'interet_bouton' => ['fr' => '🙋 Oui, je suis intéressé(e)', 'nl' => '🙋 Ja, ik ben geïnteresseerd', 'en' => '🙋 Yes, I am interested'],
        'int_bonjour' => ['fr' => 'Bonjour {prenom}, on vous rappelle ?', 'nl' => 'Dag {prenom}, zullen we u terugbellen?', 'en' => 'Hello {prenom}, shall we call you back?'],
        'int_bonjour0' => ['fr' => 'On vous rappelle ?', 'nl' => 'Zullen we u terugbellen?', 'en' => 'Shall we call you back?'],
        'int_texte' => ['fr' => 'Confirmez votre intérêt : un conseiller vous appelle très vite pour en parler, sans engagement.', 'nl' => 'Bevestig uw interesse: een adviseur belt u snel om erover te praten, vrijblijvend.', 'en' => 'Confirm your interest: an advisor will call you very soon to talk about it, with no commitment.'],
        'int_oui'   => ['fr' => 'Oui, rappelez-moi', 'nl' => 'Ja, bel me terug', 'en' => 'Yes, call me back'],
        'int_non'   => ['fr' => 'Non merci, j’ai cliqué par erreur', 'nl' => 'Nee bedankt, ik heb per vergissing geklikt', 'en' => 'No thanks, I clicked by mistake'],
        'int_merci' => ['fr' => 'Merci {prenom} !', 'nl' => 'Bedankt {prenom}!', 'en' => 'Thank you {prenom}!'],
        'int_merci0' => ['fr' => 'Merci !', 'nl' => 'Bedankt!', 'en' => 'Thank you!'],
        'int_note'  => ['fr' => 'C’est noté : nous vous rappelons très vite.', 'nl' => 'Genoteerd: we bellen u heel snel terug.', 'en' => 'Noted: we will call you back very soon.'],
        'int_annule' => ['fr' => 'Pas de souci : rien n’a été changé.', 'nl' => 'Geen probleem: er is niets gewijzigd.', 'en' => 'No problem: nothing has been changed.'],
        'int_ko'    => ['fr' => 'Ce lien n’est pas valable.', 'nl' => 'Deze link is niet geldig.', 'en' => 'This link is not valid.'],
        'f1'        => ['fr' => 'Formule 1 — J’ai l’apport et le crédit', 'nl' => 'Formule 1 — Ik heb de inbreng en het krediet', 'en' => 'Formula 1 — I have the down payment and the loan'],
        'f2'        => ['fr' => 'Formule 2 — Pas d’apport, mais je prends le crédit', 'nl' => 'Formule 2 — Geen eigen inbreng, maar ik neem het krediet', 'en' => 'Formula 2 — No down payment, but I take the loan'],
        'f3'        => ['fr' => 'Formule 3 — Je n’ai rien', 'nl' => 'Formule 3 — Ik heb niets', 'en' => 'Formula 3 — I have nothing'],
    ];
    $lang = tr_lang($lang);
    return $d[$k][$lang] ?? $d[$k]['fr'] ?? $k;
}

function nl_eur(float $v, string $lang): string
{
    $v = round($v);
    $lang = tr_lang($lang);
    if ($lang === 'nl') return '€ ' . number_format($v, 0, ',', '.');
    if ($lang === 'en') return '€' . number_format($v, 0, '.', ',');
    return number_format($v, 0, ',', "\u{202F}") . "\u{00A0}€";
}

function nl_eur2(float $v, string $lang): string
{
    $lang = tr_lang($lang);
    if ($lang === 'nl') return '€ ' . number_format($v, 2, ',', '.');
    if ($lang === 'en') return '€' . number_format($v, 2, '.', ',');
    return number_format($v, 2, ',', "\u{202F}") . "\u{00A0}€";
}

function nl_pct(float $v, string $lang, bool $signe = false): string
{
    $lang = tr_lang($lang);
    $s = number_format(abs($v), 1, $lang === 'en' ? '.' : ',', '');
    $pre = $signe ? ($v > 0.05 ? '+' : ($v < -0.05 ? '−' : '')) : ($v < 0 ? '−' : '');
    return $pre . $s . ($lang === 'fr' ? "\u{00A0}%" : '%');
}

function nl_nombre(int $v, string $lang): string
{
    $lang = tr_lang($lang);
    return number_format($v, 0, $lang === 'en' ? '.' : ',', $lang === 'nl' ? '.' : ($lang === 'en' ? ',' : "\u{202F}"));
}

/** « avril – septembre 2026 » : la période d'un bloc de chiffres. */
function nl_periode_label(int $de, int $a, string $lang): string
{
    $md = $de % 12 + 1; $yd = intdiv($de, 12);
    $ma = $a % 12 + 1; $ya = intdiv($a, 12);
    if ($de === $a) return ucfirst(nl_mois_nom($ma, $lang)) . ' ' . $ya;
    return ucfirst(nl_mois_nom($md, $lang)) . ($yd !== $ya ? ' ' . $yd : '') . ' – ' . nl_mois_nom($ma, $lang) . ' ' . $ya;
}

function nl_cle(): string
{
    $k = (string) setting('nl_cle');
    if (strlen($k) < 32) {
        $k = bin2hex(random_bytes(24));
        try { setting_put('nl_cle', $k); } catch (Throwable $e) { /* reste stable pendant la requête */ }
    }
    return $k;
}

/** Racine publique du CRM (« https://…/crm ») pour les liens et images des e-mails. */
function nl_base_publique(): string
{
    $u = rtrim(trim((string) setting('crm_public_url')), '/');
    return $u !== '' ? $u : mail_base_url() . '/crm';
}

function nl_jeton_stop(string $email): string
{
    return substr(hash_hmac('sha256', 'nl-stop|' . strtolower(trim($email)), nl_cle()), 0, 32);
}

function nl_url_stop(string $email, string $lang): string
{
    return nl_base_publique() . '/api/nl/stop?e=' . rawurlencode(strtolower(trim($email))) . '&t=' . nl_jeton_stop($email) . '&l=' . tr_lang($lang);
}

function nl_jeton_interet(string $email, int $ed, string $bloc): string
{
    return substr(hash_hmac('sha256', 'nl-interet|' . strtolower(trim($email)) . '|' . $ed . '|' . $bloc, nl_cle()), 0, 32);
}

/** Lien du bouton « Je suis intéressé(e) » : signé (adresse, édition, bloc). */
function nl_url_interet(string $email, int $ed, string $bloc, string $lang): string
{
    return nl_base_publique() . '/api/nl/interet?e=' . rawurlencode(strtolower(trim($email))) . '&ed=' . $ed . '&b=' . rawurlencode($bloc)
        . '&t=' . nl_jeton_interet($email, $ed, $bloc) . '&l=' . tr_lang($lang);
}

function nl_youtube(string $url): ?string
{
    return preg_match('#(?:youtu\.be/|youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/))([A-Za-z0-9_-]{11})#', $url, $m) ? $m[1] : null;
}

/**
 * Textes à traduire d'une édition (objet + champs de blocs), tels que l'envoi
 * les traduit (rognés) : la liste du bloc « 🌐 Traductions » de l'éditeur.
 */
function nl_textes(array $blocs, string $objet): array
{
    $t = [];
    $add = static function (string $label, string $fr) use (&$t) { $fr = trim($fr); if ($fr !== '') $t[] = ['label' => $label, 'fr' => $fr]; };
    $add('Objet', $objet);
    foreach ($blocs as $i => $b) {
        $n = 'Bloc ' . ($i + 1);
        switch ($b['type']) {
            case 'titre': $add("$n · titre", $b['texte'] ?? ''); break;
            case 'texte': $add("$n · texte", $b['texte'] ?? ''); break;
            case 'photo': $add("$n · légende", $b['legende'] ?? ''); break;
            case 'video': $add("$n · vidéo", $b['titre'] ?? ''); break;
            case 'chiffres': $add("$n · chiffres", $b['titre'] ?? ''); break;
            case 'temoignage': $add("$n · le défi", $b['probleme'] ?? ''); $add("$n · ce qui a été fait", $b['solution'] ?? ''); break;
            case 'commande':
                $add("$n · commande (unité)", $b['unite'] ?? ''); $add("$n · commande (titre)", $b['titre'] ?? '');
                $add("$n · commande (texte)", $b['texte'] ?? ''); $add("$n · commande (accroche)", $b['accroche'] ?? '');
                break;
            case 'emplacements': $add("$n · emplacements", $b['titre'] ?? ''); break;
            case 'bouton': $add("$n · bouton", $b['texte'] ?? ''); break;
            case 'document': $add("$n · document", $b['libelle'] ?? ''); $add("$n · document (sous-titre)", $b['sous'] ?? ''); break;
            case 'interet':
                // Laissés vides, question, sous-titre et bouton partent dans des
                // textes fixes déjà traduits (nl_fixe) : rien à relire.
                $add("$n · intéressé (question)", $b['question'] ?? ''); $add("$n · intéressé (sous-titre)", $b['sous'] ?? '');
                $add("$n · intéressé (bouton)", $b['bouton'] ?? '');
                break;
        }
    }
    return $t;
}

/**
 * Rend une édition pour UN destinataire, dans SA langue.
 *
 * $dest : ['email', 'nom', 'lieu'] ; $ia : demander à l'IA les traductions
 * manquantes (envoi) ou seulement lire le cache (aperçu) ; $apercu : les
 * blocs encore vides et les chiffres absents s'affichent en alerte au lieu
 * de disparaître. $manques reçoit les textes français sans traduction.
 *
 * @return array{objet:string,html:string,texte:string,chiffresAbsents:bool,parBloc:array}
 */
function nl_rendre(array $ed, string $lang, array $dest, array &$manques, bool $ia = false, bool $apercu = false): array
{
    $lang = tr_lang($lang);
    $pdo = db();
    // L'IA n'est sollicitée qu'UNE fois par texte et par langue dans la
    // requête : un envoi à 40 personnes ne la relance pas 40 fois en échec.
    static $tente = [];
    $T = static function (string $fr) use ($pdo, $lang, $ia, &$manques, &$tente): string {
        $fr = trim($fr);
        if ($fr === '' || $lang === 'fr') return $fr;
        $k = $lang . '|' . $fr;
        $tx = tr_text($pdo, $fr, $lang, $ia && !isset($tente[$k]));
        $tente[$k] = true;
        if (!tr_available($pdo, $fr, $lang)) { $manques[$fr] = true; return $fr; }
        return $tx;
    };
    $ctx = nl_contexte_propre($ed['contexte'] ?? null);
    $nom = trim((string) ($dest['nom'] ?? ''));
    $lieuDest = trim((string) ($dest['lieu'] ?? ''));
    $lieu = $ctx['lieu'] ?? $lieuDest;
    $ville = $ctx['ville'] ?? lieu_ville($lieu);
    $vars = ['{prenom}' => $nom !== '' ? (preg_split('/\s+/', $nom)[0] ?? '') : '', '{nom}' => $nom, '{lieu}' => $lieu, '{ville}' => $ville];
    // Un « Bonjour {prenom}, » sans prénom ne laisse pas « Bonjour , ».
    $V = static fn(string $s): string => preg_replace('/\s+([,.])/u', '$1', strtr($s, $vars));
    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $alerte = static fn(string $s): string => $apercu ? '<div style="margin:0 0 16px;padding:12px 14px;border:1px dashed #C9A35A;border-radius:10px;background:#FBF4E6;color:#8A5A12;font-size:13px;">' . $s . '</div>' : '';
    $police = "font-family:'Gotham',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;";

    static $perf = null, $perfErr = null, $stores = null;
    $html = ''; $txt = []; $absents = false;
    $parBloc = [];
    foreach (nl_blocs_propres($ed['blocs'] ?? []) as $b) {
        $avant = strlen($html);
        switch ($b['type']) {
            case 'titre':
                $s = $V($T($b['texte']));
                if ($s === '') break;
                $html .= '<h1 style="margin:0 0 14px;font-size:24px;line-height:1.25;color:#232220;font-weight:700;' . $police . '">' . $h($s) . '</h1>';
                $txt[] = mb_strtoupper($s);
                break;
            case 'texte':
                $s = $V($T($b['texte']));
                if ($s === '') break;
                $html .= text_to_email_html($s, $lang);
                $txt[] = $s;
                break;
            case 'photo':
                if ($b['url'] === '') { $html .= $alerte('📷 Photo à ajouter'); break; }
                $leg = $V($T($b['legende']));
                $html .= '<div style="margin:4px 0 18px;"><img src="' . $h($b['url']) . '" alt="' . $h($leg) . '" width="536" style="display:block;width:100%;max-width:536px;height:auto;border:0;border-radius:10px;">'
                    . ($leg !== '' ? '<div style="margin-top:6px;font-size:12px;color:#8A847C;">' . $h($leg) . '</div>' : '') . '</div>';
                if ($leg !== '') $txt[] = $leg;
                break;
            case 'video':
                if ($b['url'] === '') { $html .= $alerte('🎬 Lien de la vidéo à ajouter'); break; }
                $ti = $V($T($b['titre']));
                $yt = nl_youtube($b['url']);
                $img = $b['image'] !== '' ? $b['image'] : ($yt ? 'https://img.youtube.com/vi/' . $yt . '/hqdefault.jpg' : '');
                $html .= '<div style="margin:4px 0 18px;">' . ($ti !== '' ? '<div style="font-weight:700;font-size:16px;margin:0 0 8px;color:#232220;">' . $h($ti) . '</div>' : '')
                    . ($img !== '' ? '<a href="' . $h($b['url']) . '" style="text-decoration:none;"><img src="' . $h($img) . '" alt="' . $h($ti) . '" width="536" style="display:block;width:100%;max-width:536px;height:auto;border:0;border-radius:10px;"></a>' : '')
                    . mail_bouton($h($b['url']), $h(nl_fixe('video', $lang))) . '</div>';
                $txt[] = ($ti !== '' ? $ti . ' — ' : '') . $b['url'];
                break;
            case 'chiffres':
                if ($perf === null) { $perf = nl_cockpit_get('/stores/perf', $perfErr) ?: []; $stores = nl_cockpit_get('/stores', $e2) ?: []; }
                $sid = $b['storeId'];
                $ti = $V($T($b['titre']));
                $nomMag = [];
                foreach ($stores as $s) if (is_array($s) && isset($s['id'])) $nomMag[(string) $s['id']] = $s;
                // Tuiles (trois par rangée : un e-mail fait 600 px de large).
                $tuiles = static function (string $tete, array $cases) use ($h, $police): array {
                    $html = '<div style="margin:6px 0 20px;"><div style="font-size:12px;letter-spacing:.04em;text-transform:uppercase;color:#8A847C;margin:0 0 8px;font-weight:600;">' . $h($tete) . '</div>';
                    $lt = [];
                    foreach (array_chunk($cases, 3) as $rang) {
                        $w = (int) floor(100 / count($rang));
                        $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;border-spacing:6px 6px;margin:-6px -6px 0;"><tr>';
                        foreach ($rang as $k) {
                            $html .= '<td width="' . $w . '%" valign="top" style="background:#F9F6F1;border-radius:10px;padding:12px 10px;' . $police . '">'
                                . '<div style="font-size:19px;font-weight:700;color:' . ($k[3] ?? '#232220') . ';white-space:nowrap;">' . $h($k[0]) . '</div>'
                                . '<div style="font-size:12px;color:#5C574F;margin-top:2px;">' . $h($k[1]) . '</div>'
                                . ($k[2] !== '' ? '<div style="font-size:11px;color:#8A847C;margin-top:2px;">' . $h($k[2]) . '</div>' : '') . '</td>';
                            $lt[] = $k[1] . ' : ' . $k[0] . ($k[2] !== '' ? ' (' . $k[2] . ')' : '');
                        }
                        $html .= '</tr></table>';
                    }
                    return [$html . '</div>', $lt];
                };
                $vert = static fn(?float $v): string => $v !== null && $v < 0 ? '#A33A2B' : '#1A6629';
                if ($sid !== '') {
                    // UNE boutique : des POURCENTAGES seulement (client, oct. 2026 : « si ce
                    // sont les magasins, laisser seulement les pourcentages ») — jamais son
                    // chiffre d'affaires, son panier ni ses clients en valeur.
                    $c = nl_chiffres($perf, $sid, $b['periode']);
                    if (!$c) { $absents = true; $html .= $alerte('📊 Pas de chiffres du Cockpit pour ce magasin' . ($perfErr ? ' — ' . $h($perfErr) : '')); break; }
                    $tete = ($ti !== '' ? $ti : (string) ($nomMag[$sid]['nom'] ?? nl_fixe('magasin', $lang))) . ' · ' . nl_periode_label($c['de'], $c['a'], $lang);
                    $base = nl_fixe($c['base'] === 'an' ? 'evol_an' : 'evol_prec', $lang);
                    $cases = [];
                    foreach ($b['indicateurs'] as $ind) {
                        if ($ind === 'evol' && $c['evol'] !== null) $cases[] = [nl_pct($c['evol'], $lang, true), nl_fixe('evol_ca', $lang), $base, $vert($c['evol'])];
                        if ($ind === 'tickets' && $c['evolTickets'] !== null) $cases[] = [nl_pct($c['evolTickets'], $lang, true), nl_fixe('evol_tickets', $lang), $base, $vert($c['evolTickets'])];
                        if ($ind === 'panier' && $c['evolPanier'] !== null) $cases[] = [nl_pct($c['evolPanier'], $lang, true), nl_fixe('evol_panier', $lang), $base, $vert($c['evolPanier'])];
                        if ($ind === 'marge' && $c['marge'] !== null) $cases[] = [nl_pct($c['marge'], $lang), nl_fixe('marge', $lang), ''];
                        if ($ind === 'b2b' && ($bb = nl_b2b($sid))) $cases[] = [nl_pct($bb['caPro'] / $bb['ca'] * 100, $lang), nl_fixe('b2b', $lang), nl_fixe('b2b_sous', $lang)];
                    }
                    if (!$cases) { $absents = true; $html .= $alerte('📊 Pas encore de pourcentage à montrer pour ce magasin (aucune période de comparaison)'); break; }
                    [$bloc, $lt] = $tuiles($tete, $cases);
                    $html .= $bloc;
                    $txt[] = $tete . "\n" . implode("\n", $lt);
                } else {
                    // Le RÉSEAU : des chiffres GLOBAUX (toutes les boutiques ouvertes) ;
                    // boutique par boutique, seulement l'évolution en %.
                    $lignes = [];
                    foreach ($nomMag as $id => $s) {
                        if (($s['status'] ?? '') !== 'Ouvert') continue;
                        $c = nl_chiffres($perf, (string) $id, $b['periode']);
                        if ($c) $lignes[] = [$s, $c];
                    }
                    if (!$lignes) { $absents = true; $html .= $alerte('📊 Pas de chiffres du Cockpit' . ($perfErr ? ' — ' . $h($perfErr) : '')); break; }
                    $fin = max(array_map(static fn($l) => $l[1]['a'], $lignes));
                    // Totaux de toutes les boutiques ; évolutions à PÉRIMÈTRE CONSTANT
                    // (seulement celles qui ont une année de comparaison) — une boutique
                    // jeune gonflerait sinon la « croissance ».
                    $tot = ['ca' => 0.0, 'tickets' => 0, 'marge' => 0.0, 'margeCa' => 0.0];
                    $cmp = ['ca' => 0.0, 'tickets' => 0]; $ref = ['ca' => 0.0, 'tickets' => 0];
                    foreach ($lignes as [, $c]) {
                        $tot['ca'] += $c['ca']; $tot['tickets'] += $c['tickets'];
                        $tot['marge'] += $c['margeEur']; $tot['margeCa'] += $c['margeCa'];
                        if ($c['caRef'] && $c['base'] === 'an') {
                            $cmp['ca'] += $c['ca']; $ref['ca'] += $c['caRef'];
                            if ($c['ticketsRef']) { $cmp['tickets'] += $c['tickets']; $ref['tickets'] += $c['ticketsRef']; }
                        }
                    }
                    $evol = $ref['ca'] > 0 ? ($cmp['ca'] / $ref['ca'] - 1) * 100 : null;
                    $evolT = $ref['tickets'] > 0 ? ($cmp['tickets'] / $ref['tickets'] - 1) * 100 : null;
                    $evolP = ($ref['tickets'] > 0 && $cmp['tickets'] > 0 && $ref['ca'] > 0) ? (($cmp['ca'] / $cmp['tickets']) / ($ref['ca'] / $ref['tickets']) - 1) * 100 : null;
                    $tete = ($ti !== '' ? $ti : nl_fixe('reseau', $lang)) . ' · ' . nl_periode_label($fin - ($b['periode'] === 'mois' ? 0 : ($b['periode'] === '12mois' ? 11 : 5)), $fin, $lang);
                    $an = nl_fixe('evol_an', $lang);
                    $cases = [];
                    foreach ($b['indicateurs'] as $ind) {
                        if ($ind === 'ca') $cases[] = [nl_eur($tot['ca'], $lang), nl_fixe('ca_reseau', $lang), ''];
                        if ($ind === 'evol' && $evol !== null) $cases[] = [nl_pct($evol, $lang, true), nl_fixe('evol_ca', $lang), $an, $vert($evol)];
                        if ($ind === 'tickets') $cases[] = [nl_nombre((int) $tot['tickets'], $lang), nl_fixe('tickets', $lang), $evolT !== null ? nl_pct($evolT, $lang, true) . ' ' . $an : ''];
                        if ($ind === 'panier' && $tot['tickets'] > 0) $cases[] = [nl_eur2($tot['ca'] / $tot['tickets'], $lang), nl_fixe('panier', $lang), $evolP !== null ? nl_pct($evolP, $lang, true) . ' ' . $an : ''];
                        if ($ind === 'marge' && $tot['margeCa'] > 0) $cases[] = [nl_pct($tot['marge'] / $tot['margeCa'] * 100, $lang), nl_fixe('marge', $lang), ''];
                    }
                    // Part du B2B : réseau = somme des ventes pro ÷ somme des ventes (30 derniers jours).
                    $avecB2b = in_array('b2b', $b['indicateurs'], true);
                    $b2b = []; $pro = 0.0; $tout = 0.0;
                    if ($avecB2b) {
                        foreach ($lignes as [$s]) {
                            $bb = nl_b2b((string) $s['id']);
                            if ($bb) { $b2b[(string) $s['id']] = $bb['caPro'] / $bb['ca'] * 100; $pro += $bb['caPro']; $tout += $bb['ca']; }
                        }
                        if ($tout > 0) $cases[] = [nl_pct($pro / $tout * 100, $lang), nl_fixe('b2b', $lang), nl_fixe('b2b_sous', $lang)];
                    }
                    $lt = [];
                    if ($cases) { [$bloc, $lt] = $tuiles($tete, $cases); $html .= $bloc; }
                    // Boutique par boutique : le pourcentage SEUL, jamais un montant.
                    $avecEvol = in_array('evol', $b['indicateurs'], true);
                    $colB2b = $avecB2b && $b2b;
                    if (($avecEvol || $colB2b) && count($lignes) > 1) {
                        $th = static fn(string $t): string => '<td align="right" width="96" style="padding:0 0 4px;font-size:10.5px;letter-spacing:.04em;text-transform:uppercase;color:#8A847C;font-weight:600;white-space:nowrap;">' . $t . '</td>';
                        $html .= '<div style="margin:' . ($cases ? '-8px' : '6px') . ' 0 20px;">'
                            . '<div style="font-size:12px;letter-spacing:.04em;text-transform:uppercase;color:#8A847C;margin:0 0 6px;font-weight:600;">' . $h(nl_fixe($avecEvol ? 'evol_boutiques' : 'b2b', $lang)) . '</div>'
                            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;' . $police . '">'
                            . ($avecEvol && $colB2b ? '<tr><td></td>' . $th($h(nl_fixe('col_evol', $lang))) . $th($h(nl_fixe('col_b2b', $lang))) . '</tr>' : '');
                        foreach ($lignes as [$s, $c]) {
                            $ok = $c['evol'] !== null && $c['base'] === 'an';
                            $nom = (string) ($s['zone'] ?: $s['nom']);
                            $pb = $b2b[(string) $s['id']] ?? null;
                            $td = 'align="right" width="96" style="padding:8px 0;border-top:1px solid #ECE6DD;white-space:nowrap;font-weight:700;color:';
                            $html .= '<tr><td style="padding:8px 0;border-top:1px solid #ECE6DD;">' . $h($nom) . '</td>'
                                . ($avecEvol ? '<td ' . $td . ($ok ? $vert($c['evol']) : '#B8B2A8') . ';">' . ($ok ? $h(nl_pct($c['evol'], $lang, true)) : '—') . '</td>' : '')
                                . ($colB2b ? '<td ' . $td . ($pb !== null ? '#2E5E8C' : '#B8B2A8') . ';">' . ($pb !== null ? $h(nl_pct($pb, $lang)) : '—') . '</td>' : '')
                                . '</tr>';
                            $lt[] = $nom . ' : ' . implode(' · ', array_filter([
                                $avecEvol ? ($ok ? nl_pct($c['evol'], $lang, true) : '—') : '',
                                $colB2b ? nl_fixe('col_b2b', $lang) . ' ' . ($pb !== null ? nl_pct($pb, $lang) : '—') : '',
                            ]));
                        }
                        $notes = array_filter([$avecEvol ? nl_fixe('evol', $lang) . ' ' . $an : '', $colB2b ? nl_fixe('note_b2b', $lang) : '']);
                        $html .= '</table><div style="font-size:11px;color:#8A847C;margin-top:4px;">' . $h(implode(' · ', $notes)) . '</div></div>';
                    }
                    if (!$cases && !$lt) break;
                    $txt[] = $tete . "\n" . implode("\n", $lt);
                }
                break;
            case 'temoignage':
                $pb = $V($T($b['probleme'])); $so = $V($T($b['solution']));
                if ($pb === '' && $so === '') { $html .= $alerte('💬 Témoignage à écrire (le défi, ce qui a été fait)'); break; }
                $qui = trim($b['nom'] . ($b['lieu'] !== '' ? ' · ' . $b['lieu'] : ''));
                $html .= '<div style="margin:6px 0 20px;padding:16px 18px;background:#FBF1DE;border-radius:12px;border-left:4px solid #E38A3C;">'
                    . ($b['photo'] !== '' ? '<img src="' . $h($b['photo']) . '" alt="" width="56" height="56" style="float:right;width:56px;height:56px;border-radius:50%;object-fit:cover;margin:0 0 6px 10px;">' : '')
                    . ($qui !== '' ? '<div style="font-weight:700;font-size:15px;color:#232220;margin:0 0 8px;">' . $h($qui) . '</div>' : '')
                    . ($pb !== '' ? '<div style="font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#8A5A12;font-weight:700;">' . $h(nl_fixe('defi', $lang)) . '</div><div style="margin:2px 0 10px;">' . nl2br($h($pb)) . '</div>' : '')
                    . ($so !== '' ? '<div style="font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#1A6629;font-weight:700;">' . $h(nl_fixe('solution', $lang)) . '</div><div style="margin:2px 0 0;">' . nl2br($h($so)) . '</div>' : '')
                    . '</div>';
                $txt[] = ($qui !== '' ? $qui . "\n" : '') . ($pb !== '' ? nl_fixe('defi', $lang) . ' : ' . $pb . "\n" : '') . ($so !== '' ? nl_fixe('solution', $lang) . ' : ' . $so : '');
                break;
            case 'commande':
                // Une grosse commande B2B (client, oct. 2026 : « les gros B2B, les
                // grosses commandes — 110 000 cougnous cette année — vendez les
                // vôtres l'année prochaine ») : un chiffre SAISI (le Cockpit ne
                // connaît que les ventes en boutique), son unité, le récit, l'accroche.
                $ch = trim($b['chiffre']);
                $un = $V($T($b['unite'])); $ti = $V($T($b['titre'])); $tx = $V($T($b['texte'])); $ac = $V($T($b['accroche']));
                if ($ch === '' && $ti === '' && $tx === '') { $html .= $alerte('📦 Grosse commande : chiffre et texte à saisir'); break; }
                // « 110 000 » s'écrit à la façon de la langue (110.000 en NL, 110,000 en EN).
                if (preg_match('/^[\d\s\x{202F}\x{00A0}.,]+$/u', $ch) && preg_match('/\d/', $ch) && !preg_match('/[.,]\d{1,2}$/', $ch)) {
                    $ch = nl_nombre((int) preg_replace('/\D/', '', $ch), $lang);
                }
                $html .= '<div style="margin:6px 0 20px;border:1px solid #ECE6DD;border-radius:12px;overflow:hidden;">'
                    . ($b['photo'] !== '' ? '<img src="' . $h($b['photo']) . '" alt="' . $h($ti) . '" width="536" style="display:block;width:100%;max-width:536px;height:auto;border:0;">' : '')
                    . '<div style="padding:16px 18px;">'
                    . ($ti !== '' ? '<div style="font-size:12px;letter-spacing:.04em;text-transform:uppercase;color:#8A847C;font-weight:600;margin:0 0 6px;">' . $h($ti) . '</div>' : '')
                    . ($ch !== '' ? '<div style="line-height:1.1;margin:0 0 8px;"><span style="font-size:38px;font-weight:800;color:#8D1D2C;white-space:nowrap;">' . $h($ch) . '</span>'
                        . ($un !== '' ? ' <span style="font-size:17px;font-weight:700;color:#232220;">' . $h($un) . '</span>' : '') . '</div>' : '')
                    . ($tx !== '' ? '<div style="margin:0 0 10px;">' . nl2br($h($tx)) . '</div>' : '')
                    . ($ac !== '' ? '<div style="font-weight:700;color:#8D1D2C;">' . $h($ac) . '</div>' : '')
                    . '</div></div>';
                $txt[] = trim(($ti !== '' ? $ti . "\n" : '') . ($ch !== '' ? $ch . ' ' . $un . "\n" : '') . ($tx !== '' ? $tx . "\n" : '') . $ac);
                break;
            case 'emplacements':
                $libres = [];
                try {
                    $libres = $pdo->query('SELECT id, city, spot FROM crm_cd_opportunities WHERE archived = 0 AND assigned_candidate_id IS NULL AND on_landing = 1 ORDER BY position, id LIMIT 12')->fetchAll();
                } catch (Throwable $e) { $libres = []; }
                if (!empty($ctx['oppId'])) $libres = array_values(array_filter($libres, static fn($o) => (int) $o['id'] !== (int) $ctx['oppId']));
                if (!$libres) { $html .= $alerte('📍 Aucun emplacement publié sur la page franchise'); break; }
                $ti = $V($T($b['titre']));
                $html .= '<div style="margin:6px 0 18px;"><div style="font-size:12px;letter-spacing:.04em;text-transform:uppercase;color:#8A847C;margin:0 0 8px;font-weight:600;">' . $h($ti !== '' ? $ti : nl_fixe('emplacements', $lang)) . '</div>'
                    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;border-spacing:0 6px;">';
                foreach (array_chunk($libres, 2) as $paire) {
                    $html .= '<tr>';
                    foreach ($paire as $o) {
                        $html .= '<td width="50%" valign="top" style="padding:0 6px 0 0;"><div style="border:1px solid #ECE6DD;border-radius:10px;padding:10px 12px;">'
                            . '<div style="font-weight:700;color:#8D1D2C;">📍 ' . $h(trim((string) $o['city'])) . '</div>'
                            . (trim((string) $o['spot']) !== '' ? '<div style="font-size:12px;color:#8A847C;">' . $h(trim((string) $o['spot'])) . '</div>' : '') . '</div></td>';
                    }
                    if (count($paire) === 1) $html .= '<td width="50%"></td>';
                    $html .= '</tr>';
                }
                $html .= '</table></div>';
                $txt[] = ($ti !== '' ? $ti : nl_fixe('emplacements', $lang)) . ' : ' . implode(', ', array_map(static fn($o) => trim((string) $o['city']), $libres));
                break;
            case 'bouton':
                $lb = $V($T($b['texte']));
                if ($b['url'] === '' || $lb === '') { $html .= $alerte('🔗 Bouton : texte et adresse à compléter'); break; }
                $html .= mail_bouton($h($b['url']), $h($lb));
                $txt[] = $lb . ' : ' . $b['url'];
                break;
            case 'document':
                $f = $b['fichiers'];
                $cle = $f[$lang] !== '' ? $f[$lang] : ($f['fr'] !== '' ? $f['fr'] : ($f['nl'] !== '' ? $f['nl'] : $f['en']));
                if ($cle === '') { $html .= $alerte('📄 Document : PDF à déposer'); break; }
                $url = nl_base_publique() . '/api/nl/doc/' . $cle;
                $lib = $V($T($b['libelle'])); $sous = $V($T($b['sous']));
                if ($lib === '') $lib = nl_fixe('doc', $lang);
                $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 18px;border:1px solid #ECE6DD;border-radius:12px;border-collapse:separate;"><tr>'
                    . '<td width="62" valign="middle" style="padding:14px 0 14px 16px;"><div style="width:44px;height:54px;line-height:54px;border-radius:6px;background:#F9EEF0;color:#8D1D2C;font-weight:700;font-size:12px;text-align:center;' . $police . '">PDF</div></td>'
                    . '<td valign="middle" style="padding:14px 10px;' . $police . '"><div style="font-weight:700;font-size:15px;color:#232220;">' . $h($lib) . '</div>'
                    . ($sous !== '' ? '<div style="font-size:13px;color:#8A847C;margin-top:2px;">' . $h($sous) . '</div>' : '') . '</td>'
                    . '<td valign="middle" align="right" style="padding:14px 16px 14px 0;"><a href="' . $h($url) . '" style="display:inline-block;background:#F2F2F7;color:#1D1D1F;text-decoration:none;font-weight:600;font-size:13px;padding:9px 13px;border-radius:8px;white-space:nowrap;' . $police . '">' . $h(nl_fixe('doc_ouvrir', $lang)) . '</a></td>'
                    . '</tr></table>';
                $txt[] = $lib . ($sous !== '' ? ' — ' . $sous : '') . ' : ' . $url;
                break;
            case 'interet':
                $q = $b['question'] !== '' ? $V($T($b['question'])) : nl_fixe('interet_q', $lang);
                $so = $b['sous'] !== '' ? $V($T($b['sous'])) : nl_fixe('interet_sous', $lang);
                $bt = $b['bouton'] !== '' ? $V($T($b['bouton'])) : nl_fixe('interet_bouton', $lang);
                $email = trim((string) ($dest['email'] ?? ''));
                $edId = (int) ($ed['id'] ?? 0);
                // Aperçu (pas encore d'édition enregistrée) : le lien ne mène nulle part.
                $url = $edId > 0 && $email !== '' ? nl_url_interet($email, $edId, (string) $b['id'], $lang) : '#';
                $html .= '<div style="margin:6px 0 18px;padding:20px 22px;background:#FBF4F5;border:1px solid #EBCACA;border-radius:14px;text-align:center;' . $police . '">'
                    . '<div style="font-weight:700;font-size:17px;color:#232220;margin-bottom:6px;">' . $h($q) . '</div>'
                    . ($so !== '' ? '<div style="font-size:14px;color:#5C5950;margin-bottom:6px;">' . $h($so) . '</div>' : '')
                    . mail_bouton($h($url), $h($bt)) . '</div>';
                $txt[] = $q . ($so !== '' ? "\n" . $so : '') . "\n" . $bt . ' : ' . $url;
                break;
            case 'separateur':
                $html .= '<hr style="border:0;border-top:1px solid #ECE6DD;margin:22px 0;">';
                $txt[] = '—';
                break;
        }
        $parBloc[$b['id']] = substr($html, $avant);
    }
    $email = trim((string) ($dest['email'] ?? ''));
    $stop = $email !== '' ? nl_url_stop($email, $lang) : '#';
    $html .= '<p style="margin:26px 0 0;padding-top:12px;border-top:1px solid #ECE6DD;font-size:12px;line-height:1.5;color:#8A847C;">'
        . $h(nl_fixe(!empty($dest['agence']) ? 'pourquoi_agence' : 'pourquoi', $lang)) . ' <a href="' . $h($stop) . '" style="color:#8A847C;">' . $h(nl_fixe('stop', $lang)) . '</a></p>';
    $txt[] = nl_fixe(!empty($dest['agence']) ? 'pourquoi_agence' : 'pourquoi', $lang) . "\n" . nl_fixe('stop', $lang) . ' : ' . $stop;
    $layout = trim((string) setting('mail_layout')) !== '' ? (string) setting('mail_layout') : default_mail_layout();
    return [
        'objet' => $V($T((string) ($ed['objet'] ?? ''))),
        'html' => apply_mail_layout(mail_layout_lang($layout, $lang), $html),
        'texte' => implode("\n\n", $txt),
        'chiffresAbsents' => $absents,
        'parBloc' => $parBloc,
    ];
}

/** Page de désinscription (lien du pied de chaque newsletter). */
function nl_page_stop(string $lang, bool $ok): void
{
    $lang = tr_lang($lang);
    header('Content-Type: text/html; charset=utf-8');
    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>L\'Atelier By</title></head>'
        . '<body style="margin:0;background:#F4EFE8;font-family:-apple-system,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#232220;">'
        . '<div style="max-width:480px;margin:12vh auto;background:#fff;border-radius:14px;border-top:4px solid #8D1D2C;padding:28px 30px;">'
        . '<div style="font-weight:700;font-size:20px;margin-bottom:10px;">' . $h($ok ? nl_fixe('stop_titre', $lang) : 'L\'Atelier By') . '</div>'
        . '<div style="font-size:15px;line-height:1.6;">' . $h(nl_fixe($ok ? 'stop_ok' : 'stop_ko', $lang)) . '</div></div></body></html>';
    exit;
}

/** Une adresse effacée (RGPD) disparaît aussi des listes d'envoi des éditions. */
function nl_effacer_adresse(PDO $pdo, string $email): int
{
    $email = strtolower(trim($email));
    if ($email === '') return 0;
    $n = 0;
    try {
        $st = $pdo->prepare('SELECT id, destinataires FROM crm_nl_editions WHERE destinataires LIKE ?');
        $st->execute(['%' . str_replace(['%', '_'], ['\%', '\_'], $email) . '%']);
        foreach ($st->fetchAll() as $r) {
            $l = json_decode((string) $r['destinataires'], true);
            if (!is_array($l)) continue;
            $l2 = array_values(array_filter($l, static fn($a) => strtolower((string) $a) !== $email));
            if (count($l2) === count($l)) continue;
            $pdo->prepare('UPDATE crm_nl_editions SET destinataires = ? WHERE id = ?')->execute([json_encode($l2), (int) $r['id']]);
            $n++;
        }
    } catch (Throwable $e) { /* table absente : rien à effacer */ }
    // Ses clics « Je suis intéressé(e) » partent aussi.
    try { $pdo->prepare('DELETE FROM crm_nl_interets WHERE email = ?')->execute([$email]); } catch (Throwable $e) { /* table absente */ }
    return $n;
}

/* ------------------------------------------- « Je suis intéressé(e) » */

/**
 * L'édition, le bloc « intéressé » et la fiche visés par un lien signé ; null
 * si le lien n'est pas valable (jeton, édition ou bloc introuvable).
 */
function nl_interet_lire(PDO $pdo, string $email, int $edId, string $blocId, string $jeton): ?array
{
    $email = strtolower(trim($email));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $edId <= 0 || $blocId === '') return null;
    if (!hash_equals(nl_jeton_interet($email, $edId, $blocId), $jeton)) return null;
    $st = $pdo->prepare('SELECT * FROM crm_nl_editions WHERE id = ?');
    $st->execute([$edId]);
    $ed = $st->fetch();
    if (!$ed) return null;
    $bloc = null;
    foreach (nl_blocs_propres($ed['blocs']) as $b) if ($b['type'] === 'interet' && $b['id'] === $blocId) $bloc = $b;
    if (!$bloc) return null;
    $f = $pdo->prepare('SELECT * FROM crm_candidates WHERE email = ? ORDER BY closed ASC, last_activity_at DESC LIMIT 1');
    $f->execute([$email]);
    $opp = null;
    $ctx = nl_contexte_propre($ed['contexte'] ?? null);
    $oppId = $bloc['oppId'] ?: (int) ($ctx['oppId'] ?? 0);
    if ($oppId > 0) {
        try {
            $o = $pdo->prepare('SELECT id, city, spot, archived, assigned_candidate_id FROM crm_cd_opportunities WHERE id = ?');
            $o->execute([$oppId]);
            $opp = $o->fetch() ?: null;
        } catch (Throwable $e) { /* pas d'emplacements : on n'en pose pas */ }
    }
    $d = $pdo->prepare('SELECT at FROM crm_nl_interets WHERE email = ? AND edition_id = ? AND bloc_id = ?');
    $d->execute([$email, $edId, $blocId]);
    return ['email' => $email, 'edition' => $ed, 'bloc' => $bloc, 'fiche' => $f->fetch() ?: null, 'opp' => $opp, 'deja' => (string) ($d->fetchColumn() ?: '')];
}

/** « Formule 2 · Tubize » : ce qui l'intéresse, tel que le CRM l'affiche. */
function nl_interet_motif(array $x): string
{
    $p = [];
    if ($x['bloc']['formule'] > 0) $p[] = 'Formule ' . $x['bloc']['formule'];
    if ($x['opp']) $p[] = trim((string) $x['opp']['city']);
    else {
        $ctx = nl_contexte_propre($x['edition']['contexte'] ?? null);
        if (!empty($ctx['ville']) || !empty($ctx['lieu'])) $p[] = (string) ($ctx['ville'] ?? lieu_ville((string) $ctx['lieu']));
    }
    return $p ? implode(' · ', $p) : 'Newsletter « ' . mb_substr((string) $x['edition']['titre'], 0, 120) . ' »';
}

/**
 * Le candidat a confirmé : sa fiche revient en « Nouveau » (reactive_at), la
 * formule et l'emplacement du bloc s'y posent, un dossier arrêté est rouvert
 * (selon les cases du bloc), une note rejoint son fil et l'équipe est
 * prévenue. Sous le verrou de write_state : un onglet resté ouvert reçoit 409
 * au lieu d'écraser la réactivation. Une seule fois par adresse et par bloc.
 *
 * @return string 'ok' · 'deja' · 'sans_fiche'
 */
function nl_interet_appliquer(PDO $pdo, array $x): string
{
    if ($x['deja'] !== '') return 'deja';
    $b = $x['bloc']; $ed = $x['edition']; $c = $x['fiche'];
    try {
        $pdo->prepare('INSERT INTO crm_nl_interets (email, edition_id, bloc_id, cand_name) VALUES (?,?,?,?)')
            ->execute([$x['email'], (int) $ed['id'], $b['id'], $c ? (string) $c['name'] : null]);
    } catch (Throwable $e) { return 'deja'; }   // double clic simultané : la clé unique tranche
    if (!$c) { audit_log('nl_interet_sans_fiche', 'newsletter', (string) $ed['titre'], []); return 'sans_fiche'; }
    $motif = mb_substr(nl_interet_motif($x), 0, 190);
    $nom = (string) $c['name'];
    $lignes = ['A cliqué « ' . ($b['bouton'] !== '' ? $b['bouton'] : nl_fixe('interet_bouton', 'fr')) . ' » dans la newsletter « ' . $ed['titre'] . ' », puis confirmé.'];
    $set = ['last_activity_at = NOW()']; $val = [];
    if ($b['nouveau']) { $set[] = 'reactive_at = NOW()'; $set[] = 'reactive_motif = ?'; $val[] = $motif; $lignes[] = 'Remis en « Nouveau » : à appeler.'; }
    if ($b['formule'] > 0 && (int) ($c['formule'] ?? 0) !== $b['formule']) {
        $set[] = 'formule = ?'; $val[] = $b['formule'];
        $lignes[] = 'Formule ' . $b['formule'] . ' posée sur la fiche (avant : ' . ((int) ($c['formule'] ?? 0) > 0 ? 'formule ' . (int) $c['formule'] : 'aucune') . ').';
    }
    $o = $x['opp'];
    if ($o && (int) ($c['opp_id'] ?? 0) !== (int) $o['id']) {
        // Un emplacement attribué à un autre ou archivé ne se pose pas : c'est dit.
        if ((int) ($o['archived'] ?? 0) === 1 || ((int) ($o['assigned_candidate_id'] ?? 0) > 0 && (int) $o['assigned_candidate_id'] !== (int) $c['id'])) {
            $lignes[] = 'Emplacement « ' . trim((string) $o['city']) . ' » non posé : il est archivé ou attribué.';
        } else {
            $zone = trim(trim((string) $o['city']) . ' — ' . trim((string) ($o['spot'] ?? '')), ' —');
            $set[] = 'opp_id = ?'; $val[] = (int) $o['id'];
            $set[] = 'zone = ?'; $val[] = $zone;
            $lignes[] = 'Emplacement : ' . $zone . ' (avant : ' . (trim((string) ($c['zone'] ?? '')) !== '' ? $c['zone'] : 'aucun') . ').';
        }
    }
    $rouvert = false;
    if ((int) $c['closed'] === 1) {
        if ($b['rouvrir']) {
            $set[] = "closed = 0, auto_archived = 0, closure_reason = NULL, closure_note = '', closed_date = '', closed_by = '', stage_idx = COALESCE(closed_stage_idx, stage_idx)";
            $lignes[] = 'Dossier rouvert — il était arrêté' . (trim((string) ($c['closed_date'] ?? '')) !== '' ? ' le ' . $c['closed_date'] : '')
                . (trim((string) ($c['closure_reason'] ?? '')) !== '' ? ' (« ' . $c['closure_reason'] . ' »)' : '') . '.';
            $rouvert = true;
        } else {
            $lignes[] = 'Dossier arrêté, laissé arrêté (case « Rouvrir » décochée).';
        }
    }
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ? FOR UPDATE');
        $lock->execute(['state_rev']);
        $pdo->prepare('UPDATE crm_candidates SET ' . implode(', ', $set) . ' WHERE id = ?')->execute([...$val, (int) $c['id']]);
        $pdo->exec("INSERT INTO crm_settings (skey, svalue) VALUES ('state_rev', '1') ON DUPLICATE KEY UPDATE svalue = CAST(svalue AS UNSIGNED) + 1");
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pdo->prepare('DELETE FROM crm_nl_interets WHERE email = ? AND edition_id = ? AND bloc_id = ?')->execute([$x['email'], (int) $ed['id'], $b['id']]);
        throw $e;
    }
    try {
        $pdo->prepare("INSERT INTO crm_messages (prospect, direction, channel, subject, body, status, tags, created_by) VALUES (?, 'sortant', 'note', ?, ?, 'envoye', 'Newsletter,Intéressé', 'Candidat')")
            ->execute([$nom, '🙋 Intéressé(e) — ' . $motif, implode("\n", $lignes)]);
    } catch (Throwable $e) { error_log('nl interet note : ' . $e->getMessage()); }
    audit_log('nl_interet', 'candidate', $nom, ['edition' => (int) $ed['id'], 'motif' => $motif, 'rouvert' => $rouvert]);
    if ($b['equipe'] && smtp_configured()) {
        $url = rtrim((string) setting('crm_public_url'), '/');
        $etapes = $pdo->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN);
        $i = max(0, min((int) $c['stage_idx'], max(0, count($etapes) - 1)));
        $titre = "🙋 $nom est intéressé(e) — $motif";
        $corps = implode("\n", $lignes) . "\n\nÉtape " . ($i + 1) . '/' . count($etapes) . ' · ' . ($etapes[$i] ?? '')
            . ($url !== '' ? "\n\n👉 Ouvrir sa fiche : $url/#candidat=" . rawurlencode($x['email']) : '');
        foreach (array_filter(array_map('trim', explode(',', (string) (setting('lead_mail_to') ?: 'franchise@atelierby.be'))), fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL)) as $dest) {
            $err = null;
            if (!smtp_send($dest, "[CRM] $titre", $corps, $err, [], mail_html_for($corps))) error_log("nl interet e-mail $dest : $err");
        }
    }
    return 'ok';
}

/**
 * Pages publiques du bouton : confirmation (formulaire POST : un antivirus de
 * messagerie qui ouvre le lien ne réactive personne), merci, annulé, invalide.
 */
function nl_page_interet(string $etat, string $lang, ?array $x = null): void
{
    $lang = tr_lang($lang);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $prenom = '';
    if ($x && $x['fiche']) $prenom = trim((string) ($x['fiche']['first_name'] ?? '')) ?: (preg_split('/\s+/', trim((string) $x['fiche']['name']))[0] ?? '');
    $avecPrenom = static fn(string $k) => $prenom !== '' ? str_replace('{prenom}', $prenom, nl_fixe($k, $lang)) : nl_fixe($k . '0', $lang);
    $logo = nl_base_publique() . '/img/logo.png';
    $chips = '';
    if ($x) {
        if ($x['bloc']['formule'] > 0) $chips .= '<span style="display:inline-block;font-size:12.5px;font-weight:600;padding:5px 10px;border-radius:6px;background:#E8F0F8;color:#2E5E8C;margin:0 6px 6px 0;">' . $h(nl_fixe('f' . $x['bloc']['formule'], $lang)) . '</span>';
        if ($x['opp']) $chips .= '<span style="display:inline-block;font-size:12.5px;font-weight:600;padding:5px 10px;border-radius:6px;background:#F9EEF0;color:#8D1D2C;margin:0 6px 6px 0;">📍 ' . $h(trim((string) $x['opp']['city'])) . '</span>';
    }
    $corps = '';
    if ($etat === 'confirmer' && $x) {
        $q = $x['bloc']['question'] !== '' ? tr_text(db(), $x['bloc']['question'], $lang, false) : '';
        $corps = '<div style="font-size:21px;font-weight:700;letter-spacing:-.01em;margin:0 0 10px;">' . $h($avecPrenom('int_bonjour')) . '</div>'
            . ($chips !== '' ? '<div style="margin:0 0 10px;">' . $chips . '</div>' : '')
            . ($q !== '' ? '<div style="font-size:15px;font-weight:600;margin:0 0 6px;">' . $h($q) . '</div>' : '')
            . '<p style="margin:0 0 18px;color:#5A5A5F;font-size:15px;line-height:1.55;">' . $h(nl_fixe('int_texte', $lang)) . '</p>'
            . '<form method="post" action="" style="margin:0;">'
            . '<input type="hidden" name="e" value="' . $h($x['email']) . '"><input type="hidden" name="ed" value="' . (int) $x['edition']['id'] . '">'
            . '<input type="hidden" name="b" value="' . $h($x['bloc']['id']) . '"><input type="hidden" name="t" value="' . $h((string) ($_GET['t'] ?? '')) . '"><input type="hidden" name="l" value="' . $lang . '">'
            . '<button type="submit" style="display:block;width:100%;background:#8D1D2C;color:#fff;border:0;border-radius:10px;padding:15px;font-size:16px;font-weight:600;cursor:pointer;font-family:inherit;">' . $h(nl_fixe('int_oui', $lang)) . '</button></form>'
            . '<a href="?' . $h(http_build_query(['e' => $x['email'], 'ed' => (int) $x['edition']['id'], 'b' => $x['bloc']['id'], 't' => (string) ($_GET['t'] ?? ''), 'l' => $lang, 'non' => 1]))
            . '" style="display:block;text-align:center;color:#86868B;font-size:13px;margin-top:14px;">' . $h(nl_fixe('int_non', $lang)) . '</a>';
    } elseif ($etat === 'merci') {
        $corps = '<div style="width:48px;height:48px;line-height:48px;border-radius:50%;background:#E7F2EA;color:#1A6629;text-align:center;font-size:24px;margin:0 0 14px;">✓</div>'
            . '<div style="font-size:21px;font-weight:700;margin:0 0 8px;">' . $h($avecPrenom('int_merci')) . '</div>'
            . ($chips !== '' ? '<div style="margin:0 0 8px;">' . $chips . '</div>' : '')
            . '<p style="margin:0;color:#5A5A5F;font-size:15px;line-height:1.55;">' . $h(nl_fixe('int_note', $lang)) . '</p>';
    } elseif ($etat === 'annule') {
        $corps = '<p style="margin:0;font-size:15px;line-height:1.55;">' . $h(nl_fixe('int_annule', $lang)) . '</p>';
    } else {
        $corps = '<p style="margin:0;font-size:15px;line-height:1.55;">' . $h(nl_fixe('int_ko', $lang)) . '</p>';
    }
    echo '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>L\'Atelier By</title></head>'
        . '<body style="margin:0;background:#F5F5F7;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#1D1D1F;-webkit-font-smoothing:antialiased;">'
        . '<div style="max-width:460px;margin:9vh auto;padding:0 16px;"><div style="background:#fff;border:1px solid #E5E5EA;border-radius:16px;padding:28px 28px 26px;">'
        . '<img src="' . $h($logo) . '" alt="L\'Atelier By" style="display:block;width:140px;height:auto;margin:0 0 20px;">'
        . $corps . '</div></div></body></html>';
    exit;
}
