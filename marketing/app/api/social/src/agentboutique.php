<?php
declare(strict_types=1);

/**
 * Le community manager du dashboard magasin (cockpit, consultant_BO `panel/`) — 09/12/2026, maquette
 * `panel/docs/maquettes/assistant-cm-posts` validée par Sam : « l'agent doit être capable de créer des posts en nombre, de
 * les poster », « bloqué sur le shop en question et les directives de la marque ».
 *
 * Dans l'Assistant IA du dashboard, le community manager propose un lot de posts et le franchisé les programme d'un clic,
 * sans quitter sa page. Le cockpit ne lit ni n'écrit les tables du module : il passe par ces trois routes, de serveur à
 * serveur (jeton de service de l'ERP, `X-Service-Token`), pour la boutique de SA session, qu'il a vérifiée :
 *
 *   GET  /integration/franchise/calendrier?shop=   les trois semaines, les places de chaque semaine, les règles du réseau
 *   POST /integration/franchise/propositions       un post par jour, proposé par Troop, relu, et dessiné ICI
 *   POST /integration/franchise/posts              le lot programmé, post par post, par la route des franchisés
 *   POST /integration/franchise/affiches           une affiche de Troop déclinée en post 4:5, programmée par « Avec Trooper »
 *
 * Plus strict que l'espace boutique :
 *  - le texte est celui du modèle (jamais « Avec Trooper », ni un modèle à photo déposée : `sfCmModeles`) ;
 *  - le visuel est dessiné par le serveur (`src/visuel.php`) à partir du modèle et du catalogue : rien ne vient de
 *    l'écran qu'une proposition (jour, heure, modèle, produit, remise, offre, période, phrase), relue ici
 *    (`sfCmNormaliser`) avant d'être programmée ;
 *  - chaque post passe par `sfPostCreer` : délai, horizon, jours, heures, quota de la semaine, bornes de la remise,
 *    validation du réseau si elle est exigée. Il compte au quota comme un post fait dans l'espace boutique.
 * Un post refusé par une règle est dit pour lui seul ; les autres partent. Rejoué, un lot ne crée rien en double.
 */

const SF_AB_APERCU = 540;   // la largeur de l'aperçu rendu au cockpit (le post, lui, garde le visuel entier)

function sfAbRoute(string $method, string $path): ?array
{
    if (!preg_match('#^/integration/franchise/(calendrier|propositions|posts|affiches)$#', $path, $m)) { return null; }
    socInstall();
    sfJetonServiceExige();
    $lecture = $m[1] === 'calendrier';
    if ($method !== ($lecture ? 'GET' : 'POST')) { throw new HttpError(405, 'méthode : ' . ($lecture ? 'GET' : 'POST')); }
    $b = $lecture ? [] : body();
    $shop = sfAbBoutique($lecture ? ($_GET['shop'] ?? '') : ($b['shop'] ?? ''));
    return [200, match ($m[1]) {
        'calendrier' => sfAbCalendrier($shop),
        'propositions' => sfAbProposer($shop, $b),
        'posts' => sfAbProgrammer($shop, $b),
        'affiches' => sfAbAffiche($shop, $b),
    }];
}

/** La boutique demandée par le cockpit : une boutique du réseau, l'espace franchisé ouvert. */
function sfAbBoutique(mixed $v): string
{
    $shop = is_string($v) || is_int($v) ? trim((string) $v) : '';
    if ($shop === '' || !in_array($shop, array_map('strval', array_column(socReseau(), 'id')), true)) { throw new HttpError(404, 'Boutique inconnue du réseau.'); }
    if (!sfRegles()['actif']) { throw new HttpError(403, 'L’espace franchisé est fermé par le franchiseur.'); }
    return $shop;
}

/** Où en est la semaine de chaque lundi donné : les posts de la boutique qui comptent au quota. */
function sfAbSemaines(string $shop, array $lundis): array
{
    $q = (int) sfRegles()['quotaSemaine'];
    $lundis = array_values(array_unique($lundis));
    sort($lundis);
    return array_map(static fn ($l) => ['lundi' => $l, 'utilises' => sfQuotaUtilise($shop, $l), 'quota' => $q], $lundis);
}

