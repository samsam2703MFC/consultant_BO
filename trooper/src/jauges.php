<?php
// Trooper — le tableau des indicateurs de chaque poste, et ses 5 humeurs par seuils (29/11/2026, Sam : « seuil haut, bas
// (et on divise par 5) pour avoir les 5 shades of humor of the agent », puis « chaque poste a aussi un tableau, avec
// chaque fois les demandes (API) pour le poste, le type de réponse qu'on veut, seuil haut et bas », « fais un tableau
// intelligible », et pour le contrôle qualité : « il doit checker les contrôles qualité des magasins, et les réclamations
// aux fournisseurs aussi »).
//
// Un poste a une liste d'INDICATEURS (réglage `humeurs.jauges`, poste → liste). Chacun : une demande GET (l'objectif du
// jour du réseau, ou une route du cockpit ou du module Social, comme un contrôle automatique : route, liste de magasins +
// champ du magasin + filtre, le chiffre lu), le type de réponse attendu, un sens (plus haut = mieux, ou plus bas = mieux),
// un seuil bas et un seuil haut. L'écart se divise en 5 tranches égales : H1 (très content) au bon bout, H5 (pas content
// du tout) au mauvais ; au-delà des seuils, H1 ou H5. Une LISTE de magasins : les seuils valent pour CHAQUE magasin (un
// magasin, une humeur) ; le chiffre du réseau (somme ou moyenne) n'est qu'affiché. L'humeur d'une ligne = celle de ses
// magasins, l'humeur du poste = celle de ses lignes, combinées de la même façon : la moyenne arrondie, ou la pire
// (`humeurs.combinaison`, par poste). Sans Claude, sans coût : des lectures GET, gardées 10 minutes.
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_JAUGE_SOURCES = ['objectif' => 'L\'objectif du jour du réseau', 'cockpit' => 'Le cockpit (GET)', 'social' => 'Le module Social (GET)'];
const TR_JAUGE_AGREGATS = ['somme' => 'la somme des magasins', 'moyenne' => 'la moyenne des magasins'];
const TR_JAUGE_TYPES = ['nombre' => 'Un nombre', 'pourcentage' => 'Un pourcentage', 'montant' => 'Un montant (€)', 'compte' => 'Un compte (combien de lignes)',
    'jours' => 'Un nombre de jours', 'oui_non' => 'Oui / non (1 / 0)'];
const TR_JAUGE_COMBINAISONS = ['moyenne' => 'la moyenne (arrondie)', 'pire' => 'la pire'];
const TR_JAUGE_CACHE = 600;
/** Deux demandes combinées (29/11/2026, Sam : « via un wizard… sélectionner dans la bibliothèque d'API, +, −, une seconde
 *  API, mettre les variables, faire un test, la donnée basse et haute, si H1 est en haut ou en bas ») : A op B, magasin par
 *  magasin quand les deux sont des listes ; le réseau, A du réseau op B du réseau. */
const TR_JAUGE_OPS = ['' => 'aucune', '+' => 'A + B', '-' => 'A − B', '*' => 'A × B', '/' => 'A ÷ B', '%' => 'A ÷ B, en %'];
const TR_JAUGE_OP_SIGNES = ['+' => '+', '-' => '−', '*' => '×', '/' => '÷', '%' => '÷ (en %)'];
/** La bibliothèque de l'assistant : les demandes de lecture connues, avec la liste et le chiffre quand on les connaît (sinon,
 *  l'essai montre la réponse et on choisit). Les routes : celles que lisent déjà les écrans du cockpit et du Social. */
