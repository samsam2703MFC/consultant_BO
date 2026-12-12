<?php
declare(strict_types=1);

namespace SuiviFranchise;

/* Suivi franchisé (12/12/2026) : recopié TEL QUEL de atelier-espace-candidat/app/crm/api/lib/countdown.php dans l'espace de noms
 * SuiviFranchise (fonctions du CRM redéfinies par socle.php) ; seules différences : les tables renommées (for_…), et
 * les lectures du CRM remplacées par le dossier du suivi (for_sf_dossiers, for_sf_etapes, for_fmt_designations,
 * for_sf_fil) ou l'API du CRM (sf_crm) — chacune marquée d'un commentaire. */

require_once __DIR__ . '/socle.php';
require_once __DIR__ . '/qui.php';

/*
 * Countdown d'ouverture (client, oct. 2026 : « une fois que le contrat est signé,
 * générer un countdown — une app mobile PWA — avec édition dans le CRM
 * Développement, tous les points et l'agenda, type frise historique verticale ;
 * PWA au design de la marque : fond crème, minimaliste Apple, touche ruby » ;
 * décisions : les DEUX cochent (franchisé dans l'app, équipe dans le CRM),
 * notifications J-7 / J-1 + e-mail à l'équipe quand un point passe en retard,
 * les 52 points de Sombreffe = un MODÈLE modifiable avec annexes, créé à la
 * validation de l'étape « Signature », date d'ouverture saisie par l'équipe,
 * accès SPÉCIFIQUE — l'espace candidat n'existe plus).
 *
 * Tables for_cdn_* (cdn_schema) : modele (les points de départ, dates en J- de
 * l'ouverture), projets (un par candidat signé), points (copiés du modèle à la
 * création, puis propres au projet), pieces (annexes EN BASE d'un point du
 * modèle ou d'un projet), acces (les appareils connectés : session ouverte par
 * le PIN, jeton haché), pin_essais (essais de PIN, limités), push (abonnements
 * Web Push de l'app), notifs (J-7 / J-1 / matin / retard déjà faits),
 * events (qui a coché quoi, quand).
 *
 * Accès de l'app (client, oct. 2026 : « le PWA est relié à un dossier, accès
 * via PIN only ») : une seule adresse (<crm>/app/), un code PIN à 6 chiffres
 * PAR DOSSIER (for_cdn_projets.pin, unique) — ni compte, ni mot de passe, ni
 * lien personnel. Le PIN ouvre une session sur l'appareil (jeton gardé, cookie
 * cdn_app + en-tête X-App-Token) ; un nouveau PIN déconnecte tous les
 * appareils du dossier. Essais limités : 5 erreurs par adresse IP en 15 min,
 * 10 erreurs en tout par heure ou 50 par jour (puis plus aucun essai, l'équipe
 * prévenue une fois) — sessions déjà ouvertes non touchées.
 *
 * Routes du CRM (session) : /countdown*. Routes de l'app : /app/*.
 */

const CDN_LIGNES = ['A' => 'Aménagement', 'D' => 'Administration', 'F' => 'Formations', 'C' => 'Communication'];
const CDN_TYPES = ['T', 'R', 'J'];
const CDN_RESP = ['franchise', 'atelier', 'ensemble'];
/** 'na' = pas nécessaire pour CE dossier (assistant « Créer l'application ») : hors de l'app, des rappels et des retards. */
const CDN_STATUTS = ['todo', 'doing', 'done', 'na'];
const CDN_MAX_PIECE = 8 * 1024 * 1024;

/** Les 52 points du fichier « COUNTDOWN SOMBREFFE » (Pierre Boseret, févr. 2025) :
 *  [n°, intitulé, ligne, type, J- de l'ouverture (null = à dater), responsable,
 *  note, J- des occurrences (réunion de chantier chaque samedi), détail]. */
const CDN_MODELE_SOMBREFFE = [
    [1, 'Confirmation chambre froide', 'A', 'T', -61, 'franchise', '', null],
    [2, 'Travaux d\'électricité', 'A', 'T', -59, 'franchise', '', null],
    [3, 'Peintures et carrelage', 'A', 'T', -54, 'franchise', '', null],
    [4, 'Installation chambre froide', 'A', 'T', -51, 'franchise', '', null],
    [5, 'Livraison du mobilier de cuisine', 'A', 'T', -46, 'franchise', '', null],
    [6, 'Installation mobilier de cuisine', 'A', 'T', -44, 'franchise', '', null],
    [7, 'Installation panneaux solaires', 'A', 'T', -39, 'franchise', '', null],
    [8, 'Visite des pompiers', 'A', 'R', -37, 'franchise', '', null],
    [9, 'Installation de l\'enseigne', 'A', 'T', -31, 'franchise', '', null],
    [10, 'Commande et livraison des bowflags', 'A', 'T', -29, 'atelier', '', null],
    [11, 'Livraison et installation de la caisse', 'A', 'T', -25, 'atelier', '', null],
    [12, 'Achat et livraison tiroir-caisse', 'A', 'T', -25, 'franchise', '', null],
    [13, 'Nominettes pour comptoir', 'A', 'T', -23, 'atelier', '', null],
    [14, 'Installation de l\'éclairage magasin', 'A', 'T', -36, 'franchise', '', null],
    [15, 'Livraison des étagères de stockage sec', 'A', 'T', -40, 'franchise', '', null],
    [16, 'Commande terminal de paiement', 'A', 'T', -47, 'franchise', '', null],
    [17, 'Contrat chèques-repas (Monizze…)', 'D', 'T', -22, 'franchise', '', null],
    [18, 'Organisation du dépôt cash avec Belfius local', 'D', 'T', -11, 'franchise', '', null],
    [19, 'Branchement installation sono', 'A', 'T', -19, 'franchise', '', null],
    [20, 'Achat petit matériel de cuisine', 'A', 'T', -17, 'franchise', '', null],
    [21, 'Achat / commande installation produits d\'entretien', 'A', 'T', -18, 'franchise', '', null],
    [22, 'Achat matériel d\'entretien', 'A', 'T', -18, 'franchise', '', null],
    [23, 'Contrat laveur de vitres', 'D', 'T', null, 'franchise', 'Voir avec le voisin', null],
    [24, 'Achat ou contrat extincteurs / couverture feu', 'D', 'T', -38, 'franchise', '', null],
    [25, 'Achat papier cuisine / papier WC', 'A', 'T', -11, 'franchise', '', null],
    [26, 'Installation machine à café', 'A', 'T', -16, 'franchise', '', null],
    [27, 'Achat / livraison disposables', 'A', 'T', -10, 'franchise', '', null],
    [28, 'Installation terminal de paiement', 'A', 'T', -22, 'franchise', '', null],
    [29, 'Commande des uniformes', 'D', 'T', -33, 'atelier', '', null],
    [30, 'Séances de recrutement des collaborateurs', 'F', 'R', -52, 'ensemble', '', null],
    [31, 'Formation Harmonie : cuissons et test live', 'F', 'R', -11, 'atelier', '', null],
    [32, 'Formation du collaborateur FT', 'F', 'R', -10, 'atelier', '', null],
    [33, 'Formation du collaborateur 2 PT', 'F', 'R', -9, 'atelier', '', null],
    [34, 'Formation étudiants', 'F', 'R', -7, 'atelier', '', null],
    [35, 'Nettoyage final', 'A', 'T', -2, 'franchise', '', null],
    [36, 'Achat boîte à outils de base', 'A', 'T', -43, 'franchise', '', null],
    [37, 'Contrat UNISONO', 'D', 'T', -45, 'franchise', '', null],
    [38, 'Contrats de travail', 'D', 'T', -26, 'franchise', '', null],
    [39, 'Établissement et affichage du règlement de travail', 'D', 'T', -19, 'franchise', '', null],
    [40, 'Démarches AFSCA', 'D', 'T', -53, 'franchise', 'S\'inscrire sur afsca.be · document bleu en vitrine', null, ['desc' => 'S\'inscrire auprès de l\'AFSCA via le formulaire de demande d\'agrément, puis afficher le document bleu en vitrine.', 'liens' => [['Demande d\'agrément AFSCA', 'https://www.afsca.be/professionnels/agrements/demande/']], 'sous' => [['S\'inscrire auprès de l\'AFSCA', ''], ['Afficher le document bleu en vitrine', '']]]],
    [41, 'Établissement d\'une farde visite AFSCA', 'D', 'T', -12, 'ensemble', '', null],
    [42, 'Activation du système d\'alarme', 'A', 'T', -8, 'franchise', '', null],
    [43, 'Création numéro ONSS', 'D', 'T', -30, 'franchise', 'Secrétariat social · ONSS · NACE · règlement', null, ['desc' => 'Auprès de votre secrétariat social : voici la liste des secrétariats sociaux agréés, vous pouvez choisir celui que vous voulez.', 'liens' => [['Secrétariats sociaux agréés', 'https://socialsecurity.belgium.be/fr/liens-belges#sec'], ['Liantis', 'https://www.liantis.be/fr']], 'sous' => [['Contrat avec un secrétariat social (libre)', 'Par exemple Liantis · Bierges@liantis.be · 010 49 50 70'], ['Créer le numéro ONSS', 'Le service en boutique est assuré sous la commission paritaire Horeca 302.'], ['Encoder les codes NACE pour l\'ONSS', ''], ['Écrire le règlement de travail', '']]]],
    [44, 'Contrat de lutte contre les nuisibles', 'D', 'T', -16, 'franchise', '', null],
    [45, 'Contrat déchets', 'D', 'T', null, 'franchise', 'Voir avec le voisin ?', null],
    [46, 'Journées service test', 'F', 'R', -4, 'ensemble', '', null],
    [47, 'Essai de tous les appareils', 'A', 'T', -15, 'ensemble', '', null],
    [48, 'Réunion de chantier', 'A', 'R', -56, 'ensemble', 'Chaque samedi', [-56, -49, -42, -35, -28]],
    [49, 'Ouverture', 'C', 'J', 0, 'ensemble', '', null],
    [50, 'Organisation publicité d\'ouverture', 'C', 'T', -15, 'ensemble', '', null],
    [51, 'Réception d\'ouverture', 'C', 'R', 0, 'ensemble', '', null],
    [52, 'Rencontre presse', 'C', 'R', -1, 'ensemble', '', null],
];

