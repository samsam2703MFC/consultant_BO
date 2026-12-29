#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() de la route, sans en-têtes déjà partis

/**
 * Tests du message du magasin (src/assistant_annonce.php, 16/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_assistant_annonce.php
 *
 * Une fausse table des questions gardées, un faux Marketing, un faux Troop, une fausse charte (le moteur de Brand Guard). On
 * vérifie : le message n'est annoncé que pour le community manager, et un nombre qu'il n'a pas écrit n'y entre pas ; la route
 * relit la question GARDÉE (jamais un texte du navigateur), lit le cadre au Marketing, fait écrire Troop (les langues de la
 * Page et le français pour relire), garde l'annonce et ne la refait pas ; un choix n'est que le rang d'une option gardée ;
 * la charte : conforme, réécrite une fois, bloquante, ou pas relue (sans moteur IA) ; l'aperçu ; la programmation : le clic,
 * rien sans « conforme », la clé `annonce:<n°>`, les textes de la Page seuls, une issue incertaine garde la réservation.
 */
final class Db
{
    public static array $q = [];
    public static function rows(string $sql, array $a = []): array { return [['Field' => 'x']]; }
    public static function row(string $sql, array $a = []): ?array
    {
        if (str_contains($sql, 'FROM panel_aia_question')) { $l = self::$q[$a[0]] ?? null; return $l !== null && (int) $l['shop_id'] === (int) $a[1] ? $l : null; }
        return null;
    }
    public static function exec(string $sql, array $a = []): int
    {
        if (!str_starts_with($sql, 'UPDATE panel_aia_question')) { return 0; }
        if (str_contains($sql, 'SET annonce_res = NOW()')) {   // la réservation de l'écriture
            [$id, $shop] = $a;
            $l = self::$q[$id] ?? null;
            if ($l === null || (int) $l['shop_id'] !== $shop || ($l['annonce_res'] ?? null) !== null) { return 0; }
            self::$q[$id]['annonce_res'] = 'maintenant';
            return 1;
        }
        if (str_contains($sql, 'SET annonce_res = NULL')) { self::$q[$a[0]]['annonce_res'] = null; return 1; }
        if (str_contains($sql, 'SET annonce = ?')) { self::$q[$a[1]]['annonce'] = $a[0]; return 1; }
        if (preg_match('/SET annonce_prog = \?, annonce_prog_le = NOW\(\) WHERE id = \? AND shop_id = \? AND \(/', $sql)) {   // la réservation du clic
            [$val, $id, $shop, $enCours] = $a;
            $l = self::$q[$id] ?? null;
            if ($l === null || (int) $l['shop_id'] !== $shop) { return 0; }
            if (($l['annonce_prog'] ?? null) !== null && $l['annonce_prog'] !== '' && !($l['annonce_prog'] === $enCours && !empty($l['vieux_prog']))) { return 0; }
            self::$q[$id]['annonce_prog'] = $val; self::$q[$id]['vieux_prog'] = false;
            return 1;
        }
        if (str_contains($sql, 'SET annonce_prog = NULL')) { [$id, , $enCours] = $a; if ((self::$q[$id]['annonce_prog'] ?? null) === $enCours) { self::$q[$id]['annonce_prog'] = null; return 1; } return 0; }
        if (str_contains($sql, 'SET annonce_prog = ?')) { self::$q[$a[1]]['annonce_prog'] = $a[0]; return 1; }
        return 0;
    }
}
final class PanelApi { public static function configured(): bool { return false; } public static function get(string $p): mixed { return null; } }
final class Anthropic { public static function config(): array { return ['cle' => '', 'espace' => '']; } public static function configured(): bool { return false; } }
function setting(string $k, mixed $d = null): mixed { return $k === 'assistantSel' ? str_repeat('a', 32) : $d; }
$BODY = [];
function body(): array { global $BODY; return $BODY; }
function ep_stores(): array { return [['id' => '2', 'nom' => 'Atelier by - Halle', 'status' => 'Ouvert'], ['id' => '7', 'nom' => 'Atelier by - Wavre', 'status' => 'Ouvert']]; }
$JOURNAL = [];
function journalAdd(string $a, string $b, mixed $c, string $t): void { global $JOURNAL; $JOURNAL[] = $t; }

require __DIR__ . '/../../shared/src/erp_cles.php';
require __DIR__ . '/../src/assistant_magasin.php';
require __DIR__ . '/../src/assistant_voix.php';
require_once __DIR__ . '/../src/assistant_affiche.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
const QUESTION = 'Fais un post sur la galette des rois : explique la promotion de précommande, et que les dégustations se font en magasin tout le mois de décembre';
/** Une question gardée ; sa question est le message lui-même, sauf `$texte` (les mots du gérant se lisent dans les deux, 17/12/2026). */
function question(int $id, int $shop, string $message, string $coach = 'community-manager', ?string $texte = null): void
{
    $rep = ['titre' => 'Votre message', 'resume' => 'Je vérifie votre message et je l’écris.', 'message' => $message];
    Db::$q[$id] = ['id' => $id, 'shop_id' => $shop, 'coach' => agtCleGardee($coach), 'question' => $texte ?? $message, 'reponse' => json_encode($rep, JSON_UNESCAPED_UNICODE),
        'annonce' => null, 'annonce_res' => null, 'annonce_prog' => null];
}
const BUDGET = ['mois' => '2026-12', 'budget' => 500, 'depense' => 130, 'pct' => 26, 'epuise' => false];
const CADRE = ['langues' => ['nl'], 'ouvert' => true, 'canaux' => ['fb' => true, 'ig' => true],
    'magasin' => ['nom' => 'Atelier by - Halle', 'adresse' => 'Basiliekstraat 1, 1500 Halle', 'heures' => '7 h – 18 h'],
    'promotions' => [['id' => '85', 'nom' => 'Pré Commande Galette des Rois', 'libelle' => '−5,00 € en précommande', 'quand' => 'jusqu’au 20/12', 'mention' => '', 'produits' => ['301']]],
    'produits' => [['id' => '301', 'nom' => 'Galette Frangipane', 'prix' => '24.90', 'pirate' => 'x']], 'campagnes' => [], 'lu' => ['promotions' => true, 'campagnes' => true], 'pirate' => 'y'];
const A_CHOISIR = ['phrase' => 'La précommande, c’est bon. Pour les dégustations, j’écris lequel ?',
    'affirmations' => [['cle' => 'a1', 'dit' => 'Une promotion de précommande', 'statut' => 'ok', 'source' => 'TF Buddy, promotion n° 85', 'options' => []],
        ['cle' => 'a2', 'dit' => 'Les dégustations en magasin', 'statut' => 'choisir', 'source' => 'dit par le magasin', 'options' => ['Chaque week-end', 'Tous les jours, je l’organise', 'Sans les dégustations']]],
    'titre' => '', 'bandeau' => '', 'produit' => '', 'promotion' => '', 'textes' => [], 'complet' => false, 'budget' => BUDGET, 'conversation' => 3];
