<?php
declare(strict_types=1);

/**
 * La famille d'appel à TF Buddy des modules repris du panel (03/12/2026, audit des doublons, partie B : « la mise en
 * commun du code, sans effet visible »). Avant, chaque module avait sa copie : `achTf`/`achLire`/`achEcrire` d'un côté,
 * `btqMagasin`, `pstMagasin` de l'autre, quatre refus « sans magasin », cinq `*Echec`, deux `*Erreur`, six `*Journal`.
 * Ils passent tous par ici ; les anciens noms restent, en fines enveloppes, là où ils servent partout.
 *
 *   le compte du magasin : tfaJeton, tfaAvecMagasin, tfaDuJeton (ce que dit son jeton), tfaRefusMagasin (le refus 403)
 *   lire, écrire         : tfaAppel (le magasin d'abord, puis le cockpit), tfaLire, tfaParallele, tfaBinaire,
 *                          tfaBinairePost (un fichier demandé en POST, 04/12/2026 : le ZIP des factures), tfaEcrire,
 *                          tfaMagasin (le compte du magasin seul), tfaEcrireMagasin (une écriture, le magasin seul,
 *                          04/12/2026 : Factures), tfaOk
 *   l'échec, le journal  : tfaNomErreur, tfaEchec, tfaErreur, tfaJournal
 *
 * Rien ne change : mêmes comptes, même ordre, mêmes réponses, mêmes textes. En particulier une écriture du magasin restée
 * sans réponse n'est jamais rejouée avec un autre compte (« incertain », 03/12/2026), et le jeton n'est jamais journalisé.
 * Le jeton du magasin vient de tfb_magasin.php (`tfbmJeton`, `tfbmAppel`, `tfbmCharge`), sans le charger ici : les tests
 * posent leurs doublures.
 */

/* ── Le compte du magasin ───────────────────────────────────────────────────────────────────────────────────────── */

/** Le jeton TF Buddy du magasin reçu avec la requête (connecté depuis le dashboard), ou null. */
function tfaJeton(): ?string { return function_exists('tfbmJeton') ? tfbmJeton() : null; }

/** Le compte TF Buddy du magasin est-il là ? */
function tfaAvecMagasin(): bool { return tfaJeton() !== null; }

/**
 * Un nombre que porte le jeton du magasin (lu sans vérifier : TF Buddy le vérifie), la première de `$cles` qui en a un ;
 * `$positif` : seulement s'il est plus grand que 0. Null sans jeton ou s'il n'en dit rien.
 */
function tfaDuJeton(array $cles, bool $positif = true): ?int
{
    $j = tfaJeton();
    $c = $j !== null && function_exists('tfbmCharge') ? tfbmCharge($j) : null;
    foreach ($cles as $k) {
        if (is_array($c) && isset($c[$k]) && is_numeric($c[$k]) && (!$positif || (int) $c[$k] > 0)) { return (int) $c[$k]; }
    }
    return null;
}

/** Le refus d'une demande qui exige le compte TF Buddy du magasin (403), avec son texte. */
function tfaRefusMagasin(string $t): array
{
    http_response_code(403);
    return ['ok' => false, 'refus' => true, 'magasin' => false, 'texte' => $t, 'error' => $t];
}

/* ── Lire, écrire ───────────────────────────────────────────────────────────────────────────────────────────────── */

/**
 * Un appel à TF Buddy, le compte du magasin d'abord (connecté depuis le dashboard), puis ceux du cockpit (pclTf). Les
 * routes d'Achats ne sont pas sous /panel/ : pclTf essaierait le consultant d'abord, qui ne lit pas l'historique des
 * commandes ni les conditions des fournisseurs.
 */
function tfaAppel(string $methode, string $chemin, ?array $corps = null, int $timeout = 25): array
{
    $m = function_exists('tfbmAppel') ? tfbmAppel($methode, $chemin, $corps, $timeout) : null;
    if ($m !== null && (($m['code'] >= 200 && $m['code'] < 300) || ($m['code'] !== 0 && !pclRefus($m['code'], $m['corps'])))) { return $m + ['refus' => false]; }
    // Une écriture du magasin restée sans réponse (délai) a pu passer : la rejouer avec un autre compte enverrait deux
    // fois (un Peppol, un e-mail, une relance ; audit des envois du 03/12/2026). L'issue est dite incertaine, rien n'est rejoué.
    if ($m !== null && $m['code'] === 0 && $methode !== 'GET') { return $m + ['refus' => false, 'incertain' => true]; }
    // Refusé (un droit) : les comptes du cockpit, sans repasser par celui du magasin.
    return pclTf($methode, $chemin, $corps, $timeout, $m !== null);
}

/** Une lecture : [données, réponse] ; données null si TF Buddy ne répond pas 2xx. */
function tfaLire(string $chemin, int $timeout = 25): array
{
    $r = tfaAppel('GET', $chemin, null, $timeout);
    return [$r['code'] >= 200 && $r['code'] < 300 ? ($r['corps'] ?? []) : null, $r];
}

