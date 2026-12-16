<?php
declare(strict_types=1);

/**
 * Le plafond de remise des offres et l'accord du siège (12/12/2026, repris de l'agent Commercial de Trooper ; spec
 * docs/superpowers/specs/2026-12-12-commercial-repris-trooper-design.md, « Le plafond et l'accord »).
 *
 * Un plafond pour tout le réseau (réglage `offres_plafond_remise`, en pour cent, 15 par défaut, de 0 à 100). Une offre EN
 * COURS dont la plus forte remise d'une ligne dépasse le plafond ne part pas au client sans l'accord du siège : Troop ne
 * prépare pas son envoi (oaPlanifier), ses relances prévues attendent sans être annulées (oaEnvoyerDus), « Envoyer »
 * répond 409 sur l'envoi et les relances (oaEcrire ; la réponse préparée au client et l'appel restent libres), son PDF
 * répond 409 avec la raison. L'accord
 * est « accordé » pour un pourcentage : il couvre l'offre tant que sa remise n'est pas plus forte. Une offre convertie
 * ou archivée n'attend jamais.
 *
 * La demande part toute seule à la création, à la modification et à la remise en cours d'une offre qui dépasse
 * (oplApresEcriture, appelée par wr_offres_client), et à la main. Une seule demande en attente par offre : une nouvelle
 * modification met à jour celle qui attend (le siège décide sur le pourcentage qu'il a lu) ; une offre revenue dans le
 * plafond, archivée, convertie ou supprimée retire celle qui attend, que ce soit fait au tableau de bord ou dans TF Buddy
 * (la liste relue, oplPurger ; la décision, oplPlusLieu). Après un refus, seule une autre remise redemande toute seule.
 * Rien n'est écrit dans TF Buddy.
 *
 *   GET  /dashboard/offres-accord?shop=                 {shop, plafond, accords: {offreId: {etat, pct, motif, demande, decide}}}
 *                                                       (la dernière demande de chaque offre du magasin)
 *   POST /dashboard/offres-accord {shop, id}            demander l'accord à la main : 404 si l'offre n'est pas de ce magasin
 *                                                       (ocMienne), 422 si elle n'est pas en cours ou reste dans le
 *                                                       plafond, 409 si une demande attend ou qu'un accord la couvre déjà
 *   GET  /commercial/accords                            (siège) {plafond, attente: [... au-dessus du plafond], decides: [... 30 jours]}
 *   POST /commercial/accords/{id} {decision, motif, pct} (siège) accorde | refuse (motif exigé) pour le pourcentage lu
 *                                                       (pct exigé) ; 409 si déjà décidée, si la remise a changé, ou si
 *                                                       l'offre relue n'en a plus besoin (la demande est alors retirée)
 *   GET|PUT /commercial/accords/plafond {plafond}       (siège) le plafond, de 0 à 100
 *
 * Une panne de lecture des accords ne bloque jamais le travail d'un magasin : la liste des offres revient sans l'état
 * (erreurs: ['accords']), le PDF et l'envoi passent ; c'est écrit au journal d'erreurs.
 * Tests : php panel/bin/tests_offres_plafond.php
 */

const OPL_REGLAGE = 'offres_plafond_remise';

/**
 * Le PDF d'une offre bloquée ne part pas par e-mail (bmEnvoyer) : levée avec la raison (oplRefus). La boîte la rend en
 * 409 (bmEnvoyerRoute) ; l'agent remet le pas à son état d'avant, ni annulé ni en échec (oaEnvoyerPas).
 */
final class OplOffreBloquee extends RuntimeException {}
const OPL_DEFAUT = 15.0;
/** L'écart en dessous duquel deux pourcentages (arrondis à deux décimales) sont égaux. */
const OPL_MARGE = 0.005;
/** Les jours de décisions que le siège revoit sous les demandes en attente. */
const OPL_JOURS_DECIDES = 30;