function ecrit(string $fr, string $nl, string $produit = '301'): array
{
    return ['phrase' => 'Voilà ton message, dans le cadre.', 'affirmations' => [['cle' => 'a1', 'dit' => 'Une promotion de précommande', 'statut' => 'ok', 'source' => 'TF Buddy, promotion n° 85', 'options' => []],
        ['cle' => 'a2', 'dit' => 'Les dégustations en magasin', 'statut' => 'magasin', 'source' => 'dit par le magasin', 'options' => []]],
        'titre' => 'Driekoningentaart: bestel vooraf en proef', 'bandeau' => 'Tot 20/12', 'produit' => $produit, 'promotion' => $produit !== '' ? '85' : '',
        'textes' => ['fr' => $fr, 'nl' => $nl], 'complet' => true, 'budget' => ['depense' => 131] + BUDGET, 'conversation' => 4];
}
/** Un faux Troop : il rend les réponses dans l'ordre et garde les demandes reçues. */
function troop(array $reponses, array &$recu): callable
{
    return static function (array $corps, int $delai = 5) use (&$reponses, &$recu): array {
        $recu[] = $corps + ['_delai' => $delai];
        if ($corps['op'] === 'budget') { return [200, ['budget' => ['epuise' => true, 'depense' => 500] + BUDGET]]; }
        return array_shift($reponses) ?? [500, null];
    };
}
/** Un faux Marketing : le cadre, l'aperçu, la programmation ; il garde les demandes reçues. */
function marketing(array &$recu, array $cadre = CADRE, ?array $prog = null, bool $images = true): callable
{
    return static function (string $methode, string $chemin, ?array $corps = null, int $delai = 25) use (&$recu, $cadre, $prog, $images): array {
        $recu[] = ['m' => $methode, 'c' => $chemin, '_delai' => $delai] + ($corps ?? []);
        // Un Marketing d'aujourd'hui dessine la phrase dans les trois mises en page quand il la reçoit ; un d'avant, une image.
        $trois = $images && ($corps['titre'] ?? '') !== '' ? ['images' => ['vitrine' => 'data:image/png;base64,QUJD', 'mot' => 'data:image/png;base64,TU9U',
            'rdv' => 'data:image/png;base64,UkRW', 'pirate' => 'data:image/png;base64,UElS', 'lien' => 'https://ailleurs.example/x.png'], 'mises' => ['vitrine', 'mot', 'rdv']] : [];
        return match ($corps['etape'] ?? '') {
            'cadre' => [200, $cadre, false],
            'apercu' => [200, ['image' => 'data:image/png;base64,QUJD', 'erreurs' => [], 'jour' => '2026-12-18', 'canaux' => ['fb' => true, 'ig' => false]] + $trois, false],
            'programmer' => $prog ?? [200, ['ok' => true, 'deja' => false, 'id' => '77', 'statut' => 'Programmé', 'jour' => $corps['jour'], 'heure' => '11:30', 'titre' => $corps['titre'],
                'canaux' => ['fb' => true, 'ig' => true], 'semaine' => ['lundi' => '2026-12-14', 'quota' => 3, 'utilises' => 2]], true],
            default => [422, ['error' => 'etape'], false],
        };
    };
}
/** Une fausse charte : un superlatif est à corriger, un concurrent bloque ; le reste est conforme. `$moteur` : sans IA, « regles ». */
function charte(array &$lus, string $moteur = 'claude'): callable
{
    return static function (string $texte, string $nom, int $sid, array $fiche = []) use (&$lus, $moteur): array {
        $lus[] = $texte;
        $GLOBALS['FICHES'][] = $fiche;
        $e = [];
        // La règle « Heures, adresse et dates exactes » : une adresse citée qui n'est pas celle de la fiche reçue (ou sans fiche) est à corriger.
        if (preg_match('/Basiliekstraat \d+/u', $texte, $m) && !str_contains((string) ($fiche['adresse'] ?? ''), $m[0])) {
            $e[] = ['regle' => 'forme-heures', 'libelle' => 'Heures, adresse et dates exactes', 'famille' => 'forme', 'gravite' => 'majeur', 'constat' => 'L’adresse ne peut pas être vérifiée avec la fiche de la boutique.', 'correction' => '', 'statut' => 'ouvert', 'moteur' => 'claude'];
        }
        if (str_contains($texte, 'meilleure') || str_contains($texte, 'De beste')) { $e[] = ['regle' => 'superlatif', 'libelle' => 'Pas de superlatif', 'famille' => 'ton', 'gravite' => 'majeur', 'constat' => '« la meilleure galette »', 'correction' => '« notre galette »', 'statut' => 'ouvert', 'moteur' => 'claude']; }
        if (str_contains($texte, 'Delhaize')) { $e[] = ['regle' => 'concurrent', 'libelle' => 'Pas de concurrent', 'famille' => 'message', 'gravite' => 'bloquant', 'constat' => '« moins cher que le Delhaize »', 'correction' => '', 'statut' => 'ouvert', 'moteur' => 'claude']; }
        $st = $e === [] ? 'conforme' : (array_filter($e, static fn ($x) => $x['gravite'] === 'bloquant') ? 'bloque' : 'a_corriger');
        return ['statut' => $moteur === 'claude' ? $st : 'conforme', 'score' => $e === [] ? 96 : 60, 'ecarts' => $moteur === 'claude' ? $e : [], 'message' => '', 'charteVersion' => 'communication-v1',
            'moteur' => $moteur, 'modele' => null, 'erreur' => null];
    };
}

echo "Ce que le modèle annonce\n";
verifie('un message relevé par le community manager est annoncé, ses mots', agnAnnonce(['message' => '  La galette  en précommande '], ['id' => 'community-manager'], 'x') === ['message' => 'La galette en précommande']);
verifie('vide : rien ; un autre agent : rien', agnAnnonce(['message' => ' '], ['id' => 'community-manager'], 'x') === null && agnAnnonce(['message' => 'La galette'], ['id' => 'acheteur'], 'x') === null);
verifie('un nombre que le franchisé n’a pas écrit n’entre pas : le message redevient sa question',
    agnMessage(['message' => 'La galette à −30 %'], 'Un post sur la galette') === 'Un post sur la galette' && agnMessage(['message' => 'Jusqu’au 20'], 'jusqu’au 20 décembre') === 'Jusqu’au 20');
$S = amSchema();
verifie('« message » est au schéma de la réponse, requis', in_array('message', $S['required'], true) && ($S['properties']['message']['type'] ?? '') === 'string');
$cm = agtCadre(['id' => 'community-manager']); $autre = agtCadre(['id' => 'acheteur']);
verifie('la consigne du community manager dit le message, ses mots, rien d’ajouté ; les autres : « message » vide',
    str_contains($cm, 'MESSAGE à faire passer') && str_contains($cm, 'sans rien ajouter') && str_contains($autre, '« message » vide'));
verifie('la réponse à l’écran ne porte pas le champ « message »', !array_key_exists('message', amReponseDe(['message' => 'x', 'priorites' => []], ['id' => 'community-manager'])));

// 17/12/2026, Corbais : « Fais un post pour dire que les bûches sont en dégustation le vendredi ». Le modèle a rempli le
// message ET produits.noms (« bûches ») : les posts tout faits ont pris la place à droite et caché le message.
$DEM = amDemandes(['message' => 'Les bûches sont en dégustation le vendredi', 'produits' => ['noms' => ['bûches'], 'prix' => 'inchange'],
    'posts' => ['nombre' => 1, 'idee' => 'bûches'], 'affiche' => ['format' => 'aucune', 'demande' => '']], ['id' => 'community-manager'], 2,
    'FAis un poiste pur dire que les buches sont en dégustations le vendredi');
verifie('un message et des produits nommés : le message seul, ni produits cochés ni lot de posts',
    $DEM['annonce'] === ['message' => 'Les bûches sont en dégustation le vendredi'] && $DEM['produits'] === null && $DEM['posts'] === null);
verifie('la consigne du message dit de laisser « produits.noms » vide', str_contains($cm, 'Un message, c\'est un post : « posts.nombre » vaut alors « 0 » et « produits.noms » reste vide'));

echo "Écrire le message : à préciser\n";
question(20, 2, 'Une promotion de précommande sur la galette, et les dégustations en magasin tout le mois de décembre');
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 20, 'message' => 'Texte pirate : −50 % sur tout'];
http_response_code(200);
$r = wr_assistant_annonce(troop([[200, A_CHOISIR]], $tr), marketing($mk), charte($lus));
$t = $tr[0] ?? [];
verifie('le cadre est lu au Marketing avec le message GARDÉ, jamais celui du navigateur',
    ($mk[0]['etape'] ?? '') === 'cadre' && $mk[0]['c'] === '/integration/franchise/annonces' && $mk[0]['shop'] === '2' && str_starts_with($mk[0]['message'], 'Une promotion de précommande'), json_encode($mk, JSON_UNESCAPED_UNICODE));
verifie('Troop reçoit l’op annonce, le client, la boutique, le même message, les faits du cadre (liste blanche)',
    ($t['op'] ?? '') === 'annonce' && $t['client'] === AGT_CLIENT && $t['boutique'] === ['id' => '2', 'nom' => 'Atelier by - Halle', 'ville' => 'Halle']
    && $t['message'] === $mk[0]['message'] && $t['faits']['produits'] === [['id' => '301', 'nom' => 'Galette Frangipane', 'prix' => '24.90']] && !isset($t['choix']), json_encode($t, JSON_UNESCAPED_UNICODE));