/** Le calendrier des trois semaines et les règles du réseau, telles que l'agent les dit (il ne les règle pas). */
function sfAbCalendrier(string $shop): array
{
    $r = sfRegles();
    return [
        'calendrier' => sfCmCalendrier($shop),
        'postsMax' => SF_CM_POSTS_MAX,
        'semaine' => ['quota' => (int) $r['quotaSemaine'], 'programmes' => sfQuotaUtilise($shop, date('Y-m-d'))],
        'regles' => ['quotaSemaine' => (int) $r['quotaSemaine'], 'heureMin' => (string) $r['heureMin'], 'heureMax' => (string) $r['heureMax'], 'delaiMinHeures' => (int) $r['delaiMinHeures'],
            'horizonJours' => (int) $r['horizonJours'], 'jours' => array_values(array_map('intval', (array) $r['jours'])), 'remiseMax' => (int) $r['remiseMax'],
            'promoDureeMax' => (int) $r['promoDureeMax'], 'validation' => (string) $r['validation']],
        'modeles' => array_map(static fn ($m) => ['id' => (string) $m['id'], 'nom' => (string) ($m['name'] ?? ''), 'type' => (string) ($m['type'] ?? ''),
            'promo' => ['kind' => (string) ($m['promo']['kind'] ?? 'aucune'), 'min' => (int) ($m['promo']['min'] ?? 5), 'max' => min((int) ($m['promo']['max'] ?? 30), (int) $r['remiseMax'])]], sfCmModeles()),
        // « En faire un post » sous une affiche de Troop (10/12/2026) : ouvert tant que le réseau ouvre « Avec Trooper ».
        'affiches' => sfAbAffichesEtat($shop),
    ];
}

/** Les canaux d'un modèle pour la boutique : ceux que le modèle et le réseau ouvrent. */
function sfAbCanaux(array $tpl): array
{
    $r = sfRegles();
    return ['fb' => !empty($tpl['fb']) && !empty($r['fb']), 'ig' => !empty($tpl['ig']) && !empty($r['ig']) && !socIgUnique()];
}

/** Les modèles que l'agent peut prendre, par leur id. */
function sfAbModeles(): array
{
    $t = [];
    foreach (sfCmModeles() as $m) { $t[(string) $m['id']] = $m; }
    return $t;
}

/**
 * Le visuel d'une proposition relue, dessiné par le serveur au style du modèle : la photo du produit sur le webshop,
 * sinon l'illustration du catalogue, sinon le modèle sans photo. Un modèle à visuel fixe rend l'adresse de son visuel.
 */
function sfAbVisuel(string $shop, array $tpl, array $n): string
{
    if ((($tpl['visual']['style'] ?? '') === 'fixe')) {
        foreach ((array) ($tpl['visual']['media'] ?? []) as $m) {
            $src = (string) ($m['src'] ?? '');
            if ($src !== '' && !str_starts_with($src, 'data:') && ($m['kind'] ?? 'img') !== 'video') { return $src; }
        }
        return (string) ($tpl['visual']['src'] ?? '');
    }
    $s = socShop($shop) ?? throw new HttpError(404, 'boutique inconnue');
    $L = (string) ((array) (($s['langs'] ?? null) ?: ['fr']))[0] === 'nl' ? 'nl' : 'fr';
    $prod = null;
    if (($n['produit'] ?? null) !== null) { foreach (sfCatalogue($shop) as $p) { if ((string) $p['id'] === (string) $n['produit']) { $prod = $p; } } }
    $photo = null;
    if ($prod !== null) {
        foreach ([[(string) ($prod['photo'] ?? ''), false], [(string) ($prod['img'] ?? ''), true]] as [$src, $cut]) {
            if ($src === '') { continue; }
            try { $photo = ['src' => $src, 'cut' => $cut, 'img' => socVisImage($src)]; break; }
            catch (Throwable $e) { /* la photo ne se lit pas : la suivante, sinon le modèle sans photo */ }
        }
    }
    $champs = ['product' => $prod ? ['name' => $prod['name'], 'nameNl' => $prod['nameNl'] ?? '', 'price' => $prod['price']] : null,
        'discount' => $n['remise'] ?? null, 'offer' => $n['offre'] ?? null,
        'promoPrice' => ($n['prixPromo'] ?? null) !== null ? number_format((float) $n['prixPromo'], 2, ',', '') : null,
        'from' => $n['du'] ?? null, 'to' => $n['au'] ?? null, 'free' => (string) ($n['phrase'] ?? '')];
    $v = socVisReglages($tpl, $champs, $L, $photo ? ['src' => $photo['src'], 'cut' => $photo['cut']] : null);
    $v['title'] = socFill((string) $v['title'], $s, null, $L);
    return socVisModele($v, $photo['img'] ?? null);
}

