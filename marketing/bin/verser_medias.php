#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Verse des vidéos et des photos, avec leurs étiquettes, dans la médiathèque de TF Buddy (27/12/2026, Sam : « Raclette à
 * taguer et exporter aussi vers la médiathèque, fais le full process »), avec le compte admin du cockpit (ErpApi).
 * Le plan (marketing/docs/medias/<nom>.json) donne le produit, la catégorie, les étiquettes communes et les fichiers.
 *   1. GET /products/{produit} : le nom doit être celui du plan, sinon rien n'est écrit ;
 *   2. GET /admin/media-library (toutes les pages du produit) : un titre déjà versé n'est pas renvoyé ;
 *   3. POST …/media-library/tags : seulement les étiquettes qui manquent ;
 *   4. POST …/media-library en multipart : fichier, titre, description, catégorie, profil (la forme acceptée le 12/12/2026 ;
 *      jamais `cutout`, refusé), et pour une vidéo son image (`poster`) et ses dimensions ;
 *   5. second POST avec `id` : les étiquettes et la saison ; relu à la fin.
 *
 *   php marketing/bin/verser_medias.php --plan=marketing/docs/medias/raclette.json               essai, rien n'est écrit
 *   php marketing/bin/verser_medias.php --plan=… --appliquer
 *
 * Sortie : 0 tout bon ; 1 un refus ou une relecture différente ; 2 rien de fait (compte, plan, fichier, produit).
 */
const VMD_MAX = 40 * 1024 * 1024;
const VMD_TYPES = ['mp4' => 'video/mp4', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

/** Ce qui manque au plan, ou null. `$racine` : le dossier d'où partent les chemins. */
function vmdPlanErreur(mixed $plan, string $racine): ?string
{
    if (!is_array($plan) || !is_int($plan['produit'] ?? null) || !is_string($plan['nom'] ?? null) || !is_string($plan['categorie'] ?? null)
        || !is_string($plan['dossier'] ?? null) || !is_array($plan['medias'] ?? null) || $plan['medias'] === []) {
        return 'produit, nom, categorie, dossier et medias sont requis';
    }
    $titres = [];
    foreach ($plan['medias'] as $i => $m) {
        $f = is_string($m['fichier'] ?? null) ? $m['fichier'] : '';
        if (!preg_match('#^[a-z0-9][a-z0-9-]*\.(mp4|jpg|png|webp)$#', $f)) { return 'média ' . ($i + 1) . ' : nom de fichier refusé'; }
        $titre = trim((string) ($m['titre'] ?? ''));
        if ($titre === '' || mb_strlen($titre) > 100 || mb_strlen((string) ($m['description'] ?? '')) > 300) { return $f . ' : titre (1 à 100) ou description (300 au plus)'; }
        if (isset($titres[vmdCle($titre)])) { return 'deux fois le titre « ' . $titre . ' »'; }
        $titres[vmdCle($titre)] = true;
        foreach (vmdEtiquettes($plan, $m) as $e) { if (mb_strlen($e) > 48) { return $f . ' : étiquette de plus de 48 signes'; } }
        $chemin = $racine . '/' . $plan['dossier'] . '/' . $f;
        if (!is_file($chemin)) { return $f . ' : fichier absent de ' . $plan['dossier']; }
        if (filesize($chemin) > VMD_MAX) { return $f . ' : plus de 40 Mo'; }
        if (str_ends_with($f, '.mp4') && !is_file(vmdAffiche($chemin))) { return $f . ' : son image ' . basename(vmdAffiche($chemin)) . ' manque'; }
    }
    return null;
}

/** L'image d'une vidéo, à côté d'elle : film.mp4 → film.poster.jpg. */
function vmdAffiche(string $chemin): string { return substr($chemin, 0, -4) . '.poster.jpg'; }

function vmdCle(string $s): string { return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $s))); }

/** Les étiquettes d'un média : celles du plan, puis les siennes, sans doublon. */
function vmdEtiquettes(array $plan, array $m): array
{
    $out = [];
    foreach ([...($plan['etiquettes'] ?? []), ...($m['etiquettes'] ?? [])] as $e) { $e = trim((string) $e); if ($e !== '') { $out[vmdCle($e)] ??= $e; } }
    return array_values($out);
}

/**
 * Le versement. `$api(methode, chemin, champs)` rend {code, corps, brut} ; `champs` null pour une lecture.
 * Rend {sortie, medias: [{fichier, etat, id}]}.
 */
