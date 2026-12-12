<?php
declare(strict_types=1);

/**
 * Dashboard magasin › Vendre › Offres (15/11/2026, maquette docs/maquettes/rail-franchise/offres.png) : les offres de prix
 * du magasin à ses clients, lues et écrites dans TF Buddy par son API « Client offers », et par elle seule (demande du
 * 15/11 : « only api ») — pas de table du cockpit, pas de PDF fabriqué ici. Le compte admin ERP du cockpit (ErpApi) parle
 * à l'ERP ; le navigateur ne voit jamais le jeton.
 *
 *   GET  /exploitation/offres-client?shop=4                     la liste du magasin (GET /shops/{id}/offers?include=products,client)
 *   GET  /exploitation/offres-client/employes?shop=4            qui prépare la commande (convert-to-order : id_employee)
 *   GET  /exploitation/offres-client/pdf?shop=4&id=411&lang=fr  le PDF que TF Buddy rend (GET /offers/{id}/document)
 *   POST /exploitation/offres-client {shop, action, …}          creer (POST /offers), modifier · archiver · reactiver
 *                                                               (PATCH /offers/{id}), supprimer (DELETE), convertir
 *                                                               (POST /offers/{id}/convert-to-order)
 *
 * Le magasin de la requête est vérifié par l'accès (accesRefus) ; une offre désignée par son numéro est relue d'abord et
 * doit être de ce magasin (`id_shop`), sinon 404 — l'API de TF Buddy, elle, ne regarde pas le magasin.
 * Ce que dit le service des offres de TF Buddy (OfferService, envoyé le 15/11/2026) : la conversion pose `status` = 1 et
 * exige `pick_up_datetime` ; le PDF exige des produits et un client ; une modification ne remplace les produits que s'il
 * y en a ; ses erreurs rendent 401 même quand ce n'est pas une affaire de droits (FAILED_UPDATE_OFFER…).
 *
 * Le plafond de remise du réseau (12/12/2026, src/offres_plafond.php) : la liste porte `plafond` et l'état de l'accord de
 * chaque offre (`accord`) ; une création ou une modification qui dépasse demande l'accord du siège ; le PDF d'une offre qui
 * attend répond 409 avec la raison.
 */

const OC_LISTE_TTL = 120;   // la liste gardée deux minutes (le rail en lit le compte) ; une écriture l'oublie

function ocShop(?array $b = null): int
{
    return (int) ($b !== null ? ($b['shop'] ?? 0) : ($_GET['shop'] ?? 0));
}

function ocDispo(): ?array
{
    if (!class_exists('ErpApi') || !ErpApi::disponible()) { http_response_code(503); return ['error' => 'le compte admin de l’ERP n’est pas configuré : les offres ne se lisent pas']; }
    return null;
}

/** Le message d'une réponse refusée de l'ERP, lisible au magasin. */
function ocErreur(array $r, string $quoi): string
{
    $e = (string) ($r['erreur'] ?? ('HTTP ' . ($r['code'] ?? 0)));
    return 'L’ERP refuse ' . $quoi . ' (' . $e . ').';
}

function ocNombre($v): ?float
{
    if ($v === null || $v === '' || !is_numeric($v)) { return null; }
    return (float) $v;
}

/**
 * Au centime comme JavaScript (toFixed(2)), donc comme le panel TF Buddy qui calcule les remises dans le navigateur : sur
 * la valeur binaire exacte, la moitié vers le haut. round() de PHP arrondit autrement (0,285 → 0,29, le panel 0,28) et
 * sprintf('%.2F') aussi (0,125 → 0,12, le panel 0,13) : on lit les décimales exactes et on tranche à la troisième.
 */
function ocCentimes(float $x): float
{
    $s = sprintf('%.30F', abs($x));
    $p = strpos($s, '.');
    $c = (int) substr($s, 0, $p) * 100 + (int) substr($s, $p + 1, 2) + ($s[$p + 3] >= '5' ? 1 : 0);
    return ($x < 0 ? -$c : $c) / 100.0;
}

