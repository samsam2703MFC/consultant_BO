<?php
declare(strict_types=1);

/**
 * Les bureaux en développement (26/11/2026). Sam : « relier directement une nouvelle personne et un nouveau bureau
 * (development) ou par après je peux valider le bureau », puis « fais aussi un questionnaire directement (1 par
 * magasin) qui crée directement aussi un voucher ».
 *
 * Une DEMANDE de bureau naît de deux façons : le questionnaire public du magasin (une page sans session, son adresse
 * porte le jeton du magasin), ou « Nouveau bureau en développement » dans le dashboard (bouton retiré le 27/11/2026). Elle crée tout de suite dans
 * TF Buddy, avec les comptes du cockpit (pclTf : les routes /shops/{s}/clients et les bons leur répondent) :
 *   - la personne : un client particulier du magasin (POST /shops/{s}/clients ; nom et téléphone obligatoires) ;
 *   - la société, si un numéro de TVA est donné : un client B2B (POST /shops/{s}/clients {vat_number}, VIES complète) ;
 *   - le bon de bienvenue, si le magasin en a choisi un (une promotion avec bon, module Promotions) : le code commun de
 *     la campagne, ou un code personnel d'une utilisation au nom de la personne (POST /admin/voucher-campaigns/{id}/codes).
 * Le BUREAU, lui, ne se crée qu'à la validation : ses routes (/panel/shops/{s}/offices) n'ouvrent qu'au compte TF Buddy
 * du magasin, connecté dans le dashboard (tfb_magasin.php) — une page publique n'en a pas. Valider crée le bureau
 * (onboard, statut « active » ou « pending »), avec la société, le contact, le site, et relie la personne (members).
 * Deux comptes pour la société (05/12/2026, décision 20 de l'audit complet) : la demande (questionnaire public, sans
 * session du magasin) la crée avec les comptes du cockpit (bdvSociete) ; à la validation, une société qui manque encore
 * se crée avec le compte du magasin seul, par les routes B2B du panel TF Buddy (bdvSocieteMagasin : vat-lookup, puis
 * b2b/clients avec le seul numéro de TVA, VIES remplit le reste).
 *
 *   GET  /bureau-questionnaire/{jeton}                  PUBLIC : le questionnaire (magasin, titre, message, bon)
 *   POST /bureau-questionnaire/{jeton}                  PUBLIC : une réponse → {ok, bon: {code, texte} | null}
 *   GET|POST /bureau-questionnaire/m/{shop}             PUBLIC : le même, par le numéro du magasin (« ?m=2 », Corbais) — le
 *                                                       lien court, à écrire à l'avance ; il se ferme avec le questionnaire
 *   GET  /dashboard/bureaux-dev?shop=                   les demandes, le réglage du questionnaire, les promotions à bon
 *   POST /dashboard/bureaux-dev {shop, donnees}         une demande saisie au dashboard (même chemin que le questionnaire)
 *   POST /dashboard/bureaux-dev/questionnaire {shop, actif, promo, titre, message, regenerer}
 *   POST /dashboard/bureaux-dev/valider {shop, id, statut: active|pending, nom, tva, route_id}   → le bureau dans TF Buddy
 *   POST /dashboard/bureaux-dev/refuser {shop, id}
 *   GET  /dashboard/bureaux-dev/hors-zone?shop=         les demandes hors zone : l'original de TF Buddy et la copie réunis
 *   POST /dashboard/bureaux-dev/hors-zone/statut {shop, id, statut}   le statut de l'original, dans TF Buddy (03/12/2026)
 *
 * Tables : panel_bureau_questionnaire (un par magasin), panel_bureau_dev (les demandes ; les données de la personne y
 * restent pour la validation, effacées 90 jours après qu'elle est traitée). Un questionnaire reçoit au plus
 * BDV_MAX_HEURE réponses par heure et par adresse IP (empreinte seulement) ; un champ piège écarte les robots.
 */

const BDV_MAX_HEURE = 5;
/** Au plus tant de réponses par jour et par magasin au questionnaire (le lien court se devine : il faut un plafond). */
const BDV_MAX_JOUR = 40;
const BDV_GARDE_JOURS = 90;
const BDV_STATUTS = ['a_valider', 'cree', 'rejoint', 'refuse', 'hors_zone', 'reprise'];

function ensureBureauxDevTables(): void
{
    static $fait = false;
    if ($fait || !class_exists('Db')) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS panel_bureau_questionnaire ('
        . 'shop_id VARCHAR(16) NOT NULL PRIMARY KEY, jeton CHAR(32) NOT NULL, actif TINYINT NOT NULL DEFAULT 1,'
        . 'promo INT NULL, titre VARCHAR(120) NOT NULL DEFAULT "", message TEXT NULL, maj_le DATETIME NOT NULL, UNIQUE KEY (jeton)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS panel_bureau_dev ('
        . 'id INT AUTO_INCREMENT PRIMARY KEY, shop_id VARCHAR(16) NOT NULL, source VARCHAR(20) NOT NULL, statut VARCHAR(20) NOT NULL DEFAULT "a_valider",'
        . 'donnees MEDIUMTEXT NOT NULL, client_id INT NULL, societe_id INT NULL, bon_code VARCHAR(40) NULL, bon_texte VARCHAR(255) NULL,'
        . 'erreurs TEXT NULL, office_id INT NULL, ip_hash CHAR(64) NOT NULL DEFAULT "", cree_le DATETIME NOT NULL, traite_le DATETIME NULL,'
        . 'INDEX (shop_id, statut), INDEX (ip_hash, cree_le)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/* ── Ce qui ne dépend de rien (testé : panel/bin/tests_bureaux_dev.php) ──────────────────────────────────────── */

function bdvTexte($v, int $max = 120): string
{
    return is_scalar($v) ? mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v)), 0, $max) : '';
}

/** Un numéro de TVA rendu propre (« be 0412.338.901 » → « BE0412338901 ») ; '' s'il n'en a pas la forme. */
function bdvTva($v): string
{
    $t = strtoupper(preg_replace('/[\s.\-]+/', '', bdvTexte($v, 40)));
    return preg_match('/^[A-Z]{2}[0-9A-Z]{6,14}$/', $t) ? $t : '';
}

/** Un téléphone : chiffres et « + » de tête ; '' s'il compte moins de 8 chiffres. */
function bdvTel($v): string
{
    $t = preg_replace('/[^\d+]/', '', bdvTexte($v, 30));
    $t = ($t !== '' && $t[0] === '+' ? '+' : '') . str_replace('+', '', $t);
    return strlen(ltrim($t, '+')) >= 8 ? $t : '';
}

/** Un téléphone au format international pour TF Buddy (E.164) : « 0470 12 34 56 » → « +32470123456 » (la Belgique par défaut). */
function bdvE164(string $tel, string $pays = 'BE'): string
{
    if ($tel === '') { return ''; }
    if (str_starts_with($tel, '+')) { return $tel; }
    if (str_starts_with($tel, '00')) { return '+' . substr($tel, 2); }
    $ind = ['BE' => '32', 'FR' => '33', 'NL' => '31', 'LU' => '352', 'DE' => '49', 'PL' => '48'][$pays] ?? '32';
    return '+' . $ind . ltrim($tel, '0');
}

/** Une heure « HH:MM », ou ''. */
function bdvHeure($v): string
{
    $v = bdvTexte($v, 5);
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : '';
}

/** Un choix parmi une liste, sinon $defaut. */
function bdvChoix($v, array $permis, string $defaut = ''): string
{
    $v = bdvTexte($v, 20);
    return in_array($v, $permis, true) ? $v : $defaut;
}

/**
 * Une réponse au formulaire (ou une saisie du dashboard), rendue propre : [données, erreurs].
 * Le formulaire public (26/11/2026, Sam : « faire le formulaire », maquette panel/docs/maquettes/bureau-formulaire/)
 * demande ce dont TF Buddy a besoin pour créer le compte webshop, la société, le bureau, son site et son équipe.
 * Obligatoires partout : prénom, nom, e-mail, téléphone, société, adresse du bureau. Au formulaire public, en plus : la
 * TVA (un bureau est celui d'une société B2B), l'adresse de facturation, au moins un jour, le créneau, l'accord.
 * Aucun mot de passe : le compte se crée sans, la personne choisit le sien par l'e-mail de TF Buddy.
 */