verifie('… dans la langue de la Page (néerlandais) et en français pour relire', $t['langues'] === ['nl', 'fr']);
verifie('à préciser : l’écran reçoit les affirmations et les options, pas de texte, pas de charte, pas d’aperçu',
    http_response_code() === 200 && $r['annonce']['complet'] === false && $r['annonce']['affirmations'][1]['options'][1] === 'Tous les jours, je l’organise'
    && $r['annonce']['charte'] === null && $lus === [] && count($mk) === 1 && $r['annonce']['programmable'] === false, json_encode($r, JSON_UNESCAPED_UNICODE));
verifie('l’annonce est gardée, la réservation libérée, le budget rendu', agnVue(Db::$q[20]['annonce']) !== null && Db::$q[20]['annonce_res'] === null && ($r['budget']['depense'] ?? null) === 130.0);
$tr = []; $mk = [];
$r = wr_assistant_annonce(troop([[200, A_CHOISIR]], $tr), marketing($mk), charte($lus));
verifie('une seconde demande sans choix rend la même, sans Marketing ni Troop', $tr === [] && $mk === [] && ($r['deja'] ?? false) === true);

echo "Les choix\n";
$BODY = ['shop' => 2, 'question' => 20, 'choix' => ['a2' => 'Tous les jours, chez nous, gratuit']];
$r = wr_assistant_annonce(troop([], $tr), marketing($mk), charte($lus));
verifie('un texte du navigateur à la place d’un rang : 422, rien ne part', http_response_code() === 422 && $tr === [] && $mk === []);
$BODY = ['shop' => 2, 'question' => 20, 'choix' => ['a2' => 5]];
$r = wr_assistant_annonce(troop([], $tr), marketing($mk), charte($lus));
verifie('un rang hors des options : 422', http_response_code() === 422 && $tr === []);
$BODY = ['shop' => 2, 'question' => 20, 'choix' => ['a1' => 0]];
$r = wr_assistant_annonce(troop([], $tr), marketing($mk), charte($lus));
verifie('une affirmation qui n’est pas « à choisir » : 422', http_response_code() === 422 && $tr === []);

echo "Écrire le message : la charte réécrit une fois\n";
$BODY = ['shop' => 2, 'question' => 20, 'choix' => ['a2' => '1']];
http_response_code(200);
$premier = ecrit('La meilleure galette de Belgique ! Précommandez-la avant le 20 décembre. Dégustation chez nous.', 'De beste driekoningentaart! Bestel vooraf tot 20 december. Proeverij bij ons.');
$second = ecrit('Notre galette arrive : précommandez-la avant le 20 décembre. Dégustation chez nous tous les jours.', 'Onze driekoningentaart komt eraan: bestel vooraf tot 20 december. Proeverij bij ons, elke dag.');
$r = wr_assistant_annonce(troop([[200, $premier], [200, $second]], $tr), marketing($mk), charte($lus));
verifie('Troop reçoit le choix comme le TEXTE de l’option gardée', ($tr[0]['choix'] ?? null) === ['a2' => 'Tous les jours, je l’organise'], json_encode($tr[0] ?? [], JSON_UNESCAPED_UNICODE));
verifie('à corriger : Troop réécrit avec ses textes et les écarts de la charte', isset($tr[1]['corriger']) && $tr[1]['corriger']['ecarts'][0]['regle'] === 'superlatif'
    && str_contains($tr[1]['corriger']['textes']['fr'], 'meilleure') && $tr[1]['choix'] === ['a2' => 'Tous les jours, je l’organise']);
verifie('la charte relit le titre, le bandeau et chaque texte, deux fois (premier jet, réécrit)', count($lus) === 2 && str_contains($lus[0], 'Titre du visuel : Driekoningentaart')
    && str_contains($lus[0], 'Texte en néerlandais :') && str_contains($lus[1], 'Onze driekoningentaart'));
verifie('… dans les langues de la Page seules : le français pour relire n’est pas jugé (Halle, néerlandais seul, vu en ligne le 16/12/2026)',
    !str_contains($lus[0] . $lus[1], 'Texte en français') && !str_contains($lus[0] . $lus[1], 'Précommandez'));
verifie('une Page en français et en néerlandais : la charte relit les deux', str_contains(agnCharteTexte($premier, ['nl', 'fr']), 'Texte en français :')
    && str_contains(agnCharteTexte($premier, ['nl', 'fr']), 'Texte en néerlandais :'));
$a = $r['annonce'] ?? [];
verifie('l’écran reçoit le texte réécrit, la charte conforme, et le tableau : « Réécrit »', ($a['textes']['fr'] ?? '') === $second['textes']['fr'] && $a['charte']['statut'] === 'conforme'
    && $a['charte']['premier'] === 'a_corriger' && $a['charte']['reecrit'] === true && $a['charte']['lignes'][0]['issue'] === 'reecrit' && $a['charte']['version'] === 'communication-v1', json_encode($a['charte'] ?? null, JSON_UNESCAPED_UNICODE));
$ap = end($mk);
verifie('l’aperçu est dessiné au Marketing : le produit et la promotion de Troop', ($ap['etape'] ?? '') === 'apercu' && $ap['produit'] === '301' && $ap['promotion'] === '85'
    && $a['image'] === 'data:image/png;base64,QUJD' && $a['jour'] === '2026-12-18');
verifie('le post peut se programmer', $a['programmable'] === true && $a['raison'] === '' && $a['complet'] === true);
verifie('l’aperçu reçoit la phrase et le bandeau GARDÉS (ceux de Trooper, relus par la charte), et 90 s pour trois dessins',
    ($ap['titre'] ?? null) === 'Driekoningentaart: bestel vooraf en proef' && ($ap['bandeau'] ?? null) === 'Tot 20/12' && ($ap['_delai'] ?? 0) === 90, json_encode($ap, JSON_UNESCAPED_UNICODE));
verifie('les trois mises en page sont gardées et montrées, rien d’autre (ni une clé inconnue, ni une adresse)',
    ($a['images'] ?? null) === ['vitrine' => 'data:image/png;base64,QUJD', 'mot' => 'data:image/png;base64,TU9U', 'rdv' => 'data:image/png;base64,UkRW']
    && agnVue(Db::$q[20]['annonce'])['images']['mot'] === 'data:image/png;base64,TU9U', json_encode($a['images'] ?? null));
verifie('le journal dit la charte après réécriture', str_contains(implode(' ', $JOURNAL), 'charte : conforme après réécriture'));

echo "La programmation, au clic\n";
$mk = [];
$BODY = ['shop' => 2, 'question' => 20, 'jour' => '18/12/2026'];
$r = wr_assistant_annonce_programmer(marketing($mk));
verifie('un jour illisible : 422, rien ne part', http_response_code() === 422 && $mk === []);
$BODY = ['shop' => 2, 'question' => 20, 'jour' => '2026-12-18', 'texte' => ['nl' => 'Pirate'], 'charte' => ['statut' => 'conforme']];
http_response_code(200);
$r = wr_assistant_annonce_programmer(marketing($mk));
$p = $mk[0] ?? [];
verifie('le Marketing reçoit la clé annonce:<n°>, le jour, le produit, la promotion, la charte gardée',
    ($p['etape'] ?? '') === 'programmer' && $p['cle'] === 'annonce:20' && $p['jour'] === '2026-12-18' && $p['produit'] === '301' && $p['promotion'] === '85'
    && $p['charte'] === ['statut' => 'conforme', 'version' => 'communication-v1'], json_encode($p, JSON_UNESCAPED_UNICODE));
verifie('… et les textes GARDÉS de la Page seule (le français pour relire ne part pas)', ($p['texte'] ?? null) === ['nl' => $second['textes']['nl']]);
verifie('sans mise choisie : la Vitrine, avec le bandeau gardé ; la mise est gardée avec la programmation',
    ($p['mise'] ?? null) === 'vitrine' && ($p['bandeau'] ?? null) === 'Tot 20/12' && (agnProgVue(Db::$q[20]['annonce_prog'])['mise'] ?? null) === 'vitrine', json_encode($p, JSON_UNESCAPED_UNICODE));
