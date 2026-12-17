<?php
declare(strict_types=1);

/*
 * Le message d'un magasin, écrit par Trooper dans le cadre (16/12/2026).
 *
 * Sam : « en général je dois pouvoir donner au community manager (le franchisé) le message à faire passer, et le community
 * manager doit vérifier si c'est dans le cadre », « il faut permettre à Trooper d'écrire le message que le franchisé veut
 * donner », puis « pas d'arbitrage, faire seulement tourner le moteur IA pour voir si le ton et le message vont contre le
 * branding et la charte de communication du réseau » ; maquette consultant_BO panel/docs/maquettes/cm-message-cadre,
 * « Valider et coder ».
 *
 *   POST /integration/franchise/annonces {shop, etape, …}
 *
 *   etape « cadre » {message} : ce que Trooper peut dire pour ce magasin, lu ici et nulle part ailleurs — les promotions du
 *     réseau valables chez lui aujourd'hui ou dans 14 jours (TF Buddy, leurs dates, leurs créneaux, leur mention), les
 *     produits (ceux des promotions, de la gamme en cours, des campagnes, et du webshop dont le nom est dans le message, au
 *     prix de la boutique), les campagnes du réseau, la fiche du magasin (adresse, heures), ses langues.
 *   etape « apercu » {produit, promotion, titre?, bandeau?} : le visuel du post, dessiné ici (le dessin de Trooper, 4:5),
 *     réduit. Avec `titre` (la phrase que Trooper a écrite pour l'image, 16/12/2026) : la phrase et le bandeau sont relus
 *     (sfAnVisuelTexte) et dessinés dans les trois mises en page de SF_AN_MISES, rendues dans `images` (`image` : la Vitrine).
 *   etape « programmer » {cle « annonce:<n°> », jour, produit, promotion, titre, bandeau?, mise?, texte {fr, nl}, charte {statut, version}} :
 *     avec `mise` (une de SF_AN_MISES), la phrase et le bandeau sont dessinés dans cette mise en page ; sans elle (un cockpit
 *     d'avant), le visuel d'avant.
 *     le post, au modèle de Trooper (« Avec Trooper »), par la route des franchisés (sfPostCreer : quota, heures, validation
 *     du réseau). Le verdict de la charte du réseau est gardé, pour information (17/12/2026 : il ne refuse plus rien). Les textes sont RELUS ici : ni lien, ni @, ni #, et
 *     chaque montant (€, %) doit être dans les faits relus à l'instant ; la promotion doit valoir ce jour-là. Le visuel est
 *     redessiné ici (rien du cockpit n'entre dans l'image). Une clé, un post (`trooper.proposition`).
 *
 * Le cockpit (panel/src/assistant_annonce.php) appelle ces trois étapes, de serveur à serveur, au jeton de service ; il
 * appelle Trooper (op annonce) entre « cadre » et « apercu », et la charte du réseau (Brand Guard) avant « programmer ».
 */

const SF_AN_PRODUITS_MAX = 60;   // produits donnés à Trooper au plus
const SF_AN_MESSAGE_MAX = 800;   // le message du gérant
const SF_AN_TEXTE_MAX = 700;     // un texte du post
const SF_AN_TITRE_MAX = 60;
const SF_AN_BANDEAU_MAX = 40;
// Les mises en page d'un message (16/12/2026, maquette consultant_BO panel/docs/maquettes/cm-message-visuel) : la même
// phrase, trois dessins, la Vitrine d'abord.
const SF_AN_MISES = ['vitrine', 'mot', 'rdv'];

function sfAnnonce(string $shop, array $b): array
{
    return match ((string) ($b['etape'] ?? '')) {
        'cadre' => sfAnCadre($shop, (string) ($b['message'] ?? '')),
        'apercu' => sfAnApercu($shop, $b),
        'programmer' => sfAnProgrammer($shop, $b),
        default => throw new HttpError(422, 'etape : cadre, apercu ou programmer.'),
    };
}