const TR_JAUGE_BIBLIOTHEQUE = [
    ['id' => 'objectif', 'groupe_bib' => 'Réseau', 'nom' => 'L\'objectif du jour du réseau (%)', 'source' => 'objectif', 'chemin' => '', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'CA réalisé aujourd\'hui ÷ objectif du jour, en %.'],
    ['id' => 'periode', 'groupe_bib' => 'Réseau', 'nom' => 'Le résultat de la semaine, jour par jour', 'source' => 'cockpit', 'chemin' => '/exploitation/periode?vue=semaine', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'reseau.jours : CA, objectif de chaque jour.'],
    ['id' => 'stores-perf', 'groupe_bib' => 'Réseau', 'nom' => 'La performance des magasins', 'source' => 'cockpit', 'chemin' => '/stores/perf', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'ventes-reseau', 'groupe_bib' => 'Ventes', 'nom' => 'Les ventes du réseau de la semaine (face à l\'an passé)', 'source' => 'cockpit', 'chemin' => '/ventes/reseau?vue=semaine', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'taches-classement', 'groupe_bib' => 'Exploitation', 'nom' => 'Le classement des tâches d\'hier, par magasin', 'source' => 'cockpit', 'chemin' => '/taches/classement?date={hier}', 'liste' => 'magasins', 'groupe' => 'nom', 'filtre' => '', 'champ' => 'taux', 'aide' => 'taux d\'exécution, obligatoiresManquees.'],
    ['id' => 'controles-qualite', 'groupe_bib' => 'Qualité', 'nom' => 'Les contrôles photo des tâches (le mois)', 'source' => 'cockpit', 'chemin' => '/controles/qualite?m={mois_hier}', 'liste' => 'lignes', 'groupe' => 'shop', 'filtre' => 'date={hier}', 'champ' => '#etat=a_noter', 'aide' => 'Une ligne par tâche photo : etat = la note (1 à 5), a_noter, non_rendue, en_attente.'],
    ['id' => 'autocontroles', 'groupe_bib' => 'Qualité', 'nom' => 'Les autocontrôles faits en magasin', 'source' => 'cockpit', 'chemin' => '/autocontrole/controles', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'reclamations-fournisseurs', 'groupe_bib' => 'Qualité', 'nom' => 'Les réclamations aux fournisseurs (3 mois)', 'source' => 'cockpit', 'chemin' => '/fournisseurs/reclamations?mois=3', 'liste' => 'lignes', 'groupe' => 'magasin', 'filtre' => 'ouverte=1', 'champ' => '#', 'aide' => 'Une ligne par réclamation : ouverte, age (jours), montant, fournisseur.'],
    ['id' => 'reclamations-clients', 'groupe_bib' => 'Qualité', 'nom' => 'Les réclamations', 'source' => 'cockpit', 'chemin' => '/reclamations', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'fidelite', 'groupe_bib' => 'Marketing', 'nom' => 'La fidélité', 'source' => 'cockpit', 'chemin' => '/fidelite', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'social-bilan', 'groupe_bib' => 'Social', 'nom' => 'Le bilan Social de la semaine', 'source' => 'social', 'chemin' => '/bilan?periode=semaine', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'social-commentaires', 'groupe_bib' => 'Social', 'nom' => 'Les commentaires', 'source' => 'social', 'chemin' => '/commentaires', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'social-messages', 'groupe_bib' => 'Social', 'nom' => 'Les messages', 'source' => 'social', 'chemin' => '/messages', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'social-google', 'groupe_bib' => 'Social', 'nom' => 'Les avis Google', 'source' => 'social', 'chemin' => '/google', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'social-abonnes', 'groupe_bib' => 'Social', 'nom' => 'Les abonnés', 'source' => 'social', 'chemin' => '/suivi/abonnes', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
];

/** Version 0 : seulement ce qui se lit sûrement (l'objectif du jour de l'accueil ; les routes du cockpit que lisent déjà les
 *  contrôles de départ et l'écran des réclamations). Les autres postes se règlent au back office. */
const TR_JAUGES_DEFAUT = [
    'assistant-direction' => [
        ['id' => 'objectif', 'indicateur' => '% de l\'objectif du jour du réseau', 'source' => 'objectif', 'chemin' => '', 'liste' => '', 'groupe' => '', 'filtre' => '',
            'champ' => '', 'agregat' => 'somme', 'type' => 'pourcentage', 'sens' => 'haut', 'haut' => 105.0, 'bas' => 80.0, 'unite' => '%'],
    ],
    'directeur-financier' => [
        ['id' => 'objectif', 'indicateur' => '% de l\'objectif du jour du réseau', 'source' => 'objectif', 'chemin' => '', 'liste' => '', 'groupe' => '', 'filtre' => '',
            'champ' => '', 'agregat' => 'somme', 'type' => 'pourcentage', 'sens' => 'haut', 'haut' => 110.0, 'bas' => 85.0, 'unite' => '%'],
    ],
    'controle-qualite' => [
        ['id' => 'photos-a-noter', 'indicateur' => 'Photos des tâches d\'hier encore à noter', 'source' => 'cockpit', 'chemin' => '/controles/qualite?m={mois_hier}', 'liste' => 'lignes',
            'groupe' => 'shop', 'filtre' => 'date={hier}', 'champ' => '#etat=a_noter', 'agregat' => 'somme', 'type' => 'compte', 'sens' => 'bas', 'haut' => 5.0, 'bas' => 0.0, 'unite' => 'photos'],
        ['id' => 'photos-non-rendues', 'indicateur' => 'Photos des tâches d\'hier jamais rendues', 'source' => 'cockpit', 'chemin' => '/controles/qualite?m={mois_hier}', 'liste' => 'lignes',
            'groupe' => 'shop', 'filtre' => 'date={hier}', 'champ' => '#etat=non_rendue', 'agregat' => 'somme', 'type' => 'compte', 'sens' => 'bas', 'haut' => 5.0, 'bas' => 0.0, 'unite' => 'photos'],
        ['id' => 'reclamations-ouvertes', 'indicateur' => 'Réclamations aux fournisseurs encore ouvertes', 'source' => 'cockpit', 'chemin' => '/fournisseurs/reclamations?mois=3', 'liste' => 'lignes',
            'groupe' => 'magasin', 'filtre' => 'ouverte=1', 'champ' => '#', 'agregat' => 'somme', 'type' => 'compte', 'sens' => 'bas', 'haut' => 5.0, 'bas' => 0.0, 'unite' => 'réclamations'],
        ['id' => 'reclamations-7j', 'indicateur' => 'Réclamations aux fournisseurs ouvertes depuis plus de 7 jours', 'source' => 'cockpit', 'chemin' => '/fournisseurs/reclamations?mois=3', 'liste' => 'lignes',
            'groupe' => 'magasin', 'filtre' => 'ouverte=1&age>7', 'champ' => '#', 'agregat' => 'somme', 'type' => 'compte', 'sens' => 'bas', 'haut' => 2.5, 'bas' => 0.0, 'unite' => 'réclamations'],
    ],
];
const TR_JAUGE_COMBINAISON_DEFAUT = ['controle-qualite' => 'pire'];   // un risque sanitaire ne se dilue pas dans une moyenne

/** Un indicateur lu tel qu'il est rangé (l'ancien format, une seule jauge par poste, se relit en liste). */
function tr_jauge_normale(array $j, int $i = 0): array {
    $j += ['id' => 'l' . ($i + 1), 'indicateur' => '', 'source' => 'objectif', 'chemin' => '', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '',
        'agregat' => 'somme', 'type' => 'nombre', 'sens' => 'haut', 'haut' => 0.0, 'bas' => 0.0, 'unite' => '', 'op' => '', 'b' => null];
    $j['haut'] = (float) $j['haut']; $j['bas'] = (float) $j['bas'];
    if ($j['op'] === '' || !is_array($j['b'])) { $j['op'] = ''; $j['b'] = null; }
    return $j;
}

/** Les indicateurs de chaque poste : poste → liste (vide : pas d'indicateur, il juge sur sa fiche). */
function tr_jauges(): array {
    $r = json_decode((string) tr_reglage('humeurs.jauges', '{}'), true) ?: [];
    $out = [];
    foreach (array_keys(TR_ROLES) as $role) {
        $l = array_key_exists($role, $r) ? $r[$role] : (TR_JAUGES_DEFAUT[$role] ?? []);
        if (is_array($l) && $l !== [] && !array_is_list($l)) $l = [$l];   // l'ancien format : une jauge seule
        $l = is_array($l) ? array_values(array_filter($l, 'is_array')) : [];
        $out[$role] = array_map('tr_jauge_normale', $l, array_keys($l));
    }
    return $out;
}

function tr_jauges_de(string $role): array { return tr_jauges()[$role] ?? []; }

function tr_jauge_combinaison(string $role): string {
    $c = json_decode((string) tr_reglage('humeurs.combinaison', '{}'), true) ?: [];
    $v = (string) ($c[$role] ?? TR_JAUGE_COMBINAISON_DEFAUT[$role] ?? 'moyenne');
    return isset(TR_JAUGE_COMBINAISONS[$v]) ? $v : 'moyenne';
}

function tr_jauge_combinaison_ecrire(string $role, string $v): void {
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException('poste inconnu');
    if (!isset(TR_JAUGE_COMBINAISONS[$v])) throw new InvalidArgumentException('combinaison : moyenne ou pire');
    $c = json_decode((string) tr_reglage('humeurs.combinaison', '{}'), true) ?: [];
    $c[$role] = $v;
    tr_reglage_ecrire('humeurs.combinaison', json_encode($c));
    tr_reglage_ecrire("humeurs.mesure.$role", '');
}

/** Combine des humeurs (1 … 5) : la moyenne arrondie, ou la pire. null s'il n'y en a aucune. */
function tr_jauge_combiner(array $h, string $comment): ?int {
    $h = array_values(array_filter($h, static fn($x) => is_int($x)));
    if (!$h) return null;
    return $comment === 'pire' ? max($h) : max(1, min(5, (int) round(array_sum($h) / count($h))));
}

/** Les indicateurs d'un poste, rangés (et la mesure oubliée). */
function tr_jauges_ranger(string $role, array $liste): void {
    $r = json_decode((string) tr_reglage('humeurs.jauges', '{}'), true) ?: [];
    $r[$role] = array_values($liste);
    tr_reglage_ecrire('humeurs.jauges', json_encode($r, JSON_UNESCAPED_UNICODE));
    tr_reglage_ecrire("humeurs.mesure.$role", '');
}

/** Valide une demande (la partie A ou B) : source, route, liste, champ du magasin, filtre, chiffre. */
function tr_jauge_partie(array $in): array {
    $src = (string) ($in['source'] ?? 'objectif');
    if (!isset(TR_JAUGE_SOURCES[$src])) throw new InvalidArgumentException('source : objectif, cockpit ou social');
    $c = ['source' => $src, 'chemin' => '', 'champ' => '', 'liste' => '', 'groupe' => '', 'filtre' => '', 'agregat' => 'somme'];
    $agr = (string) ($in['agregat'] ?? 'somme');
    if (!isset(TR_JAUGE_AGREGATS[$agr])) throw new InvalidArgumentException('réseau : somme ou moyenne des magasins');
    $c['agregat'] = $agr;
    if ($src === 'objectif') return $c;
    foreach (['chemin', 'champ', 'liste', 'groupe', 'filtre'] as $k) $c[$k] = trim((string) ($in[$k] ?? ''));
    if (str_contains($c['chemin'], '{shop}')) throw new InvalidArgumentException('un indicateur lit le réseau : pas de {shop} (une liste de magasins, chacun jugé par les seuils)');
    tr_jauge_valider_route($c);
    return $c;
}

/** Un indicateur validé (sans l'écrire). $essai : seuils et nom pas encore exigés (l'assistant teste avant). */
function tr_jauge_preparer(array $in, bool $essai = false): array {
    $ind = trim((string) ($in['indicateur'] ?? ''));
    if (!$essai && ($ind === '' || mb_strlen($ind) > 120)) throw new InvalidArgumentException('indicateur : son nom, 120 caractères au plus');
    $num = static fn($k) => is_numeric(str_replace(',', '.', (string) ($in[$k] ?? '')));
    if (!$essai) foreach (['haut', 'bas'] as $k) if (!$num($k)) throw new InvalidArgumentException("seuil $k : un nombre");
    $haut = $num('haut') ? (float) str_replace(',', '.', (string) $in['haut']) : 1.0; $bas = $num('bas') ? (float) str_replace(',', '.', (string) $in['bas']) : 0.0;
    if (!$essai && $haut <= $bas) throw new InvalidArgumentException('le seuil haut doit être plus grand que le seuil bas');
    if ($essai && $haut <= $bas) { $haut = $bas + 1; }
    $sens = (string) ($in['sens'] ?? 'haut');
    if (!in_array($sens, ['haut', 'bas'], true)) throw new InvalidArgumentException('sens : haut (plus haut = mieux) ou bas (plus bas = mieux)');
    $type = (string) ($in['type'] ?? 'nombre');
    if (!isset(TR_JAUGE_TYPES[$type])) throw new InvalidArgumentException('type de réponse : ' . implode(', ', array_keys(TR_JAUGE_TYPES)));
    $op = (string) ($in['op'] ?? '');
    if (!isset(TR_JAUGE_OPS[$op])) throw new InvalidArgumentException('opération : aucune, +, −, ×, ÷ ou ÷ en %');
    $j = ['indicateur' => $ind !== '' ? mb_substr($ind, 0, 120) : 'Essai', 'type' => $type, 'sens' => $sens, 'haut' => $haut, 'bas' => $bas,
        'unite' => mb_substr(trim((string) ($in['unite'] ?? '')), 0, 20)] + tr_jauge_partie($in) + ['op' => $op, 'b' => null];
    if ($op !== '') {
        if (!is_array($in['b'] ?? null)) throw new InvalidArgumentException('la seconde demande (B) manque');
        $j['b'] = tr_jauge_partie($in['b']);
    }
    return $j;
}

/** Ajoute ou change un indicateur ($in['id'] vide : un nouveau). Rend son id. Mêmes routes permises que les contrôles. */
function tr_jauge_ecrire(string $role, array $in): string {
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException('poste inconnu');
    $j = tr_jauge_preparer($in);
    $liste = tr_jauges_de($role);
    $id = trim((string) ($in['id'] ?? ''));
    if ($id !== '') {
        $i = array_search($id, array_column($liste, 'id'), true);
        if ($i === false) throw new InvalidArgumentException('indicateur inconnu');
        $liste[$i] = ['id' => $id] + $j;
    } else {
        if (count($liste) >= 12) throw new InvalidArgumentException('12 indicateurs au plus par poste');
        $id = trim(substr((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) (iconv('UTF-8', 'ASCII//TRANSLIT', $j['indicateur']) ?: 'l'))), 0, 24), '-') . '-' . bin2hex(random_bytes(2));
        $liste[] = ['id' => $id] + $j;
    }
    tr_jauges_ranger($role, $liste);
    return $id;
}

