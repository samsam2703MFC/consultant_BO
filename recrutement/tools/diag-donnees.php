<?php
/**
 * Diagnostic des données du CRM — LECTURE SEULE.
 *
 * Envoyé au serveur par le workflow « Diagnostic des données » (stdin, aucun
 * fichier déposé). Il ne contient que des SELECT : la seule question posée est
 * « que contient réellement la base ? » quand l'écran affiche zéro candidat.
 */

$cfg = @include '/var/www/crm/public/api/config.local.php';
if (!is_array($cfg) || empty($cfg['db'])) {
    echo "  config.local.php illisible — impossible de joindre la base.\n";
    exit;
}
$d = $cfg['db'];
try {
    $pdo = new PDO(
        "mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4",
        $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (Throwable $e) {
    echo '  connexion MySQL KO : ' . $e->getMessage() . "\n";
    exit;
}

echo "— Tables sensibles —\n";
foreach (['crm_candidates', 'crm_candidate_docs', 'crm_notes', 'crm_stages'] as $t) {
    try {
        $ok = (bool) $pdo->query("SHOW TABLES LIKE " . $pdo->quote($t))->fetch();
        printf("  %-24s : %s\n", $t, $ok ? 'présente' : 'MANQUANTE');
    } catch (Throwable $e) { printf("  %-24s : ERREUR %s\n", $t, $e->getMessage()); }
}

echo "\n— Ce que contient la base —\n";
$compteurs = [
    'candidats — total'     => 'SELECT COUNT(*) FROM crm_candidates',
    'candidats — actifs'    => 'SELECT COUNT(*) FROM crm_candidates WHERE closed = 0',
    'candidats — clos'      => 'SELECT COUNT(*) FROM crm_candidates WHERE closed = 1',
    'clos automatiquement'  => 'SELECT COUNT(*) FROM crm_candidates WHERE auto_archived = 1',
    'clos « sans réponse »' => 'SELECT COUNT(*) FROM crm_candidates WHERE silence_closed_at IS NOT NULL',
    'étapes du parcours'    => 'SELECT COUNT(*) FROM crm_stages',
    'notes'                 => 'SELECT COUNT(*) FROM crm_notes',
    'messages'              => 'SELECT COUNT(*) FROM crm_messages',
    'emplacements actifs'   => 'SELECT COUNT(*) FROM crm_cd_opportunities WHERE archived = 0',
    'implantations'         => 'SELECT COUNT(*) FROM crm_loc',
    'comptes consultants'   => 'SELECT COUNT(*) FROM crm_users',
];
foreach ($compteurs as $libelle => $sql) {
    try { printf("  %-24s : %s\n", $libelle, $pdo->query($sql)->fetchColumn()); }
    catch (Throwable $e) {
        // « Leads sans réponse » jamais activé : sa colonne n'existe pas encore — pas une erreur.
        if (str_contains($e->getMessage(), "silence_closed_at")) printf("  %-24s : 0 (fonction « Leads sans réponse » jamais activée)\n", $libelle);
        else printf("  %-24s : ERREUR %s\n", $libelle, $e->getMessage());
    }
}

// La feuille du parcours : quelles cases et quel délai portent les étapes
// (posés une fois par crm_jalons_feuille_2026_10, d'après le NOM de l'étape).
echo "\n— Étapes : cases à cocher et délai (feuille du parcours) —\n";
try {
    $has = (bool) $pdo->query("SHOW COLUMNS FROM crm_stages LIKE 'jalons'")->fetch();
    if (!$has) echo "  colonne jalons absente (le CRM ne s'est pas encore ouvert depuis la mise en ligne)\n";
    else foreach ($pdo->query('SELECT position, name, jalons, delai_min, delai_unite FROM crm_stages ORDER BY position') as $r) {
        $j = json_decode((string) ($r['jalons'] ?? ''), true) ?: [];
        $req = count(array_filter($j, fn ($x) => !empty($x['requis'])));
        printf("  %2d. %-32s %d case(s)%s%s\n", (int) $r['position'] + 1, mb_substr((string) $r['name'], 0, 32), count($j),
            $req ? " · $req requise(s)" : '', $r['delai_min'] ? " · délai {$r['delai_min']} {$r['delai_unite']}" : '');
    }
    $f = $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'jalons_feuille_2026_10'")->fetchColumn();
    echo '  reprise jalons_feuille_2026_10 : ' . ($f === '1' ? 'faite' : 'pas encore') . "\n";
    $f = $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'nouveau_raz_2026_10'")->fetchColumn();
    echo '  badge « Nouveau » remis à zéro (nouveau_raz_2026_10) : ' . ($f === '1' ? 'fait' : 'pas encore') . "\n";
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

// « Qui a reçu le premier e-mail ? » (client, oct. 2026) — comptes seulement,
// aucun nom : dossiers ouverts, selon ce que la messagerie du CRM a tracé
// (e-mails sortants rattachés par nom ou par adresse).
echo "\n— Premier e-mail de contact : qui l'a reçu ? (dossiers ouverts, comptes) —\n";
try {
    $sortants = [];   // clé nom|email → ['ok' => n, 'ko' => n, 'premier' => date]
    foreach ($pdo->query("SELECT prospect, LOWER(TRIM(to_addr)) AS a, status, created_by, created_at FROM crm_messages
                           WHERE direction = 'sortant' AND channel = 'email'") as $m) {
        foreach (['n:' . (string) $m['prospect'], 'e:' . (string) $m['a']] as $k) {
            if ($k === 'n:' || $k === 'e:') continue;
            $ok = in_array((string) $m['status'], ['envoye', 'sent'], true);
            $sortants[$k]['ok'] = ($sortants[$k]['ok'] ?? 0) + ($ok ? 1 : 0);
            $sortants[$k]['ko'] = ($sortants[$k]['ko'] ?? 0) + ($ok ? 0 : 1);
            if ($ok && (!isset($sortants[$k]['par']) || (string) $m['created_at'] < $sortants[$k]['t'])) {
                $sortants[$k]['t'] = (string) $m['created_at'];
                $sortants[$k]['par'] = (string) $m['created_by'];
            }
        }
    }
    $entrants = [];
    foreach ($pdo->query("SELECT DISTINCT prospect FROM crm_messages WHERE direction = 'entrant' AND channel = 'email' AND prospect IS NOT NULL
                           AND (tags IS NULL OR tags NOT IN ('Rebond', 'Retard'))") as $r) $entrants[(string) $r['prospect']] = true;
    $repondu = [];
    foreach ($pdo->query('SELECT DISTINCT LOWER(email) e FROM crm_form_answers') as $r) $repondu[(string) $r['e']] = true;
    $notes = [];
    foreach ($pdo->query("SELECT DISTINCT c.name FROM crm_notes n JOIN crm_candidates c ON c.id = n.candidate_id WHERE n.body LIKE '%Importé depuis %'") as $r) $notes[(string) $r['name']] = true;
    $t = ['ouverts' => 0, 'sans_email' => 0, 'parti' => 0, 'echec_seul' => 0, 'jamais' => 0, 'jamais_import' => 0, 'jamais_etape1' => 0,
          'parti_auto' => 0, 'parti_crm' => 0, 'parti_repondu' => 0, 'parti_questionnaire' => 0];
    $parMois = [];
    foreach ($pdo->query('SELECT name, email, stage_idx, lead_at, created_at FROM crm_candidates WHERE closed = 0') as $c) {
        $t['ouverts']++;
        $e = strtolower(trim((string) $c['email']));
        $n = (string) $c['name'];
        if ($e === '') { $t['sans_email']++; continue; }
        $a = $sortants['n:' . $n] ?? null; $b = $sortants['e:' . $e] ?? null;
        $ok = ($a['ok'] ?? 0) + ($b['ok'] ?? 0); $ko = ($a['ko'] ?? 0) + ($b['ko'] ?? 0);
        $mois = substr((string) ($c['lead_at'] ?: $c['created_at']), 0, 7);
        if ($ok > 0) {
            $t['parti']++;
            $par = (string) (($a['par'] ?? '') ?: ($b['par'] ?? ''));
            $t[$par === 'Formulaire site' ? 'parti_auto' : 'parti_crm']++;
            if (isset($entrants[$n])) $t['parti_repondu']++;
            if (isset($repondu[$e])) $t['parti_questionnaire']++;
            $parMois[$mois]['ok'] = ($parMois[$mois]['ok'] ?? 0) + 1;
        } elseif ($ko > 0) {
            $t['echec_seul']++;
            $parMois[$mois]['ko'] = ($parMois[$mois]['ko'] ?? 0) + 1;
        } else {
            $t['jamais']++;
            if (isset($notes[$n])) $t['jamais_import']++;
            if ((int) $c['stage_idx'] === 0) $t['jamais_etape1']++;
            $parMois[$mois]['jamais'] = ($parMois[$mois]['jamais'] ?? 0) + 1;
        }
    }
    printf("  %d dossiers ouverts · %d sans adresse e-mail\n", $t['ouverts'], $t['sans_email']);
    printf("  1er e-mail PARTI      : %3d  (accusé automatique %d · depuis le CRM %d) — dont %d ont répondu par e-mail, %d ont rempli un questionnaire\n",
        $t['parti'], $t['parti_auto'], $t['parti_crm'], $t['parti_repondu'], $t['parti_questionnaire']);
    printf("  seulement des ÉCHECS  : %3d\n", $t['echec_seul']);
    printf("  JAMAIS d'e-mail       : %3d  (dont %d importés en silence, %d encore à l'étape 1)\n", $t['jamais'], $t['jamais_import'], $t['jamais_etape1']);
    ksort($parMois);
    foreach ($parMois as $m => $v) printf("    arrivés %s : parti %3d · échec %2d · jamais %3d\n", $m ?: '????-??', $v['ok'] ?? 0, $v['ko'] ?? 0, $v['jamais'] ?? 0);
    $rebonds = (int) $pdo->query("SELECT COUNT(*) FROM crm_messages WHERE direction = 'entrant'
                                   AND (from_addr LIKE 'mailer-daemon@%' OR from_addr LIKE 'postmaster@%'
                                        OR subject LIKE '%Undeliver%' OR subject LIKE '%Delivery Status%' OR subject LIKE '%Non remis%' OR subject LIKE '%non distribu%')")->fetchColumn();
    echo "  e-mails revenus (rebonds lus dans la boîte de l'équipe) : $rebonds\n";
    // Rangés par le CRM (étiquette « Rebond », oct. 2026) : rattachés à une fiche, ou pas.
    try {
        $rb = $pdo->query("SELECT SUM(prospect IS NOT NULL AND prospect <> '') AS lies, COUNT(*) AS n FROM crm_messages WHERE direction = 'entrant' AND tags = 'Rebond'")->fetch();
        printf("    rangés « Rebond » : %d, dont %d rattachés à une fiche\n", (int) $rb['n'], (int) $rb['lies']);
        // Pourquoi un rebond n'a pas de fiche : adresse lue ou non, son domaine,
        // une fiche (même close) à cette adresse ? Jamais l'adresse elle-même.
        $fiches = [];
        foreach ($pdo->query("SELECT LOWER(TRIM(email)) e, closed FROM crm_candidates WHERE email <> ''") as $c) $fiches[(string) $c['e']] = (int) $c['closed'];
        foreach ($pdo->query("SELECT created_at, LOWER(TRIM(to_addr)) a, LEFT(COALESCE(error, ''), 70) m, LENGTH(body) lb FROM crm_messages
                               WHERE direction = 'entrant' AND tags = 'Rebond' AND (prospect IS NULL OR prospect = '') ORDER BY created_at") as $r) {
            $a = (string) $r['a'];
            printf("      sans fiche · %s · adresse %s%s · corps %d car. · %s\n", substr((string) $r['created_at'], 0, 10),
                $a === '' ? 'NON LUE' : 'lue (@' . substr(strrchr($a, '@'), 1) . ')',
                $a === '' ? '' : (isset($fiches[$a]) ? ' — une fiche l\'a (' . ($fiches[$a] ? 'close' : 'ouverte') . ')' : ' — aucune fiche à cette adresse'),
                (int) $r['lb'], preg_replace('/[\w.+-]+@[\w.-]+/', '<adresse>', (string) $r['m']) ?: '(raison non lue)');
        }
    } catch (Throwable $e) { echo "    rangement des rebonds : pas encore passé\n"; }
    try {
        $ov = (int) $pdo->query('SELECT COUNT(DISTINCT LOWER(email)) FROM crm_form_tokens WHERE opened_at IS NOT NULL')->fetchColumn();
        echo "  liens de questionnaire ouverts (preuve de réception) : $ov adresse(s)\n";
    } catch (Throwable $e) { echo "  liens de questionnaire ouverts : colonne opened_at pas encore créée\n"; }
    $raisons = $pdo->query("SELECT LEFT(COALESCE(error, '?'), 60) r, COUNT(*) n FROM crm_messages WHERE direction = 'sortant' AND channel = 'email' AND status NOT IN ('envoye', 'sent')
                             GROUP BY r ORDER BY n DESC LIMIT 5")->fetchAll();
    foreach ($raisons as $r) printf("    échec : %3d × %s\n", (int) $r['n'], preg_replace('/[\w.+-]+@[\w.-]+/', '<adresse>', (string) $r['r']));
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

// « Ont-ils répondu au formulaire ? » — par étape : le questionnaire relié,
// combien de dossiers ouverts y sont, combien l'ont rempli, combien ont
// répondu par e-mail après le premier envoi. Comptes seulement.
echo "\n— Questionnaires par étape et réponses (dossiers ouverts) —\n";
try {
    $mods = [];
    foreach ($pdo->query("SELECT stage_idx, title, config, enabled, required FROM crm_stage_modules WHERE module_key = 'questionnaire' ORDER BY stage_idx, position") as $m) {
        $fid = (int) ((json_decode((string) $m['config'], true) ?: [])['formId'] ?? 0);
        $mods[(int) $m['stage_idx']][] = ['fid' => $fid, 'titre' => (string) $m['title'], 'on' => (int) $m['enabled'], 'req' => (int) $m['required']];
    }
    $forms = [];
    foreach ($pdo->query('SELECT id, name FROM crm_forms') as $f) $forms[(int) $f['id']] = (string) $f['name'];
    $rep = [];   // email|formId
    foreach ($pdo->query('SELECT DISTINCT LOWER(email) AS e, form_id FROM crm_form_answers') as $r) $rep[$r['e'] . '|' . $r['form_id']] = true;
    $repAny = [];
    foreach ($rep as $k => $_) $repAny[substr($k, 0, strrpos($k, '|'))] = true;
    $entrants = [];
    foreach ($pdo->query("SELECT prospect, COUNT(*) n FROM crm_messages WHERE direction = 'entrant' AND channel = 'email' AND prospect IS NOT NULL GROUP BY prospect") as $r) $entrants[(string) $r['prospect']] = (int) $r['n'];
    $parEtape = [];
    foreach ($pdo->query('SELECT name, email, stage_idx FROM crm_candidates WHERE closed = 0') as $c) {
        $i = (int) $c['stage_idx']; $e = strtolower(trim((string) $c['email']));
        $parEtape[$i]['n'] = ($parEtape[$i]['n'] ?? 0) + 1;
        if ($e !== '' && isset($repAny[$e])) $parEtape[$i]['form'] = ($parEtape[$i]['form'] ?? 0) + 1;
        if (isset($entrants[(string) $c['name']])) $parEtape[$i]['mail'] = ($parEtape[$i]['mail'] ?? 0) + 1;
    }
    foreach ($pdo->query('SELECT position, name FROM crm_stages ORDER BY position') as $s) {
        $i = (int) $s['position'];
        $q = array_map(fn ($m) => "#{$m['fid']} « " . mb_substr($forms[$m['fid']] ?? $m['titre'], 0, 30) . ' »' . ($m['on'] ? '' : ' (éteint)') . ($m['req'] ? ' requis' : ''), $mods[$i] ?? []);
        printf("  %2d. %-26s %3d ouverts · formulaire rempli %3d · e-mail reçu %3d · %s\n", $i + 1, mb_substr((string) $s['name'], 0, 26),
            $parEtape[$i]['n'] ?? 0, $parEtape[$i]['form'] ?? 0, $parEtape[$i]['mail'] ?? 0, $q ? implode(', ', $q) : 'aucun questionnaire relié');
    }
    foreach ($forms as $id => $nom) {
        $n = 0; foreach ($rep as $k => $_) if (str_ends_with($k, '|' . $id)) $n++;
        printf("  formulaire #%-3d %-40s : %d répondant(s)\n", $id, mb_substr($nom, 0, 40), $n);
    }
    // Questionnaire candidat franchise (oct. 2026) : reprises et adresse des
    // liens #q= (portal_url, sinon site_url + /espace-candidat/). Des adresses
    // de pages, pas des secrets.
    $reg = [];
    foreach ($pdo->query("SELECT skey, svalue FROM crm_settings WHERE skey IN ('questionnaire_franchise_2026_10','etape1_formulaire_2026_10','questionnaire_etape1_avant_2026_10','portal_url','site_url')") as $r) $reg[$r['skey']] = (string) $r['svalue'];
    echo '  reprise questionnaire_franchise_2026_10 : ' . (($reg['questionnaire_franchise_2026_10'] ?? '') === '1' ? 'faite' : 'pas encore')
        . (isset($reg['questionnaire_etape1_avant_2026_10']) ? ' · étape 1 avant : ' . $reg['questionnaire_etape1_avant_2026_10'] : '') . "\n";
    echo '  reprise etape1_formulaire_2026_10 (e-mail Dossier reçu) : ' . (($reg['etape1_formulaire_2026_10'] ?? '') === '1' ? 'faite' : 'pas encore') . "\n";
    $base = trim($reg['portal_url'] ?? '') !== '' ? trim($reg['portal_url']) : (trim($reg['site_url'] ?? '') !== '' ? rtrim(trim($reg['site_url']), '/') . '/espace-candidat/' : '(déduite de la requête)');
    echo '  liens des questionnaires : ' . preg_replace('/[?#].*$/', '', $base) . "#q=…\n";
    $c1 = (string) $pdo->query('SELECT email_body FROM crm_stages ORDER BY position LIMIT 1')->fetchColumn();
    echo '  e-mail étape 1 : ' . (strpos($c1, '{formulaire}') !== false ? 'cite {formulaire}' : 'ne cite PAS {formulaire}')
        . (strpos($c1, 'Quel âge avez-vous') !== false ? ' · encore les six questions' : '') . "\n";
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

echo "\n— Les 12 dernières fiches (par id) —\n";
try {
    // Sans nom ni motif libre (le journal GitHub n'est pas un endroit pour des données personnelles).
    $rows = $pdo->query('SELECT id, stage_idx, closed, closed_date FROM crm_candidates ORDER BY id DESC LIMIT 12')->fetchAll();
    if (!$rows) echo "  (aucune ligne dans crm_candidates)\n";
    foreach ($rows as $r) {
        printf("  #%-5s étape %-3s %s\n", $r['id'], (int) $r['stage_idx'] + 1, $r['closed'] ? "CLOS · {$r['closed_date']}" : 'actif');
    }
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

echo "\n— Emplacements (crm_cd_opportunities), tels que l'API les lit —\n";
try {
    foreach ($pdo->query("SELECT o.id, o.city, o.spot, o.kind, o.archived, o.assigned_candidate_id, c.name AS assigned_name, o.photo, o.market_pre_file, o.market_full_file
                          FROM crm_cd_opportunities o LEFT JOIN crm_candidates c ON c.id = o.assigned_candidate_id ORDER BY o.archived, o.position, o.id") as $r) {
        printf("  #%-3s %-14s %-24s %-9s %s %s\n    photo=%s pré=%s étude=%s\n", $r['id'], mb_substr((string) $r['city'], 0, 14), mb_substr((string) $r['spot'], 0, 24), $r['kind'],
            $r['archived'] ? 'ARCHIVÉ' : 'actif  ', $r['assigned_candidate_id'] ? '★ fiche #' . $r['assigned_candidate_id'] : '',
            $r['photo'] ? 'oui' : 'non', $r['market_pre_file'] ? 'oui' : 'non', $r['market_full_file'] ? 'oui' : 'non');
    }
} catch (Throwable $e) { echo '  ERREUR (la requête de l’API échouerait aussi) : ' . $e->getMessage() . "\n"; }
try {
    $b = (string) $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'opp_noms_2026_10_bilan'")->fetchColumn();
    echo '  noms remis en forme : ' . ($b !== '' ? $b : 'pas encore passé (au prochain chargement du CRM)') . "\n";
} catch (Throwable $e) {}
foreach (['assigned_candidate_id', 'assigned_at', 'market_pre_file', 'postal_code', 'on_landing', 'lat'] as $col) {
    try { $ok = (bool) $pdo->query("SHOW COLUMNS FROM crm_cd_opportunities LIKE " . $pdo->quote($col))->fetch(); printf("  colonne %-22s : %s\n", $col, $ok ? 'présente' : 'MANQUANTE'); } catch (Throwable $e) {}
}

// La liste des emplacements arrive-t-elle à l'écran ? Un octet hors UTF-8
// dans un seul champ faisait échouer tout json_encode : liste VIDE à l'écran.
echo "\n— Réponse de GET /opportunities : encodable en JSON ? —\n";
try {
    $rows = $pdo->query("SELECT o.*, c.name AS assigned_name FROM crm_cd_opportunities o LEFT JOIN crm_candidates c ON c.id = o.assigned_candidate_id ORDER BY o.archived, o.position, o.id")->fetchAll(PDO::FETCH_ASSOC);
    $j = json_encode($rows, JSON_UNESCAPED_UNICODE);
    echo $j === false
        ? '  ÉCHEC : ' . json_last_error_msg() . " — la liste des emplacements arrive VIDE à l'écran\n"
        : '  OK : ' . count($rows) . ' emplacements, ' . strlen($j) . " octets\n";
    foreach ($rows as $r) {
        foreach ($r as $k => $v) {
            if (is_string($v) && !mb_check_encoding($v, 'UTF-8')) printf("  #%s champ « %s » hors UTF-8 : %s\n", $r['id'], $k, bin2hex(substr($v, 0, 48)));
            if (is_float($v) && !is_finite($v)) printf("  #%s champ « %s » non fini\n", $r['id'], $k);
        }
    }
} catch (Throwable $e) { echo '  ERREUR (la requête de l’API échouerait aussi) : ' . $e->getMessage() . "\n"; }

echo "\n— Fichiers des emplacements (études) : présents sur le disque ? —\n";
try {
    foreach ($pdo->query("SELECT id, city, photo, market_pre_file, market_full_file FROM crm_cd_opportunities") as $r) {
        foreach (['photo', 'market_pre_file', 'market_full_file'] as $col) {
            if (empty($r[$col])) continue;
            $abs = '/var/www/crm/public' . preg_replace('#^/crm#', '', (string) $r[$col]);
            printf("  #%-3s %-10s %-17s %s → %s\n", $r['id'], $r['city'], $col, $r[$col], is_file($abs) ? filesize($abs) . ' octets' : 'ABSENT DU DISQUE');
        }
    }
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

echo "\n— Pièces jointes des dossiers d'implantation (crm_loc_files) —\n";
try {
    foreach ($pdo->query("SELECT f.*, l.crm_loc_code FROM crm_loc_files f LEFT JOIN crm_loc l ON l.crm_loc_id = f.crm_loc_file_loc_id ORDER BY f.crm_loc_file_id") as $r) {
        $abs = '/var/www/crm/public' . preg_replace('#^/crm#', '', (string) $r['crm_loc_file_path']);
        printf("  #%-3s %-12s key=%-18s %-40s %s · %s\n", $r['crm_loc_file_id'], $r['crm_loc_code'], $r['crm_loc_file_key'] ?: '(libre)',
            mb_substr((string) $r['crm_loc_file_name'], 0, 40), $r['crm_loc_file_created_at'], is_file($abs) ? filesize($abs) . ' octets sur disque' : 'ABSENT DU DISQUE');
    }
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

echo "\n— Limites d'envoi de fichiers (PHP Apache) —\n";
foreach (glob('/etc/php/*/apache2/php.ini') as $ini) {
    foreach (['upload_max_filesize', 'post_max_size', 'memory_limit'] as $k) {
        if (preg_match('/^\s*' . $k . '\s*=\s*(\S+)/m', (string) @file_get_contents($ini), $m)) printf("  %-22s : %s   (%s)\n", $k, $m[1], $ini);
    }
}
foreach (glob('/etc/php/*/apache2/conf.d/*.ini') as $ini) {
    $c = (string) @file_get_contents($ini);
    if (preg_match('/upload_max_filesize|post_max_size/', $c)) echo "  surcharge dans $ini\n";
}

echo "\n— Emplacements ↔ fiches d'implantation —\n";
try {
    foreach ($pdo->query("SELECT o.id, o.city, o.spot, o.archived, l.crm_loc_code
                          FROM crm_cd_opportunities o LEFT JOIN crm_loc l ON l.crm_loc_opp_id = o.id
                          ORDER BY o.id DESC LIMIT 12") as $r) {
        printf("  opp #%-4s %-22s %-28s %s  → %s\n", $r['id'], mb_substr((string) $r['city'], 0, 22),
            mb_substr((string) $r['spot'], 0, 28), $r['archived'] ? 'archivé' : 'actif  ',
            $r['crm_loc_code'] ?: 'AUCUNE FICHE');
    }
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }
try {
    foreach ($pdo->query("SELECT crm_loc_code, crm_loc_opp_id, crm_loc_ville FROM crm_loc WHERE crm_loc_opp_id IS NULL OR crm_loc_opp_id NOT IN (SELECT id FROM crm_cd_opportunities)") as $r) {
        printf("  fiche orpheline : %s (opp %s, %s)\n", $r['crm_loc_code'], $r['crm_loc_opp_id'] ?? 'null', $r['crm_loc_ville']);
    }
} catch (Throwable $e) { /* sans importance */ }

echo "\n— Questionnaire n°4 : ses champs et les dernières réponses —\n";
try {
    foreach ($pdo->query('SELECT id, label, ftype, required FROM crm_form_fields WHERE form_id = 4 ORDER BY position, id') as $f) {
        printf("  champ #%-4s %-12s %s\n", $f['id'], $f['ftype'], mb_substr((string) $f['label'], 0, 60));
    }
    echo "\n";
    $n = $pdo->query('SELECT COUNT(DISTINCT email), MAX(submitted_at) FROM crm_form_answers WHERE form_id = 4')->fetch(PDO::FETCH_NUM);
    printf("  %d personne(s) ont répondu · dernière réponse : %s\n", (int) $n[0], $n[1] ?: '—');
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

echo "\n— Dernières notifications « Micro-module » —\n";
try {
    // Date et longueur seulement : le corps porte le nom, les réponses et l'adresse du candidat.
    foreach ($pdo->query("SELECT created_at, CHAR_LENGTH(body) AS n FROM crm_messages
                          WHERE tags LIKE '%Micro-module%' ORDER BY id DESC LIMIT 3") as $r) {
        echo "  ── {$r['created_at']} · {$r['n']} caractères\n";
    }
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

echo "\n— Réglages liés à la clôture automatique —\n";
try {
    $s = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
    foreach (['lead_silence', 'lead_silence_last_run', 'immersion_last_run', 'state_rev'] as $k) {
        $s->execute([$k]);
        printf("  %-24s : %s\n", $k, (string) ($s->fetchColumn() ?: '(absent)'));
    }
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

echo "\n— Dernières écritures tracées (journal d'activité) —\n";
try {
    foreach ($pdo->query("SELECT created_at, action, entity_type FROM crm_audit_log ORDER BY id DESC LIMIT 15") as $r) {
        printf("  %s · %-26s · %s\n", $r['created_at'], $r['action'], $r['entity_type']);
    }
} catch (Throwable $e) { echo '  (journal indisponible : ' . $e->getMessage() . ")\n"; }

echo "\n— Leads Meta : formulaires validés et leads en attente (sans donnée personnelle) —\n";
try {
    $s = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
    $s->execute(['meta_forms']);
    $forms = json_decode((string) $s->fetchColumn(), true);
    $forms = is_array($forms) ? $forms : [];
    printf("  formulaires validés (meta_forms) : %d\n", count($forms));
    if ($pdo->query("SHOW TABLES LIKE 'crm_fl_meta_leads'")->fetch()) {
        foreach ($pdo->query("SELECT status, COUNT(*) AS n FROM crm_fl_meta_leads GROUP BY status ORDER BY n DESC") as $r) {
            printf("  journal — %-12s : %d\n", $r['status'], $r['n']);
        }
        // Par formulaire : validé ou non, leads reçus, en attente, dernier lead.
        foreach ($pdo->query("SELECT form_id, MAX(form_name) AS nom, COUNT(*) AS n, SUM(status = 'attente') AS att,
                                     MAX(COALESCE(created_time, received_at)) AS der
                                FROM crm_fl_meta_leads WHERE form_id IS NOT NULL AND form_id <> ''
                               GROUP BY form_id ORDER BY der DESC LIMIT 30") as $r) {
            printf("  %-18s %-10s %4d lead(s), %3d en attente, dernier %s — %s\n", $r['form_id'],
                isset($forms[(string) $r['form_id']]) ? 'validé' : 'NON validé', $r['n'], (int) $r['att'], $r['der'], mb_substr((string) $r['nom'], 0, 50));
        }
    } else echo "  (journal des leads absent)\n";
    // Arrêt groupé des fiches « RECRUTEMENT B2B HALLE » (crm_arret_b2b_halle_2026_10).
    $s->execute(['arret_b2b_halle_2026_10_bilan']);
    $b = (string) $s->fetchColumn();
    echo '  arrêt B2B Halle : ' . ($b !== '' ? $b : 'pas encore passé (au prochain chargement du CRM)') . "\n";
    if ($pdo->query("SHOW TABLES LIKE 'crm_fl_meta_leads'")->fetch()) {
        $r = $pdo->query("SELECT SUM(c.closed = 0) AS ouverts, SUM(c.closed = 1) AS arretes, SUM(c.closed = 0 AND c.stage_idx > 0) AS avances
                            FROM crm_candidates c
                           WHERE LOWER(TRIM(c.email)) IN (SELECT LOWER(TRIM(email)) FROM crm_fl_meta_leads WHERE UPPER(form_name) LIKE 'RECRUTEMENT B2B HALLE%' AND email IS NOT NULL)")->fetch();
        printf("  fiches B2B Halle : %d ouverte(s) (dont %d avancée(s)), %d arrêtée(s)\n", $r['ouverts'], $r['avances'], $r['arretes']);
    }
    // Reclassement des « En attente » par province (crm_en_attente_province_2026_11) — comptes seulement.
    $s->execute(['en_attente_province_2026_11_bilan']);
    $b = (string) $s->fetchColumn();
    echo '  reclassement « En attente » par province : ' . ($b !== '' ? $b : 'pas encore passé (au prochain chargement du CRM)') . "\n";
    // Bulle de l'ancien espace candidat : messages non lus rangés au fil (crm_chat_vers_fil_2026_11) — comptes seulement.
    $s->execute(['chat_vers_fil_2026_11_bilan']);
    $b = (string) $s->fetchColumn();
    echo '  messages non lus de l\'ancienne bulle rangés au fil : ' . ($b !== '' ? $b : 'pas encore passé (au prochain chargement du CRM)') . "\n";
    $aCp = (bool) $pdo->query("SHOW COLUMNS FROM crm_candidates LIKE 'postal_code'")->fetch();
    $r = $pdo->query("SELECT COUNT(*) AS n, SUM(closed = 0) AS ouverts" . ($aCp ? ", SUM(postal_code IS NOT NULL AND postal_code <> '') AS avec_cp" : ', 0 AS avec_cp') . "
                        FROM crm_candidates WHERE opp_id IS NULL AND (zone IS NULL OR TRIM(zone) = '' OR zone = 'En attente')")->fetch();
    printf("  restent « En attente » sans emplacement : %d fiche(s) (%d ouverte(s), %d avec un code postal)\n", $r['n'], $r['ouverts'], $r['avec_cp']);
    foreach ($pdo->query("SELECT o.city, COUNT(*) AS n FROM crm_candidates c JOIN crm_cd_opportunities o ON o.id = c.opp_id
                           WHERE o.city LIKE 'Province%' OR o.city LIKE 'Région%' GROUP BY o.city ORDER BY n DESC") as $z) {
        printf("    %-38s %3d fiche(s)\n", $z['city'], $z['n']);
    }
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

// Questions des formulaires et RÉPARTITION des réponses — pour trier les leads
// (formule 1·2·3, à recontacter). Comptes seulement : un texte libre n'est
// jamais montré ; une valeur n'est citée que si au moins 3 personnes l'ont donnée.
echo "\n— Questions des formulaires et répartition des réponses (comptes seulement) —\n";
try {
    $ouverts = (int) $pdo->query('SELECT COUNT(*) FROM crm_candidates WHERE closed = 0')->fetchColumn();
    printf("  fiches ouvertes : %d · dont avec e-mail : %d\n", $ouverts, (int) $pdo->query("SELECT COUNT(*) FROM crm_candidates WHERE closed = 0 AND email <> ''")->fetchColumn());
    if ($pdo->query("SHOW TABLES LIKE 'crm_fl_meta_leads'")->fetch()) {
        $parForm = [];
        foreach ($pdo->query("SELECT form_name, reponses FROM crm_fl_meta_leads WHERE reponses IS NOT NULL AND reponses <> '[]' AND status <> 'efface'") as $r) {
            $f = mb_substr((string) $r['form_name'], 0, 50);
            $parForm[$f]['n'] = ($parForm[$f]['n'] ?? 0) + 1;
            foreach ((array) json_decode((string) $r['reponses'], true) as $q) {
                $l = mb_substr(trim((string) ($q['label'] ?? '')), 0, 90);
                if ($l === '') continue;
                $v = mb_substr(trim((string) ($q['valeur'] ?? '')), 0, 40);
                $parForm[$f]['q'][$l][$v] = ($parForm[$f]['q'][$l][$v] ?? 0) + 1;
            }
        }
        foreach ($parForm as $f => $d) {
            printf("  Meta « %s » : %d lead(s) avec réponses\n", $f, $d['n']);
            foreach ($d['q'] ?? [] as $l => $vals) {
                if (preg_match('/e-?mail|mail|t[ée]l[ée]phone|phone|gsm|nom|name|pr[ée]nom/iu', $l)) { printf("    · %s (%d) — coordonnées, non détaillées\n", $l, array_sum($vals)); continue; }
                arsort($vals);
                $frequents = array_filter($vals, fn ($n) => $n >= 3);
                $txt = $frequents ? implode(' | ', array_map(fn ($v, $n) => "$v ($n)", array_keys($frequents), $frequents)) : 'réponses libres';
                printf("    · %s (%d) : %s\n", $l, array_sum($vals), mb_substr($txt, 0, 400));
            }
        }
    }
    // Questionnaire du CRM : choix seulement.
    foreach ($pdo->query("SELECT id, name FROM crm_forms ORDER BY id") as $fm) {
        $n = (int) $pdo->query('SELECT COUNT(DISTINCT email) FROM crm_form_answers WHERE form_id = ' . (int) $fm['id'])->fetchColumn();
        if (!$n) continue;
        printf("  Questionnaire CRM « %s » : %d personne(s)\n", mb_substr((string) $fm['name'], 0, 60), $n);
        $champs = $pdo->query("SELECT id, label, ftype FROM crm_form_fields WHERE form_id = " . (int) $fm['id'] . " AND ftype IN ('choice','select','radio','multi','checkbox') ORDER BY position, id")->fetchAll();
        foreach ($champs as $ch) {
            $vals = [];
            foreach ($pdo->query('SELECT value FROM crm_form_answers WHERE field_id = ' . (int) $ch['id']) as $a) { $v = mb_substr(trim((string) $a['value']), 0, 40); $vals[$v] = ($vals[$v] ?? 0) + 1; }
            arsort($vals);
            printf("    · %s : %s\n", mb_substr((string) $ch['label'], 0, 70), implode(' | ', array_map(fn ($v, $k) => "$v ($k)", array_keys($vals), $vals)));
        }
    }
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

echo "\n=== Tables regroupées sous crm_ (prefixe_crm.php) ===\n";
try {
    $v = $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'prefixe_crm_2026_10'")->fetchColumn();
    echo '  Reprise : ' . ($v ?: 'pas encore faite (elle se fait à la première requête après la mise en ligne)') . "\n";
    $types = [];
    foreach ($pdo->query("SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME REGEXP '^(crm_)?(cd|fl)_' OR TABLE_NAME LIKE '%meta_connexion')") as $r) $types[$r['TABLE_TYPE']][] = $r['TABLE_NAME'];
    foreach ($types as $t => $noms) printf("  %s : %d — %s\n", $t, count($noms), implode(', ', $noms));
    $droits = implode(' ; ', array_map(fn ($r) => (string) reset($r), $pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_NUM)));
    echo '  Droit CREATE VIEW : ' . (preg_match('/ALL PRIVILEGES|CREATE VIEW/i', $droits) ? 'oui' : 'NON — les anciens noms n’ont pas de vue') . "\n";
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

echo "\n=== Compte de résultat réseau : redevances alignées sur le contrat (4 % + 2,5 %) ===\n";
try {
    $b = (string) $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'impl_redevances_2026_11_bilan'")->fetchColumn();
    echo '  Reprise : ' . ($b !== '' ? $b : 'pas encore faite (à la première ouverture d\'Implantations ou du budget de l\'annexe 11)') . "\n";
    $p = json_decode((string) $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'impl_pnl'")->fetchColumn(), true);
    if (!is_array($p)) { echo "  Réglage : aucun enregistré, le défaut du CRM sert (4 % · 2,5 %)\n"; }
    else foreach ($p['items'] ?? [] as $it) foreach (($it['postes'] ?? []) as $po)
        if (in_array($po['key'] ?? '', ['royalties_pct', 'marketing_pct'], true)) printf("  %-34s %s %%\n", (string) ($po['libelle'] ?? ''), (string) ($po['pct'] ?? ''));
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

echo "\n=== Compte de résultat réseau : structure complète enregistrée (impl_pnl) ===\n";
try {
    $p = json_decode((string) $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'impl_pnl'")->fetchColumn(), true);
    if (!is_array($p)) echo "  aucun réglage enregistré : le défaut du code sert\n";
    else {
        foreach ($p['items'] ?? [] as $it) {
            if (($it['kind'] ?? '') === 'rubrique') {
                printf("  [rubrique] %s\n", (string) ($it['libelle'] ?? ''));
                foreach (($it['postes'] ?? []) as $po) printf("      %-28s %-46s %6s %%%s\n", (string) ($po['key'] ?? ''), mb_substr((string) ($po['libelle'] ?? ''), 0, 46), (string) ($po['pct'] ?? ''), ($po['special'] ?? '') ? '  (' . $po['special'] . ')' : '');
            } else printf("  [sous-total] %s = %s - %s\n", (string) ($it['libelle'] ?? ''), (string) ($it['a'] ?? ''), (string) ($it['b'] ?? ''));
        }
        printf("  lignes finales : %s · %s\n", (string) ($p['labels']['ebitda'] ?? 'EBITDA'), (string) ($p['labels']['resultat'] ?? ''));
    }
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

echo "\n=== Concordance des montants : Conditions du contrat (réseau) et dossier d'implantation (référentiel) ===\n";
try {
    $cles = ['droit_entree', 'acompte_droit_entree', 'redevance_marque', 'redevance_assistance', 'redevance_marketing',
        'redevance_caisse', 'redevance_cashdro', 'com_lancement', 'com_numerique', 'garantie_bancaire', 'formation_theorique',
        'formation_pratique', 'lancement_garant_presence', 'lancement_prolongation_tarif', 'lancement_prolongation_max', 'lancement_rupture_max'];
    $in = implode(',', array_map(fn ($k) => $pdo->quote($k), $cles));
    $res = [];
    foreach ($pdo->query("SELECT var_key, valeur FROM crm_doc_termes WHERE portee = 'reseau' AND var_key IN ($in)") as $r) $res[$r['var_key']] = $r['valeur'];
    $lieux = [];
    foreach ($pdo->query("SELECT var_key, COUNT(*) n FROM crm_doc_termes WHERE portee LIKE 'opp:%' AND var_key IN ($in) GROUP BY var_key") as $r) $lieux[$r['var_key']] = (int) $r['n'];
    $def = [];
    foreach ($pdo->query("SELECT v.var_key, v.default_value FROM crm_doc_variables v JOIN crm_doc_templates t ON t.id = v.template_id WHERE t.code IN ('dip','dip-annexe-7','dip-annexe-17') AND v.var_key IN ($in)") as $r) if (!isset($def[$r['var_key']]) || $def[$r['var_key']] === '') $def[$r['var_key']] = (string) $r['default_value'];
    foreach ($cles as $k) printf("  %-30s réseau : %-44s défaut : %-44s lieux adaptés : %d\n", $k,
        mb_substr($res[$k] ?? '—', 0, 44), mb_substr(($def[$k] ?? '') !== '' ? $def[$k] : '—', 0, 44), $lieux[$k] ?? 0);
    echo "  Référentiel du dossier d'implantation (investissement) :\n";
    foreach ($pdo->query("SELECT crm_loc_refp_code c, crm_loc_refp_libelle l, crm_loc_refp_brut b FROM crm_loc_ref_postes WHERE crm_loc_refp_code IN ('droits','formation','honoraires') ORDER BY crm_loc_refp_position") as $r) {
        printf("    poste %-12s %-40s %10s €\n", $r['c'], mb_substr((string) $r['l'], 0, 40), number_format((float) $r['b'], 0, ',', '.'));
        $st = $pdo->prepare('SELECT crm_loc_refl_produit p, crm_loc_refl_qty q, crm_loc_refl_prix_net x FROM crm_loc_ref_lignes WHERE crm_loc_refl_poste = ?');
        $st->execute([$r['c']]);
        foreach ($st as $l) printf("        · %-44s %10s €\n", mb_substr((string) $l['p'], 0, 44), number_format((float) $l['q'] * (float) $l['x'], 0, ',', '.'));
    }
    foreach (['conditions_unites_2026_11_bilan' => 'Reprise des unités (Conditions du contrat)', 'impl_architecte_2026_11_bilan' => 'Retrait de « Architecte & permis » (référentiel)'] as $sk => $lib) {
        $b = (string) $pdo->query('SELECT svalue FROM crm_settings WHERE skey = ' . $pdo->quote($sk))->fetchColumn();
        echo '  ' . $lib . ' : ' . ($b !== '' ? $b : "pas encore faite (au premier chargement du CRM)") . "\n";
    }
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }

/* ----------------------------------------------------------------------------
 * Dossiers immobiles (02/01/2027, Sam : « retire les candidats qui n'ont pas
 * bougé depuis 3 mois, mets-les en archivé »). LECTURE SEULE, comptes
 * seulement, aucun nom — de quoi mesurer ce que la règle emporterait avant de
 * l'écrire. « Bougé » = la PLUS RÉCENTE de stage_changed_at, last_activity_at
 * et created_at : la règle de `bouge()` (app/crm/web/src/data.ts), la seule
 * mesure de l'écran.
 * -------------------------------------------------------------------------- */
echo "\n— Dossiers immobiles : ce qu'une archive automatique emporterait —\n";
try {
    $BOUGE = "GREATEST(COALESCE(stage_changed_at, '1000-01-01'), COALESCE(last_activity_at, '1000-01-01'), COALESCE(created_at, '1000-01-01'))";
    $OUVERT = 'closed = 0 AND auto_archived = 0';
    $un = fn (string $sql, array $a = []) => (int) (function () use ($pdo, $sql, $a) { $st = $pdo->prepare($sql); $st->execute($a); return $st->fetchColumn(); })();

    $ouverts = $un("SELECT COUNT(*) FROM crm_candidates WHERE $OUVERT");
    printf("  dossiers ouverts aujourd'hui            : %d\n", $ouverts);
    printf("  déjà arrêtés (closed)                   : %d\n", $un('SELECT COUNT(*) FROM crm_candidates WHERE closed = 1'));
    printf("  déjà archivés (auto_archived)           : %d\n", $un('SELECT COUNT(*) FROM crm_candidates WHERE auto_archived = 1'));

    echo "\n  Depuis combien de temps les dossiers ouverts n'ont-ils pas bougé ?\n";
    $tranches = [
        'moins d’un mois'   => "$BOUGE >= DATE_SUB(NOW(), INTERVAL 1 MONTH)",
        '1 à 3 mois'        => "$BOUGE <  DATE_SUB(NOW(), INTERVAL 1 MONTH) AND $BOUGE >= DATE_SUB(NOW(), INTERVAL 3 MONTH)",
        '3 à 6 mois'        => "$BOUGE <  DATE_SUB(NOW(), INTERVAL 3 MONTH) AND $BOUGE >= DATE_SUB(NOW(), INTERVAL 6 MONTH)",
        '6 à 12 mois'       => "$BOUGE <  DATE_SUB(NOW(), INTERVAL 6 MONTH) AND $BOUGE >= DATE_SUB(NOW(), INTERVAL 12 MONTH)",
        'plus de 12 mois'   => "$BOUGE <  DATE_SUB(NOW(), INTERVAL 12 MONTH)",
    ];
    foreach ($tranches as $lib => $w) {
        $n = $un("SELECT COUNT(*) FROM crm_candidates WHERE $OUVERT AND $w");
        printf("    %-18s : %4d  (%s)\n", $lib, $n, $ouverts ? round(100 * $n / $ouverts) . ' %' : '—');
    }

    $IMM = "$OUVERT AND $BOUGE < DATE_SUB(NOW(), INTERVAL 3 MONTH)";
    $imm = $un("SELECT COUNT(*) FROM crm_candidates WHERE $IMM");
    echo "\n  Les immobiles depuis 3 mois ou plus : $imm dossier(s)\n";
    printf("    dont un rappel ouvert à venir         : %d  (à épargner ? quelqu'un a prévu d'y revenir)\n",
        $un("SELECT COUNT(*) FROM crm_candidates c WHERE $IMM AND EXISTS (SELECT 1 FROM crm_reminders r WHERE r.candidate = c.name AND r.status = 'ouvert' AND r.due_at >= NOW())"));
    printf("    dont un rappel ouvert déjà échu       : %d\n",
        $un("SELECT COUNT(*) FROM crm_candidates c WHERE $IMM AND EXISTS (SELECT 1 FROM crm_reminders r WHERE r.candidate = c.name AND r.status = 'ouvert' AND r.due_at < NOW())"));
    printf("    dont un rendez-vous à venir           : %d\n",
        $un("SELECT COUNT(*) FROM crm_candidates c WHERE $IMM AND EXISTS (SELECT 1 FROM crm_appointments a WHERE a.prospect = c.name AND a.starts_at >= NOW())"));
    printf("    dont déjà « dormants » à l'écran      : %d  (1re étape, sans rappel, immobiles > 30 j)\n",
        $un("SELECT COUNT(*) FROM crm_candidates c WHERE $IMM AND stage_idx = 0 AND NOT EXISTS (SELECT 1 FROM crm_reminders r WHERE r.candidate = c.name AND r.status = 'ouvert')"));
    printf("    dont rattachés à un emplacement       : %d\n", $un("SELECT COUNT(*) FROM crm_candidates WHERE $IMM AND opp_id IS NOT NULL"));
    try {
        printf("    dont un questionnaire rempli          : %d\n",
            $un("SELECT COUNT(*) FROM crm_candidates c WHERE $IMM AND c.email <> '' AND EXISTS (SELECT 1 FROM crm_form_answers f WHERE LOWER(TRIM(f.email)) = LOWER(TRIM(c.email)))"));
    } catch (Throwable $e) { echo "    dont un questionnaire rempli          : (illisible : " . $e->getMessage() . ")\n"; }

    echo "\n  Les immobiles, étape par étape (l'étape où ils se sont arrêtés)\n";
    $st = $pdo->query("SELECT s.position p, s.name n,
                              (SELECT COUNT(*) FROM crm_candidates c WHERE $IMM AND c.stage_idx = s.position) imm,
                              (SELECT COUNT(*) FROM crm_candidates c WHERE $OUVERT AND c.stage_idx = s.position) tot
                         FROM crm_stages s ORDER BY s.position");
    foreach ($st as $r) {
        if (!(int) $r['tot']) continue;
        printf("    %2d. %-34s %3d immobile(s) sur %3d ouvert(s)\n", (int) $r['p'] + 1, mb_substr((string) $r['n'], 0, 34), (int) $r['imm'], (int) $r['tot']);
    }

    echo "\n  Les immobiles par emplacement visé (les dix premiers)\n";
    $st = $pdo->query("SELECT COALESCE(NULLIF(o.city, ''), NULLIF(c.zone, ''), '(sans lieu)') lieu, COUNT(*) n
                         FROM crm_candidates c LEFT JOIN crm_cd_opportunities o ON o.id = c.opp_id
                        WHERE $IMM GROUP BY lieu ORDER BY n DESC LIMIT 10");
    foreach ($st as $r) printf("    %-34s %3d\n", mb_substr((string) $r['lieu'], 0, 34), (int) $r['n']);

    // A-t-elle tourné ? (la passe ne part qu'au cron ou sur « ↻ Rafraîchir », une fois par jour)
    echo "\n  La passe d'archivage a-t-elle tourné ?\n";
    foreach (['passes_last_run' => 'dernier passage des tâches de fond',
              'archivage_immobiles_last' => 'dernier archivage (date)',
              'archivage_immobiles_jours' => 'seuil réglé (jours)',
              'archivage_immobiles_bilan' => 'bilan du dernier archivage'] as $k => $lib) {
        $v = $pdo->query('SELECT svalue FROM crm_settings WHERE skey = ' . $pdo->quote($k))->fetchColumn();
        printf("    %-34s : %s\n", $lib, ($v === false || $v === null || $v === '') ? '— (jamais écrit)' : mb_substr((string) $v, 0, 120));
    }

    echo "\n  Pour mémoire : « Leads sans réponse » (relance J+7, clôture J+14) a été retiré le 11/11/2026 à la demande du client.\n";
} catch (Throwable $e) { echo '  ERREUR ' . $e->getMessage() . "\n"; }