/** Les mots d'un texte qui comptent pour reconnaître un produit (4 lettres et plus, sans accents). */
function sfAnMots(string $t): array
{
    $t = mb_strtolower(strtr($t, ['’' => "'"]));
    $t = (string) (iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: $t);
    preg_match_all('/[a-z]{4,}/', $t, $m);
    return array_values(array_unique(array_map(static fn ($w) => rtrim($w, 's'), $m[0])));
}

/**
 * Le cadre du magasin : {langues, magasin {nom, adresse, heures}, promotions [{id, nom, libelle, quand, mention, produits}],
 * produits [{id, nom, prix}], campagnes [{nom, quand, dire, eviter, enCours, promotions [{nom, detail}]}] (dire / eviter : le message de la campagne
 * pour le community manager ; promotions : celles de TF Buddy reliées à la campagne, nom et résumé), ouvert, canaux, lu {promotions, campagnes}}.
 */
function sfAnCadre(string $shop, string $message): array
{
    $message = mb_substr(trim($message), 0, SF_AN_MESSAGE_MAX);
    $s = socShop($shop) ?? throw new HttpError(404, 'boutique inconnue');
    $etat = sfAbAffichesEtat($shop);
    $cat = sfCatalogue($shop);
    $auj = date('Y-m-d');
    $produits = []; $lu = ['promotions' => true, 'campagnes' => true];
    $prendre = static function (array $p) use (&$produits): void {
        $id = (string) $p['id'];
        if (!isset($produits[$id]) && count($produits) < SF_AN_PRODUITS_MAX) { $produits[$id] = ['id' => $id, 'nom' => (string) ($p['nom'] ?? $p['name'] ?? ''), 'prix' => (string) ($p['prix'] ?? $p['price'] ?? '')]; }
    };
    $promotions = [];
    try {
        [$ps] = socTrPromotionsBoutique($shop, $cat, $auj, (string) $s['name']);
        foreach ($ps as $x) {
            $o = (array) $x['offre'];
            $quand = (!empty($o['du']) && $o['du'] > $auj ? 'à partir du ' . sfDate((string) $o['du']) : (!empty($o['au']) ? 'jusqu’au ' . sfDate((string) $o['au']) : 'en ce moment'))
                . (!empty($o['du']) && !empty($o['au']) ? ' (du ' . sfDate((string) $o['du']) . ' au ' . sfDate((string) $o['au']) . ')' : '')
                . ' · ' . socPromoCreneauTexte($o, 'fr');
            $promotions[] = ['id' => (string) $o['id'], 'nom' => (string) $o['nom'], 'libelle' => trim((string) $o['libelle']), 'quand' => $quand,
                'mention' => (string) ($o['mention'] ?? ''), 'produits' => array_map(static fn ($p) => (string) $p['id'], (array) $x['produits'])];
            foreach ((array) $x['produits'] as $p) { $prendre($p); }
        }
    } catch (Throwable $e) { error_log('agentannonce : promotions — ' . $e->getMessage()); $lu['promotions'] = false; }
    $campagnes = [];
    foreach (['socTrGammes', 'socTrOperations'] as $f) {
        try {
            [$l] = $f($shop, $cat, $auj, 12);
            foreach ($l as $x) {
                if ($f === 'socTrOperations') {
                    // Le message de la campagne pour le community manager (Marketing, migration 065) : le cadre du post.
                    $campagnes[] = ['nom' => (string) $x['titre'], 'quand' => trim(preg_replace('/^Opération du réseau /u', '', (string) $x['pourquoi'])),
                        'dire' => (string) ($x['dire'] ?? ''), 'eviter' => (string) ($x['eviter'] ?? ''), 'enCours' => !empty($x['enCours']),
                        // Les promotions de TF Buddy reliées à la campagne (Marketing, migration 066) : Troop les cite telles quelles.
                        'promotions' => array_values(array_map(static fn ($p) => ['nom' => (string) ($p['nom'] ?? ''), 'detail' => (string) ($p['detail'] ?? '')],
                            array_filter((array) ($x['promotions'] ?? []), static fn ($p) => is_array($p) && (string) ($p['nom'] ?? '') !== '')))];
                }
                foreach ((array) $x['produits'] as $p) { $prendre($p); }
            }
        } catch (Throwable $e) { error_log('agentannonce : ' . $f . ' — ' . $e->getMessage()); if ($f === 'socTrOperations') { $lu['campagnes'] = false; } }
    }
    // Les produits du catalogue dont le nom est dans le message (« galette » → les galettes de la boutique).
    $mots = sfAnMots($message);
    if ($mots) {
        foreach ($cat as $p) {
            if (array_intersect(sfAnMots((string) $p['name']), $mots)) { $prendre(socTrProduit($p)); }
        }
    }
    return ['langues' => $etat['langues'], 'ouvert' => $etat['ouvert'], 'canaux' => $etat['canaux'],
        'magasin' => ['nom' => (string) $s['name'], 'adresse' => trim((string) ($s['address'] ?? '')), 'heures' => trim((string) ($s['hours'] ?? ''))],
        'promotions' => $promotions, 'produits' => array_values($produits), 'campagnes' => $campagnes, 'lu' => $lu];
}

