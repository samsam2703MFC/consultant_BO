<?php
// ============================================================================
//  Trooper — les FILMS AU TRAIT du community manager (01/01/2027).
//
//  Sam, 1er message du 01/01/2027 : « Dans le Community Manager, toutes les nouveautés réalisées avec Higgsfield pour la
//  génération de vidéos avec les illustrations animées comme dans Red Bull. Rajoute tout ça dans le Community Manager
//  Trooper Agent. » Puis, sur la maquette : « Oui, fais le lot 1 ».
//  La conception : docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md (§4 a).
//
//  CE QUE C'EST. Un film au trait, ce sont les ILLUSTRATIONS du design system animées comme sous un crayon, sur le fond
//  crème de la marque, avec les polices de la maison. Le moteur est celui des écrans des magasins (la régie : dossier
//  signage/, public/js/scenes.js), le même qui dessine les films en scènes et les stories. Troop ne dessine rien
//  lui-même : il COMPOSE une scène (des calques : trait, texte, photo) et la régie la rend en MP4 1080 × 1920.
//
//  CE QUE ÇA NE FAIT PAS. Le produit n'est jamais redessiné ni déformé (règle de Sam du 27/12/2026) : un film au trait
//  montre les illustrations de la marque, et le jour où on pose une vraie photo, c'est la vraie photo, posée telle
//  quelle. Le décor IA (Higgsfield) n'est pas de ce lot : il viendra avec sa clé et ses crédits (lot 4 de la spec).
//  Rien n'est publié ici : le film est rendu, rangé par la régie, et montré au PDG. C'est lui qui décide de la suite.
//
//  LES OUTILS (fonction `films` de TR_FONCTIONS, SENSIBLE : fermée par défaut, ouverte au back office → Accès) :
//   - `modele_film`   : les modèles éprouvés (la scène complète, en JSON), les illustrations que la régie sert, les
//                       couleurs et les polices admises. Sans nom : la liste et le vocabulaire.
//   - `essayer_film`  : la régie rend TROIS INSTANTS du film (début, milieu, fin) et les rend à Claude en IMAGES ;
//                       rien n'est créé, trois essais au plus.
//   - `preparer_film` : la scène part à la régie, qui rend le MP4 1080 × 1920 et sa version légère 720 × 1280 pour
//                       Facebook ; une action `film` garde le tout. Rien n'est publié.
//
//  PAR OÙ. La régie, sur ce serveur, par deux routes INTERNES (elle ne les ouvre qu'aux demandes venues de ce serveur,
//  jamais par Apache) : `POST /api/v1/films-trait/apercus`, `POST /api/v1/films-trait` et `GET /api/v1/films-trait/<id>`
//  (signage/server/api.js). Aucun secret, aucune voie d'authentification nouvelle.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_FILM_OUTILS = ['modele_film', 'essayer_film', 'preparer_film'];
const TR_FILM_ESSAIS = 3;            // le film essayé, vu, corrigé : trois fois au plus dans une question
const TR_FILM_DUREE_MAX = 20;        // secondes (la régie accepte 40 ; un film de marque est court)
const TR_FILM_SCENES_MAX = 6;
const TR_FILM_ATTENTE = 150;         // secondes d'attente du rendu (la régie s'arrête elle-même à 120 s)
const TR_FILM_W = 1080;
const TR_FILM_H = 1920;

/** La palette de la marque, telle que la régie la connaît (signage/public/js/palette.js) : id => [nom, hex]. */
const TR_FILM_COULEURS = [
    'encre' => ['Encre', '#232220'], 'rubis' => ['Rubis', '#8D1D2C'], 'terre' => ['Terre', '#6E4A2B'],
    'caramel' => ['Caramel', '#C97B4A'], 'or' => ['Or', '#B8860B'], 'vert' => ['Vert', '#2E6E4E'],
    'gris' => ['Gris', '#8A847C'], 'lin' => ['Lin', '#E7E1D8'], 'sable' => ['Sable', '#EFE9E0'],
    'creme' => ['Crème', '#FBF8F2'], 'fond' => ['Fond des écrans', '#F5EFE4'], 'blanc' => ['Blanc', '#FFFFFF'],
];
/** Le noir est dans la palette de la régie ; il est INTERDIT ici — règle de Sam : pas de noir sur un visuel. */
const TR_FILM_NOIR = '#000000';

