#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() de la route, sans en-têtes déjà partis

/**
 * Tests du film au trait du community manager (src/assistant_film.php, 01/01/2027, lot 2) — sans base, sans réseau.
 *
 *   php panel/bin/tests_assistant_film.php
 *
 * Une fausse table `panel_aia_film`, un faux Troop, un faux Marketing. On vérifie : les choix viennent de Troop et de
 * « Créer un post » (un produit sans photo n'est pas proposé), sans aucun appel au modèle ; le film part par l'op
 * `film` et est GARDÉ ; deux clics ne paient qu'un film (la réservation) ; un refus la libère ; le 402 revient avec le
 * budget, le 409 du décor IA avec son type ; le fichier est relu par le numéro GARDÉ chez Troop, jamais par celui du
 * navigateur, et ses octets sont contrôlés ; « Publier en story » est le clic du franchisé : le film part au Marketing,
 * qui le met en validation ; un refus net libère, une issue incertaine garde la réservation (rien n'est renvoyé).
 */
final class Db
{
    public static array $f = [];
    public static array $sql = [];
    public static int $seq = 0;
    public static function exec(string $sql, array $a = []): int
    {
        self::$sql[] = $sql;
        if (str_starts_with($sql, 'CREATE TABLE')) { return 0; }
        if (str_starts_with($sql, 'DELETE FROM panel_aia_film WHERE shop_id')) { return 0; }   // les réservations trop vieilles
        if (str_starts_with($sql, 'DELETE FROM panel_aia_film WHERE id')) { unset(self::$f[$a[0]]); return 1; }
        if (str_starts_with($sql, 'INSERT INTO panel_aia_film')) {
            self::$seq++;
            self::$f[self::$seq] = ['id' => self::$seq, 'shop_id' => $a[0], 'etat' => $a[1], 'demande' => $a[2], 'choix' => $a[3],
                'vue' => null, 'troop_id' => 0, 'regie_url' => null, 'story_ref' => null, 'story_le' => null, 'cree' => date('Y-m-d H:i:s'), 'maj' => date('Y-m-d H:i:s')];
            return 1;
        }
        if (str_contains($sql, 'SET story_ref = ?, story_le = NOW() WHERE id = ? AND shop_id = ? AND (story_ref IS NULL')) {
            [$v, $id, $shop] = $a;
            $l = self::$f[$id] ?? null;
            if ($l === null || (int) $l['shop_id'] !== $shop || ($l['story_ref'] ?? null) !== null) { return 0; }
            self::$f[$id]['story_ref'] = $v;
            return 1;
        }
        if (str_contains($sql, 'SET story_ref = NULL')) {
            [$id, $shop, $ref] = $a;
            if ((self::$f[$id]['story_ref'] ?? null) !== $ref) { return 0; }
            self::$f[$id]['story_ref'] = null;
            return 1;
        }
        if (str_contains($sql, 'SET story_ref = ?, story_le = NOW() WHERE id = ? AND shop_id = ?')) {
            self::$f[$a[1]]['story_ref'] = $a[0];
            return 1;
        }
        if (str_contains($sql, 'SET etat = ?, vue = ?, troop_id = ?')) {
            [$etat, $vue, $tid, $url, $id, $shop] = $a;
            if ((int) (self::$f[$id]['shop_id'] ?? 0) !== $shop) { return 0; }
            self::$f[$id] = array_replace(self::$f[$id], ['etat' => $etat, 'vue' => $vue, 'troop_id' => $tid, 'regie_url' => $url, 'maj' => date('Y-m-d H:i:s')]);
            return 1;
        }
        return 0;
    }
    public static function row(string $sql, array $a = []): ?array
    {
        if (str_contains($sql, 'COUNT(*)')) {
            $n = 0;
            foreach (self::$f as $l) { if ((int) $l['shop_id'] === (int) $a[0] && $l['etat'] === $a[1]) { $n++; } }
            return ['n' => $n];
        }
        $l = self::$f[$a[0]] ?? null;
        if ($l === null || (int) $l['shop_id'] !== (int) $a[1]) { return null; }
        if (isset($a[2]) && $l['etat'] !== $a[2]) { return null; }
        return $l;
    }
    public static function rows(string $sql, array $a = []): array
    {
        $out = [];
        foreach (array_reverse(self::$f, true) as $l) { if ((int) $l['shop_id'] === (int) $a[0] && $l['etat'] === $a[1]) { $out[] = $l; } }
        return $out;
    }
    public static function pdo(): object { return new class { public function lastInsertId(): string { return (string) Db::$seq; } }; }
}
final class PanelApi { public static function configured(): bool { return false; } public static function get(string $p): mixed { return null; } }
function setting(string $k, mixed $d = null): mixed { return $d; }
$BODY = [];
function body(): array { global $BODY; return $BODY; }
function ep_stores(): array { return [['id' => '2', 'nom' => 'Atelier by Berlo - Corbais', 'status' => 'Ouvert'], ['id' => '7', 'nom' => 'Atelier by - Wavre', 'status' => 'Ouvert']]; }
$JOURNAL = [];
function journalAdd(string $a, string $b, mixed $c, string $t): void { global $JOURNAL; $JOURNAL[] = $t; }
/** « Créer un post » : la gamme du magasin (un produit sans photo n'entre pas dans un film). */
function faux_produits(): callable
{
    return static fn (int $sid): array => [200, ['sources' => [['nom' => 'Gamme de janvier', 'produits' => [
        ['id' => 'p1', 'nom' => 'Galette des rois', 'prix' => '18,50 €', 'photo' => 'https://tfb/p1.jpg'],
        ['id' => 'p2', 'nom' => 'Brioche', 'prix' => '4,20 €', 'photo' => null, 'sansPhoto' => true],
    ]]]]];
}
require __DIR__ . '/../../shared/src/erp_cles.php';
require __DIR__ . '/../src/assistant_magasin.php';
require __DIR__ . '/../src/assistant_voix.php';
require __DIR__ . '/../src/assistant_film.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
const BUDGET = ['mois' => '2027-01', 'budget' => 500, 'depense' => 130, 'pct' => 26, 'epuise' => false];
const CHOIX = [
    'traits' => [['fichier' => 'assets/trait-croissant.png', 'nom' => 'Croissant'], ['fichier' => 'assets/trait-epi.png', 'nom' => 'Épi de blé']],
    'couleurs' => [['id' => 'rubis', 'nom' => 'Rubis', 'hex' => '#8D1D2C'], ['id' => 'abricot', 'nom' => 'Abricot', 'hex' => '#E8A33D']],
    'couleur_defaut' => '#8D1D2C', 'scenes_max' => 3, 'duree_max' => 12.0, 'largeur' => 1080, 'hauteur' => 1920,
    'decor' => ['ouvert' => false, 'raison' => 'Le décor IA n’est pas encore ouvert.'], 'budget' => BUDGET, 'pirate' => 'x',
];
const RENDU = ['id' => 77, 'titre' => 'La galette est là', 'phrase' => 'À emporter dès vendredi.', 'duree' => 8.0,
    'largeur' => 1080, 'hauteur' => 1920, 'scenes' => 3, 'leger' => true, 'budget' => BUDGET, 'conversation' => 12, 'pirate' => 'x',
    'url' => 'http://127.0.0.1/signage/stories/0123456789abcdef01234567.mp4', 'url_leger' => 'http://127.0.0.1/signage/stories/0123456789abcdef01234567-leger.mp4'];

