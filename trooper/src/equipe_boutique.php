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
/**
 * Le libellé d'une question de départ dans l'équipe d'une boutique (par l'identifiant de la jauge, ou par la question d'un
 * contrôle oui / non, qui n'a pas d'identifiant) : plus juste que la règle.
 */
const TR_EQB_LIBELLES = ['posts-quota' => 'Posts de la semaine', 'Chaque magasin ouvert hier avait-il un planning ?' => "Planning d'hier"];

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
        $sujet = tr_eqb_libelle($it, (string) ($it['question'] ?? ''));
        if ($ligne === null) return tr_eqb_une_boutique(tr_humeur_libelle($sujet, (int) ($x['oui'] ?? 0) . ' magasins sur ' . ((int) ($x['oui'] ?? 0) + (int) ($x['non'] ?? 0))), false);
        $oui = (float) ($ligne['valeur'] ?? 0) >= 1;
        $msg = trim((string) ($it['si_non_message'] ?? ''));
        if (!$oui && $msg !== '' && is_scalar($ligne['lu'] ?? null)) {
            $msg = trim((string) preg_replace('/^\s*\{magasin\}\s*:\s*/u', '', $msg));
            if (!str_contains($msg, '{magasin}')) {
                $msg = rtrim(tr_eqb_pluriel(strtr($msg, ['{valeur}' => tr_eqb_nombre($ligne['lu']), '{question}' => (string) ($it['question'] ?? '')]), $ligne['lu']), '. ');
                if ($msg !== '') return tr_eqb_une_boutique($msg);
            }
        }
        return tr_eqb_une_boutique(tr_humeur_libelle($sujet, $oui ? 'oui' : 'non'));
    }
    $val = tr_eqb_nombre($ligne !== null ? ($ligne['valeur'] ?? null) : ($x['valeur'] ?? null));
    if (($it['source'] ?? '') === 'objectif') return "on finirait à $val % de l'objectif";
    $u = trim((string) ($it['unite'] ?? ''));
    return tr_eqb_une_boutique(tr_humeur_libelle(tr_eqb_libelle($it, (string) ($it['indicateur'] ?? '')), $val . ($u === '' ? '' : ' ' . $u)), $ligne !== null);
}

/** Le libellé d'une question dans l'équipe d'une boutique : celui de TR_EQB_LIBELLES, sinon la règle (tr_eqb_indicateur_boutique). */
function tr_eqb_libelle(array $it, string $question): string {
    return TR_EQB_LIBELLES[(string) ($it['id'] ?? '')] ?? TR_EQB_LIBELLES[trim($question)] ?? tr_eqb_indicateur_boutique($question);
}

/**
 * L'indicateur d'une question, dit à UNE boutique : il ne parle plus de « chaque magasin » (04/12/2026, Sam : « il ne peut
 * pas dire chaque magasin, il est agent pour un magasin dans cette situation »). Une question dont le sujet est « chaque
 * magasin » donnait ce sujet seul (« Chaque magasin : 0 % du quota », « Chaque magasin ouvert hier : oui ») : on en garde
 * l'objet (« a-t-il publié son quota de la semaine ? » → « Quota de la semaine », sans le participe, qui ne s'accorderait
 * pas ; « avait-il un planning ? » → « Planning ») ou l'attribut (« est-il ouvert le dimanche ? » → « Ouvert le dimanche »).
 * Ailleurs dans la phrase, voir tr_eqb_une_boutique (« La note Google de chaque magasin » → « La note Google »).
 */
function tr_eqb_indicateur_boutique(string $ind): string {
    $ind = trim($ind);
    $maj = static fn(string $t): string => mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
    if (preg_match('/^chaque (?:magasin|boutique)\s+(?:est|était|reste|restait)-(?:il|elle)\s+(.+?)\s*\??$/iu', $ind, $m)
        || preg_match('/^chaque (?:magasin|boutique)\b.*?\s\S+-(?:t-)?(?:il|elle)\s+(?:\p{L}+\s+)?(?:son|sa|ses|leur|leurs|un|une|des|du|de la|le|la|les)\s+(.+?)\s*\??$/iu', $ind, $m)
        || preg_match('/^chaque (?:magasin|boutique)\b.*?\s\S+-(?:t-)?(?:il|elle)\s+(?:\p{L}+\s+)?(?:l\'|d\')(.+?)\s*\??$/iu', $ind, $m))
        return $maj($m[1]);
    return tr_eqb_une_boutique($ind, false);
}