function tr_jauge_supprimer(string $role, string $id): void {
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException('poste inconnu');
    tr_jauges_ranger($role, array_values(array_filter(tr_jauges_de($role), static fn($j) => $j['id'] !== $id)));
}

/** Revenir aux indicateurs d'origine du poste (ou à aucun). */
function tr_jauges_origine(string $role): void {
    $r = json_decode((string) tr_reglage('humeurs.jauges', '{}'), true) ?: [];
    unset($r[$role]);
    tr_reglage_ecrire('humeurs.jauges', json_encode($r, JSON_UNESCAPED_UNICODE));
    tr_reglage_ecrire("humeurs.mesure.$role", '');
}

/** La validation des routes des contrôles automatiques, sans rien écrire. */
function tr_jauge_valider_route(array $c): void {
    if (!preg_match('#^/[A-Za-z0-9_\-/{}.]*(\?[A-Za-z0-9_\-=&{}.,:%]*)?$#', $c['chemin'])) throw new InvalidArgumentException('route : un chemin qui commence par « / » (ex. /controles/qualite?m={mois_hier})');
    if ($c['source'] === 'cockpit') tr_chemin_cockpit((string) preg_replace('/\?.*$/', '', $c['chemin']));
    if (!preg_match('/^[A-Za-z0-9_.#\-]{0,120}(=[^&]{0,60})?$/u', $c['champ'])) throw new InvalidArgumentException('le chiffre : un chemin comme total.tickets ; avec une liste : un champ, # (combien de lignes) ou #etat=a_noter');
    if (!preg_match('/^[A-Za-z0-9_.\-]{0,120}$/', $c['liste']) || !preg_match('/^[A-Za-z0-9_\-]{0,60}$/', $c['groupe']) || !preg_match(TR_CTRL_FILTRE_RE, $c['filtre']))
        throw new InvalidArgumentException('liste : un chemin (ex. lignes) ; champ du magasin : ex. shop ; filtre : champ=valeur&… (ex. date={hier}, ouverte=1&age>7)');
    if ($c['liste'] !== '' && $c['groupe'] === '') throw new InvalidArgumentException('une liste a besoin du champ du magasin (celui qui le nomme, ex. magasin ou shop)');
}

