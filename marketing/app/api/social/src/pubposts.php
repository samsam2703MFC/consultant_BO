<?php
declare(strict_types=1);

/**
 * La pub des posts de « Avec Trooper » (04/12/2026).
 *
 * Sam : « est-ce que je peux utiliser l'agent pour créer un post (comme un community manager, comme dans Trooper) … et il
 * propose 1 - 2 - 3 propositions au choix par rapport aux budgets », puis, devant la maquette (docs/maquettes/trooper-budget-pub/) :
 * « A, montants calculés par Trooper, plafond 100 €, en euros, qui reprend les posts + les tokens de Trooper », et « mettre le
 * plafond à 500 euros par mois (en vrai à 100 euros par mois) ».
 *
 * A : la pub démarre avec le post, sur le compte publicitaire du RÉSEAU, dans le budget du mois de la boutique que tient Troop
 * (consultant_BO, trooper/src/boutiques.php : 500 € montrés, 100 € réels, coefficient 5 ; le même budget paie les textes de
 * « Avec Trooper », comptés ici par socPpConso). La boutique ne voit que le montré : le réel ne sort jamais du serveur.
 *
 *   GET  /franchise/trooper/pub?jours=        les budgets que Trooper propose pour le post : 1 · sans pub, 2 · coup de pouce,
 *                                             3 · temps fort (montant montré, jours, rayon), la portée que Meta estime pour
 *                                             chacun, celui qu'il conseille, le budget du mois ; `ouvert` faux et `raison`
 *                                             quand la pub ne peut pas partir (espace ouvert sans l'ERP, Meta, compte, cours)
 *   POST /franchise/posts {…, pub: {n, montant, jours}}  le budget choisi est relu chez Troop (jamais pris de l'écran), engagé
 *                                             (Troop refuse au-delà de ce qui reste : 402) et gardé ici (mar_sa_pub_post).
 *                                             Un seul post (pas une série), Facebook coché, pas une story seule.
 *
 * Le cron (tâche `queue`, après la file de publication : socPubPostsSuivre) : le post publié sur la Page de la boutique, la pub
 * est créée chez Meta (socAdCreate : notoriété, couverture, CE post tel quel, compte du réseau, cercle autour de la boutique,
 * Facebook, budget total = le réel converti dans la devise du compte au cours du jour de la BCE, de maintenant à + jours, active)
 * et se suit dans « Publicités Meta » comme les autres. Post annulé, refusé, en échec, pas sur Facebook, ou pas parti deux jours
 * après son heure : le budget est rendu (Troop, pub_liberer). Pub refusée par Meta : rendue aussi, le motif gardé.
 *
 * Le dark post d'une boutique (10/12/2026, Sam : « post ou dark post » dans le tiroir du community manager du dashboard,
 * juste avant la validation ; maquette consultant_BO panel/docs/maquettes/posts-variations, « Code A as drawn ») : une
 * publicité seule, jamais sur le mur. Programmée par le franchisé depuis l'Assistant IA (src/agentboutique.php, session
 * `dark`), elle prend un des budgets de Troop comme la pub d'un post (relu, engagé, rendu de la même façon). Le post est
 * gardé `darkBoutique` : il suit les règles du réseau (quota, jours, heures, validation), n'entre jamais dans la file de
 * publication (socPostHook), et à son heure le cron crée la pub « Dark post » chez Meta (créa neuve : son visuel, son
 * texte, le webshop de la boutique ; compte du réseau, cercle autour de la boutique). Le post passe alors « Dark post ».
 */

const SOC_PP_RETARD = 2 * 86400;                 // un post engagé qui n'est pas parti deux jours après son heure : budget rendu
const SOC_PP_ESTIMATION_GARDE = 6 * 3600;        // l'estimation de Meta pour une boutique et un rayon
const SOC_PP_BCE = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
const SOC_PP_STATUTS = ['engagee' => 'prévue à la publication', 'lancee' => 'lancée', 'rendue' => 'rendue au budget', 'a_rendre' => 'rendue au budget'];

