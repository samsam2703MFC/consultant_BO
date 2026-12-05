<?php
declare(strict_types=1);

/**
 * Le dashboard magasin › Les chiffres › Frais (16/11/2026, maquette docs/maquettes/frais-tva) : les frais du mois tels
 * que le panel les rend, et pour chaque poste « TVA comprise ? » et le taux. Le calcul (lecture des frais, choix, part
 * hors TVA, P&L hors TVA) est dans src/pnl_ht.php, partagé avec le cockpit du siège ; ici, les deux routes de l'onglet.
 *
 *   GET  /exploitation/frais?shop=4[&mois=2026-11]         l'onglet Frais : les frais du mois au panel, le choix de chaque poste
 *   POST /exploitation/frais/tva {shop, poste, tva, taux}   le choix d'un poste ; `tva` : true, false, ou null (à indiquer)
 *   POST /exploitation/frais/ajout {shop, nom, type, montant, base, mois, repeter, tva, taux}
 *                                                           un frais ajouté au panel, ce mois seulement ou mois après mois
 *   POST /exploitation/frais/annuler {shop, lot}            un ajout défait : ses lignes supprimées au panel
 *   POST /exploitation/frais/modifier {shop, id, mois, type, date, montant, description}   une ligne corrigée (04/12/2026)
 *   POST /exploitation/frais/supprimer {shop, id, mois}     une ligne supprimée, quelle qu'en soit l'origine (04/12/2026)
 *   POST /exploitation/frais/copier {shop, mois, remplace}  « Copier du mois précédent », comme le panel (04/12/2026)
 *   POST /exploitation/frais/poste {shop, mois, poste, montant}   le montant d'un poste de la structure de marque (05/12/2026)
 *
 * La structure de marque (05/12/2026, shared/src/frais_structure.php ; Sam : « ils ne pourront remplir que les postes
 * retenus par la marque ») : dès que le siège l'a publiée, l'onglet rend `structure` (les postes par groupe, leur montant
 * du mois, leur TVA, le hors TVA face au CA hors TVA) et le magasin ne saisit plus que le montant de chaque poste
 * (/exploitation/frais/poste). Ajouter, modifier ou supprimer une ligne libre, et choisir la TVA d'un poste, sont alors
 * refusés (409) ; « Copier du mois précédent » reste. Une correction du siège ne se signale pas ici : le montant seul.
 *
 * Tables : `panel_frais_tva` (ensureFraisTva, src/pnl_ht.php) ; `panel_frais_ajout` (ensureFraisAjout, ci-dessous), les
 * lignes que le dashboard a créées au panel, pour pouvoir les défaire. Toutes les écritures partent avec le compte TF Buddy
 * du magasin seul, et le bon : modifier, supprimer et copier depuis le 04/12/2026 (audit de reprise F, bloquants 1-3) ;
 * « Ajouter un frais » et « Annuler cet ajout » depuis le 05/12/2026 (audit complet, part 3, B5 : ils écrivaient avec le
 * compte du cockpit), avec le corps du panel {id_cost, date, amount, description}. Les lectures gardent le cockpit en repli.
 */

/* --- les routes ------------------------------------------------------------------------------------------------------- */

/**
 * Le mois demandé (AAAA-MM, de janvier 2020 à décembre de l'année prochaine), sinon le mois en cours. Les mois à venir se
 * lisent (04/12/2026, audit de reprise F, gênant 6) : le panel montre n'importe quel mois, et les frais posés pour la suite
 * de l'année doivent se voir.
 */
function phMoisDemande(mixed $v): string
{
    $m = is_string($v) ? trim($v) : '';
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) && $m >= '2020-01' && $m <= phMoisMax() ? $m : date('Y-m');
}

/** Le dernier mois lisible : décembre de l'année prochaine. */
function phMoisMax(): string { return ((int) date('Y') + 1) . '-12'; }

/** GET /exploitation/frais?shop=4[&mois=AAAA-MM][&rafraichir=1] — l'onglet Frais du dashboard. */
function ep_exploitation_frais(): array
{
    $shop = (int) ($_GET['shop'] ?? 0);
    if ($shop <= 0) { http_response_code(400); return ['error' => 'magasin attendu (shop)']; }
    $ym = phMoisDemande($_GET['mois'] ?? null);
    $base = ['shop' => (string) $shop, 'mois' => $ym, 'moisMax' => phMoisMax(), 'taux' => PH_TAUX, 'tauxOui' => PH_TAUX_OUI,
        'source' => 'le panel : frais du magasin du mois (/shops/{id}/costs?period=' . $ym . ')'];
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return $base + ['indispo' => true, 'motif' => 'compte du panel non configuré']; }
    // Les lignes du mois, lues comme le panel TF Buddy les lit (04/12/2026, E18) ; les postes en sont tirés et gardés pour le
    // P&L (`phF:`), qui compte ainsi les mêmes frais. Sans réponse : la lecture gardée d'avant, sans le détail des lignes.
    $brut = phLireMois($shop, $ym);
    if ($brut !== null) {
        $liste = phListeDuMagasin($brut, $shop);
        $P = ['lu' => true, 'le' => time(), 'lignes' => phLignesPanel($liste)];
        phGarderFrais($shop, $ym, $P['lignes']);
        $detail = phDetailLignes($liste, $shop);
    } else {
        $P = phFraisPanel([$shop], $ym, !empty($_GET['rafraichir']))[$shop] ?? ['lu' => false, 'le' => null, 'lignes' => []];
        $detail = null;
    }
    $F = phFraisMois($P['lignes'], phChoix([$shop])[$shop] ?? []);
    // Ce que ça change dans le P&L du jour : les frais que le panel alloue à aujourd'hui (daily-summary.shop_cost).
    $jour = null;
    if ($ym === date('Y-m') && $F['part'] !== null) {
        $ds = PanelApi::get('/shops/' . $shop . '/statistics/daily-summary?date=' . date('Y-m-d'));
        $oh = is_array($ds) ? nombreOuNull($ds, ['shop_cost']) : null;
        if ($oh !== null && $oh > 0) { $jour = ['date' => date('Y-m-d'), 'saisi' => round($oh, 2), 'ht' => round($oh * $F['part'], 2)]; }
    }
    return $base + ['lu' => $P['lu'], 'luLe' => $P['le'] ? date('c', (int) $P['le']) : null, 'jour' => $jour,
        'types' => phTypesFrais(), 'ajouts' => phAjoutsRecents($shop), 'detail' => $detail,
        'structure' => phStructureMois($shop, $ym, $detail, $brut !== null ? count($liste) : 0)] + $F;
}

/**
 * Le mois du magasin face à la structure de marque publiée (05/12/2026) : les postes par groupe, leur montant, leur hors
 * TVA, la part du CA hors TVA face au repère ; `nLignes`, les lignes que TF Buddy porte pour le mois (ce que « Copier du
 * mois précédent » remplace). Null tant que rien n'est publié ; `lu` faux quand TF Buddy n'a pas rendu les lignes. Les
 * lignes hors structure ne sont pas rendues : le siège les rattache ou les efface.
 */
function phStructureMois(int $shop, string $ym, ?array $detail, int $nLignes): ?array
{
    $S = function_exists('ffPubliee') ? ffPubliee() : null;
    if ($S === null) { return null; }
    if ($detail === null) { return ['lu' => false]; }
    $v = ffVue($S, $detail, ffCaHt([$shop], $ym)[$shop] ?? null);
    unset($v['hors'], $v['horsTotal'], $v['lignes']);
    return ['lu' => true, 'clos' => ffMoisClos($ym), 'nLignes' => $nLignes] + $v;
}

/** Le refus d'un geste libre sur les frais quand la marque a publié sa structure : le magasin remplit ses postes, rien d'autre. */
function phRefusStructure(): ?array
{
    if (!function_exists('ffPubliee') || ffPubliee() === null) { return null; }
    http_response_code(409);
    return ['ok' => false, 'structure' => true, 'relire' => true, 'error' => 'Les postes de frais sont donnés par la marque : saisissez le montant de chaque poste.'];
}

/**
 * POST /exploitation/frais/poste {shop, mois, poste, montant} — le montant d'un poste de la structure pour le mois, écrit
 * dans TF Buddy avec le compte du magasin seul, et le bon. Le mois est relu avant : sans ligne pour le poste, elle est
 * créée (au 1er du mois, au type et au nom du poste) ; sinon elle prend le montant (ffPoserMontant). Un montant vide ou
 * nul remet le poste « à remplir ».
 */
