<?php
declare(strict_types=1);

/*
 * Développement → Réseau (client, 1er nov. 2026 : « un sous-menu Réseau : au-dessus une carte avec
 * les codes postaux des magasins ouverts, en ouverture, en recherche ; en dessous un tableau en trois
 * sections — magasin, code postal, CA potentiel, CA N-3, N-2, N-1, cette année, franchisé depuis ;
 * cette section servira aussi d'annexe pour le DIP » — maquette A pour l'écran, C pour l'annexe 6).
 *
 * TOUT est déduit, rien ne se saisit ici :
 *  · Ouverts      = les boutiques « Ouvert » du Cockpit (`/stores`), leur CA mensuel (`/stores/perf`)
 *                   additionné par année civile ; « cette année » = les mois CLOS de l'année ; la date
 *                   d'ouverture (`opened`) donne « depuis » ; franchise lue dans `shops.is_franchise`.
 *  · Les autres sections suivent le TYPE de la fiche : En travaux (works) · Signé (signed, ou un
 *                   countdown) · Prospection (prospect / avail actifs) ; la date d'ouverture vient du
 *                   countdown. Type « Ouvert » sans boutique reliée = parmi les ouverts.
 *  · CA potentiel = le CA plan du dossier d'implantation, sinon le CA saisi sur l'emplacement.
 * Une boutique ouverte est reliée à son emplacement par la ville (« Hannut » = « Hannut — Place … »).
 */

/** Ville comparable : minuscules, sans accents, avant « — » / « - » / « , ». */
function reseau_ville(string $v): string
{
    $v = preg_split('/\s+[—–-]\s+|,/u', trim($v))[0] ?? '';
    $v = mb_strtolower(trim($v));
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT', $v);
    return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $t !== false ? $t : $v));
}

/**
 * Villes possibles d'une boutique du Cockpit : sa zone, puis ce que dit son nom après le dernier
 * tiret (« Atelier by Berlo - Corbais » → « corbais », « Atelier by - Halle » → « halle »).
 */
function reseau_villes_boutique(array $s): array
{
    $out = [];
    $z = reseau_ville((string) ($s['zone'] ?? ''));
    if ($z !== '') $out[] = $z;
    $nom = trim((string) ($s['nom'] ?? ''));
    $parts = preg_split('/\s+[—–-]\s+/u', $nom) ?: [];
    $fin = reseau_ville((string) end($parts));
    if ($fin !== '' && !in_array($fin, $out, true)) $out[] = $fin;
    if (count($parts) === 1) $sans = reseau_ville((string) preg_replace('/^\s*l?\W?atelier\s*by\b\s*[—–-]?\s*/iu', '', $nom));
    if (!empty($sans) && !in_array($sans, $out, true)) $out[] = $sans;
    return $out;
}

/** « 640 k€ », « 1,2 M€ », « 640 000 € » → euros (la lecture de Générer). */
function reseau_montant(?string $txt): float
{
    $t = mb_strtolower(trim((string) $txt));
    if ($t === '' || !preg_match('/\d[\d\s.,]*/u', $t, $m)) return 0.0;
    $n = preg_replace('/\s/u', '', $m[0]);
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $n)) $n = str_replace(['.', ','], ['', '.'], $n);
    else $n = str_replace(',', '.', $n);
    $v = (float) $n;
    if (preg_match('/\d\s*k/u', $t)) $v *= 1000;
    elseif (preg_match('/\d\s*(m€|m\b|million)/u', $t)) $v *= 1e6;
    return $v;
}

/**
 * Valeurs VALIDÉES à la main (client, 1er nov. 2026 : « pour chaque magasin une fenêtre, type
 * emplacement, pour valider les codes postaux et le CA potentiel ») : clé `store:<id Cockpit>` ou
 * `opp:<id emplacement>` ; une boutique peut aussi y être reliée à son emplacement (`opp_id`).
 * Elles l'emportent sur ce que le CRM propose (emplacement de la même ville, table bpost, dossier
 * d'implantation), à l'écran comme dans l'annexe 6 du DIP.
 */
