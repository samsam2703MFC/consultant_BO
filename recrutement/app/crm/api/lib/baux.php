<?php
declare(strict_types=1);

/*
 * Développement → Réseau → Échéances des baux (client, 7 nov. 2026 : maquette 15 validée, « coder 15 »).
 *
 * Un bail commercial par emplacement (`crm_baux`) : date de prise d'effet, durée (9 ans d'office), loyer
 * mensuel, préavis du preneur (6 mois), indexation annuelle. Les dates de la loi du 30 avril 1951 sont
 * CALCULÉES, jamais saisies (`baux_echeances`) :
 *  · fin de chaque triennat (effet + 3 ans, + 6 ans) : le preneur peut donner congé, au plus tard
 *    « préavis » mois avant ;
 *  · demande de renouvellement : entre le 18e et le 15e mois avant la fin ;
 *  · fin du bail ;
 *  · indexation : chaque date anniversaire de la prise d'effet.
 * Alertes (`baux_passe`, une fois par jour dès 8 h — cron et premier chargement du CRM) : 6 mois et 1 mois
 * avant chaque échéance (l'indexation : 1 mois), e-mail à l'équipe (« Prévenir à chaque nouveau lead ») et à
 * l'exploitant du magasin (e-mail de contact du bloc Réseau) si la case est cochée ; chaque alerte part une
 * fois (`crm_bail_alertes`).
 */

function baux_schema(): void
{
    static $ok = false;
    if ($ok) return;
    $ok = true;
    db()->exec("CREATE TABLE IF NOT EXISTS crm_baux (
        opp_id INT NOT NULL PRIMARY KEY, debut DATE NOT NULL, duree_ans TINYINT NOT NULL DEFAULT 9,
        loyer DECIMAL(12,2) NULL, preavis_mois TINYINT NOT NULL DEFAULT 6, indexation TINYINT NOT NULL DEFAULT 1,
        prevenir TINYINT NOT NULL DEFAULT 1, note VARCHAR(255) NULL, par VARCHAR(160) NULL,
        le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS crm_bail_alertes (
        opp_id INT NOT NULL, cle VARCHAR(40) NOT NULL, palier VARCHAR(4) NOT NULL, echeance DATE NOT NULL,
        envoye_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, dests VARCHAR(400) NULL,
        PRIMARY KEY (opp_id, cle, palier)) DEFAULT CHARSET=utf8mb4");
}

function baux_jour(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone('Europe/Brussels'));
}

/** « 2027-03-15 » → « 15/03/2027 ». */
function baux_fr(string $iso): string
{
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) ? "$m[3]/$m[2]/$m[1]" : $iso;
}

/** Ajoute des mois sans déborder (31/01 + 1 mois = 28 ou 29/02). */
function baux_mois(DateTimeImmutable $d, int $mois): DateTimeImmutable
{
    $j = (int) $d->format('j');
    $base = $d->modify('first day of this month')->modify(($mois >= 0 ? '+' : '') . $mois . ' months');
    return $base->setDate((int) $base->format('Y'), (int) $base->format('n'), min($j, (int) $base->format('t')));
}

/**
 * Les échéances d'un bail, dans l'ordre : [{cle, type, date (ISO, ce qui se fait au plus tard ce jour-là),
 * echeance (ISO, la date de la loi), debut? (fenêtre), libelle, faire}].
 */
