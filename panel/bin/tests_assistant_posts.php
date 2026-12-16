#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des routes, sans en-têtes déjà partis

/**
 * Tests de « le community manager prépare et programme des posts » (src/assistant_posts.php, 09/12/2026) — sans base,
 * sans réseau : un Marketing simulé (la doublure de cmAppel) qui note ce qu'il reçoit.
 *
 *   php panel/bin/tests_assistant_posts.php
 *
 * On vérifie : l'adresse et le jeton de la demande, le magasin (celui de la requête, jamais un autre), ce qui part du
 * navigateur (les champs d'une proposition, rien d'autre), ce qui revient à l'écran, les refus du Marketing dits tels
 * quels, l'issue incertaine d'un lot jamais renvoyé, les jours que l'agent choisit dans les places de la semaine.
 */
$ADRESSE = 'https://marketing.test/marketing/social/api/v1/social';
$JETON = 'jeton-de-service';
function dsAdresseSocial(): string { global $ADRESSE; return $ADRESSE; }
function erpCle(string $k): string { global $JETON; return $k === 'erp_jeton_service' ? $JETON : ''; }
$BODY = [];
function body(): array { global $BODY; return $BODY; }
$JOURNAL = [];
function journalAdd(string $a, string $b, mixed $c, string $m): void { global $JOURNAL; $JOURNAL[] = $m; }
/** Le Marketing simulé : $REPONSE(url, méthode, corps) → [code, json, brut, parti] ; $APPELS note tout. */
$APPELS = []; $REPONSE = null;
function cmAppel(string $url, string $methode, ?array $corps, string $jeton, int $delai = 25): array
{
    global $APPELS, $REPONSE;
    $APPELS[] = ['url' => $url, 'methode' => $methode, 'corps' => $corps, 'jeton' => $jeton, 'delai' => $delai];
    return $REPONSE($url, $methode, $corps);
}

require __DIR__ . '/../src/assistant_posts.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
/** Une demande à une route : [code HTTP, réponse]. */
function route(callable $f, array $corps = [], array $get = []): array
{
    global $BODY, $APPELS; $BODY = $corps; $_GET = $get; $APPELS = []; http_response_code(200);
    $r = $f();
    return [http_response_code(), $r];
}
$j = static fn (int $n): string => date('Y-m-d', strtotime("+$n days"));

/* Un calendrier de trois semaines à partir d'un lundi : tous les jours ouverts, 2 places par semaine. */
$lundi = date('Y-m-d', strtotime('monday next week'));
$d = static fn (int $n): string => date('Y-m-d', strtotime("+$n days", strtotime($lundi)));
$jours = [];
for ($i = 0; $i < 21; $i++) { $jours[] = ['jour' => $d($i), 'ouvert' => true, 'raison' => null, 'prevus' => 0]; }
$cal = ['jours' => $jours, 'places' => [$d(0) => 2, $d(7) => 2, $d(14) => 2], 'quota' => 3, 'heureMin' => '08:00', 'heureMax' => '20:00'];
$regles = ['quotaSemaine' => 3, 'heureMin' => '08:00', 'heureMax' => '20:00', 'delaiMinHeures' => 24, 'horizonJours' => 21, 'jours' => [1, 2, 3, 4, 5, 6], 'remiseMax' => 30, 'promoDureeMax' => 7, 'validation' => 'jamais'];
$calRep = ['calendrier' => $cal, 'postsMax' => 9, 'semaine' => ['quota' => 3, 'programmes' => 1], 'regles' => $regles,
    'modeles' => [['id' => 'fp-produit', 'nom' => 'Produit du jour', 'type' => 'Produit', 'promo' => ['kind' => 'aucune', 'min' => 5, 'max' => 30]], 'pas un modèle']];

echo "Le calendrier\n";
$REPONSE = static fn () => [200, $calRep, '', true];
[$code, $r] = route('ep_assistant_posts', [], ['shop' => '4']);
verifie('la demande part au Marketing : son adresse, le jeton de service, le magasin de la requête, en lecture', $code === 200 && count($APPELS) === 1
    && $APPELS[0]['url'] === $ADRESSE . '/integration/franchise/calendrier?shop=4' && $APPELS[0]['methode'] === 'GET' && $APPELS[0]['corps'] === null && $APPELS[0]['jeton'] === $JETON, json_encode($APPELS));
verifie('l’écran reçoit le calendrier, les places, les règles du réseau et les modèles (une entrée illisible écartée)', $r['lu'] === true && count($r['calendrier']['jours']) === 21
    && $r['postsMax'] === 9 && $r['semaine'] === ['quota' => 3, 'programmes' => 1] && $r['regles']['quotaSemaine'] === 3 && count($r['modeles']) === 1, json_encode(array_keys($r)));
[$code, $r] = route('ep_assistant_posts', [], ['shop' => '4 OR 1=1']);
[$c2] = route('ep_assistant_posts', [], ['shop' => ['4']]);
[$c3] = route('ep_assistant_posts', [], []);
verifie('un magasin illisible : 422, rien n’est demandé au Marketing', $code === 422 && $c2 === 422 && $c3 === 422 && $APPELS === [], json_encode([$code, $c2, $c3]));
$REPONSE = static fn () => [0, null, '', false];
[$code, $r] = route('ep_assistant_posts', [], ['shop' => '4']);
verifie('le Marketing muet : « pas lu », avec la raison — jamais un calendrier inventé', $code === 200 && $r['lu'] === false && str_contains($r['erreur'], 'ne répond pas') && !isset($r['calendrier']), json_encode($r));
$REPONSE = static fn () => [403, ['error' => 'L’espace franchisé est fermé par le franchiseur.'], '', true];
[$code, $r] = route('ep_assistant_posts', [], ['shop' => '4']);
verifie('l’espace fermé par le réseau est dit tel quel', $r['lu'] === false && $r['erreur'] === 'L’espace franchisé est fermé par le franchiseur.', json_encode($r));
$REPONSE = static fn () => [200, ['calendrier' => 'cassé'], '', true];
[$code, $r] = route('ep_assistant_posts', [], ['shop' => '4']);
verifie('une réponse sans calendrier : « pas lu »', $r['lu'] === false && $r['erreur'] !== '', json_encode($r));
$ADRESSE = '';
[$code, $r] = route('ep_assistant_posts', [], ['shop' => '4']);
verifie('le lien pas réglé (adresse du Marketing absente) : dit, rien n’est demandé', $r['lu'] === false && str_contains($r['erreur'], 'n’est pas réglé') && $APPELS === [], json_encode($r));
$ADRESSE = 'https://marketing.test/marketing/social/api/v1/social'; $JETON = '';
[$code, $r] = route('ep_assistant_posts', [], ['shop' => '4']);
verifie('le jeton de service absent : dit, rien n’est demandé', $r['lu'] === false && $APPELS === [], json_encode($r));
$JETON = 'jeton-de-service';

echo "Les jours que l’agent choisit\n";
$pris = agpJours($cal, 3);
verifie('trois posts : des jours ouverts, deux au plus dans la première semaine (ses places), à trois jours d’écart', count($pris) === 3 && $pris === [$d(0), $d(3), $d(7)], json_encode($pris));
$cal2 = $cal; $cal2['jours'][0]['prevus'] = 1; $cal2['jours'][1]['ouvert'] = false; $cal2['places'][$d(0)] = 1;
$pris = agpJours($cal2, 2);
verifie('un jour qui a déjà un post et un jour fermé passent après : le premier jour libre, puis la semaine suivante', $pris === [$d(2), $d(7)], json_encode($pris));
$cal3 = $cal; $cal3['places'] = [$d(0) => 0, $d(7) => 1, $d(14) => 0];
verifie('pas plus que les places : une seule place sur trois semaines, un seul jour', agpJours($cal3, 5) === [$d(7)], json_encode(agpJours($cal3, 5)));
$cal4 = ['jours' => array_slice($jours, 0, 3), 'places' => [$d(0) => 3]];
verifie('trois places dans trois jours qui se suivent : les trois, faute de mieux', agpJours($cal4, 3) === [$d(0), $d(1), $d(2)], json_encode(agpJours($cal4, 3)));
verifie('zéro post, un calendrier vide, plus de neuf : rien, rien, neuf au plus', agpJours($cal, 0) === [] && agpJours([], 3) === [] && count(agpJours(['jours' => $jours, 'places' => [$d(0) => 9, $d(7) => 9, $d(14) => 9]], 40)) === 9);

echo "Les règles que l’agent cite\n";
$REPONSE = static fn () => [200, $calRep, '', true];
$t = (string) agpReglesTexte(4);
verifie('lues au Marketing : le quota, les heures, le délai, la remise, les jours ouverts, les modèles, où en est la semaine', str_contains($t, '3 post(s) par semaine') && str_contains($t, 'entre 08:00 et 20:00')
    && str_contains($t, '24 h') && str_contains($t, '30 %') && str_contains($t, 'lundi, mardi') && !str_contains($t, 'dimanche') && str_contains($t, 'Produit du jour') && str_contains($t, '1 post(s) du magasin sur 3'), $t);
verifie('jamais « chaque magasin » ni « par magasin » dans ce que l’agent lit', !preg_match('/chaque magasin|par magasin|les magasins/iu', $t), $t);
$REPONSE = static fn () => [0, null, '', false];
verifie('le Marketing muet : pas de règles (l’agent ne les invente pas)', agpReglesTexte(4) === null);

echo "Les propositions\n";
$prop = ['jour' => $d(0), 'heure' => '10:30', 'modele' => 'fp-produit', 'modeleNom' => 'Produit du jour', 'produit' => 'p1', 'remise' => null, 'offre' => null, 'prixPromo' => null, 'du' => null, 'au' => null,
    'phrase' => '', 'idee' => 'La brioche du matin', 'titre' => 'Brioche', 'texte' => 'Brioche croustillante : 4,20 €.', 'erreurs' => [], 'canaux' => ['fb' => true, 'ig' => true],
    'image' => 'data:image/jpeg;base64,' . base64_encode(str_repeat('x', 300)), 'secret' => 'ne sort pas'];
