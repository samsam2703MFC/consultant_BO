<?php
declare(strict_types=1);
/* Le banc du Directeur financier (09/12/2026) : l'histoire des rappels au magasin 3, jouée jour après jour par le vrai code
 * (rpPlanifier, l'envoi par rpEcrire comme le bouton « Envoyer »), sur une base de TEST et la boîte locale du banc
 * (../clients-panel/banc/boite_banc.php), devant les factures simulées (factures_sim.php). Données FICTIVES ; les e-mails vont
 * au SMTP local, les SMS au journal du banc. Il remet les factures du banc à leur départ et VIDE les rappels du magasin 3.
 * Appelé par le banc démarré avec la boîte : GET /api/cockpit/banc/rappels-semer.
 * L'histoire : allumé il y a 45 jours en « Prépare, vous validez » ;
 *   - 800 (Lunchroom Hainaut Assurances) : sa facture différée du 6015, poussée à 72 jours (échue depuis 42) ; rappel doux,
 *     rappel, puis trois rappels fermes envoyés (e-mail + SMS) : à appeler, et le rappel ferme d'aujourd'hui à valider ;
 *   - 804 : sa facture 6004 restée impayée 7 jours après l'échéance, rappel doux envoyé, payée trois jours après :
 *     « payé après rappel » ;
 *   - 805 (échue depuis 12 jours) : le rappel doux à valider ; 801 (4 jours) : le rappel doux prévu ; 808 (1 jour) : rien. */

function bancRappelsSemer(): array
{
    $log = [];
    $j = static fn (int $jours, string $h = '10:00'): int => (int) strtotime(date('Y-m-d', strtotime(($jours >= 0 ? '+' : '') . $jours . ' days')) . ' ' . $h);
    // Les factures : au départ, puis 6015 (800) poussée à 72 jours et 6004 (804) impayée jusqu'à 17 jours.
    $E = bancFacDepart();
    $t = bancFacTicket(930015, -72, '12:00', [[6, 2], [4, 8]]);
    $E['factures'][6015] = array_merge(bancFacNouvelle(6015, 800, substr((string) $t['insert_timestamp'], 0, 10), [$t], true, 30, 0.0, 15), ['was_sent_peppol' => 1, 'peppol_status' => 'DELIVERED']);
    $paye804 = $E['factures'][6004];
    $E['factures'][6004]['was_paid'] = 0; $E['factures'][6004]['date_of_payment'] = null;
    bancFacEtat($E);
    @unlink(sys_get_temp_dir() . '/banc-factures-ecrit.json');
    @unlink(sys_get_temp_dir() . '/banc-rappels-sms.json');

    rpTables();
    foreach (['panel_rappel_suivi', 'panel_rappel_pause', 'panel_rappel_agent'] as $tb) { Db::exec('DELETE FROM ' . $tb . ' WHERE shop_id = ?', ['3']); }
    $c = bmCompte('3');
    if ($c === null) { return ['erreur' => 'la boîte du banc n’est pas reliée (BANC_USER, BANC_PASS)']; }
    rpEcrire('3', $c, ['mode' => 1], $j(-45, '08:00'));
    $d = RP_DELAIS_DEFAUT; $m = rpMagasin(3);
    $envoyer = static function (int $client, int $T) use ($c): string {
        $ids = array_map(static fn ($r) => (int) $r['id'], Db::rows('SELECT id FROM panel_rappel_suivi WHERE shop_id = ? AND client_id = ? AND etape <> ? AND etat IN (?, ?, ?) AND (prevu_le IS NULL OR prevu_le <= ?) ORDER BY id',
            ['3', $client, 'appeler', 'a_valider', 'prevu', 'echec', oaSql($T)]));
        if (!$ids) { return ''; }
        $r = rpEcrire('3', $c, ['action' => 'envoyer', 'ids' => $ids], $T);
        return isset($r['error']) ? 'ERREUR ' . $r['error'] : count($ids) . ' parti(s)';
    };
    for ($k = -44; $k <= -1; $k++) {
        $T = $j($k);
        if ($k === -17) { $E = bancFacEtat(); $E['factures'][6004] = array_merge($paye804, ['date_of_payment' => date('Y-m-d', $T)]); bancFacEtat($E); }
        $ent = rpEntreprises(3);
        if ($ent === null) { return ['erreur' => 'les impayés du banc ne se lisent pas', 'log' => $log]; }
        Db::exec('UPDATE panel_rappel_agent SET lu_le = ?, maj_le = ? WHERE shop_id = ?', [oaSql($T), oaSql($T), '3']);
        $p = rpPlanifier('3', $c, rpReglage('3'), $ent, $d, $m, $T);
        // Le magasin valide ce que le Directeur financier a préparé pour 800 et 804, dans la demi-heure.
        foreach ([800, 804] as $cl) { if (($x = $envoyer($cl, $T + 1800)) !== '') { $log[] = date('d/m', $T) . ' ' . $cl . ' : ' . $x; } }
        if (array_filter($p)) { $log[] = date('d/m', $T) . ' plan : ' . json_encode($p, JSON_UNESCAPED_UNICODE); }
    }
    // Ce matin : le plan du jour (le rappel ferme de 800, le rappel doux de 805), rien n'est envoyé.
    $T = $j(0, '08:30');
    Db::exec('UPDATE panel_rappel_agent SET lu_le = ?, maj_le = ? WHERE shop_id = ?', [oaSql($T), oaSql($T), '3']);
    $log[] = 'aujourd’hui : ' . json_encode(rpPlanifier('3', $c, rpReglage('3'), (array) rpEntreprises(3), $d, $m, $T), JSON_UNESCAPED_UNICODE);
    Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['boiteHorloge', json_encode(['le' => date('c'), 'rapport' => []], JSON_UNESCAPED_UNICODE)]);
    return ['ok' => true, 'log' => $log];
}
