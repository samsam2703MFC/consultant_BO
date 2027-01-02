<?php
declare(strict_types=1);

/*
 * Les emplacements et leur candidat, pour l'espace investisseurs (dossier invest/ du dépôt, 02/01/2027, Sam : « wire the
 * datas needed from crm »). Lu par le cockpit avec le jeton de service :
 *   GET /v1/integration/recrutement/investissements
 * LECTURE seule. Rien n'est montré à un investisseur d'ici : invest/ choisit ce qui est publié, et le candidat relit sa
 * présentation avant. Un chiffre absent du CRM part à null, jamais à zéro.
 */

/** Les lignes d'une requête ; une table ou une colonne pas encore créée = aucune ligne. */
function invs_lignes(string $sql): array
{
    try { return db()->query($sql)->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { return []; }
}

/** Un nombre strictement positif, sinon null. */
function invs_nombre(mixed $v): ?float
{
    return is_numeric($v) && (float) $v > 0 ? (float) $v : null;
}

/** Le premier nombre d'un texte de surface (« 150 m² », « 120-150 m² »), sinon null. */
function invs_surface(mixed $v): ?float
{
    return preg_match('/\d+(?:[.,]\d+)?/', (string) $v, $m) ? invs_nombre(str_replace(',', '.', $m[0])) : null;
}

/** Le candidat d'un emplacement : celui retenu, sinon le dossier ouvert le plus avancé (à étape égale, le plus ancien). */
function invs_candidat(array $candidats, int $oppId, int $retenu): ?array
{
    $mieux = null;
    foreach ($candidats as $c) {
        if ($retenu > 0) { if ((int) $c['id'] === $retenu) { return $c; } continue; }
        if ((int) $c['opp_id'] !== $oppId || !empty($c['closed'])) { continue; }
        if ($mieux === null || (int) $c['stage_idx'] > (int) $mieux['stage_idx']) { $mieux = $c; }
    }
    return $mieux;
}

/** Les ventes prévues, hors TVA, et d'où elles viennent : validées, plan du dossier, Scouting, texte de la fiche. */
function invs_ca(?array $valide, ?array $loc, ?array $est, string $texte): array
{
    if (($v = invs_nombre($valide['potentiel'] ?? null)) !== null) { return [$v, 'valide']; }
    if (($v = invs_nombre($loc['crm_loc_ca_annuel_plan'] ?? null)) !== null) { return [$v, 'dossier']; }
    if (($v = invs_nombre($est['man_ca_ht'] ?? null) ?? invs_nombre($est['sc_ca_ht'] ?? null)) !== null) { return [$v, 'scouting']; }
    $v = invs_nombre(reseau_montant($texte));
    return [$v, $v === null ? null : 'fiche'];
}

/**
 * Les rendez-vous à venir d'un candidat, pour son propre espace seulement (les investisseurs n'en reçoivent rien). Le CRM les
 * range par NOM : deux candidats du même nom n'en reçoivent aucun. Ni notes internes, ni invités.
 */
function invs_rendez_vous(array $candidats): array
{
    $n = array_count_values(array_map(static fn (array $c): string => mb_strtolower(trim((string) $c['name'])), $candidats)); $out = [];
    foreach (invs_lignes("SELECT * FROM crm_appointments WHERE starts_at > NOW() AND status IN ('prevu', 'confirme') ORDER BY starts_at") as $r) {
        $nom = mb_strtolower(trim((string) $r['prospect']));
        if (($n[$nom] ?? 0) !== 1) { continue; }
        $visio = ($r['appt_type'] ?? '') === 'visio' || trim((string) ($r['meet_url'] ?? '')) !== '';
        $out[$nom][] = ['titre' => (string) $r['title'], 'debut' => (string) $r['starts_at'], 'fin' => $r['ends_at'] ?: null, 'lieu' => (string) ($r['location'] ?? ''),
            'visio' => $visio, 'lien' => preg_match('#^https://#i', (string) ($r['meet_url'] ?? '')) ? (string) $r['meet_url'] : null, 'avec' => (string) ($r['host_name'] ?? '')];
    }
    return $out;
}

function invs_vue(): array
{
    $etapes = array_map(static fn (array $r): string => (string) $r['name'], invs_lignes('SELECT name FROM crm_stages ORDER BY position, id'));
    $candidats = invs_lignes('SELECT id, name, first_name, last_name, email, phone, lang, stage_idx, closed, opp_id FROM crm_candidates ORDER BY id');
    $rdv = invs_rendez_vous($candidats);
    $locs = [];
    foreach (invs_lignes('SELECT * FROM crm_loc WHERE crm_loc_opp_id IS NOT NULL') as $r) { $locs[(int) $r['crm_loc_opp_id']] ??= $r; }
    $est = [];
    foreach (invs_lignes("SELECT * FROM crm_localite_estim WHERE cle LIKE 'o:%'") as $r) { $est[(int) substr((string) $r['cle'], 2)] = $r; }
    $valides = [];
    foreach (invs_lignes("SELECT cle, cp, potentiel FROM crm_reseau_valid WHERE cle LIKE 'opp:%'") as $r) { $valides[(int) substr((string) $r['cle'], 4)] = $r; }

    $out = [];
    // Archivé = attribué : il reste à financer tant que le magasin n'est pas ouvert.
    foreach (db()->query('SELECT * FROM crm_cd_opportunities ORDER BY archived, position, id')->fetchAll(PDO::FETCH_ASSOC) as $o) {
        if (($o['nature'] ?? 'emplacement') === 'zone') { continue; }
        $retenu = (int) ($o['assigned_candidate_id'] ?? 0);
        if (!empty($o['archived']) && $retenu === 0) { continue; }
        $id = (int) $o['id'];
        $l = $locs[$id] ?? null;
        $e = $est[$id] ?? null;
        $n = static fn (string $k): ?float => invs_nombre($l['crm_loc_' . $k] ?? null);
        [$ca, $caSource] = invs_ca($valides[$id] ?? null, $l, $e, (string) $o['revenue']);
        $cp = trim((string) ($o['postal_code'] ?? '')) ?: trim((string) ($valides[$id]['cp'] ?? ''));
        $c = invs_candidat($candidats, $id, $retenu);
        $prenom = trim((string) ($c['first_name'] ?? ''));
        $out[] = [
            'id' => $id, 'ville' => (string) $o['city'], 'lieu' => (string) $o['spot'], 'cp' => $cp, 'province' => $cp !== '' ? be_province($cp) : '',
            'lat' => invs_nombre($o['lat'] ?? null), 'lng' => invs_nombre($o['lng'] ?? null), 'type' => (string) $o['kind'],
            'surface' => $n('surface_totale_m2') ?? invs_surface($o['surface']),
            'score' => isset($e['man_score']) ? (int) $e['man_score'] : (isset($e['sc_score']) ? (int) $e['sc_score'] : null),
            'menages' => invs_nombre($e['sc_menages'] ?? null), 'concurrents' => isset($e['sc_concurrents']) ? (int) $e['sc_concurrents'] : null,
            'ca' => $ca, 'caSource' => $caSource,
            'loyer' => $n('loyer_mensuel'), 'charges' => $n('charges_mensuelles'),
            'ouverture' => ($l['crm_loc_date_ouverture_cible'] ?? null) ?: null,
            'budget' => ['total' => $n('investissement_total'), 'apport' => $n('apport_candidat'), 'credit' => $n('credit_montant'),
                'leasing' => $n('leasing_montant'), 'mensualite' => $n('charge_mensuelle')],
            'candidat' => $c === null ? null : ['id' => (int) $c['id'], 'nom' => (string) $c['name'],
                'prenom' => $prenom !== '' ? $prenom : (string) strtok((string) $c['name'], ' '), 'email' => (string) ($c['email'] ?? ''), 'telephone' => (string) ($c['phone'] ?? ''),
                'langue' => (string) ($c['lang'] ?? 'fr'), 'ferme' => !empty($c['closed']), 'retenu' => $retenu > 0,
                'rendezVous' => $rdv[mb_strtolower(trim((string) $c['name']))] ?? [],
                'etape' => min((int) $c['stage_idx'] + 1, max(1, count($etapes)))],
        ];
    }
    return ['etapes' => $etapes, 'emplacements' => $out, 'lu' => date('c')];
}
