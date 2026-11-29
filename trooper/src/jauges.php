<?php
// Trooper — les 5 humeurs d'un poste, par seuils (29/11/2026, Sam : « seuil haut, bas (et on divise par 5) pour avoir
// les 5 shades of humor of the agent »).
//
// Chaque poste peut avoir sa JAUGE : un indicateur (l'objectif du jour du réseau, ou un chiffre lu sur une route GET du
// cockpit ou du module Social, comme les contrôles automatiques), un sens (plus haut = mieux, ou plus bas = mieux), un
// seuil haut et un seuil bas. L'écart entre les deux se divise en 5 tranches égales : H1 (très content) au bon bout,
// H5 (pas content du tout) au mauvais ; au-delà des seuils, H1 ou H5. Quand la jauge mesure, c'est ELLE qui donne le
// bilan du poste (ses réponses et ses rapports) ; sans jauge ou sans mesure, le poste juge sur sa fiche, comme avant.
// Sans Claude, sans coût : une lecture GET, gardée 10 minutes.
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_JAUGE_SOURCES = ['objectif' => 'L\'objectif du jour du réseau (%)', 'cockpit' => 'Une route du cockpit', 'social' => 'Une route du module Social'];
const TR_JAUGE_AGREGATS = ['somme' => 'la somme des magasins', 'moyenne' => 'la moyenne des magasins'];
const TR_JAUGE_CACHE = 600;

/** Version 0 : seulement ce qui se lit sûrement (les mêmes lectures que l'accueil et les contrôles de départ). Les autres
 *  postes se règlent au back office ; sans jauge, ils jugent sur leur fiche. */
const TR_JAUGES_DEFAUT = [
    'assistant-direction' => ['indicateur' => '% de l\'objectif du jour du réseau', 'source' => 'objectif', 'chemin' => '', 'liste' => '', 'groupe' => '', 'filtre' => '',
        'champ' => '', 'agregat' => 'somme', 'sens' => 'haut', 'haut' => 105.0, 'bas' => 80.0, 'unite' => '%'],
    'directeur-financier' => ['indicateur' => '% de l\'objectif du jour du réseau', 'source' => 'objectif', 'chemin' => '', 'liste' => '', 'groupe' => '', 'filtre' => '',
        'champ' => '', 'agregat' => 'somme', 'sens' => 'haut', 'haut' => 110.0, 'bas' => 85.0, 'unite' => '%'],
    'controle-qualite' => ['indicateur' => 'Photos des tâches d\'hier encore à noter (réseau)', 'source' => 'cockpit', 'chemin' => '/controles/qualite?m={mois_hier}', 'liste' => 'lignes',
        'groupe' => 'shop', 'filtre' => 'date={hier}', 'champ' => '#etat=a_noter', 'agregat' => 'somme', 'sens' => 'bas', 'haut' => 20.0, 'bas' => 0.0, 'unite' => 'photos'],
];

/** Les jauges telles que réglées : poste → réglage, ou null (pas de jauge). */
function tr_jauges(): array {
    $r = json_decode((string) tr_reglage('humeurs.jauges', '{}'), true) ?: [];
    $out = [];
    foreach (array_keys(TR_ROLES) as $role) $out[$role] = array_key_exists($role, $r) ? (is_array($r[$role]) ? $r[$role] : null) : (TR_JAUGES_DEFAUT[$role] ?? null);
    return $out;
}

function tr_jauge(string $role): ?array { return tr_jauges()[$role] ?? null; }