function bdvNettoyer(array $in, bool $public): array
{
    $pays = bdvChoix(strtoupper((string) ($in['pays'] ?? 'BE')), ['BE', 'FR', 'NL', 'LU', 'DE'], 'BE');
    $liste = static fn ($v, int $max) => array_slice(array_values(array_unique(array_filter(array_map(static fn ($x) => bdvTexte($x, 60), is_array($v) ? $v : [])))), 0, $max);
    $collegues = [];
    foreach (is_array($in['collegues'] ?? null) ? $in['collegues'] : [] as $c) {
        $e = strtolower(bdvTexte(is_array($c) ? ($c['email'] ?? '') : '', 160));
        if (filter_var($e, FILTER_VALIDATE_EMAIL) && !isset($collegues[$e])) { $collegues[$e] = ['nom' => bdvTexte($c['nom'] ?? '', 80), 'email' => $e]; }
        if (count($collegues) >= 30) { break; }
    }
    $logo = is_string($in['logo'] ?? null) && strlen($in['logo']) <= 300000 && preg_match('#^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$#', $in['logo']) ? $in['logo'] : '';
    $d = [
        'prenom' => bdvTexte($in['prenom'] ?? ''), 'nom' => bdvTexte($in['nom'] ?? ''), 'fonction' => bdvTexte($in['fonction'] ?? ''),
        'email' => strtolower(bdvTexte($in['email'] ?? '', 160)), 'tel' => bdvTel($in['tel'] ?? ''), 'langue' => bdvChoix($in['langue'] ?? 'fr', ['fr', 'nl', 'en'], 'fr'),
        'societe' => bdvTexte($in['societe'] ?? ''), 'tva' => bdvTva($in['tva'] ?? ''), 'pays' => $pays,
        'secteur' => bdvChoix($in['secteur'] ?? '', ['corporate', 'retail', 'horeca', 'event']), 'bureau' => bdvTexte($in['bureau'] ?? ''),
        'emailFact' => strtolower(bdvTexte($in['emailFact'] ?? '', 160)), 'factRue' => bdvTexte($in['factRue'] ?? '', 120), 'factNum' => bdvTexte($in['factNum'] ?? '', 12),
        'factBoite' => bdvTexte($in['factBoite'] ?? '', 12), 'factCp' => bdvTexte($in['factCp'] ?? '', 12), 'factVille' => bdvTexte($in['factVille'] ?? '', 80),
        'bonCommande' => bdvTexte($in['bonCommande'] ?? '', 60), 'paiement' => bdvChoix($in['paiement'] ?? 'company', ['company', 'person'], 'company'),
        'adresse' => bdvTexte($in['adresse'] ?? '', 160), 'cp' => bdvTexte($in['cp'] ?? '', 12), 'ville' => bdvTexte($in['ville'] ?? '', 80),
        'batiment' => bdvTexte($in['batiment'] ?? '', 60), 'etage' => bdvTexte($in['etage'] ?? '', 30),
        'personnes' => max(0, min(5000, (int) ($in['personnes'] ?? 0))),
        'jours' => array_values(array_unique(array_filter(array_map('intval', (array) ($in['jours'] ?? [])), static fn ($j) => $j >= 1 && $j <= 7))),
        'de' => bdvHeure($in['de'] ?? ''), 'a' => bdvHeure($in['a'] ?? ''), 'remise' => bdvChoix($in['remise'] ?? '', ['qr', 'signature', 'dropoff']),
        'services' => $liste($in['services'] ?? [], 12), 'collegues' => array_values($collegues),
        'remarque' => bdvTexte($in['remarque'] ?? '', 600), 'recontact' => !empty($in['recontact']), 'nouvelles' => !empty($in['nouvelles']),
        'logo' => $logo,
    ];
    sort($d['jours']);
    $e = [];
    if ($d['prenom'] === '' || $d['nom'] === '') { $e[] = 'votre prénom et votre nom'; }
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) { $e[] = 'un e-mail valide'; }
    if ($d['tel'] === '') { $e[] = 'un numéro de téléphone'; }
    if ($d['societe'] === '') { $e[] = 'le nom de la société'; }
    if ($d['adresse'] === '' || $d['ville'] === '') { $e[] = 'l’adresse du bureau (rue et ville)'; }
    if (bdvTexte($in['tva'] ?? '') !== '' && $d['tva'] === '') { $e[] = 'un numéro de TVA valide (BE0123456789)' . ($public ? '' : ', ou rien'); }
    elseif ($public && $d['tva'] === '') { $e[] = 'le numéro de TVA de la société'; }
    if ($d['emailFact'] !== '' && !filter_var($d['emailFact'], FILTER_VALIDATE_EMAIL)) { $e[] = 'un e-mail de facturation valide, ou rien'; }
    if ($public && ($d['factRue'] === '' || $d['factCp'] === '' || $d['factVille'] === '')) { $e[] = 'l’adresse de facturation (rue, code postal, localité)'; }
    if ($public && $d['jours'] === []) { $e[] = 'au moins un jour de livraison'; }
    if (($public || $d['de'] !== '' || $d['a'] !== '') && ($d['de'] === '' || $d['a'] === '' || $d['a'] <= $d['de'])) { $e[] = 'le créneau de livraison (de … à …)'; }
    if ($public && empty($in['accord'])) { $e[] = 'votre accord avec les conditions et la vie privée'; }
    if ($d['bureau'] === '') { $d['bureau'] = $d['societe']; }
    if ($d['emailFact'] === '') { $d['emailFact'] = $d['email']; }
    return [$d, $e];
}

/** Une demande pour le dashboard : ses données (sans le logo, dit seulement), les ids TF Buddy, le bon, les soucis. */
function bdvLigne(array $r): array
{
    $d = json_decode((string) ($r['donnees'] ?? '{}'), true) ?: [];
    $logo = (string) ($d['logo'] ?? '') !== '';
    unset($d['logo']);
    return ['id' => (int) $r['id'], 'source' => (string) $r['source'], 'statut' => (string) $r['statut'], 'le' => substr((string) $r['cree_le'], 0, 16),
        'bureau' => (string) ($d['bureau'] ?? ''), 'societe' => (string) ($d['societe'] ?? ''), 'tva' => (string) ($d['tva'] ?? ''),
        'personne' => trim(($d['prenom'] ?? '') . ' ' . ($d['nom'] ?? '')), 'fonction' => (string) ($d['fonction'] ?? ''), 'email' => (string) ($d['email'] ?? ''), 'tel' => (string) ($d['tel'] ?? ''),
        'adresse' => (string) ($d['adresse'] ?? ''), 'cp' => (string) ($d['cp'] ?? ''), 'ville' => (string) ($d['ville'] ?? ''),
        'personnes' => (int) ($d['personnes'] ?? 0), 'jours' => (array) ($d['jours'] ?? []), 'remarque' => (string) ($d['remarque'] ?? ''),
        'd' => $d, 'logo' => $logo, 'compte' => (string) ($d['_compte'] ?? ''),
        'clientId' => $r['client_id'] !== null ? (int) $r['client_id'] : null, 'societeId' => $r['societe_id'] !== null ? (int) $r['societe_id'] : null,
        'bon' => $r['bon_code'] !== null ? ['code' => (string) $r['bon_code'], 'texte' => (string) ($r['bon_texte'] ?? '')] : null,
        'erreurs' => array_values(array_filter(explode("\n", (string) ($r['erreurs'] ?? '')))), 'officeId' => $r['office_id'] !== null ? (int) $r['office_id'] : null,
        'traite' => $r['traite_le'] !== null ? substr((string) $r['traite_le'], 0, 16) : null];
}

/** L'id d'un client dans une réponse de création de TF Buddy ({data: {id}}, {id}, {client: {id}}). */
function bdvIdClient($c): ?int
{
    if (!is_array($c)) { return null; }
    foreach ([$c['data']['id'] ?? null, $c['client']['id'] ?? null, $c['id'] ?? null, $c['data']['client']['id'] ?? null] as $v) {
        if (is_numeric($v) && (int) $v > 0) { return (int) $v; }
    }
    return null;
}

/* ── Le questionnaire du magasin ────────────────────────────────────────────────────────────────────────────── */

function bdvQuestionnaire(string $shop, bool $creer = false): ?array
{
    ensureBureauxDevTables();
    $q = Db::row('SELECT * FROM panel_bureau_questionnaire WHERE shop_id = ?', [$shop]);
    if ($q === null && $creer) {
        Db::exec('INSERT INTO panel_bureau_questionnaire (shop_id, jeton, actif, titre, message, maj_le) VALUES (?, ?, 1, ?, ?, NOW())',
            [$shop, bin2hex(random_bytes(16)), 'Du frais au bureau', 'Dites-nous où vous travaillez : nous livrons votre bureau, et votre première commande est récompensée.']);
        $q = Db::row('SELECT * FROM panel_bureau_questionnaire WHERE shop_id = ?', [$shop]);
    }
    return $q;
}

/** Les promotions du magasin qui ont un bon (module Promotions) : [{id, nom, description, enCaisse, campagne}]. */
function bdvPromosABon(int $shop): array
{
    if (!function_exists('pmMiennes')) { return []; }
    try { [$l] = pmMiennes($shop); } catch (Throwable $e) { return []; }
    $out = [];
    foreach ($l as $p) {
        if (empty($p['bon'])) { continue; }
        $out[] = ['id' => (int) $p['panelId'], 'nom' => (string) $p['nom'], 'description' => (string) ($p['description'] ?? ''),
            'enCaisse' => ($p['statut'] ?? '') === 'en_caisse', 'campagne' => isset($p['bon']['campagne']) ? (int) $p['bon']['campagne'] : null];
    }
    return $out;
}

/**
 * Le bon de bienvenue d'une personne : [code, texte, erreur]. La campagne de la promotion choisie : un code commun
 * (`cible` « code ») se donne tel quel ; sinon un code personnel d'une utilisation, au nom du client.
 */
function bdvBon(int $shop, int $promo, ?int $clientId): array
{
    if ($promo <= 0) { return [null, null, null]; }
    if (!function_exists('pmMienne') || !function_exists('pbLire') || !class_exists('ErpApi') || !ErpApi::disponible()) { return [null, null, 'le module des bons n’est pas disponible']; }
    $p = pmMienne($shop, $promo);
    if ($p === null || empty($p['bon'])) { return [null, null, 'la promotion du bon n’existe plus']; }
    $camp = (int) ($p['bon']['campagne'] ?? 0) ?: (function_exists('pbCampagneDe') ? (int) pbCampagneDe($promo) : 0);
    if ($camp <= 0) { return [null, null, 'la promotion n’a pas de campagne de bon']; }
    $texte = trim($p['nom'] . ($p['description'] !== '' ? ' — ' . $p['description'] : ''));
    $b = pbLire($camp);
    if ($b === null) { return [null, $texte, 'la campagne du bon ne se lit pas']; }
    if ($b['cible'] === 'code') { return [$b['code'] !== '' ? $b['code'] : null, $texte, $b['code'] !== '' ? null : 'le code commun est vide']; }
    if ($clientId === null) { return [null, $texte, 'pas de client pour un code personnel']; }
    $err = null;
    for ($essai = 0; $essai < 3; $essai++) {
        $code = function_exists('pbGenerer') ? pbGenerer(8, 'B') : 'B' . strtoupper(bin2hex(random_bytes(4)));
        $w = ErpApi::ecrire('POST', '/admin/voucher-campaigns/' . $camp . '/codes',
            ['code' => $code, 'status' => 'ACTIVE', 'id_customer' => $clientId, 'valid_from' => null, 'valid_to' => null, 'usage_limit' => 1]);
        if ($w['erreur'] === null) { return [$code, $texte, null]; }
        $err = $w['erreur'];
        if ((int) $w['code'] !== 422 || stripos((string) $err, 'code') === false) { break; }
    }
    return [null, $texte, 'code non créé : ' . $err];
}

/** Le client_id d'un jeton client de TF Buddy (la charge utile du JWT, sans vérifier la signature : il vient de TF Buddy). */
function bdvJwtClient(string $jwt): ?int
{
    $p = explode('.', $jwt);
    if (count($p) !== 3) { return null; }
    $c = json_decode((string) base64_decode(strtr($p[1], '-_', '+/') . str_repeat('=', (4 - strlen($p[1]) % 4) % 4)), true);
    $id = is_array($c) ? ($c['client_id'] ?? null) : null;
    return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
}

/** Un client du magasin retrouvé par son e-mail, sinon son téléphone (la liste des particuliers, gardée 15 min). */
function bdvClientExistant(string $shop, string $email, string $tel): ?int
{
    if (!function_exists('pclListe')) { return null; }
    try { $l = pclListe((int) $shop, 'b2c', true); } catch (Throwable $e) { return null; }
    $chiffres = static fn ($t) => ltrim(preg_replace('/\D+/', '', (string) $t), '0');
    foreach ((array) $l as $c) { if ($email !== '' && strtolower((string) ($c['email'] ?? '')) === $email) { return (int) $c['id']; } }
    $t = $chiffres($tel);
    foreach ((array) $l as $c) { $x = $chiffres($c['tel'] ?? ''); if ($t !== '' && strlen($x) >= 8 && (str_ends_with($t, $x) || str_ends_with($x, $t))) { return (int) $c['id']; } }
    return null;
}

