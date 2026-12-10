<?php
declare(strict_types=1);
/* Lot 3, Task 7 : l'étape 5 « Le rapport » rendue par le VRAI code (suRapportVue, wr_suivi_rapport, visites_audio.php) pour
 * reel-rapport.js. Une base SQLite dans un fichier (la même doublure de Db que consultant/bin/tests_visites_rapport_auto.php),
 * gardée entre deux appels : ce qu'un PUT écrit, le GET suivant le relit.
 *
 *   php reel-rapport.php <base.sqlite> init <etat>   la visite 41 (Magasin A, Régulière, faite le 09/12) dans l'état demandé :
 *       brouillon  l'enregistrement transcrit, le brouillon de l'IA relu à moitié (4 champs proposés, 2 validés, 1 à côté),
 *                  deux points de la tablette et deux proposés d'après l'enregistrement (décochés) ;
 *       attente    l'enregistrement reçu, la transcription en cours (dernière tranche il y a 20 minutes) ;
 *       sans       deux échecs d'ElevenLabs : pas de brouillon, à rédiger à la main ;
 *       aucune     une visite sans enregistrement : l'étape 5 d'aujourd'hui.
 *   php reel-rapport.php <base.sqlite> vue           GET /suivi/rapport?visite=41 → la vue (suRapportVue).
 *   php reel-rapport.php <base.sqlite> put           PUT /suivi/rapport/41, le corps JSON sur l'entrée → {code, r}.
 *
 * Sont des EXEMPLES (ceux de la maquette, generer.js) : Magasin A, Consultant A, Franchisé A, les dates et heures, la
 * transcription, le brouillon et les points. Aucun réseau, aucun envoi (Smtp doublé, jamais appelé ici). */

