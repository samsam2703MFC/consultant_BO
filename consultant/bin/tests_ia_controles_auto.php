#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du contrôle IA automatique (src/ia_controles_auto.php, 28/11/2026) — base SQLite en mémoire ; la liste des
 * tâches (ep_pwa_tasks), la proposition de l'IA (ep_ia_note) et l'envoi des SMS en doublures.
 *
 *   php consultant/bin/tests_ia_controles_auto.php
 *
 * Hors des heures, coupé ou sans clé : rien n'est lu. Seules les photos à contrôler sans proposition passent à
 * l'IA ; un échec se retente trois fois en tout, « aucune photo » jamais. Le SMS part quand la file est vide, avec
 * les comptes de tous les passages depuis le précédent ; un passage sans nouveauté n'envoie rien. La veille passe
 * au premier passage du jour, puis plus. Une photo rendue entre deux passages passe au suivant, avec son SMS. Sans clé
 * (503), le passage s'arrête et n'envoie rien.
 */
ob_start();
$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

final class Db {
  static ?PDO $p = null;
  static function pdo(): PDO { if (!self::$p) { self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); } return self::$p; }
  static function fx(string $q): string { return (string) preg_replace('/\)\s*ENGINE=InnoDB[^;]*$/', ')', $q); }
  static function exec(string $q, array $a = []): int { $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->rowCount(); }
  static function rows(string $q, array $a = []): array { $s = self::pdo()->prepare($q); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC); }
  static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}
// Les réglages en mémoire.
$GLOBALS['S'] = [
    'signalement' => ['seuil' => 4, 'niveaux' => [['n' => 5, 'nom' => 'Exemplaire'], ['n' => 4, 'nom' => 'Conforme'],
        ['n' => 3, 'nom' => 'Non conforme — mineur'], ['n' => 2, 'nom' => 'Non conforme — majeur'], ['n' => 1, 'nom' => 'Non conforme — critique']]],
    'anthropic' => ['cle' => 'cle-essai'],
    'visitesJeton' => 'jeton-essai',
    'helpdeskSms' => ['actif' => true, 'destinataires' => [['nom' => 'Sam', 'tel' => '+32470000001'], ['nom' => 'Pierre', 'tel' => '+32470000002']]],
];
function setting(string $k, $d = null) { return array_key_exists($k, $GLOBALS['S']) ? $GLOBALS['S'][$k] : $d; }
function settingEcrire(string $k, $v): void { $GLOBALS['S'][$k] = json_decode((string) json_encode($v), true); }
function body(): array { return $GLOBALS['BODY'] ?? []; }
function journalAdd(...$a): void { $GLOBALS['JOURNAL'][] = $a[3] ?? ''; }
/** La doublure de /pwa/tasks : la journée préparée par le test, et le compte des lectures. */
function ep_pwa_tasks(): array
{
    $d = (string) ($_GET['date'] ?? '');
    $GLOBALS['LECTURES'][] = $d;
    return $GLOBALS['PT'][$d] ?? ['date' => $d, 'shops' => []];
}
/** La doublure de la proposition : par tâche, ce que le test prépare (par défaut : conforme). */
function ep_ia_note(): array
{
    $t = (string) ($_GET['task'] ?? '');
    $GLOBALS['APPELS'][] = ($_GET['date'] ?? '') . '|' . ($_GET['shop'] ?? '') . '|' . $t;
    $n = $GLOBALS['IA'][$t] ?? 4;
    if (is_array($n)) { return $n; }
    return ['etat' => 'ok', 'niveau' => $n, 'confiance' => $t === '903' ? 'faible' : 'haute', 'constats' => ['vu'], 'commentaire' => 'c',
        'motif' => null, 'modele' => 'modele-essai', 'tache' => 'Photo du comptoir - Tartes', 'rayon' => 'tartes', 'leconsVues' => 0];
}
function smsFournisseur(): ?string { return $GLOBALS['SMS_ON'] ? 'smsapi' : null; }
function smsNorme(?string $b): ?string { $n = preg_replace('/[^\d+]/', '', (string) $b); return preg_match('/^\+\d{8,15}$/', (string) $n) ? $n : null; }
function smsLisible(?string $e): string { return (string) $e; }
function smsPartir(string $num, string $texte): array { $GLOBALS['SMS'][] = [$num, $texte]; return ['ok' => true, 'a' => $num, 'erreur' => null, 'via' => 'smsapi']; }
$GLOBALS['SMS_ON'] = true;

