<?php
declare(strict_types=1);

/**
 * L'audit Google de la boutique, rendu par Trooper dans « Créer un post » de l'espace franchisé (05/12/2026).
 *
 * Sam : que le community manager des franchisés sache rendre « ce type de réponse : Audit SEO Google boulangeries », et
 * qu'après l'avoir lu le franchisé puisse « corriger lui-même sa fiche Google, publier certains posts, répondre à ses
 * avis ». Conception : docs/superpowers/specs/2026-12-05-trooper-audit-google-design.md (approche A : Trooper écrit,
 * le serveur fournit les faits).
 *
 *   GET /franchise/assistant/audit[?relire=1]   (src/assistant.php, la boutique de la session et elle seule)
 *
 * Les faits viennent du serveur, jamais de l'IA :
 *  - le relevé de Visibilité Google du cockpit (`GET /visibilite` par BoCockpit : la session du siège, sinon le jeton de
 *    service, qui ne voit pas le `connecteur`) — le seul relevé Google du réseau, pour que l'audit et le cockpit disent la
 *    même chose ; la fiche (ses écarts : `vous` sur Google, `reseau` sur le site ou le cockpit) et les rangs ;
 *  - les avis comptés comme l'écran « Avis Google » (sfGoogle : un an, mêmes règles ; caché si le réseau les cache) ;
 *  - les produits en vente aujourd'hui (catalogue de TF Buddy, périodes de disponibilité commencées).
 * Troop (op `audit_google`, au budget du mois de la boutique) n'écrit que les phrases et, par idée de post, un texte
 * pour Google ; chaque nombre qu'il écrit est relu contre les faits (sinon la phrase simple, ou pas de texte). L'audit est
 * gardé 24 h par boutique (réglage `trooper_audit_<boutique>`) quand Trooper a répondu ; sinon il sort quand même, avec
 * des phrases simples et la raison, et le clic suivant redemande Trooper.
 */

const SF_AG_VERSION = 1;
const SF_AG_GARDE = 86400;
const SF_AG_ANCIEN_JOURS = 14;
const SF_AG_GOOGLE_MAX = 750;
/** Les produits d'un thème du relevé, reconnus à leur nom ou à leur catégorie. */
const SF_AG_MOTS = [
    'boulangerie' => '/pains?|viennoiser|brood|koffiekoek|baguette|brioche|croissant/iu',
    'sandwiches' => '/sandwich|broodje|garni|panini|wrap/iu',
    'cougnous' => '/cougnou|koekebrood|kerstbrood/iu',
    'galettes' => '/galette|driekoningen/iu',
];

/** L'audit de la boutique : gardé 24 h (sauf `relire`), sinon les faits relus, les mots de Trooper, puis gardé s'il a répondu. */
function sfAgAudit(string $shop, bool $relire): array
{
    $cle = 'trooper_audit_' . preg_replace('/\W/', '', $shop);
    $c = socSetting($cle);
    if (!$relire && is_array($c) && ($c['v'] ?? 0) === SF_AG_VERSION && ($c['le'] ?? 0) > time() - SF_AG_GARDE && is_array($c['data'] ?? null)) {
        return $c['data'];
    }
    $rel = sfAgReleve($shop);
    $m = $rel['magasin'];
    $avis = sfAgAvis($shop);
    $fiche = $m !== null ? sfAgFiche($m, $avis['url'] ?? null) : null;
    $classement = $m !== null ? sfAgClassement($m, $rel['themes']) : null;
    $actions = sfAgActions($fiche, $classement, $avis, $classement ? sfAgEnVente($shop, date('Y-m-d')) : []);
    unset($avis['url']);
    $releve = null; $raisonReleve = $rel['raison'];
    if ($m !== null) {
        $ancien = (strtotime((string) $m['lu_le']) ?: 0) < time() - SF_AG_ANCIEN_JOURS * 86400;
        $releve = ['le' => (string) $m['lu_le'], 'ancien' => $ancien];
        if ($ancien) { $raisonReleve = 'Relevé de plus de ' . SF_AG_ANCIEN_JOURS . ' jours : le réseau relit les fiches chaque lundi dans Visibilité Google.'; }
    }
    $langs = (array) (socShop($shop)['langs'] ?? ['fr']);
    $faits = ['langue' => (string) ($m['langue'] ?? '') ?: (string) ($langs[0] ?? 'fr'), 'releve' => $releve, 'fiche' => $fiche, 'classement' => $classement,
        'avis' => $avis, 'actions' => $actions];
    // La raison d'un relevé absent sert aux phrases simples ; Troop ne reçoit que les faits.
    $pourPhrases = $faits + ['raisonReleve' => $releve === null ? $raisonReleve : null];
    $trooper = null; $raison = null; $plus = [];
    if (!empty($fiche) || !empty($classement) || !empty($avis)) {
        try {
            $d = TroopCm::exiger(TroopCm::appeler(['op' => 'audit_google', 'faits' => $faits] + sfCmQui($shop, false), 90));
            $t = sfAgTrooper($d, $pourPhrases, $actions);
            $trooper = $t['phrases'];
            foreach ($actions as $k => $a) { if ($a['genre'] === 'post') { $actions[$k]['google'] = $t['google'][$a['theme']] ?? null; } }
            $plus = array_intersect_key(sfCmTroop($d), array_flip(['humeur', 'portrait', 'budget']));
        } catch (HttpError $e) {
            $raison = $e->status === 402 ? 'Le budget du mois de Trooper est épuisé pour ta boutique : voici l’audit sans ses mots.'
                : 'Trooper n’est pas joignable : voici l’audit sans ses mots.';
        }
    } else {
        $raison = $raisonReleve;
    }
    $data = ['le' => date('Y-m-d H:i'), 'releve' => $releve, 'raisonReleve' => $raisonReleve, 'fiche' => $fiche, 'classement' => $classement, 'avis' => $avis,
        'actions' => $actions, 'phrases' => $trooper ?? sfAgSimples($pourPhrases), 'trooper' => $trooper, 'raison' => $raison] + $plus;
    // Sans les mots de Trooper, ou sans relevé lisible, rien n'est gardé : le clic suivant le redemande (et ne ressert pas un audit plus ancien).
    if ($trooper !== null && $releve !== null) { socSettingPut($cle, ['v' => SF_AG_VERSION, 'le' => time(), 'data' => $data], false); }
    else { socSettingDelete($cle); }
    return $data;
}