/** L'humeur d'une valeur : l'écart haut − bas divisé en 5 tranches égales (H1 au bon bout ; au-delà des seuils, H1 ou H5). */
function tr_jauge_humeur(float $v, array $j): int {
    $pas = ((float) $j['haut'] - (float) $j['bas']) / 5;
    if ($pas <= 0) return 3;
    $n = ($j['sens'] ?? 'haut') === 'haut' ? (int) ceil(((float) $j['haut'] - $v) / $pas) : (int) ceil(($v - (float) $j['bas']) / $pas);
    return max(1, min(5, $n));
}

/** Les 5 tranches : humeur → [de, à] (null = sans borne). */
function tr_jauge_tranches(array $j): array {
    $h = (float) $j['haut']; $b = (float) $j['bas']; $pas = ($h - $b) / 5; $out = [];
    for ($n = 1; $n <= 5; $n++) {
        $out[$n] = ($j['sens'] ?? 'haut') === 'haut'
            ? [$n === 5 ? null : round($h - $n * $pas, 2), $n === 1 ? null : round($h - ($n - 1) * $pas, 2)]
            : [$n === 1 ? null : round($b + ($n - 1) * $pas, 2), $n === 5 ? null : round($b + $n * $pas, 2)];
    }
    return $out;
}

/** Une tranche en mots. La borne commune à deux tranches va à la meilleure : plus haut = mieux, « ≥ 100 » puis « 95 – 100 »
 *  (95 compris), … « < 85 » ; plus bas = mieux, « ≤ 4 » puis « 4 – 8 » (8 compris), … « > 16 ». */
