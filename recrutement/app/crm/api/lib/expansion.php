<?php
declare(strict_types=1);

/**
 * Assistant expansion (Développement, client, 5 nov. 2026 : « suivant les points décidés dans le plan
 * d'expansion, envoyer les mails aux agences immobilières de la région (+ xx km) avec la brochure dans la
 * langue désirée, ensuite créer une publicité Meta (formulaire) — tout interlié : scouting, emplacements… »).
 * Choix : rayon 15 km d'office (agences ET pub) · aucun emplacement créé tout seul (rattacher ou créer à la
 * demande) · brochure générale dans la langue du LIEU · agence contactée = inactive 90 jours pour les
 * expansions suivantes · formulaire Meta = les 3 questions des formulaires franchise + code postal (apport
 * facultatif, éteint d'office) · 10 €/jour pendant 60 jours · DSA : ASIMA.
 *
 * Tables : crm_expansions (une par point), crm_expansion_agences (qui a été écrit, quand),
 * crm_meta_resultat (dépense, prospects par jour, relus chez Meta).
 */

require_once __DIR__ . '/meta_ads.php';
require_once __DIR__ . '/expansion_retours.php';

const EXP_RAYON_DEFAUT = 15;
const EXP_BUDGET_JOUR = 10;
const EXP_JOURS = 60;
const EXP_INACTIF_JOURS = 90;

/** Les questions du formulaire Meta, dans la langue du lieu (mêmes mots que les formulaires franchise : lead_reponses_norm les lit). */
const EXP_QUESTIONS = [
    'fr' => [
        ['key' => 'demarche', 'label' => 'Où en êtes-vous dans votre démarche entrepreneuriale ?', 'options' => ['Je veux démarrer dans les prochains mois', "J'aimerais échanger avec l'équipe", 'Je suis en réflexion', 'Pas encore de projet concret']],
        ['key' => 'investir', 'label' => 'Êtes-vous prêt(e) à investir dans votre projet ?', 'options' => ['Oui, je suis prêt(e)', 'Oui, sous conditions', 'Pas tout de suite', 'Non']],
        ['key' => 'motivation', 'label' => "Qu'est-ce qui vous motive ?", 'options' => ['Créer ma propre entreprise', 'Développer un commerce local', 'Rejoindre un concept qui a fait ses preuves', 'Découvrir le concept']],
    ],
    'nl' => [
        ['key' => 'demarche', 'label' => 'Waar sta je in je ondernemersproject?', 'options' => ['Ik wil de komende maanden starten', 'Ik wil graag kennismaken met het team', 'Ik zit in de ontwikkelingsfase', 'Nog geen concreet project']],
        ['key' => 'investir', 'label' => 'Ben je klaar om in je project te investeren?', 'options' => ['Ja, ik ben klaar', 'Ja, onder voorwaarden', 'Niet onmiddellijk', 'Nee']],
        ['key' => 'motivation', 'label' => 'Wat motiveert je?', 'options' => ['Mijn eigen onderneming starten', 'Een lokale zaak uitbouwen', 'Aansluiten bij een bestaand concept', 'Het concept ontdekken']],
    ],
];
const EXP_APPORT = [
    'fr' => ['key' => 'apport', 'label' => 'De quel apport disposez-vous ?', 'options' => ['0 à 10 k€', '10 à 40 k€', '40 k€ et plus']],
    'nl' => ['key' => 'apport', 'label' => 'Over welke eigen inbreng beschik je?', 'options' => ['0 tot 10 k€', '10 tot 40 k€', '40 k€ en meer']],
];