verifie('l’écran reçoit la programmation, gardée', http_response_code() === 200 && $r['programme']['heure'] === '11:30' && $r['programme']['statut'] === 'Programmé'
    && agnProgVue(Db::$q[20]['annonce_prog'])['jour'] === '2026-12-18');
$mk = [];
$r = wr_assistant_annonce_programmer(marketing($mk));
verifie('un second clic rend la même, sans repartir au Marketing', $mk === [] && ($r['deja'] ?? false) === true);
$BODY = ['shop' => 2, 'question' => 20, 'choix' => ['a2' => 0]];
$r = wr_assistant_annonce(troop([], $tr), marketing($mk), charte($lus));
verifie('programmé, le message ne change plus : 409', http_response_code() === 409);

echo "La mise en page choisie\n";
question(30, 2, 'La galette des rois');
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 30];
wr_assistant_annonce(troop([[200, ecrit('Notre galette arrive.', 'Onze taart komt eraan.')]], $tr), marketing($mk), charte($lus));
$mk = [];
$BODY = ['shop' => 2, 'question' => 30, 'jour' => '2026-12-18', 'mise' => 'selection'];
http_response_code(200);
$r = wr_assistant_annonce_programmer(marketing($mk));
verifie('une mise en page hors des trois : 422, rien ne part, rien n’est réservé', http_response_code() === 422 && $mk === [] && Db::$q[30]['annonce_prog'] === null);
$BODY = ['shop' => 2, 'question' => 30, 'jour' => '2026-12-18', 'mise' => 'mot'];
http_response_code(200);
$r = wr_assistant_annonce_programmer(marketing($mk));
verifie('« Le mot du boulanger » choisi : le Marketing le reçoit, il est gardé', http_response_code() === 200 && ($mk[0]['mise'] ?? null) === 'mot'
    && ($r['programme']['mise'] ?? null) === 'mot', json_encode($mk[0] ?? null, JSON_UNESCAPED_UNICODE));
question(31, 2, 'La galette des rois');
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 31];
$r = wr_assistant_annonce(troop([[200, ecrit('Notre galette arrive.', 'Onze taart komt eraan.')]], $tr), marketing($mk, CADRE, null, false), charte($lus));
verifie('un Marketing d’avant (une image, pas de mises en page) : l’écran reçoit l’image seule, programmable comme avant',
    ($r['annonce']['images'] ?? null) === [] && $r['annonce']['image'] === 'data:image/png;base64,QUJD' && $r['annonce']['programmable'] === true);
$mk = [];
$BODY = ['shop' => 2, 'question' => 31, 'jour' => '2026-12-18', 'mise' => 'mot'];
http_response_code(200);
$r = wr_assistant_annonce_programmer(marketing($mk));
verifie('… une mise en page qui n’a pas été dessinée : 422, rien ne part', http_response_code() === 422 && $mk === []);
$BODY = ['shop' => 2, 'question' => 31, 'jour' => '2026-12-18'];
http_response_code(200);
$r = wr_assistant_annonce_programmer(marketing($mk));
verifie('… sans mise : le post part comme avant, sans mise ni phrase dessinée', http_response_code() === 200 && !array_key_exists('mise', $mk[0] ?? [])
    && !array_key_exists('mise', $r['programme'] ?? []), json_encode($mk[0] ?? null, JSON_UNESCAPED_UNICODE));
question(32, 2, 'La galette des rois');
Db::$q[32]['annonce'] = json_encode(['affirmations' => [], 'complet' => true, 'titre' => 'X', 'bandeau' => '', 'textes' => ['nl' => 'Onze taart.'], 'page' => ['nl'],
    'produit' => '301', 'promotion' => '', 'image' => 'data:image/png;base64,QUJD', 'charte' => ['statut' => 'conforme', 'version' => 'communication-v1']], JSON_UNESCAPED_UNICODE);
$mk = [];
$BODY = ['shop' => 2, 'question' => 32, 'jour' => '2026-12-18'];
http_response_code(200);
$r = wr_assistant_annonce_programmer(marketing($mk));
verifie('une annonce gardée avant les mises en page (ni images ni bandeau) se programme comme avant', http_response_code() === 200 && !array_key_exists('mise', $mk[0] ?? [])
    && ($mk[0]['bandeau'] ?? '') === '', json_encode($r, JSON_UNESCAPED_UNICODE));

echo "La charte qui bloque, ou qui ne lit pas : pour information (17/12/2026)\n";
question(21, 2, 'La galette, moins chère que le Delhaize');
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 21];
http_response_code(200);
$delhaize = ecrit('Notre galette, moins chère que le Delhaize.', 'Onze taart, goedkoper dan de Delhaize.');
$r = wr_assistant_annonce(troop([[200, $delhaize], [200, $delhaize]], $tr), marketing($mk), charte($lus));
verifie('bloquant : Trooper réécrit une fois avec l’écart, ce qui reste est signalé, le post se programme', count($tr) === 2 && isset($tr[1]['corriger'])
    && $r['annonce']['charte']['statut'] === 'bloque' && $r['annonce']['charte']['lignes'][0]['issue'] === 'bloquant'
    && $r['annonce']['programmable'] === true && $r['annonce']['raison'] === '', json_encode($r['annonce']['charte'], JSON_UNESCAPED_UNICODE));
$mk = [];
$BODY = ['shop' => 2, 'question' => 21, 'jour' => '2026-12-18'];
http_response_code(200);
$r = wr_assistant_annonce_programmer(marketing($mk));
verifie('… et le clic part au Marketing avec le verdict, pour information', http_response_code() === 200 && ($mk[0]['charte'] ?? null) === ['statut' => 'bloque', 'version' => 'communication-v1'],
    json_encode($mk[0]['charte'] ?? null, JSON_UNESCAPED_UNICODE));
question(22, 2, 'La galette des rois');
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 22];
http_response_code(200);
$r = wr_assistant_annonce(troop([[200, ecrit('Notre galette arrive.', 'Onze taart komt eraan.')]], $tr), marketing($mk), charte($lus, 'regles'));
verifie('sans moteur IA (la clé absente) : « pas relu », jamais « conforme », et le post se programme quand même', $r['annonce']['charte']['statut'] === 'non_relu' && $r['annonce']['programmable'] === true);
question(23, 2, 'Nos horaires de Noël');
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 23];
$r = wr_assistant_annonce(troop([[200, ecrit('Chez nous, ouverts le 24 décembre.', 'Bij ons, open op 24 december.', '')]], $tr), marketing($mk), charte($lus));
verifie('sans produit : conforme, mais pas de visuel donc pas de post (dit), pas d’aperçu demandé', $r['annonce']['charte']['statut'] === 'conforme' && count($mk) === 1
    && $r['annonce']['programmable'] === false && str_contains($r['annonce']['raison'], 'sans produit'));

echo "Les refus\n";
question(24, 7, 'La galette');
$tr = []; $mk = [];
$BODY = ['shop' => 2, 'question' => 24];
$r = wr_assistant_annonce(troop([], $tr), marketing($mk), charte($lus));
verifie('la question d’un autre magasin : 404, rien ne part', http_response_code() === 404 && $tr === [] && $mk === []);
question(25, 2, 'La galette', 'acheteur');
$BODY = ['shop' => 2, 'question' => 25];
$r = wr_assistant_annonce(troop([], $tr), marketing($mk), charte($lus));
verifie('une question gardée sous un autre agent : 404', http_response_code() === 404 && $tr === []);
question(26, 2, 'La galette');
$BODY = ['shop' => 2, 'question' => 26];
$r = wr_assistant_annonce(troop([], $tr), marketing($mk, ['ouvert' => false] + CADRE), charte($lus));
verifie('« Avec Trooper » fermé par le réseau : 403, Troop n’est pas appelé, la réservation libérée', http_response_code() === 403 && !empty($r['ferme']) && $tr === [] && Db::$q[26]['annonce_res'] === null);
$tr = []; $mk = [];
$r = wr_assistant_annonce(troop([[402, ['erreur' => 'Budget épuisé']]], $tr), marketing($mk), charte($lus));
verifie('budget épuisé chez Troop : 402 avec le budget relu, rien n’est gardé', http_response_code() === 402 && ($r['budget']['epuise'] ?? false) === true && Db::$q[26]['annonce'] === null && Db::$q[26]['annonce_res'] === null);
Db::$q[26]['annonce_res'] = 'tout à l’heure'; $tr = []; $mk = [];
$r = wr_assistant_annonce(troop([[200, A_CHOISIR]], $tr), marketing($mk), charte($lus));
verifie('déjà en écriture (un autre onglet) : 409 enCours, rien ne part', http_response_code() === 409 && !empty($r['enCours']) && $tr === [] && $mk === []);
Db::$q[26]['annonce_res'] = null;
$r = wr_assistant_annonce(troop([[200, A_CHOISIR]], $tr), static fn (string $m, string $c, ?array $b = null, int $d = 25): array => [404, null, false], charte($lus));
verifie('un Marketing d’avant (404 sans corps) : « mise à jour à déployer »', http_response_code() === 502 && str_contains($r['error'], 'mise à jour à déployer'));