$REPONSE = static fn () => [200, ['propositions' => [$prop, ['image' => 'javascript:alert(1)', 'jour' => $d(3), 'erreurs' => ['Produit inconnu.', 7]] + $prop], 'phrase' => 'Voilà.',
    'semaines' => [['lundi' => $d(0), 'utilises' => 1, 'quota' => 3], 'cassé']], '', true];
[$code, $r] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'jours' => [$d(3), $d(0), $d(0), 'demain', ['x']], 'idee' => "  la  brioche\n du matin ", 'boutique' => 9, 'propositions' => [['jour' => $d(0)]]]);
$c = $APPELS[0]['corps'] ?? [];
verifie('la demande : le magasin de la requête, le genre, les jours lisibles sans doublon, l’idée nettoyée — rien d’autre', $code === 200 && $APPELS[0]['url'] === $ADRESSE . '/integration/franchise/propositions'
    && $APPELS[0]['methode'] === 'POST' && $c === ['shop' => '4', 'genre' => 'proposer', 'jours' => [$d(3), $d(0)], 'idee' => 'la brioche du matin'], json_encode($c));
verifie('l’écran reçoit les champs connus d’une proposition ; un aperçu qui n’est pas une image est retiré, les erreurs sont du texte', count($r['propositions']) === 2 && !isset($r['propositions'][0]['secret'])
    && str_starts_with((string) $r['propositions'][0]['image'], 'data:image/jpeg;base64,') && $r['propositions'][1]['image'] === null && $r['propositions'][1]['erreurs'] === ['Produit inconnu.']
    && $r['propositions'][0]['texte'] === 'Brioche croustillante : 4,20 €.' && $r['phrase'] === 'Voilà.' && $r['semaines'] === [['lundi' => $d(0), 'utilises' => 1, 'quota' => 3]], json_encode($r));
verifie('une attente longue (Troop écrit, le Marketing dessine)', ($APPELS[0]['delai'] ?? 0) >= 120);
[$code, $r] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'jours' => []]);
[$c2] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'jours' => array_map($d, range(0, 9))]);
[$c3] = route('wr_assistant_posts_propositions', ['shop' => '4.0', 'genre' => 'proposer', 'jours' => [$d(0)]]);
[$c4] = route('wr_assistant_posts_propositions', ['shop' => true, 'genre' => 'proposer', 'jours' => [$d(0)]]);
verifie('sans jour, plus de neuf jours, un magasin qui n’est pas un entier : 422, rien ne part', $code === 422 && $c2 === 422 && $c3 === 422 && $c4 === 422 && $APPELS === [], json_encode([$code, $c2, $c3, $c4]));
[$code, $r] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'autre', 'jour' => $d(0), 'propositions' => [$prop + ['visual' => 'data:image/png;base64,AAAA', 'texteLibre' => 'x'], 'pas une proposition']]);
$c = $APPELS[0]['corps'] ?? [];
verifie('« Une autre idée » : les propositions réduites à leurs champs (ni texte, ni visuel, ni canaux), le jour à refaire', $code === 200 && $c['genre'] === 'autre' && $c['jour'] === $d(0) && count($c['propositions']) === 1
    && array_keys($c['propositions'][0]) === ['jour', 'heure', 'modele', 'produit', 'phrase', 'idee'], json_encode($c));
[$code] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'autre', 'jour' => 'x', 'propositions' => [$prop]]);
verifie('« Une autre idée » sans jour lisible : 422', $code === 422 && $APPELS === []);
$REPONSE = static fn () => [402, ['error' => 'Le budget du mois du community manager est épuisé pour cette boutique.'], '', true];
[$code, $r] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'jours' => [$d(0)]]);
verifie('le budget IA épuisé : 402, la phrase du Marketing, le code que l’écran connaît', $code === 402 && str_contains($r['error'], 'budget du mois') && $r['code'] === 'BUDGET_IA_EPUISE', json_encode($r));
$REPONSE = static fn () => [422, ['error' => 'Le 12 est trop proche.'], '', true];
[$code, $r] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'jours' => [$d(0)]]);
verifie('un refus du Marketing (422) est dit tel quel', $code === 422 && $r['error'] === 'Le 12 est trop proche.');
$REPONSE = static fn () => [401, ['error' => 'jeton'], '', true];
[$code, $r] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'jours' => [$d(0)]]);
$REPONSE = static fn () => [404, null, '<html>404</html>', true];
[$c2, $r2] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'jours' => [$d(0)]]);
$REPONSE = static fn () => [500, null, 'Fatal error', true];
[$c3, $r3] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'jours' => [$d(0)]]);
$REPONSE = static fn () => [0, null, '', true];
[$c4, $r4] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'jours' => [$d(0)]]);
verifie('jeton refusé, Marketing pas à jour, erreur, silence : 502 avec une phrase, jamais le corps brut ; des propositions sans réponse ne sont pas « incertaines »', $code === 502 && str_contains($r['error'], 'jeton de service')
    && $c2 === 502 && str_contains($r2['error'], 'mise à jour') && $c3 === 502 && !str_contains($r3['error'], 'Fatal') && $c4 === 502 && empty($r4['incertain']), json_encode([$r, $r2, $r3, $r4]));

echo "Le lot programmé\n";
$JOURNAL = [];
$resultats = [['jour' => $d(0), 'ok' => true, 'deja' => false, 'id' => 'fp-1', 'statut' => 'Programmé', 'heure' => '10:30', 'titre' => 'Brioche', 'erreur' => null],
    ['jour' => $d(3), 'ok' => false, 'deja' => false, 'id' => null, 'statut' => null, 'heure' => '11:00', 'titre' => 'Pain', 'erreur' => 'Quota atteint : 3 posts cette semaine.'],
    ['jour' => $d(7), 'ok' => true, 'deja' => true, 'id' => 'fp-0', 'statut' => 'Programmé', 'heure' => '09:00', 'titre' => 'Tarte', 'erreur' => null], 'cassé'];
$REPONSE = static fn () => [200, ['resultats' => $resultats, 'programmes' => 1, 'semaines' => [['lundi' => $d(0), 'utilises' => 3, 'quota' => 3]]], '', true];
$lot = [$prop + ['visual' => 'data:image/png;base64,AAAA', 'texte' => 'Texte de l’écran', 'shops' => ['5'], 'status' => 'Publié', 'fb' => false],
    ['jour' => $d(3), 'heure' => '11:00', 'modele' => 'fp-remise', 'produit' => 'p2', 'remise' => 20, 'du' => $d(3), 'au' => $d(6)], ['jour' => $d(7), 'heure' => '09:00', 'modele' => 'fp-produit', 'produit' => 'p3']];
[$code, $r] = route('wr_assistant_posts_programmer', ['shop' => '4', 'propositions' => $lot, 'boutique' => 9]);
$c = $APPELS[0]['corps'] ?? [];
verifie('le lot part au Marketing pour le magasin de la requête, une seule fois', $code === 200 && count($APPELS) === 1 && $APPELS[0]['url'] === $ADRESSE . '/integration/franchise/posts' && $APPELS[0]['methode'] === 'POST'
    && array_keys($c) === ['shop', 'propositions'] && $c['shop'] === '4', json_encode(array_keys($c)));
verifie('du navigateur ne partent que les champs d’une proposition : ni texte, ni visuel, ni boutique, ni statut ; un canal décoché (booléen) part', array_keys($c['propositions'][0]) === ['jour', 'heure', 'modele', 'produit', 'phrase', 'fb']
    && $c['propositions'][0]['fb'] === false
    && $c['propositions'][1] === ['jour' => $d(3), 'heure' => '11:00', 'modele' => 'fp-remise', 'produit' => 'p2', 'remise' => 20, 'du' => $d(3), 'au' => $d(6)] && count($c['propositions']) === 3, json_encode($c['propositions']));
verifie('l’écran reçoit le résultat post par post : programmé, refusé avec sa raison, déjà programmé ; les semaines après', count($r['resultats']) === 3 && $r['programmes'] === 1
    && $r['resultats'][0] === ['jour' => $d(0), 'ok' => true, 'deja' => false, 'dark' => false, 'pub' => null, 'statut' => 'Programmé', 'heure' => '10:30', 'titre' => 'Brioche', 'erreur' => null]
    && $r['resultats'][1]['ok'] === false && $r['resultats'][1]['erreur'] === 'Quota atteint : 3 posts cette semaine.' && $r['resultats'][2]['deja'] === true
    && $r['semaines'] === [['lundi' => $d(0), 'utilises' => 3, 'quota' => 3]], json_encode($r));
verifie('le journal du cockpit dit le magasin, l’agent et ce qui est parti (le post neuf seul)', count($JOURNAL) === 1 && str_contains($JOURNAL[0], 'Magasin 4 (Community manager) : 1 post(s)') && str_contains($JOURNAL[0], $d(0) . ' 10:30')
    && !str_contains($JOURNAL[0], $d(7)), json_encode($JOURNAL));