function tr_jauge_borne(?float $de, ?float $a, string $sens): string {
    $f = static fn(float $x) => rtrim(rtrim(number_format($x, 2, ',', ''), '0'), ',');
    if ($de === null) return ($sens === 'bas' ? '≤ ' : '< ') . $f((float) $a);
    if ($a === null) return ($sens === 'bas' ? '> ' : '≥ ') . $f($de);
    return $f($de) . ' – ' . $f($a);
}

/** Lit une demande : ['valeur' => réseau|null, 'magasins' => [nom => chiffre], 'erreur', 'reponse' => la réponse décodée]. */
function tr_jauge_lire_partie(array $c): array {
    $r = ['valeur' => null, 'magasins' => [], 'erreur' => '', 'reponse' => null, 'code' => null];
    try {
        if ($c['source'] === 'objectif') {
            $o = tr_objectif_jour();
            if ($o === null) $r['erreur'] = 'pas d\'objectif du jour (hors cockpit, ou pas d\'objectif aujourd\'hui)'; else $r['valeur'] = (float) $o['pct'];
            return $r;
        }
        [$code, $b] = tr_ctrl_appeler($c, null);
        $r['code'] = $code; $r['reponse'] = $b;
        if ($code !== 200) { $r['erreur'] = "HTTP $code"; return $r; }
        if ($c['liste'] !== '') {
            if (!is_array(tr_ctrl_lire($b, $c['liste']))) { $r['erreur'] = 'pas de liste « ' . $c['liste'] . ' » dans la réponse'; return $r; }
            foreach (tr_ctrl_liste($b, $c) as $l) {
                $v = is_bool($l['valeur']) ? ($l['valeur'] ? 1 : 0) : $l['valeur'];
                if (is_numeric($v)) $r['magasins'][(string) $l['magasin']] = (float) $v;
            }
            // un compte (#…) : un magasin ouvert absent de la liste filtrée en a zéro
            if (str_starts_with($c['champ'], '#')) foreach (tr_ctrl_magasins() as $s) if (!isset($r['magasins'][$s['nom']])) $r['magasins'][$s['nom']] = 0.0;
            ksort($r['magasins'], SORT_NATURAL | SORT_FLAG_CASE);
            $v = array_values($r['magasins']);
            $r['valeur'] = $v ? ($c['agregat'] === 'moyenne' ? array_sum($v) / count($v) : array_sum($v)) : 0.0;
            return $r;
        }
        $v = tr_ctrl_lire($b, $c['champ']);
        if (is_bool($v)) $v = $v ? 1 : 0;
        if (is_numeric($v)) $r['valeur'] = (float) $v; else $r['erreur'] = 'le champ « ' . $c['champ'] . ' » n\'est pas un nombre dans la réponse';
    } catch (Throwable $e) { $r['erreur'] = mb_substr(tr_sans_secret($e->getMessage()), 0, 200); }
    return $r;
}

