<?php
declare(strict_types=1);

namespace SuiviFranchise;

/**
 * Suivi franchisé — le passage de relais et les lectures du CRM : un dossier = un candidat devenu franchisé
 * (for_sf_dossiers, clé cand_id = la fiche du CRM). Les tables du countdown, de la formation, des examens et des guides
 * sont rangées par le NOM du dossier (colonne `prospect`) : renommer un dossier les renomme toutes, en une transaction.
 */

require_once __DIR__ . '/etapes.php';

/** Les colonnes rangées par le nom du dossier : [table, colonne]. */
const SF_TABLES_PAR_NOM = [
    ['for_cdn_projets', 'prospect'], ['for_fmt_suivis', 'prospect'], ['for_fmt_validations', 'prospect'], ['for_fmt_photos', 'prospect'],
    ['for_exam_ouverture', 'prospect'], ['for_exam_passage', 'prospect'],
    ['for_gd_equipe', 'prospect'], ['for_gd_recyclages', 'prospect'], ['for_gd_rappels', 'prospect'],
];

/** Crée (une fois) toutes les tables du domaine : les nouvelles et celles que créent les modules portés. */
function sf_schemas(): void
{
    ensureSuiviFranchise();
    cdn_schema(); fmt_schema(); exm_schema(); gd_schema();
}

function sf_dossier_par_cand(int $candId): ?array
{
    $st = db()->prepare('SELECT * FROM for_sf_dossiers WHERE cand_id = ?');
    $st->execute([$candId]);
    return $st->fetch(\PDO::FETCH_ASSOC) ?: null;
}

/** Le countdown du dossier (par son nom) : id, pin, ouverture ; null s'il n'y en a pas. */
function sf_countdown_de(string $nom): ?array
{
    $st = db()->prepare('SELECT id, pin, ouverture FROM for_cdn_projets WHERE prospect = ?');
    $st->execute([$nom]);
    return $st->fetch(\PDO::FETCH_ASSOC) ?: null;
}

function sf_date_ok($v): ?string
{
    $s = trim((string) $v);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) === 1 ? $s : null;
}

/**
 * Le passage de relais : le CRM envoie un candidat qui vient de signer. Rend {id, cree, pin, lien, countdownId}, ou
 * {code, error} (409 inactif tant que sf.actif ≠ '1', 409 crm_url tant que l'adresse publique du CRM est inconnue — `crmUrl`
 * du corps la pose —, 409 homonyme, 422). Rejouée avec le même candId : le même dossier,
 * `cree` = false, le même PIN — ni second dossier ni second countdown.
 */
function sf_dossier_recevoir(array $c): array
{
    if (setting('actif') !== '1') { return ['code' => 409, 'error' => 'inactif']; }
    sf_schemas();
    $candId = (int) ($c['candId'] ?? 0);
    $nom = trim((string) ($c['nom'] ?? ''));
    if ($candId <= 0 || $nom === '') { return ['code' => 422, 'error' => 'candidat']; }
    // L'adresse publique du CRM (le lien de l'app) : celle du passage de relais si le cockpit ne la connaît pas encore.
    $u = rtrim(trim((string) ($c['crmUrl'] ?? '')), '/');
    if ($u !== '' && preg_match('~^https://[^\s/?#]+(/[^\s?#]*)?$~i', $u) === 1 && (string) (setting('crm_public_url') ?? '') === '') { setting_put('crm_public_url', $u); }
    if (sf_crm_url() === '') { return ['code' => 409, 'error' => 'crm_url']; }
    // Un seul passage à la fois pour un même nom : la vérification d'homonyme, l'insertion et le countdown se suivent sous verrou.
    $pdo = db();
    $verrou = 'sf_nom:' . substr(sha1(mb_strtolower($nom)), 0, 32);
    $st = $pdo->prepare('SELECT GET_LOCK(?, ?)');
    $st->execute([$verrou, sf_verrou_delai()]);
    if ((int) $st->fetchColumn() !== 1) { return ['code' => 503, 'error' => 'occupe']; }
    try { return sf_dossier_recevoir_verrouille($c, $candId, $nom); }
    finally { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$verrou]); }
}