[$code, $r] = route('wr_assistant_posts_programmer', ['shop' => 4, 'propositions' => []]);
[$c2] = route('wr_assistant_posts_programmer', ['shop' => 4, 'propositions' => [$lot[1], ['jour' => '2026-02-31', 'modele' => 'fp-produit']]]);
[$c3] = route('wr_assistant_posts_programmer', ['shop' => 4, 'propositions' => array_map(static fn ($n) => ['jour' => $d($n), 'modele' => 'fp-produit'], range(0, 12))]);
[$c4] = route('wr_assistant_posts_programmer', ['shop' => 0, 'propositions' => $lot]);
[$c5] = route('wr_assistant_posts_programmer', ['shop' => 4, 'propositions' => 'tout']);
verifie('un lot vide, une proposition illisible (rien ne part, même les autres), plus de douze (le plan du mois, 12/12/2026), sans magasin : 422', $code === 422 && $c2 === 422 && $c3 === 422 && $c4 === 422 && $c5 === 422 && $APPELS === [], json_encode([$code, $c2, $c3, $c4, $c5]));
$JOURNAL = [];
$REPONSE = static fn () => [0, null, '', true];
[$code, $r] = route('wr_assistant_posts_programmer', ['shop' => 4, 'propositions' => $lot]);
verifie('pas de réponse après l’envoi : 504 « issue incertaine », dite, et le lot n’est PAS renvoyé', $code === 504 && $r['incertain'] === true && str_contains($r['error'], 'issue incertaine') && count($APPELS) === 1 && $JOURNAL === [], json_encode([$code, $r, count($APPELS)]));
$REPONSE = static fn () => [0, null, '', false];
[$code, $r] = route('wr_assistant_posts_programmer', ['shop' => 4, 'propositions' => $lot]);
verifie('le Marketing injoignable avant l’envoi : 502, rien n’est parti, ce n’est pas « incertain »', $code === 502 && empty($r['incertain']) && count($APPELS) === 1, json_encode($r));
$REPONSE = static fn () => [403, ['error' => 'L’espace franchisé est fermé par le franchiseur.'], '', true];
[$code, $r] = route('wr_assistant_posts_programmer', ['shop' => 4, 'propositions' => $lot]);
$REPONSE = static fn () => [200, ['ok' => true], '', true];
[$c2, $r2] = route('wr_assistant_posts_programmer', ['shop' => 4, 'propositions' => $lot]);
verifie('l’espace fermé : 403 dit tel quel ; une réponse sans résultats : « incertain », jamais « programmé » ni « réessayez »', $code === 403 && str_contains($r['error'], 'fermé') && $c2 === 504 && !empty($r2['incertain']) && !isset($r2['resultats']) && !str_contains($r2['error'], 'réessayez'), json_encode([$r, $c2, $r2]));
// Une erreur du Marketing au milieu du lot (un délai, une faute après k posts créés) : des posts ont pu partir, l'écran ne doit pas offrir de recommencer.
$REPONSE = static fn () => [500, null, '', true];
[$code, $r] = route('wr_assistant_posts_programmer', ['shop' => 4, 'propositions' => $lot]);
$REPONSE = static fn () => [500, null, '', true];
[$c3, $r3] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'jours' => ['2026-12-15']]);
verifie('une erreur 500 du Marketing à la programmation : 504 « incertain » ; aux propositions (rien n’est écrit) : 502, on peut réessayer', $code === 504 && !empty($r['incertain']) && $c3 === 502 && empty($r3['incertain']), json_encode([$code, $r, $c3, $r3]));
$REPONSE = static function () { throw new RuntimeException('curl a planté'); };
[$code, $r] = route('wr_assistant_posts_programmer', ['shop' => 4, 'propositions' => $lot]);
verifie('une exception pendant l’envoi d’un lot : « incertain », sans la trace', $code === 504 && !str_contains($r['error'], 'curl'), json_encode($r));

echo "Les posts prêts : la gamme en cours, les variations, l’aperçu, le dark post (10/12/2026)\n";
$REPONSE = static fn () => [200, ['sources' => [
    ['id' => 'g-8', 'type' => 'gamme', 'titre' => 'Noël', 'du' => $d(0), 'au' => $d(20), 'detail' => 'Bûches', 'produits' => [
        ['id' => 'p1', 'nom' => 'Pralinéstronk', 'nomNl' => 'Pralinéstronk', 'prix' => '19,90', 'photo' => 'https://r2.test/p1.jpg', 'img' => 'img/illus/buche.svg'],
        ['id' => 'p2', 'nom' => 'Cougnou', 'prix' => '6,50', 'photo' => 'javascript:alert(1)'], 'cassé']],
    ['id' => 'op-x', 'type' => 'operation', 'titre' => 'Les bûches de Noël', 'produits' => []]],
    'lus' => [['nom' => 'Vos gammes en vente', 'lu' => true, 'detail' => 'Noël']], 'fonds' => [['id' => 'creme', 'nom' => 'Crème', 'couleur' => '#F5EFE4'], ['id' => 'rouge', 'nom' => 'Rouge']],
    'variationsMax' => 3, 'pretsMax' => 12], '', true];
[$code, $r] = route('ep_assistant_posts_produits', [], ['shop' => '4']);
verifie('les produits : la demande au Marketing pour le magasin de la requête ; une source sans produit écartée, une photo pas https retirée, un fond inconnu écarté',
    $code === 200 && $APPELS[0]['url'] === $ADRESSE . '/integration/franchise/produits?shop=4' && $APPELS[0]['methode'] === 'GET' && count($r['sources']) === 1
    && $r['sources'][0]['type'] === 'gamme' && array_column($r['sources'][0]['produits'], 'id') === ['p1', 'p2'] && $r['sources'][0]['produits'][0]['photo'] === 'https://r2.test/p1.jpg'
    && $r['sources'][0]['produits'][1]['photo'] === null && !isset($r['sources'][0]['produits'][0]['img']) && array_column($r['fonds'], 'id') === ['creme'], json_encode($r));
verifie('les produits d’un Marketing d’avant : aucune phrase, 45 caractères, deux autres produits', $r['phrases'] === [] && $r['phraseMax'] === 45 && $r['autresMax'] === 2, json_encode($r));
$APPELS = [];
$REPONSE = static fn () => [200, ['sources' => [], 'phrases' => [['id' => 'maison', 'groupe' => 'g', 'texte' => "Chaud et\nfait maison", 'accroche' => 'Aujourd’hui en vitrine', 'x' => 1],
    ['id' => 'vide', 'texte' => '  '], 'cassé'], 'phraseMax' => 45, 'autresMax' => 3], '', true];
[, $rph] = route('ep_assistant_posts_produits', [], ['shop' => '4']);
verifie('les phrases de « La sélection » passent, chacune sur une ligne ; une phrase vide ou illisible écartée ; trois autres produits',
    $rph['phrases'] === [['id' => 'maison', 'groupe' => 'g', 'texte' => 'Chaud et fait maison', 'accroche' => 'Aujourd’hui en vitrine']] && $rph['autresMax'] === 3, json_encode($rph));
$vph = agpVue(['modele' => 'fp-produit', 'mise' => 'selection', 'phraseSelection' => "<b>x</b>\n" . str_repeat('a', 80), 'accrocheSelection' => 7, 'phraseLibre' => 'oui']);
verifie('la vue d’une sélection : la phrase bornée, une accroche illisible nulle, « libre » vrai seulement s’il l’est',
    mb_strlen($vph['phraseSelection']) === 60 && $vph['accrocheSelection'] === null && $vph['phraseLibre'] === false, json_encode($vph));
$APPELS = [];
[$c1] = route('ep_assistant_posts_produits', [], ['shop' => 'x']);
verifie('les produits sans magasin lisible : 422', $c1 === 422 && $APPELS === []);
$img = 'data:image/jpeg;base64,QUJD';
$REPONSE = static fn () => [200, ['prets' => [['jour' => null, 'modele' => 'fp-produit', 'produit' => 'p1', 'fond' => 'ruby', 'cle' => 'fp-produit|p1|ruby', 'source' => 'gamme « Noël »',
    'titre' => 'Pralinéstronk', 'texte' => 'Notre pralinéstronk', 'image' => $img, 'erreurs' => [], 'canaux' => ['fb' => true, 'ig' => true], 'interne' => 'x']], 'reste' => 5], '', true];
[$code, $r] = route('wr_assistant_posts_prets', ['shop' => '4', 'produits' => ['p1', 'p1', '<b>', 7], 'variations' => 9, 'exclure' => ['fp-produit|p1|creme', 'n’importe quoi'], 'boutique' => 5]);
$c = $APPELS[0]['corps'] ?? [];
verifie('les posts prêts : les produits cochés (lisibles, une fois), 3 variations au plus, les clés déjà vues ; le magasin de la requête', $code === 200
    && $APPELS[0]['url'] === $ADRESSE . '/integration/franchise/prets' && $c === ['shop' => '4', 'produits' => ['p1'], 'variations' => 3, 'exclure' => ['fp-produit|p1|creme']], json_encode($c));
verifie('l’écran reçoit les posts prêts (fond, clé, source, aperçu) sans champ inconnu, et ce qui reste', count($r['prets']) === 1 && $r['prets'][0]['fond'] === 'ruby'
    && $r['prets'][0]['cle'] === 'fp-produit|p1|ruby' && $r['prets'][0]['image'] === $img && !isset($r['prets'][0]['interne']) && $r['reste'] === 5, json_encode($r));
[$c1, $x1] = route('wr_assistant_posts_prets', ['shop' => '4', 'produits' => []]);
verifie('aucun produit coché : 422, rien ne part', $c1 === 422 && $APPELS === [], json_encode($x1));

echo "Un autre produit : le webshop du magasin, les meilleures ventes, le chat (12/12/2026)\n";
$REPONSE = static fn () => [200, ['sources' => [
    ['id' => 'g-8', 'type' => 'gamme', 'titre' => 'Noël', 'produits' => [['id' => 'p1', 'nom' => 'Bûche Chocolat', 'prix' => '24,90']]],
    ['id' => 'w-1a2b', 'type' => 'webshop', 'titre' => 'Viennoiserie', 'nombre' => 21, 'produits' => [['id' => 'p2', 'nom' => 'Croissant', 'rang' => 1], ['id' => 'p3', 'nom' => 'Couque au Beurre', 'rang' => 3],
        ['id' => 'p4', 'nom' => 'Couque à la Crème', 'rang' => 5], ['id' => 'p5', 'nom' => 'Mini croissants', 'rang' => 'x']]],
    ['id' => 'w-9f', 'type' => 'webshop', 'titre' => 'Boulangerie', 'nombre' => 26, 'produits' => [['id' => 'p6', 'nom' => 'Pain Demi-Gris', 'rang' => 2], ['id' => 'p7', 'nom' => 'Pain blanc', 'rang' => 4],
        ['id' => 'p8', 'nom' => 'Pain de seigle', 'rang' => 6], ['id' => 'p9', 'nom' => 'Pain aux noix', 'rang' => 7]]]],
    'meilleures' => ['p2', 'p6', 'p-inconnu', 'p3'], 'lus' => [], 'fonds' => [], 'variationsMax' => 3, 'pretsMax' => 12], '', true];