function wr_exploitation_frais_poste(): array
{
    $b = body();
    $shop = (int) ($b['shop'] ?? 0);
    $mois = phMoisCorps($b['mois'] ?? null);
    $pid = is_string($b['poste'] ?? null) ? $b['poste'] : '';
    if ($shop <= 0 || $mois === null || $pid === '') { http_response_code(400); return ['ok' => false, 'error' => 'magasin, mois et poste attendus']; }
    $S = function_exists('ffPubliee') ? ffPubliee() : null;
    if ($S === null) { http_response_code(409); return ['ok' => false, 'relire' => true, 'error' => 'La marque n’a pas publié de structure de frais.']; }
    $montant = $b['montant'] ?? null;
    if ($montant === '') { $montant = null; }
    if ($montant !== null && (!is_numeric($montant) || (float) $montant < 0 || (float) $montant > PH_MONTANT_MAX)) { http_response_code(422); return ['ok' => false, 'error' => 'Le montant : un nombre positif, ou vide.']; }
    $montant = $montant === null || (float) $montant <= 0 ? null : round((float) $montant, 2);
    $poste = null;
    foreach ($S['postes'] as $p) { if (!empty($p['retenu']) && (string) $p['id'] === $pid) { $poste = $p; } }
    if ($poste === null) { http_response_code(404); return ['ok' => false, 'relire' => true, 'error' => 'Ce poste n’est plus dans la structure de la marque : relisez.']; }
    if (($refus = phRefusCompte($shop, 'la saisie des frais')) !== null) { return $refus; }
    $liste = phRelireMois($shop, $mois);
    if ($liste === null) { http_response_code(502); return ['ok' => false, 'error' => 'TF Buddy ne rend pas les frais de ' . phMoisLib($mois) . ' : rien n’est écrit. Relisez.']; }
    $idx = ffIndex($S);
    $lignes = array_values(array_filter(phDetailLignes($liste, $shop), static fn ($l) => (string) (($idx[phCle((string) $l['poste'])] ?? [])['id'] ?? '') === $pid));
    $dernier = null; $sans = false;
    $ecrire = static function (string $m, string $chemin, ?array $corps) use (&$dernier, &$sans): array {
        $r = tfaMagasin($m, $chemin, $corps);
        if ($r === null) { $sans = true; return ['code' => 401, 'corps' => null]; }
        $dernier = $r;
        return ['code' => (int) $r['code'], 'corps' => $r['corps'] ?? null];
    };
    $r = ffPoserMontant($ecrire, $shop, $mois, $poste, $lignes, $montant);
    if (!$r['ok']) {
        if ($sans) { return phRefusCompte($shop, 'la saisie des frais') ?? tfaErreur(403, 'Connectez le compte TF Buddy du magasin.'); }
        phOublierFrais($shop, [$mois]);
        if ($r['incertain']) { return phIncertain(); }
        if ($dernier === null) { http_response_code(422); return ['ok' => false, 'error' => 'Ce poste ne peut pas être saisi : ' . (string) $r['erreur'] . '. Prévenez la marque.']; }
        return phEchecTfb($dernier, 'la saisie du frais') + ['relire' => true];
    }
    if ($r['fait'] !== 'rien') {
        phOublierFrais($shop, [$mois]);
        tfaJournal('frais', $shop, '« ' . $poste['nom'] . ' » de ' . phMoisLib($mois) . ' : ' . ($montant === null ? 'vidé' : number_format($montant, 2, ',', ' ') . ' €'));
    }
    return ['ok' => true, 'mois' => [$mois], 'fait' => $r['fait'], 'texte' => $montant === null ? '« ' . $poste['nom'] . ' » est à remplir.' : '« ' . $poste['nom'] . ' » enregistré dans TF Buddy.'];
}

/** POST /exploitation/frais/tva {shop, poste, tva: true|false|null, taux} — le choix d'un poste, gardé d'un mois à l'autre. */
function wr_exploitation_frais_tva(): array
{
    if (($refus = phRefusStructure()) !== null) { return $refus; }   // la TVA d'un poste est celle de la structure (05/12/2026)
    $b = body();
    $shop = (int) ($b['shop'] ?? 0);
    $lib = trim((string) ($b['poste'] ?? ''));
    if ($shop <= 0 || $lib === '') { http_response_code(400); return ['error' => 'magasin et poste attendus']; }
    $tva = $b['tva'] ?? null;
    if ($tva !== null && !is_bool($tva)) { http_response_code(422); return ['error' => 'tva : true, false ou null']; }
    $taux = $b['taux'] ?? null;
    if ($taux !== null && (!is_numeric($taux) || (float) $taux < 0 || (float) $taux > 30)) { http_response_code(422); return ['error' => 'taux : entre 0 et 30 %']; }
    $taux = $tva === null ? null : ($taux !== null ? round((float) $taux, 2) : ($tva ? PH_TAUX_OUI : 0.0));
    $cle = phEnregistrerChoix($shop, $lib, $tva, $taux);
    phPerimerResultat();
    return ['ok' => true, 'poste' => $cle, 'tva' => $tva, 'taux' => $taux];
}

/** Le choix « TVA comprise » et le taux d'un poste, gardé pour le magasin ; rend la clé du poste. */
function phEnregistrerChoix(int $shop, string $lib, ?bool $tva, ?float $taux): string
{
    $cle = phCle($lib);
    ensureFraisTva();
    Db::exec('DELETE FROM panel_frais_tva WHERE shop_id = ? AND poste = ?', [(string) $shop, $cle]);
    Db::exec('INSERT INTO panel_frais_tva (shop_id, poste, libelle, tva_comprise, taux, maj_le, maj_par) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [(string) $shop, $cle, mb_substr($lib, 0, 190), $tva === null ? null : ($tva ? 1 : 0), $taux, date('Y-m-d H:i:s'), phQui()]);
    return $cle;
}

/** Le nom de qui écrit (la session), pour les journaux ; null sans session. */
function phQui(): ?string
{
    $qui = function_exists('accesIdentite') ? accesIdentite() : null;
    return is_array($qui) && isset($qui['nom']) ? mb_substr((string) $qui['nom'], 0, 120) : null;
}

/**
 * Après un choix : le Résultat gardé d'aujourd'hui (jour, semaine, mois) part périmé — il reste servi et se refait en
 * arrière-plan, avec les nouveaux frais hors TVA.
 */
function phPerimerResultat(): void
{
    $auj = date('Y-m-d');
    foreach (['exJour:' . $auj, 'exPer:semaine:' . $auj, 'exPer:mois:' . $auj] as $cle) {
        try {
            $c = setting($cle);
            if (!is_array($c) || !isset($c['le'])) { continue; }
            $c['le'] = time() - (int) ($c['ttl'] ?? 0) - 1;
            Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$cle, json_encode($c, JSON_UNESCAPED_UNICODE)]);
        } catch (Throwable $e) { /* il expirera de lui-même */ }
    }
}

/* --- ajouter un frais au panel (21/11/2026) ----------------------------------------------------------------------------
 * Demande : « rajouter un frais (faire un formulaire) et que ce frais se reporte sur toute l'année ». Le formulaire de
 * l'onglet Frais crée la ligne au panel (POST /shops/{id}/costs) pour chaque mois choisi : ce mois seulement, de ce mois
 * à décembre, ou toute l'année (janvier → décembre). Le montant se saisit par mois, ou en total réparti sur les mois.
 *
 * Le Swagger du panel ne décrit ni corps ni réponse des routes de frais. Forme lue au panel le 21/11/2026
 * (panel/tools/sonde_frais.php) : une ligne du magasin est {id, id_shop, id_cost, date: AAAA-MM-01, amount,
 * description, cost_name} — `id_cost` l'un des 9 types de /costs, `cost_name` son nom, `description` le libellé saisi ;
 * aucun champ de TVA (la TVA du poste reste au cockpit, panel_frais_tva). Le corps reprend les champs d'une ligne déjà
 * saisie au magasin (le gabarit), sinon cette forme ; un refus du panel remonte tel quel, avec son message, et les mois
 * suivants ne partent pas. Le panel ne rend pas l'identifiant de la ligne créée : il se retrouve à la relecture (la
 * ligne de même libellé et de même montant, la plus récente), sinon au moment d'annuler.
 *
 * Le panel reporte peut-être lui-même un frais d'un mois à l'autre : le mois qui suit le premier est relu avant et après
 * sa création (/shops/{id}/costs?period=, la lecture de l'onglet et du panel). S'il porte le frais une fois de plus, rien
 * d'autre n'est créé — sinon le frais compterait deux fois. À la fin, chaque mois est relu : `vu` dit si le panel le
 * montre. Chaque ligne créée est gardée (`panel_frais_ajout`) : « Annuler cet ajout » les supprime au panel.
 */

