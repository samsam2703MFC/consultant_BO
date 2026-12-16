<?php
declare(strict_types=1);

/**
 * Les photos des posts prises d'abord dans la Médiathèque de TF Buddy (10/12/2026, Sam, pendant le brief des posts :
 * « prendre aussi et surtout les fichiers de la médiathèque (swagger) » ; la même médiathèque que celle où le Marketing a
 * versé la sienne le même jour, `MediaTfbService` : « n'utilise que celle-ci »).
 *
 * Le contrat est celui du tag « Mediateka » du swagger de TF Buddy (écrit dans sa spécification de test,
 * `test.tfbuddy.com/docs/openapi.json`), en LECTURE seulement, avec le compte de Social (`Tfb::get`) :
 *   GET /media-library?product_id=&kind=image   les médias ACTIFS d'un produit (24 par page) : id, mime_type, shop_id,
 *                                               product_id, product_ids, cutout (0|1), usages, valid_until, width, height,
 *                                               archived_at, created_at
 *   GET /media-library/{id}/preview?variant=web  un lien signé 15 min ({data: {url}}) ; l'original si la variante manque
 * Jamais `/admin/media-library` (dépôt, archive, étiquettes) : un post ne range rien dans TF Buddy.
 *
 * Le choix, pour un produit et une boutique (`socMtkChoisir`) : une image active, encore valable, du produit ; celle de
 * la boutique avant celle du réseau ; un usage « social » avant les autres ; détourée (`cutout`) pour un dessin qui pose
 * le produit seul (En vitrine, La sélection, La promotion, Le mot du boulanger), une vraie photo pour « Plein cadre » ; la
 * plus récente à égalité. Rien ne se lit, ou rien ne convient : la photo du webshop, comme avant (`sfAbPhoto`). Une lecture
 * par produit et par appel ; les octets passent par le téléchargement contrôlé des visuels (`socVisTelecharger` : https,
 * adresse publique, taille bornée).
 */

/** Les mises en page qui posent le produit seul, sur le fond : une photo détourée y va mieux (toutes sauf « Plein cadre »). */
const SOC_MTK_DETOURE = ['vitrine', 'prix', 'deux-tons', 'gamme', 'etiquette', 'selection', 'promotion', 'mot', 'rdv'];

/** @var null|callable(int $produit): array — remplacé par la recette (la liste brute de TF Buddy) */
$GLOBALS['SOC_MTK_LISTE'] = $GLOBALS['SOC_MTK_LISTE'] ?? null;

/** Les médias actifs d'un produit, lus une fois par appel ; [] si TF Buddy ne répond pas. */
function socMtkListe(int $produit): array
{
    return socMtkLue($produit) ?? [];
}

/** Les médias actifs d'un produit, lus une fois par appel ; null si TF Buddy ne répond pas (pas lu n'est pas « aucun »). */
function socMtkLue(int $produit): ?array
{
    $memo = &$GLOBALS['SOC_MTK_MEMO'];
    $memo ??= [];
    if ($produit <= 0) { return []; }
    if (array_key_exists($produit, $memo)) { return $memo[$produit]; }
    try {
        $j = is_callable($GLOBALS['SOC_MTK_LISTE']) ? ($GLOBALS['SOC_MTK_LISTE'])($produit) : Tfb::get('/media-library?' . http_build_query(['product_id' => $produit, 'kind' => 'image']));
        $items = is_array($j['data']['items'] ?? null) ? $j['data']['items'] : (is_array($j['items'] ?? null) ? $j['items'] : []);
    } catch (Throwable $e) {
        return $memo[$produit] = null;
    }
    return $memo[$produit] = array_values(array_filter($items, 'is_array'));
}

/**
 * Le meilleur média d'un produit pour une boutique et un dessin, ou null. `$aujourdhui` : Y-m-d (la recette le fixe).
 *
 * @return null|array{id:int, cutout:bool}
 */
