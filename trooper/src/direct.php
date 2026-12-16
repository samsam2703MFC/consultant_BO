<?php
// ============================================================================
//  Trooper — « En direct » (09/12/2026, Sam : « rajouter dans le admin de Trooper le visuel de où en est le prompt, et
//  aussi pour chaque shop que son prompt est en live » ; maquette trooper/docs/maquettes/en-direct/, validée : « ok
//  code-le et push online »).
//
//  Chaque prompt suivi a sa fiche, un réglage interne `direct.<clé>` (JSON, jamais montré par les réglages publics) :
//    - `q.<n° de question>` : une question à Troop (PDG, consultant, franchisé) ou au Formateur des manuels ;
//    - `b.<client>.<boutique>` : la demande d'une boutique (« Créer un post », audit Google), une à la fois par boutique.
//  La fiche dit l'étape (Reçu → Contexte → Claude réfléchit → Outils → Réponse → Voix ; pour une boutique : Reçu →
//  Contexte → Claude → Rendu), ce que Troop fait maintenant (l'outil et ce qu'il lit), les outils d'avant et leur durée,
//  le tour, le modèle, les jetons et le coût jusqu'ici. tr_boucle l'avance ($ctx['direct']) ; le début et la fin sont
//  posés par tr_parler, tr_formateur_parler et l'entrée des boutiques (api/boutique.php). Une fiche finie reste montrée
//  TR_DIRECT_GARDE secondes, puis s'efface ; une fiche qui n'avance plus depuis TR_DIRECT_PERDU secondes (processus
//  coupé) aussi. Lu par le back office (api/admin.php, GET ?direct=1, relu toutes les 3 s). Sans Claude, sans cockpit.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_DIRECT_ETAPES = [
    'q' => ['Reçu', 'Contexte', 'Claude réfléchit', 'Outils', 'Réponse', 'Voix'],
    'b' => ['Reçu', 'Contexte', 'Claude', 'Rendu'],
];
const TR_DIRECT_GARDE = 120;   // une fiche finie reste montrée 2 min
const TR_DIRECT_PERDU = 1800;  // sans nouvelle depuis 30 min : le processus est coupé, la fiche s'efface
const TR_DIRECT_FIL = 6;       // les derniers outils gardés

/** Le numéro d'une étape par son nom (dans la suite du genre de la fiche). */
function tr_direct_etape_n(string $genre, string $nom): int {
    $i = array_search($nom, TR_DIRECT_ETAPES[$genre] ?? [], true);
    return $i === false ? 0 : (int) $i;
}

function tr_direct_lire(string $cle): ?array {
    $v = json_decode((string) tr_reglage('direct.' . $cle, ''), true);
    return is_array($v) ? $v : null;
}