/**
 * Des lectures menées de front (PanelApi::getParallele), avec le compte du magasin d'abord ; ce qu'il n'a pas pu lire est
 * repris avec le compte consultant. → [clé => données décodées | null].
 */
function tfaParallele(array $chemins, int $timeout = 25): array
{
    if ($chemins === [] || !class_exists('PanelApi') || !PanelApi::configured()) { return array_fill_keys(array_keys($chemins), null); }
    $j = tfaJeton();
    $r = array_fill_keys(array_keys($chemins), null);
    if ($j !== null) {
        $avant = PanelApi::$jetonImpose;
        PanelApi::$jetonImpose = $j;
        try { $r = PanelApi::getParallele($chemins, 4, $timeout); } finally { PanelApi::$jetonImpose = $avant; }
    }
    $manque = array_filter($chemins, static fn ($k) => ($r[$k] ?? null) === null, ARRAY_FILTER_USE_KEY);
    if ($manque !== []) { foreach (PanelApi::getParallele($manque, 4, $timeout) as $k => $v) { if ($v !== null) { $r[$k] = $v; } } }
    return $r;
}

/**
 * Un fichier de TF Buddy (PDF, CSV) : [code, octets, type], le compte du magasin d'abord. `$timeout` : les secondes
 * accordées à chaque essai (30 par défaut ; les CSV des rapports en demandent 120, rapports_tfb.php, audit du 04/12/2026).
 */
function tfaBinaire(string $chemin, int $timeout = 30): array
{
    $j = tfaJeton();
    if ($j !== null) {
        $avant = PanelApi::$jetonImpose;
        PanelApi::$jetonImpose = $j;
        try { $r = PanelApi::binaire($chemin, $timeout); } finally { PanelApi::$jetonImpose = $avant; }
        if ($r[0] === 200) { return $r; }
    }
    return PanelApi::binaire($chemin, $timeout);
}

/**
 * Un fichier de TF Buddy demandé en POST (04/12/2026 : le ZIP des factures, `POST /invoices/zip`) : [code, octets, type],
 * le compte du magasin d'abord, puis le cockpit, comme tfaBinaire (une lecture : rien ne s'écrit). `$langue` part en
 * `Accept-Language` sur cet appel seulement (PanelApi::binairePost).
 */
function tfaBinairePost(string $chemin, mixed $corps, int $timeout = 90, ?string $langue = null): array
{
    if (!class_exists('PanelApi') || !method_exists('PanelApi', 'binairePost')) { return [0, null, null]; }
    $j = tfaJeton();
    if ($j !== null) {
        $avant = PanelApi::$jetonImpose;
        PanelApi::$jetonImpose = $j;
        try { $r = PanelApi::binairePost($chemin, $corps, $timeout, $langue); } finally { PanelApi::$jetonImpose = $avant; }
        if ($r[0] === 200) { return $r; }
    }
    return PanelApi::binairePost($chemin, $corps, $timeout, $langue);
}

/** Une écriture dans TF Buddy (le magasin d'abord, puis le cockpit) : [ok, réponse]. */
function tfaEcrire(string $methode, string $chemin, array $corps, int $timeout = 30): array
{
    $r = tfaAppel($methode, $chemin, $corps, $timeout);
    $c = $r['corps'] ?? null;
    // Le panel répond parfois 200 avec `success: false` (commande directe, MaterialOrderService).
    $ok = $r['code'] >= 200 && $r['code'] < 300 && !(is_array($c) && array_key_exists('success', $c) && $c['success'] === false);
    if (!$ok && $r['code'] >= 200 && $r['code'] < 300) { $r['code'] = (int) (is_array($c) && is_numeric($c['code'] ?? null) ? $c['code'] : 422); }
    return [$ok, $r];
}

/** Un appel avec le compte du magasin, lui seul (le compte du cockpit n'est jamais essayé) : null sans lui. */
function tfaMagasin(string $m, string $chemin, ?array $corps = null, int $timeout = 30): ?array
{
    if (!tfaAvecMagasin()) { return null; }
    return tfbmAppel($m, $chemin, $corps, $timeout);
}

/**
 * Une écriture avec le compte du magasin, lui seul (04/12/2026, audit de reprise, cause 4 : un Peppol, un e-mail, une
 * relance ne partent jamais au nom du consultant ou de l'admin) : [ok, réponse]. Le compte du cockpit n'est jamais
 * essayé. Sans compte du magasin : `sansMagasin` (rien n'est envoyé). Un refus de droit : `refus`, et `magasinExpire` sur
 * un 401. Une écriture restée sans réponse : `incertain` (jamais rejouée). Les autres modules gardent tfaEcrire.
 */
function tfaEcrireMagasin(string $methode, string $chemin, array $corps, int $timeout = 30): array
{
    $r = tfaMagasin($methode, $chemin, $corps, $timeout);
    if ($r === null) { return [false, ['code' => 0, 'corps' => null, 'erreur' => 'compte TF Buddy du magasin absent', 'compte' => null, 'refus' => true, 'sansMagasin' => true]]; }
    $code = (int) $r['code'];
    $r += ['refus' => $code !== 0 && pclRefus($code, $r['corps'] ?? null), 'magasinExpire' => $code === 401];
    if ($code === 0 && $methode !== 'GET') { $r['incertain'] = true; }
    $ok = tfaOk($r);
    $c = $r['corps'] ?? null;
    if (!$ok && $code >= 200 && $code < 300) { $r['code'] = (int) (is_array($c) && is_numeric($c['code'] ?? null) ? $c['code'] : 422); }
    return [$ok, $r];
}