function socMtkChoisir(array $items, int $produit, ?int $boutique, string $style, ?string $aujourdhui = null): ?array
{
    $detoure = in_array($style, SOC_MTK_DETOURE, true);
    $meilleur = null; $note = null;
    foreach (socMtkValables($items, $produit, $boutique, $aujourdhui) as $it) {
        $id = (int) $it['id'];
        $sa = is_numeric($it['shop_id'] ?? null) ? (int) $it['shop_id'] : null;
        $usages = array_map('strval', is_array($it['usages'] ?? null) ? $it['usages'] : []);
        $cut = (int) ($it['cutout'] ?? 0) === 1;
        $n = [$sa !== null ? 1 : 0, !$usages || in_array('social', $usages, true) ? 1 : 0, $cut === $detoure ? 1 : 0, (string) ($it['created_at'] ?? ''), $id];
        if ($note === null || $n > $note) { $note = $n; $meilleur = ['id' => $id, 'cutout' => $cut]; }
    }
    return $meilleur;
}

/**
 * Les médias d'un produit qu'un post de la boutique peut prendre : des images actives, encore valables, du produit, de la
 * boutique ou du réseau (jamais d'une autre boutique). `$aujourdhui` : Y-m-d (la recette le fixe).
 */
function socMtkValables(array $items, int $produit, ?int $boutique, ?string $aujourdhui = null): array
{
    $aujourdhui ??= gmdate('Y-m-d');
    return array_values(array_filter($items, static function ($it) use ($produit, $boutique, $aujourdhui): bool {
        $id = (int) ($it['id'] ?? 0);
        $ids = array_map('intval', array_merge([(int) ($it['product_id'] ?? 0)], is_array($it['product_ids'] ?? null) ? $it['product_ids'] : []));
        $mime = (string) ($it['mime_type'] ?? '');
        $jusque = is_string($it['valid_until'] ?? null) ? substr($it['valid_until'], 0, 10) : '';
        $sa = is_numeric($it['shop_id'] ?? null) ? (int) $it['shop_id'] : null;
        return !($id <= 0 || !in_array($produit, $ids, true) || ($mime !== '' && !str_starts_with($mime, 'image/')) || !empty($it['archived_at'])
            || ($jusque !== '' && $jusque < $aujourdhui) || ($sa !== null && $sa !== $boutique));
    }));
}

/** Oublie les listes lues (la recette, entre deux cas). */
function socMtkOublier(): void { $GLOBALS['SOC_MTK_MEMO'] = []; }

/** Les octets d'un média : son lien signé (la version web, sinon l'original), téléchargé comme une photo de visuel. */
function socMtkImage(int $id): array
{
    return socVisImage(socMtkLien($id));
}

/**
 * Le lien signé d'un média (15 min) : la variante demandée, sinon la version web, sinon l'original. Pour une vignette à
 * l'écran (`thumbnail`) ou les octets d'un visuel.
 */
function socMtkLien(int $id, string $premiere = 'web'): string
{
    $url = null;
    foreach (array_unique([$premiere, 'web', null]) as $variante) {
        try {
            $j = Tfb::get('/media-library/' . $id . '/preview' . ($variante !== null ? '?variant=' . $variante : ''));
            $u = $j['data']['url'] ?? null;
            if (is_string($u) && preg_match('#^https://#i', $u)) { $url = $u; break; }
        } catch (TfbError $e) {
            if ($e->http !== 404) { throw $e; }   // la variante manque : l'original
        }
    }
    if ($url === null) { throw new RuntimeException('média sans lien'); }
    return $url;
}

/**
 * La photo d'un produit du catalogue pour un post : celle de la Médiathèque si elle en a une qui convient, sinon null
 * (l'appelant prend alors celle du webshop). La forme est celle de `sfAbPhoto`, plus `detoure` (déjà sans fond) et `mtk`.
 */
function socMtkPhoto(array $prod, ?string $boutique, string $style): ?array
{
    $produit = (int) ($prod['apiId'] ?? 0);
    if ($produit <= 0 || ($prod['kind'] ?? 'produit') !== 'produit') { return null; }
    $c = socMtkChoisir(socMtkListe($produit), $produit, is_numeric($boutique) ? (int) $boutique : null, $style);
    if ($c === null) { return null; }
    try {
        return ['cut' => false, 'detoure' => $c['cutout'], 'mtk' => $c['id'], 'img' => socMtkImage($c['id'])];
    } catch (Throwable $e) {
        return null;   // le média ne se lit pas : la photo du webshop
    }
}
