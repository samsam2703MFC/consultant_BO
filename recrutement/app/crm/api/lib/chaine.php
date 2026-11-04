<?php
/**
 * Chaîne des contrats (Registre légal → DIP et contrat ; client, 31 oct. 2026 :
 * « une liste drag and drop avec les conditions et déclencheurs pour la suite des
 * contrats, et en toggle un tableau avec les données communes et pour chaque
 * contrat »).
 *
 * Réglage `contrats_chaine` (crm_settings, JSON) : la liste ORDONNÉE des modèles
 * de contrat, chacun avec
 *  - `dec` : son déclencheur — `etape` (généré à l'étape où le modèle est relié),
 *    `avec` (généré dans le même geste qu'un autre maillon, `avec` = son code),
 *    `demande` (à la demande, après la signature : l'avenant) ;
 *  - `cond` : quand il s'applique (CHAINE_CONDS) — lu pour CHAQUE candidat dans
 *    ses valeurs retenues (prêt de la marque, contrat d'associé, société, deuxième
 *    personne) ou son parcours (contrat signé) ;
 *  - `oblig` : le dossier n'est pas complet sans lui (quand sa condition est remplie).
 * L'étape d'un maillon `etape` n'est PAS stockée ici : c'est le lien du modèle à
 * l'étape (crm_doc_template_stages), que l'enregistrement met à jour — un
 * renommage d'étape ne laisse donc rien de périmé. Un maillon `avec` est relié à
 * l'étape de celui avec lequel il se génère.
 */

const CHAINE_CONDS = ['toujours', 'pret', 'associe', 'constituee', 'formation', 'deux', 'signe'];
const CHAINE_DECS = ['etape', 'avec', 'demande'];

/** Les modèles par code : id, principal (annexe_de), nom. */
function chaine_modeles(): array
{
    $m = [];
    foreach (db()->query("SELECT id, code, annexe_de, name FROM crm_doc_templates WHERE code IS NOT NULL AND code <> ''") as $r) {
        $m[(string) $r['code']] = ['id' => (int) $r['id'], 'annexeDe' => $r['annexe_de'] !== null ? (int) $r['annexe_de'] : null, 'nom' => (string) $r['name']];
    }
    return $m;
}

/** La chaîne de départ : celle que le CRM appliquait en dur avant le réglage. */
function chaine_defaut(): array
{
    $m = chaine_modeles();
    $d = [
        ['code' => 'dip', 'dec' => 'etape', 'cond' => 'toujours', 'oblig' => true],
        ['code' => 'dip-annexe-7', 'dec' => 'etape', 'cond' => 'toujours', 'oblig' => true],
        ['code' => 'contrat-associe', 'dec' => 'avec', 'avec' => 'dip-annexe-7', 'cond' => 'associe', 'oblig' => true],
        ['code' => 'convention-pret', 'dec' => 'avec', 'avec' => 'dip-annexe-7', 'cond' => 'pret', 'oblig' => true],
        ['code' => 'pacte-actionnaires', 'dec' => 'avec', 'avec' => 'convention-pret', 'cond' => 'pret', 'oblig' => true],
        ['code' => 'guide-pre-ouverture', 'dec' => 'etape', 'cond' => 'signe', 'oblig' => false],
        ['code' => 'guide-formations-competences', 'dec' => 'etape', 'cond' => 'signe', 'oblig' => false],
        ['code' => 'avenant-contrat', 'dec' => 'demande', 'cond' => 'signe', 'oblig' => false],
    ];
    return chaine_nettoyer(array_values(array_filter($d, fn ($x) => isset($m[$x['code']]))), $m);
}

/**
 * Remet une chaîne d'aplomb : codes connus et uniques, déclencheur et condition
 * valides, un `avec` qui vise un AUTRE maillon de la chaîne (sinon `etape`).
 * Une boucle d'`avec` (A avec B, B avec A) est rompue sur le dernier maillon.
 */
function chaine_nettoyer(array $l, ?array $modeles = null): array
{
    $modeles ??= chaine_modeles();
    $out = []; $vus = [];
    foreach ($l as $x) {
        if (!is_array($x)) continue;
        $code = trim((string) ($x['code'] ?? ''));
        if ($code === '' || !isset($modeles[$code]) || isset($vus[$code])) continue;
        $vus[$code] = true;
        $dec = in_array($x['dec'] ?? '', CHAINE_DECS, true) ? (string) $x['dec'] : 'etape';
        $cond = in_array($x['cond'] ?? '', CHAINE_CONDS, true) ? (string) $x['cond'] : 'toujours';
        $item = ['code' => $code, 'dec' => $dec, 'cond' => $cond, 'oblig' => !empty($x['oblig'])];
        if ($dec === 'avec') $item['avec'] = trim((string) ($x['avec'] ?? ''));
        if (isset($x['etape'])) $item['etape'] = trim((string) $x['etape']);
        $out[] = $item;
    }
    $codes = array_column($out, 'code');
    foreach ($out as &$it) {
        if ($it['dec'] === 'avec' && ($it['avec'] === $it['code'] || !in_array($it['avec'], $codes, true))) { $it['dec'] = 'etape'; unset($it['avec']); }
    }
    unset($it);
    // boucles : suivre les `avec` ; au retour sur un maillon déjà vu, il redevient `etape`
    $par = []; foreach ($out as $k => $it) $par[$it['code']] = $k;
    foreach ($out as $k => $it) {
        $vu = [$it['code'] => true]; $cur = $it;
        while ($cur['dec'] === 'avec') {
            $suiv = $out[$par[$cur['avec']]];
            if (isset($vu[$suiv['code']])) { $out[$par[$cur['code']]]['dec'] = 'etape'; unset($out[$par[$cur['code']]]['avec']); break; }
            $vu[$suiv['code']] = true; $cur = $suiv;
        }
    }
    return $out;
}