/** Le produit et la promotion d'une annonce, relus : [produit du catalogue ou null, promotion de TF Buddy ou null]. */
function sfAnRelire(string $shop, array $b): array
{
    $pid = trim((string) ($b['produit'] ?? ''));
    $prod = null;
    if ($pid !== '') {
        foreach (sfCatalogue($shop) as $p) { if ((string) $p['id'] === $pid) { $prod = $p; break; } }
        if ($prod === null) { throw new HttpError(422, 'Ce produit n’est plus en vente chez vous.'); }
    }
    $oid = (int) ($b['promotion'] ?? 0);
    $promo = null;
    if ($oid > 0) {
        if ($prod === null) { throw new HttpError(422, 'Une promotion se montre sur un de ses produits.'); }
        $liste = sfAbPromos($shop, $pid) ?? throw new HttpError(503, 'Les promotions du réseau ne se lisent pas pour l’instant : réessayez.');
        foreach ($liste as $x) { if ((int) $x['id'] === $oid) { $promo = $x; break; } }
        if ($promo === null) { throw new HttpError(422, 'Cette promotion ne vaut plus pour ce produit chez vous.'); }
    }
    return [$prod, $promo];
}

/**
 * La proposition dessinée d'une annonce (le dessin des posts prêts : un modèle du réseau, la mise en page et son fond
 * conseillé, la Vitrine sur le Crème par défaut). `$annonce` : {titre, bandeau} relus, la phrase de l'image.
 */
function sfAnProposition(string $shop, ?array $prod, ?array $promo, string $jour, string $mise = 'vitrine', ?array $annonce = null): array
{
    if ($prod === null) { throw new HttpError(422, 'Le post d’une annonce montre un produit : sans produit, il n’y a pas de visuel.'); }
    $m = sfAbModeleSans() ?? throw new HttpError(422, 'Le réseau n’ouvre aucun modèle de post sur un produit.');
    $n = sfAbPrete($shop, ['modele' => (string) $m['id'], 'produit' => (string) $prod['id'], 'promotion' => $promo !== null ? (int) $promo['id'] : null,
        'fond' => socVaMiseFond($mise), 'mise' => $mise], $jour, sfAbModeles(), [], $annonce) ?? throw new HttpError(422, 'Ce modèle n’est pas (ou plus) ouvert par le réseau.');
    return $n;
}