/** Le cours du jour de la BCE : la recette le remplace. */
final class SocPpBce
{
    /** @var null|callable(): ?string — le XML de la BCE */
    public static $transport = null;
}

/* --- le compte, la devise, le cours -------------------------------------------------------- */

/** Le compte publicitaire du réseau (act_…), '' s'il n'est pas renseigné. */
function socPpCompte(): string { return socActId((string) (socBrand()['ids']['ad_account_id'] ?? '')); }

/** La devise du compte du réseau (relue chez Meta au plus toutes les 12 h), '' si elle est inconnue. */
function socPpDevise(): string
{
    $act = socPpCompte();
    if ($act === '') { return ''; }
    $mem = socSetting('pub_post_devise');
    if (is_array($mem) && ($mem['act'] ?? '') === $act && ($mem['le'] ?? 0) > time() - 12 * 3600 && ($mem['devise'] ?? '') !== '') { return (string) $mem['devise']; }
    $d = '';
    if (Meta::configured()) {
        try { $d = strtoupper((string) (Meta::call('GET', $act, ['fields' => 'currency'])['currency'] ?? '')); } catch (MetaError $e) { /* plus bas : ce qu'on sait déjà */ }
    }
    if ($d === '') { $d = strtoupper((string) (socComptesConnus()[$act]['devise'] ?? '')); }
    if (preg_match('/^[A-Z]{3}$/', $d)) { socSettingPut('pub_post_devise', ['act' => $act, 'devise' => $d, 'le' => time()], false); return $d; }
    return '';
}

/**
 * Combien d'unités de `$devise` vaut un euro, au cours du jour de la BCE (relu au plus toutes les 20 h ; un essai raté
 * attend 30 min). Null : devise inconnue de la BCE, ou cours de plus de 7 jours (la BCE muette depuis) — la pub attend.
 */
function socPpTaux(string $devise): ?float
{
    $devise = strtoupper($devise);
    if ($devise === 'EUR') { return 1.0; }
    if (!preg_match('/^[A-Z]{3}$/', $devise)) { return null; }
    $mem = socSetting('taux_bce');
    $mem = is_array($mem) ? $mem : [];
    if (($mem['le'] ?? 0) < time() - 20 * 3600 && ($mem['essai'] ?? 0) < time() - 1800) {
        $xml = SocPpBce::$transport ? (SocPpBce::$transport)() : socPpBceLire();
        $taux = [];
        if (is_string($xml) && preg_match_all('/currency=[\'"]([A-Z]{3})[\'"]\s+rate=[\'"]([\d.]+)[\'"]/', $xml, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) { if ((float) $x[2] > 0) { $taux[$x[1]] = (float) $x[2]; } }
        }
        $mem = $taux ? ['le' => time(), 'jour' => preg_match('/time=[\'"](\d{4}-\d{2}-\d{2})/', (string) $xml, $j) ? $j[1] : date('Y-m-d'), 'taux' => $taux, 'essai' => time()]
            : array_replace($mem, ['essai' => time()]);
        socSettingPut('taux_bce', $mem, false);
    }
    if (($mem['le'] ?? 0) < time() - 7 * 86400) { return null; }
    $t = (float) ($mem['taux'][$devise] ?? 0);
    return $t > 0 ? $t : null;
}

/** Le XML du cours du jour de la BCE, ou null. */
function socPpBceLire(): ?string
{
    $ch = curl_init(SOC_PP_BCE);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_USERAGENT => 'LAtelierBy-Social/1.0']);
    $txt = curl_exec($ch);
    $ok = $txt !== false && (int) curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
    curl_close($ch);
    return $ok ? (string) $txt : null;
}

/* --- Troop ----------------------------------------------------------------------------------- */

/** Une demande à l'entrée des boutiques de Troop, pour la boutique. */
function socPpTroop(string $op, string $shop, array $plus = [], int $delai = 20): array
{
    return TroopCm::exiger(TroopCm::appeler(['op' => $op] + $plus + sfCmQui($shop, false), $delai));
}