/**
 * Le relevé du magasin de la boutique dans Visibilité Google (cockpit), et les thèmes suivis. Le magasin est celui dont
 * l'identifiant, rapporté à la caisse (socGoogleShopIds), est la boutique. Rend ['magasin', 'themes', 'raison'].
 */
function sfAgReleve(string $shop): array
{
    $illisible = ['magasin' => null, 'themes' => [], 'raison' => 'Le relevé Google du réseau est illisible pour l’instant.'];
    try { [$code, $j] = BoCockpit::requete('GET', '/visibilite'); }
    catch (HttpError $e) { return $illisible; }
    if ($code !== 200 || !is_array($j['magasins'] ?? null)) { return $illisible; }
    $themes = array_values(array_filter((array) ($j['themes'] ?? []), 'is_array'));
    $map = socGoogleShopIds();
    foreach ($j['magasins'] as $m) {
        if (!is_array($m) || ($map[(string) ($m['id'] ?? '')] ?? (string) ($m['id'] ?? '')) !== $shop) { continue; }
        if ((string) ($m['lu_le'] ?? '') === '') { break; }
        return ['magasin' => $m, 'themes' => $themes, 'raison' => null];
    }
    return ['magasin' => null, 'themes' => $themes, 'raison' => 'Ta boutique n’a pas encore été relue chez Google : le réseau la relit dans Visibilité Google.'];
}

/**
 * La fiche : ses écarts (`vous` : sur la fiche Google, que le gérant corrige lui-même ; `reseau` : le site ou le cockpit)
 * et son lien. Une fiche que Google n'a pas rendue (`fiche` nul : « Fiche illisible ») n'est pas l'affaire du gérant : tous
 * les écarts sont au réseau, avec un détail neutre (l'erreur brute de Google peut nommer le projet cloud ou un code HTTP).
 * Son lien — celui de la réputation, sinon celui que Google a rendu au relevé, sinon Maps par l'identifiant de la fiche.
 */
function sfAgFiche(array $m, ?string $urlReputation): array
{
    $url = static fn (mixed $u): ?string => is_string($u) && preg_match('#^https?://#i', $u) ? $u : null;
    $place = (string) ($m['placeId'] ?? '');
    $lien = $url($urlReputation) ?? $url($m['fiche']['url'] ?? null)
        ?? (preg_match('/^[\w-]{3,200}$/', $place) ? 'https://www.google.com/maps/place/?q=place_id:' . rawurlencode($place) : null);
    $lue = ($m['fiche'] ?? null) !== null;
    $ecarts = [];
    foreach ((array) ($m['ecarts'] ?? []) as $e) {
        if (!is_array($e)) { continue; }
        $ecarts[] = ['gravite' => (int) ($e['gravite'] ?? 4), 'quoi' => (string) ($e['quoi'] ?? ''),
            'detail' => $lue ? (string) ($e['detail'] ?? '') : 'Google n’a pas pu relire ta fiche ; le réseau relance la lecture.',
            'qui' => $lue && ($e['ou'] ?? '') === 'google' ? 'vous' : 'reseau'];
    }
    return ['lien' => $lien, 'ecarts' => $ecarts];
}