/** L'attente du verrou de nom, en secondes (réglable seulement par les tests). */
function sf_verrou_delai(): int
{
    return defined('SF_TESTS') && isset($GLOBALS['SF_VERROU_DELAI']) ? (int) $GLOBALS['SF_VERROU_DELAI'] : 10;
}

function sf_dossier_recevoir_verrouille(array $c, int $candId, string $nom): array
{
    $pdo = db();
    $lang = in_array($c['lang'] ?? '', ['fr', 'nl', 'en'], true) ? (string) $c['lang'] : 'fr';
    $oppId = (int) ($c['oppId'] ?? 0) ?: null;
    $ouverture = sf_date_ok($c['ouverture'] ?? null);
    $consultant = mb_substr(trim((string) ($c['consultant'] ?? '')), 0, 160);
    $d = sf_dossier_par_cand($candId);
    $cree = false;
    if ($d === null) {
        if (sf_dossier($nom) !== null) { return ['code' => 409, 'error' => 'homonyme']; }   // tout se range par le NOM : jamais deux dossiers du même nom
        try {
            $pdo->prepare('INSERT INTO for_sf_dossiers (cand_id, nom, email, telephone, lang, opp_id, ville, consultant, signe_le, etape_idx, statut, recu_le) VALUES (?,?,?,?,?,?,?,?,?,0,\'ouvert\',NOW())')
                ->execute([$candId, mb_substr($nom, 0, 160), mb_substr(trim((string) ($c['email'] ?? '')), 0, 190) ?: null,
                    mb_substr(trim((string) ($c['telephone'] ?? '')), 0, 60) ?: null, $lang, $oppId, mb_substr(trim((string) ($c['ville'] ?? '')), 0, 120) ?: null,
                    $consultant ?: null, sf_date_ok($c['signeLe'] ?? null) ?? cdn_auj()]);
            $cree = true;
        } catch (\PDOException $e) {
            if ((string) $e->getCode() !== '23000') { throw $e; }
            $d = sf_dossier_par_cand($candId);   // un rejeu simultané a gagné la course
            if ($d === null) { return ['code' => 409, 'error' => 'homonyme']; }
        }
        if ($cree) { $d = sf_dossier_par_cand($candId); }
    }
    $nomDossier = (string) $d['nom'];
    $cd = sf_countdown_de($nomDossier);
    if ($cree && $cd !== null) {
        // Un countdown de ce nom existe sans dossier : jamais adopté, un humain tranche.
        $pdo->prepare('DELETE FROM for_sf_dossiers WHERE id = ?')->execute([(int) $d['id']]);
        audit_log('dossier_refuse_countdown_existant', 'dossier', $nomDossier, ['cand' => $candId, 'countdown' => (int) $cd['id']]);
        return ['code' => 409, 'error' => 'countdown_existant', 'countdownId' => (int) $cd['id']];
    }
    if ($cd === null) {
        try {
            $r = cdn_projet_creer($nomDossier, 'Recrutement (CRM)', ['oppId' => $oppId ?? ($d['opp_id'] !== null ? (int) $d['opp_id'] : null), 'ouverture' => $ouverture,
                'lang' => $lang, 'consultant' => $consultant, 'sansRepli' => true]);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() !== '23000') { throw $e; }
            $r = [];   // un rejeu simultané a créé le countdown : relu ci-dessous
        }
        if (isset($r['error'])) {
            if ($cree) { $pdo->prepare('DELETE FROM for_sf_dossiers WHERE id = ?')->execute([(int) $d['id']]); }
            return ['code' => (int) ($r['code'] ?? 422), 'error' => (string) $r['error']];
        }
        $cd = sf_countdown_de($nomDossier);
    }
    if ($cd === null) {
        if ($cree) { $pdo->prepare('DELETE FROM for_sf_dossiers WHERE id = ?')->execute([(int) $d['id']]); }
        return ['code' => 500, 'error' => 'countdown'];
    }
    audit_log($cree ? 'dossier_recu' : 'dossier_rejoue', 'dossier', $nomDossier, ['cand' => $candId]);
    return ['id' => (int) $d['id'], 'cree' => $cree, 'pin' => (string) $cd['pin'], 'lien' => cdn_lien_direct((string) $cd['pin']), 'countdownId' => (int) $cd['id']];
}

