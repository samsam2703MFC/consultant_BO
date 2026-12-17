<?php
declare(strict_types=1);

/**
 * La vérification des posts par le community manager de la marque (Trooper, poste MET-26).
 *
 * Sam, 08/12/2026 : « le community manager Trooper agent AI doit vérifier les posts, une fois par semaine ou à chaque
 * fois que l'on émet un post (mission) ». Maquettes validées le 10/12/2026 (docs/maquettes/verification-posts-cm/) :
 * à chaque post émis ET une passe chaque lundi à 08:00 ; les posts de Trooper et du siège (pas ceux des franchisés) ;
 * le community manager CONSEILLE (il signale et propose une correction, le post garde sa date, le PDG confirme comme
 * avant). POUR INFORMATION depuis le 17/12/2026 (Sam : « faire le même pour l'agent community manager de marque (les
 * mêmes adaptations) », maquette docs/maquettes/verification-cm-information) : le réglage « Bloquer » est retiré, plus
 * aucun post n'est retenu à la publication ; un écart est « signalé, à votre appréciation ». L'IA relit avec la FICHE
 * du magasin de chaque Page (adresse, heures d'ouverture), comme la charte de l'Assistant IA du dashboard.
 *
 * Chaque vérification est une MISSION du community manager (une ligne de mar_sa_verification) : déclenchée (post émis,
 * passe du lundi, à la demande), faite, avec ses huit contrôles, son verdict et la correction proposée. Trooper les lit
 * (GET /verifications, au jeton de Trooper comme ses autres lectures du module).
 *
 * Les huit contrôles (les six règles du contrôle manuel, plus les dates et la langue) :
 *   logo, typo   le gabarit de la marque (visuel composé par le studio, un modèle, le serveur) ; sinon l'IA regarde l'image
 *   prix         remise et offre dans les règles du réseau, prix cités = ceux du catalogue (TFBuddy), offres encore exactes
 *   dates        les dates citées ne dépassent ni la fin de la promotion ni celle des gammes en vente (TFBuddy)
 *   langue       le message que CHAQUE Page publiera est dans la langue de la Page (Halle : néerlandais)
 *   photo        une image assez grande, bien cadrée (et nette, quand l'IA la regarde)
 *   ton          charte éditoriale (vouvoiement, mots à éviter, émojis, cris) ; orthographe par l'IA
 *   liens        pas de lien ni de mention externe : le webshop de la boutique seulement
 * L'IA (clé « Rédaction IA » du module) n'est qu'un plus : sans elle, les contrôles qu'elle seule peut faire sont dits
 * « non vérifiés », jamais « conformes ».
 *
 *   GET  /verifications                      les missions récentes (Trooper les lit) ; ?depuis=AAAA-MM-JJ
 *   GET  /verifications/reglages             les réglages (Contrôle des posts › Vérification automatique)
 *   PUT  /verifications/reglages
 *   GET  /verifications/semaine?du=          le rapport d'une semaine (lundi → dimanche)
 *   GET  /verifications/posts/{id}           la vérification d'un post (écran du post), son historique
 *   POST /verifications/posts/{id}           revérifier maintenant
 *   POST /verifications/posts/{id}/suite     {suite: appliquer | garder} : la correction appliquée, ou le post gardé tel quel
 *
 * Le cron (bin/cron.php verif, chaque minute) fait les missions en attente et la passe de la semaine à son heure.
 */

const SOC_VERIF_CONTROLES = [
    'logo' => 'Logo et couleurs de la marque',
    'typo' => 'Typographies de la charte',
    'prix' => 'Prix et promotions dans les règles du réseau',
    'dates' => 'Dates et gammes en vente',
    'langue' => 'Langue de la Page',
    'photo' => 'Photo nette et bien cadrée',
    'ton' => 'Ton et orthographe',
    'liens' => 'Pas de lien ni de mention externe',
];
const SOC_VERIF_GRAVITES = ['mineure' => 1, 'majeure' => 2, 'bloquante' => 3];
const SOC_VERIF_HORIZON = 14;          // la passe relit les posts programmés des 14 jours qui viennent
const SOC_VERIF_LOT = 4;               // missions faites par passage du cron (chacune peut appeler l'IA)
const SOC_VERIF_QUI = 'Trooper · community manager de la marque';

/** @var null|callable(string $a, string $sujet, string $html): bool — remplacé par la recette */
$GLOBALS['SOC_VERIF_MAIL'] = null;

function socVerifSchema(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    Db::exec('CREATE TABLE IF NOT EXISTS mar_sa_verification (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, post_id VARCHAR(64) NOT NULL,'
        . " declencheur VARCHAR(12) NOT NULL, source VARCHAR(10) NOT NULL, empreinte CHAR(32) NOT NULL, etat VARCHAR(10) NOT NULL DEFAULT 'attente',"
        . ' verdict VARCHAR(12) NULL, gravite VARCHAR(10) NULL, points INT NOT NULL DEFAULT 0, controles LONGTEXT NULL, correction LONGTEXT NULL,'
        . ' resume VARCHAR(600) NULL, ia VARCHAR(80) NULL, suite VARCHAR(12) NULL, suite_le DATETIME NULL, suite_par VARCHAR(120) NULL,'
        . ' passe VARCHAR(16) NULL, erreur VARCHAR(500) NULL, demande_le DATETIME NOT NULL, faite_le DATETIME NULL,'
        . ' KEY idx_post (post_id, id), KEY idx_etat (etat, id), KEY idx_faite (faite_le)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/* --- réglages ------------------------------------------------------------------------- */

function socVerifReglagesDefaut(): array
{
    return ['emission' => true, 'hebdo' => true, 'jour' => 1, 'heure' => '08:00',
        'portee' => ['trooper' => true, 'siege' => true, 'franchise' => false],
        'mode' => 'conseiller', 'controles' => array_fill_keys(array_keys(SOC_VERIF_CONTROLES), true),
        'rapport' => true, 'adresses' => []];
}

function socVerifReglages(): array
{
    $d = socVerifReglagesDefaut();
    $r = socSetting('verification_cm');
    if (!is_array($r)) { return $d; }
    $o = array_replace($d, array_intersect_key($r, $d));
    $o['portee'] = array_replace($d['portee'], array_intersect_key((array) ($r['portee'] ?? []), $d['portee']));
    // Les posts des franchisés ne sont pas relus ici (décision du 10/12/2026) : le réglage reste montré, éteint.
    $o['portee']['franchise'] = false;
    // Pour information (17/12/2026) : un « bloquer » enregistré avant se lit « conseiller ».
    $o['mode'] = 'conseiller';
    $o['controles'] = array_replace($d['controles'], array_intersect_key((array) ($r['controles'] ?? []), $d['controles']));
    return $o;
}

/** Enregistre les réglages reçus de l'écran, bornés ; rend ce qui est gardé. */
function socVerifReglagesPut(array $in): array
{
    $d = socVerifReglagesDefaut();
    $cur = socVerifReglages();
    $heure = trim((string) ($in['heure'] ?? $cur['heure']));
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure)) { throw new HttpError(422, 'heure de la passe : HH:MM'); }
    $jour = (int) ($in['jour'] ?? $cur['jour']);
    if ($jour < 0 || $jour > 6) { throw new HttpError(422, 'jour de la passe : 0 (dimanche) à 6 (samedi)'); }
    // Un seul mode depuis le 17/12/2026 : pour information (un ancien écran qui envoie « bloquer » garde « conseiller »).
    $mode = 'conseiller';
    $adresses = $in['adresses'] ?? $cur['adresses'];
    $adresses = is_array($adresses) ? $adresses : preg_split('/[\s,;]+/', (string) $adresses, -1, PREG_SPLIT_NO_EMPTY);
    $ok = [];
    foreach ((array) $adresses as $a) {
        $a = strtolower(trim((string) $a));
        if ($a === '') { continue; }
        if (!filter_var($a, FILTER_VALIDATE_EMAIL)) { throw new HttpError(422, "adresse illisible : $a"); }
        $ok[] = $a;
    }
    $bool = static fn (array $src, array $base): array => array_map(static fn ($v) => (bool) $v, array_replace($base, array_intersect_key($src, $base)));
    $o = ['emission' => (bool) ($in['emission'] ?? $cur['emission']), 'hebdo' => (bool) ($in['hebdo'] ?? $cur['hebdo']),
        'jour' => $jour, 'heure' => $heure, 'portee' => $bool((array) ($in['portee'] ?? []), $cur['portee']),
        'mode' => $mode, 'controles' => $bool((array) ($in['controles'] ?? []), $cur['controles']),
        'rapport' => (bool) ($in['rapport'] ?? $cur['rapport']), 'adresses' => array_slice(array_values(array_unique($ok)), 0, 20)];
    $o['portee']['franchise'] = false;
    if (!in_array(true, $o['controles'], true)) { throw new HttpError(422, 'au moins un contrôle'); }
    $o = array_intersect_key($o, $d);
    socSettingPut('verification_cm', $o, false);
    socLog(socUser(), 'Vérification des posts', 'Réglages du community manager : ' . ($o['emission'] ? 'à chaque post' : 'pas à chaque post') . ', '
        . ($o['hebdo'] ? 'passe le ' . socVerifJourNom($o['jour']) . ' à ' . $o['heure'] : 'sans passe hebdomadaire') . ', pour information');
    return socVerifReglages();
}