const PH_REPETER = ['mois', 'fin', 'annee'];   // ce mois seulement · de ce mois à décembre · janvier → décembre
const PH_TYPES_TTL = 86400;                    // les types de frais du panel (/costs) : relus chaque jour
const PH_MONTANT_MAX = 1000000.0;
// Le libellé saisi d'une ligne de frais, par ordre de préférence (`cost_name` est la catégorie, pas un libellé).
const PH_CLES_LIBELLE = ['description', 'name', 'label', 'title'];

function ensureFraisAjout(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS panel_frais_ajout ('
        . 'shop_id VARCHAR(16) NOT NULL,'
        . 'lot VARCHAR(32) NOT NULL,'             // un envoi du formulaire : une ligne par mois
        . 'mois CHAR(7) NOT NULL,'
        . 'poste VARCHAR(190) NOT NULL,'
        . 'montant DECIMAL(12,2) NOT NULL,'
        . 'panel_id VARCHAR(64) NULL,'            // l'identifiant de la ligne au panel, s'il l'a rendu
        . 'cree_le DATETIME NOT NULL,'
        . 'cree_par VARCHAR(120) NULL,'
        . 'annule_le DATETIME NULL,'
        . 'PRIMARY KEY (shop_id, lot, mois)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/** Les types de frais d'une réponse de `GET /costs` : [['id', 'nom']]. */
function phTypesLus(mixed $r): array
{
    $t = [];
    foreach (phListePanel($r) as $x) {
        if (!is_array($x) || !isset($x['id']) || !is_scalar($x['id']) || (string) $x['id'] === '') { continue; }
        $nom = '';
        foreach (array_merge(PH_CLES_LIBELLE, ['type_name']) as $c) { if (is_string($x[$c] ?? null) && trim($x[$c]) !== '') { $nom = trim($x[$c]); break; } }
        $t[] = ['id' => (string) $x['id'], 'nom' => $nom !== '' ? mb_substr($nom, 0, 120) : 'Type ' . $x['id']];
    }
    return $t;
}

/** Les types de frais du panel (/costs) : [['id' => '3', 'nom' => 'Loyer']], gardés un jour dans `phTypes`. */
function phTypesFrais(bool $relire = false): array
{
    $g = null;
    try { $g = setting('phTypes'); } catch (Throwable $e) { /* sans réglages */ }
    $vieux = is_array($g) && is_array($g['t'] ?? null) ? $g['t'] : null;
    if (!$relire && $vieux !== null && (int) ($g['q'] ?? 0) > time() - PH_TYPES_TTL) { return $vieux; }
    $r = class_exists('PanelApi') && PanelApi::configured() ? PanelApi::get('/costs') : null;
    if (!is_array($r)) {
        // Un panel muet : la dernière liste reste servie, et la lecture se retente dans dix minutes, pas à chaque appel.
        try { Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['phTypes', json_encode(['q' => time() - PH_TYPES_TTL + 600, 't' => $vieux ?? []], JSON_UNESCAPED_UNICODE)]); }
        catch (Throwable $e) { /* relu la prochaine fois */ }
        return $vieux ?? [];
    }
    $t = phTypesLus($r);
    try { Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['phTypes', json_encode(['q' => time(), 't' => $t], JSON_UNESCAPED_UNICODE)]); }
    catch (Throwable $e) { /* relu la prochaine fois */ }
    return $t;
}

/** Les mois d'un ajout : ce mois seulement, de ce mois à décembre, ou janvier → décembre de son année. */
function phMoisCibles(string $ym, string $repeter): array
{
    $y = substr($ym, 0, 4);
    $de = $repeter === 'annee' ? 1 : (int) substr($ym, 5, 2);
    $a = $repeter === 'mois' ? (int) substr($ym, 5, 2) : 12;
    $out = [];
    for ($m = $de; $m <= $a; $m++) { $out[] = $y . '-' . str_pad((string) $m, 2, '0', STR_PAD_LEFT); }
    return $out;
}

/** Le montant de chaque mois : le même chaque mois, ou un total réparti au centime (le dernier mois prend l'arrondi). */
function phMontants(float $montant, string $base, int $n): array
{
    $n = max(1, $n);
    if ($base !== 'total') { return array_fill(0, $n, round($montant, 2)); }
    $c = (int) round($montant * 100);
    $u = intdiv($c, $n);
    $out = array_fill(0, $n, $u / 100.0);
    $out[$n - 1] = ($c - $u * ($n - 1)) / 100.0;
    return $out;
}

/** Le champ du type de frais d'une ligne du panel (id_cost, cost_id, cost_type_id, type_id, category_id…) ? */
function phCleType(string $k): bool
{
    return (bool) preg_match('/^(id_?cost(_?type)?|cost(_?type)?_?id|id_?type|type_?id|id_?category|category_?id)$/i', $k);
}

/**
 * Le corps de la ligne au panel. Avec un gabarit : ses champs, remplis — magasin, type, montant, libellé (le premier
 * champ de PH_CLES_LIBELLE présent), mois ou dates au format de la ligne lue (AAAA-MM, AAAA-MM-JJ, avec l'heure) ;
 * l'identifiant, les horodatages, le nom de la catégorie (`cost_name`), les objets imbriqués et les champs inconnus ne se
 * reprennent pas. Sans gabarit : la forme lue au panel, {id_shop, id_cost, date, amount, description}. Chaque ligne
 * couvre son mois, jamais plus : deux lignes ne se chevauchent pas.
 * @param array{shop: int, type: ?string, nom: string, montant: float, mois: string, jour?: int} $v
 */
function phCorpsFrais(?array $g, array $v): array
{
    // Le jour choisi (04/12/2026, gênant 6 : le panel prend n'importe quel jour), borné à la fin du mois ; le 1er sinon.
    $ym = $v['mois']; $fin = (int) date('t', strtotime($ym . '-01'));
    $du = $ym . '-' . str_pad((string) max(1, min((int) ($v['jour'] ?? 1), $fin)), 2, '0', STR_PAD_LEFT); $au = $ym . '-' . $fin;
    $date = static function (mixed $modele, string $jour, string $heure): string|int {
        if (is_int($modele) || (is_string($modele) && preg_match('/^\d{1,2}$/', $modele))) { return (int) substr($jour, 5, 2); }
        if (is_string($modele) && preg_match('/^\d{4}-\d{2}$/', $modele)) { return substr($jour, 0, 7); }
        if (is_string($modele) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $modele)) { return $jour . ' ' . $heure; }
        return $jour;
    };
    if ($g === null || $g === []) {
        return ['id_shop' => $v['shop']] + ($v['type'] !== null ? ['id_cost' => is_numeric($v['type']) ? (int) $v['type'] : $v['type']] : [])
            + ['date' => $du, 'amount' => $v['montant'], 'description' => $v['nom']];
    }
    $cleNom = null;
    foreach (PH_CLES_LIBELLE as $l) { foreach (array_keys($g) as $k) { if (is_string($k) && strtolower($k) === $l) { $cleNom = $k; break 2; } } }
    $c = []; $montant = false; $periode = false; $type = false;
    foreach ($g as $k => $x) {
        if (!is_string($k) || is_array($x)) { continue; }
        $lk = strtolower($k);
        if ($lk === 'id' || $lk === 'cost_name' || preg_match('/created|updated|deleted|insert|modif|timestamp/', $lk)) { continue; }
        if (preg_match('/^(id_?shop|shop_?id|shop)$/', $lk)) { $c[$k] = $v['shop']; }
        elseif (phCleType($lk)) { $type = true; if ($v['type'] !== null) { $c[$k] = is_numeric($v['type']) ? (int) $v['type'] : $v['type']; } }
        elseif (!$montant && in_array($lk, PH_CLES_MONTANT, true)) { $c[$k] = $v['montant']; $montant = true; }
        elseif ($k === $cleNom) { $c[$k] = $v['nom']; }
        elseif (in_array($lk, ['period', 'month'], true)) { $c[$k] = $date($x, $du, '00:00:00'); $periode = true; }
        elseif (in_array($lk, ['date', 'date_from', 'from_date', 'start_date', 'valid_from', 'from', 'start'], true)) { $c[$k] = $date($x, $du, '00:00:00'); $periode = true; }
        elseif (in_array($lk, ['date_to', 'to_date', 'end_date', 'valid_to', 'to', 'end'], true)) { $c[$k] = $date($x, $au, '23:59:59'); }
        elseif ($lk === 'year') { $c[$k] = (int) substr($ym, 0, 4); }
    }
    if (!$montant) { $c['amount'] = $v['montant']; }
    if ($cleNom === null) { $c['description'] = $v['nom']; }
    if (!$periode) { $c['date'] = $du; }
    if (!$type && $v['type'] !== null) { $c['id_cost'] = is_numeric($v['type']) ? (int) $v['type'] : $v['type']; }
    return $c;
}

