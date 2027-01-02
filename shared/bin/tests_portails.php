#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Les portails du siège :
 *   - accesPortailsDe (shared/src/acces.php) : les adresses rendues à /acces/moi pour le siège ;
 *   - le rail commun (rail.js, rail.css, 17/12/2026) existe en copies identiques (Formation et Troop servent leurs
 *     fichiers depuis leur dossier), et il ne pose plus de sélecteur de portails ;
 *   - le sélecteur lui-même (12/12/2026) a été RETIRÉ le 02/01/2027 (Sam : « retirer le multi-connexion entre les
 *     portails ») : portails.js n'existe plus nulle part, et la page d'accueil /portails/ le remplace. Ce test garde
 *     la trace de ce retrait pour qu'un copier-coller ne le ramène pas.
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
verifier('ordre', array_column($l, 'cle'), ['marketing', 'recrutement', 'formation', 'ouvertures', 'pilotage', 'agents', 'commercial', 'invest']);
verifier('adresses', $urls($l), ['marketing' => 'https://h.be/marketing/', 'recrutement' => 'https://h.be/crm/',
    'formation' => '/formation/', 'ouvertures' => '/ouvertures/', 'pilotage' => '/consulant_bo/', 'agents' => '/trooper/admin/', 'commercial' => '/commercial/',
    'invest' => '/invest/']);
verifier('noms', array_column($l, 'nom'), ['Marketing', 'Recrutement', 'Formation', 'Ouvertures', 'Pilotage', 'Agents IA', 'Commercial', 'Investisseurs']);
verifier('Troop ailleurs', $urls(accesPortailsDe('/c/', '', '', 'https://troop.h.be'))['agents'], 'https://troop.h.be/admin/');
foreach ($l as $p) { verifier('rôle de ' . $p['cle'], is_string($p['role']) && $p['role'] !== '', true); }

$l = accesPortailsDe(null, 'javascript:alert(1)', '');
verifier('adresse refusée ou vide', $urls($l), ['marketing' => null, 'recrutement' => null, 'formation' => '/formation/', 'ouvertures' => '/ouvertures/', 'pilotage' => null, 'agents' => '/trooper/admin/', 'commercial' => '/commercial/',
    'invest' => '/invest/']);

$l = accesPortailsDe('https://h.be/consulant_bo', 'https://h.be/crm', 'https://h.be/marketing"onclick=x/api');
verifier('sans /api, guillemet refusé', $urls($l), ['marketing' => null, 'recrutement' => 'https://h.be/crm/',
    'formation' => '/formation/', 'ouvertures' => '/ouvertures/', 'pilotage' => 'https://h.be/consulant_bo/', 'agents' => '/trooper/admin/', 'commercial' => '/commercial/',
    'invest' => '/invest/']);

// Une adresse interne (127.0.0.1, localhost : l'API du Marketing appelée de serveur à serveur) n'est jamais donnée au
// navigateur (12/12/2026 : le portail Marketing menait à http://127.0.0.1/marketing/).
$l = accesPortailsDe('/consulant_bo/', '', 'http://127.0.0.1/marketing/api');
verifier('adresse interne refusée', $urls($l)['marketing'], null);
verifier('localhost refusé', $urls(accesPortailsDe('/c/', 'http://localhost/crm/api', ''))['recrutement'], null);
verifier('la page publique du Marketing', $urls(accesPortailsDe('/c/', '', 'http://185.180.206.46/marketing/api'))['marketing'], 'http://185.180.206.46/marketing/');

