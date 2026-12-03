<?php
declare(strict_types=1);

/*
 * Le banc : TF Buddy simulé pour la barre du haut (03/12/2026, module 14 du transfert ; panel/src/barre_tfb.php).
 * La recherche globale (`GET /search?q&types`, la forme du panel : query, count, results, groups) sur les clients
 * particuliers et les tickets du banc, et deux offres ; les notifications du magasin (à lire, déjà lues) et « marquer lue ».
 * Données FICTIVES. Il garde ses écritures (banc-barre.json) ; GET /banc/barre-raz le remet à zéro.
 * Les leurres (LEURRE) : un résultat d'un autre magasin, un type inconnu, l'adresse du panel et l'e-mail d'un résultat ;
 * une notification en HTML avec un script — rien de cela ne doit arriver au navigateur tel quel.
 */

function bancBarFichier(): string { return sys_get_temp_dir() . '/banc-barre.json'; }
function bancBarDepart(): array
{
    $n = static fn (int $id, string $titre, string $msg, string $prio, ?string $url, ?string $lib, string $le, array $plus = []) => $plus + ['id' => $id, 'title' => $titre, 'message' => $msg,
        'priority' => $prio, 'type' => 'once', 'status' => 'published', 'visible_from' => $le, 'visible_to' => null, 'created_by' => 1, 'created_at' => $le, 'updated_at' => $le,
        'is_global' => 0, 'source_type' => null, 'source_id' => null, 'action_url' => $url, 'action_label' => $lib];
    return [
        'alire' => [
            $n(71, 'Redevance de novembre émise', '<p>La facture de redevance de <b>novembre</b> est disponible. Échéance le 15 décembre.</p>', 'warning', 'royalty_invoice_details', 'Voir la facture', '2026-12-01 08:00:00', ['source_id' => 41]),
            $n(72, 'Nouveaux prix chez Moulins Exemple', 'Les prix de 4 matières changent au 1er janvier.<script>alert("LEURRE")</script>', 'info', null, null, '2026-12-02 09:30:00', ['source_type' => 'price_change_batch', 'source_id' => 12]),
            $n(73, 'Fermeture du dépôt central le 25 décembre', 'Aucune livraison de matières le 25/12 : commandez la veille avant 11 h.', 'urgent', null, null, '2026-12-03 07:15:00'),
            $n(74, 'Votre demande a reçu une réponse', 'Le consultant a répondu à « Vitrine réfrigérée en panne ».', 'success', '/cases/requests', 'Lire la réponse', '2026-12-03 10:05:00'),
        ],
        'lues' => array_map(static fn ($i) => $n(60 - $i, ['Inventaire de fin de mois', 'Nouvelle campagne réseau : Noël', 'Mise à jour de la caisse', 'Réclamation examinée'][$i % 4],
            ['Pensez à compter le stock le dernier jour du mois.', 'La campagne de Noël est disponible dans Mon marketing.', 'La caisse redémarre cette nuit à 3 h.', 'Votre réclamation fournisseur a été examinée.'][$i % 4],
            ['info', 'info', 'warning', 'success'][$i % 4], [null, null, 'settings', 'complaint_reviewed'][$i % 4], null, date('Y-m-d H:i:s', strtotime('2026-11-30 09:00 -' . (2 * $i) . ' day')),
            ['last_read_at' => date('Y-m-d H:i:s', strtotime('2026-11-30 10:00 -' . (2 * $i) . ' day')), 'read_count' => 1 + $i % 3]), range(0, 24)),
    ];
}
function bancBarEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancBarFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancBarFichier()) ? json_decode((string) file_get_contents(bancBarFichier()), true) : null;
    return is_array($x) && isset($x['alire']) ? $x : bancBarEtat(bancBarDepart());
}