[$code, $rw] = route('ep_assistant_posts_produits', [], ['shop' => '4']);
verifie('les catégories du webshop passent (type webshop, nombre, rang de vente) ; les meilleures ventes, seulement des produits connus',
    $code === 200 && array_column($rw['sources'], 'type') === ['gamme', 'webshop', 'webshop'] && $rw['sources'][1]['nombre'] === 21 && $rw['sources'][1]['produits'][0]['rang'] === 1
    && $rw['sources'][1]['produits'][3]['rang'] === null && $rw['meilleures'] === ['p2', 'p6', 'p3'] && !isset($rw['sources'][0]['nombre']), json_encode($rw, JSON_UNESCAPED_UNICODE));
$REPONSE = static fn () => [200, ['prets' => [], 'reste' => 0], '', true];
[$code] = route('wr_assistant_posts_prets', ['shop' => '4', 'produits' => [], 'gammes' => ['w-1a2b', 'w-1a2b', '<x>', 'w-2', 'w-3', 'w-4'], 'mises' => ['gamme']]);
$c = $APPELS[0]['corps'] ?? [];
verifie('toute une catégorie : sans produit coché, les catégories partent (lisibles, une fois, trois au plus)', $code === 200 && $c['produits'] === [] && $c['gammes'] === ['w-1a2b', 'w-2', 'w-3'], json_encode($c));
$cp = agpComprendre($rw, ['les croissants', 'les couques', 'le pain', 'boulangerie', 'bûches', 'pizza', '  ']);
$T = array_column($cp['termes'], null, 'terme');
verifie('le chat : « croissants » = le Croissant (même nom), « couques » = les deux couques, « bûches » = la gamme ; rien d’inventé',
    array_column($T['les croissants']['produits'], 'id') === ['p2'] && $T['les croissants']['statut'] === 'trouve' && array_column($T['les couques']['produits'], 'id') === ['p3', 'p4']
    && array_column($T['bûches']['produits'], 'id') === ['p1'] && $cp['ids'] === ['p2', 'p3', 'p4', 'p1'] && $T['pizza']['statut'] === 'introuvable' && count($cp['termes']) === 6, json_encode($cp, JSON_UNESCAPED_UNICODE));
verifie('le chat : « le pain » (quatre pains) : l’agent demande — les trois plus vendus et « Toute la catégorie Boulangerie » ; le nom d’une catégorie aussi',
    $T['le pain']['statut'] === 'choix' && array_column($T['le pain']['produits'], 'id') === ['p6', 'p7', 'p8'] && ($T['le pain']['categorie']['id'] ?? '') === 'w-9f' && $T['le pain']['nombre'] === 4
    && $T['boulangerie']['statut'] === 'choix' && ($T['boulangerie']['categorie']['titre'] ?? '') === 'Boulangerie', json_encode($T['le pain'], JSON_UNESCAPED_UNICODE));
$rw2 = $rw; $rw2['sources'][1]['produits'][] = ['id' => 'p10', 'nom' => 'Pain au chocolat', 'rang' => 8]; $rw2['sources'][1]['produits'][] = ['id' => 'p11', 'nom' => 'Pain aux raisins', 'rang' => 9];
$rw2['sources'][2]['produits'] = array_slice($rw2['sources'][2]['produits'], 0, 2);
$cp2 = agpComprendre($rw2, ['pain']);
verifie('le chat : « pain » partagé à égalité entre deux catégories (2 et 2) : l’agent demande, sans « Toute la catégorie » (ambigu)',
    $cp2['termes'][0]['statut'] === 'choix' && $cp2['termes'][0]['categorie'] === null && $cp2['termes'][0]['nombre'] === 4, json_encode($cp2, JSON_UNESCAPED_UNICODE));
$rw3 = $rw; $rw3['sources'][] = ['id' => 'w-pat', 'type' => 'webshop', 'titre' => 'Pâtisserie', 'nombre' => 2, 'produits' => [['id' => 'p12', 'nom' => 'Cannelloni ricotta', 'rang' => 9], ['id' => 'p13', 'nom' => 'Éclair au café', 'rang' => 10]]];
$cp3 = agpComprendre($rw3, ['les canelonis', 'croisant', 'vienoiserie', 'pizza', 'pin', 'le pain']);
$T3 = array_column($cp3['termes'], null, 'terme');
verifie('le chat : un nom mal orthographié prend le produit proche (« canelonis » → Cannelloni, « croisant » → Croissant), dit `proche`',
    $T3['les canelonis']['statut'] === 'trouve' && !empty($T3['les canelonis']['proche']) && array_column($T3['les canelonis']['produits'], 'id') === ['p12']
    && array_column($T3['croisant']['produits'], 'id') === ['p2'] && !empty($T3['croisant']['proche']) && in_array('p12', $cp3['ids'], true), json_encode($cp3, JSON_UNESCAPED_UNICODE));
verifie('le chat : une catégorie mal orthographiée (« vienoiserie ») : l’agent demande, avec la catégorie ; trop loin ou trop court : introuvable ; le bon nom n’est pas `proche`',
    $T3['vienoiserie']['statut'] === 'choix' && ($T3['vienoiserie']['categorie']['id'] ?? '') === 'w-1a2b' && !empty($T3['vienoiserie']['proche'])
    && $T3['pizza']['statut'] === 'introuvable' && $T3['pin']['statut'] === 'introuvable' && empty($T3['le pain']['proche']), json_encode($T3, JSON_UNESCAPED_UNICODE));
verifie('deux mots proches : lettres doublées, une faute, deux dès 7 lettres ; un mot court doit être le même',
    agpProche('canneloni', 'cannelloni') && agpProche('eclaire', 'eclair') && agpProche('bagette', 'baguette') && !agpProche('pin', 'pain') && !agpProche('tarte', 'carte ') && !agpProche('pizza', 'pain'));
$rw4 = $rw3; $rw4['sources'][3]['produits'][] = ['id' => 'p14', 'nom' => 'Damier - 100 g.', 'rang' => null, 'sansPhoto' => true];
$rw4['sources'][1]['produits'][2]['sansPhoto'] = true;   // la couque à la crème
$cp4 = agpComprendre($rw4, ['damier', 'les couques', 'croissant']);
$T4 = array_column($cp4['termes'], null, 'terme');
verifie('sans photo (12/12/2026) : le damier n’est ni coché ni proposé, le terme le dit ; des deux couques, seule celle qui a une photo est cochée, l’autre est nommée',
    $T4['damier']['statut'] === 'sansPhoto' && array_column($T4['damier']['produits'], 'nom') === ['Damier - 100 g.'] && $T4['les couques']['statut'] === 'trouve'
    && array_column($T4['les couques']['produits'], 'id') === ['p3'] && ($T4['les couques']['sansPhoto'] ?? []) === ['Couque à la Crème']
    && $cp4['ids'] === ['p3', 'p2'] && !in_array('p14', $cp4['ids'], true) && !in_array('p4', $cp4['ids'], true), json_encode($cp4, JSON_UNESCAPED_UNICODE));
$REPONSE = static fn () => [200, ['sources' => [['id' => 'w-1', 'type' => 'webshop', 'titre' => 'Biscuiterie', 'produits' => [['id' => 'p14', 'nom' => 'Damier', 'sansPhoto' => true], ['id' => 'p15', 'nom' => 'Spéculoos', 'sansPhoto' => 'oui']]]],
    'meilleures' => [], 'lus' => [], 'fonds' => [], 'variationsMax' => 3, 'pretsMax' => 12], '', true];
[$code, $rw5] = route('ep_assistant_posts_produits', [], ['shop' => '4']);
verifie('le relais passe `sansPhoto` (vrai seulement si le Marketing dit true)', $code === 200 && $rw5['sources'][0]['produits'][0]['sansPhoto'] === true && $rw5['sources'][0]['produits'][1]['sansPhoto'] === false, json_encode($rw5, JSON_UNESCAPED_UNICODE));
verifie('les mots d’un nom : sans accents, au singulier, sans les petits mots', agpMots('Les Couques à la Crème') === ['couque', 'creme'] && agpMots('des pains') === ['pain']);
$REPONSE = static fn () => [200, ['proposition' => ['jour' => $d(2), 'modele' => 'fp-remise', 'produit' => 'p1', 'remise' => 20, 'fond' => 'noir', 'cle' => 'fp-remise|p1|noir', 'image' => $img, 'erreurs' => []]], '', true];
[$code, $r] = route('wr_assistant_posts_apercu', ['shop' => '4', 'proposition' => ['modele' => 'fp-remise', 'produit' => 'p1', 'remise' => 20, 'fond' => 'noir', 'jour' => $d(2),
    'texte' => 'libre', 'visual' => $img, 'fb' => 'oui']]);
$c = $APPELS[0]['corps'] ?? [];
verifie('l’aperçu : seuls les champs d’une proposition partent (ni texte ni visuel ; un canal qui n’est pas un booléen non plus), le post redessiné revient',
    $code === 200 && $c['proposition'] === ['jour' => $d(2), 'modele' => 'fp-remise', 'produit' => 'p1', 'remise' => 20, 'fond' => 'noir'] && $r['proposition']['cle'] === 'fp-remise|p1|noir', json_encode($c));
[$c1] = route('wr_assistant_posts_apercu', ['shop' => '4', 'proposition' => ['fond' => 'rouge']]);
verifie('un aperçu sans modèle : 422', $c1 === 422 && $APPELS === []);
$REPONSE = static fn () => [200, ['options' => [['n' => 1, 'nom' => 'Sans pub', 'montant' => 0], ['n' => 2, 'nom' => 'Coup de pouce', 'montant' => 15, 'jours' => 3, 'rayon' => 8, 'portee' => 1275, 'reel' => 3]],
    'conseil' => 2, 'ouvert' => true, 'raison' => null, 'budget' => ['montant' => 500, 'depense' => 88, 'pct' => 18, 'epuise' => false]], '', true];
[$code, $r] = route('ep_assistant_posts_pub', [], ['shop' => '4']);
verifie('les budgets d’un dark post : ceux de Troop, sans « Sans pub », jamais le réel', $code === 200 && $APPELS[0]['url'] === $ADRESSE . '/integration/franchise/pub-options?shop=4'
    && $r['ouvert'] === true && array_column($r['options'], 'n') === [2] && $r['options'][0]['montant'] == 15 && !str_contains(json_encode($r), 'reel'), json_encode($r));
