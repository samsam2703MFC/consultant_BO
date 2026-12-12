<?php
// Trooper — la consommation des agents (12/12/2026, Sam : « dans le back office des agents IA, mettre un point dans le
// rail avec la consommation en jetons et en euros de chaque agent, répartie dans chaque magasin, pour voir la rentabilité
// de chacun et qui utilise », puis « le bilan, c'est surtout qui utilise quoi aussi » et « un graphique des jetons sur
// les 12 dernières semaines glissantes, à ligne fine » ; maquette trooper/docs/maquettes/consommation-et-bilan-agents/).
//
// Lecture seule, sans nouvelle colonne : chaque réponse déjà gardée (ai_tro_messages, son modèle et ses jetons) est
// rattachée après coup — y compris le passé —
//  - à un AGENT : la question qu'elle sert (la dernière question de sa conversation posée avant elle, et le poste qui y a
//    répondu), le rapport ou la mission qui l'a lancée (son poste, ou le poste de la question d'où elle part), ou le
//    genre de sa conversation (« Créer un post », l'audit et les affiches des boutiques : le community manager ; les
//    manuels : le formateur). Sans poste : « Troop » ;
//  - à un MAGASIN : celui de la boutique qui parle, sinon le magasin de la personne quand elle n'en a qu'un ; sinon
//    « Réseau » (le siège, un consultant de plusieurs magasins, les rapports) ;
//  - à une PERSONNE : celle de la conversation ; les boutiques ensemble.
// Les dépenses que le module Social déclare pour une boutique (ai_tro_btq_depenses : pub, « Avec Trooper », voix,
// questions de l'Assistant IA du dashboard) comptent en euros, sans jetons ; l'Assistant IA du dashboard ne dit pas quel
// agent a répondu : il a sa ligne. Coût réel (1 € = 1 $ par prudence, TR_DOLLARS_PAR_EURO), jamais le montré.
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les périodes du back office : clé → nom. */
const TR_CONSO_PERIODES = ['mois' => 'Ce mois', 'mois_dernier' => 'Mois dernier', '30j' => '30 jours', '90j' => '90 jours'];

/** Les agents qui ne sont pas un poste : Troop lui-même (une question générale) et l'Assistant IA du dashboard. */
const TR_CONSO_AUTRES = ['troop' => 'Troop (sans poste)', 'magasins' => 'Assistant IA des magasins'];

/** Combien de semaines glissantes dans le graphique (7 jours chacune, la dernière finit maintenant). */
const TR_CONSO_SEMAINES = 12;

/** Le début et la fin (exclue) d'une période, en 'Y-m-d H:i:s'. */
function tr_conso_bornes(string $periode, ?int $t = null): array {
    $t ??= time();
    $f = static fn(int $x) => date('Y-m-d H:i:s', $x);
    return match ($periode) {
        'mois_dernier' => [$f(strtotime(date('Y-m-01 00:00:00', strtotime(date('Y-m-01', $t) . ' -1 month')))), $f(strtotime(date('Y-m-01 00:00:00', $t)))],
        '30j' => [$f($t - 30 * 86400), $f($t + 1)],
        '90j' => [$f($t - 90 * 86400), $f($t + 1)],
        default => [$f(strtotime(date('Y-m-01 00:00:00', $t))), $f($t + 1)],
    };
}

/** Les jetons d'une réponse : entrée, sortie, cache lu et écrit. */
function tr_conso_jetons(array $u): int {
    return (int) ($u['input_tokens'] ?? 0) + (int) ($u['output_tokens'] ?? 0) + (int) ($u['cache_read_input_tokens'] ?? 0) + (int) ($u['cache_creation_input_tokens'] ?? 0);
}

/** Des lignes d'une table par une liste d'identifiants (par paquets : SQLite borne le nombre de paramètres). */
function tr_conso_par_ids(string $sql, array $ids): array {
    $ids = array_values(array_unique(array_map('intval', $ids)));
    $out = [];
    foreach (array_chunk($ids, 400) as $p) {
        foreach (tr_tous(str_replace('(?)', '(' . implode(',', array_fill(0, count($p), '?')) . ')', $sql), $p) as $r) $out[] = $r;
    }
    return $out;
}

/**
 * La consommation, rattachée : $periode (TR_CONSO_PERIODES), $noms (identifiant du magasin → nom, la liste du cockpit),
 * $t (maintenant ; les tests le fixent).
 */