/** La référence d'une pub chez Troop. */
function socPpRef(string $postId): string { return 'pub.' . $postId; }

/** Le budget du mois de Trooper est-il épuisé pour la boutique ? Null : Troop ne l'a pas dit (on n'empêche rien). */
function socPpEpuise(string $shop): ?bool
{
    try { $d = socPpTroop('budget', $shop, [], 5); } catch (Throwable $e) { return null; }
    return isset($d['budget']['epuise']) ? (bool) $d['budget']['epuise'] : null;
}

/**
 * Ce que vient de coûter un appel à l'IA pour « Avec Trooper » (SocIa::$derniere), compté par Troop dans le budget du mois
 * de la boutique. Sans réponse de Troop, rien n'est empêché : la ligne manque, c'est tout (noté au journal d'erreurs).
 */
function socPpConso(string $shop, string $libelle): void
{
    $d = SocIa::$derniere;
    if (!is_array($d) || !$d['usage']) { return; }
    SocIa::$derniere = null;
    try {
        socPpTroop('conso', $shop, ['ref' => 'ia.' . date('ymdHis') . '.' . bin2hex(random_bytes(3)), 'modele' => $d['modele'], 'usage' => $d['usage'], 'libelle' => $libelle], 5);
    } catch (Throwable $e) {
        error_log('social trooper conso ' . $shop . ' : ' . $e->getMessage());
    }
}

/* --- les budgets proposés ------------------------------------------------------------------ */

/** Pourquoi la pub ne peut pas partir, ou null. */
function socPpFerme(array $session): ?string
{
    if (($session['via'] ?? '') === 'libre') {
        return 'La pub dépense le budget du réseau : ouvrez votre espace par l’ERP (ou le dashboard de votre boutique) pour la lancer.';
    }
    if (!Meta::configured()) { return 'Meta n’est pas connecté par le réseau : la pub ne peut pas partir.'; }
    if (socPpCompte() === '') { return 'Le compte publicitaire du réseau n’est pas renseigné : la pub ne peut pas partir.'; }
    $dev = socPpDevise();
    if ($dev === '') { return 'La devise du compte publicitaire du réseau est inconnue : la pub ne peut pas partir.'; }
    if (socPpTaux($dev) === null) { return 'Le cours EUR → ' . $dev . ' de la Banque centrale européenne n’a pas pu être lu : la pub ne peut pas partir pour l’instant.'; }
    return null;
}

/** Le ciblage de la pub d'un post (et de son estimation) : le cercle autour de la boutique, 18-65 ans, Facebook. */
function socPpSpecBase(string $shop, int $rayon): array
{
    return ['account' => 'reseau', 'objective' => 'OUTCOME_AWARENESS', 'goal' => 'REACH', 'special' => [], 'budgetLevel' => 'adset',
        'bid' => 'LOWEST_COST_WITHOUT_CAP', 'budgetType' => 'lifetime', 'shops' => [$shop], 'radius' => [$shop => $rayon],
        'ageMin' => 18, 'ageMax' => 65, 'gender' => 'all', 'interests' => [], 'platforms' => ['facebook'], 'advantage' => false,
        'crea' => 'existing', 'lang' => 'sans', 'variants' => [], 'pixel' => false, 'urlTags' => ''];
}

/**
 * Combien de personnes Meta pense toucher avec ce budget : la courbe de `delivery_estimate` (compte du réseau, cercle de la
 * boutique, objectif couverture), lue au montant par jour dans la devise du compte, sur les jours de la pub, sans dépasser
 * l'audience. Null : Meta ne le dit pas. La courbe est gardée 6 h par boutique et par rayon.
 */