$REPONSE = static fn () => [200, ['resultats' => [['jour' => $d(2), 'ok' => true, 'deja' => false, 'dark' => true, 'pub' => 15, 'statut' => 'Programmé', 'heure' => '18:00', 'titre' => 'Pralinéstronk']],
    'programmes' => 1, 'semaines' => []], '', true];
$JOURNAL = [];
[$code, $r] = route('wr_assistant_posts_programmer', ['shop' => '4', 'propositions' => [['jour' => $d(2), 'heure' => '18:00', 'modele' => 'fp-remise', 'produit' => 'p1', 'remise' => 20,
    'fond' => 'noir', 'type' => 'dark', 'fb' => true, 'ig' => false, 'pub' => ['n' => 2, 'montant' => 15, 'reel' => 1, 'compte' => 'act_1']]]]);
$c = $APPELS[0]['corps']['propositions'][0] ?? [];
verifie('un dark post part avec son fond, ses canaux et son budget (n, montant ; rien d’autre)', $code === 200 && $c['type'] === 'dark' && $c['fond'] === 'noir' && $c['fb'] === true && $c['ig'] === false
    && $c['pub'] === ['n' => 2, 'montant' => 15.0], json_encode($c));
verifie('le résultat dit le dark post et son montant ; le journal le dit', $r['resultats'][0]['dark'] === true && $r['resultats'][0]['pub'] == 15 && str_contains($JOURNAL[0] ?? '', '(dark post)'), json_encode([$r, $JOURNAL]));
[$code] = route('wr_assistant_posts_programmer', ['shop' => '4', 'propositions' => [['jour' => $d(2), 'modele' => 'fp-produit', 'type' => 'post', 'pub' => ['n' => 3]]]]);
verifie('un post (pas dark) ne porte jamais de budget', !isset($APPELS[0]['corps']['propositions'][0]['pub']), json_encode($APPELS[0]['corps'] ?? null));

echo "Le brief des posts : le but, les produits, le prix, la promotion, le rythme, le style (10/12/2026)\n";
verifie('un brief sans but connu n’en est pas un', agpBrief(null) === null && agpBrief([]) === null && agpBrief(['but' => 'gagner']) === null && agpBrief('venir') === null);
$bf = agpBrief(['but' => 'promo', 'produits' => ['p1', 'p1', '<b>', 7, 'p2'], 'prix' => false, 'promo' => 'remise', 'remise' => 200, 'semaines' => 9, 'rythme' => 0,
    'styles' => ['plein', 'story', 'mot', 7], 'shop' => 5]);
verifie('relu : produits lisibles une fois, sans prix, une remise tapée (200 %) devient « les promos du réseau » (11/12/2026 : jamais une remise inventée), 3 semaines au plus, 1 post au moins, styles connus seulement, rien d’autre',
    $bf === ['but' => 'promo', 'produits' => ['p1', 'p2'], 'prix' => false, 'promo' => 'reseau', 'promoId' => null, 'promoNom' => null, 'remise' => null, 'offre' => null, 'semaines' => 3, 'rythme' => 1, 'styles' => ['plein', 'mot']], json_encode($bf));
$bf = agpBrief(['but' => 'evenement', 'produits' => ['p1'], 'promo' => 'offre', 'offre' => '  1 café offert  ', 'semaines' => 1, 'rythme' => 3]);
verifie('un événement n’a ni produit ni promotion ; une offre tapée ne passe pas ; le prix par défaut', $bf['produits'] === [] && $bf['offre'] === null && $bf['promo'] === 'non' && $bf['prix'] === true && $bf['remise'] === null, json_encode($bf));
$bf = agpBrief(['but' => 'promo', 'produits' => ['p1'], 'promo' => 'menu', 'promoId' => 4, 'promoNom' => 'Menu Lunch · & Boisson']);
$bf2 = agpBrief(['but' => 'promo', 'produits' => ['p1'], 'promo' => 'promotion', 'promoId' => '901']);
verifie('une promotion ou un menu de TF Buddy : son n° (un entier), relu au Marketing ; sans n° lisible : « non »', $bf['promo'] === 'menu' && $bf['promoId'] === 4
    && agpBriefMarketing($bf)['promoId'] === 4 && !isset(agpBriefMarketing($bf)['promoNom']) && $bf2['promo'] === 'non' && $bf2['promoId'] === null, json_encode([$bf, $bf2]));
verifie('une promotion inconnue devient « non »', agpBrief(['but' => 'venir', 'promo' => 'gratuit'])['promo'] === 'non');
verifie('au Marketing : sans le rythme ni les semaines (les jours les portent), sans champ vide', agpBriefMarketing(agpBrief(['but' => 'venir', 'prix' => false]))
    === ['but' => 'venir', 'produits' => [], 'prix' => false, 'promo' => 'non', 'styles' => []], json_encode(agpBriefMarketing(agpBrief(['but' => 'venir', 'prix' => false]))));

// Les menus de TF Buddy (11/12/2026, maquette posts-promos-tfb) : seul leur n° part ; l'écran en reçoit nom, prix, contenu.
$pm = agpProposition(['jour' => '2026-12-20', 'modele' => 'fp-produit', 'produit' => 'p12', 'menu' => 4, 'promotion' => '9'], false, true);
$vm = agpVue(['modele' => 'fp-produit', 'menu' => ['id' => 4, 'nom' => 'Menu Lunch · & Boisson', 'court' => '7,80 €', 'detail' => 'Une boisson · Dessert', 'libelle' => '<b>x</b>', 'prix' => 7.8]]);
verifie('un menu : son n° seul part au Marketing (un n° en texte ne part pas) ; l’écran reçoit son nom, son prix et ce qu’il comprend, rien d’autre',
    ($pm['menu'] ?? null) === 4 && !isset($pm['promotion']) && $vm['menu'] === ['id' => 4, 'nom' => 'Menu Lunch · & Boisson', 'court' => '7,80 €', 'detail' => 'Une boisson · Dessert']
    && agpVue(['menu' => ['id' => 'x']])['menu'] === null, json_encode([$pm, $vm]));

$calc = agpBriefJours($cal, agpBrief(['but' => 'venir', 'semaines' => 2, 'rythme' => 2]));
verifie('« Faire venir », 2 semaines, 2 par semaine : la fin de semaine (jeudi, samedi), deux jours d’écart, 4 posts', $calc['jours'] === [$d(3), $d(5), $d(10), $d(12)] && $calc['demandes'] === 4
    && count($calc['semaines']) === 2 && $calc['semaines'][0] === ['lundi' => $d(0), 'voulus' => 2, 'places' => 2, 'jours' => [$d(3), $d(5)]], json_encode($calc));
$calP = $cal; $calP['places'] = [$d(0) => 3, $d(7) => 3, $d(14) => 3];
$calc = agpBriefJours($calP, agpBrief(['but' => 'promo', 'semaines' => 1, 'rythme' => 3]));
verifie('« Une promotion », 3 posts en une semaine : lundi, mercredi, vendredi', $calc['jours'] === [$d(0), $d(2), $d(4)], json_encode($calc));
$calc = agpBriefJours($cal, agpBrief(['but' => 'calme', 'semaines' => 3, 'rythme' => 3]));
verifie('le quota borne : 3 voulus, 2 places par semaine → 6 posts, 9 demandés ; « Jours calmes » : lundi et mercredi', count($calc['jours']) === 6 && $calc['demandes'] === 9
    && $calc['semaines'][0]['jours'] === [$d(0), $d(2)] && $calc['semaines'][0]['voulus'] === 3 && $calc['semaines'][0]['places'] === 2, json_encode($calc));
$calF = $cal; $calF['jours'][3]['ouvert'] = false; $calF['jours'][5]['prevus'] = 1; $calF['places'][$d(7)] = 0;
$calc = agpBriefJours($calF, agpBrief(['but' => 'venir', 'semaines' => 2, 'rythme' => 2]));
verifie('un jour fermé et un jour qui a déjà un post passent après (vendredi, puis le premier jour libre à deux jours d’écart) ; une semaine pleine ne donne rien', $calc['semaines'][0]['jours'] === [$d(0), $d(4)] && $calc['semaines'][1]['jours'] === [], json_encode($calc));
$calc = agpBriefJours(['jours' => $jours, 'places' => [$d(0) => 9, $d(7) => 9, $d(14) => 9]], agpBrief(['but' => 'gamme', 'semaines' => 3, 'rythme' => 3]), 4);
verifie('jamais plus que le maximum du réseau', count($calc['jours']) === 4, json_encode($calc));
verifie('un calendrier vide : rien', agpBriefJours([], agpBrief(['but' => 'venir']))['jours'] === []);

$calBrief = $calRep + ['styles' => [['id' => 'vitrine', 'nom' => 'Vitrine', 'dit' => 'La photo du produit', 'fond' => 'creme'], ['id' => 'story', 'nom' => 'Story'], ['id' => 'rdv', 'nom' => 'Rendez-vous', 'fond' => 'violet']],
    'buts' => [['id' => 'venir', 'nom' => 'Faire venir en magasin'], ['id' => 'evenement', 'nom' => 'Un événement', 'ouvert' => false], ['id' => 'x', 'nom' => 'X']],
    'briefs' => [['id' => 'weekend', 'nom' => 'Le week-end en magasin', 'brief' => ['but' => 'venir', 'prix' => false, 'semaines' => 2, 'rythme' => 2]], ['id' => 'cassé', 'brief' => ['but' => '?']]]];
$REPONSE = static fn () => [200, $calBrief, '', true];
[$code, $r] = route('ep_assistant_posts', [], ['shop' => '4']);
verifie('le calendrier passe les styles (un inconnu écarté, un fond inconnu devient crème), les buts et les modèles de brief du réseau (relus)', $r['brief'] === true
    && array_column($r['styles'], 'id') === ['vitrine', 'rdv'] && $r['styles'][1]['fond'] === 'creme' && array_column($r['buts'], 'id') === ['venir', 'evenement'] && $r['buts'][0]['ouvert'] === true && $r['buts'][1]['ouvert'] === false
    && count($r['briefs']) === 1 && $r['briefs'][0]['brief']['prix'] === false && $r['briefs'][0]['brief']['rythme'] === 2, json_encode([$r['styles'], $r['buts'], $r['briefs']]));