/**
 * La remise d'une ligne d'offre, comme le panel TF Buddy (offer.view.php, updateCalculated et updateFinal) : la remise
 * d'UNE pièce — un pourcentage du prix (type 1) ou des euros (type 2) — arrondie au centime, puis multipliée par la
 * quantité ; le total de la ligne est (prix − remise d'une pièce) × quantité. Sur la ligne entière, le calcul ratait 20 des
 * 55 lignes remisées de TF Buddy (audit fonctionnel du 04/12/2026 : 35 × 5,50 € à 5 % → 9,63 € au lieu de 9,80 €). La
 * valeur est au centime, comme le champ du panel et son discount_value. Jamais plus que le prix : la ligne tombe à 0. Une
 * remise d'origine sans valeur garde son montant. Renvoie [remise de la ligne, total de la ligne, valeur ou null].
 */
function ocRemiseLigne(float $q, float $pu, ?float $valeur, int $type, float $montant): array
{
    $brut = ocCentimes($q * $pu);
    if ($valeur === null) {
        $rm = min(max(0.0, $montant), $brut);
        return [$rm, ocCentimes($brut - $rm), null];
    }
    $v = ocCentimes($valeur);
    $piece = $v <= 0 ? 0.0 : min(ocCentimes($type === 2 ? $v : $pu * $v / 100), $pu);
    return [ocCentimes($piece * $q), ocCentimes(($pu - $piece) * $q), $v];
}

/**
 * Le type d'une remise lue dans TF Buddy : 1 (%) ou 2 (€ par pièce), null s'il n'en dit rien. Le panel envoie 2 pour les
 * euros, TF Buddy le rend 0 (vraies offres, 04/12/2026 : 50 × 2,50 € remisés de 0,50 → 25 €, type 0) ; lu comme un
 * pourcentage, il faussait la remise à l'écran et à l'enregistrement suivant.
 */
function ocTypeRemise($t): ?int
{
    if ($t === null || $t === '') { return null; }
    return (string) $t === '1' || $t === '%' ? 1 : 2;
}