function baux_echeances(string $debut, int $duree, int $preavis, bool $indexation): array
{
    $d0 = DateTimeImmutable::createFromFormat('!Y-m-d', $debut, new DateTimeZone('Europe/Brussels'));
    if (!$d0) return [];
    $duree = max(1, min(30, $duree));
    $preavis = max(1, min(24, $preavis));
    $out = [];
    $finBail = baux_mois($d0, 12 * $duree);                 // lendemain de la fin
    for ($k = 3; $k < $duree; $k += 3) {
        $finT = baux_mois($d0, 12 * $k);                    // lendemain de la fin du triennat
        $limite = baux_mois($finT, -$preavis);
        $out[] = ['cle' => 'triennat' . $k, 'type' => 'triennat', 'date' => $limite->format('Y-m-d'),
            'echeance' => $finT->modify('-1 day')->format('Y-m-d'),
            'libelle' => 'Fin du ' . ($k / 3 === 1 ? '1er' : ($k / 3) . 'e') . ' triennat (' . baux_fr($finT->modify('-1 day')->format('Y-m-d')) . ')',
            'faire' => 'préavis avant le ' . baux_fr($limite->format('Y-m-d'))];
    }
    if ($indexation) {
        for ($a = 1; $a < $duree; $a++) {
            $d = baux_mois($d0, 12 * $a);
            $out[] = ['cle' => 'index' . $d->format('Y'), 'type' => 'indexation', 'date' => $d->format('Y-m-d'), 'echeance' => $d->format('Y-m-d'),
                'libelle' => 'Indexation du loyer (' . baux_fr($d->format('Y-m-d')) . ')', 'faire' => 'indexation le ' . $d->format('d/m')];
        }
    }
    $renDebut = baux_mois($finBail, -18);
    $renFin = baux_mois($finBail, -15)->modify('-1 day');
    $out[] = ['cle' => 'renouvellement', 'type' => 'renouvellement', 'date' => $renFin->format('Y-m-d'), 'debut' => $renDebut->format('Y-m-d'),
        'echeance' => $finBail->modify('-1 day')->format('Y-m-d'),
        'libelle' => 'Demande de renouvellement (entre le 18e et le 15e mois avant la fin)',
        'faire' => 'renouveler : ' . $renDebut->format('d/m') . ' – ' . baux_fr($renFin->format('Y-m-d'))];
    $out[] = ['cle' => 'fin', 'type' => 'fin', 'date' => $finBail->modify('-1 day')->format('Y-m-d'), 'echeance' => $finBail->modify('-1 day')->format('Y-m-d'),
        'libelle' => 'Fin du bail (' . baux_fr($finBail->modify('-1 day')->format('Y-m-d')) . ')', 'faire' => 'fin du bail'];
    usort($out, fn ($a, $b) => $a['date'] <=> $b['date']);
    return $out;
}

/** Une ligne de `crm_baux` lue pour l'écran : ses échéances, la prochaine, sa couleur, l'avancement. */
function baux_out(array $r, ?DateTimeImmutable $auj = null): array
{
    $auj ??= baux_jour();
    $a = $auj->format('Y-m-d');
    $duree = (int) $r['duree_ans'];
    $ech = baux_echeances((string) $r['debut'], $duree, (int) $r['preavis_mois'], (bool) $r['indexation']);
    $jours = fn (array $e): int => (int) $auj->diff(new DateTimeImmutable($e['date'], new DateTimeZone('Europe/Brussels')))->format('%a');
    $prochaine = null; $demarche = null;
    foreach ($ech as $e) {
        if ($e['date'] < $a) continue;
        $prochaine ??= $e + ['jours' => $jours($e)];
        // la prochaine qui demande une démarche (congé, renouvellement, fin) : elle donne la couleur
        if ($e['type'] !== 'indexation') { $demarche = $e + ['jours' => $jours($e)]; break; }
    }
    $niveau = !$demarche ? 'neutre' : ($demarche['jours'] <= 31 ? 'rouge' : ($demarche['jours'] <= 183 ? 'ambre' : 'neutre'));
    $d0 = new DateTimeImmutable((string) $r['debut']);
    $fin = baux_mois($d0, 12 * max(1, $duree));
    $total = max(1, (int) $d0->diff($fin)->format('%a'));
    $ecoule = $auj < $d0 ? 0.0 : min(1.0, ((int) $d0->diff($auj)->format('%a')) / $total);
    return ['oppId' => (int) $r['opp_id'], 'debut' => (string) $r['debut'], 'dureeAns' => $duree, 'loyer' => $r['loyer'] !== null ? (float) $r['loyer'] : null,
        'preavisMois' => (int) $r['preavis_mois'], 'indexation' => (bool) $r['indexation'], 'prevenir' => (bool) $r['prevenir'],
        'note' => (string) ($r['note'] ?? ''), 'par' => (string) ($r['par'] ?? ''), 'le' => (string) $r['le'],
        'fin' => $fin->modify('-1 day')->format('Y-m-d'), 'commence' => $auj >= $d0, 'ecoule' => round($ecoule, 4),
        'echeances' => $ech, 'prochaine' => $prochaine, 'demarche' => $demarche, 'niveau' => $niveau];
}

