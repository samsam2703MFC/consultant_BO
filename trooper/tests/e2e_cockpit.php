<?php
// Test du mode cockpit (consultant_BO) sur une base MySQL/MariaDB de TEST : connexion du siège, clé d'erp_cles,
// conversation, sous-agents, Formation (lecture, écriture, suppression confirmée) sur un faux cockpit.
//   mysql -uroot -e "CREATE DATABASE atelierby_db; CREATE USER 'cockpit'@'localhost' IDENTIFIED BY 'essai'; GRANT ALL ON atelierby_db.* TO 'cockpit'@'localhost';"
//   php trooper/tests/e2e_cockpit.php
// Refuse de tourner si shared/config/config.php existe déjà (un vrai serveur) : il écrit le sien, puis l'efface.
declare(strict_types=1);
$C = dirname(__DIR__, 2); $S = sys_get_temp_dir() . '/trooper-cockpit-' . getmypid(); @mkdir("$S/cockpit", 0770, true);
if (is_file("$C/shared/config/config.php") && !getenv('TROOPER_TEST_CONFIG_OK')) { fwrite(STDERR, "shared/config/config.php existe : test refusé (serveur ?)
"); exit(2); }
register_shutdown_function(fn() => getenv('TROOPER_TEST_CONFIG_OK') ?: @unlink("$C/shared/config/config.php")); $pf = 18951; $ps = 18952;
$ok = 0; $ko = 0;
function ok($q, $v, $d = '') { global $ok, $ko; if ($v) { $ok++; echo "  ✓ $q\n"; } else { $ko++; echo "  ✗ $q — $d\n"; } }
file_put_contents("$C/shared/config/config.php", "<?php return ['db' => ['host' => '127.0.0.1', 'port' => '3306', 'name' => 'atelierby_db', 'user' => 'cockpit', 'password' => 'essai', 'charset' => 'utf8mb4']];\n");
require "$C/shared/src/Db.php"; require "$C/shared/src/erp_cles.php";
Db::exec('CREATE TABLE IF NOT EXISTS ceo_app_setting (`key` VARCHAR(64) PRIMARY KEY, value MEDIUMTEXT)');
erpClesSchema();
$secret = bin2hex(random_bytes(16));
foreach (['authSecret' => json_encode($secret), 'authPasswordHash' => json_encode(password_hash('motdepasse-siege', PASSWORD_DEFAULT))] as $k => $v)
  Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$k, $v]);