/** Règle la jauge d'un poste (null : la retirer). Mêmes routes permises que les contrôles automatiques. */
function tr_jauge_ecrire(string $role, ?array $in): void {
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException('poste inconnu');
    $r = json_decode((string) tr_reglage('humeurs.jauges', '{}'), true) ?: [];
    if ($in === null) { $r[$role] = null; tr_reglage_ecrire('humeurs.jauges', json_encode($r, JSON_UNESCAPED_UNICODE)); tr_reglage_ecrire("humeurs.mesure.$role", ''); return; }
    $src = (string) ($in['source'] ?? 'objectif');
    if (!isset(TR_JAUGE_SOURCES[$src])) throw new InvalidArgumentException('source : objectif, cockpit ou social');
    $ind = trim((string) ($in['indicateur'] ?? ''));
    if ($ind === '' || mb_strlen($ind) > 120) throw new InvalidArgumentException('indicateur : son nom, 120 caractères au plus');
    foreach (['haut', 'bas'] as $k) if (!is_numeric(str_replace(',', '.', (string) ($in[$k] ?? '')))) throw new InvalidArgumentException("seuil $k : un nombre");
    $haut = (float) str_replace(',', '.', (string) $in['haut']); $bas = (float) str_replace(',', '.', (string) $in['bas']);
    if ($haut <= $bas) throw new InvalidArgumentException('le seuil haut doit être plus grand que le seuil bas');
    $sens = (string) ($in['sens'] ?? 'haut');
    if (!in_array($sens, ['haut', 'bas'], true)) throw new InvalidArgumentException('sens : haut (plus haut = mieux) ou bas (plus bas = mieux)');
    $agr = (string) ($in['agregat'] ?? 'somme');
    if (!isset(TR_JAUGE_AGREGATS[$agr])) throw new InvalidArgumentException('agrégat : somme ou moyenne');
    $j = ['indicateur' => $ind, 'source' => $src, 'chemin' => '', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'agregat' => $agr, 'sens' => $sens,
        'haut' => $haut, 'bas' => $bas, 'unite' => mb_substr(trim((string) ($in['unite'] ?? '')), 0, 20)];
    if ($src !== 'objectif') {
        // la route, la liste, le champ : validés comme ceux d'un contrôle automatique (routes fermées comprises)
        $essai = ['poste' => $role, 'question' => $ind, 'source' => $src, 'chemin' => (string) ($in['chemin'] ?? ''), 'champ' => (string) ($in['champ'] ?? ''), 'operateur' => '>=',
            'liste' => (string) ($in['liste'] ?? ''), 'groupe' => (string) ($in['groupe'] ?? ''), 'filtre' => (string) ($in['filtre'] ?? '')];
        if (str_contains($essai['chemin'], '{shop}')) throw new InvalidArgumentException('la jauge lit le réseau : pas de {shop} (une liste de magasins, avec leur somme ou leur moyenne)');
        tr_jauge_valider_route($essai);
        foreach (['chemin', 'liste', 'groupe', 'filtre', 'champ'] as $k) $j[$k] = trim($essai[$k]);
    }
    $r[$role] = $j;
    tr_reglage_ecrire('humeurs.jauges', json_encode($r, JSON_UNESCAPED_UNICODE));
    tr_reglage_ecrire("humeurs.mesure.$role", '');
}

/** La validation des routes des contrôles automatiques, sans rien écrire. */
function tr_jauge_valider_route(array $c): void {
    $ch = trim($c['chemin']);
    if (!preg_match('#^/[A-Za-z0-9_\-/{}.]*(\?[A-Za-z0-9_\-=&{}.,:%]*)?$#', $ch)) throw new InvalidArgumentException('route : un chemin qui commence par « / » (ex. /controles/qualite?m={mois_hier})');
    if ($c['source'] === 'cockpit') tr_chemin_cockpit((string) preg_replace('/\?.*$/', '', $ch));
    if (!preg_match('/^[A-Za-z0-9_.#\-]{0,120}(=[^&]{0,60})?$/u', trim($c['champ']))) throw new InvalidArgumentException('champ : un chemin comme total.tickets, ou #etat=a_noter avec une liste');
    if (!preg_match('/^[A-Za-z0-9_.\-]{0,120}$/', trim($c['liste'])) || !preg_match('/^[A-Za-z0-9_\-]{0,60}$/', trim($c['groupe']))
        || !preg_match('/^[A-Za-z0-9_\-]+=[^&]*(&[A-Za-z0-9_\-]+=[^&]*)*$|^$/u', trim($c['filtre'])))
        throw new InvalidArgumentException('liste : un chemin (ex. lignes) ; groupe : le champ du magasin (ex. shop) ; filtre : champ=valeur&… (ex. date={hier})');
    if (trim($c['liste']) !== '' && trim($c['groupe']) === '') throw new InvalidArgumentException('une liste a besoin du champ qui nomme le magasin (groupe)');
}

/** L'humeur d'une valeur : l'écart haut − bas divisé en 5 tranches égales (H1 au bon bout ; au-delà des seuils, H1 ou H5). */
function tr_jauge_humeur(float $v, array $j): int {
    $pas = ((float) $j['haut'] - (float) $j['bas']) / 5;
    if ($pas <= 0) return 3;
    $n = ($j['sens'] ?? 'haut') === 'haut' ? (int) ceil(((float) $j['haut'] - $v) / $pas) : (int) ceil(($v - (float) $j['bas']) / $pas);
    return max(1, min(5, $n));
}

/** Les 5 tranches, pour l'écran et le prompt : humeur → [de, à] (null = sans borne). */
function tr_jauge_tranches(array $j): array {
    $h = (float) $j['haut']; $b = (float) $j['bas']; $pas = ($h - $b) / 5; $out = [];
    for ($n = 1; $n <= 5; $n++) {
        $out[$n] = ($j['sens'] ?? 'haut') === 'haut'
            ? [$n === 5 ? null : round($h - $n * $pas, 2), $n === 1 ? null : round($h - ($n - 1) * $pas, 2)]
            : [$n === 1 ? null : round($b + ($n - 1) * $pas, 2), $n === 5 ? null : round($b + $n * $pas, 2)];
    }
    return $out;
}

/** Une tranche en mots. La borne commune à deux tranches va à la meilleure : plus haut = mieux, « ≥ 100 » puis « 95 – 100 »
 *  (95 compris), … « < 85 » ; plus bas = mieux, « ≤ 4 » puis « 4 – 8 » (8 compris), … « > 16 ». */
function tr_jauge_borne(?float $de, ?float $a, string $sens): string {
    $f = static fn(float $x) => rtrim(rtrim(number_format($x, 2, ',', ''), '0'), ',');
    if ($de === null) return ($sens === 'bas' ? '≤ ' : '< ') . $f($a);
    if ($a === null) return ($sens === 'bas' ? '> ' : '≥ ') . $f($de);
    return $f($de) . ' – ' . $f($a);
}