require __DIR__ . '/../src/rayons_photos.php';
require __DIR__ . '/../../shared/src/anthropic.php';
require __DIR__ . '/../src/ia_assistant.php';
require __DIR__ . '/../src/helpdesk.php';
require __DIR__ . '/../src/ia_controles_auto.php';

$tache = static fn (int $id, array $x = []) => $x + ['taskId' => (string) $id, 'tache' => 'Photo du comptoir - Tartes', 'note' => null,
    'valide' => false, 'statut' => 'aControler', 'photo' => true];
$J = '2026-11-28'; $V = '2026-11-27';
$raz = static function (): void { $GLOBALS['APPELS'] = []; $GLOBALS['SMS'] = []; $GLOBALS['LECTURES'] = []; $GLOBALS['JOURNAL'] = []; };

echo "Les heures\n";
$R = ['debut' => '07:00', 'fin' => '22:00'];
verifie('07:01 dans les heures', iacaDansLesHeures($R, "$J 07:01"));
verifie('22:00 dans les heures (le dernier passage)', iacaDansLesHeures($R, "$J 22:00"));
verifie('22:31 et 06:31 hors des heures', !iacaDansLesHeures($R, "$J 22:31") && !iacaDansLesHeures($R, "$J 06:31"));
verifie('une plage de nuit (22:00–06:00)', iacaDansLesHeures(['debut' => '22:00', 'fin' => '06:00'], "$J 23:31") && !iacaDansLesHeures(['debut' => '22:00', 'fin' => '06:00'], "$J 12:01"));

echo "Ce qui passe à l'IA\n";
$pt = ['shops' => [['shopId' => '4', 'shop' => "L'Atelier by - Ixelles", 'taches' => [
    $tache(1), $tache(2, ['note' => 4, 'valide' => true, 'statut' => 'notee']), $tache(3, ['statut' => 'sansPhoto', 'photo' => false]),
    $tache(4, ['statut' => 'nonRendue', 'photo' => false]), $tache(5), $tache(6), $tache(7), $tache(8)]]]];
$deja = ['4|5' => ['niveau' => 3, 'note_finale' => null, 'motif' => null], '4|6' => ['niveau' => null, 'note_finale' => null, 'motif' => 'réponse coupée'],
    '4|7' => ['niveau' => null, 'note_finale' => null, 'motif' => 'aucune photo sur cette tâche — il n\'y a rien à évaluer'],
    '4|8' => ['niveau' => null, 'note_finale' => null, 'motif' => 'réponse coupée']];
$af = array_column(iacaAFaire($pt, $deja, ["$J|4|8" => 3], $J), 'taskId');
verifie('à contrôler sans proposition : oui ; notée, sans photo, non rendue, déjà proposée : non', in_array(1, $af, true) && !array_intersect([2, 3, 4, 5], $af), json_encode($af));
verifie('un échec se retente ; « aucune photo » jamais ; plus après trois essais', in_array(6, $af, true) && !in_array(7, $af, true) && !in_array(8, $af, true), json_encode($af));

echo "Le SMS\n";
$b = iacaBilanVide("$J 14:31");
foreach ([[4, 'Ixelles'], [5, 'Ixelles'], [3, "L'Atelier by - Uccle"], [2, 'Ixelles'], [1, "L'Atelier by - Uccle"], [2, 'Ixelles']] as [$n, $s]) {
    $b = iacaCompter($b, ['niveau' => $n, 'confiance' => 'haute'], $s, 4);
}
$b = iacaCompter($b, ['niveau' => 4, 'confiance' => 'faible'], 'Ixelles', 4);
$b = iacaCompter($b, ['niveau' => null], 'Ixelles', 4);
$t = iacaSmsTexte($b, '14:31');
verifie('les comptes : 8 photos, 2 conformes, 4 écarts, 1 à revoir, 1 sans proposition', $b['photos'] === 8 && $b['conformes'] === 2 && $b['ecarts'] === 4 && $b['revoir'] === 1 && $b['echecs'] === 1, json_encode($b));
verifie('le texte : écarts par magasin, le plus touché d\'abord, nom court', str_contains($t, '4 écarts (Ixelles 2, Uccle 2)') && str_starts_with($t, 'Controle IA 14:31 : 8 photos analysées.'), $t);
verifie('à revoir et sans proposition dits', str_contains($t, '1 à revoir') && str_contains($t, '1 sans proposition'), $t);
verifie('sans lien ; alphabet des SMS (pas de « ô »)', !str_contains($t, 'http') && !str_contains($t, 'ô') && str_contains($t, 'Controle des taches'), $t);
verifie('tient en un ou deux SMS', mb_strlen($t) <= 306, (string) mb_strlen($t));