function cdn_schema(): void
{
    static $fait = false;
    if ($fait) return;
    sf_exiger_migration();   // jamais une table for_* tant que son ancien nom est une vraie table (migration 008)
    $fait = true;
    $v = setting('cdn_schema_v');
    if ($v === '4') return;
    if ($v === '3') { cdn_schema_v4(); return; }
    if ($v === '2') { cdn_schema_v3(); cdn_schema_v4(); return; }
    $pdo = db();
    $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    $pdo->exec("CREATE TABLE IF NOT EXISTS for_cdn_modele (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, position INT NOT NULL DEFAULT 0, n INT NOT NULL DEFAULT 0,
        ligne CHAR(1) NOT NULL DEFAULT 'A', titre VARCHAR(190) NOT NULL, type CHAR(1) NOT NULL DEFAULT 'T',
        j_avant INT NULL, rec_j TEXT NULL, resp VARCHAR(12) NOT NULL DEFAULT 'franchise',
        note VARCHAR(255) NOT NULL DEFAULT '', description TEXT NULL, sous TEXT NULL, liens TEXT NULL,
        maj_le DATETIME NULL, maj_par VARCHAR(120) NULL) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS for_cdn_projets (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190) NOT NULL, opp_id INT NULL,
        nom VARCHAR(190) NOT NULL, ouverture DATE NULL, consultant VARCHAR(160) NULL,
        archive TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by VARCHAR(160) NULL, pin CHAR(6) NULL, pin_le DATETIME NULL,
        UNIQUE KEY u_prospect (prospect), UNIQUE KEY u_pin (pin)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS for_cdn_points (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, projet_id INT UNSIGNED NOT NULL, position INT NOT NULL DEFAULT 0,
        n INT NOT NULL DEFAULT 0, ligne CHAR(1) NOT NULL DEFAULT 'A', titre VARCHAR(190) NOT NULL DEFAULT '',
        type CHAR(1) NOT NULL DEFAULT 'T', date DATE NULL, date_manuelle TINYINT(1) NOT NULL DEFAULT 0,
        j_avant INT NULL, rec_j TEXT NULL, resp VARCHAR(12) NOT NULL DEFAULT 'franchise',
        statut VARCHAR(8) NOT NULL DEFAULT 'todo', fait_le DATETIME NULL, fait_par VARCHAR(160) NULL,
        note VARCHAR(255) NOT NULL DEFAULT '', description TEXT NULL, sous TEXT NULL, liens TEXT NULL,
        modele_id INT UNSIGNED NULL, KEY k_projet (projet_id)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS for_cdn_pieces (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, cible VARCHAR(8) NOT NULL, cible_id INT UNSIGNED NOT NULL,
        nom VARCHAR(190) NOT NULL, mime VARCHAR(100) NOT NULL, taille INT NOT NULL DEFAULT 0, data LONGBLOB NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, created_by VARCHAR(160) NULL,
        KEY k_cible (cible, cible_id)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS for_cdn_acces (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, projet_id INT UNSIGNED NOT NULL, appareil VARCHAR(190) NULL,
        token_hash CHAR(64) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_seen DATETIME NULL, revoque TINYINT(1) NOT NULL DEFAULT 0,
        UNIQUE KEY u_token (token_hash), KEY k_projet (projet_id)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS for_cdn_pin_essais (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ip_hash CHAR(64) NOT NULL, ok TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY k_ip (ip_hash, created_at), KEY k_at (created_at)) $t");
    // Base d'essai d'avant le PIN (version 1, jamais en ligne) : colonnes ajoutées.
    foreach (["ALTER TABLE for_cdn_projets ADD COLUMN pin CHAR(6) NULL", "ALTER TABLE for_cdn_projets ADD COLUMN pin_le DATETIME NULL",
              "ALTER TABLE for_cdn_projets ADD UNIQUE KEY u_pin (pin)", "ALTER TABLE for_cdn_acces ADD COLUMN appareil VARCHAR(190) NULL"] as $sql) {
        try { $pdo->exec($sql); } catch (\Throwable $e) { /* déjà là */ }
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS for_cdn_push (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, projet_id INT UNSIGNED NOT NULL, endpoint TEXT NOT NULL,
        endpoint_hash CHAR(64) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY u_ep (endpoint_hash), KEY k_projet (projet_id)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS for_cdn_notifs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, projet_id INT UNSIGNED NOT NULL, point_id INT UNSIGNED NOT NULL,
        kind VARCHAR(10) NOT NULL, jour DATE NOT NULL, texte VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY u_notif (point_id, kind, jour), KEY k_projet (projet_id)) $t");
    $pdo->exec("CREATE TABLE IF NOT EXISTS for_cdn_events (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, projet_id INT UNSIGNED NOT NULL, point_id INT UNSIGNED NULL,
        qui VARCHAR(160) NOT NULL DEFAULT '', quoi VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY k_projet (projet_id)) $t");
    foreach ($pdo->query('SELECT id FROM for_cdn_projets WHERE pin IS NULL')->fetchAll(\PDO::FETCH_COLUMN) as $pid) cdn_pin_neuf((int) $pid);
    setting_put('cdn_schema_v', '2');
    cdn_schema_v3();
    cdn_schema_v4();
}

/** v3 (assistant « Créer l'application », 6 nov. 2026) : langue de l'app et contact affiché, posés sur le dossier. */
function cdn_schema_v3(): void
{
    $pdo = db();
    foreach (["ALTER TABLE for_cdn_projets ADD COLUMN lang CHAR(2) NULL", "ALTER TABLE for_cdn_projets ADD COLUMN contact_email VARCHAR(190) NULL",
              "ALTER TABLE for_cdn_projets ADD COLUMN contact_tel VARCHAR(40) NULL"] as $sql) {
        try { $pdo->exec($sql); } catch (\Throwable $e) { /* déjà là */ }
    }
    setting_put('cdn_schema_v', '3');
}

/** v4 (6 nov. 2026) : le consultant qui s'occupe d'un point (« L'Atelier By » ou « Ensemble ») ; vide = le consultant du dossier. */
function cdn_schema_v4(): void
{
    try { db()->exec("ALTER TABLE for_cdn_points ADD COLUMN resp_nom VARCHAR(160) NULL"); } catch (\Throwable $e) { /* déjà là */ }
    setting_put('cdn_schema_v', '4');
}

/** « L'Atelier By · Pierre » : le responsable d'un point, avec son consultant quand il est nommé. */
function cdn_resp_libelle(array $p): string
{
    $l = ['franchise' => 'Franchisé', 'atelier' => "L'Atelier By", 'ensemble' => 'Ensemble'][$p['resp']] ?? '';
    $n = trim((string) ($p['resp_nom'] ?? $p['respNom'] ?? ''));
    return $n !== '' && $p['resp'] !== 'franchise' ? $l . ' · ' . $n : $l;
}

/** Un PIN libre, proposé par l'assistant avant la création (réservé seulement à la création : pris entre-temps = un autre). */
function cdn_pin_libre(): string
{
    $st = db()->prepare('SELECT COUNT(*) FROM for_cdn_projets WHERE pin = ?');
    for ($i = 0; $i < 40; $i++) {
        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        if (preg_match('/^(\d)\1{5}$/', $pin) || str_contains('0123456789', $pin) || str_contains('9876543210', $pin)) continue;
        $st->execute([$pin]);
        if (!(int) $st->fetchColumn()) return $pin;
    }
    throw new \RuntimeException('PIN : aucun code libre');
}

/** Le modèle de départ : posé UNE fois (drapeau), jamais par-dessus des points déjà là. */
function cdn_modele_semer(): void
{
    cdn_schema();
    if (setting('cdn_modele_2026_10') === '1') { cdn_bail_2026_10(); cdn_societe_2026_12(); return; }
    $pdo = db();
    if ((int) $pdo->query('SELECT COUNT(*) FROM for_cdn_modele')->fetchColumn() === 0) {
        $ins = $pdo->prepare('INSERT INTO for_cdn_modele (position, n, ligne, titre, type, j_avant, rec_j, resp, note, description, sous, liens, maj_le, maj_par) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW(),?)');
        foreach (CDN_MODELE_SOMBREFFE as $i => $p) {
            $d = $p[8] ?? [];
            $ins->execute([$i, $p[0], $p[2], $p[1], $p[3], $p[4], $p[7] !== null ? json_encode($p[7]) : null, $p[5], $p[6],
                $d['desc'] ?? null,
                isset($d['sous']) ? json_encode(array_map(fn ($s) => ['t' => $s[0], 'info' => $s[1]], $d['sous']), JSON_UNESCAPED_UNICODE) : null,
                isset($d['liens']) ? json_encode(array_map(fn ($l) => ['l' => $l[0], 'u' => $l[1]], $d['liens']), JSON_UNESCAPED_UNICODE) : null,
                'Fichier Sombreffe']);
        }
    }
    setting_put('cdn_modele_2026_10', '1');
    cdn_bail_2026_10();
    cdn_societe_2026_12();
}

/**
 * Bail commercial (client, oct. 2026 : « rajouter vérifier le socio-économique —
 * le mettre aussi dans le countdown, concernant le bail commercial avec le
 * propriétaire des lieux ») : deux points ajoutés UNE fois au modèle et aux
 * countdowns ouverts (cdn_bail_2026_10). Chaque entrée : [n°, intitulé, ligne,
 * type, J-, responsable, note, sous-tâches [t, info]] ; textes en [fr, nl, en]
 * (NL / EN fournis, origine « ia » : à relire). Le cadre de bail v4 (PDF) est
 * joint au point du bail du modèle : il se voit sur chaque countdown.
 */
/** DIP v50 (24 nov. 2026) : la préemption sur l'immeuble est demandée au bailleur, plus exigée. */
const CDN_PREEMPTION_V50 = ['Droit de préemption sur l’immeuble, demandé au bailleur (pas exigé)', 'Demandé lorsque c’est possible. En cas de vente à un tiers, priorité d’achat au franchiseur : 60 jours pour acquérir aux mêmes conditions. La cession du bail au franchiseur reste obligatoire.'];
const CDN_POINTS_BAIL_2026_10 = [
    [53, ['Bail commercial avec le propriétaire des lieux', 'Handelshuurovereenkomst met de eigenaar van het pand', 'Commercial lease with the property owner'], 'D', 'T', -120, 'ensemble',
        ['Conforme au cadre de bail · joint au contrat de franchise', 'Conform het huurkader · gevoegd bij de franchiseovereenkomst', 'In line with the lease framework · attached to the franchise agreement'],
        ['Tout bail d’un point de vente L’Atelier By respecte le cadre de bail commercial (annexe 10 du DIP) et est validé par le franchiseur avant sa signature. Les clauses ci-dessous sont écrites dans le bail et signées par le propriétaire des lieux : un engagement du seul franchisé ne suffit pas. Le bail signé est joint au contrat de franchise.',
         'Elke huurovereenkomst van een L’Atelier By-verkooppunt volgt het kader voor de handelshuur (bijlage 10 van het PID) en wordt vóór ondertekening door de franchisegever goedgekeurd. De onderstaande clausules staan in de huurovereenkomst en worden door de eigenaar van het pand ondertekend: een verbintenis van alleen de franchisenemer volstaat niet. De ondertekende huurovereenkomst wordt bij de franchiseovereenkomst gevoegd.',
         'Every lease for a L’Atelier By store follows the commercial lease framework (appendix 10 of the DIP) and is approved by the franchisor before signing. The clauses below are written into the lease and signed by the property owner: a commitment from the franchisee alone is not enough. The signed lease is attached to the franchise agreement.'],
        [
            [['Projet de bail contrôlé clause par clause', 'Ontwerp van huurovereenkomst clausule per clausule nagekeken', 'Draft lease checked clause by clause'],
             ['Cadre de bail commercial joint à ce point (annexe 10 du DIP).', 'Kader voor de handelshuur bij dit punt gevoegd (bijlage 10 van het PID).', 'Commercial lease framework attached to this item (appendix 10 of the DIP).']],
            [['Caractère accessoire : lié au contrat de franchise et subordonné à celui-ci', 'Bijkomstig karakter: verbonden met en ondergeschikt aan de franchiseovereenkomst', 'Ancillary nature: linked to and subordinate to the franchise agreement'], null],
            [['Substitution et cession libre au franchiseur ou à une société désignée', 'Indeplaatsstelling en vrije overdracht aan de franchisegever of een aangewezen vennootschap', 'Substitution and free assignment to the franchisor or a designated company'],
             ['Reprise gratuite du bail, sans indemnité ni droit d’entrée, pour garantir la continuité de l’exploitation.', 'Kosteloze overname van de huurovereenkomst, zonder vergoeding of instapgeld, om de continuïteit van de uitbating te verzekeren.', 'Free takeover of the lease, with no compensation or entry fee, to ensure continuity of operations.']],
            [['Sous-location autorisée d’avance', 'Onderverhuring vooraf toegestaan', 'Subletting authorised in advance'],
             ['Au franchiseur, à une société désignée ou à un franchisé du réseau.', 'Aan de franchisegever, een aangewezen vennootschap of een franchisenemer van het netwerk.', 'To the franchisor, a designated company or a franchisee of the network.']],
            [[CDN_PREEMPTION_V50[0], 'Voorkooprecht op het gebouw, aan de verhuurder gevraagd (niet vereist)', 'Right of pre-emption on the building, requested from the landlord (not required)'],
             [CDN_PREEMPTION_V50[1], 'Waar mogelijk gevraagd. Bij verkoop aan een derde heeft de franchisegever voorrang: 60 dagen om tegen dezelfde voorwaarden te kopen. De overdracht van de huurovereenkomst aan de franchisegever blijft verplicht.', 'Requested where possible. If sold to a third party, the franchisor has priority: 60 days to buy on the same terms. Assigning the lease to the franchisor remains mandatory.']],
            [['Clause suspensive de financement', 'Opschortende voorwaarde van financiering', 'Financing condition precedent'],
             ['Crédits d’investissement non obtenus dans les 90 jours (deux refus bancaires écrits) : bail nul, loyers dus jusqu’à la rupture payés.', 'Investeringskredieten niet verkregen binnen 90 dagen (twee schriftelijke weigeringen van de bank): huurovereenkomst nietig, de huur tot de beëindiging wordt betaald.', 'Investment loans not obtained within 90 days (two written bank refusals): lease void, rent due until termination is paid.']],
            [['Permis socio-économique : fin sans indemnité si un permis est refusé', 'Sociaal-economische vergunning: einde zonder vergoeding als een vergunning wordt geweigerd', 'Socio-economic permit: termination without compensation if a permit is refused'],
             ['Implantation commerciale, urbanisme, environnement : non obtenu dans les 6 mois.', 'Handelsvestiging, stedenbouw, milieu: niet verkregen binnen 6 maanden.', 'Retail establishment, planning, environment: not obtained within 6 months.']],
            [['Fin du bail : dépose de l’enseigne et des éléments de marque', 'Einde van de huur: verwijdering van het uithangbord en de merkelementen', 'End of lease: removal of the sign and brand elements'], null],
            [['Bail validé par le franchiseur avant signature', 'Huurovereenkomst vóór ondertekening goedgekeurd door de franchisegever', 'Lease approved by the franchisor before signing'], null],
            [['Bail signé et joint au contrat de franchise', 'Huurovereenkomst ondertekend en bij de franchiseovereenkomst gevoegd', 'Lease signed and attached to the franchise agreement'], null],
            [['Bail enregistré, copie remise au franchiseur', 'Huurovereenkomst geregistreerd, kopie aan de franchisegever bezorgd', 'Lease registered, copy given to the franchisor'],
             ['Enregistrement au SPF Finances dans le délai légal.', 'Registratie bij de FOD Financiën binnen de wettelijke termijn.', 'Registration with the FPS Finance within the legal deadline.']],
            [['État des lieux d’entrée avant les travaux', 'Plaatsbeschrijving bij intrek vóór de werken', 'Check-in inventory before the works'],
             ['Établi contradictoirement, photos à l’appui.', 'Tegensprekelijk opgesteld, met foto’s.', 'Drawn up jointly, with photos.']],
        ]],
    [54, ['Permis socio-économique, urbanisme et environnement', 'Sociaal-economische vergunning, stedenbouw en milieu', 'Socio-economic permit, planning and environment'], 'D', 'T', -90, 'franchise',
        ['À vérifier auprès de la commune avant de signer le bail', 'Na te gaan bij de gemeente vóór de ondertekening van de huurovereenkomst', 'To check with the municipality before signing the lease'],
        ['Avant de signer le bail, vérifier auprès de la commune que le local peut accueillir le point de vente ; ensuite, obtenir les permis requis dans le délai prévu par le bail (6 mois par défaut). Si un permis est refusé ou n’est pas obtenu dans ce délai, le bail prend fin sans indemnité.',
         'Ga vóór de ondertekening van de huurovereenkomst bij de gemeente na of het pand het verkooppunt kan huisvesten; vraag daarna de vereiste vergunningen aan binnen de termijn van de huurovereenkomst (standaard 6 maanden). Wordt een vergunning geweigerd of niet binnen die termijn verkregen, dan eindigt de huurovereenkomst zonder vergoeding.',
         'Before signing the lease, check with the municipality that the premises can host the store; then obtain the required permits within the period set in the lease (6 months by default). If a permit is refused or not obtained within that period, the lease ends without compensation.'],
        [
            [['Permis socio-économique : requis ou non ?', 'Sociaal-economische vergunning: vereist of niet?', 'Socio-economic permit: required or not?'],
             ['En règle générale au-delà de 400 m² de surface commerciale nette, ou dans un ensemble commercial. Wallonie : permis d’implantation commerciale · Bruxelles : permis socio-économique · Flandre : omgevingsvergunning voor kleinhandelsactiviteiten.',
              'In de regel boven 400 m² netto handelsoppervlakte, of in een handelsgeheel. Wallonië: vergunning voor handelsvestiging · Brussel: sociaal-economische vergunning · Vlaanderen: omgevingsvergunning voor kleinhandelsactiviteiten.',
              'As a rule above 400 m² of net retail floor area, or within a retail complex. Wallonia: retail establishment permit · Brussels: socio-economic permit · Flanders: omgevingsvergunning voor kleinhandelsactiviteiten.']],
            [['Urbanisme : affectation commerciale du bien', 'Stedenbouw: handelsbestemming van het pand', 'Planning: commercial use of the premises'],
             ['Permis pour le changement d’affectation, la façade, l’enseigne, l’extraction.', 'Vergunning voor de bestemmingswijziging, de gevel, het uithangbord, de afzuiging.', 'Permit for change of use, shopfront, sign, extraction.']],
            [['Environnement : déclaration ou permis selon les installations', 'Milieu: melding of vergunning volgens de installaties', 'Environment: declaration or permit depending on the equipment'],
             ['Fours, froid, extraction.', 'Ovens, koeling, afzuiging.', 'Ovens, refrigeration, extraction.']],
            [['Réponses de la commune transmises au franchiseur avec le projet de bail', 'Antwoorden van de gemeente samen met het ontwerp van huurovereenkomst aan de franchisegever bezorgd', 'Municipality’s answers sent to the franchisor with the draft lease'], null],
            [['Demandes de permis déposées', 'Vergunningsaanvragen ingediend', 'Permit applications filed'], null],
            [['Permis obtenus dans le délai du bail', 'Vergunningen verkregen binnen de termijn van de huurovereenkomst', 'Permits obtained within the lease deadline'],
             ['Sinon, la clause du bail permet d’y mettre fin sans indemnité.', 'Zo niet, dan laat de clausule in de huurovereenkomst toe ze zonder vergoeding te beëindigen.', 'Otherwise, the lease clause allows it to be ended without compensation.']],
            [['Copie des permis remise au franchiseur', 'Kopie van de vergunningen aan de franchisegever bezorgd', 'Copy of the permits given to the franchisor'], null],
        ]],
];
const CDN_CADRE_BAIL_PDF = 'Cadre de bail commercial L’Atelier By v4.pdf';

function cdn_bail_2026_10(): void
{
    if (setting('cdn_bail_2026_10') !== null) return;
    $pdo = db();
    $bilan = ['modele' => [], 'projets' => 0, 'pdf' => false, 'traductions' => 0];
    try {
        $pdo->beginTransaction();
        $min = (int) ($pdo->query('SELECT COALESCE(MIN(position), 0) FROM for_cdn_modele')->fetchColumn());
        $cherche = $pdo->prepare('SELECT id FROM for_cdn_modele WHERE titre = ? LIMIT 1');
        $ins = $pdo->prepare('INSERT INTO for_cdn_modele (position, n, ligne, titre, type, j_avant, rec_j, resp, note, description, sous, liens, maj_le, maj_par) VALUES (?,?,?,?,?,?,NULL,?,?,?,?,NULL,NOW(),?)');
        $nouveaux = [];
        foreach (CDN_POINTS_BAIL_2026_10 as $i => [$n, $titre, $ligne, $type, $j, $resp, $note, $desc, $sous]) {
            $cherche->execute([$titre[0]]);
            if ($cherche->fetchColumn()) { $bilan['modele'][$titre[0]] = 'déjà là'; continue; }
            $pos = $min - count(CDN_POINTS_BAIL_2026_10) + $i;   // en tête de l'Administration, dans cet ordre
            $ins->execute([$pos, $n, $ligne, $titre[0], $type, $j, $resp, $note[0], $desc[0],
                json_encode(array_map(fn ($s) => ['t' => $s[0][0], 'info' => $s[1][0] ?? ''], $sous), JSON_UNESCAPED_UNICODE), 'Cadre de bail v4']);
            $nouveaux[] = ['id' => (int) $pdo->lastInsertId(), 'pos' => $i];
            $bilan['modele'][$titre[0]] = 'ajouté';
        }
        // Le cadre de bail v4 sur le point du bail du modèle (il se voit sur chaque countdown).
        $pdf = __DIR__ . '/cadre-bail-v4.pdf';
        if ($nouveaux && $nouveaux[0]['pos'] === 0 && is_file($pdf) && ($data = (string) file_get_contents($pdf)) !== '' && str_starts_with($data, '%PDF-')) {
            $pdo->prepare("INSERT INTO for_cdn_pieces (cible, cible_id, nom, mime, taille, data, created_by) VALUES ('modele', ?, ?, 'application/pdf', ?, ?, 'Cadre de bail v4')")
                ->execute([$nouveaux[0]['id'], CDN_CADRE_BAIL_PDF, strlen($data), $data]);
            $bilan['pdf'] = true;
        }
        // Les countdowns ouverts reçoivent les points nouveaux, datés d'après leur ouverture.
        if ($nouveaux) {
            $modele = $pdo->prepare('SELECT * FROM for_cdn_modele WHERE id = ?');
            $insP = $pdo->prepare('INSERT INTO for_cdn_points (projet_id, position, n, ligne, titre, type, date, j_avant, rec_j, resp, note, description, sous, liens, modele_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach ($pdo->query('SELECT id, ouverture FROM for_cdn_projets WHERE archive = 0')->fetchAll() as $pr) {
                $pid = (int) $pr['id'];
                $q = $pdo->prepare('SELECT COALESCE(MIN(position), 0) FROM for_cdn_points WHERE projet_id = ?');
                $q->execute([$pid]);
                $minP = (int) $q->fetchColumn();
                foreach ($nouveaux as $nv) {
                    $modele->execute([$nv['id']]);
                    $m = $modele->fetch();
                    [$d] = cdn_dater($pr['ouverture'] ?: null, (int) $m['j_avant'], null, (string) $m['type']);
                    $insP->execute([$pid, $minP - count(CDN_POINTS_BAIL_2026_10) + $nv['pos'], (int) $m['n'], $m['ligne'], $m['titre'], $m['type'], $d,
                        (int) $m['j_avant'], null, $m['resp'], $m['note'], $m['description'], $m['sous'], null, $nv['id']]);
                    // Déjà passé à l'ajout : affiché « en retard » à cocher, mais pas d'e-mail « en retard » à l'équipe.
                    if ($d && $d < cdn_auj()) $pdo->prepare("INSERT IGNORE INTO for_cdn_notifs (projet_id, point_id, kind, jour, texte) VALUES (?,?,'retard',?,?)")
                        ->execute([$pid, (int) $pdo->lastInsertId(), $d, 'Ajouté après coup · ' . mb_substr((string) $m['titre'], 0, 200)]);
                }
                cdn_evt($pid, null, 'Cadre de bail v4', 'Points « Bail commercial » et « Permis socio-économique » ajoutés depuis le modèle');
                $bilan['projets']++;
            }
        }
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('cdn_bail_2026_10: ' . $e->getMessage());
        return;   // retenté au passage suivant
    }
    // Néerlandais et anglais fournis (jamais par-dessus une traduction existante).
    if (function_exists(__NAMESPACE__ . '\\tr_lookup')) {
        foreach (CDN_POINTS_BAIL_2026_10 as [, $titre, , , , , $note, $desc, $sous]) {
            $textes = [$titre, $note, $desc];
            foreach ($sous as $s) { $textes[] = $s[0]; if ($s[1]) $textes[] = $s[1]; }
            foreach ($textes as [$fr, $nl, $en]) {
                foreach (['nl' => $nl, 'en' => $en] as $l => $txt) {
                    if (tr_lookup($pdo, $fr, $l)) continue;
                    tr_store($pdo, $fr, $l, $txt, 'ia', 'traduction fournie (oct. 2026)');
                    $bilan['traductions']++;
                }
            }
        }
    }
    setting_put('cdn_bail_2026_10', date('c'));
    setting_put('cdn_bail_2026_10_bilan', json_encode($bilan, JSON_UNESCAPED_UNICODE));
}

/**
 * Création de la société (client, 3 déc. 2026 : son document « Étapes création société L'Atelier By »,
 * annexe 19 du DIP) : huit points de l'Administration, avant la formation initiale (J-60), ajoutés UNE fois
 * au modèle et aux countdowns ouverts (cdn_societe_2026_12). Même forme que CDN_POINTS_BAIL_2026_10 ;
 * NL / EN fournis (origine « ia », à relire).
 */
const CDN_POINTS_SOCIETE_2026_12 = [
    [55, ['Choisir l’expert-comptable et signer sa lettre de mission', 'De accountant kiezen en zijn opdrachtbrief ondertekenen', 'Choose the accountant and sign the engagement letter'], 'D', 'T', -150, 'franchise',
        ['Annexe 19 du DIP · ce que la lettre de mission doit couvrir', 'Bijlage 19 van het PID · wat de opdrachtbrief moet bevatten', 'Appendix 19 of the DIP · what the engagement letter must cover'],
        ['Membre de l’ITAA, il accompagne la création de la société puis la tenue des comptes. Sa lettre de mission est signée avant le début de la mission ; une copie est remise au franchiseur avant la formation initiale.',
         'Als lid van het ITAA begeleidt hij de oprichting van de vennootschap en daarna de boekhouding. Zijn opdrachtbrief wordt vóór de start van de opdracht ondertekend; een kopie wordt vóór de initiële opleiding aan de franchisegever bezorgd.',
         'A member of the ITAA, the accountant supports the company’s formation and then its bookkeeping. The engagement letter is signed before the assignment starts; a copy is given to the franchisor before the initial training.'],
        [
            [['Aide à la constitution : plan financier, statuts, BCE, TVA, caisse d’assurances sociales', 'Hulp bij de oprichting: financieel plan, statuten, KBO, btw, sociaal verzekeringsfonds', 'Help with formation: financial plan, articles of association, CBE, VAT, social insurance fund'], null],
            [['Comptabilité selon le modèle de pratique comptable du réseau (annexe 16)', 'Boekhouding volgens het model van boekhoudpraktijk van het netwerk (bijlage 16)', 'Bookkeeping following the network’s accounting practice model (appendix 16)'], null],
            [['Transmission des informations au franchiseur (article 5.2.7 du contrat)', 'Overdracht van informatie aan de franchisegever (artikel 5.2.7 van de overeenkomst)', 'Information sent to the franchisor (article 5.2.7 of the agreement)'], null],
            [['TVA, impôt des sociétés, comptes annuels', 'Btw, vennootschapsbelasting, jaarrekening', 'VAT, corporate tax, annual accounts'], null],
            [['Honoraires, durée, préavis, personne de contact', 'Ereloon, duur, opzegtermijn, contactpersoon', 'Fees, term, notice period, contact person'], null],
        ]],
    [56, ['Plan financier établi avec l’expert-comptable', 'Financieel plan opgesteld met de accountant', 'Financial plan drawn up with the accountant'], 'D', 'T', -140, 'ensemble',
        ['Obligatoire pour constituer une SRL (article 5:4 du CSA), sur deux ans au moins', 'Verplicht om een BV op te richten (artikel 5:4 WVV), over minstens twee jaar', 'Required to form a private limited company (article 5:4 of the Companies Code), covering at least two years'],
        ['Le plan financier sert au notaire, à la banque et au franchiseur : il reprend l’investissement, le financement (apport, crédit, leasings) et le compte de résultat prévisionnel.',
         'Het financieel plan dient voor de notaris, de bank en de franchisegever: het bevat de investering, de financiering (inbreng, krediet, leasings) en de geraamde resultatenrekening.',
         'The financial plan is used by the notary, the bank and the franchisor: it covers the investment, the financing (own contribution, loan, leases) and the forecast income statement.'],
        []],
    [57, ['Offre de crédit de la banque', 'Kredietaanbod van de bank', 'Loan offer from the bank'], 'D', 'T', -130, 'franchise',
        ['Accord de principe, puis offre écrite', 'Principieel akkoord, daarna een schriftelijk aanbod', 'Agreement in principle, then a written offer'],
        ['La banque demande en général un apport personnel d’environ 20 % du crédit sollicité, selon les garanties de chacun et la décision de son comité de crédit.',
         'De bank vraagt doorgaans een eigen inbreng van ongeveer 20 % van het gevraagde krediet, naargelang van de waarborgen van elkeen en de beslissing van haar kredietcomité.',
         'The bank usually asks for an own contribution of about 20 % of the loan requested, depending on each person’s guarantees and its credit committee’s decision.'],
        [
            [['Plan financier présenté à la banque', 'Financieel plan aan de bank voorgelegd', 'Financial plan presented to the bank'], null],
            [['Offre de crédit écrite : montant, durée, taux, garanties', 'Schriftelijk kredietaanbod: bedrag, looptijd, rentevoet, waarborgen', 'Written loan offer: amount, term, rate, guarantees'], null],
            [['Délai compatible avec les conditions suspensives du contrat (article 2.1)', 'Termijn verenigbaar met de opschortende voorwaarden van de overeenkomst (artikel 2.1)', 'Timing compatible with the agreement’s conditions precedent (article 2.1)'], null],
        ]],
    [58, ['Statuts et acte de constitution chez le notaire', 'Statuten en oprichtingsakte bij de notaris', 'Articles of association and deed of incorporation at the notary'], 'D', 'T', -120, 'franchise',
        ['SRL conseillée · objet social de l’annexe 19 du DIP', 'BV aanbevolen · maatschappelijk doel van bijlage 19 van het PID', 'Private limited company recommended · corporate purpose from appendix 19 of the DIP'],
        ['Le notaire reçoit l’acte, le dépose au greffe et fait publier les statuts au Moniteur belge : le dépôt donne à la société son numéro d’entreprise.',
         'De notaris verlijdt de akte, legt ze neer ter griffie en laat de statuten in het Belgisch Staatsblad bekendmaken: de neerlegging geeft de vennootschap haar ondernemingsnummer.',
         'The notary executes the deed, files it with the court registry and has the articles published in the Belgian Official Gazette: the filing gives the company its enterprise number.'],
        [
            [['Projet de statuts relu avec l’expert-comptable', 'Ontwerp van statuten nagelezen met de accountant', 'Draft articles reviewed with the accountant'], null],
            [['État de frais du notaire reçu', 'Kostenstaat van de notaris ontvangen', 'Notary’s statement of costs received'], null],
            [['Capitaux propres de départ versés sur un compte spécial · attestation de la banque', 'Aanvangsvermogen gestort op een bijzondere rekening · attest van de bank', 'Initial equity paid into a special account · bank certificate'], null],
            [['Acte signé', 'Akte ondertekend', 'Deed signed'], null],
        ]],
    [59, ['Inscription à la BCE et activation de la TVA', 'Inschrijving in de KBO en activering van de btw', 'Registration with the CBE and VAT activation'], 'D', 'T', -105, 'franchise',
        ['Guichet d’entreprises · codes NACE 10.712 et 56.112', 'Ondernemingsloket · NACE-codes 10.712 en 56.112', 'Business counter · NACE codes 10.712 and 56.112'],
        ['Le guichet d’entreprises inscrit la société comme entreprise commerciale, avec l’adresse du point de vente et ses codes d’activité, et vérifie les compétences professionnelles exigées dans la Région.',
         'Het ondernemingsloket schrijft de vennootschap in als handelsonderneming, met het adres van het verkooppunt en haar activiteitscodes, en gaat de beroepsbekwaamheid na die in het Gewest vereist is.',
         'The business counter registers the company as a commercial enterprise, with the store’s address and its activity codes, and checks the professional skills required in the Region.'],
        [
            [['Inscription comme entreprise commerciale, unité d’établissement du point de vente', 'Inschrijving als handelsonderneming, vestigingseenheid van het verkooppunt', 'Registration as a commercial enterprise, establishment unit for the store'], null],
            [['Numéro de TVA activé', 'Btw-nummer geactiveerd', 'VAT number activated'], null],
            [['Extrait BCE de la société', 'KBO-uittreksel van de vennootschap', 'CBE extract for the company'], null],
        ]],
    [60, ['Affiliation à une caisse d’assurances sociales', 'Aansluiting bij een sociaal verzekeringsfonds', 'Joining a social insurance fund'], 'D', 'T', -100, 'franchise',
        ['Le gérant et la société, au plus tard au début de l’activité', 'De zaakvoerder en de vennootschap, uiterlijk bij de start van de activiteit', 'The manager and the company, at the latest when activity starts'],
        [null, null, null],
        [
            [['Affiliation du gérant (indépendant)', 'Aansluiting van de zaakvoerder (zelfstandige)', 'Manager joins (self-employed)'], null],
            [['Affiliation de la société (cotisation annuelle des sociétés)', 'Aansluiting van de vennootschap (jaarlijkse vennootschapsbijdrage)', 'Company joins (annual company contribution)'], null],
        ]],
    [61, ['Compte professionnel et déblocage des capitaux propres de départ', 'Professionele rekening en vrijmaking van het aanvangsvermogen', 'Business account and release of the initial equity'], 'D', 'T', -95, 'franchise',
        ['Avec l’extrait BCE de la société', 'Met het KBO-uittreksel van de vennootschap', 'With the company’s CBE extract'],
        [null, null, null],
        []],
    [62, ['Documents de la société remis au franchiseur', 'Documenten van de vennootschap aan de franchisegever bezorgd', 'Company documents given to the franchisor'], 'D', 'T', -65, 'ensemble',
        ['Avant la formation initiale · annexe 19 du DIP', 'Vóór de initiële opleiding · bijlage 19 van het PID', 'Before the initial training · appendix 19 of the DIP'],
        [null, null, null],
        [
            [['Lettre de mission de l’expert-comptable, signée', 'Ondertekende opdrachtbrief van de accountant', 'Signed engagement letter from the accountant'], null],
            [['Plan financier présenté à la banque', 'Financieel plan aan de bank voorgelegd', 'Financial plan presented to the bank'], null],
            [['Offre de crédit', 'Kredietaanbod', 'Loan offer'], null],
            [['Projet de statuts, puis acte de constitution', 'Ontwerp van statuten, daarna oprichtingsakte', 'Draft articles, then deed of incorporation'], null],
            [['Attestation de dépôt des capitaux propres de départ', 'Attest van storting van het aanvangsvermogen', 'Certificate of deposit of the initial equity'], null],
            [['Extrait BCE de la société constituée', 'KBO-uittreksel van de opgerichte vennootschap', 'CBE extract for the incorporated company'], null],
        ]],
];

function cdn_societe_2026_12(): void
{
    if (setting('cdn_societe_2026_12') !== null) return;
    $pdo = db();
    $L = CDN_POINTS_SOCIETE_2026_12;
    $bilan = ['modele' => [], 'projets' => 0, 'traductions' => 0];
    try {
        $pdo->beginTransaction();
        $min = (int) ($pdo->query('SELECT COALESCE(MIN(position), 0) FROM for_cdn_modele')->fetchColumn());
        $cherche = $pdo->prepare('SELECT id FROM for_cdn_modele WHERE titre = ? LIMIT 1');
        $ins = $pdo->prepare('INSERT INTO for_cdn_modele (position, n, ligne, titre, type, j_avant, rec_j, resp, note, description, sous, liens, maj_le, maj_par) VALUES (?,?,?,?,?,?,NULL,?,?,?,?,NULL,NOW(),?)');
        $nouveaux = [];
        foreach ($L as $i => [$n, $titre, $ligne, $type, $j, $resp, $note, $desc, $sous]) {
            $cherche->execute([$titre[0]]);
            if ($cherche->fetchColumn()) { $bilan['modele'][$titre[0]] = 'déjà là'; continue; }
            $ins->execute([$min - count($L) + $i, $n, $ligne, $titre[0], $type, $j, $resp, $note[0], $desc[0],
                $sous ? json_encode(array_map(fn ($s) => ['t' => $s[0][0], 'info' => $s[1][0] ?? ''], $sous), JSON_UNESCAPED_UNICODE) : null, 'Création de la société']);
            $nouveaux[] = ['id' => (int) $pdo->lastInsertId(), 'pos' => $i];
            $bilan['modele'][$titre[0]] = 'ajouté';
        }
        if ($nouveaux) {
            $modele = $pdo->prepare('SELECT * FROM for_cdn_modele WHERE id = ?');
            $insP = $pdo->prepare('INSERT INTO for_cdn_points (projet_id, position, n, ligne, titre, type, date, j_avant, rec_j, resp, note, description, sous, liens, modele_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach ($pdo->query('SELECT id, ouverture FROM for_cdn_projets WHERE archive = 0')->fetchAll() as $pr) {
                $pid = (int) $pr['id'];
                $q = $pdo->prepare('SELECT COALESCE(MIN(position), 0) FROM for_cdn_points WHERE projet_id = ?');
                $q->execute([$pid]);
                $minP = (int) $q->fetchColumn();
                foreach ($nouveaux as $nv) {
                    $modele->execute([$nv['id']]);
                    $m = $modele->fetch();
                    [$d] = cdn_dater($pr['ouverture'] ?: null, (int) $m['j_avant'], null, (string) $m['type']);
                    $insP->execute([$pid, $minP - count($L) + $nv['pos'], (int) $m['n'], $m['ligne'], $m['titre'], $m['type'], $d,
                        (int) $m['j_avant'], null, $m['resp'], $m['note'], $m['description'], $m['sous'], null, $nv['id']]);
                    // Déjà passé à l'ajout (dossier déjà avancé) : pas d'e-mail « en retard » à l'équipe.
                    if ($d && $d < cdn_auj()) $pdo->prepare("INSERT IGNORE INTO for_cdn_notifs (projet_id, point_id, kind, jour, texte) VALUES (?,?,'retard',?,?)")
                        ->execute([$pid, (int) $pdo->lastInsertId(), $d, 'Ajouté après coup · ' . mb_substr((string) $m['titre'], 0, 200)]);
                }
                cdn_evt($pid, null, 'Création de la société', 'Points « Création de la société » (annexe 19 du DIP) ajoutés depuis le modèle');
                $bilan['projets']++;
            }
        }
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('cdn_societe_2026_12: ' . $e->getMessage());
        return;   // retenté au passage suivant
    }
    if (function_exists(__NAMESPACE__ . '\\tr_lookup')) {
        foreach ($L as [, $titre, , , , , $note, $desc, $sous]) {
            $textes = [$titre, $note];
            if ($desc[0] !== null) $textes[] = $desc;
            foreach ($sous as $s) { $textes[] = $s[0]; if ($s[1]) $textes[] = $s[1]; }
            foreach ($textes as [$fr, $nl, $en]) {
                foreach (['nl' => $nl, 'en' => $en] as $l => $txt) {
                    if (tr_lookup($pdo, $fr, $l)) continue;
                    tr_store($pdo, $fr, $l, $txt, 'ia', 'traduction fournie (déc. 2026)');
                    $bilan['traductions']++;
                }
            }
        }
    }
    setting_put('cdn_societe_2026_12', date('c'));
    setting_put('cdn_societe_2026_12_bilan', json_encode($bilan, JSON_UNESCAPED_UNICODE));
}

function cdn_json(?string $s): array { $d = $s ? json_decode($s, true) : null; return is_array($d) ? $d : []; }
function cdn_auj(): string { return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Brussels')))->format('Y-m-d'); }
function cdn_plus(string $date, int $j): string { return (new \DateTimeImmutable($date))->modify(($j >= 0 ? '+' : '') . $j . ' days')->format('Y-m-d'); }
function cdn_date_ok($v): ?string { $s = trim((string) $v); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null; }

/** Sous-tâches et liens nettoyés (cochés gardés avec qui / quand). */
function cdn_sous_propre($v): array
{
    $out = [];
    foreach (is_array($v) ? array_slice($v, 0, 30) : [] as $s) {
        if (!is_array($s)) continue;
        $t = mb_substr(trim((string) ($s['t'] ?? '')), 0, 190);
        if ($t === '') continue;
        $x = ['t' => $t, 'info' => mb_substr(trim((string) ($s['info'] ?? '')), 0, 400)];
        if (!empty($s['ok'])) { $x['ok'] = true; $x['par'] = mb_substr((string) ($s['par'] ?? ''), 0, 160); $x['le'] = mb_substr((string) ($s['le'] ?? ''), 0, 19); }
        $out[] = $x;
    }
    return $out;
}
function cdn_liens_propres($v): array
{
    $out = [];
    foreach (is_array($v) ? array_slice($v, 0, 20) : [] as $l) {
        if (!is_array($l)) continue;
        $u = trim((string) ($l['u'] ?? ''));
        if (!preg_match('#^https?://#i', $u)) continue;
        $out[] = ['l' => mb_substr(trim((string) ($l['l'] ?? '')) ?: $u, 0, 160), 'u' => mb_substr($u, 0, 500)];
    }
    return $out;
}

function cdn_evt(int $projet, ?int $point, string $qui, string $quoi): void
{
    try { db()->prepare('INSERT INTO for_cdn_events (projet_id, point_id, qui, quoi) VALUES (?,?,?,?)')->execute([$projet, $point, mb_substr($qui, 0, 160), mb_substr($quoi, 0, 255)]); }
    catch (\Throwable $e) { /* le journal ne bloque rien */ }
}

/** Dates d'un point d'après l'ouverture (date non saisie à la main) : la sienne et celles de ses occurrences. */
function cdn_dater(?string $ouverture, ?int $j, ?string $recJ, string $type): array
{
    if ($type === 'J') return [$ouverture, null];
    $rec = null;
    if ($ouverture && $recJ) { $rec = array_map(fn ($x) => cdn_plus($ouverture, (int) $x), cdn_json($recJ)); sort($rec); }
    $date = $ouverture && $j !== null ? cdn_plus($ouverture, $j) : ($rec[0] ?? null);
    return [$date, $rec];
}

/** Le projet d'un candidat signé : créé depuis le modèle (idempotent). */
function cdn_projet_creer(string $prospect, string $par, array $o = []): array
{
    cdn_modele_semer();
    $prospect = trim($prospect);
    if ($prospect === '') return ['code' => 422, 'error' => 'prospect'];
    $pdo = db();
    $st = $pdo->prepare('SELECT id FROM for_cdn_projets WHERE prospect = ?');
    $st->execute([$prospect]);
    if ($id = (int) ($st->fetchColumn() ?: 0)) return ['ok' => true, 'id' => $id, 'deja' => true];
    // Suivi franchisé : le dossier (for_sf_dossiers) au lieu de la fiche et de l'emplacement du CRM.
    $c = $pdo->prepare('SELECT opp_id, ville AS zone FROM for_sf_dossiers WHERE nom = ? ORDER BY id DESC LIMIT 1');
    $c->execute([$prospect]);
    $cand = $c->fetch() ?: [];
    $opp = (int) ($o['oppId'] ?? 0) ?: ((int) ($cand['opp_id'] ?? 0) ?: null);
    $ville = '';
    if ($opp) { $vq = $pdo->prepare("SELECT ville FROM for_sf_dossiers WHERE opp_id = ? AND ville IS NOT NULL AND ville <> '' ORDER BY id DESC LIMIT 1"); $vq->execute([$opp]); $ville = trim((string) ($vq->fetchColumn() ?: '')); }
    if ($ville === '') $ville = trim(explode('—', (string) ($cand['zone'] ?? ''))[0]);
    $nom = trim((string) ($o['nom'] ?? '')) ?: "L'Atelier By" . ($ville !== '' ? ' ' . $ville : ' — ' . $prospect);
    // `sansRepli` (passage de relais) : un consultant vide reste vide — l'auteur ($par) n'est pas un consultant.
    $consultant = trim((string) ($o['consultant'] ?? '')) ?: (!empty($o['sansRepli']) ? '' : $par);
    $lang = in_array($o['lang'] ?? '', ['fr', 'nl', 'en'], true) ? (string) $o['lang'] : null;
    $cEmail = filter_var(trim((string) ($o['contactEmail'] ?? '')), FILTER_VALIDATE_EMAIL) ?: null;
    $cTel = mb_substr(trim((string) ($o['contactTel'] ?? '')), 0, 40) ?: null;
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO for_cdn_projets (prospect, opp_id, nom, consultant, created_by, lang, contact_email, contact_tel, ouverture) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$prospect, $opp, mb_substr($nom, 0, 190), $consultant !== '' ? mb_substr($consultant, 0, 160) : null, mb_substr($par, 0, 160), $lang, $cEmail, $cTel, cdn_date_ok($o['ouverture'] ?? null)]);
        $id = (int) $pdo->lastInsertId();
        // Le PIN montré par l'assistant, s'il est toujours libre ; sinon un autre.
        $pinVoulu = (string) ($o['pin'] ?? '');
        $pose = false;
        if (preg_match('/^\d{6}$/', $pinVoulu)) {
            try { $pdo->prepare('UPDATE for_cdn_projets SET pin = ?, pin_le = NOW() WHERE id = ?')->execute([$pinVoulu, $id]); $pose = true; }
            catch (\PDOException $e) { if ((string) $e->getCode() !== '23000') throw $e; }
        }
        if (!$pose) cdn_pin_neuf($id, false);
        $ins = $pdo->prepare('INSERT INTO for_cdn_points (projet_id, position, n, ligne, titre, type, date, j_avant, rec_j, resp, note, description, sous, liens, modele_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($pdo->query('SELECT * FROM for_cdn_modele ORDER BY position, id')->fetchAll() as $m) {
            $ins->execute([$id, (int) $m['position'], (int) $m['n'], $m['ligne'], $m['titre'], $m['type'], null,
                $m['j_avant'] === null ? null : (int) $m['j_avant'], $m['rec_j'], $m['resp'], $m['note'], $m['description'], $m['sous'], $m['liens'], (int) $m['id']]);
        }
        $pdo->commit();
    } catch (\Throwable $e) { $pdo->rollBack(); throw $e; }
    if (cdn_date_ok($o['ouverture'] ?? null)) cdn_recalculer($id);
    cdn_evt($id, null, $par, 'Countdown créé depuis le modèle');
    // Points de CE dossier déjà faits (✓, cochés avec leur note) ou pas nécessaires (✗, hors de son app), clé = id du modèle ;
    // et qui s'en occupe (r : franchise · atelier · ensemble ; c : le consultant, vide = celui du dossier).
    $faits = 0; $retires = 0;
    if (!empty($o['etats']) && is_array($o['etats'])) {
        $up = $pdo->prepare("UPDATE for_cdn_points SET statut = ?, note = IF(? = '', note, ?), fait_le = ?, fait_par = ? WHERE projet_id = ? AND modele_id = ?");
        $upR = $pdo->prepare('UPDATE for_cdn_points SET resp = ?, resp_nom = ? WHERE projet_id = ? AND modele_id = ?');
        foreach ($o['etats'] as $mid => $e) {
            if (!is_array($e) || !(int) $mid) continue;
            if (isset($e['r']) && in_array($e['r'], CDN_RESP, true)) {
                $c = $e['r'] === 'franchise' ? '' : mb_substr(trim((string) ($e['c'] ?? '')), 0, 160);
                $upR->execute([$e['r'], $c !== '' ? $c : null, $id, (int) $mid]);
            }
            $k = (string) ($e['e'] ?? '');
            if (!in_array($k, ['v', 'x'], true) || !(int) $mid) continue;
            $note = mb_substr(trim((string) ($e['n'] ?? '')), 0, 255);
            $up->execute([$k === 'v' ? 'done' : 'na', $note, $note, $k === 'v' ? date('Y-m-d H:i:s') : null, $k === 'v' ? mb_substr($par, 0, 160) : null, $id, (int) $mid]);
            if ($up->rowCount()) { if ($k === 'v') $faits++; else $retires++; }
        }
        if ($faits || $retires) cdn_evt($id, null, $par, 'Points du dossier : ' . $faits . ' déjà fait' . ($faits > 1 ? 's' : '') . ', ' . $retires . ' pas nécessaire' . ($retires > 1 ? 's' : ''));
    }
    audit_log('countdown_cree', 'countdown', $prospect, ['projet' => $id]);
    return ['ok' => true, 'id' => $id, 'faits' => $faits, 'retires' => $retires];
}

/** Date d'ouverture posée / changée : les points non datés à la main suivent. */
function cdn_recalculer(int $projet): void
{
    $pdo = db();
    $st = $pdo->prepare('SELECT ouverture FROM for_cdn_projets WHERE id = ?');
    $st->execute([$projet]);
    $ouv = $st->fetchColumn() ?: null;
    $up = $pdo->prepare('UPDATE for_cdn_points SET date = ? WHERE id = ?');
    $q = $pdo->prepare('SELECT id, j_avant, rec_j, type, date_manuelle FROM for_cdn_points WHERE projet_id = ?');
    $q->execute([$projet]);
    foreach ($q->fetchAll() as $p) {
        if ((int) $p['date_manuelle'] === 1 && $p['type'] !== 'J') continue;
        [$d] = cdn_dater($ouv ?: null, $p['j_avant'] === null ? null : (int) $p['j_avant'], $p['rec_j'], (string) $p['type']);
        $up->execute([$d, (int) $p['id']]);
    }
}

/** Un point tel que l'écran (CRM ou app) le lit. */
function cdn_point_out(array $p, ?string $ouverture): array
{
    [$auto, $rec] = cdn_dater($ouverture, $p['j_avant'] === null ? null : (int) $p['j_avant'], $p['rec_j'] ?? null, (string) $p['type']);
    $date = $p['type'] === 'J' ? $ouverture : ($p['date'] ?? null);
    if (!$date && !(int) ($p['date_manuelle'] ?? 0)) $date = $auto;
    return [
        'id' => (int) $p['id'], 'n' => (int) $p['n'], 'ligne' => (string) $p['ligne'], 'titre' => (string) $p['titre'],
        'type' => (string) $p['type'], 'date' => $date ?: null, 'manuelle' => (bool) (int) ($p['date_manuelle'] ?? 0),
        'jAvant' => $p['j_avant'] === null ? null : (int) $p['j_avant'], 'rec' => $p['rec_j'] && !(int) ($p['date_manuelle'] ?? 0) ? $rec : null,
        'resp' => (string) $p['resp'], 'respNom' => (string) ($p['resp_nom'] ?? ''), 'statut' => (string) ($p['statut'] ?? 'todo'), 'faitLe' => $p['fait_le'] ?? null, 'faitPar' => $p['fait_par'] ?? null,
        'note' => (string) $p['note'], 'description' => (string) ($p['description'] ?? ''), 'sous' => cdn_json($p['sous'] ?? null),
        'liens' => cdn_json($p['liens'] ?? null), 'modeleId' => isset($p['modele_id']) ? (int) $p['modele_id'] : null,
    ];
}

/** Annexes : celles du point et celles du point du modèle dont il vient. */
function cdn_pieces_de(array $points, bool $modele = false): array
{
    $par = [];
    if (!$points) return $par;
    $pdo = db();
    $ids = array_map(fn ($p) => (int) $p['id'], $points);
    $q = $pdo->query("SELECT id, cible, cible_id, nom, mime, taille, created_at FROM for_cdn_pieces WHERE cible = '" . ($modele ? 'modele' : 'point') . "' AND cible_id IN (" . implode(',', $ids ?: [0]) . ') ORDER BY id');
    foreach ($q->fetchAll() as $r) $par[(int) $r['cible_id']][] = ['id' => (int) $r['id'], 'nom' => (string) $r['nom'], 'mime' => (string) $r['mime'], 'taille' => (int) $r['taille'], 'le' => (string) $r['created_at'], 'modele' => $modele];
    if (!$modele) {
        $mids = array_values(array_filter(array_map(fn ($p) => (int) ($p['modele_id'] ?? 0), $points)));
        if ($mids) {
            $q = $pdo->query("SELECT id, cible_id, nom, mime, taille, created_at FROM for_cdn_pieces WHERE cible = 'modele' AND cible_id IN (" . implode(',', $mids) . ') ORDER BY id');
            $parModele = [];
            foreach ($q->fetchAll() as $r) $parModele[(int) $r['cible_id']][] = ['id' => (int) $r['id'], 'nom' => (string) $r['nom'], 'mime' => (string) $r['mime'], 'taille' => (int) $r['taille'], 'le' => (string) $r['created_at'], 'modele' => true];
            foreach ($points as $p) if (!empty($parModele[(int) ($p['modele_id'] ?? 0)])) $par[(int) $p['id']] = array_merge($parModele[(int) $p['modele_id']], $par[(int) $p['id']] ?? []);
        }
    }
    return $par;
}

function cdn_projet_out(int $id, bool $app = false): ?array
{
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM for_cdn_projets WHERE id = ?');
    $st->execute([$id]);
    $pr = $st->fetch();
    if (!$pr) return null;
    $ouv = $pr['ouverture'] ?: null;
    $q = $pdo->prepare('SELECT * FROM for_cdn_points WHERE projet_id = ? ORDER BY position, id');
    $q->execute([$id]);
    $rows = $q->fetchAll();
    // L'app du franchisé ne montre pas un point « pas nécessaire » pour son dossier.
    if ($app) $rows = array_values(array_filter($rows, fn ($r) => (string) $r['statut'] !== 'na'));
    $points = array_map(fn ($p) => cdn_point_out($p, $ouv), $rows);
    $out = [
        'projet' => ['id' => (int) $pr['id'], 'prospect' => (string) $pr['prospect'], 'oppId' => $pr['opp_id'] === null ? null : (int) $pr['opp_id'],
            'nom' => (string) $pr['nom'], 'ouverture' => $ouv, 'consultant' => (string) ($pr['consultant'] ?? ''), 'archive' => (bool) (int) $pr['archive'],
            'lang' => (string) ($pr['lang'] ?? ''), 'contactEmail' => (string) ($pr['contact_email'] ?? ''), 'contactTel' => (string) ($pr['contact_tel'] ?? '')],
        'points' => $points, 'pieces' => (object) cdn_pieces_de($rows), 'lignes' => CDN_LIGNES,
    ];
    if (!$app) {
        $out['pin'] = (string) ($pr['pin'] ?? '');
        $out['pinLe'] = $pr['pin_le'] ?: null;
        $out['appUrl'] = cdn_app_url();
        $out['lienDirect'] = cdn_lien_direct((string) ($pr['pin'] ?? ''));
        $a = $pdo->prepare('SELECT id, appareil, created_at, last_seen FROM for_cdn_acces WHERE projet_id = ? AND revoque = 0 ORDER BY COALESCE(last_seen, created_at) DESC LIMIT 20');
        $a->execute([$id]);
        $out['acces'] = array_map(fn ($r) => ['id' => (int) $r['id'], 'appareil' => (string) ($r['appareil'] ?? ''), 'le' => (string) $r['created_at'],
            'vu' => $r['last_seen'] ?: $r['created_at']], $a->fetchAll());
        $e = $pdo->prepare('SELECT point_id, qui, quoi, created_at FROM for_cdn_events WHERE projet_id = ? ORDER BY id DESC LIMIT 60');
        $e->execute([$id]);
        $out['events'] = array_map(fn ($r) => ['point' => $r['point_id'] === null ? null : (int) $r['point_id'], 'qui' => (string) $r['qui'], 'quoi' => (string) $r['quoi'], 'le' => (string) $r['created_at']], $e->fetchAll());
        $push = $pdo->prepare('SELECT COUNT(*) FROM for_cdn_push WHERE projet_id = ?');
        $push->execute([$id]);
        $out['push'] = (int) $push->fetchColumn();
        // Ce que l'envoi de l'accès écrira au franchisé (assistant franchisé), dans sa langue.
        $c = $pdo->prepare('SELECT nom AS name, email, telephone AS phone, lang FROM for_sf_dossiers WHERE nom = ? ORDER BY id DESC LIMIT 1');
        $c->execute([(string) $pr['prospect']]);
        $cand = $c->fetch() ?: [];
        $lang = cdn_lang_dossier($pr, $cand);
        $tx = cdn_textes($lang);
        $vars = cdn_vars_acces($pr, $cand, $out['pin']);
        $out['envoi'] = ['lang' => $lang, 'email' => (string) ($cand['email'] ?? ''), 'tel' => (string) ($cand['phone'] ?? ''),
            'objet' => strtr($tx['objet'], $vars), 'corps' => strtr($tx['corps'], $vars), 'sms' => strtr($tx['sms'], $vars)];
        $ev = $pdo->prepare("SELECT MAX(created_at) FROM for_cdn_events WHERE projet_id = ? AND point_id IS NULL AND quoi LIKE 'Accès de l''app envoyé par%' AND (? IS NULL OR created_at >= ?)");
        $ev->execute([$id, $pr['pin_le'] ?: null, $pr['pin_le'] ?: null]);
        $out['accesEnvoye'] = $ev->fetchColumn() ?: null;
    }
    return $out;
}

/** Liste des projets avec leurs chiffres (le CRM : liste et pastille du menu). */
function cdn_projets(): array
{
    cdn_modele_semer();
    $pdo = db();
    $auj = cdn_auj();
    $out = [];
    $retardTotal = 0;
    foreach ($pdo->query('SELECT * FROM for_cdn_projets ORDER BY archive, ouverture IS NULL, ouverture, id DESC')->fetchAll() as $pr) {
        $q = $pdo->prepare('SELECT * FROM for_cdn_points WHERE projet_id = ?');
        $q->execute([(int) $pr['id']]);
        $tot = 0; $faits = 0; $retard = 0; $adater = 0; $prochain = null; $sept = 0; $taches = [];
        $dans7 = cdn_plus($auj, 7); $dans14 = cdn_plus($auj, 14);
        foreach ($q->fetchAll() as $p) {
            if ((string) $p['statut'] === 'na') continue;
            $o = cdn_point_out($p, $pr['ouverture'] ?: null);
            $tot++;
            if ($o['statut'] === 'done') { $faits++; continue; }
            $dates = $o['rec'] ?: ($o['date'] ? [$o['date']] : []);
            if (!$dates) { $adater++; continue; }
            // Tâches à faire (vue Franchisés) : en retard, puis les 14 prochains jours.
            $t = ['id' => (int) $o['id'], 'titre' => $o['titre'], 'resp' => $o['resp'], 'type' => $o['type'], 'statut' => $o['statut']];
            if (max($dates) < $auj) { $retard++; $taches[] = $t + ['date' => max($dates), 'retard' => true]; continue; }
            $proch = min(array_filter($dates, fn ($d) => $d >= $auj) ?: [max($dates)]);
            if ($proch <= $dans7) $sept++;
            if ($proch <= $dans14) $taches[] = $t + ['date' => $proch, 'retard' => false];
            if ($prochain === null || $proch < $prochain['date']) $prochain = ['date' => $proch, 'titre' => $o['titre']];
        }
        usort($taches, fn ($a, $b) => [$a['retard'] ? 0 : 1, $a['date']] <=> [$b['retard'] ? 0 : 1, $b['date']]);
        if (!(int) $pr['archive']) $retardTotal += $retard;
        $a = $pdo->prepare('SELECT COUNT(*) FROM for_cdn_acces WHERE projet_id = ? AND revoque = 0');
        $a->execute([(int) $pr['id']]);
        $appareils = (int) $a->fetchColumn();
        // Accès envoyé : le dernier envoi parti (e-mail ou SMS) APRÈS le PIN en cours — un nouveau PIN le rend caduc.
        $e = $pdo->prepare("SELECT MAX(created_at) FROM for_cdn_events WHERE projet_id = ? AND point_id IS NULL AND quoi LIKE 'Accès de l''app envoyé par%' AND (? IS NULL OR created_at >= ?)");
        $e->execute([(int) $pr['id'], $pr['pin_le'] ?: null, $pr['pin_le'] ?: null]);
        $out[] = ['id' => (int) $pr['id'], 'prospect' => (string) $pr['prospect'], 'oppId' => $pr['opp_id'] === null ? null : (int) $pr['opp_id'],
            'nom' => (string) $pr['nom'], 'ouverture' => $pr['ouverture'] ?: null, 'archive' => (bool) (int) $pr['archive'],
            'total' => $tot, 'faits' => $faits, 'retard' => $retard, 'adater' => $adater, 'prochain' => $prochain, 'acces' => $appareils > 0,
            'appareils' => $appareils, 'accesEnvoye' => $e->fetchColumn() ?: null, 'creeLe' => (string) $pr['created_at'],
            'sept' => $sept, 'taches' => array_slice($taches, 0, 30)];
    }
    $nm = (int) $pdo->query('SELECT COUNT(*) FROM for_cdn_modele')->fetchColumn();
    return ['projets' => $out, 'modele' => $nm, 'retard' => $retardTotal, 'lignes' => CDN_LIGNES];
}

/** Modifier un point (CRM ou app). $champs : ce que l'auteur a le droit de toucher. */
function cdn_point_maj(int $id, array $b, string $par, bool $app = false): array
{
    $pdo = db();
    $st = $pdo->prepare('SELECT p.*, pr.ouverture FROM for_cdn_points p JOIN for_cdn_projets pr ON pr.id = p.projet_id WHERE p.id = ?');
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) return ['code' => 404, 'error' => 'introuvable'];
    $sets = []; $vals = []; $journal = [];
    $champ = static function (string $col, $v) use (&$sets, &$vals) { $sets[] = "$col = ?"; $vals[] = $v; };
    if (!$app) {
        if (array_key_exists('titre', $b)) $champ('titre', mb_substr(trim((string) $b['titre']), 0, 190));
        if (array_key_exists('ligne', $b) && isset(CDN_LIGNES[$b['ligne']])) $champ('ligne', $b['ligne']);
        if (array_key_exists('type', $b) && in_array($b['type'], CDN_TYPES, true)) $champ('type', $b['type']);
        if (array_key_exists('resp', $b) && in_array($b['resp'], CDN_RESP, true)) {
            $champ('resp', $b['resp']);
            if ($b['resp'] === 'franchise') $champ('resp_nom', null);
        }
        if (array_key_exists('respNom', $b) && ($b['resp'] ?? $p['resp']) !== 'franchise') {
            $n = mb_substr(trim((string) $b['respNom']), 0, 160);
            $champ('resp_nom', $n !== '' ? $n : null);
            if ($n !== (string) ($p['resp_nom'] ?? '')) $journal[] = ($n !== '' ? 'a confié à ' . $n . ' « ' : 'a rendu au consultant du dossier « ') . $p['titre'] . ' »';
        }
        if (array_key_exists('note', $b)) $champ('note', mb_substr(trim((string) $b['note']), 0, 255));
        if (array_key_exists('description', $b)) $champ('description', mb_substr(trim((string) $b['description']), 0, 4000));
        if (array_key_exists('liens', $b)) $champ('liens', json_encode(cdn_liens_propres($b['liens']), JSON_UNESCAPED_UNICODE));
        if (array_key_exists('sous', $b)) $champ('sous', json_encode(cdn_sous_propre($b['sous']), JSON_UNESCAPED_UNICODE));
        if (array_key_exists('date', $b)) {
            $d = cdn_date_ok($b['date']);
            if ($d === null && trim((string) $b['date']) === '' && !empty($b['auto'])) { $champ('date', null); $champ('date_manuelle', 0); }
            else { $champ('date', $d); $champ('date_manuelle', 1); }
        }
    }
    if (array_key_exists('statut', $b) && in_array($b['statut'], CDN_STATUTS, true) && $b['statut'] !== $p['statut']) {
        $champ('statut', $b['statut']);
        if ($b['statut'] === 'done') { $champ('fait_le', date('Y-m-d H:i:s')); $champ('fait_par', mb_substr($par, 0, 160)); $journal[] = 'a marqué fait « ' . $p['titre'] . ' »'; }
        elseif ($b['statut'] === 'na') { $champ('fait_le', null); $champ('fait_par', null); $journal[] = 'a retiré du dossier (pas nécessaire) « ' . $p['titre'] . ' »'; }
        else { $champ('fait_le', null); $champ('fait_par', null); $journal[] = ($p['statut'] === 'done' ? 'a rouvert « ' : ($p['statut'] === 'na' ? 'a remis dans le dossier « ' : 'a passé en cours « ')) . $p['titre'] . ' »'; }
    }
    if (array_key_exists('sousI', $b)) {
        $sous = cdn_json($p['sous']);
        $i = (int) $b['sousI'];
        if (isset($sous[$i])) {
            $ok = !empty($b['ok']);
            $sous[$i]['ok'] = $ok;
            if ($ok) { $sous[$i]['par'] = $par; $sous[$i]['le'] = date('Y-m-d H:i:s'); } else unset($sous[$i]['par'], $sous[$i]['le']);
            $champ('sous', json_encode($sous, JSON_UNESCAPED_UNICODE));
            $journal[] = ($ok ? 'a coché « ' : 'a décoché « ') . $sous[$i]['t'] . ' » (' . $p['titre'] . ')';
        }
    }
    if (!$sets) return ['ok' => true];
    $vals[] = $id;
    $pdo->prepare('UPDATE for_cdn_points SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
    if (array_key_exists('type', $b) || (array_key_exists('date', $b) && !empty($b['auto']))) cdn_recalculer((int) $p['projet_id']);
    foreach ($journal as $j) cdn_evt((int) $p['projet_id'], $id, $par, $j);
    return ['ok' => true];
}

/** Pièce jointe déposée (multipart « fichier ») : PDF, images, documents Office, 8 Mo. */
function cdn_piece_deposer(string $cible, int $cibleId, string $par): array
{
    if (!in_array($cible, ['modele', 'point'], true) || $cibleId <= 0) return ['code' => 422, 'error' => 'cible'];
    $f = $_FILES['fichier'] ?? null;
    if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) return ['code' => 422, 'error' => 'fichier', 'message' => 'Fichier manquant ou trop lourd.'];
    if ((int) $f['size'] > CDN_MAX_PIECE) return ['code' => 413, 'error' => 'taille', 'message' => '8 Mo au plus.'];
    $data = (string) file_get_contents((string) $f['tmp_name']);
    $tete = substr($data, 0, 8);
    $mime = str_starts_with($data, '%PDF-') ? 'application/pdf'
        : (str_starts_with($tete, "\xFF\xD8\xFF") ? 'image/jpeg'
        : (str_starts_with($tete, "\x89PNG") ? 'image/png'
        : (str_starts_with($data, 'RIFF') && substr($data, 8, 4) === 'WEBP' ? 'image/webp'
        : (str_starts_with($tete, "PK\x03\x04") && preg_match('/\.(docx|xlsx|pptx)$/i', (string) $f['name'], $m)
            ? ['docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation'][strtolower($m[1])]
            : ''))));
    if ($mime === '') return ['code' => 415, 'error' => 'type', 'message' => 'PDF, JPEG, PNG, WEBP, Word, Excel ou PowerPoint seulement.'];
    $t = $cible === 'modele' ? 'for_cdn_modele' : 'for_cdn_points';
    $st = db()->prepare("SELECT id FROM $t WHERE id = ?");
    $st->execute([$cibleId]);
    if (!$st->fetchColumn()) return ['code' => 404, 'error' => 'introuvable'];
    $nom = mb_substr(preg_replace('/[\x00-\x1f\/\\\\]/u', '', (string) $f['name']) ?: 'piece', 0, 190);
    db()->prepare('INSERT INTO for_cdn_pieces (cible, cible_id, nom, mime, taille, data, created_by) VALUES (?,?,?,?,?,?,?)')
        ->execute([$cible, $cibleId, $nom, $mime, strlen($data), $data, mb_substr($par, 0, 160)]);
    if ($cible === 'point') {
        $p = db()->prepare('SELECT projet_id, titre FROM for_cdn_points WHERE id = ?'); $p->execute([$cibleId]); $r = $p->fetch();
        if ($r) cdn_evt((int) $r['projet_id'], $cibleId, $par, 'a joint « ' . $nom . ' » (' . $r['titre'] . ')');
    }
    return ['ok' => true, 'id' => (int) db()->lastInsertId()];
}

function cdn_piece_servir(int $id, ?int $projet = null): void
{
    $st = db()->prepare('SELECT * FROM for_cdn_pieces WHERE id = ?');
    $st->execute([$id]);
    $p = $st->fetch();
    if ($p && $projet !== null) {
        // L'app ne lit que les annexes de SES points (ou du point du modèle dont ils viennent).
        $q = $p['cible'] === 'point'
            ? db()->prepare('SELECT COUNT(*) FROM for_cdn_points WHERE id = ? AND projet_id = ?')
            : db()->prepare('SELECT COUNT(*) FROM for_cdn_points WHERE modele_id = ? AND projet_id = ?');
        $q->execute([(int) $p['cible_id'], $projet]);
        if (!(int) $q->fetchColumn()) $p = null;
    }
    if (!$p) { http_response_code(404); header('Content-Type: text/plain'); echo 'introuvable'; exit; }
    header('Content-Type: ' . $p['mime']);
    header('Content-Length: ' . strlen((string) $p['data']));
    header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode((string) $p['nom']));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=300');
    echo $p['data'];
    exit;
}