/** A op B ; null si B vaut 0 pour une division. */
function tr_jauge_operer(?float $a, ?float $b, string $op): ?float {
    if ($a === null || $b === null) return null;
    return match ($op) { '+' => $a + $b, '-' => $a - $b, '*' => $a * $b, '/' => $b == 0.0 ? null : $a / $b, '%' => $b == 0.0 ? null : $a / $b * 100, default => $a };
}

/** Mesure un indicateur : ['id', 'valeur', 'humeur', 'erreur', 'magasins' => [[magasin, valeur, humeur]]] (+ 'parties' pour l'essai). */
function tr_jauge_mesurer_un(array $j, string $comment, bool $garderReponses = false): array {
    $m = ['id' => $j['id'] ?? '', 'valeur' => null, 'humeur' => null, 'erreur' => '', 'magasins' => []];
    $a = tr_jauge_lire_partie($j);
    $b = $j['op'] !== '' && is_array($j['b']) ? tr_jauge_lire_partie($j['b']) : null;
    if ($garderReponses) $m['parties'] = ['a' => $a, 'b' => $b];
    if ($a['erreur'] !== '' || ($b && $b['erreur'] !== '')) { $m['erreur'] = trim(($a['erreur'] !== '' ? 'A : ' . $a['erreur'] : '') . ($b && $b['erreur'] !== '' ? ' B : ' . $b['erreur'] : '')); return $m; }
    $mags = $a['magasins'];
    if ($b) {
        $mb = $b['magasins'];
        if ($mags && $mb) $mags = array_filter(array_map(static fn($nom) => tr_jauge_operer($mags[$nom], $mb[$nom] ?? null, $j['op']), array_combine(array_keys($mags), array_keys($mags))), static fn($v) => $v !== null);
        elseif ($mags) $mags = array_filter(array_map(static fn($v) => tr_jauge_operer($v, $b['valeur'], $j['op']), $mags), static fn($v) => $v !== null);
        elseif ($mb) $mags = array_filter(array_map(static fn($v) => tr_jauge_operer($a['valeur'], $v, $j['op']), $mb), static fn($v) => $v !== null);
        $m['valeur'] = tr_jauge_operer($a['valeur'], $b['valeur'], $j['op']);
        if ($m['valeur'] === null && !$mags) { $m['erreur'] = 'division par zéro'; return $m; }
    } else $m['valeur'] = $a['valeur'];
    foreach ($mags as $nom => $v) $m['magasins'][] = ['magasin' => (string) $nom, 'valeur' => round((float) $v, 2), 'humeur' => tr_jauge_humeur((float) $v, $j)];
    if ($m['valeur'] !== null) $m['valeur'] = round($m['valeur'], 2);
    $m['humeur'] = $m['magasins'] ? tr_jauge_combiner(array_column($m['magasins'], 'humeur'), $comment) : ($m['valeur'] !== null ? tr_jauge_humeur($m['valeur'], $j) : null);
    return $m;
}

