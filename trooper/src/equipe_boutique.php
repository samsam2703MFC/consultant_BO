<?php
// ============================================================================
//  Trooper — l'équipe d'une boutique (04/12/2026).
//
//  Sam, devant l'Assistant IA du dashboard d'un magasin : « il faut présenter tous les agents, leur fonction et leur
//  humeur (pour le magasin) ; on clique, il propose des to-do adaptés au franchisé », puis, sur la maquette : « c'est le
//  remplacement des agents déjà sur place (coach, pierre…) », « V1, 2 gris, 3 règles, 4 ok, code-le ».
//
//  Deux demandes de plus sur l'entrée de SERVEUR À SERVEUR des boutiques (public/trooper/api/boutique.php, jeton de
//  service des portails, src/boutiques.php), pensées comme elle pour le socle multi-clients : chaque demande porte le
//  CLIENT et la BOUTIQUE, et la boutique dit elle-même sous quels noms son client la cite (`autres`).
//
//    op « equipe »   : les postes actifs, chacun avec son humeur POUR CETTE BOUTIQUE (la ligne de la boutique dans la
//                      dernière mesure du jour, src/jauges.php) ; un poste que rien ne mesure dans la boutique porte
//                      l'humeur du RÉSEAU, dite comme telle (`portee`). Avec ses questions pondérées, la plus basse
//                      d'abord : le chiffre de la boutique, sa normale, son % de l'objectif, la route lue.
//    op « concerne » : le poste qu'une question regarde, par ses mots (tr_role_devine).
//
//  Rien n'est mesuré ici (l'horloge mesure, toutes les heures) et rien n'est demandé à Claude : des lectures de
//  réglages. D'un autre magasin, rien ne sort : seulement la ligne de la boutique et le chiffre du réseau.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_EQB_AUTRES_MAX = 6;         // les autres noms d'une boutique (« Corbais » pour « Atelier by Berlo - Corbais »)
const TR_EQB_HUMEUR_NEUTRE = 3;      // le portrait d'un poste pas encore mesuré
/** Le libellé d'une question de départ quand elle est lue pour une boutique (par l'identifiant de la jauge) : plus juste que la règle. */
const TR_EQB_LIBELLES = ['posts-quota' => 'Posts de la semaine'];

/** Un nom de magasin, pour le comparer : minuscules, espaces serrés. */
function tr_eqb_cle(string $s): string { return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $s))); }

/** Les noms sous lesquels une mesure peut citer la boutique : son identifiant, son nom, ses autres noms. */
function tr_eqb_noms(array $b): array {
    $noms = [tr_eqb_cle((string) ($b['id'] ?? '')), tr_eqb_cle(mb_substr((string) ($b['nom'] ?? ''), 0, 120))];
    foreach (array_slice(array_values((array) ($b['autres'] ?? [])), 0, TR_EQB_AUTRES_MAX) as $a) if (is_string($a)) $noms[] = tr_eqb_cle(mb_substr($a, 0, 120));
    return array_values(array_unique(array_filter($noms, static fn($n) => $n !== '')));
}

/** La ligne de la boutique dans la liste « magasins » d'une mesure, ou null. */
function tr_eqb_ligne(array $lignes, array $noms): ?array {
    foreach ($lignes as $g) if (is_array($g) && in_array(tr_eqb_cle((string) ($g['magasin'] ?? '')), $noms, true)) return $g;
    return null;
}

/** Un chiffre dit en français : une décimale sous 10 quand elle compte, sinon l'entier. */
function tr_eqb_nombre($v): string {
    if (!is_numeric($v)) return '—';
    $v = (float) $v;
    return number_format($v, abs($v) < 10 && round($v, 1) != round($v) ? 1 : 0, ',', ' ');
}

/** « 3 tâche(s) pas faite(s) » → « 3 tâches pas faites », « 1 tâche pas faite ». */
function tr_eqb_pluriel(string $t, $n): string {
    return (string) preg_replace('/\((s|x|es)\)/u', is_numeric($n) && abs((float) $n) >= 2 ? '$1' : '', $t);
}

/**
 * Une question du poste dite pour la boutique, en quelques mots. Un oui / non qui dit non : le constat du contrôle
 * (son message « si non », avec le chiffre lu pour la boutique), sinon la question et sa réponse.
 */
