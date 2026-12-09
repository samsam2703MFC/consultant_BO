<?php
declare(strict_types=1);
/* Banc : les appels d'offres (Achats › Matières › Appels d'offres, panel/src/appels_offres.php, 04/12/2026) sans base et
 * sans boîte mail. La table `panel_appel_offre` vit dans banc-apo.json ; la boîte du magasin est dite reliée (adresse
 * FICTIVE) ; aucun e-mail ne part : chaque envoi est noté dans banc-apo-envois.json. GET /banc/appels-raz remet à zéro.
 * BANC_SANS_BOITE=1 : la boîte n'est pas reliée (le refus de l'envoi). */

function bancApoFichier(): string { return sys_get_temp_dir() . '/banc-apo.json'; }
function bancApoEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancApoFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $E = json_decode((string) @file_get_contents(bancApoFichier()), true);
    return is_array($E) ? $E : ['n' => 0, 't' => []];
}
function bancApoLignes(string $s, array $a): array
{
    $r = array_values(array_filter(bancApoEtat()['t'], static fn ($x) => (int) $x['shop_id'] === (int) $a[0]));
    usort($r, static fn ($x, $y) => $y['id'] <=> $x['id']);
    return $r;
}
function bancApoLigne(string $s, array $a): ?array
{
    if (str_contains($s, 'WHERE id = ? AND shop_id = ?')) { $x = bancApoEtat()['t'][(string) (int) $a[0]] ?? null; return $x !== null && (int) $x['shop_id'] === (int) $a[1] ? $x : null; }
    return bancApoLignes($s, $a)[0] ?? null;
}
function bancApoEcrit(string $s, array $a): int
{
    if (str_starts_with($s, 'CREATE TABLE')) { return 0; }
    $E = bancApoEtat();
    if (str_starts_with($s, 'INSERT INTO panel_appel_offre')) {
        $id = ++$E['n'];
        $E['t'][(string) $id] = ['id' => $id, 'shop_id' => $a[0], 'statut' => $a[1], 'objet' => $a[2], 'message' => $a[3], 'repondre_avant' => $a[4], 'lignes' => $a[5], 'destinataires' => $a[6], 'cree_par' => $a[7], 'cree_le' => $a[8], 'envoye_le' => null, 'clos_le' => null];
        bancApoEtat($E);
        return 1;
    }
    $n = count($a); $id = (string) (int) $a[$n - 2];
    if (!isset($E['t'][$id]) || (int) $E['t'][$id]['shop_id'] !== (int) $a[$n - 1]) { return 0; }
    if (str_starts_with($s, 'DELETE')) { unset($E['t'][$id]); }
    elseif (str_contains($s, 'SET objet = ?')) { [$E['t'][$id]['objet'], $E['t'][$id]['message'], $E['t'][$id]['repondre_avant'], $E['t'][$id]['lignes'], $E['t'][$id]['destinataires']] = $a; }
    elseif (str_contains($s, 'SET destinataires = ?')) { $E['t'][$id]['destinataires'] = $a[0]; }
    elseif (str_contains($s, "statut = 'envoye'")) { $E['t'][$id]['statut'] = 'envoye'; $E['t'][$id]['envoye_le'] ??= $a[0]; }
    elseif (str_contains($s, "statut = 'clos'")) { $E['t'][$id]['statut'] = 'clos'; $E['t'][$id]['clos_le'] = date('Y-m-d H:i:s'); }
    bancApoEtat($E);
    return 1;
}
/** La boîte mail du magasin, FICTIVE (sans BANC_IMAP : avec elle, la vraie boîte du banc, boite_banc.php). */
if (!getenv('BANC_IMAP')) {
function bmCompte(string $shop): ?array
{
    return getenv('BANC_SANS_BOITE') ? null : ['adresse' => 'gosselies@atelierby.example', 'nom' => 'L’Atelier By Gosselies', 'motDePasse' => '', 'utilisateur' => '', 'imap' => [], 'smtp' => []];
}
/** Aucun e-mail ne part du banc : l'envoi est noté. */
function bmEnvoyer(string $shop, array $c, array $a, array $cc, string $objet, string $texte, array $opts = []): array
{
    $f = sys_get_temp_dir() . '/banc-apo-envois.json';
    $J = json_decode((string) @file_get_contents($f), true) ?: [];
    $J[] = ['de' => $c['adresse'], 'a' => $a, 'objet' => $objet, 'texte' => $texte];
    file_put_contents($f, json_encode($J, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    return ['<banc-' . count($J) . '@atelierby.example>', null];
}
}
