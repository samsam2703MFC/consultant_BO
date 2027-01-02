<?php
/**
 * Suivi franchisé — la bascule au CRM (plan 4, 16 déc. 2026) : le client des routes d'intégration du cockpit,
 * l'interrupteur et le lien signé vers un dossier.
 *
 * UN seul interrupteur : le réglage `sf_apps_cockpit` du plan 3 (il commande déjà le relais des deux applications
 * et l'arrêt des passes quotidiennes). Éteint, le CRM ne change rien et n'appelle le cockpit que sur les routes
 * /suivi-franchise/* qu'on lui demande explicitement (état, lien).
 *
 * Basculé, le CRM LIT au cockpit ce qui vit désormais au Suivi franchisé (sf_guide_dossier, sf_formateurs_dossier,
 * sf_emplacement : GET integration/guide|formateurs|emplacement/{n}, gardés pour la requête) : guide pré-ouverture et pack
 * de signature (guides.php), formateurs désignés (formation.php fmt_noms, GET /doc-valeurs), réseau (reseau.php).
 *
 * Tout appel au cockpit passe par sf_cockpit() : jeton de service `X-Service-Token`, par le serveur lui-même
 * (sf_relais_cible, la règle de nl_http_get), 8 s pour une lecture, 15 s pour une écriture. Journal : méthode,
 * chemin, code — jamais une donnée personnelle.
 */

require_once __DIR__ . '/sf_relais.php';

/** Basculé : le cockpit porte les dossiers signés (même réglage que le relais). */
function sf_bascule_active(): bool
{
    return sf_relais_actif();
}

/**
 * Une route d'intégration du cockpit : `<nl_cockpit_base>/formation/suivi-franchise/integration/<chemin>`.
 * `$chemin` = « etat », « dossiers », « dossiers/12 »… (^[a-z-]+(/\d+)?$), sinon InvalidArgumentException — rien ne
 * part. Jeton de service illisible ou vide : code 0 « jeton », rien ne part. Corps que json_encode ne sait pas écrire :
 * code 0 « corps », rien ne part. Cockpit injoignable (ou trop lent) :
 * code 0 « injoignable ». Une réponse HTTP : son code, son JSON (null s'il n'en est pas un), et `erreur` = null pour
 * un 2xx, sinon le champ `error` de la réponse (« http » à défaut).
 * `$requete` : paramètres d'adresse (« ?nom=… »), jamais écrits au journal.
 * @return array{code: int, json: ?array, erreur: ?string}
 */
function sf_cockpit(string $method, string $chemin, ?array $corps = null, int $delai = 8, array $requete = []): array
{
    if (!preg_match('#^[a-z-]+(/\d+)?$#D', $chemin)) throw new InvalidArgumentException('chemin du cockpit refusé');
    try { $jeton = trim((string) cles_jeton_service(db())); } catch (Throwable $e) { $jeton = ''; }
    if ($jeton === '' || preg_match('/[\r\n]/', $jeton)) return ['code' => 0, 'json' => null, 'erreur' => 'jeton'];

    $entetes = ['X-Service-Token: ' . $jeton, 'Accept: application/json'];
    $brut = '';
    if ($corps !== null) {
        $entetes[] = 'Content-Type: application/json; charset=utf-8';
        $brut = json_encode($corps, JSON_UNESCAPED_UNICODE);
        // Un corps que json_encode ne sait pas écrire (texte hors UTF-8, NAN…) ne part pas : jamais un corps vide.
        if ($brut === false) return ['code' => 0, 'json' => null, 'erreur' => 'corps'];
    }
    $url = rtrim(nl_cockpit_base(), '/') . '/formation/suivi-franchise/integration/' . $chemin
        . ($requete ? '?' . http_build_query($requete, '', '&', PHP_QUERY_RFC3986) : '');
    $r = sf_relais_requete(strtoupper($method), $url, $entetes, $brut, max(1, $delai));
    if ($r['erreur'] !== null || $r['code'] < 100) {
        error_log('crm sf-cockpit: ' . strtoupper($method) . ' ' . $chemin . ' → injoignable (' . (string) $r['erreur'] . ')');
        return ['code' => 0, 'json' => null, 'erreur' => 'injoignable'];
    }
    error_log('crm sf-cockpit: ' . strtoupper($method) . ' ' . $chemin . ' → ' . $r['code']);
    $json = json_decode($r['corps'], true);
    $json = is_array($json) ? $json : null;
    $erreur = $r['code'] >= 200 && $r['code'] < 300 ? null : (is_string($json['error'] ?? null) && $json['error'] !== '' ? $json['error'] : 'http');
    return ['code' => $r['code'], 'json' => $json, 'erreur' => $erreur];
}

/**
 * La page du Suivi franchisé au cockpit : le portail Ouvertures (« …/consulant_bo/ouvertures/ », 16/12/2026 ; Apache
 * ramène …/consulant_bo/ouvertures/ à /ouvertures/). L'ancienne page, /suivi-franchise/, n'est plus qu'un renvoi.
 */
function sf_page_cockpit(): string
{
    return preg_replace('#/api/cockpit/?$#', '', rtrim(nl_cockpit_base(), '/')) . '/ouvertures/';
}

/**
 * Lien vers un dossier du Suivi franchisé, signé au nom de `$nom` (qui ouvre) : le cockpit le reconnaît par `?de=`
 * (sf_jeton_lire, formation/src/suivi_franchise/qui.php : base64url(json{nom, fonction, exp}) . '.' . HMAC-SHA256 de
 * la charge avec le jeton de service), valable 5 minutes. `$dossierId` 0 : la page des dossiers, sans « #… ».
 * Jeton de service illisible : le lien sans `?de=` (le cockpit demandera qui ouvre).
 */
