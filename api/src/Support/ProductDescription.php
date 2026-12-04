<?php

declare(strict_types=1);

namespace Marketing\Support;

/**
 * La description d'un produit sous sa photo, dans un catalogue imprimé (04/12/2026, client : « dans le Marketing,
 * affiche les ingrédients en attendant »).
 *
 * Une seule fonction choisit la source (`pick`) : la description de la fiche produit écrite par le Cockpit
 * (`information_1` en français, `information_2` en néerlandais) quand elle est remplie, sinon les ingrédients du webshop
 * (`webshop.ingredients`, lus avec `include=webshop`, en FR et en NL par `lang_code`).
 *
 * Le texte est nettoyé (`clean`) : le préfixe « Ingrédients: » / « Ingrediënten: » retiré, les espaces doubles et le
 * point final en double (« g.. ») ramenés à un ; un texte qui ne dit rien de plus que le nom du produit et son poids
 * (« Coca-Cola. », « Sapin de Noel en pain d'épice - 250 g. ») est considéré comme vide — comparé sans les accents ni
 * la casse. Rien n'est inventé : sans texte, null.
 */
final class ProductDescription
{
    /** Au-delà, le texte est coupé (au mot) : un catalogue n'imprime pas une fiche technique. */
    public const MAX = 1000;

    /** Les mots d'un poids ou d'une contenance : ils ne comptent pas comme une description. */
    private const UNITES = ['g', 'gr', 'gram', 'grammes', 'gramme', 'kg', 'mg', 'ml', 'cl', 'dl', 'l', 'litre', 'liter', 'x', 'pc', 'pcs', 'piece', 'pieces', 'st', 'stuk', 'stuks', 'cm'];

    /**
     * La description d'une ligne de l'ERP dans une langue, nettoyée ; null quand il n'y a rien à dire. Le Cockpit écrit
     * les fiches produits ainsi (04/12/2026) : `information_1` = la description FRANÇAISE, `information_2` = la
     * NÉERLANDAISE. Version FR : `information_1`, sinon les ingrédients lus en `fr` ; version NL : `information_2`, sinon
     * les ingrédients lus en `nl` — jamais le texte français. Courte et longue sont le même texte : la courte est coupée
     * au nombre de lignes de la mise en page à l'impression, la longue s'imprime en entier.
     *
     * @param array<string, mixed> $row une ligne de `GET /shops/{id}/products/available` (avec `include=webshop`) lue
     *                                  dans la langue `$lang`
     * @return array{short: ?string, long: ?string}
     */
    public static function pick(array $row, string $name, string $lang = 'fr'): array
    {
        $web = is_array($row['webshop'] ?? null) ? $row['webshop'] : [];
        // Sous `webshop` ou sur la ligne (TF Buddy rend `information_1/2` aux deux endroits selon l'appel) : le premier rempli.
        $field = static function (string $key) use ($row, $web, $name): ?string {
            foreach ([$web[$key] ?? null, $row[$key] ?? null] as $v) {
                $t = is_string($v) ? self::clean($v, $name) : null;
                if ($t !== null) {
                    return $t;
                }
            }

            return null;
        };
        $text = $field($lang === 'nl' ? 'information_2' : 'information_1') ?? $field('ingredients');

        return ['short' => $text, 'long' => $text];
    }

    /** Le texte nettoyé ; null quand il est vide ou ne redit que le nom et le poids du produit. */
    public static function clean(string $text, string $name = ''): ?string
    {
        // Les fins de paragraphe et de ligne en HTML séparent des mots : une espace à leur place avant de retirer les balises.
        $t = (string) preg_replace('#<\s*(br|/p|/div|/li)\b[^>]*>#i', ' ', $text);
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $t);
        $t = trim($t);
        // Le préfixe : « Ingrédients: », « Ingrédients : », « Ingrediënten: », « Ingredients - ».
        $t = trim((string) preg_replace('/^(ingr[ée]dients?|ingredi[ëe]nten|ingrediënt|ingredient)\s*[:\-–—]\s*/iu', '', $t));
        // La ponctuation doublée : « g.. » → « g. », « , , » → « , », pas d'espace avant un point ou une virgule.
        $t = (string) preg_replace('/\s+([.,;])/u', '$1', $t);
        $t = (string) preg_replace('/\.{2,}/u', '.', $t);
        $t = (string) preg_replace('/,{2,}/u', ',', $t);
        $t = trim($t, " \t,;");
        if ($t === '' || preg_match('/[\p{L}\p{N}]/u', $t) !== 1) {
            return null;
        }
        if ($name !== '' && self::onlyName($t, $name)) {
            return null;
        }

        return self::cut($t);
    }

    /** Vrai quand le texte ne dit rien de plus que le nom et un poids (accents et casse ignorés). */
    public static function onlyName(string $text, string $name): bool
    {
        $nameWords = array_flip(self::words($name));
        foreach (self::words($text) as $w) {
            if (isset($nameWords[$w]) || ctype_digit($w) || in_array($w, self::UNITES, true) || preg_match('/^\d+(g|gr|kg|ml|cl|l|cm)$/', $w) === 1) {
                continue;
            }

            return false;
        }

        return true;
    }

    /** @return list<string> les mots, en minuscules et sans accents. */
    private static function words(string $value): array
    {
        $v = mb_strtolower($value, 'UTF-8');
        if (class_exists(\Normalizer::class)) {
            $v = (string) \Normalizer::normalize($v, \Normalizer::FORM_D);
            $v = (string) preg_replace('/\p{Mn}+/u', '', $v);
        }
        $v = strtr($v, ['œ' => 'oe', 'æ' => 'ae', 'ß' => 'ss', '’' => "'"]);
        $v = (string) preg_replace("/[^a-z0-9]+/", ' ', $v);

        return array_values(array_filter(explode(' ', $v), static fn (string $w): bool => $w !== ''));
    }

    /** Coupé au dernier mot avant `MAX` caractères, avec « … ». */
    private static function cut(string $text): string
    {
        if (mb_strlen($text, 'UTF-8') <= self::MAX) {
            return $text;
        }
        $part = mb_substr($text, 0, self::MAX, 'UTF-8');
        $space = mb_strrpos($part, ' ', 0, 'UTF-8');

        return rtrim($space !== false ? mb_substr($part, 0, $space, 'UTF-8') : $part, ' ,;:') . '…';
    }
}
