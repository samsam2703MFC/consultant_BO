<?php

declare(strict_types=1);

/**
 * Diagnostic, en LECTURE SEULE : les descriptions des produits du webshop sont-elles remplies dans
 * TFBuddy ? (`information_1`, `information_2`, `webshop.ingredients`, et leur version NL.)
 *
 * Pour chaque boutique du module qui a un identifiant de caisse ERP (`mar_shop.erp_shop_id`), il
 * fait la MÊME lecture que `WebshopCatalogueRepository::products()` — même route, mêmes
 * paramètres, même client (`lire()` : le compte du Marketing, puis celui de Social) — en `fr`
 * puis en `nl`, mais SANS la lecture gardée (`mar_catalogue_cache`) : rien n'y est lu ni écrit.
 * Il lit aussi les alias des produits (`GET /api/v1/products/aliases`, swagger « Product — alias »),
 * qui ne portent que le NOM du produit.
 *
 * Aucune écriture : ni en base, ni dans le cache, ni dans l'ERP (seule la connexion au compte
 * TFBuddy, `POST …/auth/login`, est un POST — c'est celle de toute lecture du module).
 *
 * Usage :
 *   php api/bin/diag-descriptions.php [--shop=<id ERP>] [--exemples=5]
 *   (ou par l’entrée standard, depuis la racine du déploiement : `php -- [options] < diag-descriptions.php`)
 *
 * Sortie : du texte. Une boutique qui échoue est dite, les autres continuent.
 */

use Marketing\Repository\WebshopCatalogueRepository;
use Marketing\Support\Database;
use Marketing\Support\Env;
use Marketing\Support\ErpClient;

// --- Chargement de l'API telle qu'elle tourne en production -------------------------------------
$racines = array_filter([
    getenv('MAR_API_DIR') ?: null,
    (__DIR__ !== '' && is_file(dirname(__DIR__) . '/src/autoload.php')) ? dirname(__DIR__) : null,
    getcwd() . '/api',
    getcwd(),
]);
$api = null;
foreach ($racines as $r) {
    if (is_file($r . '/src/autoload.php')) {
        $api = $r;
        break;
    }
}
if ($api === null) {
    fwrite(STDOUT, "ÉCHEC : api/src/autoload.php introuvable (MAR_API_DIR, ou lancer depuis la racine du déploiement).\n");
    exit(1);
}
require $api . '/src/autoload.php';

$opts = getopt('', ['shop:', 'exemples:']);
$seuleBoutique = isset($opts['shop']) ? (int) $opts['shop'] : null;
$nbExemples = max(1, min(10, (int) ($opts['exemples'] ?? 5)));

$out = static function (string $ligne = ''): void {
    fwrite(STDOUT, $ligne . "\n");
};
$court = static function (?string $t, int $n = 120): string {
    $t = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $t)));

    return mb_strlen($t) > $n ? mb_substr($t, 0, $n) . '…' : $t;
};
$texte = static function (mixed $v): string {
    return is_scalar($v) ? trim((string) $v) : '';
};

$out('# Descriptions des produits du webshop (TFBuddy) — lecture seule');
$out('Configuration : ' . (Env::source() !== null ? 'fichier de configuration chargé' : 'AUCUN fichier de configuration trouvé'));
$out('ERP : ' . (ErpClient::isConfigured() ? 'adresse renseignée' : 'adresse NON renseignée (seul l\'accès de Social peut lire)'));
$out('Lu le : ' . gmdate('Y-m-d H:i') . ' UTC');

// --- Boutiques -----------------------------------------------------------------------------------
try {
    $sql = 'SELECT id, name, erp_shop_id FROM mar_shop WHERE erp_shop_id IS NOT NULL'
        . ($seuleBoutique !== null ? ' AND erp_shop_id = :erp' : '') . ' ORDER BY name';
    $st = Database::connection()->prepare($sql);
    $st->execute($seuleBoutique !== null ? ['erp' => $seuleBoutique] : []);
    $boutiques = $st->fetchAll();
} catch (Throwable $e) {
    $out('ÉCHEC : lecture des boutiques (mar_shop) impossible — ' . $court($e->getMessage(), 200));
    exit(1);
}
$out('Boutiques avec un identifiant de caisse ERP : ' . count($boutiques));
if ($boutiques === []) {
    exit(0);
}