const TR_FILM_POLICES = ['title', 'hand', 'gotham'];

/**
 * LE DÉCOR IA (back office → Budget, carte « Les décors IA des films », 01/01/2027, lot 2 de la spec ; maquette validée
 * `docs/maquettes/films-au-trait/5-budget-apres.png`). Le film au trait ne coûte rien : l'illustration, le texte et le
 * rendu MP4 sont faits par la régie. Seul le décor est payant, en crédits Higgsfield. Les plafonds sont en CRÉDITS par
 * mois, **fermés par défaut** (0) : tant qu'ils le sont, aucun décor ne part et le calque décor reste vide — le film au
 * trait sort quand même. La génération elle-même est le lot 4 : elle attend une clé et des crédits.
 */
const TR_FILM_DECOR_DEFAUT = ['reseau' => '0', 'magasin' => '0', 'duree' => '4'];
const TR_FILM_DECOR_DUREE_MIN = 2;
const TR_FILM_DECOR_DUREE_MAX = 10;
const TR_FILM_DECOR_GENRE = 'decor';   // le genre des lignes d'ai_tro_btq_depenses : des crédits, jamais des euros

/** Un réglage du décor IA : `films.decor_<clé>`. */
function tr_film_decor(string $cle): string {
    return (string) tr_reglage("films.decor_$cle", TR_FILM_DECOR_DEFAUT[$cle] ?? '');
}

/** Les décors IA générés ce mois-ci, en crédits (genre `decor`, jamais compté au budget en euros des boutiques). */
function tr_film_decors_du_mois(): float {
    $d = tr_val("SELECT COALESCE(SUM(reel), 0) FROM ai_tro_btq_depenses WHERE genre = ? AND statut = 'engage' AND cree >= ?",
        [TR_FILM_DECOR_GENRE, date('Y-m-01 00:00:00')]);
    return round((float) $d, 2);
}

/**
 * Ce que le back office montre de la carte : les plafonds en crédits, la durée d'un décor, les décors de ce mois et le
 * solde chez Higgsfield tel qu'il a été relevé (`films.decor_solde`, `films.decor_solde_le`). Le solde n'est pas lu en
 * direct : il n'y a ni clé ni crédits (vérifié le 01/01/2027), comme le solde Anthropic que le PDG relève à la Console.
 */
function tr_film_decor_etat(): array {
    return [
        'reseau' => tr_film_decor('reseau'), 'magasin' => tr_film_decor('magasin'), 'duree' => tr_film_decor('duree'),
        'mois' => tr_film_decors_du_mois(), 'ouvert' => (float) tr_film_decor('reseau') > 0,
        'solde' => (string) tr_reglage('films.decor_solde', ''), 'solde_le' => (string) tr_reglage('films.decor_solde_le', ''),
    ];
}
const TR_FILM_GESTES = ['aucun', 'trace', 'bouillon'];
const TR_FILM_ANIMS_IN = ['none', 'hand', 'type', 'fade', 'slideUp', 'slideLeft'];
const TR_FILM_ANIMS_OUT = ['none', 'fade'];

/** L'adresse de la régie sur ce serveur : réglage `film.regie_url`, sinon l'environnement, sinon son service. */
function tr_film_regie_base(): string {
    $r = trim((string) tr_reglage('film.regie_url', ''));
    if ($r === '') $r = trim((string) (getenv('TROOPER_SIGNAGE_URL') ?: ''));
    return rtrim($r !== '' ? $r : 'http://127.0.0.1:8080/signage', '/');
}

/** @var null|callable(string,string,?array,int):array{0:int,1:array} Pour les tests : remplace l'appel HTTP. */
$GLOBALS['tr_film_transport'] = null;

/** Une route de l'API de la régie, en JSON. Rend [code HTTP, réponse décodée]. */
function tr_film_regie(string $methode, string $chemin, ?array $json = null, int $timeout = 60): array {
    if (is_callable($GLOBALS['tr_film_transport'] ?? null)) return ($GLOBALS['tr_film_transport'])($methode, $chemin, $json, $timeout);
    $ch = curl_init(tr_film_regie_base() . $chemin);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CUSTOMREQUEST => $methode];
    if ($json !== null) {
        $opt[CURLOPT_POSTFIELDS] = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $opt[CURLOPT_HTTPHEADER] = ['content-type: application/json'];
    }
    curl_setopt_array($ch, $opt);
    if (function_exists('tr_curl_vivant')) tr_curl_vivant($ch);
    $r = curl_exec($ch);
    $code = $r === false ? 0 : (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = $r === false ? curl_error($ch) : '';
    curl_close($ch);
    if ($r === false) return [0, ['error' => 'la régie ne répond pas : ' . $err]];
    $j = json_decode((string) $r, true);
    return [$code, is_array($j) ? $j : ['error' => mb_substr((string) $r, 0, 300)]];
}

