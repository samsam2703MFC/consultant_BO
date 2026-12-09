#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() de la route, sans en-têtes déjà partis

/**
 * Tests de l'équipe des agents de l'Assistant IA du dashboard (src/assistant_agents.php, 04/12/2026) — sans base, sans
 * réseau, sans clé.
 *
 *   php bin/tests_assistant_agents.php
 *
 * Une fausse entrée de Troop (ses deux demandes, « equipe » et « concerne ») et un faux modèle. On vérifie : le magasin
 * tel que Troop doit le reconnaître, les agents habillés pour le franchisé et leur ordre, l'humeur du réseau dite comme
 * telle, les « à faire » par règles (sans Claude), Troop muet, l'agent qui répond et son moteur (le manuel pour le
 * Formateur, les prix et les objectifs 2026 pour le Spécialiste vente), et ce qui est gardé avec la question.
 */

// --- doublures -----------------------------------------------------------------------
final class Db
{
    public static array $cles = [];
    public static array $ecrit = [];
    public static function rows(string $sql, array $a = []): array
    {
        if (str_contains($sql, 'FROM erp_cles')) { $o = []; foreach (self::$cles as $k => $v) { $o[] = ['cle' => $k, 'valeur' => $v]; } return $o; }
        return [];
    }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int { self::$ecrit[] = [$sql, $a]; return 0; }
}
final class PanelApi
{
    public static function configured(): bool { return false; }
    public static function get(string $p): mixed { return null; }
}
final class Anthropic
{
    public static function config(): array { return ['cle' => 'cle-de-test', 'espace' => '']; }
    public static function configured(): bool { return true; }
}
$REGLAGES = [];
function setting(string $k, mixed $d = null): mixed { global $REGLAGES; return $REGLAGES[$k] ?? ($k === 'assistantSel' ? str_repeat('a', 32) : $d); }
$BODY = [];
function body(): array { global $BODY; return $BODY; }
/** Les magasins du réseau : deux « Corbais » dans leur nom court n'existent pas ; Halle et « La Halle » se disputent le leur. */
function ep_stores(): array
{
    return [['id' => '2', 'nom' => 'Atelier by Berlo - Corbais', 'status' => 'Ouvert'], ['id' => '4', 'nom' => 'Atelier by - Halle', 'status' => 'Ouvert'],
        ['id' => '6', 'nom' => 'Atelier bis - Halle', 'status' => 'Ouvert'], ['id' => '7', 'nom' => 'Gosselies', 'status' => 'Ouvert']];
}