function exp_schema(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    if (setting('expansion_schema_v') === '3') return;
    db()->exec("CREATE TABLE IF NOT EXISTS crm_expansions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        nom VARCHAR(160) NOT NULL,
        commune VARCHAR(120) NOT NULL DEFAULT '', cp VARCHAR(10) NOT NULL DEFAULT '',
        lat DECIMAL(9,6) NULL, lng DECIMAL(9,6) NULL,
        lang CHAR(2) NOT NULL DEFAULT 'fr',
        rayon_km SMALLINT UNSIGNED NOT NULL DEFAULT 15,
        opp_id INT UNSIGNED NULL,
        score DECIMAL(6,1) NULL, ca DECIMAL(12,0) NULL,
        source VARCHAR(20) NOT NULL DEFAULT 'manuel',
        mail JSON NULL, pub JSON NULL, meta JSON NULL,
        meta_statut VARCHAR(40) NULL, meta_erreur VARCHAR(600) NULL, meta_lu_le DATETIME NULL,
        campaign_id INT UNSIGNED NULL,
        archive TINYINT(1) NOT NULL DEFAULT 0,
        cree_par VARCHAR(160) NOT NULL DEFAULT '', cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        maj_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY (opp_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS crm_expansion_agences (
        expansion_id INT UNSIGNED NOT NULL, contact_id INT UNSIGNED NOT NULL, agence_id INT UNSIGNED NOT NULL,
        statut VARCHAR(12) NOT NULL DEFAULT '', sms VARCHAR(12) NULL,
        envoye_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, par VARCHAR(160) NOT NULL DEFAULT '',
        PRIMARY KEY (expansion_id, contact_id), KEY (contact_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS crm_meta_resultat (
        expansion_id INT UNSIGNED NOT NULL, jour DATE NOT NULL,
        depense DECIMAL(10,2) NOT NULL DEFAULT 0, impressions INT NOT NULL DEFAULT 0, clics INT NOT NULL DEFAULT 0, prospects INT NOT NULL DEFAULT 0,
        PRIMARY KEY (expansion_id, jour)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // v2 (5 nov. 2026) : le lieu se rattache à la zone candidate retenue du Scouting dont il part.
    try { db()->exec('ALTER TABLE crm_expansions ADD COLUMN cand_id BIGINT UNSIGNED NULL'); } catch (Throwable $e) { /* déjà là */ }
    // v3 (6 nov. 2026) : l'identifiant d'une zone du Scouting est un BIGINT (`ceo_scouting_candidate.id`) — en INT,
    // « Démarrer » répondait server_error (« Out of range value for column 'cand_id' »).
    db()->exec('ALTER TABLE crm_expansions MODIFY cand_id BIGINT UNSIGNED NULL');
    setting_put('expansion_schema_v', '3');
}

/**
 * Les zones candidates retenues du Scouting (`ceo_scouting_candidate`, « Zones candidates retenues » de l'Étude de
 * faisabilité) — client, 5 nov. 2026 : « dans l'assistant expansion je dois avoir les zones candidates retenues et
 * partir de celles-là ». Chacune dit le lieu de l'assistant qui en est parti (`cand_id`), s'il y en a un.
 */
function exp_zones_retenues(): array
{
    try {
        $rows = db()->query('SELECT id, name, commune, arrondissement, province, lat, lng, households, revenue, score, created_at FROM ceo_scouting_candidate ORDER BY score DESC, created_at')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return []; }   // le Scouting n'a jamais tourné : pas de table
    $lies = [];
    try {
        foreach (db()->query('SELECT id, cand_id, archive FROM crm_expansions WHERE cand_id IS NOT NULL ORDER BY archive, id DESC')->fetchAll(PDO::FETCH_ASSOC) as $r)
            $lies[(int) $r['cand_id']] ??= (int) $r['id'];
    } catch (Throwable $e) { /* colonne absente */ }
    return array_map(fn ($r) => ['id' => (int) $r['id'], 'nom' => (string) $r['name'], 'commune' => (string) $r['commune'],
        'arr' => (string) ($r['arrondissement'] ?? ''), 'prov' => (string) ($r['province'] ?? ''), 'lat' => (float) $r['lat'], 'lng' => (float) $r['lng'],
        'menages' => (int) $r['households'], 'ca' => (int) $r['revenue'], 'score' => (int) $r['score'], 'le' => (string) $r['created_at'],
        'expansionId' => $lies[(int) $r['id']] ?? null], $rows);
}

/**
 * GET /expansions/{id}/potentiel — l'étude de potentiel déjà faite pour ce point (client, 6 nov. 2026 : « le CA prévu et le
 * score dans un beau tableau, avec la liste des concurrents, avis Google et photos, si pas déjà récupérés » — maquette C) :
 * la zone retenue du Scouting (ceo_scouting_candidate : celle du lieu, sinon la plus proche à 2,5 km), comparée aux autres
 * zones retenues (rang et part du meilleur), et les boulangeries du rayon (relevés OpenStreetMap du Scouting) avec ce que
 * Google en a déjà dit (note, avis, photo — ceo_scouting_competitor). Rien n'est appelé chez Google ici.
 */
function exp_potentiel(int $id): array
{
    $e = exp_lire($id);
    if (!$e) return ['error' => 'introuvable', 'code' => 404];
    require_once __DIR__ . '/scouting/socle.php';
    $lat = $e['lat']; $lng = $e['lng']; $rayon = max(1, (int) $e['rayon']);
    $zones = [];
    try {
        $zones = db()->query('SELECT id, name, commune, lat, lng, households, market, emprise, revenue, score, shops, strong, revenue_m2, created_at FROM ceo_scouting_candidate')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $ex) { /* le Scouting n'a jamais tourné */ }
    $z = null;
    foreach ($zones as $r) if ($e['candId'] !== null && (int) $r['id'] === $e['candId']) { $z = $r; break; }
    if ($z === null && $lat !== null && $lng !== null) {
        $best = 2.5;
        foreach ($zones as $r) { $d = exp_km($lat, $lng, (float) $r['lat'], (float) $r['lng']); if ($d <= $best) { $best = $d; $z = $r; } }
    }
    $zone = null;
    if ($z !== null) {
        // chaque indicateur comparé aux zones retenues : rang (1 = le meilleur) et part du meilleur (barre)
        $comparer = function (string $col, bool $moinsMieux = false) use ($zones, $z): array {
            $v = (float) $z[$col];
            $vals = array_map(fn ($r) => (float) $r[$col], $zones);
            $rang = 1;
            foreach ($vals as $x) if ($moinsMieux ? $x < $v : $x > $v) $rang++;
            $max = max($vals ?: [0]); $min = min($vals ?: [0]);
            // moins c'est mieux (boulangeries fortes) : la plus faible des zones = barre pleine
            $part = $moinsMieux ? ($max > $min ? (int) round(100 * ($max - $v) / ($max - $min)) : 100) : ($max > 0 ? (int) round(100 * $v / $max) : 0);
            return ['rang' => $rang, 'part' => max(0, min(100, $part))];
        };
        $ttc = (int) $z['revenue'];
        $zone = ['id' => (int) $z['id'], 'nom' => (string) $z['name'], 'commune' => (string) $z['commune'], 'le' => substr((string) $z['created_at'], 0, 10),
            'caTtc' => $ttc, 'caHt' => (int) round($ttc / 1.06), 'score' => (int) $z['score'],
            'menages' => (int) $z['households'], 'marche' => (int) $z['market'],
            // l'emprise est gardée en fraction (0,125) : en % ici
            'emprise' => round((float) $z['emprise'] <= 1 ? (float) $z['emprise'] * 100 : (float) $z['emprise'], 1),
            'boulangeries' => (int) $z['shops'], 'fortes' => (int) $z['strong'], 'caM2' => (int) $z['revenue_m2'],
            'zones' => count($zones), 'rangScore' => $comparer('score')['rang'],
            'cmp' => ['menages' => $comparer('households'), 'marche' => $comparer('market'), 'fortes' => $comparer('strong', true),
                'emprise' => $comparer('emprise'), 'caM2' => $comparer('revenue_m2'), 'ca' => $comparer('revenue')]];
    }
    // Les boulangeries du rayon : les relevés OpenStreetMap du Scouting (secteurs qui touchent le cercle seulement).
    $conc = [];
    if ($lat !== null && $lng !== null) {
        $dLat = $rayon / 111.0; $dLng = $rayon / (111.0 * max(0.2, cos(deg2rad($lat))));
        foreach (ScoutingOsm::SECTEURS as $k => [$bbox]) {
            [$s, $w, $n, $est] = array_map('floatval', explode(',', $bbox));
            if ($lat + $dLat < $s || $lat - $dLat > $n || $lng + $dLng < $w || $lng - $dLng > $est) continue;
            try { $pl = db()->query('SELECT payload FROM ceo_scouting_tile WHERE sector = ' . (int) $k)->fetchColumn(); } catch (Throwable $ex) { $pl = false; }
            $t = $pl ? json_decode((string) $pl, true) : null;
            foreach ((array) ($t['b'] ?? []) as $b) {
                if (!is_array($b) || !isset($b['lat'], $b['lng'], $b['id'])) continue;
                $d = exp_km($lat, $lng, (float) $b['lat'], (float) $b['lng']);
                if ($d > $rayon || isset($conc[$b['id']])) continue;
                $conc[$b['id']] = ['id' => (string) $b['id'], 'nom' => (string) ($b['name'] ?? ''), 'lat' => (float) $b['lat'], 'lng' => (float) $b['lng'],
                    'km' => round($d, 1), 'adresse' => (string) ($b['addr'] ?? ''), 'patisserie' => !empty($b['pastry'])];
            }
        }
    }
    // Ce que Google en a déjà dit (aucun appel ici) : note, nombre d'avis, avis, photo, statut.
    if ($conc) {
        try {
            $ids = array_keys($conc);
            $st = db()->prepare('SELECT osm_id, rating, reviews, google_json, google_at, business_status, last_review_at FROM ceo_scouting_competitor WHERE osm_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $st->execute($ids);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $g = $r['google_json'] !== null ? json_decode((string) $r['google_json'], true) : null;
                $c = &$conc[$r['osm_id']];
                $c['note'] = $r['rating'] !== null ? (float) $r['rating'] : null;
                $c['avis'] = $r['reviews'] !== null ? (int) $r['reviews'] : null;
                $c['statut'] = (string) ($r['business_status'] ?? '');
                $c['dernierAvis'] = (string) ($r['last_review_at'] ?? '');
                $c['googleLe'] = substr((string) ($r['google_at'] ?? ''), 0, 10);
                if (is_array($g)) {
                    $c['url'] = (string) ($g['url'] ?? '');
                    if (!empty($g['adresse'])) $c['adresse'] = (string) $g['adresse'];
                    $c['extraits'] = array_slice(array_map(fn ($a) => ['note' => (int) ($a['note'] ?? 0), 'le' => (string) ($a['le'] ?? ''), 'texte' => (string) ($a['texte'] ?? '')], (array) ($g['avis'] ?? [])), 0, 3);
                    $c['photo'] = !empty($g['photo']) && str_starts_with((string) $g['photo'], 'data:image/') ? (string) $g['photo'] : null;
                    $c['photoAuteur'] = (string) ($g['photoAuteur'] ?? '');
                }
                unset($c);
            }
        } catch (Throwable $ex) { /* table absente */ }
    }
    $conc = array_values($conc);
    usort($conc, fn ($a, $b) => $a['km'] <=> $b['km']);
    $conc = array_slice($conc, 0, 60);
    // photos : les 18 plus proches seulement (la réponse reste légère)
    $n = 0;
    foreach ($conc as &$c) { if (!empty($c['photo']) && ++$n > 18) $c['photo'] = null; }
    unset($c);
    return ['zone' => $zone, 'concurrents' => $conc, 'rayon' => $rayon, 'google' => class_exists('GoogleApi') && GoogleApi::configured()];
}

function exp_lang_cp(string $cp): string
{
    $n = (int) preg_replace('/\D/', '', $cp);
    return ($n >= 1500 && $n <= 3999) || ($n >= 8000 && $n <= 9999) ? 'nl' : 'fr';
}

function exp_km(float $a, float $b, float $c, float $d): float
{
    $r = M_PI / 180;
    $x = sin(($c - $a) * $r / 2) ** 2 + cos($a * $r) * cos($c * $r) * sin(($d - $b) * $r / 2) ** 2;
    return 6371 * 2 * atan2(sqrt($x), sqrt(1 - $x));
}

/**
 * Le nom de la commune DANS LA LANGUE DE LA VILLE (client, 6 nov. 2026 : « il faut mettre le nom de la ville dans la
 * langue de la ville ») : le Scouting nomme les communes en français (« Louvain », « Gand ») — l'e-mail aux agences et
 * la pub d'un lieu flamand disent « Leuven », « Gent ». D'après le code postal : Flandre → néerlandais, Wallonie →
 * français, communes germanophones (4700-4791) → allemand, Bruxelles (1000-1299, bilingue) → la langue du lieu.
 * Un nom absent des listes reste tel quel (les noms bpost sont déjà les noms officiels).
 */
const EXP_NOMS_NL = ['anvers' => 'Antwerpen', 'gand' => 'Gent', 'louvain' => 'Leuven', 'malines' => 'Mechelen', 'bruges' => 'Brugge',
    'courtrai' => 'Kortrijk', 'ostende' => 'Oostende', 'alost' => 'Aalst', 'termonde' => 'Dendermonde', 'audenarde' => 'Oudenaarde',
    'saint-nicolas' => 'Sint-Niklaas', 'hal' => 'Halle', 'vilvorde' => 'Vilvoorde', 'tirlemont' => 'Tienen', 'furnes' => 'Veurne',
    'ypres' => 'Ieper', 'renaix' => 'Ronse', 'grammont' => 'Geraardsbergen', 'lierre' => 'Lier', 'tongres' => 'Tongeren',
    'saint-trond' => 'Sint-Truiden', 'looz' => 'Borgloon', 'menin' => 'Menen', 'roulers' => 'Roeselare', 'coxyde' => 'Koksijde',
    'nieuport' => 'Nieuwpoort', 'dixmude' => 'Diksmuide', 'wervicq' => 'Wervik', 'fourons' => 'Voeren', 'tamise' => 'Temse',
    'eecloo' => 'Eeklo', 'thielt' => 'Tielt', 'zele' => 'Zele', 'rhode-saint-genese' => 'Sint-Genesius-Rode', 'leau' => 'Zoutleeuw',
    'montaigu' => 'Scherpenheuvel', 'montaigu-zichem' => 'Scherpenheuvel-Zichem', 'herenthals' => 'Herentals', 'gheel' => 'Geel',
    'maaseyck' => 'Maaseik', 'bilsen' => 'Bilzen', 'hamont' => 'Hamont-Achel', 'peer' => 'Peer', 'hasselt' => 'Hasselt',
    'messines' => 'Mesen', 'poperinghe' => 'Poperinge', 'wemmel' => 'Wemmel', 'kraainem' => 'Kraainem', 'woluwe' => 'Woluwe',
    'zaventem' => 'Zaventem', 'overyse' => 'Overijse', 'grimbergen' => 'Grimbergen', 'asse' => 'Asse', 'ninove' => 'Ninove',
    'lokeren' => 'Lokeren', 'deynze' => 'Deinze', 'harelbeke' => 'Harelbeke', 'waregem' => 'Waregem', 'zottegem' => 'Zottegem',
    'saint-gilles-waes' => 'Sint-Gillis-Waas', 'beveren' => 'Beveren', 'aerschot' => 'Aarschot', 'diest' => 'Diest',
    'landen' => 'Landen', 'halle' => 'Halle', 'lennik' => 'Lennik', 'gammerages' => 'Galmaarden', 'bierbeek' => 'Bierbeek'];
const EXP_NOMS_FR = ['luik' => 'Liège', 'bergen' => 'Mons', 'namen' => 'Namur', 'doornik' => 'Tournai', 'nijvel' => 'Nivelles',
    'waver' => 'Wavre', 'aat' => 'Ath', 'edingen' => 'Enghien', 'moeskroen' => 'Mouscron', 'komen' => 'Comines',
    'komen-waasten' => 'Comines-Warneton', 'lessen' => 'Lessines', 'zinnik' => 'Soignies', 'geldenaken' => 'Jodoigne',
    'hoei' => 'Huy', 'borgworm' => 'Waremme', 'aarlen' => 'Arlon', 'bastenaken' => 'Bastogne',
    'terhulpen' => 'La Hulpe', 'eigenbrakel' => 'Braine-l\'Alleud', 'kasteelbrakel' => 'Braine-le-Château', 's-gravenbrakel' => 'Braine-le-Comte',
    'itter' => 'Ittre', 'tubeke' => 'Tubize', 'rebecq-rognon' => 'Rebecq', 'roosbeek' => 'Rebecq', 'ottignies-louvain-la-neuve' => 'Ottignies-Louvain-la-Neuve',
    'charleroi' => 'Charleroi', 'verviers' => 'Verviers', 'vise' => 'Visé', 'wezet' => 'Visé', 'hannuit' => 'Hannut',
    'perwijs' => 'Perwez', 'genepien' => 'Genappe',
    'eupen' => 'Eupen', 'spa' => 'Spa', 'durbuy' => 'Durbuy', 'marche' => 'Marche-en-Famenne', 'stavelot' => 'Stavelot'];
const EXP_NOMS_DE = ['saint-vith' => 'Sankt Vith', 'la calamine' => 'Kelmis', 'bullange' => 'Büllingen', 'butgenbach' => 'Bütgenbach',
    'ambleve' => 'Amel', 'eupen' => 'Eupen', 'raeren' => 'Raeren', 'lontzen' => 'Lontzen', 'burg-reuland' => 'Burg-Reuland'];
const EXP_NOMS_BXL = [ // français => néerlandais
    'bruxelles' => 'Brussel', 'ixelles' => 'Elsene', 'schaerbeek' => 'Schaarbeek', 'etterbeek' => 'Etterbeek', 'anderlecht' => 'Anderlecht',
    'saint-gilles' => 'Sint-Gillis', 'saint-josse-ten-noode' => 'Sint-Joost-ten-Node', 'molenbeek-saint-jean' => 'Sint-Jans-Molenbeek',
    'koekelberg' => 'Koekelberg', 'ganshoren' => 'Ganshoren', 'jette' => 'Jette', 'berchem-sainte-agathe' => 'Sint-Agatha-Berchem',
    'evere' => 'Evere', 'woluwe-saint-lambert' => 'Sint-Lambrechts-Woluwe', 'woluwe-saint-pierre' => 'Sint-Pieters-Woluwe',
    'auderghem' => 'Oudergem', 'watermael-boitsfort' => 'Watermaal-Bosvoorde', 'uccle' => 'Ukkel', 'forest' => 'Vorst',
    'bruxelles-capitale' => 'Brussel-Hoofdstad'];

function exp_cle_nom(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', '’' => "'"]);
    return preg_replace('/\s*-\s*/', '-', preg_replace('/\s+/', ' ', $s));
}

function exp_nom_local(string $commune, string $cp, string $lang): string
{
    $commune = trim($commune);
    $k = exp_cle_nom($commune);
    $n = (int) preg_replace('/\D/', '', $cp);
    if ($k === '' || $n < 1000) return $commune;
    if ($n >= 1000 && $n <= 1299) { // Bruxelles, bilingue : la langue du lieu
        if ($lang === 'nl') return EXP_NOMS_BXL[$k] ?? $commune;
        foreach (EXP_NOMS_BXL as $fr => $nl) if (exp_cle_nom($nl) === $k) return exp_bxl_fr($fr);
        return $commune;
    }
    if (($n >= 1500 && $n <= 3999) || $n >= 8000) return EXP_NOMS_NL[$k] ?? $commune;
    if ($n >= 4700 && $n <= 4791) return EXP_NOMS_DE[$k] ?? $commune;
    return EXP_NOMS_FR[$k] ?? $commune;
}

/** La forme écrite d'une clé bruxelloise française (« woluwe-saint-lambert » → « Woluwe-Saint-Lambert »). */
function exp_bxl_fr(string $cle): string
{
    $propres = ['bruxelles' => 'Bruxelles', 'saint-josse-ten-noode' => 'Saint-Josse-ten-Noode', 'bruxelles-capitale' => 'Bruxelles-Capitale'];
    if (isset($propres[$cle])) return $propres[$cle];
    return implode('-', array_map(fn ($m) => mb_strtoupper(mb_substr($m, 0, 1)) . mb_substr($m, 1), explode('-', $cle)));
}

/** La pub proposée d'office, dans la langue du lieu. */
function exp_pub_defaut(string $lang, string $commune): array
{
    $debut = date('Y-m-d', strtotime('+1 day'));
    $nl = $lang === 'nl';
    return [
        'budgetJour' => EXP_BUDGET_JOUR, 'jours' => EXP_JOURS, 'debut' => $debut, 'rayon' => EXP_RAYON_DEFAUT, 'ageMin' => 25, 'ageMax' => 60, 'apport' => false,
        'titre' => $nl ? "Open je eigen bakkerij in $commune" : "Ouvrez votre boulangerie à $commune",
        'message' => $nl
            ? "L'Atelier By zoekt een franchisenemer in $commune en omgeving. Een ambachtelijk concept dat zich al bewezen heeft, een volledige opleiding en begeleiding bij de opening. Benieuwd? Laat je gegevens achter, we bellen je terug."
            : "L'Atelier By recherche un franchisé à $commune et alentours. Un concept artisanal qui a fait ses preuves, une formation complète et un accompagnement à l'ouverture. Intéressé(e) ? Laissez vos coordonnées, nous vous rappelons.",
        'description' => $nl ? 'Franchise · ambachtelijke bakkerij' : 'Franchise · boulangerie artisanale',
        'merci' => $nl ? 'Bedankt! We nemen snel contact met je op.' : 'Merci ! Nous vous recontactons rapidement.',
        'media' => ['type' => '', 'ref' => '', 'lien' => '', 'postId' => '', 'nom' => ''],
    ];
}

function exp_ligne(array $r): array
{
    $meta = json_decode((string) ($r['meta'] ?? ''), true) ?: [];
    $locale = exp_nom_local((string) $r['commune'], (string) $r['cp'], (string) $r['lang']);
    $pub = json_decode((string) ($r['pub'] ?? ''), true) ?: exp_pub_defaut((string) $r['lang'], $locale);
    $pub += exp_pub_defaut((string) $r['lang'], $locale);
    return ['id' => (int) $r['id'], 'nom' => (string) $r['nom'], 'commune' => (string) $r['commune'], 'communeLocale' => $locale, 'cp' => (string) $r['cp'],
        'lat' => $r['lat'] !== null ? (float) $r['lat'] : null, 'lng' => $r['lng'] !== null ? (float) $r['lng'] : null,
        'lang' => (string) $r['lang'], 'rayon' => (int) $r['rayon_km'], 'oppId' => $r['opp_id'] !== null ? (int) $r['opp_id'] : null,
        'score' => $r['score'] !== null ? (float) $r['score'] : null, 'ca' => $r['ca'] !== null ? (float) $r['ca'] : null, 'source' => (string) $r['source'],
        'mail' => json_decode((string) ($r['mail'] ?? ''), true) ?: null, 'pub' => $pub, 'meta' => $meta,
        'metaStatut' => (string) ($r['meta_statut'] ?? ''), 'metaErreur' => (string) ($r['meta_erreur'] ?? ''), 'metaLuLe' => (string) ($r['meta_lu_le'] ?? ''),
        'campaignId' => $r['campaign_id'] !== null ? (int) $r['campaign_id'] : null, 'archive' => (int) $r['archive'] === 1,
        'creePar' => (string) $r['cree_par'], 'creeLe' => (string) $r['cree_le'], 'candId' => isset($r['cand_id']) && $r['cand_id'] !== null ? (int) $r['cand_id'] : null,
        'envoyes' => (int) ($r['envoyes'] ?? 0), 'depense' => (float) ($r['depense'] ?? 0), 'prospects' => (int) ($r['prospects'] ?? 0)];
}

function exp_lire(int $id): ?array
{
    $st = db()->prepare("SELECT e.*, (SELECT COUNT(*) FROM crm_expansion_agences a WHERE a.expansion_id = e.id AND a.statut = 'envoye') AS envoyes,
        (SELECT COALESCE(SUM(depense),0) FROM crm_meta_resultat m WHERE m.expansion_id = e.id) AS depense,
        (SELECT COALESCE(SUM(prospects),0) FROM crm_meta_resultat m WHERE m.expansion_id = e.id) AS prospects
        FROM crm_expansions e WHERE e.id = ?");
    $st->execute([$id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ? exp_ligne($r) : null;
}

function exp_liste(): array
{
    $rows = db()->query("SELECT e.*, (SELECT COUNT(*) FROM crm_expansion_agences a WHERE a.expansion_id = e.id AND a.statut = 'envoye') AS envoyes,
        (SELECT COALESCE(SUM(depense),0) FROM crm_meta_resultat m WHERE m.expansion_id = e.id) AS depense,
        (SELECT COALESCE(SUM(prospects),0) FROM crm_meta_resultat m WHERE m.expansion_id = e.id) AS prospects
        FROM crm_expansions e ORDER BY e.archive, e.maj_le DESC")->fetchAll(PDO::FETCH_ASSOC);
    return array_map('exp_ligne', $rows);
}

/** POST /expansions {points: [{nom, commune, cp, lat, lng, score?, ca?}], source} — un point déjà ouvert (même CP, même nom, actif) n'est pas recréé. */
function exp_creer(array $b, string $qui): array
{
    $points = array_slice(array_values(array_filter((array) ($b['points'] ?? [$b]), 'is_array')), 0, 30);
    $ids = []; $deja = [];
    $vu = db()->prepare('SELECT id FROM crm_expansions WHERE archive = 0 AND cp = ? AND commune = ? LIMIT 1');
    $ins = db()->prepare('INSERT INTO crm_expansions (nom, commune, cp, lat, lng, lang, rayon_km, opp_id, score, ca, source, cree_par, cand_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $vuCand = db()->prepare('SELECT id FROM crm_expansions WHERE archive = 0 AND cand_id = ? LIMIT 1');
    foreach ($points as $p) {
        $commune = mb_substr(trim((string) ($p['commune'] ?? $p['nom'] ?? '')), 0, 120);
        $cp = mb_substr(preg_replace('/\D/', '', (string) ($p['cp'] ?? '')), 0, 10);
        if ($commune === '') continue;
        $cand = (int) ($p['candId'] ?? 0) ?: null;
        if ($cand) { $vuCand->execute([$cand]); if ($x = $vuCand->fetchColumn()) { $deja[] = (int) $x; continue; } }
        $vu->execute([$cp, $commune]);
        if ($x = $vu->fetchColumn()) {
            // le lieu existe déjà (même commune, même CP) : il se rattache à la zone retenue dont on part
            if ($cand) db()->prepare('UPDATE crm_expansions SET cand_id = ? WHERE id = ? AND cand_id IS NULL')->execute([$cand, (int) $x]);
            $deja[] = (int) $x; continue;
        }
        $lat = is_numeric($p['lat'] ?? null) ? (float) $p['lat'] : null; $lng = is_numeric($p['lng'] ?? null) ? (float) $p['lng'] : null;
        $opp = (int) ($p['oppId'] ?? 0) ?: null;
        $ins->execute([mb_substr(trim((string) ($p['nom'] ?? '')) ?: $commune, 0, 160), $commune, $cp, $lat, $lng, exp_lang_cp($cp), EXP_RAYON_DEFAUT, $opp,
            is_numeric($p['score'] ?? null) ? (float) $p['score'] : null, is_numeric($p['ca'] ?? null) ? (float) $p['ca'] : null,
            in_array($b['source'] ?? '', ['scouting', 'manuel', 'emplacement'], true) ? (string) $b['source'] : 'manuel', $qui, $cand]);
        $ids[] = (int) db()->lastInsertId();
    }
    return ['ok' => true, 'ids' => $ids, 'deja' => $deja, 'expansions' => exp_liste()];
}

/** PUT /expansions/{id} — clé absente = conservée. */
function exp_maj(int $id, array $b): array
{
    $e = exp_lire($id);
    if (!$e) return ['error' => 'introuvable', 'code' => 404];
    $set = []; $val = [];
    if (array_key_exists('nom', $b)) { $set[] = 'nom = ?'; $val[] = mb_substr(trim((string) $b['nom']), 0, 160) ?: $e['commune']; }
    if (array_key_exists('rayon', $b)) { $set[] = 'rayon_km = ?'; $val[] = max(2, min(60, (int) $b['rayon'])); }
    if (array_key_exists('lang', $b)) { $set[] = 'lang = ?'; $val[] = $b['lang'] === 'nl' ? 'nl' : 'fr'; }
    if (array_key_exists('oppId', $b)) { $set[] = 'opp_id = ?'; $val[] = (int) $b['oppId'] ?: null; }
    if (array_key_exists('archive', $b)) { $set[] = 'archive = ?'; $val[] = !empty($b['archive']) ? 1 : 0; }
    foreach (['lat', 'lng'] as $k) if (array_key_exists($k, $b)) { $set[] = "$k = ?"; $val[] = is_numeric($b[$k]) ? (float) $b[$k] : null; }
    if (array_key_exists('mail', $b)) { $set[] = 'mail = ?'; $val[] = is_array($b['mail']) ? json_encode(array_intersect_key($b['mail'], array_flip(['objet', 'texte', 'sms', 'brochure', 'avecSms'])), JSON_UNESCAPED_UNICODE) : null; }
    if (array_key_exists('pub', $b) && is_array($b['pub'])) {
        $p = array_intersect_key($b['pub'], array_flip(['budgetJour', 'jours', 'debut', 'rayon', 'ageMin', 'ageMax', 'apport', 'titre', 'message', 'description', 'merci', 'media']));
        $p['budgetJour'] = max(1, min(500, (float) ($p['budgetJour'] ?? EXP_BUDGET_JOUR)));
        $p['jours'] = max(1, min(365, (int) ($p['jours'] ?? EXP_JOURS)));
        $p['rayon'] = max(2, min(60, (int) ($p['rayon'] ?? EXP_RAYON_DEFAUT)));
        $p['ageMin'] = max(18, min(65, (int) ($p['ageMin'] ?? 25))); $p['ageMax'] = max($p['ageMin'], min(65, (int) ($p['ageMax'] ?? 60)));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($p['debut'] ?? ''))) $p['debut'] = date('Y-m-d', strtotime('+1 day'));
        $set[] = 'pub = ?'; $val[] = json_encode($p, JSON_UNESCAPED_UNICODE);
    }
    if ($set) {
        $val[] = $id;
        db()->prepare('UPDATE crm_expansions SET ' . implode(', ', $set) . ', maj_le = NOW() WHERE id = ?')->execute($val);
    }
    return ['ok' => true, 'expansion' => exp_lire($id)];
}

/** Noté par agp_envoyer après chaque e-mail parti (ou échoué) pour ce point. */
function exp_agence_noter(int $expId, int $agenceId, int $contactId, string $statut, ?string $sms): void
{
    exp_schema();
    $u = function_exists('crm_current_user') ? (crm_current_user() ?? []) : [];
    db()->prepare('INSERT INTO crm_expansion_agences (expansion_id, contact_id, agence_id, statut, sms, par) VALUES (?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE statut = VALUES(statut), sms = VALUES(sms), envoye_le = NOW(), par = VALUES(par)')
        ->execute([$expId, $contactId, $agenceId, $statut, $sms, (string) ($u['name'] ?? '')]);
    db()->prepare('UPDATE crm_expansions SET maj_le = NOW() WHERE id = ?')->execute([$expId]);
}

/**
 * POST /expansions/{id}/agences {cps: [codes postaux dans le rayon]} — les agences du rayon : pistes Google
 * situées (distance) + fiches d'agence des codes postaux du rayon ; chaque contact dit s'il est joignable
 * maintenant ou inactif (contacté il y a moins de 90 jours, ici ou pour un autre point).
 */
function exp_agences(int $id, array $b): array
{
    $e = exp_lire($id);
    if (!$e) return ['error' => 'introuvable', 'code' => 404];
    if (function_exists('agp_schema')) agp_schema();
    $cps = array_values(array_unique(array_filter(array_map(static fn ($c) => preg_replace('/\D/', '', (string) $c), (array) ($b['cps'] ?? [])))));
    $rayon = (float) $e['rayon'];
    $out = [];
    // 1. les pistes Google situées dans le rayon
    $pistes = [];
    if ($e['lat'] !== null) {
        $dLat = $rayon / 111; $dLng = $rayon / (111 * max(0.2, cos($e['lat'] * M_PI / 180)));
        $st = db()->prepare('SELECT * FROM crm_agence_pistes WHERE ecarte = 0 AND lat BETWEEN ? AND ? AND lng BETWEEN ? AND ?');
        $st->execute([$e['lat'] - $dLat, $e['lat'] + $dLat, $e['lng'] - $dLng, $e['lng'] + $dLng]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $km = exp_km((float) $e['lat'], (float) $e['lng'], (float) $p['lat'], (float) $p['lng']);
            if ($km <= $rayon) $pistes[(string) $p['place_id']] = $p + ['km' => round($km, 1)];
        }
    }
    // 2. les fiches d'agence : celles nées d'une piste du rayon, et celles des codes postaux du rayon
    $agIds = [];
    foreach ($pistes as $p) if (!empty($p['agence_id'])) $agIds[(int) $p['agence_id']] = (string) $p['place_id'];
    $agences = [];
    $where = []; $val = [];
    if ($agIds) { $where[] = 'a.id IN (' . implode(',', array_map('intval', array_keys($agIds))) . ')'; }
    if ($cps) { $where[] = 'a.cp IN (' . implode(',', array_fill(0, count($cps), '?')) . ')'; array_push($val, ...$cps); }
    if ($where) {
        $st = db()->prepare('SELECT a.* FROM crm_agences a WHERE ' . implode(' OR ', $where));
        $st->execute($val);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) $agences[(int) $a['id']] = $a;
    }
    $contacts = [];
    if ($agences) {
        $ids = implode(',', array_map('intval', array_keys($agences)));
        foreach (db()->query("SELECT c.*, (SELECT MAX(x.envoye_le) FROM crm_expansion_agences x WHERE x.contact_id = c.id AND x.statut = 'envoye') AS exp_le,
                (SELECT x.expansion_id FROM crm_expansion_agences x WHERE x.contact_id = c.id AND x.statut = 'envoye' ORDER BY x.envoye_le DESC LIMIT 1) AS exp_id
                FROM crm_agence_contacts c WHERE c.agence_id IN ($ids) ORDER BY c.id")->fetchAll(PDO::FETCH_ASSOC) as $c) $contacts[(int) $c['agence_id']][] = $c;
    }
    $noms = [];
    foreach (db()->query('SELECT id, nom FROM crm_expansions')->fetchAll(PDO::FETCH_ASSOC) as $r) $noms[(int) $r['id']] = (string) $r['nom'];
    $limite = time() - EXP_INACTIF_JOURS * 86400;
    foreach ($agences as $aid => $a) {
        $pl = $agIds[$aid] ?? (string) ($a['place_id'] ?? '');
        $p = $pistes[$pl] ?? null;
        $cs = [];
        foreach ($contacts[$aid] ?? [] as $c) {
            $le = max((string) ($c['prospecte_le'] ?? ''), (string) ($c['exp_le'] ?? ''));
            $ici = (int) ($c['exp_id'] ?? 0) === $id;
            $raison = '';
            if ((string) ($c['nl_stop'] ?? '') !== '' || (string) ($c['nl_choix'] ?? '') === 'non') $raison = 'ne reçoit pas';
            elseif (trim((string) $c['email']) === '') $raison = 'sans e-mail';
            elseif ($le !== '' && strtotime($le) > $limite) $raison = ($ici ? 'écrit le ' : 'contacté le ') . date('d/m', strtotime($le))
                . (!$ici && (int) ($c['exp_id'] ?? 0) > 0 ? ' · ' . ($noms[(int) $c['exp_id']] ?? '') : '');
            $cs[] = ['id' => (int) $c['id'], 'nom' => trim(($c['prenom'] ?? '') . ' ' . ($c['nom'] ?? '')), 'email' => (string) $c['email'],
                'telephone' => (string) ($c['telephone'] ?? ''), 'lang' => (string) ($c['lang'] ?? ''), 'contacteLe' => $le, 'ici' => $ici, 'inactif' => $raison !== '', 'raison' => $raison];
        }
        $out[] = ['agenceId' => $aid, 'placeId' => $pl, 'nom' => (string) $a['nom'], 'ville' => (string) ($a['ville'] ?? ($p['ville'] ?? '')),
            'cp' => (string) (($a['cp'] ?? '') ?: ($p['cp'] ?? '')), 'km' => $p['km'] ?? null, 'note' => $p ? (float) $p['note'] : null, 'type' => (string) ($a['type'] ?? 'agence'), 'contacts' => $cs,
            'site' => (string) (($a['site'] ?? '') ?: ($p['site'] ?? '')), 'email' => (string) ($a['email'] ?? ''), 'emailEtat' => (string) ($a['email_etat'] ?? '')];
        if ($p) unset($pistes[$pl]);
    }
    // 3. les pistes sans fiche : à créer (e-mail cherché sur le site)
    foreach ($pistes as $p) {
        $out[] = ['agenceId' => null, 'placeId' => (string) $p['place_id'], 'nom' => (string) $p['nom'], 'ville' => (string) ($p['ville'] ?? ''), 'cp' => (string) ($p['cp'] ?? ''),
            'km' => $p['km'], 'note' => $p['note'] !== null ? (float) $p['note'] : null, 'site' => (string) ($p['site'] ?? ''), 'email' => (string) ($p['email'] ?? ''),
            'emailEtat' => (string) ($p['email_etat'] ?? ''), 'telephone' => (string) ($p['telephone'] ?? ''), 'contacts' => []];
    }
    usort($out, static fn ($x, $y) => [($x['km'] ?? 99), $x['nom']] <=> [($y['km'] ?? 99), $y['nom']]);
    return ['agences' => $out, 'rayon' => $rayon];
}

/* ---------------------------------------------------------------------------- pub Meta */

/** Les octets d'une image ou le chemin d'une vidéo des Fichiers (pf:/lf:/om:). */
function exp_fichier(string $ref): ?array
{
    if ($ref === '' || !function_exists('proj_trouver')) return null;
    $e = proj_trouver(db(), $ref, function_exists('proj_uploads') ? proj_uploads() : dirname(__DIR__) . '/../uploads');
    if (!$e || empty($e['_disque'])) return null;
    return ['chemin' => (string) $e['_disque'], 'mime' => (string) $e['mime'], 'nom' => (string) $e['nom']];
}

/** Le formulaire Meta du point, dans sa langue. */
function exp_formulaire(array $e): array
{
    $L = $e['lang'] === 'nl' ? 'nl' : 'fr';
    $q = [['type' => 'FULL_NAME'], ['type' => 'EMAIL'], ['type' => 'PHONE'], ['type' => 'ZIP']];
    foreach (EXP_QUESTIONS[$L] as $x) $q[] = ['type' => 'CUSTOM'] + $x;
    if (!empty($e['pub']['apport'])) $q[] = ['type' => 'CUSTOM'] + EXP_APPORT[$L];
    return ['questions' => $q, 'merci' => ['title' => (string) ($e['pub']['merci'] ?? ''), 'button_text' => $L === 'nl' ? 'Ontdek het concept' : 'Découvrir le concept',
        'website_url' => 'https://franchise.atelierby.be/']];
}

/** POST /expansions/{id}/meta — crée formulaire, campagne, ensemble, créa et pub chez Meta (EN PAUSE). */
function exp_meta_creer(int $id, string $qui): array
{
    $e = exp_lire($id);
    if (!$e) return ['error' => 'introuvable', 'code' => 404];
    if (!empty($e['meta']['campaignId'])) return ['error' => 'deja', 'message' => 'La publicité existe déjà chez Meta.', 'code' => 409];
    if ($e['lat'] === null) return ['error' => 'position', 'message' => 'Le lieu n’est pas situé (latitude / longitude) : situez-le à l’étape 1.', 'code' => 422];
    $p = $e['pub']; $m = (array) ($p['media'] ?? []);
    $media = [];
    try {
        if (($m['type'] ?? '') === 'image') {
            $f = exp_fichier((string) ($m['ref'] ?? ''));
            if (!$f) throw new MadsErreur('image introuvable dans les Fichiers', 100);
            $media['octets'] = (string) file_get_contents($f['chemin']);
        } elseif (($m['type'] ?? '') === 'video') {
            if (!empty($m['videoId'])) $media['videoId'] = (string) $m['videoId'];
            elseif (!empty($m['ref'])) { $f = exp_fichier((string) $m['ref']); if (!$f) throw new MadsErreur('vidéo introuvable dans les Fichiers', 100); $media['videoId'] = mads_video('', $f['chemin'], $f['nom']); }
            elseif (preg_match('#^https://#', (string) ($m['lien'] ?? ''))) $media['videoId'] = mads_video((string) $m['lien'], null, 'video-' . $id);
            else throw new MadsErreur('choisissez une vidéo (fichier ou lien direct vers un .mp4)', 100);
            // la vidéo vient d'arriver chez Meta : on attend son traitement quelques secondes, sinon la vignette manque
            for ($i = 0; $i < 10; $i++) { $et = mads_video_etat($media['videoId']); if ($et !== 'processing') break; if (!getenv('META_GRAPH_BASE')) sleep(3); }
        } elseif (($m['type'] ?? '') === 'post') {
            if (!empty($m['videoId'])) $media['videoId'] = (string) $m['videoId'];
            if (!empty($m['image'])) $media['imageUrl'] = (string) $m['image'];
            if (!$media) throw new MadsErreur('la publication choisie n’a ni photo ni vidéo', 100);
        } else {
            throw new MadsErreur('choisissez le visuel : une image, une vidéo ou une publication de la Page', 100);
        }
        $fin = date('Y-m-d', strtotime($p['debut'] . ' +' . max(1, (int) $p['jours'] - 1) . ' days'));
        $ids = mads_creer(['nom' => 'Recrutement · ' . $e['nom'], 'lang' => $e['lang'], 'lat' => $e['lat'], 'lng' => $e['lng'], 'rayon' => (int) $p['rayon'],
            'ageMin' => (int) $p['ageMin'], 'ageMax' => (int) $p['ageMax'], 'budgetJour' => (float) $p['budgetJour'], 'debut' => (string) $p['debut'], 'fin' => $fin,
            'message' => (string) $p['message'], 'titre' => (string) $p['titre'], 'description' => (string) ($p['description'] ?? ''), 'media' => $media,
            'formulaire' => exp_formulaire($e), 'ciblerLangue' => false]);
    } catch (MadsErreur $x) {
        db()->prepare('UPDATE crm_expansions SET meta_erreur = ?, maj_le = NOW() WHERE id = ?')->execute([mb_substr($x->getMessage(), 0, 600), $id]);
        return ['error' => 'meta', 'message' => $x->getMessage(), 'code' => 502];
    }
    $ids['videoId'] = $media['videoId'] ?? '';
    $ids['fin'] = $fin; $ids['creeLe'] = date('Y-m-d H:i:s');
    // Le formulaire devient un formulaire VALIDÉ du CRM : ses prospects deviennent des candidats du lieu, dans sa langue.
    $forms = json_decode((string) setting('meta_forms'), true) ?: [];
    $forms[$ids['formId']] = ['lang' => $e['lang'], 'oppId' => $e['oppId']];
    setting_put('meta_forms', json_encode($forms, JSON_UNESCAPED_UNICODE));
    // Une campagne du CRM (coût par lead, Analyse) reliée à la campagne Meta et au magasin.
    $campId = null;
    try {
        if (function_exists('ensure_crm_marketing_schema')) ensure_crm_marketing_schema();
        db()->prepare('INSERT INTO crm_campaigns (name, ctype, platform, start_date, end_date, spend, created_by, meta_campaign_id) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([mb_substr('Recrutement · ' . $e['nom'], 0, 160), 'Recrutement', 'Meta', $p['debut'], $fin, round((float) $p['budgetJour'] * (int) $p['jours'], 2), $qui, $ids['campaignId']]);
        $campId = (int) db()->lastInsertId();
        if ($e['oppId']) db()->prepare('INSERT IGNORE INTO crm_campaign_emplacements (campaign_id, emplacement_id) VALUES (?,?)')->execute([$campId, $e['oppId']]);
    } catch (Throwable $x) { error_log('crm expansion campagne: ' . $x->getMessage()); }
    db()->prepare("UPDATE crm_expansions SET meta = ?, meta_statut = 'En pause', meta_erreur = NULL, campaign_id = ?, maj_le = NOW() WHERE id = ?")
        ->execute([json_encode($ids), $campId, $id]);
    if (function_exists('audit_log')) { try { audit_log('expansion_meta', 'expansion', (string) $id, ['campagne' => $ids['campaignId']]); } catch (Throwable $x) {} }
    return ['ok' => true, 'expansion' => exp_lire($id)];
}

/** POST /expansions/{id}/meta/statut {actif} — publier (ACTIVE) ou mettre en pause. */
function exp_meta_statut(int $id, bool $actif): array
{
    $e = exp_lire($id);
    if (!$e || empty($e['meta']['campaignId'])) return ['error' => 'introuvable', 'message' => 'Pas encore de publicité chez Meta.', 'code' => 404];
    try { mads_statut($e['meta'], $actif ? 'ACTIVE' : 'PAUSED'); }
    catch (MadsErreur $x) { return ['error' => 'meta', 'message' => $x->getMessage(), 'code' => 502]; }
    db()->prepare('UPDATE crm_expansions SET meta_statut = ?, maj_le = NOW() WHERE id = ?')->execute([$actif ? 'En revue' : 'En pause', $id]);
    if (function_exists('audit_log')) { try { audit_log($actif ? 'expansion_publier' : 'expansion_pause', 'expansion', (string) $id); } catch (Throwable $x) {} }
    return ['ok' => true, 'expansion' => exp_lire($id)];
}

/** Relit statut, dépenses et prospects d'une pub ; la dépense réelle passe sur la campagne du CRM. */
function exp_meta_lire(int $id): array
{
    $e = exp_lire($id);
    if (!$e || empty($e['meta']['campaignId'])) return ['error' => 'introuvable', 'code' => 404];
    try { $r = mads_lire($e['meta']); }
    catch (MadsErreur $x) { db()->prepare('UPDATE crm_expansions SET meta_erreur = ? WHERE id = ?')->execute([mb_substr($x->getMessage(), 0, 600), $id]); return ['error' => 'meta', 'message' => $x->getMessage(), 'code' => 502]; }
    $ins = db()->prepare('INSERT INTO crm_meta_resultat (expansion_id, jour, depense, impressions, clics, prospects) VALUES (?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE depense = VALUES(depense), impressions = VALUES(impressions), clics = VALUES(clics), prospects = VALUES(prospects)');
    foreach ($r['parJour'] as $j) if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $j['jour'])) $ins->execute([$id, $j['jour'], $j['depense'], $j['impressions'], $j['clics'], $j['prospects']]);
    $s = mads_statut_ecran($r['statut']);
    if (($e['meta']['fin'] ?? '9999') < date('Y-m-d') && in_array($s, ['Active', 'En pause'], true)) $s = 'Terminée';
    db()->prepare('UPDATE crm_expansions SET meta_statut = ?, meta_erreur = ?, meta_lu_le = NOW() WHERE id = ?')
        ->execute([$s ?: $e['metaStatut'], $r['motifs'] ? mb_substr('Refus de Meta : ' . implode(' · ', array_unique($r['motifs'])), 0, 600) : null, $id]);
    return ['ok' => true, 'expansion' => exp_lire($id)];
}

/** Une fois par jour (cron, premier chargement) : les pubs des 70 derniers jours relues chez Meta. */
function exp_passe(): void
{
    if (!mads_pret() || setting('expansion_passe_le') === date('Y-m-d')) return;
    setting_put('expansion_passe_le', date('Y-m-d'));
    exp_schema();
    foreach (db()->query("SELECT id FROM crm_expansions WHERE meta IS NOT NULL AND archive = 0 AND cree_le > NOW() - INTERVAL 400 DAY")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        try { exp_meta_lire((int) $id); } catch (Throwable $e) { error_log('exp_passe: ' . $e->getMessage()); }
    }
}

/** Le suivi : ce que le point a donné — agences écrites, candidats venus du formulaire, dépense. */
function exp_suivi(int $id): array
{
    $e = exp_lire($id);
    if (!$e) return ['error' => 'introuvable', 'code' => 404];
    $ag = db()->prepare("SELECT x.statut, x.sms, x.envoye_le, c.prenom, c.nom, c.email, a.nom AS agence, a.id AS agence_id FROM crm_expansion_agences x
        JOIN crm_agence_contacts c ON c.id = x.contact_id JOIN crm_agences a ON a.id = x.agence_id WHERE x.expansion_id = ? ORDER BY x.envoye_le DESC");
    $ag->execute([$id]);
    $agences = array_map(static fn ($r) => ['agence' => (string) $r['agence'], 'agenceId' => (int) $r['agence_id'], 'contact' => trim($r['prenom'] . ' ' . $r['nom']),
        'email' => (string) $r['email'], 'statut' => (string) $r['statut'], 'sms' => (string) ($r['sms'] ?? ''), 'le' => (string) $r['envoye_le']], $ag->fetchAll(PDO::FETCH_ASSOC));
    // réponses des agences : e-mails reçus de leurs adresses depuis l'envoi
    $reponses = 0;
    try {
        $st = db()->prepare("SELECT COUNT(DISTINCT m.id) FROM crm_messages m JOIN crm_agence_contacts c ON LOWER(m.from_addr) LIKE CONCAT('%', LOWER(c.email), '%')
            JOIN crm_expansion_agences x ON x.contact_id = c.id AND x.expansion_id = ? WHERE m.direction = 'entrant' AND m.created_at > x.envoye_le AND c.email <> ''");
        $st->execute([$id]); $reponses = (int) $st->fetchColumn();
    } catch (Throwable $x) {}
    $candidats = [];
    if ($e['campaignId']) {
        $st = db()->prepare('SELECT name, email, stage_idx, closed, created_at FROM crm_candidates WHERE campaign_id = ? ORDER BY created_at DESC LIMIT 200');
        try { $st->execute([$e['campaignId']]); $candidats = array_map(static fn ($r) => ['nom' => (string) $r['name'], 'email' => (string) $r['email'], 'etape' => (int) $r['stage_idx'],
            'arrete' => (int) $r['closed'] === 1, 'le' => (string) $r['created_at']], $st->fetchAll(PDO::FETCH_ASSOC)); } catch (Throwable $x) {}
    }
    $jours = db()->prepare('SELECT jour, depense, impressions, clics, prospects FROM crm_meta_resultat WHERE expansion_id = ? ORDER BY jour');
    $jours->execute([$id]);
    return ['expansion' => $e, 'agences' => $agences, 'reponses' => $reponses, 'candidats' => $candidats,
        'jours' => array_map(static fn ($r) => ['jour' => (string) $r['jour'], 'depense' => (float) $r['depense'], 'impressions' => (int) $r['impressions'], 'clics' => (int) $r['clics'], 'prospects' => (int) $r['prospects']], $jours->fetchAll(PDO::FETCH_ASSOC))];
}

/** Les routes /expansions* et /meta-ads*. null = route inconnue. */
function expansion_route(string $method, string $path, array $user): ?array
{
    exp_schema();
    $qui = (string) ($user['name'] ?? $user['email'] ?? '');
    $b = in_array($method, ['POST', 'PUT'], true) ? body() : [];
    if ($path === '/meta-ads' && $method === 'GET') return mads_etat(!empty($_GET['verifier']));
    if ($path === '/meta-ads/reglages' && $method === 'PUT') return mads_reglages($b);
    if ($path === '/meta-ads/reprendre-social' && $method === 'POST') return mads_reprendre_social();
    if ($path === '/meta-ads/publications' && $method === 'GET') return mads_publications();
    if ($path === '/expansions' && $method === 'GET') return ['expansions' => exp_liste(), 'zones' => exp_zones_retenues(), 'meta' => mads_etat(), 'questions' => EXP_QUESTIONS, 'apport' => EXP_APPORT,
        'defaut' => ['rayon' => EXP_RAYON_DEFAUT, 'budgetJour' => EXP_BUDGET_JOUR, 'jours' => EXP_JOURS, 'inactifJours' => EXP_INACTIF_JOURS]];
    if ($path === '/expansions' && $method === 'POST') return exp_creer($b, $qui);
    // 5. Retours : la boîte des réponses d'agences, les biens à valider, la relance (lib/expansion_retours.php)
    if ($path === '/expansions/retours' || $path === '/expansions/retours/tout' || preg_match('#^/expansions/\d+/(retours|biens)(/|$)#', $path)) {
        require_once __DIR__ . '/agences.php';
        ag_schema(); exp_retours_schema();
        if ($path === '/expansions/retours' && $method === 'GET') return exp_retours_lieux();
        if ($path === '/expansions/retours/tout' && $method === 'GET') return exp_retours_tout();
        if (preg_match('#^/expansions/(\d+)/retours(?:/([a-z]+))?$#', $path, $r)) {
            $x = (int) $r[1]; $act = $r[2] ?? '';
            if ($act === '' && $method === 'GET') return exp_retours($x);
            if ($method === 'POST' && $act === 'classer') return exp_retour_classer($x, $b);
            if ($method === 'POST' && $act === 'bien') return exp_retour_bien($x, $b);
            if ($method === 'POST' && $act === 'repondre') return exp_retour_repondre($x, $b);
        }
        if ($method === 'POST' && preg_match('#^/expansions/(\d+)/biens/(\d+)$#', $path, $r)) return exp_bien_decider((int) $r[1], (int) $r[2], $b);
        return null;
    }
    if (!preg_match('#^/expansions/(\d+)(/[a-z/]+)?$#', $path, $m)) return null;
    $id = (int) $m[1]; $suite = $m[2] ?? '';
    if ($suite === '' && $method === 'GET') { $e = exp_lire($id); return $e ? ['expansion' => $e] : ['error' => 'introuvable', 'code' => 404]; }
    if ($suite === '' && $method === 'PUT') return exp_maj($id, $b);
    if ($suite === '' && $method === 'DELETE') {
        $e = exp_lire($id);
        if ($e && !empty($e['meta']['campaignId'])) return ['error' => 'meta', 'message' => 'Une publicité existe chez Meta : archivez le point plutôt que de le supprimer.', 'code' => 409];
        db()->prepare('DELETE FROM crm_expansion_agences WHERE expansion_id = ?')->execute([$id]);
        db()->prepare('DELETE FROM crm_expansions WHERE id = ?')->execute([$id]);
        return ['ok' => true];
    }
    if ($suite === '/agences' && $method === 'POST') return exp_agences($id, $b);
    if ($suite === '/meta' && $method === 'POST') return exp_meta_creer($id, $qui);
    if ($suite === '/meta/statut' && $method === 'POST') return exp_meta_statut($id, !empty($b['actif']));
    if ($suite === '/meta/lire' && $method === 'POST') return exp_meta_lire($id);
    if ($suite === '/suivi' && $method === 'GET') return exp_suivi($id);
    if ($suite === '/potentiel' && $method === 'GET') return exp_potentiel($id);
    return null;
}