/**
 * Le compte webshop de la personne (POST /clients/auth/register, route publique de TF Buddy : un compte actif tout de
 * suite, rattaché au magasin). AUCUN mot de passe ne vient du formulaire (le cockpit est servi en http) : un mot de passe
 * jetable, tiré ici, sert une fois à ouvrir la session (/clients/auth/login, pour rejoindre un bureau existant) et n'est
 * ni gardé ni journalisé ; puis TF Buddy envoie à la personne l'e-mail qui lui fait choisir le sien
 * (/clients/auth/password/reset/request, un lien d'une heure ; sinon « mot de passe oublié » au webshop).
 * Rend [etat: cree|existant|erreur, clientId, jeton d'accès (une session de 30 min, gardée le temps de la requête), erreur].
 */
function bdvCompteWebshop(string $shop, array $d): array
{
    if (!function_exists('tfbmPost')) { return ['erreur', null, null, 'le relais TF Buddy n’est pas chargé']; }
    $mdp = 'Bv' . bin2hex(random_bytes(12)) . '!7';
    [$c, $r] = tfbmPost('/clients/auth/register', ['id_main_shop' => (int) $shop, 'name' => $d['prenom'], 'surname' => $d['nom'], 'email' => $d['email'],
        'phone' => bdvE164($d['tel'], $d['pays'] ?? 'BE'), 'password' => $mdp, 'password_confirm' => $mdp, 'locale' => $d['langue'] ?? 'fr']);
    if ($c === 409) { return ['existant', bdvClientExistant($shop, $d['email'], $d['tel']), null, null]; }
    if ($c < 200 || $c >= 300) { return ['erreur', null, null, 'compte webshop non créé (HTTP ' . $c . ($c ? ' ' . tfbmCodeErreur($r) : '') . ')']; }
    [$c2, $r2] = tfbmPost('/clients/auth/login', ['login' => $d['email'], 'password' => $mdp]);
    unset($mdp);
    $jeton = $c2 >= 200 && $c2 < 300 && is_string($r2['access_token'] ?? null) ? $r2['access_token'] : null;
    $id = $jeton !== null ? bdvJwtClient($jeton) : null;
    tfbmPost('/clients/auth/password/reset/request', ['email' => $d['email']]);
    return ['cree', $id ?? bdvClientExistant($shop, $d['email'], $d['tel']), $jeton, $id === null ? 'compte créé, mais son numéro ne se lit pas' : null];
}

/** Rejoindre tout de suite le bureau actif de cette TVA dans ce magasin, avec la session de la personne : [id, nom] ou null. */
function bdvRejoindre(string $shop, string $tva, string $jeton): ?array
{
    if (!class_exists('PanelApi') || $tva === '') { return null; }
    $avant = PanelApi::$jetonImpose;
    PanelApi::$jetonImpose = $jeton;
    try {
        $r = PanelApi::requete('POST', '/webshop/offices/search', ['shop' => (int) $shop, 'tax_number' => $tva]);
        foreach ((array) ($r['data']['offices'] ?? $r['data']['data']['offices'] ?? []) as $o) {
            if ((int) ($o['id_shop'] ?? $shop) !== (int) $shop || (int) ($o['id'] ?? 0) <= 0) { continue; }
            $j = PanelApi::requete('POST', '/webshop/offices/' . (int) $o['id'] . '/join', ['shop' => (int) $shop, 'tax_number' => $tva]);
            if ($j['code'] >= 200 && $j['code'] < 300) { return [(int) $o['id'], (string) ($o['name'] ?? '')]; }
        }
    } catch (Throwable $e) { /* la demande reste à valider */ } finally { PanelApi::$jetonImpose = $avant; }
    return null;
}

/** La société B2B : celle que TF Buddy connaît déjà pour cette TVA, sinon créée. [id, erreur]. */
function bdvSociete(string $shop, array $d): array
{
    $l = pclTf('POST', '/shops/' . (int) $shop . '/clients/vat-lookup', ['vat_number' => $d['tva']]);
    $ex = is_array($l['corps'] ?? null) && !empty($l['corps']['client_exists']) ? bdvIdClient($l['corps']['data'] ?? null) : null;
    if ($ex !== null) { return [$ex, null]; }
    $rue = ($d['factRue'] ?? '') !== '' ? $d['factRue'] : $d['adresse'];
    $r = pclTf('POST', '/shops/' . (int) $shop . '/clients', array_filter(['vat_number' => $d['tva'], 'company_name' => $d['societe'], 'street' => $rue,
        'street_number' => $d['factNum'] ?? '', 'zip' => ($d['factCp'] ?? '') ?: $d['cp'], 'city' => ($d['factVille'] ?? '') ?: $d['ville'],
        'email' => ($d['emailFact'] ?? '') ?: $d['email'], 'phone' => $d['tel']], static fn ($v) => $v !== ''));
    $id = $r['code'] >= 200 && $r['code'] < 300 ? bdvIdClient($r['corps']) : null;
    return [$id, $id === null ? 'société non créée dans TF Buddy : ' . pclMotif($r) : null];
}

/** Une réponse de TF Buddy sur la société : ses données (`data`, ou la réponse elle-même, comme le panel : ApiClient::post). */
function bdvSocieteDonnees($corps): array
{
    if (!is_array($corps)) { return []; }
    return is_array($corps['data'] ?? null) ? $corps['data'] : $corps;
}

/**
 * Le numéro d'une société du magasin par sa TVA, lu là où le panel TF Buddy le lit : sa liste des entreprises
 * (`GET /panel/shops/{s}/b2b/clients`, B2BClientRepository::getList ; `id` et `tax_number` de chaque ligne), avec le compte
 * du magasin seul. Une lecture ; null si la liste ne se lit pas ou ne porte pas cette TVA.
 */
function bdvSocieteListe(int $shop, string $tva): ?int
{
    $net = static fn ($v): string => strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', is_scalar($v) ? (string) $v : ''));
    $l = tfaMagasin('GET', '/panel/shops/' . $shop . '/b2b/clients?type=b2b&with_profile=1&limit=1000&offset=0');
    if (!tfaOk($l)) { return null; }
    foreach (pclItems($l['corps']) as $c) {
        if (is_array($c) && $net($c['tax_number'] ?? '') === $net($tva) && is_numeric($c['id'] ?? null) && (int) $c['id'] > 0) { return (int) $c['id']; }
    }
    return null;
}

/**
 * La société B2B d'une demande, à la validation (05/12/2026, décision 20 de l'audit complet, variante B) : le compte
 * TF Buddy du magasin seul, par les routes B2B du panel (TFB-Panel, B2BClientRepository::vatLookup, ::createFromVat ;
 * l'écran « Firmy B2B », views/b2b/clients/index.twig). À appeler après tfaBonMagasin. Seul le numéro de TVA part.
 *   1. `POST …/b2b/clients/vat-lookup` (une lecture) : la société déjà là (`already_added`) rend son numéro, sans création ;
 *   2. sinon `POST …/b2b/clients {vat_number}` : VIES remplit la société. « Déjà là » a deux formes, comme au panel :
 *      `already_added` dans les données, ou le refus `CLIENT_ALREADY_EXISTS`.
 * Le numéro se lit dans la réponse, sinon dans la liste des entreprises du magasin (bdvSocieteListe).
 * Une création restée sans réponse : 504, issue incertaine, jamais rejouée ni reprise par un autre compte.
 * → [id, null], ou [null, la réponse d'erreur à rendre].
 */
function bdvSocieteMagasin(int $shop, string $tva): array
{
    $base = '/panel/shops/' . $shop . '/b2b/clients';
    $expire = static fn (): array => [null, tfaRefusMagasin('La session TF Buddy du magasin a expiré : reconnectez-vous, puis validez.') + ['magasinExpire' => true]];
    $l = tfaMagasin('POST', $base . '/vat-lookup', ['vat_number' => $tva]);
    if ($l !== null && (int) $l['code'] === 401) { return $expire(); }
    $ld = tfaOk($l) ? bdvSocieteDonnees($l['corps']) : [];
    if (!empty($ld['already_added']) && ($id = bdvIdClient($ld) ?? bdvSocieteListe($shop, $tva)) !== null) { return [$id, null]; }
    [$ok, $r] = tfaEcrireMagasin('POST', $base, ['vat_number' => $tva]);
    if ($ok) {
        $id = bdvIdClient($r['corps']) ?? bdvSocieteListe($shop, $tva);
        if ($id !== null) { return [$id, null]; }
        http_response_code(502);
        return [null, ['error' => 'TF Buddy a répondu sans rendre le numéro de la société : relisez les entreprises, puis validez.']];
    }
    if (!empty($r['incertain'])) {
        http_response_code(504);
        return [null, ['ok' => false, 'incertain' => true, 'error' => 'TF Buddy n’a pas répondu pour la société : issue incertaine. Relisez les entreprises avant de recommencer (rien n’est renvoyé d’ici).']];
    }
    if (!empty($r['magasinExpire'])) { return $expire(); }
    if (tfaNomErreur($r) === 'CLIENT_ALREADY_EXISTS' || !empty(bdvSocieteDonnees($r['corps'] ?? null)['already_added'])) {
        if (($id = bdvIdClient($r['corps'] ?? null) ?? bdvSocieteListe($shop, $tva)) !== null) { return [$id, null]; }
        http_response_code(409);
        return [null, ['error' => 'TF Buddy connaît déjà cette société, mais elle n’est pas dans les entreprises du magasin : ajoutez-la dans Clients › Entreprises, puis validez.']];
    }
    if (!empty($r['refus'])) { return [null, tfaRefusMagasin('La société se crée avec le compte TF Buddy du magasin, qui la refuse ici : vérifiez qu’il est celui de ce magasin, puis validez.')]; }
    http_response_code(502);
    return [null, ['error' => 'Société non créée dans TF Buddy : ' . pclMotif($r) . '.']];
}

/**
 * Une demande enregistrée, puis, dans TF Buddy : la personne, la société (TVA), le bon. Au formulaire public, la personne
 * reçoit un compte webshop, et rejoint aussitôt le bureau de sa société s'il existe déjà (la demande est alors « rejoint »).
 * Ce qui échoue chez TF Buddy est gardé dans `erreurs` et n'empêche pas la demande : le magasin la voit et la reprend.
 */