// ---------------------------------------------------------------------------
//  Les modèles
// ---------------------------------------------------------------------------

/** Les modèles éprouvés : un nom => [ce que c'est, le fichier]. Ils vivent dans trooper/films/modeles/. */
const TR_FILM_MODELES = [
    'trait-produit' => "La série au trait : l'illustration du produit se dessine sous le crayon, une phrase manuscrite dessous, puis le logo. C'est le film de démonstration du 01/01/2027.",
    'trait-annonce' => "Une annonce : un titre en Vank, la raison en Gotham, un trait en accent, le logo. Pour une nouveauté, un événement, une ouverture.",
];

function tr_film_modele_fichier(string $nom): string { return dirname(__DIR__) . '/films/modeles/' . $nom . '.json'; }

/** L'outil `modele_film`. Sans nom : la liste, les illustrations, les couleurs, les polices et la forme d'une scène. */
function tr_film_modele(array $in): array {
    $nom = trim((string) ($in['nom'] ?? ''));
    if ($nom !== '') {
        if (!isset(TR_FILM_MODELES[$nom])) return ['modèle inconnu : ' . $nom . ' (' . implode(', ', array_keys(TR_FILM_MODELES)) . ')', true];
        $f = tr_film_modele_fichier($nom);
        if (!is_file($f)) return ["modèle « $nom » absent du serveur : préviens le PDG", true];
        return ["Modèle « $nom » — " . TR_FILM_MODELES[$nom] . "\nPars de là, change ses textes, son illustration et ses couleurs, garde sa forme.\n\n"
            . (string) file_get_contents($f), false];
    }
    [$code, $j] = tr_film_regie('GET', '/api/v1/films-trait/traits', null, 10);
    $traits = $code === 200 ? (array) ($j['traits'] ?? []) : [];
    $l = "LES MODÈLES (modele_film avec un nom : la scène complète, en JSON) :\n";
    foreach (TR_FILM_MODELES as $n => $d) $l .= "- $n : $d\n";
    $l .= "\nLES DESSINS AU TRAIT que la régie sert (le `src` d'un calque « trait ») :\n";
    $l .= $traits ? implode("\n", array_map(static fn($t) => '- ' . $t['src'] . ' (' . $t['nom'] . ')', $traits))
        : "- (la régie n'a pas répondu : " . mb_substr((string) ($j['error'] ?? "HTTP $code"), 0, 160) . ')';
    $l .= "\n\nLES COULEURS (et rien d'autre ; le NOIR est interdit) :\n"
        . implode("\n", array_map(static fn($k, $c) => "- $k : {$c[1]} ({$c[0]})", array_keys(TR_FILM_COULEURS), TR_FILM_COULEURS));
    $l .= "\n\nLES POLICES : title (GC Vank, les titres, écrits en capitales), hand (Playwrite NZ, la manuscrite), gotham (Gotham, le texte courant).";
    $l .= "\n\nLA FORME D'UNE SCÈNE :\n" . TR_FILM_FORME;
    return [$l, false];
}

/** La forme d'une scène, telle que la régie la normalise (signage/public/js/scenes.js). */
const TR_FILM_FORME = <<<'TXT'
Un film = une liste de scènes. Une scène = { "dur": secondes, "bg": couleur du fond, "layers": [calques] }.
L'écran est en PORTRAIT, 1080 × 1920 (un téléphone). Une scène dure de 2 à 5 secondes : au-delà, on s'ennuie.
Un calque est de l'une de ces sortes :
- TRAIT (le cœur du film au trait) :
  { "kind": "trait", "src": "assets/cake.png", "color": "#8D1D2C", "geste": "trace|bouillon|aucun",
    "gesteDur": 2.1, "x": 50, "y": 30, "scale": 70, "anim": { "in": "none", "start": 0 } }
  Le dessin ne sert que de MASQUE : sa couleur vient de `color`. `trace` le fait apparaître comme sous un crayon en
  `gesteDur` secondes ; `bouillon` le fait trembler comme un dessin animé à la main.
  scale : sa taille, en % (100 = toute la largeur ou toute la hauteur, selon sa forme).
  x / y : sa place DANS L'ESPACE QUI RESTE, en % — 0 = collé en haut / à gauche, 50 = centré, 100 = collé en bas /
  à droite. Un dessin qui prend toute la place (scale 100) ne bouge donc plus : x et y ne servent qu'au reste.