/** {id (le dossier, pour #dossier?id= du CRM), etape (n°, depuis 1), etapeNom, etapeIdx, total, ouverture, joursRestants, statut, lien}, ou null. */
function sf_dossier_lire(int $candId): ?array
{
    sf_schemas();
    $d = sf_dossier_par_cand($candId);
    if ($d === null) { return null; }
    $noms = sf_etapes_noms();
    $idx = (int) $d['etape_idx'];
    $cd = sf_countdown_de((string) $d['nom']);
    $ouv = $cd['ouverture'] ?? null;
    $jours = null;
    if ($ouv) {
        $jours = (int) (new \DateTimeImmutable(cdn_auj()))->diff(new \DateTimeImmutable((string) $ouv))->format('%r%a');
    }
    return ['id' => (int) $d['id'], 'etape' => $idx + 1, 'etapeNom' => $noms[$idx] ?? '', 'etapeIdx' => $idx, 'total' => count($noms), 'ouverture' => $ouv ?: null,
        'joursRestants' => $jours, 'statut' => (string) $d['statut'], 'lien' => $cd ? cdn_lien_direct((string) $cd['pin']) : ''];
}

/**
 * Met à jour l'identité ; un nouveau nom renomme, en une transaction, tout ce qui est rangé par le nom.
 * `statut` ('arrete' | 'ouvert', avec `motif` pour un arrêt, `par` = qui au CRM) : « Arrêter » / « Rouvrir » une fiche passée,
 * au CRM (sf_dossier_statut_crm) — après l'identité ; un refus de l'identité n'arrête rien.
 */
function sf_dossier_maj(int $candId, array $c): array
{
    sf_schemas();
    $d = sf_dossier_par_cand($candId);
    if ($d === null) { return ['code' => 404, 'error' => 'introuvable']; }
    if (array_key_exists('statut', $c)) {
        $statut = (string) $c['statut'];
        $motif = trim((string) ($c['motif'] ?? ''));
        if (!in_array($statut, ['arrete', 'ouvert'], true)) { return ['code' => 422, 'error' => 'statut']; }
        if ($statut === 'arrete' && $motif === '') { return ['code' => 422, 'error' => 'motif']; }
        $r = sf_dossier_maj($candId, array_diff_key($c, ['statut' => 1, 'motif' => 1, 'par' => 1]));
        if (isset($r['error'])) { return $r; }
        return sf_dossier_statut_crm($candId, $statut, $motif, mb_substr(trim((string) ($c['par'] ?? '')), 0, 160) ?: 'Recrutement (CRM)');
    }
    $set = []; $val = [];
    $ancien = (string) $d['nom']; $nouveau = $ancien;
    if (array_key_exists('nom', $c)) {
        $nouveau = mb_substr(trim((string) $c['nom']), 0, 160);
        if ($nouveau === '') { return ['code' => 422, 'error' => 'nom']; }
        $set[] = 'nom = ?'; $val[] = $nouveau;
    }
    if (array_key_exists('email', $c)) {
        $e = trim((string) $c['email']);
        if ($e !== '' && !filter_var($e, FILTER_VALIDATE_EMAIL)) { return ['code' => 422, 'error' => 'email']; }
        $set[] = 'email = ?'; $val[] = $e !== '' ? mb_substr($e, 0, 190) : null;
    }
    if (array_key_exists('telephone', $c)) { $set[] = 'telephone = ?'; $val[] = mb_substr(trim((string) $c['telephone']), 0, 60) ?: null; }
    if (array_key_exists('lang', $c)) {
        if (!in_array($c['lang'], ['fr', 'nl', 'en'], true)) { return ['code' => 422, 'error' => 'lang']; }
        $set[] = 'lang = ?'; $val[] = (string) $c['lang'];
    }
    if ($set === []) { return ['ok' => true, 'id' => (int) $d['id']]; }
    if ($nouveau === $ancien) { return sf_dossier_maj_ecrire($d, $set, $val, $ancien, $nouveau); }
    // Un renommage : sous le verrou du NOUVEAU nom (celui du passage de relais), pour qu'aucun dossier ne le prenne entre-temps.
    $pdo = db();
    $verrou = 'sf_nom:' . substr(sha1(mb_strtolower($nouveau)), 0, 32);
    $st = $pdo->prepare('SELECT GET_LOCK(?, ?)');
    $st->execute([$verrou, sf_verrou_delai()]);
    if ((int) $st->fetchColumn() !== 1) { return ['code' => 503, 'error' => 'occupe']; }
    try {
        $pris = $pdo->prepare('SELECT COUNT(*) FROM for_sf_dossiers WHERE nom = ? AND id <> ?');
        $pris->execute([$nouveau, (int) $d['id']]);
        if ((int) $pris->fetchColumn() > 0) { return ['code' => 409, 'error' => 'homonyme']; }
        // Seule la casse change : pas de contrôle (les lignes trouvées sous ce nom sont les siennes). Un accent seul : la base
        // compare aussi sans les accents — les lignes rangées sous l'ANCIEN nom (les siennes) ne comptent jamais comme prises.
        if (mb_strtolower(trim($nouveau)) !== mb_strtolower(trim($ancien))) {
            foreach (['for_cdn_projets', 'for_fmt_suivis', 'for_exam_ouverture', 'for_gd_equipe'] as $t) {
                $pris = $pdo->prepare("SELECT COUNT(*) FROM $t WHERE prospect = ? AND NOT (prospect = ?)");
                $pris->execute([$nouveau, $ancien]);
                if ((int) $pris->fetchColumn() > 0) { return ['code' => 409, 'error' => 'homonyme']; }
            }
        }
        return sf_dossier_maj_ecrire($d, $set, $val, $ancien, $nouveau);
    } finally { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$verrou]); }
}