/** Une offre de TF Buddy (OfferRecord, avec products et client) dans la forme du dashboard. */
function ocNormaliser(array $o): array
{
    $lignes = []; $totP = 0.0; $totNet = 0.0; $netOk = true;
    foreach ((array) ($o['products'] ?? []) as $p) {
        if (!is_array($p)) { continue; }
        $q = ocNombre($p['quantity'] ?? null) ?? 0.0;
        $pu = ocNombre($p['unit_price'] ?? null) ?? 0.0;
        $rm = ocNombre($p['discount_amount'] ?? null) ?? 0.0;
        $tot = ocNombre($p['final_total_price'] ?? null) ?? round($q * $pu - $rm, 2);
        $net = ocNombre($p['final_total_price_net'] ?? null);
        if ($net === null) { $netOk = false; } else { $totNet += $net; }
        $totP += $tot;
        $lignes[] = ['idProduit' => (int) ($p['id_product'] ?? 0), 'nom' => (string) ($p['product_name'] ?? ''), 'qte' => $q, 'pu' => $pu,
            'remiseValeur' => ocNombre($p['discount_value'] ?? null), 'remiseMontant' => $rm, 'remiseType' => ocTypeRemise($p['id_discount_type'] ?? null),
            'total' => $tot, 'totalNet' => $net, 'tva' => ocNombre($p['tax_val_perc'] ?? null), 'puNet' => ocNombre($p['unit_price_net'] ?? null)];
    }
    $c = is_array($o['client'] ?? null) ? $o['client'] : null;
    $client = null;
    if ($c !== null && (int) ($c['id'] ?? 0) > 0) {
        $b2b = !empty($c['is_b2b']);
        $perso = trim((string) ($c['name'] ?? $c['firstname'] ?? '') . ' ' . (string) ($c['surname'] ?? $c['lastname'] ?? ''));
        $client = ['id' => (int) $c['id'], 'b2b' => $b2b, 'nom' => $b2b && trim((string) ($c['company_name'] ?? '')) !== '' ? trim((string) $c['company_name']) : $perso,
            'contact' => $b2b ? $perso : '', 'tva' => trim((string) ($c['tax_number'] ?? '')),
            'rue' => trim((string) ($c['street'] ?? '') . ' ' . (string) ($c['street_number'] ?? '')), 'cp' => trim((string) ($c['zip'] ?? '')),
            'ville' => trim((string) ($c['city'] ?? '')), 'email' => trim((string) ($c['email'] ?? '')), 'tel' => trim((string) ($c['phone'] ?? ''))];
    }
    $frais = ocNombre($o['delivery_cost'] ?? null) ?? 0.0;
    $statut = $o['status'] ?? null;
    $actif = !array_key_exists('active', $o) || $o['active'] === null || $o['active'] === '' || (int) $o['active'] !== 0;
    $etat = (string) $statut === '1' ? 'conv' : ($actif ? 'cours' : 'arch');
    $jour = (string) ($o['event_day'] ?? '');
    return ['id' => (int) ($o['id'] ?? 0), 'shop' => (int) ($o['id_shop'] ?? 0), 'nom' => (string) ($o['name'] ?? ''),
        'description' => (string) ($o['description'] ?? ''), 'clientId' => (int) ($o['id_client'] ?? 0) ?: null, 'client' => $client,
        'retrait' => !empty($o['in_store_pickup']) && (string) $o['in_store_pickup'] !== '0',
        'livraison' => ['rue' => (string) ($o['delivery_street'] ?? ''), 'cp' => (string) ($o['delivery_zip'] ?? ''), 'ville' => (string) ($o['delivery_city'] ?? ''), 'frais' => $frais],
        'conditions' => (string) ($o['conditions'] ?? ''), 'jour' => preg_match('/^\d{4}-\d{2}-\d{2}/', $jour) ? substr($jour, 0, 10) : $jour,
        'heure' => preg_match('/^\d{4}-\d{2}-\d{2}[T ](\d{2}:\d{2})/', $jour, $mh) && $mh[1] !== '00:00' ? $mh[1] : '',
        'cree' => (string) ($o['create_timestamp'] ?? ''), 'statut' => $statut, 'actif' => $actif, 'etat' => $etat,
        'lignes' => $lignes, 'totalProduits' => round($totP, 2), 'totalNet' => $netOk && $lignes ? round($totNet, 2) : null,
        'total' => round($totP + $frais, 2)];
}

/** La liste brute de l'ERP : un tableau d'offres, nu ou dans `data`. */
function ocListeBrute($corps): ?array
{
    if (!is_array($corps)) { return null; }
    if (array_is_list($corps)) { return $corps; }
    foreach (['data', 'offers', 'items'] as $k) { if (is_array($corps[$k] ?? null) && array_is_list($corps[$k])) { return $corps[$k]; } }
    return null;
}

/**
 * La liste brute est-elle ENTIÈRE ? Faux si l'ERP dit qu'il y a d'autres pages (meta ou liens de pagination : page
 * suivante, dernière page plus loin, total plus grand), ou si elle a la taille d'une page du panel (500 lignes, ErpApi::toutes) :
 * on ne sait pas alors ce qui manque. Aujourd'hui GET /shops/{id}/offers rend la liste nue, en un appel (141 offres au
 * magasin 3, audit fonctionnel du 04/12/2026). Seule une liste entière peut dire qu'une offre a disparu (oplPurger).
 */