function bdvCreer(string $shop, array $d, string $source, string $ipHash = '', int $promo = 0): array
{
    ensureBureauxDevTables();
    Db::exec('INSERT INTO panel_bureau_dev (shop_id, source, donnees, ip_hash, cree_le) VALUES (?, ?, ?, ?, NOW())',
        [$shop, $source, json_encode($d, JSON_UNESCAPED_UNICODE), $ipHash]);
    $id = (int) Db::pdo()->lastInsertId();
    $err = [];
    $clientId = null; $societeId = null; $rejoint = null;
    if (!function_exists('pclTf')) {
        $err[] = 'le relais TF Buddy n’est pas chargé';
    } elseif ($source === 'questionnaire') {
        [$etat, $clientId, $jeton, $e] = bdvCompteWebshop($shop, $d);
        $d['_compte'] = $etat;
        if ($e !== null) { $err[] = $e; }
        if ($etat === 'existant' && $clientId === null) { $err[] = 'compte webshop déjà existant (cet e-mail ou ce téléphone), pas retrouvé dans les clients du magasin : il sera invité par e-mail à la validation'; }
        if ($jeton !== null && $d['tva'] !== '') { $rejoint = bdvRejoindre($shop, $d['tva'], $jeton); }
        unset($jeton);
        if ($rejoint === null && $d['tva'] !== '') { [$societeId, $e] = bdvSociete($shop, $d); if ($e !== null) { $err[] = $e; } }
    } else {
        $r = pclTf('POST', '/shops/' . (int) $shop . '/clients', array_filter(['name' => $d['prenom'], 'surname' => $d['nom'], 'phone' => $d['tel'], 'email' => $d['email'],
            'comment' => 'Bureau en développement : ' . $d['bureau'] . ($d['fonction'] !== '' ? ' (' . $d['fonction'] . ')' : '')], static fn ($v) => $v !== ''));
        $clientId = $r['code'] >= 200 && $r['code'] < 300 ? bdvIdClient($r['corps']) : null;
        if ($clientId === null) { $err[] = 'personne non créée dans TF Buddy : ' . pclMotif($r); }
        if ($d['tva'] !== '') { [$societeId, $e] = bdvSociete($shop, $d); if ($e !== null) { $err[] = $e; } }
    }
    [$code, $texte, $eBon] = bdvBon((int) $shop, $promo, $clientId);
    if ($eBon !== null) { $err[] = 'bon : ' . $eBon; }
    Db::exec('UPDATE panel_bureau_dev SET donnees = ?, client_id = ?, societe_id = ?, bon_code = ?, bon_texte = ?, erreurs = ?, statut = ?, office_id = ?, traite_le = ? WHERE id = ?',
        [json_encode($d, JSON_UNESCAPED_UNICODE), $clientId, $societeId, $code, $texte !== null ? mb_substr($texte, 0, 255) : null, $err ? implode("\n", $err) : null,
            $rejoint !== null ? 'rejoint' : 'a_valider', $rejoint[0] ?? null, $rejoint !== null ? date('Y-m-d H:i:s') : null, $id]);
    if (function_exists('journalAdd')) {
        journalAdd('dashboard', 'bureaux', null, 'Magasin ' . $shop . ' : ' . ($rejoint !== null ? 'une personne rejoint le bureau « ' . $rejoint[1] . ' »' : 'bureau en développement « ' . $d['bureau'] . ' »')
            . ' (' . $source . ')' . ($err ? ' — ' . count($err) . ' souci(s) TF Buddy' : ''));
    }
    $l = bdvLigne(Db::row('SELECT * FROM panel_bureau_dev WHERE id = ?', [$id]) ?? []);
    return $l + ['rejoint' => $rejoint !== null ? $rejoint[1] : null];
}

/** Les vieilles demandes traitées s'effacent (les données de la personne ne restent pas au cockpit). */
function bdvPurger(): void
{
    try { Db::exec('DELETE FROM panel_bureau_dev WHERE statut <> "a_valider" AND traite_le < DATE_SUB(NOW(), INTERVAL ' . BDV_GARDE_JOURS . ' DAY)'); } catch (Throwable $e) { /* la suivante purgera */ }
}

/* ── Les routes publiques (sans session : le jeton du questionnaire est la clé) ─────────────────────────────── */

function bdvPublic(string $method, string $jeton, string $sous = ''): array
{
    ensureBureauxDevTables();
    if (!preg_match('/^[a-f0-9]{32}$/', $jeton)) { http_response_code(404); return ['error' => 'questionnaire introuvable']; }
    $q = Db::row('SELECT * FROM panel_bureau_questionnaire WHERE jeton = ?', [$jeton]);
    if ($q === null || !(int) $q['actif']) { http_response_code(404); return ['error' => 'ce questionnaire n’est plus ouvert']; }
    $shop = (string) $q['shop_id'];
    $nom = function_exists('accesNomMagasin') ? accesNomMagasin($shop) : 'Magasin ' . $shop;
    $promo = (int) ($q['promo'] ?? 0);
    if ($method === 'GET') {
        $bon = null; $bonD = null;
        if ($promo > 0 && function_exists('pmMienne')) {
            try { $p = pmMienne((int) $shop, $promo); if ($p) { $bon = trim($p['nom'] . ($p['description'] !== '' ? ' — ' . $p['description'] : '')); $bonD = ['nom' => (string) $p['nom'], 'description' => (string) ($p['description'] ?? '')]; } } catch (Throwable $e) { $bon = null; }
        }
        return ['magasin' => $nom, 'shop' => (int) $shop, 'titre' => (string) $q['titre'], 'message' => (string) ($q['message'] ?? ''), 'bon' => $bon, 'bonDetail' => $bonD];
    }
    $in = function_exists('body') ? body() : [];
    if ($sous === 'tva') { return bdvPublicTva((string) $shop, $in['tva'] ?? '', $jeton); }
    // Le piège : un champ que personne ne voit ; rempli, c'est un robot (réponse polie, rien d'enregistré).
    if (bdvTexte($in['site_web'] ?? '') !== '') { return ['ok' => true, 'bon' => null]; }
    $ip = hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $jeton);
    $n = (int) (Db::row('SELECT COUNT(*) n FROM panel_bureau_dev WHERE ip_hash = ? AND cree_le > DATE_SUB(NOW(), INTERVAL 1 HOUR)', [$ip])['n'] ?? 0);
    if ($n >= BDV_MAX_HEURE) { http_response_code(429); return ['error' => 'Trop de réponses depuis cet appareil : réessayez dans une heure.']; }
    $j = (int) (Db::row('SELECT COUNT(*) n FROM panel_bureau_dev WHERE shop_id = ? AND source = "questionnaire" AND cree_le > DATE_SUB(NOW(), INTERVAL 1 DAY)', [$shop])['n'] ?? 0);
    if ($j >= BDV_MAX_JOUR) { http_response_code(429); return ['error' => 'Le questionnaire a reçu beaucoup de réponses aujourd’hui : réessayez demain, ou appelez le magasin.']; }
    [$d, $e] = bdvNettoyer($in, true);
    if ($e) { http_response_code(422); return ['error' => 'Il manque ' . implode(', ', $e) . '.', 'manque' => $e]; }
    bdvPurger();
    $l = bdvCreer($shop, $d, 'questionnaire', $ip, $promo);
    // Le SMS au franchisé et au siège (sms_formulaires.php), après la réponse.
    if (function_exists('smsfNotifier')) { smsfNotifier((string) $shop, 'inscription', bdvSmsDonnees($d)); }
    return ['ok' => true, 'magasin' => $nom, 'bon' => $l['bon'], 'compte' => $l['compte'] ?: null, 'rejoint' => $l['rejoint'], 'bureau' => $d['bureau']];
}

/**
 * La TVA vérifiée pour le formulaire public (POST …/tva {tva}) : valide ou non, le nom et le siège, pour préremplir.
 * Rien d'autre ne sort (ni si la société est déjà cliente, ni ses contacts) ; 20 vérifications par heure et par appareil.
 */
function bdvPublicTva(string $shop, $tvaIn, string $jeton): array
{
    $tva = bdvTva($tvaIn);
    if ($tva === '') { http_response_code(422); return ['error' => 'Un numéro de TVA a la forme BE0123456789.']; }
    $f = sys_get_temp_dir() . '/cockpit-bdv-tva-' . hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $jeton);
    $t = array_values(array_filter(array_map('intval', explode(',', (string) @file_get_contents($f))), static fn ($x) => $x > time() - 3600));
    if (count($t) >= 20) { http_response_code(429); return ['error' => 'Trop de vérifications : remplissez les champs vous-même.']; }
    $t[] = time();
    @file_put_contents($f, implode(',', $t), LOCK_EX);
    if (!function_exists('pclTf')) { return ['tva' => $tva, 'verifiee' => false]; }
    $v = pclTf('POST', '/vies/lookup', ['vat_number' => $tva]);
    $c = is_array($v['corps'] ?? null) ? $v['corps'] : [];
    if (($v['code'] < 200 || $v['code'] >= 300) && $v['code'] !== 404) { return ['tva' => $tva, 'verifiee' => false]; }
    $x = is_array($c['data'] ?? null) ? $c['data'] : [];
    $txt = static fn ($k) => is_scalar($x[$k] ?? null) ? bdvTexte($x[$k], 120) : '';
    return ['tva' => $tva, 'verifiee' => true, 'valide' => !empty($c['valid']), 'societe' => $txt('name') ?: $txt('company_name'),
        'rue' => $txt('street'), 'numero' => $txt('street_number'), 'cp' => $txt('zip') ?: $txt('postal_code'), 'ville' => $txt('city')];
}

/** Le magasin d'un lien court (« ?m=2 ») : son numéro, s'il est un magasin ouvert du réseau. $magasins : [id => nom]. */
function bdvMagasinDuLien(string $id, ?array $magasins = null): ?string
{
    if (!preg_match('/^[1-9]\d{0,5}$/', $id)) { return null; }
    $magasins ??= function_exists('accesMagasins') ? accesMagasins() : [];
    return array_key_exists($id, $magasins) ? $id : null;
}

/** La route publique du lien court : le questionnaire du magasin, créé ouvert s'il n'existe pas encore. */
function bdvPublicMagasin(string $method, string $id, string $sous = ''): array
{
    $shop = bdvMagasinDuLien($id);
    if ($shop === null) { http_response_code(404); return ['error' => 'questionnaire introuvable']; }
    $q = bdvQuestionnaire($shop, true);
    return bdvPublic($method, (string) $q['jeton'], $sous);
}

