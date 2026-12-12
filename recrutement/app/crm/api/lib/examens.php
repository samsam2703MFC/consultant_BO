<?php
/**
 * Examens théoriques des candidats franchisés (26 nov. 2026, maquette docs/maquettes/examens-theoriques/).
 *
 * Les questions s'écrivent dans le portail de formation (Cockpit, formation/src/examens.php) ; le CRM les LIT
 * (GET /formation/examens/banque, jeton de service, copie gardée dans crm_nl_cache) et fait passer l'examen dans
 * l'application du candidat (onglet Compétences, session du countdown) : tirage, correction, résultat — tout ici,
 * côté serveur. Le navigateur du candidat ne reçoit jamais une bonne réponse avant d'avoir répondu.
 *
 *  crm_exam_ouverture  le consultant ouvre l'examen final d'un dossier (prospect = NOM) ; essais permis (2)
 *  crm_exam_passage    un passage : mode entrainement (un thème) ou final (essai n), questions tirées (code, version,
 *                      ordre des réponses), réponses, résultat par thème et par question
 *
 * Règles : par thème, `tirees` questions au hasard parmi les validées ; thème réussi = score >= seuil ET aucune question
 * bloquante ratée ; examen final réussi = tous les thèmes actifs réussis (un thème réussi à l'essai 1 le reste) ; l'essai
 * 2 ne reprend que les thèmes à refaire, en évitant les questions déjà posées. Un passage final commencé reprend tel quel
 * (pas de nouveau tirage en fermant l'application). Après deux essais, le consultant peut rouvrir un essai.
 *
 * Sources de la relecture mensuelle du portail : GET /v1/integration/recrutement/sources-examen (articles du contrat de
 * franchise avec les conditions du réseau, annexes 17 et 18 du DIP) ; statistiques : …/examens-stats.
 */

const EXM_ESSAIS = 2;