function sf_lien_dossier(int $dossierId, string $nom): string
{
    $url = sf_page_cockpit();
    try { $cle = trim((string) cles_jeton_service(db())); } catch (Throwable $e) { $cle = ''; }
    $nom = trim($nom);
    if ($cle !== '' && $nom !== '') {
        $charge = rtrim(strtr(base64_encode((string) json_encode(
            ['nom' => $nom, 'fonction' => 'Recrutement & développement', 'exp' => time() + 300], JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');
        $url .= '?de=' . $charge . '.' . hash_hmac('sha256', $charge, $cle);
    }
    return $dossierId > 0 ? $url . '#dossier?id=' . $dossierId : $url;
}

/**
 * L'état d'intégration du cockpit (GET integration/etat, servi même éteint) : {joignable, actif, migration, code, erreur}
 * — `code` et `erreur` ceux de sf_cockpit (code 0 « injoignable » / « jeton », 401 « jeton de service »…).
 */
function sf_etat_cockpit(): array
{
    $r = sf_cockpit('GET', 'etat');
    $j = $r['code'] === 200 ? $r['json'] : null;
    return ['joignable' => $j !== null, 'actif' => ($j['actif'] ?? null) === true, 'migration' => ($j['migration'] ?? null) === true,
        'code' => $r['code'], 'erreur' => $r['erreur']];
}

/** Pourquoi le cockpit n'a pas rendu son état : la cause en clair (jeton, silence, code HTTP). */
function sf_cause_etat(array $e): string
{
    if ($e['code'] === 401 || ($e['code'] === 0 && $e['erreur'] === 'jeton')) return 'jeton de service refusé par le cockpit';
    if ($e['code'] === 0) return 'le cockpit ne répond pas';
    return 'le Suivi franchisé du cockpit a répondu ' . $e['code'] . ($e['code'] === 200 ? ' sans état lisible' : '');
}

/**
 * Allume ou éteint la bascule. L'allumage exige un cockpit prêt (`GET integration/etat` : actif ET migration faite),
 * sinon 409 `cockpit` et sa raison, rien n'est écrit. L'extinction (retour au CRM) est toujours acceptée.
 * → ['ok' => true, 'actif' => bool] ou ['error' => 'cockpit', 'message' => string, '_code' => 409]
 */
function sf_bascule_ecrire(bool $actif): array
{
    if ($actif) {
        $e = sf_etat_cockpit();
        $raison = !$e['joignable'] ? 'Rien n’a été basculé : ' . sf_cause_etat($e) . '.'
            : (!$e['migration'] ? 'La migration du Suivi franchisé n’est pas faite au cockpit : rejouez la reprise d’abord.'
            : (!$e['actif'] ? 'Le Suivi franchisé n’est pas allumé au cockpit (sf.actif) : allumez-le d’abord.' : ''));
        if ($raison !== '') return ['error' => 'cockpit', 'message' => $raison, '_code' => 409];
    }
    $avant = sf_bascule_active();
    setting_put('sf_apps_cockpit', $actif ? '1' : '0');
    audit_log('sf_bascule', 'reglage', 'sf_apps_cockpit', ['actif' => $actif, 'avant' => $avant]);
    if (!$actif) return ['ok' => true, 'actif' => false];
    // Les dossiers repris par le cockpit n'ont pas la marque au CRM : un rattrapage tout de suite la leur pose (le cockpit
    // est idempotent sur candId). Son échec ne défait jamais l'allumage : le rattrapage horaire reprendra.
    $rattrapage = ['passes' => 0, 'echecs' => 0];
    try { $rattrapage = sf_rattraper(); }
    catch (Throwable $e) {
        error_log('crm sf-cockpit: rattrapage à l’allumage : ' . $e->getMessage());
        $rattrapage['erreur'] = 'Le rattrapage n’a pas pu tourner : le rattrapage horaire le reprendra.';
    }
    return ['ok' => true, 'actif' => true, 'rattrapage' => $rattrapage];
}

/**
 * Le lien d'un dossier du Suivi franchisé (`$candId` 0 : la page des dossiers). Une fiche pas encore passée :
 * 404 `pas_passe`. Le n° du dossier vient du cockpit (GET integration/dossiers/{cand}) ; s'il ne le donne pas (ou ne
 * répond pas), le lien mène à la page des dossiers.
 */
function sf_lien_fiche(int $candId, string $nom): array
{
    if ($candId <= 0) return ['url' => sf_lien_dossier(0, $nom)];
    try {
        $st = db()->prepare('SELECT suivi_franchise_le FROM crm_candidates WHERE id = ?');
        $st->execute([$candId]);
        $le = $st->fetchColumn();
    } catch (Throwable $e) {
        error_log('crm sf-cockpit: lien : ' . $e->getMessage());
        return ['error' => 'lecture', '_code' => 500];
    }
    if ($le === false) return ['error' => 'introuvable', '_code' => 404];
    if ($le === null || $le === '') return ['error' => 'pas_passe', '_code' => 404];
    $r = sf_cockpit('GET', 'dossiers/' . $candId);
    $id = $r['code'] === 200 && is_int($r['json']['id'] ?? null) ? (int) $r['json']['id'] : 0;
    return ['url' => sf_lien_dossier(max(0, $id), $nom)];
}

/**
 * La date de signature d'une fiche (AAAA-MM-JJ), ou null si elle n'a pas signé. Signée = l'étape « Signature » validée
 * (étape courante au-delà, ou sa date de validation posée sur la fiche — basculé, l'étape courante reste sur Signature)
 * OU le contrat signé (DocuSign) déposé. La date : celle de la validation de Signature, sinon celle de la pièce, sinon
 * aujourd'hui (dossier d'avant les dates d'étape). La fiche ouverte est vérifiée par l'appelant.
 * `$c` : id, name, stage_idx, stage_dates. `$source` reçoit d'où vient la date : 'fiche' (validation de Signature),
 * 'piece' (contrat signé déposé) ou 'defaut' (aujourd'hui, faute de mieux : à ne jamais écrire comme une vraie date).
 */
function sf_signe_le(PDO $pdo, array $c, ?string &$source = null): ?string
{
    $source = null;
    $sig = proj_etape_signature($pdo);
    $jour = fn ($v): ?string => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v) && strtotime(substr($v, 0, 10)) ? substr($v, 0, 10) : null;
    $valide = null;
    $passe = false;
    if ($sig !== null && (int) $c['stage_idx'] >= $sig) {
        $dates = json_decode((string) ($c['stage_dates'] ?? ''), true);
        $valide = is_array($dates) ? $jour($dates[(string) $sig] ?? null) : null;
        $passe = (int) $c['stage_idx'] > $sig;
    }
    $piece = null;
    try {
        $q = $pdo->prepare("SELECT MAX(created_at) FROM crm_documents WHERE prospect = ? AND piece = 'contrat-docusign'");
        $q->execute([(string) $c['name']]);
        $piece = $jour($q->fetchColumn());
    } catch (Throwable $e) { /* colonne `piece` absente : aucune pièce */ }
    if ($valide === null && !$passe && $piece === null) return null;
    $source = $valide !== null ? 'fiche' : ($piece !== null ? 'piece' : 'defaut');
    return $valide ?? $piece ?? date('Y-m-d');
}

/**
 * La validation de l'étape « Signature » posée par le serveur (bouton « Envoyer au Suivi franchisé » : basculé, l'étape
 * courante reste sur Signature) : si l'étape courante d'une fiche ouverte EST Signature et que `stage_dates` n'a pas
 * encore sa date, elle reçoit maintenant (AAAA-MM-JJ HH:MM:SS, le format des dates d'étape), sous le verrou de
 * write_state (state_rev FOR UPDATE, + 1). Rien à poser : true. Écriture impossible : false.
 */
function sf_valider_signature(PDO $pdo, int $candId): bool
{
    $sig = proj_etape_signature($pdo);
    if ($sig === null) return true;
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ? FOR UPDATE');
        $lock->execute(['state_rev']);
        $q = $pdo->prepare('SELECT stage_idx, closed, stage_dates FROM crm_candidates WHERE id = ? FOR UPDATE');
        $q->execute([$candId]);
        $c = $q->fetch(PDO::FETCH_ASSOC);
        $dates = $c ? json_decode((string) ($c['stage_dates'] ?? ''), true) : null;
        $dates = is_array($dates) ? $dates : [];
        if ($c && (int) $c['closed'] === 0 && (int) $c['stage_idx'] === $sig && trim((string) ($dates[(string) $sig] ?? '')) === '') {
            $dates[(string) $sig] = date('Y-m-d H:i:s');
            $pdo->prepare('UPDATE crm_candidates SET stage_dates = ? WHERE id = ?')->execute([json_encode((object) $dates), $candId]);
            $pdo->exec("UPDATE crm_settings SET svalue = CAST(svalue AS UNSIGNED) + 1 WHERE skey = 'state_rev'");
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('crm sf-cockpit: validation de Signature : ' . $e->getMessage());
        return false;
    }
}

/* ---------------- ce que le CRM basculé lit chez le cockpit (Task 4) ---------------- */

/** Les lectures du cockpit gardées pour la requête : [chemin => réponse|null] ; `muet` = il n'a pas répondu (plus rappelé). */
function &sf_lectures(): array
{
    static $l = ['memo' => [], 'muet' => false];
    return $l;
}

/** Oublie les lectures gardées (bancs d'essai : une « requête » par cas). */
function sf_lectures_oublier(): void
{
    $l = &sf_lectures();
    $l = ['memo' => [], 'muet' => false];
}

/**
 * Une lecture du cockpit (GET integration/<chemin>), gardée pour la requête : un 200 rend son JSON, autre chose null.
 * Cockpit muet (code 0 : injoignable, jeton) : null, et il n'est plus rappelé pendant la requête — une page qui lit
 * trente emplacements n'attend pas trente fois 8 s.
 */
function sf_lire(string $chemin): ?array
{
    $l = &sf_lectures();
    if (array_key_exists($chemin, $l['memo'])) return $l['memo'][$chemin];
    if ($l['muet']) return null;
    $r = sf_cockpit('GET', $chemin);
    if ($r['code'] === 0) $l['muet'] = true;
    return $l['memo'][$chemin] = $r['code'] === 200 && is_array($r['json']) ? $r['json'] : null;
}

/**
 * Le guide d'un dossier au cockpit (GET integration/guide/{cand}, sf_guide_lire) : {points, lien, pin, ouverture,
 * consultant} — les points du countdown (sans les « pas nécessaire »), le lien direct de l'application et son PIN,
 * l'ouverture (AAAA-MM-JJ ou null), le consultant du dossier {nom, email, telephone} ('' quand il manque, ou quand un
 * cockpit d'avant ne le rend pas). null : pas de dossier (404), réponse illisible ou cockpit injoignable. Gardé pour
 * la requête.
 */
function sf_guide_dossier(int $candId): ?array
{
    if ($candId <= 0) return null;
    $j = sf_lire('guide/' . $candId);
    if ($j === null || !is_array($j['points'] ?? null) || !is_string($j['lien'] ?? null) || !is_string($j['pin'] ?? null)) return null;
    $ouv = is_string($j['ouverture'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $j['ouverture']) ? $j['ouverture'] : null;
    $cs = is_array($j['consultant'] ?? null) ? $j['consultant'] : [];
    $txt = fn (string $k): string => is_string($cs[$k] ?? null) ? trim($cs[$k]) : '';
    return ['points' => array_values(array_filter($j['points'], 'is_array')), 'lien' => $j['lien'], 'pin' => $j['pin'], 'ouverture' => $ouv,
        'consultant' => ['nom' => $txt('nom'), 'email' => $txt('email'), 'telephone' => $txt('telephone')]];
}

/**
 * Les formateurs désignés d'un dossier au cockpit (GET integration/formateurs/{cand}) : ['blocs' => [n => nom]].
 * null : pas de dossier, illisible ou injoignable. Gardé pour la requête.
 */
function sf_formateurs_dossier(int $candId): ?array
{
    if ($candId <= 0) return null;
    $j = sf_lire('formateurs/' . $candId);
    if ($j === null || !is_array($j['blocs'] ?? null)) return null;
    $b = [];
    foreach ($j['blocs'] as $n => $nom) if (preg_match('/^\d{1,2}$/D', (string) $n) && is_string($nom) && trim($nom) !== '') $b[(int) $n] = trim($nom);
    ksort($b);
    return ['blocs' => $b];
}

/**
 * L'ouverture et le countdown d'un emplacement au cockpit (GET integration/emplacement/{opp}) : ['ouverture' => ?string,
 * 'countdownId' => ?int]. null : illisible ou injoignable. Gardé pour la requête.
 */
function sf_emplacement(int $oppId): ?array
{
    if ($oppId <= 0) return null;
    $j = sf_lire('emplacement/' . $oppId);
    if ($j === null) return null;
    $ouv = is_string($j['ouverture'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $j['ouverture']) ? $j['ouverture'] : null;
    return ['ouverture' => $ouv, 'countdownId' => is_int($j['countdownId'] ?? null) && $j['countdownId'] > 0 ? $j['countdownId'] : null];
}

/** Le n° de LA fiche de ce nom passée au Suivi franchisé (suivi_franchise_le posé), sinon null (aucune, ou plusieurs). */
function sf_fiche_passee(string $nom): ?int
{
    $nom = trim($nom);
    if ($nom === '') return null;
    try {
        $q = db()->prepare('SELECT id FROM crm_candidates WHERE name = ? AND suivi_franchise_le IS NOT NULL');
        $q->execute([$nom]);
        $ids = $q->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) { return null; }
    return count($ids) === 1 ? (int) $ids[0] : null;
}

/** Le libellé, dans les simulations (effacement, recommencement), du dossier que le cockpit retire s'il en a un. */
const SF_DOSSIER_COCKPIT = 'Dossier du Suivi franchisé (cockpit), s’il existe';

/**
 * Basculé : parmi les fiches `$ids`, celles qui PEUVENT avoir un dossier au cockpit — marquées (suivi_franchise_le) ou
 * signées (sf_signe_le, la règle du passage de relais : un dossier repris par la reprise du cockpit est au-delà de la
 * Signature au CRM, sans la marque). Le CRM demande au cockpit de retirer ou de renommer leur dossier (404 s'il n'en a
 * pas) ; les autres ne lui demandent rien. Éteint : []. Lecture impossible : null — l'appelant refuse le geste
 * (SF_REFUS_LECTURE), il ne passe jamais le cockpit en silence. (L'effacement RGPD, lui, demande pour toute fiche.)
 * @return int[]|null
 */
function sf_fiches_a_demander(PDO $pdo, array $ids): ?array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
    if (!$ids || !sf_bascule_active()) return [];
    try {
        $q = $pdo->prepare('SELECT id, name, stage_idx, stage_dates, suivi_franchise_le FROM crm_candidates WHERE id IN ('
            . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id');
        $q->execute($ids);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('crm sf-cockpit: fiches illisibles : ' . $e->getMessage());
        return null;
    }
    $out = [];
    foreach ($rows as $c) {
        if ($c['suivi_franchise_le'] !== null || sf_signe_le($pdo, $c) !== null) $out[] = (int) $c['id'];
    }
    return $out;
}

/** Le refus d'un geste quand la fiche n'a pas pu être relue (sf_fiches_a_demander → null) : rien n'est fait. */
const SF_REFUS_LECTURE = ['ok' => false, 'error' => 'suivi_franchise_lecture', '_code' => 409,
    'message' => 'La fiche n’a pas pu être relue pour le Suivi franchisé : rien n’a été fait. Réessayez dans quelques minutes.'];

/** Ce qui a empêché le cockpit de répondre à une demande du CRM, en clair. */
function sf_cause_demande(array $r): string
{
    if ($r['code'] === 0) return $r['erreur'] === 'jeton' ? 'jeton de service illisible' : 'il ne répond pas';
    return 'réponse ' . $r['code'] . ($r['erreur'] !== null && $r['erreur'] !== 'http' ? ' « ' . $r['erreur'] . ' »' : '');
}

/**
 * Effacement RGPD, « Recommencer le parcours », « Remettre le dossier au DIP » basculés : le cockpit retire d'abord le
 * dossier de chaque fiche qui peut en avoir un (sf_fiches_a_demander ; DELETE integration/dossiers/{cand}), AVANT que le CRM ne touche à rien. 200, ou 404
 * (pas de dossier) : null, le CRM continue. Autre chose (cockpit injoignable, jeton, 503…) : le refus 409
 * `suivi_franchise_injoignable`, rien n'est fait au CRM. Un nouvel essai termine le travail : le cockpit répond alors 404.
 * `$geste` : ce qui n'a pas été fait (« effacé », « recommencé », « remis au DIP »). `$noms` {cand: nom} (effacement RGPD) :
 * `?nom=` — sans dossier, le cockpit efface aussi ce qu'il range sous ce nom (suivi de formation ajouté à la main…) ;
 * 409 `homonyme` si un dossier d'une autre fiche porte ce nom (rien n'est effacé). `$rgpd` (l'effacement RGPD seulement) :
 * `rgpd=1` — le cockpit pseudonymise aussi son journal.
 */
function sf_demander_retrait(array $candIds, string $geste, array $noms = [], bool $rgpd = false): ?array
{
    foreach ($candIds as $id) {
        $nom = trim((string) ($noms[$id] ?? ''));
        $r = sf_cockpit('DELETE', 'dossiers/' . (int) $id, null, 15, sf_requete_retrait($nom, $rgpd));
        if ($r['code'] === 200 || $r['code'] === 404) continue;
        if ($r['code'] === 409 && $r['erreur'] === 'homonyme') {
            return ['ok' => false, 'error' => 'suivi_franchise_injoignable', '_code' => 409,
                'message' => "Le dossier d’une autre fiche porte le nom « $nom » au Suivi franchisé : rien n’a été $geste. Renommez l’une des deux fiches, puis réessayez."];
        }
        return ['ok' => false, 'error' => 'suivi_franchise_injoignable', '_code' => 409,
            'message' => "Le Suivi franchisé (cockpit) n’a pas retiré le dossier de ce candidat (" . sf_cause_demande($r) . ") : rien n’a été $geste au CRM. Réessayez dans quelques minutes."];
    }
    return null;
}

/** Les paramètres d'adresse d'un DELETE integration/dossiers/{cand} : `nom` (s'il désigne la fiche seule), `rgpd=1`. */
function sf_requete_retrait(string $nom, bool $rgpd): array
{
    return ($nom !== '' ? ['nom' => $nom] : []) + ($rgpd ? ['rgpd' => '1'] : []);
}

/** Ce que l'effacement RGPD éteint ajoute à la liste « à faire à la main » quand le cockpit n'a pas pu effacer. */
const SF_DOSSIER_COCKPIT_MANUEL = 'Dossier du Suivi franchisé (cockpit) : le cockpit n’a pas répondu à l’effacement — effacez le dossier de ce candidat dans le Suivi franchisé (et son journal), s’il en a un.';

/**
 * Effacement RGPD, interrupteur ÉTEINT (Ruling 36) : le CRM reste la source, mais le cockpit peut garder une copie (une
 * reprise faite, un retour en arrière) — on lui demande quand même d'effacer, AU MIEUX, avec `?nom=` et `rgpd=1`. Jamais un
 * refus : true = fait (200), rien à effacer (404) ou tables du cockpit pas encore créées (503 `migration`) ; false = le
 * cockpit n'a pas effacé (muet, jeton, homonyme, 503…) — l'appelant le met dans la liste « à faire à la main ».
 */
function sf_effacer_eteint(array $candIds, array $noms): bool
{
    $ok = true;
    foreach ($candIds as $id) {
        $nom = trim((string) ($noms[$id] ?? ''));
        try { $r = sf_cockpit('DELETE', 'dossiers/' . (int) $id, null, 15, sf_requete_retrait($nom, true)); }
        catch (Throwable $e) { $r = ['code' => 0, 'json' => null, 'erreur' => 'interne']; }
        if ($r['code'] === 200 || $r['code'] === 404 || ($r['code'] === 503 && $r['erreur'] === 'migration')) continue;
        $ok = false;
    }
    return $ok;
}

/**
 * « Arrêter » / « Rouvrir » une fiche PASSÉE au Suivi franchisé (Ruling 38) : basculé, le dossier du cockpit suit
 * (PUT integration/dossiers/{cand} {statut, motif, par}) AVANT que l'écran n'arrête ou ne rouvre la fiche. Éteint, ou fiche
 * pas passée (suivi_franchise_le vide) : {ok, cockpit: false}, rien n'est demandé. 200 : {ok, cockpit: true} ; 404 (pas de
 * dossier) : {ok, cockpit: false}, on continue. Autre chose (cockpit muet, jeton, 409 `abouti`…) : le refus 409
 * `suivi_franchise_injoignable` et son message — l'écran ne change rien. Le chemin inverse (le cockpit arrête un dossier,
 * POST dossier-statut, lib/suivi_franchise.php) écrit la fiche sans jamais rappeler le cockpit.
 */
function sf_statut_fiche(int $candId, string $statut, string $motif, string $par): array
{
    if (!in_array($statut, ['arrete', 'ouvert'], true)) return ['ok' => false, 'error' => 'statut', '_code' => 422];
    $motif = trim($motif);
    if ($statut === 'arrete' && $motif === '') return ['ok' => false, 'error' => 'motif', '_code' => 422];
    if (!sf_bascule_active()) return ['ok' => true, 'cockpit' => false];
    try {
        $q = db()->prepare('SELECT suivi_franchise_le FROM crm_candidates WHERE id = ?');
        $q->execute([$candId]);
        $le = $q->fetchColumn();
    } catch (Throwable $e) {
        error_log('crm sf-cockpit: statut, lecture : ' . $e->getMessage());
        return SF_REFUS_LECTURE;
    }
    if ($le === false) return ['ok' => false, 'error' => 'introuvable', '_code' => 404];
    if ($le === null || $le === '') return ['ok' => true, 'cockpit' => false];
    $corps = ['statut' => $statut] + ($statut === 'arrete' ? ['motif' => mb_substr($motif, 0, 255)] : []) + ['par' => mb_substr(trim($par), 0, 160) ?: 'Recrutement (CRM)'];
    $r = sf_cockpit('PUT', 'dossiers/' . $candId, $corps, 15);
    if ($r['code'] === 200) return ['ok' => true, 'cockpit' => true];
    if ($r['code'] === 404) return ['ok' => true, 'cockpit' => false];
    $quoi = $statut === 'arrete' ? 'arrêté' : 'rouvert';
    $message = $r['code'] === 409 && $r['erreur'] === 'abouti'
        ? 'Le dossier est clôturé (parcours abouti) dans le Suivi franchisé : il ne s’arrête plus. Rien n’a été changé.'
        : "Le Suivi franchisé (cockpit) n’a pas $quoi le dossier de ce candidat (" . sf_cause_demande($r) . ') : rien n’a été changé. Réessayez dans quelques minutes.';
    return ['ok' => false, 'error' => 'suivi_franchise_injoignable', '_code' => 409, 'message' => $message];
}

/**
 * Renommage basculé (les fiches de l'ancien nom qui peuvent avoir un dossier, sf_fiches_a_demander) : le cockpit renomme d'abord son dossier (PUT integration/dossiers/{cand} {nom}).
 * 200, ou 404 (pas de dossier) : null, le CRM renomme. 409 `homonyme` : le refus 409 `homonyme`. Autre chose (cockpit
 * injoignable, 503 occupé…) : le refus 409 `suivi_franchise_injoignable`. Rien n'est renommé au CRM sur un refus.
 */
function sf_demander_renommage(array $candIds, string $nouveau): ?array
{
    foreach ($candIds as $id) {
        $r = sf_cockpit('PUT', 'dossiers/' . (int) $id, ['nom' => $nouveau], 15);
        if ($r['code'] === 200 || $r['code'] === 404) continue;
        if ($r['code'] === 409 && $r['erreur'] === 'homonyme') {
            return ['ok' => false, 'error' => 'homonyme', '_code' => 409,
                'message' => "Un autre dossier du Suivi franchisé porte déjà le nom « $nouveau » : la fiche n’a pas été renommée. Choisissez un autre nom (ou renommez l’autre dossier au cockpit)."];
        }
        return ['ok' => false, 'error' => 'suivi_franchise_injoignable', '_code' => 409,
            'message' => 'Le Suivi franchisé (cockpit) n’a pas renommé le dossier de ce candidat (' . sf_cause_demande($r) . ') : la fiche n’a pas été renommée. Réessayez dans quelques minutes.'];
    }
    return null;
}

/**
 * Basculé : les formateurs du cockpit pour la fiche `$nom` (passée), en variables du guide — ['formateur_<n>' => nom].
 * Ils l'emportent sur crm_doc_valeurs.formateur_<n> (fmt_noms, GET /doc-valeurs). Éteint, pas passée, cockpit muet : [].
 */
function sf_formateurs_valeurs(string $nom): array
{
    if (!sf_bascule_active()) return [];
    $id = sf_fiche_passee($nom);
    $f = $id !== null ? sf_formateurs_dossier($id) : null;
    $out = [];
    foreach ($f['blocs'] ?? [] as $n => $v) $out['formateur_' . $n] = $v;
    return $out;
}

/** Les refus du cockpit propres à une fiche : gardés (sf_rattrapage_refus), retentés seulement par le bouton. */
const SF_REFUS_FICHE = ['homonyme', 'countdown_existant'];
/** Les refus qui ne tiennent pas à la fiche (réglage, cockpit muet, jeton) : ils arrêtent le lot du rattrapage. */
const SF_REFUS_GLOBAUX = ['inactif', 'crm_url', 'injoignable', 'jeton'];

/** Les refus 409 du cockpit gardés pour le rattrapage : {candId: erreur} (réglage `sf_rattrapage_refus`). */
function sf_refus_lire(): array
{
    $r = json_decode((string) setting('sf_rattrapage_refus'), true);
    return is_array($r) ? $r : [];
}

function sf_refus_noter(int $candId, ?string $erreur): void
{
    $r = sf_refus_lire();
    $avant = $r[(string) $candId] ?? null;
    if ($avant === $erreur) return;
    if ($erreur === null) unset($r[(string) $candId]); else $r[(string) $candId] = $erreur;
    try { setting_put('sf_rattrapage_refus', (string) json_encode((object) $r, JSON_UNESCAPED_UNICODE)); }
    catch (Throwable $e) { error_log('crm sf-cockpit: refus non gardé : ' . $e->getMessage()); }
}

/** Le message en clair d'un passage de relais refusé (erreur du cockpit ou du CRM). */
function sf_passer_message(string $erreur, int $code): string
{
    return [
        'homonyme' => 'Deux dossiers portent ce nom dans le Suivi franchisé : rien n’a été passé. Renommez la fiche (ou l’autre dossier au cockpit), puis réessayez.',
        'countdown_existant' => 'Un countdown porte déjà ce nom au cockpit, sans dossier : rien n’a été passé. Tranchez-le dans le Suivi franchisé (le rattacher ou le retirer), puis réessayez.',
        'crm_url' => 'Le cockpit ne connaît pas encore l’adresse publique du CRM : ouvrez le CRM par son adresse https, puis réessayez.',
        'inactif' => 'Le Suivi franchisé n’est pas allumé au cockpit (sf.actif) : rien n’a été passé.',
        'occupe' => 'Le Suivi franchisé est occupé avec ce nom : réessayez dans un instant.',
        'candidat' => 'Le cockpit a refusé la fiche (numéro ou nom manquant) : rien n’a été passé.',
        'injoignable' => 'Le Suivi franchisé du cockpit ne répond pas : le dossier n’est pas encore passé, réessayez plus tard.',
        'jeton' => 'Jeton de service refusé par le cockpit : le dossier n’est pas encore passé.',
        'corps' => 'Les données de la fiche sont illisibles (caractères invalides) : corrigez la fiche, puis réessayez.',
        'reponse' => 'Le Suivi franchisé a répondu sans le dossier attendu : réessayez plus tard.',
        'ecriture' => 'Le dossier est passé au Suivi franchisé, mais la fiche n’a pas pu être marquée : réessayez.',
    ][$erreur] ?? ('Le Suivi franchisé a refusé le passage (code ' . $code . ') : rien n’a été passé.');
}

/**
 * Le passage de relais d'une fiche signée au Suivi franchisé du cockpit (POST integration/dossiers, idempotent sur
 * candId). Basculé seulement ; fiche ouverte et signée (sf_signe_le). `$valider` (le bouton « Envoyer au Suivi
 * franchisé ») : une fiche dont l'étape courante est Signature et qui n'a pas encore sa date de validation la reçoit
 * d'abord (sf_valider_signature). Réussi : `suivi_franchise_le` posé (le premier passage garde sa date) et, à cette
 * première marque seulement, une note « Passé au Suivi franchisé » au fil et `state_rev` + 1 sous son verrou. Un refus
 * propre à la fiche (SF_REFUS_FICHE) est gardé (sf_rattrapage_refus) : le rattrapage horaire ne le retente plus, seul le
 * bouton le fait ; un passage réussi l'efface. Rien n'est envoyé au candidat.
 * → ['ok' => true, 'id', 'pin', 'lien', 'cree'] ou ['ok' => false, 'code', 'erreur', 'message']
 */
function sf_passer(int $candId, ?string $par = null, bool $valider = false): array
{
    $refus = fn (int $code, string $erreur): array => ['ok' => false, 'code' => $code, 'erreur' => $erreur, 'message' => sf_passer_message($erreur, $code)];
    if (!sf_bascule_active()) {
        return ['ok' => false, 'code' => 409, 'erreur' => 'eteint', 'message' => 'Le Suivi franchisé n’est pas basculé au CRM : rien n’a été passé.'];
    }
    $pdo = db();
    if ($valider && !sf_valider_signature($pdo, $candId)) return $refus(500, 'ecriture');
    try {
        $q = $pdo->prepare('SELECT c.id, c.name, c.email, c.phone, c.lang, c.zone, c.opp_id, c.stage_idx, c.closed, c.stage_dates, o.city
                              FROM crm_candidates c LEFT JOIN crm_cd_opportunities o ON o.id = c.opp_id WHERE c.id = ?');
        $q->execute([$candId]);
        $c = $q->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('crm sf-cockpit: passer, lecture : ' . $e->getMessage());
        return ['ok' => false, 'code' => 500, 'erreur' => 'lecture', 'message' => 'La fiche n’a pas pu être lue.'];
    }
    if (!$c) return ['ok' => false, 'code' => 404, 'erreur' => 'introuvable', 'message' => 'Fiche introuvable.'];
    $signeSource = null;
    $signeLe = (int) $c['closed'] === 1 ? null : sf_signe_le($pdo, $c, $signeSource);
    if ($signeLe === null) {
        return ['ok' => false, 'code' => 409, 'erreur' => 'pas_signe', 'message' => (int) $c['closed'] === 1
            ? 'Le parcours est arrêté : rouvrez-le avant de l’envoyer au Suivi franchisé.'
            : 'Le contrat n’est pas encore signé (étape « Signature » à valider, ou contrat signé à déposer).'];
    }
    $qui = $par ?? (function_exists('crm_current_user') ? (string) (crm_current_user()['name'] ?? '') : '');
    $ville = trim((string) ($c['city'] ?? ''));
    if ($ville === '') $ville = trim((string) (preg_split('/\s+[—–-]\s+/u', (string) $c['zone'])[0] ?? ''));
    if (mb_strtolower($ville) === 'en attente') $ville = '';
    $r = sf_cockpit('POST', 'dossiers', [
        'candId' => (int) $c['id'], 'nom' => (string) $c['name'], 'email' => (string) ($c['email'] ?? ''), 'telephone' => (string) $c['phone'],
        'lang' => (string) $c['lang'], 'oppId' => $c['opp_id'] !== null ? (int) $c['opp_id'] : null, 'ville' => $ville, 'consultant' => $qui,
        'signeLe' => $signeLe, 'crmUrl' => rtrim(trim((string) setting('crm_public_url')), '/'),
    ], 15);
    if ($r['code'] === 0 || $r['code'] === 401) return $refus(502, $r['code'] === 401 ? 'jeton' : (string) $r['erreur']);
    if ($r['code'] >= 300) {
        // Seuls les refus propres à la fiche sont gardés : un refus global (cockpit éteint, adresse du CRM inconnue) se
        // lève de lui-même, la fiche reste à rattraper.
        if (in_array($r['erreur'], SF_REFUS_FICHE, true)) sf_refus_noter($candId, (string) $r['erreur']);
        return $refus($r['code'], (string) $r['erreur']);
    }
    $j = $r['json'] ?? [];
    if (!is_int($j['id'] ?? null) || !is_string($j['pin'] ?? null) || $j['pin'] === '') return $refus(502, 'reponse');
    $cree = ($j['cree'] ?? false) === true;
    sf_refus_noter($candId, null);
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ? FOR UPDATE');
        $lock->execute(['state_rev']);
        $maj = $pdo->prepare('UPDATE crm_candidates SET suivi_franchise_le = NOW() WHERE id = ? AND suivi_franchise_le IS NULL');
        $maj->execute([$candId]);
        $change = $maj->rowCount() > 0;
        // La note suit la PREMIÈRE marque de la fiche, pas `cree` du cockpit : un rejeu après une écriture ratée ici
        // (le cockpit répond alors `cree` faux) l'écrit quand même, une fois.
        if ($change) {
            $pdo->prepare("INSERT INTO crm_messages (prospect, direction, channel, subject, body, status, tags, created_by)
                           VALUES (?, 'sortant', 'note', 'Passé au Suivi franchisé', ?, 'envoye', 'Suivi franchisé', ?)")
                // La date de signature n'est citée que si elle est vraie (validation de Signature, pièce DocuSign) : un dossier
                // d'avant les dates d'étape n'a qu'« aujourd'hui » par défaut, jamais écrit au fil comme sa date de signature.
                ->execute([(string) $c['name'], 'Dossier passé au Suivi franchisé du cockpit le ' . date('d/m/Y')
                    . ($signeSource === 'fiche' || $signeSource === 'piece' ? ' (contrat signé le ' . date('d/m/Y', (int) strtotime($signeLe)) . ')' : '')
                    . ' : le suivi jusqu’à l’ouverture se fait désormais là.', $qui !== '' ? mb_substr($qui, 0, 160) : 'Suivi franchisé']);
            $pdo->exec("UPDATE crm_settings SET svalue = CAST(svalue AS UNSIGNED) + 1 WHERE skey = 'state_rev'");
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('crm sf-cockpit: passer, écriture : ' . $e->getMessage());
        return $refus(500, 'ecriture');
    }
    return ['ok' => true, 'id' => (int) $j['id'], 'pin' => (string) $j['pin'], 'lien' => (string) ($j['lien'] ?? ''), 'cree' => $cree];
}

/**
 * Le rattrapage : les fiches ouvertes et signées pas encore passées, 10 au plus, sauf celles qu'un refus propre à la
 * fiche a écartées (SF_REFUS_FICHE, retentées seulement par le bouton). Un refus global (SF_REFUS_GLOBAUX) arrête le
 * lot : rien n'est gardé, les fiches restent pour le passage suivant. Éteint : rien. → {passes, echecs}
 */
function sf_rattraper(): array
{
    $bilan = ['passes' => 0, 'echecs' => 0];
    if (!sf_bascule_active()) return $bilan;
    $pdo = db();
    $sig = proj_etape_signature($pdo);
    $etape = $sig !== null ? 'c.stage_idx >= ' . (int) $sig : '0 = 1';
    $sql = "SELECT c.id, c.name, c.stage_idx, c.stage_dates FROM crm_candidates c WHERE c.closed = 0 AND c.auto_archived = 0 AND c.suivi_franchise_le IS NULL AND ($etape%s) ORDER BY c.id";
    try {
        $rows = $pdo->query(sprintf($sql, " OR EXISTS (SELECT 1 FROM crm_documents d WHERE d.prospect = c.name AND d.piece = 'contrat-docusign')"))->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $rows = $pdo->query(sprintf($sql, ''))->fetchAll(PDO::FETCH_ASSOC);   // colonne `piece` absente
    }
    $refus = sf_refus_lire();
    $n = 0;
    foreach ($rows as $c) {
        if ($n >= 10) break;
        if (isset($refus[(string) $c['id']]) || sf_signe_le($pdo, $c) === null) continue;
        $n++;
        $r = sf_passer((int) $c['id']);
        $bilan[!empty($r['ok']) ? 'passes' : 'echecs']++;
        if (in_array($r['erreur'] ?? '', SF_REFUS_GLOBAUX, true)) break;   // les suivantes recevraient le même refus
    }
    return $bilan;
}

/** Le rattrapage, une fois par heure au plus (crm_passes : cron et « ↻ Rafraîchir »). Basculé seulement. */
function sf_rattrapage_passe(): ?array
{
    if (!sf_bascule_active()) return null;
    $der = strtotime((string) setting('sf_rattrapage_last')) ?: 0;
    if (time() - $der < 3600) return null;
    setting_put('sf_rattrapage_last', date('Y-m-d H:i:s'));
    return sf_rattraper();
}

/**
 * Le contrat signé (DocuSign) vient d'être déposé pour `$nom` : basculé, la fiche passe au Suivi franchisé. Jamais
 * d'exception — l'échec du passage ne fait pas échouer le dépôt (le rattrapage horaire le reprend). Éteint : null.
 */
function sf_passer_contrat_depose(string $nom, ?string $par): ?array
{
    try {
        if (!sf_bascule_active()) return null;
        $q = db()->prepare('SELECT id FROM crm_candidates WHERE name = ?');
        $q->execute([$nom]);
        $ids = $q->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) === 0) return ['ok' => false, 'code' => 404, 'erreur' => 'introuvable', 'message' => 'Fiche introuvable.'];
        if (count($ids) > 1) {
            return ['ok' => false, 'code' => 409, 'erreur' => 'homonyme_crm', 'message' => 'Plusieurs fiches portent ce nom au CRM : envoyez le dossier depuis sa fiche.'];
        }
        return sf_passer((int) $ids[0], $par);
    } catch (Throwable $e) {
        error_log('crm sf-cockpit: passage au dépôt : ' . $e->getMessage());
        return ['ok' => false, 'code' => 500, 'erreur' => 'interne', 'message' => 'Le dossier n’a pas pu être envoyé au Suivi franchisé : réessayez depuis la fiche.'];
    }
}

/**
 * La pastille d'une fiche (« Suivi franchisé · <étape> · J-n ») et, pour une fiche pas encore passée, si elle est signée
 * (`signe`, la règle du passage de relais sf_signe_le, pièce DocuSign comprise : la fiche propose alors « Envoyer au Suivi
 * franchisé », un passage automatique raté se relance à la main). Éteint : {passe: false}, rien n'est lu.
 * Fiche pas marquée (suivi_franchise_le vide) : {passe: false, signe}, sans rien demander au cockpit. Fiche marquée : le
 * dossier au cockpit (GET integration/dossiers/{cand}), gardé 60 s dans le dossier temporaire (une fiche se rouvre
 * souvent ; clé = cette installation du CRM et la fiche) ; 404 (pas de dossier) : {passe: false, signe}, gardé aussi.
 * Cockpit muet ou réponse illisible : rien de gardé, 502 `suivi_franchise_injoignable`. Jamais le lien de l'application
 * (il porte le PIN) : seulement le n°, l'étape, le total, l'ouverture, J-n et le statut. Fiche inconnue : 404.
 */
function sf_dossier_pastille(int $candId): array
{
    if (!sf_bascule_active()) return ['passe' => false];
    $pdo = db();
    try {
        $q = $pdo->prepare('SELECT id, name, stage_idx, stage_dates, closed, suivi_franchise_le FROM crm_candidates WHERE id = ?');
        $q->execute([$candId]);
        $c = $q->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('crm sf-cockpit: pastille, lecture : ' . $e->getMessage());
        return ['error' => 'lecture', '_code' => 500];
    }
    if (!$c) return ['error' => 'introuvable', '_code' => 404];
    $signe = fn (): bool => (int) $c['closed'] === 0 && sf_signe_le($pdo, $c) !== null;
    if ($c['suivi_franchise_le'] === null || $c['suivi_franchise_le'] === '') return ['passe' => false, 'signe' => $signe()];
    $fichier = rtrim(sys_get_temp_dir(), '/') . '/atelierby-sf-dossier-' . substr(sha1(__DIR__ . '|' . $candId), 0, 24) . '.json';
    $garde = @json_decode((string) @file_get_contents($fichier), true);
    if (is_array($garde) && is_array($garde['r'] ?? null) && time() - (int) ($garde['at'] ?? 0) < 60) {
        $out = $garde['r'];
    } else {
        $r = sf_cockpit('GET', 'dossiers/' . $candId);
        if ($r['code'] === 404) $out = ['passe' => false];
        elseif ($r['code'] === 200 && is_array($r['json']) && is_int($r['json']['etape'] ?? null)) {
            $j = $r['json'];
            $ouv = is_string($j['ouverture'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $j['ouverture']) ? $j['ouverture'] : null;
            $out = ['passe' => true, 'id' => is_int($j['id'] ?? null) ? $j['id'] : null, 'etape' => $j['etape'],
                'etapeNom' => is_string($j['etapeNom'] ?? null) ? $j['etapeNom'] : '', 'total' => is_int($j['total'] ?? null) ? $j['total'] : null,
                'ouverture' => $ouv, 'joursRestants' => is_int($j['joursRestants'] ?? null) ? $j['joursRestants'] : null,
                'statut' => is_string($j['statut'] ?? null) ? $j['statut'] : ''];
        } else {
            return ['error' => 'suivi_franchise_injoignable', '_code' => 502];
        }
        @file_put_contents($fichier, (string) json_encode(['at' => time(), 'r' => $out], JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
    // `signe` se relit à chaque fois (une pièce déposée entre-temps), il n'est jamais gardé.
    return ($out['passe'] ?? false) === true ? $out : ['passe' => false, 'signe' => $signe()];
}

/**
 * Routes /suivi-franchise/* du CRM (session exigée par index.php). Rend null hors de ces routes ; sinon la réponse,
 * son code dans `_code` (200 à défaut).
 *   GET /suivi-franchise/etat     → {actif, cockpit: {joignable, actif, migration}}
 *   PUT /suivi-franchise/bascule  {actif: bool} — administrateur seulement (403 sinon)
 *   GET /suivi-franchise/lien?cand=<id> → {url}
 *   GET /suivi-franchise/dossier?cand=<id> → la pastille de la fiche (sf_dossier_pastille)
 *   POST /suivi-franchise/passer {cand, valider?} → le résultat de sf_passer (code HTTP = `code` en échec)
 *   POST /suivi-franchise/statut {cand, statut: 'arrete'|'ouvert', motif} → sf_statut_fiche (avant d'arrêter / rouvrir)
 *   GET /suivi-franchise/diag     → {https, remoteAddr, proxy} — administrateur seulement (403 sinon) : ce que PHP voit
 *                                   de la requête (le contrôle d'avant la bascule : la production doit dire https vrai,
 *                                   pas de proxy — sinon le relais n'enverrait pas la vraie adresse du téléphone)
 */
function sf_suivi_route(string $method, string $path, array $user, array $q, array $corps): ?array
{
    if (!str_starts_with($path, '/suivi-franchise/')) return null;
    if ($method === 'GET' && $path === '/suivi-franchise/etat') {
        return ['actif' => sf_bascule_active(), 'cockpit' => sf_etat_cockpit()];
    }
    if ($method === 'PUT' && $path === '/suivi-franchise/bascule') {
        if (($user['role'] ?? '') !== 'admin') return ['error' => 'forbidden', '_code' => 403];
        if (!is_bool($corps['actif'] ?? null)) return ['error' => 'actif', '_code' => 422];
        return sf_bascule_ecrire($corps['actif']);
    }
    if ($method === 'GET' && $path === '/suivi-franchise/diag') {
        if (($user['role'] ?? '') !== 'admin') return ['error' => 'forbidden', '_code' => 403];
        return ['https' => sf_relais_https(), 'remoteAddr' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            'proxy' => trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')) !== ''];
    }
    if ($method === 'GET' && $path === '/suivi-franchise/lien') {
        $cand = (string) ($q['cand'] ?? '0');
        if (!preg_match('/^\d{1,10}$/D', $cand)) return ['error' => 'cand', '_code' => 422];
        return sf_lien_fiche((int) $cand, (string) ($user['name'] ?? ''));
    }
    if ($method === 'GET' && $path === '/suivi-franchise/dossier') {
        $cand = (string) ($q['cand'] ?? '');
        if (!preg_match('/^[1-9]\d{0,9}$/D', $cand)) return ['error' => 'cand', '_code' => 422];
        return sf_dossier_pastille((int) $cand);
    }
    if ($method === 'POST' && $path === '/suivi-franchise/statut') {
        $cand = $corps['cand'] ?? null;
        if (!(is_int($cand) && $cand > 0) && !(is_string($cand) && preg_match('/^[1-9]\d{0,9}$/D', $cand))) return ['error' => 'cand', '_code' => 422];
        return sf_statut_fiche((int) $cand, (string) ($corps['statut'] ?? ''), (string) ($corps['motif'] ?? ''), (string) ($user['name'] ?? ''));
    }
    if ($method === 'POST' && $path === '/suivi-franchise/passer') {
        $cand = $corps['cand'] ?? null;
        if (!(is_int($cand) && $cand > 0) && !(is_string($cand) && preg_match('/^\d{1,10}$/D', $cand))) return ['error' => 'cand', '_code' => 422];
        $r = sf_passer((int) $cand, isset($user['name']) && $user['name'] !== '' ? (string) $user['name'] : null, ($corps['valider'] ?? false) === true);
        return empty($r['ok']) ? $r + ['_code' => (int) $r['code']] : $r;
    }
    return null;
}