// --- La même lecture que products(), sans la lecture gardée ---------------------------------------
$repo = new WebshopCatalogueRepository();
$lire = static fn (string $path, array $query): array => (fn (string $p, array $q): array => $this->lire($p, $q))->call($repo, $path, $query);
$include = (new ReflectionClassConstant(WebshopCatalogueRepository::class, 'INCLUDE'))->getValue();
$query = ['webshop_active' => 1, 'alias_type' => 'webshop', 'include' => $include];

/** Les produits que le catalogue garde (actifs, hors cartons B2B), indexés par id. */
$catalogue = static function (array $rows): array {
    $garde = [];
    foreach ($rows as $row) {
        if (!is_array($row) || empty($row['id']) || empty($row['is_active'])) {
            continue;
        }
        $cat = is_array($row['category'] ?? null) ? $row['category'] : [];
        $catName = trim((string) ($cat['name'] ?? $row['category_name'] ?? ''));
        if (preg_match('/^b\.?\s?2\.?\s?b\b/i', $catName) === 1) {
            continue;
        }
        $garde[(int) $row['id']] = $row;
    }

    return $garde;
};
$champ = static function (array $row, string $c) use ($texte): string {
    return match ($c) {
        'information_1', 'information_2' => $texte($row[$c] ?? ($row['webshop'][$c] ?? null)),
        'ingredients' => $texte($row['webshop']['ingredients'] ?? null),
        default => '',
    };
};
$champs = ['information_1', 'information_2', 'ingredients'];

$global = ['fr' => [], 'nl' => []]; // produits distincts, toutes boutiques
$clesVues = ['racine' => [], 'webshop' => []];
$echecs = 0;

foreach ($boutiques as $b) {
    $erp = (int) $b['erp_shop_id'];
    $out('');
    $out('## ' . $b['name'] . ' (caisse ' . $erp . ')');
    $lu = [];
    foreach (['fr', 'nl'] as $lang) {
        try {
            $rows = ErpClient::rows($lire('/api/v1/shops/' . $erp . '/products/available', ['lang_code' => $lang] + $query));
            $lu[$lang] = ['brut' => count($rows), 'cat' => $catalogue($rows)];
            foreach ($rows as $row) {
                if (is_array($row)) {
                    foreach (array_keys($row) as $k) {
                        $clesVues['racine'][$k] = true;
                    }
                    foreach (array_keys(is_array($row['webshop'] ?? null) ? $row['webshop'] : []) as $k) {
                        $clesVues['webshop'][$k] = true;
                    }
                }
            }
        } catch (Throwable $e) {
            $lu[$lang] = null;
            $echecs++;
            $out('ÉCHEC lecture ' . strtoupper($lang) . ' : ' . $court($e->getMessage(), 240));
        }
    }
    foreach (['fr', 'nl'] as $lang) {
        if ($lu[$lang] === null) {
            continue;
        }
        $cat = $lu[$lang]['cat'];
        $n = array_fill_keys($champs, 0);
        foreach ($cat as $id => $row) {
            $global[$lang][$id] = $row;
            foreach ($champs as $c) {
                if ($champ($row, $c) !== '') {
                    $n[$c]++;
                }
            }
        }
        $out(sprintf('%s : %d produits lus, %d au catalogue · information_1 : %d · information_2 : %d · webshop.ingredients : %d',
            strtoupper($lang), $lu[$lang]['brut'], count($cat), $n['information_1'], $n['information_2'], $n['ingredients']));
    }
}

// --- Synthèse sur les produits distincts ----------------------------------------------------------
$out('');
$out('## Synthèse — produits distincts, toutes boutiques');
foreach (['fr', 'nl'] as $lang) {
    $n = array_fill_keys($champs, 0);
    foreach ($global[$lang] as $row) {
        foreach ($champs as $c) {
            if ($champ($row, $c) !== '') {
                $n[$c]++;
            }
        }
    }
    $out(sprintf('%s : %d produits · information_1 : %d · information_2 : %d · webshop.ingredients : %d',
        strtoupper($lang), count($global[$lang]), $n['information_1'], $n['information_2'], $n['ingredients']));
}

