#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * L'adresse publiée du cockpit (pil_api_url, erpPublierAdresse) : seule une requête faite au cockpit lui-même la
 * publie. Les pages Formation (/formation/) et Commercial (/commercial/) ont leur propre alias vers la même API
 * (« api/cockpit » relatif) : avant le 12/12/2026, chacune réécrivait pil_api_url à son nom, et le lien du SMS de
 * connexion (/connexion/) et le portail Pilotage des autres portails menaient à une page 404.
 *
 *   php shared/bin/tests_adresse_cockpit.php
 */

$GLOBALS['ecrit'] = [];
final class Db
{
    public static function exec(string $q, array $p = []): int
    {
        if (str_starts_with(trim($q), 'INSERT INTO erp_cles')) { $GLOBALS['ecrit'][$p[0]] = $p[1]; }
        return 0;
    }
    public static function rows(string $q, array $p = []): array
    {
        $out = [];
        foreach ($GLOBALS['ecrit'] as $k => $v) { $out[] = ['cle' => $k, 'valeur' => $v]; }
        return $out;
    }
    public static function row(string $q, array $p = []): ?array { return null; }
}

require __DIR__ . '/../src/erp_cles.php';

$fautes = 0;
function verifier(string $nom, mixed $vu, mixed $attendu): void
{
    global $fautes;
    $ok = $vu === $attendu;
    if (!$ok) { $fautes++; }
    echo ($ok ? 'ok   ' : 'FAUX ') . $nom . ($ok ? '' : ' — vu ' . var_export($vu, true) . ', attendu ' . var_export($attendu, true)) . "\n";
}

function requete(string $chemin): string
{
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['HTTP_HOST'] = 'atelierby.be';
    $_SERVER['REQUEST_URI'] = $chemin;
    erpPublierAdresse();
    erpCle('');
    return erpCle('pil_api_url');
}

verifier('le cockpit publie son adresse', requete('/consulant_bo/api/cockpit/acces/moi'), 'https://atelierby.be/consulant_bo/api/cockpit');
verifier('la page Commercial ne la réécrit pas', requete('/commercial/api/cockpit/commercial/produits'), 'https://atelierby.be/consulant_bo/api/cockpit');
verifier('la page Formation ne la réécrit pas', requete('/formation/api/cockpit/formation/ref'), 'https://atelierby.be/consulant_bo/api/cockpit');
verifier('Troop non plus', requete('/trooper/api/cockpit/acces/moi'), 'https://atelierby.be/consulant_bo/api/cockpit');
$GLOBALS['ecrit'] = [];
verifier('un cockpit à la racine publie', requete('/api/cockpit/acces/moi'), 'https://atelierby.be/api/cockpit');

// Une adresse déjà publiée par un alias (avant le correctif) ne mène pas le lien du SMS sur une page 404 :
verifier('alias reconnu : commercial', erpAdresseDePortail('https://atelierby.be/commercial/api/cockpit'), true);
verifier('alias reconnu : invest', erpAdresseDePortail('https://atelierby.be/invest/api/cockpit'), true);
verifier('alias reconnu : formation', erpAdresseDePortail('https://atelierby.be/formation/api/cockpit'), true);
verifier('le cockpit n\'est pas un alias', erpAdresseDePortail('https://atelierby.be/consulant_bo/api/cockpit'), false);

echo $fautes === 0 ? "\nTout est juste.\n" : "\n$fautes faute(s).\n";
exit($fautes === 0 ? 0 : 1);