/**
 * Le classement : les recherches que Google a lues (une erreur ou un rang illisible n'est jamais compté « pas dans les
 * 20 »), le nom du thème, le rang du relevé d'avant, les concurrents devant elle (3 au plus). Les plus faibles d'abord : pas
 * dans les résultats, puis du plus grand rang au plus petit, puis l'ordre des thèmes.
 */
function sfAgClassement(array $m, array $themes): array
{
    $noms = array_column($themes, 'nom', 'cle');
    $ordre = array_flip(array_keys($noms));
    $avant = (array) ($m['precedent']['rangs'] ?? []);
    $out = [];
    foreach (array_values((array) ($m['rangs'] ?? [])) as $i => $r) {
        if (!is_array($r) || !empty($r['erreur']) || !is_numeric($r['rang'] ?? null)) { continue; }
        $theme = (string) ($r['theme'] ?? '');
        $av = $avant[(string) ($r['modele'] ?? '')] ?? null;
        // Devant la boutique : les concurrents classés avant elle (3 au plus, dans l'ordre) ; absente des résultats, les 3 premiers.
        $rang = (int) $r['rang'];
        $autres = array_values(array_filter((array) ($r['top'] ?? []), static fn ($p) => is_array($p) && empty($p['nous'])
            && ($rang === 0 || (is_numeric($p['rang'] ?? null) && (int) $p['rang'] < $rang))));
        if ($rang > 0) { usort($autres, static fn ($a, $b) => (int) $a['rang'] <=> (int) $b['rang']); }
        $devant = array_map(static fn ($p) => (string) ($p['nom'] ?? ''), array_slice($autres, 0, 3));
        $out[] = ['cle' => [(int) $r['rang'] === 0 ? 0 : 1, -(int) $r['rang'], $ordre[$theme] ?? PHP_INT_MAX, $i],
            'ligne' => ['theme' => $theme, 'nom' => (string) ($noms[$theme] ?? $theme), 'requete' => (string) ($r['requete'] ?? ''), 'rang' => (int) $r['rang'],
                'total' => (int) ($r['total'] ?? 0), 'avant' => is_numeric($av) ? (int) $av : null, 'devant' => $devant]];
    }
    usort($out, static fn ($a, $b) => $a['cle'] <=> $b['cle']);
    return array_column($out, 'ligne');
}

/**
 * Les avis, comptés comme l'écran « Avis Google » de la boutique : sa note, son nombre d'avis, la cible du réseau ; parmi
 * les rouges et les oranges non traités, ceux qu'elle traite elle-même (`aRepondre`) et ceux que le réseau garde
 * (`reseau`) ; `url`, le lien de sa fiche (retiré de la réponse). Null si le réseau cache les avis ou s'ils sont illisibles.
 */
function sfAgAvis(string $shop): ?array
{
    $g = sfGoogle($shop, ['jours' => 365]);
    if (!empty($g['hidden']) || !empty($g['reputation']['indispo'])) { return null; }
    $mg = $g['reputation']['magasins'][0] ?? [];
    $aRepondre = 0; $reseau = 0;
    foreach ((array) $g['avis'] as $a) {
        if (!empty($a['traite']) || !in_array($a['couleur'] ?? null, ['rouge', 'orange'], true)) { continue; }
        if (($a['responsable'] ?? '') === 'franchise') { $aRepondre++; } elseif (($a['responsable'] ?? '') === 'reseau') { $reseau++; }
    }
    return ['note' => isset($mg['note']) ? (float) $mg['note'] : null, 'n' => (int) ($mg['avis'] ?? 0), 'cible' => (float) $g['reputation']['cible'],
        'aRepondre' => $aRepondre, 'reseau' => $reseau, 'url' => $mg['url'] ?? null];
}

/**
 * Ce que la boutique vend aujourd'hui : son catalogue de TF Buddy (actif, avec un prix) ; un produit qui a des périodes
 * de disponibilité n'est en vente que si l'une a commencé (pas de galette en été, ni une semaine avant sa gamme).
 * TF Buddy injoignable : rien (aucune idée de post plutôt qu'une idée hors saison).
 */