/**
 * La phrase de l'image et son bandeau, relus (16/12/2026) : du texte, les espaces réduits, 60 et 40 caractères au plus,
 * ni prix (€, %), ni lien, ni compte (@), ni hashtag (#) — le prix est dit par la pastille. Rend [titre, bandeau].
 */
function sfAnVisuelTexte(mixed $titre, mixed $bandeau): array
{
    $net = static fn (mixed $v): string => trim((string) preg_replace('/\s+/u', ' ', is_string($v) ? $v : ''));
    [$t, $b] = [$net($titre), $net($bandeau)];
    if (mb_strlen($t) > SF_AN_TITRE_MAX) { throw new HttpError(422, 'La phrase de l’image fait plus de ' . SF_AN_TITRE_MAX . ' caractères.'); }
    if (mb_strlen($b) > SF_AN_BANDEAU_MAX) { throw new HttpError(422, 'Le bandeau de l’image fait plus de ' . SF_AN_BANDEAU_MAX . ' caractères.'); }
    foreach ([$t, $b] as $x) {
        if (preg_match('/€|%|\beuros?\b/iu', $x)) { throw new HttpError(422, 'La phrase de l’image ne dit pas de prix : la pastille le dit.'); }
        if (preg_match('#https?://|www\.|@\w|\#\w#iu', $x)) { throw new HttpError(422, 'La phrase de l’image : pas de lien, de compte (@) ni de hashtag.'); }
    }
    return [$t, $b];
}

/** La mise en page demandée : une de SF_AN_MISES (la Vitrine sans rien), sinon 422. */
function sfAnMise(mixed $mise): string
{
    if ($mise === null || $mise === '') { return 'vitrine'; }
    if (!is_string($mise) || !in_array($mise, SF_AN_MISES, true)) { throw new HttpError(422, 'mise : vitrine, mot ou rdv.'); }
    return $mise;
}

function sfAnApercu(string $shop, array $b): array
{
    [$prod, $promo] = sfAnRelire($shop, $b);
    $jour = (string) ($b['jour'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $jour)) { $jour = sfAbJourProvisoire($shop); }
    if ($promo !== null && !empty($promo['du']) && $promo['du'] > $jour) { $jour = (string) $promo['du']; }
    // La phrase de l'image (16/12/2026) : relue, puis dessinée dans les trois mises en page.
    [$titre, $bandeau] = sfAnVisuelTexte($b['titre'] ?? null, $b['bandeau'] ?? null);
    $annonce = $titre !== '' ? ['titre' => $titre, 'bandeau' => $bandeau] : null;
    $n = sfAnProposition($shop, $prod, $promo, $jour, 'vitrine', $annonce);
    $r = ['image' => $n['image'], 'erreurs' => $n['erreurs'], 'jour' => $jour, 'canaux' => sfAbAffichesEtat($shop)['canaux']];
    if ($annonce === null || $n['erreurs'] !== [] || !is_string($n['image'])) { return $r; }
    $tpl = sfAbModeles()[$n['modele']];
    $images = ['vitrine' => $n['image']];
    foreach (array_slice(SF_AN_MISES, 1) as $mise) {
        try { $images[$mise] = sfAbApercu(sfAbVisuel($shop, $tpl, ['mise' => $mise, 'fond' => socVaMiseFond($mise)] + $n)); }
        catch (Throwable $e) { error_log('agentannonce : aperçu ' . $mise . ' — ' . $e->getMessage()); }
    }
    $images = array_filter($images, static fn ($x) => is_string($x) && str_starts_with($x, 'data:image/'));
    return $r + ['images' => $images, 'mises' => array_keys($images)];
}

/** Les nombres d'un texte (« 5,00 », « 30 », « 2+1 » → 5, 30, 2, 1), pour comparer un montant aux faits. */
function sfAnNombres(string $t): array
{
    preg_match_all('/\d+(?:[.,]\d+)?/', $t, $m);
    return array_values(array_unique(array_map(static fn ($x) => rtrim(rtrim(str_replace(',', '.', $x), '0'), '.') ?: '0', $m[0])));
}