function socVerifJourNom(int $j): string { return ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'][$j] ?? 'lundi'; }

/** La prochaine passe : 'AAAA-MM-JJ HH:MM', ou null sans passe hebdomadaire. */
function socVerifProchainePasse(?int $maintenant = null): ?string
{
    $r = socVerifReglages();
    if (!$r['hebdo']) { return null; }
    $t = $maintenant ?? time();
    for ($i = 0; $i <= 7; $i++) {
        $j = strtotime(date('Y-m-d', $t) . " +$i days " . $r['heure']);
        if ((int) date('w', $j) === (int) $r['jour'] && $j > $t) { return date('Y-m-d H:i', $j); }
    }
    return null;
}

/* --- portée --------------------------------------------------------------------------- */

/** D'où vient un post : 'trooper', 'siege', 'franchise' ; null : ni relu ni relisable (repost, lu chez Meta, dark post). */
function socVerifSource(array $p): ?string
{
    $id = (string) ($p['id'] ?? '');
    if (str_starts_with($id, SOC_TROOP_PREFIXE)) { return 'trooper'; }
    $o = (string) ($p['origin'] ?? '');
    if ($o === 'franchise') { return 'franchise'; }
    // Les posts du community manager du siège, magasin par magasin (17/12/2026, src/assistantsiege.php) : de Trooper.
    if ($o === 'siege') { return 'trooper'; }
    if ($o !== '' || !empty($p['dark'])) { return null; }
    return 'siege';
}

function socVerifEnPortee(array $p): bool
{
    $s = socVerifSource($p);
    return $s !== null && !empty(socVerifReglages()['portee'][$s]);
}

/** Ce qui est relu : un post modifié dans ce qui compte (textes, lien, médias, Pages, date) se revérifie. */
function socVerifEmpreinte(array $p): string
{
    [$imgs, $video] = socMedias($p);
    return md5((string) json_encode([(string) ($p['text'] ?? ''), (string) ($p['textNl'] ?? ''), (string) ($p['link'] ?? ''), $imgs, $video,
        (array) ($p['shops'] ?? []), !empty($p['marque']), (string) ($p['date'] ?? ''), $p['promo'] ?? null, $p['offre'] ?? null], JSON_UNESCAPED_UNICODE));
}

/* --- missions ------------------------------------------------------------------------- */

/**
 * Un post vient d'être enregistré (POST /state, Troop) : à chaque post émis, une mission en attente si ce qui compte a
 * changé depuis la dernière. Ne bloque jamais l'enregistrement : une erreur ici est journalisée, rien de plus.
 */
function socVerifSignaler(?array $avant, array $p): void
{
    try {
        $r = socVerifReglages();
        if (!$r['emission'] || !socVerifEnPortee($p)) { return; }
        if (!in_array((string) ($p['status'] ?? ''), ['Brouillon', 'Programmé', 'À valider'], true)) { return; }
        socVerifSchema();
        $e = socVerifEmpreinte($p);
        $der = Db::row('SELECT id, empreinte, etat FROM mar_sa_verification WHERE post_id = ? ORDER BY id DESC LIMIT 1', [(string) $p['id']]);
        if ($der !== null && (string) $der['empreinte'] === $e && (string) $der['etat'] !== 'erreur') { return; }
        if ($der !== null && (string) $der['etat'] === 'attente') {
            Db::exec('UPDATE mar_sa_verification SET empreinte = ? WHERE id = ?', [$e, $der['id']]);
            return;
        }
        Db::exec('INSERT INTO mar_sa_verification (post_id, declencheur, source, empreinte, etat, demande_le) VALUES (?,?,?,?,?,?)',
            [(string) $p['id'], 'emission', (string) socVerifSource($p), $e, 'attente', date('Y-m-d H:i:s')]);
    } catch (Throwable $x) {
        error_log('social verification : ' . $x->getMessage());
    }
}

/** Les missions en attente, faites (le cron, chaque minute). */
function socVerifTraiter(int $max = SOC_VERIF_LOT): array
{
    socVerifSchema();
    $faites = 0;
    foreach (Db::rows("SELECT id, post_id FROM mar_sa_verification WHERE etat = 'attente' ORDER BY id LIMIT " . max(1, $max)) as $r) {
        if (Db::exec("UPDATE mar_sa_verification SET etat = 'encours' WHERE id = ? AND etat = 'attente'", [$r['id']]) === 0) { continue; }
        $p = socItem('posts', (string) $r['post_id']);
        if ($p === null) { Db::exec("UPDATE mar_sa_verification SET etat = 'erreur', erreur = 'post supprimé', faite_le = ? WHERE id = ?", [date('Y-m-d H:i:s'), $r['id']]); continue; }
        socVerifFaire($p, (int) $r['id']);
        $faites++;
    }
    // Une mission restée « en cours » plus de 15 minutes (processus mort) repart.
    Db::exec("UPDATE mar_sa_verification SET etat = 'attente' WHERE etat = 'encours' AND demande_le < ?", [date('Y-m-d H:i:s', time() - 900)]);
    return ['faites' => $faites];
}

/** Une mission tout de suite (revérifier, passe de la semaine) ; rend sa ligne. */
function socVerifMaintenant(array $p, string $declencheur, ?string $passe = null): array
{
    socVerifSchema();
    $src = socVerifSource($p);
    if ($src === null) { throw new HttpError(422, 'ce post n’est pas relu par le community manager (repost, publication lue chez Meta ou dark post)'); }
    Db::exec('INSERT INTO mar_sa_verification (post_id, declencheur, source, empreinte, etat, passe, demande_le) VALUES (?,?,?,?,?,?,?)',
        [(string) $p['id'], $declencheur, $src, socVerifEmpreinte($p), 'encours', $passe, date('Y-m-d H:i:s')]);
    $id = (int) Db::pdo()->lastInsertId();
    // Une mission « à chaque post » encore en attente pour ce post est faite par celle-ci.
    Db::exec("DELETE FROM mar_sa_verification WHERE post_id = ? AND etat = 'attente' AND id < ?", [(string) $p['id'], $id]);
    socVerifFaire($p, $id);
    return socVerifLigne((array) Db::row('SELECT * FROM mar_sa_verification WHERE id = ?', [$id]));
}

/** Fait la mission $id sur le post $p et l'écrit. */
function socVerifFaire(array $p, int $id): void
{
    try {
        $v = socVerifier($p);
        $ko = array_filter($v['controles'], static fn ($c) => $c['ok'] === false);
        $g = null;
        foreach ($ko as $c) { if ($g === null || SOC_VERIF_GRAVITES[$c['gravite']] > SOC_VERIF_GRAVITES[$g]) { $g = $c['gravite']; } }
        $declencheur = (string) (Db::row('SELECT declencheur FROM mar_sa_verification WHERE id = ?', [$id])['declencheur'] ?? 'emission');
        Db::exec("UPDATE mar_sa_verification SET etat = 'faite', verdict = ?, gravite = ?, points = ?, controles = ?, correction = ?, resume = ?, ia = ?,"
            . ' empreinte = ?, erreur = NULL, faite_le = ? WHERE id = ?',
            [$ko ? 'a_corriger' : 'conforme', $g, count($ko), json_encode($v['controles'], JSON_UNESCAPED_UNICODE),
                $v['correction'] !== null ? json_encode($v['correction'], JSON_UNESCAPED_UNICODE) : null,
                mb_substr(socVerifResume($v, $declencheur), 0, 600), $v['ia'], socVerifEmpreinte($p), date('Y-m-d H:i:s'), $id]);
    } catch (Throwable $x) {
        Db::exec("UPDATE mar_sa_verification SET etat = 'erreur', erreur = ?, faite_le = ? WHERE id = ?", [mb_substr($x->getMessage(), 0, 500), date('Y-m-d H:i:s'), $id]);
    }
}

/** La phrase du community manager, en tête de sa vérification. */
function socVerifResume(array $v, string $declencheur): string
{
    $quand = ['emission' => 'à son émission', 'hebdo' => 'lors de la passe de la semaine', 'manuel' => 'à votre demande'][$declencheur] ?? 'à votre demande';
    $ko = array_values(array_filter($v['controles'], static fn ($c) => $c['ok'] === false));
    $non = count(array_filter($v['controles'], static fn ($c) => $c['ok'] === null));
    $n = count($v['controles']);
    if (!$ko) {
        return "J’ai relu ce post $quand : il est conforme" . ($non ? ' (' . $non . ' contrôle' . ($non > 1 ? 's' : '') . ' non vérifié' . ($non > 1 ? 's' : '') . ' sans l’IA).' : " aux $n contrôles.");
    }
    $libs = array_map(static fn ($c) => mb_strtolower($c['libelle']), $ko);
    $txt = "J’ai relu ce post $quand. " . socVerifSignales(count($ko)) . ', à votre appréciation : ' . implode(' ; ', $libs) . '.';
    return $txt . ($v['correction'] !== null ? ' Je vous propose le texte corrigé ci-dessous.' : '');
}

/** « Un point signalé », « 3 points signalés » (pour information, 17/12/2026). */
function socVerifSignales(int $n): string
{
    return $n === 1 ? 'Un point signalé' : $n . ' points signalés';
}

/* --- les contrôles ---------------------------------------------------------------------- */

/** Un contrôle : ok = true (conforme), false (à corriger), null (non vérifié). */
function socVerifC(string $cle, ?bool $ok, string $detail, string $gravite = 'majeure'): array
{
    return ['cle' => $cle, 'libelle' => SOC_VERIF_CONTROLES[$cle], 'ok' => $ok, 'gravite' => $ok === false ? $gravite : null, 'detail' => $detail];
}

/**
 * La fiche d'une Page pour l'IA (17/12/2026, le cas de Corbais : « adresse et heures non vérifiables ») : son nom, ses
 * langues et, s'ils sont connus, l'adresse et les heures d'ouverture du magasin (boutiques du module, src/shops.php).
 */
function socVerifFiche(array $s): array
{
    $f = ['nom' => (string) ($s['name'] ?? ''), 'langues' => $s['langs'] ?? ['fr']];
    foreach (['adresse' => 'address', 'heures' => 'hours', 'heuresNl' => 'hoursNl'] as $cle => $champ) {
        if (($v = trim((string) ($s[$champ] ?? ''))) !== '') { $f[$cle] = mb_substr($v, 0, 300); }
    }
    return $f;
}

/** Les Pages qui publieront le post : [id => boutique (ou la marque)]. */
function socVerifPages(array $p): array
{
    $out = [];
    if (!empty($p['marque'])) { $out['marque'] = socBrand(); }
    $ids = $p['shops'] ?? [];
    if ($ids === 'all') { $ids = array_map(static fn ($s) => (string) $s['id'], socReseau()); }
    foreach ((array) $ids as $id) { $s = socShop((string) $id); if ($s !== null) { $out[(string) $id] = $s; } }
    return $out;
}

/**
 * Les huit contrôles d'un post : ['controles' => [...], 'correction' => {texte, texteNl, raisons} | null, 'ia' => modèle | null].
 * Rien n'est écrit.
 */
function socVerifier(array $p): array
{
    $actifs = array_keys(array_filter(socVerifReglages()['controles']));
    $pages = socVerifPages($p);
    $texte = (string) ($p['text'] ?? ''); $texteNl = (string) ($p['textNl'] ?? '');
    $tout = trim($texte . "\n" . $texteNl);
    $r = [];
    $gabarit = !empty($p['visual']) || !empty($p['montage']) || !empty($p['template'])
        || (bool) array_filter((array) ($p['media'] ?? []), static fn ($m) => preg_match('/^Visuel (du modèle|du réseau|composé)/u', (string) ($m['name'] ?? '')));
    [$imgs, $video] = socMedias($p);
    $image = $imgs ? socVerifImage((string) $imgs[0]) : null;

    if (in_array('logo', $actifs, true)) {
        $r['logo'] = $gabarit ? socVerifC('logo', true, 'Visuel composé au gabarit de la marque : logo et couleurs en place.')
            : (!$imgs && $video === null ? socVerifC('logo', true, 'Post sans visuel.') : socVerifC('logo', null, 'Photo ou visuel hors gabarit : à regarder.'));
    }
    if (in_array('typo', $actifs, true)) {
        $r['typo'] = $gabarit ? socVerifC('typo', true, 'Typographies du gabarit de la marque.')
            : (!$imgs && $video === null ? socVerifC('typo', true, 'Post sans visuel.') : socVerifC('typo', null, 'Visuel hors gabarit : typographies à regarder.'));
    }
    if (in_array('prix', $actifs, true)) { $r['prix'] = socVerifPrix($p, $tout, $pages); }
    if (in_array('dates', $actifs, true)) { $r['dates'] = socVerifDates($p, $texte, $texteNl, $pages); }
    if (in_array('langue', $actifs, true)) { $r['langue'] = socVerifLangue($p, $pages); }
    if (in_array('photo', $actifs, true)) {
        if (!$imgs && $video === null) { $r['photo'] = socVerifC('photo', true, 'Post sans photo.'); }
        elseif ($image === null) { $r['photo'] = socVerifC('photo', $video !== null ? true : null, $video !== null ? 'Vidéo : regardée au calendrier.' : 'Image illisible depuis le serveur.'); }
        elseif ($image['w'] < 600 || $image['h'] < 600) { $r['photo'] = socVerifC('photo', false, 'Image trop petite (' . $image['w'] . ' × ' . $image['h'] . ' px) : 1080 px de côté au moins.', 'mineure'); }
        elseif ($image['h'] / $image['w'] > 2 || $image['w'] / $image['h'] > 2) { $r['photo'] = socVerifC('photo', false, 'Image trop étirée (' . $image['w'] . ' × ' . $image['h'] . ' px) : elle sera recadrée par Facebook.', 'mineure'); }
        else { $r['photo'] = socVerifC('photo', $gabarit ? true : null, $image['w'] . ' × ' . $image['h'] . ' px' . ($gabarit ? ', visuel du gabarit.' : ' : netteté et cadrage à regarder.')); }
    }
    if (in_array('ton', $actifs, true)) { $r['ton'] = socVerifTon($texte, $texteNl); }
    if (in_array('liens', $actifs, true)) { $r['liens'] = socVerifLiens($p, $tout); }

    $correction = null; $ia = null;
    if (SocIa::configured() && ($tout !== '' || $image !== null)) {
        try {
            [$r, $correction, $ia] = socVerifIa($p, $r, $image, $gabarit);
        } catch (Throwable $x) {
            error_log('social verification IA : ' . $x->getMessage());
        }
    }
    // Sans l'IA : le seul écart que le serveur sait corriger lui-même, les liens et mentions externes retirés.
    if ($correction === null && isset($r['liens']) && $r['liens']['ok'] === false) {
        $propre = static fn (string $t): string => trim((string) preg_replace(['#(https?://|www\.)\S+#iu', '/(^|\s)@[\w.]+/u', '/[ \t]{2,}/'], ['', '$1', ' '], $t));
        $c = ['texte' => $propre($texte), 'texteNl' => $propre($texteNl), 'raisons' => ['Liens et mentions externes retirés.']];
        if ($c['texte'] !== $texte || $c['texteNl'] !== $texteNl) { $correction = $c; }
    }
    if ($correction !== null) { $correction += ['avant' => ['texte' => $texte, 'texteNl' => $texteNl]]; }
    return ['controles' => array_values(array_intersect_key($r, array_flip($actifs))), 'correction' => $correction, 'ia' => $ia];
}

/** Les octets de la première image d'un post, réduits à 1024 px pour l'IA : {data (base64 JPEG), w, h} d'origine, ou null. */
function socVerifImage(string $src): ?array
{
    try {
        if (str_starts_with($src, 'uploads/')) {
            $f = socUploadsDir() . '/' . substr($src, 8);
            if (str_contains($src, '..') || !is_file($f)) { return null; }
            $b = (string) file_get_contents($f);
        } else {
            $v = socVisImage($src);
            $b = (string) base64_decode(substr((string) $v['data'], (int) strpos((string) $v['data'], ',') + 1));
        }
        $dim = @getimagesizefromstring($b);
        if (!$dim) { return null; }
        $out = ['w' => (int) $dim[0], 'h' => (int) $dim[1], 'data' => null];
        if (function_exists('imagecreatefromstring') && ($gd = @imagecreatefromstring($b)) !== false) {
            $k = min(1, 1024 / max($out['w'], $out['h']));
            $w = max(1, (int) round($out['w'] * $k)); $h = max(1, (int) round($out['h'] * $k));
            $petit = imagecreatetruecolor($w, $h);
            imagefill($petit, 0, 0, imagecolorallocate($petit, 255, 255, 255));
            imagecopyresampled($petit, $gd, 0, 0, 0, 0, $w, $h, $out['w'], $out['h']);
            ob_start(); imagejpeg($petit, null, 82); $out['data'] = base64_encode((string) ob_get_clean());
            imagedestroy($petit); imagedestroy($gd);
        }
        return $out;
    } catch (Throwable $x) {
        return null;
    }
}

/** Un nombre « 3,50 » / « 3.5 » → float. */
function socVerifNombre(string $s): ?float
{
    $s = str_replace([' ', ','], ['', '.'], trim($s));
    return is_numeric($s) ? (float) $s : null;
}

/** Prix et promotions : remise, offre, prix cités, offres encore exactes (TFBuddy). */
function socVerifPrix(array $p, string $tout, array $pages): array
{
    $regles = sfRegles();
    $max = (int) $regles['remiseMax'];
    $points = [];
    $promo = is_array($p['promo'] ?? null) ? $p['promo'] : null;
    $offre = is_array($p['offre'] ?? null) ? $p['offre'] : null;
    // Une remise annoncée dans le texte.
    preg_match_all('/(?:-\s?|moins\s|korting\s(?:van\s)?)(\d{1,2})\s?%|(\d{1,2})\s?%\s?(?:de\s(?:réduction|remise)|korting|off)/iu', $tout, $m, PREG_SET_ORDER);
    foreach ($m as $x) {
        $pct = (int) (($x[1] ?? '') !== '' ? $x[1] : $x[2]);
        $cite = '« ' . trim($x[0]) . ' »';
        if ($pct > $max) { $points[] = ['bloquante', "$cite : remise au-delà du maximum du réseau ($max %)."]; continue; }
        $couvert = ($promo !== null && ($promo['kind'] ?? '') === 'remise' && (int) ($promo['value'] ?? 0) === $pct) || $offre !== null;
        if (!$couvert) { $points[] = ['majeure', "$cite : aucune offre du réseau n’est rattachée à ce post (Campagnes › Offres). À retirer, ou à créer d’abord comme offre."]; }
    }
    if ($promo !== null && ($promo['kind'] ?? '') === 'remise' && (int) ($promo['value'] ?? 0) > $max) { $points[] = ['bloquante', 'Remise de ' . (int) $promo['value'] . " % : au-delà du maximum du réseau ($max %)."]; }
    if ($promo !== null && !empty($promo['from']) && !empty($promo['to'])) {
        $jours = (int) round((strtotime((string) $promo['to']) - strtotime((string) $promo['from'])) / 86400) + 1;
        if ($jours > (int) $regles['promoDureeMax']) { $points[] = ['mineure', "Promotion de $jours jours : " . (int) $regles['promoDureeMax'] . ' jours au plus dans le réseau.']; }
    }
    // Les prix écrits en clair dans le texte : ceux du catalogue (ou de la promotion) de chaque boutique.
    preg_match_all('/(\d{1,3}(?:[.,]\d{1,2})?)\s?(?:€|eur\b|euro)/iu', $tout, $m2);
    $cites = array_values(array_unique(array_filter(array_map('socVerifNombre', $m2[1]), static fn ($v) => $v !== null)));
    if ($cites) {
        $connus = [];
        foreach ((array) ($p['prixParBoutique'] ?? []) as $v) { if (is_numeric($v)) { $connus[] = (float) $v; } }
        if (is_numeric($p['catalogue']['prix'] ?? null)) { $connus[] = (float) $p['catalogue']['prix']; }
        if ($promo !== null && ($promo['kind'] ?? '') === 'prix' && ($v = socVerifNombre((string) ($promo['value'] ?? ''))) !== null) { $connus[] = $v; }
        if (is_numeric($offre['prix'] ?? null)) { $connus[] = (float) $offre['prix']; }
        $pid = (string) ($p['product'] ?? '');
        if ($pid !== '') {
            foreach (array_keys($pages) as $sid) {
                if ($sid === 'marque') { continue; }
                try { foreach (sfCatalogue((string) $sid) as $x) { if ((string) $x['id'] === $pid && ($v = socVerifNombre((string) $x['price'])) !== null) { $connus[] = $v; } } } catch (Throwable $e) { /* TFBuddy muet */ }
            }
        }
        if ($connus) {
            foreach ($cites as $c) {
                $bon = (bool) array_filter($connus, static fn ($k) => abs($k - $c) < 0.005);
                if (!$bon) { $points[] = ['majeure', 'Prix de ' . socEur($c) . ' cité dans le texte : ce n’est pas celui du catalogue (' . implode(', ', array_map('socEur', array_values(array_unique($connus)))) . ').']; }
            }
        }
    }
    // Les offres et prix du post encore exacts dans TFBuddy (la même règle que la publication).
    try {
        $inj = false;
        foreach (socVerifierOffres($p, null, $inj) as $e) { $points[] = ['majeure', ucfirst($e) . '.']; }
    } catch (Throwable $e) { /* TFBuddy muet : rien de plus à dire */ }
    if (!$points) {
        return socVerifC('prix', true, $promo !== null || $offre !== null ? 'Promotion dans les règles du réseau.' : ($cites ? 'Prix du catalogue.' : 'Ni prix ni promotion annoncés.'));
    }
    return socVerifPire('prix', $points);
}

/** Le contrôle à corriger, à la gravité du pire de ses points, ses points mis bout à bout. */
function socVerifPire(string $cle, array $points): array
{
    usort($points, static fn ($a, $b) => SOC_VERIF_GRAVITES[$b[0]] <=> SOC_VERIF_GRAVITES[$a[0]]);
    return socVerifC($cle, false, implode(' ', array_values(array_unique(array_column($points, 1)))), $points[0][0]);
}

const SOC_VERIF_MOIS = ['janvier' => 1, 'février' => 2, 'fevrier' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6, 'juillet' => 7, 'août' => 8, 'aout' => 8,
    'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'décembre' => 12, 'decembre' => 12,
    'januari' => 1, 'februari' => 2, 'maart' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6, 'juli' => 7, 'augustus' => 8, 'oktober' => 10, 'december' => 12];

/** Les dates écrites dans un texte : [[citation, AAAA-MM-JJ]], l'année déduite de la date de publication. */
function socVerifDatesCitees(string $t, string $pub): array
{
    $out = [];
    $annee = static function (int $mo, int $j, ?int $a) use ($pub): ?string {
        $y = $a !== null ? ($a < 100 ? 2000 + $a : $a) : (int) substr($pub, 0, 4);
        if (!checkdate($mo, $j, $y)) { return null; }
        $d = sprintf('%04d-%02d-%02d', $y, $mo, $j);
        // Sans année : la prochaine occurrence (« 15 janvier » écrit en décembre parle de l'an qui vient).
        if ($a === null && $d < date('Y-m-d', strtotime($pub . ' -60 days'))) { $d = sprintf('%04d-%02d-%02d', $y + 1, $mo, $j); }
        return $d;
    };
    $mois = implode('|', array_keys(SOC_VERIF_MOIS));
    if (preg_match_all('/(?:(?:jusqu[’\']?(?:au|à)|tot(?:\s+en\s+met)?|au|t\/m)\s+)?(\d{1,2})(?:er)?\s+(' . $mois . ')(?:\s+(\d{4}))?/iu', $t, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) { $d = $annee(SOC_VERIF_MOIS[mb_strtolower($x[2])], (int) $x[1], isset($x[3]) && $x[3] !== '' ? (int) $x[3] : null); if ($d !== null) { $out[] = [trim($x[0]), $d]; } }
    }
    if (preg_match_all('#(?<![\d/])(\d{1,2})/(\d{1,2})(?:/(\d{2,4}))?(?![\d/])#', $t, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) { $d = $annee((int) $x[2], (int) $x[1], isset($x[3]) && $x[3] !== '' ? (int) $x[3] : null); if ($d !== null) { $out[] = [trim($x[0]), $d]; } }
    }
    return $out;
}

/** Les gammes en vente autour de la date de publication, dans les boutiques du post (TFBuddy) ; [] si TFBuddy se tait. */
function socVerifGammes(array $pages, string $date): array
{
    static $cache = [];
    $out = [];
    $ids = array_values(array_filter(array_keys($pages), static fn ($x) => $x !== 'marque'));
    if (!$ids) { $ids = array_slice(array_map(static fn ($s) => (string) $s['id'], socReseau()), 0, 1); }
    foreach (array_slice($ids, 0, 3) as $sid) {
        $k = $sid . '|' . $date;
        if (!isset($cache[$k])) {
            try { $cache[$k] = socTrGammes((string) $sid, sfCatalogue((string) $sid), $date)[0]; } catch (Throwable $e) { $cache[$k] = []; }
        }
        foreach ($cache[$k] as $g) { $out[(string) $g['id']] = $g; }
    }
    return array_values($out);
}

/** Dates et gammes : rien d'annoncé après la fin de la promotion ou de la gamme dont parle le post. */
function socVerifDates(array $p, string $texte, string $texteNl, array $pages): array
{
    $pub = socJour($p['date'] ?? null) ?? date('Y-m-d');
    $tout = $texte . "\n" . $texteNl;
    $cites = socVerifDatesCitees($tout, $pub);
    $points = [];
    $fin = socJour($p['promo']['to'] ?? null);
    foreach ($cites as [$c, $d]) {
        if ($fin !== null && $d > $fin) { $points[] = ['majeure', "« $c » : la promotion finit le " . sfDate($fin) . '.']; }
    }
    // Les gammes dont parle le post : son produit, un produit de la gamme ou le nom de la gamme dans le texte.
    $bas = mb_strtolower($tout);
    $liees = [];
    foreach (socVerifGammes($pages, $pub) as $g) {
        $nom = mb_strtolower(socTrNomGamme((string) $g['titre']));
        $mots = array_filter(preg_split('/[^\p{L}]+/u', (string) preg_replace('/\bgamme\b/u', '', $nom)) ?: [], static fn ($w) => mb_strlen($w) >= 5);
        $parle = (bool) array_filter($mots, static fn ($w) => str_contains($bas, $w));
        foreach ((array) ($g['produits'] ?? []) as $x) {
            if ((string) ($p['product'] ?? '') !== '' && (string) $x['id'] === (string) $p['product']) { $parle = true; }
            foreach ([(string) ($x['nom'] ?? ''), (string) ($x['nomNl'] ?? '')] as $n) { if (mb_strlen($n) >= 5 && str_contains($bas, mb_strtolower($n))) { $parle = true; } }
        }
        if ($parle) { $liees[] = $g; }
    }
    if ($liees) {
        $auMax = max(array_column($liees, 'au'));
        $noms = implode(' » et « ', array_map(static fn ($g) => socTrNomGamme((string) $g['titre']), $liees));
        if ($pub > $auMax) { $points[] = ['majeure', 'Publié le ' . sfDate($pub) . " : la gamme « $noms » finit le " . sfDate($auMax) . '.']; }
        foreach ($cites as [$c, $d]) {
            if ($d > $auMax) { $points[] = ['majeure', "« $c » : " . (count($liees) > 1 ? 'les gammes' : 'la gamme') . " « $noms » " . (count($liees) > 1 ? 'finissent' : 'finit') . ' le ' . sfDate($auMax) . '.']; }
        }
    }
    if ($points) { return socVerifPire('dates', $points); }
    if ($liees) { return socVerifC('dates', true, 'Dans la période de la gamme « ' . implode(' », « ', array_map(static fn ($g) => socTrNomGamme((string) $g['titre']), $liees)) . ' » (jusqu’au ' . sfDate(max(array_column($liees, 'au'))) . ').'); }
    return socVerifC('dates', true, $cites ? 'Dates citées cohérentes avec la publication.' : 'Aucune date annoncée.');
}

/** La langue d'un texte : 'fr', 'nl' ou null (trop court, ou mêlé). */
function socVerifLangueDe(string $t): ?string
{
    $mots = preg_split('/[^\p{L}’\']+/u', mb_strtolower($t), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $fr = ['le', 'la', 'les', 'des', 'et', 'est', 'une', 'un', 'pour', 'avec', 'vous', 'votre', 'vos', 'nous', 'notre', 'nos', 'du', 'dans', 'sur', 'au', 'aux', 'chez', 'qui', 'pas', 'tous', 'nouveau', 'nouvelle'];
    $nl = ['het', 'een', 'en', 'van', 'voor', 'met', 'u', 'uw', 'onze', 'ons', 'wij', 'op', 'tot', 'bij', 'is', 'niet', 'zijn', 'te', 'om', 'kunt', 'alle', 'nieuw', 'nieuwe', 'ook', 'deze', 'dit'];
    $f = count(array_filter($mots, static fn ($w) => in_array($w, $fr, true)));
    $n = count(array_filter($mots, static fn ($w) => in_array($w, $nl, true)));
    if ($f + $n < 3) { return null; }
    if ($f >= 2 * max(1, $n)) { return 'fr'; }
    if ($n >= 2 * max(1, $f)) { return 'nl'; }
    return null;
}

/** Langue de la Page : le message que chaque Page publiera est dans sa langue. */
function socVerifLangue(array $p, array $pages): array
{
    $noms = ['fr' => 'français', 'nl' => 'néerlandais'];
    $points = []; $dits = [];
    $texte = trim((string) ($p['text'] ?? '')); $texteNl = trim((string) ($p['textNl'] ?? ''));
    foreach ($pages as $sid => $s) {
        $langs = array_values((array) (($s['langs'] ?? null) ?: ['fr']));
        $nom = $sid === 'marque' ? 'la Page de la marque' : 'la Page de ' . $s['name'];
        if (count($langs) > 1) {
            if ($texte === '' || $texteNl === '') { $points[] = ['mineure', ucfirst($nom) . ' publie en français et en néerlandais : le texte ' . ($texte === '' ? 'français' : 'néerlandais') . ' manque.']; }
            $dits[] = ucfirst($nom) . ' : français et néerlandais.';
            continue;
        }
        $L = $langs[0] === 'nl' ? 'nl' : 'fr';
        $msg = socMessage($p, $s, 'fb');
        $lu = socVerifLangueDe((string) preg_replace('#https?://\S+#', '', $msg));
        if ($msg !== '' && $lu !== null && $lu !== $L) {
            $points[] = ['majeure', ucfirst($nom) . ' : ' . $noms[$L] . '. Le message qui y partirait est en ' . $noms[$lu] . ($L === 'nl' && $texteNl === '' ? ' (le texte néerlandais manque)' : '') . '.'];
        } else {
            $dits[] = ucfirst($nom) . ' : ' . $noms[$L] . ($lu === $L ? '. Le texte est en ' . $noms[$L] . '.' : '.');
        }
    }
    if ($points) { return socVerifPire('langue', $points); }
    return socVerifC('langue', true, $dits ? implode(' ', array_slice($dits, 0, 3)) : 'Aucune Page.');
}

/** Ton et orthographe, par la charte éditoriale (l'orthographe, l'IA la relit quand elle est là). */
function socVerifTon(string $texte, string $texteNl): array
{
    $ch = socCharte();
    $points = [];
    if ($ch['vouvoiement']) {
        if (preg_match('/\b(tu|toi|ton|ta|tes)\b/iu', $texte, $m)) { $points[] = ['mineure', '« ' . $m[0] . ' » : la marque vouvoie (« vous »).']; }
        if (preg_match('/\b(jij|jou|jouw)\b/iu', $texteNl, $m)) { $points[] = ['mineure', '« ' . $m[0] . ' » : de marque spreekt met « u ».']; }
    }
    foreach ((array) $ch['motsInterdits'] as $w) {
        if ($w !== '' && preg_match('/\b' . preg_quote((string) $w, '/') . '\b/iu', $texte . ' ' . $texteNl)) { $points[] = ['mineure', '« ' . $w . ' » : mot à éviter (charte éditoriale).']; }
    }
    foreach (['français' => $texte, 'néerlandais' => $texteNl] as $l => $t) {
        $e = preg_match_all('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $t);
        if ($e > (int) $ch['emojisMax']) { $points[] = ['mineure', "Texte $l : $e émojis, " . (int) $ch['emojisMax'] . ' au plus.']; }
        if (preg_match('/!{3,}|\b\p{Lu}{6,}\b/u', $t, $m)) { $points[] = ['mineure', "Texte $l : « " . $m[0] . ' » crie (capitales, « !!! »).']; }
    }
    if ($points) { return socVerifPire('ton', $points); }
    return socVerifC('ton', SocIa::configured() ? true : null, ($ch['vouvoiement'] ? 'Vouvoiement' : 'Tutoiement') . ', ton de la marque.' . (SocIa::configured() ? '' : ' Orthographe non relue sans l’IA.'));
}

/** Pas de lien ni de mention externe : le webshop de la boutique, ses variables et les adresses de la marque seulement. */
function socVerifLiens(array $p, string $tout): array
{
    $webshop = strtolower((string) parse_url((string) (socSetting('webshop_url') ?: 'https://webshop.atelierby.be/'), PHP_URL_HOST));
    $permis = static function (string $u) use ($webshop): bool {
        if (str_starts_with($u, '{')) { return true; }
        $h = strtolower((string) parse_url(preg_match('#^https?://#i', $u) ? $u : 'https://' . $u, PHP_URL_HOST));
        return $h !== '' && ($h === $webshop || str_ends_with($h, '.atelierby.be') || $h === 'atelierby.be');
    };
    $points = [];
    preg_match_all('#(https?://|www\.)[^\s]+#iu', $tout, $m);
    foreach ($m[0] as $u) { if (!$permis(rtrim($u, '.,!?)'))) { $points[] = 'lien « ' . rtrim($u, '.,!?)') . ' »'; } }
    $lien = trim((string) ($p['link'] ?? ''));
    if ($lien !== '' && !$permis($lien)) { $points[] = 'lien du post « ' . $lien . ' »'; }
    preg_match_all('/(?:^|\s)(@[\w.]{2,})/u', $tout, $m);
    foreach ($m[1] as $a) { $points[] = 'mention « ' . $a . ' »'; }
    if ($points) { return socVerifC('liens', false, ucfirst(implode(', ', array_values(array_unique($points)))) . ' : seul le lien du webshop de la boutique est permis.', 'majeure'); }
    return socVerifC('liens', true, $lien !== '' || $m[0] ? 'Seul le lien du webshop de la boutique.' : 'Aucun lien.');
}

/**
 * L'IA relit ce que le serveur ne sait pas juger (image hors gabarit, netteté, orthographe) et propose le texte corrigé,
 * écarts relevés compris. Rend [contrôles, correction | null, modèle].
 */
function socVerifIa(array $p, array $r, ?array $image, bool $gabarit): array
{
    $ch = socCharte();
    $faits = [];
    foreach ($r as $k => $c) { $faits[] = ['controle' => $k, 'libelle' => $c['libelle'], 'ok' => $c['ok'], 'gravite' => $c['gravite'], 'detail' => $c['detail']]; }
    $system = implode("\n", [
        'Tu es le community manager de la marque L’Atelier By (réseau belge de boulangeries-pâtisseries artisanales en franchise), poste MET-26.',
        'Tu relis un post Facebook avant sa publication. Tu CONSEILLES : tu ne publies rien.',
        'Charte : ' . $ch['ton'] . ' ' . ($ch['vouvoiement'] ? 'Vouvoiement (« vous », en néerlandais « u »).' : 'Tutoiement.') . ' Au plus ' . $ch['emojisMax'] . ' émoji(s).',
        'Les contrôles du serveur sont des FAITS (prix du catalogue, gammes, langues des Pages) : ne les contredis pas.',
        'La fiche de chaque Page (adresse, heures d’ouverture) est la source officielle du magasin : une adresse ou des heures du post qui y correspondent sont exactes ; signale seulement celles qui en diffèrent. Sans fiche, ne demande pas de les retirer.',
        'Tu juges : ' . ($image !== null && !$gabarit ? 'le logo et les couleurs de la marque (bordeaux #8D1D2C, crème, gris chauds), les typographies (Gotham), ' : '')
            . ($image !== null ? 'la photo (nette, bien cadrée, produit mis en valeur), ' : '') . 'le ton et l’orthographe (français, néerlandais de Belgique).',
        'Puis, s’il y a quelque chose à corriger dans les TEXTES (y compris les écarts relevés par le serveur : retirer une remise non couverte, ramener une date à la fin de la gamme, retirer un lien externe), rends le texte corrigé :',
        '- corrige seulement ce qui est faux, garde le reste mot pour mot ; les variables entre accolades ({ville}, {prix}, {lien}, {webshop}…) restent telles quelles ;',
        '- n’ajoute aucun fait, prix, date ni promesse ; un texte vide reste vide ; rien à corriger : corrige = false.',
        'Détails en français, une phrase courte chacun.',
    ]);
    $user = 'Post (JSON) : ' . json_encode(['titre' => (string) ($p['title'] ?? ''), 'texte' => (string) ($p['text'] ?? ''), 'texteNl' => (string) ($p['textNl'] ?? ''),
        'publication' => trim(((string) ($p['date'] ?? '')) . ' ' . ((string) ($p['time'] ?? ''))), 'pages' => array_map('socVerifFiche', array_values(socVerifPages($p)))],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\nContrôles du serveur (JSON) : " . json_encode($faits, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $verdict = ['type' => 'object', 'additionalProperties' => false, 'required' => ['ok', 'gravite', 'detail'], 'properties' => [
        'ok' => ['type' => 'boolean'], 'gravite' => ['type' => 'string', 'enum' => ['aucune', 'mineure', 'majeure', 'bloquante']], 'detail' => ['type' => 'string']]];
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['logo', 'typo', 'photo', 'ton', 'corrige', 'texte', 'texteNl', 'raisons'], 'properties' => [
        'logo' => $verdict, 'typo' => $verdict, 'photo' => $verdict, 'ton' => $verdict,
        'corrige' => ['type' => 'boolean'], 'texte' => ['type' => 'string'], 'texteNl' => ['type' => 'string'], 'raisons' => ['type' => 'array', 'items' => ['type' => 'string']]]];
    $j = SocIa::json($system, $user, $schema, 6000, 'low', $image !== null && $image['data'] !== null ? [['media_type' => 'image/jpeg', 'data' => (string) $image['data']]] : []);
    $pris = static fn (array $x): array => ['ok' => (bool) $x['ok'], 'gravite' => in_array($x['gravite'] ?? '', ['mineure', 'majeure', 'bloquante'], true) ? $x['gravite'] : 'mineure',
        'detail' => mb_substr(trim((string) ($x['detail'] ?? '')), 0, 300)];
    // L'IA ne juge que ce que le serveur n'a pas su juger : jamais un fait du serveur renversé.
    foreach (['logo', 'typo', 'photo', 'ton'] as $k) {
        if (!isset($r[$k]) || !is_array($j[$k] ?? null)) { continue; }
        $v = $pris($j[$k]);
        if ($r[$k]['ok'] === null || ($k === 'ton' && $r[$k]['ok'] === true) || ($k === 'photo' && $r[$k]['ok'] === true && !$gabarit)) {
            $r[$k] = socVerifC($k, $v['ok'], $v['detail'] !== '' ? $v['detail'] : $r[$k]['detail'], $v['gravite']);
        }
    }
    $correction = null;
    $vars = static function (string $t): array { preg_match_all('/\{[a-z_]+(?::[\w:]+)?\}/u', $t, $m); $v = $m[0]; sort($v); return $v; };
    $texte = (string) ($p['text'] ?? ''); $texteNl = (string) ($p['textNl'] ?? '');
    if (!empty($j['corrige'])) {
        $t = mb_substr((string) $j['texte'], 0, 5000); $tn = mb_substr((string) $j['texteNl'], 0, 5000);
        if (trim($texte) === '') { $t = $texte; }
        if (trim($texteNl) === '') { $tn = $texteNl; }
        if ($vars($t) === $vars($texte) && $vars($tn) === $vars($texteNl) && ($t !== $texte || $tn !== $texteNl) && (trim($t) !== '' || trim($tn) !== '')) {
            $correction = ['texte' => $t, 'texteNl' => $tn, 'raisons' => array_slice(array_map(static fn ($x) => mb_substr((string) $x, 0, 200), (array) $j['raisons']), 0, 8)];
        }
    }
    return [$r, $correction, (string) (SocIa::$derniere['modele'] ?? '')];
}

/* --- suites --------------------------------------------------------------------------- */

/** « Appliquer la correction » (le texte remplacé, le post repart en vérification) ou « Garder tel quel ». */
function socVerifSuite(string $postId, string $suite): array
{
    socVerifSchema();
    $p = socItem('posts', $postId) ?? throw new HttpError(404, 'post introuvable');
    $v = Db::row("SELECT * FROM mar_sa_verification WHERE post_id = ? AND etat = 'faite' ORDER BY id DESC LIMIT 1", [$postId]);
    if ($v === null) { throw new HttpError(409, 'ce post n’a pas encore de vérification'); }
    if (in_array((string) ($p['status'] ?? ''), ['Publié', 'Échec'], true)) { throw new HttpError(409, 'post déjà publié : il ne se corrige plus ici'); }
    $qui = socUser();
    if ($suite === 'garder') {
        Db::exec("UPDATE mar_sa_verification SET suite = 'gardee', suite_le = ?, suite_par = ? WHERE id = ?", [date('Y-m-d H:i:s'), $qui, $v['id']]);
        socLog($qui, 'Vérification des posts', '« ' . (string) ($p['title'] ?? $postId) . ' » gardé tel quel malgré la vérification du community manager');
        return socVerifPostVue($postId);
    }
    if ($suite !== 'appliquer') { throw new HttpError(422, 'suite : appliquer ou garder'); }
    $c = json_decode((string) ($v['correction'] ?? ''), true);
    if (!is_array($c)) { throw new HttpError(409, 'aucune correction proposée pour ce post'); }
    if ((string) ($p['text'] ?? '') !== (string) ($c['avant']['texte'] ?? '') || (string) ($p['textNl'] ?? '') !== (string) ($c['avant']['texteNl'] ?? '')) {
        throw new HttpError(409, 'le texte a changé depuis la vérification : revérifiez d’abord');
    }
    $p['text'] = (string) $c['texte'];
    $p['textNl'] = (string) $c['texteNl'];
    Db::exec("UPDATE mar_sa_verification SET suite = 'appliquee', suite_le = ?, suite_par = ? WHERE id = ?", [date('Y-m-d H:i:s'), $qui, $v['id']]);
    $res = socStateSave(['changes' => ['posts' => ['upsert' => [$p]]],
        'activity' => [['who' => $qui, 'what' => 'Vérification des posts', 'detail' => 'Correction du community manager appliquée à « ' . (string) ($p['title'] ?? $postId) . ' »']]]);
    if ($res['errors']) { throw new HttpError(422, (string) $res['errors'][0]['error']); }
    // Le post corrigé repart en vérification, tout de suite.
    socVerifMaintenant(socItem('posts', $postId) ?? $p, 'manuel');
    return socVerifPostVue($postId);
}

/* --- lectures ------------------------------------------------------------------------- */

function socVerifLigne(array $v): array
{
    $c = json_decode((string) ($v['controles'] ?? ''), true);
    $k = json_decode((string) ($v['correction'] ?? ''), true);
    return ['id' => (int) ($v['id'] ?? 0), 'postId' => (string) ($v['post_id'] ?? ''), 'declencheur' => (string) ($v['declencheur'] ?? ''), 'source' => (string) ($v['source'] ?? ''),
        'etat' => (string) ($v['etat'] ?? ''), 'verdict' => $v['verdict'] ?? null, 'gravite' => $v['gravite'] ?? null, 'points' => (int) ($v['points'] ?? 0),
        'controles' => is_array($c) ? $c : [], 'correction' => is_array($k) ? $k : null, 'resume' => (string) ($v['resume'] ?? ''), 'ia' => ($v['ia'] ?? '') ?: null,
        'suite' => $v['suite'] ?? null, 'suiteLe' => $v['suite_le'] ?? null, 'suitePar' => $v['suite_par'] ?? null, 'passe' => $v['passe'] ?? null,
        'erreur' => $v['erreur'] ?? null, 'demandeLe' => $v['demande_le'] ?? null, 'faiteLe' => $v['faite_le'] ?? null];
}

/** Ce que l'écran du post montre : la dernière vérification, les missions du post, la prochaine passe. */
function socVerifPostVue(string $postId): array
{
    socVerifSchema();
    $p = socItem('posts', $postId);
    $src = $p !== null ? socVerifSource($p) : null;
    $rows = Db::rows('SELECT * FROM mar_sa_verification WHERE post_id = ? ORDER BY id DESC LIMIT 10', [$postId]);
    $missions = array_map('socVerifLigne', $rows);
    $faite = null; $empreinte = '';
    foreach ($rows as $i => $row) { if ((string) $row['etat'] === 'faite') { $faite = $missions[$i]; $empreinte = (string) $row['empreinte']; break; } }
    $r = socVerifReglages();
    return ['post' => ['id' => $postId, 'source' => $src, 'enPortee' => $p !== null && socVerifEnPortee($p), 'existe' => $p !== null,
        'aJour' => $p !== null && $faite !== null && socVerifEmpreinte($p) === $empreinte],
        'verification' => $faite, 'enCours' => (bool) array_filter($missions, static fn ($m) => in_array($m['etat'], ['attente', 'encours'], true)),
        'missions' => $missions, 'prochainePasse' => socVerifProchainePasse(), 'mode' => $r['mode'], 'ia' => SocIa::configured()];
}

/** Les missions récentes (pour Trooper et l'écran) : 100 au plus, depuis une date. */
function socVerifMissions(string $depuis): array
{
    socVerifSchema();
    $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $depuis) ? $depuis : date('Y-m-d', strtotime('-14 days'));
    $titres = [];
    $out = [];
    foreach (Db::rows('SELECT * FROM mar_sa_verification WHERE demande_le >= ? ORDER BY id DESC LIMIT 100', [$d . ' 00:00:00']) as $v) {
        $l = socVerifLigne($v);
        $pid = $l['postId'];
        $titres[$pid] ??= (string) (socItem('posts', $pid)['title'] ?? '');
        unset($l['correction']);
        $out[] = $l + ['titre' => $titres[$pid], 'mission' => 'Mission Trooper · vérification du post ' . $pid];
    }
    return ['missions' => $out, 'depuis' => $d, 'qui' => SOC_VERIF_QUI];
}