final class Db
{
    public static ?PDO $p = null;
    public static string $fichier = '';
    public static function pdo(): PDO
    {
        if (!self::$p) {
            self::$p = new PDO('sqlite:' . self::$fichier); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$p->sqliteCreateFunction('FIELD', static function (...$a): int { $x = array_shift($a); $i = array_search($x, $a, false); return $i === false ? 0 : $i + 1; });
        }
        return self::$p;
    }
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
$CORPS = [];
function body(): array { return $GLOBALS['CORPS']; }
function setting(string $k, mixed $d = null): mixed
{
    try { $r = Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', [$k]); } catch (Throwable $e) { return $d; }
    return $r === null ? $d : json_decode((string) $r['value'], true);
}
function journalAdd(string $actor, string $kind, ?string $project, string $message): void {}
// `fr` : le franchisé du magasin (l'exploitant de la table des magasins), nom d'exemple.
function ep_stores(): array { return [['id' => '1', 'nom' => 'Atelier - Magasin A', 'status' => 'Ouvert', 'fr' => 'Franchisé A']]; }
function ep_consultants(): array { return [['id' => 'c1', 'nom' => 'Consultant A']]; }
function rapBaseUrl(): string { return 'https://…'; }
final class Smtp
{
    public static ?string $lastError = null;
    public static function configured(): bool { return true; }
    public static function envoyer(string $a, string $sujet, string $html, array $pieces = [], string $texte = '', array $cc = []): bool { return false; }
}

[, $base, $quoi] = $argv + [null, '', ''];
if ($base === '' || $quoi === '') { fwrite(STDERR, "usage : php reel-rapport.php <base.sqlite> init <etat> | vue | put\n"); exit(2); }
if ($quoi === 'init' && is_file($base)) { unlink($base); }
Db::$fichier = $base;
$racine = __DIR__ . '/../../../../src/';
foreach (['visites.php', 'visites_questions.php', 'visites_cadre.php', 'suivi.php', 'visites_outils.php', 'visites_audio.php'] as $f) { require_once $racine . $f; }
Db::exec('CREATE TABLE IF NOT EXISTS ceo_app_setting (k TEXT PRIMARY KEY, value TEXT)');
ensureVisites(); ensureSuivi(); vaSchema();

const VID = 41;

if ($quoi === 'init') {
    $etat = (string) ($argv[3] ?? '');
    if (!in_array($etat, ['brouillon', 'attente', 'sans', 'aucune'], true)) { fwrite(STDERR, "état inconnu : $etat\n"); exit(2); }
    $ins = static function (string $table, array $l): void {
        Db::exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($l)) . ') VALUES (' . implode(', ', array_fill(0, count($l), '?')) . ')', array_values($l));
    };
    // Le SMS coupé dans Qui fait quoi, comme sur la maquette.
    viSettingSet('suiviRegles', ['sms' => ['actif' => false]]);
    $auto = $etat !== 'aucune';
    // Les EXEMPLES de la maquette (generer.js) : la transcription par locuteur, le brouillon, les points.
    $TRANS = [
        [0, '00:02:10', 'On commence par la vitrine. À quelle heure vous remettez des croissants l’après-midi ?'],
        [1, '00:02:18', 'Vers 15 h, une plaque. Après, on attend la fin de journée pour ne pas avoir d’invendus.'],
        [0, '00:02:31', 'Hier à 16 h, la vitrine viennoiserie était à moitié vide. À la sortie de l’école, les clients ne trouvent plus rien.'],
        [2, '00:12:05', 'Les tartes d’hier, on les a remises devant, elles étaient encore belles.'],
        [0, '00:12:14', 'Je comprends, mais c’est jour J. Celles d’hier partent en invendus, on les note.'],
        [1, '00:24:40', 'Le pain sort bien, la cuisson est régulière depuis qu’on a changé le programme du four.'],
        [0, '00:24:52', 'Oui, la croûte est belle, c’est un des meilleurs pains blancs de mes dernières visites.'],
        [0, '00:41:03', 'Les étiquettes des tartes ne sont plus celles du référentiel : il faut reprendre le planogramme de décembre.'],
        [1, '00:41:15', 'On les a imprimées nous-mêmes en novembre, je ne savais pas qu’il y avait les nouvelles.'],
        [0, '01:02:30', 'On se met d’accord : deux plaques de croissants à 15 h 30, et on regarde les invendus du soir pendant deux semaines.'],
        [1, '01:02:44', 'D’accord. Et si ça reste, on revient à une plaque.']];
    $sec = static function (string $h): int { [$a, $b, $c] = array_map('intval', explode(':', $h)); return $a * 3600 + $b * 60 + $c; };
    $segments = array_map(static fn (array $t): array => ['locuteur' => 's1:speaker_' . $t[0], 'debut' => $sec($t[1]), 'fin' => $sec($t[1]) + 9, 'texte' => $t[2]], $TRANS);
    $C = ['phrase' => 'Belle cuisson du pain ; la vitrine viennoiserie se vide trop tôt l’après-midi.',
        'positifConsultant' => 'Pain très bien cuit, belle croûte.',
        'positifPropose' => 'Pain blanc régulier depuis le nouveau programme du four ; accueil souriant.',
        'diagnostic' => 'À 16 h, vitrine viennoiserie à moitié vide : une seule plaque à 15 h, par peur des invendus. Deux tartes de la veille remises en vitrine. Étiquettes des tartes imprimées sur place, hors référentiel.',
        'reco' => 'Deux plaques de croissants à 15 h 30, invendus du soir notés pendant deux semaines. Tartes en jour J. Étiquettes reprises du planogramme de décembre.'];
    $rapport = []; $cols = [];
    if ($etat === 'brouillon') {
        $rapport['phrase'] = $C['phrase'];
        $rapport['brouillon'] = [
            'phrase' => ['valeur' => $C['phrase'], 'passages' => [2, 5], 'statut' => 'valide', 'par' => 'Consultant A', 'le' => '2026-12-10 10:18:00'],
            'positif' => ['valeur' => $C['positifPropose'], 'passages' => [5, 6], 'statut' => 'a_cote'],
            'execution' => ['valeur' => 'raccourcis', 'passages' => [1, 4], 'statut' => 'propose'],
            'clients' => ['valeur' => 'satisfaits', 'passages' => [5], 'statut' => 'valide', 'par' => 'Consultant A', 'le' => '2026-12-10 10:19:00'],
            'causes' => ['valeur' => ['production'], 'passages' => [1, 2], 'statut' => 'propose'],
            'diagnostic' => ['valeur' => $C['diagnostic'], 'passages' => [1, 2, 3, 7], 'statut' => 'propose'],
            'reco' => ['valeur' => $C['reco'], 'passages' => [9, 10], 'statut' => 'propose']];
        // Les deux points proposés d'après l'enregistrement arrivent décochés.
        $rapport['plans'] = ['303' => false, '304' => false];
        $cols = ['positif' => $C['positifConsultant'], 'sentiment' => 4, 'execution' => 'raccourcis', 'clients' => 'satisfaits', 'causes' => json_encode(['production']),
            'diagnostic' => $C['diagnostic'], 'reco' => $C['reco']];
    }
    $ins('con_visite', ['id' => VID, 'client_id' => 'v41', 'shop_id' => '1', 'consultant_id' => 'c1', 'consultant_nom' => 'Consultant A', 'prevu_le' => '2026-12-09',
        'debut_h' => '09:00', 'duree_min' => 90, 'statut' => 'terminee', 'commence_a' => '2026-12-09 09:04:00', 'termine_a' => '2026-12-09 10:41:00',
        'type_code' => 'reguliere', 'mode' => 'sur_place', 'annoncee' => 1, 'prep_envoyee_le' => '2026-12-02 08:00:00', 'odj_envoye_le' => '2026-12-02 08:00:00',
        'rapport_statut' => 'brouillon', 'rapport' => $rapport ? json_encode($rapport, JSON_UNESCAPED_UNICODE) : null,
        'rapport_auto' => $auto ? 1 : 0, 'enreg_accord_le' => $auto ? '2026-12-09 09:02:00' : null, 'enreg_accord_par' => $auto ? 'Franchisé A' : null,
        'cree_le' => '2026-12-01 10:00:00', 'maj_le' => '2026-12-09 10:41:00'] + $cols);
    $plan = static fn (int $id, string $prio, string $t, string $d, string $e, string $par) => ['id' => $id, 'client_id' => 'pa' . $id, 'shop_id' => '1', 'visite_id' => VID,
        'titre' => $t, 'detail' => $d, 'priorite' => $prio, 'assigne' => 'franchise', 'echeance' => $e, 'statut' => 'propose', 'cree_par' => $par,
        'cree_le' => '2026-12-09 10:30:00', 'maj_le' => '2026-12-09 10:30:00'];
    $ins('con_visite_action', $plan(301, 'P1', 'Vitrine pleine à 16 h', 'Deux plaques de croissants en plus à 15 h 30', '2026-12-16', 'Consultant A'));
    $ins('con_visite_action', $plan(302, 'P2', 'Étiquettes des tartes', 'Reprendre les étiquettes du référentiel', '2026-12-23', 'Consultant A'));
    if ($etat === 'brouillon') {
        $ins('con_visite_action', $plan(303, 'P1', 'Tartes de la veille retirées de la vitrine', 'Les tartes d’hier partent en invendus, notées', '2026-12-11', VA_IA_PAR));
        $ins('con_visite_action', $plan(304, 'P2', 'Invendus du soir notés chaque jour, deux semaines', 'Avec la deuxième plaque de 15 h 30', '2026-12-24', VA_IA_PAR));
    }
    $point = static fn (string $mod, string $ref, string $lib, string $etat, ?string $com) => ['visite_id' => VID, 'module' => $mod, 'point_ref' => $ref, 'libelle' => $lib,
        'etat' => $etat, 'commentaire' => $com, 'maj_le' => '2026-12-09 09:40:00'];
    foreach ([$point('produit', 'pain', 'Pain blanc — tête, croûte, cuisson', 'ok', null), $point('produit', 'viennoiserie', 'Croissants — feuilletage, température', 'ok', null),
        $point('produit', 'tartes', 'Tartes — aspect, fraîcheur', 'ko', 'deux tartes de la veille en vitrine'), $point('hygiene', 'frigo', 'Frigo vitrine ≤ 4 °C (photo du thermomètre)', 'ok', null),
        $point('visuel', 'facade', 'Façade, enseigne, vitrine', 'ok', null), $point('planogramme', 'comptoir_viennoiserie', 'Comptoir viennoiserie', 'ko', 'vitrine à moitié vide à 16 h'),
        $point('planogramme', 'etiquettes', 'Étiquettes et prix conformes au référentiel', 'ko', null)] as $p) { $ins('con_visite_point', $p); }
    $voix = ['s1:speaker_0', 's1:speaker_1', 's1:speaker_2'];
    if ($etat === 'brouillon') {
        $ins('con_visite_transcription', ['visite_id' => VID, 'statut' => 'brouillon', 'derniere_tranche_le' => '2026-12-09 10:41:00', 'texte' => implode("\n", array_column($segments, 'texte')),
            'segments' => json_encode($segments, JSON_UNESCAPED_UNICODE), 'locuteurs' => json_encode($voix), 'langue' => 'fra', 'duree_s' => 4080, 'modele' => 'scribe_v2',
            'brouillon' => json_encode(['locuteurs' => ['s1:speaker_0' => 'consultant', 's1:speaker_1' => 'franchise', 's1:speaker_2' => 'equipe']]),
            'essais' => 0, 'audio_efface_le' => '2026-12-09 10:52:00', 'cree_le' => '2026-12-09 09:03:00', 'maj_le' => '2026-12-09 10:55:00']);
    } elseif ($etat === 'attente') {
        // La transcription attend le brouillon 24 h après la dernière tranche (vaAttente) : la dernière, il y a 20 minutes.
        $der = date('Y-m-d H:i:00', time() - 20 * 60);
        $ins('con_visite_transcription', ['visite_id' => VID, 'statut' => 'enregistrement', 'derniere_tranche_le' => $der, 'segments_attendus' => json_encode(['s1' => 68]),
            'essais' => 0, 'cree_le' => '2026-12-09 09:03:00', 'maj_le' => $der]);
    } elseif ($etat === 'sans') {
        $ins('con_visite_transcription', ['visite_id' => VID, 'statut' => 'echec', 'derniere_tranche_le' => '2026-12-09 10:41:00', 'segments_attendus' => json_encode(['s1' => 68]),
            'essais' => 2, 'erreur' => 'ElevenLabs : délai dépassé', 'cree_le' => '2026-12-09 09:03:00', 'maj_le' => '2026-12-09 11:13:00']);
    }
    echo json_encode(suRapportVue(Db::row('SELECT * FROM con_visite WHERE id = ?', [VID])), JSON_UNESCAPED_UNICODE);
    exit(0);
}
if ($quoi === 'vue') {
    echo json_encode(suRapportVue(Db::row('SELECT * FROM con_visite WHERE id = ?', [VID])), JSON_UNESCAPED_UNICODE);
    exit(0);
}
if ($quoi === 'put') {
    $CORPS = json_decode((string) stream_get_contents(STDIN), true) ?: [];
    // En ligne de commande, http_response_code() ne pose le code que tant que rien n'est sorti : la sortie attend la fin.
    ob_start();
    http_response_code(200);
    $r = wr_suivi_rapport((string) VID);
    $code = http_response_code();
    ob_end_clean();
    echo json_encode(['code' => $code, 'r' => $r], JSON_UNESCAPED_UNICODE);
    exit(0);
}
fwrite(STDERR, "inconnu : $quoi\n");
exit(2);