function vmdVerser(array $plan, string $racine, bool $appliquer, callable $api, callable $dire): array
{
    $echec = static function (string $m) use ($dire): array { $dire($m); return ['sortie' => 2, 'medias' => []]; };
    $r = $api('GET', '/products/' . $plan['produit'], null);
    $p = $r['corps']['product'] ?? $r['corps']['data'] ?? $r['corps'] ?? [];
    if ($r['code'] !== 200 || vmdCle((string) ($p['name'] ?? '')) !== vmdCle($plan['nom'])) {
        return $echec('produit ' . $plan['produit'] . ' illisible ou autre nom dans TF Buddy (« ' . ($p['name'] ?? '?') . ' », HTTP ' . $r['code'] . ') : rien n\'est écrit');
    }
    $lire = static function () use ($api, $plan): ?array {
        $medias = []; $tags = []; $page = 1;
        do {
            $r = $api('GET', '/admin/media-library?product_id=' . $plan['produit'] . '&page=' . $page, null);
            $d = $r['corps']['data'] ?? null;
            if ($r['code'] !== 200 || !is_array($d) || !is_array($d['items'] ?? null)) { return null; }
            foreach ($d['items'] as $it) { $medias[vmdCle((string) ($it['title'] ?? ''))] = $it; }
            foreach (is_array($d['tags'] ?? null) ? $d['tags'] : [] as $t) { $tags[vmdCle((string) ($t['name'] ?? ''))] = (int) ($t['id'] ?? 0); }
        } while ($page++ < min(50, (int) ($d['pages'] ?? 1)));
        return [$medias, $tags];
    };
    $etat = $lire();
    if ($etat === null) { return $echec('médiathèque illisible : rien n\'est écrit'); }
    [$deja, $tags] = $etat;
    $dire('produit ' . $plan['produit'] . ' « ' . $p['name'] . ' » : ' . count($deja) . ' média(s) déjà dans la médiathèque');

    $sortie = 0; $faits = [];
    foreach ($plan['medias'] as $m) {
        $chemin = $racine . '/' . $plan['dossier'] . '/' . $m['fichier'];
        $etiquettes = vmdEtiquettes($plan, $m);
        $connu = $deja[vmdCle($m['titre'])] ?? null;
        $manque = $connu === null ? $etiquettes : array_values(array_filter($etiquettes, static fn ($e) => !in_array($tags[vmdCle($e)] ?? 0, array_map('intval', (array) ($connu['tag_ids'] ?? [])), true)));
        if ($connu !== null && $manque === []) {
            $dire('  ' . $m['fichier'] . ' : déjà versé (n° ' . (int) $connu['id'] . ')');
            $faits[] = ['fichier' => $m['fichier'], 'etat' => 'deja', 'id' => (int) $connu['id']];
            continue;
        }
        if (!$appliquer) {
            $dire('  ' . $m['fichier'] . ' : ' . ($connu === null ? 'à verser' : 'à étiqueter (n° ' . (int) $connu['id'] . ')') . ' « ' . $m['titre'] . ' » [' . implode(', ', $manque) . ']');
            $faits[] = ['fichier' => $m['fichier'], 'etat' => 'a_faire', 'id' => null];
            continue;
        }
        $profil = ['category' => $plan['categorie'], 'product_id' => $plan['produit'], 'usages' => $plan['usages'] ?? ['social']];
        $commun = ['title' => $m['titre'], 'description' => (string) ($m['description'] ?? ''), 'category' => $plan['categorie']];
        $id = (int) ($connu['id'] ?? 0);
        if ($id < 1) {
            $ext = pathinfo($chemin, PATHINFO_EXTENSION);
            $champs = $commun + ['file' => new CURLFile($chemin, VMD_TYPES[$ext], $m['fichier']), 'profile' => (string) json_encode($profil, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
            if ($ext === 'mp4') {
                [$l, $h] = getimagesize(vmdAffiche($chemin)) ?: [1080, 1920];
                $champs += ['poster' => new CURLFile(vmdAffiche($chemin), 'image/jpeg', basename(vmdAffiche($chemin))), 'video_width' => (string) $l, 'video_height' => (string) $h];
            }
            $r = $api('POST', '/admin/media-library', $champs);
            $id = (int) ($r['corps']['data']['id'] ?? 0);
            if ($r['code'] < 200 || $r['code'] >= 300 || $id < 1) {
                $sortie = 1;
                $dire('  ' . $m['fichier'] . ' : refusé, HTTP ' . $r['code'] . ' ' . mb_substr((string) $r['brut'], 0, 300));
                $faits[] = ['fichier' => $m['fichier'], 'etat' => 'refuse', 'id' => null];
                continue;
            }
            // Le même fichier était déjà là sous un autre titre : son classement est à quelqu'un, on n'y touche pas.
            if (($r['corps']['data']['duplicate'] ?? false) === true) {
                $dire('  ' . $m['fichier'] . ' : TF Buddy avait déjà ce fichier (n° ' . $id . '), classement gardé');
                $faits[] = ['fichier' => $m['fichier'], 'etat' => 'doublon', 'id' => $id];
                continue;
            }
        }
        // Les étiquettes : créées si elles manquent, posées toutes ensemble (TF Buddy remplace la liste ; celles déjà là restent).
        $ids = array_map('intval', (array) ($connu['tag_ids'] ?? []));
        foreach ($etiquettes as $e) {
            if (($tags[vmdCle($e)] ?? 0) < 1) {
                $t = $api('POST', '/admin/media-library/tags', ['name' => $e]);
                $tags[vmdCle($e)] = (int) ($t['corps']['data']['id'] ?? 0);
                if ($tags[vmdCle($e)] < 1) { $sortie = 1; $dire('  étiquette « ' . $e . ' » refusée, HTTP ' . $t['code']); continue; }
            }
            $ids[] = $tags[vmdCle($e)];
        }
        $champs = ['id' => (string) $id] + $commun;
        foreach (array_values(array_unique($ids)) as $i => $t) { $champs['tag_ids[' . $i . ']'] = (string) $t; }
        $saison = is_string($plan['saison'] ?? null) ? ['season' => $plan['saison']] : [];
        $champs['profile'] = (string) json_encode($profil + $saison, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $r = $api('POST', '/admin/media-library', $champs);
        $ok = $r['code'] >= 200 && $r['code'] < 300;
        if (!$ok) { $sortie = 1; }
        $dire('  ' . $m['fichier'] . ' : versé (n° ' . $id . ')' . ($ok ? ', étiqueté' : ' ; étiquettes refusées, HTTP ' . $r['code'] . ' ' . mb_substr((string) $r['brut'], 0, 300)));
        $faits[] = ['fichier' => $m['fichier'], 'etat' => $ok ? 'verse' : 'sans_etiquettes', 'id' => $id];
    }
    if (!$appliquer) { return ['sortie' => 0, 'medias' => $faits]; }

    $relu = $lire();
    foreach ($plan['medias'] as $i => $m) {
        if (in_array($faits[$i]['etat'], ['refuse', 'doublon'], true)) { continue; }
        $it = $relu[0][vmdCle($m['titre'])] ?? null;
        $manque = array_filter(vmdEtiquettes($plan, $m), static fn ($e) => !in_array($relu[1][vmdCle($e)] ?? 0, array_map('intval', (array) ($it['tag_ids'] ?? [])), true));
        if ($it === null || $manque !== []) { $sortie = 1; $dire('  relecture : « ' . $m['titre'] . ' » ' . ($it === null ? 'introuvable' : 'sans ' . implode(', ', $manque))); }
    }
    $dire($sortie === 0 ? 'relu : tout est dans la médiathèque avec ses étiquettes' : 'relu : des écarts, voir ci-dessus');
    return ['sortie' => $sortie, 'medias' => $faits];
}

if (defined('VMD_TEST')) { return; }

$racine = dirname(__DIR__, 2);
require $racine . '/shared/src/Db.php';
require $racine . '/shared/src/endpoints.php';
require $racine . '/shared/src/erp_api.php';
set_time_limit(0);
$dire = static function (string $m): void { fwrite(STDOUT, $m . "\n"); };
$planFichier = null;
foreach (array_slice($argv, 1) as $a) { if (str_starts_with($a, '--plan=')) { $planFichier = substr($a, 7); } }
$appliquer = in_array('--appliquer', $argv, true);
$plan = $planFichier === null ? null : json_decode((string) @file_get_contents(str_starts_with($planFichier, '/') ? $planFichier : $racine . '/' . $planFichier), true);
if (($e = vmdPlanErreur($plan, $racine)) !== null) { fwrite(STDERR, 'plan refusé : ' . $e . "\n"); exit(2); }
if (!ErpApi::disponible()) { fwrite(STDERR, "compte admin de TF Buddy non configuré (cockpit, Paramètres › ERP)\n"); exit(2); }

$api = static function (string $methode, string $chemin, ?array $champs): array {
    $envoyer = static function (string $jeton) use ($methode, $chemin, $champs): array {
        $ch = curl_init(ErpApi::config()['base'] . $chemin);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 180, CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $jeton]]);
        if ($methode === 'POST') { curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $champs]); }
        $brut = curl_exec($ch);
        $r = ['code' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'corps' => json_decode((string) $brut, true), 'brut' => $brut === false ? curl_error($ch) : (string) $brut];
        curl_close($ch);
        return $r;
    };
    $jeton = ErpApi::jetonSonde();
    if ($jeton === null) { return ['code' => 0, 'corps' => null, 'brut' => 'jeton admin indisponible']; }
    $r = $envoyer($jeton);
    return $r['code'] === 401 && ($jeton = ErpApi::jetonSonde(true)) !== null ? $envoyer($jeton) : $r;
};
$dire(($appliquer ? 'ÉCRITURE' : 'ESSAI (rien n\'est écrit)') . ' : ' . $planFichier . ', ' . count($plan['medias']) . ' média(s)');
exit(vmdVerser($plan, $racine, $appliquer, $api, $dire)['sortie']);