- TEXTE :
  { "kind": "text", "text": "…", "font": "title|hand|gotham", "size": 56, "color": "#8D1D2C",
    "box": { "x": 8, "y": 70, "w": 84, "h": 14 }, "align": "left|center|right",
    "anim": { "in": "hand|type|fade|slideUp|slideLeft|none", "start": 1.2, "inDur": 1.5, "out": "fade", "outAt": 4 } }
  box : le cadre du texte en % de l'écran — x / y son coin haut-gauche, w / h sa largeur et sa hauteur. Le texte s'y
  replie tout seul et s'y aligne (align). size : la taille des lettres, pour une largeur de référence de 1080.
  Deux cadres qui se chevauchent donnent deux textes l'un sur l'autre : laisse-leur chacun sa bande.
- PHOTO (le logo, une vraie photo) :
  { "kind": "photo", "src": "assets/logo.png", "fit": "contain", "x": 50, "y": 86, "scale": 30,
    "anim": { "in": "fade", "start": 3 } }
  Même x / y / scale que le trait. Le logo de la marque : « assets/logo.png », en bas, scale 30 environ.
Les `src` : « assets/… » (les dessins et le logo de la régie) et « media/… » (sa médiathèque). Rien d'autre ne passe.
L'ordre des calques est celui du dessin : le premier est dessiné en premier, donc DESSOUS.
TXT;

// ---------------------------------------------------------------------------
//  La vérification : les règles de la maison, avant la régie
// ---------------------------------------------------------------------------

/** Les scènes d'une entrée d'outil, nettoyées en tableau PHP. */
function tr_film_scenes($v): array {
    if (is_string($v)) { $d = json_decode($v, true); $v = is_array($d) ? $d : []; }
    if (is_object($v)) $v = (array) json_decode((string) json_encode($v), true);
    return is_array($v) ? array_values(array_filter($v, 'is_array')) : [];
}

/**
 * Ce que le serveur refuse, avant même d'appeler la régie : les règles de la marque.
 * Rend la liste des reproches (vide = bon). La régie, elle, écarte en plus tout ce qui n'est pas d'elle.
 */