echo "Une issue incertaine\n";
question(27, 2, 'La galette des rois');
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 27];
wr_assistant_annonce(troop([[200, ecrit('Notre galette arrive.', 'Onze taart komt eraan.')]], $tr), marketing($mk), charte($lus));
$mk = [];
$BODY = ['shop' => 2, 'question' => 27, 'jour' => '2026-12-18'];
$r = wr_assistant_annonce_programmer(marketing($mk, CADRE, [0, null, true]));
verifie('sans réponse du Marketing : 504 « issue incertaine », la réservation reste', http_response_code() === 504 && !empty($r['incertain']) && Db::$q[27]['annonce_prog'] === AGN_EN_COURS);
$mk = [];
$r = wr_assistant_annonce_programmer(marketing($mk));
verifie('… un nouveau clic ne renvoie rien avant six minutes : 409', http_response_code() === 409 && $mk === []);
question(28, 2, 'La galette des rois');
wr_assistant_annonce(troop([[200, ecrit('Notre galette arrive.', 'Onze taart komt eraan.')]], $tr), marketing($mk), charte($lus));
$BODY = ['shop' => 2, 'question' => 28];
wr_assistant_annonce(troop([[200, ecrit('Notre galette arrive.', 'Onze taart komt eraan.')]], $tr), marketing($mk), charte($lus));
$BODY = ['shop' => 2, 'question' => 28, 'jour' => '2026-12-18'];
$r = wr_assistant_annonce_programmer(marketing($mk, CADRE, [422, ['error' => 'Le quota de la semaine est atteint.'], true]));
verifie('un refus net du Marketing : son message, la réservation libérée', http_response_code() === 422 && $r['error'] === 'Le quota de la semaine est atteint.' && Db::$q[28]['annonce_prog'] === null);

echo "Le message d'une campagne, cadre du post (voie 4)\n";
question(29, 2, 'fais un post sur la galette');
$tr = []; $mk = []; $lus = [];
$cadreC = ['campagnes' => [['nom' => 'Galette 2027', 'quand' => 'en cours', 'dire' => 'Précommandez avant le 20/12 : −5 €.', 'eviter' => 'Pas « fait maison ».', 'pirate' => 'x'],
    ['nom' => 'Sans message', 'quand' => 'en cours']]] + CADRE;
$BODY = ['shop' => 2, 'question' => 29];
$r = wr_assistant_annonce(troop([[200, ecrit('Précommandez avant le 20/12 : −5 €.', 'Bestel vóór 20/12: −5 €.')]], $tr), marketing($mk, $cadreC), charte($lus));
verifie('Troop reçoit le message de la campagne (ce qu’il faut dire, ce qu’il ne faut pas dire), en liste blanche',
    ($tr[0]['faits']['campagnes'][0] ?? null) === ['nom' => 'Galette 2027', 'quand' => 'en cours', 'dire' => 'Précommandez avant le 20/12 : −5 €.', 'eviter' => 'Pas « fait maison ».']
    && ($tr[0]['faits']['campagnes'][1]['dire'] ?? null) === '', json_encode($tr[0]['faits']['campagnes'] ?? null, JSON_UNESCAPED_UNICODE));
verifie('l’écran dit le cadre : la seule campagne qui a un message', ($r['annonce']['cadre'] ?? null) === [['nom' => 'Galette 2027', 'dire' => 'Précommandez avant le 20/12 : −5 €.', 'eviter' => 'Pas « fait maison ».']],
    json_encode($r['annonce']['cadre'] ?? null, JSON_UNESCAPED_UNICODE));
verifie('la consigne : une demande d’un post sur un sujet est un message, celui de la campagne sera écrit', str_contains($cm, 'fais un post sur la galette') && str_contains($cm, 'si une campagne du réseau a un message pour le magasin'));

echo "Les promotions de TF Buddy reliées à une campagne\n";
question(30, 2, 'fais un post sur la galette');
$tr = []; $mk = []; $lus = [];
$promoG = ['nom' => 'Pré Commande Galette des Rois', 'detail' => '−5 €, automatique en caisse, tous les jours 6 h–18 h, du 01/11/2026 au 20/12/2026, tout le réseau'];
$cadreP = ['campagnes' => [['nom' => 'Galette 2027', 'quand' => 'en cours', 'promotions' => [$promoG + ['pirate' => 'x'], ['nom' => ''], 'x']]]] + CADRE;
$BODY = ['shop' => 2, 'question' => 30];
$r = wr_assistant_annonce(troop([[200, ecrit('Précommandez : −5 €.', 'Bestel vooraf: −5 €.')]], $tr), marketing($mk, $cadreP), charte($lus));
verifie('Troop reçoit les promotions reliées à la campagne, en liste blanche (une sans nom écartée)',
    ($tr[0]['faits']['campagnes'][0]['promotions'] ?? null) === [$promoG], json_encode($tr[0]['faits']['campagnes'] ?? null, JSON_UNESCAPED_UNICODE));
verifie('l’écran dit la campagne au cadre par ses promotions, même sans message', ($r['annonce']['cadre'] ?? null) === [['nom' => 'Galette 2027', 'dire' => '', 'eviter' => '', 'promotions' => [$promoG]]],
    json_encode($r['annonce']['cadre'] ?? null, JSON_UNESCAPED_UNICODE));

echo "Les mots du gérant : l'action, le jour, la date, l'heure (17/12/2026)\n";
// Sam, Corbais : « si le message donne une date ou un jour, il faut la garder », « et garder aussi l'action dégustation,
// disponible, tout ces nuances sont très importantes » (maquette docs/maquettes/cm-message-visuel/date-gardee).
$dits = static fn (string $t): array => array_column(agnNuances($t), 'dit');
verifie('le message de Corbais : la dégustation et le vendredi', $dits('FAis un poiste pur dire que les buches sont en dégustations le vendredi') === ['dégustation', 'vendredi'],
    json_encode($dits('FAis un poiste pur dire que les buches sont en dégustations le vendredi'), JSON_UNESCAPED_UNICODE));
verifie('« disponibles dès vendredi (18 décembre) » : disponible, vendredi, le 18 décembre', $dits('Disponibles dès vendredi (18 décembre)') === ['disponible', 'vendredi', '18 décembre'],
    json_encode($dits('Disponibles dès vendredi (18 décembre)'), JSON_UNESCAPED_UNICODE));
verifie('l’heure, le 18/12, demain, le week-end, la commande, l’offert', $dits('À commander pour demain, café offert ce week-end à 14 h, retrait le 24/12')
    === ['à commander', 'offert', 'demain', 'week-end', '24 décembre', '14 h'], json_encode($dits('À commander pour demain, café offert ce week-end à 14 h, retrait le 24/12'), JSON_UNESCAPED_UNICODE));
verifie('« un nouveau post sur la galette », « tout le mois de décembre », « publie-le vendredi » : rien',
    agnNuances('Fais un nouveau post sur la galette') === [] && agnNuances('les galettes tout le mois de décembre') === [] && agnNuances('Fais un post sur la galette et publie-le vendredi') === []);
