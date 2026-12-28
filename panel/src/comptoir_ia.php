<?php
declare(strict_types=1);

/**
 * La caméra du comptoir : l'image et sa lecture par l'IA (28/12/2026). Le recadrage sur un bac, la comparaison de deux
 * photos, le comptage d'un bac, et la proposition de mappage (quels produits sur la photo, où). L'appel part de
 * Anthropic::lireImages (shared/src/anthropic.php) : clé dans erp_cles, modèle des Paramètres sauf réglage du module.
 */

const CAM_OCTETS_MAX = 12582912;     // 12 Mo par photo
const CAM_PIXELS_MAX = 25000000;     // une image plus grande est refusée avant d'être ouverte
const CAM_COTE_IA = 1568;            // le plus grand côté envoyé à l'IA
const CAM_GRILLE = 32;               // l'empreinte : 32 × 32 niveaux de gris
const CAM_RAISONS = ['trop_cuit' => 'trop cuits', 'pas_assez_cuit' => 'pas assez cuits', 'abime' => 'abîmés',
    'mauvais_produit' => 'mauvais produit dans le bac', 'mal_presente' => 'mal présentés'];

/** Une photo reçue → image GD, ou null : trop lourde, trop grande, pas une image. */
function camImage(string $bin): ?GdImage
{
    if (strlen($bin) < 64 || strlen($bin) > CAM_OCTETS_MAX) { return null; }
    $t = @getimagesizefromstring($bin);
    if (!is_array($t) || !in_array($t[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) { return null; }
    if ($t[0] < 64 || $t[1] < 64 || $t[0] * $t[1] > CAM_PIXELS_MAX) { return null; }
    $im = @imagecreatefromstring($bin);
    return $im instanceof GdImage ? $im : null;
}

/** Une zone valable : x, y, l, h en parts de l'image (0 à 1), au moins 3 % de côté ; null sinon. */
function camZone(mixed $z): ?array
{
    if (!is_array($z)) { return null; }
    $o = [];
    foreach (['x', 'y', 'l', 'h'] as $k) { if (!isset($z[$k]) || !is_numeric($z[$k])) { return null; } $o[$k] = round((float) $z[$k], 4); }
    if ($o['x'] < 0 || $o['y'] < 0 || $o['l'] < 0.03 || $o['h'] < 0.03 || $o['x'] + $o['l'] > 1.0005 || $o['y'] + $o['h'] > 1.0005) { return null; }
    return $o;
}

/** Le bac seul, réduit à la taille utile. */
function camRecadre(GdImage $im, array $z): GdImage
{
    $w = imagesx($im); $h = imagesy($im);
    $x = (int) round($z['x'] * $w); $y = (int) round($z['y'] * $h);
    $l = max(1, min($w - $x, (int) round($z['l'] * $w))); $k = max(1, min($h - $y, (int) round($z['h'] * $h)));
    $f = min(1.0, CAM_COTE_IA / max($l, $k));
    $o = imagecreatetruecolor(max(1, (int) round($l * $f)), max(1, (int) round($k * $f)));
    imagecopyresampled($o, $im, 0, 0, $x, $y, imagesx($o), imagesy($o), $l, $k);
    return $o;
}

function camJpeg(GdImage $im, int $q = 85): string
{
    ob_start(); imagejpeg($im, null, $q);
    return (string) ob_get_clean();
}

/** L'empreinte d'un bac : ses niveaux de gris sur une petite grille, en hexadécimal. */
function camEmpreinte(GdImage $im): string
{
    $p = imagecreatetruecolor(CAM_GRILLE, CAM_GRILLE);
    imagecopyresampled($p, $im, 0, 0, 0, 0, CAM_GRILLE, CAM_GRILLE, imagesx($im), imagesy($im));
    $s = '';
    for ($y = 0; $y < CAM_GRILLE; $y++) {
        for ($x = 0; $x < CAM_GRILLE; $x++) { $c = imagecolorat($p, $x, $y); $s .= chr((int) round((($c >> 16 & 255) * 299 + ($c >> 8 & 255) * 587 + ($c & 255) * 114) / 1000)); }
    }
    return bin2hex($s);
}

/** La luminosité moyenne d'une empreinte (0 à 255). */
function camLumiere(string $e): float
{
    $o = array_values((array) unpack('C*', (string) hex2bin($e)));
    return $o === [] ? 0.0 : array_sum($o) / count($o);
}

/**
 * Deux empreintes montrent-elles le même bac ? La lumière du jour change d'un bloc : elle est retirée. Une pièce prise ou
 * ajoutée change fort quelques cases : une seule suffit à dire « différent ». Dans le doute, l'IA relit.
 */
function camPareil(string $a, string $b): bool
{
    if ($a === '' || strlen($a) !== strlen($b)) { return false; }
    $x = array_values((array) unpack('C*', (string) hex2bin($a))); $y = array_values((array) unpack('C*', (string) hex2bin($b)));
    $n = count($x); $d = (array_sum($x) - array_sum($y)) / $n;
    if (abs($d) > 25) { return false; }
    for ($i = 0; $i < $n; $i++) { if (abs($x[$i] - $y[$i] - $d) > 12) { return false; } }
    return true;
}

function camBlocImage(string $bin): array
{
    return ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => base64_encode($bin)]];
}