/* ── Les demandes hors zone (27/11/2026) ──────────────────────────────────────────────────────────────────────
 * Sam : « la base sont les tournées webshop, et toutes les delivery interest vers TF Buddy », puis « il faut une copie
 * de toutes les demandes sur le cockpit (développement bureau) ». La demande « Ma zone n'est pas dans la liste » des deux
 * pages Livraison au bureau (la landing atelierby.be, la landing du webshop) va dans TF Buddy
 * (POST /webshop/shops/{n}/delivery-interest : code postal, commune, société, effectif, e-mail) ; le cockpit en garde une
 * copie dans panel_bureau_dev (source et statut « hors_zone »), au magasin choisi (la boutique la plus proche).
 *   POST /bureau-hors-zone {shop, cp, commune, societe, effectif, email, origine: landing|webshop, distance, tfbuddy,
 *                           request_key, langue, site_web}                                        PUBLIC
 *     - landing : la page est servie par ce serveur ; le cockpit garde la copie, puis la transmet à TF Buddy.
 *     - webshop : la page a déjà envoyé à TF Buddy (depuis l'adresse du visiteur) ; elle envoie la copie par
 *       navigator.sendBeacon (text/plain, réponse jamais lue : aucune origine à autoriser), avec `tfbuddy` = ok | refus.
 *     Le même request_key reçu deux fois (un nouvel essai) met à jour la même copie.
 *   POST /dashboard/bureaux-dev/renvoyer {shop, id}     une copie que TF Buddy n'a pas reçue, renvoyée (même request_key)
 *   POST /dashboard/bureaux-dev/effacer {shop, id}      la copie effacée du cockpit (l'original reste dans TF Buddy)
 *   POST /dashboard/bureaux-dev/reprendre {shop, id, office_id}   « Créer le bureau » : le bureau créé par l'assistant
 *                                                       « Ajouter un bureau » ; la demande hors zone passe « reprise »
 *   GET  /dashboard/bureaux-dev/tournees?shop=          les tournées que le webshop publie pour ce magasin (« ce que
 *                                                       voient vos clients » sur les deux pages)
 * Une copie est traitée dès son arrivée (traite_le) : comme toute demande traitée, elle s'efface après 90 jours.
 */
const BDV_HZ_MAX_HEURE = 5;
/** Au plus tant de demandes hors zone par jour et par magasin (la route est publique : il faut un plafond). */
const BDV_HZ_MAX_JOUR = 60;

/** Une demande hors zone rendue propre : [données, ce qui manque]. Les noms du webshop (postalCode, city…) sont admis. */
function bdvHorsZoneNettoyer(array $in): array
{
    $cp = trim(preg_replace('/[^0-9A-Z -]+/', '', strtoupper(bdvTexte($in['cp'] ?? $in['postalCode'] ?? '', 20))));
    $eff = (int) ($in['effectif'] ?? $in['headcount'] ?? 0);
    $dist = isset($in['distance']) && is_numeric($in['distance']) ? round(max(0.0, min(1000.0, (float) $in['distance'])), 1) : null;
    $cle = (string) ($in['request_key'] ?? '');
    $d = [
        'cp' => $cp, 'ville' => bdvTexte($in['commune'] ?? $in['city'] ?? '', 80), 'societe' => bdvTexte($in['societe'] ?? $in['company'] ?? '', 160),
        'personnes' => $eff >= 1 && $eff <= 100000 ? $eff : 0, 'email' => strtolower(bdvTexte($in['email'] ?? '', 160)),
        'origine' => bdvChoix($in['origine'] ?? '', ['landing', 'webshop'], 'landing'), 'distance' => $dist,
        'langue' => bdvChoix($in['langue'] ?? 'fr', ['fr', 'nl', 'en', 'pl'], 'fr'),
        // la clé d'un envoi : des chiffres et des lettres seulement (elle se cherche dans les données, sans joker possible)
        'request_key' => preg_match('/^[A-Za-z0-9]{8,64}$/', $cle) ? $cle : bin2hex(random_bytes(16)),
        '_tfbuddy' => bdvChoix($in['tfbuddy'] ?? '', ['ok', 'refus']),
    ];
    $e = [];
    if ($d['cp'] === '') { $e[] = 'le code postal'; }
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) { $e[] = 'un e-mail valide'; }
    return [$d, $e];
}

/** Le corps de POST /webshop/shops/{n}/delivery-interest, le même que celui de la landing du webshop. */
function bdvHorsZoneCorpsTfb(array $d): array
{
    return ['request_key' => (string) $d['request_key'], 'postalCode' => (string) $d['cp'], 'city' => (string) ($d['ville'] ?? ''),
        'company' => (string) ($d['societe'] ?? ''), 'headcount' => (int) ($d['personnes'] ?? 0) > 0 ? (int) $d['personnes'] : null, 'email' => (string) $d['email']];
}

/** La réponse de TF Buddy lue : [ok | refus, motif ou null]. Reçue = 2xx et `saved` qui n'est pas faux. */
function bdvHorsZoneLireTfb(int $code, $corps): array
{
    if ($code >= 200 && $code < 300 && !(is_array($corps) && array_key_exists('saved', $corps) && $corps['saved'] !== true)) { return ['ok', null]; }
    if ($code === 0) { return ['refus', 'TF Buddy ne répond pas']; }
    // le code de TF Buddy (DELIVERY_INTEREST_RATE_LIMIT arrive dans `description`, comme le lit la landing du webshop)
    $c = is_array($corps) ? bdvTexte($corps['description'] ?? $corps['code'] ?? $corps['error'] ?? $corps['message'] ?? '', 80) : '';
    return ['refus', 'TF Buddy n’a pas pris la demande (HTTP ' . $code . ($c !== '' ? ' ' . $c : '') . ')'];
}

function bdvHorsZoneTfb(string $shop, array $d): array
{
    if (!function_exists('tfbmPost')) { return ['refus', 'le relais TF Buddy n’est pas chargé']; }
    [$c, $r] = tfbmPost('/webshop/shops/' . (int) $shop . '/delivery-interest', bdvHorsZoneCorpsTfb($d));
    return bdvHorsZoneLireTfb((int) $c, $r);
}

/** Ce que le SMS d'un formulaire dit du prospect (sms_formulaires.php) : sa société (ou son bureau), son lieu, son effectif ; jamais son e-mail ni son téléphone. */
function bdvSmsDonnees(array $d): array
{
    return ['nom' => (string) (($d['bureau'] ?? '') !== '' ? $d['bureau'] : ($d['societe'] ?? '')), 'cp' => (string) ($d['cp'] ?? ''),
        'ville' => (string) ($d['ville'] ?? ''), 'personnes' => (int) ($d['personnes'] ?? 0)];
}

/** La copie gardée (ou mise à jour, même request_key), puis, depuis la landing, l'envoi à TF Buddy. Rend la ligne. */
function bdvHorsZoneEnregistrer(string $shop, array $d, string $ipHash): array
{
    $motif = null;
    if ($d['origine'] === 'landing') {
        [$d['_tfbuddy'], $motif] = bdvHorsZoneTfb($shop, $d);
    } elseif ($d['_tfbuddy'] !== 'ok') {
        $d['_tfbuddy'] = 'refus';
        $motif = 'la page du webshop n’a pas pu la remettre à TF Buddy';
    }
    // Seule une copie encore ouverte se met à jour : une copie reprise garde sa trace et son magasin, un nouvel envoi
    // arrive alors comme une nouvelle demande ouverte.
    $deja = Db::row('SELECT id FROM panel_bureau_dev WHERE source = "hors_zone" AND statut = "hors_zone" AND donnees LIKE ? AND cree_le > DATE_SUB(NOW(), INTERVAL 1 DAY) ORDER BY id DESC LIMIT 1',
        ['%"request_key":"' . $d['request_key'] . '"%']);
    $json = json_encode($d, JSON_UNESCAPED_UNICODE);
    if ($deja !== null) {
        $id = (int) $deja['id'];
        Db::exec('UPDATE panel_bureau_dev SET shop_id = ?, donnees = ?, erreurs = ?, traite_le = NOW() WHERE id = ?', [$shop, $json, $motif, $id]);
    } else {
        Db::exec('INSERT INTO panel_bureau_dev (shop_id, source, statut, donnees, erreurs, ip_hash, cree_le, traite_le) VALUES (?, "hors_zone", "hors_zone", ?, ?, ?, NOW(), NOW())',
            [$shop, $json, $motif, $ipHash]);
        $id = (int) Db::pdo()->lastInsertId();
        // Le SMS au franchisé et au siège (sms_formulaires.php), à la première arrivée seulement (pas à un nouvel essai).
        if (function_exists('smsfNotifier')) { smsfNotifier($shop, 'hors_zone', bdvSmsDonnees($d)); }
        if (function_exists('journalAdd')) {
            journalAdd('dashboard', 'bureaux', null, 'Magasin ' . $shop . ' : demande hors zone (' . $d['cp'] . ($d['ville'] !== '' ? ' ' . $d['ville'] : '') . ', '
                . ($d['origine'] === 'webshop' ? 'landing du webshop' : 'landing atelierby.be') . ') — TF Buddy : ' . ($d['_tfbuddy'] === 'ok' ? 'reçue' : 'pas reçue'));
        }
    }
    return bdvLigne(Db::row('SELECT * FROM panel_bureau_dev WHERE id = ?', [$id]) ?? []);
}

/** POST /bureau-hors-zone (PUBLIC) : la copie d'une demande hors zone, et son envoi à TF Buddy depuis la landing. */
function bdvPublicHorsZone(): array
{
    ensureBureauxDevTables();
    $in = function_exists('body') ? body() : [];
    // Le piège : un champ que personne ne voit ; rempli, c'est un robot (réponse polie, rien d'enregistré).
    if (bdvTexte($in['site_web'] ?? '') !== '') { return ['ok' => true, 'saved' => true]; }
    $shop = bdvMagasinDuLien((string) ($in['shop'] ?? ''));
    if ($shop === null) { http_response_code(422); return ['error' => 'Choisissez la boutique la plus proche.', 'manque' => ['la boutique']]; }
    [$d, $e] = bdvHorsZoneNettoyer($in);
    if ($e) { http_response_code(422); return ['error' => 'Il manque ' . implode(', ', $e) . '.', 'manque' => $e]; }
    $ip = hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '') . '|hors_zone');
    $n = (int) (Db::row('SELECT COUNT(*) n FROM panel_bureau_dev WHERE ip_hash = ? AND cree_le > DATE_SUB(NOW(), INTERVAL 1 HOUR)', [$ip])['n'] ?? 0);
    if ($n >= BDV_HZ_MAX_HEURE) { http_response_code(429); return ['error' => 'Trop de demandes depuis cet appareil : réessayez dans une heure.']; }
    $j = (int) (Db::row('SELECT COUNT(*) n FROM panel_bureau_dev WHERE shop_id = ? AND source = "hors_zone" AND cree_le > DATE_SUB(NOW(), INTERVAL 1 DAY)', [$shop])['n'] ?? 0);
    if ($j >= BDV_HZ_MAX_JOUR) { http_response_code(429); return ['error' => 'Beaucoup de demandes aujourd’hui : réessayez demain, ou appelez la boutique.']; }
    bdvPurger();
    $l = bdvHorsZoneEnregistrer($shop, $d, $ip);
    $nom = function_exists('accesNomMagasin') ? accesNomMagasin($shop) : 'Magasin ' . $shop;
    // La demande est gardée : la boutique la voit même si TF Buddy ne l'a pas prise (elle la renvoie du dashboard).
    return ['ok' => true, 'saved' => true, 'magasin' => $nom, 'shop' => (int) $shop, 'tfbuddy' => (string) ($l['d']['_tfbuddy'] ?? '')];
}

