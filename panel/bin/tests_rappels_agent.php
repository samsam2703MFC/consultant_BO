#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Le Directeur financier dans Factures : les rappels des factures échues (src/rappels_agent.php, 09/12/2026).
 *
 *   php panel/bin/tests_rappels_agent.php
 *       sans base : le calendrier aux bornes (7 · 14 · 7 et d'autres délais), les délais du réseau (bornes, Troop muet),
 *       les textes (doux, rappel, ferme ; SMS de deux messages au plus ; jamais de remise), l'ordre des factures échues.
 *   COCKPIT_DB_NAME=…test… COCKPIT_DB_USER=… COCKPIT_DB_PASSWORD=… [COCKPIT_DB_HOST=…] php panel/bin/tests_rappels_agent.php
 *       en plus, sur une base de test : le plan semaine après semaine (doux à J+7, rappel à J+14, ferme e-mail + SMS
 *       ensuite), jamais deux fois le même pas, l'entrée au pas du retard sans rattrapage, les modes, la fenêtre, le
 *       retard de plus de 3 jours, « à appeler » au troisième rappel, ni e-mail ni téléphone, le paiement qui arrête et
 *       « payé après rappel », les suspensions, « Écarter », « Appelé », l'isolation des magasins, le siège sans contact.
 *       Un faux fournisseur SMS ; l'e-mail échoue (aucun serveur), l'échec est dit.
 *
 * TF Buddy n'est pas lu : les entreprises et leurs factures sont des doublures passées aux fonctions. Jamais contre une
 * vraie base : il VIDE les tables panel_rappel_* des magasins 91 et 92. Il ne tourne que sur une base dont le nom
 * contient « test ».
 */

date_default_timezone_set('Europe/Brussels');
$R = dirname(__DIR__, 2);
$db = (string) getenv('COCKPIT_DB_NAME');
$avecBase = str_contains($db, 'test');

if ($avecBase) { require $R . '/shared/src/Db.php'; }
else { final class Db { public static function exec(string $s, array $a = []): int { throw new RuntimeException('pas de base'); } public static function row(string $s, array $a = []): ?array { return null; } public static function rows(string $s, array $a = []): array { return []; } } }
if (!function_exists('setting')) { function setting(string $k, $d = null) { return $d; } }
if (!function_exists('erpCle')) { function erpCle(string $k): string { return ''; } }
$JOURNAL = [];
if (!function_exists('journalAdd')) { function journalAdd(string $a, string $k, ?string $p, string $m, ?string $ts = null): void { $GLOBALS['JOURNAL'][] = $m; } }
final class MdSms {
    public static $dernier = null;
    public static array $envoyes = [];
    public static function configured(): bool { return true; }
    public static function envoyer(string $num, string $texte, string $from): array { self::$envoyes[] = [$num, $texte]; return [true, 'sms' . count(self::$envoyes)]; }
}

require $R . '/shared/src/sms.php';
require $R . '/panel/src/boite_mail.php';

// Une réponse d'erreur pose son code HTTP : en ligne de commande, la sortie est déjà partie ; ce n'est pas l'objet du test.
set_error_handler(static fn (int $n, string $m) => str_contains($m, 'http_response_code'), E_WARNING);
$ok = 0; $ko = 0;
function verifie(string $n, bool $c, string $d = ''): void { global $ok, $ko; if ($c) { $ok++; echo "  ok  $n\n"; } else { $ko++; echo "  KO  $n" . ($d !== '' ? " — $d" : '') . "\n"; } }
$t = static fn (string $s): int => (int) strtotime($s);
$D = RP_DELAIS_DEFAUT;

/** Une facture comme facFacture la rend, vue le jour $now. */
function fac(int $id, string $ech, float $m, int $now): array
{
    return ['id' => $id, 'numero' => '2026-' . $id, 'date' => date('Y-m-d', strtotime($ech . ' -14 days')), 'echeance' => $ech, 'montant' => $m,
        'payee' => false, 'credite' => false, 'retard' => $ech < date('Y-m-d', $now)];
}
/** Une entreprise comme rpEntreprises la rend. */
function ent(int $id, ?string $mail, ?string $tel, array $F, bool $illisible = false): array
{
    return ['id' => $id, 'nom' => 'Cabinet ' . $id, 'email' => $mail, 'tel' => $tel, 'fiche' => !$illisible, 'factures' => $illisible ? [] : $F, 'illisible' => $illisible];
}

echo "Sans base : le calendrier\n";
$cal = [6 => null, 7 => 'doux', 13 => 'doux', 14 => 'rappel', 20 => 'rappel', 21 => 'ferme-1', 27 => 'ferme-1', 28 => 'ferme-2', 49 => 'ferme-5'];
$faux = [];
foreach ($cal as $j => $e) { if (rpEtape($j, $D) !== $e) { $faux[] = $j . ' → ' . var_export(rpEtape($j, $D), true); } }
verifie('7 · 14 · 7 : rien à J+6, doux de 7 à 13, rappel de 14 à 20, ferme à 21, 28…', !$faux, implode(', ', $faux));
$D2 = ['doux' => 3, 'rappel' => 10, 'puis' => 5];
verifie('3 · 10 · 5 : doux à 3, rappel à 10, ferme-1 à 15, ferme-2 à 20', rpEtape(2, $D2) === null && rpEtape(3, $D2) === 'doux' && rpEtape(10, $D2) === 'rappel'
    && rpEtape(14, $D2) === 'rappel' && rpEtape(15, $D2) === 'ferme-1' && rpEtape(20, $D2) === 'ferme-2');
verifie('le pas suivant : doux à 7, rappel à 14, ferme-1 à 21, ferme-3 à 35', rpJourSuivant(null, $D) === 7 && rpJourSuivant('doux', $D) === 14
    && rpJourSuivant('rappel', $D) === 21 && rpJourSuivant('ferme-2', $D) === 35);
verifie('les noms : rappel doux, rappel, rappel ferme, 2e rappel ferme', rpEtapeNom('doux') === 'rappel doux' && rpEtapeNom('rappel') === 'rappel'
    && rpEtapeNom('ferme-1') === 'rappel ferme' && rpEtapeNom('ferme-2') === '2e rappel ferme');
verifie('les jours depuis l’échéance (changement d’heure compris)', rpJours('2026-11-30', '2026-12-07') === 7 && rpJours('2026-03-20', '2026-04-03') === 14 && rpJours('2026-12-10', '2026-12-07') === -3);

echo "Sans base : les délais du réseau\n";
verifie('7 · 14 · 7 valides, les chiffres en texte aussi', rpDelaisValides(['doux' => 7, 'rappel' => 14, 'puis' => 7])[0] === $D && rpDelaisValides(['doux' => '5', 'rappel' => '12', 'puis' => '7'])[0] === ['doux' => 5, 'rappel' => 12, 'puis' => 7]);
verifie('0 jour, 61 jours, un décimal, un manque : refusés', rpDelaisValides(['doux' => 0, 'rappel' => 14, 'puis' => 7])[0] === null && rpDelaisValides(['doux' => 7, 'rappel' => 61, 'puis' => 7])[0] === null
    && rpDelaisValides(['doux' => 7.5, 'rappel' => 14, 'puis' => 7])[0] === null && rpDelaisValides(['doux' => 7, 'rappel' => 14])[0] === null && rpDelaisValides('7')[0] === null);
verifie('le rappel avant (ou le même jour que) le rappel doux : refusé', rpDelaisValides(['doux' => 14, 'rappel' => 14, 'puis' => 7])[1] === 'le rappel vient après le rappel doux');
$vu = null;
$d = rpDelais(static function (array $c) use (&$vu) { $vu = $c; return [200, ['delais' => ['doux' => 5, 'rappel' => 12, 'puis' => 10]]]; }, true);
verifie('lus chez Troop (op rappels, le client du socle) : 5 · 12 · 10, source réseau', $d === ['doux' => 5, 'rappel' => 12, 'puis' => 10, 'source' => 'reseau'] && ($vu['op'] ?? '') === 'rappels' && ($vu['client'] ?? '') === 'atelier-by');
verifie('Troop muet : 7 · 14 · 7, source défaut', rpDelais(static fn () => [0, null], true) === $D + ['source' => 'defaut']);
verifie('Troop répond des délais impossibles : 7 · 14 · 7', rpDelais(static fn () => [200, ['delais' => ['doux' => 20, 'rappel' => 10, 'puis' => 7]]], true) === $D + ['source' => 'defaut']);
verifie('Troop en erreur (exception) : 7 · 14 · 7', rpDelais(static function () { throw new RuntimeException('coupé'); }, true)['source'] === 'defaut');

echo "Sans base : les textes\n";
$n0 = $t('2026-12-14 10:00');
$F = [fac(301, '2026-11-30', 120.5, $n0) + ['jours' => 14], fac(302, '2026-12-03', 80.0, $n0) + ['jours' => 11]];
$mag = ['nom' => 'L’Atelier By Gosselies', 'iban' => 'BE71 0961 2345 6769', 'bic' => 'GKCCBEBB'];
[$ob, $tx] = rpTexte('doux', 'email', $F, $mag);
verifie('doux : l’objet, les deux factures, le total, l’IBAN et le BIC, « déjà payé », la signature', $ob === 'Rappel : 2 factures échues' && str_contains($tx, 'facture n° 2026-301 du 16/11/2026, échue le 30/11/2026')
    && str_contains($tx, "Total échu : 200,50\u{00A0}€") && str_contains($tx, 'BE71 0961 2345 6769 (BIC GKCCBEBB)') && str_contains($tx, 'Si vous avez déjà payé, ne tenez pas compte de ce message')
    && str_contains($tx, 'L’équipe de L’Atelier By Gosselies') && str_contains($tx, 'peut-être échappé'), $tx);
[$ob, $tx] = rpTexte('rappel', 'email', [$F[0]], $mag);
verifie('rappel, une facture : son n° dans l’objet, « depuis 14 jours », la communication', $ob === 'Rappel de paiement : facture n° 2026-301' && str_contains($tx, 'échue depuis 14 jours')
    && str_contains($tx, 'le numéro de la facture (2026-301)'), $tx);
[$ob, $tx] = rpTexte('ferme-2', 'email', $F, []);
verifie('ferme, sans fiche du magasin : « Malgré nos précédents rappels », sans IBAN, la boîte à défaut', str_starts_with($ob, 'Dernier rappel') && str_contains($tx, 'Malgré nos précédents rappels')
    && !str_contains($tx, 'IBAN') && str_contains($tx, 'L’équipe de votre magasin'), $tx);
$tous = implode(' ', array_merge(rpTexte('doux', 'email', $F, $mag), rpTexte('rappel', 'email', $F, $mag), rpTexte('ferme-1', 'email', $F, $mag), rpTexte('ferme-1', 'sms', $F, $mag)));
verifie('jamais de remise, d’échéancier ni de note de crédit', !preg_match('/remise|échéancier|note de crédit|geste/iu', $tous));
[$ob, $sms] = rpTexte('ferme-1', 'sms', $F, $mag);
verifie('le SMS ferme : le magasin en tête, le total, l’IBAN, deux SMS au plus', $ob === 'SMS' && str_starts_with($sms, 'L’Atelier By Gosselies : malgré nos rappels, 2 factures échues')
    && str_contains($sms, 'IBAN BE71') && mb_strlen($sms) <= RP_SMS_MAX, $sms);
$beaucoup = array_map(static fn ($i) => fac(4000 + $i, '2026-11-01', 10.0, $n0) + ['jours' => 43], range(1, 40));
[, $sms] = rpTexte('ferme-3', 'sms', $beaucoup, $mag);
verifie('quarante factures : le SMS tient en 306 caractères', mb_strlen($sms) <= RP_SMS_MAX, (string) mb_strlen($sms));
$E1 = ent(800, 'a@exemple.test', null, [fac(12, '2026-12-03', 5, $n0), fac(11, '2026-11-30', 5, $n0), fac(13, '2026-12-20', 5, $n0)]);
$ech = rpEchues($E1, [800 => [11 => ['raison' => 'litige', 'jusquau' => null]]], '2026-12-14');
verifie('les factures échues : la plus ancienne d’abord, ni celle à échoir ni la suspendue', array_column($ech, 'id') === [12], json_encode(array_column($ech, 'id')));
verifie('sans suspension : 11 puis 12, et leurs jours', array_column(rpEchues($E1, [], '2026-12-14'), 'jours') === [14, 11]);

if (!$avecBase) {
    echo "\nSans base de test (COCKPIT_DB_NAME=…test…) : le plan, les modes et les envois ne sont pas essayés.\n";
    echo "\n$ok ok, $ko KO\n";
    exit($ko ? 1 : 0);
}

echo "Base de test : le plan, semaine après semaine\n";
rpTables();
foreach (['panel_rappel_agent', 'panel_rappel_suivi', 'panel_rappel_pause'] as $x) { Db::exec('DELETE FROM ' . $x . ' WHERE shop_id IN (?, ?, ?)', ['91', '92', '96']); }
$c = ['nom' => 'L’Atelier By Gosselies', 'adresse' => 'gosselies@exemple.test', 'imap' => '127.0.0.1:1:aucune', 'smtp' => '127.0.0.1:1:aucune', 'mot_de_passe' => 'x'];
$S = '91';
$etats = static fn (string $shop, int $client) => array_map(static fn ($p) => $p['etape'] . ':' . $p['canal'] . ':' . $p['etat'], array_values(rpPas($shop, $client)[$client] ?? []));
// L'entreprise 800 : deux factures échues le 30/11 et le 03/12, un e-mail ; 801 : un téléphone seulement ; 802 : ni l'un ni l'autre.
$E = static fn (int $now) => [
    ent(800, 'compta@cabinet800.test', null, [fac(301, '2026-11-30', 120.5, $now), fac(302, '2026-12-03', 80.0, $now)]),
    ent(801, null, '+32470123456', [fac(311, '2026-11-30', 64.0, $now)]),
    ent(802, null, null, [fac(321, '2026-11-30', 30.0, $now)]),
];
rpModePoser($S, 1, $t('2026-12-06 09:00'));
$n = $t('2026-12-06 10:00');   // J+6
$r = rpPlanifier($S, $c, rpReglage($S), $E($n), $D, $mag, $n);
verifie('J+6 : rien', $r['rappels'] === 0 && !$etats($S, 800), json_encode($r));
$n = $t('2026-12-07 10:00');   // J+7, un lundi
rpPlanifier($S, $c, rpReglage($S), $E($n), $D, $mag, $n);
verifie('J+7 en « Prépare » : le rappel doux par e-mail, à valider', $etats($S, 800) === ['doux:email:a_valider'], json_encode($etats($S, 800)));
$p800 = array_values(rpPas($S, 800)[800])[0];
$i800 = json_decode((string) $p800['info'], true);
verifie('un message pour l’entreprise : la facture échue de 4 jours y est (pas encore au doux, mais échue)', array_column($i800['factures'], 'id') === [301, 302] && $i800['total'] === 200.5 && (int) $p800['ancre'] === 301);
verifie('sans e-mail : le SMS ; ni e-mail ni téléphone : à appeler, compléter la fiche', $etats($S, 801) === ['doux:sms:a_valider'] && $etats($S, 802) === ['appeler::a_valider']
    && str_contains((string) array_values(rpPas($S, 802)[802])[0]['raison'], 'compléter la fiche'));
rpPlanifier($S, $c, rpReglage($S), $E($n), $D, $mag, $n);
rpPlanifier($S, $c, rpReglage($S), $E($n + 3600), $D, $mag, $n + 3600);
verifie('replanifié deux fois : jamais deux fois le même pas', count($etats($S, 800)) === 1 && count($etats($S, 801)) === 1 && count($etats($S, 802)) === 1);
$l = rpLire($S, $n, null, $E($n), $D, $mag);
verifie('la bande : 2 à valider, 1 à appeler, 4 factures échues (294,50 €), le suivi en texte', $l['chiffres']['aValider'] === 2 && $l['chiffres']['aAppeler'] === 1
    && $l['chiffres']['echues']['n'] === 4 && abs($l['chiffres']['echues']['montant'] - 294.5) < 0.001 && ((array) $l['suivi'])['800']['texte'] === 'rappel doux à valider'
    && ((array) $l['suivi'])['800']['ton'] === 'ac', json_encode($l['chiffres']) . json_encode($l['suivi']));
verifie('la bande dit les délais du réseau et les cinq moments', $l['delais']['doux'] === 7 && count($l['moments']) === 5 && str_contains($l['moments'][2]['quand'], 'tous les 7 jours'));

echo "Base de test : envoyer, échouer, écarter\n";
$id801 = (int) array_values(rpPas($S, 801)[801])[0]['id'];
MdSms::$envoyes = [];
$r = rpEcrire($S, $c, ['action' => 'envoyer', 'ids' => [$id801]], $n);
verifie('« Envoyer » un SMS : parti, noté envoyé', !empty($r['ok']) && $etats($S, 801) === ['doux:sms:envoye'] && count(MdSms::$envoyes) === 1 && MdSms::$envoyes[0][0] === '+32470123456', json_encode($r));
$r = rpEcrire($S, $c, ['action' => 'envoyer', 'ids' => [$id801]], $n);
verifie('envoyé deux fois : refusé (409), rien ne repart', isset($r['error']) && count(MdSms::$envoyes) === 1);
$id800 = (int) $p800['id'];
$r = @rpEcrire($S, $c, ['action' => 'envoyer', 'ids' => [$id800], 'textes' => [(string) $id800 => ['objet' => 'Rappel, modifié', 'texte' => 'Bonjour, texte modifié.']]], $n);
$p = array_values(rpPas($S, 800)[800])[0];
verifie('un e-mail que la boîte n’envoie pas : « échec », l’erreur dite, le texte modifié gardé', isset($r['error']) && $p['etat'] === 'echec' && $p['texte'] === 'Bonjour, texte modifié.' && (string) $p['raison'] !== '', json_encode($r));
verifie('la colonne Suivi dit l’échec', str_starts_with(((array) rpLire($S, $n, null, $E($n), $D, $mag)['suivi'])['800']['texte'], 'échec : e-mail'));
$r = rpEcrire('92', $c, ['action' => 'ecarter', 'ids' => [$id800]], $n);
verifie('un autre magasin ne touche pas à ce rappel (404)', isset($r['error']) && array_values(rpPas($S, 800)[800])[0]['etat'] === 'echec');
rpEcrire($S, $c, ['action' => 'ecarter', 'ids' => [$id800]], $n);
rpPlanifier($S, $c, rpReglage($S), $E($n + 7200), $D, $mag, $n + 7200);
verifie('« Écarter » : ce rappel ne part pas, il ne revient pas le même jour', $etats($S, 800) === ['doux:email:annule'], json_encode($etats($S, 800)));
$r = rpEcrire($S, $c, ['action' => 'appele', 'ids' => [(int) array_values(rpPas($S, 802)[802])[0]['id']]], $n);
verifie('« Appelé » : l’appel est fait', !empty($r['ok']) && $etats($S, 802) === ['appeler::fait']);
$r = rpEcrire($S, $c, ['action' => 'appele', 'ids' => [$id801]], $n);
verifie('« Appelé » sur un rappel : refusé', isset($r['error']));

echo "Base de test : J+14, J+21 — le pas suivant, l'e-mail + SMS\n";
$n = $t('2026-12-14 10:00');
rpPlanifier($S, $c, rpReglage($S), $E($n), $D, $mag, $n);
verifie('J+14 : le rappel, à valider', $etats($S, 800) === ['doux:email:annule', 'rappel:email:a_valider'] && $etats($S, 801) === ['doux:sms:envoye', 'rappel:sms:a_valider'], json_encode([$etats($S, 800), $etats($S, 801)]));
$n = $t('2026-12-21 10:00');
rpPlanifier($S, $c, rpReglage($S), $E($n), $D, $mag, $n);
verifie('J+21 sans validation : le rappel est remplacé par le rappel ferme', $etats($S, 800) === ['doux:email:annule', 'rappel:email:annule', 'ferme-1:email:a_valider']
    && str_contains((string) array_values(rpPas($S, 800)[800])[1]['raison'], 'remplacé'), json_encode($etats($S, 800)));
// 800 reçoit un téléphone : le rappel ferme suivant part par e-mail ET par SMS.
$E2 = static fn (int $now) => [ent(800, 'compta@cabinet800.test', '+32471000800', [fac(301, '2026-11-30', 120.5, $now), fac(302, '2026-12-03', 80.0, $now)])] + [1 => $E($now)[1], 2 => $E($now)[2]];
$n = $t('2026-12-28 10:00');
rpPlanifier($S, $c, rpReglage($S), $E2($n), $D, $mag, $n);
verifie('J+28 avec e-mail et téléphone : le 2e rappel ferme par e-mail + SMS', array_slice($etats($S, 800), -2) === ['ferme-2:email:a_valider', 'ferme-2:sms:a_valider'], json_encode($etats($S, 800)));

echo "Base de test : « Relance seul », la fenêtre, le retard, l'appel au troisième rappel\n";
$S = '92';
$E3 = static fn (int $now) => [ent(900, null, '+32470900900', [fac(901, '2026-11-30', 50.0, $now)])];
rpModePoser($S, 2, $t('2026-12-01 09:00'));
$n = $t('2026-12-06 20:00');   // un dimanche soir, J+6 → rien
rpPlanifier($S, $c, rpReglage($S), $E3($n), $D, $mag, $n);
$n = $t('2026-12-07 07:30');   // lundi avant 9 h, J+7
rpPlanifier($S, $c, rpReglage($S), $E3($n), $D, $mag, $n);
$p = array_values(rpPas($S, 900)[900])[0];
verifie('en « Relance seul » : prévu à la prochaine fenêtre (lundi 9 h)', $p['etat'] === 'prevu' && $p['prevu_le'] === '2026-12-07 09:00:00', json_encode($p));
MdSms::$envoyes = [];
verifie('à 7 h 30 : hors fenêtre, rien ne part', isset(rpEnvoyerDus($S, $c, rpReglage($S), $n)['hors fenêtre']) && !MdSms::$envoyes);
$n = $t('2026-12-07 10:00');
$r = rpEnvoyerDus($S, $c, rpReglage($S), $n);
verifie('à 10 h : parti seul', $etats($S, 900) === ['doux:sms:envoye'] && count(MdSms::$envoyes) === 1, json_encode($r));
$n = $t('2026-12-14 10:00'); rpPlanifier($S, $c, rpReglage($S), $E3($n), $D, $mag, $n); rpEnvoyerDus($S, $c, rpReglage($S), $n);
$n = $t('2026-12-21 10:00'); rpPlanifier($S, $c, rpReglage($S), $E3($n), $D, $mag, $n); rpEnvoyerDus($S, $c, rpReglage($S), $n);
rpPlanifier($S, $c, rpReglage($S), $E3($n + 600), $D, $mag, $n + 600);
verifie('trois rappels envoyés sans paiement : « à appeler »', $etats($S, 900) === ['doux:sms:envoye', 'rappel:sms:envoye', 'ferme-1:sms:envoye', 'appeler::a_valider'], json_encode($etats($S, 900)));
verifie('la colonne Suivi : à appeler, 3 rappels sans paiement', ((array) rpLire($S, $n + 600, null, $E3($n + 600), $D, $mag)['suivi'])['900']['texte'] === 'à appeler');
$n = $t('2026-12-28 10:00'); rpPlanifier($S, $c, rpReglage($S), $E3($n), $D, $mag, $n);
verifie('les rappels continuent après « à appeler »', in_array('ferme-2:sms:prevu', $etats($S, 900), true));
Db::exec('UPDATE panel_rappel_suivi SET etat = ? WHERE shop_id = ? AND etape = ?', ['a_valider', $S, 'ferme-2']);
$sv = ((array) rpLire($S, $n, null, $E3($n), $D, $mag)['suivi'])['900'];
verifie('un appel et un rappel attendent : « à appeler » d’abord, le rappel dit dessous', $sv['texte'] === 'à appeler' && str_contains($sv['sous'], 'à valider'), json_encode($sv, JSON_UNESCAPED_UNICODE));
Db::exec('UPDATE panel_rappel_suivi SET etat = ? WHERE shop_id = ? AND etape = ?', ['prevu', $S, 'ferme-2']);
Db::exec('UPDATE panel_rappel_suivi SET prevu_le = ? WHERE shop_id = ? AND etape = ?', ['2026-12-24 09:00:00', $S, 'ferme-2']);
rpEnvoyerDus($S, $c, rpReglage($S), $n);
verifie('prévu il y a plus de 3 jours : ne part plus (le suivant prendra le relais)', in_array('ferme-2:sms:annule', $etats($S, 900), true) && count(MdSms::$envoyes) === 3);
rpModePoser($S, 1, $n);
Db::exec('DELETE FROM panel_rappel_suivi WHERE shop_id = ? AND etape = ?', [$S, 'ferme-2']);
rpPlanifier($S, $c, rpReglage($S), $E3($n), $D, $mag, $n);
verifie('repassé en « Prépare » : le pas dû attend « Envoyer »', in_array('ferme-2:sms:a_valider', $etats($S, 900), true));

echo "Base de test : payé, l'ancre payée, l'entrée à l'allumage\n";
$n = $t('2026-12-29 10:00');
$l = rpLire($S, $n, null, [], $D, $mag);
verifie('l’entreprise n’est plus aux impayés : payé après rappel (1 facture, 50 €)', $l['chiffres']['payes30'] === ['n' => 1, 'montant' => 50.0], json_encode($l['chiffres']['payes30']));
rpPlanifier($S, $c, rpReglage($S), [], $D, $mag, $n);
verifie('… et ce qui attendait s’arrête (payé)', !array_filter($etats($S, 900), static fn ($x) => str_ends_with($x, ':a_valider') || str_ends_with($x, ':prevu')), json_encode($etats($S, 900)));
// 910 : la plus vieille facture (911, échue le 30/11) payée, la 912 (échue le 14/12) reste. Un magasin à part (96) : chaque
// passage ci-dessous ne lit qu'une entreprise, et l'agent arrête à bon droit celles qui ne sont plus aux impayés.
$S = '96';
$E4a = static fn (int $now) => [ent(910, 'compta@910.test', null, [fac(911, '2026-11-30', 40.0, $now), fac(912, '2026-12-14', 60.0, $now)])];
$E4b = static fn (int $now) => [ent(910, 'compta@910.test', null, [fac(912, '2026-12-14', 60.0, $now)])];
$n = $t('2026-12-14 10:00'); rpPlanifier($S, $c, rpReglage($S), $E4a($n), $D, $mag, $n);
$n = $t('2026-12-21 10:00'); rpPlanifier($S, $c, rpReglage($S), $E4b($n), $D, $mag, $n);
verifie('l’ancre payée : son rappel s’arrête, la facture suivante a sa série (doux à J+7)', $etats($S, 910) === ['rappel:email:annule', 'doux:email:a_valider']
    && (int) array_values(rpPas($S, 910)[910])[1]['ancre'] === 912, json_encode($etats($S, 910)));
// 920 : échue depuis 40 jours au premier passage : il entre au pas du retard, sans rattraper doux ni rappel.
$n = $t('2026-12-21 10:00');
rpPlanifier($S, $c, rpReglage($S), [ent(920, 'compta@920.test', null, [fac(921, '2026-11-11', 75.0, $n)])], $D, $mag, $n);
verifie('à l’allumage, 40 jours de retard : le 3e rappel ferme seul (ni doux, ni rappel, ni les fermes d’avant)', $etats($S, 920) === ['ferme-3:email:a_valider'], json_encode($etats($S, 920)));
// 930 : illisible ce passage-ci : rien n'est annulé comme « payé ».
rpPlanifier($S, $c, rpReglage($S), [ent(930, 'c@930.test', null, [fac(931, '2026-12-01', 10.0, $n)])], $D, $mag, $n);
rpPlanifier($S, $c, rpReglage($S), [ent(930, null, null, [], true)], $D, $mag, $n + 60);
verifie('une entreprise illisible n’est pas « payée » : son rappel attend toujours', $etats($S, 930) === ['rappel:email:a_valider'], json_encode($etats($S, 930)));

echo "Base de test : les suspensions\n";
$E5 = static fn (int $now) => [ent(940, 'compta@940.test', null, [fac(941, '2026-11-30', 100.0, $now), fac(942, '2026-12-01', 20.0, $now)])];
$n = $t('2026-12-07 10:00'); rpPlanifier($S, $c, rpReglage($S), $E5($n), $D, $mag, $n);
$r = rpEcrire($S, $c, ['action' => 'suspendre', 'client' => 940, 'raison' => 'paiement'], $n);
verifie('« paiement annoncé » : suspendu 7 jours, le rappel en attente s’arrête', !empty($r['ok']) && $r['fil']['pauses'][0]['jusquau'] === '2026-12-14' && $etats($S, 940) === ['doux:email:annule'], json_encode($r['fil']['pauses'] ?? $r));
rpPlanifier($S, $c, rpReglage($S), $E5($n + 60), $D, $mag, $n + 60);
verifie('suspendue : rien ne se planifie, la colonne dit « suspendu »', $etats($S, 940) === ['doux:email:annule'] && ((array) rpLire($S, $n, null, $E5($n), $D, $mag)['suivi'])['940']['texte'] === 'suspendu');
verifie('une raison inconnue, un jour au-delà de 60 jours : refusés', isset(rpEcrire($S, $c, ['action' => 'suspendre', 'client' => 940, 'raison' => 'remise'], $n)['error'])
    && isset(rpEcrire($S, $c, ['action' => 'suspendre', 'client' => 940, 'raison' => 'paiement', 'jusquau' => '2027-03-01'], $n)['error']));
rpEcrire($S, $c, ['action' => 'lever', 'client' => 940], $n);
rpPlanifier($S, $c, rpReglage($S), $E5($n + 120), $D, $mag, $n + 120);
verifie('la suspension levée : le pas en cours revient', $etats($S, 940) === ['doux:email:a_valider'], json_encode($etats($S, 940)));
rpEcrire($S, $c, ['action' => 'suspendre', 'client' => 940, 'facture' => 942, 'raison' => 'litige'], $n);
rpPlanifier($S, $c, rpReglage($S), $E5($n + 180), $D, $mag, $n + 180);
$p = array_values(rpPas($S, 940)[940]);
$fs = array_column((json_decode((string) $p[count($p) - 1]['info'], true) ?: [])['factures'] ?? [], 'id');
verifie('une facture en litige : le rappel est refait sans elle', $fs === [941] && $etats($S, 940) === ['doux:email:a_valider'], json_encode([$fs, $etats($S, 940)]));
$r = rpEcrire($S, $c, ['action' => 'suspendre', 'client' => 940, 'facture' => 941, 'raison' => 'litige'], $n);
rpPlanifier($S, $c, rpReglage($S), $E5($n + 240), $D, $mag, $n + 240);
verifie('ses deux factures en litige : plus rien à rappeler', !array_filter($etats($S, 940), static fn ($x) => str_ends_with($x, ':a_valider')), json_encode($etats($S, 940)));

echo "Base de test : l'allumage par défaut, l'horloge, l'assistant, le siège\n";
Db::exec('DELETE FROM panel_rappel_agent WHERE shop_id IN (?, ?, ?)', ['93', '94', '95']);
verifie('sans boîte : pas allumé', !rpAllumerParDefaut('93', $n, null) && rpReglage('93')['connu'] === false);
verifie('la boîte reliée, jamais choisi : « Prépare, vous validez »', rpAllumerParDefaut('93', $n, $c) && rpReglage('93')['mode'] === 1);
rpModePoser('94', 0, $n);
verifie('« Éteint » choisi : il le reste', !rpAllumerParDefaut('94', $n, $c) && rpReglage('94')['mode'] === 0);
verifie('le réseau : seuls les magasins jamais choisis, avec une boîte', rpAllumerReseau(['93', '94', '95', '96'], static fn ($s) => $s === '95' ? $c : null, $n) === ['95'] && rpReglage('94')['mode'] === 0);
Db::exec('DELETE FROM panel_rappel_agent WHERE shop_id IN (?, ?, ?)', ['93', '94', '95']);
$n = $t('2026-12-28 10:00');
$af = rpAFaire(91, $n, $E($n), $D);
verifie('les « à faire » de l’assistant : valider les rappels, appeler, vers Factures', count($af) >= 1 && $af[0]['faire'] === 'Valider les rappels de paiement' && $af[0]['vue'] === 'factures:emises:impayes', json_encode($af));
verifie('un magasin qui ne l’a jamais allumé : pas d’« à faire »', rpAFaire(97, $n, [], $D) === []);
$o = rpOutil('impayes_clients', [], 91, $n, $E($n), $D);
$jo = json_encode($o, JSON_UNESCAPED_UNICODE);
verifie('l’outil impayes_clients : l’échu, le mode, ce qui attend le magasin, les entreprises l’échu d’abord, où agir',
    $o['impayes']['echu'] > 0 && $o['rappelsParLeDirecteurFinancier'] === 'Prépare, vous validez' && $o['attendLeMagasin']['rappelsAValider'] >= 1
    && $o['entreprisesUneAUne'][0]['echu'] >= ($o['entreprisesUneAUne'][1]['echu'] ?? 0) && str_contains($o['ouAgir'], 'Impayés des entreprises'), $jo);
verifie('… ni e-mail, ni téléphone, ni texte des messages', !preg_match('/@|\+32|Bonjour|IBAN/u', $jo), $jo);
verifie('… un magasin jamais allumé : ses impayés quand même, « jamais allumé »', rpOutil('impayes_clients', [], 97, $n, $E($n), $D)['rappelsParLeDirecteurFinancier'] === 'jamais allumé dans ce magasin');
verifie('… un autre outil : null', rpOutil('offres_clients', [], 91, $n, $E($n), $D) === null);
$res = rpReseau($n, static fn (int $s) => $s === 91 ? $E($n) : []);
$j = json_encode($res, JSON_UNESCAPED_UNICODE);
// Les magasins du test seuls : une base de test partagée (le banc y garde le magasin 3) en a peut-être d'autres.
$mg = array_values(array_filter($res['magasins'], static fn ($x) => in_array($x['shop'], ['91', '92'], true)));
verifie('le siège : chaque magasin, ses chiffres, ce qui attend', count($mg) === 2 && $mg[0]['shop'] === '91' && $res['reseau']['allumes'] >= 2
    && $mg[0]['attendLeMagasin'] && isset($mg[0]['chiffres']['sansRappel']), $j);
verifie('le siège : ni e-mail, ni téléphone, ni texte des messages', !preg_match('/@|\+32|Bonjour|IBAN/u', $j), $j);
verifie('le journal : les changements de mode et les suspensions', (bool) array_filter($JOURNAL, static fn ($m) => str_contains($m, 'Directeur financier : Éteint → Prépare')) && (bool) array_filter($JOURNAL, static fn ($m) => str_contains($m, 'suspendue (litige)')));

$n = $t('2027-01-04 10:00');   // J+35 : le 3e rappel ferme
$r1 = rpTourner('91', $c, $n, $E($n), $D, $mag);
$r2 = rpTourner('91', $c, $n + 600);
verifie('l’horloge : une lecture de TF Buddy par heure au plus', isset($r1['plan']) && isset($r2['lu à']), json_encode([$r1, $r2]));
verifie('éteint : l’horloge ne fait rien', rpTourner('94', $c, $n, [], $D, $mag) === ['éteint' => true]);
verifie('l’horloge planifie : le rappel ferme du jour attend', in_array('ferme-3:email:a_valider', $etats('91', 800), true), json_encode($etats('91', 800)));
Db::exec('DELETE FROM panel_rappel_agent WHERE shop_id = ?', ['94']);
foreach (['panel_rappel_agent', 'panel_rappel_suivi', 'panel_rappel_pause'] as $x) { Db::exec('DELETE FROM ' . $x . ' WHERE shop_id IN (?, ?, ?)', ['91', '92', '96']); }
echo "\n$ok ok, $ko KO\n";
exit($ko ? 1 : 0);
