<?php

declare(strict_types=1);

/**
 * Sonde : retirer des pages d'un catalogue, sur un VRAI catalogue du serveur, sans rien garder (16/12/2026, Sam :
 * « Vérifie en ligne sur un vrai catalogue »).
 *
 * Elle joue le vrai chemin du serveur — `CatalogueService::update()`, avec ce que le dashboard envoie — dans une
 * transaction qu'elle ANNULE à la fin de chaque cas : rien n'est gardé en base. Avant et après, elle relit la ligne du
 * catalogue (settings, updated_at) et vérifie qu'elle est identique à l'octet. TF Buddy n'est que lu (les produits du
 * webshop, comme à chaque enregistrement d'un catalogue).
 *
 * Les cas, sur le catalogue choisi :
 *   A. retirer la présentation de deux gammes (une paire) ; puis, dans la même transaction, remettre la première ;
 *   B. retirer deux pages de produits (deux catégories qui tiennent chacune sur une page) : leurs produits décochés ;
 *   C. un compte impair refusé ? — non : le serveur accepte n'importe quelle liste ; la règle « par 2 » est à l'écran.
 *      La sonde dit seulement le nombre de pages obtenu, toujours pair.
 * Et, pour tous les catalogues gamme par gamme : ceux que le défaut des pleines pages a touchés (une pleine page sans
 * gamme alors qu'une autre page de sa catégorie en a une) — le dashboard les remet d'aplomb à l'ouverture.
 *
 * Usage (depuis la racine du déploiement, par l'entrée standard) :
 *   MAR_API_DIR=/var/www/html/marketing/api php -- [--id=<catalogue>] < sonde-retrait-pages.php
 */

use Marketing\Repository\CatalogueRepository;
use Marketing\Service\CatalogueService;
use Marketing\Support\Database;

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
    echo "ÉCHEC : api/src/autoload.php introuvable.\n";
    exit(1);
}
require $api . '/src/autoload.php';

$opts = getopt('', ['id:']);
$choisi = isset($opts['id']) ? (int) $opts['id'] : null;
$ko = 0;
$ok = static function (bool $cond, string $quoi) use (&$ko): void {
    echo ($cond ? '  ✓ ' : '  ✗ ') . $quoi . "\n";
    if (!$cond) {
        $ko++;
    }
};
$pres = static fn (array $p): bool => in_array($p['layout'] ?? '', CatalogueService::PRESENTATIONS, true);
$court = static function (array $pages) use ($pres): string {
    return implode(' · ', array_map(static function (array $p) use ($pres): string {
        if ($pres($p)) {
            return 'PRÉS ' . ($p['gamme'] ?? '?');
        }
        if (($p['layout'] ?? '') === 'pleine') {
            return 'pleine ' . ($p['product'] ?? '-') . '/' . ($p['category'] ?? '-') . ':' . ($p['gamme'] ?? '-');
        }
        if (($p['category'] ?? null) === null && ($p['gamme'] ?? null) === null) {
            return 'libre';
        }
        return ($p['layout'] ?? '?') . ' ' . ($p['category'] ?? 'sél') . ':' . ($p['gamme'] ?? '-');
    }, $pages));
};
/** Une page, sans ce qui peut bouger au rangement : pour vérifier que rien n'est perdu. */
$cle = static fn (array $p): string => json_encode([$p['layout'] ?? null, $p['category'] ?? null, $p['product'] ?? null, $p['gamme'] ?? null]);
$sans = static function (array $pages) use ($pres): array {
    return array_values(array_filter($pages, static fn (array $p): bool => $pres($p) || ($p['category'] ?? null) !== null || ($p['gamme'] ?? null) !== null || ($p['layout'] ?? '') === 'pleine'));
};

$pdo = Database::connection();
$empreinte = static function (int $id) use ($pdo): string {
    $st = $pdo->prepare('SELECT settings, updated_at, status FROM mar_catalogue WHERE id = :id');
    $st->execute(['id' => $id]);

    return hash('sha256', json_encode($st->fetch() ?: []));
};

echo "# Retirer des pages par 2 — sonde sur les vrais catalogues (rien n'est gardé)\n";
echo 'Lu le ' . gmdate('Y-m-d H:i') . " UTC\n";
echo 'Code déployé : noHeadOf ' . (method_exists(CatalogueService::class, 'noHeadOf') ? 'présent' : 'ABSENT') . "\n\n";
if (!method_exists(CatalogueService::class, 'noHeadOf')) {
    exit(1);
}