/** Le maillon racine d'un maillon `avec` (celui qui porte l'étape ou « à la demande »). */
function chaine_racine(array $chaine, string $code): ?array
{
    $par = []; foreach ($chaine as $it) $par[$it['code']] = $it;
    $cur = $par[$code] ?? null; $n = 0;
    while ($cur && $cur['dec'] === 'avec' && $n++ < 50) $cur = $par[$cur['avec']] ?? null;
    return $cur;
}

/**
 * Reprise UNE fois (client, 4 nov. 2026 : « ajoute le guide dans la chaîne des contrats ») :
 * une chaîne déjà enregistrée reçoit le Guide pré-ouverture (après la signature, facultatif),
 * juste avant l'avenant (sinon à la fin). Rien tant que le modèle n'existe pas ; une chaîne
 * qui l'a déjà n'est pas touchée. Sans chaîne enregistrée, le défaut le porte déjà.
 */
function chaine_guide_2026_11(): void
{
    $m = chaine_modeles();
    if (!isset($m['guide-pre-ouverture'])) return;
    $raw = setting('contrats_chaine');
    $l = $raw !== null ? json_decode($raw, true) : null;
    if (is_array($l) && !in_array('guide-pre-ouverture', array_column($l, 'code'), true)) {
        $g = ['code' => 'guide-pre-ouverture', 'dec' => 'etape', 'cond' => 'signe', 'oblig' => false];
        $k = array_search('avenant-contrat', array_column($l, 'code'), true);
        if ($k === false) $l[] = $g; else array_splice($l, (int) $k, 0, [$g]);
        setting_put('contrats_chaine', json_encode(array_values($l), JSON_UNESCAPED_UNICODE));
    }
    setting_put('chaine_guide_2026_11', date('c'));
}

/**
 * Reprise UNE fois (client, 4 nov. 2026 : « ajouter aussi dans la chaîne le Guide des formations et
 * compétences ») : une chaîne enregistrée le reçoit juste après le Guide pré-ouverture (sinon avant
 * l'avenant, sinon à la fin). Rien tant que le modèle n'existe pas.
 */
function chaine_guide_formation_2026_11(): void
{
    $m = chaine_modeles();
    if (!isset($m['guide-formations-competences'])) return;
    $raw = setting('contrats_chaine');
    $l = $raw !== null ? json_decode($raw, true) : null;
    if (is_array($l) && !in_array('guide-formations-competences', array_column($l, 'code'), true)) {
        $g = ['code' => 'guide-formations-competences', 'dec' => 'etape', 'cond' => 'signe', 'oblig' => false];
        $codes = array_column($l, 'code');
        $k = array_search('guide-pre-ouverture', $codes, true);
        if ($k !== false) $k++;
        else $k = array_search('avenant-contrat', $codes, true);
        if ($k === false) $l[] = $g; else array_splice($l, (int) $k, 0, [$g]);
        setting_put('contrats_chaine', json_encode(array_values($l), JSON_UNESCAPED_UNICODE));
    }
    setting_put('chaine_guide_formation_2026_11', date('c'));
}

function chaine_lire(): array
{
    if (setting('chaine_guide_2026_11') === null) chaine_guide_2026_11();
    if (setting('chaine_guide_formation_2026_11') === null) chaine_guide_formation_2026_11();
    $raw = setting('contrats_chaine');
    $l = $raw !== null ? json_decode($raw, true) : null;
    $chaine = is_array($l) ? chaine_nettoyer($l) : chaine_defaut();
    foreach ($chaine as &$it) unset($it['etape']);
    unset($it);
    return ['chaine' => $chaine, 'enregistree' => is_array($l), 'defaut' => array_map(function ($it) { unset($it['etape']); return $it; }, chaine_defaut())];
}

