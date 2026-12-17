<?php
declare(strict_types=1);

/**
 * Les compteurs des sept portails (17/12/2026, docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md,
 * « Les compteurs »).
 *
 * Le registre des écrans ouverts du cockpit (`ceo_ecran_vue`, POST /ecrans/vue, GET /ecrans/vues) sert désormais les
 * sept portails. Une clé d'écran est `<portail>-<écran>` (« formation-accueil », « marketing-social-cal ») ; une clé
 * sans préfixe connu est celle du Pilotage : les lignes comptées avant le 17/12/2026 restent lisibles.
 *
 * Qui compte : toute identité du siège connectée, quel que soit son portail (connexionPortailDe rend « commun » pour
 * /ecrans/vue et /ecrans/rail) ; le Marketing et le Recrutement, de serveur à serveur, par le jeton des portails
 * (X-Service-Token) — avec ce jeton, seules leurs propres clés passent. Un magasin ne compte rien.
 *
 * Le rail se déclare (POST /ecrans/rail) : chaque portail envoie la liste de ses entrées, gardée dans `ceo_app_setting`
 * (`rail:<portail>`), pour que l'écran Usage montre aussi les entrées jamais ouvertes. La liste reçue est FUSIONNÉE
 * à la liste gardée, jamais substituée : un onglet ouvert avant une mise en ligne redéclare l'ancien rail sans effacer
 * les entrées neuves. Chaque entrée garde le jour de sa dernière déclaration ; l'écran Usage ne lit que celles
 * déclarées dans les 7 derniers jours (usageRailActif) : une entrée retirée sort d'elle-même.
 *
 * Fonctions pures (sans base) en tête, puis le gestionnaire de POST /ecrans/rail. POST /ecrans/vue (wr_ecran_vue,
 * writes.php) et GET /ecrans/vues (ep_ecran_vues, endpoints.php) gardent leur place et s'appuient sur ces fonctions.
 *
 *   php shared/bin/tests_usage_portails.php
 */

/** Les portails qui comptent leurs écrans (les clés d'accesPortailsDe). */
const USAGE_PORTAILS = ['marketing', 'recrutement', 'formation', 'ouvertures', 'pilotage', 'agents', 'commercial'];

/** Les portails qui comptent par le jeton des portails (leur API relaie de serveur à serveur). */
const USAGE_PORTAILS_SERVICE = ['marketing', 'recrutement'];

/** Les entrées d'un rail déclaré, au plus ; ses libellés et ses groupes, en caractères ; les écrans d'une entrée. */
const USAGE_RAIL_MAX = 200;
const USAGE_LIBELLE_MAX = 80;
const USAGE_ECRANS_MAX = 30;

/** La clé d'un écran telle que la garde `ceo_ecran_vue.ecran` (VARCHAR(40)) : [A-Za-z0-9_-], 40 caractères au plus. */
function usageCle(string $brute): string
{
    return substr((string) preg_replace('/[^A-Za-z0-9_-]/', '', $brute), 0, 40);
}

/** Le portail d'une clé : son préfixe s'il est connu ; sinon (sans préfixe, `pilotage-…`, préfixe inconnu) le Pilotage. */
function usagePortailDe(string $cle): string
{
    $i = strpos($cle, '-');
    if ($i === false) { return 'pilotage'; }
    $p = substr($cle, 0, $i);
    return in_array($p, USAGE_PORTAILS, true) ? $p : 'pilotage';
}

/**
 * La clé peut-elle être comptée ? `siege` : toute clé ; `service` (jeton des portails, sans identité) : les clés
 * `marketing-…` et `recrutement-…` seulement ; tout autre mode (`magasin`) : aucune.
 */
function usageCleAdmise(string $cle, string $mode): bool
{
    if ($mode === 'siege') { return true; }
    if ($mode !== 'service') { return false; }
    foreach (USAGE_PORTAILS_SERVICE as $p) { if (str_starts_with($cle, $p . '-')) { return true; } }
    return false;
}

