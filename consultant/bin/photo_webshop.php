#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Met un produit en ligne sur le webshop avec sa photo, et verse cette photo dans la médiathèque de TF Buddy
 * (12/12/2026, Sam : « Canneloni ricotta epinard, à mettre online webshop et sur la médiathèque », puis « rajoute aussi
 * les info 1 et 2 si pas visible »), avec le compte admin du cockpit (ErpApi, Paramètres › ERP). Pour chaque produit du plan :
 *   1. GET /products/{id} : le nom doit être celui du plan, sinon rien n'est écrit pour lui ;
 *   2. information_1 (FR) / information_2 (NL) : écrits seulement s'ils sont vides (PATCH /products/{id}), jamais par-dessus ;
 *   3. la photo du webshop : POST /products/{id}/webshop-image {photo_base64} (TF Buddy la recadre en WebP carré),
 *      seulement si le produit n'en a pas (--remplacer-photo pour en changer) ; relue par GET …/webshop-image ;
 *   4. webshop_active = 1 (PATCH /products/{id}), relu ; le produit vaut pour les quatre magasins, il ne paraît au
 *      webshop que là où il est en vente ;
 *   5. la médiathèque : POST /admin/media-library en multipart (fichier, titre, description, catégorie, profil), sauf si
 *      un média de ce produit y est déjà. Refusé (422), un second envoi part avec le fichier et le titre seuls : la
 *      réponse entière est gardée, pour comprendre le refus MEDIA_INVALID du versement du Marketing (10–11/12/2026) ;
 *      s'il passe, le classement est posé ensuite par POST avec `id` (sans fichier).
 *
 *   php consultant/bin/photo_webshop.php --plan=consultant/docs/produits/photos/cannelloni-ricotta-epinards.json   essai
 *   php consultant/bin/photo_webshop.php --plan=… --appliquer        écrit, relit
 *   options : --remplacer-photo   --sans-mediatheque   --racine=/var/www/…   --rapport=chemin.json
 *
 * Sortie : 0 tout bon ; 1 un refus ou une relecture différente ; 2 rien de lu (compte, plan, photo).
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
$remplacerPhoto = in_array('--remplacer-photo', $args, true);
$sansMediatheque = in_array('--sans-mediatheque', $args, true);
$planFichier = $opt('plan');
$rapportFichier = $opt('rapport');
$dire = static function (string $m): void { fwrite(STDOUT, $m . "\n"); };
$chemin = static fn (string $p): string => str_starts_with($p, '/') ? $p : $racine . '/' . $p;

if ($planFichier === null) { fwrite(STDERR, "--plan= manquant\n"); exit(2); }
$plan = json_decode((string) @file_get_contents($chemin($planFichier)), true);
if (!is_array($plan) || !is_array($plan['produits'] ?? null) || $plan['produits'] === []) {
    fwrite(STDERR, 'plan illisible : ' . $planFichier . "\n");
    exit(2);
}
foreach ($plan['produits'] as $p) {
    $photo = is_string($p['photo_webshop'] ?? null) ? $chemin($p['photo_webshop']) : '';
    if (!is_int($p['id'] ?? null) || !is_string($p['nom'] ?? null) || $photo === '' || !is_file($photo)) {
        fwrite(STDERR, 'plan invalide (id, nom, photo_webshop) : produit ' . json_encode($p['id'] ?? null) . "\n");
        exit(2);
    }
    $m = $p['mediatheque'] ?? null;
    if ($m !== null && (!is_string($m['fichier'] ?? null) || !is_file($chemin($m['fichier'])) || !is_string($m['title'] ?? null))) {
        fwrite(STDERR, 'plan invalide (mediatheque : fichier, title) : produit ' . $p['id'] . "\n");
        exit(2);
    }
}
if (!ErpApi::disponible()) {
    fwrite(STDERR, "compte admin de l'ERP non configuré (cockpit, Paramètres › ERP) : rien n'est lu ni écrit.\n");
    exit(2);
}
$dire(($appliquer ? 'ÉCRITURE' : 'ESSAI À BLANC (rien n\'est écrit)') . ' — plan ' . ($plan['version'] ?? '?') . ', '
    . count($plan['produits']) . ' produit(s)');

