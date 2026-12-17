<?php
declare(strict_types=1);

/*
 * MODULE FORMATION — LE MANUEL « L'ÉQUIPE IA » (05/12/2026).
 *
 * Sam : « faire un nouveau document dans les documents de formation dédié aux AI agents : une page générale pour
 * expliquer le fonctionnement, une page par agent pour expliquer ce qu'il fait (analyse, action…) ». Ses réponses du
 * même jour : un 7e manuel du catalogue des manuels ; « pour tout le monde » (ce que l'agent fait au siège avec ce qu'il
 * fait pour le magasin) ; français et néerlandais ; « un tableau avec ce que les assistants ont comme fonction principale
 * et ce qu'ils doivent faire » ; la routine du matin publie seule un changement de fait.
 *
 * Le manuel n'a PAS de texte à lui : il se lit là où les agents sont réglés, à chaque ouverture.
 *   - Troop (les douze postes : la fiche à sa dernière version validée, les questions du back office, leurs points, leurs
 *     poids, l'échelle des humeurs) : son entrée de SERVEUR À SERVEUR, op « manuel » (trooper/src/equipe_boutique.php),
 *     par agtTroopAppel (panel/src/assistant_agents.php : jeton de service des portails, jamais ses tables `ai_tro_`) ;
 *   - le dashboard du magasin (ce que chaque agent suit, ses trois questions toutes prêtes, l'« à faire » d'une question
 *     et la page qui agit) : AGT_AGENTS, agtRegle, AGT_A_FAIRE_MAX (panel/src/assistant_agents.php) ; le rapport propre
 *     au magasin de quelques agents : AGT_RAPPORTS et les lignes d'assistant_rapports.php ;
 *   - le Spécialiste vente et les offres : les constantes d'offres_agent.php (panel/src).
 * Un point haut changé au back office de Troop est donc au manuel à la lecture suivante (gardée EIA_GARDE secondes).
 *
 * Le néerlandais : une traduction par texte français, mot pour mot — le semis data/formation/equipe-ia/nl.json, puis la
 * table for_equipe_ia_texte, écrite par la routine du matin (PUT). Un texte sans traduction se lit en français ; la
 * réponse les nomme (`aTraduire`) pour que la routine les traduise.
 *
 *  for_equipe_ia_texte   cle (sha1 du français), fr, nl, par, maj_le ; la ligne « passe » : la dernière passe de la routine
 *
 * Routes :
 *   GET /formation/equipe-ia            — le manuel (ouvert aux magasins, ACCES_FRANCHISE) ; ?rafraichir=1 relit Troop
 *   PUT /formation/equipe-ia/textes     — {textes: [{fr, nl}], par} : les traductions, et la date de la passe (au siège)
 */

const EIA_GARDE = 600;            // secondes : la réponse de Troop gardée (la mesure d'une humeur l'est aussi 10 minutes)
const EIA_TEXTE_MAX = 600;        // caractères d'un texte traduit
const EIA_TEXTES_MAX = 400;       // traductions par envoi