function tr_direct_ecrire(string $cle, array $f): void {
    $f['maj'] = tr_maintenant();
    tr_reglage_ecrire('direct.' . $cle, json_encode($f, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** Une fiche commence : $info = genre (q ou b), titre, qui, profil, role, client, boutique, nom, demande. Rend la clé. */
function tr_direct_debut(string $cle, array $info): string {
    try {
        tr_direct_ecrire($cle, $info + ['debut' => tr_maintenant(), 'debut_t' => microtime(true), 'etape' => 0, 'maintenant' => 'Reçu', 'outils' => 0, 'fil' => [],
            'tour' => 0, 'max' => 0, 'modele' => '', 'jetons' => 0, 'cout' => 0.0, 'fin' => null, 'resultat' => '', 'erreur' => false]);
    } catch (Throwable $e) { error_log('trooper direct : ' . $e->getMessage()); }
    return $cle;
}

/** Change une fiche en cours (jamais une fiche finie). Une panne ici ne casse jamais le prompt. */
function tr_direct_maj(?string $cle, array $chg): void {
    if ($cle === null || $cle === '') return;
    try {
        $f = tr_direct_lire($cle);
        if (!$f || $f['fin'] !== null) return;
        if (isset($chg['etape_nom'])) { $chg['etape'] = tr_direct_etape_n((string) $f['genre'], (string) $chg['etape_nom']); unset($chg['etape_nom']); }
        tr_direct_ecrire($cle, array_replace($f, $chg));
    } catch (Throwable $e) { error_log('trooper direct : ' . $e->getMessage()); }
}

/** La fin d'une fiche : son étape finale (Réponse, Rendu), ce qui en sort en quelques mots, en erreur ou non. */
function tr_direct_fin(?string $cle, string $resultat, bool $erreur = false): void {
    if ($cle === null || $cle === '') return;
    try {
        $f = tr_direct_lire($cle);
        if (!$f || $f['fin'] !== null) return;
        $der = count(TR_DIRECT_ETAPES[$f['genre']] ?? []) - 1;
        $f['etape'] = $erreur ? (int) $f['etape'] : ($f['genre'] === 'q' ? $der - 1 : $der);   // une question attend encore sa voix
        $f['fin'] = tr_maintenant();
        $f['duree'] = round(microtime(true) - (float) ($f['debut_t'] ?? microtime(true)), 1);
        $f['erreur'] = $erreur;
        $f['resultat'] = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $resultat)), 0, 200);
        $f['maintenant'] = $erreur ? 'Arrêté : ' . $f['resultat'] : ($f['genre'] === 'q' ? 'Réponse rendue' : 'Rendu');
        tr_direct_ecrire($cle, $f);
    } catch (Throwable $e) { error_log('trooper direct : ' . $e->getMessage()); }
}

/** La voix d'une réponse vient d'être demandée : la dernière question finie de cette personne (2 min au plus) passe à « Voix ». */
function tr_direct_voix(): void {
    try {
        $moi = (int) tr_moi()['id'];
        $r = tr_un("SELECT id FROM ai_tro_questions WHERE personne_id = ? AND maj >= ? ORDER BY id DESC LIMIT 1", [$moi, date('Y-m-d H:i:s', time() - TR_DIRECT_GARDE)]);
        if (!$r) return;
        $f = tr_direct_lire('q.' . (int) $r['id']);
        if (!$f || $f['fin'] === null || !empty($f['erreur']) || !empty($f['voix'])) return;
        $f['voix'] = true; $f['etape'] = count(TR_DIRECT_ETAPES['q']) - 1; $f['maintenant'] = 'Réponse dite à voix haute';
        tr_direct_ecrire('q.' . (int) $r['id'], $f);
    } catch (Throwable $e) { error_log('trooper direct : ' . $e->getMessage()); }
}

/** Un outil en mots courts pour le fil : son nom et ce qu'il lit (route, dépôt, magasin…). */
function tr_direct_outil($nom, $in): string {
    $d = is_object($in) ? (array) $in : (is_array($in) ? $in : []);
    $p = '';
    foreach (['chemin', 'route', 'url', 'requete', 'depot', 'magasin', 'produit', 'poste', 'api'] as $k)
        if (isset($d[$k]) && is_scalar($d[$k]) && trim((string) $d[$k]) !== '') { $p = trim((string) $d[$k]); break; }
    return trim($nom . ' ' . mb_substr($p, 0, 70));
}

/** Un tool_use commence : étape Outils, ce qu'il fait maintenant. Rend l'heure de départ (pour sa durée). */
function tr_direct_outil_debut(?string $cle, string $nom, $in, string $statut): float {
    if ($cle) tr_direct_maj($cle, ['etape_nom' => 'Outils', 'maintenant' => $statut, 'detail' => tr_direct_outil($nom, $in)]);
    return microtime(true);
}

/** Un tool_use fini : il passe au fil, avec sa durée. */
function tr_direct_outil_fin(?string $cle, string $nom, $in, float $t0, bool $err): void {
    if (!$cle) return;
    $f = tr_direct_lire($cle);
    if (!$f || $f['fin'] !== null) return;
    $fil = array_slice(array_merge((array) $f['fil'], [['o' => tr_direct_outil($nom, $in), 's' => round(microtime(true) - $t0, 1), 'err' => $err]]), -TR_DIRECT_FIL);
    tr_direct_maj($cle, ['fil' => $fil, 'outils' => (int) $f['outils'] + 1]);
}