/** Le rapport d'une semaine (lundi → dimanche) : la dernière vérification de chaque post relu cette semaine-là. */
function socVerifSemaine(string $du): array
{
    socVerifSchema();
    $t = preg_match('/^\d{4}-\d{2}-\d{2}$/', $du) ? strtotime($du) : time();
    $lundi = date('Y-m-d', strtotime('monday this week', $t));
    $fin = date('Y-m-d', strtotime($lundi . ' +7 days'));
    $rows = Db::rows("SELECT * FROM mar_sa_verification WHERE etat = 'faite' AND faite_le >= ? AND faite_le < ? ORDER BY id DESC", [$lundi . ' 00:00:00', $fin . ' 00:00:00']);
    $vus = []; $lignes = [];
    $noms = ['marque' => 'Réseau'];
    foreach (socShops() as $s) { $noms[(string) $s['id']] = (string) $s['name']; }
    foreach ($rows as $v) {
        $pid = (string) $v['post_id'];
        if (isset($vus[$pid])) { continue; }
        $vus[$pid] = true;
        $p = socItem('posts', $pid);
        $l = socVerifLigne($v);
        $pages = $p !== null ? array_keys(socVerifPages($p)) : [];
        $ko = array_values(array_filter($l['controles'], static fn ($c) => $c['ok'] === false));
        [$imgs] = $p !== null ? socMedias($p) : [[]];
        $lignes[] = ['postId' => $pid, 'date' => (string) ($p['date'] ?? ''), 'heure' => (string) ($p['time'] ?? ''), 'statut' => (string) ($p['status'] ?? 'supprimé'),
            'titre' => (string) ($p['title'] ?? 'Post supprimé'), 'page' => count($pages) === 1 ? ($noms[$pages[0]] ?? $pages[0]) : (count($pages) > 1 ? 'Réseau' : '—'),
            'image' => $imgs ? socPublicUrl((string) $imgs[0]) : null, 'source' => $l['source'], 'verdict' => $l['verdict'], 'gravite' => $l['gravite'],
            'points' => $l['points'], 'controles' => count($l['controles']), 'motifs' => array_map(static fn ($c) => mb_strtolower($c['libelle']), $ko),
            'premier' => $ko[0]['detail'] ?? null, 'correction' => $l['correction'] !== null, 'suite' => $l['suite'], 'suiteLe' => $l['suiteLe'],
            'declencheur' => $l['declencheur'], 'faiteLe' => $l['faiteLe'], 'mission' => $l['id']];
    }
    usort($lignes, static fn ($a, $b) => [$a['date'], $a['heure']] <=> [$b['date'], $b['heure']]);
    $passe = socSetting('verification_cm_passe');
    $passeSemaine = is_array($passe) && ($passe['le'] ?? '') >= $lundi && ($passe['le'] ?? '') < $fin ? $passe : null;
    $aCorriger = count(array_filter($lignes, static fn ($l) => $l['verdict'] === 'a_corriger' && $l['suite'] !== 'appliquee'));
    $corriges = count(array_filter($lignes, static fn ($l) => $l['suite'] === 'appliquee'));
    return ['du' => $lundi, 'au' => date('Y-m-d', strtotime($fin . ' -1 day')), 'qui' => SOC_VERIF_QUI, 'passe' => $passeSemaine,
        'message' => socVerifMessageSemaine($lignes, $passeSemaine),
        'tuiles' => ['relus' => count($lignes), 'conformes' => count(array_filter($lignes, static fn ($l) => $l['verdict'] === 'conforme')),
            'aCorriger' => $aCorriger, 'corriges' => $corriges],
        'lignes' => $lignes];
}