function tr_film_verifier(array $scenes): array {
    $mal = [];
    if (!$scenes) return ['aucune scène : un film, c\'est au moins une scène'];
    if (count($scenes) > TR_FILM_SCENES_MAX) $mal[] = 'trop de scènes (' . TR_FILM_SCENES_MAX . ' au plus)';
    $hexs = array_map(static fn($c) => strtoupper($c[1]), array_values(TR_FILM_COULEURS));
    $couleur = static function (string $quoi, $v) use ($hexs, &$mal): void {
        $h = strtoupper(trim((string) $v));
        if ($h === '') return;
        if ($h === TR_FILM_NOIR) { $mal[] = "$quoi : le noir est interdit sur un visuel de la marque"; return; }
        if (!in_array($h, $hexs, true)) $mal[] = "$quoi : $h n'est pas une couleur de la marque";
    };
    $duree = 0.0; $traits = 0;
    foreach ($scenes as $i => $sc) {
        $n = $i + 1;
        $d = (float) ($sc['dur'] ?? 0);
        if ($d < 0.5 || $d > TR_FILM_DUREE_MAX) $mal[] = "scène $n : sa durée doit aller de 0,5 à " . TR_FILM_DUREE_MAX . ' secondes';
        $duree += max(0.0, $d);
        if (isset($sc['bg'])) $couleur("scène $n, le fond", $sc['bg']);
        foreach (array_values((array) ($sc['layers'] ?? [])) as $k => $l) {
            $l = (array) $l;
            $q = "scène $n, calque " . ($k + 1);
            $kind = (string) ($l['kind'] ?? '');
            if (!in_array($kind, ['trait', 'text', 'photo'], true)) {
                $mal[] = "$q : sorte « $kind » — un film au trait se compose de trait, text et photo"
                    . ($kind === 'price' ? ' (un prix vient d\'un magasin : il se pose dans l\'éditeur de la régie, pas ici)' : '');
                continue;
            }
            if ($kind !== 'text' && !preg_match('#^(assets|media)/[^\s"\'<>\\\\]{1,240}$#', (string) ($l['src'] ?? '')))
                $mal[] = "$q : son fichier doit venir de la régie (« assets/… » ou « media/… », modele_film les liste)";
            if ($kind === 'trait') {
                $traits++;
                $couleur("$q, la couleur du trait", $l['color'] ?? '');
                if (isset($l['geste']) && !in_array((string) $l['geste'], TR_FILM_GESTES, true))
                    $mal[] = "$q : geste « {$l['geste']} » — trace, bouillon ou aucun";
            }
            if ($kind === 'text') {
                if (trim((string) ($l['text'] ?? '')) === '') $mal[] = "$q : un texte vide";
                if (isset($l['font']) && !in_array((string) $l['font'], TR_FILM_POLICES, true))
                    $mal[] = "$q : police « {$l['font']} » — title, hand ou gotham";
                $couleur("$q, la couleur du texte", $l['color'] ?? '');
            }
            $a = (array) ($l['anim'] ?? []);
            if (isset($a['in']) && !in_array((string) $a['in'], TR_FILM_ANIMS_IN, true)) $mal[] = "$q : entrée « {$a['in']} » — " . implode(', ', TR_FILM_ANIMS_IN);
            if (isset($a['out']) && !in_array((string) $a['out'], TR_FILM_ANIMS_OUT, true)) $mal[] = "$q : sortie « {$a['out']} » — " . implode(', ', TR_FILM_ANIMS_OUT);
        }
    }
    if ($duree > TR_FILM_DUREE_MAX) $mal[] = 'le film dure ' . round($duree, 1) . ' s : ' . TR_FILM_DUREE_MAX . ' secondes au plus';
    if (!$traits) $mal[] = 'aucun calque « trait » : c\'est ce qui en fait un film AU TRAIT (modele_film pour partir d\'un modèle)';
    return $mal;
}

/**
 * L'adresse d'un fichier de la régie, telle que le NAVIGATEUR du PDG peut l'ouvrir.
 *
 * Troop appelle la régie par la boucle locale (http://127.0.0.1:8080/signage) : l'adresse qu'elle lui rend porte donc
 * cet hôte-là, que personne d'autre ne peut joindre, et le chemin qu'elle écrit est celui de SON service, sans le
 * préfixe qu'Apache lui donne sur le domaine (mesuré : elle rend « /stories/….mp4 », servi à « /signage/stories/… »).
 * On remonte donc le chemin sur le préfixe de l'adresse que Troop a pour elle — celui-là est juste par construction,
 * puisque c'est par lui qu'on vient de l'appeler. Une adresse publique (le stockage S3 de la régie) est gardée entière.
 */
function tr_film_adresse(string $u): string {
    $u = trim($u);
    if ($u === '') return '';
    $prefixe = rtrim((string) parse_url(tr_film_regie_base(), PHP_URL_PATH), '/');
    if ($u[0] !== '/') {
        $h = strtolower((string) parse_url($u, PHP_URL_HOST));
        if ($h === '' || !in_array($h, ['127.0.0.1', 'localhost', '::1'], true)) return $u;   // le stockage de la régie
        $u = (string) parse_url($u, PHP_URL_PATH) . (($q = parse_url($u, PHP_URL_QUERY)) ? '?' . $q : '');
    }
    if ($prefixe !== '' && $u !== $prefixe && !str_starts_with($u, $prefixe . '/')) $u = $prefixe . $u;
    return $u;
}

/**
 * La régie dessine les écrans des magasins en PAYSAGE ; en PORTRAIT (1080 × 1920, le format d'un film au trait) elle
 * lit des réglages à part — `p` pour une photo ou un trait, `boxP` pour un texte — et, à défaut, recentre tout
 * (x 50, y 45) et met les textes sur toute la largeur. Un film au trait se compose TOUJOURS en portrait : on y recopie
 * donc la place demandée, une fois, avant d'appeler la régie. Rien n'est inventé : ce que Claude a écrit est appliqué.
 */