echo "Un passage\n";
$GLOBALS['PT'] = [$J => ['date' => $J, 'shops' => [
    ['shopId' => '4', 'shop' => "L'Atelier by - Ixelles", 'taches' => [$tache(901), $tache(902), $tache(903)]],
    ['shopId' => '7', 'shop' => "L'Atelier by - Uccle", 'taches' => [$tache(904), $tache(905, ['note' => 5, 'valide' => true, 'statut' => 'notee'])]]]],
    $V => ['date' => $V, 'shops' => [['shopId' => '4', 'shop' => "L'Atelier by - Ixelles", 'taches' => [$tache(801)]]]]];
$GLOBALS['IA'] = ['901' => 4, '902' => 2, '903' => 3, '904' => 5, '801' => 4];
$raz();
$r = iacaPassage("$J 06:31");
verifie('hors des heures : rien n\'est lu', ($r['rien'] ?? '') !== '' && $GLOBALS['LECTURES'] === [] && $GLOBALS['APPELS'] === []);
$GLOBALS['S']['iaControlesAuto'] = ['actif' => false];
$r = iacaPassage("$J 10:01");
verifie('coupé : rien n\'est lu', str_contains((string) ($r['rien'] ?? ''), 'coupé') && $GLOBALS['LECTURES'] === []);
unset($GLOBALS['S']['iaControlesAuto']);
$GLOBALS['S']['anthropic'] = [];
$r = iacaPassage("$J 10:01");
verifie('sans clé Anthropic : rien n\'est lu', str_contains((string) ($r['rien'] ?? ''), 'clé') && $GLOBALS['LECTURES'] === []);
$GLOBALS['S']['anthropic'] = ['cle' => 'cle-essai'];

$raz();
$r = iacaPassage("$J 07:01");
verifie('le premier passage lit la veille puis la journée', $GLOBALS['LECTURES'] === [$V, $J], json_encode($GLOBALS['LECTURES']));
verifie('chaque photo à contrôler passe une fois à l\'IA, la notée non', $GLOBALS['APPELS'] === ["$V|4|801", "$J|4|901", "$J|4|902", "$J|4|903", "$J|7|904"], json_encode($GLOBALS['APPELS']));
verifie('les propositions sont gardées (con_cq_ia)', (int) Db::row('SELECT COUNT(*) n FROM con_cq_ia WHERE niveau IS NOT NULL')['n'] === 5);
verifie('rien n\'est noté : aucune note finale', (int) Db::row('SELECT COUNT(*) n FROM con_cq_ia WHERE note_finale IS NOT NULL')['n'] === 0);
verifie('un SMS, à Sam seul (le réglage du helpdesk, par défaut)', count($GLOBALS['SMS']) === 1 && $GLOBALS['SMS'][0][0] === '+32470000001', json_encode($GLOBALS['SMS']));
$t = $GLOBALS['SMS'][0][1] ?? '';
verifie('le SMS : 5 photos, 3 conformes, 1 écart (Ixelles), 1 à revoir', str_contains($t, '5 photos analysées') && str_contains($t, '3 conformes') && str_contains($t, '1 écart (Ixelles)') && str_contains($t, '1 à revoir'), $t);
verifie('le passage au journal', count($GLOBALS['JOURNAL']) === 1 && str_contains($GLOBALS['JOURNAL'][0], '5 photos') && str_contains($GLOBALS['JOURNAL'][0], 'SMS à Sam'), json_encode($GLOBALS['JOURNAL']));
verifie('l\'état : dernier passage, veille faite', ($GLOBALS['S']['iaControlesAutoEtat']['dernier']['photos'] ?? 0) === 5 && $GLOBALS['S']['iaControlesAutoEtat']['veille'] === $V);