/**
 * L'aperçu d'un visuel `data:` : réduit (le cockpit en montre jusqu'à neuf d'un coup) ; tel quel sans GD. Le visuel fixe
 * d'un modèle est rangé en chemin du module (`uploads/…`, `img/…`), qu'un autre serveur ne sait pas ouvrir : il est lu
 * ici et rendu en `data:` lui aussi ; une adresse https passe telle quelle.
 */
function sfAbApercu(string $visuel): string
{
    if ($visuel !== '' && !str_starts_with($visuel, 'data:') && !preg_match('#^https?://#', $visuel)
        && preg_match('/\.(jpe?g|png|webp)$/i', $visuel, $x) && ($b64 = socImageBytes($visuel)) !== null) {
        $visuel = 'data:image/' . (in_array(strtolower($x[1]), ['jpg', 'jpeg'], true) ? 'jpeg' : strtolower($x[1])) . ';base64,' . $b64;
    }
    if (!preg_match('#^data:image/(jpeg|png|webp);base64,#', $visuel, $m) || !function_exists('imagecreatefromstring')) { return $visuel; }
    $gd = @imagecreatefromstring((string) base64_decode(substr($visuel, strlen($m[0])), true));
    if ($gd === false) { return $visuel; }
    $w = imagesx($gd); $h = imagesy($gd);
    if ($w <= SF_AB_APERCU) { imagedestroy($gd); return $visuel; }
    $petit = imagescale($gd, SF_AB_APERCU, (int) round($h * SF_AB_APERCU / $w), IMG_BICUBIC);
    imagedestroy($gd);
    if ($petit === false) { return $visuel; }
    ob_start(); imagejpeg($petit, null, 82); $jpg = (string) ob_get_clean();
    imagedestroy($petit);
    return $jpg !== '' ? 'data:image/jpeg;base64,' . base64_encode($jpg) : $visuel;
}

/**
 * Les propositions du community manager de Troop (`sfCmProposer` : la demande, puis chaque proposition relue contre les
 * règles du réseau et de son modèle), chacune avec ses canaux et son aperçu dessiné ici. Un aperçu qui ne se dessine pas
 * est dit (`image` null) : le post sera redessiné à la programmation, et refusé là s'il ne se dessine toujours pas.
 */
function sfAbProposer(string $shop, array $b): array
{
    $out = sfCmProposer($shop, $b);
    $tpls = sfAbModeles();
    foreach ($out['propositions'] as &$p) {
        $tpl = $tpls[(string) $p['modele']] ?? null;
        $p['canaux'] = $tpl ? sfAbCanaux($tpl) : ['fb' => false, 'ig' => false];
        $p['image'] = null;
        if ($tpl !== null && $p['erreurs'] === []) {
            try { $p['image'] = sfAbApercu(sfAbVisuel($shop, $tpl, $p)) ?: null; }
            catch (Throwable $e) { error_log('agentboutique : aperçu du ' . $p['jour'] . ' — ' . $e->getMessage()); }
        }
    }
    unset($p);
    return $out + ['semaines' => sfAbSemaines($shop, array_merge([sfLundi(date('Y-m-d'))], array_map(static fn ($p) => sfLundi((string) $p['jour']), $out['propositions'])))];
}

/**
 * Un post de la boutique déjà programmé pour cette proposition (même jour, même modèle, même produit) : un lot rejoué.
 * L'heure n'entre pas dans la clé : la relecture peut la décaler entre deux envois (un post entré dans le délai
 * minimal), et le même post, le même jour, serait alors créé deux fois.
 */
function sfAbDeja(string $shop, array $n): ?array
{
    foreach (socItems('posts') as $p) {
        if (($p['origin'] ?? '') !== 'franchise' || !empty($p['refus']) || ($p['status'] ?? '') === 'Brouillon') { continue; }
        if (!in_array($shop, array_map('strval', (array) ($p['shops'] ?? [])), true)) { continue; }
        if ((string) ($p['date'] ?? '') === $n['jour'] && (string) ($p['template'] ?? '') === $n['modele']
            && (string) ($p['product'] ?? '') === (string) ($n['produit'] ?? '')) { return $p; }
    }
    return null;
}

/**
 * Le lot programmé : chaque proposition relue (rien n'est pris tel quel de l'écran), son visuel redessiné ici, puis le
 * post créé par la route des franchisés (`sfPostCreer` : toutes les règles du réseau, le quota de la semaine). Un refus
 * est dit pour ce post, les autres partent.
 */