/** Une lecture publique de TF Buddy (les routes /webshop/… n'attendent aucun jeton) : [code, corps]. */
function bdvTfGet(string $chemin): array
{
    if (!class_exists('PanelApi')) { return [0, null]; }
    $ch = curl_init(PanelApi::config()['base'] . $chemin);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$raw === false ? 0 : $code, $raw === false ? null : json_decode((string) $raw, true)];
}

/**
 * Une tournée publiée, telle que la montrent les deux landings : la liste (GET …/delivery-zones : id, tour, zoneSecondary,
 * zonePrincipal) et son détail (GET …/delivery-zones/{id} : jours 1–7, livraison de… à…, heure limite, préavis, créneaux).
 */
function bdvTourneeLigne(array $t, ?array $m): array
{
    $hm = static fn ($v) => is_string($v) && preg_match('/^\d{2}:\d{2}/', $v) ? substr($v, 0, 5) : '';
    $h = $m['delivery_cutoff_hour'] ?? null;
    return [
        'id' => (int) ($t['id'] ?? 0), 'nom' => bdvTexte($t['tour'] ?? '', 80), 'zone' => bdvTexte($t['zoneSecondary'] ?? '', 160),
        'principale' => bdvTexte($t['zonePrincipal'] ?? '', 120), 'detail' => $m !== null,
        'jours' => array_values(array_unique(array_filter(array_map('intval', (array) ($m['days'] ?? [])), static fn ($j) => $j >= 1 && $j <= 7))),
        'de' => $hm($m['delivery_hours_start'] ?? ''), 'a' => $hm($m['delivery_hours_end'] ?? ''),
        'limite' => $h !== null && $h !== '' && is_numeric($h) ? sprintf('%02d:%02d', (int) $h, (int) ($m['delivery_cutoff_minute'] ?? 0)) : '',
        'preavis' => max(0, (int) ($m['delivery_lead_hours'] ?? 0)),
        'creneaux' => array_values(array_filter(array_map(static fn ($s) => bdvTexte($s, 40), (array) ($m['slots'] ?? [])))),
    ];
}

function ep_bureaux_dev_tournees(): array
{
    $shop = bdvShop();
    if ($shop === '') { http_response_code(400); return ['error' => 'shop manquant']; }
    [$c, $z] = bdvTfGet('/webshop/shops/' . (int) $shop . '/delivery-zones');
    if ($c < 200 || $c >= 300 || !is_array($z)) {
        return ['ok' => false, 'motif' => $c === 0 ? 'TF Buddy ne répond pas' : 'TF Buddy ne donne pas les tournées (HTTP ' . $c . ')', 'tournees' => []];
    }
    $out = [];
    foreach (array_slice(array_values(array_filter($z, 'is_array')), 0, 20) as $t) {
        if ((int) ($t['id'] ?? 0) <= 0) { continue; }
        [$c2, $m] = bdvTfGet('/webshop/shops/' . (int) $shop . '/delivery-zones/' . (int) $t['id']);
        $out[] = bdvTourneeLigne($t, $c2 >= 200 && $c2 < 300 && is_array($m) ? $m : null);
    }
    return ['ok' => true, 'tournees' => $out];
}

function wr_bureaux_dev_renvoyer(): array
{
    $b = body();
    $shop = bdvShop($b);
    $r = bdvDemande($shop, (int) ($b['id'] ?? 0));
    if ($r === null || $r['source'] !== 'hors_zone') { http_response_code(404); return ['error' => 'demande hors zone introuvable']; }
    $d = json_decode((string) $r['donnees'], true) ?: [];
    if (($d['_tfbuddy'] ?? '') === 'ok') { return ['ok' => true, 'tfbuddy' => 'ok']; }
    [$etat, $motif] = bdvHorsZoneTfb($shop, $d);
    $d['_tfbuddy'] = $etat;
    Db::exec('UPDATE panel_bureau_dev SET donnees = ?, erreurs = ?, traite_le = NOW() WHERE id = ?', [json_encode($d, JSON_UNESCAPED_UNICODE), $motif, (int) $r['id']]);
    if ($etat !== 'ok') { http_response_code(502); return ['error' => ucfirst((string) $motif) . '.']; }
    return ['ok' => true, 'tfbuddy' => 'ok'];
}

/**
 * « Créer le bureau » depuis une demande hors zone (27/11/2026, Sam : « deux actions, Créer le bureau et la poubelle »,
 * puis « la création du bureau doit être cet assistant : Ajouter un bureau ») : une fois le bureau créé dans TF Buddy par
 * l'assistant, la demande hors zone encore ouverte passe « reprise », avec le n° du bureau. Rend faux si elle n'est pas
 * (ou plus) une demande hors zone ouverte de ce magasin : rien ne bouge (l'UPDATE re-teste le statut).
 */
function bdvHorsZoneReprendre(string $shop, int $hzId, int $officeId): bool
{
    $r = bdvDemande($shop, $hzId);
    if ($r === null || $r['source'] !== 'hors_zone' || $r['statut'] !== 'hors_zone') { return false; }
    return Db::exec('UPDATE panel_bureau_dev SET statut = "reprise", office_id = ?, traite_le = NOW() WHERE id = ? AND shop_id = ? AND statut = "hors_zone"',
        [$officeId, (int) $r['id'], $shop]) > 0;
}

/** POST /dashboard/bureaux-dev/reprendre {shop, id, office_id} : le bureau créé par l'assistant, la demande hors zone reprise. */
function wr_bureaux_dev_reprendre(): array
{
    $b = body();
    $shop = bdvShop($b);
    $office = (int) ($b['office_id'] ?? 0);
    if ($office <= 0) { http_response_code(422); return ['error' => 'le numéro du bureau créé manque']; }
    if (!bdvHorsZoneReprendre($shop, (int) ($b['id'] ?? 0), $office)) { http_response_code(404); return ['error' => 'demande hors zone introuvable ou déjà reprise']; }
    if (function_exists('journalAdd')) { journalAdd('dashboard', 'bureaux', null, 'Magasin ' . $shop . ' : demande hors zone n° ' . (int) $b['id'] . ' reprise en bureau n° ' . $office); }
    return ['ok' => true, 'officeId' => $office];
}

/** La poubelle : la copie d'une demande hors zone effacée du cockpit ; l'original reste dans TF Buddy (aucune route pour l'y effacer). */
function wr_bureaux_dev_effacer(): array
{
    $b = body();
    $shop = bdvShop($b);
    $r = bdvDemande($shop, (int) ($b['id'] ?? 0));
    if ($r === null || $r['source'] !== 'hors_zone') { http_response_code(404); return ['error' => 'demande hors zone introuvable']; }
    Db::exec('DELETE FROM panel_bureau_dev WHERE id = ? AND shop_id = ? AND source = "hors_zone"', [(int) $r['id'], $shop]);
    if (function_exists('journalAdd')) {
        $d = json_decode((string) $r['donnees'], true) ?: [];
        journalAdd('dashboard', 'bureaux', null, 'Magasin ' . $shop . ' : demande hors zone effacée du cockpit (' . trim(($d['cp'] ?? '') . ' ' . ($d['ville'] ?? '')) . ')');
    }
    return ['ok' => true];
}

/* ── Les demandes hors zone, un seul endroit (03/12/2026, audit des doublons, doublon 2) ──────────────────────────
 * Sam : « Un seul endroit : Livraison ». La même demande était à deux endroits : la copie du cockpit dans Livraison ›
 * Bureaux, l'original de TF Buddy dans Boutique en ligne › Demandes de livraison (avec son statut de traitement).
 * L'onglet de la Boutique est retiré ; Livraison › Bureaux lit l'original (`/panel/shops/{s}/webshop-delivery-interests`,
 * le compte TF Buddy du magasin seul, et le bon) et y écrit le statut. La copie du cockpit ne garde que ce que TF Buddy
 * n'a pas : la page d'origine, la distance, « pas reçue » (Renvoyer) et la reprise en bureau. Le statut est celui de TF
 * Buddy, un seul : Nouvelle, En analyse, Contacté, Clôturée ; « Créer le bureau » clôture l'original.
 *
 *   GET  /dashboard/bureaux-dev/hors-zone?shop=            les demandes, l'original et la copie réunis
 *   POST /dashboard/bureaux-dev/hors-zone/statut {shop, id, statut}   le statut de l'original, dans TF Buddy
 */

/** La copie du cockpit, réduite à ce que la liste montre (jamais les données brutes ni la clé d'envoi). */
function bdvHorsZoneCopie(array $x): array
{
    $d = is_array($x['d'] ?? null) ? $x['d'] : [];
    return ['id' => (int) $x['id'], 'origine' => in_array($d['origine'] ?? '', ['landing', 'webshop'], true) ? $d['origine'] : null,
        'distance' => isset($d['distance']) && is_numeric($d['distance']) ? (float) $d['distance'] : null,
        'recue' => ($d['_tfbuddy'] ?? '') === 'ok', 'erreurs' => array_values((array) ($x['erreurs'] ?? [])),
        'statut' => (string) ($x['statut'] ?? 'hors_zone'), 'officeId' => $x['officeId'] ?? null];
}

/**
 * L'original et la copie réunis (sans base ni réseau : testé). `$orig` : les demandes de TF Buddy (btqDemandesDe), null
 * si elles ne se lisent pas ; `$copies` : les copies du cockpit (bdvLigne, source hors_zone). Une copie va à l'original
 * de même e-mail et même code postal, le plus proche dans le temps, chaque original au plus une fois. Une ligne est
 * ouverte tant que l'original n'est pas clôturé et que la copie n'est pas reprise. Rend les lignes, les plus récentes d'abord.
 */