function tr_eqb_dit(array $q, array $x, ?array $ligne): string {
    $it = $q['item'];
    if ($q['sorte'] === 'ouinon') {
        if ($ligne === null) return tr_humeur_libelle((string) ($it['question'] ?? ''), (int) ($x['oui'] ?? 0) . ' magasins sur ' . ((int) ($x['oui'] ?? 0) + (int) ($x['non'] ?? 0)));
        $oui = (float) ($ligne['valeur'] ?? 0) >= 1;
        $msg = trim((string) ($it['si_non_message'] ?? ''));
        if (!$oui && $msg !== '' && is_scalar($ligne['lu'] ?? null)) {
            $msg = trim((string) preg_replace('/^\s*\{magasin\}\s*:\s*/u', '', $msg));
            if (!str_contains($msg, '{magasin}')) {
                $msg = rtrim(tr_eqb_pluriel(strtr($msg, ['{valeur}' => tr_eqb_nombre($ligne['lu']), '{question}' => (string) ($it['question'] ?? '')]), $ligne['lu']), '. ');
                if ($msg !== '') return $msg;
            }
        }
        return tr_humeur_libelle((string) ($it['question'] ?? ''), $oui ? 'oui' : 'non');
    }
    $val = tr_eqb_nombre($ligne !== null ? ($ligne['valeur'] ?? null) : ($x['valeur'] ?? null));
    if (($it['source'] ?? '') === 'objectif') return "on finirait à $val % de l'objectif";
    $u = trim((string) ($it['unite'] ?? ''));
    $ind = (string) ($it['indicateur'] ?? '');
    if ($ligne !== null) $ind = TR_EQB_LIBELLES[(string) ($it['id'] ?? '')] ?? tr_eqb_indicateur_boutique($ind);
    return tr_humeur_libelle($ind, $val . ($u === '' ? '' : ' ' . $u));
}

/**
 * L'indicateur d'une question, dit pour UNE boutique : il ne parle plus de « chaque magasin ». « La note Google de chaque
 * magasin » → « La note Google » ; « Chaque magasin a-t-il publié son quota de la semaine ? », dont le sujet seul donnait
 * « Chaque magasin : 0 % du quota », → son objet, « Quota de la semaine » (sans le participe : il ne s'accorderait pas).
 */
function tr_eqb_indicateur_boutique(string $ind): string {
    if (preg_match('/^chaque (?:magasin|boutique)\s+a-t-(?:il|elle)\s+\p{L}+\s+(?:son|sa|ses|leur|leurs)\s+(.+?)\s*\??$/iu', trim($ind), $m))
        return mb_strtoupper(mb_substr($m[1], 0, 1)) . mb_substr($m[1], 1);
    return trim((string) preg_replace('/\s+(?:de|par|dans|pour) chaque (?:magasin|boutique)\b/iu', '', $ind));
}

/** Ce qu'un contrôle oui / non a lu pour la boutique à son dernier passage (le chiffre brut : « 13 » tâches manquées). */
function tr_eqb_lu(array $controle, array $noms) {
    $l = tr_eqb_ligne((array) ($controle['dernier']['lignes'] ?? []), $noms);
    return $l !== null && is_scalar($l['valeur'] ?? null) ? $l['valeur'] : null;
}

/** Les questions pondérées d'un poste, dites pour la boutique, la plus basse d'abord. */
function tr_eqb_questions(string $role, array $m, array $noms): array {
    $items = [];
    foreach (tr_questions_ponderees($role) as $q) $items[$q['cle']] = $q;
    $e = tr_echelle($role);
    $out = [];
    foreach ((array) ($m['questions'] ?? []) as $x) {
        $q = $items[$x['cle'] ?? ''] ?? null;
        if ($q === null || (float) ($x['poids'] ?? 0) <= 0) continue;
        $ligne = tr_eqb_ligne((array) ($x['magasins'] ?? []), $noms);
        $pct = $ligne !== null ? ($ligne['pct'] ?? null) : ($x['pct'] ?? null);
        if (!is_numeric($pct)) continue;
        $it = $q['item'];
        if ($ligne !== null && $q['sorte'] === 'ouinon') $ligne['lu'] = tr_eqb_lu($it, $noms);
        $chiffre = $q['sorte'] === 'chiffre';
        $dit = tr_eqb_dit($q, $x, $ligne);
        $out[] = ['cle' => (string) $x['cle'], 'sorte' => $q['sorte'], 'portee' => $ligne !== null ? 'boutique' : 'reseau',
            'question' => (string) ($chiffre ? ($it['indicateur'] ?? '') : ($it['question'] ?? '')),
            'texte' => mb_strtoupper(mb_substr($dit, 0, 1)) . mb_substr($dit, 1),
            'valeur' => $ligne !== null ? ($ligne['valeur'] ?? null) : ($x['valeur'] ?? null),
            'lu' => $ligne['lu'] ?? null,
            'unite' => $chiffre ? trim((string) ($it['unite'] ?? '')) : '',
            'normale' => $chiffre ? round(((float) $it['haut'] + (float) $it['bas']) / 2, 2) : null,
            'sens' => $chiffre ? ((float) $it['haut'] >= (float) $it['bas'] ? 'haut' : 'bas') : null,
            'objectif' => $chiffre && ($it['source'] ?? '') === 'objectif',
            'pct' => (float) $pct, 'humeur' => tr_echelle_humeur_de($e, (float) $pct), 'poids' => (float) $x['poids'],
            'source' => (string) ($it['source'] ?? ''), 'chemin' => (string) ($it['chemin'] ?? '')];
    }
    usort($out, static fn($a, $b) => [$a['pct'], -$a['poids']] <=> [$b['pct'], -$b['poids']]);
    return $out;
}