require __DIR__ . '/../../shared/src/erp_cles.php';
require __DIR__ . '/../src/assistant_magasin.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// --- la fausse entrée de Troop ---------------------------------------------------------
/** Une question de Troop, comme src/equipe_boutique.php la rend. */
function q(string $cle, string $texte, float $pct, int $h, array $plus = []): array
{
    return $plus + ['cle' => $cle, 'sorte' => 'chiffre', 'portee' => 'boutique', 'question' => $texte, 'texte' => $texte, 'valeur' => 0, 'unite' => '', 'normale' => null,
        'sens' => 'haut', 'objectif' => false, 'pct' => $pct, 'humeur' => $h, 'poids' => 1.0, 'source' => 'cockpit', 'chemin' => ''];
}
function agentTroop(string $id, ?int $h, string $portee, float $score, string $phrase, array $questions = [], ?string $nom = null): array
{
    $slugs = [1 => 'tres-content', 2 => 'content', 3 => 'neutre', 4 => 'pas-content', 5 => 'pas-content-du-tout'];
    return ['id' => $id, 'nom' => $nom ?? AGT_AGENTS[$id]['nom'], 'code' => AGT_AGENTS[$id]['code'], 'suit' => '…', 'portee' => $h === null ? null : $portee, 'humeur' => $h,
        'humeur_nom' => $h === null ? '' : AGT_HUMEURS[$h], 'ton' => $h === 5 ? 'Alarmé : le problème grave en premier.' : 'Factuel et calme.', 'score' => $h === null ? null : $score,
        'le' => $h === null ? null : '19:20', 'phrase' => $phrase,
        'portrait' => sprintf('metiers/trooper_M04-direction_%s_%s_H%d-%s.svg', AGT_AGENTS[$id]['code'], $id, $h ?? 3, $slugs[$h ?? 3]), 'questions' => $questions];
}
$TROOP = ['code' => 200, 'recu' => [], 'concerne' => 'community-manager', 'sans' => []];
$troop = static function (array $corps) use (&$TROOP): array {
    $TROOP['recu'][] = $corps;
    if ($TROOP['code'] !== 200) { return [$TROOP['code'], null]; }
    if ($corps['op'] === 'concerne') { return [200, ['agent' => $TROOP['concerne']]]; }
    $A = [
        agentTroop('assistant-direction', 5, 'boutique', 62.0, 'Tâches d\'hier : 0 %.', [
            q('j:taches-hier', 'Tâches d\'hier : 0 %', 0.0, 5, ['unite' => '%', 'normale' => 90, 'chemin' => '/taches/classement?date={hier}']),
            q('j:objectif', 'On finirait à 120 % de l\'objectif', 130.0, 1, ['objectif' => true, 'source' => 'objectif'])]),
        agentTroop('specialiste-marketing', 3, 'reseau', 100.0, 'Campagnes en cours : 2.', [q('j:campagnes', 'Campagnes en cours : 2', 100.0, 3, ['portee' => 'reseau'])]),
        agentTroop('controle-qualite', 5, 'boutique', 50.0, '13 tâches obligatoires d\'hier pas faites.', [
            q('c:1', '13 tâches obligatoires d\'hier pas faites', 0.0, 5, ['sorte' => 'ouinon', 'question' => 'Les tâches obligatoires d\'hier sont-elles toutes faites ?', 'chemin' => '/taches/classement?date={hier}']),
            q('c:2', '9 photos d\'hier encore à noter', 0.0, 5, ['sorte' => 'ouinon', 'question' => 'Les photos des tâches d\'hier sont-elles toutes notées ?', 'chemin' => '/controles/qualite']),
            q('c:3', '39 photos de tâche d\'hier jamais rendues', 0.0, 5, ['sorte' => 'ouinon', 'question' => 'Les photos des tâches d\'hier ont-elles toutes été rendues ?', 'chemin' => '/controles/qualite']),
            q('j:reclamations-7j', 'Réclamations ouvertes depuis plus de 7 jours : 3', 55.0, 5, ['unite' => 'réclamations', 'normale' => 1, 'sens' => 'bas', 'chemin' => '/fournisseurs/reclamations?mois=3']),
            q('j:une-question-du-pdg', 'Vitrine pleine à 7 h : 40 %', 70.0, 5, ['unite' => '%', 'normale' => 90, 'chemin' => '/taches/vitrine']),
            q('j:reclamations-ouvertes', '2 réclamations aux fournisseurs encore ouvertes', 100.0, 3)]),
        agentTroop('directeur-financier', 4, 'boutique', 91.0, 'CA de la semaine : -9,5 % vs N-1.', [
            q('j:ca-n1', 'CA de la semaine : -9,5 % vs N-1', 85.8, 4, ['unite' => '% vs N-1', 'normale' => 0, 'chemin' => '/exploitation/reseau?periode=semaine']),
            q('j:food-cost', 'Food cost du mois : 39 %', 103.0, 3)]),
        agentTroop('specialiste-vente', 1, 'boutique', 118.0, 'Panier moyen de la semaine : 15,8 €.', [q('j:panier-semaine', 'Panier moyen de la semaine : 15,8 €', 118.0, 1)], 'Spécialiste vente et planogramme'),
        agentTroop('formateur', 4, 'reseau', 88.0, '113 compétences sans procédure.', [q('j:competences-sans-procedure', '113 compétences sans procédure', 88.0, 4, ['portee' => 'reseau'])]),
        agentTroop('acheteur', 5, 'reseau', 40.0, '179 références sous le stock minimum.', [q('j:sous-minimum', '179 références sous le stock minimum', 40.0, 5, ['portee' => 'reseau'])], 'Acheteur (centrale d\'achat)'),
        agentTroop('recruteur', 2, 'boutique', 108.0, 'Main-d\'œuvre dans le CA du mois : 16 %.'),
        agentTroop('assistant-technique', 4, 'boutique', 90.0, 'Photos des tâches du mois conformes : 70 % conformes.', [
            q('j:photos-a-noter', '9 photos en attente d\'avis', 80.0, 5),
            q('j:photos-conformes', 'Photos des tâches du mois conformes : 70 % conformes', 85.0, 4, ['unite' => '% conformes', 'normale' => 90, 'chemin' => '/controles/qualite'])]),
        agentTroop('responsable-production', null, '', 0.0, 'Pas encore mesuré aujourd\'hui.'),
        agentTroop('community-manager', 3, 'boutique', 99.0, 'Posts sur le quota : 100 % du quota.'),
        agentTroop('animateur-reseau', 3, 'boutique', 100.0, 'CA des 7 derniers jours : 1 % vs objectif.'),
    ];
    $A = array_values(array_filter($A, static fn ($a) => !in_array($a['id'], $TROOP['sans'], true)));
    return [200, ['agents' => $A, 'humeurs' => [1 => 'très content', 2 => 'content', 3 => 'neutre', 4 => 'pas content', 5 => 'furieux'], 'le' => '2026-12-04 19:20:00']];
};
$agent = static fn (array $E, string $id): array => array_values(array_filter($E['agents'], static fn ($a) => $a['id'] === $id))[0] ?? [];

echo "Le magasin tel que Troop doit le reconnaître\n";
$b = agtBoutique(2);
verifie('Corbais : son numéro, son nom entier, et « Corbais », qui n’est qu’à lui', $b['id'] === '2' && $b['nom'] === 'Atelier by Berlo - Corbais' && $b['autres'] === ['Corbais'] && $b['court'] === 'Corbais', json_encode($b, JSON_UNESCAPED_UNICODE));
verifie('Halle : deux magasins finissent par « Halle », le nom court n’est pas donné à Troop (jamais l’humeur d’un autre)', agtBoutique(4)['autres'] === [] && agtBoutique(6)['autres'] === []);
verifie('un nom sans tiret n’a pas d’autre nom', agtBoutique(7)['autres'] === [] && agtBoutique(7)['court'] === 'Gosselies');