/** Une réponse de Claude reçue : jetons du contexte et coût, cumulés sur la fiche. */
function tr_direct_conso(?string $cle, string $modele, $usage): void {
    if (!$cle) return;
    $f = tr_direct_lire($cle);
    if (!$f || $f['fin'] !== null) return;
    $u = json_decode((string) json_encode($usage), true) ?: [];
    $jetons = (int) ($u['input_tokens'] ?? 0) + (int) ($u['cache_read_input_tokens'] ?? 0) + (int) ($u['cache_creation_input_tokens'] ?? 0) + (int) ($u['output_tokens'] ?? 0);
    tr_direct_maj($cle, ['modele' => $modele, 'jetons' => $jetons, 'cout' => round((float) $f['cout'] + tr_cout_conso($modele, $u) / TR_DOLLARS_PAR_EURO, 4)]);
}

/** Le nom lisible d'un modèle (« claude-fable-5-2 » → « Fable 5.2 »). */
function tr_direct_modele(string $m): string {
    if (preg_match('/claude-([a-z]+)-(\d+)-(\d+)/', $m, $x)) return ucfirst($x[1]) . ' ' . $x[2] . '.' . $x[3];
    return $m;
}

/** Le portrait d'un poste à son humeur neutre (H3), ou null. */
function tr_direct_portrait(string $role): ?string {
    $roles = tr_roles(true);
    return $role !== '' && isset($roles[$role]) ? sprintf('metiers/trooper_M04-direction_%s_%s_H3-%s.svg', $roles[$role][1], $role, TR_BILANS[3]) : null;
}

/** Les infos d'une boutique pour sa fiche, d'après la demande du module Social (sans rien refuser : la demande le fera). */
function tr_direct_btq_info(array $in, string $op): array {
    $b = (array) ($in['boutique'] ?? []);
    $d = (array) ($in['demande'] ?? []);
    $jours = array_values(array_filter(array_map('strval', (array) ($d['jours'] ?? [])), static fn($j) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $j)));
    sort($jours);
    $court = static fn(string $j): string => ($t = strtotime($j)) ? TR_BTQ_JOURS[(int) date('w', $t)] : $j;
    $demande = $op === 'affiche_post' ? "Post de l'affiche n° " . (int) ($in['id'] ?? 0) : ($op === 'affiche' ? 'Affiche ' . strtoupper(mb_substr((string) ($in['format'] ?? 'a4'), 0, 2)) . ' · ' . mb_substr(trim(is_string($in['demande'] ?? null) ? $in['demande'] : ''), 0, 80)
        : ($op === 'audit_google' ? 'Audit Google de la boutique' : match ((string) ($d['genre'] ?? 'proposer')) {
        'message' => 'Créer un post · un message du gérant',
        'autre' => 'Créer un post · une autre idée pour ' . $court((string) ($d['jour'] ?? '')),
        default => 'Créer un post · ' . count($jours) . ' post' . (count($jours) > 1 ? 's' : '') . ($jours ? ' (' . implode(', ', array_map($court, $jours)) . ')' : ''),
    }));
    return ['genre' => 'b', 'client' => mb_substr((string) ($in['client'] ?? ''), 0, 40), 'boutique' => mb_substr((string) ($b['id'] ?? ''), 0, 40),
        'nom' => mb_substr(trim((string) ($b['nom'] ?? '')), 0, 120), 'titre' => $demande, 'role' => TR_BTQ_ROLE];
}