function ensureEquipeIa(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    Db::exec('CREATE TABLE IF NOT EXISTS for_equipe_ia_texte ('
        . 'cle VARCHAR(40) NOT NULL PRIMARY KEY,'
        . 'fr TEXT NOT NULL,'
        . 'nl TEXT NOT NULL,'
        . 'par VARCHAR(120) NULL,'
        . 'maj_le DATETIME NOT NULL'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

function eiaRoute(string $method, string $path): ?array
{
    if ($method === 'GET' && $path === '/formation/equipe-ia') { return ep_eia_manuel(!empty($_GET['rafraichir'])); }
    if ($method === 'PUT' && $path === '/formation/equipe-ia/textes') { return wr_eia_textes(); }
    return null;
}

function eiaSiege(): bool
{
    if (function_exists('accesMode') && accesMode() === 'ouvert') { return true; }
    $id = function_exists('accesIdentite') ? accesIdentite() : null;
    return is_array($id) && ($id['role'] ?? '') === 'siege';
}

/* ---------------------------------------------------------------------------
 * Troop, lu de serveur à serveur, gardé dix minutes
 * ------------------------------------------------------------------------- */
/** Le dossier privé du cockpit (hors du site, que la livraison ne touche pas), sous equipe-ia/. */
function eiaDossier(): ?string
{
    static $d = false;
    if ($d !== false) { return $d; }
    $cfg = method_exists('Db', 'config') ? (string) (Db::config()['prive'] ?? '') : '';
    foreach (array_filter([$cfg, getenv('COCKPIT_PRIVE') ?: '', '/var/lib/consulant_bo/prive', dirname(__DIR__, 2) . '/var/prive']) as $c) {
        $f = rtrim($c, '/') . '/equipe-ia';
        if ((is_dir($f) || @mkdir($f, 0700, true)) && is_writable($f)) { return $d = $f; }
    }
    return $d = null;
}

/**
 * La réponse « manuel » de Troop : ['troop' => …, 'lu' => quand (temps Unix), 'ancien' => bool]. Gardée EIA_GARDE secondes ;
 * Troop muet : la dernière réponse lue, dite ancienne. Jamais lue : null. $appel : la demande à Troop (une doublure dans
 * les tests), $dossier : où la garder.
 */
function eiaTroop(bool $frais = false, ?callable $appel = null, ?string $dossier = null): ?array
{
    $dossier ??= eiaDossier();
    $f = $dossier !== null ? $dossier . '/manuel.json' : null;
    $garde = $f !== null && is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    $garde = is_array($garde) && is_array($garde['troop']['postes'] ?? null) ? $garde : null;
    if (!$frais && $garde !== null && (int) ($garde['lu'] ?? 0) > time() - EIA_GARDE) { return ['troop' => $garde['troop'], 'lu' => (int) $garde['lu'], 'ancien' => false]; }
    $appel ??= static fn (array $corps): array => function_exists('agtTroopAppel') ? agtTroopAppel($corps, 8) : [0, null];
    [$code, $j] = $appel(['op' => 'manuel', 'client' => defined('AGT_CLIENT') ? AGT_CLIENT : 'atelier-by']);
    if ($code === 200 && is_array($j) && is_array($j['postes'] ?? null) && $j['postes'] !== []) {
        if ($f !== null) { @file_put_contents($f, json_encode(['troop' => $j, 'lu' => time()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX); }
        return ['troop' => $j, 'lu' => time(), 'ancien' => false];
    }
    return $garde !== null ? ['troop' => $garde['troop'], 'lu' => (int) $garde['lu'], 'ancien' => true] : null;
}

/* ---------------------------------------------------------------------------
 * Le manuel, assemblé
 * ------------------------------------------------------------------------- */
/** Un nombre de Troop tel qu'il part : entier quand il l'est (15, pas 15.0). */
function eiaNombre(mixed $v): int|float|null
{
    if (!is_numeric($v)) { return null; }
    $f = (float) $v;
    return $f == floor($f) && abs($f) < 1e9 ? (int) $f : round($f, 2);
}

/** Ce qui part quand un contrôle répond non (ou oui) : {cas, action, a}, ou null. */
function eiaAlerte(array $q): ?array
{
    foreach (['non' => 'si_non', 'oui' => 'si_oui'] as $cas => $k) {
        $a = $q[$k] ?? null;
        if (is_array($a) && in_array($a['action'] ?? '', ['notification', 'sms'], true)) {
            return ['cas' => $cas, 'action' => (string) $a['action'], 'a' => in_array($a['a'] ?? '', ['pdg', 'franchise', 'numero'], true) ? (string) $a['a'] : 'pdg'];
        }
    }
    return null;
}

/** Une question d'un poste, pour le manuel : dite au magasin et au siège, ses points, son poids, et l'« à faire » du magasin. */
function eiaQuestion(array $q): array
{
    $regle = function_exists('agtRegle') ? agtRegle($q) : ['', '', ''];
    $faire = null;
    if (is_array($regle) && (string) ($regle[0] ?? '') !== '') { $faire = ['texte' => (string) $regle[0], 'bouton' => (string) ($regle[2] ?? '')]; }
    elseif (is_array($regle) && (string) ($regle[2] ?? '') !== '') { $faire = ['texte' => '', 'bouton' => (string) $regle[2]]; }   // une question ajoutée au back office : la page seule
    $heure = (string) ($q['heure'] ?? '');
    return ['sorte' => ($q['sorte'] ?? '') === 'ouinon' ? 'ouinon' : 'chiffre',
        'texte' => trim((string) ($q['boutique'] ?? $q['question'] ?? '')), 'siege' => trim((string) ($q['question'] ?? '')),
        'haut' => eiaNombre($q['haut'] ?? null), 'bas' => eiaNombre($q['bas'] ?? null), 'unite' => trim((string) ($q['unite'] ?? '')),
        'poids' => eiaNombre($q['poids'] ?? null), 'objectif' => !empty($q['objectif']),
        'pourMagasin' => $regle !== null, 'faire' => $faire,
        'heure' => preg_match('/^\d\d:\d\d$/', $heure) === 1 ? $heure : '', 'previent' => eiaAlerte($q)];
}

/** Ce que le Spécialiste vente fait seul sur les offres du magasin (panel/src/offres_agent.php), ou null. */
function eiaOffres(): ?array
{
    if (!defined('OA_JOURS_SMS')) { return null; }
    return ['modes' => array_values(OA_MODES), 'relanceSms' => OA_JOURS_SMS, 'relanceMail' => OA_JOURS_MAIL, 'appel' => OA_JOURS_APPEL,
        'de' => OA_HEURE_DEBUT, 'a' => OA_HEURE_FIN, 'margeEvenement' => OA_MARGE_EVENEMENT];
}

/**
 * Le rapport propre au magasin qu'un agent lit au clic (panel/src/assistant_rapports.php, AGT_RAPPORTS) : les libellés de
 * ses lignes, tels que l'écran les montre. Demandés au dashboard lui-même, sans aucune source (chaque ligne dit alors
 * « pas lu ») : rien n'est recopié ici. Un agent sans rapport : [].
 */
function eiaRapportMagasin(string $id): array
{
    if (!defined('AGT_RAPPORTS') || !in_array($id, AGT_RAPPORTS, true) || !function_exists('agrVente')) { return []; }
    try {
        $now = time();
        $lignes = match ($id) {
            'specialiste-vente' => array_merge(agrVente(null, null, $now)['lignes'] ?? [], agrVenteBureaux(null, null, null, null, null, $now)['lignes'] ?? []),
            'specialiste-marketing' => agrMarketing(null, null, null, null, date('Y-m-d', $now))['lignes'] ?? [],
            'controle-qualite' => agrQualite(null)['lignes'] ?? [],
            'formateur' => agrFormation(null)['lignes'] ?? [],
            // Le Directeur financier (impayés des entreprises, 09/12/2026) : sans source il n'a qu'une ligne « pas lu » ;
            // lu poste allumé, avec des chiffres neutres, il montre toutes les lignes de l'écran (seuls les libellés restent).
            'directeur-financier' => agrFinancier(['mode' => 1, 'connu' => true, 'modes' => [], 'delais' => [],
                'chiffres' => ['echues' => ['n' => 0], 'aValider' => 0, 'aAppeler' => 0, 'envoyes7' => 0, 'payes30' => ['n' => 0], 'suspendues' => 1]])['lignes'] ?? [],
            default => [],
        };
    } catch (Throwable $e) { return []; }
    $l = array_map(static fn ($x): string => is_array($x) ? trim((string) ($x['libelle'] ?? '')) : '', $lignes);
    return array_values(array_unique(array_filter($l, static fn (string $x): bool => $x !== '')));
}

/**
 * Le manuel, d'après la réponse de Troop : les agents dans l'ordre de la rangée du dashboard (AGT_AGENTS), puis les postes
 * que Troop a en plus. Fonction pure : rien n'est lu ici.
 */
function eiaAssembler(array $troop): array
{
    $connus = defined('AGT_AGENTS') ? AGT_AGENTS : [];
    $slugs = is_array($troop['slugs'] ?? null) ? $troop['slugs'] : [1 => 'tres-content', 2 => 'content', 3 => 'neutre', 4 => 'pas-content', 5 => 'pas-content-du-tout'];
    $portraits = defined('AGT_PORTRAITS') ? AGT_PORTRAITS : '/trooper/';
    $parId = [];
    foreach ((array) ($troop['postes'] ?? []) as $p) { if (is_array($p) && is_string($p['id'] ?? null)) { $parId[$p['id']] = $p; } }
    $ordre = array_values(array_unique(array_merge(array_values(array_intersect(array_keys($connus), array_keys($parId))), array_keys($parId))));
    $agents = [];
    foreach ($ordre as $id) {
        $p = $parId[$id];
        $c = $connus[$id] ?? null;
        $code = (string) ($p['code'] ?? ($c['code'] ?? ''));
        $nomTroop = trim((string) ($p['nom'] ?? ''));
        $rapport = array_values(array_filter(array_map('strval', (array) ($p['rapport'] ?? [])), static fn (string $l): bool => trim($l) !== ''));
        $titre = $rapport !== [] && str_ends_with(rtrim($rapport[0]), ':') ? trim(rtrim(rtrim(array_shift($rapport)), ':')) : '';
        $images = [];
        foreach ([1, 2, 3, 4, 5] as $h) { $images[$h] = $portraits . sprintf('metiers/trooper_M04-direction_%s_%s_H%d-%s.svg', $code, $id, $h, (string) ($slugs[$h] ?? $slugs[(string) $h] ?? '')); }
        $echelle = [];
        foreach ([1, 2, 3, 4, 5] as $h) { $e = $p['echelle'][$h] ?? $p['echelle'][(string) $h] ?? []; $echelle[$h] = ['de' => eiaNombre($e['de'] ?? null), 'a' => eiaNombre($e['a'] ?? null)]; }
        $agents[] = ['id' => $id, 'code' => $code,
            'nom' => function_exists('agtNomCourt') ? agtNomCourt($nomTroop, (string) ($c['nom'] ?? $id)) : ($nomTroop !== '' ? $nomTroop : $id),
            'fonction' => (string) ($c['fonction'] ?? ''), 'suit' => trim((string) ($p['suit'] ?? '')),
            'moteur' => (string) ($c['moteur'] ?? 'coach'), 'demandes' => array_values((array) ($c['questions'] ?? [])),
            'portraits' => $images, 'version' => (int) ($p['version'] ?? 0),
            'mission' => trim((string) ($p['mission'] ?? '')),
            'doit' => array_values(array_map('strval', (array) ($p['responsabilites'] ?? []))),
            'limites' => trim((string) ($p['limites'] ?? '')),
            'questions' => array_values(array_map('eiaQuestion', array_filter((array) ($p['questions'] ?? []), 'is_array'))),
            'siege' => ['controles' => array_values(array_map('strval', (array) ($p['controles'] ?? []))), 'rapportTitre' => $titre, 'rapport' => $rapport],
            'echelle' => $echelle,
            'offres' => $id === 'specialiste-vente' ? eiaOffres() : null,
            'rapportMagasin' => eiaRapportMagasin($id)];
    }
    $humeurs = [];
    foreach ([1, 2, 3, 4, 5] as $h) { $humeurs[$h] = (string) ($troop['humeurs'][$h] ?? $troop['humeurs'][(string) $h] ?? (defined('AGT_HUMEURS') ? AGT_HUMEURS[$h] : '')); }
    return ['agents' => $agents, 'humeurs' => $humeurs,
        'garde' => (int) ($troop['garde'] ?? EIA_GARDE), 'pente' => eiaNombre($troop['pente'] ?? 30) ?? 30,
        'aFaireMax' => defined('AGT_A_FAIRE_MAX') ? AGT_A_FAIRE_MAX : 3];
}

/**
 * Tous les textes français du manuel qui viennent des réglages et qu'il faut traduire, sans doublon. Ce que l'écran du
 * dashboard montre en français reste en français, entre guillemets (les trois questions toutes prêtes d'un agent, le
 * libellé d'un bouton) : comme dans les autres manuels. Le nom d'un agent, lui, se traduit (Sam, 05/12/2026).
 */
function eiaTextes(array $doc): array
{
    $t = array_values((array) ($doc['humeurs'] ?? []));
    foreach ((array) ($doc['agents'] ?? []) as $a) {
        array_push($t, $a['nom'], $a['fonction'], $a['suit'], $a['mission'], $a['limites'], $a['siege']['rapportTitre'], ...$a['doit'], ...$a['siege']['controles'], ...$a['siege']['rapport']);
        foreach ($a['questions'] as $q) { array_push($t, $q['texte'], $q['siege'], $q['unite'], (string) ($q['faire']['texte'] ?? '')); }
    }
    return array_values(array_unique(array_filter(array_map(static fn ($x): string => trim((string) $x), $t), static fn (string $x): bool => $x !== '' && preg_match('/\p{L}{2}/u', $x) === 1)));
}

/* ---------------------------------------------------------------------------
 * Le néerlandais
 * ------------------------------------------------------------------------- */
function eiaCle(string $fr): string { return sha1(trim($fr)); }

/** Le semis des traductions (data/formation/equipe-ia/nl.json) : {français: néerlandais}. */
function eiaSemis(?string $fichier = null): array
{
    $j = json_decode((string) @file_get_contents($fichier ?? __DIR__ . '/../data/formation/equipe-ia/nl.json'), true);
    $t = is_array($j) && is_array($j['textes'] ?? null) ? $j['textes'] : [];
    return array_filter($t, static fn ($nl, $fr): bool => is_string($fr) && is_string($nl) && trim($nl) !== '', ARRAY_FILTER_USE_BOTH);
}

/** Les traductions en vigueur : le semis, puis celles de la table (elles priment), et la dernière passe de la routine. */
function eiaTraductions(): array
{
    $nl = eiaSemis();
    $passe = null;
    try {
        ensureEquipeIa();
        foreach (Db::rows('SELECT cle, fr, nl, par, maj_le FROM for_equipe_ia_texte') as $r) {
            if ($r['cle'] === 'passe') { $passe = ['le' => (string) $r['maj_le'], 'par' => (string) ($r['par'] ?? ''), 'resume' => (string) $r['fr']]; continue; }
            if (trim((string) $r['nl']) !== '') { $nl[(string) $r['fr']] = (string) $r['nl']; }
        }
    } catch (Throwable $e) { /* la table illisible : le semis seul */ }
    return [$nl, $passe];
}

/** GET /formation/equipe-ia → {agents, humeurs, garde, pente, aFaireMax, nl, aTraduire, passe, luLe, ancien}. */
function ep_eia_manuel(bool $frais = false): array
{
    $t = eiaTroop($frais);
    if ($t === null) { http_response_code(503); return ['error' => 'Troop ne répond pas : le manuel de l’équipe est illisible pour l’instant.']; }
    $doc = eiaAssembler($t['troop']);
    [$tous, $passe] = eiaTraductions();
    $nl = []; $manque = [];
    foreach (eiaTextes($doc) as $fr) { if (isset($tous[$fr])) { $nl[$fr] = $tous[$fr]; } else { $manque[] = $fr; } }
    return $doc + ['nl' => (object) $nl, 'aTraduire' => $manque, 'passe' => $passe, 'luLe' => date('c', $t['lu']), 'ancien' => $t['ancien']];
}

/**
 * PUT /formation/equipe-ia/textes {textes: [{fr, nl}], par, resume} → {ok, ecrits, passe}. La routine du matin : les
 * traductions des textes nouveaux, et la date de sa passe (même sans rien à traduire : `textes` vide). Au siège.
 */
function wr_eia_textes(): array
{
    if (!eiaSiege()) { http_response_code(403); return ['error' => 'réservé au siège']; }
    $in = function_exists('body') ? body() : (json_decode((string) file_get_contents('php://input'), true) ?: []);
    $textes = $in['textes'] ?? [];
    if (!is_array($textes) || count($textes) > EIA_TEXTES_MAX) { http_response_code(422); return ['error' => 'textes : une liste de {fr, nl}, ' . EIA_TEXTES_MAX . ' au plus']; }
    $lignes = [];
    foreach ($textes as $i => $x) {
        $fr = is_array($x) && is_string($x['fr'] ?? null) ? trim($x['fr']) : '';
        $nl = is_array($x) && is_string($x['nl'] ?? null) ? trim($x['nl']) : '';
        if ($fr === '' || $nl === '' || mb_strlen($fr) > EIA_TEXTE_MAX || mb_strlen($nl) > EIA_TEXTE_MAX) { http_response_code(422); return ['error' => 'texte ' . ($i + 1) . ' : fr et nl, ' . EIA_TEXTE_MAX . ' caractères au plus chacun']; }
        $lignes[] = [$fr, $nl];
    }
    $par = mb_substr(trim((string) ($in['par'] ?? '')), 0, 120) ?: 'Siège';
    $resume = mb_substr(trim((string) ($in['resume'] ?? '')), 0, 600);
    ensureEquipeIa();
    $maintenant = date('Y-m-d H:i:s');
    foreach ($lignes as [$fr, $nl]) {
        Db::exec('DELETE FROM for_equipe_ia_texte WHERE cle = ?', [eiaCle($fr)]);
        Db::exec('INSERT INTO for_equipe_ia_texte (cle, fr, nl, par, maj_le) VALUES (?, ?, ?, ?, ?)', [eiaCle($fr), $fr, $nl, $par, $maintenant]);
    }
    Db::exec("DELETE FROM for_equipe_ia_texte WHERE cle = 'passe'");
    Db::exec("INSERT INTO for_equipe_ia_texte (cle, fr, nl, par, maj_le) VALUES ('passe', ?, '', ?, ?)", [$resume, $par, $maintenant]);
    return ['ok' => true, 'ecrits' => count($lignes), 'passe' => ['le' => $maintenant, 'par' => $par, 'resume' => $resume]];
}