$raz();
$r = iacaPassage("$J 07:31");
verifie('rien de nouveau : la veille n\'est plus lue, aucun appel, aucun SMS', $GLOBALS['LECTURES'] === [$J] && $GLOBALS['APPELS'] === [] && $GLOBALS['SMS'] === [] && $r['photos'] === 0, json_encode([$GLOBALS['LECTURES'], $r]));
verifie('un passage sans nouveauté ne va pas au journal', $GLOBALS['JOURNAL'] === []);

echo "Une photo rendue entre deux passages\n";
// 05/12/2026 : les comptoirs de l'après-midi. La tâche est « non rendue » le matin ; sa photo arrive, le passage suivant la prend.
$GLOBALS['PT'][$J]['shops'][0]['taches'][] = $tache(912, ['statut' => 'nonRendue', 'photo' => false]);
$GLOBALS['IA']['912'] = 5;
$raz();
$r = iacaPassage("$J 07:40");
verifie('pas encore rendue : rien ne passe à l\'IA, aucun SMS', $GLOBALS['APPELS'] === [] && $GLOBALS['SMS'] === [] && $r['photos'] === 0, json_encode($GLOBALS['APPELS']));
$i912 = count($GLOBALS['PT'][$J]['shops'][0]['taches']) - 1;
$GLOBALS['PT'][$J]['shops'][0]['taches'][$i912] = $tache(912);
$raz();
$r = iacaPassage("$J 07:50");
verifie('la photo rendue depuis passe au passage suivant, elle seule', $GLOBALS['APPELS'] === ["$J|4|912"] && $r['photos'] === 1 && $r['reste'] === 0, json_encode($GLOBALS['APPELS']));
verifie('et un nouveau SMS le dit (1 photo analysée)', count($GLOBALS['SMS']) === 1 && str_contains($GLOBALS['SMS'][0][1] ?? '', '1 photo analysée'), json_encode($GLOBALS['SMS']));

echo "La file qui ne tient pas en un passage\n";
$GLOBALS['PT'][$J]['shops'][1]['taches'][] = $tache(906);
$GLOBALS['PT'][$J]['shops'][1]['taches'][] = $tache(907);
$GLOBALS['IA']['906'] = 1; $GLOBALS['IA']['907'] = 4;
$raz();
$r = iacaPassage("$J 08:01", false, 0);
verifie('budget épuisé : une photo passe, la suite attend', $GLOBALS['APPELS'] === ["$J|7|906"] && $r['reste'] === 1, json_encode([$GLOBALS['APPELS'], $r['reste'] ?? null]));
verifie('pas de SMS tant que la file n\'est pas vide', $GLOBALS['SMS'] === []);
$raz();
$r = iacaPassage("$J 08:31");
verifie('le passage suivant prend la suite', $GLOBALS['APPELS'] === ["$J|7|907"] && $r['reste'] === 0, json_encode($GLOBALS['APPELS']));
$t = $GLOBALS['SMS'][0][1] ?? '';
verifie('le SMS compte les deux passages (2 photos, 1 écart à Uccle)', count($GLOBALS['SMS']) === 1 && str_contains($t, '2 photos analysées') && str_contains($t, '1 écart (Uccle)'), $t);

echo "Les échecs\n";
$GLOBALS['PT'][$J]['shops'][0]['taches'][] = $tache(908);
$GLOBALS['PT'][$J]['shops'][0]['taches'][] = $tache(909);
$GLOBALS['IA']['908'] = ['etat' => 'attente', 'niveau' => null, 'motif' => 'réponse coupée par la limite de jetons', 'modele' => 'm', 'tache' => 'T', 'rayon' => null];
$GLOBALS['IA']['909'] = ['etat' => 'attente', 'niveau' => null, 'motif' => 'aucune photo sur cette tâche — il n\'y a rien à évaluer', 'modele' => 'm', 'tache' => 'T', 'rayon' => null];
$n908 = 0;
foreach (['09:01', '09:31', '10:01', '10:31'] as $h) {
    $raz(); iacaPassage("$J $h");
    $n908 += count(array_filter($GLOBALS['APPELS'], static fn ($a) => str_ends_with($a, '|908')));
    if ($h === '09:01') {
        $t = $GLOBALS['SMS'][0][1] ?? '';
        verifie('un échec se dit dans le SMS', str_contains($t, '2 sans proposition'), $t);
    }
}
verifie('un échec se retente, trois essais en tout', $n908 === 3, (string) $n908);
verifie('« aucune photo » ne se retente pas', count(Db::rows('SELECT 1 FROM con_cq_ia WHERE task_id = 909')) === 1);