/** Une demande d'une boutique (proposer, audit_google), suivie de bout en bout. */
function tr_direct_btq(array $in, string $op, callable $f): array {
    $info = tr_direct_btq_info($in, $op);
    if ($info['client'] === '' || $info['boutique'] === '' || !preg_match('/^[A-Za-z0-9_.-]{1,40}$/', $info['boutique']) || !preg_match('/^[a-z0-9-]{2,40}$/', $info['client'])) return $f();
    $cle = tr_direct_debut('b.' . $info['client'] . '.' . $info['boutique'], $info);
    $GLOBALS['TR_DIRECT'] = $cle;
    try {
        $r = $f();
        $n = count((array) ($r['propositions'] ?? []));
        tr_direct_fin($cle, (string) ($r['phrase'] ?? '') . ($op === 'proposer' ? " ($n proposition" . ($n > 1 ? 's' : '') . ' rendue' . ($n > 1 ? 's' : '') . ')' : ''));
        return $r;
    } catch (Throwable $e) {
        tr_direct_fin($cle, $e instanceof TrRefusApi && $e->http === 402 ? 'budget du mois épuisé' : tr_erreur_lisible(tr_sans_secret($e->getMessage())), true);
        throw $e;
    } finally { unset($GLOBALS['TR_DIRECT']); }
}

/** Toutes les fiches, les vieilles effacées : [clé => fiche]. */
function tr_direct_fiches(): array {
    $out = [];
    $now = time();
    foreach (tr_tous("SELECT cle, val FROM ai_tro_reglages WHERE cle LIKE 'direct.%'") as $r) {
        $f = json_decode((string) $r['val'], true);
        $vieux = !is_array($f) || ($f['fin'] !== null ? strtotime((string) $f['fin']) < $now - TR_DIRECT_GARDE : strtotime((string) ($f['maj'] ?? '')) < $now - TR_DIRECT_PERDU);
        if ($vieux && (!is_array($f) || ($f['genre'] ?? '') === 'q')) { tr_reglage_ecrire((string) $r['cle'], null); continue; }
        if ($vieux) { $f['passe'] = true; }   // une boutique garde sa dernière demande (« au repos »)
        $out[substr((string) $r['cle'], 7)] = $f;
    }
    return $out;
}