/**
 * Enregistre la chaîne ET relie chaque modèle à l'étape de son déclencheur
 * (le sien, ou celui du maillon racine pour un `avec`) : ses autres liens
 * d'étape sont retirés, sauf là où son modèle principal est relié (l'annexe 7
 * part avec le DIP). « Obligatoire » est reporté sur le lien. Un maillon
 * « à la demande » garde ses liens. Rien n'est écrit si une étape manque.
 * @return array{ok:bool, error?:string, code?:string}
 */
function chaine_ecrire(array $items, array $user = []): array
{
    $modeles = chaine_modeles();
    $chaine = chaine_nettoyer($items, $modeles);
    if (!$chaine) return ['ok' => false, 'error' => 'vide'];
    $etapes = [];
    foreach (db()->query('SELECT name FROM crm_stages ORDER BY position') as $s) $etapes[(string) $s['name']] = true;
    foreach ($chaine as $it) {
        if ($it['dec'] === 'etape' && !isset($etapes[$it['etape'] ?? ''])) return ['ok' => false, 'error' => 'etape', 'code' => $it['code']];
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $liens = $pdo->prepare('SELECT id, stage_label, trig FROM crm_doc_template_stages WHERE template_id = ? ORDER BY position, id');
        $suppr = $pdo->prepare('DELETE FROM crm_doc_template_stages WHERE id = ?');
        $maj = $pdo->prepare('UPDATE crm_doc_template_stages SET required = ? WHERE id = ?');
        $ins = $pdo->prepare('INSERT INTO crm_doc_template_stages (template_id, stage_label, required, trig, position) VALUES (?, ?, ?, ?, ?)');
        $changes = 0;
        foreach ($chaine as $it) {
            $racine = chaine_racine($chaine, $it['code']);
            if (!$racine || $racine['dec'] !== 'etape') continue;   // « à la demande » : liens inchangés
            $cible = (string) $racine['etape'];
            $t = $modeles[$it['code']];
            // étapes du modèle principal (une annexe y part avec lui) : jamais touchées
            $duPrincipal = [];
            if ($t['annexeDe']) { $liens->execute([$t['annexeDe']]); foreach ($liens->fetchAll() as $l) $duPrincipal[(string) $l['stage_label']] = true; }
            $liens->execute([$t['id']]);
            $propres = array_values(array_filter($liens->fetchAll(), fn ($l) => !isset($duPrincipal[(string) $l['stage_label']])));
            $trig = 'manuel'; $garde = null;
            foreach ($propres as $l) {
                if ((string) $l['stage_label'] === $cible && $garde === null) { $garde = $l; continue; }
                $trig = (string) $l['trig'] ?: $trig;
                $suppr->execute([(int) $l['id']]); $changes++;
            }
            if (isset($duPrincipal[$cible])) {
                if ($garde) { $suppr->execute([(int) $garde['id']]); $changes++; }
                continue;
            }
            if ($garde) { $maj->execute([$it['oblig'] ? 1 : 0, (int) $garde['id']]); continue; }
            $pos = (int) $pdo->query('SELECT COALESCE(MAX(position), -1) + 1 FROM crm_doc_template_stages WHERE template_id = ' . $t['id'])->fetchColumn();
            $ins->execute([$t['id'], $cible, $it['oblig'] ? 1 : 0, $trig, $pos]); $changes++;
        }
        // les annexes d'un maillon qui ne sont pas elles-mêmes des maillons (celles du guide,
        // du DIP) suivent l'étape de leur modèle principal
        $codes = array_column($chaine, 'code');
        $annexes = $pdo->prepare("SELECT id, code FROM crm_doc_templates WHERE annexe_de = ?");
        foreach ($chaine as $it) {
            $racine = chaine_racine($chaine, $it['code']);
            if (!$racine || $racine['dec'] !== 'etape' || !empty($modeles[$it['code']]['annexeDe'])) continue;
            $cible = (string) $racine['etape'];
            $annexes->execute([$modeles[$it['code']]['id']]);
            foreach ($annexes->fetchAll() as $a) {
                if (in_array((string) $a['code'], $codes, true)) continue;
                $liens->execute([(int) $a['id']]);
                $ok = false;
                foreach ($liens->fetchAll() as $l) {
                    if ((string) $l['stage_label'] === $cible && !$ok) { $ok = true; continue; }
                    $suppr->execute([(int) $l['id']]); $changes++;
                }
                if (!$ok) { $ins->execute([(int) $a['id'], $cible, $it['oblig'] ? 1 : 0, 'manuel', 0]); $changes++; }
            }
        }
        $garder = array_map(function ($it) { unset($it['etape']); return $it; }, $chaine);
        setting_put('contrats_chaine', json_encode($garder, JSON_UNESCAPED_UNICODE));
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('crm api: chaîne des contrats non enregistrée — ' . $e->getMessage());
        return ['ok' => false, 'error' => 'base'];
    }
    audit_log('contrats_chaine', 'settings', 'contrats_chaine', ['ordre' => array_column($chaine, 'code'), 'liens_changes' => $changes], $user ?: null);
    return ['ok' => true];
}