function camSchemaCompte(): array
{
    $b = ['type' => 'boolean'];
    return ['type' => 'object', 'additionalProperties' => false,
        'required' => ['lisible', 'bac_cache', 'personne_visible', 'quantite', 'empile', 'confiance', 'visuel', 'raison', 'note'],
        'properties' => ['lisible' => $b, 'bac_cache' => $b, 'personne_visible' => $b, 'quantite' => ['type' => 'integer'], 'empile' => $b,
            'confiance' => ['type' => 'string', 'enum' => ['haute', 'moyenne', 'faible']],
            'visuel' => ['type' => 'string', 'enum' => ['conforme', 'a_revoir']],
            'raison' => ['type' => 'string', 'enum' => array_merge(['aucune'], array_keys(CAM_RAISONS))],
            'note' => ['type' => 'string']]];
}

/** Le comptage d'un bac. `$refs` : les exemples de la bibliothèque (camExemples). Rend ['lecture' => …|null, 'erreur', 'modele', 'usage']. */
function camCompter(string $jpeg, string $produit, array $refs, string $modele = ''): array
{
    $c = [];
    foreach ($refs as $i => $r) {
        $c[] = ['type' => 'text', 'text' => 'Exemple ' . ($i + 1) . ', vérifié à la main : ' . $r['nombre'] . ' pièce(s), ' . ($r['visuel'] === 'a_revoir' ? 'à revoir (' . $r['raison'] . ')' : 'conforme') . '.'];
        $c[] = camBlocImage($r['bin']);
    }
    $c[] = ['type' => 'text', 'text' => 'Photo à lire :'];
    $c[] = camBlocImage($jpeg);
    $c[] = ['type' => 'text', 'text' => 'Une caméra fixe photographie un bac du comptoir d’une boulangerie. Produit attendu : « ' . $produit . " ».\n"
        . "Compte les pièces entières de ce produit présentes dans le bac de la photo à lire (pas dans les exemples).\n"
        . "- quantite : parcours le bac rangée par rangée et compte chaque pièce une fois. Une pièce en partie cachée par une autre compte si tu en vois assez pour être sûr qu’elle est là. Ne compte ni les miettes, ni les reflets, ni les pièces d’un bac voisin. Un bac vide vaut 0 et reste lisible.\n"
        . "- empile : vrai si des pièces peuvent être cachées dessous ; quantite est alors ce que tu vois, sans rien ajouter.\n"
        . "- bac_cache : vrai si une main, un plateau ou une personne couvre une partie du bac.\n"
        . "- personne_visible : vrai si on voit un visage ou un corps reconnaissable (une main seule ne compte pas).\n"
        . "- lisible : faux si le flou, l’obscurité ou un reflet empêche de compter.\n"
        . "- confiance : haute si tu recompterais le même nombre, moyenne à une ou deux pièces près, faible sinon.\n"
        . "- visuel : compare la cuisson et la présentation aux exemples. a_revoir seulement pour un défaut net sur plusieurs pièces ; raison dit lequel, sinon « aucune ». Sans exemple, juge seulement ce qui est évident. Un bac vide ou peu rempli est conforme.\n"
        . '- note : une phrase courte en français sur ce que tu vois, sans décrire de personne.'];
    $r = Anthropic::lireImages($c, camSchemaCompte(), $modele);
    $l = $r['json'];
    if ($l !== null && (!is_int($l['quantite'] ?? null) || !is_bool($l['lisible'] ?? null) || !is_bool($l['personne_visible'] ?? null))) { return ['lecture' => null, 'erreur' => 'réponse non exploitable de l’IA'] + $r; }
    if ($l !== null) {
        if ($l['raison'] === 'aucune' || $l['visuel'] !== 'a_revoir') { $l['raison'] = ''; }
        if ($l['raison'] === '') { $l['visuel'] = 'conforme'; }
        $l['note'] = mb_substr(trim((string) $l['note']), 0, 300);
    }
    return ['lecture' => $l, 'erreur' => $r['erreur'], 'modele' => $r['modele'], 'usage' => $r['usage']];
}