erpCleEcrire('anthropic_api_key', 'sk-ant-test-cle-factice-123456', true, 'Anthropic');
putenv("FAUX_JOURNAL=$S/cockpit/faux.jsonl");
$faux = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pf", "$C/trooper/tests/faux_claude.php"], [1 => ['file', "$S/cockpit/faux.log", 'a'], 2 => ['file', "$S/cockpit/faux.log", 'a']], $p1);
file_put_contents("$S/cockpit/service-token", str_repeat('j', 40));
$env = ['TROOPER_SANS_SYNCHRO_AUTO' => '1', 'TROOPER_MARKETING_URL' => 'http://127.0.0.1:18953/marketing/api/v1/marketing', 'TROOPER_LANDING_URL' => 'http://127.0.0.1:18953/landing',
        'TROOPER_MARKETING_JETON_FICHIER' => "$S/cockpit/service-token", 'TROOPER_CONNEXION' => '1', 'TROOPER_COCKPIT_URL' => 'http://127.0.0.1:18953', 'TROOPER_ANTHROPIC_URL' => "http://127.0.0.1:$pf", 'TROOPER_DONNEES' => "$S/cockpit/donnees", 'PATH' => getenv('PATH')];
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$ps", '-t', "$C/trooper/public/trooper"], [1 => ['file', "$S/cockpit/site.log", 'a'], 2 => ['file', "$S/cockpit/site.log", 'a']], $p2, "$C/trooper/public/trooper", $env);
putenv("FAUX_COCKPIT_JOURNAL=$S/cockpit/cockpit.jsonl");
$fck = proc_open([PHP_BINARY, '-S', '127.0.0.1:18953', "$C/trooper/tests/faux_cockpit.php"], [1 => ['file', "$S/cockpit/fck.log", 'a'], 2 => ['file', "$S/cockpit/fck.log", 'a']], $p3);
usleep(700000);
register_shutdown_function(function () use ($faux, $srv, $fck) { proc_terminate($faux); proc_terminate($srv); proc_terminate($fck); });
$jar = "$S/cockpit/cookies.txt"; @unlink($jar);
$http = function (string $m, string $ch, ?array $b = null) use ($ps, $jar) {
  $c = curl_init("http://127.0.0.1:$ps/api/$ch"); curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 60,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1']]);
  if ($b !== null) curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($b));
  $r = curl_exec($c); $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c); return [$code, (string) $r, json_decode((string) $r, true)];
};
[$c, , $j] = $http('GET', 'etat.php');
ok('sans connexion : 401, la page demande le mot de passe', $c === 401 && !empty($j['connexion']));
[$c, , $j] = $http('POST', 'connexion.php', ['mot_de_passe' => 'faux']);
ok('mauvais mot de passe : refusé', $c === 401 && str_contains($j['erreur'], 'incorrect'));
[$c, , $j] = $http('POST', 'connexion.php', ['mot_de_passe' => 'motdepasse-siege']);
ok('mot de passe du siège : connecté (cookie du cockpit)', $c === 200 && $j['connecte'] && $j['cockpit']);
[$c, , $j] = $http('GET', 'etat.php');
ok('etat : la clé vient d\'erp_cles, masquée ; modèle Fable 5.2', $c === 200 && $j['cle']['connectee'] && str_contains($j['cle']['source'], 'erp_cles') && !str_contains(json_encode($j), 'factice') && $j['modele'] === 'claude-fable-5-2', substr(json_encode($j), 0, 300));
ok('tables ai_tro_ créées dans la base du cockpit (17 : les 13 d\'avant, les personnes, les sessions, le savoir des postes, les contrôles)', (int) Db::row("SELECT COUNT(*) n FROM information_schema.tables WHERE table_schema = 'atelierby_db' AND table_name LIKE 'ai\\_tro\\_%'")['n'] === 17);
// la base de test garde les passages d'avant, et leurs dépenses : sans plafond du jour pour ce test (sinon, au 5e passage du
// jour, Troop se tait : « Plafond du jour atteint »)
Db::exec("INSERT INTO ai_tro_reglages (cle, val, secret, maj) VALUES ('budget.jour', '0', 0, NOW()) ON DUPLICATE KEY UPDATE val = '0'");
// La base de test garde les passages précédents : on compte ce que chaque action ajoute.
$idees0 = (int) Db::row("SELECT COUNT(*) n FROM ai_tro_memoire WHERE genre = 'idee'")['n'];
$ecrits0 = (int) Db::row("SELECT COUNT(*) n FROM ai_tro_actions WHERE genre = 'formation' AND statut = 'fait'")['n'];
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, note cette idée : la carte cadeau']);
ok('conversation en flux (MariaDB)', $c === 200 && str_contains($corps, 'event: fin'), substr($corps, -300));
ok("l'idée est dans ai_tro_memoire", (int) Db::row("SELECT COUNT(*) n FROM ai_tro_memoire WHERE genre = 'idee'")['n'] === $idees0 + 1);
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'lance une mission']);
$fin = time() + 40; $st = '';
while (time() < $fin) { $http('GET', 'questions.php'); $st = (string) (Db::row("SELECT statut FROM ai_tro_missions WHERE parent_id IS NULL ORDER BY id DESC LIMIT 1")['statut'] ?? ''); if ($st === 'fini') break; usleep(500000); }
ok('sous-agents en vrais processus, mode cockpit : mission finie', $st === 'fini', $st . ' ' . @file_get_contents("$S/cockpit/donnees/journaux/worker.log"));
$h = json_decode((string) file("$S/cockpit/faux.jsonl")[0], true)['headers'];
ok('appel à Claude : version 2026-10-21', $h['version'] === '2026-10-21');
$lc = fn() => array_map(fn($l) => json_decode($l, true), @file("$S/cockpit/cockpit.jsonl", FILE_IGNORE_NEW_LINES) ?: []);
// les appels à la Formation seulement : Troop lit aussi le cockpit pour mesurer les questions d'un poste deviné (gardées 10 min) —
// ces lectures-là s'intercalent dans le journal quand la mesure a expiré (les 3 échecs « intermittents » d'avant)
$lf = fn() => array_values(array_filter($lc(), fn($x) => str_starts_with((string) parse_url((string) ($x['uri'] ?? ''), PHP_URL_PATH), '/formation/')));
// le journal sans les lectures des questions des postes (même raison) : ce que la question du PDG a fait envoyer
$lt = fn() => array_values(array_filter($lc(), fn($x) => !preg_match('#/api/cockpit/(taches/classement|fournisseurs/reclamations|controles/qualite|stores|exploitation/(reseau|jour|periode)|analyse/pnl/mois|leviers/magasins|marketing/(avis|hub))$#',
    (string) parse_url((string) ($x['uri'] ?? ''), PHP_URL_PATH))));
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, lis la formation']);
$r = $lf();
ok('Formation, lecture : GET /formation/api/cockpit/formation/sop/liste, en siège', ($r[0]['methode'] ?? '') === 'GET' && ($r[0]['uri'] ?? '') === '/formation/api/cockpit/formation/sop/liste' && str_contains($r[0]['cookie'] ?? '', '.'), json_encode($r));
[$exp, $sig] = array_pad(explode('.', (string) ($r[0]['cookie'] ?? '.'), 2), 2, '');
ok('le cookie du siège est valide (même secret que le cockpit)', hash_equals(hash_hmac('sha256', $exp, $secret), $sig));
ok('Troop a reçu la réponse du cockpit', str_contains($corps, 'HTTP 200'), substr($corps, -300));
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, écris la SOP de la caisse']);
$r = $lf();
ok('Formation, écriture : POST /formation/sop/fiche avec le corps', ($r[1]['methode'] ?? '') === 'POST' && ($r[1]['uri'] ?? '') === '/formation/api/cockpit/formation/sop/fiche' && ($r[1]['corps']['titre'] ?? '') === 'Ouvrir la caisse', json_encode($r[1] ?? null));
ok("l'écriture est gardée au journal de Troop", (int) Db::row("SELECT COUNT(*) n FROM ai_tro_actions WHERE genre = 'formation' AND statut = 'fait'")['n'] === $ecrits0 + 1);
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, supprime la compétence 12']);
ok("Formation, suppression : rien n'est envoyé, action en attente", count($lf()) === 2 && (int) Db::row("SELECT COUNT(*) n FROM ai_tro_actions WHERE genre = 'formation' AND statut = 'attente'")['n'] === 1);
$aid = (int) (Db::row("SELECT id FROM ai_tro_actions WHERE genre = 'formation' AND statut = 'attente'")['id'] ?? 0);
[$c] = $http('POST', 'questions.php', ['op' => 'confirmer', 'id' => $aid]);
$r = $lf();
ok('le PDG confirme : DELETE /formation/competences/12 envoyé', ($r[2]['methode'] ?? '') === 'DELETE' && ($r[2]['uri'] ?? '') === '/formation/api/cockpit/formation/competences/12' && (Db::row('SELECT statut FROM ai_tro_actions WHERE id = ?', [$aid])['statut'] ?? '') === 'fait', json_encode($r[2] ?? null));
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, lis le marketing']);
$r = $lt(); $d = end($r);
ok('Marketing, lecture : GET /consulant_bo/api/cockpit/marketing/mesure?mois=…, en siège', ($d['methode'] ?? '') === 'GET' && ($d['uri'] ?? '') === '/consulant_bo/api/cockpit/marketing/mesure?mois=2026-11' && str_contains($d['cookie'] ?? '', '.'), json_encode($d));
$n = count($lt());
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, lance le cron marketing']);
ok('Marketing : une route qui lance un travail (cron) est refusée, rien n\'est envoyé', count($lt()) === $n && str_contains($corps, 'fermée'), substr($corps, -400));
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, les ventes de la semaine du magasin 12']);
$r = $lt(); $d = end($r);
ok('Dashboard : GET /consulant_bo/api/cockpit/ventes/semaine?shop=12, en siège', ($d['uri'] ?? '') === '/consulant_bo/api/cockpit/ventes/semaine?shop=12' && ($d['methode'] ?? '') === 'GET', json_encode($d));
$n = count($lt());
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, ouvre le coffre']);
ok('Le coffre-fort est fermé à Troop, rien n\'est envoyé', count($lt()) === $n && str_contains($corps, 'fermée'), substr($corps, -300));
ok('Cockpit : pas d\'outil pour y écrire (hors Formation)', !in_array('cockpit_ecrire', array_column(json_decode((string) file("$S/cockpit/faux.jsonl")[0], true)['body']['tools'], 'name'), true));
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, le calendrier du module marketing']);
$r = $lt(); $d = end($r);
ok('Module Marketing : GET /marketing/api/v1/marketing/campaigns/calendar avec le jeton de service', ($d['uri'] ?? '') === '/marketing/api/v1/marketing/campaigns/calendar' && ($d['service'] ?? '') === str_repeat('j', 40), json_encode($d));
ok('le jeton de service ne revient jamais à Claude', !str_contains((string) file_get_contents("$S/cockpit/faux.jsonl"), str_repeat('j', 40)));
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, regarde le site public']);
$r = $lt(); $d = end($r);
ok('Landing : GET /landing/lp_api.php?r=seasons', ($d['uri'] ?? '') === '/landing/lp_api.php?r=seasons' && ($d['methode'] ?? '') === 'GET', json_encode($d));
// La base de test garde les passages précédents : on efface les mots relus avant de relire.
Db::exec("DELETE FROM ai_tro_reglages WHERE cle IN ('ecoute.mots_auto', 'ecoute.mots_auto_compte')");
[$c] = $http('POST', 'reglages.php', ['cle' => 'ecoute.relire', 'val' => '1']);
$fin = time() + 30; $mots = []; $compte = [];
while (time() < $fin) {
    $compte = json_decode((string) (Db::row("SELECT val FROM ai_tro_reglages WHERE cle = 'ecoute.mots_auto_compte'")['val'] ?? '{}'), true) ?: [];
    if ($compte) { $mots = json_decode((string) (Db::row("SELECT val FROM ai_tro_reglages WHERE cle = 'ecoute.mots_auto'")['val'] ?? '[]'), true) ?: []; break; }
    usleep(400000);
}
ok('Dictée : les noms du cockpit relus en tâche de fond (magasins, franchisés, consultants, catégories, fournisseurs, produits)', $c === 200
    && !array_diff(['Halle', 'Waterloo', 'Brabant wallon', 'Alain Dubois SRL', 'Sophie Lambert', 'Viennoiseries', 'Puratos', 'Croissant pur beurre'], $mots), json_encode($mots, JSON_UNESCAPED_UNICODE) . ' ' . @file_get_contents("$S/cockpit/donnees/journaux/worker.log"));