function tr_film_portrait(array $scenes): array {
    foreach ($scenes as &$sc) {
        if (!is_array($sc) || !isset($sc['layers']) || !is_array($sc['layers'])) continue;
        foreach ($sc['layers'] as &$l) {
            if (!is_array($l)) continue;
            $k = (string) ($l['kind'] ?? '');
            if (($k === 'trait' || $k === 'photo') && !isset($l['p'])) {
                $l['p'] = ['x' => (float) ($l['x'] ?? 50), 'y' => (float) ($l['y'] ?? 45), 'scale' => (float) ($l['scale'] ?? 100)];
            }
            if ($k === 'text' && !isset($l['boxP']) && is_array($l['box'] ?? null)) $l['boxP'] = $l['box'];
        }
        unset($l);
    }
    unset($sc);
    return $scenes;
}

// ---------------------------------------------------------------------------
//  Essayer : Troop voit son film
// ---------------------------------------------------------------------------

/** L'outil `essayer_film` : trois instants rendus par la régie, rendus à Claude en images. Rien n'est créé. */
function tr_film_essayer(array $in, array $ctx): array {
    $n = (int) ($GLOBALS['tr_film_essais'][(string) ($ctx['question_id'] ?? '0')] ?? 0);
    if ($n >= TR_FILM_ESSAIS) return ['Trois essais, c\'est le maximum : prépare le film tel qu\'il est, ou renonce et dis-le.', true];
    $scenes = tr_film_scenes($in['scenes'] ?? null);
    $mal = tr_film_verifier($scenes);
    if ($mal) return ["Le film n'est pas au design system :\n- " . implode("\n- ", $mal), true];
    [$code, $j] = tr_film_regie('POST', '/api/v1/films-trait/apercus', ['scenes' => tr_film_portrait($scenes), 'largeur' => 480], 120);
    if ($code !== 200) return ['Essai impossible : ' . mb_substr((string) ($j['error'] ?? "la régie répond HTTP $code"), 0, 300), true];
    $GLOBALS['tr_film_essais'][(string) ($ctx['question_id'] ?? '0')] = $n + 1;
    $sortie = [['type' => 'text', 'text' => "Le film dure {$j['duree']} s. Voici trois instants (début, milieu, fin), dans l'ordre. "
        . "Regarde-les comme le PDG les verra sur un téléphone : le trait se dessine-t-il vraiment (le premier instant doit être INCOMPLET) ? "
        . "le texte est-il lisible, entier, bien placé ? rien ne se chevauche ? les couleurs sont-elles celles de la marque ? "
        . "Corrige et réessaie si besoin (" . (TR_FILM_ESSAIS - $n - 1) . ' essai(s) restant(s)), sinon prépare-le.']];
    foreach ((array) ($j['apercus'] ?? []) as $a) {
        $sortie[] = ['type' => 'text', 'text' => 'à ' . $a['t'] . ' s :'];
        $sortie[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => (string) $a['image']]];
    }
    return [$sortie, false];
}

// ---------------------------------------------------------------------------
//  Préparer : la régie rend le film, une action le garde
// ---------------------------------------------------------------------------