function socVerifMessageSemaine(array $lignes, ?array $passe): string
{
    if (!$lignes) { return $passe !== null ? 'Passe du ' . socVerifJourNom((int) date('w', strtotime((string) $passe['le']))) . ' ' . sfDate((string) $passe['le']) . ' : aucun post programmé à relire.' : 'Aucun post relu cette semaine.'; }
    $ko = count(array_filter($lignes, static fn ($l) => $l['verdict'] === 'a_corriger' && $l['suite'] !== 'appliquee'));
    $debut = $passe !== null
        ? 'Passe du ' . socVerifJourNom((int) date('w', strtotime((string) $passe['le']))) . ' ' . sfDate((string) $passe['le']) . ' à ' . substr((string) $passe['le'], 11, 5)
            . ' : j’ai relu ' . (int) $passe['posts'] . ' post' . ((int) $passe['posts'] > 1 ? 's' : '') . ' programmé' . ((int) $passe['posts'] > 1 ? 's' : '') . ' jusqu’au ' . sfDate((string) $passe['jusqua']) . '.'
        : 'Cette semaine, j’ai relu ' . count($lignes) . ' post' . (count($lignes) > 1 ? 's' : '') . ' à leur émission.';
    return $debut . ' ' . ($ko === 0 ? 'Tous sont conformes.' : ($ko === 1 ? 'Un post a un point signalé, à votre appréciation.' : "$ko posts ont des points signalés, à votre appréciation."));
}