function bdvHorsZoneFusion(?array $orig, array $copies): array
{
    $cle = static fn (string $e, string $cp): string => mb_strtolower(trim($e)) . '|' . preg_replace('/\s+/', '', strtoupper($cp));
    $t = static fn (?string $s): int => $s ? (int) strtotime($s) : 0;
    $pris = [];
    $lignes = [];
    $parCle = [];
    foreach ($orig ?? [] as $i => $o) { $parCle[$cle((string) $o['email'], (string) $o['cp'])][] = $i; }
    // Les copies les plus récentes d'abord : chacune prend l'original libre le plus proche.
    usort($copies, static fn ($a, $b) => strcmp((string) $b['le'], (string) $a['le']) ?: $b['id'] <=> $a['id']);
    $copieDe = [];
    foreach ($copies as $c) {
        $best = null;
        foreach ($parCle[$cle((string) $c['email'], (string) $c['cp'])] ?? [] as $i) {
            if (isset($pris[$i])) { continue; }
            $ecart = abs($t($orig[$i]['recue']) - $t($c['le']));
            if ($best === null || $ecart < $best[1]) { $best = [$i, $ecart]; }
        }
        if ($best !== null) { $pris[$best[0]] = true; $copieDe[$best[0]] = $c; }
        else { $lignes[] = ['tfb' => null, 'copie' => bdvHorsZoneCopie($c), 'cp' => (string) $c['cp'], 'ville' => (string) $c['ville'], 'societe' => (string) $c['societe'],
            'personnes' => (int) $c['personnes'] > 0 ? (int) $c['personnes'] : null, 'email' => (string) $c['email'], 'le' => (string) $c['le']]; }
    }
    foreach ($orig ?? [] as $i => $o) {
        $c = $copieDe[$i] ?? null;
        $lignes[] = ['tfb' => ['id' => (int) $o['id'], 'statut' => (string) $o['statut'], 'mail' => $o['mail'] ?? null],
            'copie' => $c !== null ? bdvHorsZoneCopie($c) : null, 'cp' => (string) $o['cp'], 'ville' => (string) ($o['ville'] !== '' ? $o['ville'] : ($c['ville'] ?? '')),
            'societe' => (string) ($o['societe'] !== '' ? $o['societe'] : ($c['societe'] ?? '')), 'personnes' => $o['personnes'] ?? ($c !== null && (int) $c['personnes'] > 0 ? (int) $c['personnes'] : null),
            'email' => (string) $o['email'], 'le' => (string) ($c['le'] ?? $o['recue'] ?? '')];
    }
    foreach ($lignes as &$l) {
        $l['ouverte'] = !(($l['tfb']['statut'] ?? '') === 'closed' || ($l['copie']['statut'] ?? '') === 'reprise');
    }
    unset($l);
    usort($lignes, static fn ($a, $b) => strcmp($b['le'], $a['le']) ?: (($b['tfb']['id'] ?? 0) <=> ($a['tfb']['id'] ?? 0)) ?: (($b['copie']['id'] ?? 0) <=> ($a['copie']['id'] ?? 0)));
    return $lignes;
}

/** Les originaux de TF Buddy : ['etat' => ok | sans | refus | erreur, 'liste' => …|null, 'texte' => …]. Jamais de code HTTP posé : la copie se lit quand même. */
function bdvInteretsTfb(int $shop): array
{
    if (!function_exists('btqMagasin') || !function_exists('btqBonMagasin')) { return ['etat' => 'sans', 'liste' => null, 'texte' => 'Le relais de la Boutique en ligne n’est pas chargé.']; }
    $code = http_response_code();
    $refus = btqBonMagasin($shop, 'le statut des demandes hors zone');
    if ($refus !== null) {
        if (is_int($code)) { http_response_code($code); }
        return ['etat' => function_exists('tfbmJeton') && tfbmJeton() !== null ? 'refus' : 'sans', 'liste' => null, 'texte' => (string) $refus['texte']];
    }
    $r = btqMagasin('GET', btqChemin($shop, 'webshop-delivery-interests'));
    if (!btqOk($r)) { return ['etat' => 'erreur', 'liste' => null, 'texte' => 'TF Buddy ne donne pas les demandes de livraison' . ($r !== null ? ' (HTTP ' . (int) $r['code'] . ')' : '') . '.']; }
    return ['etat' => 'ok', 'liste' => btqDemandesDe($r['corps']), 'texte' => ''];
}

function ep_bureaux_dev_hors_zone(): array
{
    $shop = bdvShop();
    if ($shop === '') { http_response_code(400); return ['error' => 'shop manquant']; }
    ensureBureauxDevTables();
    $copies = array_map('bdvLigne', Db::rows('SELECT * FROM panel_bureau_dev WHERE shop_id = ? AND source = "hors_zone" ORDER BY id DESC LIMIT 200', [$shop]));
    $T = bdvInteretsTfb((int) $shop);
    $L = bdvHorsZoneFusion($T['liste'], $copies);
    $n = ['ouvertes' => count(array_filter($L, static fn ($l) => $l['ouverte']))];
    return ['ok' => true, 'shop' => $shop, 'tfbuddy' => $T['etat'], 'texte' => $T['texte'], 'lignes' => $L, 'nombre' => $n,
        'statuts' => defined('BTQ_STATUTS') ? array_map(static fn ($k, $v) => ['cle' => $k, 'nom' => $v], array_keys(BTQ_STATUTS), BTQ_STATUTS) : []];
}