/** Mesure la jauge d'un poste : ['valeur', 'humeur', 'le', 'erreur'] ou null (pas de jauge). Gardée 10 minutes. */
function tr_jauge_mesurer(string $role, bool $frais = false): ?array {
    $j = tr_jauge($role);
    if ($j === null) return null;
    $c = json_decode((string) tr_reglage("humeurs.mesure.$role", ''), true);
    if (!$frais && is_array($c) && (int) ($c['t'] ?? 0) > time() - TR_JAUGE_CACHE) return $c;
    $m = ['valeur' => null, 'humeur' => null, 'le' => tr_maintenant(), 't' => time(), 'erreur' => '', 'magasins' => 0];
    try {
        if ($j['source'] === 'objectif') {
            $o = tr_objectif_jour();
            if ($o === null) $m['erreur'] = 'pas d\'objectif du jour (hors cockpit, ou pas d\'objectif aujourd\'hui)'; else $m['valeur'] = (float) $o['pct'];
        } else {
            [$code, $b] = tr_ctrl_appeler($j, null);
            if ($code !== 200) $m['erreur'] = "HTTP $code";
            elseif ($j['liste'] !== '') {
                $vals = array_values(array_filter(array_column(tr_ctrl_liste($b, $j), 'valeur'), 'is_numeric'));
                $m['magasins'] = count($vals);
                if (!$vals) $m['valeur'] = 0.0;   // aucune ligne qui répond au filtre : rien à compter
                else $m['valeur'] = $j['agregat'] === 'moyenne' ? array_sum($vals) / count($vals) : (float) array_sum($vals);
            } else {
                $v = tr_ctrl_lire($b, $j['champ']);
                if (is_bool($v)) $v = $v ? 1 : 0;
                if (is_numeric($v)) $m['valeur'] = (float) $v; else $m['erreur'] = 'le champ « ' . $j['champ'] . ' » n\'est pas un nombre dans la réponse';
            }
        }
    } catch (Throwable $e) { $m['erreur'] = mb_substr(tr_sans_secret($e->getMessage()), 0, 200); }
    if ($m['valeur'] !== null) { $m['valeur'] = round($m['valeur'], 2); $m['humeur'] = tr_jauge_humeur($m['valeur'], $j); }
    tr_reglage_ecrire("humeurs.mesure.$role", json_encode($m, JSON_UNESCAPED_UNICODE));
    return $m;
}

/** L'humeur que la jauge impose au poste, ou null (pas de jauge, pas de mesure). */
function tr_jauge_bilan(string $role, bool $frais = false): ?int {
    if (!isset(TR_ROLES[$role])) return null;
    $m = tr_jauge_mesurer($role, $frais);
    return $m['humeur'] ?? null;
}

/** Pour le prompt du poste : sa jauge, sa mesure, l'humeur qu'elle donne. '' sans jauge. */
function tr_jauge_texte(string $role, bool $frais = false): string {
    $j = tr_jauge($role);
    if ($j === null) return '';
    $m = tr_jauge_mesurer($role, $frais);
    $u = $j['unite'] !== '' ? ' ' . $j['unite'] : '';
    $tr = []; foreach (tr_jauge_tranches($j) as $n => [$de, $a]) $tr[] = "H$n " . tr_jauge_borne($de, $a, $j['sens']) . $u;
    $l = "## Ton humeur, par tes seuils\nTon indicateur : {$j['indicateur']} (" . ($j['sens'] === 'haut' ? 'plus haut = mieux' : 'plus bas = mieux')
        . ", seuil bas {$j['bas']}$u, seuil haut {$j['haut']}$u, l'écart divisé en 5 : " . implode(' ; ', $tr) . ').';
    if (($m['humeur'] ?? null) !== null) {
        $l .= "\nMaintenant : {$m['valeur']}$u → H{$m['humeur']} (" . (tr_humeurs()['bilans'][$m['humeur']] ?? TR_BILANS[$m['humeur']]) . "). C'EST ton bilan : [[bilan:h{$m['humeur']}]] (le serveur l'impose) ; dis le chiffre qui le donne.";
    } else {
        $l .= "\nMesure impossible maintenant (" . ($m['erreur'] ?? '?') . ') : juge sur ta fiche, et dis que la jauge n\'a pas pu lire.';
    }
    return $l;
}

/** Pour le back office : chaque poste, sa jauge (ou null), celle d'origine, ses tranches, sa dernière mesure (sans mesurer). */
function tr_jauges_bo(): array {
    $out = [];
    foreach (tr_jauges() as $role => $j) {
        $c = json_decode((string) tr_reglage("humeurs.mesure.$role", ''), true);
        $out[$role] = ['jauge' => $j, 'defaut' => TR_JAUGES_DEFAUT[$role] ?? null, 'tranches' => $j ? tr_jauge_tranches($j) : null, 'mesure' => is_array($c) ? $c : null];
    }
    return $out;
}