ok('un produit inactif n\'est pas pris', !in_array('Pain d\'antan', $mots, true) && !in_array('Pains', $mots, true));
ok('le détail des produits : 2 fiches lues, 1 active, 1 nom distinct', ($compte['produits']['fiches'] ?? 0) === 2 && ($compte['produits']['actives'] ?? 0) === 1 && ($compte['familles']['produits'] ?? 0) === 1, json_encode($compte, JSON_UNESCAPED_UNICODE));
[$c, , $j] = $http('GET', 'etat.php');
ok('la roue montre les familles et le nombre de mots envoyés à Scribe', ($j['mots']['familles']['produits'] ?? 0) === 1 && ($j['mots']['familles']['magasins'] ?? 0) === 3 && $j['mots']['gardes'] >= 19, json_encode($j['mots'] ?? null, JSON_UNESCAPED_UNICODE));
[$c, , $j] = $http('GET', 'accueil.php');
ok("l'accueil de l'assistant : le réseau est à 87 % de l'objectif du jour (lu dans le cockpit)", $c === 200 && ($j['texte'] ?? '') === "Hello, on est à 87 % de l'objectif aujourd'hui. Comment puis-je t'aider ?"
    && ($j['objectif']['objectif'] ?? 0) == 1000, json_encode($j, JSON_UNESCAPED_UNICODE));