echo "L'équipe du magasin\n";
$E = agtEquipe(2, $troop);
$ids = array_column($E['agents'], 'id');
verifie('la demande à Troop porte le client, le magasin et ses noms', $TROOP['recu'][0] === ['op' => 'equipe', 'client' => 'atelier-by', 'boutique' => ['id' => '2', 'nom' => 'Atelier by Berlo - Corbais', 'autres' => ['Corbais']]], json_encode($TROOP['recu'][0], JSON_UNESCAPED_UNICODE));
verifie('douze agents, pour « Corbais »', count($ids) === 12 && $E['magasin'] === 'Corbais' && $E['troop'] === true, json_encode($ids));
verifie('le moins content d’abord : à humeur égale le score le plus bas, le magasin avant le réseau ; le pas mesuré à la fin',
    $ids === ['controle-qualite', 'assistant-direction', 'acheteur', 'assistant-technique', 'directeur-financier', 'formateur', 'community-manager', 'animateur-reseau', 'specialiste-marketing', 'recruteur', 'specialiste-vente', 'responsable-production'], json_encode($ids));
$cq = $agent($E, 'controle-qualite');
verifie('une vignette : le nom, ce qu’il suit, l’humeur du magasin et son nom (celui de Troop), la phrase, le portrait à cette humeur',
    $cq['nom'] === 'Contrôle qualité' && $cq['fonction'] === 'Tâches, notes des contrôles, réclamations' && $cq['rapport'] === true && $cq['portee'] === 'magasin' && $cq['humeur'] === 5 && $cq['humeurNom'] === 'furieux'
    && $cq['phrase'] === '13 tâches obligatoires d\'hier pas faites.' && $cq['portrait'] === '/trooper/metiers/trooper_M04-direction_MET-23_controle-qualite_H5-pas-content-du-tout.svg' && $cq['mesureA'] === '19:20', json_encode($cq, JSON_UNESCAPED_UNICODE));
verifie('les noms de Troop, sans leur parenthèse ni « et planogramme »', $agent($E, 'acheteur')['nom'] === 'Acheteur' && $agent($E, 'specialiste-vente')['nom'] === 'Spécialiste vente');
$ach = $agent($E, 'acheteur');
verifie('un poste que rien ne mesure dans le magasin : l’humeur du réseau, dite comme telle, et rien à faire pour le magasin', $ach['portee'] === 'reseau' && $ach['humeur'] === 5 && $ach['aFaire'] === [], json_encode($ach, JSON_UNESCAPED_UNICODE));
$rp = $agent($E, 'responsable-production');
verifie('un poste pas mesuré : ni humeur ni portée, le portrait neutre', $rp['humeur'] === null && $rp['portee'] === null && str_ends_with($rp['portrait'], '_H3-neutre.svg') && $rp['aFaire'] === []);
verifie('trois questions toutes prêtes par agent ; celles du Formateur sont celles du manuel', count($cq['questions']) === 3 && $agent($E, 'formateur')['questions'][0] === 'Comment ouvrir le magasin ?' && $agent($E, 'formateur')['manuel'] === true);

echo "Les « à faire », par règles\n";
$f = $cq['aFaire'];
verifie('trois au plus, la question la plus basse d’abord', count($f) === 3, json_encode($f, JSON_UNESCAPED_UNICODE));
verifie('un contrôle qui dit non : ce qu’il y a à faire, le constat chiffré de Troop, la page qui agit',
    $f[0] === ['faire' => 'Faire les tâches obligatoires', 'raison' => '13 tâches obligatoires d\'hier pas faites', 'vue' => 'taches::pas', 'bouton' => 'Voir les tâches à faire'], json_encode($f[0], JSON_UNESCAPED_UNICODE));
verifie('ce que le magasin ne peut pas faire lui-même (les photos qui attendent l’avis du consultant) n’est pas proposé',
    !array_filter($f, static fn ($x) => str_contains($x['raison'], 'à noter')) && $f[1]['faire'] === 'Rendre les photos de contrôle demandées' && $f[1]['vue'] === 'ops::ko' && $f[1]['bouton'] === 'Voir les photos non rendues', json_encode($f, JSON_UNESCAPED_UNICODE));
verifie('un chiffre : le constat et sa normale', $f[2] === ['faire' => 'Relancer les réclamations de plus de 7 jours', 'raison' => "Réclamations ouvertes depuis plus de 7 jours : 3 · la normale : 1\u{a0}réclamations", 'vue' => 'reclamation::att', 'bouton' => 'Voir les réclamations en attente'], json_encode($f[2], JSON_UNESCAPED_UNICODE));
$ad = $agent($E, 'assistant-direction')['aFaire'];
verifie('une question à la normale ou au-dessus n’est pas à faire (l’objectif à 120 %)', count($ad) === 1 && $ad[0]['faire'] === 'Faire toutes les tâches du jour' && $ad[0]['raison'] === "Tâches d'hier : 0 % · la normale : 90\u{a0}%" && $ad[0]['vue'] === 'taches::pas', json_encode($ad, JSON_UNESCAPED_UNICODE));
$at = $agent($E, 'assistant-technique')['aFaire'];
verifie('l’assistant technique : refaire les photos non conformes (pas « noter les photos »)', count($at) === 1 && $at[0]['faire'] === 'Refaire les photos notées non conformes' && $at[0]['vue'] === 'taches::retours', json_encode($at, JSON_UNESCAPED_UNICODE));
$libre = agtAFaire([q('j:une-question-du-pdg', 'Vitrine pleine à 7 h : 40 %', 70.0, 5, ['unite' => '%', 'normale' => 90, 'chemin' => '/taches/vitrine'])]);
verifie('une question ajoutée au back office de Troop, sans règle écrite : le constat, sa normale, la page d’après la route lue',
    $libre === [['faire' => 'Vitrine pleine à 7 h : 40 %', 'raison' => "la normale : 90\u{a0}%", 'vue' => 'taches::pas', 'bouton' => 'Voir les tâches à faire']], json_encode($libre, JSON_UNESCAPED_UNICODE));