/** Le statut de l'original, dans TF Buddy : le compte du magasin, et le bon. */
function wr_bureaux_dev_hors_zone_statut(): array
{
    $b = body();
    $shop = (int) bdvShop($b);
    if ($shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    if (!function_exists('wr_boutique_demande')) { http_response_code(503); return ['error' => 'Le relais de la Boutique en ligne n’est pas chargé.']; }
    if (($refus = btqBonMagasin($shop, 'le statut des demandes hors zone')) !== null) { return $refus; }
    $r = wr_boutique_demande($b, $shop);
    if (!empty($r['ok']) && function_exists('journalAdd')) { journalAdd('dashboard', 'bureaux', null, 'Magasin ' . $shop . ' : demande hors zone n° ' . (int) $r['id'] . ' de TF Buddy — ' . mb_strtolower(BTQ_STATUTS[$r['statut']])); }
    return $r;
}

/* ── Les routes du dashboard ────────────────────────────────────────────────────────────────────────────────── */

function bdvShop(?array $b = null): string
{
    $s = (string) ($b !== null ? ($b['shop'] ?? '') : ($_GET['shop'] ?? ''));
    return preg_match('/^\d{1,6}$/', $s) ? $s : '';
}

/** Les magasins dont le générateur de liens peut donner le lien : tous pour le siège (ou l'accès ouvert), aucun sinon (le sien suffit). */
function bdvMagasinsDuLien(): array
{
    if (!function_exists('accesMagasins')) { return []; }
    $siege = (function_exists('accesMode') && accesMode() === 'ouvert') || (function_exists('accesIdentite') && (accesIdentite()['role'] ?? '') === 'siege');
    if (!$siege) { return []; }
    $l = [];
    foreach (accesMagasins() as $id => $nom) { $l[] = ['id' => (string) $id, 'nom' => (string) $nom]; }
    return $l;
}

function ep_bureaux_dev(): array
{
    $shop = bdvShop();
    if ($shop === '') { http_response_code(400); return ['error' => 'shop manquant']; }
    $q = bdvQuestionnaire($shop, true);
    $rows = Db::rows('SELECT * FROM panel_bureau_dev WHERE shop_id = ? ORDER BY statut = "a_valider" DESC, id DESC LIMIT 200', [$shop]);
    return ['shop' => $shop, 'demandes' => array_map('bdvLigne', $rows),
        'questionnaire' => ['actif' => (bool) (int) $q['actif'], 'jeton' => (string) $q['jeton'], 'promo' => $q['promo'] !== null ? (int) $q['promo'] : null,
            'titre' => (string) $q['titre'], 'message' => (string) ($q['message'] ?? '')],
        'promos' => bdvPromosABon((int) $shop), 'lienCourt' => bdvMagasinDuLien($shop), 'magasins' => bdvMagasinsDuLien()];
}

/**
 * Les demandes d'un magasin et l'état de son formulaire, SANS RIEN CRÉER (le rapport du Spécialiste vente,
 * assistant_rapports.php, 05/12/2026) : ep_bureaux_dev ouvre le formulaire d'un magasin qui n'en a pas, un rapport ne le
 * doit pas. `questionnaire` : null si le magasin n'a jamais ouvert sa page Bureaux.
 */
function bdvLecture(string $shop): array
{
    $q = bdvQuestionnaire($shop);
    $rows = Db::rows('SELECT * FROM panel_bureau_dev WHERE shop_id = ? ORDER BY statut = "a_valider" DESC, id DESC LIMIT 200', [$shop]);
    return ['demandes' => array_map('bdvLigne', $rows),
        'questionnaire' => $q !== null ? ['actif' => (bool) (int) $q['actif'], 'promo' => $q['promo'] !== null ? (int) $q['promo'] : null] : null];
}

function wr_bureaux_dev_creer(): array
{
    $b = body();
    $shop = bdvShop($b);
    if ($shop === '') { http_response_code(400); return ['error' => 'shop manquant']; }
    [$d, $e] = bdvNettoyer(is_array($b['donnees'] ?? null) ? $b['donnees'] : [], false);
    if ($e) { http_response_code(422); return ['error' => 'Il manque ' . implode(', ', $e) . '.']; }
    $q = bdvQuestionnaire($shop, true);
    $promo = !empty($b['bon']) ? (int) ($q['promo'] ?? 0) : 0;
    return ['ok' => true, 'demande' => bdvCreer($shop, $d, 'dashboard', '', $promo)];
}

function wr_bureaux_dev_questionnaire(): array
{
    $b = body();
    $shop = bdvShop($b);
    if ($shop === '') { http_response_code(400); return ['error' => 'shop manquant']; }
    bdvQuestionnaire($shop, true);
    $promo = isset($b['promo']) && (int) $b['promo'] > 0 ? (int) $b['promo'] : null;
    if ($promo !== null && !in_array($promo, array_column(bdvPromosABon((int) $shop), 'id'), true)) { http_response_code(422); return ['error' => 'cette promotion n’a pas de bon dans ce magasin']; }
    Db::exec('UPDATE panel_bureau_questionnaire SET actif = ?, promo = ?, titre = ?, message = ?, maj_le = NOW() WHERE shop_id = ?',
        [!empty($b['actif']) ? 1 : 0, $promo, bdvTexte($b['titre'] ?? '', 120) ?: 'Du frais au bureau', bdvTexte($b['message'] ?? '', 600), $shop]);
    if (!empty($b['regenerer'])) { Db::exec('UPDATE panel_bureau_questionnaire SET jeton = ? WHERE shop_id = ?', [bin2hex(random_bytes(16)), $shop]); }
    return ['ok' => true] + ep_bureaux_dev_pour($shop);
}

function ep_bureaux_dev_pour(string $shop): array
{
    $_GET['shop'] = $shop;
    return ep_bureaux_dev();
}

function bdvDemande(string $shop, int $id): ?array
{
    ensureBureauxDevTables();
    return Db::row('SELECT * FROM panel_bureau_dev WHERE id = ? AND shop_id = ?', [$id, $shop]);
}

/**
 * Le corps de POST /panel/shops/{s}/offices/onboard depuis une demande (schéma de TF Buddy, 26/11/2026) : le bureau
 * (facturation `company` ou `person`, secteur, remise à la livraison, créneau, jours, logo), le contact, le site, les
 * services, les collègues (invités par e-mail : send_membership) ; la personne elle-même dans `staff` si son id de client
 * n'est pas connu (son compte existait ailleurs). `request_key` : une validation rejouée ne crée pas un second bureau.
 */
function bdvCorpsOnboard(array $d, string $nom, string $tva, int $societeId, string $statut, ?int $route, ?int $clientId, int $id): array
{
    $personne = trim(($d['prenom'] ?? '') . ' ' . ($d['nom'] ?? ''));
    $staff = array_map(static fn ($c) => ['name' => (string) ($c['nom'] ?? '') ?: (string) $c['email'], 'email' => (string) $c['email']], (array) ($d['collegues'] ?? []));
    if ($clientId === null && ($d['email'] ?? '') !== '') { array_unshift($staff, ['name' => $personne, 'email' => (string) $d['email']]); }
    $notes = implode(' · ', array_filter([($d['remarque'] ?? '') !== '' ? (string) $d['remarque'] : '', ($d['personnes'] ?? 0) > 0 ? $d['personnes'] . ' personnes sur place' : '',
        ($d['bonCommande'] ?? '') !== '' ? 'bon de commande : ' . $d['bonCommande'] : '']));
    return [
        'office' => array_filter(['id_company_client' => $societeId, 'name' => $nom, 'tax_number' => $tva, 'status' => $statut,
            'billing_mode' => ($d['paiement'] ?? 'person') === 'company' ? 'company' : 'person', 'show_prices' => true,
            'segment' => ($d['secteur'] ?? '') !== '' ? $d['secteur'] : null, 'delivery_validation' => ($d['remise'] ?? '') !== '' ? $d['remise'] : null,
            'delivery_window_start' => ($d['de'] ?? '') !== '' ? $d['de'] : null, 'delivery_window_end' => ($d['a'] ?? '') !== '' ? $d['a'] : null,
            'delivery_days' => ($d['jours'] ?? []) ?: [1, 2, 3, 4, 5], 'contact_person' => $personne, 'contact_email' => (string) ($d['email'] ?? ''),
            'logo_data_url' => ($d['logo'] ?? '') !== '' ? $d['logo'] : null], static fn ($v) => $v !== null),
        'contact' => ['name' => $personne, 'email' => (string) ($d['email'] ?? ''), 'phone' => bdvE164((string) ($d['tel'] ?? ''), (string) ($d['pays'] ?? 'BE')), 'function' => (string) ($d['fonction'] ?? ''), 'role' => 'contact'],
        'sites' => ($d['adresse'] ?? '') !== '' ? [array_filter(['name' => $nom, 'address' => (string) $d['adresse'], 'postal_code' => (string) ($d['cp'] ?? ''), 'city' => (string) ($d['ville'] ?? ''),
            'country' => (string) ($d['pays'] ?? 'BE'), 'building' => (string) ($d['batiment'] ?? ''), 'floor' => (string) ($d['etage'] ?? ''), 'notes' => $notes,
            'route_id' => $route, 'is_default' => true, 'active' => true], static fn ($v) => $v !== null && $v !== '')] : [],
        'departments' => array_map(static fn ($n) => ['name' => (string) $n, 'active' => true], (array) ($d['services'] ?? [])),
        'staff' => $staff, 'voucher_ids' => [], 'request_key' => 'bdv-' . $id, 'send_summary' => false, 'send_membership' => $staff !== [], 'locale' => (string) ($d['langue'] ?? 'fr'),
    ];
}

/**
 * Valider une demande : le bureau créé dans TF Buddy (POST /panel/shops/{s}/offices/onboard), avec la société (créée
 * ici si la TVA arrive à la validation : bdvSocieteMagasin), le contact, le site, puis la personne reliée (members). Le
 * compte TF Buddy du magasin doit être connecté : ces routes n'ouvrent qu'à lui, et lui seul écrit ici.
 */
function wr_bureaux_dev_valider(): array
{
    $b = body();
    $shop = bdvShop($b);
    $r = bdvDemande($shop, (int) ($b['id'] ?? 0));
    if ($r === null) { http_response_code(404); return ['error' => 'demande introuvable']; }
    if ($r['statut'] !== 'a_valider') { http_response_code(409); return ['error' => 'cette demande est déjà traitée']; }
    // Le bureau se crée avec le compte TF Buddy du magasin seul, et le bon (05/12/2026, audit complet, part 6, A1) : contrôlé
    // avant toute écriture, la société comprise ; le compte du cockpit n'essaie plus à sa place.
    if (($x = tfaBonMagasin((int) $shop, 'la création d’un bureau')) !== null) { return $x; }
    $d = json_decode((string) $r['donnees'], true) ?: [];
    $statut = ($b['statut'] ?? '') === 'pending' ? 'pending' : 'active';
    $nom = bdvTexte($b['nom'] ?? '') ?: (string) ($d['bureau'] ?? $d['societe'] ?? 'Bureau');
    $tva = bdvTva($b['tva'] ?? '') ?: (string) ($d['tva'] ?? '');
    $societeId = $r['societe_id'] !== null ? (int) $r['societe_id'] : null;
    if ($societeId === null) {
        if ($tva === '') { http_response_code(422); return ['error' => 'TF Buddy demande une société B2B pour créer un bureau : donnez son numéro de TVA.']; }
        // Décision 20 (audit complet du 05/12/2026) : la société avec le compte du magasin seul, par les routes B2B du panel ;
        // le questionnaire public, lui, garde bdvSociete et les comptes du cockpit.
        [$societeId, $x] = bdvSocieteMagasin((int) $shop, $tva);
        if ($societeId === null) { return $x; }
        Db::exec('UPDATE panel_bureau_dev SET societe_id = ? WHERE id = ?', [$societeId, (int) $r['id']]);
    }
    $route = isset($b['route_id']) && (int) $b['route_id'] > 0 ? (int) $b['route_id'] : null;
    $corps = bdvCorpsOnboard($d, $nom, $tva, (int) $societeId, $statut, $route, $r['client_id'] !== null ? (int) $r['client_id'] : null, (int) $r['id']);
    [$okW, $w] = tfaEcrireMagasin('POST', '/panel/shops/' . (int) $shop . '/offices/onboard', $corps);
    if (!$okW) {
        // Sans réponse (05/12/2026, audit complet, part 6, B11) : le bureau a pu être créé ; rien n'est renvoyé d'ici.
        if (!empty($w['incertain'])) { http_response_code(504); return ['ok' => false, 'incertain' => true, 'error' => 'TF Buddy n’a pas répondu : issue incertaine. Relisez les bureaux avant de recommencer (rien n’est renvoyé d’ici).']; }
        if (!empty($w['magasinExpire'])) { return tfaRefusMagasin('La session TF Buddy du magasin a expiré : reconnectez-vous, puis validez.') + ['magasinExpire' => true]; }
        http_response_code($w['refus'] ? 403 : 502);
        return ['error' => $w['refus'] ? 'Le bureau se crée avec le compte TF Buddy du magasin : connectez-le (Clients, en haut à droite), puis validez.' : 'TF Buddy refuse le bureau (' . pclMotif($w) . ').', 'refus' => $w['refus']];
    }
    $c = is_array($w['corps']) ? $w['corps'] : [];
    $officeId = (int) ($c['office']['id'] ?? $c['data']['office']['id'] ?? $c['id'] ?? $c['data']['id'] ?? 0) ?: null;
    $notes = [];
    if ($officeId !== null && $r['client_id'] !== null) {
        [$okM, $m] = tfaEcrireMagasin('POST', '/panel/shops/' . (int) $shop . '/offices/' . $officeId . '/members', ['client_id' => (int) $r['client_id']]);   // A1
        if (!$okM) { $notes[] = 'la personne n’a pas été reliée au bureau (' . (!empty($m['incertain']) ? 'sans réponse : relisez le bureau' : pclMotif($m)) . ')'; }
    }
    $fact = (string) ($d['emailFact'] ?? '');
    if ($officeId !== null && $fact !== '' && $fact !== (string) ($d['email'] ?? '')) {
        [$okC, $m] = tfaEcrireMagasin('POST', '/panel/shops/' . (int) $shop . '/offices/' . $officeId . '/contacts', ['name' => 'Facturation', 'email' => $fact, 'role' => 'billing', 'active' => true]);   // A1
        if (!$okC) { $notes[] = 'le contact de facturation n’a pas été ajouté (' . (!empty($m['incertain']) ? 'sans réponse : relisez le bureau' : pclMotif($m)) . ')'; }
    }
    Db::exec('UPDATE panel_bureau_dev SET statut = "cree", office_id = ?, traite_le = NOW(), erreurs = CONCAT(COALESCE(erreurs, ""), ?) WHERE id = ?',
        [$officeId, $notes ? "\n" . implode("\n", $notes) : '', (int) $r['id']]);
    if (function_exists('journalAdd')) { journalAdd('dashboard', 'bureaux', null, 'Magasin ' . $shop . ' : bureau « ' . $nom . ' » créé dans TF Buddy (' . $statut . ') depuis une demande n° ' . (int) $r['id']); }
    return ['ok' => true, 'officeId' => $officeId, 'statut' => $statut, 'notes' => $notes];
}

function wr_bureaux_dev_refuser(): array
{
    $b = body();
    $shop = bdvShop($b);
    $r = bdvDemande($shop, (int) ($b['id'] ?? 0));
    if ($r === null) { http_response_code(404); return ['error' => 'demande introuvable']; }
    // Une demande déjà traitée (bureau créé, rejoint, refusée) ne se refuse plus (05/12/2026, audit complet, part 6, B10).
    if ($r['statut'] !== 'a_valider') { http_response_code(409); return ['error' => 'cette demande est déjà traitée']; }
    Db::exec('UPDATE panel_bureau_dev SET statut = "refuse", traite_le = NOW() WHERE id = ?', [(int) $r['id']]);
    return ['ok' => true];
}

function bdvRoute(string $method, string $path): ?array
{
    if ($path !== '/dashboard/bureaux-dev' && !str_starts_with($path, '/dashboard/bureaux-dev/')) { return null; }
    ensureBureauxDevTables();
    if ($method === 'GET' && $path === '/dashboard/bureaux-dev') { return ep_bureaux_dev(); }
    if ($method === 'GET' && $path === '/dashboard/bureaux-dev/tournees') { return ep_bureaux_dev_tournees(); }
    if ($method === 'GET' && $path === '/dashboard/bureaux-dev/hors-zone') { return ep_bureaux_dev_hors_zone(); }
    if ($method === 'POST') {
        switch ($path) {
            case '/dashboard/bureaux-dev': return wr_bureaux_dev_creer();
            case '/dashboard/bureaux-dev/questionnaire': return wr_bureaux_dev_questionnaire();
            case '/dashboard/bureaux-dev/valider': return wr_bureaux_dev_valider();
            case '/dashboard/bureaux-dev/refuser': return wr_bureaux_dev_refuser();
            case '/dashboard/bureaux-dev/renvoyer': return wr_bureaux_dev_renvoyer();
            case '/dashboard/bureaux-dev/effacer': return wr_bureaux_dev_effacer();
            case '/dashboard/bureaux-dev/reprendre': return wr_bureaux_dev_reprendre();
            case '/dashboard/bureaux-dev/hors-zone/statut': return wr_bureaux_dev_hors_zone_statut();
        }
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