$racine = dirname(__DIR__, 2);
// Les copies (12/12/2026) : la Formation et le back office de Troop servent leurs fichiers depuis leur dossier ; la garde
// de la Formation aussi (« ../assets/js/garde.js » ne mène nulle part sous /formation/ : la page restait ouverte).
foreach (['css' => ['shared/public/assets/css/portails.css', 'formation/public/formation/portails.css'],
          'css troop' => ['shared/public/assets/css/portails.css', 'trooper/public/trooper/admin/portails.css'],
          'garde' => ['shared/public/assets/js/garde.js', 'formation/public/formation/garde.js'],
          // Le rail commun (17/12/2026) : même composant, même dessin, dans chaque portail qui sert ses fichiers.
          'rail js' => ['shared/public/assets/js/rail.js', 'formation/public/formation/rail.js'],
          'rail css' => ['shared/public/assets/css/rail.css', 'formation/public/formation/rail.css'],
          'rail js troop' => ['shared/public/assets/js/rail.js', 'trooper/public/trooper/admin/rail.js'],
          'rail css troop' => ['shared/public/assets/css/rail.css', 'trooper/public/trooper/admin/rail.css'],
          // L'application Marketing (React) : Rail.tsx et sa copie de rail.css, au même dessin.
          'rail css marketing' => ['shared/public/assets/css/rail.css', 'marketing/app/src/styles/rail.css'],
          // Le CRM du Recrutement (React) : le même Rail.tsx que le Marketing, et sa copie de rail.css.
          'rail css recrutement' => ['shared/public/assets/css/rail.css', 'recrutement/app/crm/web/src/rail.css'],
          'rail tsx recrutement' => ['marketing/app/src/components/Rail.tsx', 'recrutement/app/crm/web/src/Rail.tsx']] as $k => [$a, $b]) {
    $fa = @file_get_contents("$racine/$a"); $fb = @file_get_contents("$racine/$b");
    verifier("copie $k présente", is_string($fa) && is_string($fb), true);
    verifier("copies $k identiques", $fa === $fb, true);
}

// Le sélecteur des portails est retiré (02/01/2027) : plus de portails.js nulle part, plus de montage dans le rail.
$page = fn (string $f): string => (string) @file_get_contents("$racine/$f");
foreach (['shared/public/assets/js/portails.js', 'formation/public/formation/portails.js',
          'trooper/public/trooper/admin/portails.js', 'marketing/app/src/components/Portails.tsx',
          'recrutement/app/crm/web/src/Portails.tsx'] as $parti) {
    verifier("retiré : $parti", file_exists("$racine/$parti"), false);
}
foreach (['shared/public/assets/js/rail.js', 'marketing/app/src/components/Rail.tsx'] as $r) {
    verifier("le rail ne monte plus le sélecteur : $r", str_contains($page($r), 'Portails'), false);
}
// Le sigle (carré à initiale) reste : la page de connexion s'en sert pour « où allez-vous ? ».
verifier('le sigle reste', str_contains($page('shared/public/assets/css/portails.css'), '.portails__sigle'), true);
verifier('le menu déroulant est parti', str_contains($page('shared/public/assets/css/portails.css'), '.portails__menu'), false);
$fo = $page('formation/public/formation/index.html');
verifier('Formation : sa garde à côté', str_contains($fo, 'src="garde.js"') && !str_contains($fo, '../assets/js/garde.js'), true);
$co = $page('commercial/public/commercial/index.html');
verifier('Commercial : plus de portails.js', str_contains($co, 'assets/js/portails.js'), false);
// Le rail commun (17/12/2026) reste, avec le portail de sa définition (portail: 'commercial') : c'est le sélecteur qui part.
$cj = $page('commercial/public/commercial/commercial.js');
verifier('Commercial : son rail reste', str_contains($cj, "portail: 'commercial'") && str_contains($cj, 'Rail.html(')
    && str_contains($co, 'src="assets/js/rail.js"'), true);
$tr = $page('trooper/public/trooper/admin/index.html');
$tj = $page('trooper/public/trooper/admin/admin.js');
verifier('Troop : plus de portails.js', str_contains($tr, 'src="portails.js"'), false);
verifier('Troop : son rail reste', str_contains($tr, 'src="rail.js"') && str_contains($tr, 'href="rail.css"')
    && str_contains($tj, "portail: 'agents'") && str_contains($tj, 'Rail.html('), true);

