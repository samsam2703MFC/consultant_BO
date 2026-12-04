#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Écrit dans TF Buddy les textes des fiches produits du webshop (04/12/2026, gamme Noël) avec le compte admin du
 * cockpit (ErpApi, Paramètres › ERP) : PATCH /products/{id} {information_1, information_2}.
 * Décision de Sam du 04/12/2026 : information_1 = description commerciale en français (deux phrases au plus),
 * information_2 = la même en néerlandais (ces champs n'ont pas d'alias de traduction dans TF Buddy).
 *
 *   php consultant/bin/envoi_fiches_produits.php               essai à blanc : lit tout, dit ce qui changerait
 *   php consultant/bin/envoi_fiches_produits.php --appliquer   écrit, puis relit chaque fiche
 *   options : --plan=chemin.json      par défaut consultant/docs/fiches-noel/plan_fiches.json
 *             --remplacer             remplace aussi un texte déjà rempli et différent (sinon : sauté, signalé)
 *             --racine=/var/www/…     la racine du cockpit, quand le script arrive par l'entrée standard
 *             --rapport=chemin.json   écrit le détail du passage
 *
 * Prudence : le produit est relu avant d'écrire ; un nom qui ne correspond pas au plan est sauté ; un texte déjà là
 * n'est jamais écrasé sans --remplacer ; une écriture ne compte que si la relecture la montre. Aucun jeton affiché.
 *
 * Sortie : 0 tout bon ; 1 au moins un produit sauté, refusé ou non relu ; 2 compte admin indisponible ou plan illisible.
 */
$racine = dirname(__DIR__, 2);
foreach (array_slice($argv, 1) as $a) { if (str_starts_with($a, '--racine=')) { $racine = rtrim(substr($a, 9), '/'); } }
require $racine . '/shared/src/Db.php';
require $racine . '/shared/src/endpoints.php';
require $racine . '/shared/src/erp_api.php';

set_time_limit(0);
$args = array_slice($argv, 1);
$opt = static function (string $k) use ($args): ?string {
    foreach ($args as $a) { if (str_starts_with($a, '--' . $k . '=')) { return substr($a, strlen($k) + 3); } }
    return null;
};
$appliquer = in_array('--appliquer', $args, true);
$remplacer = in_array('--remplacer', $args, true);
$planFichier = $opt('plan') ?? $racine . '/consultant/docs/fiches-noel/plan_fiches.json';
$rapportFichier = $opt('rapport');
$dire = static function (string $m): void { fwrite(STDOUT, $m . "\n"); };

$plan = json_decode((string) @file_get_contents($planFichier), true);
if (!is_array($plan) || !is_array($plan['produits'] ?? null) || $plan['produits'] === []) {
    fwrite(STDERR, 'plan illisible : ' . $planFichier . "\n");
    exit(2);
}
foreach ($plan['produits'] as $p) {
    foreach (['information_1', 'information_2'] as $k) {
        $t = $p[$k] ?? null;
        if (!is_int($p['id'] ?? null) || !is_string($t) || trim($t) === '' || mb_strlen($t) > 1000) {
            fwrite(STDERR, 'plan invalide : produit ' . json_encode($p['id'] ?? null) . ', champ ' . $k . "\n");
            exit(2);
        }
    }
}
if (!ErpApi::disponible()) {
    fwrite(STDERR, "compte admin de l'ERP non configuré (cockpit, Paramètres › ERP) : rien n'est lu ni écrit.\n");
    exit(2);
}
$dire(($appliquer ? 'ÉCRITURE' : 'ESSAI À BLANC (rien n\'est écrit ; --appliquer pour écrire)') . ' — plan ' . ($plan['version'] ?? '?')
    . ', ' . count($plan['produits']) . ' produits');

$rapport = ['mode' => $appliquer ? 'appliquer' : 'essai à blanc', 'debut' => date('c'), 'produits' => []];
$bilan = ['ecrit' => 0, 'a_ecrire' => 0, 'deja' => 0, 'saute' => 0, 'refus' => 0, 'non_relu' => 0];

/** Nom comparable : minuscules, sans accents, tirets et espaces unifiés. */
$norm = static function (string $s): string {
    $s = mb_strtolower(strtr(trim($s), ['–' => '-', '—' => '-', '’' => "'"]));
    if (class_exists('Normalizer')) {
        $d = Normalizer::normalize($s, Normalizer::FORM_D);
        if (is_string($d)) { $s = preg_replace('/\p{Mn}+/u', '', $d) ?? $s; }
    }
    return trim(preg_replace('/[\s.]+/u', ' ', $s) ?? $s);
};
/** La fiche produit de l'API (objet à la racine ou sous `product`). */
$lire = static function (int $id): ?array {
    $r = ErpApi::get('/products/' . $id);
    if (!is_array($r)) { return null; }
    return is_array($r['product'] ?? null) ? $r['product'] : $r;
};
$texte = static fn ($v): string => is_string($v) ? trim($v) : '';