/* --- la passe de la semaine ------------------------------------------------------------- */

/** La passe, si son heure est passée et qu'elle n'a pas eu lieu depuis (le cron, chaque minute). */
function socVerifPasseSiDue(?int $maintenant = null): ?array
{
    $r = socVerifReglages();
    if (!$r['hebdo']) { return null; }
    $t = $maintenant ?? time();
    // L'heure de passe de cette semaine (la plus récente déjà passée).
    $due = null;
    for ($i = 0; $i <= 7; $i++) {
        $j = strtotime(date('Y-m-d', $t) . " -$i days " . $r['heure']);
        if ((int) date('w', $j) === (int) $r['jour'] && $j <= $t) { $due = $j; break; }
    }
    if ($due === null || $t - $due > 6 * 3600) { return null; }   // rattrapée dans les 6 heures, pas au-delà
    $der = socSetting('verification_cm_passe');
    if (is_array($der) && strtotime((string) ($der['le'] ?? '')) >= $due) { return null; }
    return socVerifPasse($t);
}

/** La passe : chaque post en portée programmé dans les 14 jours, relu ; puis le rapport par e-mail. */
function socVerifPasse(?int $maintenant = null): array
{
    $t = $maintenant ?? time();
    $auj = date('Y-m-d', $t);
    $jusqua = date('Y-m-d', strtotime($auj . ' +' . SOC_VERIF_HORIZON . ' days'));
    $cle = date('o-\WW', $t);
    $n = 0; $ko = 0;
    foreach (socItems('posts') as $p) {
        if ((string) ($p['status'] ?? '') !== 'Programmé' || !socVerifEnPortee($p)) { continue; }
        $d = socJour($p['date'] ?? null);
        if ($d === null || $d < $auj || $d > $jusqua) { continue; }
        $l = socVerifMaintenant($p, 'hebdo', $cle);
        $n++;
        if ($l['verdict'] === 'a_corriger') { $ko++; }
    }
    $passe = ['le' => date('Y-m-d H:i', $t), 'posts' => $n, 'aCorriger' => $ko, 'jusqua' => $jusqua];
    socSettingPut('verification_cm_passe', $passe, false);
    socLog(SOC_VERIF_QUI, 'Vérification des posts', "Passe de la semaine : $n post" . ($n > 1 ? 's' : '') . " relu" . ($n > 1 ? 's' : '') . ", $ko à corriger");
    $passe['rapport'] = socVerifRapportEnvoyer(date('Y-m-d', $t));
    socSettingPut('verification_cm_passe', $passe, false);
    return $passe;
}