/**
 * Un texte de post relu contre les faits : rend la raison du refus, ou null. Ni lien, ni @, ni #, 700 caractères ; chaque
 * montant en € ou en % doit être un nombre des faits (promotion, prix du produit).
 */
function sfAnTexteRefus(string $t, array $permis): ?string
{
    if (mb_strlen($t) > SF_AN_TEXTE_MAX) { return 'un texte fait plus de ' . SF_AN_TEXTE_MAX . ' caractères'; }
    if (preg_match('#https?://|www\.|@\w|\#\w#iu', $t)) { return 'pas de lien, de compte (@) ni de hashtag'; }
    preg_match_all('/(\d+(?:[.,]\d+)?)\s*(?:€|%|eur\b|euros?\b)|[−-]\s*(\d+(?:[.,]\d+)?)\s*%/iu', $t, $m, PREG_SET_ORDER);
    foreach ($m as $x) {
        $v = $x[1] !== '' ? $x[1] : ($x[2] ?? '');
        $v = rtrim(rtrim(str_replace(',', '.', $v), '0'), '.') ?: '0';
        if (!in_array($v, $permis, true)) { return 'le montant « ' . trim($x[0]) . ' » n’est ni dans la promotion ni dans le prix du produit'; }
    }
    return null;
}

/** Une annonce programmée : son post de la boutique (sa clé dans `trooper.proposition`), ou null. */
/**
 * Le texte « ce qu'il faut dire » des campagnes du réseau où est la boutique (en cours ou qui commencent bientôt), et le
 * résumé des promotions de TF Buddy qui leur sont reliées (leurs montants, dates et heures sont des données du réseau).
 */
function sfAnCampagnesDire(string $shop): string
{
    try {
        [$l] = socTrOperations($shop, sfCatalogue($shop), date('Y-m-d'), 12);
    } catch (Throwable $e) { error_log('agentannonce : campagnes — ' . $e->getMessage()); return ''; }
    $t = [];
    foreach ($l as $x) {
        $t[] = trim((string) ($x['dire'] ?? ''));
        foreach ((array) ($x['promotions'] ?? []) as $p) { if (is_array($p)) { $t[] = trim((string) ($p['detail'] ?? '')); } }
    }
    return implode(' ', array_filter($t, 'strlen'));
}

function sfAnDeja(string $shop, string $cle): ?array
{
    return sfAbAfficheDeja($shop, $cle);
}