verifie('« ouvert dimanche 21 décembre de 8h à 13h30 », « nouveau : la bûche framboise »', $dits('Ouvert dimanche 21 décembre de 8h à 13h30') === ['ouvert', 'dimanche', '21 décembre', '8 h', '13 h30']
    && $dits('Nouveau : la bûche framboise') === ['nouveau'], json_encode($dits('Ouvert dimanche 21 décembre de 8h à 13h30'), JSON_UNESCAPED_UNICODE));
verifie('une durée (« pendant 2 heures ») et un prix (« 5.10 € ») ne sont ni une heure ni une date', $dits('Dégustation pendant 2 heures, la part à 5.10 €') === ['dégustation']);
verifie('en néerlandais aussi : « proeverij op zaterdag om 11 uur »', $dits('Proeverij op zaterdag om 11 uur') === ['dégustation', 'samedi', '11 h']);
$nu = agnNuances('Les bûches sont en dégustation le vendredi');
$bon = ['titre' => 'Kerststronken: proeverij op vrijdag', 'bandeau' => 'Vrijdag 18 december', 'textes' => ['nl' => 'Proeverij van onze kerststronken op vrijdag.', 'fr' => 'Dégustation de nos bûches le vendredi.']];
verifie('tout est gardé, dans l’image (titre et bandeau, langue de la Page) et dans chaque texte : rien ne manque', agnNuancesManquantes($bon, $nu, ['nl']) === []);
$perdu = ['titre' => 'Onze kerststronken', 'bandeau' => 'Vanaf vrijdag', 'textes' => ['nl' => 'Onze kerststronken zijn er vanaf vrijdag.', 'fr' => 'Nos bûches sont disponibles dès vendredi.']];
verifie('« disponibles dès vendredi » à la place d’« en dégustation le vendredi » : la dégustation manque, dans l’image et dans les deux textes',
    agnNuancesManquantes($perdu, $nu, ['nl']) === [['dit' => 'dégustation', 'ou' => ['image', 'nl', 'fr']]], json_encode(agnNuancesManquantes($perdu, $nu, ['nl']), JSON_UNESCAPED_UNICODE));
verifie('l’image se lit dans la langue de la Page : un titre français sur une Page néerlandaise ne compte pas',
    agnNuancesManquantes(['titre' => 'Venez goûter le vendredi', 'bandeau' => ''] + $bon, $nu, ['nl']) === [['dit' => 'dégustation', 'ou' => ['image']], ['dit' => 'vendredi', 'ou' => ['image']]]);
verifie('la date : « 18 décembre », « 18/12 » et « 18 december » se valent', agnNuancesManquantes(['titre' => 'Proeverij', 'bandeau' => 'Op 18/12',
    'textes' => ['nl' => 'Proeverij op 18 december.', 'fr' => 'Dégustation le 18 décembre.']], agnNuances('dégustation le 18 décembre'), ['nl']) === []);

$jet = static fn (string $titre, string $bandeau, string $fr, string $nl): array => ['titre' => $titre, 'bandeau' => $bandeau, 'textes' => ['fr' => $fr, 'nl' => $nl]] + ecrit($fr, $nl);
$q40 = 'FAis un poiste pur dire que les buches sont en dégustations le vendredi';
question(40, 2, 'Les bûches sont en dégustation le vendredi', 'community-manager', $q40);
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 40];
http_response_code(200);
$r = wr_assistant_annonce(troop([[200, $jet('Onze kerststronken', 'Vanaf vrijdag', 'Nos bûches sont disponibles dès vendredi.', 'Onze kerststronken zijn er vanaf vrijdag.')],
    [200, $jet('Kerststronken: proeverij op vrijdag', 'Vrijdag 18 december', 'Dégustation de nos bûches le vendredi, chez nous.', 'Proeverij van onze kerststronken op vrijdag, bij ons.')]], $tr),
    marketing($mk), charte($lus));
$c = $tr[1]['corriger'] ?? [];
verifie('un premier jet qui perd la dégustation : Troop réécrit UNE fois, avec l’écart « mots-du-gerant », avant la charte',
    count($tr) === 2 && ($c['ecarts'][0]['regle'] ?? '') === 'mots-du-gerant' && str_contains($c['ecarts'][0]['constat'] ?? '', '« dégustation »')
    && str_contains($c['ecarts'][0]['constat'] ?? '', 'l’image') && count($c['ecarts']) === 1 && count($lus) === 1 && str_contains($lus[0], 'proeverij op vrijdag'), json_encode($c, JSON_UNESCAPED_UNICODE));
$a = $r['annonce'] ?? [];
verifie('… le texte réécrit est gardé et le post se programme', ($a['titre'] ?? '') === 'Kerststronken: proeverij op vrijdag' && ($a['textes']['fr'] ?? '') === 'Dégustation de nos bûches le vendredi, chez nous.'
    && $a['programmable'] === true && ($a['manque'] ?? null) === [] && (end($mk)['titre'] ?? '') === 'Kerststronken: proeverij op vrijdag', json_encode($a, JSON_UNESCAPED_UNICODE));

question(41, 2, 'Les bûches sont en dégustation le vendredi', 'community-manager', $q40);
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 41];
$perduJet = $jet('Onze kerststronken', 'Vanaf vrijdag', 'Nos bûches sont disponibles dès vendredi.', 'Onze kerststronken zijn er vanaf vrijdag.');
$r = wr_assistant_annonce(troop([[200, $perduJet], [200, $perduJet]], $tr), marketing($mk), charte($lus));
$a = $r['annonce'] ?? [];
verifie('deux jets qui perdent la dégustation : le post ne se programme pas, l’écran dit ce qui manque', count($tr) === 2 && $a['programmable'] === false
    && str_contains($a['raison'], '« dégustation »') && str_contains($a['raison'], 'ce post ne part pas') && ($a['manque'] ?? null) === ['dégustation'], json_encode($a, JSON_UNESCAPED_UNICODE));
$mk = [];
$BODY = ['shop' => 2, 'question' => 41, 'jour' => '2026-12-18'];
$r = wr_assistant_annonce_programmer(marketing($mk));
verifie('… et le serveur refuse le clic, rien ne part au Marketing', http_response_code() !== 200 && $mk === [], json_encode($r, JSON_UNESCAPED_UNICODE));

question(42, 2, 'Les bûches sont en dégustation le vendredi', 'community-manager', $q40);
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 42];
http_response_code(200);
$r = wr_assistant_annonce(troop([[200, $jet('Kerststronken: proeverij op vrijdag', 'Vrijdag 18 december', 'Dégustation de nos bûches le vendredi.', 'Proeverij van onze kerststronken op vrijdag.')]], $tr), marketing($mk), charte($lus));
verifie('un premier jet qui garde tout : aucune réécriture', count($tr) === 1 && ($r['annonce']['programmable'] ?? false) === true);

echo "Mon texte : le texte du gérant, trois versions (17/12/2026)\n";
/** Une réponse de Troop pour l'op annonce_texte : les trois versions, en néerlandais et en français. */
function versions(array $v = [], array $corr = [['avant' => 'buches', 'apres' => 'bûches']]): array
{
    $base = ['corrige' => ['Dégustation de nos bûches le vendredi, chez nous.', 'Proeverij van onze kerststronken op vrijdag, bij ons.'],
        'court' => ['Bûches en dégustation le vendredi !', 'Kerststronken: proeverij op vrijdag!'],
        'chaleureux' => ['Venez goûter nos bûches le vendredi, on vous attend !', 'Kom vrijdag onze kerststronken proeven, we wachten op u!']];
    $out = [];
    foreach (array_merge($base, $v) as $cle => [$fr, $nl]) { $out[] = ['cle' => $cle, 'textes' => ['fr' => $fr, 'nl' => $nl]]; }
    return ['corrections' => $corr, 'versions' => $out, 'budget' => ['depense' => 132] + BUDGET, 'conversation' => 9];
}
$q50 = 'Fais un post : les bûches sont en dégustation le vendredi';
question(50, 2, 'Les bûches sont en dégustation le vendredi', 'community-manager', $q50);
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 50, 'texte' => 'Nos buches sont en dégustation le vendredi'];
http_response_code(200);
$r = wr_assistant_annonce_texte(troop([], $tr), marketing($mk), charte($lus));
verifie('avant que le post soit écrit : 409, rien n’est payé', http_response_code() === 409 && $tr === [] && $mk === []);
$BODY = ['shop' => 2, 'question' => 50];
http_response_code(200);
wr_assistant_annonce(troop([[200, $jet('Kerststronken: proeverij op vrijdag', 'Vrijdag 18 december', 'Dégustation de nos bûches le vendredi.', 'Proeverij van onze kerststronken op vrijdag.')]], $tr), marketing($mk), charte($lus));
verifie('le post de Trooper est écrit et programmable', (agnVue(Db::$q[50]['annonce'])['complet'] ?? false) === true);