function baux_lire(): array
{
    baux_schema();
    $out = [];
    $q = db()->query('SELECT b.*, o.city, o.spot FROM crm_baux b LEFT JOIN crm_cd_opportunities o ON o.id = b.opp_id ORDER BY b.opp_id');
    foreach ($q as $r) $out[] = baux_out($r) + ['lieu' => trim((string) ($r['city'] ?? '')) !== '' ? trim((string) $r['city']) . (trim((string) ($r['spot'] ?? '')) !== '' ? ' — ' . trim((string) $r['spot']) : '') : 'Emplacement ' . $r['opp_id']];
    $alertes = [];
    foreach (db()->query('SELECT opp_id, cle, palier, echeance, envoye_le FROM crm_bail_alertes ORDER BY envoye_le DESC LIMIT 500') as $r) {
        $alertes[(int) $r['opp_id']][] = ['cle' => (string) $r['cle'], 'palier' => (string) $r['palier'], 'echeance' => (string) $r['echeance'], 'le' => (string) $r['envoye_le']];
    }
    foreach ($out as &$b) $b['alertes'] = $alertes[$b['oppId']] ?? [];
    unset($b);
    $bilan = json_decode((string) (setting('baux_passe_bilan') ?? ''), true);
    return ['ok' => true, 'baux' => $out, 'passe' => is_array($bilan) ? $bilan : null];
}