function socPpPortee(array $s, float $reel, int $jours, int $rayon): ?int
{
    $geo = socGeo($s);
    $taux = socPpTaux(socPpDevise());
    if ($geo === null || $jours < 1 || $taux === null) { return null; }
    $mem = socSetting('pub_post_estimations');
    $mem = is_array($mem) ? $mem : [];
    $k = $s['id'] . ':' . $rayon;
    $e = $mem[$k] ?? null;
    if (!is_array($e) || ($e['le'] ?? 0) < time() - SOC_PP_ESTIMATION_GARDE) {
        try {
            $r = Meta::call('GET', socPpCompte() . '/delivery_estimate', ['optimization_goal' => 'REACH',
                'targeting_spec' => socCiblage(socPpSpecBase((string) $s['id'], $rayon), (string) $s['id'], $geo, [])]);
            $d = (array) (($r['data'] ?? [])[0] ?? []);
            $e = ['le' => time(), 'courbe' => array_values(array_filter((array) ($d['daily_outcomes_curve'] ?? []), 'is_array')),
                'audience' => (int) ($d['estimate_mau_upper_bound'] ?? 0)];
        } catch (MetaError $x) {
            $e = ['le' => time() - SOC_PP_ESTIMATION_GARDE + 900, 'courbe' => [], 'audience' => 0];   // réessayé dans 15 min
        }
        $mem[$k] = $e;
        socSettingPut('pub_post_estimations', $mem, false);
    }
    [$parJour] = socPubCourbe((array) $e['courbe'], $reel * $taux / $jours * 100);
    if ($parJour <= 0) { return null; }
    $n = $parJour * $jours;
    return (int) ($e['audience'] > 0 ? min($n, $e['audience']) : $n);
}

/** Les jours qu'une pub peut durer : ceux que l'écran demande (1 à 14), bornés par la fin d'une promotion du post. */
function socPpJoursMax(mixed $voulu, ?string $date = null, ?string $fin = null): int
{
    $j = max(1, min(14, (int) ($voulu ?: 7)));
    if ($date && $fin && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
        $j = max(1, min($j, (int) round((strtotime($fin) - strtotime($date)) / 86400) + 1));
    }
    return $j;
}

/** GET /franchise/trooper/pub : les budgets que Trooper propose pour un post, sans le réel. */
function socPpOptions(string $shop, array $session, mixed $jours): array
{
    $s = socShop($shop) ?? throw new HttpError(404, 'boutique inconnue');
    $d = socPpTroop('pub_budgets', $shop, ['jours_max' => socPpJoursMax($jours)]);
    $ferme = socPpFerme($session);
    $options = [];
    foreach ((array) ($d['options'] ?? []) as $o) {
        $n = (int) ($o['n'] ?? 0);
        if ($n < 1) { continue; }
        $options[] = ['n' => $n, 'nom' => (string) ($o['nom'] ?? ''), 'montant' => round((float) ($o['montre'] ?? 0), 2), 'jours' => (int) ($o['jours'] ?? 0),
            'rayon' => (int) ($o['rayon'] ?? 0), 'parJour' => round((float) ($o['par_jour'] ?? 0), 2),
            'portee' => $n > 1 && $ferme === null ? socPpPortee($s, (float) ($o['reel'] ?? 0), (int) ($o['jours'] ?? 0), (int) ($o['rayon'] ?? 0)) : null];
    }
    $b = (array) ($d['budget'] ?? []);
    // 12/12/2026 : en euros payés à Meta, montant par jour × durée, à part du budget IA (maquette consultant_BO
    // panel/docs/maquettes/pub-euros-meta). La grille dit à l'écran les montants, les durées et la pub du mois de la boutique.
    $g = is_array($d['grille'] ?? null) ? $d['grille'] : null;
    $mois = (array) ($g['mois'] ?? []);
    $grille = $g === null ? null : ['montants' => array_map('floatval', (array) ($g['montants'] ?? [])), 'durees' => array_map('intval', (array) ($g['durees'] ?? [])),
        'joursMax' => (int) ($g['jours_max'] ?? 7), 'jourMax' => round((float) ($g['jour_max'] ?? 0), 2), 'rayon' => (int) ($g['rayon'] ?? 0),
        'conseil' => ['parJour' => round((float) ($g['conseil']['par_jour'] ?? 0), 2), 'jours' => (int) ($g['conseil']['jours'] ?? 0)],
        'mois' => ['mois' => (string) ($mois['mois'] ?? date('Y-m')), 'plafond' => round((float) ($mois['plafond'] ?? 0), 2), 'engage' => round((float) ($mois['engage'] ?? 0), 2),
            'reste' => round((float) ($mois['reste'] ?? 0), 2), 'posts' => (int) ($mois['posts'] ?? 0)]];
    return ['options' => $options, 'conseil' => $ferme === null ? (int) ($d['conseil'] ?? 1) : 1, 'ouvert' => $ferme === null, 'raison' => $ferme, 'grille' => $grille,
        'budget' => ['mois' => (string) ($b['mois'] ?? date('Y-m')), 'montant' => round((float) ($b['budget'] ?? 0), 2), 'depense' => round((float) ($b['depense'] ?? 0), 2),
            'pct' => (int) ($b['pct'] ?? 0), 'epuise' => !empty($b['epuise'])]];
}