verifie('… et d’une route inconnue : sans bouton', agtAFaire([q('j:x', 'Sourires au comptoir : 2', 40.0, 5, ['chemin' => '/inconnu'])])[0]['vue'] === '');
verifie('une question du réseau n’est jamais à faire pour le magasin', agtAFaire([q('j:sous-minimum', '179 références sous le stock minimum', 40.0, 5, ['portee' => 'reseau'])]) === []);
verifie('chaque page nommée par une règle est une page du dashboard, et son onglet ou son filtre une destination connue', (static function (): bool {
    $js = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
    $vues = array_merge(array_column(array_filter(AGT_ACTIONS), 1), array_column(array_filter(AGT_ACTIONS_OUINON), 1), array_column(AGT_ROUTES, 0));
    foreach (array_unique($vues) as $d) {
        $v = explode(':', $d)[0];
        if (!preg_match("/\\['" . preg_quote($v, '/') . "', '/", $js)) { echo "      page inconnue : $v\n"; return false; }
        if (!agtDestinationConnue($d)) { echo "      onglet ou filtre inconnu : $d\n"; return false; }
    }
    return true;
})());
verifie('le dashboard sait ouvrir chaque destination : la page, puis son onglet ou son filtre (allerVers)', (static function (): bool {
    $js = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
    $rx = (string) file_get_contents(__DIR__ . '/../public/dashboard/reseaux.js');
    foreach (AGT_DESTINATIONS as $v => $onglets) {
        if (!str_contains($js, "vue === '$v'") && !preg_match("/ACH_VUES = \\[[^\\]]*'$v'/", $js)) { echo "      allerVers ne connaît pas : $v\n"; return false; }
        foreach (array_keys($onglets) as $o) {
            if ($v === 'social' && !preg_match('/CLE_DE_PAGE = \\{[^}]*\\b' . preg_quote((string) $o, '/') . ": '/", $rx) && !str_contains($rx, "'$o': '")) { echo "      onglet des Réseaux sociaux inconnu : $o\n"; return false; }
        }
    }
    return str_contains($js, "const [vue, onglet, filtre] = String(dest).split(':')") && str_contains($js, 'S.tjAllerRet = true') && str_contains($js, "agVers('rc-hist')");
})());
verifie('une destination mal faite n’est pas connue', !agtDestinationConnue('taches::inconnu') && !agtDestinationConnue('social:nulle-part') && !agtDestinationConnue('') && agtDestinationConnue('formation::41') && !agtDestinationConnue('formation::x') && agtDestinationConnue('semaine'));
$cmr = agtAFaire([q('j:en-retard', '4 réponses en retard', 40.0, 5, ['source' => 'social']), q('j:a-traiter', '9 commentaires et messages à traiter', 80.0, 4, ['source' => 'social']), q('j:note-google', 'Note Google : 4,1', 80.0, 4)]);
verifie('Sam, 05/12/2026 : « répondre au message doit ouvrir l’onglet message » — les messages, les commentaires, les avis Google, chacun son onglet',
    array_map(static fn ($x) => [$x['vue'], $x['bouton']], $cmr) === [['social:messages', 'Répondre aux messages'], ['social:commentaires', 'Répondre aux commentaires'], ['social:avis-google', 'Répondre aux avis']], json_encode($cmr, JSON_UNESCAPED_UNICODE));