function ocListeEntiere($corps, int $n): bool
{
    if ($n >= 500 || !is_array($corps)) { return false; }
    if (array_is_list($corps)) { return true; }
    $nb = static fn ($v) => is_numeric($v) ? (int) $v : null;
    foreach ([$corps, is_array($corps['meta'] ?? null) ? $corps['meta'] : [], is_array($corps['meta']['pagination'] ?? null) ? $corps['meta']['pagination'] : []] as $m) {
        if (!empty($m['next_page_url']) || !empty($m['next'])) { return false; }
        if (is_array($m['links'] ?? null) && !array_is_list($m['links']) && !empty($m['links']['next'])) { return false; }
        $der = $nb($m['last_page'] ?? $m['total_pages'] ?? null); $cour = $nb($m['current_page'] ?? $m['page'] ?? null) ?? 1;
        if ($der !== null && $der > $cour) { return false; }
        $tot = $nb($m['total'] ?? null);
        if ($tot !== null && $tot > $n) { return false; }
    }
    return true;
}

function ocOublierListe(int $shop): void
{
    Db::exec('DELETE FROM ceo_app_setting WHERE `key` = ?', ['ocListe:' . $shop]);
}

/** GET /exploitation/offres-client?shop=4[&frais=1] — les offres du magasin, les plus récentes d'abord, et leurs comptes. */
function ep_offres_client(): array
{
    $shop = ocShop();
    if ($shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    if (($e = ocDispo()) !== null) { return $e; }
    $cle = 'ocListe:' . $shop;
    $g = empty($_GET['frais']) ? setting($cle) : null;
    // `e` : la liste a été lue en entier (ocListeEntiere) ; une liste gardée sans cette marque ne l'est pas.
    if (is_array($g) && is_array($g['l'] ?? null) && (int) ($g['ts'] ?? 0) > time() - OC_LISTE_TTL) {
        $l = $g['l']; $lu = (int) $g['ts']; $entiere = !empty($g['e']);
    } else {
        $r = ErpApi::sondeGet('/shops/' . $shop . '/offers?include=products,client');
        $brut = $r['code'] >= 200 && $r['code'] < 300 ? ocListeBrute($r['corps']) : null;
        if ($brut === null) { http_response_code(502); return ['error' => ocErreur($r, 'la lecture des offres du magasin')]; }
        $l = [];
        foreach ($brut as $o) { if (is_array($o)) { $n = ocNormaliser($o); if ($n['id'] > 0) { $l[] = $n; } } }
        usort($l, static fn ($a, $b) => $b['id'] <=> $a['id']);
        $lu = time();
        $entiere = ocListeEntiere($r['corps'], count($brut));
        Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$cle, json_encode(['ts' => $lu, 'l' => $l, 'e' => $entiere], JSON_UNESCAPED_UNICODE)]);
    }
    $n = ['cours' => 0, 'conv' => 0, 'arch' => 0];
    foreach ($l as $o) { $n[$o['etat']] = ($n[$o['etat']] ?? 0) + 1; }
    $r = ['shop' => (string) $shop, 'offres' => $l, 'n' => $n + ['tout' => count($l)], 'lu' => date('H:i', $lu)];
    // Le plafond de remise et l'état de l'accord de chaque offre (12/12/2026, src/offres_plafond.php), hors de la liste
    // gardée : un accord change sans que l'offre change. Une liste entière dit aussi quelles offres ont disparu (oplPurger).
    return function_exists('oplEnrichir') ? oplEnrichir($shop, $r, $entiere ? $lu : null) : $r;
}