// Les rapports du cockpit repris par Troop (29/11/2026, « récupérer les rapports de consultant_BO CEO et les adapter
// pour Troop ») : un aperçu (jamais envoyé), lu en markdown pour le sous-agent du poste.
putenv('TROOPER_COCKPIT_URL=http://127.0.0.1:18953');
require "$C/trooper/src/tout.php";
@unlink("$S/cockpit/cockpit.jsonl");
$rc = tr_rapport_cockpit('controle-qualite', 'semaine');
$appels = array_map(fn($l) => json_decode($l, true), file("$S/cockpit/cockpit.jsonl", FILE_IGNORE_NEW_LINES));
$ap = array_values(array_filter($appels, fn($x) => str_ends_with(parse_url($x['uri'], PHP_URL_PATH), '/rapports/apercu')))[0] ?? [];
ok('le rapport du cockpit du contrôle qualité : un APERÇU de ses blocs (tâches), semaine passée, jamais envoyé', ($ap['methode'] ?? '') === 'POST'
    && ($ap['corps']['blocs'] ?? []) === ['xp-bilan', 'xp-taches', 'xp-classement', 'food-stock'] && ($ap['corps']['periode'] ?? '') === 'semaine-passee'
    && !array_key_exists('envoyer', $ap['corps'] ?? []) && !array_key_exists('destinataires', $ap['corps'] ?? []) && ($ap['cookie'] ?? '') !== '', json_encode($ap, JSON_UNESCAPED_UNICODE));