function sfAnProgrammer(string $shop, array $b): array
{
    $etat = sfAbAffichesEtat($shop);
    if (!$etat['ouvert']) { throw new HttpError(403, '« Avec Trooper » est fermé par le réseau : le message ne part pas en post.'); }
    $cle = (string) ($b['cle'] ?? '');
    if (!preg_match('/^annonce:\d{1,12}$/', $cle)) { throw new HttpError(422, 'cle : annonce:<n°>.'); }
    $jour = (string) ($b['jour'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $jour) || date('Y-m-d', (int) strtotime($jour)) !== $jour) { throw new HttpError(422, 'Jour invalide (AAAA-MM-JJ).'); }
    if (($deja = sfAnDeja($shop, $cle)) !== null) {
        return ['ok' => true, 'deja' => true, 'id' => (string) $deja['id'], 'statut' => (string) ($deja['status'] ?? ''), 'jour' => (string) ($deja['date'] ?? ''),
            'heure' => (string) ($deja['time'] ?? ''), 'titre' => (string) ($deja['title'] ?? ''), 'canaux' => ['fb' => !empty($deja['fb']), 'ig' => !empty($deja['ig'])],
            'semaine' => sfAbSemaines($shop, [sfLundi((string) ($deja['date'] ?? $jour))])[0]];
    }
    // La charte du réseau (Brand Guard, au cockpit) : POUR INFORMATION depuis le 17/12/2026 (Sam : « la charte réseau doit être
    // information et pas bloquante ») — son verdict est gardé avec le post, il ne refuse rien. Les relectures d'ici restent.
    $charte = is_array($b['charte'] ?? null) ? $b['charte'] : [];
    $charteStatut = in_array($charte['statut'] ?? '', ['conforme', 'a_corriger', 'bloque', 'non_relu'], true) ? (string) $charte['statut'] : '';
    [$prod, $promo] = sfAnRelire($shop, $b);
    // La mise en page choisie et la phrase de l'image (16/12/2026) ; sans `mise`, un cockpit d'avant : le visuel d'avant.
    $avecMise = array_key_exists('mise', $b);
    $mise = sfAnMise($b['mise'] ?? null);
    [$phrase, $bandeau] = sfAnVisuelTexte($b['titre'] ?? null, $b['bandeau'] ?? null);
    $n = sfAnProposition($shop, $prod, $promo, $jour, $mise, $avecMise && $phrase !== '' ? ['titre' => $phrase, 'bandeau' => $bandeau] : null);
    if ($n['erreurs']) { throw new HttpError(422, implode(' ', $n['erreurs'])); }
    // Les montants permis : ceux de la promotion (libellé, forme courte, mention) et le prix du produit.
    // Et ceux du message des campagnes du réseau où est la boutique (« ce qu'il faut dire », relu ici, jamais du corps).
    $permis = sfAnNombres(implode(' ', [(string) ($prod['price'] ?? ''), (string) ($promo['libelle'] ?? ''), (string) ($promo['court'] ?? ''),
        (string) ($promo['mention'] ?? ''), (string) ($promo['libelleNl'] ?? ''), (string) ($promo['courtNl'] ?? ''), (string) ($promo['mentionNl'] ?? ''),
        sfAnCampagnesDire($shop)]));
    $t = is_array($b['texte'] ?? null) ? $b['texte'] : [];
    $fr = trim((string) ($t['fr'] ?? '')); $nl = trim((string) ($t['nl'] ?? ''));
    foreach (array_filter([$fr, $nl], 'strlen') as $x) {
        if (($r = sfAnTexteRefus($x, $permis)) !== null) { throw new HttpError(422, 'Texte refusé : ' . $r . '.'); }
    }
    $titre = mb_substr(trim((string) ($b['titre'] ?? '')), 0, SF_AN_TITRE_MAX);
    $visuel = sfAbVisuel($shop, sfAbModeles()[$n['modele']], $n);
    if (!str_starts_with($visuel, 'data:image/')) { throw new HttpError(502, 'Le visuel n’a pas pu être dessiné.'); }
    $p = sfPostCreer($shop, [
        'template' => 'fp-trooper', 'fb' => $etat['canaux']['fb'], 'ig' => $etat['canaux']['ig'], 'date' => $jour, 'time' => sfCmHeure($jour, ''),
        'visual' => $visuel, 'texte' => $fr, 'texteNl' => $nl, 'titre' => $titre, 'product' => (string) $prod['id'],
        'offre' => $promo !== null ? ['genre' => 'promotion', 'id' => (int) $promo['id']] : null,
        'postType' => 'Produit', 'link' => 'webshop',
        'trooper' => ['proposition' => $cle, 'type' => 'annonce', 'gabarit' => 'annonce', 'charte' => mb_substr((string) ($charte['version'] ?? ''), 0, 40), 'charteStatut' => $charteStatut] + ($avecMise ? ['mise' => $mise] : []),
    ], ['via' => 'assistant']);
    return ['ok' => true, 'deja' => false, 'id' => (string) $p['id'], 'statut' => (string) $p['status'], 'jour' => $jour, 'heure' => (string) $p['time'],
        'titre' => (string) $p['title'], 'canaux' => $etat['canaux'], 'semaine' => sfAbSemaines($shop, [sfLundi($jour)])[0]];
}