function sfAbProgrammer(string $shop, array $b): array
{
    $liste = array_values(array_filter((array) ($b['propositions'] ?? []), 'is_array'));
    if (!$liste) { throw new HttpError(422, 'Aucun post à programmer.'); }
    if (count($liste) > SF_CM_POSTS_MAX) { throw new HttpError(422, SF_CM_POSTS_MAX . ' posts au plus.'); }
    $jours = array_map(static fn ($p) => (string) ($p['jour'] ?? ''), $liste);
    foreach ($jours as $j) { if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $j) || date('Y-m-d', (int) strtotime($j)) !== $j) { throw new HttpError(422, 'Jour invalide (AAAA-MM-JJ).'); } }
    if (count(array_unique($jours)) !== count($jours)) { throw new HttpError(422, 'Un post par jour : deux propositions portent le même jour.'); }
    $tpls = sfAbModeles();
    $relues = [];
    foreach (sfCmNormaliser($shop, array_map('sfCmVersTroop', $liste), $jours) as $n) { $relues[$n['jour']] = $n; }
    $res = [];
    $faits = 0;
    foreach ($jours as $j) {
        $n = $relues[$j] ?? null;
        $ligne = ['jour' => $j, 'ok' => false, 'deja' => false, 'id' => null, 'statut' => null, 'heure' => $n['heure'] ?? null, 'titre' => $n['titre'] ?? null, 'erreur' => null];
        if ($n === null) { $res[] = ['erreur' => 'Ce modèle n’est pas (ou plus) ouvert par le réseau.'] + $ligne; continue; }
        if ($n['erreurs'] !== []) { $res[] = ['erreur' => implode(' ', $n['erreurs'])] + $ligne; continue; }
        if (($deja = sfAbDeja($shop, $n)) !== null) {
            $res[] = ['ok' => true, 'deja' => true, 'id' => (string) $deja['id'], 'statut' => (string) ($deja['status'] ?? ''), 'titre' => (string) ($deja['title'] ?? $n['titre'])] + $ligne;
            continue;
        }
        try {
            $tpl = $tpls[$n['modele']];
            $c = sfAbCanaux($tpl);
            $corps = array_filter(['template' => $n['modele'], 'product' => $n['produit'], 'discount' => $n['remise'], 'offer' => $n['offre'], 'promoPrice' => $n['prixPromo'],
                'from' => $n['du'], 'to' => $n['au'], 'free' => $n['phrase']], static fn ($v) => $v !== null)
                + ['fb' => $c['fb'], 'ig' => $c['ig'], 'date' => $n['jour'], 'time' => $n['heure']];
            if ((($tpl['visual']['style'] ?? '') !== 'fixe')) { $corps['visual'] = sfAbVisuel($shop, $tpl, $n); }
            $p = sfPostCreer($shop, $corps, ['via' => 'assistant']);
            $faits++;
            $res[] = ['ok' => true, 'id' => (string) $p['id'], 'statut' => (string) $p['status'], 'heure' => (string) $p['time'], 'titre' => (string) $p['title']] + $ligne;
        } catch (HttpError $e) {
            $res[] = ['erreur' => $e->getMessage()] + $ligne;
        } catch (Throwable $e) {
            error_log('agentboutique : post du ' . $j . ' — ' . $e->getMessage());
            $res[] = ['erreur' => 'Le post n’a pas pu être préparé : réessayez.'] + $ligne;
        }
    }
    return ['resultats' => $res, 'programmes' => $faits,
        'semaines' => sfAbSemaines($shop, array_merge([sfLundi(date('Y-m-d'))], array_map('sfLundi', $jours)))];
}


/* --- « En faire un post » : une affiche de Troop, déclinée au format des réseaux (10/12/2026) ------------------------
 *
 * Sam, devant la maquette consultant_BO panel/docs/maquettes/cm-visuels-reseaux (question 3) : « Oui code comme dessiné ».
 * Sous une affiche composée par Troop dans l'Assistant IA du dashboard, le franchisé en fait un post : Troop décline
 * l'affiche en 1080 × 1350 (vérifiée au design system chez Troop) et écrit trois textes ; le franchisé en choisit un et
 * un jour ; le cockpit remet ici le visuel (pris chez Troop, de serveur à serveur : jamais du navigateur) et le texte.
 * Le post part par le modèle « Avec Trooper » (`fp-trooper`) et `sfPostCreer` : quota, délai, horizon, jours, heures,
 * validation du réseau, pas de lien libre. Le réseau ferme « Avec Trooper » : la route répond 403 et l'écran n'offre plus
 * le bouton (`affiches.ouvert` du calendrier). Rejouée (même affiche), elle ne crée rien de plus.
 */

const SF_AB_AFFICHE_DIM = [1080, 1350];