$rapport = ['mode' => $appliquer ? 'appliquer' : 'essai à blanc', 'debut' => date('c'), 'plan' => $planFichier, 'produits' => []];
$sortie = 0;

/** Nom comparable : minuscules, sans accents, signes unifiés. */
$norm = static function (string $s): string {
    $s = mb_strtolower(trim($s));
    if (class_exists('Normalizer')) {
        $d = Normalizer::normalize($s, Normalizer::FORM_D);
        if (is_string($d)) { $s = preg_replace('/\p{Mn}+/u', '', $d) ?? $s; }
    }
    return trim(preg_replace('/[^a-z0-9]+/u', ' ', $s) ?? $s);
};
$fiche = static function (int $id): ?array {
    $r = ErpApi::get('/products/' . $id);
    if (!is_array($r)) { return null; }
    return is_array($r['product'] ?? null) ? $r['product'] : (is_array($r['data'] ?? null) && isset($r['data']['id']) ? $r['data'] : $r);
};
$imageWebshop = static function (int $id): array {
    $r = ErpApi::sondeGet('/products/' . $id . '/webshop-image');
    $img = $r['corps']['image'] ?? $r['corps']['data']['image'] ?? null;
    return ['code' => $r['code'], 'image' => is_array($img) ? $img : null, 'erreur' => $r['erreur'] ?? null];
};
$texte = static fn ($v): string => is_string($v) ? trim($v) : '';

/** POST multipart vers TF Buddy (médiathèque) : {code, corps, brut}. Un 401 déclenche une reconnexion. */
$multipart = static function (string $path, array $champs) : array {
    $envoyer = static function (string $tok) use ($path, $champs): array {
        $ch = curl_init(ErpApi::config()['base'] . $path);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $champs, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $tok]]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) { return ['code' => 0, 'corps' => null, 'brut' => 'injoignable : ' . $err]; }
        return ['code' => $code, 'corps' => json_decode((string) $raw, true), 'brut' => mb_substr((string) $raw, 0, 2000)];
    };
    $tok = ErpApi::jetonSonde();
    if ($tok === null) { return ['code' => 0, 'corps' => null, 'brut' => 'jeton admin indisponible']; }
    $r = $envoyer($tok);
    if ($r['code'] === 401 && ($tok = ErpApi::jetonSonde(true)) !== null) { $r = $envoyer($tok); }
    return $r;
};