/** L'offre n° $id, relue à l'ERP, si elle est de ce magasin : [offre normalisée | null, code HTTP, erreur]. */
function ocMienne(int $shop, int $id): array
{
    if ($shop <= 0 || $id <= 0) { return [null, 400, 'magasin ou offre manquant']; }
    $r = ErpApi::sondeGet('/offers/' . $id . '?include=products,client');
    // Une offre que TF Buddy ne connaît pas (05/12/2026, audit complet, part 6, B9) : 404 dit, plus « l'ERP refuse » en 502.
    if ((int) $r['code'] === 404) { return [null, 404, 'cette offre n’existe plus dans TF Buddy']; }
    if ($r['code'] < 200 || $r['code'] >= 300 || !is_array($r['corps'])) { return [null, 502, ocErreur($r, 'la lecture de l’offre n° ' . $id)]; }
    $o = isset($r['corps']['data']) && is_array($r['corps']['data']) && !isset($r['corps']['id']) ? $r['corps']['data'] : $r['corps'];
    if ((int) ($o['id_shop'] ?? 0) !== $shop) { return [null, 404, 'offre introuvable pour ce magasin']; }
    return [ocNormaliser($o), 200, null];
}

/** GET /exploitation/offres-client/employes?shop=4 — l'équipe du magasin (id, prénom et initiale), pour la conversion. */
function ep_offres_client_employes(): array
{
    $shop = ocShop();
    if ($shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    $l = function_exists('invOperateurs') ? invOperateurs($shop) : [];
    $out = [];
    foreach ($l as $id => $nom) { $out[] = ['id' => (int) $id, 'nom' => (string) $nom]; }
    usort($out, static fn ($a, $b) => strcmp(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    return ['shop' => (string) $shop, 'employes' => $out];
}

/** GET /exploitation/offres-client/pdf?shop=4&id=411&lang=fr — le PDF de TF Buddy, tel quel (sort, puis exit). */
function ep_offres_client_pdf(): void
{
    $json = static function (int $code, string $msg): void {
        http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit;
    };
    if (!class_exists('ErpApi') || !ErpApi::disponible()) { $json(503, 'le compte admin de l’ERP n’est pas configuré'); }
    $shop = ocShop(); $id = (int) ($_GET['id'] ?? 0);
    $lang = in_array($_GET['lang'] ?? 'fr', ['fr', 'nl', 'en', 'it', 'pl'], true) ? (string) ($_GET['lang'] ?? 'fr') : 'fr';
    [$o, $code, $err] = ocMienne($shop, $id);
    if ($o === null) { $json($code, (string) $err); }
    // Le PDF est retenu tant que l'offre attend l'accord du siège (12/12/2026, src/offres_plafond.php).
    if (function_exists('oplGarde') && ($g = oplGarde($shop, $o)) !== null) { $json($g[0], $g[1]); }
    $r = ErpApi::brut('/offers/' . $id . '/document?lang=' . $lang);
    if ($r['code'] !== 200 || !str_starts_with($r['corps'], '%PDF')) {
        $json($r['code'] === 404 ? 404 : 502, $r['code'] === 404 ? 'TF Buddy ne rend pas le PDF : il faut un client et au moins un produit sur l’offre.' : ocErreur($r, 'le PDF de l’offre'));
    }
    $nom = 'Offre_' . $id . ($o['client'] ? '_' . preg_replace('/[^\w\-]+/u', '_', $o['client']['nom']) : '') . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Length: ' . strlen($r['corps']));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . (empty($_GET['telecharger']) ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\w.\-]/', '_', $nom) . '"; filename*=UTF-8\'\'' . rawurlencode($nom));
    echo $r['corps'];
    exit;
}

/**
 * Le corps OfferInput tiré de ce que le dashboard envoie : les champs connus seulement, le magasin imposé, les produits
 * vérifiés contre le catalogue du magasin quand il se lit. Renvoie [corps, erreur].
 */
function ocCorps(int $shop, array $d, bool $creation): array
{
    $c = ['id_shop' => $shop];
    $txt = static fn ($v, int $max): string => mb_substr(trim((string) $v), 0, $max);
    if (array_key_exists('nom', $d)) { $c['name'] = $txt($d['nom'], 255); }
    if ($creation && ($c['name'] ?? '') === '') { return [null, 'donnez un nom à l’offre']; }
    if (array_key_exists('description', $d)) { $c['description'] = $txt($d['description'], 4000); }
    if (array_key_exists('conditions', $d)) { $c['conditions'] = $txt($d['conditions'], 4000); }
    if (array_key_exists('clientId', $d)) {
        $cid = (int) $d['clientId'];
        if ($cid > 0) { $c['id_client'] = $cid; }
    }
    if (array_key_exists('jour', $d)) {
        $j = trim((string) $d['jour']);
        if ($j !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $j)) { return [null, 'jour de l’événement illisible']; }
        // L'heure de l'événement (04/12/2026, audit B 4) : TF Buddy la garde dans event_day (« AAAA-MM-JJTHH:MM », le
        // datetime-local du panel) ; sans heure, le jour seul, comme avant.
        $h = trim((string) ($d['heure'] ?? ''));
        if ($h !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $h)) { return [null, 'heure de l’événement illisible (HH:MM)']; }
        if ($h !== '' && $j === '') { return [null, 'une heure demande aussi le jour de l’événement']; }
        $c['event_day'] = $h !== '' ? $j . 'T' . $h : $j;
    }
    if (array_key_exists('retrait', $d)) {
        $c['in_store_pickup'] = !empty($d['retrait']) ? 1 : 0;
        $l = is_array($d['livraison'] ?? null) ? $d['livraison'] : [];
        // Un retrait créé n'a ni adresse ni frais : null, comme le panel (OfferService::insert ; audit fonctionnel du
        // 04/12/2026, Clients 8). À la modification, '' et 0 restent : le panel ne les envoie pas (champs éteints), et ce
        // que TF Buddy fait d'un null sur PATCH n'a pas pu être essayé.
        $vide = $creation ? null : '';
        $c['delivery_street'] = $c['in_store_pickup'] ? $vide : $txt($l['rue'] ?? '', 255);
        $c['delivery_zip'] = $c['in_store_pickup'] ? $vide : $txt($l['cp'] ?? '', 20);
        $c['delivery_city'] = $c['in_store_pickup'] ? $vide : $txt($l['ville'] ?? '', 120);
        $f = ocNombre($l['frais'] ?? null) ?? 0.0;
        if ($f < 0 || $f > 10000) { return [null, 'frais de livraison hors limites']; }
        $c['delivery_cost'] = $c['in_store_pickup'] ? ($creation ? null : 0.0) : round($f, 2);
    }
    if (array_key_exists('lignes', $d)) {
        $cat = null;
        if (function_exists('pmProduits')) {
            $pl = pmProduits($shop);
            if (is_array($pl)) { $cat = []; foreach ($pl as $p) { $cat[(int) $p['id']] = (string) $p['nom']; } }
        }
        $prod = [];
        foreach (array_slice((array) $d['lignes'], 0, 200) as $l) {
            if (!is_array($l)) { continue; }
            $pid = (int) ($l['idProduit'] ?? 0); $q = ocNombre($l['qte'] ?? null); $pu = ocNombre($l['pu'] ?? null);
            if ($pid <= 0 || $q === null || $q <= 0 || $q > 100000 || $pu === null || $pu < 0 || $pu > 100000) { return [null, 'une ligne est incomplète : produit, quantité et prix']; }
            if ($cat !== null && !isset($cat[$pid])) { return [null, 'un produit n’est pas au catalogue du magasin (n° ' . $pid . ')']; }
            // Une remise de 0 à 100 %, ou en euros au plus le prix d'une pièce (05/12/2026, audit complet, part 6, B8) : au-delà,
            // la ligne tombait à 0 € et TF Buddy recevait 150 % tel quel.
            $vr = ocNombre($l['remiseValeur'] ?? null);
            if ($vr !== null && ($vr < 0 || ((int) ($l['remiseType'] ?? 0) === 2 ? $vr > $pu : $vr > 100))) {
                return [null, 'la remise de « ' . ($cat[$pid] ?? $txt($l['nom'] ?? '', 255)) . ' » : ' . ((int) ($l['remiseType'] ?? 0) === 2 ? 'de 0 € au prix d’une pièce' : 'de 0 à 100 %')];
            }
            // La remise est recalculée ici, à la règle du panel, plutôt que reprise du navigateur (un onglet resté sur
            // l'ancien offres.js enverrait encore le montant faux) ; le montant reçu ne sert qu'à une remise sans valeur.
            [$rm, $tot, $rv] = ocRemiseLigne($q, $pu, ocNombre($l['remiseValeur'] ?? null), (int) ($l['remiseType'] ?? 0), ocNombre($l['remiseMontant'] ?? null) ?? 0.0);
            // Chaque ligne porte son type, sa valeur et son montant, comme le formulaire du panel (offer.view.php:584-597 ;
            // audit fonctionnel du 04/12/2026, Clients 8) : sans remise, 1 (%), 0,00 et 0,00. Une remise d'origine sans
            // valeur garde son montant seul.
            $p = ['id_product' => $pid, 'product_name' => $cat[$pid] ?? $txt($l['nom'] ?? '', 255), 'quantity' => $q, 'unit_price' => round($pu, 4),
                'final_total_price' => $tot, 'id_discount_type' => (int) ($l['remiseType'] ?? 0) === 2 ? 2 : 1, 'discount_amount' => $rm];
            if ($rv !== null || $rm <= 0) { $p['discount_value'] = $rv ?? 0.0; }
            $prod[] = $p;
        }
        if (!$prod) { return [null, 'ajoutez au moins un produit : TF Buddy ne rend pas de PDF sans produit']; }
        $c['products'] = $prod;
    }
    if ($creation) { $c += ['active' => 1, 'status' => 0, 'realised' => 0]; }
    return [$c, null];
}

