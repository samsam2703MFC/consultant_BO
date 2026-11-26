<?php
/**
 * Français et néerlandais bien séparés dans les documents (client, 26 nov. 2026) — LECTURE, aucune donnée personnelle.
 *
 * Charge l'API du CRM déployée en bibliothèque et dit :
 *  1. les textes du référentiel restés en français dans les guides NL (module Formations, TF Buddy, programme de
 *     fidélité, Guide pré-ouverture) — doc_nl_manquants(), la liste que l'écran Générer montre ;
 *  2. les intitulés des points du countdown (modèle et dossiers ouverts) sans néerlandais (intitulés seulement) ;
 *  3. les modèles de documents : version NL absente, lignes du texte NL qui ont l'air françaises et lignes du texte FR
 *     qui ont l'air néerlandaises (code du modèle + extrait du MODÈLE, jamais d'un document généré) ;
 *  4. les Conditions du contrat du réseau sans version NL (clés seulement) ;
 *  5. les pièces jointes des modèles : celles qui ne partent qu'en français.
 * Seule écriture possible : la reprise une fois des traductions fournies (doc_nl_semer), celle que le CRM fait de toute
 * façon au premier document NL.
 *   php /dev/stdin
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
if (!is_file("$api/index.php")) { echo "API du CRM introuvable ($api).\n"; exit(1); }
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
foreach (['formation', 'guides'] as $f) require_once "$api/lib/$f.php";
if (!function_exists('doc_nl_manquants')) { echo "  doc_nl_manquants introuvable : la version déployée ne la connaît pas encore.\n"; exit(0); }
$pdo = db();
$court = fn (string $t, int $n = 150) => mb_strlen($t) > $n ? mb_substr($t, 0, $n - 1) . '…' : $t;

echo "1. Textes du référentiel sans néerlandais (guides NL)\n";
try { $r = fmt_referentiel(); $m1 = (array) ($r['manquantsNl'] ?? []); } catch (Throwable $e) { $m1 = []; echo '  formation : ' . $e->getMessage() . "\n"; }
try { $g = gd_html('', 'nl'); $m2 = (array) ($g['manquants'] ?? []); } catch (Throwable $e) { $m2 = []; echo '  guides : ' . $e->getMessage() . "\n"; }
$tous = array_values(array_unique(array_merge($m1, $m2)));
echo '  ' . count($tous) . " texte(s)\n";
foreach ($tous as $t) echo '   · ' . $court($t) . "\n";

echo "\n2. Points du countdown sans néerlandais\n";
$titres = [];
try {
    foreach ($pdo->query('SELECT DISTINCT titre FROM crm_cdn_modele') as $x) $titres[trim((string) $x['titre'])] = 'modèle';
    foreach ($pdo->query('SELECT DISTINCT p.titre FROM crm_cdn_points p JOIN crm_cdn_projets j ON j.id = p.projet_id WHERE j.archive = 0') as $x) $titres[trim((string) $x['titre'])] ??= 'dossier';
} catch (Throwable $e) { echo '  ' . $e->getMessage() . "\n"; }
doc_nl_charger(array_keys($titres));
$sans = array_filter(array_keys($titres), fn ($t) => $t !== '' && preg_match('/\p{L}/u', $t) && (($GLOBALS['doc_nl_cache'][$t] ?? null) === null));
echo '  ' . count($titres) . ' intitulés, ' . count($sans) . " sans néerlandais\n";
foreach ($sans as $t) echo '   · [' . $titres[$t] . '] ' . $court($t) . "\n";

echo "\n3. Modèles de documents\n";
$FR = '/\b(le|la|les|des|du|est|sont|une|pour|avec|dans|qui|que|cette|ces|sur|par|aux|être|mois|annexe|contrat|franchisé|franchiseur|candidat)\b/iu';
$NL = '/\b(het|een|van|zijn|wordt|worden|door|voor|niet|deze|dit|bij|naar|ook|kan|moet|wij|uw|jaar|maanden|bijlage|overeenkomst|franchisenemer|franchisegever|kandidaat)\b/iu';
$EXCLU = "/Asima|sp\\. z o\\.o\\.|L[’']Atelier By|KRS|REGON|NIP|Gotham|\\{\\{/u";
$lignes = function (string $h): array {
    $h = (string) preg_replace('#<style.*?</style>#su', ' ', $h);
    $h = (string) preg_replace('/\{\{[^}]*\}\}/u', ' ', $h);
    $t = html_entity_decode(preg_replace('#<[^>]+>#u', "\n", $h), ENT_QUOTES, 'UTF-8');
    return array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/\s+/u', ' ', $l)), explode("\n", $t)), fn ($l) => mb_strlen($l) > 3));
};
$suspect = function (string $l, string $re) use ($EXCLU): bool {
    if (preg_match($EXCLU, $l)) return false;
    $n = preg_match_all($re, $l); $mots = max(1, count(preg_split('/\s+/u', $l)));
    return $n >= 2 && $n / $mots >= 0.12;
};
$sansNl = []; $nb = 0;
try {
    foreach ($pdo->query('SELECT code, name, body, body_nl FROM crm_doc_templates WHERE active = 1 ORDER BY id') as $t) {
        $nb++;
        $code = (string) ($t['code'] ?: ('#' . $t['name']));
        if (trim((string) $t['body_nl']) === '') {
            $sansNl[] = $code;
            // Le texte du MODÈLE (jamais un document généré) : à traduire.
            $txt = implode("\n", $lignes((string) $t['body']));
            echo "  ── $code (sans version NL) : nom « " . $t['name'] . " », " . mb_strlen($txt) . " caractères\n";
            foreach (explode("\n", mb_substr($txt, 0, 9000)) as $l) echo "     | $l\n";
            continue;
        }
        $h = [];
        foreach ($lignes((string) $t['body_nl']) as $l) if ($suspect($l, $FR)) $h[] = 'NL→fr : ' . $court($l);
        foreach ($lignes((string) $t['body']) as $l) if ($suspect($l, $NL)) $h[] = 'FR→nl : ' . $court($l);
        if ($h) { echo "  $code (" . count($h) . ")\n"; foreach (array_slice($h, 0, 8) as $x) echo "     $x\n"; }
    }
} catch (Throwable $e) { echo '  ' . $e->getMessage() . "\n"; }
echo "  $nb modèles actifs ; sans version NL : " . ($sansNl ? implode(', ', $sansNl) : 'aucun') . "\n";

echo "\n4. Conditions du contrat du réseau sans version NL\n";
try {
    $v = [];
    foreach ($pdo->query("SELECT var_key, valeur FROM crm_doc_termes WHERE portee = 'reseau'") as $x) $v[(string) $x['var_key']] = (string) $x['valeur'];
    $k = array_filter(array_keys($v), fn ($c) => !str_ends_with($c, '.nl') && !str_starts_with($c, 'reseau_dip') && preg_match('/\p{L}{3,}/u', $v[$c]) && trim((string) ($v[$c . '.nl'] ?? '')) === '');
    echo '  ' . count($k) . ' : ' . ($k ? implode(', ', $k) : '—') . "\n";
    foreach ($k as $c) echo "     $c = " . $court($v[$c], 300) . "\n";
    $mel = array_filter(array_keys($v), fn ($c) => str_ends_with($c, '.nl') && $suspect($v[$c], $FR));
    if ($mel) echo '  Versions NL qui ont l’air françaises : ' . implode(', ', $mel) . "\n";
    foreach ($mel as $c) echo "     $c = " . $court($v[$c], 300) . ' (FR : ' . $court($v[substr($c, 0, -3)] ?? '', 300) . ")\n";
} catch (Throwable $e) { echo '  ' . $e->getMessage() . "\n"; }

echo "\n5. Pièces jointes des modèles\n";
try {
    $q = $pdo->query("SELECT t.code, t.name, SUM(f.lang = 'fr') fr, SUM(f.lang = 'nl') nl, SUM(COALESCE(f.lang, '') = '') toutes FROM crm_template_files f JOIN crm_doc_templates t ON t.id = f.template_id GROUP BY t.id ORDER BY t.id");
    foreach ($q as $x) {
        $etat = (int) $x['fr'] > 0 && (int) $x['nl'] === 0 ? ' ⚠ seulement en français' : '';
        echo '  ' . ($x['code'] ?: $x['name']) . ' : FR ' . (int) $x['fr'] . ' · NL ' . (int) $x['nl'] . ' · toutes langues ' . (int) $x['toutes'] . "$etat\n";
    }
} catch (Throwable $e) { echo '  ' . $e->getMessage() . "\n"; }