/** Pour le back office : les prompts en cours (et ceux finis depuis 2 min), leurs sous-agents, les missions, les boutiques. */
function tr_direct_etat(): array {
    $now = microtime(true);
    $fiches = tr_direct_fiches();
    $roles = tr_roles(true);
    $vue = static function (array $f) use ($now, $roles): array {
        $fin = $f['fin'] !== null;
        return ['titre' => (string) ($f['titre'] ?? ''), 'qui' => (string) ($f['qui'] ?? ''), 'profil' => (string) ($f['profil'] ?? ''),
            'role' => (string) ($f['role'] ?? ''), 'role_nom' => isset($roles[$f['role'] ?? '']) ? $roles[$f['role']][0] : '',
            'portrait' => tr_direct_portrait((string) ($f['role'] ?? '')), 'formateur' => !empty($f['formateur']),
            'etapes' => TR_DIRECT_ETAPES[$f['genre']] ?? [], 'etape' => (int) $f['etape'], 'outils' => (int) $f['outils'],
            'maintenant' => (string) $f['maintenant'], 'detail' => $fin ? '' : (string) ($f['detail'] ?? ''), 'fil' => (array) $f['fil'],
            'tour' => (int) $f['tour'], 'max' => (int) $f['max'], 'modele' => tr_direct_modele((string) $f['modele']), 'jetons' => (int) $f['jetons'],
            'cout' => round((float) $f['cout'], 2), 'debut' => (string) $f['debut'],
            'secondes' => $fin ? (float) ($f['duree'] ?? 0) : round($now - (float) ($f['debut_t'] ?? $now), 1),
            'fini' => $fin, 'erreur' => !empty($f['erreur']), 'resultat' => (string) $f['resultat'], 'fin' => $f['fin'], 'passe' => !empty($f['passe'])];
    };

    // les questions, la plus récente d'abord ; leurs sous-agents
    $prompts = [];
    foreach ($fiches as $cle => $f) if (($f['genre'] ?? '') === 'q') $prompts[] = ['question_id' => (int) substr($cle, 2)] + $vue($f);
    usort($prompts, static fn($a, $b) => [$a['fini'], $b['question_id']] <=> [$b['fini'], $a['question_id']]);
    $missions = array_map(static fn($m) => ['id' => (int) $m['id'], 'titre' => (string) $m['titre'], 'genre' => (string) $m['genre'], 'statut' => (string) $m['statut'],
        'progression' => (int) $m['progression'], 'etape' => (string) $m['etape'], 'question_id' => (int) $m['question_id'], 'parent_id' => (int) $m['parent_id'], 'debut' => (string) $m['debut']],
        tr_tous("SELECT id, titre, genre, statut, progression, etape, question_id, parent_id, debut FROM ai_tro_missions WHERE statut IN ('en_attente', 'en_cours') ORDER BY id"));

    // les boutiques : celles du mois (conversations, dépenses), et celles qui parlent maintenant
    $btq = [];
    foreach (tr_btq_budgets_du_mois() as $b) $btq[$b['client'] . '|' . $b['boutique']] = ['client' => $b['client'], 'boutique' => $b['boutique'], 'nom' => $b['nom'],
        'budget' => ['depense' => $b['depense'], 'budget' => $b['budget'], 'reel' => $b['reel_depense'] ?? null, 'reel_budget' => $b['reel_budget'] ?? null]];
    foreach ($fiches as $f) if (($f['genre'] ?? '') === 'b') {
        $k = $f['client'] . '|' . $f['boutique'];
        $btq[$k] ??= ['client' => $f['client'], 'boutique' => $f['boutique'], 'nom' => $f['nom'], 'budget' => null];
        $btq[$k]['prompt'] = $vue($f);
    }
    foreach ($btq as $k => &$b) {
        $c = tr_un("SELECT maj FROM ai_tro_conversations WHERE type IN ('boutique', 'btq_affiche') AND client = ? AND boutique = ? ORDER BY maj DESC LIMIT 1", [$b['client'], $b['boutique']]);
        $d = tr_un("SELECT cree, genre, libelle, ref FROM ai_tro_btq_depenses WHERE client = ? AND boutique = ? ORDER BY cree DESC LIMIT 1", [$b['client'], $b['boutique']]);
        $dernier = (string) ($c['maj'] ?? '');
        $quoi = isset($b['prompt']) ? $b['prompt']['titre'] : 'Créer un post';
        if ($d && (string) $d['cree'] > $dernier) {
            $dernier = (string) $d['cree'];
            $quoi = str_starts_with((string) $d['ref'], 'assistant:') ? 'Question à l\'Assistant IA du dashboard'
                : (in_array($d['genre'], ['pub', 'meta'], true) ? 'Pub d\'un post' . ((string) $d['libelle'] !== '' ? ' · ' . $d['libelle'] : '') : ((string) $d['libelle'] !== '' ? (string) $d['libelle'] : 'Texte « Avec Trooper »'));
        }
        if (isset($b['prompt']) && (string) $b['prompt']['fin'] > $dernier) $dernier = (string) $b['prompt']['fin'];   // sa dernière demande suivie
        $p = json_decode((string) tr_reglage('btq.phrase.' . $b['client'] . '.' . $b['boutique'], ''), true);
        $b['live'] = isset($b['prompt']) && !$b['prompt']['fini'] && !$b['prompt']['passe'];
        $b['dernier'] = $b['live'] ? $b['prompt']['debut'] : ($dernier !== '' ? $dernier : null);
        $b['quoi'] = $b['live'] || (isset($b['prompt']) && (string) $b['prompt']['fin'] >= $dernier) ? $b['prompt']['titre'] : $quoi;
        $b['phrase'] = is_array($p) ? mb_substr((string) ($p['texte'] ?? ''), 0, 300) : '';
        if ($b['budget'] === null) { $x = tr_btq_budget($b['client'], $b['boutique'], true); $b['budget'] = ['depense' => $x['depense'], 'budget' => $x['budget'], 'reel' => $x['reel_depense'], 'reel_budget' => $x['reel_budget']]; }
    }
    unset($b);
    $btq = array_values($btq);
    usort($btq, static fn($a, $b) => [!$a['live'], -strtotime((string) ($a['dernier'] ?? '1970-01-01'))] <=> [!$b['live'], -strtotime((string) ($b['dernier'] ?? '1970-01-01'))]);
    return ['le' => tr_maintenant(), 'prompts' => $prompts, 'missions' => $missions, 'boutiques' => $btq];
}