function reseau_schema(): void
{
    static $ok = false;
    if ($ok) return;
    $ok = true;
    db()->exec("CREATE TABLE IF NOT EXISTS crm_reseau_valid (
        cle VARCHAR(40) NOT NULL PRIMARY KEY, cp VARCHAR(8) NULL, potentiel DECIMAL(14,2) NULL, opp_id INT NULL,
        par VARCHAR(160) NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) DEFAULT CHARSET=utf8mb4");
    // clients uniques par mois d'un emplacement (estimation saisie sur sa fiche) : le taux de pénétration
    db()->exec("CREATE TABLE IF NOT EXISTS crm_reseau_clients (
        opp_id INT NOT NULL PRIMARY KEY, clients INT NOT NULL, par VARCHAR(160) NULL,
        le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS crm_reseau_statut (
        opp_id INT NOT NULL PRIMARY KEY, statut VARCHAR(12) NOT NULL, par VARCHAR(160) NULL,
        le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) DEFAULT CHARSET=utf8mb4");
    // l'exploitant d'un magasin (client, 1er nov. 2026 : « dans le tableau des magasins, le nom du
    // propriétaire et le mail de contact » — l'annexe 6 du DIP n'a plus de liste « entreprises du réseau »)
    db()->exec("CREATE TABLE IF NOT EXISTS crm_reseau_contact (
        opp_id INT NOT NULL PRIMARY KEY, proprietaire VARCHAR(190) NULL, email VARCHAR(190) NULL, par VARCHAR(160) NULL,
        le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) DEFAULT CHARSET=utf8mb4");
    // le téléphone de l'exploitant (7 nov. 2026) : les appels aux franchisés le donnent au candidat
    crm_colonnes_garanties('crm_reseau_contact', ['telephone' => 'ADD COLUMN telephone VARCHAR(40) NULL']);
}

/** L'exploitant de chaque emplacement : [opp_id => ['proprietaire' => …, 'email' => …]]. */
function reseau_contacts(): array
{
    reseau_schema();
    $out = [];
    foreach (db()->query('SELECT opp_id, proprietaire, email, telephone FROM crm_reseau_contact') as $r) {
        $out[(int) $r['opp_id']] = ['proprietaire' => (string) ($r['proprietaire'] ?? ''), 'email' => (string) ($r['email'] ?? ''), 'tel' => (string) ($r['telephone'] ?? '')];
    }
    return $out;
}

/** « Hors du réseau » choisi sur la fiche (statut 'hors') ; les anciens « ouverture / recherche » sont ignorés. */
function reseau_statuts(): array
{
    reseau_schema();
    $out = [];
    foreach (db()->query('SELECT opp_id, statut FROM crm_reseau_statut') as $r) $out[(int) $r['opp_id']] = (string) $r['statut'];
    return $out;
}

function reseau_clients(): array
{
    reseau_schema();
    $out = [];
    foreach (db()->query('SELECT opp_id, clients FROM crm_reseau_clients') as $r) $out[(int) $r['opp_id']] = (int) $r['clients'];
    return $out;
}

function reseau_valides(): array
{
    reseau_schema();
    $out = [];
    foreach (db()->query('SELECT cle, cp, potentiel, opp_id, par, le FROM crm_reseau_valid') as $r) {
        $out[(string) $r['cle']] = ['cp' => (string) ($r['cp'] ?? ''), 'potentiel' => $r['potentiel'] !== null ? (float) $r['potentiel'] : null,
            'oppId' => $r['opp_id'] !== null ? (int) $r['opp_id'] : null, 'par' => (string) ($r['par'] ?? ''), 'le' => (string) $r['le']];
    }
    return $out;
}

/** PUT /reseau/valider {cle, cp, potentiel, oppId?} — un emplacement reçoit aussi le code postal validé. */
function reseau_valider(array $b): array
{
    reseau_schema();
    $cle = (string) ($b['cle'] ?? '');
    if (!preg_match('/^(store:[A-Za-z0-9_-]{1,30}|opp:\d{1,10})$/', $cle)) return ['error' => 'cle', 'code' => 422];
    $cp = trim((string) ($b['cp'] ?? ''));
    if ($cp !== '' && !preg_match('/^\d{4,5}$/', $cp)) return ['error' => 'cp', 'message' => 'Code postal : 4 chiffres (Belgique).', 'code' => 422];
    $pot = isset($b['potentiel']) && $b['potentiel'] !== '' && $b['potentiel'] !== null ? max(0, (float) $b['potentiel']) : null;
    $opp = str_starts_with($cle, 'store:') && !empty($b['oppId']) ? (int) $b['oppId'] : null;
    $par = (string) (crm_current_user()['name'] ?? '');
    // Clients uniques par mois (estimation de la fiche) : vide = retiré.
    if (preg_match('/^opp:(\d+)$/', $cle, $mc) && array_key_exists('clients', $b)) {
        $n = $b['clients'] === null || $b['clients'] === '' ? 0 : max(0, (int) $b['clients']);
        if ($n > 0) db()->prepare('INSERT INTO crm_reseau_clients (opp_id, clients, par, le) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE clients = VALUES(clients), par = VALUES(par), le = NOW()')->execute([(int) $mc[1], $n, $par]);
        else db()->prepare('DELETE FROM crm_reseau_clients WHERE opp_id = ?')->execute([(int) $mc[1]]);
    }
    // L'exploitant du magasin (propriétaire et e-mail de contact) : vides = retirés.
    if (preg_match('/^opp:(\d+)$/', $cle, $mx) && (array_key_exists('proprietaire', $b) || array_key_exists('contactEmail', $b))) {
        $pr = mb_substr(trim((string) ($b['proprietaire'] ?? '')), 0, 190);
        $em = mb_strtolower(trim((string) ($b['contactEmail'] ?? '')));
        $te = mb_substr(trim((string) ($b['contactTel'] ?? '')), 0, 40);
        if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) return ['error' => 'email', 'message' => 'E-mail de contact de l’exploitant illisible.', 'code' => 422];
        if (!array_key_exists('contactTel', $b)) {   // un appelant d'avant : le téléphone enregistré reste
            $tq = db()->prepare('SELECT telephone FROM crm_reseau_contact WHERE opp_id = ?'); $tq->execute([(int) $mx[1]]); $te = (string) ($tq->fetchColumn() ?: '');
        }
        if ($pr !== '' || $em !== '' || $te !== '') db()->prepare('INSERT INTO crm_reseau_contact (opp_id, proprietaire, email, telephone, par, le) VALUES (?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE proprietaire = VALUES(proprietaire), email = VALUES(email), telephone = VALUES(telephone), par = VALUES(par), le = NOW()')->execute([(int) $mx[1], $pr !== '' ? $pr : null, $em !== '' ? $em : null, $te !== '' ? $te : null, $par]);
        else db()->prepare('DELETE FROM crm_reseau_contact WHERE opp_id = ?')->execute([(int) $mx[1]]);
    }
    // Seul choix de la fiche : « Hors du réseau » ('hors') ; '' = la section suit le Type de l'emplacement.
    if (preg_match('/^opp:(\d+)$/', $cle, $ms) && array_key_exists('statut', $b)) {
        $st = (string) $b['statut'];
        if ($st === 'hors') db()->prepare('INSERT INTO crm_reseau_statut (opp_id, statut, par, le) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE statut = VALUES(statut), par = VALUES(par), le = NOW()')->execute([(int) $ms[1], $st, $par]);
        else db()->prepare('DELETE FROM crm_reseau_statut WHERE opp_id = ?')->execute([(int) $ms[1]]);
    }
    // Fiche d'un emplacement : la boutique du Cockpit qui l'exploite (lien seul, sans valeurs).
    if (preg_match('/^opp:(\d+)$/', $cle, $mo) && array_key_exists('storeId', $b)) {
        $sid = trim((string) $b['storeId']);
        db()->prepare("DELETE FROM crm_reseau_valid WHERE cle LIKE 'store:%' AND opp_id = ? AND cle <> ?")->execute([(int) $mo[1], 'store:' . $sid]);
        if ($sid !== '' && preg_match('/^[A-Za-z0-9_-]{1,30}$/', $sid)) {
            db()->prepare('INSERT INTO crm_reseau_valid (cle, opp_id, par, le) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE opp_id = VALUES(opp_id), par = VALUES(par), le = NOW()')
                ->execute(['store:' . $sid, (int) $mo[1], $par]);
        }
        if (!empty($b['lienSeul'])) return reseau_vue();
    }
    db()->prepare('INSERT INTO crm_reseau_valid (cle, cp, potentiel, opp_id, par, le) VALUES (?,?,?,?,?,NOW())
        ON DUPLICATE KEY UPDATE cp = VALUES(cp), potentiel = VALUES(potentiel), opp_id = VALUES(opp_id), par = VALUES(par), le = NOW()')
        ->execute([$cle, $cp !== '' ? $cp : null, $pot, $opp, $par]);
    if ($cp !== '' && preg_match('/^opp:(\d+)$/', $cle, $m)) {
        opp_ensure_market_columns();
        db()->prepare("UPDATE crm_cd_opportunities SET postal_code = ? WHERE id = ? AND (postal_code IS NULL OR postal_code <> ?)")->execute([$cp, (int) $m[1], $cp]);
    }
    audit_log('reseau_valider', 'reseau', $cle, ['cp' => $cp, 'potentiel' => $pot, 'oppId' => $opp]);
    return reseau_vue();
}

function reseau_annexe_reglage(): array
{
    $r = json_decode((string) (setting('reseau_annexe') ?? ''), true);
    return ['ouverture' => !is_array($r) || !array_key_exists('ouverture', $r) || !empty($r['ouverture']),
            'recherche' => is_array($r) && !empty($r['recherche'])];
}

function reseau_vue(bool $frais = false): array
{
    $e1 = $e2 = null;
    $stores = nl_cockpit_get('/stores', $e1, $frais, 8);
    $perf = nl_cockpit_get('/stores/perf', $e2, $frais, 30);
    $pdo = db();

    // Franchise et code postal de chaque boutique : l'API du Cockpit (/stores, champs `franchise` et `cp`),
    // jamais sa table (7 nov. 2026). Un Cockpit d'avant ne les rend pas : franchise inconnue, CP par
    // l'emplacement ou la ville.
    $shops = [];
    foreach (is_array($stores) ? $stores : [] as $st) {
        if (!is_array($st) || !isset($st['id'])) continue;
        $shops[(string) $st['id']] = ['fr' => array_key_exists('franchise', $st) && $st['franchise'] !== null ? (bool) $st['franchise'] : null,
            'cp' => trim((string) ($st['cp'] ?? ''))];
    }

    opp_ensure_market_columns();
    $opps = $pdo->query('SELECT id, city, spot, postal_code, revenue, archived, assigned_candidate_id, kind FROM crm_cd_opportunities ORDER BY position, id')->fetchAll();
    $caPlan = [];
    try {
        foreach ($pdo->query('SELECT crm_loc_opp_id AS o, MAX(crm_loc_ca_annuel_plan) AS ca FROM crm_loc WHERE crm_loc_opp_id IS NOT NULL GROUP BY crm_loc_opp_id') as $r) {
            if ((float) $r['ca'] > 0) $caPlan[(int) $r['o']] = (float) $r['ca'];
        }
    } catch (Throwable $e) {}
    // Le countdown de chaque emplacement (ouverture prévue, n°, candidat). Basculé (plan 4) : lu au Suivi franchisé du
    // cockpit (GET integration/emplacement/{opp}, gardé pour la requête), le candidat = la fiche passée de ce lieu.
    require_once __DIR__ . '/sf_cockpit.php';
    $bascule = sf_bascule_active();
    $cdn = [];
    $passes = [];
    if ($bascule) {
        try {
            foreach ($pdo->query('SELECT opp_id, name FROM crm_candidates WHERE suivi_franchise_le IS NOT NULL AND opp_id IS NOT NULL ORDER BY suivi_franchise_le, id') as $r) $passes[(int) $r['opp_id']] = (string) $r['name'];
        } catch (Throwable $e) {}
    } else {
        try {
            foreach ($pdo->query('SELECT id, opp_id, prospect, ouverture FROM crm_cdn_projets WHERE archive = 0 AND opp_id IS NOT NULL') as $r) $cdn[(int) $r['opp_id']] = $r;   // éteint seulement
        } catch (Throwable $e) {}
    }
    $cdnDe = function (int $opp) use ($bascule, &$cdn, $passes): ?array {
        if (!$bascule) return $cdn[$opp] ?? null;
        if (!array_key_exists($opp, $cdn)) {
            $e = sf_emplacement($opp);
            $cdn[$opp] = $e && $e['countdownId'] !== null ? ['id' => $e['countdownId'], 'prospect' => $passes[$opp] ?? '', 'ouverture' => $e['ouverture']] : null;
        }
        return $cdn[$opp];
    };
    $cands = [];
    try {
        foreach ($pdo->query('SELECT opp_id, COUNT(*) AS n, MAX(stage_idx) AS etape FROM crm_candidates WHERE closed = 0 AND auto_archived = 0 AND opp_id IS NOT NULL GROUP BY opp_id') as $r) $cands[(int) $r['opp_id']] = ['n' => (int) $r['n'], 'etape' => (int) $r['etape']];
    } catch (Throwable $e) {}
    $nomsRetenus = [];
    $ids = array_values(array_filter(array_map(fn ($o) => (int) ($o['assigned_candidate_id'] ?? 0), $opps)));
    if ($ids) {
        try {
            $q = $pdo->query('SELECT id, name FROM crm_candidates WHERE id IN (' . implode(',', $ids) . ')');
            foreach ($q as $r) $nomsRetenus[(int) $r['id']] = (string) $r['name'];
        } catch (Throwable $e) {}
    }
    $nbEtapes = 0;
    try { $nbEtapes = (int) $pdo->query('SELECT COUNT(*) FROM crm_stages')->fetchColumn(); } catch (Throwable $e) {}
    $potentiel = fn (array $o): ?float => $caPlan[(int) $o['id']] ?? (reseau_montant($o['revenue'] ?? '') ?: null);
    $libelle = fn (array $o): string => trim((string) $o['city']) . (trim((string) ($o['spot'] ?? '')) !== '' ? ' — ' . trim((string) $o['spot']) : '');

    // CA par boutique et par année civile ; le mois en cours n'est pas clos (il ferait croire à une chute).
    $an = (int) date('Y');
    $moisClos = (int) date('n') - 1;               // mois clos de l'année en cours
    $annees = [$an - 3, $an - 2, $an - 1];
    $ca = [];                                       // storeId => [annee => ca] ; ytd ; ytdRef
    foreach (is_array($perf) ? $perf : [] as $r) {
        if (!is_array($r) || !isset($r['storeId'], $r['annee'], $r['mois'])) continue;
        $v = (float) ($r['ca'] ?? 0);
        if ($v <= 0) continue;
        $id = (string) $r['storeId']; $a = (int) $r['annee']; $m = (int) $r['mois'];
        if ($a === $an && $m > $moisClos) continue;
        if (in_array($a, $annees, true)) $ca[$id]['ans'][$a] = ($ca[$id]['ans'][$a] ?? 0) + $v;
        if ($a === $an) $ca[$id]['ytd'] = ($ca[$id]['ytd'] ?? 0) + $v;
        if ($a === $an - 1 && $m <= $moisClos) $ca[$id]['ytdRef'] = ($ca[$id]['ytdRef'] ?? 0) + $v;
    }

    $oppParVille = [];
    foreach ($opps as $o) { $k = reseau_ville((string) $o['city']); if ($k !== '') $oppParVille[$k][] = $o; }
    $valides = reseau_valides();
    $clients = reseau_clients();
    $contacts = reseau_contacts();
    $statuts = reseau_statuts();
    $oppParId = [];
    foreach ($opps as $o) $oppParId[(int) $o['id']] = $o;
    $oppsOuverts = [];
    $ouverts = [];
    $pris = [];                                     // emplacements reliés à la main à une boutique
    foreach ($valides as $k => $x) if (str_starts_with($k, 'store:') && $x['oppId']) $pris[$x['oppId']] = true;
    foreach (is_array($stores) ? $stores : [] as $s) {
        if (!is_array($s) || ($s['status'] ?? '') !== 'Ouvert') continue;
        $id = (string) ($s['id'] ?? '');
        $ville = (string) ($s['zone'] ?? '');
        $lien = $valides['store:' . $id] ?? null;
        $o = null;
        if ($lien && $lien['oppId'] && isset($oppParId[$lien['oppId']])) $o = $oppParId[$lien['oppId']];
        else {
            // même ville : de préférence l'emplacement déjà validé pour le réseau, puis celui attribué
            $rang = fn (array $c): int => (isset($valides['opp:' . (int) $c['id']]) ? 2 : 0) + (!empty($c['assigned_candidate_id']) ? 1 : 0);
            foreach (reseau_villes_boutique($s) as $k) {
                foreach ($oppParVille[$k] ?? [] as $c) {
                    if (isset($pris[(int) $c['id']])) continue;
                    if ($o === null || $rang($c) > $rang($o)) $o = $c;
                }
                if ($o) break;
            }
        }
        // la validation vit sur la fiche de l'emplacement (« opp: ») ; à défaut, sur la boutique
        $v = $o && isset($valides['opp:' . (int) $o['id']]) ? $valides['opp:' . (int) $o['id']]
            : ($lien && ($lien['cp'] !== '' || $lien['potentiel'] !== null) ? $lien : null);
        if ($o) $oppsOuverts[(int) $o['id']] = true;
        $sh = $shops[$id] ?? ['fr' => null, 'cp' => ''];
        $ouvert = trim((string) ($s['opened'] ?? ''));
        $propCp = $sh['cp'] !== '' ? $sh['cp'] : trim((string) ($o['postal_code'] ?? ''));
        $propPot = $o ? $potentiel($o) : null;
        $ouverts[] = [
            'id' => $id, 'cle' => 'store:' . $id, 'nom' => (string) ($s['nom'] ?? $ville), 'ville' => $ville,
            'cp' => $v && $v['cp'] !== '' ? $v['cp'] : $propCp,
            'oppId' => $o ? (int) $o['id'] : null, 'potentiel' => $v && $v['potentiel'] !== null ? $v['potentiel'] : $propPot,
            'valide' => $v, 'clients' => $o ? ($clients[(int) $o['id']] ?? null) : null, 'lie' => (bool) ($lien && $lien['oppId']), 'propose' => ['cp' => $propCp, 'cpSource' => $sh['cp'] !== '' ? 'cockpit' : ($propCp !== '' ? 'emplacement' : ''),
                'potentiel' => $propPot, 'potSource' => $o ? (isset($caPlan[(int) $o['id']]) ? 'implantation' : ($propPot ? 'emplacement' : '')) : ''],
            'ans' => array_map(fn ($a) => isset($ca[$id]['ans'][$a]) ? round($ca[$id]['ans'][$a]) : null, array_combine($annees, $annees)),
            'ytd' => isset($ca[$id]['ytd']) ? round($ca[$id]['ytd']) : null,
            'ytdRef' => isset($ca[$id]['ytdRef']) ? round($ca[$id]['ytdRef']) : null,
            'depuis' => preg_match('/^(\d{4})/', $ouvert, $m) ? (int) $m[1] : null, 'ouvertLe' => $ouvert,
            'franchise' => $sh['fr'], 'exploitant' => is_string($s['fr'] ?? null) ? (string) $s['fr'] : '',
            'proprietaire' => $o ? ($contacts[(int) $o['id']]['proprietaire'] ?? '') : '', 'contactEmail' => $o ? ($contacts[(int) $o['id']]['email'] ?? '') : '', 'contactTel' => $o ? ($contacts[(int) $o['id']]['tel'] ?? '') : '',
        ];
    }
    usort($ouverts, fn ($a, $b) => [$a['depuis'] ?? 9999, $a['nom']] <=> [$b['depuis'] ?? 9999, $b['nom']]);

    // Les sections suivent le TYPE de la fiche (client, 1er nov. 2026 : « unifier les statuts du tableau
    // avec la liste de la fiche emplacement : ouvert, en travaux, signé, prospection ») ; « Disponible »
    // compte comme prospection ; un countdown (créé à la signature) range un emplacement resté
    // « Disponible / Prospection » parmi les signés. Seul choix gardé sur la fiche : « Hors du réseau ».
    $travaux = $signes = $prospection = [];
    foreach ($opps as $o) {
        $id = (int) $o['id'];
        if (isset($oppsOuverts[$id])) continue;
        $force = ($statuts[$id] ?? '') === 'hors' ? 'hors' : '';
        if ($force === 'hors') continue;
        $c = $cdnDe($id);
        $retenu = (int) ($o['assigned_candidate_id'] ?? 0);
        $kind = (string) ($o['kind'] ?? '');
        $v = $valides['opp:' . $id] ?? null;
        $propCp = trim((string) ($o['postal_code'] ?? ''));
        $propPot = $potentiel($o);
        $base = ['oppId' => $id, 'cle' => 'opp:' . $id, 'nom' => $libelle($o), 'ville' => trim((string) $o['city']), 'kind' => $kind,
            'cp' => $v && $v['cp'] !== '' ? $v['cp'] : $propCp, 'potentiel' => $v && $v['potentiel'] !== null ? $v['potentiel'] : $propPot,
            'valide' => $v, 'clients' => $clients[$id] ?? null, 'statutForce' => '',
            'proprietaire' => $contacts[$id]['proprietaire'] ?? '', 'contactEmail' => $contacts[$id]['email'] ?? '', 'contactTel' => $contacts[$id]['tel'] ?? '', 'propose' => ['cp' => $propCp, 'cpSource' => $propCp !== '' ? 'emplacement' : '', 'potentiel' => $propPot,
                'potSource' => isset($caPlan[$id]) ? 'implantation' : ($propPot ? 'emplacement' : '')]];
        // Type « Ouvert » sans boutique du Cockpit reliée : un magasin ouvert (sans chiffres tant que
        // la boutique n'est pas reliée).
        if ($kind === 'open') {
            $ouverts[] = $base + ['id' => '', 'lie' => false,
                'ans' => array_map(fn () => null, array_combine($annees, $annees)), 'ytd' => null, 'ytdRef' => null,
                'depuis' => null, 'ouvertLe' => '', 'franchise' => null, 'exploitant' => '', 'sansCockpit' => true];
            continue;
        }
        $ligne = $base + ['candidat' => $retenu ? ($nomsRetenus[$retenu] ?? '') : (string) ($c['prospect'] ?? ''),
            'ouverture' => $c && !empty($c['ouverture']) ? (string) $c['ouverture'] : null, 'countdownId' => $c ? (int) $c['id'] : null,
            'candidats' => $cands[$id]['n'] ?? 0, 'etape' => isset($cands[$id]) ? $cands[$id]['etape'] + 1 : null];
        if ($kind === 'works') $travaux[] = $ligne;
        // « DIP signé » ou « Contrat signé » (client, 7 nov. 2026 : « j'ai des magasins en signé qui n'apparaissent pas ») ;
        // le sous-titre de la ligne dit lequel.
        elseif ($kind === 'signed' || $kind === 'dip' || $c) $signes[] = $ligne;
        elseif ((int) $o['archived'] === 0 || $retenu) $prospection[] = $ligne;
    }
    usort($ouverts, fn ($a, $b) => [$a['depuis'] ?? 9999, $a['nom']] <=> [$b['depuis'] ?? 9999, $b['nom']]);
    $parDate = fn ($a, $b) => [$a['ouverture'] ?? '9999', $a['nom']] <=> [$b['ouverture'] ?? '9999', $b['nom']];
    usort($travaux, $parDate);
    usort($signes, $parDate);
    usort($prospection, fn ($a, $b) => [-($a['etape'] ?? 0), $a['nom']] <=> [-($b['etape'] ?? 0), $b['nom']]);

    $parOpp = [];
    foreach ($valides as $k => $v) {
        if (str_starts_with((string) $k, 'opp:') && (int) substr((string) $k, 4) > 0) $parOpp[(int) substr((string) $k, 4)] = ['cp' => $v['cp'], 'potentiel' => $v['potentiel'], 'le' => $v['le']];
    }
    return ['ok' => true, 'cockpit' => is_array($stores), 'erreur' => $e1 ?: $e2, 'annees' => $annees, 'annee' => $an, 'moisClos' => $moisClos,
        'hors' => array_keys(array_filter($statuts, fn ($x) => $x === 'hors')), 'nbEtapes' => $nbEtapes, 'franchiseLue' => (bool) $shops, 'ouverts' => $ouverts, 'travaux' => $travaux, 'signes' => $signes, 'prospection' => $prospection,
        'annexe' => reseau_annexe_reglage(), 'lu' => date('Y-m-d H:i:s'),
        // CA potentiel et code postal VALIDÉS de chaque emplacement (fiche → bloc Réseau), qu'il soit
        // dans une section ou non : Générer en tire le CA à maturité du DIP (annexes 0 et 11).
        'valides' => (object) $parOpp];
}

function reseau_route(string $method, string $path): ?array
{
    if ($method === 'GET' && $path === '/reseau') return reseau_vue(!empty($_GET['frais']));
    if ($method === 'PUT' && $path === '/reseau/valider') return reseau_valider(body());
    if ($method === 'DELETE' && $path === '/reseau/valider') {
        reseau_schema();
        $cle = (string) ($_GET['cle'] ?? '');
        db()->prepare('DELETE FROM crm_reseau_valid WHERE cle = ?')->execute([$cle]);
        audit_log('reseau_valider', 'reseau', $cle, 'validation retirée');
        return reseau_vue();
    }
    if ($method === 'PUT' && $path === '/reseau/annexe') {
        $b = body();
        $r = reseau_annexe_reglage();
        foreach (['ouverture', 'recherche'] as $k) if (array_key_exists($k, $b)) $r[$k] = !empty($b[$k]);
        setting_put('reseau_annexe', (string) json_encode($r));
        audit_log('reseau_annexe', 'reseau', 'annexe 6', $r);
        return ['ok' => true, 'annexe' => $r];
    }
    return null;
}