foreach ($plan['produits'] as $p) {
    $id = (int) $p['id'];
    $ligne = ['id' => $id, 'nom' => $p['nom'], 'etapes' => []];
    $noter = static function (string $etape, string $etat, array $plus = []) use (&$ligne, $dire, $id): void {
        $ligne['etapes'][$etape] = ['etat' => $etat] + $plus;
        $dire('  ' . $id . ' · ' . $etape . ' : ' . $etat);
    };

    // 1. La fiche, et son nom.
    $avant = $fiche($id);
    if ($avant === null) {
        $sortie = 1;
        $noter('fiche', 'illisible : ' . (ErpApi::$lastError ?? 'réponse vide'));
        $rapport['produits'][] = $ligne;
        continue;
    }
    $noms = array_map($norm, array_filter([$avant['name'] ?? null, $avant['base_name'] ?? null], 'is_string'));
    if (!in_array($norm($p['nom']), $noms, true)) {
        $sortie = 1;
        $noter('fiche', 'nom différent dans TF Buddy (« ' . ($avant['name'] ?? '?') . ' ») : rien n\'est écrit pour ce produit');
        $rapport['produits'][] = $ligne;
        continue;
    }
    $noter('fiche', 'lue (« ' . ($avant['name'] ?? '') . ' », webshop ' . (int) ($avant['webshop_active'] ?? 0) . ')');

    // 2. Les textes de la fiche : écrits seulement s'ils sont vides.
    $corps = [];
    foreach (['information_1', 'information_2'] as $k) {
        if ($texte($avant[$k] ?? null) === '' && $texte($p[$k] ?? null) !== '') { $corps[$k] = $texte($p[$k]); }
    }
    if ($corps === []) {
        $vides = array_filter(['information_1', 'information_2'], static fn ($k) => $texte($avant[$k] ?? null) === '');
        $noter('textes', $vides === [] ? 'déjà remplis (FR et NL), gardés tels quels' : 'vides et absents du plan : ' . implode(', ', $vides));
        if ($vides !== []) { $sortie = 1; }
    } elseif (!$appliquer) {
        $noter('textes', 'à écrire : ' . implode(', ', array_keys($corps)));
    } else {
        $w = ErpApi::ecrire('PATCH', '/products/' . $id, $corps);
        $relu = $fiche($id) ?? [];
        $ok = $w['erreur'] === null;
        foreach ($corps as $k => $v) { $ok = $ok && $texte($relu[$k] ?? null) === $v; }
        if (!$ok) { $sortie = 1; }
        $noter('textes', $ok ? 'écrits et relus : ' . implode(', ', array_keys($corps)) : 'refus ou relecture différente : ' . ($w['erreur'] ?? 'relecture'));
    }

    // 3. La photo du webshop.
    $img = $imageWebshop($id);
    $photo = (string) file_get_contents($chemin($p['photo_webshop']));
    $infoPhoto = @getimagesizefromstring($photo);
    $format = is_array($infoPhoto) ? $infoPhoto[0] . '×' . $infoPhoto[1] . ' ' . ($infoPhoto['mime'] ?? '?') . ', ' . round(strlen($photo) / 1024) . ' Kio' : '?';
    if ($img['code'] !== 200) {
        $sortie = 1;
        $noter('photo', 'lecture de la photo actuelle refusée : ' . ($img['erreur'] ?? 'HTTP ' . $img['code']));
    } elseif ($img['image'] !== null && !$remplacerPhoto) {
        $noter('photo', 'déjà une photo (' . ($img['image']['url'] ?? '?') . ') : gardée, --remplacer-photo pour la changer');
    } elseif (!$appliquer) {
        $noter('photo', ($img['image'] === null ? 'aucune photo : à envoyer' : 'à remplacer') . ' (' . $format . ')');
    } else {
        $w = ErpApi::ecrire('POST', '/products/' . $id . '/webshop-image', ['photo_base64' => base64_encode($photo)]);
        $relu = $imageWebshop($id);
        $ok = $w['erreur'] === null && $relu['image'] !== null
            && ($img['image'] === null || ($relu['image']['attachment_id'] ?? null) !== ($img['image']['attachment_id'] ?? null));
        if (!$ok) { $sortie = 1; }
        $noter('photo', $ok ? 'envoyée et relue : ' . ($relu['image']['url'] ?? '?') . ' (' . ($relu['image']['mime_type'] ?? '?') . ', '
            . round((int) ($relu['image']['size_bytes'] ?? 0) / 1024) . ' Kio)' : 'refus ou relecture vide : ' . ($w['erreur'] ?? 'relecture'),
            ['image' => $relu['image']]);
    }

    // 4. En ligne sur le webshop.
    if ((int) ($avant['webshop_active'] ?? 0) === (int) ($p['webshop_active'] ?? 1)) {
        $noter('webshop', 'déjà ' . ((int) $avant['webshop_active'] === 1 ? 'en ligne' : 'hors ligne'));
    } elseif (!$appliquer) {
        $noter('webshop', 'à mettre en ligne (webshop_active 0 → ' . (int) ($p['webshop_active'] ?? 1) . ')');
    } else {
        $w = ErpApi::ecrire('PATCH', '/products/' . $id, ['webshop_active' => (int) ($p['webshop_active'] ?? 1)]);
        $relu = $fiche($id) ?? [];
        $ok = $w['erreur'] === null && (int) ($relu['webshop_active'] ?? -1) === (int) ($p['webshop_active'] ?? 1);
        if (!$ok) { $sortie = 1; }
        $noter('webshop', $ok ? 'en ligne (relu)' : 'refus ou relecture différente : ' . ($w['erreur'] ?? 'relecture'));
    }

    // 5. La médiathèque.
    $m = $p['mediatheque'] ?? null;
    if ($m === null || $sansMediatheque) {
        $noter('mediatheque', 'non demandée');
    } else {
        $liste = ErpApi::sondeGet('/admin/media-library?product_id=' . $id);
        $items = $liste['corps']['data'] ?? $liste['corps']['items'] ?? [];
        $items = is_array($items) ? array_values(array_filter($items, static fn ($it) => is_array($it)
            && (int) ($it['product_id'] ?? $it['profile']['product_id'] ?? 0) === $id)) : [];
        if ($liste['code'] !== 200) {
            $noter('mediatheque', 'liste illisible (' . ($liste['erreur'] ?? 'HTTP ' . $liste['code']) . ') : envoi tenté quand même');
        }
        if ($items !== []) {
            $noter('mediatheque', 'déjà un média de ce produit (n° ' . implode(', ', array_map(static fn ($it) => (int) ($it['id'] ?? 0), $items)) . ')');
        } elseif (!$appliquer) {
            $noter('mediatheque', 'à verser : « ' . $m['title'] . ' », catégorie ' . ($m['category'] ?? '—'));
        } else {
            $fichier = $chemin($m['fichier']);
            $mime = (string) (mime_content_type($fichier) ?: 'application/octet-stream');
            $profil = is_array($m['profile'] ?? null) ? $m['profile'] : [];
            $complet = ['file' => new CURLFile($fichier, $mime, basename($fichier)), 'title' => $m['title']];
            if (is_string($m['description'] ?? null)) { $complet['description'] = $m['description']; }
            if (is_string($m['category'] ?? null)) { $complet['category'] = $m['category']; }
            if ($profil !== []) { $complet['profile'] = (string) json_encode($profil, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
            $essais = [];
            $r = $multipart('/admin/media-library', $complet);
            $essais[] = ['envoi' => 'complet', 'champs' => array_keys($complet), 'code' => $r['code'], 'reponse' => $r['brut']];
            $mediaId = (int) ($r['corps']['data']['id'] ?? 0);
            if ($mediaId < 1 && $r['code'] === 422) {
                $r = $multipart('/admin/media-library', ['file' => new CURLFile($fichier, $mime, basename($fichier)), 'title' => $m['title']]);
                $essais[] = ['envoi' => 'fichier et titre seuls', 'code' => $r['code'], 'reponse' => $r['brut']];
                $mediaId = (int) ($r['corps']['data']['id'] ?? 0);
                if ($mediaId > 0) {
                    $classement = array_diff_key($complet, ['file' => 1]) + ['id' => (string) $mediaId];
                    $c = $multipart('/admin/media-library', $classement);
                    $essais[] = ['envoi' => 'classement (id ' . $mediaId . ')', 'champs' => array_keys($classement), 'code' => $c['code'], 'reponse' => $c['brut']];
                }
            }
            foreach ($essais as $e) { $dire('      ' . $e['envoi'] . ' → HTTP ' . $e['code'] . ' ' . preg_replace('/\s+/', ' ', mb_substr((string) $e['reponse'], 0, 400))); }
            if ($mediaId < 1) { $sortie = 1; }
            $noter('mediatheque', $mediaId > 0 ? 'versé (média n° ' . $mediaId . ($r['corps']['data']['duplicate'] ?? false ? ', déjà présent chez TF Buddy' : '') . ')'
                : 'refusé (détail ci-dessus)', ['essais' => $essais]);
        }
    }
    $rapport['produits'][] = $ligne;
}

$rapport['fin'] = date('c');
$rapport['sortie'] = $sortie;
if ($rapportFichier !== null) {
    @file_put_contents($rapportFichier, json_encode($rapport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @chmod($rapportFichier, 0600);
    $dire('Rapport : ' . $rapportFichier);
}
$dire('Sortie : ' . $sortie);
exit($sortie);