/**
 * L'identifiant de la ligne créée, d'après la réponse du panel : `inserted_id` (POST /shops/{s}/costs rend 201
 * {status, message, inserted_id}, openapi de TF Buddy), sinon à la racine, sous data, item, cost… ; null sinon.
 */
function phIdCree(mixed $res): ?string
{
    if (!is_array($res)) { return null; }
    foreach ([$res, is_array($res['data'] ?? null) ? $res['data'] : []] as $x) {
        if (isset($x['inserted_id']) && (is_int($x['inserted_id']) || (is_string($x['inserted_id']) && ctype_digit($x['inserted_id']))) && (int) $x['inserted_id'] > 0) { return (string) $x['inserted_id']; }
    }
    $d = is_array($res['data'] ?? null) ? $res['data'] : [];
    foreach ([$res, $d, $res['item'] ?? null, $res['cost'] ?? null, $res['shop_cost'] ?? null, $d['item'] ?? null, $d['cost'] ?? null, $d['shop_cost'] ?? null] as $x) {
        if (is_array($x) && isset($x['id']) && is_scalar($x['id']) && (string) $x['id'] !== '') { return (string) $x['id']; }
    }
    return isset($res['data']) && is_int($res['data']) ? (string) $res['data'] : null;
}

/** Combien de lignes d'une lecture du panel portent ce frais : l'identifiant créé, ou le même montant et le même libellé ou type. */
function phCompterFrais(mixed $r, string $nom, float $montant, ?string $type, ?string $id = null): int
{
    $n = 0; $cle = phCle($nom);
    foreach (phListePanel($r) as $x) {
        if (!is_array($x)) { continue; }
        if ($id !== null && isset($x['id']) && is_scalar($x['id']) && (string) $x['id'] === $id) { $n++; continue; }
        $m = null;
        foreach (PH_CLES_MONTANT as $c) { if (isset($x[$c]) && is_numeric($x[$c])) { $m = (float) $x[$c]; break; } }
        if ($m === null || abs($m - $montant) > 0.005) { continue; }
        $ok = false;
        foreach (PH_CLES_LIBELLE as $c) { if (is_string($x[$c] ?? null) && phCle($x[$c]) === $cle) { $ok = true; break; } }
        if (!$ok && $type !== null) { foreach ($x as $k => $val) { if (is_string($k) && phCleType($k) && is_scalar($val) && (string) $val === $type) { $ok = true; break; } } }
        if ($ok) { $n++; }
    }
    return $n;
}

/**
 * L'identifiant d'une ligne de frais retrouvée dans une lecture du panel : même libellé, même montant ; la plus récente
 * (l'identifiant le plus grand) parmi celles qui ne sont pas déjà dans $pris. Null sinon.
 */
function phIdLigne(mixed $r, string $nom, float $montant, array $pris = []): ?string
{
    $cle = phCle($nom); $id = null;
    foreach (phListePanel($r) as $x) {
        if (!is_array($x) || !isset($x['id']) || !is_scalar($x['id']) || in_array((string) $x['id'], $pris, true)) { continue; }
        $m = null;
        foreach (PH_CLES_MONTANT as $c) { if (isset($x[$c]) && is_numeric($x[$c])) { $m = (float) $x[$c]; break; } }
        if ($m === null || abs($m - $montant) > 0.005) { continue; }
        $ok = false;
        foreach (PH_CLES_LIBELLE as $c) { if (is_string($x[$c] ?? null) && phCle($x[$c]) === $cle) { $ok = true; break; } }
        if ($ok && ($id === null || (is_numeric($x['id']) && is_numeric($id) ? (int) $x['id'] > (int) $id : strcmp((string) $x['id'], $id) > 0))) { $id = (string) $x['id']; }
    }
    return $id;
}

/** Les identifiants de lignes du panel déjà rattachés à un ajout du magasin encore en place (non annulé). */
function phIdsPris(int $shop): array
{
    try { return array_map('strval', array_column(Db::rows('SELECT panel_id FROM panel_frais_ajout WHERE shop_id = ? AND panel_id IS NOT NULL AND annule_le IS NULL', [(string) $shop]), 'panel_id')); }
    catch (Throwable $e) { return []; }
}

/** Le refus d'une écriture faite avec le compte du magasin (tfaEcrireMagasin, tfaMagasin) : le code, le nom de l'erreur de TF Buddy, le détail des champs (05/12/2026, part 3, B5). */
function phMotifMagasin(array $r): string
{
    $c = is_array($r['corps'] ?? null) ? $r['corps'] : [];
    $nom = is_scalar($c['description'] ?? $c['message'] ?? null) ? trim((string) ($c['description'] ?? $c['message'])) : '';
    $m = 'HTTP ' . (int) ($r['code'] ?? 0) . ($nom !== '' ? ' : ' . mb_substr($nom, 0, 200) : (!empty($r['erreur']) ? ' : ' . (string) $r['erreur'] : ''));
    $e = $c['errors'] ?? null;
    if (is_array($e) && $e !== []) { $m .= ' · ' . mb_substr((string) json_encode($e, JSON_UNESCAPED_UNICODE), 0, 300); }
    return $m;
}

/**
 * Après un ajout ou une annulation : les frais gardés des mois touchés (onglet Frais), et pour les mois passés les frais
 * gravés jour par jour (dsJ, dsM) et le P&L mensuel du panel (pnlM) se relisent ; le Résultat d'aujourd'hui part périmé.
 */
function phOublierFrais(int $shop, array $mois): void
{
    $ce = date('Y-m');
    try {
        foreach ($mois as $m) {
            Db::exec('DELETE FROM ceo_app_setting WHERE `key` = ?', ['phF:' . $shop . ':' . $m]);
            if ($m > $ce) { continue; }
            Db::exec('DELETE FROM ceo_app_setting WHERE `key` = ?', ['dsM:' . $shop . ':' . $m]);
            Db::exec('DELETE FROM ceo_app_setting WHERE `key` LIKE ?', ['dsJ:' . $shop . ':' . $m . '-%']);
        }
        Db::exec('DELETE FROM ceo_app_setting WHERE `key` = ?', ['pnlM:' . $shop]);
    } catch (Throwable $e) { /* les gardes expireront d'elles-mêmes */ }
    phPerimerResultat();
}

