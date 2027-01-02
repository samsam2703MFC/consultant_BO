<?php
/**
 * Assistant expansion → 5. Retours (client, 6 nov. 2026 : « une fois que les mails ont été envoyés avec
 * l'assistant, un tableau d'analyse de retour ? une boîte mails avec les retours par emplacement qui génère un
 * emplacement (à valider) — un flow rapide, minimaliste et très efficace » ; « la boîte des agences est triée via
 * l'adresse d'envoi, ou le @xxxx.be d'envoi qui est le même que les mails envoyés aux agences » ; « dans le
 * sous-menu, le point 5 » — maquette validée).
 *
 *  - Une réponse = un e-mail ENTRANT (hors rebonds) venu d'une adresse écrite par l'assistant, ou du même domaine
 *    (jamais un domaine public : alors l'adresse exacte seulement), arrivé APRÈS l'envoi. Elle revient au lieu
 *    qui a écrit à cette agence le plus récemment avant elle ; « ⇄ » la range sous un autre lieu
 *    (`crm_expansion_retours.expansion_id`).
 *  - Trier : « rien pour nous » · « répondu » · « bien » (un bien de l'agence est créé depuis la réponse,
 *    `crm_agence_biens.msg_id` + `expansion_id`). Rien n'est rangé tout seul.
 *  - Biens à valider : proposé / à étudier → Valider (emplacement, le bien passe « Retenu ») · Visiter · Refuser
 *    (motif, e-mail court facultatif à l'agence, dans sa langue).
 *  - Relance : les agences écrites il y a 7 jours ou plus, sans réponse, pas encore relancées — par
 *    /agences/envoi (`relance` : `crm_expansion_agences.relance_le`, la date du premier envoi est gardée).
 */

const EXP_RETOUR_ETATS = ['', 'rien', 'repondu'];
const EXP_RELANCE_JOURS = 7;