/** L'outil `preparer_film` : le MP4 et sa version légère, rangés par la régie. Rien n'est publié. */
function tr_film_preparer(array $in, array $ctx): array {
    $scenes = tr_film_scenes($in['scenes'] ?? null);
    $mal = tr_film_verifier($scenes);
    if ($mal) return ["Le film n'est pas au design system :\n- " . implode("\n- ", $mal), true];
    $titre = trim((string) ($in['titre'] ?? '')) ?: 'Film au trait';
    $phrase = trim((string) ($in['phrase'] ?? ''));

    [$code, $j] = tr_film_regie('POST', '/api/v1/films-trait', ['scenes' => tr_film_portrait($scenes), 'nom' => mb_substr($titre, 0, 120)], 30);
    if ($code !== 202 || !preg_match('/^[a-f0-9]{24}$/', (string) ($j['id'] ?? '')))
        return ['La régie n\'a pas pris le film : ' . mb_substr((string) ($j['error'] ?? "HTTP $code"), 0, 300), true];
    $rendu = (string) $j['id'];

    // La régie rend en tâche de fond : on la suit jusqu'au MP4 (elle s'arrête d'elle-même à 120 s).
    $fin = microtime(true) + TR_FILM_ATTENTE;
    $etat = [];
    while (microtime(true) < $fin) {
        usleep(2000000);
        if (function_exists('tr_signe_de_vie')) tr_signe_de_vie();
        [$c, $etat] = tr_film_regie('GET', '/api/v1/films-trait/' . $rendu, null, 15);
        if ($c !== 200) { $etat = ['status' => 'erreur', 'error' => (string) ($etat['error'] ?? "la régie répond HTTP $c")]; break; }
        if (in_array((string) ($etat['status'] ?? ''), ['pret', 'erreur'], true)) break;
    }
    $statut = (string) ($etat['status'] ?? '');
    if ($statut === 'erreur') return ['Le rendu a échoué : ' . mb_substr((string) ($etat['error'] ?? 'sans message'), 0, 300), true];
    if ($statut !== 'pret') return ["Le rendu dure plus longtemps que prévu (" . TR_FILM_ATTENTE . " s) : dis-le au PDG, le film #$rendu finira peut-être tout seul.", true];

    $p = tr_moi();
    $id = tr_inserer('ai_tro_actions', [
        'question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'film',
        'titre' => mb_substr($titre, 0, 255),
        'params' => json_encode([
            'rendu' => $rendu, 'url' => tr_film_adresse((string) ($etat['url'] ?? '')), 'url_leger' => tr_film_adresse((string) ($etat['urlLeger'] ?? '')),
            'apercu' => tr_film_adresse((string) ($etat['apercu'] ?? '')), 'phrase' => $phrase, 'largeur' => TR_FILM_W, 'hauteur' => TR_FILM_H,
            'duree' => array_sum(array_map(static fn($s) => (float) ($s['dur'] ?? 0), $scenes)),
            'personne' => (int) ($p['id'] ?? 0), 'scenes' => $scenes,
        ], JSON_UNESCAPED_UNICODE),
        'statut' => 'faite', 'cree' => tr_maintenant(), 'maj' => tr_maintenant(),
    ]);
    $leger = tr_film_adresse((string) ($etat['urlLeger'] ?? ''));
    return ["Film #$id rendu : « $titre », " . TR_FILM_W . ' × ' . TR_FILM_H . ", MP4.\n"
        . 'À regarder : ' . tr_film_adresse((string) ($etat['url'] ?? '')) . "\n"
        . ($leger !== '' ? "Version légère pour Facebook (720 × 1280, son muet AAC) : $leger\n" : "La version légère n'a pas pu être rendue : dis-le au PDG.\n")
        . "Rien n'est publié : le PDG le regarde et décide. Dis-lui en une phrase ce que le film raconte.", false];
}

/** Les outils du film, ajoutés à ceux de Troop (filtrés ensuite par tr_outils_permis : fonction `films`). */
function tr_film_outils(): array {
    $s = static fn(string $d) => ['type' => 'string', 'description' => $d];
    $sc = [
        'type' => 'array',
        'description' => 'les scènes du film, dans la forme de la régie (modele_film la donne) : [{ dur, bg, layers: [...] }]',
        'items' => ['type' => 'object'],
    ];
    return [
        tr_o('modele_film', "Les MODÈLES de film au trait (" . implode(', ', array_keys(TR_FILM_MODELES)) . "), les dessins au trait que la régie sert, les couleurs et les polices admises, et la forme d'une scène. À LIRE AVANT de composer : seul ce qu'il contient est admis. Avec un nom : la scène complète du modèle, à reprendre.",
            ['nom' => $s(implode(', ', array_keys(TR_FILM_MODELES)))], []),
        tr_o('essayer_film', "ESSAIE le film : la régie en rend TROIS INSTANTS (début, milieu, fin) et tu reçois les IMAGES. Rien n'est créé. Regarde-les et corrige avant preparer_film (" . TR_FILM_ESSAIS . " essais au plus).",
            ['scenes' => $sc], ['scenes']),
        tr_o('preparer_film', "Rends le film : la régie le rend en MP4 1080 × 1920 (et sa version légère 720 × 1280 pour Facebook) et le range. ESSAIE-le (essayer_film) avant. Rien n'est publié ni programmé : le PDG regarde et décide. Termine par cet outil.",
            ['scenes' => $sc, 'titre' => $s('titre court (« Galette des Rois — la série au trait »)'),
             'phrase' => $s('ce que tu dis au PDG : une ou deux phrases, ce que le film raconte')],
            ['scenes', 'titre']),
    ];
}