/** Un faux Troop : il garde les demandes reçues. */
function troop(int $code, ?array $json, array &$recu): callable
{
    return static function (array $corps, int $delai = 5) use ($code, $json, &$recu): array {
        $recu[] = $corps + ['_delai' => $delai];
        if ($corps['op'] === 'film_choix') { return [200, CHOIX]; }
        if ($corps['op'] === 'budget') { return [200, ['budget' => ['epuise' => true, 'depense' => 500] + BUDGET]]; }
        if ($corps['op'] === 'film_fichier') {
            return $corps['f'] === 'apercu'
                ? [200, ['nom' => 'film-77.jpg', 'type' => 'image/jpeg', 'octets' => base64_encode("\xFF\xD8\xFFfaux")]]
                : [200, ['nom' => 'film-77.mp4', 'type' => 'video/mp4', 'octets' => base64_encode("\x00\x00\x00\x18ftypmp42faux")]];
        }
        return [$code, $json];
    };
}
/** Un faux Marketing : [code, json, parti]. */
function marketing(int $code, ?array $json, bool $parti, array &$recu): callable
{
    return static function (string $methode, string $chemin, ?array $corps, int $delai) use ($code, $json, $parti, &$recu): array {
        $recu[] = ['methode' => $methode, 'chemin' => $chemin, 'corps' => $corps];
        return [$code, $json, $parti];
    };
}
function reset_tout(): void { Db::$f = []; Db::$sql = []; Db::$seq = 0; }