function sfAgEnVente(string $shop, string $auj): array
{
    try {
        $cat = sfCatalogueBrut($shop);
        $periodes = [];
        foreach (Tfb::liste(Tfb::get('/shops/' . rawurlencode($shop) . '/products/available?include=availability_periods')) as $x) {
            $per = array_values(array_filter((array) ($x['availability_periods'] ?? []), 'is_array'));
            if ($per) { $periodes[(int) ($x['id'] ?? 0)] = $per; }
        }
    } catch (Throwable $e) { return []; }
    $commencee = static fn (array $per): bool => ($f = socTrFenetre($per, $auj)) !== null && $f[0] <= $auj;
    $out = [];
    foreach ($cat as $p) {
        if ((float) str_replace(',', '.', (string) ($p['price'] ?? '')) <= 0) { continue; }
        $pers = $periodes[(int) ($p['apiId'] ?? 0)] ?? null;
        if ($pers !== null && !array_filter($pers, $commencee)) { continue; }
        $out[] = ['nom' => (string) $p['name'], 'prix' => (string) $p['price'], 'categorie' => (string) ($p['gamme'] ?? '')];
    }
    return $out;
}

/**
 * Les gestes de l'audit : « Corriger sur Google » (un écart à corriger par la boutique, et un lien) ; « Répondre » (des
 * avis qu'elle traite) ; une idée de post par thème où elle n'est pas dans les 3 premiers et dont elle vend des produits,
 * sur sa recherche la plus faible. L'idée ne promet aucun classement ; son texte pour Google vient de Trooper.
 */
function sfAgActions(?array $fiche, ?array $classement, ?array $avis, array $enVente): array
{
    $out = [];
    if ($fiche !== null && $fiche['lien'] !== null && in_array('vous', array_column($fiche['ecarts'], 'qui'), true)) {
        $out[] = ['genre' => 'corriger', 'lien' => $fiche['lien']];
    }
    if ($avis !== null && $avis['aRepondre'] > 0) { $out[] = ['genre' => 'repondre', 'n' => $avis['aRepondre']]; }
    $meilleur = [];
    foreach ($classement ?? [] as $l) {
        $r = $l['rang'] > 0 ? $l['rang'] : PHP_INT_MAX;
        $meilleur[$l['theme']] = min($meilleur[$l['theme']] ?? PHP_INT_MAX, $r);
    }
    $vus = [];
    foreach ($classement ?? [] as $l) {   // déjà dans l'ordre des plus faibles : la première ligne d'un thème est sa recherche la plus faible
        $theme = $l['theme'];
        if (isset($vus[$theme]) || !isset(SF_AG_MOTS[$theme]) || $meilleur[$theme] <= 3) { continue; }
        $vus[$theme] = true;
        $ps = array_values(array_filter($enVente, static fn ($p) => (bool) preg_match(SF_AG_MOTS[$theme], $p['nom'] . ' ' . $p['categorie'])));
        if (!$ps) { continue; }
        $out[] = ['genre' => 'post', 'theme' => $theme, 'nom' => $l['nom'], 'requete' => $l['requete'],
            'idee' => $l['nom'] . ' : ' . implode(', ', array_column(array_slice($ps, 0, 2), 'nom')),
            'produits' => array_map(static fn ($p) => ['nom' => $p['nom'], 'prix' => $p['prix']], array_slice($ps, 0, 3)), 'google' => null];
    }
    return $out;
}

/** Chaque nombre du texte (« 9e », « 4,4 », « 01/12 » → 9, 4.4, 1, 12) doit figurer dans les faits ou dans les noms des produits. */
function sfAgChiffresConnus(string $t, array $faits): bool
{
    $n = static fn (string $s): array => array_map(static fn ($x) => (string) (float) str_replace(',', '.', $x),
        preg_match_all('/\d+(?:[.,]\d+)?/u', $s, $m) ? $m[0] : []);
    return array_diff($n($t), $n((string) json_encode($faits, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))) === [];
}

/**
 * Les mots de Trooper relus : chaque partie sur une ligne et coupée ; vide (le modèle n'a pas fini), avec un nombre qu'il
 * n'a pas reçu, ou sur une partie sans fait (pas de relevé, avis cachés : l'audit dit ce qui manque, il n'invente pas), la
 * phrase simple la remplace. Son texte pour Google n'est gardé que pour une idée de post de l'audit, sans lien, ni @, ni #,
 * dans la longueur, et sans nombre inconnu. Rend ['phrases' => …, 'google' => [thème => texte]].
 */