/**
 * Le mode d'une requête de comptage : `service` quand aucune identité n'est là et que le jeton des portails est bon ;
 * `magasin` pour une session de magasin ; `siege` sinon (une identité du siège, ou le mode ouvert d'avant la connexion
 * commune, où tout passait déjà).
 */
function usageVueMode(?array $identite, bool $jetonOk): string
{
    if ($identite === null) { return $jetonOk ? 'service' : 'siege'; }
    return ($identite['role'] ?? '') === 'franchise' ? 'magasin' : 'siege';
}

/** Le mode de la requête en cours (l'identité de la session, le jeton des portails). */
function usageModeRequete(): string
{
    $id = function_exists('accesIdentite') ? accesIdentite() : null;
    return usageVueMode($id, $id === null && function_exists('erpJetonServiceOk') && erpJetonServiceOk());
}

/**
 * L'acteur compté : le nom de la session du consultant (connexion par téléphone) ; à défaut (jeton des portails, lien
 * du siège de Troop, ancien mot de passe) le nom envoyé dans le corps (`qui`). 80 caractères au plus.
 */
function usageVueActeur(?array $identite, string $qui): string
{
    $nom = ($identite['source'] ?? '') === 'telephone' ? (string) ($identite['nom'] ?? '') : $qui;
    return mb_substr(trim($nom), 0, 80);
}

/** Les personnes distinctes d'un écran : ses acteurs ({acteur: n}), sans l'acteur vide (une ligne comptée sans nom). */
function usagePersonnes(array $acteurs): int
{
    return count(array_filter(array_keys($acteurs), static fn ($a): bool => trim((string) $a) !== ''));
}

/** Une entrée non redéclarée depuis plus de ce nombre de jours sort du rail gardé, à la fusion. */
const USAGE_RAIL_GARDE = 30;

/**
 * Fusionne un rail déclaré à celui qui est gardé. `$ancien` et le retour :
 * ['<id>' => ['label', 'groupe', 'ecrans' => list<string>, 'alias' => list<string>, 'ordre' => int,
 * 'vu' => 'AAAA-MM-JJ']] ; `$entrees` a la même forme sans `vu`. Chaque entrée reçue remplace la sienne, datée de
 * `$jour` ; les autres gardent leur `vu`, et celles qu'aucun onglet n'a redéclarées depuis plus de 30 jours (ou sans
 * jour) sortent : l'écran Usage ne les lit plus depuis longtemps (7 jours), le réglage ne grossit pas pour toujours.
 * `alias` : les écrans de `ecrans` qui ne sont pas des onglets (Catalogue › anaprod) ; usageLignes ne leur donne une
 * ligne que s'ils sont ouverts.
 */
function usageRailFusionner(array $ancien, array $entrees, string $jour): array
{
    $depuis = date('Y-m-d', strtotime($jour . ' -' . USAGE_RAIL_GARDE . ' days'));
    $out = array_filter($ancien, static fn ($e): bool => is_array($e) && (string) ($e['vu'] ?? '') >= $depuis);
    foreach ($entrees as $id => $e) {
        if (!is_array($e)) { continue; }
        $out[(string) $id] = ['label' => (string) ($e['label'] ?? ''), 'groupe' => (string) ($e['groupe'] ?? ''),
            'ecrans' => array_values(array_map('strval', (array) ($e['ecrans'] ?? []))),
            'alias' => array_values(array_map('strval', (array) ($e['alias'] ?? []))), 'ordre' => (int) ($e['ordre'] ?? 0),
            'vu' => $jour];
    }
    return $out;
}