echo "\nLes choix du gérant (aucun appel au modèle)\n";
reset_tout();
$_GET = ['shop' => '2'];
$recu = [];
$c = ep_assistant_film_choix(troop(200, null, $recu), faux_produits());
verifie('les choix sont lus chez Troop par l’op film_choix', ($recu[0]['op'] ?? '') === 'film_choix' && count($recu) === 1, json_encode(array_column($recu, 'op')));
verifie('la demande porte le client et la boutique', ($recu[0]['client'] ?? '') === AGT_CLIENT && (int) ($recu[0]['boutique']['id'] ?? 0) === 2 && ($recu[0]['boutique']['ville'] ?? '') === 'Corbais', json_encode($recu[0]['boutique'] ?? null));
verifie('lu : les illustrations et les couleurs de la marque', !empty($c['lu']) && count($c['traits']) === 2 && count($c['couleurs']) === 2 && $c['couleurDefaut'] === '#8D1D2C', json_encode([$c['lu'] ?? null, $c['traits'] ?? null]));
verifie('les bornes du réseau, pas celles du magasin', (int) $c['scenesMax'] === 3 && abs($c['dureeMax'] - 12.0) < 0.01 && (int) $c['largeur'] === 1080 && (int) $c['hauteur'] === 1920);
verifie('le décor IA est dit fermé, avec sa raison', ($c['decor']['ouvert'] ?? true) === false && str_contains((string) $c['decor']['raison'], 'pas encore'), json_encode($c['decor']));
verifie('rien de ce que Troop ajoute ne passe à l’écran', !array_key_exists('pirate', $c) && !array_key_exists('pirate', $c['traits'][0]));
verifie('les produits sont ceux de « Créer un post », sans ceux qui n’ont pas de photo', count($c['produits']) === 1 && $c['produits'][0]['nom'] === 'Galette des rois', json_encode($c['produits']));
verifie('le budget de la boutique revient avec les choix', ($c['budget']['budget'] ?? 0) === 500.0 && ($c['budget']['epuise'] ?? true) === false, json_encode($c['budget'] ?? null));
$_GET = ['shop' => '0'];
$c0 = ep_assistant_film_choix(troop(200, null, $recu), faux_produits());
verifie('sans magasin : 422', http_response_code() === 422 && isset($c0['error']));
http_response_code(200);

echo "\nLe film lui-même\n";
reset_tout();
$recu = [];
$BODY = ['shop' => 2, 'demande' => "  Notre   galette   est arrivée  ", 'trait' => 'assets/trait-epi.png', 'couleur' => '#8D1D2C',
    'produit' => ['nom' => 'Galette des rois', 'prix' => '18,50 €', 'gamme' => 'Gamme de janvier'], 'scenes' => 9, 'duree' => 90];
$r = wr_assistant_film(troop(200, RENDU, $recu));
$dem = $recu[0] ?? [];
verifie('le film part chez Troop par l’op film', ($dem['op'] ?? '') === 'film', json_encode(array_column($recu, 'op')));
verifie('la demande est nettoyée (espaces)', ($dem['demande'] ?? '') === 'Notre galette est arrivée', json_encode($dem['demande'] ?? null));
verifie('les choix du gérant passent, relus au serveur', ($dem['trait'] ?? '') === 'assets/trait-epi.png' && ($dem['couleur'] ?? '') === '#8D1D2C' && ($dem['produit']['nom'] ?? '') === 'Galette des rois');
verifie('le magasin ne règle rien du réseau (ni scènes, ni durée)', !array_key_exists('scenes', $dem) && !array_key_exists('duree', $dem), json_encode(array_keys($dem)));
verifie('Troop a le temps de composer et de faire rendre', (int) ($dem['_delai'] ?? 0) === AGF_DELAI);
verifie('le film revient à l’écran', ($r['film']['titre'] ?? '') === 'La galette est là' && abs(($r['film']['duree'] ?? 0) - 8.0) < 0.01 && ($r['film']['leger'] ?? false) === true, json_encode($r['film'] ?? $r));
verifie('ni son numéro chez Troop ni l’adresse de la régie ne sortent à l’écran', !array_key_exists('id', $r['film']) && !array_key_exists('regie', $r['film']) && !array_key_exists('pirate', $r['film']), json_encode(array_keys($r['film'] ?? [])));
verifie('l’adresse de la régie est gardée au serveur', str_ends_with((string) (Db::$f[1]['regie_url'] ?? ''), '/stories/0123456789abcdef01234567.mp4'), (string) (Db::$f[1]['regie_url'] ?? ''));
verifie('le film est gardé, fait, avec le numéro de Troop', (Db::$f[1]['etat'] ?? '') === 'fait' && (int) (Db::$f[1]['troop_id'] ?? 0) === 77);
verifie('le journal dit ce qui a été fait', count($GLOBALS['JOURNAL']) === 1 && str_contains($GLOBALS['JOURNAL'][0], 'film au trait'), json_encode($GLOBALS['JOURNAL']));
verifie('le budget revient avec le film', ($r['budget']['budget'] ?? 0) === 500.0);