/**
 * Le compte TF Buddy du magasin, et le bon (04/12/2026, audit fonctionnel : Caisse, Préparation, Livraison, Mon équipe
 * écrivaient avec le compte du cockpit en repli, et acceptaient le jeton d'un autre magasin) : null si c'est lui ; le
 * refus sinon (sans compte du magasin, ou celui d'un autre magasin). Sans le contrôle (boutique_tfb.php pas chargé), rien
 * ne part. À appeler avant toute écriture faite par tfaEcrireMagasin.
 */
function tfaBonMagasin(int $shop, string $quoi): ?array
{
    if (!function_exists('btqBonMagasin')) { http_response_code(503); return ['ok' => false, 'error' => 'Le contrôle du compte du magasin n’est pas chargé.']; }
    return btqBonMagasin($shop, $quoi);
}

/** Une réponse 2xx de TF Buddy, et pas un `success: false`. */
function tfaOk(?array $r): bool
{
    $c = is_array($r['corps'] ?? null) ? $r['corps'] : [];
    return $r !== null && $r['code'] >= 200 && $r['code'] < 300 && !(array_key_exists('success', $c) && $c['success'] === false);
}

/* ── Une forme commune ──────────────────────────────────────────────────────────────────────────────────────────── */

/**
 * Le taux horaire d'une personne (`money_per_hour`), contrôlé : un nombre de 0 à 100 €/h, 2 décimales ; null s'il est
 * faux. 0 accepté, comme le panel (« Stawka » : un nombre ≥ 0). La fiche (eqfCorpsPatch) et Nouvelle personne
 * (wr_personnel_creer, 05/12/2026, décision 06 de l'audit complet) le lisent ici.
 */
function tfaTauxHoraire(mixed $v): ?float
{
    if (!is_numeric($v) || (float) $v < 0 || (float) $v > 100) { return null; }
    return round((float) $v, 2);
}

/* ── L'échec, le journal ────────────────────────────────────────────────────────────────────────────────────────── */

/** Le nom d'erreur que TF Buddy met dans sa réponse (`description`, `message` ou `code`), en majuscules ; '' sinon. */
function tfaNomErreur(array $r): string
{
    $c = $r['corps'] ?? null;
    return is_array($c) ? strtoupper(pclTexte($c['description'] ?? $c['message'] ?? $c['code'] ?? '')) : '';
}

/**
 * Un refus de TF Buddy sur une écriture, dit au magasin : ses refus nommés d'abord (`$nommes` : nom → texte ; 409,
 * relire), puis un conflit de version (`$conflit` : le texte d'un 409 ; relire), sinon le refus commun (achEchec : un
 * droit → « connectez le compte du magasin », sinon la raison de TF Buddy).
 */
function tfaEchec(array $r, string $quoi, array $nommes = [], ?string $conflit = null): array
{
    if (empty($r['refus'])) {
        $nom = tfaNomErreur($r);
        if (isset($nommes[$nom])) { http_response_code(409); return ['error' => 'TF Buddy refuse ' . $quoi . ' : ' . $nommes[$nom] . '.', 'relire' => true]; }
        if ($conflit !== null && (int) ($r['code'] ?? 0) === 409) { http_response_code(409); return ['error' => 'TF Buddy refuse ' . $quoi . ' : ' . $conflit, 'relire' => true]; }
    }
    return achEchec($r, $quoi);
}

/**
 * Le refus d'une écriture faite par tfaEcrireMagasin, dit au magasin : sa session TF Buddy expirée (401) se dit comme
 * telle, le cockpit n'ayant pas écrit à sa place (04/12/2026, audit fonctionnel : Caisse, Préparation) ; sinon tfaEchec.
 */
function tfaEchecMagasin(array $r, string $quoi, array $nommes = [], ?string $conflit = null): array
{
    if (!empty($r['magasinExpire'])) { return tfaRefusMagasin('La session TF Buddy du magasin a expiré : reconnectez-vous, puis recommencez.') + ['magasinExpire' => true]; }
    return tfaEchec($r, $quoi, $nommes, $conflit);
}

/** Une erreur dite au magasin, avec son code HTTP. */
function tfaErreur(int $code, string $t): array { http_response_code($code); return ['ok' => false, 'error' => $t]; }

/** Une ligne du journal du cockpit pour un module du dashboard (`$module` : achats, caisse…) ; le journal ne bloque pas. */
function tfaJournal(string $module, int $shop, string $msg): void
{
    if (function_exists('journalAdd')) { try { journalAdd('dashboard', $module, null, 'Magasin ' . $shop . ' : ' . $msg); } catch (Throwable $e) { /* le journal ne bloque pas */ } }
}