$tr = []; $mk = []; $lus = [];
foreach (['' => 'Écrivez votre texte.', str_repeat('a', 501) => '500 caractères'] as $t => $attendu) {
    $BODY = ['shop' => 2, 'question' => 50, 'texte' => $t];
    http_response_code(200);
    $r = wr_assistant_annonce_texte(troop([], $tr), marketing($mk), charte($lus));
    verifie('texte ' . ($t === '' ? 'vide' : 'de 501 caractères') . ' : 422, rien ne part', http_response_code() === 422 && str_contains($r['error'] ?? '', $attendu) && $tr === [] && $mk === []);
}
foreach (['Voir https://ailleurs.example' => 'lien', 'Suivez @atelier' => '@', 'Bûches à −30 % le vendredi' => 'montant', 'Bûches à 9,90 € le vendredi' => 'montant'] as $t => $quoi) {
    $tr = []; $mk = [];
    $BODY = ['shop' => 2, 'question' => 50, 'texte' => $t];
    http_response_code(200);
    $r = wr_assistant_annonce_texte(troop([], $tr), marketing($mk), charte($lus));
    verifie('un ' . $quoi . ' hors du cadre (« ' . $t . ' ») : 422 avant Troop', http_response_code() === 422 && $tr === [] && count($mk) === 1 && ($mk[0]['etape'] ?? '') === 'cadre', json_encode($r, JSON_UNESCAPED_UNICODE));
}
$tr = []; $mk = [];
$BODY = ['shop' => 2, 'question' => 50, 'texte' => 'Galette à 24,90 € et −5,00 € en précommande'];
http_response_code(200);
wr_assistant_annonce_texte(troop([[200, versions()]], $tr), marketing($mk), charte($lus));
verifie('un montant du cadre (le prix du produit, la promotion) passe', http_response_code() === 200 && count($tr) === 1);
Db::$q[50]['annonce'] = json_encode(array_diff_key(agnVue(Db::$q[50]['annonce']), ['libre' => 1]), JSON_UNESCAPED_UNICODE);

$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 50, 'texte' => "Nos buches   sont en dégustation\r\n le vendredi"];
http_response_code(200);
$r = wr_assistant_annonce_texte(troop([[200, versions()]], $tr), marketing($mk), charte($lus));
$c = $tr[0] ?? [];
verifie('Troop reçoit op annonce_texte, le texte nettoyé, les langues gardées, les faits du cadre et les mots du gérant',
    ($c['op'] ?? '') === 'annonce_texte' && $c['texte'] === "Nos buches sont en dégustation\nle vendredi" && $c['langues'] === ['nl', 'fr']
    && ($c['faits']['produits'][0]['id'] ?? '') === '301' && $c['nuances'] === ['dégustation', 'vendredi'], json_encode($c, JSON_UNESCAPED_UNICODE));
$L = $r['annonce']['libre'] ?? [];
verifie('l’écran reçoit le texte saisi, les corrections et trois versions nommées', ($L['saisi'] ?? '') === "Nos buches sont en dégustation\nle vendredi"
    && $L['corrections'] === [['avant' => 'buches', 'apres' => 'bûches']] && array_column($L['versions'], 'nom') === ['Votre texte, corrigé', 'Plus court', 'Plus chaleureux'], json_encode($L, JSON_UNESCAPED_UNICODE));
verifie('la version corrigée est choisie d’office et relue par la charte (titre de Trooper, son texte à lui, langues de la Page)',
    $L['choisi'] === 0 && ($L['charte']['statut'] ?? '') === 'conforme' && count($lus) === 1 && str_contains($lus[0], 'Proeverij van onze kerststronken op vrijdag, bij ons.')
    && str_contains($lus[0], 'Kerststronken: proeverij op vrijdag') && !str_contains($lus[0], 'Texte en français'), json_encode($lus, JSON_UNESCAPED_UNICODE));
verifie('le post reste programmable, le budget suit', ($r['annonce']['programmable'] ?? false) === true && (float) ($r['budget']['depense'] ?? 0) === 132.0);
$tr = []; $mk = [];
$r = wr_assistant_annonce_texte(troop([], $tr), marketing($mk), charte($lus));
verifie('le même texte : déjà fait, rien ne repart', ($r['deja'] ?? false) === true && $tr === [] && $mk === []);

// une version qui perd la dégustation, une autre avec un montant inventé : elles ne se choisissent pas
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 50, 'texte' => 'Nos bûches sont en dégustation le vendredi !'];
$r = wr_assistant_annonce_texte(troop([[200, versions(['corrige' => ['Nos bûches sont disponibles le vendredi.', 'Onze kerststronken zijn er op vrijdag.'],
    'court' => ['Bûches à −30 % le vendredi, dégustation !', 'Kerststronken −30 % op vrijdag, proeverij!']])]], $tr), marketing($mk), charte($lus));
$V = $r['annonce']['libre']['versions'] ?? [];
verifie('une version qui perd « dégustation » le dit (manque)', ($V[0]['manque'] ?? null) === ['dégustation'], json_encode($V, JSON_UNESCAPED_UNICODE));
verifie('une version au montant hors du cadre le dit (refus)', str_contains($V[1]['refus'] ?? '', '30'), json_encode($V[1] ?? null, JSON_UNESCAPED_UNICODE));
verifie('… la première qui se choisit est la plus chaleureuse, relue une fois', ($r['annonce']['libre']['choisi'] ?? null) === 2 && count($lus) === 1 && str_contains($lus[0], 'Kom vrijdag'));
$BODY = ['shop' => 2, 'question' => 50, 'version' => 0];
http_response_code(200);
$r = wr_assistant_annonce_texte_choisir(charte($lus));
verifie('choisir une version qui perd un mot : 422', http_response_code() === 422 && str_contains($r['error'] ?? '', 'dégustation'));
$BODY = ['shop' => 2, 'question' => 50, 'version' => 1];
http_response_code(200);
$r = wr_assistant_annonce_texte_choisir(charte($lus));
verifie('choisir une version refusée : 422', http_response_code() === 422);
$BODY = ['shop' => 2, 'question' => 50, 'version' => 'x'];
http_response_code(200);
wr_assistant_annonce_texte_choisir(charte($lus));
verifie('une version illisible : 422', http_response_code() === 422);

// une version hors charte : choisie, signalée, le post se programme (la charte est pour information)
$tr = []; $mk = []; $lus = [];
$BODY = ['shop' => 2, 'question' => 50, 'texte' => 'La meilleure bûche, en dégustation le vendredi'];
http_response_code(200);
$r = wr_assistant_annonce_texte(troop([[200, versions(['corrige' => ['La meilleure bûche, en dégustation le vendredi.', 'De beste kerststronk, proeverij op vrijdag.']])]], $tr), marketing($mk), charte($lus));
$a = $r['annonce'] ?? [];
verifie('la version corrigée hors charte : choisie, l’écart dit, le post se programme', ($a['libre']['choisi'] ?? null) === 0 && ($a['libre']['charte']['statut'] ?? '') === 'a_corriger'
    && ($a['libre']['charte']['lignes'][0]['regle'] ?? '') === 'superlatif' && $a['programmable'] === true && $a['raison'] === '', json_encode($a['libre'] ?? null, JSON_UNESCAPED_UNICODE));