verifie('aucun bouton ne dit plus « Ouvrir les réseaux sociaux » pour une règle écrite', !array_filter(array_filter(AGT_ACTIONS), static fn ($r) => $r[2] === 'Ouvrir les réseaux sociaux'));
$cm = agtAFaire([q('j:posts-quota', 'Posts de la semaine : 0 % du quota', 0.0, 5, ['unite' => '% du quota', 'normale' => 75, 'source' => 'social'])]);
verifie('le community manager qui demande les posts envoie droit sur l’onglet « Créer un post » des Réseaux sociaux', $cm[0]['faire'] === 'Publier les posts de la semaine' && $cm[0]['vue'] === 'social:publier' && $cm[0]['bouton'] === 'Créer un post', json_encode($cm, JSON_UNESCAPED_UNICODE));
verifie('… et le dashboard sait le faire : la page, puis son onglet, dit une fois au module des Réseaux sociaux', str_contains($js = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js'), "split(':')")
    && str_contains($js, "if (vue === 'social') { S.rxPage = intention && intention.onglet") && str_contains($js, 'racine(S.shop, { apiBase: API, page })'));

echo "Le Spécialiste vente et les offres (05/12/2026)\n";
$offresAFaire = [['faire' => 'Valider les messages préparés', 'raison' => '2 offres : le message est écrit, il attend votre accord', 'vue' => 'offres', 'bouton' => 'Ouvrir les offres']];
$EO = agtEquipe(2, $troop, null, static fn (int $s) => $s === 2 ? $offresAFaire : []);
$sv = $agent($EO, 'specialiste-vente');
verifie('ce qui attend le magasin dans Vendre › Offres, en tête de ses « à faire »', $sv['aFaire'][0] === $offresAFaire[0], json_encode($sv['aFaire'], JSON_UNESCAPED_UNICODE));
verifie('… à lui seul', !array_filter($EO['agents'], static fn ($a) => $a['id'] !== 'specialiste-vente' && in_array($offresAFaire[0], $a['aFaire'], true)));
verifie('sa fonction dit les offres, les bureaux et la livraison ; quatre questions, « Où en sont mes offres ? » d’abord, la concurrence gardée',
    $sv['fonction'] === 'Offres, bureaux, livraison, panier' && count($sv['questions']) === 4 && $sv['questions'][0] === 'Où en sont mes offres ?'
    && in_array('Mes prix sont-ils bien placés face à la concurrence ?', $sv['questions'], true), json_encode($sv['questions'], JSON_UNESCAPED_UNICODE));
$TROOP['code'] = 0;
verifie('Troop muet : les offres restent à faire', $agent(agtEquipe(2, $troop, null, static fn (int $s) => $offresAFaire), 'specialiste-vente')['aFaire'] === $offresAFaire);
$TROOP['code'] = 200;
verifie('une lecture des offres qui casse ne casse pas l’équipe', count(agtEquipe(2, $troop, null, static function (int $s): array { throw new RuntimeException('TF Buddy muet'); })['agents']) === 12);
verifie('« offres » est une page du dashboard', (bool) preg_match("/\\['offres', '/", (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js')));
$noms = array_column(amOutils(), 'name');
verifie('l’outil offres_clients : à la fin des outils (le préfixe gardé ne bouge pas), au catalogue des mesures, et la consigne le nomme',
    $noms[count($noms) - 2] === 'offres_clients' && count(array_unique($noms)) === count($noms) && str_contains(json_encode(AM_KPIS, JSON_UNESCAPED_UNICODE), 'offres_clients')
    && str_contains(AM_SYSTEME, 'offres_clients'), json_encode(array_slice($noms, -3)));
echo "Le Directeur financier et les impayés (09/12/2026)\n";
$impAFaire = [['faire' => 'Valider les rappels de paiement', 'raison' => '2 entreprises : le rappel est écrit, il attend votre accord', 'vue' => 'factures:emises:impayes', 'bouton' => 'Ouvrir les impayés']];
$EF = agtEquipe(2, $troop, null, static fn (int $s) => [], static fn (int $s) => $s === 2 ? $impAFaire : []);
$df = $agent($EF, 'directeur-financier');
verifie('les rappels qui attendent le magasin dans Factures, en tête de ses « à faire »', $df['aFaire'][0] === $impAFaire[0], json_encode($df['aFaire'], JSON_UNESCAPED_UNICODE));
verifie('… à lui seul', !array_filter($EF['agents'], static fn ($a) => $a['id'] !== 'directeur-financier' && in_array($impAFaire[0], $a['aFaire'], true)));
verifie('sa fonction dit les impayés ; « Où en sont mes impayés ? » d’abord ; il a un rapport',
    $df['fonction'] === 'Ventes, marges, coûts, impayés' && $df['questions'][0] === 'Où en sont mes impayés ?' && count($df['questions']) <= 4 && $df['rapport'] === true, json_encode($df, JSON_UNESCAPED_UNICODE));
$TROOP['code'] = 0;
verifie('Troop muet : les rappels restent à faire', $agent(agtEquipe(2, $troop, null, static fn (int $s) => [], static fn (int $s) => $impAFaire), 'directeur-financier')['aFaire'] === $impAFaire);
$TROOP['code'] = 200;
verifie('une lecture des impayés qui casse ne casse pas l’équipe', count(agtEquipe(2, $troop, null, null, static function (int $s): array { throw new RuntimeException('TF Buddy muet'); })['agents']) === 12);
verifie('« factures:emises:impayes » est une destination connue, et factures.js l’ouvre', agtDestinationConnue('factures:emises:impayes')
    && str_contains((string) file_get_contents(__DIR__ . '/../public/dashboard/factures.js'), "o.intention.filtre === 'impayes'"));
verifie('l’outil impayes_clients : le dernier des outils, au catalogue des mesures, et la consigne le nomme',
    end($noms) === 'impayes_clients' && str_contains(json_encode(AM_KPIS, JSON_UNESCAPED_UNICODE), 'impayes_clients') && str_contains(AM_SYSTEME, 'impayes_clients'), json_encode(array_slice($noms, -3)));
verifie('la conversation du Spécialiste vente : un groupe « Les offres »', in_array('Les offres', array_column(AIV_QUESTIONS['groupes'], 0), true));

echo "Ce qui part au navigateur\n";
$P = agtPublic($E);
verifie('ni le ton de l’humeur ni les mesures internes', !array_filter($P['agents'], static fn ($a) => array_filter(array_keys($a), static fn ($k) => $k[0] === '_')) && !str_contains(json_encode($P), 'Alarmé'));
$_GET = ['shop' => 'abc'];
$r = ep_assistant_equipe();
verifie('la route refuse un magasin illisible (422)', isset($r['error']) && http_response_code() === 422);
http_response_code(200);

echo "Troop muet\n";
$TROOP['code'] = 0;
$M = agtEquipe(2, $troop);
verifie('les douze agents restent, dans l’ordre de la maquette, sans humeur ni « à faire », avec leur portrait neutre', $M['troop'] === false && count($M['agents']) === 12
    && array_column($M['agents'], 'id') === array_keys(AGT_AGENTS) && !array_filter($M['agents'], static fn ($a) => $a['humeur'] !== null || $a['aFaire'] !== [])
    && $M['agents'][0]['portrait'] === '/trooper/metiers/trooper_M04-direction_MET-23_controle-qualite_H3-neutre.svg' && $M['agents'][3]['nom'] === 'Spécialiste R.H.', json_encode(array_column($M['agents'], 'id')));
verifie('sans jeton de service, rien ne part vers Troop', agtTroopAppel(['op' => 'equipe']) === [0, null]);
Db::$cles = ['erp_jeton_service' => 'jeton', 'tro_api_url' => 'https://troop.exemple.test/api/'];
erpCle('');
verifie('l’adresse de Troop : la clé tro_api_url d’erp_cles, sinon ce serveur', agtTroopUrl() === 'https://troop.exemple.test/api' && AGT_TROOP_DEFAUT === 'http://127.0.0.1/trooper/api');
$TROOP['code'] = 200;
$TROOP['sans'] = ['community-manager'];
verifie('un poste éteint au back office de Troop n’est pas montré', count(agtEquipe(2, $troop)['agents']) === 11);
$TROOP['sans'] = [];

echo "L'agent qui répond\n";
$TROOP['recu'] = [];
$a = agtChoisir('directeur-financier', 'Où en est mon mois ?', 2, $troop);
verifie('l’agent choisi par le magasin : lui, sans demander à Troop qui la question regarde', $a['id'] === 'directeur-financier' && $a['devine'] === false && array_column($TROOP['recu'], 'op') === ['equipe'] && agtMoteur($a) === 'pierre');
$a = agtChoisir('', 'Que publier sur Facebook ?', 2, $troop);
verifie('sans agent choisi : celui que la question regarde, d’après Troop', $a['id'] === 'community-manager' && $a['devine'] === true && end($TROOP['recu'])['op'] === 'concerne');
$TROOP['concerne'] = null;
verifie('une question que personne ne revendique, ou un agent inconnu : l’assistant de direction', agtChoisir('', 'Bonjour', 2, $troop)['id'] === 'assistant-direction' && agtChoisir('pierre', 'Bonjour', 2, $troop)['id'] === 'assistant-direction');
verifie('un navigateur resté sur l’écran d’avant (« professeur », « vente ») : leur successeur répond', agtChoisir('professeur', 'x', 2, $troop)['id'] === 'formateur' && agtChoisir('vente', 'x', 2, $troop)['id'] === 'specialiste-vente');
verifie('les moteurs : le Formateur répond avec le manuel, le Spécialiste vente avec les prix et les bundles, les autres avec la fiche',
    agtMoteur(agtChoisir('formateur', 'x', 2, $troop)) === 'professeur' && agtMoteur(agtChoisir('specialiste-vente', 'x', 2, $troop)) === 'vente' && agtMoteur(agtChoisir('acheteur', 'x', 2, $troop)) === 'pierre');
verifie('la clé gardée avec la question tient dans 20 caractères et reste propre à chaque agent', count(array_unique(array_map('agtCleGardee', array_keys(AGT_AGENTS)))) === 12
    && max(array_map(static fn ($k) => strlen(agtCleGardee($k)), array_keys(AGT_AGENTS))) <= 20 && agtNomsGardes()['responsable-producti']['nom'] === 'Responsable production');

echo "Le personnage\n";
$p = agtPersona(agtChoisir('controle-qualite', 'x', 2, $troop));
verifie('qui il est, ce qu’il suit, son humeur pour CE magasin et le ton qui va avec, poli', str_contains($p, 'Tu es Contrôle qualité') && str_contains($p, 'tâches, notes des contrôles, réclamations')
    && str_contains($p, 'pour ce magasin : furieux') && str_contains($p, 'Alarmé') && str_contains($p, 'jamais d\'insulte') && str_contains($p, 'Tu vouvoies'), $p);
verifie('ce qu’il a mesuré, en % de l’objectif', str_contains($p, '- 13 tâches obligatoires d\'hier pas faites : 0 % de l\'objectif') && str_contains($p, 'aucun chiffre absent'), $p);
$p = agtPersona(agtChoisir('acheteur', 'x', 2, $troop));
verifie('l’humeur du réseau n’est pas reprochée au magasin', str_contains($p, 'pour le réseau') && str_contains($p, 'ne le lui reproche pas') && str_contains($p, '(chiffre du réseau)'), $p);
// Face à UN magasin, l'agent ne dit jamais « chaque magasin » (04/12/2026, Sam) : la consigne au modèle, et les textes du module
verifie('la consigne au modèle : l’agent de CE magasin, « votre magasin », jamais « chaque magasin »', str_contains($p, "l'agent de CE magasin") && str_contains($p, 'jamais « chaque magasin »'), $p);
$textes = [];
array_walk_recursive($E, static function ($v) use (&$textes): void { if (is_string($v)) { $textes[] = $v; } });
foreach ([AGT_AGENTS, AGT_ACTIONS, AGT_ACTIONS_OUINON, AGT_ROUTES] as $c) { array_walk_recursive($c, static function ($v) use (&$textes): void { if (is_string($v)) { $textes[] = $v; } }); }
$fautes = array_values(array_filter($textes, static fn ($t) => preg_match('/chaque\s+(?:magasin|boutique)|(?:magasin|boutique)\s+par\s+(?:magasin|boutique)|\bpar\s+(?:magasin|boutique)\b/iu', $t)));
verifie('aucun texte de l’équipe rendue au dashboard ni des règles du module (' . count($textes) . ') ne dit « chaque magasin » ni « par magasin »', count($textes) > 100 && $fautes === [], implode(' | ', array_slice($fautes, 0, 6)));

echo "L'appel au modèle\n";
$appels = [];
$faux = static function (array $corps, array $c) use (&$appels): array {
    $appels[] = $corps;
    $raw = json_encode(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => '{"titre":"Réponse"}']], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]]);
    return [json_decode($raw, true), json_decode($raw), null];
};
$faits = ['magasin' => 'magasin 2', 'aujourdhui' => date('Y-m-d') . ' (vendredi)', 'mesures' => ['foodCost' => ['moisEnCours' => 43.0, 'base' => ['ca' => 30000.0]]]];
$a = agtChoisir('controle-qualite', 'Où en sont mes contrôles ?', 2, $troop);
$R = amDemander($faits, 'Où en sont mes contrôles ?', [], agtMoteur($a), 2, $faux, $a);
$sys = implode("\n", array_column($appels[0]['system'], 'text'));
verifie('un agent sur la fiche : son personnage remplace celui du coach, sans objectifs 2026', ($R['reponse']['titre'] ?? '') === 'Réponse' && str_contains($sys, 'Tu es Contrôle qualité')
    && !str_contains($sys, 'Mr. Pierre') && count($appels[0]['messages'][0]['content']) === 2, $sys);
