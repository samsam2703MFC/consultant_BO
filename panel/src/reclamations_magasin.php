<?php
declare(strict_types=1);

/**
 * Réclamations matière : la lecture des réclamations du panel (GET /fournisseurs/reclamations, ?shop= pour un
 * magasin), ce qu'il faut pour en écrire une (GET /fournisseurs/reclamation-refs), les codes-barres appris au
 * scan des cartons (POST /fournisseurs/matiere-code, table panel_matiere_code), les photos prises depuis le
 * dashboard (table panel_reclamation_photo) et le dépôt d'une réclamation (POST /fournisseurs/reclamation).
 *
 * Sorti tel quel de marketing/src/mesure.php le 21/11/2026 : ses deux tables sont du domaine Dashboard
 * (« une table, un domaine »). Le cockpit s'en sert aussi : consultant/src/reclamations.php (fiche, tableau
 * annuel, rcPhotosDe), consultant/src/franchises.php, consultant/src/invendus.php (rcRefsCache).
 */

/* ─────────────────── Réclamations matière — lecture ───────────────────
 *
 * `/consultant/shops/material-complaints` tient tout : la référence, la
 * commande liée, la quantité, le motif codé, ce que la boutique a écrit, le
 * statut, la réponse de production et les pièces jointes.
 *
 * Le cockpit ne fait que LIRE. Les routes qui répondent, relancent ou closent
 * sont les webhooks `material-suppliers/complaints/*`, destinés au système du
 * fournisseur : mesuré, elles répondent 401 avec le compte consultant. L'écran
 * le dit plutôt que d'afficher des boutons qui ne feraient rien.
 */

/** Les statuts du panel qui disent que le fournisseur a décidé (l'ERP pousse ACCEPTED ou REJECTED). */
const RC_DECIDEES = ['ACCEPTED', 'REJECTED', 'RESOLVED', 'CLOSED'];

/**
 * Une réclamation est ouverte tant que le fournisseur ne l'a pas décidée (NEW, IN_REVIEW…). Acceptée, elle est réglée,
 * avec ou sans texte de réponse : l'ERP accepte souvent sans écrire (29/11/2026, Sam : « problème de relecture des
 * réclamations acceptées » — 20 acceptées, quantité et compensation posées, passaient pour ouvertes faute de texte).
 */
function rcOuverte(array $c): bool
{
    return !in_array(strtoupper((string) ($c['status'] ?? '')), RC_DECIDEES, true);
}

/**
 * Une session de magasin ne lit que ses réclamations et leurs références : `shop` obligatoire, et l'un des siens. Le siège,
 * et le mode ouvert (personne d'identifié), lisent le réseau comme avant. La garde commune (shared/src/acces.php) ne contrôle
 * que les magasins nommés dans la requête : sans `shop`, tout le réseau partait à un magasin. Sur le modèle de
 * profilEquipeRefus (05/12/2026, audit complet, part 7, B3). → null, ou [code HTTP, corps].
 */
function rcRefusSession(int $shop): ?array
{
    $id = function_exists('accesIdentite') ? accesIdentite() : null;
    if ($id === null || ($id['role'] ?? '') === 'siege') { return null; }
    if ($shop <= 0) { return [400, ['error' => 'magasin attendu', 'message' => 'Le magasin manque à la demande.']]; }
    if (!in_array((string) $shop, array_map('strval', (array) ($id['shops'] ?? [])), true)) { return [403, ['error' => 'acces', 'message' => 'Ce magasin n’est pas le vôtre.']]; }
    return null;
}