echo "\nUn film à la fois, les refus\n";
reset_tout();
// Une composition en cours (la réservation posée avant l'appel) : le second clic ne paie pas un second film.
Db::exec('INSERT INTO panel_aia_film (shop_id, etat, demande, choix, cree, maj) VALUES (?, ?, ?, ?, NOW(), NOW())', [2, 'encours', 'La galette', '{}']);
$recu2 = [];
$r2 = wr_assistant_film(troop(200, RENDU, $recu2));
verifie('un second clic pendant la composition : 409, rien ne repart', http_response_code() === 409 && !empty($r2['enCours']) && $recu2 === [], json_encode([http_response_code(), $r2, $recu2]));
http_response_code(200);
reset_tout();
$recu3 = [];
$r3 = wr_assistant_film(troop(502, ['erreur' => 'La régie refuse.'], $recu3));
verifie('un refus de Troop : 502 et la réservation libérée', http_response_code() === 502 && Db::$f === [], json_encode([$r3, array_keys(Db::$f)]));
http_response_code(200);
reset_tout();
$recu4 = [];
$r4 = wr_assistant_film(troop(409, ['erreur' => 'Le décor IA n’est pas encore ouvert : le film se fait au trait.', 'type' => 'decor'], $recu4));
verifie('le 409 du décor IA passe tel quel, avec son type', http_response_code() === 409 && ($r4['type'] ?? '') === 'decor' && str_contains((string) $r4['error'], 'décor IA'), json_encode($r4));
http_response_code(200);
reset_tout();
$recu5 = [];
$r5 = wr_assistant_film(troop(402, ['erreur' => 'Le budget IA du mois est épuisé.', 'type' => 'budget'], $recu5));
verifie('le 402 revient avec le budget épuisé', http_response_code() === 402 && ($r5['budget']['epuise'] ?? false) === true && Db::$f === [], json_encode($r5));
http_response_code(200);
reset_tout();
$BODY = ['shop' => 2, 'demande' => '   '];
$r6 = wr_assistant_film(troop(200, RENDU, $recu));
verifie('sans demande : 422, rien n’est lancé', http_response_code() === 422 && Db::$f === []);
http_response_code(200);

echo "\nLe fichier du film\n";
reset_tout();
$BODY = ['shop' => 2, 'demande' => 'La galette', 'trait' => 'assets/trait-epi.png', 'couleur' => '#8D1D2C'];
$recu = [];
wr_assistant_film(troop(200, RENDU, $recu));
$recuF = [];
[$cod, $type, $nom, $oct] = agfFichier(2, 1, 'mp4', troop(200, null, $recuF));
verifie('le MP4 est relu par le numéro GARDÉ chez Troop', $cod === 200 && $type === 'video/mp4' && (int) ($recuF[0]['id'] ?? 0) === 77, json_encode([$cod, $type, $recuF[0]['id'] ?? null]));
verifie('ses octets sont contrôlés (ftyp)', is_string($oct) && substr((string) $oct, 4, 4) === 'ftyp');
[$cl, $tl] = agfFichier(2, 1, 'leger', troop(200, null, $recuF));
verifie('la version légère pour Facebook se relaie aussi', $cl === 200 && $tl === 'video/mp4' && ($recuF[1]['f'] ?? '') === 'leger');
[$ca, $ta] = agfFichier(2, 1, 'apercu', troop(200, null, $recuF));
verifie('l’image du film est un JPEG', $ca === 200 && $ta === 'image/jpeg');
[$cx] = agfFichier(2, 1, 'webm', troop(200, null, $recuF));
verifie('un autre fichier demandé : 422', $cx === 422);
[$cz, $tz] = agfFichier(7, 1, 'mp4', troop(200, null, $recuF));
verifie('le film d’un autre magasin : 404, rien ne part chez Troop', $cz === 404 && $tz === null && count($recuF) === 3, json_encode([$cz, count($recuF)]));
[$cq] = agfFichier(2, 999, 'mp4', troop(200, null, $recuF));
verifie('un numéro que le magasin n’a pas : 404', $cq === 404);