$appels = [];
$a = agtChoisir('specialiste-vente', 'Quel bundle créer ?', 2, $troop);
amDemander($faits, 'Quel bundle créer ?', [], agtMoteur($a), 2, $faux, $a);
$sys = implode("\n", array_column($appels[0]['system'], 'text'));
verifie('le Spécialiste vente garde le métier du Coach Vente (prix, bundles), ses objectifs 2026 et leur état, sous son nom', str_contains($sys, 'Tu es Spécialiste vente') && !str_contains($sys, 'Tu es Coach Vente')
    && str_contains($sys, 'expert de la vente au comptoir') && str_contains($sys, 'Food cost : 40 % au plus') && str_contains($appels[0]['messages'][0]['content'][1]['text'] ?? '', 'Bloc « objectifs »')
    && in_array('prix_a_monter', array_column($appels[0]['tools'], 'name'), true), $sys);
$appels = [];
$a = agtChoisir('formateur', 'Comment ouvrir le magasin ?', 2, $troop);
amDemander(['aujourdhui' => date('Y-m-d') . ' (vendredi)', 'sommaire' => '1 · SOP-01 · sop · Ouverture'], 'Comment ouvrir le magasin ?', [], agtMoteur($a), 2, $faux, $a);
$sys = implode("\n", array_column($appels[0]['system'], 'text'));
verifie('le Formateur est l’agent du manuel (le Professeur d’avant), sous son nom', str_contains($sys, AIA_SYSTEME_PROF) && str_contains($sys, 'tu t\'appelles Formateur') && str_contains($appels[0]['messages'][0]['content'][0]['text'], 'Sommaire du manuel'), mb_substr($sys, -300));
$appels = [];
amDemander($faits, 'Ma journée ?', [], 'pierre', 2, $faux);
verifie('sans agent (un appel d’avant) : le coach, comme avant', str_contains(implode("\n", array_column($appels[0]['system'], 'text')), 'Tu es Mr. Pierre'));