// --- Les catalogues gamme par gamme ---------------------------------------------------------------
$rows = $pdo->query("SELECT c.id, c.title, c.owner, c.shop_id, c.status, c.updated_at, s.name AS shop
    FROM mar_catalogue c LEFT JOIN mar_shop s ON s.id = c.shop_id
    WHERE JSON_TYPE(JSON_EXTRACT(c.settings, '$.gammeBlocks')) = 'ARRAY' ORDER BY c.updated_at DESC")->fetchAll();
$repo = new CatalogueRepository();
echo '== Catalogues gamme par gamme : ' . count($rows) . " ==\n";
$cible = null;
foreach ($rows as $r) {
    $c = $repo->find((int) $r['id']);
    if ($c === null) {
        continue;
    }
    $s = $c['settings'];
    $blocks = CatalogueService::blocksOf($s) ?? [];
    $pages = $s['pages'] ?? [];
    $presDe = [];
    foreach ($pages as $p) {
        if ($pres($p) && isset($p['gamme'])) {
            $presDe[(int) $p['gamme']] = true;
        }
    }
    // Le défaut des pleines pages : une pleine page sans gamme, alors qu'une autre page de sa catégorie a une gamme des blocs.
    $gammeCat = [];
    foreach ($pages as $p) {
        if (!$pres($p) && isset($p['gamme'], $p['category']) && in_array((int) $p['gamme'], $blocks, true)) {
            $gammeCat[(int) $p['category']] = (int) $p['gamme'];
        }
    }
    $touchees = 0;
    foreach ($pages as $p) {
        if (($p['layout'] ?? '') === 'pleine' && ($p['gamme'] ?? null) === null && isset($p['category'], $gammeCat[(int) $p['category']])) {
            $touchees++;
        }
    }
    printf("  #%d « %s » · %s%s · %s · %d pages · blocs %s · présentations %d%s%s\n", $r['id'], mb_substr((string) $r['title'], 0, 40), $r['owner'],
        $r['shop'] ? ' (' . $r['shop'] . ')' : '', $r['status'], (int) ($s['pageCount'] ?? 0), json_encode($blocks), count($presDe),
        CatalogueService::noHeadOf($s) !== [] ? ' · sans présentation ' . json_encode(CatalogueService::noHeadOf($s)) : '',
        $touchees > 0 ? " · ⚠ $touchees pleine(s) page(s) hors de leur gamme (remise d'aplomb à l'ouverture du dashboard)" : '');
    echo '      ' . $court($pages) . "\n";
    $eligible = $r['status'] !== 'imprime' && ($choisi !== null || count($presDe) >= 2);
    if ($cible === null && $eligible && ($choisi === null ? $r['owner'] === 'boutique' : (int) $r['id'] === $choisi)) {
        $cible = $c;
    }
}
if ($cible === null && $choisi === null) {
    foreach ($rows as $r) {
        $c = $repo->find((int) $r['id']);
        if ($c !== null && $r['status'] !== 'imprime') {
            $n = count(array_filter($c['settings']['pages'] ?? [], static fn ($p) => $pres($p)));
            if ($n >= 2) {
                $cible = $c;
                break;
            }
        }
    }
}
if ($cible === null) {
    echo "\nARRÊT : aucun catalogue (pas imprimé) avec au moins deux présentations.\n";
    exit(1);
}

$id = (int) $cible['id'];
$scope = $cible['owner'] === 'boutique' ? (int) $cible['shop_id'] : null;
$svc = new CatalogueService();
$avant = $svc->serialize($cible);
$e0 = $empreinte($id);
echo "\n== Catalogue choisi : #$id « {$avant['title']} » (" . $cible['owner'] . ($scope ? ', boutique ' . $scope : '') . ') ==' . "\n";
echo '  ' . $avant['pageCount'] . ' pages' . ($avant['pageCountFixed'] ? ' (fixé)' : ' (calculé)') . ' · blocs ' . json_encode($avant['gammeBlocks']) . "\n";
echo '  avant : ' . $court($avant['pages']) . "\n";

/** Ce que le dashboard envoie : format, langues, les pages restantes, les produits, et le reste selon le cas. */
$envoi = static function (array $cat, array $pages, array $extra = []): array {
    return ['format' => $cat['format'], 'langs' => $cat['langs'], 'pages' => array_values($pages), 'products' => $cat['products']]
        + ($cat['pageCountFixed'] ? ['pageCount' => $cat['pageCount'] - 2] : []) + $extra;
};
$jouer = static function (callable $cas) use ($pdo): void {
    $pdo->beginTransaction();
    try {
        $cas();
        if (!$pdo->inTransaction()) {
            echo "  ✗ la transaction n'est plus ouverte : le code appelé l'a validée (à vérifier tout de suite)\n";
        }
    } catch (Throwable $e) {
        echo '  ✗ erreur : ' . get_class($e) . ' — ' . mb_substr($e->getMessage(), 0, 300) . "\n";
        if (property_exists($e, 'details') && $e->details !== []) {
            echo '    ' . json_encode($e->details, JSON_UNESCAPED_UNICODE) . "\n";
        }
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
};

// --- C. « Passer à N−2 pages » de Validation : ce que fait le bouton (PUT { pageCount }) -----------------
$moins = $avant['pageCount'] - 2;
if ($moins >= 8) {
    echo "\n== C. « Passer à $moins pages » (le bouton de Validation : { pageCount: $moins }) ==\n";
    $jouer(function () use ($svc, $repo, $id, $scope, $avant, $moins, $court): void {
        $apres = $svc->update((array) $repo->find($id, $scope), ['pageCount' => $moins], $scope, null);
        echo "  CONSTAT : nombre de pages {$avant['pageCount']} → {$apres['pageCount']}" . ($apres['pageCount'] === $avant['pageCount'] ? ' (inchangé, sans erreur)' : '') . "\n";
        echo '  après : ' . $court($apres['pages']) . "\n";
    });
    $ok($empreinte($id) === $e0, 'annulé : la ligne du catalogue est identique à avant');
}
// --- D. La reco : la dernière présentation retirée aussi (la gamme garde ses pages) ---------------------
$restantes = [];
foreach ($avant['pages'] as $p) {
    if ($pres($p) && isset($p['gamme'])) {
        $restantes[] = (int) $p['gamme'];
    }
}
if (count($restantes) === 1) {
    $gD = $restantes[0];
    echo "\n== D. Retirer la présentation de la gamme $gD et la page libre qui la précède (une paire) ==\n";
    $jouer(function () use ($svc, $repo, $id, $scope, $avant, $envoi, $pres, $gD, $court): void {
        $reste = $avant['pages'];
        foreach ($reste as $i => $p) {
            if ($pres($p) && (int) ($p['gamme'] ?? 0) === $gD) {
                unset($reste[$i]);
                $j = $i - 1;
                if (isset($reste[$j]) && ($reste[$j]['category'] ?? null) === null && ($reste[$j]['gamme'] ?? null) === null && !$pres($reste[$j])) {
                    unset($reste[$j]);
                }
                break;
            }
        }
        $sans = array_values(array_unique(array_merge($avant['gammesSansPresentation'] ?? [], [$gD])));
        $apres = $svc->update((array) $repo->find($id, $scope), $envoi($avant, $reste, ['gammesSansPresentation' => $sans]), $scope, null);
        echo "  CONSTAT : nombre de pages {$avant['pageCount']} → {$apres['pageCount']}\n";
        echo '  après : ' . $court($apres['pages']) . "\n";
    });
    $ok($empreinte($id) === $e0, 'annulé : la ligne du catalogue est identique à avant');
}

// --- A. Deux présentations retirées, puis la première remise ----------------------------------------
$gpres = [];
foreach ($avant['pages'] as $p) {
    if ($pres($p) && isset($p['gamme'])) {
        $gpres[] = (int) $p['gamme'];
    }
}
if (count($gpres) < 2) {
    echo "\n== A : moins de deux présentations : sauté ==\n";
} else {
[$g1, $g2] = array_slice($gpres, 0, 2);
echo "\n== A. Retirer les présentations des gammes $g1 et $g2 (une paire) ==\n";
$jouer(function () use ($svc, $repo, $id, $scope, $avant, $envoi, $pres, $g1, $g2, $court, $ok, $sans, $cle): void {
    $reste = array_filter($avant['pages'], static fn ($p) => !($pres($p) && in_array((int) ($p['gamme'] ?? 0), [$g1, $g2], true)));
    $apres = $svc->update((array) $repo->find($id, $scope), $envoi($avant, $reste, ['gammesSansPresentation' => [$g1, $g2]]), $scope, null);
    echo '  après : ' . $court($apres['pages']) . "\n";
    $ok(!array_filter($apres['pages'], static fn ($p) => $pres($p) && in_array((int) ($p['gamme'] ?? 0), [$g1, $g2], true)), "plus de présentation pour $g1 ni $g2");
    $ok($apres['gammesSansPresentation'] === [$g1, $g2] || $apres['gammesSansPresentation'] === [$g2, $g1], 'gammesSansPresentation relu : ' . json_encode($apres['gammesSansPresentation']));
    $garde = static fn (array $pages) => array_map($cle, array_values(array_filter($sans($pages), static fn ($p) => !($pres($p) && in_array((int) ($p['gamme'] ?? 0), [$g1, $g2], true)))));
    $a = $garde($avant['pages']);
    $b = $garde($apres['pages']);
    sort($a);
    sort($b);
    $ok($a === $b, 'toutes les autres pages gardées (' . count($b) . ' pages de contenu)');
    $ok($apres['pageCount'] % 2 === 0 && $apres['pageCount'] <= $avant['pageCount'], "nombre de pages : {$avant['pageCount']} → {$apres['pageCount']}");
    $ok(count($apres['pages']) === $apres['pageCount'] - 4, 'pages intérieures = nombre de pages − 4');
    foreach ($apres['pages'] as $i => $p) {
        if ($pres($p) && ($i + 3) % 2 === 1) {
            echo "  · la présentation de la gamme {$p['gamme']} est en page " . ($i + 3) . " (à droite)\n";
        }
    }
    echo "\n  Puis « Remettre la présentation » de la gamme $g1 (même transaction) :\n";
    $remis = $svc->update((array) $repo->find($id, $scope), ['gammesSansPresentation' => [$g2]], $scope, null);
    echo '  après : ' . $court($remis['pages']) . "\n";
    $at = null;
    foreach ($remis['pages'] as $i => $p) {
        if ($pres($p) && (int) ($p['gamme'] ?? 0) === $g1) {
            $at = $i + 3;
        }
    }
    $ok($at !== null, "la présentation de $g1 revient" . ($at ? " (page $at, " . ($at % 2 === 0 ? 'à gauche' : 'à droite') . ')' : ''));
    $ok(!array_filter($remis['pages'], static fn ($p) => $pres($p) && (int) ($p['gamme'] ?? 0) === $g2), "celle de $g2 reste retirée");
    $ok($remis['gammesSansPresentation'] === [$g2], 'gammesSansPresentation : ' . json_encode($remis['gammesSansPresentation']));
});
$ok($empreinte($id) === $e0, 'annulé : la ligne du catalogue est identique à avant');
}

// --- B. Deux pages de produits : deux catégories qui tiennent chacune sur une page -----------------
$parCat = [];
foreach ($avant['pages'] as $i => $p) {
    if (!$pres($p) && ($p['layout'] ?? '') !== 'pleine' && isset($p['category'])) {
        $parCat[$p['category'] . ':' . ($p['gamme'] ?? '-')][] = $i;
    }
}
$seules = array_values(array_map(static fn ($l) => $l[0], array_filter($parCat, static fn ($l) => count($l) === 1)));
/** Le nombre de présentations avant une page : retirer deux pages sans présentation entre elles ne change pas la parité. */
$avantPres = static function (int $i) use ($avant, $pres): int {
    return count(array_filter(array_slice($avant['pages'], 0, $i), static fn ($p) => $pres($p)));
};
$memeBloc = null;
$aCheval = null;
foreach ($seules as $a) {
    foreach ($seules as $b) {
        if ($b <= $a) {
            continue;
        }
        $entre = $avantPres($b) - $avantPres($a);
        if ($entre === 0 && $memeBloc === null) {
            $memeBloc = [$a, $b];
        }
        if ($entre > 0 && $aCheval === null) {
            $aCheval = [$a, $b];
        }
    }
}
$casB = static function (string $titre, array $paire, bool $doitMaigrir) use ($svc, $repo, $id, $scope, $avant, $envoi, $court, $ok, $jouer, $empreinte, $e0, $pres): void {
    [$i1, $i2] = $paire;
    $c1 = (int) $avant['pages'][$i1]['category'];
    $c2 = (int) $avant['pages'][$i2]['category'];
    echo "\n== $titre : pages " . ($i1 + 3) . " (catégorie $c1) et " . ($i2 + 3) . " (catégorie $c2) ==\n";
    $jouer(function () use ($svc, $repo, $id, $scope, $avant, $envoi, $i1, $i2, $c1, $c2, $court, $ok, $doitMaigrir, $pres): void {
        $doc = $svc->document((array) $repo->find($id, $scope), $scope, 'fr');
        $ids = [];
        foreach ([$i1, $i2] as $i) {
            foreach (($doc['pages'][$i + 2]['products'] ?? []) as $it) {
                if (($it['kind'] ?? 'product') !== 'offer' && isset($it['id'])) {
                    $ids[(int) $it['id']] = true;
                }
            }
        }
        echo '  produits de ces pages : ' . count($ids) . "\n";
        $cat = $avant;
        $cat['products'] = array_map(static fn ($r) => isset($ids[(int) $r['id']]) ? ['id' => $r['id'], 'on' => false] : $r, $avant['products']);
        $reste = array_filter($avant['pages'], static fn ($p, $i) => $i !== $i1 && $i !== $i2, ARRAY_FILTER_USE_BOTH);
        $apres = $svc->update((array) $repo->find($id, $scope), $envoi($cat, $reste), $scope, null);
        echo '  après : ' . $court($apres['pages']) . "\n";
        $libresAvant = count(array_filter($avant['pages'], static fn ($p) => !$pres($p) && ($p['layout'] ?? '') !== 'pleine' && ($p['category'] ?? null) === null && ($p['gamme'] ?? null) === null));
        $libresApres = count(array_filter($apres['pages'], static fn ($p) => !$pres($p) && ($p['layout'] ?? '') !== 'pleine' && ($p['category'] ?? null) === null && ($p['gamme'] ?? null) === null));
        if ($doitMaigrir) {
            $ok($apres['pageCount'] === $avant['pageCount'] - 2, "nombre de pages : {$avant['pageCount']} → {$apres['pageCount']}");
        } else {
            echo "  CONSTAT : nombre de pages {$avant['pageCount']} → {$apres['pageCount']} ; pages libres $libresAvant → $libresApres (ajoutées pour garder chaque présentation à gauche)\n";
        }
        $ok(array_filter($apres['pages'], static fn ($p) => in_array((int) ($p['category'] ?? 0), [$c1, $c2], true)) === [], "plus de page pour les catégories $c1 et $c2");
        $on = array_column(array_filter($apres['products'], static fn ($r) => $r['on']), 'id');
        $ok(array_intersect($on, array_keys($ids)) === [], 'leurs produits sont décochés');
        $avantOn = array_column(array_filter($avant['products'], static fn ($r) => $r['on']), 'id');
        $ok(count($on) === count($avantOn) - count(array_intersect($avantOn, array_keys($ids))), 'les autres produits restent cochés (' . count($on) . ')');
        foreach ($apres['pages'] as $i => $p) {
            if ($pres($p) && ($i + 3) % 2 === 1) {
                echo "  · la présentation de la gamme {$p['gamme']} est en page " . ($i + 3) . " (à droite)\n";
            }
        }
    });
    $ok($empreinte($id) === $e0, 'annulé : la ligne du catalogue est identique à avant');
};
if ($memeBloc !== null) {
    $casB('B1. Deux pages de produits sans présentation entre elles', $memeBloc, true);
} else {
    echo "\n== B1 : pas deux pages d'une seule catégorie sans présentation entre elles : sauté ==\n";
}
if ($aCheval !== null) {
    $casB('B2. Deux pages de produits de part et d’autre d’une présentation', $aCheval, false);
}

echo "\n" . ($ko === 0 ? 'TOUT PASSE' : "$ko ÉCHEC(S)") . "\n";
exit($ko === 0 ? 0 : 1);