function oplTables(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS panel_offre_accord (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, shop_id VARCHAR(16) NOT NULL,'
        . ' offre_id INT UNSIGNED NOT NULL, offre_nom VARCHAR(255) NOT NULL DEFAULT \'\', client_nom VARCHAR(255) NOT NULL DEFAULT \'\','
        . ' total DECIMAL(10,2) NOT NULL DEFAULT 0, pct DECIMAL(6,2) NOT NULL DEFAULT 0, etat VARCHAR(8) NOT NULL DEFAULT \'attente\', motif VARCHAR(500) NULL,'
        . ' demande_le DATETIME NOT NULL, decide_le DATETIME NULL, decide_par VARCHAR(120) NULL,'
        . ' KEY k_offre (shop_id, offre_id, id), KEY k_etat (etat, demande_le)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/** Une panne des accords, au journal d'erreurs (jamais de jeton : le message de la base seulement). */
function oplJournal(string $quoi, Throwable $e): void
{
    error_log('[offres plafond] ' . $quoi . ' : ' . $e->getMessage());
}

/* --- les règles ---------------------------------------------------------------------------------------------------- */

/** Le plafond du réseau, en pour cent : le réglage, 15 par défaut, borné de 0 à 100. */
function oplPlafond(): float
{
    $v = setting(OPL_REGLAGE, null);
    if (!is_numeric($v)) { return OPL_DEFAUT; }
    return round(min(100.0, max(0.0, (float) $v)), 2);
}

/**
 * La remise d'une ligne (ocNormaliser) en pour cent : son montant sur quantité × prix, ce qui couvre « % » et « € /
 * pièce ». Une remise en pour cent dont la valeur est connue garde cette valeur : la remise d'une pièce est arrondie au
 * centime (ocRemiseLigne), 15 % d'un prix à 6,90 € feraient 15,07 % et dépasseraient un plafond de 15. Null si quantité ×
 * prix est nul (la ligne ne compte pas).
 */
function oplRemisePct(array $ligne): ?float
{
    $base = (float) ($ligne['qte'] ?? 0) * (float) ($ligne['pu'] ?? 0);
    if ($base <= 0) { return null; }
    $valeur = $ligne['remiseValeur'] ?? null;
    if (($ligne['remiseType'] ?? null) === 1 && is_numeric($valeur)) { return round(min(100.0, max(0.0, (float) $valeur)), 2); }
    return round(min(100.0, max(0.0, (float) ($ligne['remiseMontant'] ?? 0)) / $base * 100), 2);
}

/** La plus forte remise d'une offre, en pour cent ; 0 sans ligne. */
function oplMaxRemise(array $offre): float
{
    $max = 0.0;
    foreach ((array) ($offre['lignes'] ?? []) as $l) {
        $p = is_array($l) ? oplRemisePct($l) : null;
        if ($p !== null && $p > $max) { $max = $p; }
    }
    return $max;
}

/** Une demande d'accord telle que le magasin la lit. */
function oplAccordVue(array $r): array
{
    return ['etat' => (string) $r['etat'], 'pct' => round((float) $r['pct'], 2), 'motif' => isset($r['motif']) && $r['motif'] !== '' ? (string) $r['motif'] : null,
        'demande' => isset($r['demande_le']) ? (string) $r['demande_le'] : null, 'decide' => isset($r['decide_le']) && $r['decide_le'] !== null ? (string) $r['decide_le'] : null];
}

/** L'accord (une ligne de panel_offre_accord) couvre-t-il cette remise ? */
function oplCouvre(?array $accord, float $pct): bool
{
    return $accord !== null && ($accord['etat'] ?? '') === 'accorde' && (float) $accord['pct'] >= $pct - OPL_MARGE;
}

/**
 * L'état d'une offre face au plafond et à sa dernière demande d'accord ($accord : la ligne de panel_offre_accord, ou
 * null). `etat` : dans_plafond | a_demander | attente | accorde | refuse. Une offre qui n'est pas en cours est dans le
 * plafond, jamais bloquée. Un accord pour moins que la remise actuelle ne la couvre plus : à demander.
 */
function oplEtat(array $offre, float $plafond, ?array $accord): array
{
    $pct = oplMaxRemise($offre);
    $vue = $accord !== null ? oplAccordVue($accord) : null;
    $r = static fn (string $etat, bool $bloquee): array => ['bloquee' => $bloquee, 'etat' => $etat, 'pct' => $pct, 'accord' => $vue];
    if (($offre['etat'] ?? '') !== 'cours' || $pct <= $plafond + OPL_MARGE) { return $r('dans_plafond', false); }
    if ($accord === null) { return $r('a_demander', true); }
    return match ((string) $accord['etat']) {
        'attente' => $r('attente', true),
        'refuse' => $r('refuse', true),
        default => oplCouvre($accord, $pct) ? $r('accorde', false) : $r('a_demander', true),
    };
}

/** Un pourcentage lisible : « 25 % », « 12,5 % » (U+00A0 avant %). */
function oplPctTexte(float $p): string
{
    $s = number_format(round($p, 2), 2, ',', '');
    return rtrim(rtrim($s, '0'), ',') . "\u{A0}%";
}

/**
 * Ce qu'on dit au magasin d'une offre bloquée (le PDF, « Envoyer ») : le refus, l'attente, ou la demande à faire (aucune
 * demande, par exemple une offre créée au-dessus du plafond dans TF Buddy, ou un accord pour moins). Le même texte que
 * raisonAccord (dashboard/offres.js).
 */
function oplRefus(array $etat, float $plafond): string
{
    $chiffres = '(remise de ' . oplPctTexte((float) $etat['pct']) . ', plafond ' . oplPctTexte($plafond) . ')';
    return match ($etat['etat']) {
        'refuse' => 'L’accord du siège a été refusé ' . $chiffres . "\u{A0}: baissez la remise ou demandez de nouveau.",
        'a_demander' => 'La remise dépasse le plafond ' . $chiffres . "\u{A0}: demandez l’accord du siège.",
        default => 'L’offre attend l’accord du siège ' . $chiffres . '.',
    };
}

/* --- la base ------------------------------------------------------------------------------------------------------- */

/** La dernière demande d'accord d'une offre du magasin, ou null. */
function oplDernierAccord(int $shop, int $offre): ?array
{
    oplTables();
    return Db::row('SELECT * FROM panel_offre_accord WHERE shop_id = ? AND offre_id = ? ORDER BY id DESC LIMIT 1', [(string) $shop, $offre]);
}

/** La dernière demande de chaque offre du magasin, en une lecture : [offreId => ligne]. */
function oplDerniersAccords(int $shop): array
{
    oplTables();
    $out = [];
    foreach (Db::rows('SELECT * FROM panel_offre_accord WHERE shop_id = ? ORDER BY id', [(string) $shop]) as $r) { $out[(int) $r['offre_id']] = $r; }
    return $out;
}

/** Retire la demande qui attend encore (offre revenue dans le plafond, archivée, convertie, supprimée). */
function oplRetirerAttente(int $shop, int $offre): int
{
    oplTables();
    return Db::exec('DELETE FROM panel_offre_accord WHERE shop_id = ? AND offre_id = ? AND etat = ?', [(string) $shop, $offre, 'attente']);
}

/** Le nom du client d'une offre, pour le siège. */
function oplClientNom(array $offre): string
{
    return mb_substr((string) ($offre['client']['nom'] ?? ''), 0, 255);
}

/** Une demande en attente, une seule par offre (la base le vérifie au moment d'écrire). Rend vrai si elle est posée. */
function oplInserer(int $shop, array $offre, float $pct): bool
{
    oplTables();
    $id = (int) $offre['id'];
    return Db::exec('INSERT INTO panel_offre_accord (shop_id, offre_id, offre_nom, client_nom, total, pct, etat, demande_le) SELECT ?, ?, ?, ?, ?, ?, ?, ? FROM DUAL'
        . ' WHERE NOT EXISTS (SELECT 1 FROM panel_offre_accord WHERE shop_id = ? AND offre_id = ? AND etat = ?)',
        [(string) $shop, $id, mb_substr((string) ($offre['nom'] ?? ''), 0, 255), oplClientNom($offre), round((float) ($offre['total'] ?? 0), 2), $pct, 'attente',
            date('Y-m-d H:i:s'), (string) $shop, $id, 'attente']) > 0;
}

/**
 * Demande l'accord si l'offre en a besoin : rien si elle n'est pas en cours, si elle est dans le plafond (la demande qui
 * attendait est alors retirée), si un accord la couvre ; une demande qui attend déjà prend le pourcentage, le total et les
 * noms d'aujourd'hui (le siège décide sur le pourcentage qu'il a lu : wr_opl_decider). Après un refus, seule une remise
 * différente de celle refusée redemande toute seule : changer la date ou le nom ne repose pas la même question ; le
 * franchisé peut toujours redemander à la main (wr_offres_accord). Rend la demande posée (vue du magasin), ou null.
 */
function oplDemanderSiBesoin(int $shop, array $offre): ?array
{
    $id = (int) ($offre['id'] ?? 0);
    if ($id <= 0 || ($offre['etat'] ?? '') !== 'cours') { return null; }
    $pct = oplMaxRemise($offre);
    $d = oplDernierAccord($shop, $id);
    if ($pct <= oplPlafond() + OPL_MARGE) {
        if (($d['etat'] ?? '') === 'attente') { oplRetirerAttente($shop, $id); }
        return null;
    }
    if (($d['etat'] ?? '') === 'attente') {
        Db::exec('UPDATE panel_offre_accord SET offre_nom = ?, client_nom = ?, total = ?, pct = ? WHERE id = ? AND etat = ?',
            [mb_substr((string) ($offre['nom'] ?? ''), 0, 255), oplClientNom($offre), round((float) ($offre['total'] ?? 0), 2), $pct, (int) $d['id'], 'attente']);
        return null;
    }
    if (oplCouvre($d, $pct)) { return null; }
    if (($d['etat'] ?? '') === 'refuse' && abs((float) $d['pct'] - $pct) < OPL_MARGE) { return null; }
    if (!oplInserer($shop, $offre, $pct)) { return null; }
    $n = oplDernierAccord($shop, $id);
    return $n !== null ? oplAccordVue($n) : null;
}

/**
 * Après une écriture réussie d'une offre (wr_offres_client, l'offre relue) : la demande d'accord si besoin, ou le retrait
 * de celle qui attend (archivée, convertie). Rend ['accord' => oplEtat] ; une panne des accords n'empêche pas l'écriture
 * de l'offre : ['erreurs' => ['accords']], et le journal.
 */
function oplApresEcriture(int $shop, array $offre, string $action): array
{
    try {
        if (in_array($action, ['archiver', 'convertir'], true) || ($offre['etat'] ?? '') !== 'cours') { oplRetirerAttente($shop, (int) $offre['id']); }
        else { oplDemanderSiBesoin($shop, $offre); }
        return ['accord' => oplEtat($offre, oplPlafond(), oplDernierAccord($shop, (int) $offre['id']))];
    } catch (Throwable $e) {
        oplJournal('offre n° ' . (int) ($offre['id'] ?? 0) . ' du magasin ' . $shop . ', après « ' . $action . ' »', $e);
        return ['erreurs' => ['accords']];
    }
}

/**
 * Retire les demandes en attente qui ne sont plus à décider, vues dans une liste d'offres du magasin ($derniers :
 * oplDerniersAccords ; rend ce tableau sans elles) : celle d'une offre de la liste qui n'est plus en cours (convertie ou
 * archivée dans TF Buddy). Avec $lueLe (l'heure de lecture d'une liste ENTIÈRE, lue à l'ERP ; null sinon), aussi celle
 * d'une offre absente de la liste (supprimée dans TF Buddy) et celle d'une offre en cours revenue dans le plafond, si la
 * demande est plus ancienne que la lecture : une liste par pages, gardée ou illisible ne retire jamais une offre absente.
 * Chaque demande est retirée par son numéro, en attente seulement (une décision prise entre-temps reste).
 */
function oplPurger(int $shop, array $offres, array $derniers, ?int $lueLe, float $plafond): array
{
    $vues = [];
    foreach ($offres as $o) { if (is_array($o) && (int) ($o['id'] ?? 0) > 0) { $vues[(int) $o['id']] = $o; } }
    foreach ($derniers as $id => $d) {
        if (($d['etat'] ?? '') !== 'attente') { continue; }
        $o = $vues[(int) $id] ?? null;
        $avant = $lueLe !== null && (string) $d['demande_le'] < date('Y-m-d H:i:s', $lueLe);
        $perimee = $o !== null ? (($o['etat'] ?? '') !== 'cours' || ($avant && oplMaxRemise($o) <= $plafond + OPL_MARGE)) : $avant;
        if (!$perimee) { continue; }
        Db::exec('DELETE FROM panel_offre_accord WHERE id = ? AND etat = ?', [(int) $d['id'], 'attente']);
        unset($derniers[$id]);
    }
    return $derniers;
}

/**
 * La liste des offres du magasin (ep_offres_client) avec le plafond et l'état de chaque offre, en une lecture des
 * accords. Les demandes qui ne sont plus à décider sont retirées d'abord (oplPurger ; $lueLe : l'heure de lecture d'une
 * liste entière, null pour une liste gardée ou rendue par pages). Une panne des accords : la liste sans état,
 * erreurs: ['accords'].
 */
function oplEnrichir(int $shop, array $liste, ?int $lueLe = null): array
{
    try {
        $plafond = oplPlafond();
        $derniers = oplPurger($shop, (array) ($liste['offres'] ?? []), oplDerniersAccords($shop), $lueLe, $plafond);
        $offres = [];
        foreach ((array) ($liste['offres'] ?? []) as $o) {
            $id = (int) ($o['id'] ?? 0);
            $d = $derniers[$id] ?? null;
            $o['accord'] = oplEtat($o, $plafond, $d);
            $offres[] = $o;
        }
        $liste['offres'] = $offres;
        $liste['plafond'] = $plafond;
    } catch (Throwable $e) {
        oplJournal('liste des offres du magasin ' . $shop, $e);
        $liste['erreurs'] = array_values(array_unique(array_merge((array) ($liste['erreurs'] ?? []), ['accords'])));
    }
    return $liste;
}

/**
 * Les offres bloquées parmi celles-ci (le passage de l'agent) : [offreId => true], en une lecture des accords. La demande
 * qui attend pour une offre de la liste convertie ou archivée est retirée au passage (oplPurger) ; celle d'une offre
 * absente l'est par oplEnrichir, que chaque passage lit d'abord (bmOffres, ep_offres_client), là où l'on sait si la liste
 * est entière. Une panne des accords n'en bloque aucune (le journal le dit).
 */
function oplBloquees(int $shop, array $offres): array
{
    try {
        $plafond = oplPlafond();
        if (!$offres) { return []; }
        $derniers = oplPurger($shop, $offres, oplDerniersAccords($shop), null, $plafond);
        $hors = array_filter($offres, static fn ($o) => is_array($o) && ($o['etat'] ?? '') === 'cours' && oplMaxRemise($o) > $plafond + OPL_MARGE);
        if (!$hors) { return []; }
        $b = [];
        foreach ($hors as $o) { if (oplEtat($o, $plafond, $derniers[(int) $o['id']] ?? null)['bloquee']) { $b[(int) $o['id']] = true; } }
        return $b;
    } catch (Throwable $e) {
        oplJournal('offres bloquées du magasin ' . $shop, $e);
        return [];
    }
}

/**
 * La garde du PDF et de l'envoi : [409, raison] si l'offre attend l'accord (ou a été refusée), sinon null. Une offre
 * dans le plafond ne lit pas la base. Une panne des accords laisse passer (le journal le dit) : un incident de la base ne
 * bloque jamais le travail du magasin.
 */
function oplGarde(int $shop, array $offre): ?array
{
    try {
        $plafond = oplPlafond();
        if (($offre['etat'] ?? '') !== 'cours' || oplMaxRemise($offre) <= $plafond + OPL_MARGE) { return null; }
        $e = oplEtat($offre, $plafond, oplDernierAccord($shop, (int) ($offre['id'] ?? 0)));
    } catch (Throwable $x) {
        oplJournal('garde de l’offre n° ' . (int) ($offre['id'] ?? 0) . ' du magasin ' . $shop, $x);
        return null;
    }
    return $e['bloquee'] ? [409, oplRefus($e, $plafond)] : null;
}

/**
 * Le nombre de demandes qui attendent le siège (la pastille du portail Commercial). Une demande que le plafond d'aujourd'hui
 * couvre (le siège l'a relevé depuis) n'est plus à décider : elle ne compte pas, comme dans la liste (ep_opl_accords).
 */
function oplEnAttente(): int
{
    oplTables();
    return (int) (Db::row('SELECT COUNT(*) AS n FROM panel_offre_accord WHERE etat = ? AND pct > ?', ['attente', oplPlafond() + OPL_MARGE])['n'] ?? 0);
}

/* --- le franchisé -------------------------------------------------------------------------------------------------- */

/** GET /dashboard/offres-accord?shop= — le plafond et la dernière demande de chaque offre du magasin. */
function ep_offres_accord(): array
{
    $shop = ocShop();
    if ($shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    try {
        $plafond = oplPlafond();
        $accords = [];
        foreach (oplDerniersAccords($shop) as $id => $r) { $accords[(string) $id] = oplAccordVue($r); }
    } catch (Throwable $e) {
        oplJournal('accords du magasin ' . $shop, $e);
        http_response_code(503);
        return ['error' => 'Les accords ne se lisent pas pour le moment.'];
    }
    return ['shop' => (string) $shop, 'plafond' => $plafond, 'accords' => (object) $accords];
}

/** POST /dashboard/offres-accord {shop, id} — demander l'accord du siège à la main, pour une offre du magasin. */
function wr_offres_accord(): array
{
    $b = body();
    $shop = ocShop($b);
    if ($shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    if (($e = ocDispo()) !== null) { return $e; }
    [$o, $code, $err] = ocMienne($shop, (int) ($b['id'] ?? 0));
    if ($o === null) { http_response_code($code); return ['error' => $err]; }
    if ($o['etat'] !== 'cours') { http_response_code(422); return ['error' => "L’offre n’est plus en cours\u{A0}: pas d’accord à demander."]; }
    try {
        $plafond = oplPlafond();
        $pct = oplMaxRemise($o);
        if ($pct <= $plafond + OPL_MARGE) {
            http_response_code(422);
            return ['error' => 'La remise de l’offre (' . oplPctTexte($pct) . ') est dans le plafond (' . oplPctTexte($plafond) . ")\u{A0}: pas d’accord à demander."];
        }
        $d = oplDernierAccord($shop, (int) $o['id']);
        if (($d['etat'] ?? '') === 'attente') { http_response_code(409); return ['error' => 'Une demande d’accord attend déjà la décision du siège.']; }
        if (oplCouvre($d, $pct)) { http_response_code(409); return ['error' => 'Le siège a déjà accordé cette remise.']; }
        if (!oplInserer($shop, $o, $pct)) { http_response_code(409); return ['error' => 'Une demande d’accord attend déjà la décision du siège.']; }
        return ['ok' => true, 'id' => (int) $o['id'], 'accord' => oplEtat($o, $plafond, oplDernierAccord($shop, (int) $o['id']))];
    } catch (Throwable $e) {
        oplJournal('demande d’accord de l’offre n° ' . (int) $o['id'] . ' du magasin ' . $shop, $e);
        http_response_code(503);
        return ['error' => "Les accords ne se lisent pas pour le moment\u{A0}: la demande n’est pas partie."];
    }
}

/** Les routes /dashboard/offres-accord ; null hors d'elles. */
function oplRoute(string $method, string $path): ?array
{
    if ($path !== '/dashboard/offres-accord') { return null; }
    if ($method === 'GET') { return ep_offres_accord(); }
    if ($method === 'POST') { return wr_offres_accord(); }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}

/* --- le siège (portail Commercial) --------------------------------------------------------------------------------- */

/** Les noms des magasins, comme le portail Commercial les montre (smMagasins) : [id => nom]. */
function oplMagasins(): array
{
    $out = [];
    try {
        foreach (function_exists('smMagasins') ? smMagasins() : [] as $id => $m) { $out[(string) $id] = (string) $m['nom']; }
    } catch (Throwable $e) { /* sans liste, le numéro du magasin */ }
    return $out;
}

/** Une demande telle que le siège la lit. */
function oplLigneSiege(array $r, array $mags): array
{
    $shop = (string) $r['shop_id'];
    return ['id' => (int) $r['id'], 'shop' => $shop, 'magasin' => $mags[$shop] ?? ('Magasin ' . $shop), 'offre_id' => (int) $r['offre_id'],
        'offre_nom' => (string) $r['offre_nom'], 'client_nom' => (string) $r['client_nom'], 'total' => round((float) $r['total'], 2), 'pct' => round((float) $r['pct'], 2),
        'etat' => (string) $r['etat'], 'motif' => isset($r['motif']) && $r['motif'] !== '' ? (string) $r['motif'] : null, 'demande_le' => (string) $r['demande_le'],
        'decide_le' => $r['decide_le'] !== null ? (string) $r['decide_le'] : null, 'decide_par' => $r['decide_par'] !== null ? (string) $r['decide_par'] : null];
}

/**
 * GET /commercial/accords : les demandes qui attendent (la plus ancienne d'abord), puis les décisions des 30 derniers jours.
 * Une demande que le plafond d'aujourd'hui couvre n'est plus à décider : elle n'y est pas (ni dans la pastille, oplEnAttente).
 */
function ep_opl_accords(): array
{
    oplTables();
    $mags = oplMagasins();
    $plafond = oplPlafond();
    $attente = Db::rows('SELECT * FROM panel_offre_accord WHERE etat = ? AND pct > ? ORDER BY demande_le, id LIMIT 500', ['attente', $plafond + OPL_MARGE]);
    $decides = Db::rows('SELECT * FROM panel_offre_accord WHERE etat IN (?, ?) AND decide_le >= ? ORDER BY decide_le DESC, id DESC LIMIT 500',
        ['accorde', 'refuse', date('Y-m-d H:i:s', time() - OPL_JOURS_DECIDES * 86400)]);
    return ['plafond' => $plafond, 'attente' => array_map(static fn ($r) => oplLigneSiege($r, $mags), $attente),
        'decides' => array_map(static fn ($r) => oplLigneSiege($r, $mags), $decides)];
}

/** Qui décide au siège : le nom de la session du siège ; sans session (accès ouvert), « siège ». */
function oplDecideur(): string
{
    $id = function_exists('accesIdentite') ? accesIdentite() : null;
    $nom = ($id['role'] ?? '') === 'siege' ? trim((string) ($id['nom'] ?? '')) : '';
    return mb_substr($nom !== '' ? $nom : 'siège', 0, 120);
}

/** Le 409 d'une demande dont le pourcentage a changé depuis que le siège l'a lue. */
function oplChangee(array $r): array
{
    http_response_code(409);
    return ['error' => 'La demande a changé (remise de ' . oplPctTexte((float) $r['pct']) . ")\u{A0}: relisez avant de décider."];
}

/**
 * L'offre d'une demande, relue dans TF Buddy au moment de la décision : vrai si elle n'a plus lieu d'être (supprimée, plus
 * de ce magasin, plus en cours, revenue dans le plafond). TF Buddy injoignable (ou l'ERP pas configuré) : faux, la décision
 * passe, comme toute panne qui ne bloque pas le travail.
 */
function oplPlusLieu(array $r): bool
{
    if (!function_exists('ocMienne') || !class_exists('ErpApi') || !ErpApi::disponible()) { return false; }
    try {
        [$o, $code] = ocMienne((int) $r['shop_id'], (int) $r['offre_id']);
    } catch (Throwable $e) {
        oplJournal('relecture de l’offre n° ' . (int) $r['offre_id'] . ' du magasin ' . $r['shop_id'], $e);
        return false;
    }
    if ($o === null) { return $code === 404; }
    return ($o['etat'] ?? '') !== 'cours' || oplMaxRemise($o) <= oplPlafond() + OPL_MARGE;
}

/**
 * POST /commercial/accords/{id} {decision: accorde | refuse, motif, pct} : la décision du siège ; un refus dit pourquoi.
 * `pct` est le pourcentage que le siège a lu : la décision ne vaut que pour lui (le magasin a pu modifier son offre depuis,
 * oplDemanderSiBesoin met la demande à jour) ; sans lui 422, autre que celui de la demande 409 « La demande a changé ».
 * L'offre est relue dans TF Buddy : convertie, archivée, supprimée ou revenue dans le plafond, la demande est retirée (409).
 */
function wr_opl_decider(int $id): array
{
    $b = body();
    $decision = (string) ($b['decision'] ?? '');
    if (!in_array($decision, ['accorde', 'refuse'], true)) { http_response_code(422); return ['error' => "décision attendue\u{A0}: accorde ou refuse"]; }
    $motif = mb_substr(trim((string) ($b['motif'] ?? '')), 0, 500);
    if ($decision === 'refuse' && $motif === '') { http_response_code(422); return ['error' => "Dites pourquoi l’accord est refusé\u{A0}: le magasin lira ce motif."]; }
    if (!is_numeric($b['pct'] ?? null)) { http_response_code(422); return ['error' => "La remise lue manque\u{A0}: relisez la liste avant de décider."]; }
    $lu = round((float) $b['pct'], 2);
    oplTables();
    $r = Db::row('SELECT * FROM panel_offre_accord WHERE id = ?', [$id]);
    if ($r === null) { http_response_code(404); return ['error' => 'demande d’accord introuvable']; }
    if ($r['etat'] !== 'attente') { http_response_code(409); return ['error' => 'Cette demande est déjà décidée.']; }
    if (abs((float) $r['pct'] - $lu) >= OPL_MARGE) { return oplChangee($r); }
    if (oplPlusLieu($r)) {
        Db::exec('DELETE FROM panel_offre_accord WHERE id = ? AND etat = ?', [$id, 'attente']);
        http_response_code(409);
        return ['error' => "Cette demande n’a plus lieu d’être\u{A0}: l’offre a changé."];
    }
    $par = oplDecideur();
    // Le pourcentage de la ligne lue : si le magasin l'a changé depuis, rien ne s'écrit (et l'on dit pourquoi).
    if (!Db::exec('UPDATE panel_offre_accord SET etat = ?, motif = ?, decide_le = ?, decide_par = ? WHERE id = ? AND etat = ? AND pct = ?',
        [$decision, $motif !== '' ? $motif : null, date('Y-m-d H:i:s'), $par, $id, 'attente', (string) $r['pct']])) {
        $n = Db::row('SELECT * FROM panel_offre_accord WHERE id = ?', [$id]);
        if ($n !== null && $n['etat'] === 'attente') { return oplChangee($n); }
        http_response_code($n === null ? 404 : 409);
        return ['error' => $n === null ? 'demande d’accord introuvable' : 'Cette demande est déjà décidée.'];
    }
    if (function_exists('journalAdd')) {
        journalAdd($par, 'Offres', null, 'Accord de remise, offre n° ' . (int) $r['offre_id'] . ' du magasin ' . $r['shop_id'] . ' (' . oplPctTexte((float) $r['pct']) . ")\u{A0}: "
            . ($decision === 'accorde' ? 'accordé' : 'refusé, ' . $motif));
    }
    $n = Db::row('SELECT * FROM panel_offre_accord WHERE id = ?', [$id]);
    return ['ok' => true, 'accord' => oplLigneSiege($n ?? $r, oplMagasins())];
}

/** PUT /commercial/accords/plafond {plafond} — le plafond du réseau, de 0 à 100 %. */
function wr_opl_plafond(): array
{
    $v = body()['plafond'] ?? null;
    if (!is_numeric($v) || (float) $v < 0 || (float) $v > 100) { http_response_code(422); return ['error' => 'Le plafond est un pourcentage de 0 à 100.']; }
    $p = round((float) $v, 2);
    settingEcrire(OPL_REGLAGE, $p);
    if (function_exists('journalAdd')) { journalAdd(oplDecideur(), 'Offres', null, "Plafond de remise des offres\u{A0}: " . oplPctTexte($p)); }
    return ['ok' => true, 'plafond' => $p];
}

/** Les routes du siège sous /commercial (smRoute) : $p est le chemin après « /commercial ». Null hors d'elles. */
function oplRouteSiege(string $method, string $p): ?array
{
    if ($p === '/accords/plafond') {
        if ($method === 'GET') { return ['plafond' => oplPlafond()]; }
        if ($method === 'PUT') { return wr_opl_plafond(); }
        return null;
    }
    if ($method === 'GET' && $p === '/accords') { return ep_opl_accords(); }
    if ($method === 'POST' && preg_match('#^/accords/(\d{1,10})$#D', $p, $m)) { return wr_opl_decider((int) $m[1]); }
    return null;
}