// Le Marketing (17/12/2026) : Rail.tsx porte le jeu d'icônes de rail.js (mêmes noms, mêmes tracés), et le rail du
// Marketing le rend avec sa copie de rail.css.
$icones = static function (string $f, string $debut, string $fin): array {
    $t = (string) @file_get_contents($f);
    $i = strpos($t, $debut);
    if ($i === false) { return []; }
    $bloc = substr($t, $i, (int) strpos($t, $fin, $i) - $i);
    preg_match_all("/^\\s*(\\w+): '([^']*)',?\\s*$/m", $bloc, $m, PREG_SET_ORDER);
    $out = [];
    foreach ($m as $x) { $out[$x[1]] = $x[2]; }
    return $out;
};
$icoJs = $icones("$racine/shared/public/assets/js/rail.js", 'var ICO = {', "\n  };");
$icoTsx = $icones("$racine/marketing/app/src/components/Rail.tsx", 'export const ICO: Record<string, string> = {', "\n}\n");
verifier('Marketing : Rail.tsx a les icônes de rail.js', count($icoJs) > 50 && $icoTsx === $icoJs, true);
$ms = $page('marketing/app/src/components/Sidebar.tsx');
verifier('Marketing : le rail commun et sa copie de rail.css', str_contains($ms, "portail: 'marketing'") && str_contains($ms, '<Rail')
    && str_contains($ms, "import '../styles/rail.css'"), true);

// Le Recrutement (17/12/2026) : le rail commun dans le CRM (Navigation.tsx rend <Rail>, def du portail `recrutement`),
// sa copie de rail.css chargée par l'entrée de l'application (Rail.tsx reste ainsi la copie identique du Marketing).
$rn = $page('recrutement/app/crm/web/src/Navigation.tsx');
$ra = $page('recrutement/app/crm/web/src/App.tsx');
$rm = $page('recrutement/app/crm/web/src/main.tsx');
verifier('Recrutement : le rail commun et sa copie de rail.css', str_contains($rn, '<Rail ') && str_contains($ra, "portail: 'recrutement'")
    && str_contains($rm, "import './rail.css'") && !str_contains($rn, 'crm-nav-favs'), true);

// Le sélecteur du CRM (crm_portails_de, recrutement/app/crm/api/index.php — lu ici sans charger le CRM) : le Marketing sans
// adresse https passe par l'« aller » du Cockpit (18/12/2026, « Marketing — Adresse inconnue » au CRM).
$crm = $page('recrutement/app/crm/api/index.php');
if (preg_match('/^function crm_portails_de\(.*?^}$/ms', $crm, $m)) {
    eval($m[0]);
    $c = $urls(crm_portails_de('https://h.be/consulant_bo/api/cockpit', '', ''));
    verifier('CRM : Marketing sans adresse → aller du Cockpit', $c['marketing'], 'https://h.be/consulant_bo/api/cockpit/acces/aller?vers=marketing');
    verifier('CRM : Marketing en http → aller du Cockpit', $urls(crm_portails_de('https://h.be/consulant_bo/api/cockpit', 'http://185.180.206.46/marketing/api', ''))['marketing'],
        'https://h.be/consulant_bo/api/cockpit/acces/aller?vers=marketing');
    verifier('CRM : Marketing en https → sa page', $urls(crm_portails_de('https://h.be/consulant_bo/api/cockpit', 'https://m.be/marketing/api', ''))['marketing'], 'https://m.be/marketing/');
    verifier('CRM : sans Cockpit https, Marketing grisé', $urls(crm_portails_de('http://10.0.0.1/api/cockpit', '', ''))['marketing'], null);
} else {
    verifier('CRM : crm_portails_de introuvable', false, true);
}

if ($echecs) { fwrite(STDERR, "ÉCHEC\n - " . implode("\n - ", $echecs) . "\n"); exit(1); }
echo "OK — sélecteur des portails\n";