$REPONSE = static fn () => [200, $calRep, '', true];
[$code, $r] = route('ep_assistant_posts', [], ['shop' => '4']);
verifie('un Marketing d’avant le brief : `brief: false` (l’écran dit « mise à jour à déployer »)', $r['brief'] === false && $r['briefs'] === [], json_encode($r['brief']));

$REPONSE = static function ($url, $m, $corps) use ($calBrief, $prop) {
    if ($m === 'GET') { return [200, $calBrief, '', true]; }
    return [200, ['propositions' => [$prop + ['mise' => 'plein', 'autres' => ['p2', '<x>'], 'sansPrix' => true]], 'phrase' => 'Voilà.', 'semaines' => []], '', true];
};
[$code, $r] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'jours' => [$d(1)], 'idee' => 'les bûches',
    'brief' => ['but' => 'venir', 'produits' => ['p1'], 'prix' => false, 'semaines' => 2, 'rythme' => 2, 'styles' => ['plein']]]);
$c = $APPELS[1]['corps'] ?? [];
verifie('avec un brief : le calendrier lu d’abord, les jours calculés ici (ceux du navigateur ignorés), le brief et l’idée partent',
    $code === 200 && count($APPELS) === 2 && $APPELS[0]['methode'] === 'GET' && $c['jours'] === [$d(3), $d(5), $d(10), $d(12)] && $c['idee'] === 'les bûches'
    && $c['brief'] === ['but' => 'venir', 'produits' => ['p1'], 'prix' => false, 'promo' => 'non', 'styles' => ['plein']], json_encode($c));
verifie('l’écran reçoit le calcul (par semaine) et, pour chaque post, son style, ses autres produits (lisibles) et « sans prix »', $r['calcul']['demandes'] === 4 && count($r['calcul']['semaines']) === 2
    && $r['propositions'][0]['mise'] === 'plein' && $r['propositions'][0]['autres'] === ['p2'] && $r['propositions'][0]['sansPrix'] === true, json_encode($r));
$REPONSE = static fn () => [200, $calRep, '', true];
[$code, $r] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'brief' => ['but' => 'venir']]);
verifie('un brief vers un Marketing d’avant : 502 « mise à jour à déployer », rien n’est demandé à Troop', $code === 502 && str_contains($r['error'], 'mise à jour') && count($APPELS) === 1, json_encode($r));
$calVide = $calBrief; $calVide['calendrier']['places'] = [$d(0) => 0, $d(7) => 0, $d(14) => 0];
$REPONSE = static fn () => [200, $calVide, '', true];
[$code, $r] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'proposer', 'brief' => ['but' => 'venir']]);
verifie('plus de place dans le quota : 422 dit, rien ne part à Troop', $code === 422 && str_contains($r['error'], 'quota') && count($APPELS) === 1, json_encode($r));
$REPONSE = static fn () => [200, ['propositions' => [$prop], 'phrase' => '', 'semaines' => []], '', true];
[$code, $r] = route('wr_assistant_posts_propositions', ['shop' => 4, 'genre' => 'autre', 'jour' => $d(0), 'propositions' => [$prop + ['mise' => 'mot', 'sansPrix' => true, 'autres' => ['p3']]],
    'brief' => ['but' => 'vendre', 'styles' => ['mot']]]);
$c = $APPELS[0]['corps'] ?? [];
verifie('« Une autre idée » avec le brief : il part, sans lire le calendrier ; la proposition garde son style, ses autres produits et « sans prix »', $code === 200 && count($APPELS) === 1
    && $c['brief']['but'] === 'vendre' && $c['propositions'][0]['mise'] === 'mot' && $c['propositions'][0]['sansPrix'] === true && $c['propositions'][0]['autres'] === ['p3'], json_encode($c));
$REPONSE = static fn () => [200, ['resultats' => [], 'programmes' => 0, 'semaines' => []], '', true];
[$code] = route('wr_assistant_posts_programmer', ['shop' => '4', 'propositions' => [['jour' => $d(2), 'modele' => 'fp-produit', 'produit' => 'p1', 'mise' => 'story', 'sansPrix' => 'oui', 'autres' => 'p2'],
    ['jour' => $d(3), 'modele' => 'fp-produit', 'produit' => 'p1', 'mise' => 'selection', 'sansPrix' => true, 'autres' => ['p2', 'p3', 'p4', 'p5'],
        'phraseSelection' => "  Warm en\nhuisgemaakt  "],
    ['jour' => $d(4), 'modele' => 'fp-produit', 'produit' => 'p1', 'mise' => 'selection', 'phraseSelection' => ['x']]]]);
$c = $APPELS[0]['corps']['propositions'] ?? [];
verifie('à la programmation : un style inconnu, un « sans prix » qui n’est pas vrai, des autres illisibles ne partent pas ; trois autres produits au plus (12/12/2026)',
    !isset($c[0]['mise']) && !isset($c[0]['sansPrix']) && !isset($c[0]['autres']) && $c[1]['mise'] === 'selection' && $c[1]['sansPrix'] === true && $c[1]['autres'] === ['p2', 'p3', 'p4'], json_encode($c));
verifie('la phrase d’une sélection passe sur une ligne, sans espaces autour ; une phrase qui n’est pas un texte ne part pas',
    $c[1]['phraseSelection'] === 'Warm en huisgemaakt' && !isset($c[2]['phraseSelection']), json_encode($c));

echo "Le cadeau d'une promotion : deux choix, seulement éteints (12/12/2026)\n";
$APPELS = [];
$REPONSE = static fn () => [200, ['posts' => [], 'semaines' => []], '', true];
[$code] = route('wr_assistant_posts_programmer', ['shop' => '4', 'propositions' => [['jour' => $d(2), 'modele' => 'fp-produit', 'produit' => 'p1', 'sansCadeau' => 'oui', 'sansPastille' => false],
    ['jour' => $d(3), 'modele' => 'fp-produit', 'produit' => 'p1', 'sansCadeau' => true, 'sansPastille' => true]]]);
$c = $APPELS[0]['corps']['propositions'] ?? [];
verifie('« sans cadeau » et « sans pastille » ne partent que vrais',
    !isset($c[0]['sansCadeau']) && !isset($c[0]['sansPastille']) && ($c[1]['sansCadeau'] ?? null) === true && ($c[1]['sansPastille'] ?? null) === true, json_encode($c));
$pr = agpPromo(['id' => 119, 'nom' => 'Cannellonis & Baguette', 'court' => '+1 baguette offerte', 'cadeau' => ['nom' => 'Baguette Tradition', 'phrase' => '+1 baguette offerte pour 2 achetés', 'photo' => true, 'produits' => [9]]]);
verifie('la promotion passe au navigateur avec son cadeau : le nom, la phrase, s’il a une photo — rien d’autre',
    $pr['cadeau'] === ['nom' => 'Baguette Tradition', 'phrase' => '+1 baguette offerte pour 2 achetés', 'photo' => true] && agpPromo(['id' => 3])['cadeau'] === null, json_encode($pr));

echo "Les six mises en page et « La gamme » (10/12/2026)\n";
$REPONSE = static fn () => [200, ['sources' => [['id' => 'g-8', 'type' => 'gamme', 'titre' => 'Noël', 'produits' => [['id' => 'p1', 'nom' => 'Bûche']]]], 'lus' => [], 'fonds' => [],
    'mises' => [['id' => 'vitrine', 'nom' => 'Vitrine', 'detail' => 'Centré'], ['id' => 'gamme', 'nom' => 'La gamme'], ['id' => 'carre', 'nom' => 'Carré'], 'x'], 'variationsMax' => 3], '', true];
[$code, $r] = route('ep_assistant_posts_produits', [], ['shop' => '4']);
verifie('les mises en page offertes : celles de la liste seulement, avec leur nom et leur détail', $code === 200 && array_column($r['mises'], 'id') === ['vitrine', 'gamme']
    && $r['mises'][0]['detail'] === 'Centré' && $r['mises'][1]['nom'] === 'La gamme', json_encode($r['mises'] ?? null));
$REPONSE = static fn () => [200, ['prets' => [], 'reste' => 9], '', true];
[$code] = route('wr_assistant_posts_prets', ['shop' => '4', 'produits' => ['p1'], 'mises' => ['prix', 'etiquette', 'arche', 'carre', 3],
    'exclure' => ['fp-produit|p1|creme|etiquette', 'fp-gamme|p1+p2|noir|gamme', 'fp-offre|p1|ruby|vitrine|p901', 'fp-produit|p1|creme|ETIQUETTE', 'fp-produit|p1|creme|etiquette|x']]);
$c = $APPELS[0]['corps'] ?? [];
verifie('les posts prêts : les mises cochées (connues ; « arche », d’un onglet pas rechargé, se lit L’étiquette, une seule fois) partent ; les clés à quatre parties (une gamme : p1+p2), et celle d’une promotion (|p901), sont gardées, les autres non', $code === 200
    && $c['mises'] === ['prix', 'etiquette'] && $c['exclure'] === ['fp-produit|p1|creme|etiquette', 'fp-gamme|p1+p2|noir|gamme', 'fp-offre|p1|ruby|vitrine|p901']
    && !array_key_exists('sansPrix', $c) && !array_key_exists('promos', $c), json_encode($c));
verifie('« arche » (un onglet pas rechargé, un modèle gardé) se lit L’étiquette : la mise d’un post, les styles d’un brief',
    agpMise('arche') === 'etiquette' && agpMise('etiquette') === 'etiquette' && agpMise('carre') === null && agpMise(3) === null
    && (agpBrief(['but' => 'venir', 'styles' => ['arche', 'gamme', 'mot']])['styles'] ?? null) === ['etiquette', 'mot'],
    json_encode(agpBrief(['but' => 'venir', 'styles' => ['arche', 'gamme', 'mot']])));