function sfAgTrooper(array $d, array $faits, array $actions): array
{
    $simples = sfAgSimples($faits);
    $une = static fn (mixed $v): string => trim((string) preg_replace('/\s+/u', ' ', is_scalar($v) ? (string) $v : ''));
    $phrases = [];
    foreach (['phrase' => 600, 'fiche' => 400, 'classement' => 400, 'avis' => 400] as $k => $max) {
        $t = mb_substr($une($d[$k] ?? ''), 0, $max);
        $phrases[$k] = $t !== '' && ($k === 'phrase' || ($faits[$k] ?? null) !== null) && sfAgChiffresConnus($t, $faits) ? $t : $simples[$k];
    }
    $themes = array_column(array_filter($actions, static fn ($a) => $a['genre'] === 'post'), 'theme');
    $google = [];
    foreach ((array) ($d['actions'] ?? []) as $a) {
        if (!is_array($a)) { continue; }
        $theme = (string) ($a['theme'] ?? '');
        $t = $une($a['google'] ?? '');
        if (!in_array($theme, $themes, true) || isset($google[$theme]) || $t === '' || mb_strlen($t) > SF_AG_GOOGLE_MAX
            || preg_match('/https?:|www\.|[@#]/iu', $t) || !sfAgChiffresConnus($t, $faits)) { continue; }
        $google[$theme] = $t;
    }
    return ['phrases' => $phrases, 'google' => $google];
}

/**
 * Les phrases simples, sans Trooper : tirées des faits, et de leurs chiffres seulement. `raisonReleve` (facultatif, jamais
 * envoyé à Troop) : ce qui est dit quand le relevé manque.
 */
function sfAgSimples(array $faits): array
{
    $raison = (string) ($faits['raisonReleve'] ?? '') ?: 'Le relevé Google de ta boutique manque pour l’instant.';
    $f = $faits['fiche'] ?? null; $c = $faits['classement'] ?? null; $a = $faits['avis'] ?? null;
    $lettres = static fn (int $n): string => ['zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix'][$n] ?? (string) $n;
    $virgule = static fn (float $x): string => str_replace('.', ',', (string) $x);
    if ($f === null) { $fiche = $raison; }
    else {
        $vous = count(array_filter($f['ecarts'], static fn ($e) => $e['qui'] === 'vous'));
        $reseau = count($f['ecarts']) - $vous;
        $fiche = match (true) {
            $vous === 0 && $reseau === 0 => 'Ta fiche est en ordre.',
            $vous === 0 => 'Rien à corriger de ton côté sur ta fiche : le réseau corrige le reste.',
            default => ($vous === 1 ? 'Un point' : ucfirst($lettres($vous)) . ' points') . ' à corriger sur ta fiche' . ($reseau > 0 ? ', le réseau corrige le reste.' : '.'),
        };
    }
    if ($c === null) { $classement = 'Pas de classement sans relevé.'; }
    elseif ($c === []) { $classement = 'Google n’a pu lire aucune de tes recherches cette fois.'; }
    else {
        $top = count(array_filter($c, static fn ($l) => $l['rang'] >= 1 && $l['rang'] <= 3));
        $classement = $top === 0 ? 'Tu n’es dans les 3 premiers sur aucune des ' . count($c) . ' recherches suivies.'
            : 'Tu es dans les 3 premiers sur ' . $top . ' recherche' . ($top > 1 ? 's' : '') . ' sur ' . count($c) . '.';
    }
    if ($a === null) { $avis = 'Tes avis Google ne sont pas montrés ici.'; }
    elseif ($a['note'] === null) { $avis = 'Ta fiche n’a pas encore de note Google.'; }
    else {
        $avis = 'Ta note : ' . $virgule((float) $a['note']) . ' sur ' . $a['n'] . ' avis, la cible du réseau est ' . $virgule((float) $a['cible']) . '.'
            . ($a['aRepondre'] > 0 ? ' ' . $a['aRepondre'] . ' avis attend' . ($a['aRepondre'] > 1 ? 'ent' : '') . ' ta réponse.' : '');
    }
    $gestes = count($faits['actions'] ?? []);
    $phrase = $f === null && $c === null ? $raison
        : 'Voici ton audit Google : ' . ($gestes === 0 ? 'rien d’urgent.' : $lettres($gestes) . ' geste' . ($gestes > 1 ? 's' : '') . ' à faire.');
    return ['phrase' => $phrase, 'fiche' => $fiche, 'classement' => $classement, 'avis' => $avis];
}
