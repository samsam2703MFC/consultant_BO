<?php
declare(strict_types=1);

namespace SuiviFranchise;

/**
 * Suivi franchisé — la reprise unique des données du CRM (réglages, clés, étapes, dossiers, formateurs).
 *
 * Sûre pendant que le CRM tourne encore : elle LIT les tables du CRM (seul endroit du cockpit où c'est permis) et
 * n'écrit que for_sf_*, for_fmt_designations, for_sf_traductions, les réglages « sf.* » et les clés frm d'erp_cles.
 * Idempotente : rien n'est jamais écrasé (réglage, clé, étapes, dossier déjà repris, traduction).
 * Tant que le suivi n'a JAMAIS été allumé, une reprise rejouée rafraîchit les dossiers depuis le CRM ; une fois allumé
 * (sf.allume_le), elle n'ajoute que les dossiers manquants (bilan `gardes`) et garde les étapes et leurs annexes telles
 * qu'elles sont au cockpit (bilan `etapes_gardees`, `sf_reprise_fichiers` → `deja`).
 */

require_once __DIR__ . '/socle.php';

const SF_REPRISE_REGLAGES = ['guides_regles', 'formation_poles', 'formation_repere', 'formation_blocs_heures', 'cdn_schema_v',
    'cdn_modele_2026_10', 'cdn_bail_2026_10', 'cdn_societe_2026_12', 'formation_schema_v', 'guides_schema_v', 'docs_nl_2026_11'];

/** Un JSON de la base en tableau, [] si illisible. */
function sf_reprise_json($v): array
{
    $a = json_decode((string) $v, true);
    return is_array($a) ? $a : [];
}

/** Garde les entrées d'index > $sig et les ré-indexe à partir de 0 (index - sig - 1). */
function sf_reprise_apres(array $m, int $sig): array
{
    $o = [];
    foreach ($m as $k => $x) { if (is_numeric($k) && (int) $k > $sig) { $o[(string) ((int) $k - $sig - 1)] = $x; } }
    return $o;
}

/**
 * @return array le bilan : reglages, cles, etapes, traductions, dossiers, deja, homonymes, sans_fiche, formateurs, erreurs
 */