foreach ($plan['produits'] as $p) {
    $id = (int) $p['id'];
    $ligne = ['id' => $id, 'nom' => $p['nom'] ?? ''];
    $avant = $lire($id);
    if ($avant === null) {
        $bilan['refus']++;
        $ligne['etat'] = 'illisible : ' . (ErpApi::$lastError ?? '?');
        $dire('  ! ' . $id . ' ' . $ligne['etat']);
        $rapport['produits'][] = $ligne;
        continue;
    }
    $nomApi = (string) ($avant['name'] ?? $avant['base_name'] ?? '');
    $nomsApi = array_map($norm, array_filter([$avant['name'] ?? null, $avant['base_name'] ?? null], 'is_string'));
    if (($p['nom'] ?? '') !== '' && !in_array($norm((string) $p['nom']), $nomsApi, true)) {
        $bilan['saute']++;
        $ligne['etat'] = 'nom différent dans l\'API (« ' . $nomApi . ' ») : sauté';
        $dire('  ! ' . $id . ' ' . $ligne['etat']);
        $rapport['produits'][] = $ligne;
        continue;
    }
    $corps = [];
    $conflits = [];
    foreach (['information_1', 'information_2'] as $k) {
        $actuel = $texte($avant[$k] ?? null);
        if ($actuel === trim($p[$k])) { continue; }
        if ($actuel !== '' && !$remplacer) { $conflits[] = $k; continue; }
        $corps[$k] = trim($p[$k]);
    }
    $ligne['avant'] = ['information_1' => $avant['information_1'] ?? null, 'information_2' => $avant['information_2'] ?? null];
    if ($conflits !== []) {
        $bilan['saute']++;
        $ligne['etat'] = 'déjà rempli autrement (' . implode(', ', $conflits) . ') : sauté, --remplacer pour écraser';
        $dire('  ! ' . $id . ' ' . $nomApi . ' — ' . $ligne['etat']);
        $rapport['produits'][] = $ligne;
        continue;
    }
    if ($corps === []) {
        $bilan['deja']++;
        $ligne['etat'] = 'déjà en place';
        $dire('  = ' . $id . ' ' . $nomApi);
        $rapport['produits'][] = $ligne;
        continue;
    }
    $ligne['corps'] = $corps;
    if (!$appliquer) {
        $bilan['a_ecrire']++;
        $ligne['etat'] = 'à écrire';
        $dire('  → ' . $id . ' ' . $nomApi . ' : ' . implode(', ', array_keys($corps)));
        $rapport['produits'][] = $ligne;
        continue;
    }
    $w = ErpApi::ecrire('PATCH', '/products/' . $id, $corps);
    usleep(150_000);
    if ($w['erreur'] !== null) {
        $bilan['refus']++;
        $ligne['etat'] = 'refus : ' . $w['erreur'];
        $dire('  ! ' . $id . ' ' . $nomApi . ' — ' . $ligne['etat']);
        $rapport['produits'][] = $ligne;
        continue;
    }
    $apres = $lire($id);
    $relu = is_array($apres);
    foreach ($corps as $k => $v) { if (!$relu || $texte($apres[$k] ?? null) !== $v) { $relu = false; } }
    if ($relu) {
        $bilan['ecrit']++;
        $ligne['etat'] = 'écrit et relu';
        $dire('  ✓ ' . $id . ' ' . $nomApi);
    } else {
        $bilan['non_relu']++;
        $ligne['etat'] = 'écrit, mais la relecture ne le montre pas';
        $dire('  ? ' . $id . ' ' . $nomApi . ' — ' . $ligne['etat']);
    }
    $rapport['produits'][] = $ligne;
}

foreach (($plan['non_envoyes'] ?? []) as $n) {
    $dire('  · non envoyé : ' . ($n['id'] ?? '?') . ' ' . ($n['nom'] ?? '') . ' — ' . ($n['raison'] ?? ''));
}
$dire("\nBilan : " . implode(' · ', array_map(static fn ($k, $v) => $k . ' ' . $v, array_keys($bilan), $bilan)));
$rapport['bilan'] = $bilan;
$rapport['fin'] = date('c');
if ($rapportFichier !== null) {
    @file_put_contents($rapportFichier, json_encode($rapport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @chmod($rapportFichier, 0600);
    $dire('Rapport : ' . $rapportFichier);
}
exit(($bilan['saute'] + $bilan['refus'] + $bilan['non_relu']) > 0 ? 1 : 0);