/** Le rapport de la semaine, par e-mail aux adresses du siège ; rend ce qui s'est passé. */
function socVerifRapportEnvoyer(string $jour): array
{
    $r = socVerifReglages();
    if (!$r['rapport']) { return ['envoye' => 0, 'motif' => 'rapport éteint']; }
    if (!$r['adresses']) { return ['envoye' => 0, 'motif' => 'aucune adresse du siège']; }
    $s = socVerifSemaine($jour);
    $esc = static fn (string $x): string => htmlspecialchars($x, ENT_QUOTES, 'UTF-8');
    // Le lien vers l'onglet du rapport : absolu (un e-mail n'a pas d'adresse de départ), l'hôte public du module.
    $lien = socMarketingLien('ecran=social-ctrl&onglet=rapport');
    if (str_starts_with($lien, '/')) {
        $pub = (string) (socSetting('url_publique') ?? '');
        $hote = preg_match('#^(https?://[^/]+)#', $pub, $mh) ? $mh[1] : '';
        $lien = $hote !== '' ? $hote . $lien : '';
    }
    $html = '<p>' . $esc($s['message']) . '</p><p>Posts relus : ' . $s['tuiles']['relus'] . ' · conformes : ' . $s['tuiles']['conformes']
        . ' · signalés : ' . $s['tuiles']['aCorriger'] . ' · corrigés : ' . $s['tuiles']['corriges'] . '</p>'
        . '<table cellpadding="6" style="border-collapse:collapse;font-size:13px"><tr style="background:#FBF9F5"><th align="left">Publication</th><th align="left">Page</th>'
        . '<th align="left">Post</th><th align="left">Verdict</th><th align="left">Points</th></tr>';
    foreach ($s['lignes'] as $l) {
        $html .= '<tr style="border-top:1px solid #e6e0d8"><td>' . $esc(sfDate($l['date']) . ' ' . $l['heure']) . '</td><td>' . $esc($l['page']) . '</td><td>' . $esc($l['titre']) . '</td><td>'
            . ($l['verdict'] === 'conforme' ? 'Conforme' : 'Signalé') . '</td><td>' . $esc($l['verdict'] === 'conforme' ? $l['controles'] . ' contrôles' : implode(', ', $l['motifs'])) . '</td></tr>';
    }
    $html .= '</table>' . ($lien !== '' ? '<p><a href="' . $esc($lien) . '">Ouvrir le rapport dans le Marketing</a></p>' : '');
    $sujet = 'Vérification des posts · semaine du ' . sfDate($s['du']);
    $ok = 0; $err = [];
    foreach ($r['adresses'] as $a) {
        if (SocVerifMail::envoyer($a, $sujet, $html)) { $ok++; } else { $err[] = $a . ' : ' . (SocVerifMail::$erreur ?? 'échec'); }
    }
    return ['envoye' => $ok, 'erreurs' => $err];
}

