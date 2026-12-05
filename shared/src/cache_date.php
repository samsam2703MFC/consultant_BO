<?php
declare(strict_types=1);

/**
 * La date d'un cache, à côté de sa valeur (05/12/2026).
 *
 * Un cache gardé dans `ceo_app_setting` porte sa date dans sa valeur : {le, v} (mfGarder, vfGarder), {le, ttl, r}
 * (rcServi). Le relire, c'était donc réécrire TOUTE la valeur, même quand la réponse relue était la même. Mesuré sur
 * le serveur le 28/11/2026 : les listes de prix, les matières des magasins et l'analyse de la Vérification (130 à
 * 170 Ko chacune) repartaient toutes les dix minutes, et `ceo_app_setting` faisait 90 % de ce que MySQL écrivait
 * (600 à 800 Mo de journaux par jour, sur un disque de 25 Go).
 *
 * Quand la valeur relue est celle qui est déjà gardée, à la date près, elle ne se réécrit pas : seule la date
 * s'écrit, dans une petite ligne `le:<clé>` = {le, de}. `de` est la date que porte la valeur à ce moment-là : la
 * ligne ne vaut que pour CETTE valeur. Dès que la valeur change — réécrite, périmée en reculant sa date
 * (phPerimerResultat), effacée — sa date à elle fait foi de nouveau, sans que personne ait à connaître la ligne
 * `le:`. Qui lit la fraîcheur d'un de ces caches passe par cacheDate().
 */

const CACHE_DATE_PREFIXE = 'le:';
/** `ceo_app_setting`.`key` est un VARCHAR(60) : une clé trop longue pour porter le préfixe se réécrit entière, comme avant. */
const CACHE_CLE_MAX = 60;

/**
 * La date (timestamp) qui vaut pour le cache `$cle`, dont la valeur porte la date `$le` : celle de sa ligne
 * `le:<clé>` si une relecture a rendu la même valeur depuis, sinon `$le`.
 */
function cacheDate(string $cle, int $le): int
{
    if ($le <= 0 || mb_strlen(CACHE_DATE_PREFIXE . $cle) > CACHE_CLE_MAX) { return $le; }
    try { $r = Db::row('SELECT value FROM ceo_app_setting WHERE `key` = ?', [CACHE_DATE_PREFIXE . $cle]); }
    catch (Throwable $e) { return $le; }
    $d = $r === null ? null : json_decode((string) $r['value'], true);
    if (!is_array($d) || (int) ($d['de'] ?? 0) !== $le) { return $le; }
    return max($le, (int) ($d['le'] ?? 0));
}

/**
 * Garde `$valeur` — un cache qui porte sa date dans `le` — sous `$cle`. Si ce qui est déjà gardé lui est identique à
 * la date près, la valeur n'est pas réécrite : seule la date part, dans `le:<clé>`. Les deux sont comparées telles
 * qu'un lecteur les relira (décodées du JSON), donc sans faux « identique ». Faux si la valeur ne s'encode pas ; une
 * erreur de la base remonte à l'appelant, comme l'écriture qu'elle remplace.
 */
function cacheGarder(string $cle, array $valeur, int $drapeaux = JSON_UNESCAPED_UNICODE): bool
{
    $j = json_encode($valeur, $drapeaux);
    if (!is_string($j)) { return false; }
    $ecrire = 'INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)';
    $le = (int) ($valeur['le'] ?? 0);
    if ($le > 0 && mb_strlen(CACHE_DATE_PREFIXE . $cle) <= CACHE_CLE_MAX) {
        $r = Db::row('SELECT value FROM ceo_app_setting WHERE `key` = ?', [$cle]);
        $garde = $r === null ? null : json_decode((string) $r['value'], true);
        $de = is_array($garde) ? (int) ($garde['le'] ?? 0) : 0;
        if ($de > 0) {
            $neuf = json_decode($j, true);
            unset($garde['le'], $neuf['le']);
            if ($garde === $neuf) {
                Db::exec($ecrire, [CACHE_DATE_PREFIXE . $cle, json_encode(['le' => $le, 'de' => $de])]);
                return true;
            }
        }
    }
    Db::exec($ecrire, [$cle, $j]);
    return true;
}