echo "\n« Publier en story » : le clic du franchisé\n";
$recuT = []; $recuM = [];
$BODY = ['shop' => 2, 'film' => 1];
$s = wr_assistant_film_story(troop(200, null, $recuT), marketing(200, ['ok' => true, 'id' => 'post-9', 'statut' => 'À valider', 'quand' => 'lundi 4 janvier'], true, $recuM));
verifie('le film part au Marketing par l’intégration des franchisés', ($recuM[0]['chemin'] ?? '') === '/integration/franchise/films' && ($recuM[0]['methode'] ?? '') === 'POST', json_encode($recuM[0]['chemin'] ?? null));
verifie('le Marketing reçoit l’adresse de la régie, jamais des octets du navigateur', ($recuM[0]['corps']['video'] ?? '') === 'http://127.0.0.1/signage/stories/0123456789abcdef01234567.mp4', json_encode($recuM[0]['corps']['video'] ?? null));
verifie('la clé est celle du film chez Troop : jamais deux posts', ($recuM[0]['corps']['cle'] ?? '') === 'film:77');
verifie('le titre et la phrase GARDÉS partent avec', ($recuM[0]['corps']['titre'] ?? '') === 'La galette est là' && ($recuM[0]['corps']['duree'] ?? 0) === 8.0);
verifie('l’écran reçoit la validation du réseau', !empty($s['ok']) && ($s['statut'] ?? '') === 'À valider' && ($s['quand'] ?? '') === 'lundi 4 janvier', json_encode($s));
verifie('l’envoi est gardé avec le film', str_contains((string) (Db::$f[1]['story_ref'] ?? ''), 'À valider'));
$recuM2 = [];
$s2 = wr_assistant_film_story(troop(200, null, $recuT), marketing(200, ['ok' => true], true, $recuM2));
verifie('un second clic ne renvoie rien', !empty($s2['deja']) && $recuM2 === [], json_encode([$s2, $recuM2]));
reset_tout();
$recu = [];
$BODY = ['shop' => 2, 'demande' => 'La galette', 'trait' => 'assets/trait-epi.png', 'couleur' => '#8D1D2C'];
wr_assistant_film(troop(200, RENDU, $recu));
$BODY = ['shop' => 2, 'film' => 1];
$s3 = wr_assistant_film_story(troop(200, null, $recuT), marketing(422, ['error' => 'Le quota de la semaine est atteint.'], true, $recuM));
verifie('un refus net du Marketing libère la réservation', http_response_code() === 422 && Db::$f[1]['story_ref'] === null, json_encode([http_response_code(), Db::$f[1]['story_ref']]));
http_response_code(200);
$s4 = wr_assistant_film_story(troop(200, null, $recuT), marketing(0, null, true, $recuM));
verifie('sans réponse : 504 « issue incertaine », la réservation reste, rien n’est renvoyé', http_response_code() === 504 && !empty($s4['incertain']) && (Db::$f[1]['story_ref'] ?? null) !== null, json_encode([http_response_code(), $s4]));
http_response_code(200);
$BODY = ['shop' => 7, 'film' => 1];
$s5 = wr_assistant_film_story(troop(200, null, $recuT), marketing(200, ['ok' => true], true, $recuM));
verifie('le film d’un autre magasin ne se publie pas : 404', http_response_code() === 404 && isset($s5['error']));
http_response_code(200);

echo "\n$ok ok, $ko KO\n";
ob_end_flush();
exit($ko === 0 ? 0 : 1);