/**
 * LA raison de l'humeur, comme tr_humeur_phrase la choisit pour le réseau : quand ça coince (H4, H5), la question la
 * plus basse ; sinon l'objectif du jour si le poste le suit, ou la plus lourde. Parmi les questions de la même portée
 * que l'humeur (celles de la boutique, si la boutique est mesurée).
 */
function tr_eqb_raison(array $questions, int $h, string $portee): string {
    $c = array_values(array_filter($questions, static fn($q) => $q['portee'] === $portee)) ?: $questions;
    if (!$c) return '';
    $cite = $c[0];
    if ($h <= 3) {
        foreach ($c as $q) if ($q['poids'] > $cite['poids']) $cite = $q;
        foreach ($c as $q) if ($q['objectif']) { $cite = $q; break; }
    }
    return $cite['texte'] . '.';
}

/** L'équipe d'une boutique : les postes actifs, leur humeur pour elle (ou celle du réseau), leurs questions. */
function tr_eqb_equipe(array $in): array {
    tr_btq_client((string) ($in['client'] ?? ''));
    $b = (array) ($in['boutique'] ?? []);
    tr_btq_boutique((string) ($b['id'] ?? ''));
    $noms = tr_eqb_noms($b);
    $auj = date('Y-m-d');
    $libelles = tr_humeurs()['bilans'];
    $agents = [];
    foreach (tr_roles() as $id => [$nom, $code, $prend]) {
        $m = json_decode((string) tr_reglage("humeurs.mesure.$id", ''), true);
        $ok = is_array($m) && str_starts_with((string) ($m['le'] ?? ''), $auj) && ($m['humeur'] ?? null) !== null;
        $h = null; $score = null; $portee = null; $questions = []; $ton = '';
        if ($ok) {
            $g = tr_eqb_ligne((array) ($m['magasins'] ?? []), $noms);
            if ($g !== null && isset(TR_BILANS[(int) ($g['humeur'] ?? 0)])) { $h = (int) $g['humeur']; $score = $g['score'] ?? null; $portee = 'boutique'; }
            else { $h = (int) $m['humeur']; $score = $m['score'] ?? null; $portee = 'reseau'; }
            if (!isset(TR_BILANS[$h])) { $h = null; $portee = null; }
            else {
                $questions = tr_eqb_questions($id, $m, $noms);
                $ton = (string) (tr_echelle($id)[$h]['ton'] ?? '');
            }
        }
        $phrase = $h !== null ? tr_eqb_raison($questions, $h, (string) $portee)
            : (tr_questions_ponderees($id) ? 'Pas encore mesuré aujourd\'hui.' : '');
        $hp = $h ?? TR_EQB_HUMEUR_NEUTRE;
        $agents[] = ['id' => $id, 'nom' => $nom, 'code' => $code, 'suit' => $prend, 'portee' => $portee, 'humeur' => $h,
            'humeur_nom' => $h !== null ? (string) ($libelles[$h] ?? TR_BILANS[$h]) : '', 'ton' => $ton, 'score' => $score,
            'le' => $ok ? substr((string) $m['le'], 11, 5) : null, 'phrase' => $phrase,
            'portrait' => sprintf('metiers/trooper_M04-direction_%s_%s_H%d-%s.svg', $code, $id, $hp, TR_BILANS[$hp]),
            'questions' => $questions];
    }
    return ['agents' => $agents, 'humeurs' => $libelles, 'le' => tr_maintenant()];
}

/** Le poste qu'une question regarde, par ses mots ; null : une question générale. */
function tr_eqb_concerne(array $in): array {
    tr_btq_client((string) ($in['client'] ?? ''));
    $q = mb_substr(trim((string) ($in['question'] ?? '')), 0, 600);
    if ($q === '') throw new InvalidArgumentException('question manquante');
    $role = tr_role_devine($q);
    return ['agent' => $role !== null && isset(tr_roles()[$role]) ? $role : null];
}