function exp_retours_schema(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    if (setting('expansion_retours_v') === '1') return;
    db()->exec("CREATE TABLE IF NOT EXISTS crm_expansion_retours (
        msg_id INT UNSIGNED NOT NULL PRIMARY KEY,
        expansion_id INT UNSIGNED NULL,
        etat VARCHAR(10) NOT NULL DEFAULT '',
        maj_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, par VARCHAR(160) NOT NULL DEFAULT ''
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    foreach (['ALTER TABLE crm_expansion_agences ADD COLUMN relance_le DATETIME NULL',
        'ALTER TABLE crm_agence_biens ADD COLUMN expansion_id INT UNSIGNED NULL',
        'ALTER TABLE crm_agence_biens ADD COLUMN parking VARCHAR(60) NULL',
        'ALTER TABLE crm_agence_biens ADD COLUMN dispo VARCHAR(80) NULL',
        'ALTER TABLE crm_agence_biens ADD COLUMN motif VARCHAR(80) NULL'] as $sql) {
        try { db()->exec($sql); } catch (Throwable $e) { /* déjà là */ }
    }
    setting_put('expansion_retours_v', '1');
}

/** L'adresse e-mail seule d'un champ « Nom <adresse> ». */
function exp_adresse(string $s): string
{
    if (preg_match('/[A-Z0-9._%+\'-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $s, $m)) return strtolower($m[0]);
    return strtolower(trim($s));
}

/**
 * Toutes les réponses d'agences, rangées : [msgId => [agence, expansion, le]]. Une seule lecture des e-mails
 * entrants depuis le premier envoi de l'assistant ; adresses et domaines des agences écrites en mémoire.
 */
function exp_retours_tous(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;
    exp_retours_schema();
    $envois = [];      // agence => [[expansion, envoyé le], …] du plus ancien au plus récent
    $premier = null;
    foreach (db()->query("SELECT x.agence_id, x.expansion_id, MIN(x.envoye_le) le FROM crm_expansion_agences x JOIN crm_expansions e ON e.id = x.expansion_id
        WHERE x.statut = 'envoye' GROUP BY x.agence_id, x.expansion_id ORDER BY le")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $envois[(int) $r['agence_id']][] = [(int) $r['expansion_id'], (string) $r['le']];
        if ($premier === null || $r['le'] < $premier) $premier = (string) $r['le'];
    }
    if (!$envois) return $cache = [];
    $ids = array_keys($envois);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $parAdr = [];
    $parDom = [];
    $st = db()->prepare("SELECT id, email, domaine FROM crm_agences WHERE id IN ($ph)");
    $st->execute($ids);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $e = strtolower(trim((string) ($a['email'] ?? '')));
        if ($e !== '') $parAdr[$e] = (int) $a['id'];
        $d = strtolower(trim((string) ($a['domaine'] ?? '')));
        if ($d !== '' && !in_array($d, AG_DOMAINES_PUBLICS, true)) $parDom[$d] = (int) $a['id'];
    }
    $st = db()->prepare("SELECT agence_id, LOWER(TRIM(email)) e FROM crm_agence_contacts WHERE agence_id IN ($ph) AND email IS NOT NULL AND email <> ''");
    $st->execute($ids);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $parAdr[(string) $c['e']] = (int) $c['agence_id'];
        // le domaine d'une adresse écrite vaut pour l'agence (sauf domaine public)
        $d = substr(strrchr((string) $c['e'], '@') ?: '', 1);
        if ($d !== '' && !in_array($d, AG_DOMAINES_PUBLICS, true)) $parDom[$d] ??= (int) $c['agence_id'];
    }
    $deplaces = [];
    foreach (db()->query('SELECT msg_id, expansion_id FROM crm_expansion_retours WHERE expansion_id IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC) as $r) $deplaces[(int) $r['msg_id']] = (int) $r['expansion_id'];
    $st = db()->prepare("SELECT id, from_addr, created_at FROM crm_messages WHERE direction = 'entrant' AND channel = 'email' AND hidden = 0 AND created_at > ?
        AND (tags IS NULL OR (tags NOT LIKE '%Rebond%' AND tags NOT LIKE '%Retard%')) ORDER BY created_at");
    $st->execute([$premier]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $adr = exp_adresse((string) ($m['from_addr'] ?? ''));
        if ($adr === '') continue;
        $ag = $parAdr[$adr] ?? $parDom[substr(strrchr($adr, '@') ?: '', 1)] ?? null;
        if ($ag === null) continue;
        $exp = null;
        foreach ($envois[$ag] as [$x, $le]) if ($le < $m['created_at']) $exp = $x;   // le plus récent avant la réponse
        if ($exp === null) continue;
        $out[(int) $m['id']] = ['agence' => $ag, 'expansion' => $deplaces[(int) $m['id']] ?? $exp, 'le' => (string) $m['created_at']];
    }
    return $cache = $out;
}

/** Les chiffres d'un lieu (et de tous) : écrites, réponses, délai, biens, à valider, emplacements, sans réponse. */
function exp_retours_stats(): array
{
    exp_retours_schema();
    $tous = exp_retours_tous();
    $s = [];
    $vide = fn () => exp_retours_stats_vides();
    $premiers = [];
    foreach (db()->query("SELECT expansion_id, agence_id, MIN(envoye_le) le, MAX(relance_le) rel FROM crm_expansion_agences WHERE statut = 'envoye' GROUP BY expansion_id, agence_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $x = (int) $r['expansion_id'];
        $s[$x] ??= $vide();
        $s[$x]['ecrites']++;
        if ($s[$x]['envoyeLe'] === '' || $r['le'] < $s[$x]['envoyeLe']) $s[$x]['envoyeLe'] = (string) $r['le'];
        $premiers[$x][(int) $r['agence_id']] = ['le' => (string) $r['le'], 'rel' => $r['rel']];
    }
    $etats = [];
    foreach (db()->query('SELECT msg_id, etat FROM crm_expansion_retours')->fetchAll(PDO::FETCH_ASSOC) as $r) $etats[(int) $r['msg_id']] = (string) $r['etat'];
    $avecBien = [];
    foreach (db()->query('SELECT msg_id FROM crm_agence_biens WHERE msg_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $id) $avecBien[(int) $id] = true;
    $rep = [];   // expansion => agence => première réponse
    foreach ($tous as $mid => $t) {
        $x = $t['expansion'];
        $s[$x] ??= $vide();
        $s[$x]['reponses']++;
        if (($etats[$mid] ?? '') === '' && empty($avecBien[$mid])) $s[$x]['nonTraitees']++;
        if (!isset($rep[$x][$t['agence']]) || $t['le'] < $rep[$x][$t['agence']]) $rep[$x][$t['agence']] = $t['le'];
    }
    $limite = date('Y-m-d H:i:s', time() - EXP_RELANCE_JOURS * 86400);
    // Signes de vie par lieu et agence : accusé de lecture reçu ou brochure ouverte.
    require_once __DIR__ . '/agences_suivi.php';
    $signe = [];
    $parX = [];
    try {
        $parX = ags_par_expansion();
        foreach (db()->query('SELECT DISTINCT expansion_id, agence_id FROM crm_agence_suivi WHERE expansion_id IS NOT NULL AND (lu_le IS NOT NULL OR ouvertures + telechargements > 0)')->fetchAll(PDO::FETCH_ASSOC) as $r)
            $signe[(int) $r['expansion_id']][(int) $r['agence_id']] = true;
    } catch (Throwable $e) { /* sans suivi */ }
    foreach ($s as $x => &$l) {
        foreach (['lues', 'brochure', 'accuseDemande', 'lienEnvoye'] as $k) $l[$k] = (int) ($parX[$x][$k] ?? 0);
        $l['repondu'] = count($rep[$x] ?? []);
        $delais = [];
        foreach ($rep[$x] ?? [] as $ag => $le) if (isset($premiers[$x][$ag])) $delais[] = max(0, strtotime($le) - strtotime($premiers[$x][$ag]['le'])) / 86400;
        $l['delai'] = $delais ? round(array_sum($delais) / count($delais), 1) : null;
        foreach ($premiers[$x] ?? [] as $ag => $p) {
            if (isset($rep[$x][$ag])) continue;
            if ($p['le'] <= $limite) $l['sansReponse']++;
            if ($p['le'] <= $limite && empty($signe[$x][$ag])) $l['sansSigne']++;
            if ($p['rel']) $l['relancees']++;
            elseif ($p['le'] <= $limite) $l['relancables']++;
        }
    }
    unset($l);
    foreach (db()->query('SELECT expansion_id, statut, COUNT(*) n FROM crm_agence_biens WHERE expansion_id IS NOT NULL GROUP BY expansion_id, statut')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $x = (int) $r['expansion_id'];
        $s[$x] ??= $vide();
        $n = (int) $r['n'];
        $s[$x]['biens'] += $n;
        if (in_array($r['statut'], ['propose', 'a_etudier'], true)) $s[$x]['aValider'] += $n;
        elseif ($r['statut'] === 'visite') $s[$x]['visites'] += $n;
        elseif ($r['statut'] === 'retenu') $s[$x]['emplacements'] += $n;
        elseif ($r['statut'] === 'refuse') $s[$x]['refuses'] += $n;
    }
    return $s;
}

/** GET /expansions/retours — le tableau de tous les lieux. */
function exp_retours_lieux(): array
{
    $s = exp_retours_stats();
    $out = [];
    $pub = exp_retours_pubs();
    foreach (db()->query('SELECT id, nom, commune, cp, lang FROM crm_expansions WHERE archive = 0 ORDER BY nom')->fetchAll(PDO::FETCH_ASSOC) as $e) {
        $id = (int) $e['id'];
        $p = $pub[$id] ?? exp_retours_pub_vide();
        if (empty($s[$id]['ecrites']) && empty($s[$id]['reponses']) && empty($s[$id]['biens']) && !$p['pub']) continue;
        $out[] = ['id' => $id, 'nom' => (string) $e['nom'], 'cp' => (string) $e['cp'], 'lang' => (string) $e['lang']] + ($s[$id] ?? exp_retours_stats_vides()) + $p;
    }
    return ['lieux' => $out, 'relanceJours' => EXP_RELANCE_JOURS];
}

function exp_retours_stats_vides(): array
{
    return ['ecrites' => 0, 'envoyeLe' => '', 'repondu' => 0, 'reponses' => 0, 'nonTraitees' => 0, 'delai' => null, 'biens' => 0, 'aValider' => 0, 'visites' => 0,
        'emplacements' => 0, 'refuses' => 0, 'sansReponse' => 0, 'relancables' => 0, 'relancees' => 0,
        // suivi des envois (lib/agences_suivi.php) : agences qui ont lu (accusé), ouvert la brochure, aucun signe ≥ 7 j
        'lues' => 0, 'brochure' => 0, 'accuseDemande' => 0, 'lienEnvoye' => 0, 'sansSigne' => 0];
}

/** La publicité Meta d'un lieu, pour le tableau « Par lieu » : statut, prospects (leads), dépense, candidats nés de la campagne. */
function exp_retours_pub_vide(): array
{
    return ['pub' => false, 'metaStatut' => '', 'metaErreur' => '', 'metaLuLe' => '', 'pubDebut' => '', 'pubJours' => 0, 'budgetJour' => 0.0,
        'leads' => 0, 'depense' => 0.0, 'clics' => 0, 'impressions' => 0, 'candidats' => 0, 'candidatsOuverts' => 0];
}

function exp_retours_pubs(): array
{
    $out = [];
    try {
        $rows = db()->query("SELECT e.id, e.meta, e.pub, e.meta_statut, e.meta_erreur, e.meta_lu_le, e.campaign_id,
            (SELECT COALESCE(SUM(m.prospects),0) FROM crm_meta_resultat m WHERE m.expansion_id = e.id) AS leads,
            (SELECT COALESCE(SUM(m.depense),0) FROM crm_meta_resultat m WHERE m.expansion_id = e.id) AS depense,
            (SELECT COALESCE(SUM(m.clics),0) FROM crm_meta_resultat m WHERE m.expansion_id = e.id) AS clics,
            (SELECT COALESCE(SUM(m.impressions),0) FROM crm_meta_resultat m WHERE m.expansion_id = e.id) AS impressions
            FROM crm_expansions e WHERE e.archive = 0")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { error_log('crm retours: lecture des pubs — ' . $e->getMessage()); return []; }
    $camps = [];
    foreach ($rows as $r) if ($r['campaign_id'] !== null) $camps[(int) $r['campaign_id']] = true;
    $cand = [];
    if ($camps) {
        try {
            $ids = array_keys($camps);
            $st = db()->prepare('SELECT campaign_id, COUNT(*) AS n, SUM(closed = 0 AND auto_archived = 0) AS ouverts FROM crm_candidates WHERE campaign_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') GROUP BY campaign_id');
            $st->execute($ids);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) $cand[(int) $c['campaign_id']] = [(int) $c['n'], (int) $c['ouverts']];
        } catch (Throwable $e) { error_log('crm retours: candidats des campagnes — ' . $e->getMessage()); }
    }
    foreach ($rows as $r) {
        $meta = json_decode((string) ($r['meta'] ?? ''), true) ?: [];
        $pub = json_decode((string) ($r['pub'] ?? ''), true) ?: [];
        $c = $r['campaign_id'] !== null ? ($cand[(int) $r['campaign_id']] ?? [0, 0]) : [0, 0];
        $out[(int) $r['id']] = ['pub' => !empty($meta['campaignId']), 'metaStatut' => (string) ($r['meta_statut'] ?? ''),
            'metaErreur' => (string) ($r['meta_erreur'] ?? ''), 'metaLuLe' => (string) ($r['meta_lu_le'] ?? ''),
            'pubDebut' => (string) ($pub['debut'] ?? ''), 'pubJours' => (int) ($pub['jours'] ?? 0), 'budgetJour' => (float) ($pub['budgetJour'] ?? 0),
            'leads' => (int) $r['leads'], 'depense' => round((float) $r['depense'], 2), 'clics' => (int) $r['clics'], 'impressions' => (int) $r['impressions'],
            'candidats' => $c[0], 'candidatsOuverts' => $c[1]];
    }
    return $out;
}

/** GET /expansions/{id}/retours — la boîte du lieu, ses biens, les agences à relancer. */
function exp_retours(int $id): array
{
    $e = exp_lire($id);
    if (!$e) return ['error' => 'introuvable', 'code' => 404];
    $tous = exp_retours_tous();
    $mine = array_filter($tous, fn ($t) => $t['expansion'] === $id);
    $mails = [];
    if ($mine) {
        $ids = array_keys($mine);
        $st = db()->prepare("SELECT m.id, m.from_addr, m.subject, m.body, m.read_at, m.created_at, r.etat, a.nom agence, a.id agence_id, a.ville, b.id bien_id
            FROM crm_messages m LEFT JOIN crm_expansion_retours r ON r.msg_id = m.id LEFT JOIN crm_agence_biens b ON b.msg_id = m.id
            LEFT JOIN crm_agences a ON a.id = ? WHERE m.id = ?");
        foreach ($ids as $mid) {
            $st->execute([$mine[$mid]['agence'], $mid]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if (!$r) continue;
            $mails[] = ['id' => (int) $r['id'], 'agenceId' => (int) $r['agence_id'], 'agence' => (string) $r['agence'], 'villeAgence' => (string) ($r['ville'] ?? ''),
                'de' => (string) ($r['from_addr'] ?? ''), 'objet' => (string) ($r['subject'] ?? ''), 'texte' => mb_substr((string) ($r['body'] ?? ''), 0, 20000),
                'lu' => $r['read_at'] !== null, 'le' => (string) $r['created_at'], 'etat' => $r['bien_id'] ? 'bien' : (string) ($r['etat'] ?? ''),
                'bienId' => $r['bien_id'] ? (int) $r['bien_id'] : null];
        }
        usort($mails, fn ($a, $b) => strcmp($b['le'], $a['le']));
    }
    $st = db()->prepare("SELECT b.*, a.nom agence, a.ville ville_agence FROM crm_agence_biens b JOIN crm_agences a ON a.id = b.agence_id WHERE b.expansion_id = ?
        ORDER BY FIELD(b.statut, 'propose', 'a_etudier', 'visite', 'retenu', 'refuse'), b.updated_at DESC");
    $st->execute([$id]);
    $biens = array_map(fn ($r) => ag_bien_json($r) + ['agence' => (string) $r['agence'], 'villeAgence' => (string) ($r['ville_agence'] ?? ''),
        'parking' => (string) ($r['parking'] ?? ''), 'dispo' => (string) ($r['dispo'] ?? ''), 'motif' => (string) ($r['motif'] ?? '')], $st->fetchAll(PDO::FETCH_ASSOC));
    // les agences à relancer : écrites il y a 7 jours ou plus, sans réponse, pas encore relancées
    $repondu = [];
    foreach ($tous as $t) if ($t['expansion'] === $id) $repondu[$t['agence']] = true;
    $st = db()->prepare("SELECT x.contact_id, x.agence_id, x.envoye_le, x.relance_le, c.email, c.telephone, a.telephone atel, a.nom agence FROM crm_expansion_agences x
        JOIN crm_agence_contacts c ON c.id = x.contact_id JOIN crm_agences a ON a.id = x.agence_id WHERE x.expansion_id = ? AND x.statut = 'envoye' ORDER BY a.nom");
    $st->execute([$id]);
    $limite = date('Y-m-d H:i:s', time() - EXP_RELANCE_JOURS * 86400);
    $relance = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (isset($repondu[(int) $r['agence_id']])) continue;
        $num = sms_e164((string) (($r['telephone'] ?? '') ?: ($r['atel'] ?? '')));
        $relance[] = ['contactId' => (int) $r['contact_id'], 'agenceId' => (int) $r['agence_id'], 'agence' => (string) $r['agence'], 'email' => (string) $r['email'],
            'envoyeLe' => (string) $r['envoye_le'], 'relanceLe' => (string) ($r['relance_le'] ?? ''), 'mobile' => $num !== '' && sms_mobile($num), 'pret' => $r['envoye_le'] <= $limite && !$r['relance_le']];
    }
    $stats = exp_retours_stats()[$id] ?? null;
    $autres = array_map(fn ($r) => ['id' => (int) $r['id'], 'nom' => (string) $r['nom']],
        db()->query('SELECT id, nom FROM crm_expansions WHERE archive = 0 ORDER BY nom')->fetchAll(PDO::FETCH_ASSOC));
    return ['stats' => $stats, 'mails' => $mails, 'biens' => $biens, 'relance' => $relance, 'lieux' => $autres, 'relanceJours' => EXP_RELANCE_JOURS];
}

/** La réponse appartient-elle bien à ce lieu ? → [agence] ou une erreur. */
function exp_retour_de(int $id, int $msgId): array
{
    $t = exp_retours_tous()[$msgId] ?? null;
    if (!$t || $t['expansion'] !== $id) return ['error' => 'introuvable', 'message' => 'Cette réponse n’est pas rangée sous ce lieu.', 'code' => 404];
    return $t;
}

function exp_retour_poser(int $msgId, array $set): void
{
    $u = crm_current_user()['name'] ?? '';
    $cols = array_keys($set);
    db()->prepare('INSERT INTO crm_expansion_retours (msg_id, ' . implode(',', $cols) . ', par) VALUES (?, ' . implode(',', array_fill(0, count($cols), '?')) . ', ?)
        ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn ($c) => "$c = VALUES($c)", $cols)) . ', maj_le = NOW(), par = VALUES(par)')
        ->execute([$msgId, ...array_values($set), (string) $u]);
}

/** POST /expansions/{id}/retours/classer {msgId, etat?, expansionId?, lu?} */
function exp_retour_classer(int $id, array $b): array
{
    $msg = (int) ($b['msgId'] ?? 0);
    $t = exp_retour_de($id, $msg);
    if (isset($t['error'])) return $t;
    if (array_key_exists('expansionId', $b)) {
        $x = (int) $b['expansionId'];
        if (!exp_lire($x)) return ['error' => 'introuvable', 'message' => 'Lieu introuvable.', 'code' => 404];
        exp_retour_poser($msg, ['expansion_id' => $x]);
    }
    if (array_key_exists('etat', $b)) {
        $etat = (string) $b['etat'];
        if (!in_array($etat, EXP_RETOUR_ETATS, true)) return ['error' => 'etat', 'code' => 422];
        exp_retour_poser($msg, ['etat' => $etat]);
    }
    if (!empty($b['lu']) || array_key_exists('etat', $b)) db()->prepare('UPDATE crm_messages SET read_at = COALESCE(read_at, NOW()) WHERE id = ?')->execute([$msg]);
    return ['ok' => true];
}

/** POST /expansions/{id}/retours/bien {msgId, titre, adresse, cp, ville, surface, loyer, prix, lien, parking, dispo, lat, lng} */
function exp_retour_bien(int $id, array $b): array
{
    $msg = (int) ($b['msgId'] ?? 0);
    $t = exp_retour_de($id, $msg);
    if (isset($t['error'])) return $t;
    $st = db()->prepare('SELECT id FROM crm_agence_biens WHERE msg_id = ?');
    $st->execute([$msg]);
    if ($st->fetchColumn()) return ['error' => 'deja', 'message' => 'Un bien a déjà été créé depuis cette réponse.', 'code' => 409];
    $st = db()->prepare('SELECT from_addr FROM crm_messages WHERE id = ?');
    $st->execute([$msg]);
    $adr = exp_adresse((string) $st->fetchColumn());
    $st = db()->prepare('SELECT id FROM crm_agence_contacts WHERE agence_id = ? AND email = ? LIMIT 1');
    $st->execute([$t['agence'], $adr]);
    $contact = (int) $st->fetchColumn();
    $r = ag_bien_enregistrer($t['agence'], null, ['msgId' => $msg, 'contactId' => $contact ?: null, 'statut' => 'propose'] + array_intersect_key($b,
        array_flip(['titre', 'adresse', 'cp', 'ville', 'surface', 'loyer', 'prix', 'lien', 'lat', 'lng', 'notes'])));
    if (empty($r['ok'])) return $r;
    $bid = (int) $r['bien']['id'];
    db()->prepare('UPDATE crm_agence_biens SET expansion_id = ?, parking = ?, dispo = ? WHERE id = ?')
        ->execute([$id, ag_txt($b['parking'] ?? null, 60), ag_txt($b['dispo'] ?? null, 80), $bid]);
    db()->prepare('UPDATE crm_messages SET read_at = COALESCE(read_at, NOW()) WHERE id = ?')->execute([$msg]);
    exp_retour_poser($msg, ['etat' => '']);
    return ['ok' => true, 'bienId' => $bid];
}

/** Envoie un e-mail court à une agence et le range dans son fil (étiquettes « Agence,<nom>,… »). */
function exp_mail_agence(int $agenceId, string $a, string $objet, string $texte, string $etiq): array
{
    if (!smtp_configured()) return ['error' => 'no_smtp', 'message' => "Connectez l'e-mail (Paramètres → Connexions → E-mail) avant d'envoyer.", 'code' => 400];
    if (!filter_var($a, FILTER_VALIDATE_EMAIL)) return ['error' => 'adresse', 'message' => 'Adresse e-mail illisible.', 'code' => 422];
    $st = db()->prepare('SELECT nom FROM crm_agences WHERE id = ?');
    $st->execute([$agenceId]);
    $nom = (string) $st->fetchColumn();
    $err = null;
    $ok = smtp_send($a, $objet, $texte, $err, [], function_exists('text_to_email_html') ? text_to_email_html($texte) : null);
    $moi = (string) (crm_current_user()['name'] ?? '');
    db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, error, tags, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([null, 'sortant', 'email', $a, setting('smtp_from'), $objet, $texte, $ok ? 'envoye' : 'echec', $ok ? null : ($err ?: 'échec SMTP'),
            mb_substr('Agence,' . str_replace(',', ' ', $nom) . ',' . $etiq, 0, 255), $moi]);
    return $ok ? ['ok' => true] : ['error' => 'smtp', 'message' => 'E-mail non parti : ' . ($err ?: 'échec SMTP'), 'code' => 502];
}

/** POST /expansions/{id}/retours/repondre {msgId, texte} */
function exp_retour_repondre(int $id, array $b): array
{
    $msg = (int) ($b['msgId'] ?? 0);
    $t = exp_retour_de($id, $msg);
    if (isset($t['error'])) return $t;
    $texte = trim((string) ($b['texte'] ?? ''));
    if ($texte === '') return ['error' => 'vide', 'message' => 'Écrivez la réponse.', 'code' => 422];
    $st = db()->prepare('SELECT from_addr, subject FROM crm_messages WHERE id = ?');
    $st->execute([$msg]);
    $m = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    $objet = (string) ($m['subject'] ?? '');
    if (!preg_match('/^\s*(re|aw|antw)\s*:/i', $objet)) $objet = 'RE: ' . $objet;
    $r = exp_mail_agence($t['agence'], exp_adresse((string) ($m['from_addr'] ?? '')), mb_substr($objet, 0, 250), $texte, 'Réponse');
    if (empty($r['ok'])) return $r;
    exp_retour_poser($msg, ['etat' => 'repondu']);
    db()->prepare('UPDATE crm_messages SET read_at = COALESCE(read_at, NOW()) WHERE id = ?')->execute([$msg]);
    return ['ok' => true];
}

/** POST /expansions/{id}/biens/{bid} {statut, motif?, visite?, prevenir?, objet?, texte?} — refuser, visiter, valider. */
function exp_bien_decider(int $id, int $bid, array $b): array
{
    $st = db()->prepare('SELECT * FROM crm_agence_biens WHERE id = ? AND expansion_id = ?');
    $st->execute([$bid, $id]);
    $bien = $st->fetch(PDO::FETCH_ASSOC);
    if (!$bien) return ['error' => 'introuvable', 'code' => 404];
    $statut = (string) ($b['statut'] ?? '');
    if (!in_array($statut, ['propose', 'a_etudier', 'visite', 'retenu', 'refuse'], true)) return ['error' => 'statut', 'code' => 422];
    $envoye = false;
    if ($statut === 'refuse' && !empty($b['prevenir'])) {
        // à l'adresse de la réponse d'origine, sinon au contact du bien
        $a = '';
        if ($bien['msg_id']) { $q = db()->prepare('SELECT from_addr FROM crm_messages WHERE id = ?'); $q->execute([(int) $bien['msg_id']]); $a = exp_adresse((string) $q->fetchColumn()); }
        if ($a === '' && $bien['contact_id']) { $q = db()->prepare('SELECT email FROM crm_agence_contacts WHERE id = ?'); $q->execute([(int) $bien['contact_id']]); $a = strtolower(trim((string) $q->fetchColumn())); }
        $r = exp_mail_agence((int) $bien['agence_id'], $a, mb_substr(trim((string) ($b['objet'] ?? '')) ?: 'Votre proposition', 0, 250), trim((string) ($b['texte'] ?? '')), 'Refus');
        if (empty($r['ok'])) return $r;
        $envoye = true;
    }
    $notes = (string) ($bien['notes'] ?? '');
    if ($statut === 'visite' && trim((string) ($b['visite'] ?? '')) !== '') $notes = trim('Visite prévue le ' . mb_substr(trim((string) $b['visite']), 0, 40) . "\n" . $notes);
    db()->prepare('UPDATE crm_agence_biens SET statut = ?, motif = ?, notes = ?, updated_at = NOW() WHERE id = ?')
        ->execute([$statut, $statut === 'refuse' ? ag_txt($b['motif'] ?? null, 80) : null, $notes, $bid]);
    audit_log('agence_bien_' . $statut, 'agence', (string) ($bien['titre'] ?: $bien['adresse']), ['expansion' => $id, 'motif' => (string) ($b['motif'] ?? ''), 'prevenue' => $envoye]);
    return ['ok' => true, 'prevenue' => $envoye];
}

/** Une relance partie (appelée par /agences/envoi avec `relance`) : la date du premier envoi reste. */
function exp_agence_relance(int $expId, int $contactId): void
{
    exp_retours_schema();
    db()->prepare('UPDATE crm_expansion_agences SET relance_le = NOW() WHERE expansion_id = ? AND contact_id = ?')->execute([$expId, $contactId]);
}

/**
 * GET /expansions/retours/tout — le sous-menu « Retours agences » (client, 6 nov. 2026 : « les retours dans un
 * sous-menu, en tableau » ; maquette validée) : toutes les réponses et tous les biens des lieux, en une lecture.
 */
function exp_retours_tout(): array
{
    $tous = exp_retours_tous();
    $noms = [];
    foreach (db()->query('SELECT id, nom, lang FROM crm_expansions')->fetchAll(PDO::FETCH_ASSOC) as $e) $noms[(int) $e['id']] = ['nom' => (string) $e['nom'], 'lang' => (string) $e['lang']];
    $mails = [];
    if ($tous) {
        $st = db()->prepare("SELECT m.id, m.from_addr, m.subject, m.body, m.read_at, m.created_at, r.etat, a.nom agence, a.id agence_id, a.ville, b.id bien_id
            FROM crm_messages m LEFT JOIN crm_expansion_retours r ON r.msg_id = m.id LEFT JOIN crm_agence_biens b ON b.msg_id = m.id
            LEFT JOIN crm_agences a ON a.id = ? WHERE m.id = ?");
        foreach ($tous as $mid => $t) {
            if (!isset($noms[$t['expansion']])) continue;
            $st->execute([$t['agence'], $mid]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if (!$r) continue;
            $mails[] = ['id' => (int) $r['id'], 'expansionId' => $t['expansion'], 'lieu' => $noms[$t['expansion']]['nom'], 'lang' => $noms[$t['expansion']]['lang'],
                'agenceId' => (int) $r['agence_id'], 'agence' => (string) $r['agence'], 'villeAgence' => (string) ($r['ville'] ?? ''),
                'de' => (string) ($r['from_addr'] ?? ''), 'objet' => (string) ($r['subject'] ?? ''), 'texte' => mb_substr((string) ($r['body'] ?? ''), 0, 20000),
                'lu' => $r['read_at'] !== null, 'le' => (string) $r['created_at'], 'etat' => $r['bien_id'] ? 'bien' : (string) ($r['etat'] ?? ''),
                'bienId' => $r['bien_id'] ? (int) $r['bien_id'] : null];
        }
        usort($mails, fn ($a, $b) => strcmp($b['le'], $a['le']));
    }
    $biens = array_map(fn ($r) => ag_bien_json($r) + ['agence' => (string) $r['agence'], 'villeAgence' => (string) ($r['ville_agence'] ?? ''),
        'parking' => (string) ($r['parking'] ?? ''), 'dispo' => (string) ($r['dispo'] ?? ''), 'motif' => (string) ($r['motif'] ?? ''),
        'expansionId' => (int) $r['expansion_id'], 'lieu' => $noms[(int) $r['expansion_id']]['nom'] ?? ''],
        db()->query("SELECT b.*, a.nom agence, a.ville ville_agence FROM crm_agence_biens b JOIN crm_agences a ON a.id = b.agence_id WHERE b.expansion_id IS NOT NULL
            ORDER BY FIELD(b.statut, 'propose', 'a_etudier', 'visite', 'retenu', 'refuse'), b.updated_at DESC")->fetchAll(PDO::FETCH_ASSOC));
    $lieux = exp_retours_lieux();
    return ['mails' => $mails, 'biens' => $biens, 'lieux' => $lieux['lieux'], 'relanceJours' => EXP_RELANCE_JOURS,
        'tousLieux' => array_map(fn ($id, $x) => ['id' => $id, 'nom' => $x['nom']], array_keys($noms), $noms)];
}

