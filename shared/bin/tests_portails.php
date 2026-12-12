#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Le sélecteur des quatre portails (12/12/2026, docs/superpowers/specs/2026-12-12-selecteur-portails-design.md) :
 *   - accesPortailsDe (shared/src/acces.php) : les adresses rendues à /acces/moi pour le siège ;
 *   - le composant existe en deux copies identiques (Formation sert ses fichiers depuis son dossier).
 *
 *   php shared/bin/tests_portails.php   (0 : tout passe ; 1 : la liste des échecs)
 */

require __DIR__ . '/../src/acces.php';

$echecs = [];
function verifier(string $nom, $obtenu, $attendu): void
{
    global $echecs;
    if ($obtenu !== $attendu) {
        $echecs[] = $nom . ' — attendu ' . json_encode($attendu, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            . ', obtenu ' . json_encode($obtenu, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
$urls = fn(array $l) => array_combine(array_column($l, 'cle'), array_column($l, 'url'));

$l = accesPortailsDe('/consulant_bo/', 'https://h.be/crm/api', 'https://h.be/marketing/api/');
verifier('ordre', array_column($l, 'cle'), ['marketing', 'recrutement', 'formation', 'pilotage', 'agents', 'commercial']);
verifier('adresses', $urls($l), ['marketing' => 'https://h.be/marketing/', 'recrutement' => 'https://h.be/crm/',
    'formation' => '/formation/', 'pilotage' => '/consulant_bo/', 'agents' => '/trooper/', 'commercial' => '/commercial/']);
verifier('noms', array_column($l, 'nom'), ['Marketing', 'Recrutement', 'Formation', 'Pilotage', 'Agents IA', 'Commercial']);
verifier('Troop ailleurs', $urls(accesPortailsDe('/c/', '', '', 'https://troop.h.be'))['agents'], 'https://troop.h.be/');
foreach ($l as $p) { verifier('rôle de ' . $p['cle'], is_string($p['role']) && $p['role'] !== '', true); }

$l = accesPortailsDe(null, 'javascript:alert(1)', '');
verifier('adresse refusée ou vide', $urls($l), ['marketing' => null, 'recrutement' => null, 'formation' => '/formation/', 'pilotage' => null, 'agents' => '/trooper/', 'commercial' => '/commercial/']);

$l = accesPortailsDe('https://h.be/consulant_bo', 'https://h.be/crm', 'https://h.be/marketing"onclick=x/api');
verifier('sans /api, guillemet refusé', $urls($l), ['marketing' => null, 'recrutement' => 'https://h.be/crm/',
    'formation' => '/formation/', 'pilotage' => 'https://h.be/consulant_bo/', 'agents' => '/trooper/', 'commercial' => '/commercial/']);

$racine = dirname(__DIR__, 2);
foreach (['js' => ['shared/public/assets/js/portails.js', 'formation/public/formation/portails.js'],
          'css' => ['shared/public/assets/css/portails.css', 'formation/public/formation/portails.css']] as $k => [$a, $b]) {
    $fa = @file_get_contents("$racine/$a"); $fb = @file_get_contents("$racine/$b");
    verifier("copie $k présente", is_string($fa) && is_string($fb), true);
    verifier("copies $k identiques", $fa === $fb, true);
}

if ($echecs) { fwrite(STDERR, "ÉCHEC\n - " . implode("\n - ", $echecs) . "\n"); exit(1); }
echo "OK — sélecteur des portails\n";