/**
 * Un texte de l'équipe d'une boutique, quel qu'il soit (phrase, question, constat d'un contrôle), relu avant de partir : il
 * est dit à UN magasin, il ne dit donc ni « chaque magasin », ni « magasin par magasin », ni « par magasin ». Le filet de
 * tout ce qui précède : une question écrite demain au back office y passe aussi. $sienne : le chiffre est celui de la
 * boutique (pas celui du réseau, montré faute de mieux) — alors « le réseau » devient « le magasin », « dans le réseau »
 * et « des franchisés » tombent.
 */
function tr_eqb_une_boutique(string $t, bool $sienne = true): string {
    $t = (string) preg_replace('/\s*,?\s*(?:(?:magasin|boutique) par (?:magasin|boutique)|par (?:magasin|boutique))\b/iu', '', $t);
    $t = (string) preg_replace('/\s+(?:de|par|dans|pour|sur) chaque (?:magasin|boutique)\b/iu', '', $t);
    $t = (string) preg_replace_callback('/\b(à\s+)?chaque (magasin|boutique)\b/iu', static function (array $m): string {
        $f = mb_strtolower($m[2]) === 'boutique';
        $r = $m[1] !== '' ? ($f ? 'à la boutique' : 'au magasin') : ($f ? 'la boutique' : 'le magasin');
        $p = mb_substr($m[0], 0, 1);
        return $p === mb_strtoupper($p) && $p !== mb_strtolower($p) ? mb_strtoupper(mb_substr($r, 0, 1)) . mb_substr($r, 1) : $r;
    }, $t);
    if ($sienne) {
        $t = (string) preg_replace('/\s*,?\s*dans (?:tout )?le réseau\b/iu', '', $t);
        $t = (string) preg_replace('/\s+des franchisés\b/iu', '', $t);   // « 35 commandes des franchisés en attente » → les siennes
        $t = (string) preg_replace_callback('/\b(l)e réseau\b(?!\s+socia)/iu', static fn(array $m): string => $m[1] . 'e magasin', $t);
    }
    // Ce qui reste d'une liste dont un terme est parti : « en moyenne du réseau et magasin par magasin ? » ne finit pas par « et ? ».
    $t = (string) preg_replace('/\s*(?:,|\b(?:et|ou|puis)\b)(\s*)(?=[?.!:;]|$)/iu', '$1', $t);
    return trim((string) preg_replace('/\s{2,}/u', ' ', $t));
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
            'question' => tr_eqb_une_boutique((string) ($chiffre ? ($it['indicateur'] ?? '') : ($it['question'] ?? '')), $ligne !== null),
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

// ----------------------------------------------------------------------------
//  Le manuel « L'équipe IA » de la Formation (05/12/2026).
//
//  Sam : « faire un nouveau document dans les documents de formation dédié aux AI agents : une page générale pour
//  expliquer le fonctionnement, une page par agent pour expliquer ce qu'il fait (analyse, action…) », puis « pour tout
//  le monde » (la vue du siège avec celle du magasin) et « un tableau avec ce que les assistants ont comme fonction
//  principale et ce qu'ils doivent faire ».
//
//    op « manuel » : chaque poste actif TEL QU'IL EST RÉGLÉ aujourd'hui (la fiche à sa dernière version validée, les
//                    questions pondérées du back office, leurs points et leurs poids, l'échelle des humeurs, et la
//                    pente du point bas au point haut : 30 points, donc 85 % et 115 % de l'objectif), pour que
//                    le manuel ne dise jamais une valeur d'origine que le PDG a changée.
//
//  Des lectures de réglages : ni mesure, ni cockpit, ni Claude, aucun chiffre de magasin. Rien de technique ne sort : ni
//  route, ni source, ni outil (la vision et les sources de la fiche restent ici). La Formation le lit de serveur à serveur.
// ----------------------------------------------------------------------------

/**
 * Un texte de fiche sans ce qui est technique : ses routes (« … (/exploitation/reseau) », « … → /taches/classement »), ses
 * outils (« (photos_taches, contient : comptoir) », « (chercher_memoire) ») et les séries de ses graphiques (« (realise) »).
 * $ou : la ligne est « question ? → où la réponse se lit » (les points de contrôle) : tout ce qui suit la flèche tombe.
 */
function tr_eqb_sans_route(string $t, bool $ou = false): string {
    $t = (string) preg_replace($ou ? '/\s*→[^\n]*/u' : '/\s*→[^\n]*?(?:\s\/[a-z]|_lire\b)[^\n]*/u', '', $t);
    $t = (string) preg_replace('/\s*\((?:[^()\n]*\s)?\/[a-z][^()\n]*\)/iu', '', $t);
    $t = (string) preg_replace('/\s*\((?:realise|objectif|precedent)\)/u', '', $t);
    $t = (string) preg_replace('/\s*\([^()\n]*\b[a-z]+_[a-z_]+\b[^()\n]*\)/u', '', $t);
    return trim((string) preg_replace('/[ \t]{2,}/u', ' ', $t));
}

/** Les lignes d'un champ de fiche (« - a\n- b », « 1. a\n2. b ») : le texte de chaque ligne, sans puce ni numéro. */
function tr_eqb_lignes(string $t): array {
    $l = [];
    foreach (preg_split('/\R/u', $t) ?: [] as $x) {
        $x = trim((string) preg_replace('/^\s*(?:[-•]|\d{1,2}[.)])\s+/u', '', $x));
        if ($x !== '') $l[] = $x;
    }
    return $l;
}

/** Ce qui part quand un contrôle répond oui ou non : ['action' => notification|sms, 'a' => pdg|franchise|numero], ou null (rien). */
function tr_eqb_alerte(array $c, string $cas): ?array {
    $a = (string) ($c["si_{$cas}_action"] ?? 'rien');
    return $a === 'notification' || $a === 'sms' ? ['action' => $a, 'a' => (string) ($c["si_{$cas}_dest"] ?? 'pdg')] : null;
}

/** Le manuel de l'équipe : les postes actifs, leur fiche partagée, leurs questions réglées, leur échelle. */
function tr_eqb_manuel(array $in): array {
    tr_btq_client((string) ($in['client'] ?? ''));
    $postes = [];
    foreach (tr_roles() as $id => [$nom, $code, $prend]) {
        $f = tr_fiche($id);
        $c = $f['champs'];
        $questions = [];
        foreach (tr_questions_ponderees($id) as $q) {
            $it = $q['item'];
            if ((float) $q['poids'] <= 0) continue;
            if ($q['sorte'] === 'chiffre') {
                $texte = (string) ($it['indicateur'] ?? '');
                $questions[] = ['cle' => (string) $q['cle'], 'sorte' => 'chiffre', 'question' => $texte,
                    'boutique' => tr_eqb_libelle($it, $texte), 'haut' => (float) $it['haut'], 'bas' => (float) $it['bas'],
                    'unite' => trim((string) ($it['unite'] ?? '')), 'poids' => (float) $q['poids'],
                    'objectif' => ($it['source'] ?? '') === 'objectif', 'source' => (string) ($it['source'] ?? ''), 'chemin' => (string) ($it['chemin'] ?? '')];
            } else {
                $pd = tr_ctrl_ponderation((int) $it['id']);
                $texte = (string) ($it['question'] ?? '');
                $questions[] = ['cle' => (string) $q['cle'], 'sorte' => 'ouinon', 'question' => $texte,
                    'boutique' => tr_eqb_libelle($it, $texte), 'haut' => (float) $pd['haut'], 'bas' => (float) $pd['bas'],
                    'unite' => '%', 'poids' => (float) $q['poids'], 'objectif' => false,
                    'source' => (string) ($it['source'] ?? ''), 'chemin' => (string) ($it['chemin'] ?? ''),
                    'heure' => (string) ($it['heure'] ?? ''), 'si_oui' => tr_eqb_alerte($it, 'oui'), 'si_non' => tr_eqb_alerte($it, 'non')];
            }
        }
        $rapport = tr_eqb_lignes(tr_eqb_sans_route((string) ($c['rapport'] ?? '')));
        $postes[] = ['id' => $id, 'nom' => $nom, 'code' => $code, 'suit' => $prend, 'version' => (int) $f['version'],
            'mission' => trim((string) ($c['mission'] ?? '')),
            'responsabilites' => tr_eqb_lignes(tr_eqb_sans_route((string) ($c['responsabilites'] ?? ''))),
            'limites' => trim(tr_eqb_sans_route((string) ($c['limites'] ?? ''))),
            'controles' => tr_eqb_lignes(tr_eqb_sans_route((string) ($c['controles'] ?? ''), true)),
            'rapport' => $rapport,
            'questions' => $questions,
            'echelle' => array_map(static fn(array $e): array => ['de' => $e['de'], 'a' => $e['a']], tr_echelle($id))];
    }
    return ['postes' => $postes, 'humeurs' => tr_humeurs()['bilans'], 'slugs' => TR_BILANS, 'garde' => TR_JAUGE_CACHE, 'pente' => TR_JAUGE_PENTE, 'le' => tr_maintenant()];
}