/** `$interne` : l'appel d'un autre module (franchises.php, la synthèse du réseau), sans la garde de la session (B3). */
function ep_fournisseurs_reclamations(bool $interne = false): array
{
    if (!$interne && ($x = rcRefusSession((int) ($_GET['shop'] ?? 0))) !== null) { http_response_code($x[0]); return $x[1]; }
    if (!PanelApi::configured()) {
        return ['indispo' => true, 'motif' => 'compte consultant non configuré'];
    }
    $r = PanelApi::get('/consultant/shops/material-complaints');
    if (!is_array($r)) {
        return ['indispo' => true, 'motif' => 'le panel n’a pas rendu les réclamations'];
    }
    // Les noms des magasins, par l'API (04/12/2026 : plus de lecture SQL de la table `shops` de l'ERP) : `/consultant/shops`,
    // liste ou enveloppe `data` ; seuls l'id et le nom sont gardés.
    $noms = rcNomsDesMagasins();

    // COMBIEN : le prix d'achat de la matière, pour chiffrer ce qui est réclamé.
    // `/shops/{id}/materials` porte `base_unit_price_net`, et ce prix change d'un magasin à l'autre : chaque réclamation
    // est chiffrée au prix de SON magasin, jamais à celui d'un autre (05/12/2026, audit complet, part 7, B1). Une lecture par
    // magasin présent, de front ; ce qui n'a pas pu se lire est relu une fois, sinon la réclamation reste sans montant.
    $seulPrix = (int) ($_GET['shop'] ?? 0);
    $chemins = [];
    foreach ((array) ($r['shops'] ?? []) as $s) {
        $x = (int) ($s['shop_id'] ?? 0);
        if ($x > 0 && ($seulPrix <= 0 || $x === $seulPrix) && !empty($s['complaints'])) { $chemins[$x] = '/shops/' . $x . '/materials'; }
    }
    $lus = $chemins !== [] && method_exists('PanelApi', 'getParallele') ? PanelApi::getParallele($chemins) : [];
    $prix = [];   // [magasin][matière] => prix d'achat
    foreach ($chemins as $x => $chemin) {
        $mats = $lus[$x] ?? null;
        if (!is_array($mats)) { $mats = PanelApi::get($chemin); }
        foreach ((array) (is_array($mats) ? (array_is_list($mats) ? $mats : ($mats['materials'] ?? [])) : []) as $m) {
            $id = (int) ($m['id'] ?? 0);
            $p = $m['base_unit_price_net'] ?? null;
            if ($id > 0 && is_numeric($p)) { $prix[$x][$id] = (float) $p; }
        }
    }

    $auj = new DateTimeImmutable('today');
    // La fenêtre : trois mois par défaut. Une réclamation d'il y a un an ne dit
    // plus rien de la livraison de la semaine — mais on ne la jette pas : on
    // compte ce qui est écarté, et l'écran permet d'élargir.
    $mois = (int) ($_GET['mois'] ?? 3);
    $mois = $mois > 0 ? min(60, $mois) : 0;
    $depuis = $mois > 0 ? $auj->modify('-' . $mois . ' months')->format('Y-m-d') : null;
    $ecartees = 0;
    $lignes = [];
    // ?shop= : le dashboard d'un magasin ne lit que les siennes.
    $seul = (int) ($_GET['shop'] ?? 0);
    // Les photos prises depuis le dashboard (gardées ici) : pour un magasin, ou pour tout le réseau (21/11/2026).
    $photos = $seul > 0 ? rcPhotosDe($seul) : rcPhotosDe(0);
    foreach ((array) ($r['shops'] ?? []) as $s) {
        $sid = (int) ($s['shop_id'] ?? 0);
        if ($seul > 0 && $sid !== $seul) { continue; }
        foreach ((array) ($s['complaints'] ?? []) as $c) {
            if (!is_array($c)) { continue; }
            $rep = trim((string) ($c['production_response'] ?? ''));
            $statut = strtoupper((string) ($c['status'] ?? ''));
            $le = substr((string) ($c['reported_at'] ?? $c['created_at'] ?? ''), 0, 10);
            $age = null;
            if ($le !== '') {
                try { $age = (int) (new DateTimeImmutable($le))->diff($auj)->days; } catch (Exception $e) { $age = null; }
            }
            // « Ouverte » : pas encore décidée par le fournisseur (rcOuverte).
            $ouverte = rcOuverte($c);
            if ($depuis !== null && $le !== '' && $le < $depuis) { $ecartees++; continue; }
            $qte = isset($c['qty']) ? (float) $c['qty'] : null;
            $pu = $prix[$sid][(int) ($c['id_material'] ?? 0)] ?? null;
            $lignes[] = [
                'id' => (int) ($c['id'] ?? 0),
                'prixUnitaire' => $pu,
                'montant' => ($pu !== null && $qte !== null) ? round($pu * $qte, 2) : null,
                'cle' => (string) ($c['complaint_key'] ?? ''),
                'shopId' => (string) $sid, 'magasin' => $noms[$sid] ?? ('Magasin ' . $sid),
                'le' => $le, 'age' => $age,
                'fournisseur' => (string) ($c['supplier_name'] ?? ''),
                'reference' => (string) ($c['material_name'] ?? ''),
                'sku' => (string) ($c['supplier_sku'] ?? ''),
                'commande' => (string) ($c['order_key'] ?? ''),
                'qte' => isset($c['qty']) ? (float) $c['qty'] : null,
                'unite' => (string) ($c['unit_name'] ?? ''),
                'motif' => (string) ($c['reason_name'] ?? $c['reason_code'] ?? ''),
                'motifCode' => (string) ($c['reason_code'] ?? ''),
                'texte' => trim((string) ($c['description'] ?? '')),
                'action' => (string) ($c['requested_action'] ?? ''),
                'statut' => $statut,
                'reponse' => $rep,
                'reponseLe' => $rep !== '' ? substr((string) ($c['updated_at'] ?? ''), 0, 10) : null,
                // Avant la décision, le panel tient accepted_qty à 0 : ce n'est pas « 0 accepté ».
                'qteAcceptee' => !$ouverte && isset($c['accepted_qty']) && $c['accepted_qty'] !== null ? (float) $c['accepted_qty'] : null,
                'compensation' => (string) ($c['compensation_method'] ?? ''),
                'resolution' => trim((string) ($c['resolution_summary'] ?? '')),
                'type' => strtoupper((string) ($c['complaint_type'] ?? '')) === 'NON_PRODUCT' ? 'hors' : 'produit',
                'pj' => count((array) ($c['attachments'] ?? [])),
                // Les pièces jointes du panel, en liste blanche (l'uuid et le nom) : elles s'ouvrent par une adresse signée
                // relue au clic (GET /dashboard/achats/piece), jamais gardée.
                'pieces' => rcPieces($c['attachments'] ?? []),
                // Les photos prises depuis le dashboard, gardées par le cockpit.
                'photos' => $photos[(int) ($c['id'] ?? 0)] ?? [],
                // Toutes les photos : pièces jointes du panel + photos du dashboard (la fiche les ouvre, 21/11/2026).
                'nbPhotos' => count((array) ($c['attachments'] ?? [])) + count($photos[(int) ($c['id'] ?? 0)] ?? []),
                'idMatiere' => (int) ($c['id_material'] ?? 0),
                'ouverte' => $ouverte,
            ];
        }
    }
    usort($lignes, fn ($a, $b) => strcmp((string) $b['le'], (string) $a['le']));

    // Par fournisseur : ce qui traîne, ce qui revient.
    $parF = [];
    foreach ($lignes as $l) {
        $f = $l['fournisseur'] !== '' ? $l['fournisseur'] : 'Fournisseur inconnu';
        if (!isset($parF[$f])) {
            $parF[$f] = ['nom' => $f, 'total' => 0, 'ouvertes' => 0, 'reglees' => 0, 'refusees' => 0,
                'plusAncienne' => null, 'refs' => [], 'motifs' => [], 'delais' => []];
        }
        $parF[$f]['total']++;
        if ($l['statut'] === 'REJECTED') { $parF[$f]['refusees']++; }
        elseif ($l['ouverte']) { $parF[$f]['ouvertes']++; }
        else { $parF[$f]['reglees']++; }
        if ($l['ouverte'] && $l['age'] !== null) {
            $parF[$f]['plusAncienne'] = max((int) $parF[$f]['plusAncienne'], $l['age']);
        }
        if ($l['reference'] !== '') { $parF[$f]['refs'][$l['reference']] = ($parF[$f]['refs'][$l['reference']] ?? 0) + 1; }
        if ($l['motif'] !== '') { $parF[$f]['motifs'][$l['motif']] = ($parF[$f]['motifs'][$l['motif']] ?? 0) + 1; }
        if ($l['reponse'] !== '' && $l['le'] !== '' && $l['reponseLe']) {
            try {
                $d1 = new DateTimeImmutable($l['le']); $d2 = new DateTimeImmutable($l['reponseLe']);
                if ($d2 >= $d1) { $parF[$f]['delais'][] = (int) $d1->diff($d2)->days; }
            } catch (Exception $e) { /* dates illisibles */ }
        }
    }
    foreach ($parF as $f => $v) {
        arsort($parF[$f]['refs']); arsort($parF[$f]['motifs']);
        $parF[$f]['refs'] = array_slice($parF[$f]['refs'], 0, 5, true);
        $parF[$f]['motifs'] = array_slice($parF[$f]['motifs'], 0, 6, true);
        $parF[$f]['delaiMoyen'] = $v['delais'] !== [] ? round(array_sum($v['delais']) / count($v['delais']), 1) : null;
        unset($parF[$f]['delais']);
    }
    usort($parF, fn ($a, $b) => [$b['ouvertes'], $b['total']] <=> [$a['ouvertes'], $a['total']]);

    // QUI — le magasin qui réclame. QUOI — la référence. COMBIEN — la quantité
    // et ce qu'elle vaut au prix d'achat. Trois lectures d'un même jeu.
    $cumul = static function (array $lignes, string $champ): array {
        $t = [];
        foreach ($lignes as $l) {
            $cle = ($l[$champ] ?? '') !== '' ? (string) $l[$champ] : '—';
            if (!isset($t[$cle])) {
                $t[$cle] = ['nom' => $cle, 'n' => 0, 'ouvertes' => 0, 'qte' => 0.0, 'montant' => 0.0, 'chiffre' => true];
            }
            $t[$cle]['n']++;
            if ($l['ouverte']) { $t[$cle]['ouvertes']++; }
            $t[$cle]['qte'] += (float) ($l['qte'] ?? 0);
            if ($l['montant'] === null) { $t[$cle]['chiffre'] = false; }
            else { $t[$cle]['montant'] += (float) $l['montant']; }
        }
        uasort($t, fn ($a, $b) => [$b['ouvertes'], $b['n']] <=> [$a['ouvertes'], $a['n']]);
        foreach ($t as $k => $v) { $t[$k]['montant'] = round($v['montant'], 2); $t[$k]['qte'] = round($v['qte'], 2); }
        return array_values($t);
    };
    $parMag = $cumul($lignes, 'magasin');
    $parRef = $cumul($lignes, 'reference');

    $mtOuvert = 0.0; $mtOk = true;
    foreach ($lignes as $l) {
        if (!$l['ouverte']) { continue; }
        if ($l['montant'] === null) { $mtOk = false; continue; }
        $mtOuvert += $l['montant'];
    }

    return ['lignes' => $lignes, 'fournisseurs' => array_values($parF),
        'mois' => $mois, 'depuis' => $depuis, 'ecartees' => $ecartees,
        'fenetre' => $mois > 0 ? ('les ' . $mois . ' derniers mois') : 'tout l’historique',
        'parMagasin' => $parMag, 'parReference' => array_slice($parRef, 0, 8),
        'montantOuvert' => $mtOk || $mtOuvert > 0 ? round($mtOuvert, 2) : null,
        'montantComplet' => $mtOk,
        'prixConnus' => count($prix),
        'total' => count($lignes),
        'ouvertes' => count(array_filter($lignes, fn ($l) => $l['ouverte'])),
        'reglees' => count(array_filter($lignes, fn ($l) => !$l['ouverte'] && $l['statut'] !== 'REJECTED')),
        'refusees' => count(array_filter($lignes, fn ($l) => $l['statut'] === 'REJECTED')),
        'source' => 'API panel — /consultant/shops/material-complaints',
        'lecture' => 'Le cockpit lit ; répondre, relancer et clore passent par les webhooks fournisseurs '
            . '(material-suppliers/complaints/*), qui refusent le compte consultant.'];
}