/** L'écriture de sf_dossier_maj : le dossier et, au renommage, chaque table rangée par le nom, en une transaction. */
function sf_dossier_maj_ecrire(array $d, array $set, array $val, string $ancien, string $nouveau): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE for_sf_dossiers SET ' . implode(', ', $set) . ' WHERE id = ?')->execute([...$val, (int) $d['id']]);
        if ($nouveau !== $ancien) {
            foreach (SF_TABLES_PAR_NOM as [$t, $col]) { $pdo->prepare("UPDATE $t SET $col = ? WHERE $col = ?")->execute([$nouveau, $ancien]); }
        }
        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        if ($e instanceof \PDOException && (string) $e->getCode() === '23000') { return ['code' => 409, 'error' => 'homonyme']; }
        throw $e;
    }
    if ($nouveau !== $ancien) { audit_log('dossier_renomme', 'dossier', $nouveau, ['ancien' => $ancien]); }
    return ['ok' => true, 'id' => (int) $d['id']];
}

/**
 * « Arrêter » / « Rouvrir » une fiche passée au CRM : le dossier prend le même état que par le geste du cockpit
 * (sf_geste_statut : statut, motif, une note au fil du cockpit) — SANS rappeler le CRM (c'est lui qui le demande : pas de
 * boucle). Arrêter : seulement un dossier ouvert (déjà arrêté = rien, abouti = 409 `abouti`) ; rouvrir : un dossier arrêté
 * ou abouti (déjà ouvert = rien). → {ok, id, statut, change}
 */
function sf_dossier_statut_crm(int $candId, string $statut, string $motif, string $par): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM for_sf_dossiers WHERE cand_id = ? FOR UPDATE');
        $st->execute([$candId]);
        $d = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$d) { $pdo->rollBack(); return ['code' => 404, 'error' => 'introuvable']; }
        if ($statut === 'arrete' && $d['statut'] === 'abouti') { $pdo->rollBack(); return ['code' => 409, 'error' => 'abouti']; }
        if ($d['statut'] === $statut) { $pdo->commit(); return ['ok' => true, 'id' => (int) $d['id'], 'statut' => $statut, 'change' => false]; }
        $pdo->prepare('UPDATE for_sf_dossiers SET statut = ?, motif = ? WHERE id = ?')->execute([$statut, $statut === 'arrete' ? mb_substr($motif, 0, 255) : null, (int) $d['id']]);
        $texte = $statut === 'arrete' ? 'Motif : ' . $motif . "\nArrêté depuis le CRM par " . $par . '.' : 'Rouvert depuis le CRM par ' . $par . '.';
        $objet = $statut === 'arrete' ? 'Arrêt parcours' : 'Parcours rouvert';
        sf_fil_local((string) $d['nom'], 'note', $objet, $texte, '', 'envoye', $par, 'note', [$objet], (int) $d['etape_idx']);
        $pdo->commit();
    } catch (\Throwable $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
    audit_log($statut === 'arrete' ? 'dossier_arrete_crm' : 'dossier_rouvert_crm', 'dossier', (string) $d['nom'], ['cand' => $candId]);
    return ['ok' => true, 'id' => (int) $d['id'], 'statut' => $statut, 'change' => true];
}