echo "Les questions toutes prêtes\n";
$Q = ep_assistant_questions();
verifie('les tuiles communes, et les listes propres au Formateur et au Spécialiste vente ; plus de liste d’assistants', count($Q['tuiles']) === 4 && isset($Q['parTon']['formateur']['tuiles'], $Q['parTon']['specialiste-vente']['groupes'])
    && !isset($Q['tons']) && !isset($Q['tonDefaut']) && $Q['actif'] === true, json_encode(array_keys($Q)));
verifie('le nom et le portrait neutre de chaque agent, sans demander à Troop', count($Q['agents']) === 12 && $Q['agents']['formateur'] === ['nom' => 'Formateur', 'portrait' => '/trooper/metiers/trooper_M04-direction_' . AGT_AGENTS['formateur']['code'] . '_formateur_H3-neutre.svg']);

echo "Le budget IA du magasin (05/12/2026)\n";
$vus = [];
$troopB = static function (array $c, int $d = 5) use (&$vus): array {
    $vus[] = $c;
    if ($c['op'] === 'budget') { return [200, ['budget' => ['mois' => '2026-12', 'budget' => 500, 'depense' => 88.0, 'pct' => 18, 'epuise' => false] + (!empty($c['detail']) ? ['detail' => ['questions' => 31, 'textes' => 12, 'pub' => 45]] : [])]]; }
    if ($c['op'] === 'conso') { return [200, ['budget' => ['mois' => '2026-12', 'budget' => 500, 'depense' => 91.5, 'pct' => 18, 'epuise' => false]]]; }
    return [404, null];
};
$B = agtBudget(2, $troopB, true);
verifie('le budget lu chez Troop : montré, le reste, le mois, le retour le 1ᵉʳ', $B !== null && $B['budget'] === 500.0 && $B['depense'] === 88.0 && $B['reste'] === 412.0 && $B['pct'] === 18
    && $B['epuise'] === false && $B['moisNom'] === 'décembre' && $B['revient'] === '1ᵉʳ janvier', json_encode($B, JSON_UNESCAPED_UNICODE));