/** Les entrées déclarées dans les `$jours` derniers jours (`$jour` compris), triées par `ordre`. */
function usageRailActif(array $rail, string $jour, int $jours = 7): array
{
    $depuis = date('Y-m-d', strtotime($jour . ' -' . max(0, $jours - 1) . ' days'));
    $out = array_filter($rail, static fn ($e): bool => is_array($e) && (string) ($e['vu'] ?? '') >= $depuis);
    uasort($out, static fn (array $a, array $b): int => (int) ($a['ordre'] ?? 0) <=> (int) ($b['ordre'] ?? 0));
    return $out;
}

/** Les entrées reçues, mises en forme pour usageRailFusionner : clés nettoyées, libellés bornés, 200 au plus. */
function usageRailEntrees(array $recues): array
{
    $out = [];
    foreach (array_slice(array_values($recues), 0, USAGE_RAIL_MAX) as $e) {
        if (!is_array($e)) { continue; }
        $id = usageCle((string) ($e['id'] ?? ''));
        if ($id === '' || isset($out[$id])) { continue; }
        $ecrans = [];
        foreach (array_slice(is_array($e['ecrans'] ?? null) ? array_values($e['ecrans']) : [], 0, USAGE_ECRANS_MAX) as $x) {
            $k = is_scalar($x) ? usageCle((string) $x) : '';
            if ($k !== '' && !in_array($k, $ecrans, true)) { $ecrans[] = $k; }
        }
        // Les écrans alias (Catalogue › anaprod) : ceux de la liste qui ne sont pas des onglets ; parmi `ecrans` seulement.
        $alias = [];
        foreach (array_slice(is_array($e['alias'] ?? null) ? array_values($e['alias']) : [], 0, USAGE_ECRANS_MAX) as $x) {
            $k = is_scalar($x) ? usageCle((string) $x) : '';
            if ($k !== '' && in_array($k, $ecrans, true) && !in_array($k, $alias, true)) { $alias[] = $k; }
        }
        $label = mb_substr(trim((string) preg_replace('/\s+/u', ' ', is_scalar($e['label'] ?? null) ? (string) $e['label'] : '')), 0, USAGE_LIBELLE_MAX);
        $groupe = mb_substr(trim((string) preg_replace('/\s+/u', ' ', is_scalar($e['groupe'] ?? null) ? (string) $e['groupe'] : '')), 0, USAGE_LIBELLE_MAX);
        $out[$id] = ['label' => $label !== '' ? $label : $id, 'groupe' => $groupe, 'ecrans' => $ecrans ?: [$id], 'alias' => $alias,
            'ordre' => count($out)];
    }
    return $out;
}

/**
 * POST /ecrans/rail {portail, entrees: [{id, label, groupe, ecrans?, alias?}]} → {ok, n} — un portail déclare son rail.
 * Fusionné à `rail:<portail>` (ceo_app_setting), jamais substitué. Compté, jamais journalisé, comme les ouvertures.
 * 422 si le portail est inconnu ou les entrées absentes ; au jeton des portails, seuls le Marketing et le Recrutement
 * déclarent (403) ; un magasin, jamais.
 */
function wr_ecran_rail(): array
{
    $b = body();
    $portail = (string) ($b['portail'] ?? '');
    if (!in_array($portail, USAGE_PORTAILS, true)) { http_response_code(422); return ['error' => 'portail inconnu']; }
    if (!is_array($b['entrees'] ?? null)) { http_response_code(422); return ['error' => 'entrées attendues']; }
    // Les mêmes droits que pour compter : le préfixe du portail doit être admis dans ce mode.
    if (!usageCleAdmise($portail . '-', usageModeRequete())) { http_response_code(403); return ['error' => 'portail refusé']; }
    $entrees = usageRailEntrees($b['entrees']);
    $cle = 'rail:' . $portail;
    $ancien = setting($cle, []);
    $ancien = is_array($ancien) ? $ancien : [];
    $neuf = usageRailFusionner($ancien, $entrees, date('Y-m-d'));
    if ($neuf !== $ancien) { settingEcrire($cle, $neuf); }
    return ['ok' => true, 'n' => count($entrees)];
}