/**
 * Efface le dossier et tout ce qui s'y rattache, en une transaction.
 * Sans dossier pour cette fiche, `$nom` donné (l'effacement RGPD du CRM, `?nom=`) : une fiche pas encore signée peut avoir
 * des lignes rangées par son NOM (un suivi de formation ajouté à la main, un countdown) — elles sont effacées, et la
 * réponse dit `sansDossier`. Un dossier d'une AUTRE fiche porte ce nom : 409 `homonyme`, rien n'est effacé. Sans `$nom` :
 * 404 `introuvable`, comme avant.
 */
function sf_dossier_supprimer(int $candId, ?string $nom = null, bool $rgpd = false): array
{
    sf_schemas();
    $d = sf_dossier_par_cand($candId);
    if ($d === null) {
        $nom = trim((string) $nom);
        if ($nom === '') { return ['code' => 404, 'error' => 'introuvable']; }
        return sf_par_nom_supprimer($candId, $nom, $rgpd);
    }
    $pdo = db();
    $nom = (string) $d['nom']; $id = (int) $d['id'];
    $journal = 0;
    $pdo->beginTransaction();
    try {
        $cd = sf_countdown_de($nom);
        if ($cd !== null) { cdn_projet_supprimer((int) $cd['id']); }
        foreach (SF_TABLES_PAR_NOM as [$t, $col]) { $pdo->prepare("DELETE FROM $t WHERE $col = ?")->execute([$nom]); }
        $pdo->prepare('DELETE FROM for_fmt_designations WHERE dossier_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM for_sf_fil WHERE dossier_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM for_sf_dossiers WHERE id = ?')->execute([$id]);
        if ($rgpd) { $journal = sf_journal_pseudonymiser($nom); }
        $pdo->commit();
    } catch (\Throwable $e) { $pdo->rollBack(); throw $e; }
    audit_log('dossier_efface', 'dossier', $rgpd ? SF_EFFACE : $nom, $rgpd ? ['rgpd' => true, 'journal' => $journal] : ['cand' => $candId]);
    return ['ok' => true];
}

/** sf_dossier_supprimer sans dossier : les lignes rangées sous `$nom` (countdown compris), si aucun dossier ne porte ce nom. */
function sf_par_nom_supprimer(int $candId, string $nom, bool $rgpd = false): array
{
    $pdo = db();
    $st = $pdo->prepare('SELECT COUNT(*) FROM for_sf_dossiers WHERE nom = ?');
    $st->execute([$nom]);
    if ((int) $st->fetchColumn() > 0) { return ['code' => 409, 'error' => 'homonyme']; }
    $journal = 0;
    $pdo->beginTransaction();
    try {
        $cd = sf_countdown_de($nom);
        if ($cd !== null) { cdn_projet_supprimer((int) $cd['id']); }
        foreach (SF_TABLES_PAR_NOM as [$t, $col]) { $pdo->prepare("DELETE FROM $t WHERE $col = ?")->execute([$nom]); }
        if ($rgpd) { $journal = sf_journal_pseudonymiser($nom); }
        $pdo->commit();
    } catch (\Throwable $e) { $pdo->rollBack(); throw $e; }
    audit_log('dossier_efface', 'dossier', $rgpd ? SF_EFFACE : $nom, $rgpd ? ['rgpd' => true, 'sansDossier' => true, 'journal' => $journal] : ['cand' => $candId, 'sansDossier' => true]);
    return ['ok' => true, 'sansDossier' => true];
}

/** Ce qui remplace le nom d'une personne effacée (RGPD) dans le journal du cockpit — le mot du journal d'audit du CRM. */
const SF_EFFACE = 'candidat effacé';

/**
 * Effacement RGPD : les traces du Suivi franchisé au journal du cockpit (ceo_journal_entry, acteur « suivi-franchise »)
 * qui portent `$nom` — ou un ancien nom de ce dossier (les traces « dossier_renomme » sous ce nom, {"ancien": …}) — dans
 * leur projet ou leur message : le nom devient « candidat effacé ». Dans la transaction de l'appelant. → lignes changées.
 */
