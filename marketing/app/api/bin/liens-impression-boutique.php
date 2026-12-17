<?php

declare(strict_types=1);

/**
 * Les catalogues A5 d'une boutique et leurs liens d'impression signés (17/12/2026, Sam : « le catalogue validé de
 * Corbais, de Noël, en A5, un PDF feuille par feuille »).
 *
 * LECTURE SEULE : la sonde lit `mar_catalogue`, `mar_catalogue_shop` et `mar_shop`, et signe un lien d'impression
 * (`CatalogueService::printToken`, un HMAC, 48 h) — exactement ce que fait « Imprimer » du dashboard, sans rien écrire.
 *
 * Sortie : un rapport lisible sur stderr, et sur stdout une ligne par lien à imprimer :
 *   LIEN<TAB>id<TAB>lang<TAB>jeton<TAB>nom de fichier
 *
 * Usage : MAR_API_DIR=/var/www/html/marketing/api php -- --shop=2 [--motif='no[eë]l|f[eê]te|kerst'] < liens-impression-boutique.php
 */

use Marketing\Service\CatalogueService;
use Marketing\Support\Database;

$api = null;
foreach (array_filter([getenv('MAR_API_DIR') ?: null, getcwd() . '/api', getcwd()]) as $r) {
    if (is_file($r . '/src/autoload.php')) {
        $api = $r;
        break;
    }
}
if ($api === null) {
    fwrite(STDERR, "ÉCHEC : api/src/autoload.php introuvable.\n");
    exit(1);
}
require $api . '/src/autoload.php';

$opts = getopt('', ['shop:', 'motif:']);
$erp = (int) ($opts['shop'] ?? 2);
$motif = '/' . ($opts['motif'] ?? 'no[eë]l|f[eê]te|kerst|xmas|christmas') . '/iu';
$dire = static fn (string $s) => fwrite(STDERR, $s . "\n");

$pdo = Database::connection();
$st = $pdo->prepare('SELECT id, name FROM mar_shop WHERE erp_shop_id = :e ORDER BY id LIMIT 1');
$st->execute(['e' => $erp]);
$shop = $st->fetch();
if ($shop === false) {
    $dire("ÉCHEC : aucune boutique du Marketing pour la caisse $erp.");
    exit(2);
}
$sid = (int) $shop['id'];
$dire("Boutique : {$shop['name']} (caisse $erp, Marketing $sid)");

$st = $pdo->prepare(
    "SELECT c.id, c.title, c.owner, c.shop_id, c.format, c.status, c.source_label, c.updated_at,
            JSON_EXTRACT(c.settings, '$.langs') AS langs, JSON_EXTRACT(c.settings, '$.pageCount') AS pages,
            COALESCE(JSON_UNQUOTE(JSON_EXTRACT(c.settings, '$.support')), 'catalogue') AS support,
            cs.reception, cs.adapted_id, cs.printed_at, cs.print_qty
       FROM mar_catalogue c
       LEFT JOIN mar_catalogue_shop cs ON cs.catalogue_id = c.id AND cs.shop_id = :s1
      WHERE (c.owner = 'boutique' AND c.shop_id = :s2)
         OR (c.owner = 'marque' AND JSON_CONTAINS(JSON_EXTRACT(c.settings, '$.shopIds'), :s3))
      ORDER BY c.updated_at DESC, c.id DESC"
);
$st->execute(['s1' => $sid, 's2' => $sid, 's3' => (string) $sid]);
$rows = $st->fetchAll();

$dire('');
$dire('Tous les imprimés de la boutique (les siens et ceux de la marque qui lui sont destinés) :');
$retenus = [];
foreach ($rows as $r) {
    $noel = preg_match($motif, $r['title'] . ' ' . ($r['source_label'] ?? '')) === 1;
    $langs = json_decode((string) $r['langs'], true) ?: ['fr'];
    $dire(sprintf(
        '  #%d · %s · %s · %s · %s · %s p. · %s · statut %s%s%s · modifié %s%s',
        $r['id'], $r['title'], $r['owner'], $r['support'], $r['format'], $r['pages'] ?? '?', implode('+', $langs), $r['status'],
        $r['reception'] !== null ? ' · réception ' . $r['reception'] . ($r['adapted_id'] !== null ? ' (adapté → #' . $r['adapted_id'] . ')' : '') : '',
        $r['printed_at'] !== null ? ' · imprimé le ' . $r['printed_at'] . ' (' . $r['print_qty'] . ' ex.)' : '',
        $r['updated_at'],
        $noel ? '  ← Noël' : ''
    ));
    if (!$noel || $r['format'] !== 'A5' || $r['support'] !== 'catalogue' || !in_array($r['status'], ['pret', 'imprime'], true)) {
        continue;
    }
    // Un catalogue de la marque que la boutique a adapté : c'est sa copie qui compte.
    if ($r['owner'] === 'marque' && $r['reception'] === 'adapte' && $r['adapted_id'] !== null) {
        continue;
    }
    $retenus[] = ['row' => $r, 'langs' => $langs];
}

try {
    $service = (new ReflectionClass(CatalogueService::class))->newInstanceWithoutConstructor();
} catch (Throwable $e) {
    $dire('ÉCHEC : ' . $e->getMessage());
    exit(3);
}
$dire('');
$dire(count($retenus) . ' catalogue(s) de Noël A5 validé(s) (statut prêt ou imprimé) :');
foreach ($retenus as ['row' => $r, 'langs' => $langs]) {
    foreach ($langs as $lang) {
        $t = $service->printToken((int) $r['id'], (string) $lang, null, $r['owner'] === 'marque' ? $sid : null);
        if ($t === null) {
            $dire("  ÉCHEC : lien non signé pour #{$r['id']} (MAR_SESSION_SECRET ?)");
            continue;
        }
        $nom = preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $r['title'] . '-' . $shop['name']) ?: 'catalogue');
        $nom = trim((string) $nom, '-') . '-A5-' . strtoupper((string) $lang) . '-' . $r['id'];
        $dire("  #{$r['id']} {$lang} → {$nom}.pdf");
        echo "LIEN\t{$r['id']}\t{$lang}\t{$t['token']}\t{$nom}\n";
    }
}