function tr_conso_etat(string $periode = 'mois', array $noms = [], ?int $t = null): array {
    $t ??= time();
    if (!isset(TR_CONSO_PERIODES[$periode])) $periode = 'mois';
    [$du, $au] = tr_conso_bornes($periode, $t);
    $sem0 = $t - TR_CONSO_SEMAINES * 7 * 86400;
    $depuis = min($du, date('Y-m-d H:i:s', $sem0));
    $cm = defined('TR_BTQ_ROLE') ? TR_BTQ_ROLE : 'community-manager';

    // Les postes, dans leur ordre (même inactifs : leur passé compte), puis Troop et l'Assistant IA des magasins.
    $agents = [];
    foreach (tr_roles(true) as $id => $r) $agents[$id] = ['id' => $id, 'nom' => (string) $r[0], 'poste' => true];
    foreach (TR_CONSO_AUTRES as $id => $nom) $agents[$id] = ['id' => $id, 'nom' => $nom, 'poste' => false];
    $agent = static fn(string $r) => isset($agents[$r]) && $agents[$r]['poste'] ? $r : 'troop';

    // Les personnes et leur magasin quand elles n'en ont qu'un.
    $pers = [];
    foreach (tr_tous('SELECT * FROM ai_tro_personnes') as $r) {
        $p = tr_personne_ligne($r);
        $m = array_values(array_filter(array_map('strval', (array) $p['magasins']), fn($x) => $x !== ''));
        $pers[(int) $p['id']] = ['nom' => (string) $p['nom'], 'profil' => (string) $p['profil'], 'magasins' => $m];
    }
    $magasinDe = static function (int $pid) use ($pers): string {
        $p = $pers[$pid] ?? null;
        return $p && $p['profil'] !== 'pdg' && count($p['magasins']) === 1 ? $p['magasins'][0] : 'reseau';
    };

    // Les réponses (avec leurs jetons) et leur conversation.
    $msgs = tr_tous("SELECT m.conversation_id, m.modele, m.conso, m.cree, c.type, c.personne_id, c.client, c.boutique, c.titre
        FROM ai_tro_messages m JOIN ai_tro_conversations c ON c.id = m.conversation_id
        WHERE m.role = 'assistant' AND m.conso IS NOT NULL AND m.cree >= ? AND m.cree < ? ORDER BY m.id", [$depuis, $au]);
    $convs = array_unique(array_map(fn($m) => (int) $m['conversation_id'], $msgs));

    // Les questions de ces conversations (dans l'ordre), et les missions qui y tournent.
    $qParConv = []; $roleQ = [];
    foreach (tr_conso_par_ids('SELECT id, conversation_id, cree, role FROM ai_tro_questions WHERE conversation_id IN (?) ORDER BY cree, id', $convs) as $q) {
        $qParConv[(int) $q['conversation_id']][] = [(string) $q['cree'], (string) $q['role']];
    }
    $mis = []; $misConv = [];
    foreach (tr_conso_par_ids('SELECT id, parent_id, question_id, genre, params, conversation_id FROM ai_tro_missions WHERE conversation_id IN (?)', $convs) as $x) {
        $mis[(int) $x['id']] = $x; $misConv[(int) $x['conversation_id']] = (int) $x['id'];
    }
    $parents = array_filter(array_map(fn($x) => (int) $x['parent_id'], $mis), fn($id) => $id > 0 && !isset($mis[$id]));
    foreach ($parents ? tr_conso_par_ids('SELECT id, parent_id, question_id, genre, params, conversation_id FROM ai_tro_missions WHERE id IN (?)', $parents) : [] as $x) $mis[(int) $x['id']] = $x;
    $qids = array_filter(array_map(fn($x) => (int) $x['question_id'], $mis));
    foreach ($qids ? tr_conso_par_ids('SELECT id, role FROM ai_tro_questions WHERE id IN (?)', $qids) : [] as $q) $roleQ[(int) $q['id']] = (string) $q['role'];
    // Le poste d'une mission : le sien (un rapport), sinon celui de la question d'où elle part, en remontant ses parents.
    $posteMission = static function (int $id) use ($mis, $roleQ): string {
        for ($i = 0; $i < 6 && isset($mis[$id]); $i++) {
            $x = $mis[$id];
            $p = json_decode((string) $x['params'], true) ?: [];
            if ($x['genre'] === 'rapport' && !empty($p['role'])) return (string) $p['role'];
            if ((int) $x['question_id'] && ($roleQ[(int) $x['question_id']] ?? '') !== '') return $roleQ[(int) $x['question_id']];
            $id = (int) $x['parent_id'];
        }
        return '';
    };
    // La révision d'un poste (src/formation_postes.php) : son poste est dans la demande.
    $revision = [];
    $formation = array_values(array_unique(array_map(fn($m) => (int) $m['conversation_id'], array_filter($msgs, fn($m) => $m['type'] === 'formation'))));
    foreach ($formation ? tr_conso_par_ids("SELECT conversation_id, contenu FROM ai_tro_messages WHERE role = 'user' AND conversation_id IN (?)", $formation) : [] as $r) {
        if (preg_match('/révision du poste ([a-z0-9-]+)/u', (string) $r['contenu'], $mm)) $revision[(int) $r['conversation_id']] = $mm[1];
    }

    $cellules = [];   // agent → magasin → [euros, jetons]
    $parPers = [];    // personne → [euros, jetons]
    $nomsVus = [];
    $fins = []; for ($k = 0; $k < TR_CONSO_SEMAINES; $k++) $fins[] = $sem0 + ($k + 1) * 7 * 86400;
    $semJ = array_fill(0, TR_CONSO_SEMAINES, 0); $semE = array_fill(0, TR_CONSO_SEMAINES, 0.0); $semA = [];
    $ajouter = function (string $a, string $mag, string $pk, float $e, int $j, string $quand) use (&$cellules, &$parPers, &$semJ, &$semE, &$semA, $du, $au, $sem0) {
        if ($quand >= $du && $quand < $au) {
            $c = &$cellules[$a][$mag]; $c ??= [0.0, 0]; $c[0] += $e; $c[1] += $j; unset($c);
            $p = &$parPers[$pk]; $p ??= [0.0, 0]; $p[0] += $e; $p[1] += $j; unset($p);
        }
        $ts = strtotime($quand);
        if ($ts >= $sem0) {
            $k = min(TR_CONSO_SEMAINES - 1, intdiv($ts - $sem0, 7 * 86400));
            $semJ[$k] += $j; $semE[$k] += $e;
            $semA[$a] ??= ['jetons' => array_fill(0, TR_CONSO_SEMAINES, 0), 'euros' => 0.0]; $semA[$a]['jetons'][$k] += $j; $semA[$a]['euros'] += $e;
        }
    };

    foreach ($msgs as $m) {
        $u = json_decode((string) $m['conso'], true);
        if (!is_array($u)) continue;
        $cid = (int) $m['conversation_id']; $type = (string) $m['type']; $pid = (int) $m['personne_id'];
        $boutique = in_array($type, ['boutique', 'btq_affiche'], true) || ((string) $m['boutique'] !== '' && $type !== 'troop');
        if ($boutique) { $a = $cm; $mag = (string) $m['boutique'] !== '' ? (string) $m['boutique'] : 'reseau'; $pk = 'boutiques';
            if ($mag !== 'reseau' && trim((string) $m['titre']) !== '') $nomsVus[$mag] ??= trim((string) $m['titre']); }
        else {
            if ($type === 'formateur') $r = 'formateur';
            elseif ($type === 'formation') $r = $revision[$cid] ?? '';
            elseif (isset($misConv[$cid])) $r = $posteMission($misConv[$cid]);
            else {   // la dernière question de la conversation posée avant cette réponse
                $r = '';
                foreach ($qParConv[$cid] ?? [] as [$qc, $qr]) { if ($qc > (string) $m['cree']) break; $r = $qr; }
            }
            $a = $agent($r); $mag = $magasinDe($pid); $pk = (string) $pid;
        }
        $ajouter($a, $mag, $pk, tr_cout_conso((string) $m['modele'], $u) / TR_DOLLARS_PAR_EURO, tr_conso_jetons($u), (string) $m['cree']);
    }

    // Les dépenses déclarées des boutiques (pub, « Avec Trooper », voix, questions de l'Assistant IA du dashboard).
    $refQ = defined('TR_BTQ_REF_QUESTION') ? TR_BTQ_REF_QUESTION : 'assistant:';
    $demandesBtq = [];   // agent → nombre de demandes des boutiques
    foreach (tr_tous("SELECT boutique, nom, ref, genre, libelle, reel, cree FROM ai_tro_btq_depenses WHERE statut = 'engage' AND cree >= ? AND cree < ?", [$depuis, $au]) as $d) {
        $g = (string) $d['genre']; $ref = (string) $d['ref'];
        $a = ($g === 'ia' && str_starts_with($ref, $refQ)) || ($g === 'voix' && !str_contains((string) $d['libelle'], 'community manager')) ? 'magasins' : $cm;
        $mag = (string) $d['boutique'] !== '' ? (string) $d['boutique'] : 'reseau';
        if ($mag !== 'reseau' && trim((string) $d['nom']) !== '') $nomsVus[$mag] ??= trim((string) $d['nom']);
        $ajouter($a, $mag, 'boutiques', (float) $d['reel'], 0, (string) $d['cree']);
        if ($g === 'ia' && str_starts_with($ref, $refQ) && (string) $d['cree'] >= $du) $demandesBtq['magasins'] = ($demandesBtq['magasins'] ?? 0) + 1;
    }

    // Qui utilise quoi : les questions posées, par personne et par agent (les rapports et les alertes, qui partent seuls, non).
    $questions = [];
    foreach (tr_tous("SELECT personne_id, role, COUNT(*) AS n FROM ai_tro_questions WHERE cree >= ? AND cree < ? AND genre NOT IN ('rapport', 'alerte') GROUP BY personne_id, role", [$du, $au]) as $q) {
        $k = (string) (int) $q['personne_id']; $a = $q['role'] === 'formateur' ? 'formateur' : $agent((string) $q['role']);
        $questions[$k][$a] = ($questions[$k][$a] ?? 0) + (int) $q['n'];
    }
    // les demandes des boutiques au community manager : leurs messages écrits (pas les résultats d'outils)
    $n = (int) tr_val("SELECT COUNT(*) FROM ai_tro_messages m JOIN ai_tro_conversations c ON c.id = m.conversation_id
        WHERE c.type IN ('boutique', 'btq_affiche') AND m.role = 'user' AND m.contenu LIKE ? AND m.cree >= ? AND m.cree < ?", ['[{"type":"text"%', $du, $au]);
    if ($n) $demandesBtq[$cm] = ($demandesBtq[$cm] ?? 0) + $n;
    if ($demandesBtq) $questions['boutiques'] = $demandesBtq;

    // Les magasins vus, nommés par le cockpit (sinon par la boutique), « Réseau » à la fin.
    $nom = static fn(string $id) => (string) ($noms[$id] ?? $nomsVus[$id] ?? ('Magasin ' . $id));
    $mags = [];
    foreach ($cellules as $parMag) foreach (array_keys($parMag) as $k) $mags[(string) $k] = true;
    unset($mags['reseau']);
    $liste = array_map(fn($k) => ['cle' => (string) $k, 'nom' => $nom((string) $k)], array_keys($mags));
    usort($liste, fn($x, $y) => strcmp($x['nom'], $y['nom']));
    $liste[] = ['cle' => 'reseau', 'nom' => 'Réseau'];

    $conso = [];
    foreach ($cellules as $a => $parMag) foreach ($parMag as $k => [$e, $j]) $conso[] = ['agent' => $a, 'magasin' => (string) $k, 'euros' => round($e, 4), 'jetons' => $j];

    // Les personnes : celles qui ont dépensé ou demandé quelque chose, la plus coûteuse d'abord.
    $personnes = [];
    foreach (array_unique(array_merge(array_map('strval', array_keys($parPers)), array_map('strval', array_keys($questions)))) as $k) {
        $q = $questions[$k] ?? [];
        if ($k === 'boutiques') {
            $nb = count(array_filter($liste, fn($x) => $x['cle'] !== 'reseau'));
            $l = ['cle' => $k, 'nom' => 'Boutiques (dashboard)', 'profil' => 'boutiques', 'magasins' => [$nb . ' magasin' . ($nb > 1 ? 's' : '')]];
        } else {
            $p = $pers[(int) $k] ?? null;
            $l = ['cle' => $k, 'nom' => $p ? $p['nom'] : 'PDG', 'profil' => $p ? $p['profil'] : 'pdg',
                'magasins' => $p && $p['profil'] !== 'pdg' ? array_map($nom, $p['magasins']) : []];
        }
        $personnes[] = $l + ['questions' => $q, 'total' => array_sum($q), 'euros' => round($parPers[$k][0] ?? 0.0, 4), 'jetons' => (int) ($parPers[$k][1] ?? 0)];
    }
    usort($personnes, fn($x, $y) => $y['euros'] <=> $x['euros'] ?: $y['total'] <=> $x['total']);

    return [
        'le' => date('Y-m-d H:i:s', $t),
        'periode' => ['cle' => $periode, 'nom' => TR_CONSO_PERIODES[$periode], 'du' => $du, 'au' => $au],
        'periodes' => TR_CONSO_PERIODES,
        'agents' => array_values(array_map(fn($a) => ['id' => $a['id'], 'nom' => $a['nom'], 'poste' => $a['poste']], $agents)),
        'magasins' => $liste,
        'conso' => $conso,
        'personnes' => $personnes,
        'semaines' => ['fins' => array_map(fn($x) => date('Y-m-d', $x - 1), $fins), 'jetons' => $semJ, 'euros' => array_map(fn($x) => round($x, 2), $semE), 'agents' => array_map(fn($x) => ['jetons' => $x['jetons'], 'euros' => round($x['euros'], 2)], $semA)],
    ];
}