/** Les noms des magasins du réseau (`/consultant/shops`) : id => nom. */
function rcNomsDesMagasins(): array
{
    $r = PanelApi::get('/consultant/shops');
    $L = is_array($r) ? (array_is_list($r) ? $r : (is_array($r['data'] ?? null) ? $r['data'] : (is_array($r['shops'] ?? null) ? $r['shops'] : []))) : [];
    $noms = [];
    foreach ($L as $s) {
        if (!is_array($s) || (int) ($s['id'] ?? $s['shop_id'] ?? 0) <= 0) { continue; }
        $n = trim((string) ($s['representative_name'] ?? '')) ?: trim((string) ($s['name'] ?? '')) ?: trim((string) ($s['label'] ?? ''));
        if ($n !== '') { $noms[(int) ($s['id'] ?? $s['shop_id'])] = $n; }
    }
    return $noms;
}

/** Les pièces jointes d'une réclamation, en liste blanche : [{uuid, nom}]. */
function rcPieces($a): array
{
    $out = [];
    foreach ((array) $a as $p) {
        $u = is_array($p) ? (string) ($p['uuid'] ?? '') : '';
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $u)) { continue; }
        $out[] = ['uuid' => $u, 'nom' => mb_substr(trim((string) ($p['original_name'] ?? $p['name'] ?? '')), 0, 120) ?: 'pièce jointe'];
    }
    return $out;
}

/**
 * Ce qu'il faut pour ÉCRIRE une réclamation : motifs, matières du fournisseur
 * (avec leur SKU), unités, et les livraisons du magasin.
 *
 * `id_order` a demandé une enquête : les routes `orders` refusent le compte
 * consultant (404 ORDER_NOT_FOUND), mais `/deliveries/{id}` répond — et la
 * livraison 33 porte `ORD-3-B6BD0C67901C0D4D`, exactement la commande d'une
 * réclamation dont `id_order` vaut 33. L'identifiant attendu est donc celui
 * d'une LIVRAISON. Faute de route qui les liste toutes, on assemble ce qu'on
 * peut voir : les livraisons en cours du fournisseur, et celles déjà citées par
 * les réclamations du magasin.
 */
function ep_reclamation_refs(): array
{
    if (($x = rcRefusSession((int) ($_GET['shop'] ?? 0))) !== null) { http_response_code($x[0]); return $x[1]; }   // B3 (05/12/2026)
    return rcRefsMagasin((int) ($_GET['shop'] ?? 0));
}

/**
 * GET /fournisseurs/reclamation/plafond?shop=&livraison=&matiere= — ce qu'on peut réclamer d'une matière sur une livraison,
 * avant l'envoi (décision du 04/12/2026, audit part 6, D7 : le panel TF Buddy affiche « (max. X l) », from_order.twig:64) :
 * la même lecture que le refus du serveur (rcLigneLivree, `/deliveries/{id}?include=products`). Lecture seule.
 * → {ok, plafond, unite, colis, taille, livre} ; ou {error} (404 / 422 / 502).
 */
function ep_reclamation_plafond(): array
{
    $shop = (int) ($_GET['shop'] ?? 0); $liv = (int) ($_GET['livraison'] ?? 0); $mat = (int) ($_GET['matiere'] ?? 0);
    if ($shop <= 0 || $liv <= 0 || $mat <= 0) { http_response_code(400); return ['error' => 'magasin, livraison et matière attendus']; }
    $r = rcLigneLivree($shop, $liv, $mat);
    if (isset($r['error'])) { http_response_code((int) $r['code']); return ['error' => $r['error']]; }
    return rcPlafondDe($r);
}

/** Le plafond dit à l'écran, tiré de rcLigneLivree : la quantité, l'unité de la ligne, les colis (livrés, sinon commandés). */
function rcPlafondDe(array $r): array
{
    $p = (array) ($r['ligne'] ?? []);
    $livre = (float) ($p['delivered_pack_qty'] ?? 0);
    $t = (float) ($p['pack_size_in_base_unit'] ?? 1);
    return ['ok' => true, 'plafond' => (float) $r['plafond'], 'unite' => is_scalar($p['unit_name'] ?? null) ? (string) $p['unit_name'] : '',
        'colis' => $livre > 0 ? $livre : (float) ($p['ordered_pack_qty'] ?? 0), 'taille' => $t > 0 ? $t : 1.0, 'livre' => $livre > 0];
}

/** Les références réclamables d'un magasin : motifs, matières par fournisseur avec leur SKU (connectées, puis reliées par le
 * catalogue du fournisseur, 03/12/2026), livraisons. */