/* ---------- Accès de l'app ---------- */

function cdn_hash(string $tok): string { return hash('sha256', 'cdn:' . $tok); }

/** L'adresse de l'app (la même pour tous les dossiers : c'est le PIN qui choisit le dossier). */
function cdn_app_url(): string
{
    // L'app reste servie à l'adresse publique du CRM (sf.crm_public_url).
    $base = rtrim(sf_crm_url(), '/');
    return ($base !== '' ? $base : '') . '/app/';
}

/** Le lien DIRECT du dossier : l'app s'ouvre connectée (le PIN est dans le lien, lu puis retiré de l'adresse). */
function cdn_lien_direct(string $pin): string
{
    return cdn_app_url() . (preg_match('/^\d{6}$/', $pin) ? '#pin=' . $pin : '');
}

/** Un PIN neuf pour le dossier (6 chiffres, unique, pas 000000 ni 123456) ; les appareils connectés sont déconnectés. */
function cdn_pin_neuf(int $projet, bool $deconnecter = true): string
{
    $pdo = db();
    for ($i = 0; $i < 40; $i++) {
        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        if (preg_match('/^(\d)\1{5}$/', $pin) || str_contains('0123456789', $pin) || str_contains('9876543210', $pin)) continue;
        try {
            $pdo->prepare('UPDATE for_cdn_projets SET pin = ?, pin_le = NOW() WHERE id = ?')->execute([$pin, $projet]);
            if ($deconnecter) $pdo->prepare('UPDATE for_cdn_acces SET revoque = 1 WHERE projet_id = ?')->execute([$projet]);
            return $pin;
        } catch (\PDOException $e) {
            if ((string) $e->getCode() !== '23000') throw $e;   // déjà pris par un autre dossier : on en tire un autre
        }
    }
    throw new \RuntimeException('PIN : aucun code libre');
}