// FR et NL diffèrent-ils ? (la langue est-elle prise en compte ?)
$out('');
$out('## FR / NL : la langue change-t-elle le texte ?');
$nomsDiff = 0;
$communs = array_intersect_key($global['fr'], $global['nl']);
foreach ($communs as $id => $fr) {
    if ($texte($fr['name'] ?? '') !== $texte($global['nl'][$id]['name'] ?? '')) {
        $nomsDiff++;
    }
}
$out(sprintf('Noms : %d produits présents dans les deux langues, %d ont un nom NL différent du FR.', count($communs), $nomsDiff));
$exemplesNl = [];
$nlTraduits = [];
foreach ($champs as $c) {
    $deux = 0;
    $diff = 0;
    $nlSeul = 0;
    foreach ($communs as $id => $fr) {
        $a = $champ($fr, $c);
        $z = $champ($global['nl'][$id], $c);
        if ($a !== '' && $z !== '') {
            $deux++;
            if ($a !== $z) {
                $diff++;
                $nlTraduits[$id] = true;
                if (count($exemplesNl[$c] ?? []) < 3) {
                    $exemplesNl[$c][] = [$texte($global['nl'][$id]['name'] ?? ''), $z];
                }
            }
        } elseif ($a === '' && $z !== '') {
            $nlSeul++;
            $nlTraduits[$id] = true;
        }
    }
    $out(sprintf('%s : rempli dans les deux langues %d · texte NL différent du FR %d · rempli en NL seulement %d.', $c, $deux, $diff, $nlSeul));
}
$out('Produits dont la lecture lang_code=nl + alias_type=webshop rend une description NL propre (différente du FR, ou NL seul) : ' . count($nlTraduits) . '.');
foreach ($exemplesNl as $c => $liste) {
    foreach ($liste as [$nom, $t]) {
        $out('  [' . $c . ' NL] ' . $court($nom, 60) . ' — ' . $court($t));
    }
}

// Exemples FR
$out('');
$out('## Exemples (au plus ' . $nbExemples . ' par champ, FR)');
foreach ($champs as $c) {
    $k = 0;
    foreach ($global['fr'] as $row) {
        $t = $champ($row, $c);
        if ($t === '') {
            continue;
        }
        $out('  [' . $c . '] ' . $court($texte($row['name'] ?? ''), 60) . ' — ' . $court($t));
        if (++$k >= $nbExemples) {
            break;
        }
    }
    if ($k === 0) {
        $out('  [' . $c . '] aucun produit ne le remplit.');
    }
}

// --- Les alias des produits (route « Product — alias ») -------------------------------------------
$out('');
$out('## Alias des produits : GET /api/v1/products/aliases (swagger : nom seulement — base_value / alias_value / effective_value)');
$idsCatalogue = array_keys($global['fr'] + $global['nl']);
foreach (['webshop', 'default'] as $type) {
    try {
        $rows = ErpClient::rows($lire('/api/v1/products/aliases', ['lang_code' => 'nl', 'alias_type' => $type]));
        $avec = 0;
        $avecCat = 0;
        $ex = [];
        foreach ($rows as $row) {
            if (!is_array($row) || $texte($row['alias_value'] ?? '') === '') {
                continue;
            }
            $avec++;
            if (in_array((int) ($row['fk_id'] ?? 0), $idsCatalogue, true)) {
                $avecCat++;
                if (count($ex) < 3) {
                    $ex[] = $court($texte($row['base_value'] ?? ''), 60) . ' → ' . $court($texte($row['alias_value'] ?? ''), 60);
                }
            }
        }
        $cles = is_array($rows[0] ?? null) ? implode(', ', array_keys($rows[0])) : '—';
        $out(sprintf('alias_type=%s, lang_code=nl : %d lignes, %d avec un alias NL, dont %d produits du catalogue. Champs : %s',
            $type, count($rows), $avec, $avecCat, $cles));
        foreach ($ex as $e) {
            $out('  ' . $e);
        }
    } catch (Throwable $e) {
        $echecs++;
        $out('ÉCHEC alias_type=' . $type . ' : ' . $court($e->getMessage(), 240));
    }
}

// --- Les champs que rend vraiment la route ---------------------------------------------------------
$out('');
$out('## Champs rendus par products/available');
$filtre = static fn (array $k): array => array_values(array_filter(array_keys($k), static fn (string $x): bool => preg_match('/inform|descr|ingred|alias|lang|text/i', $x) === 1));
$out('Racine, liés au texte : ' . (implode(', ', $filtre($clesVues['racine'])) ?: '—'));
$out('webshop : ' . (implode(', ', array_keys($clesVues['webshop'])) ?: '—'));

$out('');
$out($echecs === 0 ? 'Terminé, sans échec.' : 'Terminé, avec ' . $echecs . ' lecture(s) en échec (dites ci-dessus).');
exit(0);