function rcRefsMagasin(int $shop): array
{
    if (!PanelApi::configured()) { return ['indispo' => true, 'motif' => 'compte consultant non configuré']; }
    $out = ['shopId' => (string) $shop, 'motifs' => [], 'matieres' => [], 'livraisons' => [], 'fournisseurs' => []];

    foreach ((array) PanelApi::get('/material-complaint-reasons') as $m) {
        if (is_array($m) && isset($m['code'])) { $out['motifs'][] = ['code' => (string) $m['code'], 'nom' => (string) ($m['name'] ?? $m['code'])]; }
    }

    // Les fournisseurs matière, et pour chacun ses références avec leur SKU.
    $unites = [];
    foreach ((array) PanelApi::get('/shops/' . ($shop ?: 3) . '/materials') as $m) {
        if (is_array($m) && isset($m['id'])) {
            $unites[(int) $m['id']] = ['idUnite' => (int) ($m['id_unit'] ?? 0), 'unite' => (string) ($m['unit_name'] ?? ''),
                'prix' => isset($m['base_unit_price_net']) && is_numeric($m['base_unit_price_net']) ? (float) $m['base_unit_price_net'] : null,
                'nom' => trim((string) ($m['name'] ?? ''))];
        }
    }
    $fournisseurs = array_values(array_filter((array) PanelApi::get('/material-suppliers'), fn ($f) => is_array($f) && isset($f['id'])));
    // Les matières reliées par le CATALOGUE du fournisseur (03/12/2026) : connected-materials ne les rend pas (les
    // Cinnamon rolls de SLFood, SKU 2580156, les tartes 28 Ø…), et le panel accepte une réclamation sur elles (n° 62).
    // Lues d'un coup, en parallèle.
    $catalogues = [];
    foreach ($fournisseurs as $f) { $catalogues['k' . (int) $f['id']] = '/material-suppliers/' . (int) $f['id'] . '/catalog-mappings'; }
    $catalogues = $catalogues !== [] ? PanelApi::getParallele($catalogues) : [];
    foreach ($fournisseurs as $f) {
        $fid = (int) $f['id'];
        $out['fournisseurs'][] = ['id' => (string) $fid, 'nom' => (string) ($f['name'] ?? ('Fournisseur ' . $fid))];
        $vus = [];
        foreach ((array) PanelApi::get('/material-suppliers/' . $fid . '/connected-materials') as $m) {
            if (!is_array($m) || !isset($m['id'])) { continue; }
            $mid = (int) $m['id'];
            $vus[$mid] = true;
            $u = $unites[$mid] ?? ['idUnite' => 0, 'unite' => '', 'prix' => null];
            $out['matieres'][] = ['id' => (string) $mid, 'nom' => (string) ($m['name'] ?? ''),
                'sku' => (string) ($m['supplier_sku'] ?? ''), 'fournisseur' => (string) $fid,
                'idUnite' => $u['idUnite'], 'unite' => $u['unite'], 'prix' => $u['prix']];
        }
        // Celles du catalogue que connected-materials n'a pas rendues : seulement les matières du magasin (son nom, son
        // unité, son prix) ; une matière reliée par deux références du catalogue garde la première.
        $cat = $catalogues['k' . $fid] ?? null;
        if (is_array($cat) && !array_is_list($cat)) { $cat = $cat['data'] ?? $cat['items'] ?? []; }
        foreach ((array) $cat as $x) {
            $mid = is_array($x) ? (int) ($x['material_id'] ?? 0) : 0;
            $sku = is_array($x) ? trim((string) ($x['catalog_product_sku'] ?? '')) : '';
            if ($mid <= 0 || $sku === '' || isset($vus[$mid]) || !isset($unites[$mid])) { continue; }
            $vus[$mid] = true;
            $u = $unites[$mid];
            $out['matieres'][] = ['id' => (string) $mid, 'nom' => $u['nom'] !== '' ? $u['nom'] : trim((string) ($x['catalog_product_name'] ?? '')),
                'sku' => $sku, 'fournisseur' => (string) $fid, 'idUnite' => $u['idUnite'], 'unite' => $u['unite'], 'prix' => $u['prix']];
        }
        // Les livraisons en cours de ce fournisseur, pour ce magasin.
        foreach ((array) PanelApi::get('/material-suppliers/' . $fid . '/upcoming-deliveries') as $d) {
            if (!is_array($d) || ($shop > 0 && (int) ($d['id_shop'] ?? 0) !== $shop)) { continue; }
            $out['livraisons'][(string) ($d['id'] ?? '')] = [
                'id' => (string) ($d['id'] ?? ''), 'cle' => (string) ($d['order_key'] ?? ''),
                'fournisseur' => (string) $fid, 'le' => substr((string) ($d['order_date'] ?? ''), 0, 10),
                'attendue' => substr((string) ($d['expected_date'] ?? ''), 0, 10),
                'statut' => (string) ($d['status'] ?? ''), 'source' => 'en cours'];
        }
    }
    // Les commandes LIVRÉES du magasin (04/12/2026, audit D, bloquant 1) : `/shops/{s}/orders?status=DELIVERED`, que seul
    // le compte du magasin lit (achLire : le magasin d'abord). Ce sont les livraisons qu'on réclame ; « réclamer » depuis
    // Reçues y trouve la sienne. Sans ce compte, la liste reste celle d'avant (en cours, déjà réclamées).
    if ($shop > 0 && function_exists('achLire')) {
        [$liv] = achLire('/shops/' . $shop . '/orders?status=DELIVERED', 20);
        foreach ($liv === null ? [] : achListe($liv) as $o) {
            $id = (string) ($o['id'] ?? '');
            if ($id === '' || (isset($o['id_shop']) && (int) $o['id_shop'] !== $shop) || strtoupper((string) ($o['status'] ?? 'DELIVERED')) !== 'DELIVERED') { continue; }
            $out['livraisons'][$id] = ['id' => $id, 'cle' => (string) ($o['order_key'] ?? ''), 'fournisseur' => (string) ($o['id_supplier'] ?? ''),
                'le' => substr((string) ($o['delivered_on'] ?? $o['order_date'] ?? ''), 0, 10), 'attendue' => '', 'statut' => 'livrée', 'source' => 'livrée'];
        }
        $out['livreesLues'] = $liv !== null;
        // Les livrées lues, celles en cours chez le fournisseur sortent de la liste : on ne réclame qu'une livraison reçue,
        // comme le panel (from_order.twig : les commandes livrées) ; TF Buddy refuse une commande pas livrée (audit
        // fonctionnel du 04/12/2026, 6, « Différent » 8). Sans le compte du magasin, rien ne change.
        if ($liv !== null) { $out['livraisons'] = array_filter($out['livraisons'], static fn ($l) => $l['source'] !== 'en cours'); }
    }
    // Celles que les réclamations du magasin citent déjà : ce sont des
    // livraisons reçues, donc les plus probables pour une réclamation.
    $r = PanelApi::get('/consultant/shops/material-complaints');
    foreach ((array) ($r['shops'] ?? []) as $s) {
        if ($shop > 0 && (int) ($s['shop_id'] ?? 0) !== $shop) { continue; }
        foreach ((array) ($s['complaints'] ?? []) as $c) {
            $id = (string) ($c['id_order'] ?? '');
            if ($id === '' || isset($out['livraisons'][$id])) { continue; }
            $out['livraisons'][$id] = ['id' => $id, 'cle' => (string) ($c['order_key'] ?? ''),
                'fournisseur' => (string) ($c['id_supplier'] ?? ''), 'le' => substr((string) ($c['reported_at'] ?? ''), 0, 10),
                'attendue' => '', 'statut' => 'livrée', 'source' => 'déjà réclamée'];
        }
    }
    $out['livraisons'] = array_values($out['livraisons']);
    usort($out['livraisons'], fn ($a, $b) => strcmp((string) $b['le'], (string) $a['le']));
    // Les codes-barres déjà reconnus : le panel n'en porte aucun (ni EAN ni
    // GTIN sur les matières), le cockpit apprend la correspondance au premier
    // scan et la sert à tous les magasins.
    $out['codes'] = rcCodes();
    $out['note'] = !empty($out['livreesLues']) ? 'Les livraisons listées sont les commandes livrées du magasin et celles déjà réclamées.'
        : 'Sans le compte TF Buddy du magasin, les livraisons listées sont celles en cours chez le fournisseur et celles déjà citées par une réclamation.';
    return $out;
}

/**
 * Les mêmes références, gardées dix minutes (`rc:refs:{shop}`) : pour agir depuis la modale des invendus sans
 * relire tout le panel à chaque clic. Le formulaire du téléphone, lui, relit toujours.
 */