/** POST /exploitation/frais/ajout — un frais ajouté au panel, pour un mois ou mois après mois (voir plus haut). */
function wr_exploitation_frais_ajout(): array
{
    if (($refus = phRefusStructure()) !== null) { return $refus; }   // structure de marque publiée : les postes seuls (05/12/2026)
    $b = body();
    $shop = (int) ($b['shop'] ?? 0);
    $nom = trim((string) preg_replace('/\s+/u', ' ', is_string($b['nom'] ?? null) ? $b['nom'] : ''));
    $type = isset($b['type']) && is_scalar($b['type']) && trim((string) $b['type']) !== '' ? trim((string) $b['type']) : null;
    $montant = $b['montant'] ?? null;
    $base = ($b['base'] ?? 'mois') === 'total' ? 'total' : 'mois';
    $repeter = (string) ($b['repeter'] ?? 'mois');
    $ym = is_string($b['mois'] ?? null) ? trim($b['mois']) : '';
    $tva = $b['tva'] ?? null;
    $taux = $b['taux'] ?? null;
    $jour = $b['jour'] ?? 1;
    if ($shop <= 0 || $nom === '') { http_response_code(400); return ['error' => 'magasin et libellé attendus']; }
    if (!is_numeric($jour) || (int) $jour != $jour || (int) $jour < 1 || (int) $jour > 31) { http_response_code(422); return ['error' => 'jour : de 1 à 31']; }
    $jour = (int) $jour;
    if (mb_strlen($nom) > 120) { http_response_code(422); return ['error' => 'libellé : 120 caractères au plus']; }
    if (!is_numeric($montant) || (float) $montant <= 0 || (float) $montant > PH_MONTANT_MAX) { http_response_code(422); return ['error' => 'montant : un nombre positif']; }
    if (!in_array($repeter, PH_REPETER, true)) { http_response_code(422); return ['error' => 'repeter : mois, fin ou annee']; }
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym) || abs((int) substr($ym, 0, 4) - (int) date('Y')) > 1) { http_response_code(422); return ['error' => 'mois : AAAA-MM, de l’année passée à l’année prochaine']; }
    if ($tva !== null && !is_bool($tva)) { http_response_code(422); return ['error' => 'tva : true, false ou null']; }
    if ($taux !== null && (!is_numeric($taux) || (float) $taux < 0 || (float) $taux > 30)) { http_response_code(422); return ['error' => 'taux : entre 0 et 30 %']; }
    // Le compte TF Buddy du magasin, et le bon, avant tout appel (05/12/2026, audit complet, part 3, B5) : jamais le compte
    // du cockpit à sa place, le jeton d'un autre magasin refusé.
    if (($refus = tfaBonMagasin($shop, 'l’ajout des frais')) !== null) { return $refus; }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { http_response_code(503); return ['error' => 'compte du panel non configuré']; }
    if ($type !== null) {
        $types = phTypesFrais();
        if ($types !== [] && !in_array($type, array_column($types, 'id'), true)) { http_response_code(422); return ['error' => 'type de frais inconnu du panel']; }
    }
    @set_time_limit(120);
    $mois = phMoisCibles($ym, $repeter);
    $montants = phMontants((float) $montant, $base, count($mois));
    $lot = bin2hex(random_bytes(8));
    $qui = phQui();
    ensureFraisAjout();
    // La liste du mois, par la route que lit le panel (04/12/2026, E18 : la même que l'onglet).
    $lire = static fn (string $m): mixed => PanelApi::get('/shops/' . $shop . '/costs?period=' . $m);
    // Le mois qui suit le premier, avant : combien de fois il porte déjà ce frais (le panel le reporte-t-il de lui-même ?).
    $avant = count($mois) > 1 ? phCompterFrais($lire($mois[1]), $nom, $montants[0], $type) : 0;
    $res = []; $reporte = false; $champs = null; $incertain = false;
    foreach ($mois as $i => $m) {
        // Le corps du panel (TFB-Panel, views/shop/costs.twig › addCost) : {id_cost, date, amount, description}, sans
        // id_shop (le magasin est celui du chemin et du jeton) ; plus de gabarit relu au compte du cockpit (B5).
        $corps = array_diff_key(phCorpsFrais(null, ['shop' => $shop, 'type' => $type, 'nom' => $nom, 'montant' => $montants[$i], 'mois' => $m, 'jour' => $jour]), ['id_shop' => true]);
        $champs ??= array_keys($corps);
        [$ok, $r] = tfaEcrireMagasin('POST', '/shops/' . $shop . '/costs', $corps);
        // Sans compte du magasin, ou sa session expirée, dès le premier mois : rien n'est parti, le refus est dit.
        if (!$ok && $i === 0 && (!empty($r['sansMagasin']) || !empty($r['magasinExpire']))) {
            return !empty($r['sansMagasin']) ? (tfaBonMagasin($shop, 'l’ajout des frais') ?? tfaRefusMagasin('Connectez le compte TF Buddy du magasin.')) : phEchecTfb($r, 'l’ajout du frais');
        }
        // Sans réponse : la ligne a pu être créée ; rien n'est renvoyé, ni ce mois ni les suivants (issue incertaine).
        if (!empty($r['incertain'])) {
            $incertain = true;
            $res[] = ['mois' => $m, 'montant' => $montants[$i], 'ok' => false, 'id' => null, 'incertain' => true, 'erreur' => 'TF Buddy n’a pas répondu : issue incertaine, relisez le mois avant de recommencer'];
            break;
        }
        $id = $ok ? phIdCree($r['corps'] ?? null) : null;
        $res[] = ['mois' => $m, 'montant' => $montants[$i], 'ok' => $ok, 'id' => $id, 'erreur' => $ok ? null : phMotifMagasin($r)];
        if (!$ok) { break; }   // un refus : le même corps le serait aux mois suivants
        Db::exec('INSERT INTO panel_frais_ajout (shop_id, lot, mois, poste, montant, panel_id, cree_le, cree_par) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [(string) $shop, $lot, $m, mb_substr($nom, 0, 190), $montants[$i], $id, date('Y-m-d H:i:s'), $qui]);
        if ($i === 0 && count($mois) > 1 && phCompterFrais($lire($mois[1]), $nom, $montants[0], $type, $id) > $avant) { $reporte = true; break; }
    }
    $crees = array_values(array_filter($res, static fn ($x) => $x['ok']));
    // Chaque mois relu au panel : y voit-on le frais ?
    if ($crees !== []) {
        $ch = [];
        foreach ($mois as $m) { $ch[$m] = '/shops/' . $shop . '/costs?period=' . $m; }
        $vus = PanelApi::getParallele($ch, 4, 15);
        $pris = phIdsPris($shop);
        foreach ($res as $k => $x) {
            $res[$k]['vu'] = $x['ok'] ? phCompterFrais($vus[$x['mois']] ?? null, $nom, $x['montant'], $type, $x['id']) > 0 : false;
            // Le panel ne rend pas l'identifiant de la ligne créée : la relecture le donne, pour pouvoir annuler.
            if ($x['ok'] && $x['id'] === null && ($id = phIdLigne($vus[$x['mois']] ?? null, $nom, $x['montant'], $pris)) !== null) {
                $res[$k]['id'] = $id; $pris[] = $id;
                Db::exec('UPDATE panel_frais_ajout SET panel_id = ? WHERE shop_id = ? AND lot = ? AND mois = ?', [$id, (string) $shop, $lot, $x['mois']]);
            }
        }
        if ($reporte) {
            foreach (array_slice($mois, 1) as $m) { $res[] = ['mois' => $m, 'montant' => $montants[0], 'ok' => true, 'id' => null, 'erreur' => null, 'parLePanel' => true, 'vu' => phCompterFrais($vus[$m] ?? null, $nom, $montants[0], $type) > 0]; }
        }
        if ($tva !== null) { phEnregistrerChoix($shop, $nom, $tva, $taux !== null ? round((float) $taux, 2) : ($tva ? PH_TAUX_OUI : 0.0)); }
        phOublierFrais($shop, $mois);
    }
    $refus = array_values(array_filter($res, static fn ($x) => !$x['ok']));
    if ($crees === [] && $incertain) { return phIncertain() + ['mois' => $res, 'crees' => 0, 'lot' => null]; }
    if ($crees === []) { http_response_code(502); }
    return ['ok' => $crees !== [] && $refus === [], 'lot' => $crees !== [] ? $lot : null, 'poste' => $nom, 'mois' => $res,
        'crees' => count($crees), 'reporteParLePanel' => $reporte, 'annulable' => true,
        'champs' => $champs, 'incertain' => $incertain, 'relire' => $incertain,
        'error' => $crees === [] ? 'le panel a refusé le frais : ' . (string) ($refus[0]['erreur'] ?? 'sans réponse') : null];
}