/** Connexion par PIN : essais limités, session ouverte sur l'appareil. */
function cdn_pin_connexion(string $pin): array
{
    $pdo = db();
    $ip = hash('sha256', 'cdn-ip:' . (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $pdo->exec('DELETE FROM for_cdn_pin_essais WHERE created_at < (NOW() - INTERVAL 7 DAY)');
    $n = static function (string $where, array $v) use ($pdo): int { $st = $pdo->prepare("SELECT COUNT(*) FROM for_cdn_pin_essais WHERE ok = 0 AND $where"); $st->execute($v); return (int) $st->fetchColumn(); };
    if ($n('ip_hash = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)', [$ip]) >= 5) out(['error' => 'essais', 'message' => 'Trop d\'essais : réessayez dans 15 minutes.'], 429);
    $heure = $n('created_at > (NOW() - INTERVAL 1 HOUR)', []);
    $jour = $n('created_at > (NOW() - INTERVAL 1 DAY)', []);
    if ($heure >= 10 || $jour >= 50) {
        // Plus d'essais pour personne pendant un moment : l'équipe le sait (une fois par jour).
        if (setting('cdn_pin_alerte_le') !== date('Y-m-d')) {
            setting_put('cdn_pin_alerte_le', date('Y-m-d'));
            foreach (array_filter(array_map('trim', explode(',', (string) (setting('lead_mail_to') ?: 'franchise@atelierby.be'))), fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL)) as $dest) {
                $err = null;
                smtp_send($dest, '[CRM] ⚠ App d\'ouverture : connexions par PIN suspendues', "Trop de codes PIN erronés ont été essayés sur l'app d'ouverture ($heure en une heure, $jour en 24 h).\n\nLes connexions par PIN sont suspendues pour l'instant ; les franchisés déjà connectés ne sont pas touchés.\nSi cela se reproduit, donnez un nouveau PIN aux dossiers (Countdown → le dossier → ↻ Nouveau PIN).", $err);
            }
        }
        out(['error' => 'essais', 'message' => 'Connexion momentanément suspendue : réessayez dans une heure, ou appelez L\'Atelier By.'], 429);
    }
    $pin = preg_replace('/\D/', '', $pin);
    $pr = null;
    if (strlen($pin) === 6) {
        $st = $pdo->prepare('SELECT id, archive FROM for_cdn_projets WHERE pin = ? LIMIT 1');
        $st->execute([$pin]);
        $pr = $st->fetch() ?: null;
    }
    $pdo->prepare('INSERT INTO for_cdn_pin_essais (ip_hash, ok) VALUES (?, ?)')->execute([$ip, $pr && (int) $pr['archive'] === 0 ? 1 : 0]);
    if (!$pr) { usleep(400000); out(['error' => 'pin', 'message' => 'Code PIN inconnu.'], 401); }
    if ((int) $pr['archive'] === 1) out(['error' => 'archive', 'message' => 'Ce dossier est clôturé.'], 401);
    $tok = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $appareil = preg_match('/iPhone|iPad/', $ua) ? 'iPhone / iPad' : (preg_match('/Android/', $ua) ? 'Android' : (preg_match('/Macintosh/', $ua) ? 'Mac' : (preg_match('/Windows/', $ua) ? 'Windows' : 'Navigateur')));
    $pdo->prepare('INSERT INTO for_cdn_acces (projet_id, appareil, token_hash, last_seen) VALUES (?,?,?, NOW())')->execute([(int) $pr['id'], $appareil, cdn_hash($tok)]);
    cdn_evt((int) $pr['id'], null, 'Franchisé', 'App ouverte avec le PIN (' . $appareil . ')');
    return ['projet' => (int) $pr['id'], 'tok' => $tok];
}

/** La session qui appelle l'app : en-tête X-App-Token, sinon le cookie posé à la connexion. */
function cdn_app_acces(): array
{
    cdn_schema();
    $tok = trim((string) ($_SERVER['HTTP_X_APP_TOKEN'] ?? '')) ?: trim((string) ($_COOKIE['cdn_app'] ?? ''));
    if ($tok === '' || strlen($tok) > 200) out(['error' => 'acces', 'message' => 'Saisissez votre code PIN.'], 401);
    $st = db()->prepare('SELECT a.*, p.archive, p.prospect FROM for_cdn_acces a JOIN for_cdn_projets p ON p.id = a.projet_id WHERE a.token_hash = ? LIMIT 1');
    $st->execute([cdn_hash($tok)]);
    $a = $st->fetch();
    if (!$a || (int) $a['revoque'] === 1 || (int) $a['archive'] === 1) out(['error' => 'acces', 'message' => 'Session terminée : saisissez votre code PIN.'], 401);
    if (!$a['last_seen'] || strtotime((string) $a['last_seen']) < time() - 3600) {
        db()->prepare('UPDATE for_cdn_acces SET last_seen = NOW() WHERE id = ?')->execute([(int) $a['id']]);
    }
    $prenom = trim(explode(' ', trim((string) $a['prospect']))[0] ?? '');
    return ['acces' => (int) $a['id'], 'projet' => (int) $a['projet_id'], 'nom' => (string) $a['prospect'] ?: 'Franchisé', 'prenom' => $prenom, 'tok' => $tok];
}

/** Textes de l'envoi de l'accès (fixes, relus — jamais d'IA). */
/** Les variables du message d'accès : prénom du franchisé, nom de l'app, lien direct, PIN, consultant qui signe. */
function cdn_vars_acces(array $pr, array $cand, string $pin): array
{
    $moi = trim((string) ($pr['consultant'] ?? '')) ?: 'L\'équipe';
    return ['{prenom}' => trim(explode(' ', trim((string) ($cand['name'] ?? $pr['prospect'])))[0] ?? ''), '{nom}' => (string) $pr['nom'],
        '{lien}' => cdn_lien_direct((string) $pin), '{pin}' => (string) $pin, '{moi}' => $moi, '{moip}' => trim(explode(' ', $moi)[0] ?? '')];
}

/** La langue de l'app : celle posée par l'assistant, sinon celle de la fiche. */
function cdn_lang_dossier(array $pr, array $cand): string
{
    $l = (string) ($pr['lang'] ?? '') ?: (string) ($cand['lang'] ?? '');
    return in_array($l, ['fr', 'nl', 'en'], true) ? $l : 'fr';
}

function cdn_textes(string $lang): array
{
    // Client, 6 nov. 2026 (maquette de l'assistant « Créer l'application ») : le rétro-planning ET la formation, lien direct.
    $t = [
        'fr' => ['objet' => 'Votre application d\'ouverture — {nom}', 'corps' => "Bonjour {prenom},\n\nVotre rétro-planning d'ouverture et votre formation sont dans votre application :\n👉 {lien}\n\nSur votre téléphone, ouvrez le lien puis « Ajouter à l'écran d'accueil » pour recevoir les rappels. Votre code PIN : {pin}.\n\n{moi}\nL'Atelier By", 'sms' => "Bonjour {prenom}, votre application d'ouverture L'Atelier By : {lien} (PIN {pin}). {moip}"],
        'nl' => ['objet' => 'Uw openingsapp — {nom}', 'corps' => "Beste {prenom},\n\nUw retroplanning naar de opening en uw opleiding staan in uw app:\n👉 {lien}\n\nOpen de link op uw telefoon en kies « Zet op beginscherm » om de herinneringen te ontvangen. Uw pincode: {pin}.\n\n{moi}\nL'Atelier By", 'sms' => "Beste {prenom}, uw openingsapp van L'Atelier By: {lien} (pincode {pin}). {moip}"],
        'en' => ['objet' => 'Your opening app — {nom}', 'corps' => "Hello {prenom},\n\nYour opening countdown and your training are in your app:\n👉 {lien}\n\nOn your phone, open the link and choose “Add to Home Screen” to receive the reminders. Your PIN code: {pin}.\n\n{moi}\nL'Atelier By", 'sms' => "Hello {prenom}, your L'Atelier By opening app: {lien} (PIN {pin}). {moip}"],
    ];
    return $t[$lang] ?? $t['fr'];
}

/* ---------- Passe quotidienne : notifications J-7 / J-1 / matin, retards ---------- */

/** Une fois par jour, à partir de 8 h (Bruxelles) : cron, première lecture du CRM ou ouverture de l'app. */
function cdn_passe(bool $force = false): array
{
    if (setting('actif') !== '1') return ['actif' => false];   // le CRM fait encore les rappels : jamais deux fois
    cdn_schema();
    $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Brussels'));
    $auj = $now->format('Y-m-d');
    if (!$force && ((int) $now->format('G') < 8 || setting('cdn_passe_le') === $auj)) return ['passe' => false];
    setting_put('cdn_passe_le', $auj);
    $pdo = db();
    $j7 = cdn_plus($auj, 7); $j1 = cdn_plus($auj, 1);
    $insN = $pdo->prepare('INSERT IGNORE INTO for_cdn_notifs (projet_id, point_id, kind, jour, texte) VALUES (?,?,?,?,?)');
    $bilan = ['push' => 0, 'retards' => 0, 'mails' => 0];
    foreach ($pdo->query('SELECT * FROM for_cdn_projets WHERE archive = 0')->fetchAll() as $pr) {
        $q = $pdo->prepare('SELECT * FROM for_cdn_points WHERE projet_id = ?');
        $q->execute([(int) $pr['id']]);
        $nouveaux = 0; $retards = [];
        foreach ($q->fetchAll() as $row) {
            $p = cdn_point_out($row, $pr['ouverture'] ?: null);
            if ($p['statut'] === 'done' || $p['statut'] === 'na') continue;
            $dates = $p['rec'] ?: ($p['date'] ? [$p['date']] : []);
            foreach ($dates as $d) {
                $kind = $d === $j7 ? 'j7' : ($d === $j1 ? 'j1' : ($d === $auj && $p['type'] !== 'T' ? 'matin' : ''));
                if ($kind === '') continue;
                $txt = ($kind === 'j7' ? 'Dans 7 jours' : ($kind === 'j1' ? 'Demain' : 'Aujourd\'hui')) . ' · ' . $p['titre'];
                $insN->execute([(int) $pr['id'], $p['id'], $kind, $d, mb_substr($txt, 0, 255)]);
                if ($insN->rowCount() > 0) $nouveaux++;
            }
            if ($dates && max($dates) < $auj) {
                $insN->execute([(int) $pr['id'], $p['id'], 'retard', max($dates), 'En retard · ' . mb_substr($p['titre'], 0, 200)]);
                if ($insN->rowCount() > 0) $retards[] = $p;
            }
        }
        if ($nouveaux > 0) {
            $s = $pdo->prepare('SELECT id, endpoint FROM for_cdn_push WHERE projet_id = ?');
            $s->execute([(int) $pr['id']]);
            foreach ($s->fetchAll() as $sub) {
                $code = function_exists(__NAMESPACE__ . '\\webpush_send') ? webpush_send((string) $sub['endpoint']) : 0;
                if ($code === 404 || $code === 410) $pdo->prepare('DELETE FROM for_cdn_push WHERE id = ?')->execute([(int) $sub['id']]);
                elseif ($code >= 200 && $code < 300) $bilan['push']++;
            }
        }
        if ($retards) {
            $bilan['retards'] += count($retards);
            $lignes = array_map(fn ($p) => '• ' . $p['titre'] . ' — prévu le ' . date('d/m/Y', strtotime((string) max($p['rec'] ?: [$p['date']]))) . ' (' . cdn_resp_libelle($p) . ')', $retards);
            // Le lien mène à l'écran du countdown de la page Suivi franchisé (#taches?id=<id> : sf.js, SF.lien).
            $url = sf_cockpit_url('suivi-franchise/#taches?id=' . (int) $pr['id']);
            $corps = "Countdown « {$pr['nom']} » — " . count($retards) . " point" . (count($retards) > 1 ? 's passent' : ' passe') . " en retard :\n\n" . implode("\n", $lignes)
                . (preg_match('#^https?://#', $url) ? "\n\nOuvrir le countdown : $url" : '');
            foreach (array_filter(array_map('trim', explode(',', (string) (setting('lead_mail_to') ?: 'franchise@atelierby.be'))), fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL)) as $dest) {
                $err = null;
                if (smtp_send($dest, '[CRM] ⏰ ' . $pr['nom'] . ' — ' . count($retards) . ' point' . (count($retards) > 1 ? 's' : '') . ' en retard', $corps, $err)) $bilan['mails']++;
            }
        }
    }
    setting_put('cdn_passe_bilan', json_encode(['le' => $now->format('Y-m-d H:i:s')] + $bilan));
    return ['passe' => true] + $bilan;
}