[$code] = route('wr_assistant_posts_prets', ['shop' => '4', 'produits' => ['p1'], 'mises' => ['carre']]);
verifie('aucune mise connue : le Marketing choisit (pas de liste vide envoyée)', $code === 200 && !array_key_exists('mises', $APPELS[0]['corps'] ?? []), json_encode($APPELS[0]['corps'] ?? null));
$REPONSE = static fn () => [200, ['proposition' => ['jour' => null, 'modele' => 'fp-gamme', 'produits' => ['p1', 'p2'], 'fond' => 'noir', 'mise' => 'gamme', 'cle' => 'fp-gamme|p1+p2|noir|gamme',
    'image' => $img, 'erreurs' => []]], '', true];
[$code, $r] = route('wr_assistant_posts_apercu', ['shop' => '4', 'proposition' => ['modele' => 'fp-gamme', 'produits' => ['p1', 'p2', '<x>', 'p3', 'p4'], 'fond' => 'noir', 'mise' => 'gamme']]);
$c = $APPELS[0]['corps']['proposition'] ?? [];
verifie('« La gamme » : trois produits lisibles au plus, la mise en page ; la proposition revient avec ses produits et sa mise', $code === 200
    && $c['produits'] === ['p1', 'p2', 'p3'] && $c['mise'] === 'gamme' && $r['proposition']['produits'] === ['p1', 'p2'] && $r['proposition']['mise'] === 'gamme', json_encode([$c, $r]));
[$code] = route('wr_assistant_posts_apercu', ['shop' => '4', 'proposition' => ['modele' => 'fp-produit', 'produit' => 'p1', 'mise' => 'carre']]);
verifie('une mise inconnue ne part pas', $code === 200 && !array_key_exists('mise', $APPELS[0]['corps']['proposition'] ?? []), json_encode($APPELS[0]['corps'] ?? null));

echo "Avec ou sans prix, les promotions du réseau (11/12/2026)\n";
$REPONSE = static fn () => [200, ['sources' => [['id' => 'g-8', 'type' => 'gamme', 'titre' => 'Noël', 'produits' => [['id' => 'p1', 'nom' => 'Bûche', 'promotions' => [
    ['id' => 901, 'type' => 'BUY_X_GET_Y', 'nom' => '2 bûches + 1', 'court' => '2+1', 'libelle' => '2 achetées, la 3e offerte', 'du' => '2026-12-11', 'au' => '2026-12-23', 'portee' => 'Toutes les boutiques',
        'mention' => 'Offre valable…', 'shops' => [5]],
    ['id' => '902', 'court' => 'x'], 'x']]]]], 'lus' => [['nom' => 'Promotions du réseau', 'lu' => true]], 'fonds' => [], 'mises' => [], 'variationsMax' => 3], '', true];
[$code, $r] = route('ep_assistant_posts_produits', [], ['shop' => '4']);
$pp = $r['sources'][0]['produits'][0]['promotions'] ?? null;
verifie('les promotions d’un produit : n°, forme courte, dates, portée ; ni mention ni boutiques ; un n° qui n’est pas un nombre est écarté', $code === 200
    && array_column((array) $pp, 'id') === [901] && $pp[0]['court'] === '2+1' && $pp[0]['au'] === '2026-12-23' && !array_key_exists('mention', $pp[0]) && !array_key_exists('shops', $pp[0]), json_encode($pp));
$REPONSE = static fn () => [200, ['prets' => [['jour' => null, 'modele' => 'fp-offre', 'produit' => 'p1', 'fond' => 'ruby', 'mise' => 'vitrine', 'cle' => 'fp-offre|p1|ruby|vitrine|p901',
    'sansPrix' => true, 'promotion' => ['id' => 901, 'court' => '2+1', 'nom' => '2 bûches + 1', 'du' => '2026-12-11', 'au' => '2026-12-23', 'shops' => [5]], 'jourApercu' => '2026-12-12',
    'image' => $img, 'erreurs' => []]], 'reste' => 0, 'promotionsLues' => true], '', true];
[$code, $r] = route('wr_assistant_posts_prets', ['shop' => '4', 'produits' => ['p1'], 'sansPrix' => true, 'promos' => true]);
$c = $APPELS[0]['corps'] ?? [];
$v = $r['prets'][0] ?? [];
verifie('les posts prêts sans prix et avec un post à la promotion : les deux choix partent ; le post revient avec sa promotion (sans les boutiques) et son jour d’aperçu', $code === 200
    && $c['sansPrix'] === true && $c['promos'] === true && $v['sansPrix'] === true && $v['promotion']['id'] === 901 && !array_key_exists('shops', $v['promotion'])
    && $v['jourApercu'] === '2026-12-12' && $r['promotionsLues'] === true, json_encode([$c, $v, $r['promotionsLues'] ?? null]));
[$code] = route('wr_assistant_posts_prets', ['shop' => '4', 'produits' => ['p1'], 'sansPrix' => 'oui', 'promos' => 1]);
verifie('« sansPrix » et « promos » ne partent que s’ils valent vrai (un booléen)', !array_key_exists('sansPrix', $APPELS[0]['corps'] ?? []) && !array_key_exists('promos', $APPELS[0]['corps'] ?? []), json_encode($APPELS[0]['corps'] ?? null));
$REPONSE = static fn () => [200, ['proposition' => ['jour' => null, 'modele' => 'fp-produit', 'produit' => 'p1', 'fond' => 'creme', 'mise' => 'etiquette', 'image' => $img, 'erreurs' => [],
    'sansPrix' => true, 'promotion' => null]], '', true];
[$code, $r] = route('wr_assistant_posts_apercu', ['shop' => '4', 'proposition' => ['modele' => 'fp-produit', 'produit' => 'p1', 'mise' => 'etiquette', 'sansPrix' => true, 'promotion' => 901,
    'texte' => 'texte libre', 'image' => 'data:x']]);
$c = $APPELS[0]['corps']['proposition'] ?? [];
verifie('un aperçu : sans prix, le n° de la promotion et L’étiquette partent ; ni texte ni visuel', $code === 200 && $c['sansPrix'] === true && $c['promotion'] === 901
    && $c['mise'] === 'etiquette' && !isset($c['texte']) && !isset($c['image']) && $r['proposition']['promotion'] === null, json_encode([$c, $r]));
[$code] = route('wr_assistant_posts_apercu', ['shop' => '4', 'proposition' => ['modele' => 'fp-produit', 'produit' => 'p1', 'sansPrix' => 1, 'promotion' => ['id' => 901, 'libelle' => 'texte libre']]]);
$c = $APPELS[0]['corps']['proposition'] ?? [];
verifie('une promotion qui n’est pas un n° (un objet, son libellé) ne part pas, ni un « sans prix » qui n’est pas vrai', !isset($c['promotion']) && !isset($c['sansPrix']), json_encode($c));
$REPONSE = static fn () => [200, ['resultats' => [], 'programmes' => 0, 'semaines' => []], '', true];
route('wr_assistant_posts_programmer', ['shop' => '4', 'propositions' => [['jour' => $d(2), 'heure' => '15:30', 'modele' => 'fp-produit', 'produit' => 'p1', 'sansPrix' => true, 'promotion' => 901]]]);
$c = $APPELS[0]['corps']['propositions'][0] ?? [];
verifie('programmer : sans prix et le n° de la promotion partent avec le post (le Marketing les relit)', $c['sansPrix'] === true && $c['promotion'] === 901, json_encode($c));

echo "Tout ce qui est lié au produit : les illustrations (12/12/2026)\n";
$REPONSE = static fn ($u, $m, $c) => [200, ['produit' => 'p1', 'auto' => 'mtk:72', 'mediathequeLue' => true, 'illustrations' => [
    ['cle' => 'webshop', 'genre' => 'webshop', 'nom' => 'photo du webshop', 'url' => 'https://r2.example/p1.webp'],
    ['cle' => 'mtk:72', 'genre' => 'mediatheque', 'nom' => 'médiathèque, la vôtre', 'url' => 'https://tfb.example/m72?sig=1', 'detoure' => false],
    ['cle' => 'mtk:73', 'genre' => 'mediatheque', 'nom' => 'piège', 'url' => 'javascript:alert(1)'],
    ['cle' => 'https://ailleurs/x.png', 'genre' => 'webshop', 'nom' => 'piège', 'url' => 'https://ailleurs/x.png'],
    ['cle' => 'dessin', 'genre' => 'dessin', 'nom' => 'dessin du catalogue', 'url' => 'data:image/png;base64,iVBORw0KGgo=', 'detoure' => true]]], '', false];
[$code, $r] = route('ep_assistant_posts_illustrations', [], ['shop' => '4', 'produit' => 'p1']);
verifie('illustrations : lues au Marketing pour ce magasin et ce produit (GET) ; seules des clés connues et des images https ou data: reviennent',
    $code === 200 && ($APPELS[0]['methode'] ?? '') === 'GET' && str_ends_with($APPELS[0]['url'] ?? '', '/integration/franchise/illustrations?shop=4&produit=p1')
    && array_column($r['illustrations'], 'cle') === ['webshop', 'mtk:72', 'dessin'] && $r['auto'] === 'mtk:72' && $r['mediathequeLue'] === true, json_encode([$APPELS, $r]));
[$c1] = route('ep_assistant_posts_illustrations', [], ['shop' => '4', 'produit' => '../x']);
[$c2] = route('ep_assistant_posts_illustrations', [], ['shop' => 'x', 'produit' => 'p1']);
verifie('illustrations : un produit illisible ou sans magasin : 422, rien ne part', $c1 === 422 && $c2 === 422 && $APPELS === []);
$REPONSE = static fn ($u, $m, $c) => [200, ['prets' => [['modele' => 'fp-produit', 'produit' => 'p1', 'cle' => 'k', 'illus' => 'mtk:71'], ['modele' => 'fp-produit', 'produit' => 'p1', 'cle' => 'k2', 'illus' => 'https://x']]], '', false];
[$code, $r] = route('wr_assistant_posts_prets', ['shop' => '4', 'produits' => ['p1'], 'illus' => ['p1' => 'mtk:71', 'p2' => 'dessin', 'p3' => 'https://ailleurs/x.png']]);
verifie('illustrations : le choix part avec les posts prêts, pour un produit coché seulement, une clé seulement ; il revient sur chaque post',
    $code === 200 && ($APPELS[0]['corps']['illus'] ?? null) === ['p1' => 'mtk:71'] && $r['prets'][0]['illus'] === 'mtk:71' && $r['prets'][1]['illus'] === null, json_encode([$APPELS[0]['corps'] ?? null, $r]));