/** La forme d'une réponse, pour l'assistant : ses listes (chemin, combien, les champs d'une ligne et un exemple) et ses
 *  nombres (chemin, valeur). On clique dessus pour choisir la liste, le champ du magasin, le chiffre. */
function tr_jauge_structure($d, string $chemin = '', int $prof = 0, array &$out = []): array {
    if (count($out) >= 60 || $prof > 4) return $out;
    if (is_array($d) && array_is_list($d)) {
        if ($d && is_array($d[0]) && !array_is_list($d[0])) {
            $cles = [];
            foreach (array_slice($d[0], 0, 30, true) as $k => $v) $cles[(string) $k] = is_scalar($v) || $v === null ? (is_bool($v) ? ($v ? 'true' : 'false') : mb_substr((string) $v, 0, 40)) : (is_array($v) ? (array_is_list($v) ? '[…]' : '{…}') : '');
            $out[] = ['chemin' => $chemin, 'genre' => 'liste', 'n' => count($d), 'cles' => $cles];
            if ($chemin !== '') foreach ($d[0] as $k => $v) if (is_array($v)) tr_jauge_structure($v, "$chemin.premier.$k", $prof + 1, $out);
        } elseif ($chemin !== '') $out[] = ['chemin' => "$chemin.#", 'genre' => 'nombre', 'exemple' => count($d)];
        return $out;
    }
    if (is_array($d)) foreach ($d as $k => $v) {
        $c = $chemin === '' ? (string) $k : "$chemin.$k";
        if (is_array($v)) tr_jauge_structure($v, $c, $prof + 1, $out);
        elseif (is_numeric($v) || is_bool($v)) $out[] = ['chemin' => $c, 'genre' => 'nombre', 'exemple' => is_bool($v) ? ($v ? 1 : 0) : $v];
        if (count($out) >= 60) break;
    }
    return $out;
}

/** L'essai de l'assistant (rien n'est enregistré) : la mesure de l'indicateur en cours, et la forme des réponses A et B. */
function tr_jauge_essai(array $in): array {
    $j = tr_jauge_preparer($in, true) + ['id' => 'essai'];
    $m = tr_jauge_mesurer_un($j, 'moyenne', true);
    $p = $m['parties']; unset($m['parties']);
    $forme = static fn(?array $x) => $x === null ? null : ['code' => $x['code'], 'erreur' => $x['erreur'], 'valeur' => $x['valeur'] !== null ? round($x['valeur'], 2) : null,
        'magasins' => count($x['magasins']), 'structure' => is_array($x['reponse']) ? tr_jauge_structure($x['reponse']) : []];
    return ['mesure' => $m, 'a' => $forme($p['a']), 'b' => $forme($p['b'])];
}

/** Mesure tous les indicateurs d'un poste : ['lignes' => …, 'humeur' => combinée, 'le', 't'] ; null sans indicateur.
 *  Gardée 10 minutes. */
function tr_jauge_mesurer(string $role, bool $frais = false): ?array {
    $js = tr_jauges_de($role);
    if (!$js) return null;
    $c = json_decode((string) tr_reglage("humeurs.mesure.$role", ''), true);
    if (!$frais && is_array($c) && (int) ($c['t'] ?? 0) > time() - TR_JAUGE_CACHE && isset($c['lignes'])) return $c;
    $comment = tr_jauge_combinaison($role);
    $lignes = array_map(static fn($j) => tr_jauge_mesurer_un($j, $comment), $js);
    $m = ['lignes' => $lignes, 'humeur' => tr_jauge_combiner(array_column($lignes, 'humeur'), $comment), 'combinaison' => $comment, 'le' => tr_maintenant(), 't' => time()];
    tr_reglage_ecrire("humeurs.mesure.$role", json_encode($m, JSON_UNESCAPED_UNICODE));
    return $m;
}

/** L'humeur que ses indicateurs imposent au poste, ou null (aucun indicateur, aucune mesure). */
function tr_jauge_bilan(string $role, bool $frais = false): ?int {
    if (!isset(TR_ROLES[$role])) return null;
    return tr_jauge_mesurer($role, $frais)['humeur'] ?? null;
}