/** Ce que l'écran doit savoir pour offrir « En faire un post » : ouvert ou non, les langues de la Page, les canaux. */
function sfAbAffichesEtat(string $shop): array
{
    $tpl = socTrModele();
    $c = $tpl ? sfAbCanaux($tpl) : ['fb' => false, 'ig' => false];
    $langs = array_values(array_intersect((array) (socShop($shop)['langs'] ?? ['fr']), ['fr', 'nl'])) ?: ['fr'];
    return ['ouvert' => $tpl !== null && ($c['fb'] || $c['ig']), 'langues' => $langs, 'canaux' => $c, 'heure' => '11:00'];
}

/** Un post de la boutique déjà programmé pour cette affiche (sa clé, gardée dans `trooper.proposition`). */
function sfAbAfficheDeja(string $shop, string $cle): ?array
{
    foreach (socItems('posts') as $p) {
        if (($p['origin'] ?? '') !== 'franchise' || !empty($p['refus']) || ($p['status'] ?? '') === 'Brouillon') { continue; }
        if (!in_array($shop, array_map('strval', (array) ($p['shops'] ?? [])), true)) { continue; }
        if ((string) ($p['trooper']['proposition'] ?? '') === $cle) { return $p; }
    }
    return null;
}

/**
 * Programme le post d'une affiche : {shop, cle « affiche:<n° chez Troop> », jour, visuel (data: PNG ou JPEG, 1080 × 1350),
 * texte {fr, nl}, titre}. Rend {ok, deja, id, statut, jour, heure, titre, canaux, semaine}.
 */
function sfAbAffiche(string $shop, array $b): array
{
    $etat = sfAbAffichesEtat($shop);
    if (!$etat['ouvert']) { throw new HttpError(403, '« Avec Trooper » est fermé par le réseau : une affiche ne part pas en post.'); }
    $cle = (string) ($b['cle'] ?? '');
    if (!preg_match('/^affiche:\d{1,12}$/', $cle)) { throw new HttpError(422, 'cle : affiche:<n°>.'); }
    $jour = (string) ($b['jour'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $jour) || date('Y-m-d', (int) strtotime($jour)) !== $jour) { throw new HttpError(422, 'Jour invalide (AAAA-MM-JJ).'); }
    $semaine = static fn (): array => sfAbSemaines($shop, [sfLundi($jour)])[0];
    if (($deja = sfAbAfficheDeja($shop, $cle)) !== null) {
        return ['ok' => true, 'deja' => true, 'id' => (string) $deja['id'], 'statut' => (string) ($deja['status'] ?? ''), 'jour' => (string) ($deja['date'] ?? ''),
            'heure' => (string) ($deja['time'] ?? ''), 'titre' => (string) ($deja['title'] ?? ''), 'canaux' => ['fb' => !empty($deja['fb']), 'ig' => !empty($deja['ig'])],
            'semaine' => sfAbSemaines($shop, [sfLundi((string) ($deja['date'] ?? $jour))])[0]];
    }
    $v = (string) ($b['visuel'] ?? '');
    $octets = preg_match('#^data:image/(png|jpeg);base64,#', $v, $m) && strlen($v) <= 6_000_000 ? base64_decode(substr($v, strlen($m[0])), true) : false;
    $dim = $octets !== false && $octets !== '' ? @getimagesizefromstring($octets) : false;
    if (!$dim || [(int) $dim[0], (int) $dim[1]] !== SF_AB_AFFICHE_DIM || !in_array($dim[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
        throw new HttpError(422, 'Le visuel doit être une image PNG ou JPEG de 1080 × 1350.');
    }
    $t = is_array($b['texte'] ?? null) ? $b['texte'] : [];
    $p = sfPostCreer($shop, [
        'template' => 'fp-trooper', 'fb' => $etat['canaux']['fb'], 'ig' => $etat['canaux']['ig'], 'date' => $jour, 'time' => sfCmHeure($jour, ''),
        'visual' => $v, 'texte' => (string) ($t['fr'] ?? ''), 'texteNl' => (string) ($t['nl'] ?? ''), 'titre' => (string) ($b['titre'] ?? ''),
        'postType' => 'Produit', 'link' => 'webshop', 'trooper' => ['proposition' => $cle, 'type' => 'affiche', 'gabarit' => 'affiche-4x5'],
    ], ['via' => 'assistant']);
    return ['ok' => true, 'deja' => false, 'id' => (string) $p['id'], 'statut' => (string) $p['status'], 'jour' => $jour, 'heure' => (string) $p['time'],
        'titre' => (string) $p['title'], 'canaux' => $etat['canaux'], 'semaine' => $semaine()];
}
