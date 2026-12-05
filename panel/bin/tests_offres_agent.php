#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Le Spécialiste vente dans Vendre › Offres (src/offres_agent.php, 04/12/2026).
 *
 *   php panel/bin/tests_offres_agent.php
 *       sans base : la fenêtre d'envoi (9 h – 19 h, pas le dimanche), l'événement proche, les textes (SMS de deux
 *       messages au plus), à quelle offre se rattache la réponse d'un client.
 *   COCKPIT_DB_NAME=…test… COCKPIT_DB_USER=… COCKPIT_DB_PASSWORD=… [COCKPIT_DB_HOST=… COCKPIT_DB_PORT=…] php panel/bin/tests_offres_agent.php
 *       en plus, sur une base de test : le plan jour après jour (l'envoi à valider, la relance SMS à 3 jours, la relance
 *       e-mail à 7, l'appel), les modes, le dimanche, l'événement proche, l'offre convertie, « Écarter », « Appelé »,
 *       l'isolation des magasins. Un faux fournisseur SMS ; l'e-mail échoue (aucun serveur), l'échec est dit.
 *   … BM_TEST_IMAP=127.0.0.1:1143:aucune BM_TEST_SMTP=127.0.0.1:2525:aucune BM_TEST_SMTP_DOSSIER=/chemin/des/eml
 *     BM_TEST_USER=… BM_TEST_PASS=… php panel/bin/tests_offres_agent.php
 *       en plus, contre un vrai serveur IMAP (Dovecot) et un faux SMTP qui garde ce qu'on lui envoie : l'offre part avec
 *       son PDF, la réponse du client est lue (un faux modèle), la réponse préparée part dans le fil de son e-mail.
 *
 * Les offres et TF Buddy sont des doublures (ep_offres_client, ocMienne, ErpApi) : rien n'est lu ni écrit dans l'ERP.
 * Jamais contre une vraie base ni une vraie boîte : il VIDE panel_offre_agent et panel_offre_suivi, et dépose des
 * e-mails. Il ne tourne que sur une base dont le nom contient « test » et des serveurs sur la machine.
 */

date_default_timezone_set('Europe/Brussels');
$R = dirname(__DIR__, 2);
$db = (string) getenv('COCKPIT_DB_NAME');
$avecBase = str_contains($db, 'test');
$imap = (string) getenv('BM_TEST_IMAP'); $smtp = (string) getenv('BM_TEST_SMTP'); $puits = (string) getenv('BM_TEST_SMTP_DOSSIER');
$avecBoite = $avecBase && preg_match('/^(127\.0\.0\.1|localhost):/', $imap) && preg_match('/^(127\.0\.0\.1|localhost):/', $smtp) && is_dir($puits);

if ($avecBase) { require $R . '/shared/src/Db.php'; }
else { final class Db { public static function exec(string $s, array $a = []): int { throw new RuntimeException('pas de base'); } public static function row(string $s, array $a = []): ?array { return null; } public static function rows(string $s, array $a = []): array { return []; } } }
if (!function_exists('setting')) { function setting(string $k, $d = null) { if (!$GLOBALS['avecBase']) { return $d; } $r = Db::row('SELECT value FROM ceo_app_setting WHERE `key` = ?', [$k]); return $r ? json_decode((string) $r['value'], true) : $d; } }
if (!function_exists('erpCle')) { function erpCle(string $k): string { return $k === 'anthropic_api_key' ? 'cle-de-test' : ''; } }
$JOURNAL = [];
if (!function_exists('journalAdd')) { function journalAdd(string $a, string $k, ?string $p, string $m, ?string $ts = null): void { $GLOBALS['JOURNAL'][] = $m; } }

// Les doublures de TF Buddy : la liste des offres (celle que lit bmOffres), une offre, son PDF.
$OFFRES = [];
function ep_offres_client(): array { return ['offres' => $GLOBALS['OFFRES']]; }
function ocMienne(int $shop, int $id): array { foreach ($GLOBALS['OFFRES'] as $o) { if ($o['id'] === $id) { return [$o, 200, null]; } } return [null, 404, 'offre introuvable']; }
final class ErpApi { public static function brut(string $p): array { return ['code' => 200, 'corps' => "%PDF-1.4\n% offre de test " . $p . "\n%%EOF"]; } }
// Le faux fournisseur SMS : il garde ce qu'on lui envoie (shared/src/sms.php le prend pour SMSAPI).
final class MdSms {
    public static $dernier = null;
    public static array $envoyes = [];
    public static function configured(): bool { return true; }
    public static function envoyer(string $num, string $texte, string $from): array { self::$envoyes[] = [$num, $texte]; return [true, 'sms' . count(self::$envoyes)]; }
}

require $R . '/shared/src/sms.php';
require $R . '/panel/src/boite_mail.php';
require $R . '/shared/src/anthropic.php';

$ok = 0; $ko = 0;
function verifie(string $n, bool $c, string $d = ''): void { global $ok, $ko; if ($c) { $ok++; echo "  ok  $n\n"; } else { $ko++; echo "  KO  $n" . ($d !== '' ? " — $d" : '') . "\n"; } }
$t = static fn (string $s): int => (int) strtotime($s);

/** Une offre comme ocNormaliser la rend. */
function offre(int $id, string $etat, string $cree, string $jour, ?string $mail, ?string $tel, bool $lignes = true, string $nom = 'Lunch'): array
{
    return ['id' => $id, 'shop' => 98, 'nom' => $nom . ' ' . $id, 'description' => '', 'clientId' => 7000 + $id,
        'client' => ['id' => 7000 + $id, 'b2b' => true, 'nom' => 'Cabinet ' . $id, 'contact' => 'Marc Delvaux', 'tva' => '', 'rue' => '', 'cp' => '', 'ville' => '', 'email' => (string) $mail, 'tel' => (string) $tel],
        'retrait' => false, 'livraison' => ['rue' => 'chaussée de Charleroi 112', 'cp' => '6041', 'ville' => 'Gosselies', 'frais' => 10.0], 'conditions' => 'acompte de 30 % à la commande',
        'jour' => $jour, 'heure' => '12:00', 'cree' => $cree, 'statut' => $etat === 'conv' ? 1 : 0, 'actif' => $etat !== 'arch', 'etat' => $etat,
        'lignes' => $lignes ? [['idProduit' => 11, 'nom' => 'Club', 'qte' => 12.0, 'pu' => 6.9, 'total' => 82.8], ['idProduit' => 12, 'nom' => 'Boulette', 'qte' => 8.0, 'pu' => 8.1, 'total' => 64.8]] : [],
        'total' => $lignes ? 157.6 : 0.0];
}

echo "Sans base : la fenêtre, l'événement, les textes\n";
verifie('jeudi 10:00 : dans la fenêtre', oaFenetre($t('2026-12-03 10:00')));
verifie('jeudi 08:59 et 19:00 : hors fenêtre', !oaFenetre($t('2026-12-03 08:59')) && !oaFenetre($t('2026-12-03 19:00')));
verifie('dimanche 10:00 : hors fenêtre', !oaFenetre($t('2026-12-06 10:00')));
verifie('samedi 20:00 → lundi 09:00', oaProchaineFenetre($t('2026-12-05 20:00')) === $t('2026-12-07 09:00'), date('c', oaProchaineFenetre($t('2026-12-05 20:00'))));
verifie('jeudi 07:30 → jeudi 09:00 ; jeudi 11:00 → tout de suite', oaProchaineFenetre($t('2026-12-03 07:30')) === $t('2026-12-03 09:00') && oaProchaineFenetre($t('2026-12-03 11:00')) === $t('2026-12-03 11:00'));
verifie('événement le 05/12, vu le 03/12 : proche (2 jours)', oaProche(['jour' => '2026-12-05'], $t('2026-12-03 10:00')) && !oaProche(['jour' => '2026-12-06'], $t('2026-12-03 10:00')));
verifie('offre sans jour : jamais proche', !oaProche(['jour' => ''], $t('2026-12-03 10:00')));
$c0 = ['nom' => 'L’Atelier By Gosselies', 'adresse' => 'gosselies@exemple.test'];
$o = offre(501, 'cours', '2026-12-03 10:05:00', '2026-12-20', 'secretariat@exemple.test', '0470 12 34 56');
[$ob, $tx] = oaTexte('envoi', 'email', $o, $c0, true);
verifie('l’e-mail de l’offre : son n°, son total, son jour, le prénom, la signature', $ob === 'Notre offre n° 501' && str_contains($tx, '157,60 €') && str_contains($tx, 'dimanche 20 décembre')
    && str_starts_with($tx, 'Bonjour Marc,') && str_contains($tx, 'L’équipe de L’Atelier By Gosselies'), $tx);
[, $sms] = oaTexte('envoi', 'sms', $o, $c0, true);
verifie('le SMS de l’envoi : le magasin en tête, renvoie à l’e-mail, deux SMS au plus', str_starts_with($sms, 'L’Atelier By Gosselies : ') && str_contains($sms, 'par e-mail') && mb_strlen($sms) <= OA_SMS_MAX, $sms);
[, $sms2] = oaTexte('envoi', 'sms', $o, $c0, false);
verifie('sans e-mail, le SMS ne parle pas d’e-mail', !str_contains($sms2, 'e-mail') && str_contains($sms2, 'appelez-nous'), $sms2);
[, $rel] = oaTexte('relance', 'sms', $o, $c0, true);
verifie('la relance SMS : la question, l’offre, le jour', str_contains($rel, 'avez-vous pu consulter notre offre n° 501 pour le dimanche 20 décembre ?'), $rel);
$L = [offre(410, 'cours', '2026-12-01 09:00:00', '2026-12-18', 'marc@exemple.test', null), offre(412, 'cours', '2026-12-02 09:00:00', '2026-12-19', 'marc@exemple.test', null),
    offre(409, 'conv', '2026-11-28 09:00:00', '2026-12-10', 'marc@exemple.test', null)];
$n = $t('2026-12-04 10:00');
verifie('une réponse qui cite le n° va à cette offre', (oaOffreDe($L, 'autre@exemple.test', 'Re: Notre offre n° 410', $n)['id'] ?? 0) === 410);
verifie('sinon à l’offre en cours la plus récente de l’expéditeur', (oaOffreDe($L, 'marc@exemple.test', 'Bonjour', $n)['id'] ?? 0) === 412);
verifie('une offre convertie ne reçoit pas de réponse ; un inconnu sans n° : rien', oaOffreDe($L, 'marc@exemple.test', 'Re: offre 409', $n)['id'] === 412 && oaOffreDe($L, 'x@exemple.test', 'Bonjour', $n) === null);
verifie('le portrait du poste (MET-27), à chaque humeur', oaPortrait(1) !== null && str_starts_with((string) oaPortrait(5), 'data:image/svg+xml;base64,'));

if (!$avecBase) {
    echo "\n$ok ok, $ko KO (le plan et les envois demandent une base de test : COCKPIT_DB_NAME contenant « test »)\n";
    exit($ko ? 1 : 0);
}

/* --- avec une base ---------------------------------------------------------------------------------------------- */

Db::exec('CREATE TABLE IF NOT EXISTS ceo_app_setting (`key` VARCHAR(190) PRIMARY KEY, value MEDIUMTEXT)');
foreach (['panel_offre_agent', 'panel_offre_suivi'] as $x) { Db::exec('DROP TABLE IF EXISTS ' . $x); }
bmTables();
$shop = '98';
// Une boîte sans serveur : l'e-mail échoue (ce qui est vérifié), les SMS passent par le faux fournisseur.
$c = ['adresse' => 'sans-serveur@exemple.test', 'utilisateur' => 'sans-serveur@exemple.test', 'motDePasse' => 'x', 'nom' => 'L’Atelier By Gosselies',
    'imap' => bmServeur('127.0.0.1:1:aucune', ''), 'smtp' => bmServeur('127.0.0.1:1:aucune', '')];
$pas = static fn (string $cle) => Db::row('SELECT * FROM panel_offre_suivi WHERE shop_id = ? AND cle = ?', ['98', $cle]);
$suivi = static fn (int $id, int $now) => oaLire('98', $now)['suivi']->{(string) $id} ?? null;

echo "\nÉteint tant qu'il n'est pas allumé\n";
$T0 = $t('2026-12-03 10:00');
verifie('éteint : il ne fait rien', (oaTourner($shop, $c, $T0)['éteint'] ?? false) === true && oaReglage($shop)['mode'] === 0);
$r = oaEcrire($shop, $c, ['mode' => 1], $T0);
verifie('« Prépare, vous validez » : allumé, il part de maintenant', ($r['mode'] ?? null) === 1 && oaReglage($shop)['depuis'] === '2026-12-03 10:00:00', json_encode(oaReglage($shop)));
verifie('le journal dit le changement', str_contains(implode(' | ', $JOURNAL), 'Éteint → Prépare'));
$r = @oaEcrire($shop, $c, ['mode' => 7], $T0);
verifie('un mode qui n’existe pas : refusé', isset($r['error']));

echo "\nAllumé par défaut (04/12/2026)\n";
$n0 = count($JOURNAL);
verifie('un magasin qui n’a jamais choisi, sa boîte reliée : « Prépare, vous validez », à partir de maintenant ; le journal le dit',
    oaAllumerParDefaut('97', $T0, $c) && oaReglage('97')['mode'] === 1 && oaReglage('97')['depuis'] === '2026-12-03 10:00:00'
    && str_contains(implode(' | ', array_slice($JOURNAL, $n0)), 'Éteint → Prépare, vous validez (allumé par défaut)'), json_encode(oaReglage('97')));
oaModeEcrire('97', 0, $T0 + 60);
verifie('éteint ensuite par le magasin : il le reste (une seule fois par magasin)', !oaAllumerParDefaut('97', $T0 + 120, $c) && oaReglage('97')['mode'] === 0);
verifie('sans boîte reliée : rien (il attend la boîte)', !oaAllumerParDefaut('96', $T0, null) && Db::row('SELECT shop_id FROM panel_offre_agent WHERE shop_id = ?', ['96']) === null);
$vus = [];
$a = oaAllumerReseau(['93', '94', '96', '97', ''], static function (string $s) use ($c, &$vus) { $vus[] = $s; return in_array($s, ['93', '94', '97'], true) ? $c : null; }, $T0);
verifie('le réseau, à l’horloge : les magasins sans ligne et avec une boîte, pas celui qui a choisi « Éteint » (sa boîte n’est même pas lue)',
    $a === ['93', '94'] && $vus === ['93', '94', '96'] && oaReglage('93')['mode'] === 1 && oaReglage('97')['mode'] === 0, json_encode([$a, $vus]));
verifie('un second passage n’y touche plus', oaAllumerReseau(['93', '94', '96', '97'], static fn (string $s) => $c, $T0 + 600) === ['96'] && oaReglage('96')['mode'] === 1);
foreach (['93', '94', '96', '97'] as $x) { Db::exec('DELETE FROM panel_offre_agent WHERE shop_id = ?', [$x]); }

$OFFRES = [
    offre(501, 'cours', '2026-12-03 10:05:00', '2026-12-20', 'secretariat@exemple.test', '0470 12 34 56'),
    offre(502, 'cours', '2026-12-01 09:00:00', '2026-12-18', 'dupont@exemple.test', '0471 00 00 02'),   // en cours à l'allumage
    offre(503, 'cours', '2026-11-01 09:00:00', '2026-12-28', 'ancien@exemple.test', null),             // trop ancienne
    offre(504, 'cours', '2026-11-30 09:00:00', '2026-12-05', 'brico@exemple.test', '0471 00 00 04'),    // événement proche
    offre(505, 'conv', '2026-12-02 09:00:00', '2026-12-12', 'conv@exemple.test', '0471 00 00 05'),
    offre(506, 'cours', '2026-12-03 10:06:00', '2026-12-21', null, null),
    offre(507, 'cours', '2026-12-03 10:07:00', '2026-12-22', 'sansproduit@exemple.test', null, false),
    offre(508, 'cours', '2026-12-03 10:08:00', '2026-12-30', null, '0472 11 22 33'),
];
oaAjouter($shop, 505, '505:relance1', 'relance1', 'sms', 'a_valider', '+32471000005', 'SMS', 'x', null, null, $T0);

echo "\nJeudi 03/12 10:10 — le premier plan\n";
$T1 = $t('2026-12-03 10:10');
$r = oaPlanifier($shop, $c, oaReglage($shop), $OFFRES, $T1);
verifie('trois envois préparés : 501 (e-mail et SMS), 508 (SMS seul)', $r['envois'] === 3 && $pas('501:envoi:email') && $pas('501:envoi:sms') && $pas('508:envoi:sms') && !$pas('508:envoi:email'), json_encode($r));
verifie('à valider, pas envoyés', $pas('501:envoi:email')['etat'] === 'a_valider' && MdSms::$envoyes === []);
verifie('l’offre en cours à l’allumage n’est pas renvoyée ; trop ancienne, sans contact, sans produit : rien', !$pas('502:envoi:email') && !$pas('503:relance1') && !Db::row('SELECT id FROM panel_offre_suivi WHERE offre_id IN (503, 506, 507)'));
verifie('l’offre convertie : ce qui attendait est annulé', $pas('505:relance1')['etat'] === 'annule' && $pas('505:relance1')['raison'] === 'offre convertie en commande');
$s = $suivi(501, $T1);
verifie('Suivi 501 : « à envoyer », E-mail et SMS prêts (à vous)', ($s['texte'] ?? '') === 'à envoyer' && $s['sous'] === 'E-mail et SMS prêts' && $s['ton'] === 'ac', json_encode($s, JSON_UNESCAPED_UNICODE));
$s = $suivi(502, $T1);
verifie('Suivi 502 : la relance prévue vendredi (gris)', ($s['texte'] ?? '') === 'relance ven. 04/12' && $s['sous'] === 'créée le 01/12' && $s['ton'] === 'gr', json_encode($s, JSON_UNESCAPED_UNICODE));
verifie('Suivi 504 (événement dans 2 jours) : rien de prévu', $suivi(504, $T1) === null);
$v = oaLire($shop, $T1);
verifie('les chiffres : 2 offres à valider, 1 relance prévue', $v['chiffres']['aValider'] === 2 && $v['chiffres']['relances'] === 1, json_encode($v['chiffres']));

echo "\nDans l'Assistant IA (05/12/2026)\n";
$af = oaAFaire((int) $shop, $T1, $OFFRES);
verifie('les « à faire » du Spécialiste vente : les messages à valider, avec le bouton des offres',
    $af === [['faire' => 'Valider les messages préparés', 'raison' => '2 offres : le message est écrit, il attend votre accord', 'vue' => 'offres', 'bouton' => 'Ouvrir les offres']],
    json_encode($af, JSON_UNESCAPED_UNICODE));
verifie('un magasin qui ne l’a jamais allumé : rien, et rien n’est créé pour lui', oaAFaire(99, $T1, $OFFRES) === []
    && Db::row('SELECT shop_id FROM panel_offre_agent WHERE shop_id = ?', ['99']) === null);
$m0 = oaReglage($shop)['mode'];
Db::exec('UPDATE panel_offre_agent SET mode = 0 WHERE shop_id = ?', [$shop]);
verifie('éteint par le magasin : rien', oaAFaire((int) $shop, $T1, $OFFRES) === []);
Db::exec('UPDATE panel_offre_agent SET mode = ? WHERE shop_id = ?', [$m0, $shop]);
$o = oaOutil('offres_clients', [], (int) $shop, $T1, $OFFRES);
verifie('l’outil offres_clients : en cours, devenues commandes, ce qui attend le magasin, le mode',
    $o['offres'] === ['enCours' => 7, 'devenuesCommandes' => 1, 'archivees' => 0, 'montantDesCommandes' => $o['offres']['montantDesCommandes']]
    && $o['attendLeMagasin'] === ['messagesAValider' => 2, 'clientsAAppeler' => 0] && $o['suiviParLeSpecialisteVente'] === OA_MODES[$m0]
    && count($o['offresEnCours']) === 7 && $o['offresEnCours'][0]['offre'] === 504 && $o['dernieresCommandes'][0]['offre'] === 505, json_encode($o, JSON_UNESCAPED_UNICODE));
$j = json_encode($o, JSON_UNESCAPED_UNICODE);
verifie('… sans e-mail ni téléphone du client, ni texte des messages', !str_contains($j, '@') && !preg_match('/04\d\d ?\d\d/', $j) && !str_contains($j, '"texte"'), $j);
$o1 = oaOutil('offres_clients', [], (int) $shop, $T1, $OFFRES);
verifie('… en lecture : relu, rien n’a bougé (ni planifié, ni envoyé)', $o1 === $o && oaLire($shop, $T1)['chiffres'] === $v['chiffres'] && MdSms::$envoyes === []);
verifie('… un autre outil n’est pas le sien', oaOutil('appel_offres', [], (int) $shop, $T1, $OFFRES) === null);
verifie('… un magasin jamais allumé : ses offres quand même, et « jamais allumé »', oaOutil('offres_clients', [], 99, $T1, $OFFRES)['suiviParLeSpecialisteVente'] === 'jamais allumé dans ce magasin');
$r = oaPlanifier($shop, $c, oaReglage($shop), $OFFRES, $T1 + 600);
verifie('un passage de plus : rien de nouveau', $r['envois'] === 0 && $r['relances'] === 0, json_encode($r));

echo "\nLe magasin valide\n";
$r = oaEcrire($shop, $c, ['action' => 'envoyer', 'ids' => [(int) $pas('508:envoi:sms')['id']]], $T1);
verifie('508 : le SMS part, au bon numéro', ($r['ok'] ?? false) && count(MdSms::$envoyes) === 1 && MdSms::$envoyes[0][0] === '+32472112233' && $pas('508:envoi:sms')['etat'] === 'envoye', json_encode($r, JSON_UNESCAPED_UNICODE));
$r = @oaEcrire($shop, $c, ['action' => 'envoyer', 'ids' => [(int) $pas('508:envoi:sms')['id']]], $T1);
verifie('deux fois : refusé, un seul SMS', isset($r['error']) && count(MdSms::$envoyes) === 1);
$id = (int) $pas('501:envoi:sms')['id'];
$r = oaEcrire($shop, $c, ['action' => 'envoyer', 'ids' => [$id], 'textes' => [(string) $id => ['texte' => 'Texte modifié par le magasin']]], $T1);
verifie('501 : le SMS modifié part tel quel', ($r['ok'] ?? false) && MdSms::$envoyes[1][1] === 'Texte modifié par le magasin' && $pas('501:envoi:sms')['texte'] === 'Texte modifié par le magasin');
$r = @oaEcrire($shop, $c, ['action' => 'envoyer', 'ids' => [(int) $pas('501:envoi:email')['id']]], $T1);
verifie('501 : l’e-mail ne part pas (pas de serveur) — échec dit, gardé', isset($r['error']) && $pas('501:envoi:email')['etat'] === 'echec' && (string) $pas('501:envoi:email')['raison'] !== '', json_encode($r, JSON_UNESCAPED_UNICODE));
$s = $suivi(501, $T1);
verifie('Suivi 501 : « échec : e-mail »', ($s['texte'] ?? '') === 'échec : e-mail' && $s['ton'] === 'ac', json_encode($s, JSON_UNESCAPED_UNICODE));
$r = @oaEcrire('97', $c, ['action' => 'envoyer', 'ids' => [(int) $pas('501:envoi:email')['id']]], $T1);
verifie('un autre magasin ne touche pas à ces pas (404)', isset($r['error']) && $pas('501:envoi:email')['etat'] === 'echec');
$s = $suivi(508, $T1);
verifie('Suivi 508 : envoyée, relance lundi (le dimanche est sauté)', ($s['texte'] ?? '') === 'relance lun. 07/12' && $s['sous'] === 'envoyée à 10:10', json_encode($s, JSON_UNESCAPED_UNICODE));

echo "\nLundi 07/12 09:05 — les premières relances\n";
$T2 = $t('2026-12-07 09:05');
$r = oaPlanifier($shop, $c, oaReglage($shop), $OFFRES, $T2);
verifie('trois relances par SMS, à valider (« Prépare »)', $r['relances'] === 3 && $pas('508:relance1')['canal'] === 'sms' && $pas('502:relance1')['etat'] === 'a_valider' && $pas('501:relance1'), json_encode($r));
$s = $suivi(508, $T2);
verifie('Suivi 508 : « relance à valider »', ($s['texte'] ?? '') === 'relance à valider' && $s['ton'] === 'ac', json_encode($s, JSON_UNESCAPED_UNICODE));
oaEcrire($shop, $c, ['mode' => 2], $T2);
verifie('« Relance seul » : les relances qui attendaient sont prévues', $pas('508:relance1')['etat'] === 'prevu' && $pas('502:relance1')['prevu_le'] === '2026-12-07 09:05:00');
verifie('le dimanche, rien ne part', oaEnvoyerDus($shop, $c, oaReglage($shop), $OFFRES, $t('2026-12-13 10:00')) === ['hors fenêtre' => '10:00']);
$r = oaEnvoyerDus($shop, $c, oaReglage($shop), $OFFRES, $T2);
verifie('lundi 09:05 : les trois SMS partent seuls', count(MdSms::$envoyes) === 5 && $pas('502:relance1')['etat'] === 'envoye', json_encode($r, JSON_UNESCAPED_UNICODE));
verifie('… une fois', oaEnvoyerDus($shop, $c, oaReglage($shop), $OFFRES, $T2 + 600) === [] && count(MdSms::$envoyes) === 5);

echo "\nVendredi 11/12 09:10 — les secondes relances\n";
$T3 = $t('2026-12-11 09:10');
$r = oaPlanifier($shop, $c, oaReglage($shop), $OFFRES, $T3);
verifie('par e-mail (508 n’a pas d’e-mail : SMS)', $r['relances'] === 3 && $pas('502:relance2')['canal'] === 'email' && $pas('508:relance2')['canal'] === 'sms' && $pas('502:relance2')['etat'] === 'prevu', json_encode($r));
$r = oaEnvoyerDus($shop, $c, oaReglage($shop), $OFFRES, $T3);
verifie('le SMS part ; l’e-mail échoue sans serveur, et le dit', $pas('508:relance2')['etat'] === 'envoye' && $pas('502:relance2')['etat'] === 'echec', json_encode($r, JSON_UNESCAPED_UNICODE));

echo "\nLundi 14/12 09:15 — l'appel\n";
$T4 = $t('2026-12-14 09:15');
$r = oaPlanifier($shop, $c, oaReglage($shop), $OFFRES, $T4);
verifie('508 : deux relances sans réponse, « à appeler »', $r['appels'] === 1 && $pas('508:appeler')['etat'] === 'a_valider' && str_contains($pas('508:appeler')['texte'], '472'), json_encode($r));
$s = $suivi(508, $T4);
verifie('Suivi : « à appeler »', ($s['texte'] ?? '') === 'à appeler' && $s['sous'] === '2 relances sans réponse', json_encode($s, JSON_UNESCAPED_UNICODE));
verifie('les chiffres : 1 à appeler', oaLire($shop, $T4)['chiffres']['aAppeler'] === 1);
$r = oaEcrire($shop, $c, ['action' => 'appele', 'ids' => [(int) $pas('508:appeler')['id']]], $T4);
verifie('« Appelé » : fait, et la relance s’arrête là', ($r['ok'] ?? false) && $pas('508:appeler')['etat'] === 'fait' && ($suivi(508, $T4)['texte'] ?? '') === 'relancée le 11/12', json_encode($suivi(508, $T4), JSON_UNESCAPED_UNICODE));

echo "\nMercredi 16/12 — l'événement approche ; « Écarter »\n";
$T5 = $t('2026-12-16 10:00');
oaPlanifier($shop, $c, oaReglage($shop), $OFFRES, $T5);
verifie('502 (événement le 18/12) : la relance en échec est annulée', $pas('502:relance2')['etat'] === 'annule' && str_contains((string) $pas('502:relance2')['raison'], 'événement'));
$r = oaEcrire($shop, $c, ['action' => 'ecarter', 'ids' => [(int) $pas('501:relance2')['id']]], $T5);
verifie('écarter une relance de 501 : le suivi de l’offre s’arrête', ($r['ecartee'] ?? $r['fil']['ecartee'] ?? false) === true && $pas('501:envoi:email')['etat'] === 'annule' && ($suivi(501, $T5)['texte'] ?? '') === 'suivi arrêté', json_encode($suivi(501, $T5), JSON_UNESCAPED_UNICODE));
oaPlanifier($shop, $c, oaReglage($shop), $OFFRES, $t('2026-12-21 10:00'));
verifie('rien ne revient pour 501', !$pas('501:appeler') && (int) Db::row("SELECT COUNT(*) n FROM panel_offre_suivi WHERE offre_id = 501 AND etat IN ('a_valider', 'prevu')")['n'] === 0);
$v = oaLire($shop, $T5);
verifie('l’écran : le poste, le mode, l’humeur et son portrait', $v['poste'] === 'Spécialiste vente' && $v['mode'] === 2 && $v['humeur'] >= 1 && $v['humeur'] <= 5 && str_starts_with((string) $v['portrait'], 'data:image/svg+xml'), json_encode(['h' => $v['humeur'], 'c' => $v['chiffres']]));
$f = oaFil($shop, 508, $T5);
verifie('le fil de 508 : l’envoi, les deux relances, l’appel', array_column($f['fil'], 'etape') === ['envoi', 'relance1', 'relance2', 'appeler'], json_encode(array_column($f['fil'], 'etape')));
$OFFRES[] = offre(509, 'cours', '2026-12-16 09:55:00', '2026-12-31', 'nouveau@exemple.test', '0474 00 00 09');
$n = count(MdSms::$envoyes);
oaLire($shop, $T5);
verifie('l’écran sans la boîte ne planifie pas', !$pas('509:envoi:email'));
$s = oaLire($shop, $T5, $c)['suivi']->{'509'} ?? null;
verifie('l’écran avec la boîte planifie : une offre qu’on vient de créer est « à envoyer » sans attendre l’horloge ; rien ne part',
    ($s['texte'] ?? '') === 'à envoyer' && $pas('509:envoi:email')['etat'] === 'a_valider' && $pas('509:envoi:sms')['etat'] === 'a_valider' && count(MdSms::$envoyes) === $n, json_encode($s, JSON_UNESCAPED_UNICODE));
// Ce que lit Troop au siège (GET /reseau/offres-suivi) : le même calcul que la bande, sans e-mail ni téléphone.
$RS = oaReseau($T5);
$m = array_values(array_filter($RS['magasins'], static fn ($x) => $x['shop'] === $shop))[0] ?? null;
$l = oaLire($shop, $T5);
$j = json_encode($RS, JSON_UNESCAPED_UNICODE);
verifie('le réseau, pour Troop : le magasin, son mode, ses chiffres et son humeur, comme la bande du dashboard',
    $m !== null && $m['mode'] === 2 && $m['modeNom'] === 'Relance seul' && $m['chiffres'] === $l['chiffres'] && $m['humeur'] === $l['humeur'] && $RS['reseau']['allumes'] >= 1, json_encode($m, JSON_UNESCAPED_UNICODE));
$a509 = array_values(array_filter($m['attendLeMagasin'] ?? [], static fn ($x) => $x['offre'] === 509))[0] ?? null;
verifie('… les offres qui attendent le magasin : 509 « à envoyer », depuis quand, le jour de l’événement',
    ($a509['suivi'] ?? '') === 'à envoyer' && $a509['evenement'] === '2026-12-31' && str_starts_with((string) $a509['depuis'], '2026-12-16T10:00'), json_encode($a509, JSON_UNESCAPED_UNICODE));
verifie('… ni e-mail, ni téléphone, ni texte des messages', !str_contains($j, '@') && !str_contains($j, '0474') && !str_contains($j, 'Bonjour'));
preg_match('/const ACCES_FRANCHISE = \[(.*?)\];/s', (string) file_get_contents($R . '/shared/src/acces.php'), $af);
preg_match_all("/'(\/[^']*)'/", $af[1] ?? '', $af);
verifie('… une route du siège : « /reseau » n’est pas ouverte aux magasins (ACCES_FRANCHISE)', count($af[1]) > 10
    && !array_filter($af[1], static fn ($p) => '/reseau/offres-suivi' === $p || str_starts_with('/reseau/offres-suivi', $p . '/')), implode(' ', $af[1]));
oaEcrire($shop, $c, ['mode' => 0], $T5);
verifie('éteint : le cron ne le fait plus tourner', oaTourner($shop, $c, $T5) === ['éteint' => true]);
$g = oaRoute('GET', '/offres-suivi', $shop, $c, []);
verifie('le dashboard d’un magasin qui a choisi « Éteint » : il reste éteint', ($g['mode'] ?? null) === 0 && oaReglage($shop)['mode'] === 0);
$g = oaRoute('GET', '/offres-suivi', '95', $c, []);
verifie('le dashboard d’un magasin qui n’a jamais choisi, sa boîte ouverte : allumé en « Prépare, vous validez » à la première lecture',
    ($g['mode'] ?? null) === 1 && oaReglage('95')['mode'] === 1, json_encode(['mode' => $g['mode'] ?? null, 'erreur' => $g['error'] ?? null]));
foreach (['panel_offre_agent', 'panel_offre_suivi'] as $x) { Db::exec('DELETE FROM ' . $x . ' WHERE shop_id = ?', ['95']); }

if (!$avecBoite) {
    echo "\n$ok ok, $ko KO (la boîte — l'envoi de l'offre avec son PDF, la lecture des réponses — demande BM_TEST_IMAP, BM_TEST_SMTP, BM_TEST_SMTP_DOSSIER)\n";
    exit($ko ? 1 : 0);
}

/* --- avec une boîte ---------------------------------------------------------------------------------------------- */

echo "\nLa boîte : l'offre part avec son PDF, le client répond\n";
$APPELS = 0;
Anthropic::$transport = static function (array $corps) use (&$APPELS): array {
    $APPELS++;
    $txt = $corps['messages'][0]['content'][0]['text'];
    $oui = str_contains($txt, 'C’est bon pour nous');
    $j = ['resume' => $oui ? 'Il confirme et demande s’il faut un acompte' : 'Il demande si l’on peut livrer plus tôt', 'demande' => $oui ? 'accepte' : 'question', 'accepte' => $oui,
        'reponse' => $oui ? "Bonjour Monsieur Delvaux,\n\nMerci pour votre accord. Un acompte de 30 % (47,28 €) est demandé à la commande.\n\nL'équipe de L’Atelier By Test"
            : "Bonjour,\n\n[à compléter : l'heure de livraison possible]\n\nL'équipe de L’Atelier By Test", 'garde' => $oui ? '' : 'incertain'];
    return [200, ['stop_reason' => 'end_turn', 'model' => 'faux', 'content' => [['type' => 'text', 'text' => json_encode($j, JSON_UNESCAPED_UNICODE)]]]];
};
$u = (string) getenv('BM_TEST_USER');
$cb = ['adresse' => $u, 'utilisateur' => $u, 'motDePasse' => (string) getenv('BM_TEST_PASS'), 'nom' => 'L’Atelier By Test', 'imap' => bmServeur($imap, ''), 'smtp' => bmServeur($smtp, '')];
$sb = '96';
oaMaintenant(0);
$maintenant = time();
oaEcrire($sb, $cb, ['mode' => 1], $maintenant);
$OFFRES = [offre(601, 'cours', date('Y-m-d H:i:s', $maintenant + 60), date('Y-m-d', $maintenant + 12 * 86400), 'client@exemple.test', '0473 44 55 66')];
$r = oaTourner($sb, $cb, $maintenant + 120);
verifie('premier passage : la réception part de maintenant ; l’envoi est préparé', isset($r['reponses']['départ']) && $r['plan']['envois'] === 2, json_encode($r, JSON_UNESCAPED_UNICODE));
$p6 = static fn (string $cle) => Db::row('SELECT * FROM panel_offre_suivi WHERE shop_id = ? AND cle = ?', ['96', $cle]);
$avant = count(glob($puits . '/*.eml')); $sms0 = count(MdSms::$envoyes);
$r = oaEcrire($sb, $cb, ['action' => 'envoyer', 'ids' => [(int) $p6('601:envoi:email')['id'], (int) $p6('601:envoi:sms')['id']]], $maintenant + 180);
$e = glob($puits . '/*.eml'); sort($e); $eml = (string) file_get_contents((string) end($e));
verifie('« Envoyer » : l’e-mail part au client, le PDF joint ; le SMS aussi', ($r['ok'] ?? false) && count($e) === $avant + 1 && str_contains($eml, 'client@exemple.test') && str_contains($eml, 'application/pdf')
    && count(MdSms::$envoyes) === $sms0 + 1, json_encode($r, JSON_UNESCAPED_UNICODE));
$s = bmImap($cb);
$deposer = static function (string $de, string $objet, string $corps, string $plus = '') use ($s): void {
    $s->deposer('INBOX', "From: " . $de . "\r\nSubject: " . $objet . "\r\nMessage-ID: <" . bin2hex(random_bytes(6)) . "@exemple.test>\r\nDate: " . date('r') . "\r\n" . $plus
        . "Content-Type: text/plain; charset=utf-8\r\n\r\n" . $corps . "\r\n", '');
};
$deposer('Marc Delvaux <client@exemple.test>', 'Re: Notre offre n° 601', 'C’est bon pour nous. Faut-il payer un acompte ?');
$deposer('Marc Delvaux <client@exemple.test>', 'Nos nouveautés', 'Lettre d’information', "List-Unsubscribe: <mailto:x@exemple.test>\r\n");
$deposer('Assistante <assistante@exemple.test>', 'Question sur l’offre 601', 'Pouvez-vous livrer à 11 h ?');
$deposer('Inconnu <inconnu@exemple.test>', 'Bonjour', 'Avez-vous des croissants ?');
$r = oaTourner($sb, $cb, $maintenant + 240);
verifie('deux réponses à l’offre (le client ; l’e-mail qui cite son n°) ; la lettre d’information et l’inconnu : rien', ($r['reponses']['reponses'] ?? 0) === 2 && $APPELS === 2, json_encode($r, JSON_UNESCAPED_UNICODE));
$rep = Db::rows("SELECT * FROM panel_offre_suivi WHERE shop_id = '96' AND etape = 'reponse' ORDER BY id");
$i0 = json_decode((string) $rep[0]['info'], true);
verifie('la réponse du client : « accepte », la réponse préparée', $i0['accepte'] === true && str_contains($rep[0]['texte'], '47,28 €') && $rep[0]['etat'] === 'a_valider' && $rep[0]['objet'] === 'Re: Notre offre n° 601', json_encode($i0, JSON_UNESCAPED_UNICODE));
$fr = array_values(array_filter(oaFil($sb, 601, $maintenant + 240)['fil'], static fn ($p) => $p['etape'] === 'reponse'));
verifie('le fil donne l’e-mail du client dans la réception (pour y répondre soi-même)', ($fr[0]['mail']['uid'] ?? 0) === (int) $i0['uid'] && $fr[0]['mail']['dossier'] === 'INBOX' && $fr[0]['nom'] === 'Marc Delvaux', json_encode($fr[0] ?? null, JSON_UNESCAPED_UNICODE));
$sv = oaLire($sb, $maintenant + 240)['suivi']->{'601'} ?? null;
verifie('Suivi : « accepte · réponse prête », en vert', ($sv['texte'] ?? '') === 'accepte · réponse prête' && $sv['ton'] === 'ok', json_encode($sv, JSON_UNESCAPED_UNICODE));
verifie('le client a répondu : plus de relance', oaProchain($OFFRES[0], oaPas($sb, 601)[601], oaReglage($sb)['depuis'], $maintenant + 10 * 86400)['stop'] === 'le client a répondu');
$avant = count(glob($puits . '/*.eml'));
$r = oaEcrire($sb, $cb, ['action' => 'envoyer', 'ids' => [(int) $rep[0]['id']]], $maintenant + 300);
$e = glob($puits . '/*.eml'); sort($e); $eml = (string) file_get_contents((string) end($e));
verifie('« Envoyer » la réponse : elle part dans le fil de l’e-mail du client', ($r['ok'] ?? false) && count($e) === $avant + 1 && str_contains($eml, 'In-Reply-To:') && str_contains($eml, 'client@exemple.test'), json_encode($r, JSON_UNESCAPED_UNICODE));
$uid = (int) $i0['uid'];
$s->ouvrirDossier('INBOX', true); $s->ouvrirDossier('INBOX');
verifie('l’e-mail du client marqué « répondu »', in_array('\\Answered', (array) ($s->lire([$uid], 'UID FLAGS')[$uid]['FLAGS'] ?? []), true));
$r = oaEcrire($sb, $cb, ['action' => 'ecarter', 'ids' => [(int) $rep[1]['id']]], $maintenant + 360);
verifie('écarter la seconde réponse : le magasin y répond lui-même, l’offre reste suivie', ($r['ok'] ?? false) && !$p6('601:arret') && Db::row('SELECT etat FROM panel_offre_suivi WHERE id = ?', [(int) $rep[1]['id']])['etat'] === 'annule');
$r = oaTourner($sb, $cb, $maintenant + 420);
verifie('un passage de plus : rien n’est relu', $APPELS === 2 && ($r['reponses']['reponses'] ?? -1) === 0, json_encode($r, JSON_UNESCAPED_UNICODE));

echo "\n$ok ok, $ko KO\n";
exit($ko ? 1 : 0);