/** POST /exploitation/frais/annuler {shop, lot} — un ajout défait : chaque ligne créée au panel supprimée (DELETE /shops/costs/{id}). */
function wr_exploitation_frais_annuler(): array
{
    if (($refus = phRefusStructure()) !== null) { return $refus; }   // structure de marque publiée : les postes seuls (05/12/2026)
    $b = body();
    $shop = (int) ($b['shop'] ?? 0);
    $lot = is_string($b['lot'] ?? null) ? $b['lot'] : '';
    if ($shop <= 0 || !preg_match('/^[a-f0-9]{16}$/', $lot)) { http_response_code(400); return ['error' => 'magasin et ajout attendus']; }
    ensureFraisAjout();
    $rows = Db::rows('SELECT mois, poste, montant, panel_id FROM panel_frais_ajout WHERE shop_id = ? AND lot = ? AND annule_le IS NULL ORDER BY mois', [(string) $shop, $lot]);
    if ($rows === []) { http_response_code(404); return ['error' => 'ajout inconnu pour ce magasin, ou déjà annulé']; }
    // Le compte du magasin, et le bon, avant tout appel (05/12/2026, audit complet, part 3, B5).
    if (($refus = tfaBonMagasin($shop, 'l’annulation d’un ajout de frais')) !== null) { return $refus; }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { http_response_code(503); return ['error' => 'compte du panel non configuré']; }
    // Les lignes dont le panel n'a pas rendu l'identifiant : retrouvées dans les frais du mois (même libellé, même montant).
    $manque = [];
    foreach ($rows as $r) { if ((string) ($r['panel_id'] ?? '') === '') { $manque[(string) $r['mois']] = '/shops/' . $shop . '/costs?period=' . $r['mois']; } }
    $lus = $manque !== [] ? PanelApi::getParallele($manque, 4, 15) : [];
    $pris = phIdsPris($shop);
    $faits = []; $sansId = []; $refus = []; $incertain = false;
    foreach ($rows as $r) {
        $id = (string) ($r['panel_id'] ?? '');
        if ($id === '') { $id = (string) phIdLigne($lus[(string) $r['mois']] ?? null, (string) $r['poste'], (float) $r['montant'], $pris); if ($id !== '') { $pris[] = $id; } }
        if ($id === '') { $sansId[] = (string) $r['mois']; continue; }
        // Le DELETE du panel, avec le compte du magasin seul (B5) ; sans réponse : incertain, la suite n'est pas envoyée.
        $x = tfaMagasin('DELETE', '/shops/costs/' . rawurlencode($id));
        if ($x === null) { return phRefusCompte($shop, 'l’annulation d’un ajout de frais') ?? tfaRefusMagasin('Connectez le compte TF Buddy du magasin.'); }
        if ((int) $x['code'] === 0) { $incertain = true; $refus[] = ['mois' => (string) $r['mois'], 'incertain' => true, 'erreur' => 'TF Buddy n’a pas répondu : issue incertaine, relisez le mois']; break; }
        if (tfaOk($x)) {
            Db::exec('UPDATE panel_frais_ajout SET annule_le = ?, panel_id = ? WHERE shop_id = ? AND lot = ? AND mois = ?', [date('Y-m-d H:i:s'), $id, (string) $shop, $lot, (string) $r['mois']]);
            $faits[] = (string) $r['mois'];
        } else {
            $refus[] = ['mois' => (string) $r['mois'], 'erreur' => phMotifMagasin($x)];
        }
    }
    if ($faits !== []) { phOublierFrais($shop, $faits); }
    if ($faits === [] && $incertain) { return phIncertain() + ['annules' => [], 'sansId' => $sansId, 'refus' => $refus]; }
    if ($faits === []) { http_response_code(502); }
    return ['ok' => $sansId === [] && $refus === [], 'annules' => $faits, 'sansId' => $sansId, 'refus' => $refus, 'incertain' => $incertain, 'relire' => $incertain,
        'error' => $faits === [] ? ($refus !== [] ? 'le panel a refusé la suppression : ' . $refus[0]['erreur'] : 'lignes introuvables au panel (déjà supprimées ?) : à vérifier au panel') : null];
}

/** Les ajouts du magasin des 90 derniers jours, non annulés, du plus récent : [{lot, poste, du, au, n, montant, le, par, annulable}]. */
function phAjoutsRecents(int $shop): array
{
    try {
        ensureFraisAjout();
        $rows = Db::rows('SELECT lot, mois, poste, montant, panel_id, cree_le, cree_par FROM panel_frais_ajout WHERE shop_id = ? AND annule_le IS NULL AND cree_le >= ? ORDER BY cree_le DESC, mois',
            [(string) $shop, date('Y-m-d H:i:s', strtotime('-90 days'))]);
    } catch (Throwable $e) { return []; }
    $out = [];
    foreach ($rows as $r) {
        $l = (string) $r['lot'];
        if (!isset($out[$l])) {
            if (count($out) >= 8) { continue; }
            $out[$l] = ['lot' => $l, 'poste' => (string) $r['poste'], 'du' => (string) $r['mois'], 'au' => (string) $r['mois'], 'n' => 0, 'montant' => 0.0,
                'le' => (string) $r['cree_le'], 'par' => $r['cree_par'] !== null ? (string) $r['cree_par'] : null, 'annulable' => true];
        }
        $o = &$out[$l];
        $o['du'] = min($o['du'], (string) $r['mois']); $o['au'] = max($o['au'], (string) $r['mois']);
        $o['n']++; $o['montant'] = round($o['montant'] + (float) $r['montant'], 2);
        unset($o);
    }
    return array_values($out);
}

/* --- les lignes du mois, comme au panel TF Buddy (04/12/2026, audit de reprise F, bloquants 1-3, gênant 6, E18) ---------
 * Le panel (Shop::maintenance, views/shop/costs.twig) lit GET /shops/{s}/costs?period=AAAA-MM : une liste de
 * {id, id_shop, id_cost, cost_name, date, amount, description}. L'onglet lit la même route (avant : /owner/costs, les
 * mêmes lignes sans id_shop ni id_cost), avec le compte TF Buddy du magasin s'il est là et que c'est le bon, sinon celui du
 * cockpit. Chaque ligne sort par liste blanche ; une ligne d'un autre magasin n'en sort jamais.
 *
 * Écrire : PATCH /shops/costs/{id} (204, sans corps), DELETE /shops/costs/{id}, POST /shops/{s}/costs/copy
 * {target_period} (supprime les frais du mois cible, puis recopie ceux du mois d'avant, jour borné à la fin du mois ; pas
 * transactionnel). TF Buddy ne contrôle que le jeton, ni le magasin de la ligne ni celui du jeton (openapi de test) : le
 * cockpit le fait — le compte du magasin seul, et le bon (`btqBonMagasin`), puis la ligne relue dans le mois du magasin
 * avant de la changer. Le corps du PATCH est celui du panel, {id_cost, date, amount, description}, jamais `id_shop`.
 * Une écriture restée sans réponse est « incertaine » : rien n'est rejoué, l'écran dit de relire.
 */

const PH_DESC_MAX = 255;

/** Le compte TF Buddy du magasin est-il là, et est-ce le sien (le magasin que dit le jeton, s'il le dit) ? */
function phCompteDuMagasin(int $shop): bool
{
    if (!function_exists('tfaAvecMagasin') || !tfaAvecMagasin()) { return false; }
    $s = tfaDuJeton(['shop', 'id_shop', 'shop_id'], false);
    return $s === null || $s === $shop;
}

/** GET /shops/{s}/costs?period= : le compte du magasin (le bon) d'abord, puis le cockpit ; la réponse, ou null. */
function phLireMois(int $shop, string $ym): ?array
{
    $ch = '/shops/' . $shop . '/costs?period=' . $ym;
    if (phCompteDuMagasin($shop)) {
        $r = tfbmAppel('GET', $ch, null, 20);
        if ($r['code'] >= 200 && $r['code'] < 300 && is_array($r['corps'] ?? null)) { return $r['corps']; }
    }
    $r = class_exists('PanelApi') && PanelApi::configured() ? PanelApi::get($ch) : null;
    return is_array($r) ? $r : null;
}

/** Les lignes d'une lecture qui sont du magasin : une ligne qui dit un autre magasin (`id_shop`) est écartée. */
function phListeDuMagasin(array $r, int $shop): array
{
    return array_values(array_filter(phListePanel($r), static fn ($x) => is_array($x) && !(isset($x['id_shop']) && is_numeric($x['id_shop']) && (int) $x['id_shop'] !== $shop)));
}

/** Un texte de TF Buddy, en texte : balises ôtées, espaces réduits. */
function phTxt(mixed $v, int $max = PH_DESC_MAX): string
{
    return is_scalar($v) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $v))), 0, $max) : '';
}

/**
 * Les lignes du mois pour l'écran, par liste blanche : [{id, type, typeNom, date, montant, description, poste, ajout}],
 * par date. `poste` : la règle de phLignesPanel (la description, sinon la catégorie ; le poste de la structure de marque
 * quand la ligne en porte le type) ; `ajout` : la ligne vient
 * d'« Ajouter un frais » (encore annulable d'ici).
 */