/* --- à la programmation -------------------------------------------------------------------- */

/**
 * Le budget pub demandé avec un post (`pub: {n, montant, jours}`), vérifié, relu chez Troop. Rend l'option de Troop (son réel
 * compris), ou null : sans pub. Les refus : 403 (espace sans l'ERP…), 422 (pas avec Trooper, une série, sans Facebook, une
 * story seule), 409 (le budget a changé depuis l'écran : il le relit).
 */
function socPpChoix(string $shop, array $b, array $session, bool $troop, int $nDates, bool $fb, string $format, string $date, ?string $fin, bool $dark = false): ?array
{
    $pub = is_array($b['pub'] ?? null) ? $b['pub'] : [];
    $n = (int) ($pub['n'] ?? 1);
    if ($n <= 1) {
        if ($dark) { throw new HttpError(422, 'Un dark post est une publicité : choisissez son budget.'); }
        return null;
    }
    if (!$troop && !$dark) { throw new HttpError(422, 'Une pub se choisit avec Trooper.'); }
    if ($nDates > 1) { throw new HttpError(422, 'Une pub accompagne un seul post : programmez la série sans pub.'); }
    if (!$fb) { throw new HttpError(422, $dark ? 'Un dark post est une publicité Facebook : cochez Facebook.' : 'La pub sponsorise le post Facebook de votre Page : cochez Facebook.'); }
    if ($format === 'story') { throw new HttpError(422, 'Une story seule ne se sponsorise pas : choisissez un post.'); }
    if (($ferme = socPpFerme($session)) !== null) { throw new HttpError(403, $ferme); }
    $d = socPpTroop('pub_budgets', $shop, ['jours_max' => socPpJoursMax($pub['jours'] ?? null, $date, $fin)]);
    foreach ((array) ($d['options'] ?? []) as $o) {
        if ((int) ($o['n'] ?? 0) !== $n) { continue; }
        if (isset($pub['montant']) && abs((float) $pub['montant'] - (float) $o['montre']) > 0.005) {
            throw new HttpError(409, 'Le budget « ' . $o['nom'] . ' » est maintenant de ' . socPpEuros((float) $o['montre']) . ' : choisissez de nouveau.');
        }
        return ['n' => $n, 'nom' => (string) $o['nom'], 'montre' => (float) $o['montre'], 'reel' => (float) $o['reel'], 'jours' => (int) $o['jours'], 'rayon' => (int) $o['rayon']];
    }
    throw new HttpError(409, 'Ce budget n’est plus proposé (le budget du mois a changé) : choisissez de nouveau.');
}

/** Un montant montré, à la belge : « 15 € », « 12,50 € ». */
function socPpEuros(float $v): string
{
    return (abs($v - round($v)) < 0.005 ? number_format($v, 0, ',', '.') : number_format($v, 2, ',', '.')) . ' €';
}