/** Supprime un countdown et tout ce qui s'y rattache (points et leurs annexes,
 *  appareils connectés, notifications, journal) : le PIN ne marche plus.
 *  Utilisé par « Supprimer » (admin) et « Remettre le dossier au DIP ». */
function cdn_projet_supprimer(int $id): void
{
    $pdo = db();
    $ids = $pdo->prepare('SELECT id FROM for_cdn_points WHERE projet_id = ?'); $ids->execute([$id]);
    $pts = array_map('intval', $ids->fetchAll(\PDO::FETCH_COLUMN));
    if ($pts) $pdo->exec("DELETE FROM for_cdn_pieces WHERE cible = 'point' AND cible_id IN (" . implode(',', $pts) . ')');
    foreach (['for_cdn_points', 'for_cdn_acces', 'for_cdn_push', 'for_cdn_notifs', 'for_cdn_events'] as $t) $pdo->prepare("DELETE FROM $t WHERE projet_id = ?")->execute([$id]);
    $pdo->prepare('DELETE FROM for_cdn_projets WHERE id = ?')->execute([$id]);
}

/* ---------- Routes du CRM (session) ---------- */

function countdown_route(string $method, string $path, array $user): ?array
{
    cdn_schema();
    $par = (string) ($user['name'] ?? 'Équipe');
    $code = static function (array $r): array { if (isset($r['code'])) { http_response_code((int) $r['code']); unset($r['code']); } return $r; };
    if ($method === 'GET' && $path === '/countdown') return cdn_projets();
    if ($method === 'POST' && $path === '/countdown/projets') {
        $b = body();
        $r = cdn_projet_creer((string) ($b['prospect'] ?? ''), $par, array_intersect_key($b, array_flip(['oppId', 'nom', 'ouverture', 'consultant', 'lang', 'contactEmail', 'contactTel', 'pin', 'etats'])));
        if (!empty($r['id']) && empty($r['deja'])) {
            $pin = db()->prepare('SELECT pin FROM for_cdn_projets WHERE id = ?'); $pin->execute([(int) $r['id']]);
            $r['pin'] = (string) $pin->fetchColumn();
            $r['lien'] = cdn_lien_direct($r['pin']);
        }
        return $code($r);
    }
    // Le message d'accès tel qu'il partira, avant la création (assistant « Créer l'application »).
    if ($method === 'GET' && $path === '/countdown/apercu-acces') {
        $c = db()->prepare('SELECT nom AS name, lang FROM for_sf_dossiers WHERE nom = ? ORDER BY id DESC LIMIT 1');
        $c->execute([(string) ($_GET['prospect'] ?? '')]); $cand = $c->fetch() ?: ['name' => (string) ($_GET['prospect'] ?? '')];
        $pr = ['prospect' => (string) ($_GET['prospect'] ?? ''), 'nom' => (string) ($_GET['nom'] ?? ''), 'consultant' => (string) ($_GET['consultant'] ?? ''), 'lang' => (string) ($_GET['lang'] ?? '')];
        $t = cdn_textes(cdn_lang_dossier($pr, $cand));
        $v = cdn_vars_acces($pr, $cand, preg_match('/^\d{6}$/', (string) ($_GET['pin'] ?? '')) ? (string) $_GET['pin'] : '000000');
        return ['objet' => strtr($t['objet'], $v), 'corps' => strtr($t['corps'], $v), 'sms' => strtr($t['sms'], $v), 'lang' => cdn_lang_dossier($pr, $cand)];
    }
    if ($method === 'GET' && $path === '/countdown/pin-libre') { $p = cdn_pin_libre(); return ['pin' => $p, 'lien' => cdn_lien_direct($p), 'appUrl' => cdn_app_url()]; }
    if (preg_match('#^/countdown/projets/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        if ($method === 'GET') { $o = cdn_projet_out($id); if (!$o) { http_response_code(404); return ['error' => 'introuvable']; } return $o; }
        if ($method === 'PUT') {
            $b = body(); $sets = []; $vals = [];
            // « Régler l'application » : la langue de l'app (vide = celle du dossier) et le contact affiché dans ses Paramètres
            // (vide = celui du compte du consultant). Un e-mail illisible : rien n'est écrit.
            $cEmail = array_key_exists('contactEmail', $b) ? trim((string) $b['contactEmail']) : null;
            if ($cEmail !== null && $cEmail !== '' && !filter_var($cEmail, FILTER_VALIDATE_EMAIL)) { http_response_code(422); return ['error' => 'email']; }
            // La langue : fr, nl, en ou vide (= celle du dossier) ; toute autre valeur est refusée, rien n'est écrit.
            if (array_key_exists('lang', $b) && !in_array($b['lang'] ?? '', ['', 'fr', 'nl', 'en'], true)) { http_response_code(422); return ['error' => 'lang']; }
            if (array_key_exists('lang', $b)) { $sets[] = 'lang = ?'; $vals[] = in_array($b['lang'], ['fr', 'nl', 'en'], true) ? (string) $b['lang'] : null; }
            if ($cEmail !== null) { $sets[] = 'contact_email = ?'; $vals[] = $cEmail !== '' ? mb_substr($cEmail, 0, 190) : null; }
            if (array_key_exists('contactTel', $b)) { $t = mb_substr(trim((string) $b['contactTel']), 0, 40); $sets[] = 'contact_tel = ?'; $vals[] = $t !== '' ? $t : null; }
            if (array_key_exists('ouverture', $b)) { $sets[] = 'ouverture = ?'; $vals[] = cdn_date_ok($b['ouverture']); }
            if (array_key_exists('nom', $b) && trim((string) $b['nom']) !== '') { $sets[] = 'nom = ?'; $vals[] = mb_substr(trim((string) $b['nom']), 0, 190); }
            if (array_key_exists('consultant', $b)) { $sets[] = 'consultant = ?'; $vals[] = mb_substr(trim((string) $b['consultant']), 0, 160); }
            if (array_key_exists('archive', $b)) { $sets[] = 'archive = ?'; $vals[] = !empty($b['archive']) ? 1 : 0; }
            if ($sets) { $vals[] = $id; db()->prepare('UPDATE for_cdn_projets SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals); }
            if (array_key_exists('ouverture', $b)) { cdn_recalculer($id); cdn_evt($id, null, $par, 'Date d\'ouverture : ' . (cdn_date_ok($b['ouverture']) ? date('d/m/Y', strtotime((string) $b['ouverture'])) : 'retirée')); }
            return cdn_projet_out($id) ?? ['error' => 'introuvable'];
        }
        return null;
    }
    if ($method === 'POST' && preg_match('#^/countdown/projets/(\d+)/points$#', $path, $m)) {
        $id = (int) $m[1]; $b = body();
        $ligne = isset(CDN_LIGNES[$b['ligne'] ?? '']) ? $b['ligne'] : 'A';
        $n = (int) db()->query('SELECT COALESCE(MAX(n), 0) + 1 FROM for_cdn_points WHERE projet_id = ' . $id)->fetchColumn();
        $pos = (int) db()->query('SELECT COALESCE(MAX(position), 0) + 1 FROM for_cdn_points WHERE projet_id = ' . $id)->fetchColumn();
        db()->prepare('INSERT INTO for_cdn_points (projet_id, position, n, ligne, titre, type, date, date_manuelle, resp) VALUES (?,?,?,?,?,?,?,1,?)')
            ->execute([$id, $pos, $n, $ligne, mb_substr(trim((string) ($b['titre'] ?? '')), 0, 190), 'T', cdn_date_ok($b['date'] ?? ''), 'franchise']);
        $pid = (int) db()->lastInsertId();
        return ['ok' => true, 'id' => $pid] + (cdn_projet_out($id) ?? []);
    }
    if ($method === 'PUT' && preg_match('#^/countdown/projets/(\d+)/ordre$#', $path, $m)) {
        $up = db()->prepare('UPDATE for_cdn_points SET position = ? WHERE id = ? AND projet_id = ?');
        foreach (array_values((array) (body()['ids'] ?? [])) as $i => $pid) $up->execute([$i, (int) $pid, (int) $m[1]]);
        return ['ok' => true];
    }
    if (preg_match('#^/countdown/points/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        if ($method === 'PUT') return $code(cdn_point_maj($id, body(), $par));
        if ($method === 'DELETE') {
            $st = db()->prepare('SELECT projet_id, titre FROM for_cdn_points WHERE id = ?'); $st->execute([$id]); $r = $st->fetch();
            if (!$r) { http_response_code(404); return ['error' => 'introuvable']; }
            db()->prepare("DELETE FROM for_cdn_pieces WHERE cible = 'point' AND cible_id = ?")->execute([$id]);
            db()->prepare('DELETE FROM for_cdn_points WHERE id = ?')->execute([$id]);
            cdn_evt((int) $r['projet_id'], null, $par, 'a retiré « ' . $r['titre'] . ' »');
            return ['ok' => true];
        }
        return null;
    }
    // Le modèle (les points de départ de chaque nouveau countdown)
    if ($method === 'GET' && $path === '/countdown/modele') {
        cdn_modele_semer();
        $rows = db()->query('SELECT * FROM for_cdn_modele ORDER BY position, id')->fetchAll();
        $pts = array_map(fn ($m) => [
            'id' => (int) $m['id'], 'n' => (int) $m['n'], 'ligne' => (string) $m['ligne'], 'titre' => (string) $m['titre'], 'type' => (string) $m['type'],
            'jAvant' => $m['j_avant'] === null ? null : (int) $m['j_avant'], 'recJ' => cdn_json($m['rec_j']), 'resp' => (string) $m['resp'],
            'note' => (string) $m['note'], 'description' => (string) ($m['description'] ?? ''), 'sous' => cdn_json($m['sous']), 'liens' => cdn_json($m['liens']),
        ], $rows);
        return ['points' => $pts, 'pieces' => (object) cdn_pieces_de($rows, true), 'lignes' => CDN_LIGNES];
    }
    if ($method === 'POST' && $path === '/countdown/modele') {
        $b = body();
        $n = (int) db()->query('SELECT COALESCE(MAX(n), 0) + 1 FROM for_cdn_modele')->fetchColumn();
        $pos = (int) db()->query('SELECT COALESCE(MAX(position), 0) + 1 FROM for_cdn_modele')->fetchColumn();
        db()->prepare('INSERT INTO for_cdn_modele (position, n, ligne, titre, type, j_avant, resp, maj_le, maj_par) VALUES (?,?,?,?,?,?,?,NOW(),?)')
            ->execute([$pos, $n, isset(CDN_LIGNES[$b['ligne'] ?? '']) ? $b['ligne'] : 'A', mb_substr(trim((string) ($b['titre'] ?? '')), 0, 190), 'T', null, 'franchise', $par]);
        return ['ok' => true, 'id' => (int) db()->lastInsertId()];
    }
    if ($method === 'PUT' && $path === '/countdown/modele/ordre') {
        $up = db()->prepare('UPDATE for_cdn_modele SET position = ? WHERE id = ?');
        foreach (array_values((array) (body()['ids'] ?? [])) as $i => $mid) $up->execute([$i, (int) $mid]);
        return ['ok' => true];
    }
    if (preg_match('#^/countdown/modele/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        if ($method === 'DELETE') {
            db()->prepare("DELETE FROM for_cdn_pieces WHERE cible = 'modele' AND cible_id = ?")->execute([$id]);
            db()->prepare('DELETE FROM for_cdn_modele WHERE id = ?')->execute([$id]);
            return ['ok' => true];
        }
        if ($method === 'PUT') {
            $b = body(); $sets = ['maj_le = NOW()', 'maj_par = ?']; $vals = [$par];
            if (array_key_exists('titre', $b)) { $sets[] = 'titre = ?'; $vals[] = mb_substr(trim((string) $b['titre']), 0, 190); }
            if (array_key_exists('ligne', $b) && isset(CDN_LIGNES[$b['ligne']])) { $sets[] = 'ligne = ?'; $vals[] = $b['ligne']; }
            if (array_key_exists('type', $b) && in_array($b['type'], CDN_TYPES, true)) { $sets[] = 'type = ?'; $vals[] = $b['type']; }
            if (array_key_exists('resp', $b) && in_array($b['resp'], CDN_RESP, true)) { $sets[] = 'resp = ?'; $vals[] = $b['resp']; }
            if (array_key_exists('jAvant', $b)) { $sets[] = 'j_avant = ?'; $vals[] = $b['jAvant'] === null || $b['jAvant'] === '' ? null : max(-730, min(365, (int) $b['jAvant'])); }
            if (array_key_exists('note', $b)) { $sets[] = 'note = ?'; $vals[] = mb_substr(trim((string) $b['note']), 0, 255); }
            if (array_key_exists('description', $b)) { $sets[] = 'description = ?'; $vals[] = mb_substr(trim((string) $b['description']), 0, 4000); }
            if (array_key_exists('sous', $b)) { $sets[] = 'sous = ?'; $vals[] = json_encode(array_map(fn ($s) => ['t' => $s['t'], 'info' => $s['info']], cdn_sous_propre($b['sous'])), JSON_UNESCAPED_UNICODE); }
            if (array_key_exists('liens', $b)) { $sets[] = 'liens = ?'; $vals[] = json_encode(cdn_liens_propres($b['liens']), JSON_UNESCAPED_UNICODE); }
            $vals[] = $id;
            db()->prepare('UPDATE for_cdn_modele SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
            return ['ok' => true];
        }
        return null;
    }
    // Annexes
    if ($method === 'POST' && $path === '/countdown/pieces') return $code(cdn_piece_deposer((string) ($_POST['cible'] ?? ''), (int) ($_POST['cibleId'] ?? 0), $par));
    if (preg_match('#^/countdown/pieces/(\d+)$#', $path, $m)) {
        if ($method === 'GET') cdn_piece_servir((int) $m[1]);
        if ($method === 'DELETE') { db()->prepare('DELETE FROM for_cdn_pieces WHERE id = ?')->execute([(int) $m[1]]); return ['ok' => true]; }
        return null;
    }
    // Accès de l'app : l'adresse et le PIN du dossier, envoyés par e-mail (et SMS) au franchisé
    if ($method === 'POST' && preg_match('#^/countdown/projets/(\d+)/acces$#', $path, $m)) {
        $id = (int) $m[1]; $b = body();
        $st = db()->prepare('SELECT * FROM for_cdn_projets WHERE id = ?'); $st->execute([$id]); $pr = $st->fetch();
        if (!$pr) { http_response_code(404); return ['error' => 'introuvable']; }
        $pin = (string) ($pr['pin'] ?: cdn_pin_neuf($id, false));
        $c = db()->prepare('SELECT nom AS name, email, telephone AS phone, lang FROM for_sf_dossiers WHERE nom = ? ORDER BY id DESC LIMIT 1');
        $c->execute([(string) $pr['prospect']]); $cand = $c->fetch() ?: [];
        $email = strtolower(trim((string) ($b['email'] ?? '') ?: (string) ($cand['email'] ?? '')));
        $lien = cdn_app_url();
        $res = ['ok' => true, 'mail' => null, 'sms' => null];
        if (str_starts_with($lien, '/')) $res['avertissement'] = 'Adresse publique du CRM inconnue : ouvrez le CRM une fois en https pour qu\'elle soit retenue.';
        $t = cdn_textes(cdn_lang_dossier($pr, $cand));
        $vars = cdn_vars_acces($pr, $cand, $pin);
        $tel = trim((string) ($b['tel'] ?? '')) ?: trim((string) ($cand['phone'] ?? ''));
        if (!empty($b['mail'])) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $res['mail'] = 'adresse e-mail manquante';
            else {
                $err = null;
                $ok = smtp_send($email, strtr($t['objet'], $vars), strtr($t['corps'], $vars), $err);
                $res['mail'] = $ok ? 'ok' : ($err ?: 'échec');
                // Le fil du dossier (cockpit) et celui de la fiche (CRM, étiquette « Suivi franchisé »).
                sf_fil((string) $pr['prospect'], 'email', strtr($t['objet'], $vars), strtr($t['corps'], $vars), $email, $ok ? 'envoye' : 'echec', $par, 'sortant', ['Countdown']);
            }
        }
        if (!empty($b['sms'])) {
            if ($tel === '' || !function_exists(__NAMESPACE__ . '\\sms_api_send')) $res['sms'] = 'aucun numéro';
            else {
                $r = sms_api_send($tel, strtr($t['sms'], $vars), false, true);
                $res['sms'] = !empty($r['ok']) ? 'ok' : ((string) ($r['error'] ?? 'échec'));
                // Le fil (cockpit et CRM) avec l'issue réelle et l'id SMSAPI : le CRM y rattache les accusés de réception.
                sf_fil((string) $pr['prospect'], 'sms', 'SMS envoyé au ' . $tel, strtr($t['sms'], $vars), $tel, !empty($r['ok']) ? 'envoye' : 'echec', $par, 'sortant', ['Countdown'], (string) ($r['sid'] ?? ''));
            }
        }
        cdn_evt($id, null, $par, 'Accès de l\'app envoyé' . ($res['mail'] === 'ok' ? ' par e-mail à ' . $email : '') . ($res['sms'] === 'ok' ? ($res['mail'] === 'ok' ? ' et' : '') . ' par SMS' : ''));
        audit_log('countdown_acces', 'countdown', (string) $pr['prospect'], ['mail' => $res['mail'], 'sms' => $res['sms']]);
        return $res + (cdn_projet_out($id) ?? []);
    }
    // Nouveau PIN : l'ancien ne marche plus, les appareils connectés sont déconnectés.
    if ($method === 'POST' && preg_match('#^/countdown/projets/(\d+)/pin$#', $path, $m)) {
        $id = (int) $m[1];
        $st = db()->prepare('SELECT prospect FROM for_cdn_projets WHERE id = ?'); $st->execute([$id]); $pros = $st->fetchColumn();
        if ($pros === false) { http_response_code(404); return ['error' => 'introuvable']; }
        cdn_pin_neuf($id);
        cdn_evt($id, null, $par, 'Nouveau PIN — appareils déconnectés');
        audit_log('countdown_pin', 'countdown', (string) $pros, []);
        return cdn_projet_out($id) ?? ['error' => 'introuvable'];
    }
    if ($method === 'DELETE' && preg_match('#^/countdown/acces/(\d+)$#', $path, $m)) {
        $st = db()->prepare('SELECT projet_id, appareil FROM for_cdn_acces WHERE id = ?'); $st->execute([(int) $m[1]]); $r = $st->fetch() ?: [];
        db()->prepare('UPDATE for_cdn_acces SET revoque = 1 WHERE id = ?')->execute([(int) $m[1]]);
        if (!empty($r['projet_id'])) cdn_evt((int) $r['projet_id'], null, $par, 'Appareil déconnecté (' . ($r['appareil'] ?: 'navigateur') . ')');
        return ['ok' => true];
    }
    if ($method === 'POST' && $path === '/countdown/passe') return cdn_passe(true);
    return null;
}

/* ---------- Langue de l'app ---------- */

/** Les textes saisis (points, descriptions, sous-tâches, liens) dans la langue du franchisé :
 *  traductions en cache (relues ou IA) ; ce qui manque part en UN lot à l'IA, au plus une fois
 *  par jour et par langue (l'app ne doit pas attendre), le reste reste en français. */
function cdn_traduire(array $o, string $lang): array
{
    if (!in_array($lang, ['nl', 'en'], true) || !function_exists(__NAMESPACE__ . '\\tr_lookup')) return $o;
    $pdo = db();
    $textes = [];
    $prendre = static function ($t) use (&$textes) { $t = trim((string) $t); if ($t !== '' && preg_match('/\p{L}/u', $t)) $textes[$t] = true; };
    foreach ($o['points'] as $p) {
        $prendre($p['titre']); $prendre($p['description']); $prendre($p['note']);
        foreach ($p['sous'] as $x) { $prendre($x['t']); $prendre($x['info']); }
        foreach ($p['liens'] as $x) $prendre($x['l']);
    }
    $trad = []; $manque = [];
    foreach (array_keys($textes) as $fr) { $r = tr_lookup($pdo, $fr, $lang); if ($r) $trad[$fr] = (string) $r['txt']; else $manque[] = $fr; }
    $cle = 'cdn_tr_essai_' . $lang;
    if ($manque && setting($cle) !== date('Y-m-d') && function_exists(__NAMESPACE__ . '\\tr_ai_lot')) {
        setting_put($cle, date('Y-m-d'));
        $lot = array_slice($manque, 0, 40);
        foreach (tr_ai_lot($pdo, $lot, $lang, "tâches avant l'ouverture d'une boulangerie en franchise") as $i => $t) if ($t !== null) $trad[$lot[$i]] = $t;
    }
    $tr = static fn ($t) => $trad[trim((string) $t)] ?? $t;
    foreach ($o['points'] as &$p) {
        $p['titre'] = $tr($p['titre']); $p['description'] = $tr($p['description']); $p['note'] = $tr($p['note']);
        foreach ($p['sous'] as &$x) { $x['t'] = $tr($x['t']); $x['info'] = $tr($x['info']); } unset($x);
        foreach ($p['liens'] as &$x) $x['l'] = $tr($x['l']); unset($x);
    }
    unset($p);
    $o['trManquants'] = count(array_filter(array_keys($textes), fn ($fr) => !isset($trad[$fr])));
    return $o;
}

/* ---------- Routes de l'app du franchisé (PIN, puis session) ---------- */

/** Signature d'un lien d'annexe pour l'app (clé du serveur, dossier, échéance). */
function cdn_signe(int $piece, int $projet, int $exp): string
{
    // La clé du CRM, reprise telle quelle dans erp_cles (sf_cdn_cle, portail frm) : les liens déjà donnés restent bons.
    $cle = \erpCle('sf_cdn_cle');
    if (strlen($cle) < 32) {
        // Reprise pas encore faite : la clé du CRM (cdn_cle, portail rec, sinon commun) d'abord, une neuve à défaut.
        foreach (['rec', 'commun'] as $portail) {
            $c = trim((string) ((\erpClesLire(['cdn_cle'], $portail) ?? [])['cdn_cle']['valeur'] ?? ''));
            if (strlen($c) >= 32) { $cle = $c; break; }
        }
        if (strlen($cle) < 32) $cle = bin2hex(random_bytes(32));
        \erpCleEcrire('sf_cdn_cle', $cle, true, 'Suivi franchisé', 'frm');
    }
    return substr(hash_hmac('sha256', "piece:$piece:$projet:$exp", $cle), 0, 40);
}

/** Ce que l'app affiche : le dossier dans la langue du franchisé, son contact, la clé des notifications. */
function cdn_app_vue(array $a): array
{
    $o = cdn_projet_out($a['projet'], true);
    if (!$o) out(['error' => 'acces'], 401);
    // Contact : le consultant du dossier (compte du CRM), sinon l'adresse de l'équipe.
    $contact = ['nom' => 'L\'Atelier By', 'email' => (string) (\erpCle('smtp_from') ?: 'franchise@atelierby.be'), 'tel' => ''];
    if (($o['projet']['consultant'] ?? '') !== '') {
        // L'équipe réunie (comptes du CRM et consultants de l'ERP) au lieu des comptes lus dans la base du CRM.
        foreach (sf_equipe() as $r) {
            if (mb_strtolower(trim((string) $r['nom'])) !== mb_strtolower(trim((string) $o['projet']['consultant']))) continue;
            $contact = ['nom' => (string) $r['nom'], 'email' => (string) $r['email'], 'tel' => ''];
            break;
        }
    }
    $pr = db()->prepare('SELECT lang, contact_email, contact_tel FROM for_cdn_projets WHERE id = ?');
    $pr->execute([(int) $a['projet']]);
    $pp = $pr->fetch() ?: [];
    if (!empty($pp['contact_email'])) $contact['email'] = (string) $pp['contact_email'];
    if (!empty($pp['contact_tel'])) $contact['tel'] = (string) $pp['contact_tel'];
    $lg = (string) ($pp['lang'] ?? '');
    if ($lg === '') {
        $l = db()->prepare('SELECT lang FROM for_sf_dossiers WHERE nom = ? ORDER BY id DESC LIMIT 1');
        $l->execute([(string) $o['projet']['prospect']]);
        $lg = (string) ($l->fetchColumn() ?: '');
    }
    $lang = in_array($lg, ['nl', 'en'], true) ? $lg : 'fr';
    unset($o['projet']['prospect']);
    $o = cdn_traduire($o, $lang);
    // Chaque annexe porte un lien signé (12 h) : l'app l'ouvre dans un nouvel onglet, sans cookie ni en-tête.
    $exp = time() + 12 * 3600;
    $pieces = (array) $o['pieces'];
    foreach ($pieces as $k => $liste) foreach ($liste as $i => $f) $pieces[$k][$i]['q'] = 'p=' . $a['projet'] . '&e=' . $exp . '&k=' . cdn_signe((int) $f['id'], $a['projet'], $exp);
    $o['pieces'] = (object) $pieces;
    $vapid = function_exists(__NAMESPACE__ . '\\push_vapid') ? (string) (push_vapid()['pub'] ?? '') : '';
    return $o + ['moi' => $a['prenom'] ?: $a['nom'], 'lang' => $lang, 'contact' => $contact, 'vapid' => $vapid];
}

function app_route(string $method, string $path): ?array
{
    cdn_schema();
    if ($method === 'POST' && $path === '/app/connexion') {
        $a = cdn_pin_connexion((string) (body()['pin'] ?? ''));
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $chemin = preg_replace('#/app/connexion$#', '/app/', (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
        setcookie('cdn_app', $a['tok'], ['expires' => time() + 400 * 86400, 'path' => $chemin, 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        return ['ok' => true, 'token' => $a['tok']];
    }
    if ($method === 'POST' && $path === '/app/deconnexion') {
        $tok = trim((string) ($_SERVER['HTTP_X_APP_TOKEN'] ?? '')) ?: trim((string) ($_COOKIE['cdn_app'] ?? ''));
        if ($tok !== '') db()->prepare('UPDATE for_cdn_acces SET revoque = 1 WHERE token_hash = ?')->execute([cdn_hash($tok)]);
        $chemin = preg_replace('#/app/deconnexion$#', '/app/', (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
        setcookie('cdn_app', '', ['expires' => time() - 3600, 'path' => $chemin]);
        return ['ok' => true];
    }
    // Annexe ouverte par son lien signé (nouvel onglet de l'app : ni cookie ni en-tête garantis).
    if ($method === 'GET' && preg_match('#^/app/pieces/(\d+)$#', $path, $m) && isset($_GET['k'], $_GET['e'])) {
        $exp = (int) $_GET['e'];
        $projet = (int) ($_GET['p'] ?? 0);   // le dossier de l'app qui l'a demandé (signé avec lui)
        if ($exp < time() || !hash_equals(cdn_signe((int) $m[1], $projet, $exp), (string) $_GET['k'])) out(['error' => 'lien', 'message' => 'Lien expiré : rouvrez le document depuis l\'app.'], 403);
        cdn_piece_servir((int) $m[1], $projet);
    }
    $a = cdn_app_acces();
    // Onglet « Compétences » : la formation du franchisé, validée et signée par ses formateurs (lecture). Le jeton de son
    // application de formation sert aux liens du rapport et de l'attestation (nouvel onglet, sans en-tête).
    if ($method === 'GET' && $path === '/app/formation') {
        require_once __DIR__ . '/formation.php';
        fmt_schema();
        $v = fmt_vue_candidat((string) $a['nom']);
        if (!$v) return ['vide' => true];
        return $v + ['tok' => fmt_jeton_candidat((string) $a['nom'])];
    }
    // Onglet « Compétences » › Examen théorique (26 nov. 2026, lib/examens.php) : entraînement et examen final, corrigés ici.
    if ($path === '/app/examen' || str_starts_with($path, '/app/examen/')) {
        require_once __DIR__ . '/examens.php';
        $pr = db()->prepare('SELECT p.lang AS pl, (SELECT d.lang FROM for_sf_dossiers d WHERE d.nom = p.prospect ORDER BY d.id DESC LIMIT 1) AS cl FROM for_cdn_projets p WHERE p.id = ?');
        $pr->execute([(int) $a['projet']]);
        $lg = $pr->fetch() ?: [];
        $r = exm_app_route($method, $path, $a, (string) (($lg['pl'] ?? '') ?: ($lg['cl'] ?? 'fr')));
        if ($r !== null) return $r;
    }
    if ($method === 'GET' && $path === '/app/projet') {
        try { cdn_passe(); } catch (\Throwable $e) { error_log('cdn_passe: ' . $e->getMessage()); }
        return cdn_app_vue($a);
    }
    if ($method === 'POST' && preg_match('#^/app/points/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        $st = db()->prepare('SELECT projet_id FROM for_cdn_points WHERE id = ?'); $st->execute([$id]);
        if ((int) ($st->fetchColumn() ?: 0) !== $a['projet']) out(['error' => 'introuvable'], 404);
        $b = body();
        if (($b['statut'] ?? '') === 'na') unset($b['statut']);   // seule l'équipe retire un point du dossier
        $r = cdn_point_maj($id, array_intersect_key($b, ['statut' => 1, 'sousI' => 1, 'ok' => 1]), $a['nom'], true);
        if (isset($r['code'])) out($r, (int) $r['code']);
        return ['ok' => true] + cdn_app_vue($a);
    }
    if ($method === 'GET' && preg_match('#^/app/pieces/(\d+)$#', $path, $m)) cdn_piece_servir((int) $m[1], $a['projet']);
    if ($method === 'POST' && $path === '/app/push') {
        $b = body();
        $ep = trim((string) ($b['endpoint'] ?? ''));
        if (!preg_match('#^https://#', $ep) || strlen($ep) > 2000) out(['error' => 'endpoint'], 422);
        db()->prepare('INSERT INTO for_cdn_push (projet_id, endpoint, endpoint_hash) VALUES (?,?,?) ON DUPLICATE KEY UPDATE projet_id = VALUES(projet_id)')
            ->execute([$a['projet'], $ep, hash('sha256', $ep)]);
        return ['ok' => true];
    }
    if ($method === 'GET' && $path === '/app/notif') {
        // Le service worker de l'app la lit à l'arrivée d'un push (sans contenu) : le texte dans la langue du franchisé.
        $st = db()->prepare("SELECT n.kind, n.texte, p.titre FROM for_cdn_notifs n LEFT JOIN for_cdn_points p ON p.id = n.point_id WHERE n.projet_id = ? AND n.kind <> 'retard' AND n.created_at > (NOW() - INTERVAL 36 HOUR) ORDER BY n.id DESC LIMIT 5");
        $st->execute([$a['projet']]);
        $l = db()->prepare('SELECT d.lang FROM for_sf_dossiers d JOIN for_cdn_projets p ON p.prospect = d.nom WHERE p.id = ? ORDER BY d.id DESC LIMIT 1');
        $l->execute([$a['projet']]);
        $lang = in_array($lg = (string) ($l->fetchColumn() ?: ''), ['nl', 'en'], true) ? $lg : 'fr';
        $pre = ['fr' => ['j7' => 'Dans 7 jours', 'j1' => 'Demain', 'matin' => 'Aujourd\'hui'], 'nl' => ['j7' => 'Over 7 dagen', 'j1' => 'Morgen', 'matin' => 'Vandaag'], 'en' => ['j7' => 'In 7 days', 'j1' => 'Tomorrow', 'matin' => 'Today']][$lang];
        $textes = [];
        foreach ($st->fetchAll() as $r) {
            $titre = (string) ($r['titre'] ?? '');
            $textes[] = $titre !== '' && isset($pre[$r['kind']]) ? $pre[$r['kind']] . ' · ' . (function_exists(__NAMESPACE__ . '\\tr_text') ? tr_text(db(), $titre, $lang, false) : $titre) : (string) $r['texte'];
        }
        return ['textes' => $textes, 'titre' => ['fr' => 'Mon ouverture', 'nl' => 'Mijn opening', 'en' => 'My opening'][$lang]];
    }
    return null;
}