/** Une demande en mots (pour le prompt). */
function tr_jauge_demande_texte(array $c): string {
    if ($c['source'] === 'objectif') return 'objectif du jour';
    return 'GET ' . ($c['source'] === 'social' ? '/social' : '') . $c['chemin'] . ($c['liste'] !== '' ? " (liste {$c['liste']}" . ($c['filtre'] !== '' ? ", {$c['filtre']}" : '') . ", {$c['champ']})" : " → {$c['champ']}");
}

/** Pour le prompt du poste : ses indicateurs en tableau, leurs seuils, la mesure, et magasin par magasin. '' sans indicateur. */
function tr_jauge_texte(string $role, bool $frais = false): string {
    $js = tr_jauges_de($role);
    if (!$js) return '';
    $m = tr_jauge_mesurer($role, $frais);
    $par = array_column($m['lignes'] ?? [], null, 'id');
    $nb = static fn($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
    $noms = tr_humeurs()['bilans'];
    $l = "## Tes indicateurs (demandes à l'API, seuils bas et haut, l'écart divisé par 5)\n"
        . "| Indicateur | Demande | Seuil bas | Seuil haut | H1 | H5 | Maintenant | Humeur |\n|---|---|---|---|---|---|---|---|\n";
    foreach ($js as $j) {
        $tr = tr_jauge_tranches($j); $x = $par[$j['id']] ?? []; $u = $j['unite'] !== '' ? ' ' . $j['unite'] : '';
        $dem = tr_jauge_demande_texte($j) . ($j['op'] !== '' ? ' ' . TR_JAUGE_OP_SIGNES[$j['op']] . ' ' . tr_jauge_demande_texte($j['b']) : '');
        $l .= "| {$j['indicateur']} | " . str_replace('|', '/', $dem) . " | {$nb($j['bas'])}$u | {$nb($j['haut'])}$u | " . tr_jauge_borne($tr[1][0], $tr[1][1], $j['sens']) . ' | ' . tr_jauge_borne($tr[5][0], $tr[5][1], $j['sens'])
            . ' | ' . (($x['erreur'] ?? '') !== '' ? '❓ ' . $x['erreur'] : $nb($x['valeur'] ?? null) . $u) . ' | ' . (($x['humeur'] ?? null) ? 'H' . $x['humeur'] : '—') . " |\n";
    }
    // magasin par magasin : les indicateurs en liste, côte à côte
    $enListe = array_values(array_filter($js, static fn($j) => $j['liste'] !== '' && !empty($par[$j['id']]['magasins'])));
    if ($enListe) {
        $mags = [];
        foreach ($enListe as $j) foreach ($par[$j['id']]['magasins'] as $x) $mags[$x['magasin']][$j['id']] = $x;
        $l .= "\nMagasin par magasin (chaque magasin jugé par les seuils) :\n| Magasin | " . implode(' | ', array_column($enListe, 'indicateur')) . " |\n|---" . str_repeat('|---', count($enListe)) . "|\n";
        foreach ($mags as $nom => $c) $l .= "| $nom | " . implode(' | ', array_map(static fn($j) => isset($c[$j['id']]) ? $nb($c[$j['id']]['valeur']) . ' (H' . $c[$j['id']]['humeur'] . ')' : '—', $enListe)) . " |\n";
    }
    $comb = TR_JAUGE_COMBINAISONS[tr_jauge_combinaison($role)];
    if (($m['humeur'] ?? null) !== null) $l .= "\nTon humeur = $comb de ces humeurs : H{$m['humeur']} (" . ($noms[$m['humeur']] ?? '') . "). C'EST ton bilan : [[bilan:h{$m['humeur']}]] (le serveur l'impose) ; dis les chiffres qui le donnent, et reprends ces tableaux.";
    else $l .= "\nAucune mesure n'a pu être lue : juge sur ta fiche, et dis que tes indicateurs n'ont pas pu lire.";
    return $l;
}

/** Pour le back office : chaque poste, ses indicateurs (avec leurs tranches), ceux d'origine, la combinaison, la dernière mesure. */
function tr_jauges_bo(): array {
    $out = [];
    foreach (tr_jauges() as $role => $js) {
        $c = json_decode((string) tr_reglage("humeurs.mesure.$role", ''), true);
        $out[$role] = ['lignes' => array_map(static fn($j) => $j + ['tranches' => tr_jauge_tranches($j)], $js),
            'defaut' => array_map('tr_jauge_normale', TR_JAUGES_DEFAUT[$role] ?? []), 'combinaison' => tr_jauge_combinaison($role),
            'mesure' => is_array($c) && isset($c['lignes']) ? $c : null];
    }
    return $out;
}