/**
 * La proposition de mappage : sur la photo de réglage, chaque bac, sa zone et le produit du catalogue qu'il contient.
 * `$catalogue` : [pid => nom]. Un numéro absent du catalogue est écarté : le siège choisit. Rien n'est enregistré ici.
 */
function camProposer(string $jpeg, array $catalogue, string $modele = ''): array
{
    $n = ['type' => 'integer'];
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['bacs'], 'properties' => ['bacs' => ['type' => 'array', 'items' => [
        'type' => 'object', 'additionalProperties' => false, 'required' => ['vu', 'produit_id', 'gauche', 'haut', 'droite', 'bas', 'quantite', 'confiance'],
        'properties' => ['vu' => ['type' => 'string'], 'produit_id' => $n, 'gauche' => $n, 'haut' => $n, 'droite' => $n, 'bas' => $n, 'quantite' => $n,
            'confiance' => ['type' => 'string', 'enum' => ['haute', 'moyenne', 'faible']]]]]]];
    $liste = '';
    foreach ($catalogue as $pid => $nom) { $liste .= $pid . ' : ' . str_replace(["\n", "\r"], ' ', (string) $nom) . "\n"; }
    $r = Anthropic::lireImages([camBlocImage($jpeg), ['type' => 'text', 'text' => 'Photo du comptoir d’une boulangerie, prise par une caméra fixe. Repère chaque bac, plateau ou panier qui contient un seul produit.'
        . "\nPour chacun :\n- vu : le produit que tu vois, en quelques mots ;\n- produit_id : son numéro dans le catalogue ci-dessous, ou 0 si aucun ne correspond avec certitude (ne devine pas) ;\n"
        . "- gauche, haut, droite, bas : le rectangle qui contient tout le bac, en millièmes de la largeur et de la hauteur de l’image (0 à 1000) ;\n- quantite : les pièces visibles ;\n- confiance.\n"
        . "Douze bacs au plus, les plus nets.\n\nCatalogue :\n" . $liste]], $schema, $modele, 8000);
    if ($r['json'] === null) { return ['bacs' => null, 'erreur' => $r['erreur'], 'usage' => $r['usage']]; }
    $o = [];
    foreach (array_slice((array) ($r['json']['bacs'] ?? []), 0, 12) as $b) {
        $x = max(0, min(1000, (int) ($b['gauche'] ?? 0))); $y = max(0, min(1000, (int) ($b['haut'] ?? 0)));
        $z = camZone(['x' => $x / 1000, 'y' => $y / 1000, 'l' => (min(1000, (int) ($b['droite'] ?? 0)) - $x) / 1000, 'h' => (min(1000, (int) ($b['bas'] ?? 0)) - $y) / 1000]);
        if ($z === null) { continue; }
        $pid = (int) ($b['produit_id'] ?? 0);
        $o[] = ['vu' => mb_substr((string) ($b['vu'] ?? ''), 0, 80), 'produit' => isset($catalogue[$pid]) ? $pid : null, 'produitNom' => $catalogue[$pid] ?? null,
            'zone' => $z, 'quantite' => max(0, (int) ($b['quantite'] ?? 0)), 'confiance' => (string) ($b['confiance'] ?? 'faible')];
    }
    return ['bacs' => $o, 'erreur' => null, 'usage' => $r['usage']];
}