/** POST /exploitation/offres-client {shop, action: creer | modifier | archiver | reactiver | supprimer | convertir, id?, offre?, …} */
function wr_offres_client(): array
{
    $b = body();
    $shop = ocShop($b);
    if ($shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    if (($e = ocDispo()) !== null) { return $e; }
    $action = (string) ($b['action'] ?? '');
    // Après l'écriture, l'offre relue : l'accord du siège demandé si la remise dépasse le plafond, ou la demande retirée
    // (12/12/2026, src/offres_plafond.php : oplApresEcriture), et son état dans la réponse.
    $fin = static function (int $shop, int $id) use ($action): array {
        ocOublierListe($shop);
        [$o] = $id > 0 ? ocMienne($shop, $id) : [null];
        $r = ['ok' => true, 'id' => $id, 'offre' => $o];
        return $o !== null && function_exists('oplApresEcriture') ? $r + oplApresEcriture($shop, $o, $action) : $r;
    };
    if ($action === 'creer') {
        [$corps, $err] = ocCorps($shop, is_array($b['offre'] ?? null) ? $b['offre'] : [], true);
        if ($err !== null) { http_response_code(422); return ['error' => $err]; }
        $w = ErpApi::ecrire('POST', '/offers', $corps);
        if ($w['erreur'] !== null) { http_response_code(502); return ['error' => ocErreur($w, 'la création de l’offre')]; }
        $c = $w['corps'];
        $id = (int) (is_array($c) ? ($c['id'] ?? $c['data']['id'] ?? $c['offerId'] ?? 0) : (is_numeric($c) ? $c : 0));
        return $fin($shop, $id);
    }
    $id = (int) ($b['id'] ?? 0);
    [$o, $code, $err] = ocMienne($shop, $id);
    if ($o === null) { http_response_code($code); return ['error' => $err]; }
    switch ($action) {
        case 'modifier':
            if ($o['etat'] === 'conv') { http_response_code(409); return ['error' => 'l’offre est déjà convertie en commande : elle ne se modifie plus']; }
            // Le client d'une offre ne se retire pas (05/12/2026, audit complet, part 6, B6) : sans id_client, TF Buddy garde
            // l'ancien et l'écran disait « Offre enregistrée ». Comme au panel (client grisé à la modification), on en change.
            $od = is_array($b['offre'] ?? null) ? $b['offre'] : [];
            if (array_key_exists('clientId', $od) && (int) $od['clientId'] <= 0 && !empty($o['client'])) { http_response_code(422); return ['error' => 'le client d’une offre ne se retire pas : choisissez-en un autre']; }
            [$corps, $err] = ocCorps($shop, $od, false);
            if ($err !== null) { http_response_code(422); return ['error' => $err]; }
            $w = ErpApi::ecrire('PATCH', '/offers/' . $id, $corps);
            if ($w['erreur'] !== null) { http_response_code(502); return ['error' => ocErreur($w, 'la modification de l’offre') . ' Une modification sans changement est refusée par TF Buddy.']; }
            return $fin($shop, $id);
        case 'archiver':
        case 'reactiver':
            $w = ErpApi::ecrire('PATCH', '/offers/' . $id, ['active' => $action === 'archiver' ? 0 : 1]);
            if ($w['erreur'] !== null) { http_response_code(502); return ['error' => ocErreur($w, $action === 'archiver' ? 'l’archivage de l’offre' : 'la remise en cours de l’offre')]; }
            return $fin($shop, $id);
        case 'supprimer':
            if ($o['etat'] === 'conv') { http_response_code(409); return ['error' => 'l’offre est convertie en commande : archivez-la plutôt'];  }
            $w = ErpApi::ecrire('DELETE', '/offers/' . $id);
            if ($w['erreur'] !== null) { http_response_code(502); return ['error' => ocErreur($w, 'la suppression de l’offre')]; }
            ocOublierListe($shop);
            // Une demande d'accord qui attendait n'a plus d'objet (src/offres_plafond.php) ; une panne n'empêche pas la suppression.
            if (function_exists('oplRetirerAttente')) {
                try { oplRetirerAttente($shop, $id); } catch (Throwable $e) { oplJournal('suppression de l’offre n° ' . $id . ' du magasin ' . $shop, $e); }
            }
            return ['ok' => true, 'id' => $id, 'supprimee' => true];
        case 'convertir':
            if ($o['etat'] === 'conv') { http_response_code(409); return ['error' => 'l’offre est déjà convertie en commande']; }
            if (!$o['lignes']) { http_response_code(422); return ['error' => 'l’offre n’a pas de produit : rien à commander']; }
            $quand = trim((string) ($b['retrait'] ?? ''));
            if (!preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})$/', $quand, $m)) { http_response_code(422); return ['error' => 'la date et l’heure de retrait sont obligatoires']; }
            $emp = (int) ($b['employe'] ?? 0);
            $equipe = function_exists('invOperateurs') ? invOperateurs($shop) : [];
            if ($emp <= 0) { http_response_code(422); return ['error' => 'choisissez qui prépare la commande, dans l’équipe du magasin']; }
            // Sans la liste des employés, l'employé ne se contrôle pas : rien ne part (05/12/2026, audit complet, part 6, B7).
            if (!$equipe) { http_response_code(503); return ['error' => 'la liste des employés ne se lit pas : la conversion attend qu’elle revienne']; }
            if (!isset($equipe[(string) $emp])) { http_response_code(422); return ['error' => 'choisissez qui prépare la commande, dans l’équipe du magasin']; }
            $w = ErpApi::ecrire('POST', '/offers/' . $id . '/convert-to-order', ['pick_up_datetime' => $m[1] . ' ' . $m[2] . ':00', 'id_employee' => $emp]);
            if ($w['erreur'] !== null) { http_response_code(502); return ['error' => ocErreur($w, 'la conversion de l’offre en commande')]; }
            return $fin($shop, $id);
    }
    http_response_code(400);
    return ['error' => 'action inconnue'];
}