/**
 * L'envoi du rapport : la boîte d'envoi COMMUNE de l'ERP (erp_cles, lignes smtp_* du portail commun, tenues par le
 * Recrutement), lue par l'accesseur du module. Pas de bibliothèque : EHLO, STARTTLS ou SSL, AUTH LOGIN, DATA.
 */
final class SocVerifMail
{
    /** @var null|callable(string $a, string $sujet, string $html): bool — la recette */
    public static $transport = null;
    public static ?string $erreur = null;

    public static function config(): array
    {
        try { $c = socClesCommunes('smtp_'); } catch (Throwable $e) { $c = []; }
        $sec = strtolower((string) ($c['smtp_secure'] ?? 'tls'));
        $de = (string) ($c['smtp_from'] ?? '');
        $nom = trim((string) ($c['smtp_from_name'] ?? ''));
        return ['hote' => trim((string) preg_replace('#^\w+://#', '', (string) ($c['smtp_host'] ?? ''))), 'port' => (int) (($c['smtp_port'] ?? '') ?: 587),
            'securite' => $sec === 'ssl' || $sec === 'smtps' ? 'ssl' : ($sec === 'none' ? 'aucune' : 'tls'), 'utilisateur' => (string) ($c['smtp_user'] ?? ''),
            'motDePasse' => (string) ($c['smtp_pass'] ?? ''), 'adresse' => $de, 'expediteur' => $de === '' ? '' : ($nom !== '' ? $nom . ' <' . $de . '>' : $de)];
    }