ok('… lu en markdown : le titre, le tableau (en-tête et magasins), le texte, sans le style', str_contains($rc, '## Bilan des tâches de la période') && str_contains($rc, '| Magasin | Faites | Contrôlées |')
    && str_contains($rc, '| Waterloo | 61 % | 40 % |') && str_contains($rc, 'Waterloo & ses photos') && !str_contains($rc, 'color:red'), $rc);
// Les 5 humeurs par seuils (29/11/2026, « seuil haut, bas, et on divise par 5 ») : l'assistant, sur l'objectif du jour.
$m = tr_jauge_mesurer('assistant-direction', true);
// Jugé sur la PROJECTION de fin de journée (03/12/2026, Sam : « oui, juge sur la projection de fin de journée ») : 87 % fait, mais
// Halle finirait à 660 / 600 et Waterloo à 400 / 400 ; Braine, sans vente encore, est laissé de côté.
$pj = tr_projection_jour();
ok('la projection du réseau : 1 060 € projetés sur 1 000 € d\'objectif (106 %), magasin par magasin, sans le magasin qui n\'a pas encore vendu',
    ($pj['pct'] ?? null) === 106 && ($pj['magasins'] ?? null) == ['Halle' => 110, 'Waterloo' => 100] && ($pj['objectif'] ?? null) == 1000, json_encode($pj, JSON_UNESCAPED_UNICODE));
ok('l\'assistant : la journée finirait à 106 % de l\'objectif (points 110 / 90) → 109 % ; les tâches d\'hier (Halle 100, Waterloo 71 ; points 100 / 80, poids 2) → 93,3 % ; score (109 + 93,3 × 2) ÷ 3 = 98,5 % → H3',
    ($m['questions'][0]['valeur'] ?? null) === 106.0 && ($m['questions'][0]['pct'] ?? null) === 109.0 && ($m['questions'][1]['pct'] ?? null) === 93.3 && ($m['score'] ?? null) === 98.5 && ($m['humeur'] ?? null) === 3
    && str_contains(tr_jauge_texte('assistant-direction'), '[[bilan:h3]]'), json_encode($m, JSON_UNESCAPED_UNICODE));
$ph = tr_humeur_phrase('assistant-direction', $m, strtotime(date('Y-m-d 14:00:00')));
ok('sa phrase : « Ça tient, la journée finirait à 106 % de l\'objectif (87 % fait)… et il reste 5 h d\'ouverture »', str_starts_with($ph, 'Ça tient, la journée finirait à 106 % de l\'objectif (87 % fait)')
    && str_ends_with($ph, 'il reste 5 h d\'ouverture.'), $ph);
echo "\n$ok réussis, $ko échoués\n";
