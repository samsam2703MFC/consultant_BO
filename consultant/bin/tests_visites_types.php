#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Les types de visite : le mode (sur place, visio, au choix), le rapport automatique, et l'écriture qui ne perd rien.
 *
 *   php consultant/bin/tests_visites_types.php
 *
 * Ce qui doit rester vrai : un type livré est sur place, sans rapport automatique ; le mode et le rapport automatique
 * se gardent ; une visio inopinée est refusée sans rien écrire ; un type envoyé sans checklist ni tâches garde les
 * siennes ; un type dupliqué reprend celles de sa source ; un type omis de l'envoi est refusé.
 */

// En ligne de commande, http_response_code() ne pose le code que si aucune sortie n'est encore partie : on retient donc
// toute la sortie du banc (elle sort à la fin) pour pouvoir relire le 422 d'un refus.
ob_start();
// Le seul avertissement avalé est celui de http_response_code() ; tout autre avertissement reste visible.
set_error_handler(static fn (int $n, string $m): bool => str_contains($m, 'http_response_code'), E_WARNING);

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// --- doublures : une base SQLite, le corps de la requête, le journal, aucun envoi -------------------------
final class Db
{
    public static ?PDO $p = null;
    public static function pdo(): PDO
    {
        if (!self::$p) { self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
        return self::$p;
    }
    // Le SQL MySQL du schéma, ramené à SQLite (comme tests_visites_remise.php).
    public static function fx(string $q): string
    {
        $q = str_replace('INT AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $q);
        $q = (string) preg_replace('/,\s*(UNIQUE )?KEY \w+ \([^)]*\)/', '', $q);
        $q = (string) preg_replace('/ AFTER \w+/', '', $q);
        if (str_contains($q, ' ON DUPLICATE KEY UPDATE value = VALUES(value)')) { $q = str_replace(['INSERT INTO', ' ON DUPLICATE KEY UPDATE value = VALUES(value)'], ['INSERT OR REPLACE INTO', ''], $q); }
        if (str_contains($q, ' ON DUPLICATE KEY UPDATE value = value')) { $q = str_replace(['INSERT INTO', ' ON DUPLICATE KEY UPDATE value = value'], ['INSERT OR IGNORE INTO', ''], $q); }
        return (string) preg_replace('/\)\s*ENGINE=.*$/s', ')', $q);
    }
    public static function exec(string $q, array $a = []): int { $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->rowCount(); }
    public static function rows(string $q, array $a = []): array { $s = self::pdo()->prepare($q); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC); }
    public static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}
function body(): array { return $GLOBALS['corps'] ?? []; }
function setting(string $k, mixed $d = null): mixed
{
    $r = Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', [$k]);
    return $r === null ? $d : json_decode((string) $r['value'], true);
}
function journalAdd(string $actor, string $kind, ?string $project, string $message): void {}
// Rien ne doit partir : le suivi n'est pas chargé ; vcApresChangement et vcInviter (visites_cadre.php) ne sont pas appelés par l'écriture des types.
$ENVOIS = 0;
function suApresChangement(array $avant, array $apres): ?array { $GLOBALS['ENVOIS']++; return null; }
// Les magasins et les consultants viennent de l'ERP : ici, un magasin ouvert, aucun consultant.
function ep_stores(): array { return [['id' => 's1', 'nom' => 'Atelier - Test', 'status' => 'Ouvert', 'zone' => 'Bruxelles']]; }
function ep_consultants(): array { return []; }
function rapBaseUrl(): string { return 'https://cockpit.test'; }

require __DIR__ . '/../src/visites.php';
require __DIR__ . '/../src/visites_questions.php';
require __DIR__ . '/../src/visites_cadre.php';
Db::exec('CREATE TABLE ceo_app_setting (k TEXT PRIMARY KEY, value TEXT)');
ensureVisites();

/** Aide du banc : tous les types tels que l'écran les renvoie, avec des changements, avec ou sans checklist ni tâches. */
function tousLesTypes(array $changes, bool $sansChecklist = false): array
{
    $out = [];
    foreach (vcTypes() as $t) {
        $x = array_merge(array_intersect_key($t, array_flip(['code', 'nom', 'duree', 'profil', 'actif', 'dynamique', 'annoncee', 'mode', 'rapportAuto', 'checklist', 'taches'])), $changes[$t['code']] ?? []);
        if ($sansChecklist) { unset($x['checklist'], $x['taches']); }
        $out[] = $x;
    }
    return $out;
}
function envoie(array $types): array { http_response_code(200); $GLOBALS['corps'] = ['types' => $types]; return wr_visites_cadre_put(); }

echo "Le mode et le rapport automatique\n";
verifie('un type livré est sur place, sans rapport automatique', vcType('reguliere')['mode'] === 'sur_place' && vcType('reguliere')['rapportAuto'] === false);
verifie('les types courts les portent aussi', array_filter(vcTypesCourts(), static fn ($t) => !isset($t['mode']) || !is_bool($t['rapportAuto'])) === []);
envoie(tousLesTypes(['bilan' => ['mode' => 'au_choix', 'rapportAuto' => true]]));
verifie('le mode et le rapport automatique sont gardés', vcType('bilan')['mode'] === 'au_choix' && vcType('bilan')['rapportAuto'] === true);
verifie('un mode inconnu devient sur place', vcModeNormalise('teams') === 'sur_place');
verifie('le formulaire du helpdesk : oui par défaut, dans les types courts aussi', vcType('bilan')['formulaireHelpdesk'] === true
    && array_filter(vcTypesCourts(), static fn ($t) => !is_bool($t['formulaireHelpdesk'] ?? null)) === []);
envoie(tousLesTypes(['bilan' => ['formulaireHelpdesk' => false]]));
verifie('le formulaire du helpdesk : Non est gardé', vcType('bilan')['formulaireHelpdesk'] === false);
envoie(tousLesTypes(['bilan' => ['nom' => 'Bilan trimestriel']]));
verifie('un envoi sans le réglage (onglet ouvert avant) le garde', vcType('bilan')['formulaireHelpdesk'] === false);
envoie(tousLesTypes(['bilan' => ['formulaireHelpdesk' => true]]));
$r = envoie(tousLesTypes(['msp' => ['mode' => 'visio', 'annoncee' => false]]));
verifie('une visio inopinée est refusée', http_response_code() === 422 && ($r['error'] ?? '') === 'Une visio est toujours annoncée : ' . vcType('msp')['nom']);
verifie('rien n’est écrit après un refus', vcType('msp')['mode'] === 'sur_place');

echo "L'écriture qui ne perd rien\n";
$avant = vcType('production')['checklist']; $nbAvant = vcType('production')['nbTaches'];
envoie(tousLesTypes(['production' => ['nom' => 'Production du matin']], sansChecklist: true));
verifie('un type sans checklist garde la sienne', vcType('production')['checklist'] == $avant && vcType('production')['nom'] === 'Production du matin');
verifie('un type sans tâches garde les siennes', vcType('production')['nbTaches'] === $nbAvant && $nbAvant > 0, (string) vcType('production')['nbTaches']);
envoie(array_merge(tousLesTypes([]), [['code' => 'flash_test', 'nom' => 'Flash', 'duree' => 30, 'copieDe' => 'production']]));
verifie('un type dupliqué reprend la checklist de sa source', vcType('flash_test') !== null && vcType('flash_test')['checklist'] == vcType('production')['checklist'] && vcType('flash_test')['nbTaches'] === vcType('production')['nbTaches']);
$r = envoie(array_values(array_filter(tousLesTypes([]), static fn ($t) => $t['code'] !== 'flash_test')));
verifie('un type omis est refusé', http_response_code() === 422 && str_contains($r['error'] ?? '', 'flash_test'));
verifie('rien n’est écrit après l’omission', vcType('flash_test') !== null);

echo "Un refus n'écrit rien\n";
$reglesAvant = [setting('visitesChecklist'), setting('visitesTypes'), setting('visitesProfils'), setting('visitesConsultantProfil')];
$clModifiee = [['id' => 'produit', 'nom' => 'Produit modifié', 'points' => [['id' => 'x1', 'nom' => 'Point neuf']]]];
$GLOBALS['corps'] = ['profils' => [['code' => 'nouveau', 'nom' => 'Nouveau']], 'consultantProfil' => ['c1' => 'nouveau'],
    'types' => tousLesTypes(['reguliere' => ['checklist' => $clModifiee], 'msp' => ['mode' => 'visio', 'annoncee' => false]])];
http_response_code(200); $r = wr_visites_cadre_put();
verifie('la régulière modifiée avec une visio inopinée : refus', http_response_code() === 422 && isset($r['error']));
verifie('ni la checklist, ni les types, ni les profils ne bougent', $reglesAvant === [setting('visitesChecklist'), setting('visitesTypes'), setting('visitesProfils'), setting('visitesConsultantProfil')]);
$GLOBALS['corps'] = ['profils' => [['code' => 'nouveau', 'nom' => 'Nouveau']],
    'types' => array_values(array_filter(tousLesTypes(['reguliere' => ['checklist' => $clModifiee]]), static fn ($t) => $t['code'] !== 'flash_test'))];
http_response_code(200); $r = wr_visites_cadre_put();
verifie('la régulière modifiée avec un type omis : refus, rien d’écrit', http_response_code() === 422
    && $reglesAvant === [setting('visitesChecklist'), setting('visitesTypes'), setting('visitesProfils'), setting('visitesConsultantProfil')]);

verifie('personne n’est prévenu', $ENVOIS === 0);

echo "La visite porte son mode, son lien de visio et sa checklist gelée\n";
/** Aides du banc : POST /visites avec un corps minimal, PUT /visites/{id}, la ligne lue en base, le réglage de la checklist régulière. */
function postVisite(array $b): array { http_response_code(200); $GLOBALS['corps'] = $b + ['shop' => 's1', 'prevu_le' => '2026-12-20']; return wr_visites_post(); }
function putVisite(int $id, array $b): array { http_response_code(200); $GLOBALS['corps'] = $b; return wr_visites_put((string) $id); }
function ligne(int $id): array { return viVisiteLigne(Db::row('SELECT * FROM con_visite WHERE id = ?', [$id])); }
function reglerChecklistReguliere(bool $ajouterUnPoint): array
{
    $cl = vcType('reguliere')['checklist'];
    if ($ajouterUnPoint) { $cl[0]['points'][] = ['id' => 'neuf', 'ref' => 'neuf', 'libelle' => 'Point neuf', 'nom' => 'Point neuf']; }
    return envoie(tousLesTypes(['reguliere' => ['checklist' => $cl]]));
}
$r = postVisite(['type' => 'reguliere']);
verifie('une visite créée est sur place, sans lien', $r['visite']['mode'] === 'sur_place' && $r['visite']['visioLien'] === null);
verifie('sa checklist est gelée', count($r['visite']['checklist']) === count(vcType('reguliere')['checklist']));
$r = postVisite(['type' => 'bilan', 'mode' => 'visio', 'visio_lien' => ' https://meet.google.com/abc-defg-hij ']);
verifie('au choix : la visio demandée est gardée, le lien nettoyé', $r['visite']['mode'] === 'visio' && $r['visite']['visioLien'] === 'https://meet.google.com/abc-defg-hij');
$r = postVisite(['type' => 'bilan', 'mode' => 'visio', 'annoncee' => false]);
verifie('une visio inopinée est refusée', http_response_code() === 422 && ($r['error'] ?? '') === 'Une visio est toujours annoncée');
foreach (['javascript:alert(1)', 'meet.google.com/abc', 'https://x.test/' . str_repeat('a', 600)] as $mauvais) {
    $r = postVisite(['type' => 'bilan', 'mode' => 'visio', 'visio_lien' => $mauvais]);
    verifie('lien refusé : ' . substr($mauvais, 0, 20), http_response_code() === 422 && ($r['error'] ?? '') === 'Lien de visio invalide');
}
$r = postVisite(['type' => 'bilan', 'mode' => 'sur_place', 'visio_lien' => 'https://meet.google.com/abc']);
verifie('hors visio, le lien n’est pas gardé', $r['visite']['mode'] === 'sur_place' && $r['visite']['visioLien'] === null);
$r = postVisite(['type' => 'reguliere', 'mode' => 'visio']);
verifie('un type sur place ignore la visio demandée', $r['visite']['mode'] === 'sur_place');
$r = postVisite(['type' => 'suivi']);
verifie('un type dynamique ne gèle rien', $r['visite']['checklist'] === null);
$cree = postVisite(['type' => 'reguliere'])['visite'];
$id = $cree['id'];
reglerChecklistReguliere(ajouterUnPoint: true);
verifie('le type a bien changé', vcNbPoints(vcType('reguliere')['checklist']) === vcNbPoints($cree['checklist']) + 1);
verifie('modifier le type ne change pas une visite déjà créée', viChecklistVisite(Db::row('SELECT * FROM con_visite WHERE id = ?', [$id])) == $cree['checklist']);
putVisite($id, ['type' => 'production']);
verifie('changer le type avant la visite regèle la checklist', ligne($id)['checklist'] == vcType('production')['checklist']);
putVisite($id, ['statut' => 'en_cours']); putVisite($id, ['type' => 'hygiene']);
verifie('une visite commencée garde sa checklist', ligne($id)['checklist'] == vcType('production')['checklist']);
$v = postVisite(['type' => 'bilan', 'mode' => 'visio', 'visio_lien' => 'https://meet.google.com/abc'])['visite'];
$r = putVisite($v['id'], ['annoncee' => false]);
verifie('passer une visio en inopinée est refusé', http_response_code() === 422 && ($r['error'] ?? '') === 'Une visio est toujours annoncée' && ligne($v['id'])['mode'] === 'visio');
$seq = static fn (int $i): int => (int) Db::row('SELECT ics_seq FROM con_visite WHERE id = ?', [$i])['ics_seq'];
$s0 = $seq((int) $v['id']); $e0 = $GLOBALS['ENVOIS'];
putVisite($v['id'], ['visio_lien' => 'https://meet.google.com/xyz']);
verifie('changer le lien met l’invitation à jour et passe au franchisé', $seq((int) $v['id']) === $s0 + 1 && $GLOBALS['ENVOIS'] === $e0 + 1);
putVisite($v['id'], ['visio_lien' => 'https://meet.google.com/xyz']);
verifie('un lien inchangé ne la remet pas à jour', $seq((int) $v['id']) === $s0 + 1);
$r = putVisite($v['id'], ['visio_lien' => 'ftp://x']);
verifie('un lien invalide est refusé à la modification', http_response_code() === 422 && ($r['error'] ?? '') === 'Lien de visio invalide');
$s1 = $seq((int) $v['id']);
putVisite($v['id'], ['mode' => 'sur_place']);
verifie('changer le mode met l’invitation à jour', $seq((int) $v['id']) === $s1 + 1);
verifie('repasser sur place efface le lien', ligne($v['id'])['mode'] === 'sur_place' && ligne($v['id'])['visioLien'] === null);
$avantSuivi = postVisite(['type' => 'reguliere'])['visite']['id'];
putVisite($avantSuivi, ['type' => 'suivi']);
verifie('un type dynamique regèle à vide (avant la visite)', ligne($avantSuivi)['checklist'] === null);
verifie('viVisioLien : vide = null', viVisioLien('  ') === null && viVisioLien(null) === null);
verifie('viModeVisite : une inopinée au choix est sur place', viModeVisite(['mode' => 'au_choix'], 'sur_place', false) === 'sur_place' && viModeVisite(['mode' => 'au_choix'], null, false) === 'sur_place');
verifie('viModeVisite : un type visio est visio', viModeVisite(['mode' => 'visio'], null, true) === 'visio');
verifie('vcChecklistAGeler : null pour un type dynamique', vcChecklistAGeler(['dynamique' => 'plans', 'checklist' => [['id' => 'x']]]) === null);


echo "La réunion opérationnelle visio (18/12/2026)\n";
$rv = vcType('reunion_visio');
$pts = $rv ? array_merge(...array_map(static fn ($m) => $m['points'], $rv['checklist'])) : [];
verifie('le type livré : visio, 45 min, annoncée, sans rapport automatique, formulaire du helpdesk à Oui', $rv !== null && $rv['mode'] === 'visio' && $rv['duree'] === 45
    && $rv['annoncee'] === true && $rv['rapportAuto'] === false && $rv['formulaireHelpdesk'] === true && $rv['actif'] === true && vcTypeErreur($rv) === null);
verifie('ses 10 questions en 4 modules (3, 3, 3, 1), aux codes de 12 caractères au plus', array_map(static fn ($m) => $m['id'], $rv['checklist'] ?? []) === ['rv_problemes', 'rv_operation', 'rv_moral', 'rv_solutions'] && array_map(static fn ($m) => count($m['points']), $rv['checklist'] ?? []) === [3, 3, 3, 1] && count($pts) === 10 && $rv['points'] === 10);
verifie('… en texte libre, hors du score, sans photo, en néerlandais aussi', array_filter($pts, static fn ($p) => $p['type'] !== 'texte' || $p['score'] !== false || $p['photo'] !== false || trim((string) ($p['libelle_nl'] ?? '')) === '') === []);
verifie('… mot pour mot, la première et la dernière', $pts[0]['libelle'] === 'Quels sont les problèmes que tu veux régler aujourd’hui, du plus urgent au moins urgent ?'
    && $pts[9]['libelle'] === 'Qu’est-ce qui te soulagerait le plus d’ici le prochain point, et qu’est-ce que je fais concrètement pour t’aider ?');
verifie('… des références à elles, uniques', count(array_unique(array_column($pts, 'ref'))) === 10 && array_filter($pts, static fn ($p) => !str_starts_with($p['ref'], 'rov_')) === []);
verifie('ses 6 tâches : 2 avant, 2 pendant, 2 après', $rv['nbTaches'] === 6 && array_count_values(array_column($rv['taches'], 'quand')) === ['avant' => 2, 'pendant' => 2, 'apres' => 2]);
verifie('elle se gèle dans la visite à sa création', vcChecklistAGeler($rv) === $rv['checklist']);

echo "Le cadre par semaine\n";
verifie('les semaines d’un mois : ses lundis', vcSemainesDuMois('2026-12') === 4 && vcSemainesDuMois('2026-11') === 5 && vcSemainesDuMois('2027-03') === 5);
verifie('le rythme écrit', vcRythme(['nb' => 1, 'par' => 'semaine']) === '1 / sem.' && vcRythme(['nb' => 2, 'par' => 'mois']) === '2 / mois' && vcRythme(['nb' => 1, 'par' => 'trimestre']) === '1 / trim.');
$GLOBALS['corps'] = ['cadre' => [['shop' => 's1', 'type' => 'reguliere', 'nb' => 2, 'par' => 'mois']]]; http_response_code(200); wr_visites_cadre_put();
$lv = array_values(array_filter(vcCadreDe('s1'), static fn ($l) => $l['type'] === 'reunion_visio'));
verifie('d’office, 1 par semaine dans chaque magasin', count($lv) === 1 && $lv[0]['nb'] === 1 && $lv[0]['par'] === 'semaine' && $lv[0]['defaut'] === true && $lv[0]['auto'] === false, json_encode($lv));
verifie('la visio ne change pas la visite due : 2 régulières par mois → 15 jours', vcFrequenceJours('s1') === 15, (string) vcFrequenceJours('s1'));
$att = array_values(array_filter(vcAttendu('2026-11'), static fn ($l) => $l['type'] === 'reunion_visio'));
verifie('l’attendu du mois : 1 × 5 semaines en novembre 2026, sur le mois', ($att[0]['attendu'] ?? null) === 5 && $att[0]['du'] === '2026-11-01' && $att[0]['au'] === '2026-11-30' && $att[0]['aPlanifier'] === 5, json_encode($att));
$GLOBALS['corps'] = ['cadre' => [['shop' => 's1', 'type' => 'reguliere', 'nb' => 2, 'par' => 'mois'], ['shop' => 's1', 'type' => 'reunion_visio', 'nb' => 2, 'par' => 'semaine']]]; http_response_code(200); wr_visites_cadre_put();
$lv = array_values(array_filter(vcCadreDe('s1'), static fn ($l) => $l['type'] === 'reunion_visio'));
verifie('le cadre réglé prime : 2 par semaine, plus de ligne d’office', count($lv) === 1 && $lv[0]['nb'] === 2 && $lv[0]['par'] === 'semaine' && empty($lv[0]['defaut']), json_encode($lv));
$att = array_values(array_filter(vcAttendu('2026-12'), static fn ($l) => $l['type'] === 'reunion_visio'));
verifie('… 2 × 4 semaines en décembre 2026', ($att[0]['attendu'] ?? null) === 8, json_encode($att));
$GLOBALS['corps'] = ['cadre' => [['shop' => 's1', 'type' => 'reguliere', 'nb' => 1, 'par' => 'semaine']]]; http_response_code(200); wr_visites_cadre_put();
verifie('une régulière par semaine : la visite due tous les 7 jours', vcFrequenceJours('s1') === 7, (string) vcFrequenceJours('s1'));
envoie(tousLesTypes(['reunion_visio' => ['actif' => false]]));
verifie('le type désactivé ne pose plus rien d’office', array_filter(vcCadre(), static fn ($l) => $l['type'] === 'reunion_visio') === []);
envoie(tousLesTypes(['reunion_visio' => ['actif' => true]]));
verifie('réactivé, il revient', count(array_filter(vcCadre(), static fn ($l) => $l['type'] === 'reunion_visio')) === 1);
$GLOBALS['corps'] = ['cadre' => []]; http_response_code(200); wr_visites_cadre_put();
verifie('sans cadre réglé : la fréquence en jours, et la visio d’office à côté', vcFrequenceJours('s1') === null
    && count(array_filter(vcCadre(), static fn ($l) => $l['type'] === 'reunion_visio' && !empty($l['defaut']))) === 1);


$ics = vcIcsEvenement(['id' => 7, 'shop_id' => '2', 'statut' => 'planifiee', 'prevu_le' => '2026-12-16', 'debut_h' => '09:30', 'duree_min' => 120, 'consultant_nom' => 'Sam V.', 'consultant_id' => 'sam', 'type_code' => 'bilan', 'mode' => 'visio', 'visio_lien' => 'https://meet.google.com/abc-defg-hij?a=1,2;3']);
$plat = str_replace("\r\n ", '', $ics);
verifie('l’invitation d’une visio a le lien pour lieu', str_contains($plat, 'LOCATION:https://meet.google.com/abc-defg-hij?a=1\\,2\\;3'), $plat);
verifie('… et en tête de la description', str_contains($plat, 'DESCRIPTION:Visio : https://meet.google.com/abc-defg-hij?a=1\\,2\\;3\\n'));
verifie('… l’URL reste la fiche de la visite', str_contains($plat, "\r\nURL:") && !str_contains($plat, "\r\nURL:https://meet"));
$ics = vcIcsEvenement(['id' => 8, 'shop_id' => '2', 'statut' => 'planifiee', 'prevu_le' => '2026-12-16', 'debut_h' => '09:30', 'duree_min' => 120, 'consultant_nom' => 'Sam V.', 'consultant_id' => 'sam', 'type_code' => 'bilan', 'mode' => 'sur_place', 'visio_lien' => null]);
verifie('sur place, pas de visio dans l’invitation', !str_contains($ics, 'Visio :') && !str_contains($ics, 'meet.google'));

echo "\n$ok réussi(s), $ko en échec\n";
exit($ko === 0 ? 0 : 1);