function sf_journal_pseudonymiser(string $nom): int
{
    $pdo = db();
    $noms = [];
    $file = [trim($nom)];
    while ($file !== [] && count($noms) < 20) {
        $n = array_shift($file);
        if ($n === '' || isset($noms[mb_strtolower($n)])) { continue; }
        $noms[mb_strtolower($n)] = $n;
        $st = $pdo->prepare("SELECT message FROM ceo_journal_entry WHERE actor = 'suivi-franchise' AND project = ? AND message LIKE 'dossier\\_renomme%'");
        $st->execute([$n]);
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $m) {
            if (preg_match('/"ancien":("(?:[^"\\\\]|\\\\.)*")/u', (string) $m, $x) === 1 && is_string($a = json_decode($x[1]))) { $file[] = trim($a); }
        }
    }
    $noms = array_values($noms);
    // Le plus long d'abord : « Rita Rgpd-Neuve » avant « Rita Rgpd ».
    usort($noms, static fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    $n = 0;
    $proj = $pdo->prepare("UPDATE ceo_journal_entry SET project = ? WHERE actor = 'suivi-franchise' AND project = ?");
    $msg = $pdo->prepare("UPDATE ceo_journal_entry SET message = REPLACE(message, ?, ?) WHERE actor = 'suivi-franchise' AND message LIKE ?");
    foreach ($noms as $x) {
        $proj->execute([SF_EFFACE, $x]);
        $n += $proj->rowCount();
        $formes = array_unique([$x, trim((string) json_encode($x, JSON_UNESCAPED_UNICODE), '"')]);
        foreach ($formes as $f) {
            $msg->execute([$f, SF_EFFACE, '%' . addcslashes($f, '%_\\') . '%']);
            $n += $msg->rowCount();
        }
    }
    return $n;
}

/** Réseau : l'ouverture et le countdown de l'emplacement (le plus récent dossier non archivé). */
function sf_emplacement_lire(int $oppId): array
{
    sf_schemas();
    $st = db()->prepare('SELECT id, ouverture FROM for_cdn_projets WHERE opp_id = ? AND archive = 0 ORDER BY id DESC LIMIT 1');
    $st->execute([$oppId]);
    $r = $st->fetch(\PDO::FETCH_ASSOC);
    return ['ouverture' => $r ? ($r['ouverture'] ?: null) : null, 'countdownId' => $r ? (int) $r['id'] : null];
}

/**
 * Guide pré-ouverture du CRM : les points du countdown du dossier (sans les « pas nécessaire »), le lien, le PIN,
 * l'ouverture et le consultant du dossier ({nom, email, telephone} : le consultant du countdown et son contact affiché,
 * '' quand il manque) — la ligne « Votre consultant » du guide imprimé.
 */
function sf_guide_lire(int $candId): ?array
{
    sf_schemas();
    $d = sf_dossier_par_cand($candId);
    $cd = $d ? sf_countdown_de((string) $d['nom']) : null;
    $o = $cd ? cdn_projet_out((int) $cd['id']) : null;
    if ($o === null) { return null; }
    return ['points' => array_values(array_filter($o['points'], static fn ($p) => ($p['statut'] ?? '') !== 'na')),
        'lien' => (string) $o['lienDirect'], 'pin' => (string) $o['pin'], 'ouverture' => $o['projet']['ouverture'],
        'consultant' => ['nom' => (string) $o['projet']['consultant'], 'email' => (string) $o['projet']['contactEmail'], 'telephone' => (string) $o['projet']['contactTel']]];
}

/** Guide des formations du CRM : le formateur désigné de chaque bloc du dossier. */
function sf_formateurs_lire(int $candId): ?array
{
    sf_schemas();
    $d = sf_dossier_par_cand($candId);
    if ($d === null) { return null; }
    $st = db()->prepare('SELECT bloc, nom FROM for_fmt_designations WHERE dossier_id = ? ORDER BY bloc');
    $st->execute([(int) $d['id']]);
    $b = [];
    foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) { $b[(string) (int) $r['bloc']] = (string) $r['nom']; }
    return ['blocs' => (object) $b];
}