$BODY = ['shop' => 2, 'question' => 50, 'version' => 1];
http_response_code(200);
$r = wr_assistant_annonce_texte_choisir(charte($lus));
verifie('« Plus court » choisi : relu par la charte une fois, conforme, le post se programme', http_response_code() === 200 && count($lus) === 2
    && ($r['annonce']['libre']['choisi'] ?? null) === 1 && ($r['annonce']['libre']['charte']['statut'] ?? '') === 'conforme' && $r['annonce']['programmable'] === true);
$BODY = ['shop' => 2, 'question' => 50, 'version' => 0];
wr_assistant_annonce_texte_choisir(charte($lus));
$BODY = ['shop' => 2, 'question' => 50, 'version' => 1];
wr_assistant_annonce_texte_choisir(charte($lus));
verifie('revenir à une version déjà relue ne repaie pas la charte', count($lus) === 2);
$BODY = ['shop' => 2, 'question' => 50, 'version' => null];
$r = wr_assistant_annonce_texte_choisir(charte($lus));
verifie('« Texte de Trooper » (null) : aucune version choisie, le verdict de Trooper compte', array_key_exists('choisi', $r['annonce']['libre'] ?? []) && $r['annonce']['libre']['choisi'] === null && $r['annonce']['programmable'] === true);

// la programmation avec la version du gérant
$BODY = ['shop' => 2, 'question' => 50, 'version' => 1];
wr_assistant_annonce_texte_choisir(charte($lus));
$mk = [];
$BODY = ['shop' => 2, 'question' => 50, 'jour' => '2026-12-18'];
http_response_code(200);
$r = wr_assistant_annonce_programmer(marketing($mk));
$p = $mk[0] ?? [];
verifie('le Marketing reçoit le texte « Plus court » de la Page et son verdict ; la phrase de l’image reste celle de Trooper',
    ($p['texte'] ?? null) === ['nl' => 'Kerststronken: proeverij op vrijdag!'] && $p['charte']['statut'] === 'conforme' && $p['titre'] === 'Kerststronken: proeverij op vrijdag', json_encode($p, JSON_UNESCAPED_UNICODE));
verifie('la programmation garde la version partie, le journal la nomme', (agnProgVue(Db::$q[50]['annonce_prog'])['texte'] ?? '') === 'court' && str_contains(end($JOURNAL), 'texte du gérant : Plus court'));
$tr = [];
$BODY = ['shop' => 2, 'question' => 50, 'texte' => 'Autre chose, en dégustation le vendredi'];
http_response_code(200);
wr_assistant_annonce_texte(troop([], $tr), marketing($mk), charte($lus));
verifie('programmé : le texte ne change plus (409), le choix non plus', http_response_code() === 409 && $tr === []);
$BODY = ['shop' => 2, 'question' => 50, 'version' => 0];
http_response_code(200);
wr_assistant_annonce_texte_choisir(charte($lus));
verifie('… 409 aussi pour choisir', http_response_code() === 409);

// Troop : budget épuisé, muet, réponse illisible
question(51, 2, 'Les bûches sont en dégustation le vendredi', 'community-manager', $q50);
$BODY = ['shop' => 2, 'question' => 51];
wr_assistant_annonce(troop([[200, $jet('Kerststronken: proeverij op vrijdag', 'Vrijdag 18 december', 'Dégustation de nos bûches le vendredi.', 'Proeverij van onze kerststronken op vrijdag.')]], $tr), marketing($mk), charte($lus));
foreach ([[[402, ['erreur' => 'épuisé']], 402], [[0, null], 503], [[200, ['versions' => []]], 502]] as [$rep, $st]) {
    $tr = [];
    $BODY = ['shop' => 2, 'question' => 51, 'texte' => 'Nos bûches en dégustation le vendredi'];
    http_response_code(200);
    wr_assistant_annonce_texte(troop([$rep], $tr), marketing($mk), charte($lus));
    verifie('Troop rend ' . $rep[0] . ' : ' . $st . ', rien n’est gardé, la réservation est rendue', http_response_code() === $st && !isset(agnVue(Db::$q[51]['annonce'])['libre']) && Db::$q[51]['annonce_res'] === null);
}

echo "La fiche du magasin, relue par la charte\n";
// Corbais, 17/12/2026 : Trooper écrivait l'adresse et les heures de la fiche, la charte ne l'avait pas et les disait invérifiables.
question(60, 2, 'Les bûches sont là');
$tr = []; $mk = []; $lus = []; $GLOBALS['FICHES'] = [];
$BODY = ['shop' => 2, 'question' => 60];
http_response_code(200);
$r = wr_assistant_annonce(troop([[200, ecrit('Nos bûches, chez nous, Basiliekstraat 1.', 'Onze kerststronken, bij ons, Basiliekstraat 1.')]], $tr), marketing($mk), charte($lus));
verifie('la charte reçoit la fiche du magasin du cadre', ($GLOBALS['FICHES'][0] ?? null) === CADRE['magasin'], json_encode($GLOBALS['FICHES'], JSON_UNESCAPED_UNICODE));
verifie('… l’adresse de la fiche est conforme du premier coup, sans réécriture', ($r['annonce']['charte']['statut'] ?? '') === 'conforme' && count($lus) === 1 && count($tr) === 1
    && ($r['annonce']['programmable'] ?? false) === true, json_encode($r['annonce']['charte'] ?? null, JSON_UNESCAPED_UNICODE));
verifie('la fiche est gardée avec l’annonce', (agnVue(Db::$q[60]['annonce'])['magasin'] ?? null) === CADRE['magasin']);

question(61, 2, 'Les bûches sont là');
$tr = []; $mk = []; $lus = []; $GLOBALS['FICHES'] = [];
$BODY = ['shop' => 2, 'question' => 61];
$autre = ['magasin' => ['nom' => 'Atelier by - Halle', 'adresse' => 'Grote Markt 2, 1500 Halle', 'heures' => '7 h – 18 h']] + CADRE;
$faux = ecrit('Nos bûches, chez nous, Basiliekstraat 1.', 'Onze kerststronken, bij ons, Basiliekstraat 1.');
$r = wr_assistant_annonce(troop([[200, $faux], [200, $faux]], $tr), marketing($mk, $autre), charte($lus));
verifie('une adresse qui n’est pas celle de la fiche est signalée : la règle compare toujours (pour information)', ($r['annonce']['charte']['statut'] ?? '') === 'a_corriger'
    && count($lus) === 2 && ($GLOBALS['FICHES'][1] ?? null) === $autre['magasin'] && ($r['annonce']['charte']['lignes'][0]['regle'] ?? '') === 'forme-heures', json_encode($r['annonce']['charte'] ?? null, JSON_UNESCAPED_UNICODE));

// Mon texte : la fiche lue au cadre ; choisir une autre version : la fiche gardée.
$tr = []; $mk = []; $lus = []; $GLOBALS['FICHES'] = [];
$BODY = ['shop' => 2, 'question' => 60, 'texte' => 'Nos bûches en dégustation le vendredi, Basiliekstraat 1'];
http_response_code(200);
$r = wr_assistant_annonce_texte(troop([[200, versions(['corrige' => ['Dégustation de nos bûches le vendredi, Basiliekstraat 1.', 'Proeverij van onze kerststronken op vrijdag, Basiliekstraat 1.']])]], $tr), marketing($mk), charte($lus));
verifie('Mon texte : la charte reçoit la fiche, l’adresse juste passe', ($GLOBALS['FICHES'][0] ?? null) === CADRE['magasin']
    && ($r['annonce']['libre']['charte']['statut'] ?? '') === 'conforme', json_encode([$GLOBALS['FICHES'], $r['annonce']['libre']['charte'] ?? null], JSON_UNESCAPED_UNICODE));
$GLOBALS['FICHES'] = [];
$BODY = ['shop' => 2, 'question' => 60, 'version' => 1];
http_response_code(200);
$r = wr_assistant_annonce_texte_choisir(charte($lus));
verifie('choisir une version : la charte reçoit la fiche gardée', http_response_code() === 200 && ($GLOBALS['FICHES'][0] ?? null) === CADRE['magasin'], json_encode($GLOBALS['FICHES'], JSON_UNESCAPED_UNICODE));

echo "\n$ok ok, $ko échec(s)\n";
exit($ko > 0 ? 1 : 0);