    public static function configure(): bool { $c = self::config(); return $c['hote'] !== '' && $c['adresse'] !== ''; }

    public static function envoyer(string $a, string $sujet, string $html): bool
    {
        self::$erreur = null;
        if (self::$transport) { return (bool) (self::$transport)($a, $sujet, $html); }
        $c = self::config();
        if (!self::configure()) { self::$erreur = 'boîte d’envoi de l’ERP non configurée (erp_cles, smtp_*)'; return false; }
        $fp = @stream_socket_client(($c['securite'] === 'ssl' ? 'ssl://' : '') . $c['hote'] . ':' . $c['port'], $no, $msg, 12);
        if ($fp === false) { self::$erreur = 'connexion impossible : ' . $msg; return false; }
        stream_set_timeout($fp, 15);
        $dire = static function (string $cmd, array $attendu) use ($fp): bool {
            if ($cmd !== '') { fwrite($fp, $cmd . "\r\n"); }
            $rep = '';
            while (($l = fgets($fp, 1024)) !== false) { $rep .= $l; if (strlen($l) < 4 || $l[3] !== '-') { break; } }
            if (!in_array((int) substr($rep, 0, 3), $attendu, true)) { self::$erreur = trim(explode(' ', $cmd)[0] . ' → ' . trim($rep)); return false; }
            return true;
        };
        try {
            $moi = gethostname() ?: 'social.local';
            if (!$dire('', [220]) || !$dire('EHLO ' . $moi, [250])) { return false; }
            if ($c['securite'] === 'tls') {
                if (!$dire('STARTTLS', [220]) || !@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) || !$dire('EHLO ' . $moi, [250])) { self::$erreur ??= 'STARTTLS refusé'; return false; }
            }
            if ($c['utilisateur'] !== '' && (!$dire('AUTH LOGIN', [334]) || !$dire(base64_encode($c['utilisateur']), [334]) || !$dire(base64_encode($c['motDePasse']), [235]))) { return false; }
            if (!$dire('MAIL FROM:<' . $c['adresse'] . '>', [250]) || !$dire('RCPT TO:<' . $a . '>', [250, 251]) || !$dire('DATA', [354])) { return false; }
            $corps = '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.55;color:#1c1a17">' . $html . '<p style="color:#7a736a;font-size:12px">'
                . SOC_VERIF_QUI . ' · module Social du Marketing</p></div>';
            $msg = 'From: ' . $c['expediteur'] . "\r\nTo: " . $a . "\r\nSubject: =?UTF-8?B?" . base64_encode($sujet) . "?=\r\nMIME-Version: 1.0\r\nDate: " . date('r')
                . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($corps), 76, "\r\n");
            if (!$dire($msg . "\r\n.", [250])) { return false; }
            $dire('QUIT', [221]);
            return true;
        } finally {
            fclose($fp);
        }
    }
}

/* --- routes ----------------------------------------------------------------------------- */

function socVerifRoute(string $method, string $path): ?array
{
    if (!preg_match('#^/verifications(/|$)#', $path)) { return null; }
    socVerifSchema();
    if ($method === 'GET' && $path === '/verifications') { return [200, socVerifMissions((string) ($_GET['depuis'] ?? ''))]; }
    if ($path === '/verifications/reglages') {
        if ($method === 'PUT') { socVerifReglagesPut(body()); }
        elseif ($method !== 'GET') { throw new HttpError(405, 'GET ou PUT'); }
        $passe = socSetting('verification_cm_passe');
        return [200, ['reglages' => socVerifReglages(), 'controles' => SOC_VERIF_CONTROLES, 'prochainePasse' => socVerifProchainePasse(),
            'dernierePasse' => is_array($passe) ? $passe : null, 'ia' => SocIa::configured(), 'mail' => SocVerifMail::configure(), 'qui' => SOC_VERIF_QUI]];
    }
    if ($method === 'GET' && $path === '/verifications/semaine') { return [200, socVerifSemaine((string) ($_GET['du'] ?? ''))]; }
    if (preg_match('#^/verifications/posts/([\w.\-]{1,64})$#', $path, $m)) {
        if ($method === 'GET') { return [200, socVerifPostVue($m[1])]; }
        if ($method === 'POST') {
            $p = socItem('posts', $m[1]) ?? throw new HttpError(404, 'post introuvable');
            socVerifMaintenant($p, 'manuel');
            return [200, socVerifPostVue($m[1])];
        }
    }
    if ($method === 'POST' && preg_match('#^/verifications/posts/([\w.\-]{1,64})/suite$#', $path, $m)) { return [200, socVerifSuite($m[1], (string) (body()['suite'] ?? ''))]; }
    throw new HttpError(404, 'route inconnue');
}