function phDetailLignes(array $liste, int $shop): array
{
    $ajouts = [];
    try { foreach (Db::rows('SELECT panel_id FROM panel_frais_ajout WHERE shop_id = ? AND panel_id IS NOT NULL AND annule_le IS NULL', [(string) $shop]) as $a) { $ajouts[(string) $a['panel_id']] = true; } }
    catch (Throwable $e) { /* sans table : aucune ligne n'est marquée */ }
    $out = [];
    foreach ($liste as $x) {
        if (!is_array($x) || !isset($x['id']) || !is_numeric($x['id']) || (int) $x['id'] <= 0) { continue; }
        $m = null;
        foreach (PH_CLES_MONTANT as $c) { if (isset($x[$c]) && is_numeric($x[$c])) { $m = (float) $x[$c]; break; } }
        if ($m === null) { continue; }
        $date = is_string($x['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}/', $x['date']) ? substr($x['date'], 0, 10) : null;
        $typeNom = phTxt($x['cost_name'] ?? '', 120);
        $desc = phTxt($x['description'] ?? '');
        $id = (int) $x['id'];
        $type = isset($x['id_cost']) && is_numeric($x['id_cost']) ? (int) $x['id_cost'] : null;
        // Structure de marque publiée (05/12/2026) : une ligne au type d'un poste porte ce poste (frais_structure.php).
        $nom = function_exists('ffNomDeLigne') ? ffNomDeLigne($desc, $type, $typeNom) : $desc;
        $out[] = ['id' => $id, 'type' => $type, 'typeNom' => $typeNom,
            'date' => $date, 'montant' => round($m, 2), 'description' => $desc, 'poste' => $nom !== '' ? $nom : $typeNom,
            'ajout' => isset($ajouts[(string) $id])];
    }
    usort($out, static fn ($a, $b) => [(string) $a['date'], $a['id']] <=> [(string) $b['date'], $b['id']]);
    return $out;
}

/** Les postes du mois gardés pour le P&L (`phF:{shop}:{mois}`, la garde de phFraisPanel) : le P&L compte ce que l'onglet montre. */
function phGarderFrais(int $shop, string $ym, array $lignes): void
{
    try { Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['phF:' . $shop . ':' . $ym, json_encode(['v' => PH_FRAIS_V, 'q' => time(), 'l' => $lignes], JSON_UNESCAPED_UNICODE)]); }
    catch (Throwable $e) { /* relu la prochaine fois */ }
}

/** Le refus avant l'appel : le compte TF Buddy du magasin, et le bon ; null si c'est lui. */
function phRefusCompte(int $shop, string $quoi): ?array
{
    if (function_exists('btqBonMagasin')) { return btqBonMagasin($shop, $quoi); }
    return phCompteDuMagasin($shop) ? null : tfaRefusMagasin('TF Buddy n’ouvre ' . $quoi . ' qu’au compte du magasin : connectez-le (téléphone, PIN, code SMS).');
}

/** Les lignes du magasin d'un mois, relues avec son compte seul : [lignes brutes] ou null (TF Buddy muet ou refus). */
function phRelireMois(int $shop, string $ym): ?array
{
    $r = tfaMagasin('GET', '/shops/' . $shop . '/costs?period=' . $ym, null, 20);
    if ($r === null || $r['code'] < 200 || $r['code'] >= 300 || !is_array($r['corps'] ?? null)) { return null; }
    return phListeDuMagasin($r['corps'], $shop);
}

/** Une ligne du magasin retrouvée par son identifiant dans un mois relu ; null sinon. */
function phLigneDe(array $liste, int $id): ?array
{
    foreach ($liste as $x) { if (is_array($x) && isset($x['id']) && is_numeric($x['id']) && (int) $x['id'] === $id) { return $x; } }
    return null;
}

/** L'écriture restée sans réponse : elle a pu passer ; rien n'est rejoué, l'écran le dit. */
function phIncertain(): array
{
    http_response_code(504);
    return ['ok' => false, 'incertain' => true, 'relire' => true, 'error' => 'TF Buddy n’a pas répondu : issue incertaine, relisez le mois avant de recommencer.'];
}

/** Le mois AAAA-MM d'un corps, contrôlé ; null sinon. */
function phMoisCorps(mixed $v): ?string
{
    $m = is_string($v) ? trim($v) : '';
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) && $m >= '2020-01' && $m <= phMoisMax() ? $m : null;
}

/** Le nom lisible d'un mois (« novembre 2026 »). */
function phMoisLib(string $ym): string
{
    $n = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return $n[(int) substr($ym, 5, 2) - 1] . ' ' . substr($ym, 0, 4);
}

/** Le poste d'une ligne brute (la règle de phLignesPanel) : sa description, sinon sa catégorie. */
function phPosteDe(array $x): string
{
    $d = phTxt($x['description'] ?? '');
    return $d !== '' ? $d : phTxt($x['cost_name'] ?? '', 120);
}

/** Une écriture refusée par TF Buddy, dite au magasin (le refus commun de la Boutique, sinon le code). */
function phEchecTfb(array $w, string $quoi): array
{
    return function_exists('btqEchec') ? btqEchec($w, $quoi) : tfaErreur(502, 'TF Buddy refuse ' . $quoi . ' (HTTP ' . (int) $w['code'] . ').');
}

/** POST /exploitation/frais/modifier {shop, id, mois, type, date, montant, description} — une ligne corrigée dans TF Buddy. */
function wr_exploitation_frais_modifier(): array
{
    if (($refus = phRefusStructure()) !== null) { return $refus; }   // structure de marque publiée : les postes seuls (05/12/2026)
    $b = body();
    $shop = (int) ($b['shop'] ?? 0);
    $id = is_numeric($b['id'] ?? null) ? (int) $b['id'] : 0;
    $mois = phMoisCorps($b['mois'] ?? null);
    if ($shop <= 0 || $id <= 0 || $mois === null) { http_response_code(400); return ['ok' => false, 'error' => 'magasin, ligne et mois attendus']; }
    $type = is_numeric($b['type'] ?? null) ? (int) $b['type'] : 0;
    $date = is_string($b['date'] ?? null) ? trim($b['date']) : '';
    $montant = $b['montant'] ?? null;
    $desc = is_string($b['description'] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', $b['description'])) : '';
    if ($type <= 0) { http_response_code(422); return ['ok' => false, 'error' => 'Choisissez le type de frais.']; }
    // La borne est gardée (décision du 04/12/2026, audit part 7, C4 : un frais au-delà ne se lirait pas au dashboard,
    // phMoisDemande) ; le refus dit la date limite.
    $limite = '31/12/' . substr(phMoisMax(), 0, 4);
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $d) || !checkdate((int) $d[2], (int) $d[3], (int) $d[1]) || substr($date, 0, 7) < '2020-01') {
        http_response_code(422); return ['ok' => false, 'error' => 'La date : un jour valide, du 01/01/2020 au ' . $limite . '.'];
    }
    if (substr($date, 0, 7) > phMoisMax()) {
        http_response_code(422); return ['ok' => false, 'error' => 'La date : au plus tard le ' . $limite . '. Un frais se saisit jusqu’à décembre de l’année prochaine.'];
    }
    if (!is_numeric($montant) || (float) $montant <= 0 || (float) $montant > PH_MONTANT_MAX) { http_response_code(422); return ['ok' => false, 'error' => 'Le montant : un nombre positif.']; }
    if (mb_strlen($desc) > PH_DESC_MAX || $desc !== strip_tags($desc)) { http_response_code(422); return ['ok' => false, 'error' => 'La description : ' . PH_DESC_MAX . ' caractères au plus, en texte.']; }
    $types = phTypesFrais();
    $typeNom = null;
    foreach ($types as $t) { if ((string) $t['id'] === (string) $type) { $typeNom = (string) $t['nom']; } }
    if ($types !== [] && $typeNom === null) { http_response_code(422); return ['ok' => false, 'error' => 'Type de frais inconnu de TF Buddy.']; }
    if (($refus = phRefusCompte($shop, 'la modification des frais')) !== null) { return $refus; }
    // La ligne relue dans le mois du magasin : TF Buddy patcherait n'importe quelle ligne de n'importe quel magasin.
    $liste = phRelireMois($shop, $mois);
    if ($liste === null) { http_response_code(502); return ['ok' => false, 'error' => 'TF Buddy ne rend pas les frais de ' . phMoisLib($mois) . ' : rien n’est modifié. Relisez.']; }
    $avant = phLigneDe($liste, $id);
    if ($avant === null) { http_response_code(404); return ['ok' => false, 'relire' => true, 'error' => 'Ce frais n’est plus dans ' . phMoisLib($mois) . ' chez TF Buddy : relisez le mois.']; }
    $corps = ['id_cost' => $type, 'date' => $date, 'amount' => round((float) $montant, 2), 'description' => $desc];
    $w = tfaMagasin('PATCH', '/shops/costs/' . $id, $corps);
    if ($w === null) { return phRefusCompte($shop, 'la modification des frais') ?? tfaErreur(403, 'Connectez le compte TF Buddy du magasin.'); }
    if ((int) $w['code'] === 0) { return phIncertain(); }
    if (!tfaOk($w)) { return phEchecTfb($w, 'la modification du frais'); }
    // Le choix « TVA comprise » suit le poste quand sa description change (si le nouveau poste n'en a pas encore).
    $ancien = phPosteDe($avant);
    $nouveau = $desc !== '' ? $desc : ($typeNom ?? phTxt($avant['cost_name'] ?? '', 120));
    if ($ancien !== '' && $nouveau !== '' && phCle($ancien) !== phCle($nouveau)) {
        $ch = phChoix([$shop])[$shop] ?? [];
        if (isset($ch[phCle($ancien)]) && !isset($ch[phCle($nouveau)])) {
            try { phEnregistrerChoix($shop, $nouveau, $ch[phCle($ancien)]['tva'], $ch[phCle($ancien)]['taux']); } catch (Throwable $e) { /* le choix se refait à l'écran */ }
        }
    }
    $touches = array_values(array_unique([$mois, substr($date, 0, 7)]));
    phOublierFrais($shop, $touches);
    tfaJournal('frais', $shop, 'frais n° ' . $id . ' modifié (' . $date . ', ' . number_format((float) $montant, 2, ',', ' ') . ' €)');
    return ['ok' => true, 'id' => $id, 'mois' => $touches,
        'texte' => 'Frais modifié dans TF Buddy' . (substr($date, 0, 7) !== $mois ? ' ; il passe en ' . phMoisLib(substr($date, 0, 7)) : '') . '.'];
}