function rcRefsCache(int $shop): array
{
    $cle = 'rc:refs:' . $shop;
    $c = setting($cle);
    if (is_array($c) && isset($c['v']) && is_array($c['v']) && (int) ($c['ts'] ?? 0) > time() - 600) { return $c['v']; }
    $v = rcRefsMagasin($shop);
    if (empty($v['indispo']) && function_exists('svGrave')) { svGrave($cle, ['ts' => time(), 'v' => $v]); }
    return $v;
}

/**
 * Code-barres → matière. Le panel ne porte aucun code-barres sur ses matières
 * (ni EAN, ni GTIN : seulement le SKU du fournisseur). Le premier scan d'un
 * carton inconnu demande le produit une fois ; le lien est gardé ici, et le
 * carton suivant — dans n'importe quel magasin — est reconnu tout seul.
 */
function ensureMatiereCode(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    Db::exec('CREATE TABLE IF NOT EXISTS panel_matiere_code (
        code VARCHAR(64) NOT NULL PRIMARY KEY,
        matiere_id INT NOT NULL,
        sku VARCHAR(64) NULL,
        nom VARCHAR(255) NULL,
        shop_id INT NULL,
        cree_le DATETIME NOT NULL,
        maj_le DATETIME NOT NULL,
        KEY idx_matiere (matiere_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/** code → identifiant de matière (chaîne), pour l'écran. */
function rcCodes(): array
{
    $out = [];
    try {
        ensureMatiereCode();
        foreach (Db::rows('SELECT code, matiere_id FROM panel_matiere_code') as $r) { $out[(string) $r['code']] = (string) $r['matiere_id']; }
    } catch (PDOException $e) { /* table absente : rien d'appris */ }
    return $out;
}

/**
 * POST /fournisseurs/matiere-code — retenir qu'un code-barres désigne une
 * matière. { code, idMatiere, shopId?, sku?, nom? }. Le code est le GTIN
 * quand l'étiquette est GS1 (le lot et la date changent d'un carton à
 * l'autre, le GTIN non), sinon le texte lu.
 */
function wr_matiere_code(): array
{
    $b = body();
    $code = trim((string) ($b['code'] ?? ''));
    $mid = (int) ($b['idMatiere'] ?? 0);
    if (!preg_match('/^[\x21-\x7E]{3,64}$/', $code)) { http_response_code(422); return ['error' => 'code illisible (3 à 64 caractères imprimables)']; }
    if ($mid <= 0) { http_response_code(422); return ['error' => 'il manque la matière']; }
    $maintenant = date('Y-m-d H:i:s');
    ensureMatiereCode();
    Db::exec('INSERT INTO panel_matiere_code (code, matiere_id, sku, nom, shop_id, cree_le, maj_le) VALUES (?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE matiere_id = VALUES(matiere_id), sku = VALUES(sku), nom = VALUES(nom), shop_id = VALUES(shop_id), maj_le = VALUES(maj_le)',
        [$code, $mid, mb_substr((string) ($b['sku'] ?? ''), 0, 64) ?: null, mb_substr((string) ($b['nom'] ?? ''), 0, 255) ?: null,
         (int) ($b['shopId'] ?? 0) ?: null, $maintenant, $maintenant]);
    return ['ok' => true, 'code' => $code, 'idMatiere' => (string) $mid];
}

/** La table des photos de réclamation prises depuis le dashboard. */
function ensureReclamationPhotos(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    Db::exec('CREATE TABLE IF NOT EXISTS panel_reclamation_photo (
        id INT AUTO_INCREMENT PRIMARY KEY,
        reclamation_id INT NOT NULL,
        shop_id INT NOT NULL,
        chemin VARCHAR(255) NOT NULL,
        cree_le DATETIME NOT NULL,
        KEY idx_recl (reclamation_id), KEY idx_shop (shop_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/** reclamation_id → [url relative, …] pour un magasin ($shop = 0 : tout le réseau). */
function rcPhotosDe(int $shop): array
{
    $out = [];
    try {
        ensureReclamationPhotos();
        $rows = $shop > 0
            ? Db::rows('SELECT reclamation_id, chemin FROM panel_reclamation_photo WHERE shop_id = ? ORDER BY id', [$shop])
            : Db::rows('SELECT reclamation_id, chemin FROM panel_reclamation_photo WHERE reclamation_id > 0 ORDER BY id');
        foreach ($rows as $r) {
            $out[(int) $r['reclamation_id']][] = (string) $r['chemin'];
        }
    } catch (PDOException $e) { /* table absente : pas de photo locale */ }
    return $out;
}

/**
 * Une photo de réclamation (data-URL JPEG, PNG ou WebP, 6 Mo au plus) posée
 * sous public/uploads/reclamations, sous un nom ALÉATOIRE : le lien part dans
 * la description envoyée au fournisseur, il doit s'ouvrir sans compte et ne
 * pas se deviner.
 */
function rcPhotoEnregistrer(string $data, int $shop): array
{
    if (!preg_match('#^data:([\w/+.-]+);base64,(.+)$#s', $data, $m)) { return ['code' => 422, 'error' => 'photo illisible (data-URL attendue)']; }
    $bin = base64_decode($m[2], true);
    if ($bin === false) { return ['code' => 422, 'error' => 'photo illisible']; }
    return rcPhotoPoser($bin, $shop);
}

/** Les octets d'une photo (JPEG, PNG ou WebP, 6 Mo au plus) posés sous public/uploads/reclamations, nom aléatoire. */
function rcPhotoPoser(string $bin, int $shop): array
{
    if (strlen($bin) < 64) { return ['code' => 422, 'error' => 'photo illisible']; }
    if (strlen($bin) > 6 * 1024 * 1024) { return ['code' => 413, 'error' => 'photo trop lourde — 6 Mo au maximum']; }
    $info = @getimagesizefromstring($bin);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
    if ($ext === null) { return ['code' => 415, 'error' => 'format non accepté — JPEG, PNG ou WebP']; }
    $chemin = 'uploads/reclamations/' . $shop . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
    $abs = __DIR__ . '/../../public/' . $chemin;
    $dos = dirname($abs);
    if (!is_dir($dos) && !@mkdir($dos, 0775, true) && !is_dir($dos)) { return ['code' => 500, 'error' => 'dossier des photos impossible à créer']; }
    if (@file_put_contents($abs, $bin) === false) { return ['code' => 500, 'error' => 'écriture de la photo impossible']; }
    return ['chemin' => $chemin];
}

/**
 * La livraison réclamée, relue dans TF Buddy (`/deliveries/{id}?include=products`, 04/12/2026, audit D, bloquant 1 et
 * §17) : celle du magasin, la ligne de la matière, et ce qu'on peut réclamer — comme tfb-panel from_order.twig : l'unité
 * est celle de la ligne livrée (`id_unit`), la quantité au plus `livré × taille du colis` en unité de base (une ligne pas
 * livrée du tout : le commandé). → ['ligne' => …, 'plafond' => float, 'idFournisseur' => int] ou ['error' => texte, 'code' => int].
 */
function rcLigneLivree(int $shop, int $livraison, int $matiere): array
{
    $chemin = '/deliveries/' . $livraison . '?include=products';
    if (function_exists('achLire')) { [$d] = achLire($chemin, 20); } else { $d = PanelApi::get($chemin); }
    $o = is_array($d) ? (is_array($d['data'] ?? null) && !array_is_list($d['data']) ? $d['data'] : $d) : null;
    if (!is_array($o) || $o === [] || array_is_list($o)) { return ['error' => 'TF Buddy ne rend pas cette livraison : relisez la liste des livraisons.', 'code' => 502]; }
    if ($shop > 0 && isset($o['id_shop']) && (int) $o['id_shop'] !== $shop) { return ['error' => 'cette livraison n’est pas celle du magasin', 'code' => 403]; }
    foreach ((array) ($o['products'] ?? []) as $p) {
        if (!is_array($p) || (int) ($p['id_material'] ?? 0) !== $matiere) { continue; }
        $t = (float) ($p['pack_size_in_base_unit'] ?? 1); $livre = (float) ($p['delivered_pack_qty'] ?? 0);
        $colis = $livre > 0 ? $livre : (float) ($p['ordered_pack_qty'] ?? 0);
        return ['ligne' => $p, 'plafond' => round($colis * ($t > 0 ? $t : 1), 2), 'idFournisseur' => (int) ($o['id_supplier'] ?? 0)];
    }
    return ['error' => 'cette matière n’est pas dans la livraison choisie', 'code' => 422];
}

/**
 * POST /fournisseurs/reclamation — déposer une réclamation dans le panel.
 *
 * Les six champs exigés viennent de l'API elle-même, qui les nomme quand ils
 * manquent : id_material, supplier_sku, product_quantity, id_order, id_unit,
 * complaint_reason_code. Rien n'est deviné.
 *
 * Depuis le 04/12/2026 (audit D) : la livraison est relue (celle du magasin, la matière y est), la quantité plafonnée au
 * livré, l'unité et le SKU pris sur la ligne livrée. Avec le compte TF Buddy du magasin (le dashboard), la réclamation et
 * ses photos partent avec lui seul, et le bon ; sans lui (le cockpit), avec le compte consultant, comme avant.
 */
function wr_reclamation_creer(): array
{
    $b = body();
    if (!PanelApi::configured()) { http_response_code(503); return ['error' => 'compte consultant non configuré']; }
    $manque = [];
    foreach (['idMatiere' => 'la référence', 'sku' => 'le SKU fournisseur', 'quantite' => 'la quantité',
              'idLivraison' => 'la livraison', 'idUnite' => 'l’unité', 'motif' => 'le motif'] as $k => $lib) {
        if (($b[$k] ?? '') === '' || $b[$k] === null) { $manque[] = $lib; }
    }
    if ($manque !== []) { http_response_code(422); return ['error' => 'il manque : ' . implode(', ', $manque)]; }
    $shopId = (int) ($b['shopId'] ?? 0);
    $magasin = function_exists('tfaAvecMagasin') && tfaAvecMagasin();
    if ($magasin && function_exists('achBonMagasin') && ($x = achBonMagasin($shopId, 'déposer une réclamation')) !== null) { return $x; }
    $q = is_numeric($b['quantite']) ? (float) $b['quantite'] : 0.0;
    if ($q <= 0) { http_response_code(422); return ['error' => 'la quantité doit être positive']; }

    // LES PHOTOS (dashboard, au téléphone). La route de création du panel ne
    // prend que du texte : les photos restent ici, et leurs liens partent dans
    // la description — le fournisseur les ouvre sans compte. Enregistrées
    // AVANT l'envoi pour que les liens y soient ; effacées si le panel refuse.
    $poses = [];
    $dataPhotos = array_slice(array_values(array_filter((array) ($b['photos'] ?? []), 'is_string')), 0, 4);
    foreach ($dataPhotos as $data) {
        $f = rcPhotoEnregistrer($data, $shopId);
        if (isset($f['error'])) {
            foreach ($poses as $c) { @unlink(__DIR__ . '/../../public/' . $c); }
            http_response_code($f['code']); return ['error' => $f['error']];
        }
        $poses[] = $f['chemin'];
    }
    // Depuis le contrôle du cockpit : la photo de la tâche contrôlée devient celle de la réclamation. Le lien est
    // relu au panel (src/reclamations.php), jamais pris dans le corps de la requête.
    $pt = is_array($b['photoTache'] ?? null) ? $b['photoTache'] : null;
    if ($poses === [] && $pt !== null && function_exists('rcPhotoTache')) {
        $bin = rcPhotoTache($shopId, (int) ($pt['taskId'] ?? 0), (string) ($pt['date'] ?? ''));
        $f = $bin !== null ? rcPhotoPoser($bin, $shopId) : null;
        if ($f !== null && isset($f['chemin'])) { $poses[] = $f['chemin']; }
    }
    // LA PHOTO EST OBLIGATOIRE (21/11/2026, Sam) : sans photo, le fournisseur refuse — on ne l'envoie plus.
    if ($poses === []) {
        http_response_code(422);
        return ['error' => $pt !== null
            ? 'la photo du contrôle n’a pas pu être reprise du panel : sans photo, la réclamation ne part pas'
            : 'ajoutez au moins une photo : sans photo, le fournisseur ne peut pas traiter la réclamation'];
    }
    // La ligne livrée (bloquant 1, §17 de l'audit D) : la livraison est celle du magasin et porte la matière ; la quantité ne
    // dépasse pas le livré (livré × taille du colis, comme tfb-panel). Sinon rien ne part, et les photos posées s'effacent.
    $liv = rcLigneLivree($shopId, (int) $b['idLivraison'], (int) $b['idMatiere']);
    $refus = isset($liv['error']) ? [$liv['code'], ['error' => $liv['error']]] : ($q > $liv['plafond'] + 1e-9
        ? [422, ['error' => 'au plus ' . rtrim(rtrim(number_format($liv['plafond'], 2, ',', ''), '0'), ',') . ' : la quantité livrée de cette matière', 'plafond' => $liv['plafond']]] : null);
    if ($refus !== null) {
        foreach ($poses as $c) { @unlink(__DIR__ . '/../../public/' . $c); }
        http_response_code($refus[0]); return $refus[1];
    }
    $texte = trim((string) ($b['texte'] ?? ''));
    $auteur = mb_substr(trim((string) ($b['auteur'] ?? '')), 0, 60);
    if ($auteur !== '') { $texte .= ($texte !== '' ? "\n\n" : '') . '— signalé par ' . $auteur; }
    if ($poses !== []) {
        $base = function_exists('rapBaseUrl') ? rapBaseUrl() : '';
        $texte .= ($texte !== '' ? "\n\n" : '') . 'Photos (' . count($poses) . ') :';
        foreach ($poses as $c) { $texte .= "\n" . ($base !== '' ? $base . '/' : '') . $c; }
    }

    $l = $liv['ligne'];
    $corps = [
        'id_shop' => $shopId,
        'id_material' => (int) $b['idMatiere'],
        // Le SKU et l'unité de la ligne livrée (from_order.twig) : le panel et l'ERP du fournisseur comptent la réclamation
        // dans cette unité-là (note de mémoire du dépôt), jamais dans une autre envoyée par l'écran.
        'supplier_sku' => trim((string) ($l['supplier_sku'] ?? '')) !== '' ? (string) $l['supplier_sku'] : (string) $b['sku'],
        'product_quantity' => $q,
        'id_order' => (int) $b['idLivraison'],
        'id_unit' => (int) ($l['id_unit'] ?? 0) > 0 ? (int) $l['id_unit'] : (int) $b['idUnite'],
        'complaint_reason_code' => (string) $b['motif'],
        'description' => $texte,
        'requested_action' => in_array($b['action'] ?? '', ['REPLACEMENT', 'REFUND', 'CREDIT_NOTE'], true) ? $b['action'] : 'REPLACEMENT',
        'complaint_type' => 'PRODUCT',
        // Annoncer les pièces jointes dès la création, comme l'app cuisine de TF Buddy (ThaiZu/TFB-Kitchen,
        // ComplaintRepository::insert) : le 03/12/2026, sans ce drapeau, la n° 62 a reçu 200 à l'envoi de ses photos
        // et le panel n'en a gardé aucune. Hypothèse à vérifier sur la prochaine réclamation (rcAnnexer rend `gardees`).
        'contains_attachments' => $poses !== [] ? 1 : 0,
    ];
    $fid = $liv['idFournisseur'] ?: (int) ($b['idFournisseur'] ?? 0);
    if ($fid > 0) { $corps['id_supplier'] = $fid; }

    if ($magasin && function_exists('achEcrireMagasin')) {
        [$ok, $r] = achEcrireMagasin('POST', '/material-complaints', $corps);
        $res = $r['corps'] ?? null;
        if (!$ok) {
            // Sans réponse, elle a pu partir : les photos restent (leurs liens sont peut-être déjà chez le fournisseur).
            if (empty($r['incertain'])) { foreach ($poses as $c) { @unlink(__DIR__ . '/../../public/' . $c); } }
            return achEchec($r, 'la réclamation');
        }
    } else {
        [$ok, $res] = PanelApi::post('/material-complaints', $corps);
        if (!$ok) {
            foreach ($poses as $c) { @unlink(__DIR__ . '/../../public/' . $c); }
            http_response_code(502);
            return ['error' => 'le panel a refusé la réclamation : ' . (PanelApi::$lastError ?? 'motif inconnu'),
                'detail' => is_array($res) ? ($res['errors'] ?? null) : null];
        }
    }
    $id = null;
    $res = is_array($res) && is_array($res['data'] ?? null) ? $res['data'] + $res : $res;
    foreach ([$res['inserted_id'] ?? null, $res['id'] ?? null] as $v) { if (is_numeric($v)) { $id = (int) $v; break; } }
    // Les photos en PIÈCES JOINTES du panel (03/12/2026) : les liens de la description restent, le panel ne laissant
    // pas réécrire le texte d'une réclamation après coup ; un échec ici n'annule pas la réclamation déposée.
    $annexes = ($id !== null && $poses !== []) ? rcAnnexer($id, $poses, $shopId) : null;
    if ($poses !== []) {
        try {
            ensureReclamationPhotos();
            foreach ($poses as $c) {
                Db::exec('INSERT INTO panel_reclamation_photo (reclamation_id, shop_id, chemin, cree_le) VALUES (?,?,?,?)',
                    [(int) ($id ?? 0), $shopId, $c, date('Y-m-d H:i:s')]);
            }
        } catch (PDOException $e) { /* les liens sont déjà dans la description */ }
    }
    journalAdd('CEO', 'Réclamation', magasinNom((string) ($b['shopId'] ?? '')) ?? null,
        'Réclamation déposée' . ($id ? ' (#' . $id . ')' : '') . ' — ' . (string) ($b['nomMatiere'] ?? $b['sku'])
        . ' · ' . $corps['product_quantity'] . ' · ' . $corps['complaint_reason_code']
        . ($annexes !== null ? ' · ' . rcAnnexesTexte($annexes) : ''));
    return ['ok' => true, 'id' => $id, 'photos' => $poses, 'annexes' => $annexes !== null ? array_diff_key($annexes, ['reponses' => 1, 'export' => 1]) : null];
}

/**
 * Les photos d'une réclamation en PIÈCES JOINTES du panel (03/12/2026, Sam : « il manque les photos en annexe ») :
 * `POST /material-complaints/{id}/attachments`, multipart `attachments[]` (la route et le champ de l'app cuisine de TF
 * Buddy) ; refusé (4xx), une photo par envoi sous `attachments`. Avec le compte TF Buddy du magasin quand il est là : le
 * Swagger de test (04/12/2026) dit que la route exige « token shop and matching complaint ».
 *
 * Puis `POST /material-complaints/{id}/finalize-export`, pour une réclamation HORS PRODUIT (`$horsProduit`) seulement, et
 * seulement si une pièce est passée, comme non_product.twig : finalisée, elle ne prend plus de pièce jointe, et l'envoi se
 * retente (« Renvoyer les photos ») avant de la finaliser. Jamais pour un produit (décision du 04/12/2026, audit part 6,
 * D13) : le panel TF Buddy ne l'appelle pas (MaterialComplaintRepository::insert : la réclamation, puis ses pièces) et la
 * spécification de test la réserve à une réclamation NON_PRODUCT (400 COMPLAINT_EXPORT_FINALIZATION_NOT_ALLOWED).
 *
 * Un 200 ne prouve rien (03/12/2026, n° 62 : 200 et corps `null`, aucune pièce gardée) : la réponse de TF Buddy dit ce
 * qu'il a gardé (`inserted_id.uploaded`, Swagger de test) ; avec le magasin, le nombre est aussi relu au panel (`gardees`).
 *
 * @param string[] $chemins chemins relatifs à public/ (uploads/reclamations/…)
 * @return array{ok:bool, envoyees:int, gardees:?int, erreur:?string, finalisee:bool, export:?array, reponses:list<array>}
 */
function rcAnnexer(int $id, array $chemins, int $shop = 0, bool $horsProduit = false): array
{
    $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    $f = [];
    foreach ($chemins as $c) {
        $abs = __DIR__ . '/../../public/' . $c;
        $ext = strtolower(pathinfo((string) $c, PATHINFO_EXTENSION));
        if (!preg_match('#^uploads/reclamations/[\w.-]+$#', (string) $c) || !isset($types[$ext]) || !is_file($abs)) { continue; }
        $f[] = ['chemin' => $abs, 'type' => $types[$ext], 'nom' => basename((string) $c)];
    }
    // Le compte du magasin, s'il est là, pour les pièces jointes et la finalisation.
    $peut = property_exists('PanelApi', 'jetonImpose');
    $jeton = $peut && function_exists('tfaJeton') ? tfaJeton() : null;
    $avant = $peut ? PanelApi::$jetonImpose : null;
    if ($jeton !== null) { PanelApi::$jetonImpose = $jeton; }
    try {
        // Ce que le panel a répondu, tel quel (tronqué) : un 200 ne dit pas toujours combien de fichiers il a gardés.
        $brut = static fn (array $x): array => ['code' => $x['code'], 'corps' => mb_substr((string) json_encode($x['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 800)];
        $n = 0; $erreur = 'aucune photo à joindre'; $reponses = [];
        if ($f !== []) {
            $chemin = '/material-complaints/' . $id . '/attachments';
            $r = PanelApi::fichiers($chemin, $f);
            $reponses[] = $brut($r);
            $n = rcPiecesPassees($r, count($f));
            $erreur = $n > 0 ? null : ($r['erreur'] ?? 'aucune pièce gardée');
            if ($n === 0 && $r['code'] >= 400 && $r['code'] < 500) {
                foreach ($f as $x) {
                    $r1 = PanelApi::fichiers($chemin, [$x], 'attachments', false);
                    $reponses[] = $brut($r1);
                    if (($k = rcPiecesPassees($r1, 1)) > 0) { $n += $k; } else { $erreur = $r1['erreur'] ?? $erreur; }
                }
                if ($n > 0) { $erreur = null; }
            }
        }
        $export = null;
        if ($horsProduit && $n > 0) {
            $e = PanelApi::requete('POST', '/material-complaints/' . $id . '/finalize-export', []);
            $export = ['code' => $e['code'], 'erreur' => $e['erreur']] + $brut($e);
        }
        $gardees = $shop > 0 ? rcPiecesAuPanel($shop, $id) : null;
    } finally {
        if ($peut) { PanelApi::$jetonImpose = $avant; }
    }
    if ($gardees === 0 && $n > 0) { $erreur = 'le panel a répondu ' . $reponses[0]['code'] . ' mais n’a gardé aucune pièce jointe'; }
    return ['ok' => $gardees !== null ? $gardees > 0 : $n > 0, 'envoyees' => $n, 'gardees' => $gardees, 'erreur' => $erreur,
        'finalisee' => $export !== null && $export['code'] >= 200 && $export['code'] < 300, 'export' => $export, 'reponses' => $reponses];
}

/**
 * Combien de pièces une réponse d'envoi a gardées : `inserted_id.uploaded` (Swagger de test : {success, uploaded[], failed[]}),
 * sinon, pour une réponse 2xx qui ne le dit pas, le nombre envoyé (`$envoyees`).
 */
function rcPiecesPassees(array $r, int $envoyees): int
{
    if ($r['code'] < 200 || $r['code'] >= 300) { return 0; }
    $d = is_array($r['data'] ?? null) ? $r['data'] : [];
    $x = is_array($d['inserted_id'] ?? null) ? $d['inserted_id'] : (is_array($d['data']['inserted_id'] ?? null) ? $d['data']['inserted_id'] : null);
    return is_array($x) && is_array($x['uploaded'] ?? null) ? count($x['uploaded']) : $envoyees;
}

/** Le nombre de pièces jointes que le panel garde pour une réclamation (lu côté boutique), null s'il ne la rend pas. */
function rcPiecesAuPanel(int $shop, int $id): ?int
{
    $c = rcTrouverReclamation(PanelApi::get('/shops/' . $shop . '/material-complaints'), $id);
    return $c === null ? null : count((array) ($c['attachments'] ?? []));
}

/** La réclamation `$id` dans une réponse du panel, quelle que soit son enveloppe (`data`, `shops[].complaints`…). */
function rcTrouverReclamation(mixed $corps, int $id): ?array
{
    $pile = [$corps];
    while ($pile) {
        $x = array_pop($pile);
        if (!is_array($x)) { continue; }
        if ((int) ($x['id'] ?? 0) === $id && (isset($x['complaint_key']) || isset($x['attachments']) || isset($x['id_material']))) { return $x; }
        foreach ($x as $v) { if (is_array($v)) { $pile[] = $v; } }
    }
    return null;
}

/** Le résultat de rcAnnexer en une ligne de journal. */
function rcAnnexesTexte(array $a): string
{
    if ($a['envoyees'] === 0) { return 'pièces jointes refusées : ' . ($a['erreur'] ?? 'motif inconnu'); }
    return $a['envoyees'] . ' photo(s) envoyée(s) en pièces jointes, '
        . ($a['gardees'] === null ? 'nombre gardé au panel illisible' : $a['gardees'] . ' gardée(s) au panel');
}

/**
 * GET /fournisseurs/reclamation/annexes?shop=&id= — lecture seule, rien n'est écrit : une réclamation telle que le panel
 * la rend au compte consultant (`/consultant/shops/material-complaints`) et telle que la boutique la lit
 * (`/shops/{id}/material-complaints`, la route de l'app cuisine), pour voir ses pièces jointes (03/12/2026 : la n° 62 a
 * reçu un 200 à l'envoi de ses deux photos, et le compte consultant en lit toujours 0).
 */
function ep_reclamation_annexes(): array
{
    $id = (int) ($_GET['id'] ?? 0);
    $shop = (int) ($_GET['shop'] ?? 0);
    if ($id <= 0 || $shop <= 0) { http_response_code(422); return ['error' => 'il manque la réclamation ou le magasin']; }
    if (!PanelApi::configured()) { http_response_code(503); return ['error' => 'compte consultant non configuré']; }
    $out = ['id' => $id, 'shopId' => $shop];
    foreach (['consultant' => '/consultant/shops/material-complaints', 'boutique' => '/shops/' . $shop . '/material-complaints'] as $k => $chemin) {
        $r = PanelApi::sondeGet($chemin, 20);
        $out[$k] = ['chemin' => $chemin, 'code' => $r['code'], 'erreur' => $r['erreur'], 'reclamation' => rcTrouverReclamation($r['corps'], $id)];
    }
    return $out;
}

/**
 * POST /fournisseurs/reclamation/annexes {id, shopId} — joindre au panel les photos qu'une réclamation déjà déposée garde
 * au cockpit (panel_reclamation_photo), pour celles parties en liens seulement (avant le 03/12/2026, la n° 62). Refusé si
 * le panel compte déjà au moins autant de pièces jointes que de photos gardées : rien n'est envoyé deux fois.
 */
function wr_reclamation_annexes(): array
{
    $b = body();
    $id = (int) ($b['id'] ?? 0);
    $shop = (int) ($b['shopId'] ?? 0);
    if ($id <= 0 || $shop <= 0) { http_response_code(422); return ['error' => 'il manque la réclamation ou le magasin']; }
    if (!PanelApi::configured()) { http_response_code(503); return ['error' => 'compte consultant non configuré']; }
    $photos = rcPhotosDe($shop)[$id] ?? [];
    if ($photos === []) { http_response_code(404); return ['error' => 'aucune photo gardée pour la réclamation ' . $id . ' de ce magasin']; }
    $r = PanelApi::get('/consultant/shops/material-complaints');
    if (!is_array($r)) { http_response_code(502); return ['error' => 'le panel n’a pas rendu les réclamations']; }
    $c = null;
    foreach ((array) ($r['shops'] ?? []) as $s) {
        if ((int) ($s['shop_id'] ?? 0) !== $shop) { continue; }
        foreach ((array) ($s['complaints'] ?? []) as $x) { if (is_array($x) && (int) ($x['id'] ?? 0) === $id) { $c = $x; } }
    }
    if ($c === null) { http_response_code(404); return ['error' => 'réclamation ' . $id . ' introuvable au panel pour ce magasin']; }
    $deja = count((array) ($c['attachments'] ?? []));
    if ($deja >= count($photos)) { http_response_code(409); return ['error' => 'le panel a déjà ' . $deja . ' pièce(s) jointe(s) pour cette réclamation', 'deja' => $deja]; }
    $a = rcAnnexer($id, $photos, $shop);
    journalAdd('CEO', 'Réclamation', magasinNom((string) $shop) ?? null, 'Réclamation #' . $id . ' — ' . rcAnnexesTexte($a));
    if (!$a['ok']) { http_response_code(502); return ['error' => 'le panel a refusé les pièces jointes : ' . $a['erreur'], 'annexes' => $a]; }
    return ['ok' => true, 'id' => $id, 'annexes' => $a];
}
