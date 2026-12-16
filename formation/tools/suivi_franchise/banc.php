#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Le banc du Suivi franchisé (12/12/2026) — outil de DÉVELOPPEMENT, jamais lancé sur le serveur : une base locale prête
 * pour la page /suivi-franchise/ (formation/public/suivi-franchise/) et ses captures (captures.cjs, à côté).
 *
 *   COCKPIT_DB_HOST=localhost COCKPIT_DB_NAME=sf_banc COCKPIT_DB_USER=sf COCKPIT_DB_PASSWORD=sf \
 *     php formation/tools/suivi_franchise/banc.php [--vider] [--actif=0|1] [--adresse=http://127.0.0.1:8080]
 *
 *   (sans option)   les migrations (008 comprise), l'installation du cockpit, les tables du suivi ; puis ce que le banc
 *                   avait semé est retiré et semé à nouveau : 4 étapes d'après la signature (e-mail et SMS ; une
 *                   annexe en français au montage financier), 4 dossiers (un arrêté ; un tout juste passé, sans countdown,
 *                   dont le premier e-mail du suivi est à envoyer), leurs countdowns, un fil, deux
 *                   formateurs, le bloc 1 de Camille validé (Candidats en formation) ; ses blocs 6 et 11 validés il
 *                   y a un an (Renouvellements : dépassés, dans les 30 jours, plus tard), son examen théorique ouvert
 *                   et raté deux fois sur un thème du banc (« BANC », deux questions validées : Examens théoriques),
 *                   deux collaborateurs dans son équipe (Équipes des magasins) ; les cinq règles d'étape actives
 *                   (sf.guides_regles, la valeur d'avant gardée dans la note) ; sf.actif = '1'.
 *   --vider         retire tout ce que le banc a semé (et remet sf.actif, l'adresse du CRM, le jeton de service et les
 *                   règles d'étape comme avant lui).
 *   --actif=0|1     pose seulement sf.actif (l'écran « pas encore en service » des captures).
 *   --infos         ne change rien : imprime les lignes ci-dessous pour la base déjà semée (la recette des applications,
 *                   captures_apps.cjs, la lit sans semer à nouveau : le banc éteint par --actif=0 le reste).
 *   --essais        retire seulement les essais de PIN faits depuis cette machine (127.0.0.1, ::1 : le serveur de
 *                   développement) — la limite de 5 erreurs en 15 minutes ne bloque pas une recette relancée.
 *
 * Imprime « Dossiers : {nom: id} » (les captures ouvrent #dossier?id=…), « Countdowns : {nom: id} » (#taches?id=…),
 * « PIN : <PIN du dossier Hugo Essai> », « App : <adresse>/suivi-franchise/app/#pin=<PIN> » (l'application du franchisé),
 * « Formateur : <adresse>/suivi-franchise/formation/#f=<jeton> » (Anne Formatrice, blocs 1 à 6), « Candidat :
 * <adresse>/suivi-franchise/formation/#c=<jeton> » (Hugo Essai), puis en dernière ligne l'adresse signée
 * `<adresse>/suivi-franchise/?de=<jeton>` (Pierre B. · Recrutement & développement, 10 minutes : le jeton que sf_qui_verifie lit).
 * Le countdown de Hugo porte une annexe PDF (au point « Plans de l’aménagement validés ») : l'onglet Documents de l'app.
 *
 * Garde-fous : la base est celle de COCKPIT_DB_NAME (obligatoire), sur cette machine ; le banc refuse si la configuration
 * du cockpit en désigne une autre (shared/config/config.php), et si la base porte des étapes ou des dossiers du suivi
 * qu'il n'a pas semés. Ce qu'il sème est noté dans le réglage `sf.banc` : rien d'autre n'est jamais retiré.
 */

if (PHP_SAPI !== 'cli') { exit(1); }

$racine = dirname(__DIR__, 3);
$args = array_slice($argv, 1);
$opt = static function (string $nom) use ($args): ?string {
    foreach ($args as $a) { if (str_starts_with($a, "--$nom=")) { return substr($a, strlen($nom) + 3); } }
    return null;
};
$vider = in_array('--vider', $args, true);
$actifSeul = $opt('actif');
$adresse = rtrim($opt('adresse') ?? 'http://127.0.0.1:8080', '/');
$dire = static function (string $m): void { echo $m . "\n"; };
$arret = static function (string $m): never { fwrite(STDERR, "banc : $m\n"); exit(1); };

// --- la base désignée, et seulement elle --------------------------------------------------------------------------
$nomBase = (string) getenv('COCKPIT_DB_NAME');
if ($nomBase === '') { $arret('COCKPIT_DB_NAME est obligatoire (la base du banc, ex. sf_banc).'); }
$hote = (string) (getenv('COCKPIT_DB_HOST') ?: '127.0.0.1');
if (!in_array($hote, ['localhost', '127.0.0.1', '::1'], true)) { $arret("la base doit être sur cette machine (COCKPIT_DB_HOST = $hote)."); }
if ($actifSeul !== null && !in_array($actifSeul, ['0', '1'], true)) { $arret('--actif vaut 0 ou 1.'); }

require $racine . '/shared/src/Db.php';
require $racine . '/shared/src/erp_cles.php';    // erpCle, erpCleEcrire, settingEcrire
require $racine . '/shared/src/writes.php';      // journalAdd, body
require $racine . '/shared/src/endpoints.php';   // setting() du cockpit (lu aussi par le code du suivi)
try { $vraie = (string) Db::row('SELECT DATABASE() AS b')['b']; }
catch (Throwable $e) { $arret('base injoignable : ' . $e->getMessage()); }
if ($vraie !== $nomBase) { $arret("la configuration du cockpit désigne la base « $vraie », pas « $nomBase » (shared/config/config.php ?) : rien n'est touché."); }

/** Lance un script PHP du dépôt avec l'environnement du banc ; rend [code, sortie]. */
$lancer = static function (array $cmd, array $env = []) use ($racine): array {
    $p = proc_open(array_merge([PHP_BINARY], $cmd), [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $t, $racine, array_merge(getenv(), $env));
    if (!is_resource($p)) { return [1, 'impossible de lancer PHP']; }
    $out = stream_get_contents($t[1]) . stream_get_contents($t[2]);
    fclose($t[1]); fclose($t[2]);
    return [proc_close($p), $out];
};

/** Les règles d'étape (sf.guides_regles) : la valeur brute de ceo_app_setting, ou null (absente). */
$reglesLues = static function (): ?string {
    $r = Db::row('SELECT value FROM ceo_app_setting WHERE `key` = ?', ['sf.guides_regles']);
    return $r === null ? null : (string) $r['value'];
};
/** Remet la valeur brute des règles d'étape ; null = la clé retirée. */
$reglesBrut = static function (?string $brut): void {
    if ($brut === null) { Db::exec('DELETE FROM ceo_app_setting WHERE `key` = ?', ['sf.guides_regles']); return; }
    Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['sf.guides_regles', $brut]);
};

/** Pose un réglage ; vide = le retire (comme avant le banc). */
$poser = static function (string $cle, string $valeur): void {
    if ($valeur === '') { Db::exec('DELETE FROM ceo_app_setting WHERE `key` = ?', [$cle]); return; }
    settingEcrire($cle, $valeur);
};

/** Les essais de PIN faits depuis cette machine (le serveur de développement : REMOTE_ADDR 127.0.0.1 ou ::1) : retirés. */
$retirerEssais = static function (): int {
    try {
        $st = Db::pdo()->prepare('DELETE FROM for_cdn_pin_essais WHERE ip_hash IN (?, ?)');
        $st->execute([hash('sha256', 'cdn-ip:127.0.0.1'), hash('sha256', 'cdn-ip:::1')]);
        return $st->rowCount();
    } catch (Throwable $e) { return 0; }   // table pas encore créée
};

/** Les lignes que lisent les captures (voir l'en-tête), pour la base semée décrite par la note `sf.banc`. */
$imprimer = static function (array $n) use ($dire, $adresse): void {
    $pdo = Db::pdo();
    $dire('Dossiers : ' . json_encode(array_combine($n['noms'] ?? [], $n['dossiers'] ?? []), JSON_UNESCAPED_UNICODE));
    $cd = [];
    $ids = array_map('intval', $n['countdowns'] ?? []);
    if ($ids) {
        foreach ($pdo->query('SELECT id, prospect, pin FROM for_cdn_projets WHERE id IN (' . implode(',', $ids) . ') ORDER BY id') as $r) {
            $cd[(string) $r['prospect']] = ['id' => (int) $r['id'], 'pin' => (string) $r['pin']];
        }
    }
    $dire('Countdowns : ' . json_encode((object) array_map(static fn ($x) => $x['id'], $cd), JSON_UNESCAPED_UNICODE));
    $pin = $cd['Hugo Essai']['pin'] ?? '';
    $dire('PIN : ' . $pin);
    $dire('App : ' . $adresse . '/suivi-franchise/app/#pin=' . $pin);
    $f = Db::row('SELECT token FROM for_fmt_formateurs WHERE nom = ?', ['Anne Formatrice']);
    $dire('Formateur : ' . $adresse . '/suivi-franchise/formation/#f=' . ($f['token'] ?? ''));
    $c = Db::row('SELECT token FROM for_fmt_suivis WHERE prospect = ?', ['Hugo Essai']);
    $dire('Candidat : ' . $adresse . '/suivi-franchise/formation/#c=' . ($c['token'] ?? ''));
};

if ($actifSeul !== null || in_array('--infos', $args, true) || in_array('--essais', $args, true)) {
    // Seulement sur une base que le banc a semée.
    try { $seme = Db::row('SELECT 1 AS x FROM ceo_app_setting WHERE `key` = ?', ['sf.banc']) !== null; } catch (Throwable $e) { $seme = false; }
    if (!$seme) { $arret("la base $nomBase n'a pas été semée par le banc (lancez banc.php sans option) : rien n'est touché."); }
    if (in_array('--essais', $args, true)) { $dire('Essais de PIN de cette machine retirés : ' . $retirerEssais() . '.'); }
    if ($actifSeul !== null) {
        $poser('sf.actif', $actifSeul);
        $dire("sf.actif = '$actifSeul' sur la base $nomBase.");
    }
    if (in_array('--infos', $args, true)) {
        $note = setting('sf.banc');
        if (!is_array($note)) { $arret('la note sf.banc est illisible.'); }
        require $racine . '/formation/src/suivi_franchise/routes.php';
        sfCharger();
        $imprimer($note);
        $dire($adresse . '/suivi-franchise/?de=' . rawurlencode(SuiviFranchise\sf_jeton_faire('Pierre B.', 'Recrutement & développement', time() + 600)));
    }
    exit(0);
}

// --- la base : migrations (008 : les tables du suivi sous for_), installation du cockpit, tables du suivi ----------------
[$rc, $out] = $lancer(['shared/bin/migrer.php', 'up']);
if ($rc !== 0) { $arret("migrations en échec :\n$out"); }
[$rc, $out] = $lancer(['shared/public/api/index.php'], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/cockpit/acces/moi',
    'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '127.0.0.1']);
if (!is_array(json_decode(trim($out), true))) { $arret("installation du cockpit en échec :\n" . mb_substr($out, 0, 800)); }
require $racine . '/formation/src/suivi_franchise/routes.php';
sfCharger();
if (!SuiviFranchise\sf_migration_faite(true)) { $arret('la migration 008 n’est pas passée : d’anciennes tables du suivi (crm_…) sont encore là.'); }
SuiviFranchise\sf_schemas();
$pdo = Db::pdo();

// --- ce que le banc a déjà semé ----------------------------------------------------------------------------------
$note = setting('sf.banc');
$note = is_array($note) ? $note : null;

/** Retire ce que la note désigne ; rend le nombre de lignes retirées. */
$retirer = static function (array $n) use ($pdo, $nomBase): int {
    $tot = 0;
    $dans = static function (string $table, string $col, array $vals) use ($pdo, &$tot): void {
        if ($vals === []) { return; }
        $st = $pdo->prepare("DELETE FROM `$table` WHERE `$col` IN (" . implode(',', array_fill(0, count($vals), '?')) . ')');
        $st->execute(array_values($vals));
        $tot += $st->rowCount();
    };
    $cols = $pdo->prepare("SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = ? AND table_name LIKE 'for\\_%'
        AND column_name IN ('prospect', 'projet_id', 'dossier_id', 'etape_id') AND table_name NOT IN ('for_sf_dossiers', 'for_cdn_projets', 'for_sf_etapes')");
    $cols->execute([$nomBase]);
    foreach ($cols->fetchAll(PDO::FETCH_NUM) as [$t, $c]) {
        if ($c === 'prospect') { $dans($t, $c, $n['noms'] ?? []); }
        elseif ($c === 'projet_id' && str_starts_with($t, 'for_cdn_')) { $dans($t, $c, $n['countdowns'] ?? []); }
        elseif ($c === 'dossier_id' && (str_starts_with($t, 'for_sf_') || $t === 'for_fmt_designations')) { $dans($t, $c, $n['dossiers'] ?? []); }
        elseif ($c === 'etape_id' && $t === 'for_sf_etape_fichiers') { $dans($t, $c, $n['etapes'] ?? []); }
    }
    $dans('for_cdn_projets', 'id', $n['countdowns'] ?? []);
    $dans('for_sf_dossiers', 'id', $n['dossiers'] ?? []);
    $dans('for_sf_etapes', 'id', $n['etapes'] ?? []);
    $dans('for_fmt_formateurs', 'id', $n['formateurs'] ?? []);
    $dans('for_exam_question', 'code', $n['examQuestions'] ?? []);
    $dans('for_exam_theme', 'code', $n['examThemes'] ?? []);
    $dans('for_cdn_pieces', 'id', $n['pieces'] ?? []);   // rattachées à un point (cible_id), pas au countdown
    return $tot;
};

if ($note !== null) {
    $n = $retirer($note);
    $dire("Retiré ce que le banc avait semé : $n lignes.");
}
if ($vider) {
    $retirerEssais();   // les essais de PIN des recettes (serveur de développement)
    if ($note !== null) {
        $poser('sf.actif', (string) ($note['actifAvant'] ?? ''));
        if (!empty($note['crmUrl'])) { $poser('sf.crm_public_url', ''); }
        if (!empty($note['jeton'])) { erpCleEcrire('erp_jeton_service', '', true, 'Jeton de service (banc)'); }
        // Les règles d'étape comme avant le banc : la valeur brute d'avant, ou rien (la clé retirée).
        $reglesBrut($note['reglesAvant'] ?? null);
        $pdo->prepare('DELETE FROM ceo_app_setting WHERE `key` = ?')->execute(['sf.banc']);
    }
    $dire('Banc vidé' . ($note === null ? ' (rien à retirer).' : '.'));
    exit(0);
}

// --- jamais par-dessus des données qui ne viennent pas du banc ----------------------------------------------------
foreach (['for_sf_etapes' => 'des étapes', 'for_sf_dossiers' => 'des dossiers'] as $t => $quoi) {
    if ((int) $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn() > 0) { $arret("la base porte déjà $quoi du suivi que le banc n'a pas semés : rien n'est semé."); }
}

// --- semer ------------------------------------------------------------------------------------------------------------
$neuf = ['etapes' => [], 'dossiers' => [], 'countdowns' => [], 'formateurs' => [], 'noms' => [], 'examThemes' => [], 'examQuestions' => [], 'pieces' => [],
    'actifAvant' => $note['actifAvant'] ?? (string) (setting('sf.actif') ?? ''), 'crmUrl' => $note['crmUrl'] ?? false, 'jeton' => $note['jeton'] ?? false,
    // Les règles d'étape d'avant le banc (valeur brute, null = absentes) : gardées d'un semis à l'autre, remises par --vider.
    'reglesAvant' => $note !== null && array_key_exists('reglesAvant', $note) ? $note['reglesAvant'] : $reglesLues()];
$jour = static fn (int $j): string => (new DateTimeImmutable('today', new DateTimeZone('Europe/Brussels')))->modify(($j >= 0 ? '+' : '') . $j . ' days')->format('Y-m-d');
$maintenant = (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s');
$par = 'Pierre B. · Recrutement & développement';

// Tout le semis d'un bloc : une panne au milieu ne laisse rien que la note `sf.banc` ne désignerait pas.
erpClesSchema();   // son CREATE TABLE (même déjà faite) fermerait la transaction : avant elle
SuiviFranchise\exm_banque();   // de même : les tables des questions du portail (ensureExamens) avant la transaction
// Le thème du banc : jamais par-dessus un thème qui ne vient pas de lui.
if ((int) $pdo->query("SELECT COUNT(*) FROM for_exam_theme WHERE code = 'BANC'")->fetchColumn() > 0
    || (int) $pdo->query("SELECT COUNT(*) FROM for_exam_question WHERE code LIKE 'Q-BANC-%'")->fetchColumn() > 0) {
    $arret("la base porte déjà un thème d'examen « BANC » que le banc n'a pas semé : rien n'est semé.");
}
$pdo->beginTransaction();
// Le jeton de service : la signature de ?de= (sans lui, aucune identité ne se vérifie).
if (erpCle('erp_jeton_service') === '') {
    erpCleEcrire('erp_jeton_service', bin2hex(random_bytes(24)), true, 'Jeton de service (banc)');
    erpCle('');   // relire les clés
    $neuf['jeton'] = true;
}
// L'adresse du CRM (le lien « CRM — recrutement ↗ » du rail) : une adresse qui ne mène nulle part (.invalid), sans appel au CRM.
if ((string) (setting('sf.crm_public_url') ?? '') === '') {
    settingEcrire('sf.crm_public_url', 'https://crm.banc.invalid/');
    $neuf['crmUrl'] = true;
}

$etape = $pdo->prepare('INSERT INTO for_sf_etapes (position, nom, couleur_phase, jalons, delai_min, delai_unite, delai_depuis, owner_noms, mail_objet, mail_corps, sms_corps, actif)
    VALUES (?, ?, NULL, ?, ?, ?, NULL, ?, ?, ?, ?, 1)');
$etapes = [
    ['Montage financier', [['k' => 'bancoffre', 'label' => 'Offre de crédit remise', 'type' => 'remis', 'requis' => true],
        ['k' => 'bancstatuts', 'label' => 'Statuts de la société remis', 'type' => 'remis', 'requis' => true]], null, null],
    ['Formation', [], null, null],
    ['Journée Test & Examen', [['k' => 'bancpresent', 'label' => 'Présent à la journée test', 'type' => 'presence', 'requis' => false],
        ['k' => 'bancsolde', 'label' => 'Solde du droit d’entrée versé', 'type' => 'montant', 'requis' => false],
        ['k' => 'bancretour', 'label' => 'Retour du formateur', 'type' => 'resume', 'requis' => false]], 7, 'jours'],
    ['Ouverture', [], null, null],
];
foreach ($etapes as $i => [$nom, $jalons, $delai, $unite]) {
    $etape->execute([$i + 1, $nom, json_encode($jalons, JSON_UNESCAPED_UNICODE), $delai, $unite, json_encode(['Pierre B.'], JSON_UNESCAPED_UNICODE),
        "Votre parcours : $nom", "Bonjour {prenom},\n\nVotre dossier passe à l’étape « $nom ».\n\nPierre", "Bonjour {prenom}, votre dossier passe à l'étape $nom. Pierre"]);
    $neuf['etapes'][] = (int) $pdo->lastInsertId();
}
// Une annexe du montage financier, réservée au français (Réglages : la colonne de langue, « ⚠ pas de version NL »).
$pdo->prepare('INSERT INTO for_sf_etape_fichiers (etape_id, nom, mime, lang, data) VALUES (?, ?, ?, ?, ?)')
    ->execute([$neuf['etapes'][0], 'Liste des pièces du dossier bancaire.pdf', 'application/pdf', 'fr', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n"]);

// Quatre dossiers : un au montage financier (ses deux cases cochées : l'étape se valide — l'aperçu des captures), un à la
// journée test (délai de 7 jours qui court : l'étape est bloquée), un arrêté (à l'étape Formation), un tout juste passé par
// le CRM (étape 0, rien au fil, pas encore de countdown : la carte « Premier e-mail du suivi »).
// Tous reçus par le passage de relais (recu_le posé) : un dossier repris du CRM n'a pas la carte du premier e-mail.
$dossier = $pdo->prepare('INSERT INTO for_sf_dossiers (cand_id, nom, email, telephone, lang, ville, consultant, signe_le, etape_idx, etape_dates, jalons_etat, statut, motif, cree_le, recu_le)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
$dossiers = [
    [990001, 'Camille Banc', 'camille.banc@exemple.test', '+32 470 00 00 01', 'fr', 'Hannut', $jour(-58), 0, [],
        ['0' => ['bancoffre' => ['at' => $maintenant, 'par' => $par], 'bancstatuts' => ['at' => $maintenant, 'par' => $par]]], 'ouvert', null, 61],
    [990002, 'Hugo Essai', 'hugo.essai@exemple.test', '+32 470 00 00 02', 'nl', 'Wavre', $jour(-120), 2, ['0' => $jour(-60), '1' => $jour(-3)],
        [], 'ouvert', null, 19],
    [990003, 'Léa Exemple', 'lea.exemple@exemple.test', '+32 470 00 00 03', 'fr', 'Dour', $jour(-90), 1, ['0' => $jour(-40)],
        [], 'arrete', 'Projet abandonné par le candidat', null],
    [990004, 'Nora Nouvelle', 'nora.nouvelle@exemple.test', '+32 470 00 00 04', 'fr', 'Namur', $jour(-1), 0, [], [], 'ouvert', null, null],
];
$projet = $pdo->prepare('INSERT INTO for_cdn_projets (prospect, nom, ouverture, consultant, created_by, pin, pin_le) VALUES (?, ?, ?, ?, ?, ?, ?)');
$point = $pdo->prepare('INSERT INTO for_cdn_points (projet_id, position, n, ligne, titre, type, date, j_avant, resp, statut, fait_le, fait_par) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
foreach ($dossiers as [$cand, $nom, $email, $tel, $lang, $ville, $signe, $idx, $dates, $jalons, $statut, $motif, $ouvreDans]) {
    $dossier->execute([$cand, $nom, $email, $tel, $lang, $ville, 'Pierre B.', $signe, $idx, json_encode((object) $dates), json_encode((object) $jalons, JSON_UNESCAPED_UNICODE),
        $statut, $motif, $jour(-30)]);
    $neuf['dossiers'][] = (int) $pdo->lastInsertId();
    $neuf['noms'][] = $nom;
    if ($ouvreDans === null) { continue; }
    do { $pin = (string) random_int(100000, 999999); } while ((int) $pdo->query("SELECT COUNT(*) FROM for_cdn_projets WHERE pin = '$pin'")->fetchColumn() > 0);
    $projet->execute([$nom, "L’Atelier By $ville", $jour($ouvreDans), 'Pierre B.', 'banc', $pin, $maintenant]);
    $pid = (int) $pdo->lastInsertId();
    $neuf['countdowns'][] = $pid;
    // Faits, en retard, à dater, à venir — et le jalon d'ouverture. j_avant = jours depuis l'ouverture, négatif avant elle
    // (cdn_dater : date = ouverture + j_avant) : poser l'ouverture ou « ↺ » redonne la date semée.
    $points = [
        ['D', 'Bail commercial signé', 'T', -25, 'ensemble', 'done'],
        ['D', 'Compte bancaire professionnel', 'T', -20, 'franchise', 'done'],
        ['A', 'Plans de l’aménagement validés', 'T', -6, 'atelier', 'todo'],
        ['C', 'Page Facebook du magasin', 'T', -2, 'franchise', 'todo'],
        ['A', 'Livraison du mobilier', 'T', null, 'atelier', 'todo'],
        ['F', 'Formation hygiène (AFSCA)', 'T', 9, 'franchise', 'todo'],
        ['C', 'Moment presse', 'R', $ouvreDans - 3, 'ensemble', 'todo'],
        ['A', 'Ouverture', 'J', $ouvreDans, 'ensemble', 'todo'],
    ];
    foreach ($points as $k => [$ligne, $titre, $type, $dans, $resp, $st]) {
        $point->execute([$pid, $k + 1, $k + 1, $ligne, $titre, $type, $dans === null ? null : $jour($dans), $dans === null ? null : $dans - $ouvreDans, $resp, $st,
            $st === 'done' ? $jour($dans) . ' 10:00:00' : null, $st === 'done' ? $par : null]);
        // Une annexe PDF au point des plans de Hugo (l'onglet Documents de l'app, « une annexe s'ouvre » de captures_apps.cjs).
        if ($nom === 'Hugo Essai' && $k === 2) {
            $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n"
                . "3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
            $pdo->prepare("INSERT INTO for_cdn_pieces (cible, cible_id, nom, mime, taille, data, created_by) VALUES ('point', ?, ?, 'application/pdf', ?, ?, 'banc')")
                ->execute([(int) $pdo->lastInsertId(), 'Plan de l’aménagement (banc).pdf', strlen($pdf), $pdf]);
            $neuf['pieces'][] = (int) $pdo->lastInsertId();
        }
    }
}

// Le fil du premier dossier : un e-mail parti, une réponse, une note.
$fil = $pdo->prepare('INSERT INTO for_sf_fil (dossier_id, sens, canal, objet, texte, a, statut, par, cree_le, etape_idx) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$d0 = $neuf['dossiers'][0];
$fil->execute([$d0, 'sortant', 'email', 'Votre parcours : Montage financier', "Bonjour Camille,\n\nVotre dossier passe à l’étape « Montage financier ».\n\nPierre", 'camille.banc@exemple.test', 'envoye', $par, $jour(-5) . ' 09:12:00', 0]);
$fil->execute([$d0, 'entrant', 'email', 'Re: Votre parcours : Montage financier', "Bonjour Pierre,\n\nL’offre de la banque est jointe.\n\nCamille", 'camille.banc@exemple.test', null, null, $jour(-2) . ' 18:40:00', null]);
$fil->execute([$d0, 'note', 'note', null, 'Rendez-vous à la banque le 18, les statuts suivent.', null, null, $par, $jour(-1) . ' 11:05:00', 0]);

// Deux formateurs (un nom déjà pris n'est pas recréé).
$form = $pdo->prepare('INSERT IGNORE INTO for_fmt_formateurs (nom, email, token, cree_le) VALUES (?, ?, ?, ?)');
foreach ([['Anne Formatrice', 'anne.formatrice@exemple.test'], ['Marc Formateur', 'marc.formateur@exemple.test']] as [$nom, $email]) {
    $form->execute([$nom, $email, bin2hex(random_bytes(16)), $maintenant]);
    if ($form->rowCount() > 0) { $neuf['formateurs'][] = (int) $pdo->lastInsertId(); }
}
// Leurs blocs dans chaque dossier : 1 à 6 pour Anne, 7 à 11 pour Marc (« Formateurs de ce dossier »).
$designer = $pdo->prepare('INSERT INTO for_fmt_designations (dossier_id, bloc, nom, email) VALUES (?, ?, ?, ?)');
foreach ($neuf['dossiers'] as $did) {
    for ($n = 1; $n <= 11; $n++) {
        $designer->execute($n <= 6 ? [$did, $n, 'Anne Formatrice', 'anne.formatrice@exemple.test'] : [$did, $n, 'Marc Formateur', 'marc.formateur@exemple.test']);
    }
}

// Le lien de l'application de formation de Hugo (#c=, captures_apps.cjs) : son jeton de candidat suivi.
$pdo->prepare('INSERT INTO for_fmt_suivis (prospect, token, ajoute, cree_le) VALUES (?, ?, 0, ?)')->execute(['Hugo Essai', bin2hex(random_bytes(16)), $maintenant]);

// Un bloc validé et signé (Camille, bloc 1, par Anne) : « ✓ date · acquis/total » dans Candidats en formation.
$bloc1 = (require $racine . '/formation/src/suivi_franchise/formation_blocs.php')[0];
$items = [];
foreach ($bloc1['items'] as $it) { $items[$it['id']] = ['reussi' => true, 'com' => '']; }
$pdo->prepare('INSERT INTO for_fmt_validations (prospect, bloc, formateur, items, du, au, heures, lieu, commentaire, sig_formateur, sig_candidat, valide_le)
    VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute(['Camille Banc', 'Anne Formatrice', json_encode($items, JSON_UNESCAPED_UNICODE), $jour(-12), $jour(-11), '6', 'Corbais', '', '', '', $jour(-11) . ' 16:00:00']);

// Renouvellements : les blocs 6 (hygiène : renouvellement tous les 12 ou 24 mois) et 11 (formation continue) de Camille,
// validés il y a un an — les uns à renouveler dans les 30 jours, d'autres dépassés, d'autres dans un an.
$blocs = require $racine . '/formation/src/suivi_franchise/formation_blocs.php';
$valider = $pdo->prepare('INSERT INTO for_fmt_validations (prospect, bloc, formateur, items, du, au, heures, lieu, commentaire, sig_formateur, sig_candidat, valide_le)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
foreach ([[6, 'Anne Formatrice', -350], [11, 'Marc Formateur', -400]] as [$n, $qui, $dans]) {
    $b = array_values(array_filter($blocs, static fn ($x) => (int) $x['n'] === $n))[0];
    $it = [];
    foreach ($b['items'] as $x) { $it[$x['id']] = ['reussi' => true, 'com' => '']; }
    $valider->execute(['Camille Banc', $n, $qui, json_encode($it, JSON_UNESCAPED_UNICODE), $jour($dans - 1), $jour($dans), '7', 'Corbais', '', '', '', $jour($dans) . ' 16:00:00']);
}

// L'examen théorique : un thème du banc (deux questions validées) ; Camille : examen ouvert, un entraînement réussi, deux
// essais du final ratés (« ＋ 1 essai ») ; Hugo, à la journée test : examen à ouvrir.
$pdo->prepare("INSERT INTO for_exam_theme (code, nom_fr, nom_nl, ordre, tirees, seuil, actif, maj_le, maj_par) VALUES ('BANC', ?, ?, 999, 2, 80, 1, ?, ?)")
    ->execute(['La marque (banc)', 'Het merk (bank)', $maintenant, 'banc']);
$neuf['examThemes'][] = 'BANC';
$question = $pdo->prepare("INSERT INTO for_exam_question (code, theme, type, enonce_fr, enonce_nl, choix, explication_fr, source_type, source_ref, source_lib,
    bloquante, statut, origine, version, cree_le, cree_par, valide_le, valide_par, maj_le, maj_par) VALUES (?, 'BANC', 'qcm', ?, '', ?, '', 'autre', '', '', ?, 'validee', 'manuel', 1, ?, 'banc', ?, 'banc', ?, 'banc')");
foreach ([['Q-BANC-001', 'Depuis quand le magasin de Corbais est-il ouvert ?', ['1995', '2002', '2022'], 1, 0],
        ['Q-BANC-002', 'Qui fixe les prix maximums des produits ?', ['Le franchisé', 'Le franchiseur', 'Le fournisseur'], 1, 1]] as [$code, $enonce, $choix, $bon, $bloq]) {
    $question->execute([$code, $enonce, json_encode(array_map(static fn ($c, $i) => ['fr' => $c, 'nl' => '', 'bon' => $i === $bon], $choix, array_keys($choix)), JSON_UNESCAPED_UNICODE),
        $bloq, $maintenant, $maintenant, $maintenant]);
    $neuf['examQuestions'][] = $code;
}
$pdo->prepare('INSERT INTO for_exam_ouverture (prospect, ouvert_le, ouvert_par, essais, ferme) VALUES (?, ?, ?, 2, 0)')->execute(['Camille Banc', $jour(-6) . ' 10:00:00', $par]);
$passage = $pdo->prepare("INSERT INTO for_exam_passage (prospect, mode, essai, theme, lang, questions, reponses, resultat, reussi, debut, fin) VALUES ('Camille Banc', ?, ?, ?, 'fr', '[]', '[]', ?, ?, ?, ?)");
$theme = static fn (int $bons, bool $bloq) => ['themes' => [['code' => 'BANC', 'nom' => ['fr' => 'La marque (banc)', 'nl' => 'Het merk (bank)'], 'n' => 2, 'bons' => $bons,
    'pct' => $bons * 50, 'bloqRatee' => $bloq, 'reussi' => $bons === 2]]];
foreach ([['entrainement', 0, 'BANC', $theme(2, false), 1, -6], ['final', 1, null, $theme(1, false), 0, -5], ['final', 2, null, $theme(1, true), 0, -2]] as [$mode, $essai, $th, $res, $ok, $dans]) {
    $passage->execute([$mode, $essai, $th, json_encode($res, JSON_UNESCAPED_UNICODE), $ok, $jour($dans) . ' 14:00:00', $jour($dans) . ' 14:12:00']);
}

// L'équipe de Camille : un plan validé, un à valider (Hugo n'a encore personne).
$equipier = $pdo->prepare('INSERT INTO for_gd_equipe (prospect, nom, profil, valide_le, valide_par, cree_le) VALUES (?, ?, ?, ?, ?, ?)');
$equipier->execute(['Camille Banc', 'Sofia Vendeuse', 'vendeur', $jour(-3), $par, $maintenant]);
$equipier->execute(['Camille Banc', 'Tom Étudiant', 'etudiant', null, null, $maintenant]);

// Les cinq règles d'étape actives (les captures en dépendent : Hugo bloqué par la règle d'examen), quoi qu'un essai ait laissé.
SuiviFranchise\setting_put('guides_regles', json_encode(['examen' => true, 'theorique' => true, 'formation' => true, 'ouverture' => true, 'equipe' => true]));
settingEcrire('sf.banc', $neuf);
settingEcrire('sf.actif', '1');
$pdo->commit();
$dire('Semé : ' . count($neuf['etapes']) . ' étapes, ' . count($neuf['dossiers']) . ' dossiers (un arrêté), ' . count($neuf['countdowns'])
    . ' countdowns, 3 lignes de fil, ' . count($neuf['formateurs']) . " formateurs (désignés sur les blocs), un examen théorique, une équipe ; sf.actif = '1' (base $nomBase).");
$retirerEssais();
// Les ids des dossiers semés, par nom (les captures ouvrent #dossier?id=…), le PIN de Hugo, les liens des deux
// applications ; l'adresse signée reste la DERNIÈRE ligne.
$imprimer($neuf);
$dire($adresse . '/suivi-franchise/?de=' . rawurlencode(SuiviFranchise\sf_jeton_faire('Pierre B.', 'Recrutement & développement', time() + 600)));