verifie('le détail par usage, demandé seulement par la jauge', $B['detail'] === ['questions' => 31.0, 'textes' => 12.0, 'pub' => 45.0, 'voix' => 0.0] && $vus[0]['detail'] === true
    && !isset(agtBudget(2, $troopB)['detail']) && !isset($vus[1]['detail']));
verifie('la demande porte le client et la boutique, jamais un autre magasin', $vus[0]['client'] === 'atelier-by' && $vus[0]['boutique']['id'] === '2');
verifie('ni coût réel ni coefficient ne sortent', agtBudgetDe(['mois' => '2026-12', 'budget' => 500, 'depense' => 10, 'coef' => 5, 'reel_depense' => 2, 'reel_budget' => 100]) === ['mois' => '2026-12', 'moisNom' => 'décembre',
    'budget' => 500.0, 'depense' => 10.0, 'reste' => 490.0, 'pct' => 2, 'epuise' => false, 'revient' => '1ᵉʳ janvier']);
$E = agtBudgetDe(['mois' => '2026-06', 'budget' => 500, 'depense' => 492, 'epuise' => true]);
verifie('épuisé (la marge de Troop comprise) : il ne reste rien, et la phrase dit le mois et le retour', $E['epuise'] === true && $E['reste'] === 0.0
    && agtBudgetEpuise($E) === 'Le budget IA de juin est épuisé : vos agents répondent de nouveau le 1ᵉʳ juillet.', agtBudgetEpuise($E));
verifie('Troop muet, ou une réponse sans budget : pas de budget (la question passe, la jauge se tait)', agtBudget(2, static fn () => [0, null]) === null
    && agtBudget(2, static fn () => [200, ['budget' => 'x']]) === null && agtBudget(2, static function () { throw new RuntimeException('x'); }) === null);
$vus = [];
$C = agtConso(2, 731, 'claude-opus-5-5', ['input_tokens' => 20000, 'cache_read_input_tokens' => 5000, 'output_tokens' => 1500], 'Assistant IA · Acheteur', $troopB);
verifie('une question déclarée à Troop : sa référence, le modèle, les jetons ; le budget revient', ($C['depense'] ?? 0) === 91.5 && $vus[0]['op'] === 'conso' && $vus[0]['ref'] === 'assistant:731'
    && $vus[0]['modele'] === 'claude-opus-5-5' && $vus[0]['usage']['output_tokens'] === 1500 && $vus[0]['libelle'] === 'Assistant IA · Acheteur' && $vus[0]['boutique']['id'] === '2', json_encode($vus));
$vus = [];
verifie('rien à compter (pas de modèle, pas de jeton) : rien ne part', agtConso(2, 5, '', ['input_tokens' => 10], 'x', $troopB) === null && agtConso(2, 5, 'claude-opus-5-5', [], 'x', $troopB) === null && $vus === []);
agtConso(2, null, 'claude-opus-5-5', ['input_tokens' => 10], 'x', $troopB);
verifie('une question que la base n’a pas gardée a quand même une référence, à ce magasin', (bool) preg_match('/^assistant:s2-[0-9a-f]{12}$/', $vus[0]['ref'] ?? ''), $vus[0]['ref'] ?? '');
verifie('la réponse de l’agent porte « sansReponse », obligatoire', in_array('sansReponse', amSchema()['required'], true) && amSchema()['properties']['sansReponse'] === ['type' => 'boolean']);
verifie('les consignes communes disent quand le mettre', str_contains(AIA_CONSIGNES, '`sansReponse`') && str_contains(AIA_SYSTEME_PROF, '`sansReponse`'));

echo "\n" . ($ko === 0 ? "Tout est vert : $ok vérifications." : "$ko échec(s), $ok réussite(s).") . "\n";
exit($ko === 0 ? 0 : 1);
