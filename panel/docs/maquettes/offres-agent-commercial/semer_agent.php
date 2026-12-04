<?php
declare(strict_types=1);
/* Le banc du Spécialiste vente (04/12/2026) : les offres de la maquette (semer.php) et l'histoire du poste au magasin 3, jouée
 * jour après jour par le vrai code (oaPlanifier, l'envoi par oaEcrire comme le bouton « Envoyer », la lecture de la
 * réception), sur une base de TEST et une boîte locale (banc_agent_commun.php). Données FICTIVES ; les e-mails vont au SMTP
 * local, les SMS au journal du banc. Il VIDE le suivi du magasin 3 et dépose un e-mail dans la boîte locale.
 *   php panel/docs/maquettes/offres-agent-commercial/semer_agent.php
 * L'histoire : allumé le 18/11 en « Prépare, vous validez » ; 411 (18/11) envoyée, relancée deux fois : à appeler ; 409
 * envoyée le 20/11, convertie depuis ; 412 (01/12) envoyée, relancée par SMS ce matin ; 416 (03/12) envoyée, le client a
 * répondu ce matin qu'il accepte : réponse prête ; 414 (03/12) envoyée : relance lundi ; 415 (ce matin) : à envoyer. */
require __DIR__ . '/semer.php';
require __DIR__ . '/banc_agent_commun.php';

// 411 : la cliente a un e-mail et un téléphone (fictifs), pour que le poste la suive.
$E = bancOffEtat();
$E['offres']['411']['client'] += ['email' => 'laura.martin@exemple.be', 'phone' => '+32 470 00 00 03'];
bancOffEtat($E);

bmTables();
Db::exec('DELETE FROM panel_offre_suivi WHERE shop_id = ?', ['3']);
Db::exec('DELETE FROM panel_offre_agent WHERE shop_id = ?', ['3']);
Db::exec('DELETE FROM ceo_app_setting WHERE `key` = ?', ['ocListe:3']);
@unlink(sys_get_temp_dir() . '/banc-agent-sms.json');
$c = bmCompte('3');
if ($c === null) { exit("la boîte du banc n'est pas reliée (BANC_USER, BANC_PASS)\n"); }
$_GET['frais'] = '1';
$offres = bmOffres(3);
unset($_GET['frais']);
if ($offres === null) { exit("les offres du banc ne se lisent pas\n"); }
$t = static fn (string $s): int => (int) strtotime($s);
// Les offres telles qu'elles étaient à $T : créées avant, et 409 encore en cours avant sa conversion (le 02/12).
$a = static fn (int $T): array => array_values(array_map(static fn ($o) => (int) $o['id'] === 409 && $T < $t('2026-12-02 10:00') ? ['etat' => 'cours'] + $o : $o,
    array_filter($offres, static fn ($o) => (int) strtotime((string) $o['cree']) <= $T)));
$plan = static fn (int $T) => oaPlanifier('3', $c, oaReglage('3'), $a($T), $T);
$pas = static fn (string $cle) => Db::row('SELECT * FROM panel_offre_suivi WHERE shop_id = ? AND cle = ?', ['3', $cle]);
$envoyer = static function (array $cles, int $T) use ($c, $pas): void {
    $ids = array_map(static fn ($k) => (int) ($pas($k)['id'] ?? 0), $cles);
    $r = oaEcrire('3', $c, ['action' => 'envoyer', 'ids' => $ids], $T);
    echo '  ', date('d/m H:i', $T), ' envoyer ', implode(', ', $cles), ' : ', isset($r['error']) ? 'ERREUR ' . $r['error'] : 'ok', "\n";
};

oaEcrire('3', $c, ['mode' => 1], $t('2026-11-18 08:00'));
$plan($t('2026-11-18 16:45')); $envoyer(['411:envoi:email', '411:envoi:sms'], $t('2026-11-18 16:50'));
$plan($t('2026-11-20 11:10')); $envoyer(['409:envoi:email'], $t('2026-11-20 11:15'));
$plan($t('2026-11-21 17:00')); $envoyer(['411:relance1'], $t('2026-11-21 17:05'));
$plan($t('2026-11-25 17:10')); $envoyer(['411:relance2'], $t('2026-11-25 17:15'));
$plan($t('2026-11-28 17:20'));   // 411 : à appeler
$plan($t('2026-12-01 10:20')); $envoyer(['412:envoi:email', '412:envoi:sms'], $t('2026-12-01 10:25'));
$plan($t('2026-12-02 10:30'));   // 409 convertie
$plan($t('2026-12-03 09:45')); $envoyer(['416:envoi:email', '416:envoi:sms'], $t('2026-12-03 09:48'));
// La réception se lit à partir d'ici (le premier passage marque le départ).
$s = bmImap($c);
echo '  réception : ', json_encode(oaLireReponses('3', $c, oaReglage('3'), $a($t('2026-12-03 10:00')), $t('2026-12-03 10:00')), JSON_UNESCAPED_UNICODE), "\n";
$plan($t('2026-12-03 15:25')); $envoyer(['414:envoi:email', '414:envoi:sms'], $t('2026-12-03 15:30'));
// Le client de 416 répond ce matin, dans le fil de l'e-mail de l'offre.
$s->deposer('INBOX', "From: Marc Delvaux <secretariat@exemple.be>\r\nTo: " . $c['adresse'] . "\r\nSubject: Re: Notre offre n° 416\r\nMessage-ID: <banc-416-" . bin2hex(random_bytes(4))
    . "@exemple.be>\r\nDate: " . date('r', $t('2026-12-04 08:12')) . "\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nC’est bon pour nous. Faut-il payer un acompte ?\r\n\r\nMarc Delvaux\r\n", '');
echo '  réception : ', json_encode(oaLireReponses('3', $c, oaReglage('3'), $a($t('2026-12-04 08:20')), $t('2026-12-04 08:20')), JSON_UNESCAPED_UNICODE), "\n";
$plan($t('2026-12-04 09:00'));   // 415 : à envoyer
$plan($t('2026-12-04 10:30'));   // 412 : la première relance (3 jours après l'envoi), à valider
$envoyer(['412:relance1'], $t('2026-12-04 10:35'));
Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['boiteHorloge', json_encode(['le' => date('c')])]);

foreach (Db::rows("SELECT offre_id, cle, etat, DATE_FORMAT(fait_le, '%d/%m %H:%i') fait FROM panel_offre_suivi WHERE shop_id = '3' ORDER BY offre_id DESC, id") as $r) {
    echo '  ', $r['offre_id'], '  ', str_pad($r['cle'], 30), ' ', str_pad($r['etat'], 10), ' ', $r['fait'] ?? '', "\n";
}