function exm_schema(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_exam_ouverture (
        prospect VARCHAR(200) NOT NULL PRIMARY KEY,
        ouvert_le DATETIME NOT NULL,
        ouvert_par VARCHAR(160) NOT NULL DEFAULT '',
        essais INT NOT NULL DEFAULT 2,
        ferme TINYINT(1) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_exam_passage (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        prospect VARCHAR(200) NOT NULL,
        mode VARCHAR(12) NOT NULL,
        essai INT NOT NULL DEFAULT 0,
        theme VARCHAR(8) NULL,
        lang CHAR(2) NOT NULL DEFAULT 'fr',
        questions MEDIUMTEXT NOT NULL,
        reponses MEDIUMTEXT NULL,
        resultat MEDIUMTEXT NULL,
        reussi TINYINT(1) NULL,
        debut DATETIME NOT NULL,
        fin DATETIME NULL,
        KEY idx_prospect (prospect, mode, fin)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** La banque du portail : thèmes actifs et questions validées (avec les bonnes réponses), ou null + $err. */
function exm_banque(?string &$err = null, bool $frais = false): ?array
{
    require_once __DIR__ . '/newsletters.php';
    $d = nl_cockpit_get('/formation/examens/banque', $err, $frais, 20);
    if (!is_array($d) || !is_array($d['themes'] ?? null) || !is_array($d['questions'] ?? null)) { $err = $err ?: 'banque de questions illisible'; return null; }
    return $d;
}

function exm_lang_question(array $q, string $lang): string
{
    if ($lang !== 'nl' || trim((string) ($q['enonce']['nl'] ?? '')) === '') return 'fr';
    foreach ((array) $q['choix'] as $c) if (trim((string) ($c['nl'] ?? '')) === '') return 'fr';
    return 'nl';
}

/** Tirer les questions d'un passage : par thème, `tirees` au hasard (en évitant $eviter si possible), réponses mélangées. */
function exm_tirer(array $banque, array $themes, array $eviter = []): array
{
    $out = [];
    foreach ($banque['themes'] as $t) {
        if (!in_array($t['code'], $themes, true)) continue;
        $pool = array_values(array_filter($banque['questions'], fn ($q) => $q['theme'] === $t['code']));
        shuffle($pool);
        usort($pool, fn ($a, $b) => (int) in_array($a['code'], $eviter, true) <=> (int) in_array($b['code'], $eviter, true));
        foreach (array_slice($pool, 0, max(1, (int) $t['tirees'])) as $q) {
            $perm = array_keys((array) $q['choix']);
            if ($q['type'] !== 'vf') shuffle($perm);
            $out[] = ['code' => (string) $q['code'], 'version' => (int) ($q['version'] ?? 1), 'theme' => (string) $q['theme'], 'perm' => $perm];
        }
    }
    return $out;
}

/** Ce que l'application montre d'un passage : énoncés et réponses (dans l'ordre mélangé), jamais les bonnes. */
function exm_vue_passage(array $p, array $banque): array
{
    $parCode = [];
    foreach ($banque['questions'] as $q) $parCode[$q['code']] = $q;
    $nomT = [];
    foreach ($banque['themes'] as $t) $nomT[$t['code']] = $t['nom'];
    $qs = [];
    foreach (json_decode((string) $p['questions'], true) ?: [] as $i => $x) {
        $q = $parCode[$x['code']] ?? null;
        if (!$q) { $qs[] = ['i' => $i, 'theme' => $x['theme'], 'type' => 'qcm', 'enonce' => 'Question retirée de la banque : elle compte comme juste.', 'choix' => ['Continuer'], 'multi' => false, 'retiree' => true]; continue; }
        $l = exm_lang_question($q, (string) $p['lang']);
        $qs[] = ['i' => $i, 'theme' => $x['theme'], 'themeNom' => (string) ($nomT[$x['theme']][$p['lang']] ?? '') ?: (string) ($nomT[$x['theme']]['fr'] ?? $x['theme']),
            'type' => (string) $q['type'], 'multi' => $q['type'] === 'multi',
            'enonce' => (string) $q['enonce'][$l], 'choix' => array_map(fn ($k) => (string) ($q['choix'][$k][$l] ?? $q['choix'][$k]['fr'] ?? ''), (array) $x['perm'])];
    }
    return ['id' => (int) $p['id'], 'mode' => (string) $p['mode'], 'essai' => (int) $p['essai'], 'theme' => $p['theme'], 'questions' => $qs];
}

/** Corriger un passage : par question (juste ?), par thème (score, bloquante ratée, réussi). */
function exm_corriger(array $p, array $reponses, array $banque): array
{
    $parCode = [];
    foreach ($banque['questions'] as $q) $parCode[$q['code']] = $q;
    $seuil = []; $nomT = [];
    foreach ($banque['themes'] as $t) { $seuil[$t['code']] = (int) $t['seuil']; $nomT[$t['code']] = $t['nom']; }
    $parQ = []; $parT = [];
    foreach (json_decode((string) $p['questions'], true) ?: [] as $i => $x) {
        $q = $parCode[$x['code']] ?? null;
        $choisies = array_values(array_unique(array_map('intval', (array) ($reponses[$i] ?? []))));
        if ($q) {
            $bons = [];
            foreach ((array) $q['choix'] as $k => $c) if (!empty($c['bon'])) $bons[] = $k;
            $orig = array_map(fn ($d) => (int) ($x['perm'][$d] ?? -1), $choisies);
            sort($orig); sort($bons);
            $juste = $orig === $bons;
            $l = exm_lang_question($q, (string) $p['lang']);
            $parQ[] = ['code' => $x['code'], 'theme' => $x['theme'], 'juste' => $juste, 'bloquante' => !empty($q['bloquante']),
                'bonnes' => array_values(array_keys(array_filter((array) $x['perm'], fn ($k) => in_array($k, $bons, true)))),
                'choisies' => $choisies, 'explication' => (string) ($q['explication'][$l] ?: $q['explication']['fr'] ?? ''), 'source' => (string) ($q['source']['lib'] ?? '')];
        } else {
            $parQ[] = ['code' => $x['code'], 'theme' => $x['theme'], 'juste' => true, 'bloquante' => false, 'bonnes' => [], 'choisies' => $choisies, 'explication' => '', 'source' => ''];
        }
        $d = end($parQ);
        $parT[$x['theme']] ??= ['n' => 0, 'bons' => 0, 'bloqRatee' => false, 'arelire' => []];
        $parT[$x['theme']]['n']++;
        if ($d['juste']) $parT[$x['theme']]['bons']++;
        else { if ($d['bloquante']) $parT[$x['theme']]['bloqRatee'] = true; if ($d['source'] !== '') $parT[$x['theme']]['arelire'][] = $d['source']; }
    }
    $themes = [];
    foreach ($parT as $c => $t) {
        $pct = $t['n'] ? (int) round(100 * $t['bons'] / $t['n']) : 0;
        $themes[] = ['code' => $c, 'nom' => $nomT[$c] ?? ['fr' => $c], 'n' => $t['n'], 'bons' => $t['bons'], 'pct' => $pct, 'seuil' => $seuil[$c] ?? 80,
            'bloqRatee' => $t['bloqRatee'], 'reussi' => $pct >= ($seuil[$c] ?? 80) && !$t['bloqRatee'], 'arelire' => array_values(array_unique($t['arelire']))];
    }
    return ['themes' => $themes, 'questions' => $parQ, 'reussi' => (bool) $themes && !array_filter($themes, fn ($t) => !$t['reussi'])];
}

/** L'état de l'examen final d'un dossier : ouvert, essais, thèmes réussis / à refaire, réussi le. */
function exm_etat(string $prospect, ?array $banque = null): array
{
    exm_schema();
    $o = db()->prepare('SELECT * FROM crm_exam_ouverture WHERE prospect = ?');
    $o->execute([$prospect]);
    $ouv = $o->fetch() ?: null;
    $st = db()->prepare("SELECT id, essai, resultat, reussi, debut, fin FROM crm_exam_passage WHERE prospect = ? AND mode = 'final' ORDER BY id");
    $st->execute([$prospect]);
    $passes = $st->fetchAll();
    $reussis = []; $dernier = null; $enCours = null; $essaisFaits = 0; $reussiLe = '';
    foreach ($passes as $p) {
        if ($p['fin'] === null) { $enCours = (int) $p['id']; continue; }
        $essaisFaits++;
        $r = json_decode((string) $p['resultat'], true) ?: [];
        foreach ((array) ($r['themes'] ?? []) as $t) if (!empty($t['reussi'])) $reussis[$t['code']] = (int) $t['pct'];
        $dernier = ['id' => (int) $p['id'], 'essai' => (int) $p['essai'], 'fin' => (string) $p['fin'], 'themes' => $r['themes'] ?? []];
    }
    $err = null;
    $banque ??= exm_banque($err);
    $actifs = $banque ? array_map(fn ($t) => (string) $t['code'], $banque['themes']) : [];
    $aRefaire = array_values(array_filter($actifs, fn ($c) => !isset($reussis[$c])));
    $reussi = $essaisFaits > 0 && $actifs && !$aRefaire;
    if ($reussi && $dernier) $reussiLe = substr($dernier['fin'], 0, 10);
    $essais = $ouv ? (int) $ouv['essais'] : EXM_ESSAIS;
    // Entraînement : meilleur score par thème.
    $tr = db()->prepare("SELECT theme, resultat FROM crm_exam_passage WHERE prospect = ? AND mode = 'entrainement' AND fin IS NOT NULL");
    $tr->execute([$prospect]);
    $meilleur = [];
    foreach ($tr->fetchAll() as $p) {
        $r = json_decode((string) $p['resultat'], true) ?: [];
        foreach ((array) ($r['themes'] ?? []) as $t) $meilleur[$t['code']] = max($meilleur[$t['code']] ?? 0, (int) $t['pct']);
    }
    return ['ouvert' => $ouv !== null && !(int) $ouv['ferme'], 'ouvertLe' => $ouv ? substr((string) $ouv['ouvert_le'], 0, 10) : '', 'ouvertPar' => (string) ($ouv['ouvert_par'] ?? ''),
        'essais' => $essais, 'essaisFaits' => $essaisFaits, 'enCours' => $enCours, 'reussi' => $reussi, 'reussiLe' => $reussiLe,
        'themesReussis' => (object) $reussis, 'aRefaire' => $aRefaire, 'dernier' => $dernier, 'entrainement' => (object) $meilleur,
        'peutPasser' => $ouv !== null && !(int) $ouv['ferme'] && !$reussi && ($enCours !== null || $essaisFaits < $essais) && (bool) $aRefaire,
        'banque' => $banque !== null, 'erreur' => $banque ? null : $err];
}

/* ═══ Application du candidat (session du countdown) ═══════════════════════════════════════════ */

function exm_app_route(string $method, string $path, array $a, string $lang): ?array
{
    if ($path !== '/app/examen' && !str_starts_with($path, '/app/examen/')) return null;
    exm_schema();
    $nom = (string) $a['nom'];
    $err = null;
    $banque = exm_banque($err);
    if (!$banque) return ['indisponible' => true, 'message' => 'Les questions ne se lisent pas pour le moment. Réessayez plus tard.'];
    $lang = $lang === 'nl' ? 'nl' : 'fr';
    if ($method === 'GET' && $path === '/app/examen') {
        $e = exm_etat($nom, $banque);
        $n = [];
        foreach ($banque['questions'] as $q) $n[$q['theme']] = ($n[$q['theme']] ?? 0) + 1;
        $themes = array_map(fn ($t) => ['code' => $t['code'], 'nom' => (string) ($t['nom'][$lang] ?: $t['nom']['fr']), 'questions' => min((int) $t['tirees'], $n[$t['code']] ?? 0),
            'meilleur' => $e['entrainement']->{$t['code']} ?? null, 'reussi' => isset($e['themesReussis']->{$t['code']})], $banque['themes']);
        $total = array_sum(array_map(fn ($t) => $t['questions'], $themes));
        return ['themes' => $themes, 'final' => $e + ['questions' => $total], 'lang' => $lang];
    }
    if ($method === 'POST' && $path === '/app/examen/commencer') {
        $b = body();
        $mode = ($b['mode'] ?? '') === 'final' ? 'final' : 'entrainement';
        if ($mode === 'final') {
            $e = exm_etat($nom, $banque);
            if ($e['enCours']) {
                $p = db()->prepare('SELECT * FROM crm_exam_passage WHERE id = ?'); $p->execute([$e['enCours']]);
                return exm_vue_passage($p->fetch(), $banque);
            }
            if (!$e['peutPasser']) out(['error' => 'ferme', 'message' => $e['reussi'] ? 'Examen déjà réussi.' : 'L’examen final n’est pas ouvert : votre consultant l’ouvre avant la Journée test.'], 409);
            $deja = [];
            $st = db()->prepare("SELECT questions FROM crm_exam_passage WHERE prospect = ? AND mode = 'final'");
            $st->execute([$nom]);
            foreach ($st->fetchAll() as $r) foreach (json_decode((string) $r['questions'], true) ?: [] as $x) $deja[] = $x['code'];
            $qs = exm_tirer($banque, $e['aRefaire'], $deja);
            $essai = $e['essaisFaits'] + 1;
            $theme = null;
        } else {
            $theme = strtoupper(preg_replace('/[^A-Z]/i', '', (string) ($b['theme'] ?? '')));
            if (!in_array($theme, array_map(fn ($t) => $t['code'], $banque['themes']), true)) out(['error' => 'theme'], 422);
            $qs = exm_tirer($banque, [$theme]);
            $essai = 0;
        }
        if (!$qs) out(['error' => 'vide', 'message' => 'Pas encore de questions pour ce thème.'], 409);
        db()->prepare('INSERT INTO crm_exam_passage (prospect, mode, essai, theme, lang, questions, debut) VALUES (?,?,?,?,?,?,NOW())')
            ->execute([$nom, $mode, $essai, $theme, $lang, json_encode($qs, JSON_UNESCAPED_UNICODE)]);
        $p = db()->prepare('SELECT * FROM crm_exam_passage WHERE id = ?'); $p->execute([(int) db()->lastInsertId()]);
        return exm_vue_passage($p->fetch(), $banque);
    }
    if ($method === 'POST' && $path === '/app/examen/terminer') {
        $b = body();
        $p = db()->prepare('SELECT * FROM crm_exam_passage WHERE id = ? AND prospect = ?');
        $p->execute([(int) ($b['id'] ?? 0), $nom]);
        $pas = $p->fetch();
        if (!$pas) out(['error' => 'introuvable'], 404);
        if ($pas['fin'] !== null) out(['error' => 'deja', 'message' => 'Ce passage est déjà corrigé.'], 409);
        $rep = is_array($b['reponses'] ?? null) ? $b['reponses'] : [];
        $r = exm_corriger($pas, $rep, $banque);
        db()->prepare('UPDATE crm_exam_passage SET reponses = ?, resultat = ?, reussi = ?, fin = NOW() WHERE id = ?')
            ->execute([json_encode($rep), json_encode($r, JSON_UNESCAPED_UNICODE), $r['reussi'] ? 1 : 0, (int) $pas['id']]);
        if ($pas['mode'] === 'final') {
            exm_note_fil($nom, (int) $pas['essai'], $r, exm_etat($nom, $banque));
            // L'examen final : le détail des réponses reste au dossier ; le candidat voit ses thèmes et ce qu'il doit relire.
            $r['questions'] = [];
        }
        return ['resultat' => $r, 'mode' => (string) $pas['mode'], 'etat' => exm_etat($nom, $banque)];
    }
    return null;
}

/** Une note au fil de la fiche à chaque essai de l'examen final (le consultant le voit sans ouvrir l'écran). */
function exm_note_fil(string $nom, int $essai, array $r, array $etat): void
{
    $lignes = array_map(fn ($t) => '· ' . ($t['nom']['fr'] ?? $t['code']) . ' : ' . $t['bons'] . '/' . $t['n'] . ($t['bloqRatee'] ? ' (question bloquante ratée)' : '') . ($t['reussi'] ? ' ✓' : ' ✗'), $r['themes']);
    $tete = $etat['reussi'] ? "Examen théorique réussi (essai $essai)." : "Examen théorique, essai $essai : " . count($etat['aRefaire']) . ' thème(s) à refaire.';
    try {
        msg_create(['prospect' => $nom, 'direction' => 'sortant', 'channel' => 'note', 'subject' => $tete,
            'body' => $tete . "\n" . implode("\n", $lignes), 'tags' => ['Examen théorique']], 'Examen théorique');
        db()->exec("INSERT INTO crm_settings (skey, svalue) VALUES ('state_seen', '1') ON DUPLICATE KEY UPDATE svalue = CAST(svalue AS UNSIGNED) + 1");
    } catch (Throwable $e) { error_log('examen note : ' . $e->getMessage()); }
}

/* ═══ CRM (session) ═══════════════════════════════════════════════════════════════════════════ */

function examens_route(string $method, string $path, array $user): ?array
{
    if ($path !== '/examens' && !str_starts_with($path, '/examens/')) return null;
    exm_schema();
    $qui = (string) ($user['name'] ?? $user['email'] ?? '');
    $b = in_array($method, ['POST', 'PUT'], true) ? body() : [];
    $nom = mb_substr(trim((string) ($b['prospect'] ?? ($_GET['prospect'] ?? ''))), 0, 200);
    if ($method === 'GET' && $path === '/examens/dossier') {
        if ($nom === '') out(['error' => 'prospect'], 422);
        $st = db()->prepare("SELECT id, mode, essai, theme, resultat, reussi, debut, fin FROM crm_exam_passage WHERE prospect = ? ORDER BY id DESC LIMIT 40");
        $st->execute([$nom]);
        $pass = array_map(fn ($p) => ['id' => (int) $p['id'], 'mode' => $p['mode'], 'essai' => (int) $p['essai'], 'theme' => $p['theme'], 'debut' => $p['debut'], 'fin' => $p['fin'],
            'reussi' => $p['reussi'] === null ? null : (bool) $p['reussi'], 'resultat' => json_decode((string) $p['resultat'], true)], $st->fetchAll());
        return ['etat' => exm_etat($nom), 'passages' => $pass];
    }
    if ($method === 'POST' && $path === '/examens/ouvrir') {
        if ($nom === '') out(['error' => 'prospect'], 422);
        if (!empty($b['fermer'])) {
            db()->prepare('UPDATE crm_exam_ouverture SET ferme = 1 WHERE prospect = ?')->execute([$nom]);
        } else {
            db()->prepare('INSERT INTO crm_exam_ouverture (prospect, ouvert_le, ouvert_par, essais, ferme) VALUES (?, NOW(), ?, ?, 0)
                ON DUPLICATE KEY UPDATE ferme = 0, ouvert_le = IF(ferme = 1, NOW(), ouvert_le), ouvert_par = IF(ferme = 1, VALUES(ouvert_par), ouvert_par)')
                ->execute([$nom, mb_substr($qui, 0, 160), EXM_ESSAIS]);
        }
        audit_log('examen_ouverture', 'candidat', $nom, ['fermer' => !empty($b['fermer'])]);
        return ['ok' => true, 'etat' => exm_etat($nom)];
    }
    if ($method === 'POST' && $path === '/examens/essai') {
        if ($nom === '') out(['error' => 'prospect'], 422);
        db()->prepare('UPDATE crm_exam_ouverture SET essais = essais + 1, ferme = 0 WHERE prospect = ?')->execute([$nom]);
        audit_log('examen_essai', 'candidat', $nom, []);
        return ['ok' => true, 'etat' => exm_etat($nom)];
    }
    return null;
}

/* ═══ Pour le portail de formation (jeton de service) ═══════════════════════════════════════════ */

/** Par question posée (entraînements et examen final) : posée, réussie ; dossiers ouverts et réussis. */
function exm_stats(): array
{
    exm_schema();
    $parQ = [];
    foreach (db()->query("SELECT resultat FROM crm_exam_passage WHERE fin IS NOT NULL") as $p) {
        $r = json_decode((string) $p['resultat'], true) ?: [];
        foreach ((array) ($r['questions'] ?? []) as $q) {
            $c = (string) ($q['code'] ?? '');
            if ($c === '') continue;
            $parQ[$c] ??= ['posee' => 0, 'reussie' => 0];
            $parQ[$c]['posee']++;
            if (!empty($q['juste'])) $parQ[$c]['reussie']++;
        }
    }
    $dossiers = 0; $reussis = 0;
    $banque = exm_banque();
    foreach (db()->query('SELECT prospect FROM crm_exam_ouverture') as $o) {
        $dossiers++;
        if (exm_etat((string) $o['prospect'], $banque)['reussi']) $reussis++;
    }
    return ['questions' => (object) $parQ, 'dossiers' => $dossiers, 'reussis' => $reussis];
}

/**
 * Les articles du contrat de franchise (modèle `dip-annexe-7`, français) tels qu'ils se lisent avec les conditions du
 * réseau, et les annexes 17 et 18 du DIP : {articles: {"8.2": {titre, texte}, "8.2.3": …, "annexe 17": …}}.
 * Un article x.y contient ses sous-articles x.y.z : son empreinte change quand l'un d'eux change.
 */
function exm_sources_contrat(): array
{
    $pdo = db();
    $termes = doc_termes_lire()['reseau'];
    $termes = is_array($termes) ? $termes : [];
    $out = [];
    foreach (['dip-annexe-7' => null, 'dip-annexe-17' => 'annexe 17', 'dip-annexe-18' => 'annexe 18'] as $code => $cle) {
        $t = $pdo->prepare('SELECT id, body FROM crm_doc_templates WHERE code = ? LIMIT 1');
        $t->execute([$code]);
        $tp = $t->fetch();
        if (!$tp) continue;
        $defauts = [];
        $v = $pdo->prepare('SELECT var_key, default_value FROM crm_doc_variables WHERE template_id = ?');
        $v->execute([(int) $tp['id']]);
        foreach ($v->fetchAll() as $r) $defauts[(string) $r['var_key']] = (string) ($r['default_value'] ?? '');
        $html = preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', fn ($m) => (string) (($termes[$m[1]] ?? '') !== '' ? $termes[$m[1]] : ($defauts[$m[1]] ?? '')), (string) $tp['body']);
        $html = preg_replace('#<style\b.*?</style>#si', '', $html);
        if ($cle !== null) { $out[$cle] = ['titre' => $cle, 'texte' => exm_texte($html)]; continue; }
        foreach (exm_articles($html) as $k => $a) $out[$k] = $a;
    }
    return ['articles' => (object) $out, 'lu' => date('c')];
}

function exm_texte(string $html): string
{
    $t = preg_replace('#<(br|/p|/h\d|/li|/tr|/div)[^>]*>#i', "\n", $html);
    $t = html_entity_decode(strip_tags((string) $t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace("/[ \t]+/u", ' ', (string) preg_replace("/\n\s*\n+/u", "\n", (string) $t)));
}

/** Découpe le contrat : titres h3 / h4 numérotés (« 8 », « 8.2 ») et paragraphes qui commencent par « x.y.z ». */
function exm_articles(string $html): array
{
    $marques = [];
    if (preg_match_all('#<(h3|h4)\b[^>]*>(.*?)</\1>#si', $html, $m, PREG_OFFSET_CAPTURE)) {
        foreach ($m[0] as $i => $x) {
            $titre = trim(html_entity_decode(strip_tags($m[2][$i][0]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (preg_match('/^(\d+(?:\.\d+)?)\.?\s+(.*)$/u', $titre, $n)) $marques[] = [$x[1], $n[1], substr_count($n[1], '.') + 1, $titre];
        }
    }
    if (preg_match_all('#<p\b[^>]*>\s*(?:<[^>]+>\s*)*(\d+\.\d+\.\d+)[ .]#si', $html, $m, PREG_OFFSET_CAPTURE)) {
        foreach ($m[0] as $i => $x) $marques[] = [$x[1], $m[1][$i][0], 3, $m[1][$i][0]];
    }
    usort($marques, fn ($a, $b) => $a[0] <=> $b[0]);
    $out = [];
    $n = count($marques);
    for ($i = 0; $i < $n; $i++) {
        [$pos, $cle, $niv, $titre] = $marques[$i];
        $fin = strlen($html);
        for ($j = $i + 1; $j < $n; $j++) if ($marques[$j][2] <= $niv) { $fin = $marques[$j][0]; break; }
        $html2 = substr($html, $pos, $fin - $pos);
        // La fin de la partie III / IV (un h2) coupe aussi.
        if (preg_match('#<h2\b#i', $html2, $h, PREG_OFFSET_CAPTURE, 1)) $html2 = substr($html2, 0, $h[0][1]);
        if (!isset($out[$cle])) $out[$cle] = ['titre' => $titre, 'texte' => exm_texte($html2)];
    }
    return $out;
}