/** Engage la pub chez Troop (avant d'enregistrer le post) et la garde ici. */
function socPpEngager(string $shop, string $postId, string $titre, array $pub, array $session): void
{
    socPpTroop('pub_engager', $shop, ['ref' => socPpRef($postId), 'montre' => $pub['montre'], 'n' => $pub['n'],
        'libelle' => mb_substr('« ' . $titre . ' » · ' . $pub['nom'] . ', ' . $pub['jours'] . ' j', 0, 200)]);
    $now = date('Y-m-d H:i:s');
    Db::exec('INSERT INTO mar_sa_pub_post (post_id, shop_id, option_n, nom, montre, reel, jours, rayon, statut, par, cree_le, maj_le) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$postId, $shop, $pub['n'], $pub['nom'], $pub['montre'], $pub['reel'], $pub['jours'], $pub['rayon'], 'engagee', mb_substr((string) ($session['name'] ?? ''), 0, 120), $now, $now]);
}

/** La pub d'un post, telle que la boutique la voit (sans le réel). */
function socPpVue(string $postId): ?array
{
    if (!Db::hasTable('mar_sa_pub_post')) { return null; }
    $l = Db::row('SELECT * FROM mar_sa_pub_post WHERE post_id = ?', [$postId]);
    if ($l === null) { return null; }
    return ['nom' => (string) $l['nom'], 'montant' => (float) $l['montre'], 'jours' => (int) $l['jours'], 'rayon' => (int) $l['rayon'],
        'statut' => (string) $l['statut'] === 'a_rendre' ? 'rendue' : (string) $l['statut'], 'libelle' => SOC_PP_STATUTS[(string) $l['statut']] ?? '',
        'motif' => (string) $l['statut'] === 'lancee' ? null : ($l['erreur'] !== null ? (string) $l['erreur'] : null)];
}

/** Le post est retiré par la boutique : sa pub, si elle attendait, est rendue. */
function socPpPostRetire(string $postId, string $motif): void
{
    if (!Db::hasTable('mar_sa_pub_post')) { return; }
    $l = Db::row("SELECT * FROM mar_sa_pub_post WHERE post_id = ? AND statut = 'engagee'", [$postId]);
    if ($l !== null) { socPpRendre($l, $motif); }
}

/** Rend le budget d'une pub (Troop) ; Troop injoignable, elle reste « à rendre » et le cron réessaie. */
function socPpRendre(array $l, string $motif): bool
{
    $ok = true;
    try { socPpTroop('pub_liberer', (string) $l['shop_id'], ['ref' => socPpRef((string) $l['post_id'])], 10); }
    catch (Throwable $e) { $ok = false; error_log('social trooper pub_liberer ' . $l['post_id'] . ' : ' . $e->getMessage()); }
    Db::exec('UPDATE mar_sa_pub_post SET statut = ?, erreur = ?, maj_le = ? WHERE id = ?', [$ok ? 'rendue' : 'a_rendre', mb_substr($motif, 0, 500), date('Y-m-d H:i:s'), (int) $l['id']]);
    if ($ok) {
        socLog('Trooper', 'Pub rendue', (socShop((string) $l['shop_id'])['name'] ?? $l['shop_id']) . ' · ' . $l['nom'] . ' ' . socPpEuros((float) $l['montre']) . ' : ' . $motif);
    }
    return $ok;
}

/* --- à la publication (cron) --------------------------------------------------------------- */

/**
 * Le suivi des pubs engagées, après la file de publication : lancées chez Meta quand leur post est publié, rendues quand il
 * ne partira pas. Rend {lancees, rendues}.
 */
function socPubPostsSuivre(): array
{
    $out = ['lancees' => 0, 'rendues' => 0];
    if (!Db::hasTable('mar_sa_pub_post')) { return $out; }
    foreach (Db::rows("SELECT * FROM mar_sa_pub_post WHERE statut IN ('engagee', 'a_rendre') ORDER BY id LIMIT 20") as $l) {
        try {
            if ($l['statut'] === 'a_rendre') { if (socPpRendre($l, (string) $l['erreur'])) { $out['rendues']++; } continue; }
            $p = socItem('posts', (string) $l['post_id']);
            $st = (string) ($p['status'] ?? '');
            $sonHeure = $p !== null ? strtotime($p['date'] . ' ' . $p['time']) : false;
            $motif = match (true) {
                $p === null => 'Post retiré du calendrier : la pub n’est pas partie.',
                !empty($p['refus']) => 'Post refusé par le réseau : la pub n’est pas partie.',
                // Un dark post de la boutique : sa pub part à son heure, programmé (validé s'il fallait), jamais publié sur le mur.
                !empty($p['darkBoutique']) && $st === 'Programmé' && $sonHeure !== false && $sonHeure <= time() && $sonHeure >= time() - SOC_PP_RETARD => null,
                !empty($p['darkBoutique']) && $st === 'Programmé' && $sonHeure !== false && $sonHeure > time() => '',
                $st === 'Publié' => null,
                $st === 'Échec' => 'Le post n’a pas pu être publié : la pub n’est pas partie.',
                !in_array($st, ['À valider', 'Programmé'], true) => 'Post repassé en « ' . $st . ' » : la pub n’est pas partie.',
                strtotime($p['date'] . ' ' . $p['time']) < time() - SOC_PP_RETARD => 'Le post n’est pas parti deux jours après son heure : la pub non plus.',
                default => '',
            };
            if ($motif === '') { continue; }
            if ($motif !== null) { if (socPpRendre($l, $motif)) { $out['rendues']++; } continue; }
            $r = socPpLancer($l, $p);
            if ($r === 'lancee') { $out['lancees']++; } elseif ($r === 'rendue') { $out['rendues']++; }
        } catch (Throwable $e) {
            Db::exec('UPDATE mar_sa_pub_post SET erreur = ?, maj_le = ? WHERE id = ?', [mb_substr($e->getMessage(), 0, 500), date('Y-m-d H:i:s'), (int) $l['id']]);
        }
    }
    return $out;
}

/** Crée chez Meta la pub d'un post publié. Rend 'lancee', 'rendue', ou 'attente' (cours ou devise pas encore lus). */
function socPpLancer(array $l, array $p): string
{
    $sid = (string) $l['shop_id'];
    $s = socShop($sid);
    $publie = strtotime((string) ($p['publishedAt'] ?? '')) ?: time();
    $dark = !empty($p['darkBoutique']);
    if ($s === null) { socPpRendre($l, 'Boutique inconnue : la pub n’est pas partie.'); return 'rendue'; }
    if (!$dark && (socPostMetaIds((string) $p['id'])[$sid] ?? '') === '') { socPpRendre($l, 'Le post n’est pas sur la Page Facebook de la boutique : la pub n’est pas partie.'); return 'rendue'; }
    if (!Meta::configured() || socPpCompte() === '') { socPpRendre($l, 'Meta ou le compte publicitaire du réseau n’est plus renseigné : la pub n’est pas partie.'); return 'rendue'; }
    $devise = socPpDevise();
    $taux = $devise !== '' ? socPpTaux($devise) : null;
    if ($taux === null) {
        if ($publie < time() - 86400) { socPpRendre($l, 'Le cours de la devise du compte n’a pas pu être lu depuis la publication : la pub n’est pas partie.'); return 'rendue'; }
        Db::exec('UPDATE mar_sa_pub_post SET erreur = ?, maj_le = ? WHERE id = ?', ['En attente du cours EUR → ' . ($devise ?: '?') . ' de la BCE.', date('Y-m-d H:i:s'), (int) $l['id']]);
        return 'attente';
    }
    $montant = round((float) $l['reel'] * $taux, 2);
    $debut = time(); $fin = $debut + (int) $l['jours'] * 86400;
    $titre = mb_substr((string) ($p['title'] ?? ''), 0, 80);
    $nom = 'Trooper · ' . $s['name'] . ' · ' . $titre;
    $w = socPpSpecBase($sid, (int) $l['rayon']) + ['name' => $nom, 'adName' => $nom, 'campaign' => '', 'status' => 'ACTIVE', 'adStatus' => 'ACTIVE',
        'amount' => $montant, 'start' => date('Y-m-d', $debut), 'startTime' => date('H:i', $debut), 'end' => date('Y-m-d', $fin), 'endTime' => date('H:i', $fin),
        'post' => (string) $p['id'], 'dsaB' => (string) (socSetting('meta_dsa')['beneficiary'] ?? ''), 'dsaP' => (string) (socSetting('meta_dsa')['payor'] ?? ''),
        'trooper' => ['option' => (int) $l['option_n'], 'nom' => (string) $l['nom'], 'montre' => (float) $l['montre']]];
    if ($dark) {
        // Le dark post : une créa neuve (son visuel, son texte, le bouton vers le webshop de la boutique), pas un post de la Page.
        $nom = 'Dark post · ' . $s['name'] . ' · ' . $titre;
        $w = array_replace($w, ['name' => $nom, 'adName' => $nom, 'crea' => 'new', 'message' => (string) ($p['text'] ?? ''), 'messageNl' => (string) ($p['textNl'] ?? ''),
            'headline' => $titre, 'cta' => 'SHOP_NOW', 'lienMode' => 'webshop', 'post' => (string) $p['id']]);
    }
    $id = 'a' . preg_replace('/\W/', '', ($dark ? 'dk' : 'tr') . $p['id']);
    $ad = ['id' => $id, 'name' => $nom, 'campaign' => null, 'objective' => $dark ? 'Notoriété · dark post de la boutique' : 'Notoriété · Trooper', 'metaObjective' => 'OUTCOME_AWARENESS', 'shops' => [$sid],
        'scope' => 'reseau', 'budgetType' => 'total', 'budget' => $montant, 'cap' => null, 'spent' => 0, 'start' => $w['start'], 'end' => $w['end'],
        'status' => 'En revue', 'radius' => (int) $l['rayon'], 'post' => (string) $p['id'], 'leadForm' => null, 'dark' => $dark, 'variants' => 1, 'devise' => $devise,
        'origin' => $dark ? 'dark_boutique' : 'trooper', 'spec' => $w];
    $sortie = socStateSave(['changes' => ['ads' => ['upsert' => [$ad]]]]);
    $a = socItem('ads', $id);
    if ($sortie['errors'] || $a === null || ($a['status'] ?? '') === 'Refusée') {
        $motif = (string) ($a['reason'] ?? implode(' · ', array_column($sortie['errors'], 'error')));
        socPpRendre($l, 'Meta a refusé la pub' . ($motif !== '' ? ' — ' . $motif : '') . '.');
        return 'rendue';
    }
    Db::exec("UPDATE mar_sa_pub_post SET statut = 'lancee', ad_id = ?, devise = ?, taux = ?, montant_compte = ?, erreur = ?, maj_le = ? WHERE id = ?",
        [$id, $devise, $taux, $montant, $a['reason'] ?? null, date('Y-m-d H:i:s'), (int) $l['id']]);
    if ($dark) {
        // Le post est devenu sa pub : « Dark post » dans le calendrier (écrit sans le crochet : il n'a rien à publier).
        socItemPut('posts', array_replace($p, ['status' => 'Dark post', 'darkLance' => date('Y-m-d H:i:s')]));
    }
    socLog('Trooper', $dark ? 'Dark post lancé' : 'Pub lancée', $s['name'] . ' · « ' . $titre . ' » · ' . $l['nom'] . ' ' . socPpEuros((float) $l['montre'])
        . ' montrés, ' . number_format($montant, 2, ',', '.') . ' ' . $devise . ' sur le compte du réseau, ' . (int) $l['jours'] . ' j, ' . (int) $l['rayon'] . ' km');
    return 'lancee';
}