/** POST /exploitation/frais/supprimer {shop, id, mois} — une ligne du mois supprimée dans TF Buddy, quelle qu'en soit l'origine. */
function wr_exploitation_frais_supprimer(): array
{
    if (($refus = phRefusStructure()) !== null) { return $refus; }   // structure de marque publiée : les postes seuls (05/12/2026)
    $b = body();
    $shop = (int) ($b['shop'] ?? 0);
    $id = is_numeric($b['id'] ?? null) ? (int) $b['id'] : 0;
    $mois = phMoisCorps($b['mois'] ?? null);
    if ($shop <= 0 || $id <= 0 || $mois === null) { http_response_code(400); return ['ok' => false, 'error' => 'magasin, ligne et mois attendus']; }
    if (($refus = phRefusCompte($shop, 'la suppression des frais')) !== null) { return $refus; }
    $liste = phRelireMois($shop, $mois);
    if ($liste === null) { http_response_code(502); return ['ok' => false, 'error' => 'TF Buddy ne rend pas les frais de ' . phMoisLib($mois) . ' : rien n’est supprimé. Relisez.']; }
    $avant = phLigneDe($liste, $id);
    if ($avant === null) { http_response_code(404); return ['ok' => false, 'relire' => true, 'error' => 'Ce frais n’est plus dans ' . phMoisLib($mois) . ' chez TF Buddy : relisez le mois.']; }
    $w = tfaMagasin('DELETE', '/shops/costs/' . $id);
    if ($w === null) { return phRefusCompte($shop, 'la suppression des frais') ?? tfaErreur(403, 'Connectez le compte TF Buddy du magasin.'); }
    if ((int) $w['code'] === 0) { return phIncertain(); }
    if (!tfaOk($w)) { return phEchecTfb($w, 'la suppression du frais'); }
    // Une ligne d'« Ajouter un frais » supprimée ici ne s'annule plus d'ici.
    try { ensureFraisAjout(); Db::exec('UPDATE panel_frais_ajout SET annule_le = ? WHERE shop_id = ? AND panel_id = ? AND annule_le IS NULL', [date('Y-m-d H:i:s'), (string) $shop, (string) $id]); }
    catch (Throwable $e) { /* sans table : rien à marquer */ }
    phOublierFrais($shop, [$mois]);
    $m = 0.0;
    foreach (PH_CLES_MONTANT as $c) { if (isset($avant[$c]) && is_numeric($avant[$c])) { $m = (float) $avant[$c]; break; } }
    tfaJournal('frais', $shop, 'frais n° ' . $id . ' supprimé (' . phMoisLib($mois) . ', ' . number_format($m, 2, ',', ' ') . ' €)');
    return ['ok' => true, 'id' => $id, 'mois' => [$mois], 'texte' => 'Frais supprimé dans TF Buddy.'];
}

/**
 * POST /exploitation/frais/copier {shop, mois, remplace} — « Copier du mois précédent » : TF Buddy supprime les frais du
 * mois puis recopie ceux du mois d'avant. `remplace` : le nombre de lignes du mois que l'écran a montrées (et que la
 * confirmation a annoncées) ; si le mois a changé depuis, rien ne part (409, relire).
 */
function wr_exploitation_frais_copier(): array
{
    $b = body();
    $shop = (int) ($b['shop'] ?? 0);
    $mois = phMoisCorps($b['mois'] ?? null);
    $remplace = $b['remplace'] ?? null;
    if ($shop <= 0 || $mois === null || !is_int($remplace) || $remplace < 0) { http_response_code(400); return ['ok' => false, 'error' => 'magasin, mois et nombre de lignes lues attendus']; }
    $prec = date('Y-m', strtotime($mois . '-01 -1 month'));
    if (($refus = phRefusCompte($shop, 'la copie des frais')) !== null) { return $refus; }
    $src = phRelireMois($shop, $prec);
    $cible = phRelireMois($shop, $mois);
    if ($src === null || $cible === null) { http_response_code(502); return ['ok' => false, 'error' => 'TF Buddy ne rend pas les frais de ' . phMoisLib($src === null ? $prec : $mois) . ' : rien n’est copié. Relisez.']; }
    if ($src === []) { http_response_code(422); return ['ok' => false, 'error' => 'Rien à copier : aucun frais en ' . phMoisLib($prec) . '.']; }
    if (count($cible) !== $remplace) { http_response_code(409); return ['ok' => false, 'relire' => true, 'error' => 'Les frais de ' . phMoisLib($mois) . ' ont changé depuis votre lecture : relisez avant de copier.']; }
    $w = tfaMagasin('POST', '/shops/' . $shop . '/costs/copy', ['target_period' => $mois], 45);
    if ($w === null) { return phRefusCompte($shop, 'la copie des frais') ?? tfaErreur(403, 'Connectez le compte TF Buddy du magasin.'); }
    if ((int) $w['code'] === 0) { return phIncertain(); }
    if (!tfaOk($w)) {
        if (tfaNomErreur($w) === 'NO_COSTS_IN_PREVIOUS_MONTH') { http_response_code(422); return ['ok' => false, 'error' => 'Rien à copier : aucun frais en ' . phMoisLib($prec) . '.']; }
        return phEchecTfb($w, 'la copie des frais');
    }
    // TF Buddy a supprimé les lignes du mois : celles d'« Ajouter un frais » ne s'annulent plus d'ici.
    try { ensureFraisAjout(); Db::exec('UPDATE panel_frais_ajout SET annule_le = ? WHERE shop_id = ? AND mois = ? AND annule_le IS NULL', [date('Y-m-d H:i:s'), (string) $shop, $mois]); }
    catch (Throwable $e) { /* sans table : rien à marquer */ }
    phOublierFrais($shop, [$mois]);
    $n = count($src);
    tfaJournal('frais', $shop, $n . ' frais copiés de ' . $prec . ' vers ' . $mois . ' (' . $remplace . ' remplacés)');
    return ['ok' => true, 'mois' => [$mois], 'copies' => $n, 'remplaces' => $remplace,
        'texte' => $n . ' frais copié' . ($n > 1 ? 's' : '') . ' de ' . phMoisLib($prec) . ($remplace > 0 ? ' ; ' . $remplace . ' frais de ' . phMoisLib($mois) . ' remplacé' . ($remplace > 1 ? 's' : '') : '') . '.'];
}
