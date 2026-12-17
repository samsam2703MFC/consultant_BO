#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Le sélecteur des quatre portails (12/12/2026, docs/superpowers/specs/2026-12-12-selecteur-portails-design.md) :
 *   - accesPortailsDe (shared/src/acces.php) : les adresses rendues à /acces/moi pour le siège ;
 *   - le composant existe en copies identiques (Formation et Troop servent leurs fichiers depuis leur dossier) ;
 *   - le rail commun (rail.js, rail.css, 17/12/2026) aussi.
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
verifier('ordre', array_column($l, 'cle'), ['marketing', 'recrutement', 'formation', 'ouvertures', 'pilotage', 'agents', 'commercial']);
verifier('adresses', $urls($l), ['marketing' => 'https://h.be/marketing/', 'recrutement' => 'https://h.be/crm/',
    'formation' => '/formation/', 'ouvertures' => '/ouvertures/', 'pilotage' => '/consulant_bo/', 'agents' => '/trooper/admin/', 'commercial' => '/commercial/']);
verifier('noms', array_column($l, 'nom'), ['Marketing', 'Recrutement', 'Formation', 'Ouvertures', 'Pilotage', 'Agents IA', 'Commercial']);
verifier('Troop ailleurs', $urls(accesPortailsDe('/c/', '', '', 'https://troop.h.be'))['agents'], 'https://troop.h.be/admin/');
foreach ($l as $p) { verifier('rôle de ' . $p['cle'], is_string($p['role']) && $p['role'] !== '', true); }

$l = accesPortailsDe(null, 'javascript:alert(1)', '');
verifier('adresse refusée ou vide', $urls($l), ['marketing' => null, 'recrutement' => null, 'formation' => '/formation/', 'ouvertures' => '/ouvertures/', 'pilotage' => null, 'agents' => '/trooper/admin/', 'commercial' => '/commercial/']);

$l = accesPortailsDe('https://h.be/consulant_bo', 'https://h.be/crm', 'https://h.be/marketing"onclick=x/api');
verifier('sans /api, guillemet refusé', $urls($l), ['marketing' => null, 'recrutement' => 'https://h.be/crm/',
    'formation' => '/formation/', 'ouvertures' => '/ouvertures/', 'pilotage' => 'https://h.be/consulant_bo/', 'agents' => '/trooper/admin/', 'commercial' => '/commercial/']);

// Une adresse interne (127.0.0.1, localhost : l'API du Marketing appelée de serveur à serveur) n'est jamais donnée au
// navigateur (12/12/2026 : le portail Marketing menait à http://127.0.0.1/marketing/).
$l = accesPortailsDe('/consulant_bo/', '', 'http://127.0.0.1/marketing/api');
verifier('adresse interne refusée', $urls($l)['marketing'], null);
verifier('localhost refusé', $urls(accesPortailsDe('/c/', 'http://localhost/crm/api', ''))['recrutement'], null);
verifier('la page publique du Marketing', $urls(accesPortailsDe('/c/', '', 'http://185.180.206.46/marketing/api'))['marketing'], 'http://185.180.206.46/marketing/');

$racine = dirname(__DIR__, 2);
// Les copies (12/12/2026) : la Formation et le back office de Troop servent leurs fichiers depuis leur dossier ; la garde
// de la Formation aussi (« ../assets/js/garde.js » ne mène nulle part sous /formation/ : la page restait ouverte).
foreach (['js' => ['shared/public/assets/js/portails.js', 'formation/public/formation/portails.js'],
          'css' => ['shared/public/assets/css/portails.css', 'formation/public/formation/portails.css'],
          'js troop' => ['shared/public/assets/js/portails.js', 'trooper/public/trooper/admin/portails.js'],
          'css troop' => ['shared/public/assets/css/portails.css', 'trooper/public/trooper/admin/portails.css'],
          'garde' => ['shared/public/assets/js/garde.js', 'formation/public/formation/garde.js'],
          // Le rail commun (17/12/2026) : même composant, même dessin, dans chaque portail qui sert ses fichiers.
          'rail js' => ['shared/public/assets/js/rail.js', 'formation/public/formation/rail.js'],
          'rail css' => ['shared/public/assets/css/rail.css', 'formation/public/formation/rail.css'],
          'rail js troop' => ['shared/public/assets/js/rail.js', 'trooper/public/trooper/admin/rail.js'],
          'rail css troop' => ['shared/public/assets/css/rail.css', 'trooper/public/trooper/admin/rail.css']] as $k => [$a, $b]) {
    $fa = @file_get_contents("$racine/$a"); $fb = @file_get_contents("$racine/$b");
    verifier("copie $k présente", is_string($fa) && is_string($fb), true);
    verifier("copies $k identiques", $fa === $fb, true);
}

// Chaque portail du serveur pose le sélecteur dans son rail.
$page = fn (string $f): string => (string) @file_get_contents("$racine/$f");
$fo = $page('formation/public/formation/index.html');
verifier('Formation : sa garde à côté', str_contains($fo, 'src="garde.js"') && !str_contains($fo, '../assets/js/garde.js'), true);
$co = $page('commercial/public/commercial/index.html');
verifier('Commercial : portails.js et portails.css chargés', str_contains($co, 'assets/js/portails.js') && str_contains($co, 'assets/css/portails.css'), true);
// Depuis le rail commun (17/12/2026) : rail.js pose le sélecteur du portail de sa définition (portail: 'commercial').
$cj = $page('commercial/public/commercial/commercial.js');
verifier('Commercial : le rail pose le sélecteur', str_contains($cj, "portail: 'commercial'") && str_contains($cj, 'Rail.html(')
    && str_contains($co, 'src="assets/js/rail.js"'), true);
$tr = $page('trooper/public/trooper/admin/index.html');
// Depuis le rail commun (17/12/2026) : rail.js pose le sélecteur du portail de sa définition (portail: 'agents', admin.js).
$tj = $page('trooper/public/trooper/admin/admin.js');
verifier('Troop : le back office pose le sélecteur', str_contains($tr, 'src="portails.js"') && str_contains($tr, 'href="portails.css"')
    && str_contains($tr, 'src="rail.js"') && str_contains($tr, 'href="rail.css"') && str_contains($tj, "portail: 'agents'") && str_contains($tj, 'Rail.html('), true);

if ($echecs) { fwrite(STDERR, "ÉCHEC\n - " . implode("\n - ", $echecs) . "\n"); exit(1); }
echo "OK — sélecteur des portails\n";