/** La recherche : les particuliers du magasin, les tickets du banc, deux offres ; et les leurres. */
function bancBarRecherche(string $q, array $types): array
{
    $q0 = mb_strtolower(trim($q));
    $R = [];
    if (in_array('client', $types, true)) {
        foreach (bancDonnees()['b2c'] as $c) {
            if ((int) $c['id_main_shop'] !== 3) { continue; }
            $nom = trim(($c['name'] === '...' ? '' : $c['name']) . ' ' . $c['surname']);
            $par = str_contains(mb_strtolower($nom), $q0) ? 'nom' : (str_contains(str_replace(' ', '', $c['phone']), str_replace(' ', '', $q0)) ? 'téléphone' : (str_contains(mb_strtolower((string) $c['email']), $q0) ? 'e-mail' : null));
            if ($par === null) { continue; }
            $R[] = ['type' => 'client', 'id' => $c['id'], 'title' => $nom, 'subtitle' => $c['phone'] . ' · ' . $c['city'], 'matched_by' => $par, 'score' => 90, 'url' => '/Clients/' . $c['id'] . '?LEURRE',
                'email' => 'LEURRE@exemple.be'];
            if (count($R) >= 8) { break; }
        }
        // Un client d'un autre magasin : à écarter.
        if (str_contains('lambert', $q0) || str_contains($q0, 'lam')) { $R[] = ['type' => 'client', 'id' => 99001, 'id_shop' => 5, 'title' => 'LEURRE autre magasin', 'subtitle' => 'LEURRE', 'matched_by' => 'nom']; }
    }
    if (in_array('offer', $types, true)) {
        foreach ([[5101, 'Buffet du personnel · Fiduciaire Delvaux', 'Fiduciaire Delvaux · 18 déc.'], [5102, 'Lunch de Noël · Lunchroom Hainaut', 'Lunchroom Hainaut Assurances · 20 déc.']] as $o) {
            if (str_contains(mb_strtolower($o[1] . ' ' . $o[2]), $q0) || ctype_digit($q0) && str_contains((string) $o[0], $q0)) { $R[] = ['type' => 'offer', 'id' => $o[0], 'title' => 'Offre ' . $o[0] . ' — ' . $o[1], 'subtitle' => $o[2], 'matched_by' => 'nom', 'score' => 70]; }
        }
    }
    if (in_array('transaction', $types, true) && preg_match('/^\d{3,}$/', $q0)) {
        $E = ['tickets' => [], 'corrections' => []];
        foreach (bancCaiTickets() as $jour => $T) {
            foreach ($T as $t) {
                $tr = bancCaiTransaction($t, $jour, $E);
                if (!str_contains($tr['ticket_key'], $q0) && (string) $tr['id'] !== $q0) { continue; }
                $R[] = ['type' => 'transaction', 'id' => $tr['id'], 'title' => 'Ticket ' . $tr['ticket_key'], 'subtitle' => substr($tr['insert_time'], 8, 2) . '/' . substr($tr['insert_time'], 5, 2) . ' ' . substr($tr['insert_time'], 11, 5)
                    . ' · ' . number_format((float) $tr['total_gross_amount_after_discount'], 2, ',', ' ') . ' €', 'matched_by' => 'numéro du ticket', 'score' => 100];
                if (count(array_filter($R, static fn ($x) => $x['type'] === 'transaction')) >= 6) { break 2; }
            }
        }
    }
    $R[] = ['type' => 'invoice', 'id' => 7, 'title' => 'LEURRE type inconnu'];
    $G = [];
    foreach ($R as $x) { $G[$x['type']]['results'][] = $x; }
    return ['query' => $q, 'count' => count($R), 'results' => $R, 'groups' => $G];
}

function bancBarre(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    $vise = $chem === '/search' || preg_match('#^/(shops/3/notifications(/read)?|notifications/\d+/read)$#', $chem) === 1;
    if (!$vise) { return null; }
    if (!$magasin) { return [401, ['status' => 401, 'error' => 'INVALID_TOKEN']]; }
    if ($chem === '/search') {
        $q = trim((string) ($Q['q'] ?? ''));
        if ($q === '') { return [400, ['error' => 'MISSING_QUERY']]; }
        return [200, ['success' => true, 'data' => bancBarRecherche($q, explode(',', (string) ($Q['types'] ?? 'client,offer,transaction')))]];
    }
    $E = bancBarEtat();
    if ($chem === '/shops/3/notifications') { return [200, ['success' => true, 'data' => $E['alire']]]; }
    if ($chem === '/shops/3/notifications/read') {
        $L = $E['lues'];
        usort($L, static fn ($a, $c) => strcmp((string) $c['last_read_at'], (string) $a['last_read_at']));
        return [200, ['success' => true, 'data' => array_slice($L, max(0, (int) ($Q['offset'] ?? 0)), max(1, (int) ($Q['limit'] ?? 50)))]];
    }
    if (preg_match('#^/notifications/(\d+)/read$#', $chem, $x) && $m === 'POST') {
        $id = (int) $x[1];
        $b = is_array($b) ? $b : [];
        foreach ($E['alire'] as $i => $n) {
            if ($n['id'] !== $id) { continue; }
            array_splice($E['alire'], $i, 1);
            $E['lues'][] = $n + ['last_read_at' => date('Y-m-d H:i:s'), 'read_count' => 1];
            $E['dernier'] = ['id' => $id, 'corps' => $b];
            bancBarEtat($E);
            return [204, null];
        }
        return [404, ['error' => 'NOTIFICATION_NOT_FOUND']];
    }
    return null;
}