$REPONSE = static fn ($u, $m, $c) => [200, ['proposition' => ['modele' => 'fp-produit', 'produit' => 'p1', 'illus' => 'dessin']], '', false];
[$code, $r] = route('wr_assistant_posts_apercu', ['shop' => '4', 'proposition' => ['modele' => 'fp-produit', 'produit' => 'p1', 'illus' => 'dessin']]);
[$code2] = route('wr_assistant_posts_apercu', ['shop' => '4', 'proposition' => ['modele' => 'fp-produit', 'produit' => 'p1', 'illus' => 'https://ailleurs/x.png']]);
verifie('illustrations : un aperçu porte sa clé ; une adresse à la place ne part pas', $code === 200 && $r['proposition']['illus'] === 'dessin' && !array_key_exists('illus', $APPELS[0]['corps']['proposition'] ?? []),
    json_encode($APPELS));
verifie('illustrations : la route est branchée', str_contains((string) file_get_contents(__DIR__ . '/../../shared/public/api/index.php'), "'/assistant/magasin/posts/illustrations'"));

echo "Les promotions en cours, leurs créneaux, les posts du mois (12/12/2026)\n";
$pc = agpPromo(['id' => 23, 'nom' => 'Pistolekes', 'creneaux' => [['jours' => [6, 7], 'de' => '06:00', 'a' => '18:00'], ['jours' => [9], 'de' => '06:00', 'a' => '18:00'], ['jours' => [1], 'de' => '6h', 'a' => '18:00']],
    'jours' => [6, 7, 'x', 8], 'quand' => 'elke zaterdag en zondag, van 6 tot 18 u']);
verifie('une promotion porte ses créneaux lisibles seulement, ses jours (1 à 7) et ses mots ; sans créneau : tous les jours',
    $pc['creneaux'] === [['jours' => [6, 7], 'de' => '06:00', 'a' => '18:00']] && $pc['jours'] === [6, 7] && $pc['quand'] === 'elke zaterdag en zondag, van 6 tot 18 u'
    && agpPromo(['id' => 119])['jours'] === [1, 2, 3, 4, 5, 6, 7] && agpPromo(['id' => 119])['creneaux'] === [], json_encode($pc));
$ev = agpEvenement(['quoi' => 'Portes ouvertes', 'jour' => '2026-12-19', 'de' => '10:00', 'a' => '25:00', 'phrase' => 'Dégustation', 'url' => 'x']);
verifie('un événement : ses cinq champs, une heure illisible retirée ; sans quoi ou sans jour : rien',
    $ev === ['quoi' => 'Portes ouvertes', 'jour' => '2026-12-19', 'de' => '10:00', 'a' => null, 'phrase' => 'Dégustation']
    && agpEvenement(['jour' => '2026-12-19']) === null && agpEvenement(['quoi' => 'X', 'jour' => '2026-02-31']) === null && agpEvenement('x') === null, json_encode($ev));
$bm = agpBriefMois(['produits' => ['p1', 'p1', '../x', 'p2'], 'choisir' => 'oui', 'promos' => [23, 23, -1, '9', 119, 1, 2, 3, 4, 5], 'rdv' => ['jour' => 4, 'promo' => 119, 'produit' => 'p3'],
    'evenement' => ['quoi' => 'Portes ouvertes', 'jour' => '2026-12-19'], 'total' => 40, 'prix' => false, 'texte' => 'libre', 'shop' => 9]);
verifie('le brief du mois relu : produits lisibles une fois, promotions (n° > 0, six au plus), rendez-vous d’un jour 1 à 7, 12 posts au plus, rien d’autre',
    $bm['produits'] === ['p1', 'p2'] && $bm['choisir'] === false && $bm['promos'] === [23, 119, 1, 2, 3, 4] && $bm['rdv'] === ['jour' => 4, 'promo' => 119, 'produit' => 'p3']
    && $bm['evenement']['quoi'] === 'Portes ouvertes' && $bm['total'] === 12 && $bm['prix'] === false
    && array_keys($bm) === ['produits', 'choisir', 'promos', 'rdv', 'evenement', 'total', 'prix'], json_encode($bm));
$b0 = agpBriefMois(['rdv' => ['jour' => 8], 'total' => 0]);
verifie('un rendez-vous hors de la semaine et pas d’événement : retirés ; au moins un post', !array_key_exists('rdv', $b0) && !array_key_exists('evenement', $b0) && $b0['total'] === 1, json_encode($b0));
$moisRep = ['debut' => $d(0), 'fin' => $d(27), 'calendrier' => [['jour' => $d(0), 'ouvert' => true, 'prevus' => 1], ['jour' => $d(6), 'ouvert' => false, 'raison' => 'Fermé le dimanche'], ['jour' => 'x']],
    'semaines' => [['lundi' => $d(0), 'quota' => 3, 'places' => 2, 'posts' => 2]], 'demande' => 8, 'places' => 9,
    'propositions' => [['jour' => $d(5), 'modele' => 'fp-evenement-cm', 'genre' => 'evenement', 'libelle' => 'Portes ouvertes', 'evenement' => ['quoi' => 'Portes ouvertes', 'jour' => $d(5)], 'secret' => 'x'],
        ['jour' => $d(3), 'modele' => 'fp-offre', 'genre' => 'rdv', 'libelle' => 'Chaque jeudi', 'promotion' => 119], ['jour' => $d(1), 'modele' => 'fp-produit', 'genre' => 'produit']],
    'notes' => ['Le dimanche est fermé.', 42], 'produits' => [['id' => 'p1', 'nom' => 'Brioche'], ['nom' => 'sans id']]];
$REPONSE = static fn () => [200, $moisRep, '', true];
[$code, $r] = route('wr_assistant_posts_mois', ['shop' => '4', 'brief' => ['total' => 8, 'texte' => 'libre'], 'apercu' => false]);
$c = $APPELS[0]['corps'] ?? [];
verifie('le plan du mois part au Marketing pour le magasin de la requête, le brief relu, sans aperçu : attente courte',
    $code === 200 && count($APPELS) === 1 && $APPELS[0]['url'] === $ADRESSE . '/integration/franchise/mois' && $APPELS[0]['methode'] === 'POST'
    && $c['shop'] === '4' && $c['apercu'] === false && !array_key_exists('texte', $c['brief']) && $c['brief']['total'] === 8 && $APPELS[0]['delai'] === 60, json_encode($APPELS[0] ?? null));
verifie('l’écran reçoit le calendrier lisible, les semaines, la structure comptée au cockpit, les notes et les produits ; rien d’autre d’une proposition',
    count($r['calendrier']) === 2 && $r['calendrier'][1]['ouvert'] === false && $r['calendrier'][1]['raison'] === 'Fermé le dimanche'
    && $r['semaines'] === [['lundi' => $d(0), 'quota' => 3, 'places' => 2, 'posts' => 2]] && $r['max'] === 12 && $r['demande'] === 8 && $r['places'] === 9
    && $r['structure'] === ['total' => 3, 'evenement' => 1, 'rdv' => 1, 'promotion' => 0, 'produit' => 1]
    && $r['propositions'][0]['genre'] === 'evenement' && $r['propositions'][0]['libelle'] === 'Portes ouvertes' && !array_key_exists('secret', $r['propositions'][0])
    && $r['notes'] === ['Le dimanche est fermé.'] && $r['produits'] === [['id' => 'p1', 'nom' => 'Brioche']], json_encode($r, JSON_UNESCAPED_UNICODE));
route('wr_assistant_posts_mois', ['shop' => 4, 'brief' => []]);
verifie('avec les visuels : l’attente longue (150 s)', ($APPELS[0]['delai'] ?? 0) === 150 && ($APPELS[0]['corps']['apercu'] ?? null) === true);
$REPONSE = static fn () => [404, ['error' => 'Route inconnue'], '', true];
[$c1] = route('wr_assistant_posts_mois', ['shop' => 4, 'brief' => []]);
[$c2] = route('wr_assistant_posts_mois', ['shop' => 0, 'brief' => []]);
verifie('un Marketing sans la route : son refus (404, l’écran dit « mise à jour à déployer ») ; sans magasin : 422, rien ne part', $c1 === 404 && $c2 === 422 && $APPELS === []);
verifie('la route du mois est branchée', str_contains((string) file_get_contents(__DIR__ . '/../../shared/public/api/index.php'), "'/assistant/magasin/posts/mois'"));
verifie('un post d’événement repart avec son événement (AGP_CHAMPS) ; jamais de texte libre', in_array('evenement', AGP_CHAMPS, true) && !in_array('texte', AGP_CHAMPS, true));

echo "Rien n’est gardé au cockpit\n";
$src = (string) file_get_contents(__DIR__ . '/../src/assistant_posts.php');
verifie('le module ne lit ni n’écrit aucune table (ni Db::, ni mar_, ni ai_tro_)', !preg_match('/\bDb::|\bmar_[a-z]|ai_tro_/', (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $src)));
verifie('les routes sont branchées, sous le préfixe ouvert aux magasins', ($idx = (string) file_get_contents(__DIR__ . '/../../shared/public/api/index.php')) !== ''
    && str_contains($idx, "'/assistant/magasin/posts'") && str_contains($idx, "'/assistant/magasin/posts/propositions'") && str_contains($idx, "'/assistant/magasin/posts/programmer'")
    && str_contains($idx, "'/assistant/magasin/posts/produits'") && str_contains($idx, "'/assistant/magasin/posts/pub'") && str_contains($idx, "'/assistant/magasin/posts/prets'")
    && str_contains($idx, "'/assistant/magasin/posts/apercu'") && str_contains($idx, "'/assistant/magasin/posts/briefs'")
    && str_contains((string) file_get_contents(__DIR__ . '/../../shared/src/acces.php'), "'/assistant/magasin'"));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