function sf_reprise(bool $ecrire): array
{
    ensureSuiviFranchise();
    $pdo = db();
    // Le Suivi déjà allumé une fois (sf.allume_le, posé par sf_activer) : ses dossiers ont pu avancer au cockpit — une reprise
    // rejouée (après un retour en arrière) ne les écrase plus, elle n'ajoute que les manquants (`gardes` = ceux laissés tels quels).
    $allumeLe = setting('allume_le');
    $b = ['ecrit' => $ecrire, 'allume_le' => $allumeLe, 'reglages' => 0, 'cles' => [], 'cles_deja' => [], 'delais_vers_signature' => [], 'maj' => 0, 'gardes' => 0, 'etapes' => 0, 'traductions' => 0, 'dossiers' => 0, 'deja' => 0,
        'homonymes' => [], 'sans_fiche' => [], 'formateurs' => 0, 'erreurs' => []];
    $q = static function (string $sql, array $p = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(\PDO::FETCH_ASSOC); };

    try {
        // 1. réglages
        foreach ($q('SELECT skey, svalue FROM crm_settings WHERE skey IN (' . implode(',', array_fill(0, count(SF_REPRISE_REGLAGES), '?')) . ')', SF_REPRISE_REGLAGES) as $r) {
            if ((string) $r['svalue'] === '' || setting((string) $r['skey']) !== null) { continue; }
            if ($ecrire) { setting_put((string) $r['skey'], (string) $r['svalue']); }
            $b['reglages']++;
        }

        // 2. clés : la paire VAPID et la clé du countdown, telles quelles, jamais par-dessus une valeur frm
        $pub = $q("SELECT svalue FROM crm_settings WHERE skey = 'vapid_public'")[0]['svalue'] ?? '';
        $rec = \erpClesLire(['vapid_private', 'cdn_cle'], 'rec') ?? [];
        $pr = (string) ($rec['vapid_private']['valeur'] ?? '');
        $pu = (string) $pub;
        $aEcrire = [];
        $frmPub = \erpCle('sf_vapid_public') !== ''; $frmPriv = \erpCle('sf_vapid_private') !== '';
        if ($frmPub || $frmPriv) {
            $b['cles_deja'][] = $frmPub && $frmPriv ? 'paire VAPID déjà présente côté frm : conservée' : 'paire VAPID à moitié présente côté frm : rien écrit';
        } elseif ($pu !== '' && $pr !== '') {
            $aEcrire[] = ['sf_vapid_public', $pu, false]; $aEcrire[] = ['sf_vapid_private', $pr, true];
        } elseif ($pu !== '' || $pr !== '') {
            $b['erreurs'][] = 'paire VAPID incomplète côté CRM (' . ($pu === '' ? 'clé publique' : 'clé privée') . ' absente) : rien écrit';
        }
        $cdn = (string) ($rec['cdn_cle']['valeur'] ?? '');
        if ($cdn !== '' && \erpCle('sf_cdn_cle') === '') { $aEcrire[] = ['sf_cdn_cle', $cdn, true]; }
        foreach ($aEcrire as [$nom, $val, $secret]) {
            if ($ecrire) { \erpCleEcrire($nom, $val, $secret, 'Suivi franchisé', 'frm'); }
            $b['cles'][] = $nom;
        }

        // 3. étapes d'après la signature
        $stages = $q('SELECT * FROM crm_stages ORDER BY position, id');
        $sig = sf_reprise_signature($stages);
        if ($sig === null) { $b['erreurs'][] = 'aucune étape « Signature » dans le CRM'; return sf_reprise_fin($b, $ecrire); }
        $users = [];
        foreach ($q('SELECT id, name FROM crm_users') as $u) { $users[(int) $u['id']] = (string) $u['name']; }
        // Tant que le suivi n'a jamais été allumé, le CRM fait foi : une reprise rejouée rafraîchit étapes et dossiers. Une fois
        // actif, ou allumé une fois (sf.allume_le), les étapes ont pu être réglées au cockpit : elles sont gardées telles quelles.
        $actif = setting('actif') === '1';
        $garderEtapes = $actif || $allumeLe !== null;
        $dejaEtapes = $garderEtapes && (int) $q('SELECT COUNT(*) n FROM for_sf_etapes')[0]['n'] > 0;
        $b['etapes_gardees'] = $dejaEtapes;
        // Les étapes sont remplacées d'un bloc : retirées puis reposées dans UNE transaction (jamais une liste vide ou à moitié).
        if (!$garderEtapes && $ecrire) { $pdo->beginTransaction(); $pdo->exec('DELETE FROM for_sf_etapes'); }
        // Toutes les traductions NL / EN du CRM (relues ou non : origine, texte source et auteur gardés), clé = l'empreinte
        // du français, la même des deux côtés. Jamais par-dessus une traduction déjà là ; tant que le suivi n'est pas actif,
        // une reprise rejouée ajoute celles apparues depuis ; une fois actif, seulement à la toute première reprise.
        if (!$actif || setting('reprise_2026_12') === null) {
            $deja = [];
            foreach ($q('SELECT h, lang FROM for_sf_traductions') as $t) { $deja[$t['h'] . '|' . $t['lang']] = true; }
            $ins = $pdo->prepare('INSERT IGNORE INTO for_sf_traductions (h, lang, src, txt, origine, par) VALUES (?,?,?,?,?,?)');
            foreach ($q("SELECT src_hash, lang, src, txt, origin, updated_by FROM crm_translations WHERE lang IN ('nl', 'en') AND txt IS NOT NULL AND txt <> ''") as $t) {
                if (isset($deja[$t['src_hash'] . '|' . $t['lang']])) { continue; }
                $deja[$t['src_hash'] . '|' . $t['lang']] = true;
                if ($ecrire) {
                    $ins->execute([(string) $t['src_hash'], (string) $t['lang'], $t['src'], (string) $t['txt'], mb_substr((string) ($t['origin'] ?: 'ia'), 0, 10),
                        $t['updated_by'] !== null ? mb_substr((string) $t['updated_by'], 0, 160) : null]);
                }
                $b['traductions']++;
            }
        }
        foreach (array_slice($stages, $sig + 1, null, false) as $pos => $s) {
            $b['etapes']++;
            if ($dejaEtapes || !$ecrire) { continue; }
            $noms = [];
            foreach (sf_reprise_json($s['owner_ids']) as $id) { if (isset($users[(int) $id])) { $noms[] = $users[(int) $id]; } }
            $jal = json_decode((string) $s['jalons'], true);
            // -1 = depuis la signature du contrat (signe_le du dossier) ; NULL = l'étape précédente (index >= 1)
            if ($s['delai_depuis'] === null) { $depuis = $pos === 0 ? -1 : null; }
            elseif ((int) $s['delai_depuis'] > $sig) { $depuis = (int) $s['delai_depuis'] - $sig - 1; }
            else {
                $depuis = -1;
                if ((int) $s['delai_depuis'] < $sig) { $b['delais_vers_signature'][] = (string) $s['name']; }
            }
            $pdo->prepare('INSERT INTO for_sf_etapes (position, nom, jalons, delai_min, delai_unite, delai_depuis, owner_noms, mail_objet, mail_corps, sms_corps)
                           VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$pos, $s['name'], is_array($jal) ? json_encode($jal, JSON_UNESCAPED_UNICODE) : null,
                    $s['delai_min'], $s['delai_unite'], $depuis, json_encode($noms, JSON_UNESCAPED_UNICODE),
                    $s['email_subject'], $s['email_body'], $s['sms_body']]);
        }
        if ($pdo->inTransaction()) { $pdo->commit(); }
        if ($dejaEtapes) { $b['etapes'] = 0; }

        // 4. dossiers : chaque projet du countdown non archivé + chaque candidat au-delà de la signature
        $parNom = [];
        foreach ($q('SELECT * FROM crm_candidates') as $c) { $parNom[sf_reprise_cle((string) $c['name'])][] = $c; }
        $projets = [];
        foreach ($q('SELECT * FROM for_cdn_projets WHERE archive = 0') as $p) { $projets[(string) $p['prospect']] = $p; }
        $noms = $projets;
        $deja = [];
        foreach ($projets as $nom => $_) { $deja[sf_reprise_cle((string) $nom)] = true; }
        foreach ($parNom as $cle => $cs) {
            foreach ($cs as $c) { if ((int) $c['stage_idx'] > $sig && !isset($deja[$cle])) { $noms[(string) $c['name']] = null; $deja[$cle] = true; } }
        }
        $villes = [];
        $dossiers = [];
        foreach ($noms as $nom => $p) {
            $cs = $parNom[sf_reprise_cle((string) $nom)] ?? [];
            if (count($cs) > 1) { $b['homonymes'][] = (string) $nom; continue; }
            if ($cs === []) { $b['sans_fiche'][] = (string) $nom; continue; }
            $c = $cs[0];
            $sd = sf_reprise_json($c['stage_dates']);
            $signe = $sd[(string) $sig] ?? null;
            if (($signe === null || $signe === '') && (int) $c['stage_idx'] > $sig && $c['stage_changed_at'] !== null) { $signe = substr((string) $c['stage_changed_at'], 0, 10); }
            $signe = is_string($signe) && preg_match('/^\d{4}-\d{2}-\d{2}/', $signe) ? substr($signe, 0, 10) : null;
            $opp = $p['opp_id'] ?? $c['opp_id'];
            if ($opp !== null && !isset($villes[(int) $opp])) {
                $villes[(int) $opp] = (string) ($q('SELECT city FROM crm_cd_opportunities WHERE id = ?', [(int) $opp])[0]['city'] ?? '');
            }
            $statut = (int) $c['closed'] === 1 ? (stripos((string) $c['closure_reason'], 'abouti') !== false ? 'abouti' : 'arrete') : 'ouvert';
            $dates = sf_reprise_apres($sd, $sig);
            $jal = sf_reprise_apres(sf_reprise_json($c['jalons_etat']), $sig);
            $row = [(int) $c['id'], (string) $nom, $c['email'] ?: ($p['contact_email'] ?? null), $c['phone'] !== '' ? $c['phone'] : ($p['contact_tel'] ?? null),
                (string) (($p['lang'] ?? '') ?: ($c['lang'] ?: 'fr')), $opp !== null ? (int) $opp : null, $opp !== null ? ($villes[(int) $opp] ?: null) : null,
                $p['consultant'] ?? null, $signe, (int) $c['stage_idx'] > $sig ? (int) $c['stage_idx'] - $sig - 1 : -1, // -1 : pas encore à la première étape d'après la signature
                
                json_encode((object) $dates, JSON_UNESCAPED_UNICODE), json_encode((object) $jal, JSON_UNESCAPED_UNICODE),
                $statut, $statut === 'ouvert' ? null : ((string) $c['closure_reason'] ?: null)];
            $dossiers[] = $row;
        }
        $b['dossiers'] = count($dossiers);
        foreach ($dossiers as $row) {
            $id = $q('SELECT id FROM for_sf_dossiers WHERE cand_id = ?', [$row[0]])[0]['id'] ?? null;
            if ($id !== null) {
                $b['deja']++; $b['dossiers']--;
                // Allumé une fois : le dossier existant est celui du cockpit (étape, dates, cases, statut, désignations) — gardé.
                if ($allumeLe !== null) { $b['gardes']++; continue; }
                if ($ecrire && setting('actif') !== '1') {
                    $pdo->prepare('UPDATE for_sf_dossiers SET nom=?, email=?, telephone=?, lang=?, opp_id=?, ville=?, consultant=?, signe_le=?, etape_idx=?,
                                   etape_dates=?, jalons_etat=?, statut=?, motif=? WHERE id=?')->execute([...array_slice($row, 1), $id]);
                    $b['maj']++;
                }
            }
            elseif ($ecrire) {
                $pdo->prepare('INSERT INTO for_sf_dossiers (cand_id, nom, email, telephone, lang, opp_id, ville, consultant, signe_le, etape_idx, etape_dates, jalons_etat, statut, motif)
                               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute($row);
                $id = (int) $pdo->lastInsertId();
            }
            if ($id === null) { continue; }

            // 5. formateurs désignés (formateur_<n>) avec l'e-mail de la fiche du formateur. Tant que le suivi n'est pas actif,
            // le CRM fait foi (on y désigne encore) : chaque désignation est remise à jour et celles retirées au CRM s'en vont.
            $rafraichir = $ecrire && setting('actif') !== '1';
            $blocs = [];
            foreach ($q("SELECT var_key, valeur FROM crm_doc_valeurs WHERE prospect = ? AND var_key LIKE 'formateur\\_%'", [$row[1]]) as $fv) {
                if (!preg_match('/^formateur_(\d+)$/', (string) $fv['var_key'], $m) || trim((string) $fv['valeur']) === '') { continue; }
                $nomF = trim((string) $fv['valeur']);
                $mail = $q('SELECT email FROM for_fmt_formateurs WHERE nom = ?', [$nomF])[0]['email'] ?? null;
                $blocs[] = (int) $m[1];
                if ($rafraichir) {
                    $pdo->prepare('INSERT INTO for_fmt_designations (dossier_id, bloc, nom, email) VALUES (?,?,?,?)
                                   ON DUPLICATE KEY UPDATE nom = VALUES(nom), email = VALUES(email)')->execute([$id, (int) $m[1], $nomF, $mail]);
                } elseif ($ecrire) {
                    $pdo->prepare('INSERT IGNORE INTO for_fmt_designations (dossier_id, bloc, nom, email) VALUES (?,?,?,?)')->execute([$id, (int) $m[1], $nomF, $mail]);
                }
                $b['formateurs']++;
            }
            if ($rafraichir) {
                $pdo->prepare('DELETE FROM for_fmt_designations WHERE dossier_id = ?' . ($blocs ? ' AND bloc NOT IN (' . implode(',', array_fill(0, count($blocs), '?')) . ')' : ''))
                    ->execute([$id, ...$blocs]);
            }
        }
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $b['erreurs'][] = $e->getMessage();
    }
    return sf_reprise_fin($b, $ecrire);
}

/** L'index de l'étape « Signature » parmi les étapes du CRM (triées position, id), ou null. */
function sf_reprise_signature(array $stages): ?int
{
    foreach (array_values($stages) as $i => $s) { if (stripos((string) $s['name'], 'signature') !== false) { return $i; } }
    return null;
}

/**
 * Les annexes des étapes d'après la signature (crm_stage_files, index CRM > celui de « Signature ») copiées vers
 * for_sf_etape_fichiers de l'étape reprise correspondante : l'étape CRM d'index $sig + 1 + $pos devient l'étape active de
 * rang $pos, si elle porte le même nom (sinon nommée dans `sansEtape` : rien n'est rattaché à la mauvaise étape). Contenu =
 * la colonne `data`, sinon le fichier `file_path` du dossier des annexes du CRM (CRM_UPLOADS_DIR) ; absent ⇒ `absents`.
 * Le type est lu à la signature du contenu (PDF, JPEG, PNG : la règle d'un dépôt du cockpit, sf_fichier_type), jamais
 * repris du CRM (le fichier est servi `inline` sous ce type) ; un autre contenu n'est pas copié ⇒ `refuses`.
 * Tant que le suivi n'a jamais été allumé, le CRM fait foi : les annexes sont remplacées d'un bloc à chaque reprise (les
 * étapes l'ont été aussi) ; une fois actif, ou allumé une fois (sf.allume_le), une seule fois (drapeau
 * `sf.reprise_fichiers_2026_12`) : une reprise rejouée après un retour en arrière les garde (bilan `deja`, `allume_le`).
 *
 * @return array le bilan : ecrit, deja, fichiers, absents, refuses, sansEtape, erreurs
 */
function sf_reprise_fichiers(bool $ecrire): array
{
    ensureSuiviFranchise();
    require_once __DIR__ . '/reglages.php';   // sf_fichier_type
    $pdo = db();
    $allumeLe = setting('allume_le');
    $b = ['ecrit' => $ecrire, 'allume_le' => $allumeLe, 'deja' => false, 'fichiers' => 0, 'absents' => [], 'refuses' => [], 'sansEtape' => [], 'erreurs' => []];
    // Actif, ou allumé une fois (sf.allume_le) : les annexes ont pu être réglées au cockpit, jamais remplacées après la 1re reprise.
    $actif = setting('actif') === '1' || $allumeLe !== null;
    if ($actif && setting('reprise_fichiers_2026_12') !== null) { $b['deja'] = true; return $b; }
    $q = static function (string $sql, array $p = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(\PDO::FETCH_ASSOC); };
    try {
        if ($q("SHOW TABLES LIKE 'crm_stage_files'") === []) { return sf_reprise_fichiers_fin($b, $ecrire); }
        $stages = $q('SELECT id, name FROM crm_stages ORDER BY position, id');
        $sig = sf_reprise_signature($stages);
        if ($sig === null) { $b['erreurs'][] = 'aucune étape « Signature » dans le CRM'; return sf_reprise_fichiers_fin($b, $ecrire); }
        $cols = array_column($q('SHOW COLUMNS FROM crm_stage_files'), 'Field');
        $aData = in_array('data', $cols, true);
        $aLang = in_array('lang', $cols, true);
        $dossier = rtrim(getenv('CRM_UPLOADS_DIR') ?: '/var/www/crm/public/uploads/stage-files', '/');
        $etapes = sf_etapes();
        $aCopier = [];
        foreach ($q('SELECT id, stage_idx, name, file_path, mime' . ($aLang ? ', lang' : '') . ' FROM crm_stage_files WHERE stage_idx > ? ORDER BY stage_idx, id', [$sig]) as $f) {
            $nom = trim((string) ($f['name'] ?? '')) ?: 'annexe';
            $crm = $stages[(int) $f['stage_idx']] ?? null;
            $cible = $etapes[(int) $f['stage_idx'] - $sig - 1] ?? null;
            if ($crm === null || $cible === null || trim((string) $crm['name']) !== trim($cible['nom'])) { $b['sansEtape'][] = $nom; continue; }
            $data = '';
            if ($aData) { $data = (string) ($q('SELECT data FROM crm_stage_files WHERE id = ?', [(int) $f['id']])[0]['data'] ?? ''); }
            $fp = basename((string) ($f['file_path'] ?? ''));
            if ($data === '' && $fp !== '' && is_file("$dossier/$fp")) { $data = (string) file_get_contents("$dossier/$fp"); }
            if ($data === '') { $b['absents'][] = $nom; continue; }
            $mime = sf_fichier_type($data);
            if ($mime === '') { $b['refuses'][] = $nom; continue; }
            // Le nom d'origine porte l'extension quand le fichier vit en base (la règle du CRM, stage_annex_files).
            $ext = pathinfo($fp !== '' ? $fp : $nom, PATHINFO_EXTENSION);
            if ($ext !== '' && preg_match('/\.' . preg_quote($ext, '/') . '$/i', $nom) !== 1) { $nom .= '.' . $ext; }
            $lang = strtolower(trim((string) ($f['lang'] ?? '')));
            $aCopier[] = [(int) $cible['id'], mb_substr($nom, 0, 200), $mime,
                in_array($lang, ['fr', 'nl', 'en'], true) ? $lang : null, $data];
        }
        $b['fichiers'] = count($aCopier);
        if ($ecrire) {
            $pdo->beginTransaction();
            if (!$actif) { $pdo->exec('DELETE FROM for_sf_etape_fichiers'); }   // le CRM fait foi : remplacées d'un bloc
            $ins = $pdo->prepare('INSERT INTO for_sf_etape_fichiers (etape_id, nom, mime, lang, data) VALUES (?,?,?,?,?)');
            foreach ($aCopier as $row) { $ins->execute($row); }
            $pdo->commit();
        }
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $b['erreurs'][] = $e->getMessage();
    }
    return sf_reprise_fichiers_fin($b, $ecrire);
}

/** Pose le bilan des annexes et, sans erreur, leur drapeau (écriture seulement). */
function sf_reprise_fichiers_fin(array $b, bool $ecrire): array
{
    if ($ecrire) {
        setting_put('reprise_fichiers_2026_12_bilan', json_encode($b, JSON_UNESCAPED_UNICODE));
        if ($b['erreurs'] === []) { setting_put('reprise_fichiers_2026_12', date('c')); }
    }
    return $b;
}

/** Clé de rapprochement par nom : sans casse ni blancs de bord. */
function sf_reprise_cle(string $nom): string
{
    return mb_strtolower(trim($nom));
}

/** Pose le bilan et, sans erreur, le drapeau (écriture seulement). */
function sf_reprise_fin(array $b, bool $ecrire): array
{
    if ($ecrire) {
        setting_put('reprise_2026_12_bilan', json_encode($b, JSON_UNESCAPED_UNICODE));
        if ($b['erreurs'] === []) { setting_put('reprise_2026_12', date('c')); }
    }
    return $b;
}
