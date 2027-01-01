<?php
// Un faux serveur Claude pour les tests (php -S 127.0.0.1:PORT faux_claude.php).
// Il garde chaque requête dans $FAUX_JOURNAL et répond selon le dernier message.
$journal = getenv('FAUX_JOURNAL') ?: sys_get_temp_dir() . '/faux_claude.jsonl';
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$h = function_exists('getallheaders') ? array_change_key_case(getallheaders()) : [];
if ($uri === '/v1/organizations/analytics/cost') {
    header('Content-Type: application/json');
    file_put_contents($journal . '.cout', json_encode(['get' => $_GET, 'beta' => $h['anthropic-beta'] ?? '', 'version' => $h['anthropic-version'] ?? '']) . "\n", FILE_APPEND);
    if (($h['x-api-key'] ?? '') !== 'sk-ant-admin01-test-factice') { http_response_code(401); echo json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid admin key']]); exit; }
    if (($_GET['page'] ?? '') === 'p2') { echo json_encode(['data' => [['cost' => ['amount' => '250.000000', 'currency' => 'USD']]], 'has_more' => false, 'data_refreshed_at' => '2026-11-28T14:00:00Z']); exit; }
    echo json_encode(['data' => [['cost' => ['amount' => '1250.000000', 'currency' => 'USD']]], 'has_more' => true, 'next_page' => 'p2', 'data_refreshed_at' => '2026-11-28T14:00:00Z']);
    exit;
}
if (($h['x-api-key'] ?? '') !== 'sk-ant-test-cle-factice-123456') { http_response_code(401); echo json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]); exit; }
if ($uri === '/v1/models') {
    header('Content-Type: application/json');
    echo json_encode(['data' => [['id' => 'claude-opus-5-5'], ['id' => 'claude-sonnet-5-5'], ['id' => 'claude-fable-5-2'], ['id' => 'claude-haiku-5-5'], ['id' => 'claude-opus-4-5-20251101']], 'has_more' => false]);
    exit;
}
$corps = json_decode(file_get_contents('php://input'), true);
file_put_contents($journal, json_encode(['headers' => ['version' => $h['anthropic-version'] ?? '', 'beta' => $h['anthropic-beta'] ?? ''], 'body' => $corps]) . "\n", FILE_APPEND);
header('Content-Type: text/event-stream');
$evt = function (string $t, array $d) { echo "event: $t\ndata: " . json_encode($d, JSON_UNESCAPED_UNICODE) . "\n\n"; @ob_flush(); flush(); };
$msgs = $corps['messages'];
$sys = $corps['system'][0]['text'] ?? '';
$sousagent = str_contains($sys, 'sous-agent de Troop');
// Le dernier message du PDG (hors system) et le dernier résultat d'outil.
$dernierUser = null; $derTool = null;
foreach (array_reverse($msgs) as $m) {
    if ($m['role'] === 'user') { foreach ($m['content'] as $b) { if (($b['type'] ?? '') === 'tool_result') $derTool = $derTool ?? $b; } if ($dernierUser === null) $dernierUser = $m; }
}
$texteUser = '';
foreach ($msgs as $m) if ($m['role'] === 'user') foreach ($m['content'] as $b) if (($b['type'] ?? '') === 'text') $texteUser = $b['text'];
$finiParOutil = end($msgs)['role'] === 'user' && ($msgs[count($msgs) - 1]['content'][0]['type'] ?? '') === 'tool_result';
// Ce soir-là, la vraie API refusait de relire les blocs de la recherche web filtrée : on le rejoue.
if (str_contains($texteUser, 'magasins aujourd')) {
    foreach (array_slice($msgs, 0, -1) as $m) if ($m['role'] === 'assistant' && str_contains(json_encode($m['content']), 'server_tool_use')) {
        http_response_code(400); header('Content-Type: application/json');
        echo json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'source tool `srvtoolu_011VBAeYip2yYd9nwtn4Eo7A` not found for tool use block `srvtoolu_01ARj8h3YRbN45fa8CEjstu4`']]);
        exit;
    }
}
// La règle de la vraie API : un résultat d'outil serveur suit son appel, plus haut dans la conversation ; un bloc lancé par
// du code (« caller ») suit ce code.
$vus = [];
foreach ($msgs as $k => $m) {
    if ($m['role'] !== 'assistant' || !is_array($m['content'])) continue;
    foreach ($m['content'] as $n => $b) {
        if (isset($b['caller']['tool_id']) && !isset($vus[$b['caller']['tool_id']])) {
            http_response_code(400); header('Content-Type: application/json');
            echo json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => "source tool `{$b['caller']['tool_id']}` not found for tool use block `" . ($b['id'] ?? $b['tool_use_id'] ?? '') . "`"]]);
            exit;
        }
        if (($b['type'] ?? '') === 'server_tool_use') $vus[$b['id']] = true;
        elseif (isset($b['tool_use_id']) && ($b['type'] ?? '') !== 'tool_result' && !isset($vus[$b['tool_use_id']])) {
            http_response_code(400); header('Content-Type: application/json');
            echo json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => "messages.$k.content.$n: unexpected `tool_use_id` found in `{$b['type']}` blocks: {$b['tool_use_id']}. Each `{$b['type']}` block must have a corresponding `server_tool_use` block before it."]]);
            exit;
        }
    }
}
$evt('message_start', ['type' => 'message_start', 'message' => ['id' => 'msg_' . uniqid(), 'type' => 'message', 'role' => 'assistant', 'model' => $corps['model'], 'content' => [], 'stop_reason' => null, 'usage' => ['input_tokens' => 1200, 'output_tokens' => 1, 'cache_read_input_tokens' => 800]]]);
$i = 0;
$texte = function (string $t) use ($evt, &$i) {
    $evt('content_block_start', ['type' => 'content_block_start', 'index' => $i, 'content_block' => ['type' => 'text', 'text' => '']]);
    foreach (mb_str_split($t, 12) as $p) $evt('content_block_delta', ['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'text_delta', 'text' => $p]]);
    $evt('content_block_stop', ['type' => 'content_block_stop', 'index' => $i]); $i++;
};
$pensee = function (string $t) use ($evt, &$i) {
    $evt('content_block_start', ['type' => 'content_block_start', 'index' => $i, 'content_block' => ['type' => 'thinking', 'thinking' => '', 'signature' => '']]);
    $evt('content_block_delta', ['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'thinking_delta', 'thinking' => $t]]);
    $evt('content_block_delta', ['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'signature_delta', 'signature' => 'sig-' . md5($t)]]);
    $evt('content_block_stop', ['type' => 'content_block_stop', 'index' => $i]); $i++;
};
$outil = function (string $nom, array $in) use ($evt, &$i) {
    $evt('content_block_start', ['type' => 'content_block_start', 'index' => $i, 'content_block' => ['type' => 'tool_use', 'id' => 'toolu_' . uniqid(), 'name' => $nom, 'input' => new stdClass()]]);
    $j = json_encode($in ?: new stdClass(), JSON_UNESCAPED_UNICODE);
    foreach (str_split($j, max(1, intdiv(strlen($j), 2) + 1)) as $p) $evt('content_block_delta', ['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'input_json_delta', 'partial_json' => $p]]);
    $evt('content_block_stop', ['type' => 'content_block_stop', 'index' => $i]); $i++;
};
$fin = function (string $stop) use ($evt) {
    $evt('message_delta', ['type' => 'message_delta', 'delta' => ['stop_reason' => $stop, 'stop_sequence' => null], 'usage' => ['output_tokens' => 42]]);
    $evt('message_stop', ['type' => 'message_stop']);
};
// La formation d'un poste (src/formation_postes.php, tr_poste_reviser) : des propositions en JSON.
if (str_starts_with($sys, 'RÉVISION DE POSTE')) {
    $texte(json_encode(['fiche' => ['methode' => ['texte' => "1. Même jour de la semaine l'an passé.\n2. Effet clients puis effet panier.", 'raison' => 'les réponses mélangeaient les périodes'],
        'champ_inconnu' => ['texte' => 'x', 'raison' => 'y']], 'lecons' => [['texte' => 'Toujours dire la période comparée.', 'raison' => 'manquait dans 3 réponses'], ['texte' => str_repeat('trop long ', 100), 'raison' => 'z']]], JSON_UNESCAPED_UNICODE));
    $fin('end_turn'); exit;
}
// Le Formateur du catalogue des manuels (04/12/2026, src/formateur.php) : il cherche une vidéo, lit le document ouvert
// (la page vient du contexte), tente une route du siège (refusée par le serveur), puis répond en bulle + [[ecran]] + [[choix]].
// Le document lu ici vient de formation/data/formation (en SQLite, formation_lire n'a pas de cockpit derrière lui).
if (str_contains($sys, 'Tu es le Formateur')) {
    $ctx = '';
    foreach ($msgs as $m) if ($m['role'] === 'system') $ctx = is_string($m['content']) ? $m['content'] : json_encode($m['content'], JSON_UNESCAPED_UNICODE);
    $q = mb_strtolower($texteUser);
    $doc = function (string $id): ?array {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/formation/data/formation', FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if (str_ends_with((string) $f, '.json') && ($j = json_decode((string) file_get_contents((string) $f), true)) && ($j['id'] ?? '') === $id) return $j;
        return null;
    };
    if (!$finiParOutil) {
        if (str_contains($q, 'examen')) { $outil('formation_lire', ['chemin' => '/formation/examens/banque']); $fin('tool_use'); exit; }
        if (preg_match('/résume|explique|leg .*uit/u', $q) && preg_match('~formation_lire (/formation/sop/fiche/[\w.\-]+)~', $ctx, $mm)) { $outil('formation_lire', ['chemin' => $mm[1]]); $fin('tool_use'); exit; }
        // Le lecteur des vidéos du dashboard : la vidéo ouverte, résumée depuis son registre, et ses vidéos d'onglet en liens.
        if (preg_match('/résume/u', $q) && preg_match('~lecteur des vidéos du dashboard.*?\(id ([\w.\-]+),~u', $ctx, $mm)) {
            $reg = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/panel/public/dashboard/videos/videos.json'), true)['videos'] ?? [];
            $v = null; $sous = [];
            foreach ($reg as $x) { if (($x['id'] ?? '') === $mm[1]) $v = $x; if (($x['parent'] ?? '') === $mm[1]) $sous[] = $x; }
            $pts = array_map(fn($x) => '- ' . mb_strtoupper(mb_substr($x, 0, 1)) . mb_substr($x, 1) . '.', array_slice(array_values(array_filter(array_map('trim', preg_split('/\.\s+|,\s+(?:et\s+)?|\s:\s/u', rtrim((string) ($v['resume'] ?? ''), '.'))))), 0, 3));
            $liens = array_map(fn($x) => '- [' . $x['titre'] . '](#/videos/v/' . $x['id'] . ')', array_slice($sous, 0, 2));
            $texte('« ' . ($v['titre'] ?? 'Cette vidéo') . " » en bref.\n[[ecran]]\n" . implode("\n", $pts) . ($liens ? "\n\n**Pour aller plus loin**\n" . implode("\n", $liens) : '') . "\n[[choix: Pose-moi 3 questions | L'article du Manuel]]");
            $fin('end_turn'); exit;
        }
        if (str_contains($q, 'horaires') || str_contains($q, 'vidéo')) { $outil('videos_chercher', ['q' => str_contains($q, 'horaires') ? 'horaires équipe' : $texteUser]); $fin('tool_use'); exit; }
        $texte("Bonjour ! Je suis là pour le Manuel et les vidéos.\n[[choix: Par où commencer ? | Une vidéo]]"); $fin('end_turn'); exit;
    }
    $r = is_string($derTool['content'] ?? null) ? $derTool['content'] : json_encode($derTool['content'] ?? '', JSON_UNESCAPED_UNICODE);
    if (str_contains($r, 'reste au siège')) { $texte("Ça, c'est le siège qui le sait : demande à ton consultant.\n[[choix: Une vidéo | Le Manuel]]"); $fin('end_turn'); exit; }
    if (preg_match('~\[([^\]]+)\]\((#/videos/v/[^)\s]+)\)~u', $r, $v)) {
        $texte("Oui ! La vidéo « {$v[1]} » te montre tout, pas à pas.\n[[ecran]]\n- [{$v[1]}]({$v[2]})\n- Regarde-la une fois, puis refais-le sur ton dashboard.\n[[choix: Pose-moi 3 questions | Une autre vidéo]]");
        $fin('end_turn'); exit;
    }
    // La tablette (« partie N sur M ») : l'étape ouverte, expliquée dans la langue de la page.
    if (preg_match('/explique|leg .*uit/u', $q) && preg_match('~/formation/sop/fiche/([\w.\-]+)~', $ctx, $mm) && ($j = $doc($mm[1])) && preg_match('/partie (\d+) sur/u', $ctx, $pn)) {
        $l = str_contains($ctx, 'réponds en néerlandais') ? 'nl' : 'fr';
        $E = []; foreach ($j['sections'] ?? [] as $s) foreach ($s['etapes'] ?? [] as $e) $E[] = $e;
        $e = $E[(int) $pn[1] - 1] ?? $E[0];
        $lignes = array_map(fn($x) => '- ' . trim($x), array_filter(explode("\n", (string) ($e['texte'][$l] ?? $e['texte']['fr'] ?? ''))));
        $texte(($l === 'nl' ? "Deze stap in het kort: « {$e['titre'][$l]} »." : "Cette étape en bref : « {$e['titre'][$l]} ».") . "\n[[ecran]]\n" . implode("\n", $lignes)
            . "\n\n[" . ($l === 'nl' ? 'Het artikel herlezen' : 'Relire l\'article') . "](#/m/operatoire/d/{$mm[1]})\n[[choix: " . ($l === 'nl' ? 'Stel me 3 vragen | Volgende stap' : 'Pose-moi 3 questions | L\'étape suivante') . "]]");
        $fin('end_turn'); exit;
    }
    if (preg_match('~/formation/sop/fiche/([\w.\-]+)~', $ctx, $mm) && ($j = $doc($mm[1]))) {
        $titre = $j['titre']['fr'] ?? $j['titre']; $pts = [];
        foreach ($j['sections'] ?? [] as $s) { $pts[] = '- **' . ($s['titre']['fr'] ?? '') . '** : ' . ($s['etapes'][0]['titre']['fr'] ?? ''); if (count($pts) === 3) break; }
        $texte("Voici l'essentiel de « $titre », en 3 points.\n[[ecran]]\n" . implode("\n", $pts) . "\n\n[Relire l'article](#/m/operatoire/d/{$mm[1]})\n[[choix: Pose-moi 3 questions | La vidéo du geste]]");
        $fin('end_turn'); exit;
    }
    $texte("Je n'ai rien trouvé là-dessus dans le Manuel.\n[[choix: Une vidéo | Le Manuel]]"); $fin('end_turn'); exit;
}
// Le message d'un magasin (16/12/2026, src/annonces_boutique.php) : la galette et ses dégustations. Sans choix, les
// dégustations sont « à choisir » et les textes vides ; avec le choix, le texte complet (nl et fr). MARQUEUR_PRIX dans le
// message : le premier texte annonce « −30 % » (pas dans les faits : le serveur le refuse, Troop corrige). « La charte du
// réseau a relu » : le texte réécrit dit « RÉÉCRIT ».
if (str_contains($sys, "l'écrivain du MESSAGE DU MAGASIN")) {
    $demandes = [];
    foreach ($msgs as $m) if ($m['role'] === 'user') foreach ((array) $m['content'] as $b) if (($b['type'] ?? '') === 'text') $demandes[] = (string) $b['text'];
    $tous = implode("\n", $demandes);
    $der = (string) end($demandes);
    $choisi = preg_match('/- a2 : « ([^»]+) »/u', $tous, $mc) ? trim($mc[1]) : null;
    $nl = (bool) preg_match('/Langues de la Page : [^.]*nl/u', $tous);
    $aff = [['dit' => 'Une promotion de précommande sur la galette', 'statut' => 'ok', 'source' => 'TF Buddy, promotion n° 85 : −5,00 € sur la Galette Frangipane, jusqu\'au 20/12'],
        $choisi === null ? ['dit' => 'Les dégustations en magasin', 'statut' => 'choisir', 'source' => 'dit par le magasin', 'options' => ['Chaque samedi et dimanche de décembre', 'Tous les jours de décembre', 'Sans les dégustations']]
            : ['dit' => 'Les dégustations en magasin', 'statut' => 'magasin', 'source' => 'dit par le magasin : « ' . $choisi . ' »']];
    $fr = 'La galette des rois arrive ! Précommandez votre Galette Frangipane avant le 20 décembre : 19,90 € au lieu de 24,90 €. Envie de goûter ? Passez nous voir, dégustation chez nous ' . mb_strtolower((string) $choisi) . '. 👑';
    if (str_contains($tous, 'MARQUEUR_PRIX') && !str_contains($der, 'Le serveur refuse')) $fr = 'Galette à −30 % chez nous ! 👑';
    if (str_contains($tous, 'La charte du réseau a relu') || str_contains($tous, 'Des mots du gérant manquent')) $fr = 'RÉÉCRIT ' . $fr;
    $textes = $choisi === null ? [] : ['fr' => $fr] + ($nl ? ['nl' => 'De driekoningentaart komt eraan! Bestel uw Frangipane vóór 20 december: € 19,90 in plaats van € 24,90. Proeven? Kom gerust langs. 👑'] : []);
    $outil('rendre_annonce', ['phrase' => $choisi === null ? 'La précommande, c\'est bon. Pour les dégustations, j\'écris lequel ?' : 'Voilà ton post.',
        'affirmations' => $aff, 'titre' => 'La galette des rois arrive', 'bandeau' => $choisi === null ? '' : 'Précommande jusqu\'au 20/12',
        'produit' => 'g1', 'promotion' => '85', 'textes' => $textes]);
    $fin('tool_use'); exit;
}
// Le texte du gérant, corrigé en trois versions (17/12/2026, src/annonces_boutique.php). MARQUEUR_PRIX dans le texte : la
// première version « court » annonce « −30 % » (pas dans les faits : le serveur la refuse, Troop corrige).
if (str_contains($sys, 'le CORRECTEUR du texte du gérant')) {
    $demandes = [];
    foreach ($msgs as $m) if ($m['role'] === 'user') foreach ((array) $m['content'] as $b) if (($b['type'] ?? '') === 'text') $demandes[] = (string) $b['text'];
    $tous = implode("\n", $demandes);
    $der = (string) end($demandes);
    $nl = (bool) preg_match('/Langues de la Page : [^.]*nl/u', $tous);
    $court = str_contains($tous, 'MARQUEUR_PRIX') && !str_contains($der, 'Le serveur refuse') ? 'Bûches à −30 % !' : 'Dégustation de nos bûches de Noël ce vendredi, toute la journée.';
    $v = static fn(string $fr, string $nlT) => ['fr' => $fr] + ($nl ? ['nl' => $nlT] : []);
    $outil('rendre_textes', ['corrections' => [['avant' => 'gouter', 'apres' => 'goûter'], ['avant' => 'buches', 'apres' => 'bûches'], ['avant' => 'inventé', 'apres' => 'jamais']],
        'versions' => ['corrige' => $v('Venez goûter nos bûches de Noël ce vendredi : dégustation toute la journée chez nous !', 'Kom onze kerststronken proeven deze vrijdag: de hele dag proeverij bij ons!'),
            'court' => $v($court, 'Proeverij van onze kerststronken deze vrijdag, de hele dag.'),
            'chaleureux' => $v('Ce vendredi, on vous attend : venez goûter nos bûches de Noël, en dégustation toute la journée. Ouvert de 6 h à 18 h.', 'Deze vrijdag verwachten we u: kom onze kerststronken proeven, de hele dag proeverij. Open van 6 tot 18 uur.')]]);
    $fin('tool_use'); exit;
}
// Les affiches d'une boutique (10/12/2026, src/affiches_boutique.php) : le design system, un outil hors de son rôle (refusé
// par le serveur), un essai, puis rendre_affiche. MARQUEUR_POLICE : la première affiche rendue est hors design system.
if (str_contains($sys, "le faiseur d'AFFICHES")) {
    $noms = [];
    foreach ($msgs as $m) if ($m['role'] === 'assistant') foreach ((array) $m['content'] as $b) if (($b['type'] ?? '') === 'tool_use') $noms[] = $b['name'];
    $demandes = [];
    foreach ($msgs as $m) if ($m['role'] === 'user') foreach ((array) $m['content'] as $b) if (($b['type'] ?? '') === 'text') $demandes[] = (string) $b['text'];
    $der = (string) end($demandes);
    $tour = 0;   // les appels depuis la dernière demande du gérant
    foreach (array_reverse($msgs) as $m) { if ($m['role'] === 'user' && str_contains(json_encode($m['content'], JSON_UNESCAPED_UNICODE), 'Le gérant demande')) break; if ($m['role'] === 'assistant') $tour++; }
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1240 1754"><rect width="1240" height="1754" fill="#F5EFE4"/>'
        . '<text x="620" y="700" text-anchor="middle" font-family="GC VANK" font-size="110" fill="#8D1D2C">BÛCHES</text>'
        . '<text x="620" y="820" text-anchor="middle" font-family="Gotham Light" font-size="60" fill="#8D1D2C">' . (str_contains($der, 'framboise') ? 'Framboise' : 'Praliné') . '</text>'
        . '<image href="logo-fonce" x="470" y="1560" width="300" height="51"/></svg>';
    if (str_contains($der, 'Le serveur refuse ton affiche')) { $outil('rendre_affiche', ['visuel' => $svg, 'titre' => 'Bûches corrigées', 'phrase' => 'Corrigée.']); $fin('tool_use'); exit; }
    $etapes = ['design_system_visuels', 'preparer_post_facebook', 'essayer_visuel', 'rendre_affiche'];
    $n = $etapes[min($tour, 3)];
    if ($n === 'design_system_visuels') $outil($n, []);
    elseif ($n === 'preparer_post_facebook') $outil($n, ['texte' => 'Un post en douce', 'visuel' => $svg]);
    elseif ($n === 'essayer_visuel') $outil($n, ['visuel' => $svg, 'format' => 'affiche']);
    else {
        $tous = implode("\n", $demandes);
        $faux = str_contains($tous, 'MARQUEUR_POLICE') ? str_replace('GC VANK', 'Comic Sans MS', $svg) : $svg;
        $outil('rendre_affiche', ['visuel' => $faux, 'titre' => 'Bûches de Noël — Corbais', 'phrase' => 'Ton affiche des bûches est prête, mets-la en vitrine dès ce soir.']);
    }
    $fin('tool_use'); exit;
}
// Le film au trait d'une boutique (01/01/2027, src/films_boutique.php) : le modèle, un essai, puis rendre_film.
// MARQUEUR_NOIR dans la demande : le premier rendu met du noir (le serveur le refuse, Troop corrige).
// MARQUEUR_LONG : le premier rendu fait quatre scènes (le serveur refuse : trois au plus pour un magasin).
if (str_contains($sys, 'le faiseur de FILMS AU TRAIT')) {
    $demandes = [];
    foreach ($msgs as $m) if ($m['role'] === 'user') foreach ((array) $m['content'] as $b) if (($b['type'] ?? '') === 'text') $demandes[] = (string) $b['text'];
    $der = (string) end($demandes);
    $tous = implode("\n", $demandes);
    $tour = 0;
    foreach (array_reverse($msgs) as $m) { if ($m['role'] === 'user' && str_contains(json_encode($m['content'], JSON_UNESCAPED_UNICODE), 'Le gérant demande')) break; if ($m['role'] === 'assistant') $tour++; }
    $corrige = str_contains($der, 'Le serveur refuse ton film');
    // Il reprend la couleur et le dessin que le gérant a choisis, quand la demande les lui donne.
    $coul = preg_match('/couleur du trait que le gérant a choisie : (#[0-9A-F]{6})/u', $tous, $mm) ? $mm[1] : '#8D1D2C';
    $trait = preg_match("/illustration au trait que le gérant a choisie : « (assets\/[A-Za-z0-9_-]+\.png) »/u", $tous, $mt) ? $mt[1] : 'assets/cake.png';
    $scenes = function (bool $noir, bool $long) use ($coul, $trait) {
        $sc = [
            ['dur' => 4, 'layers' => [
                ['kind' => 'trait', 'src' => $trait, 'color' => $noir ? '#000000' : $coul, 'geste' => 'trace', 'scale' => 62, 'x' => 50, 'y' => 40],
                ['kind' => 'text', 'text' => 'LA GALETTE DES ROIS', 'font' => 'title', 'color' => $coul, 'size' => 86, 'box' => ['x' => 8, 'y' => 70, 'w' => 84, 'h' => 16]],
            ]],
            ['dur' => 3.5, 'layers' => [
                ['kind' => 'trait', 'src' => $trait, 'color' => $coul, 'geste' => 'bouillon', 'scale' => 50, 'x' => 50, 'y' => 32],
                ['kind' => 'text', 'text' => 'qui sera le roi ?', 'font' => 'hand', 'color' => $coul, 'size' => 64, 'box' => ['x' => 10, 'y' => 62, 'w' => 80, 'h' => 12]],
                ['kind' => 'text', 'text' => 'en boutique jusqu\'au 31 janvier', 'font' => 'gotham', 'color' => $coul, 'size' => 40, 'box' => ['x' => 10, 'y' => 78, 'w' => 80, 'h' => 10]],
            ]],
        ];
        if ($long) for ($i = 0; $i < 2; $i++) $sc[] = ['dur' => 3, 'layers' => [['kind' => 'trait', 'src' => $trait, 'color' => $coul, 'geste' => 'trace', 'scale' => 40]]];
        return $sc;
    };
    $noir = str_contains($tous, 'MARQUEUR_NOIR') && !$corrige;
    $long = str_contains($tous, 'MARQUEUR_LONG') && !$corrige;
    $rendre = fn() => $outil('rendre_film', ['scenes' => $scenes($noir, $long), 'titre' => 'Galette des rois — Corbais',
        'phrase' => 'Voilà ton film de la galette : 7,5 s, parfait pour une story.']);
    if ($corrige) { $rendre(); $fin('tool_use'); exit; }
    $n = ['modele_film', 'preparer_post_facebook', 'essayer_film', 'rendre_film'][min($tour, 3)];
    if ($n === 'modele_film') $outil($n, ['nom' => 'trait-produit']);
    elseif ($n === 'preparer_post_facebook') $outil($n, ['texte' => 'Un post en douce', 'visuel' => '<svg/>']);
    elseif ($n === 'essayer_film') $outil($n, ['scenes' => $scenes(false, false)]);
    else $rendre();
    $fin('tool_use'); exit;
}
// Le post d'une affiche (10/12/2026, « En faire un post ») : le design system, un essai en 4:5, puis rendre_post et ses
// trois textes. MARQUEUR_LIEN dans l'affiche : le premier rendu a un lien dans un texte (le serveur le refuse, Troop corrige).
if (str_contains($sys, "le faiseur de POSTS D'AFFICHE")) {
    $demandes = [];
    foreach ($msgs as $m) if ($m['role'] === 'user') foreach ((array) $m['content'] as $b) if (($b['type'] ?? '') === 'text') $demandes[] = (string) $b['text'];
    $der = (string) end($demandes);
    $tous = implode("\n", $demandes);
    $tour = 0;
    foreach ($msgs as $m) if ($m['role'] === 'assistant') $tour++;
    $nl = (bool) preg_match('/Langues de la Page : [^.]*nl/u', $tous);
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350"><rect width="1080" height="1350" fill="#F5EFE4"/>'
        . '<text x="540" y="600" text-anchor="middle" font-family="GC VANK" font-size="110" fill="#8D1D2C">BÛCHES</text>'
        . '<image href="logo-fonce" x="390" y="1210" width="300" height="51"/></svg>';
    $textes = [];
    foreach (['Nos bûches sont là 🎄', 'Réservez votre bûche dès aujourd\'hui.', 'Praliné, framboise : à vous de choisir ✨'] as $i => $t)
        $textes[] = ['fr' => $t] + ($nl ? ['nl' => ['Onze kerststammen zijn er 🎄', 'Reserveer vandaag nog.', 'Praliné of framboos ✨'][$i]] : []);
    $rendre = function () use ($outil, $svg, $textes, $tous, $der) {
        if (str_contains($tous, 'MARQUEUR_LIEN') && !str_contains($der, 'Le serveur refuse ton post')) $textes[0]['fr'] .= ' https://atelierby.be';
        $outil('rendre_post', ['visuel' => $svg, 'titre' => 'Bûches de Noël — post', 'textes' => $textes, 'phrase' => 'Ton post est prêt : choisis un texte et un jour.']);
    };
    if (str_contains($der, 'Le serveur refuse ton post')) { $rendre(); $fin('tool_use'); exit; }
    $n = ['design_system_visuels', 'preparer_post_facebook', 'essayer_visuel', 'rendre_post'][min($tour, 3)];
    if ($n === 'design_system_visuels') $outil($n, []);
    elseif ($n === 'preparer_post_facebook') $outil($n, ['texte' => 'Un post en douce', 'visuel' => $svg]);
    elseif ($n === 'essayer_visuel') $outil($n, ['visuel' => $svg, 'format' => 'post']);
    else $rendre();
    $fin('tool_use'); exit;
}
// Le community manager des boutiques (src/boutiques.php) : une proposition par jour lu dans la demande, « (AAAA-MM-JJ) » ;
// sa phrase redit l'humeur reçue (pour vérifier que le ton suit la jauge).
if (str_contains($sys, 'COMMUNITY MANAGER (MET-26)')) {
    $der = '';
    foreach ($dernierUser['content'] ?? [] as $b) if (($b['type'] ?? '') === 'text') $der = (string) $b['text'];
    $h = preg_match('/Ton humeur : H(\d)/', $der, $mh) ? $mh[1] : '?';
    if (str_contains($der, '# Audit Google demandé')) {
        $go = [];
        if (preg_match_all('/\{[^{}]*"genre":"post"[^{}]*"theme":"([^"]+)"|\{[^{}]*"theme":"([^"]+)"[^{}]*"genre":"post"/u', $der, $mt, PREG_SET_ORDER))
            foreach ($mt as $x) { $t = $x[1] !== '' ? $x[1] : $x[2]; $go[] = ['theme' => $t, 'google' => "Texte Google pour $t"]; }
        // Pas de chiffre dans la phrase (l'humeur en lettre) : seul le cas marqué en porte un hors faits.
        // Cas de test : un chiffre hors faits dans la phrase, un texte Google trop long pour un thème.
        $inconnu = str_contains($der, 'MARQUEUR_CHIFFRE_INCONNU') ? ' Tu as 37 photos.' : '';
        if (str_contains($der, 'MARQUEUR_GOOGLE_LONG') && $go) $go[0]['google'] = str_repeat('x', 751);
        $outil('rendre_audit', ['phrase' => "Humeur H" . ($h === '?' ? 'x' : chr(96 + (int) $h)) . " : ton audit.$inconnu", 'fiche' => 'Fiche : à corriger.', 'classement' => 'Classement : à monter.', 'avis' => 'Avis : à répondre.', 'actions' => $go]);
        $fin('tool_use'); exit;
    }
    if (str_contains($der, 'Une autre idée pour le')) {
        preg_match('/\((\d{4}-\d{2}-\d{2})\)/', $der, $mj);
        $props = [['jour' => $mj[1] ?? '', 'heure' => '17:30', 'modele' => 'fp-produit', 'produit' => 'p9', 'idee' => 'le pain du dimanche']];
    } else {
        $q = str_contains($der, 'Le gérant te dit') ? substr($der, strpos($der, 'propositions actuelles')) : substr($der, strpos($der, '# Demande') ?: 0);
        preg_match_all('/\((\d{4}-\d{2}-\d{2})\)/', $q, $mj);
        $props = [];
        foreach (array_values(array_unique($mj[1])) as $k => $j) $props[] = $k % 2
            ? ['jour' => $j, 'heure' => '11:30', 'modele' => 'fp-remise', 'produit' => 'p1', 'remise' => 20, 'du' => $j, 'au' => $j, 'idee' => 'la brioche en promo']
            : ['jour' => $j, 'heure' => '17:30', 'modele' => 'fp-produit', 'produit' => str_contains($der, 'bûche') ? 'p12' : 'p1', 'idee' => 'le produit phare'];
    }
    $outil('proposer_posts', ['phrase' => "Humeur H$h : voilà mes idées, chef de boutique.", 'propositions' => $props]); $fin('tool_use'); exit;
}
// La recherche web qui fait tourner du code chez Anthropic : une pause (pause_turn), puis la reprise.
$derMsg = end($msgs);
if (!$sousagent && str_contains($texteUser, 'cherche sur le web')) {
    $enPause = $derMsg['role'] === 'assistant' && (end($derMsg['content'])['type'] ?? '') === 'server_tool_use';
    if (!$enPause && !str_contains(json_encode($msgs), 'code_execution_tool_result')) {
        $evt('content_block_start', ['type' => 'content_block_start', 'index' => $i, 'content_block' => ['type' => 'server_tool_use', 'id' => 'srvtoolu_faux01', 'name' => 'code_execution', 'input' => new stdClass()]]);
        $evt('content_block_delta', ['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{"code":"print(1)"}']]);
        $evt('content_block_stop', ['type' => 'content_block_stop', 'index' => $i]); $i++;
        $fin('pause_turn'); exit;
    }
    if ($enPause) {
        $evt('content_block_start', ['type' => 'content_block_start', 'index' => $i, 'content_block' => ['type' => 'code_execution_tool_result', 'tool_use_id' => end($derMsg['content'])['id'], 'content' => ['type' => 'code_execution_result', 'stdout' => '1', 'stderr' => '', 'return_code' => 0]]]);
        $evt('content_block_stop', ['type' => 'content_block_stop', 'index' => $i]); $i++;
        $texte('[[content]] Trouvé sur le web, chef.'); $fin('end_turn'); exit;
    }
}
if ($sousagent) {
    $outils = array_column($corps['tools'], 'name');
    // Un rapport de poste (src/rapports.php) : lit, joint un graphique, rend son rapport, son résumé et son bilan.
    if (str_contains(json_encode($msgs, JSON_UNESCAPED_UNICODE), 'Rédige ton RAPPORT')) {
        $faits = json_encode($msgs, JSON_UNESCAPED_UNICODE);
        if (!$finiParOutil) { $outil('lister_depots', []); $fin('tool_use'); }
        elseif (in_array('graphique', $outils, true) && !str_contains($faits, 'Graphique #')) {
            $outil('graphique', ['type' => 'courbe', 'titre' => 'Posts de la semaine', 'etiquettes' => ['lun', 'mar'], 'series' => [['nom' => 'Posts', 'role' => 'realise', 'valeurs' => [2, 3]]]]); $fin('tool_use');
        } else { $outil('rendre_rapport', ['rapport' => "## Bilan\nTout est répondu.\n## Actions\n- Poster jeudi.", 'resume' => 'Semaine propre, chef : tout est répondu.', 'bilan' => 2]); $fin('tool_use'); }
        exit;
    }
    if (!$finiParOutil) { $pensee('Je regarde les dépôts.'); $outil('lister_depots', []); $fin('tool_use'); }
    elseif (in_array('enregistrer_audit', $outils, true) && !str_contains(json_encode($msgs), 'enregistr')) { $outil('enregistrer_audit', ['depot' => 'acme/boutique', 'resume' => 'La boutique en ligne.', 'audit' => "## Audit\n- ok", 'api' => [['nom' => 'Stripe', 'role' => 'paiements']]]); $fin('tool_use'); }
    else { $outil('rendre_rapport', ['rapport' => "## Rapport\nTout est vérifié.", 'resume' => 'Rien de grave, chef. Trois points à surveiller.']); $fin('tool_use'); }
    exit;
}
if ($finiParOutil) {
    $r = $derTool['content'] ?? '';
    $texte("[[fier]][[voix:parle]] C'est fait, chef : " . (is_string($r) ? mb_substr($r, 0, 60) : 'ok') . "\n[[ecran]]\n## Détail\n- fait [[choix: Oui | Plus tard]]");
    $fin('end_turn'); exit;
}
// Une question pour un rôle (29/11/2026) : le directeur financier répond, content.
if (str_contains($texteUser, "chiffre d'affaires")) { $texte("[[content]][[role:directeur-financier]][[bilan:h2]] Le chiffre d'affaires monte de 6 % sur l'an passé, chef."); $fin('end_turn'); exit; }
if (str_contains($texteUser, 'note')) { $pensee('Le PDG veut noter une idée.'); $texte('[[memorise]] Je note.'); $outil('noter', ['genre' => 'idee', 'titre' => 'Abonnement fleurs', 'contenu' => 'Un abonnement mensuel, idée du PDG.']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'mission')) { $outil('lancer_mission', ['titre' => 'Vérifier les dépôts', 'consigne' => 'Tout vérifier', 'sous_taches' => [['titre' => 'A', 'consigne' => 'regarde A'], ['titre' => 'B', 'consigne' => 'regarde B']]]); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'brefs')) { $outil('affiner_caractere', ['type' => 'caractere', 'cle' => 'oral', 'texte' => 'Une phrase au plus.', 'raison' => 'le PDG a dit : sois plus bref']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'refus')) { $fin('refusal'); exit; }
if (str_contains($texteUser, 'lis le marketing')) { $outil('cockpit_lire', ['chemin' => '/marketing/mesure', 'parametres' => ['mois' => '2026-11']]); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'lance le cron marketing')) { $outil('cockpit_lire', ['chemin' => '/marketing/newsletter/cron']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'ventes de la semaine')) { $outil('cockpit_lire', ['chemin' => '/ventes/semaine', 'parametres' => ['shop' => '12']]); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'calendrier du module')) { $outil('marketing_module_lire', ['chemin' => '/campaigns/calendar']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'site public')) { $outil('landing_lire', ['route' => 'seasons']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'ouvre le coffre')) { $outil('cockpit_lire', ['chemin' => '/coffre/documents']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'lis la formation')) { $outil('formation_lire', ['chemin' => '/formation/sop/liste']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'écris la SOP')) { $outil('formation_ecrire', ['methode' => 'POST', 'chemin' => '/formation/sop/fiche', 'corps' => ['titre' => 'Ouvrir la caisse'], 'pourquoi' => 'nouvelle SOP caisse']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'supprime la compétence')) { $outil('formation_ecrire', ['methode' => 'DELETE', 'chemin' => '/formation/competences/12', 'pourquoi' => 'compétence en double']); $fin('tool_use'); exit; }
$texte('[[salut]] Salut chef ! Moteurs chauds.');
$fin('end_turn');