echo "Sans clé au serveur (503)\n";
$GLOBALS['PT'][$J]['shops'][0]['taches'][] = $tache(910);
$GLOBALS['PT'][$J]['shops'][0]['taches'][] = $tache(911);
$GLOBALS['IA']['910'] = ['etat' => 'attente', 'niveau' => null, 'motif' => 'manque API — aucune clé Anthropic enregistrée'];
$raz();
$r = iacaPassage("$J 11:01");
verifie('le passage s\'arrête à la première photo, sans SMS, et le dit', $GLOBALS['APPELS'] === ["$J|4|910"] && $GLOBALS['SMS'] === [] && str_contains((string) ($r['erreur'] ?? ''), 'manque API'), json_encode([$GLOBALS['APPELS'], $r]));
verifie('la photo sans clé n\'est pas gardée en échec', Db::row('SELECT 1 FROM con_cq_ia WHERE task_id = 910') === null);
unset($GLOBALS['IA']['910']);
$GLOBALS['IA']['911'] = 4;

echo "Le réglage\n";
$GLOBALS['S']['iaControlesAuto'] = ['sms' => false];
$raz();
$r = iacaPassage("$J 11:31");
verifie('SMS coupé : les photos passent, aucun SMS', count($GLOBALS['APPELS']) === 2 && $GLOBALS['SMS'] === [] && ($r['sms']['motif'] ?? '') === 'SMS coupé', json_encode($r['sms'] ?? null));
unset($GLOBALS['S']['iaControlesAuto']);

$put = static function (array $b): array { $GLOBALS['BODY'] = $b; http_response_code(200); return wr_ia_controles_auto(); };
$r = $put(['debut' => '7h']);
verifie('une heure illisible est refusée', ($r['ok'] ?? true) === false && http_response_code() === 422);
$r = $put(['destinataires' => [['nom' => 'Sam', 'tel' => 'pas un numéro']]]);
verifie('un numéro illisible est refusé', ($r['ok'] ?? true) === false && str_contains((string) $r['error'], 'Numéro illisible'));
$r = $put(['actif' => true, 'debut' => '06:30', 'fin' => '21:30', 'sms' => true]);
verifie('sans liste : Sam du helpdesk, par défaut', ($r['ok'] ?? false) && $r['destinatairesDefaut'] === true && array_column($r['destinataires'], 'nom') === ['Sam'] && $r['debut'] === '06:30');
$r = $put(['destinataires' => [['nom' => 'Sam', 'tel' => '+32470000009'], ['nom' => '', 'tel' => '']]]);
verifie('une liste enregistrée remplace le défaut (ligne vide écartée)', $r['destinatairesDefaut'] === false && count($r['destinataires']) === 1 && $r['destinataires'][0]['tel'] === '+32470000009');
$r = $put(['fin' => '22:00']);
verifie('changer l\'heure garde la liste', $r['fin'] === '22:00' && $r['destinataires'][0]['tel'] === '+32470000009' && $r['debut'] === '06:30');
verifie('le réglage au journal', str_contains((string) end($GLOBALS['JOURNAL']), 'de 06:30 à 22:00'));

echo "L'horloge\n";
$_GET = ['jeton' => 'faux'];
$r = ep_ia_controles_cron();
verifie('un mauvais jeton : 403', http_response_code() === 403 && ($r['error'] ?? '') === 'jeton invalide');
http_response_code(200);
$_GET = ['jeton' => 'jeton-essai'];
$r = ep_ia_controles_cron();
verifie('le bon jeton : un passage (ok)', ($r['ok'] ?? false) === true && http_response_code() === 200, json_encode($r));

ob_end_flush();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