/** PUT /baux/{opp} — `debut` vide = bail retiré. */
function baux_ecrire(int $opp, array $b): array
{
    baux_schema();
    $debut = trim((string) ($b['debut'] ?? ''));
    if ($debut === '') {
        db()->prepare('DELETE FROM crm_baux WHERE opp_id = ?')->execute([$opp]);
        db()->prepare('DELETE FROM crm_bail_alertes WHERE opp_id = ?')->execute([$opp]);
        audit_log('bail', 'emplacement', (string) $opp, 'bail retiré');
        return baux_lire();
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $debut);
    if (!$d || $d->format('Y-m-d') !== $debut || (int) $d->format('Y') < 1990 || (int) $d->format('Y') > 2100) {
        return ['error' => 'debut', 'message' => 'Date de prise d’effet du bail illisible.', 'code' => 422];
    }
    $duree = (int) ($b['dureeAns'] ?? 9);
    if ($duree < 1 || $duree > 30) return ['error' => 'duree', 'message' => 'Durée du bail : entre 1 et 30 ans.', 'code' => 422];
    $preavis = (int) ($b['preavisMois'] ?? 6);
    if ($preavis < 1 || $preavis > 24) return ['error' => 'preavis', 'message' => 'Préavis : entre 1 et 24 mois.', 'code' => 422];
    $loyer = isset($b['loyer']) && $b['loyer'] !== '' && $b['loyer'] !== null ? max(0, round((float) $b['loyer'], 2)) : null;
    $avant = db()->prepare('SELECT debut, duree_ans, preavis_mois FROM crm_baux WHERE opp_id = ?');
    $avant->execute([$opp]);
    $av = $avant->fetch();
    db()->prepare('INSERT INTO crm_baux (opp_id, debut, duree_ans, loyer, preavis_mois, indexation, prevenir, note, par, le) VALUES (?,?,?,?,?,?,?,?,?,NOW())
        ON DUPLICATE KEY UPDATE debut = VALUES(debut), duree_ans = VALUES(duree_ans), loyer = VALUES(loyer), preavis_mois = VALUES(preavis_mois),
        indexation = VALUES(indexation), prevenir = VALUES(prevenir), note = VALUES(note), par = VALUES(par), le = NOW()')
        ->execute([$opp, $debut, $duree, $loyer, $preavis, !array_key_exists('indexation', $b) || !empty($b['indexation']) ? 1 : 0,
            !array_key_exists('prevenir', $b) || !empty($b['prevenir']) ? 1 : 0, mb_substr(trim((string) ($b['note'] ?? '')), 0, 255) ?: null,
            (string) (crm_current_user()['name'] ?? '')]);
    // Les dates ont changé : les alertes déjà envoyées pour d'autres dates ne comptent plus.
    if ($av && ((string) $av['debut'] !== $debut || (int) $av['duree_ans'] !== $duree || (int) $av['preavis_mois'] !== $preavis)) {
        db()->prepare('DELETE FROM crm_bail_alertes WHERE opp_id = ?')->execute([$opp]);
    }
    audit_log('bail', 'emplacement', (string) $opp, ['debut' => $debut, 'duree' => $duree, 'loyer' => $loyer, 'preavis' => $preavis]);
    return baux_lire();
}

/** Nom affiché d'un emplacement (« Corbais — Rue … »). */
function baux_lieu(int $opp): string
{
    $q = db()->prepare('SELECT city, spot FROM crm_cd_opportunities WHERE id = ?');
    $q->execute([$opp]);
    $o = $q->fetch();
    if (!$o) return 'Emplacement ' . $opp;
    return trim((string) $o['city']) . (trim((string) ($o['spot'] ?? '')) !== '' ? ' — ' . trim((string) $o['spot']) : '');
}

/**
 * Une fois par jour, à partir de 8 h (Bruxelles) : les alertes à 6 mois et à 1 mois de chaque échéance
 * (l'indexation : 1 mois seulement). Une échéance déjà passée n'est jamais annoncée. Quand le palier d'un
 * mois est atteint, celui de six mois est noté aussi : il ne partira plus.
 */
function baux_passe(bool $force = false): array
{
    baux_schema();
    $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels'));
    $auj = $now->format('Y-m-d');
    if (!$force && ((int) $now->format('G') < 8 || setting('baux_passe_le') === $auj)) return ['passe' => false];
    setting_put('baux_passe_le', $auj);
    $pdo = db();
    $jour = baux_jour();
    $ins = $pdo->prepare('INSERT IGNORE INTO crm_bail_alertes (opp_id, cle, palier, echeance, dests) VALUES (?,?,?,?,?)');
    $equipe = array_values(array_filter(array_map('trim', explode(',', (string) (setting('lead_mail_to') ?: 'franchise@atelierby.be'))), fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL)));
    $contacts = [];
    try { require_once __DIR__ . '/reseau.php'; $contacts = reseau_contacts(); } catch (Throwable $e) {}
    $url = rtrim((string) setting('crm_public_url'), '/');
    $bilan = ['alertes' => 0, 'mails' => 0, 'nbBaux' => 0];
    foreach ($pdo->query('SELECT * FROM crm_baux')->fetchAll() as $r) {
        $bilan['nbBaux']++;
        $opp = (int) $r['opp_id'];
        $b = baux_out($r, $jour);
        $exploitant = !empty($r['prevenir']) ? ($contacts[$opp]['email'] ?? '') : '';
        $nouvelles = [];
        foreach ($b['echeances'] as $e) {
            if ($e['date'] < $auj) continue;
            $dt = new DateTimeImmutable($e['date'], new DateTimeZone('Europe/Brussels'));
            $palier = '';
            if ($jour >= baux_mois($dt, -1)) $palier = '1m';
            elseif ($e['type'] !== 'indexation' && $jour >= baux_mois($dt, -6)) $palier = '6m';
            if ($palier === '') continue;
            $dests = implode(',', array_merge($equipe, $exploitant !== '' ? [$exploitant] : []));
            if ($palier === '1m' && $e['type'] !== 'indexation') $ins->execute([$opp, $e['cle'], '6m', $e['date'], null]);
            $ins->execute([$opp, $e['cle'], $palier, $e['date'], mb_substr($dests, 0, 400)]);
            if ($ins->rowCount() > 0) $nouvelles[] = $e + ['palier' => $palier];
        }
        if (!$nouvelles) continue;
        $lieu = baux_lieu($opp);
        $lignes = array_map(fn ($e) => '• ' . $e['libelle'] . ' — ' . $e['faire']
            . ($e['type'] === 'renouvellement' && !empty($e['debut']) ? ' (la demande se fait entre le ' . baux_fr($e['debut']) . ' et le ' . baux_fr($e['date']) . ', par lettre recommandée ou exploit d’huissier)' : '')
            . ($e['type'] === 'triennat' ? ' (lettre recommandée ou exploit d’huissier)' : ''), $nouvelles);
        $premiere = $nouvelles[0];
        $sujet = 'Bail — ' . $lieu . ' : ' . $premiere['faire'];
        $corps = "Bail commercial de « $lieu » (prise d’effet le " . baux_fr($b['debut']) . ', ' . $b['dureeAns'] . " ans) :\n\n" . implode("\n", $lignes);
        $partis = 0;
        foreach ($equipe as $dest) {
            $err = null;
            if (smtp_send($dest, '[CRM] ' . $sujet, $corps . ($url !== '' ? "\n\nRéseau → Échéances des baux : $url/#/reseau/baux" : ''), $err)) $partis++;
            elseif ($err) error_log("baux_passe: $dest — $err");
        }
        if ($exploitant !== '' && !in_array($exploitant, $equipe, true)) {
            $err = null;
            $texte = "Bonjour,\n\nPetit rappel au sujet du bail commercial de votre boutique L’Atelier By ($lieu) :\n\n" . implode("\n", $lignes)
                . "\n\nN’hésitez pas à nous contacter si vous souhaitez en parler.\n\nL’Atelier By";
            if (smtp_send($exploitant, 'L’Atelier By — votre bail : ' . $premiere['faire'], $texte, $err)) $partis++;
            elseif ($err) error_log("baux_passe: exploitant — $err");
        }
        // Rien n'est parti (e-mail non connecté, serveur muet) : les alertes repartiront au prochain passage.
        if ($partis === 0) {
            $del = $pdo->prepare('DELETE FROM crm_bail_alertes WHERE opp_id = ? AND cle = ? AND palier = ?');
            foreach ($nouvelles as $e) $del->execute([$opp, $e['cle'], $e['palier']]);
            $bilan['echecs'] = ($bilan['echecs'] ?? 0) + count($nouvelles);
            continue;
        }
        $bilan['alertes'] += count($nouvelles);
        $bilan['mails'] += $partis;
    }
    setting_put('baux_passe_bilan', json_encode(['le' => $now->format('Y-m-d H:i:s')] + $bilan));
    return ['passe' => true] + $bilan;
}

function baux_route(string $method, string $path): ?array
{
    if ($method === 'GET' && $path === '/baux') return baux_lire();
    if ($method === 'POST' && $path === '/baux/passe') { require_crm_admin(); return ['ok' => true] + baux_passe(true) + baux_lire(); }
    if ($method === 'PUT' && preg_match('#^/baux/(\d+)$#', $path, $m)) return baux_ecrire((int) $m[1], body());
    return null;
}
