<?php
declare(strict_types=1);

/**
 * Les posts publiés hors du module sur les Pages des boutiques (10/12/2026, Sam : « effacer tous les posts
 * automatiquement qui n'ont pas été faits avec le module Social dans les pages franchisés, en leur envoyant un mail
 * de l'agent qui leur dit que le post a été détruit, et rajouter ceci dans leur fil de franchisé » ; maquettes
 * /maquettes/posts-hors-module, six points validés le 10/12 : retrait après 24 h de grâce, Instagram compris,
 * exceptions, e-mail de Trooper au franchisé avec le consultant en copie, entrée au fil, contrôle toutes les heures).
 *
 * - Le guet (bin/cron.php hors, toutes les heures, ou « ↻ Relire les Pages ») lit les publications des Pages
 *   Facebook et des comptes Instagram des BOUTIQUES (jamais ceux de la marque) depuis la date de départ, et range
 *   dans `mar_sa_hors_module` chacune qui ne vient pas du module, avec sa capture (texte et image) : le retrait est
 *   prévu `delaiH` heures après la détection.
 * - Ne sont jamais rangées : les publications du module (la file `mar_sa_publication`, ses frises Instagram, et par
 *   prudence toute publication du même compte à moins de 20 minutes d'une publication du module — Meta ne rend pas
 *   toujours le même identifiant que celui reçu à la publication), les publicités du réseau et les boosts acceptés.
 *   Sont rangées « gardées » d'office : le partage d'une publication de la marque.
 * - Le retrait (même passage du cron) ne part que si le réglage est ALLUMÉ (`actif`, éteint d'office) : tant qu'il
 *   est éteint, l'écran montre ce qui serait retiré, rien ne l'est. « Retirer maintenant » reste un geste de l'équipe.
 * - Un retrait fait prévient le Cockpit (`POST /integration/social/publications-retirees`, jeton de service) : il
 *   écrit l'entrée au fil du franchisé (Mauvaise communication + Problème de communication, la capture en pièce) et
 *   envoie l'e-mail de Trooper. Sans réponse, le passage suivant réessaie (5 fois au plus).
 *
 * Routes (session du Marketing) :
 *   GET  /hors-module                     réglage, chiffres, publications des 60 derniers jours (sans capture)
 *   GET  /hors-module/{id}                une publication, avec sa capture
 *   POST /hors-module/reglage             {actif?, depuis?, delaiH?, instagram?, exclues?}
 *   POST /hors-module/relire              lire les Pages maintenant (et retirer ce qui est échu, si allumé)
 *   POST /hors-module/{id}/garder         {motif?} — une exception
 *   POST /hors-module/{id}/reprendre      une publication gardée ou en échec revient « à retirer »
 *   POST /hors-module/{id}/retirer        retirer maintenant (puis fil et e-mail)
 *   POST /hors-module/{id}/prevenir       refaire le fil et l'e-mail d'un retrait dont le Cockpit n'a pas répondu
 *   GET  /hors-module/{id}/email          l'e-mail tel que Trooper l'écrirait (aperçu du Cockpit, rien n'est envoyé)
 *
 * Réglage : `mar_sa_parametre.hors_module` ; dernier passage du guet : `hors_module_guet`.
 */

const SOC_HM_FENETRE_J = 14;         // une passe ne relit pas plus loin en arrière (la date de départ peut être ancienne)
const SOC_HM_PROCHE_S = 1200;        // une publication à moins de 20 min d'une publication du module, même compte : du module
const SOC_HM_CAPTURE_MAX = 3 * 1024 * 1024;
const SOC_HM_ESSAIS = 5;             // retraits et avis au Cockpit tentés au plus
const SOC_HM_ETATS = ['attente', 'garde', 'retire', 'erreur', 'en_cours'];

/** Ce que la recette remplace : le téléchargement d'une image, l'appel au Cockpit, l'horloge. */
final class SocHm
{
    /** @var null|callable(string $url): ?array{0:string,1:string} — [type MIME, octets] */
    public static $telecharger = null;
    /** @var null|callable(array $corps): array{0:int,1:array} */
    public static $cockpit = null;
}

/* --- réglage ------------------------------------------------------------------------------ */

function socHmDefaut(): array
{
    return ['actif' => false, 'depuis' => null, 'delaiH' => 24, 'instagram' => true, 'exclues' => []];
}

/** Le réglage, complété. La date de départ est posée au premier passage (jamais l'historique d'une Page). */
function socHmConfig(): array
{
    $c = socSetting('hors_module');
    $c = array_replace(socHmDefaut(), is_array($c) ? $c : []);
    $c['actif'] = (bool) $c['actif'];
    $c['instagram'] = (bool) $c['instagram'];
    $c['delaiH'] = max(1, min(168, (int) $c['delaiH']));
    $c['exclues'] = array_values(array_unique(array_map('strval', array_filter((array) $c['exclues'], 'is_scalar'))));
    $c['depuis'] = is_string($c['depuis']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $c['depuis']) ? $c['depuis'] : null;
    return $c;
}

function socHmConfigPut(array $b): array
{
    $c = socHmConfig();
    if (array_key_exists('actif', $b)) { $c['actif'] = (bool) $b['actif']; }
    if (array_key_exists('instagram', $b)) { $c['instagram'] = (bool) $b['instagram']; }
    if (array_key_exists('delaiH', $b)) {
        $d = (int) $b['delaiH'];
        if ($d < 1 || $d > 168) { throw new HttpError(422, 'délai de grâce : de 1 à 168 heures'); }
        $c['delaiH'] = $d;
    }
    if (array_key_exists('depuis', $b)) {
        $d = (string) $b['depuis'];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || strtotime($d) === false) { throw new HttpError(422, 'date de départ illisible (AAAA-MM-JJ)'); }
        if ($d > date('Y-m-d')) { throw new HttpError(422, 'la date de départ ne peut pas être dans le futur'); }
        $c['depuis'] = $d;
    }
    if (array_key_exists('exclues', $b)) {
        if (!is_array($b['exclues'])) { throw new HttpError(422, 'exclues : une liste de boutiques'); }
        $connues = array_column(socShops(), 'id');
        $c['exclues'] = array_values(array_unique(array_filter(array_map('strval', $b['exclues']), static fn ($s) => in_array($s, $connues, true))));
    }
    // Allumer sans date de départ : aujourd'hui (rien de ce qui a été publié avant n'est touché).
    if ($c['actif'] && $c['depuis'] === null) { $c['depuis'] = date('Y-m-d'); }
    $avant = socHmConfig();
    socSettingPut('hors_module', $c, false);
    if ($avant['actif'] !== $c['actif']) {
        socLog(socUser(), 'Hors module', $c['actif'] ? 'Retrait automatique des posts hors module ALLUMÉ (délai ' . $c['delaiH'] . ' h, depuis le ' . $c['depuis'] . ')'
            : 'Retrait automatique des posts hors module éteint');
    }
    return $c;
}

/* --- ce qui vient du module ------------------------------------------------------------- */

/** Un identifiant Meta et sa partie après « page_ » (une même publication peut être rendue sous l'un ou l'autre). */
function socHmCles(string $id): array
{
    $id = trim($id);
    if ($id === '') { return []; }
    $l = [$id];
    if (str_contains($id, '_')) { $l[] = substr($id, strrpos($id, '_') + 1); }
    return $l;
}

/**
 * Tout ce que le module a mis en ligne ou fait diffuser : publications de la file (une frise : plusieurs ids),
 * frises Instagram, publicités (le post qu'elles diffusent), boosts acceptés. Clés complètes et suffixes.
 */
function socHmDuModule(): array
{
    $ids = [];
    $ajouter = static function (string $v) use (&$ids): void {
        foreach (array_filter(array_map('trim', explode(',', $v))) as $x) { foreach (socHmCles($x) as $k) { $ids[$k] = true; } }
    };
    foreach (array_keys(socCalDuModule()) as $m) { $ajouter((string) $m); }
    try {
        foreach (Db::rows("SELECT story_id, ig_media_id FROM mar_sa_meta_objet WHERE (story_id IS NOT NULL AND story_id <> '') OR (ig_media_id IS NOT NULL AND ig_media_id <> '')") as $r) {
            $ajouter((string) ($r['story_id'] ?? '')); $ajouter((string) ($r['ig_media_id'] ?? ''));
        }
    } catch (Throwable $e) { /* colonnes pas encore là : aucune pub */ }
    foreach (Db::rows("SELECT meta_id FROM mar_sa_boost_demande WHERE statut = 'boostee'") as $r) { $ajouter((string) $r['meta_id']); }
    return $ids;
}

/** Les publications du module par boutique et canal (fb | ig), avec leur heure : le garde-fou des 20 minutes. */
function socHmHeuresModule(int $depuis): array
{
    $out = [];
    foreach (Db::rows("SELECT shop_id, canal, maj_le FROM mar_sa_publication WHERE statut = 'publie' AND maj_le >= ?", [date('Y-m-d H:i:s', $depuis - 86400)]) as $r) {
        $canal = str_starts_with((string) $r['canal'], 'ig') ? 'ig' : 'fb';
        $out[(string) $r['shop_id'] . '|' . $canal][] = strtotime((string) $r['maj_le']) ?: 0;
    }
    return $out;
}

function socHmProcheDuModule(array $heures, string $shop, string $canal, int $t): bool
{
    foreach ($heures[$shop . '|' . $canal] ?? [] as $h) { if (abs($h - $t) <= SOC_HM_PROCHE_S) { return true; } }
    return false;
}

/** Une publication Facebook qui partage une publication de la Page de la marque. */
function socHmPartageMarque(array $x, array $pagesMarque): bool
{
    if ($pagesMarque === []) { return false; }
    $bouts = [(string) ($x['parent_id'] ?? '')];
    foreach ((array) ($x['attachments']['data'] ?? []) as $a) {
        $bouts[] = (string) ($a['target']['id'] ?? ''); $bouts[] = (string) ($a['url'] ?? ''); $bouts[] = (string) ($a['unshimmed_url'] ?? '');
    }
    foreach ($bouts as $b) {
        if ($b === '') { continue; }
        foreach ($pagesMarque as $p) {
            if ($p !== '' && (str_starts_with($b, $p . '_') || preg_match('#facebook\.com/(?:[^/?\#]+/)*' . preg_quote($p, '#') . '(?:[/?\#_]|$)#i', $b))) { return true; }
        }
    }
    return false;
}

/* --- capture -------------------------------------------------------------------------------- */

/** L'image d'une publication, gardée en base (data:) : les adresses des CDN de Meta expirent, le post va disparaître. */
function socHmCapture(?string $url): ?string
{
    if ($url === null || !preg_match('#^https://#i', $url)) { return null; }
    try {
        if (SocHm::$telecharger) { $r = (SocHm::$telecharger)($url); }
        else {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 15,
                CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'social']);
            $o = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $r = is_string($o) && $code === 200 ? [(string) (new finfo(FILEINFO_MIME_TYPE))->buffer($o), $o] : null;
        }
    } catch (Throwable $e) { return null; }
    if (!is_array($r) || !in_array($r[0] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) { return null; }
    $o = (string) $r[1];
    if ($o === '' || strlen($o) > SOC_HM_CAPTURE_MAX || @getimagesizefromstring($o) === false) { return null; }
    return 'data:' . $r[0] . ';base64,' . base64_encode($o);
}

/* --- le guet --------------------------------------------------------------------------------- */

const SOC_HM_FB = 'id,message,created_time,permalink_url,full_picture,status_type,parent_id,attachments{media_type,type,url,unshimmed_url,target{id}}';

/** Les publications d'une Page : d'abord avec ce qui dit un partage, sinon la lecture du calendrier. */
function socHmLireFacebook(string $page, string $tok, int $t0, int $t1): array
{
    try { return socGraphTout($page . '/published_posts', ['fields' => SOC_HM_FB, 'since' => $t0, 'until' => $t1, 'limit' => 100], SOC_CAL_MAX, $tok); }
    catch (MetaError $e) {
        if (!in_array($e->metaCode, [10, 100, 200], true)) { throw $e; }
        return socCalLireFacebook($page, $tok, $t0, $t1);
    }
}

/**
 * Relit les Pages et les comptes Instagram des boutiques et range ce qui vient d'ailleurs. Rend le bilan du passage.
 * `$forcer` : même si la dernière lecture a moins de 50 minutes (bouton de l'écran).
 */
function socHmGuet(bool $forcer = false): array
{
    $bilan = ['le' => date('Y-m-d H:i:s'), 'comptes' => 0, 'lus' => 0, 'nouveaux' => 0, 'gardes' => 0, 'erreurs' => []];
    if (!Meta::configured()) { $bilan['erreurs'][] = 'token Meta absent'; return $bilan; }
    $dernier = socSetting('hors_module_guet');
    if (!$forcer && is_array($dernier) && strtotime((string) ($dernier['le'] ?? '')) > time() - 3000) { return ['saute' => true] + $bilan; }
    $c = socHmConfig();
    if ($c['depuis'] === null) { $c['depuis'] = date('Y-m-d'); socSettingPut('hors_module', $c, false); }
    $t1 = time();
    $t0 = max(strtotime($c['depuis'] . ' 00:00:00'), $t1 - SOC_HM_FENETRE_J * 86400);
    try { $comptes = socCalComptes(); } catch (MetaError $e) { $bilan['erreurs'][] = 'Pages du System User : ' . $e->getMessage(); $comptes = []; }
    $duModule = socHmDuModule();
    $heures = socHmHeuresModule($t0);
    $pagesMarque = [];
    foreach ($comptes as $k) { if ($k['shop'] === 'marque' && $k['type'] === 'facebook') { $pagesMarque[] = (string) $k['id']; } }
    $b = socBrand()['ids'];
    if (($b['page_id'] ?? '') !== '') { $pagesMarque[] = (string) $b['page_id']; }
    $pagesMarque = array_values(array_unique($pagesMarque));
    $connus = [];
    foreach (Db::rows('SELECT meta_id FROM mar_sa_hors_module WHERE publie_le >= ?', [date('Y-m-d H:i:s', $t0 - 86400)]) as $r) { $connus[(string) $r['meta_id']] = true; }
    $maintenant = date('Y-m-d H:i:s');
    $retrait = date('Y-m-d H:i:s', time() + $c['delaiH'] * 3600);

    foreach ($comptes as $k) {
        $shop = $k['shop'];
        // Les boutiques seulement : jamais la marque ni une Page qu'on ne sait pas rattacher.
        if ($shop === null || $shop === 'marque' || in_array((string) $shop, $c['exclues'], true)) { continue; }
        if ($k['type'] === 'instagram' && !$c['instagram']) { continue; }
        if ($k['token'] === null || $k['token'] === '') { $bilan['erreurs'][] = ($k['name'] ?: $k['key']) . ' : compte non accessible au token'; continue; }
        $bilan['comptes']++;
        $fb = $k['type'] === 'facebook';
        try {
            $posts = $fb ? socHmLireFacebook((string) $k['id'], (string) $k['token'], $t0, $t1)
                : socGraphTout($k['id'] . '/media', ['fields' => SOC_CAL_IG, 'since' => $t0, 'until' => $t1, 'limit' => 100], SOC_CAL_MAX, (string) $k['token']);
        } catch (MetaError $e) { $bilan['erreurs'][] = ($k['name'] ?: $k['key']) . ' : ' . $e->getMessage(); continue; }
        foreach ($posts as $x) {
            $id = (string) ($x['id'] ?? '');
            if ($id === '') { continue; }
            $bilan['lus']++;
            $t = strtotime((string) ($fb ? ($x['created_time'] ?? '') : ($x['timestamp'] ?? ''))) ?: 0;
            if ($t < $t0 || isset($connus[$id])) { continue; }
            $module = false;
            foreach (socHmCles($id) as $cle) { if (isset($duModule[$cle])) { $module = true; } }
            foreach ((array) ($x['attachments']['data'] ?? []) as $a) { if (isset($duModule[(string) ($a['target']['id'] ?? '')])) { $module = true; } }
            if ($module || socHmProcheDuModule($heures, (string) $shop, $fb ? 'fb' : 'ig', $t)) { continue; }
            // Une story Instagram disparaît seule en 24 h ; une publicité Instagram n'est pas dans /media.
            $p = $fb ? socCalPostFacebook($x, $k + ['username' => ''], 'Publié') : socCalPostInstagram($x, $k + ['username' => '']);
            $partage = $fb && socHmPartageMarque($x, $pagesMarque);
            Db::exec('INSERT IGNORE INTO mar_sa_hors_module (meta_id, compte, canal, shop_id, compte_nom, type, texte, image, permalink, publie_le, capture,
                    detecte_le, retrait_le, etat, motif, par, traite_le) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$id, (string) $k['key'], $fb ? 'facebook' : 'instagram', (string) $shop, mb_substr((string) $k['name'], 0, 190), mb_substr((string) $p['type'], 0, 40),
                    (string) $p['text'], $p['img'] !== null ? mb_substr((string) $p['img'], 0, 1000) : null, $p['permalink'] !== null ? mb_substr((string) $p['permalink'], 0, 1000) : null,
                    date('Y-m-d H:i:s', $t), socHmCapture($p['img']), $maintenant, $retrait,
                    $partage ? 'garde' : 'attente', $partage ? 'Partage d’une publication de la marque' : null, $partage ? 'automatique' : null, $partage ? $maintenant : null]);
            $connus[$id] = true;
            $partage ? $bilan['gardes']++ : $bilan['nouveaux']++;
        }
    }
    socSettingPut('hors_module_guet', $bilan, false);
    if ($bilan['nouveaux'] > 0) { socLog('automatique', 'Hors module', $bilan['nouveaux'] . ' publication(s) hors module détectée(s) sur les Pages des boutiques'); }
    return $bilan;
}

/* --- le retrait --------------------------------------------------------------------------- */

/** Une publication rangée, telle que l'écran la lit. */
function socHmLigne(array $r, bool $capture = false): array
{
    $o = ['id' => (int) $r['id'], 'metaId' => (string) $r['meta_id'], 'compte' => (string) $r['compte'], 'canal' => (string) $r['canal'], 'shop' => (string) $r['shop_id'],
        'compteNom' => (string) ($r['compte_nom'] ?? ''), 'type' => (string) ($r['type'] ?? ''), 'texte' => (string) ($r['texte'] ?? ''),
        'titre' => socCalTitre((string) ($r['texte'] ?? ''), ((string) ($r['type'] ?? '') ?: 'Publication') . ((string) $r['canal'] === 'instagram' ? ' Instagram' : ' Facebook')),
        'image' => $r['image'] !== null ? (string) $r['image'] : null, 'permalink' => $r['permalink'] !== null ? (string) $r['permalink'] : null,
        'publieLe' => substr((string) $r['publie_le'], 0, 16), 'detecteLe' => substr((string) $r['detecte_le'], 0, 16), 'retraitLe' => substr((string) $r['retrait_le'], 0, 16),
        'etat' => (string) $r['etat'], 'motif' => $r['motif'] !== null ? (string) $r['motif'] : null, 'par' => $r['par'] !== null ? (string) $r['par'] : null,
        'traiteLe' => $r['traite_le'] !== null ? substr((string) $r['traite_le'], 0, 16) : null, 'essais' => (int) $r['essais'],
        'avis' => $r['avis'] !== null ? (string) $r['avis'] : null, 'avisLe' => $r['avis_le'] !== null ? substr((string) $r['avis_le'], 0, 16) : null,
        'avisDetail' => $r['avis_detail'] !== null ? (string) $r['avis_detail'] : null, 'aCapture' => $r['capture'] !== null && $r['capture'] !== ''];
    if ($capture) { $o['capture'] = $r['capture'] !== null ? (string) $r['capture'] : null; }
    return $o;
}

function socHmRow(int $id): array
{
    $r = Db::row('SELECT * FROM mar_sa_hors_module WHERE id = ?', [$id]);
    if ($r === null) { throw new HttpError(404, 'publication inconnue'); }
    return $r;
}

/**
 * Retire une publication chez Meta. Réservée d'abord (deux passages ne la retirent pas deux fois). Réussi : le
 * Cockpit est prévenu (fil et e-mail). Rend la ligne.
 */
function socHmRetirerUne(int $id, string $qui): array
{
    $r = socHmRow($id);
    if ($r['etat'] === 'retire') { return socHmLigne($r); }
    if (Db::exec("UPDATE mar_sa_hors_module SET etat = 'en_cours', essais = essais + 1 WHERE id = ? AND etat IN ('attente', 'erreur', 'garde')", [$id]) === 0) {
        throw new HttpError(409, 'cette publication est déjà en cours de retrait');
    }
    $fb = $r['canal'] === 'facebook';
    try {
        $c = socCalComptes()[(string) $r['compte']] ?? null;
        $tok = (string) ($c['token'] ?? '');
        if ($tok === '') { throw new MetaError('compte non accessible au token (Page non partagée avec l’utilisateur système)', 190); }
        socMetaSupprimer((string) $r['meta_id'], $tok);
    } catch (MetaError $e) {
        $motif = mb_substr(socMotif($e, $fb ? 'fb' : 'ig'), 0, 500);
        Db::exec("UPDATE mar_sa_hors_module SET etat = 'erreur', motif = ?, par = ?, traite_le = ? WHERE id = ?", [$motif, $qui, date('Y-m-d H:i:s'), $id]);
        socLog($qui, 'Hors module', 'Publication ' . ($fb ? 'Facebook' : 'Instagram') . ' de ' . $r['compte_nom'] . ' : retrait refusé — ' . $motif);
        return socHmLigne(socHmRow($id));
    } catch (Throwable $e) {
        Db::exec("UPDATE mar_sa_hors_module SET etat = 'erreur', motif = ?, par = ?, traite_le = ? WHERE id = ?", [mb_substr('Erreur interne : ' . $e->getMessage(), 0, 500), $qui, date('Y-m-d H:i:s'), $id]);
        return socHmLigne(socHmRow($id));
    }
    Db::exec("UPDATE mar_sa_hors_module SET etat = 'retire', motif = NULL, par = ?, traite_le = ? WHERE id = ?", [$qui, date('Y-m-d H:i:s'), $id]);
    Db::exec('DELETE FROM mar_sa_rattachement WHERE objet = ?', [($fb ? 'mfb-' : 'mig-') . $r['meta_id']]);
    socLog($qui, 'Hors module', 'Publication ' . ($fb ? 'Facebook' : 'Instagram') . ' de ' . $r['compte_nom'] . ' retirée (publiée hors module le ' . substr((string) $r['publie_le'], 0, 16) . ', ' . $r['meta_id'] . ')');
    socHmPrevenir($id);
    return socHmLigne(socHmRow($id));
}

/** Les retraits échus (réglage allumé) et les avis au Cockpit restés sans réponse. */
function socHmRetraits(): array
{
    $out = ['retires' => 0, 'erreurs' => 0, 'avis' => 0];
    if (socHmConfig()['actif']) {
        foreach (Db::rows("SELECT id FROM mar_sa_hors_module WHERE etat = 'attente' AND retrait_le <= ? AND essais < ? ORDER BY retrait_le LIMIT 50", [date('Y-m-d H:i:s'), SOC_HM_ESSAIS]) as $r) {
            $l = socHmRetirerUne((int) $r['id'], 'automatique');
            $l['etat'] === 'retire' ? $out['retires']++ : $out['erreurs']++;
        }
    }
    foreach (Db::rows("SELECT id FROM mar_sa_hors_module WHERE etat = 'retire' AND (avis IS NULL OR avis = 'erreur') AND avis_essais < ? ORDER BY traite_le LIMIT 20", [SOC_HM_ESSAIS]) as $r) {
        if (socHmPrevenir((int) $r['id'])['avis'] === 'ok') { $out['avis']++; }
    }
    return $out;
}

/** Le cron (toutes les heures) : le guet, puis les retraits échus. */
function socHmCron(): array
{
    return ['guet' => socHmGuet()] + socHmRetraits();
}

/* --- le Cockpit : fil du franchisé et e-mail de Trooper ------------------------------- */

/** L'adresse de « Créer un post » de l'espace boutique (le bouton de l'e-mail). */
function socHmLienRepublier(): ?string
{
    $f = trim((string) (socSetting('url_franchise') ?? '/marketing/franchise/'));
    if (!preg_match('#^https?://#i', $f)) {
        $base = (string) (socSetting('url_publique') ?? '');
        $p = parse_url($base) ?: [];
        if (empty($p['scheme']) || empty($p['host'])) { return null; }
        $f = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . '/' . ltrim($f, '/');
    }
    return rtrim($f, '/') . '/publier';
}

/** Ce que le Cockpit reçoit pour une publication retirée. */
function socHmCorps(array $r, bool $apercu = false): array
{
    $shop = socShop((string) $r['shop_id']);
    $annee = (int) Db::row("SELECT COUNT(*) n FROM mar_sa_hors_module WHERE shop_id = ? AND etat = 'retire' AND traite_le >= ?", [(string) $r['shop_id'], date('Y') . '-01-01'])['n'];
    return ['ref' => (string) $r['meta_id'], 'shop' => (string) $r['shop_id'], 'boutique' => (string) ($shop['name'] ?? $r['compte_nom']),
        'langue' => (string) (($shop['langs'] ?? ['fr'])[0] ?? 'fr'), 'canal' => (string) $r['canal'], 'type' => (string) ($r['type'] ?? ''),
        'texte' => (string) ($r['texte'] ?? ''), 'permalink' => $r['permalink'] !== null ? (string) $r['permalink'] : null,
        'publieLe' => (string) $r['publie_le'], 'retireLe' => (string) ($r['traite_le'] ?? date('Y-m-d H:i:s')),
        'capture' => $r['capture'] !== null && $r['capture'] !== '' ? (string) $r['capture'] : null,
        'retraitsAnnee' => max($annee, $apercu ? $annee + 1 : 0), 'lienRepublier' => socHmLienRepublier(), 'apercu' => $apercu];
}

/** L'appel au Cockpit ; rend [code HTTP, réponse]. */
function socHmCockpit(array $corps): array
{
    if (SocHm::$cockpit) { return (SocHm::$cockpit)($corps); }
    return BoCockpit::requete('POST', '/integration/social/publications-retirees', $corps);
}

/** Prévient le Cockpit d'un retrait fait : il écrit le fil et envoie l'e-mail. Rend la ligne. */
function socHmPrevenir(int $id): array
{
    $r = socHmRow($id);
    if ($r['etat'] !== 'retire') { throw new HttpError(409, 'la publication n’est pas retirée'); }
    Db::exec('UPDATE mar_sa_hors_module SET avis_essais = avis_essais + 1 WHERE id = ?', [$id]);
    try {
        [$code, $j] = socHmCockpit(socHmCorps($r));
        if ($code < 200 || $code >= 300 || empty($j['ok'])) { throw new RuntimeException((string) ($j['error'] ?? $j['message'] ?? '') ?: 'HTTP ' . $code); }
        $e = (array) ($j['email'] ?? []);
        $detail = !empty($j['deja']) ? 'Déjà noté au fil du franchisé' : (!empty($e['envoye']) ? 'Noté au fil · e-mail envoyé à ' . implode(', ', (array) ($e['a'] ?? [])) . (!empty($e['copie']) ? ' · copie : ' . implode(', ', (array) $e['copie']) : '')
            : 'Noté au fil · e-mail non envoyé' . (!empty($e['erreur']) ? ' (' . $e['erreur'] . ')' : ''));
        Db::exec("UPDATE mar_sa_hors_module SET avis = 'ok', avis_le = ?, avis_detail = ? WHERE id = ?", [date('Y-m-d H:i:s'), mb_substr($detail, 0, 500), $id]);
    } catch (Throwable $e) {
        Db::exec("UPDATE mar_sa_hors_module SET avis = 'erreur', avis_le = ?, avis_detail = ? WHERE id = ?", [date('Y-m-d H:i:s'), mb_substr('Cockpit : ' . $e->getMessage(), 0, 500), $id]);
    }
    return socHmLigne(socHmRow($id));
}

/** L'e-mail que Trooper écrirait pour cette publication (le Cockpit le compose, n'envoie rien, n'écrit rien). */
function socHmApercuEmail(int $id): array
{
    [$code, $j] = socHmCockpit(socHmCorps(socHmRow($id), true));
    if ($code < 200 || $code >= 300 || empty($j['ok'])) { throw new HttpError(502, 'Le Cockpit n’a pas pu composer l’e-mail' . (($j['error'] ?? '') !== '' ? ' : ' . $j['error'] : '.')); }
    return ['sujet' => (string) ($j['email']['sujet'] ?? ''), 'html' => (string) ($j['email']['html'] ?? ''), 'a' => array_values((array) ($j['email']['a'] ?? [])),
        'copie' => array_values((array) ($j['email']['copie'] ?? [])), 'ia' => !empty($j['email']['ia']), 'langue' => (string) ($j['email']['langue'] ?? 'fr')];
}

/* --- l'écran ------------------------------------------------------------------------------ */

function socHmVue(): array
{
    $c = socHmConfig();
    $rows = Db::rows('SELECT id, meta_id, compte, canal, shop_id, compte_nom, type, texte, image, permalink, publie_le, detecte_le, retrait_le, etat, motif, par,
            traite_le, essais, avis, avis_le, avis_detail, (capture IS NOT NULL AND capture <> \'\') AS a_capture, NULL AS capture
        FROM mar_sa_hors_module WHERE detecte_le >= ? OR etat IN (\'attente\', \'erreur\', \'en_cours\') ORDER BY publie_le DESC LIMIT 500', [date('Y-m-d H:i:s', time() - 60 * 86400)]);
    $lignes = array_map(static function ($r) { $l = socHmLigne($r); $l['aCapture'] = (bool) $r['a_capture']; return $l; }, $rows);
    $mois = date('Y-m') . '-01';
    $kpi = ['aRetirer' => 0, 'retiresMois' => 0, 'gardes' => 0, 'echecs' => 0];
    foreach ($lignes as $l) {
        if (in_array($l['etat'], ['attente', 'en_cours'], true)) { $kpi['aRetirer']++; }
        if ($l['etat'] === 'retire' && ($l['traiteLe'] ?? '') >= $mois) { $kpi['retiresMois']++; }
        if ($l['etat'] === 'garde') { $kpi['gardes']++; }
        if ($l['etat'] === 'erreur') { $kpi['echecs']++; }
    }
    $guet = socSetting('hors_module_guet');
    $shops = array_map(static fn ($s) => ['id' => (string) $s['id'], 'name' => (string) $s['name']], socShops());
    return ['reglage' => $c, 'kpi' => $kpi, 'guet' => is_array($guet) ? $guet : null, 'lignes' => $lignes, 'boutiques' => $shops,
        'metaConfigure' => Meta::configured(), 'maintenant' => date('Y-m-d H:i')];
}

/** Les routes de l'écran (session du Marketing). Rend null si la route n'est pas d'ici. */
function socHmRoute(string $method, string $path): ?array
{
    if ($path !== '/hors-module' && !str_starts_with($path, '/hors-module/')) { return null; }
    if ($method === 'GET' && $path === '/hors-module') { return [200, socHmVue()]; }
    if ($method === 'POST' && $path === '/hors-module/reglage') { socHmConfigPut(body()); return [200, socHmVue()]; }
    if ($method === 'POST' && $path === '/hors-module/relire') {
        $g = socHmGuet(true);
        return [200, ['guet' => $g, 'retraits' => socHmRetraits()] + socHmVue()];
    }
    if (!preg_match('#^/hors-module/(\d+)(?:/(garder|reprendre|retirer|prevenir|email))?$#', $path, $m)) { throw new HttpError(404, 'route inconnue'); }
    $id = (int) $m[1];
    $geste = $m[2] ?? '';
    if ($method === 'GET' && $geste === '') { return [200, ['publication' => socHmLigne(socHmRow($id), true)]]; }
    if ($method === 'GET' && $geste === 'email') { return [200, socHmApercuEmail($id)]; }
    if ($method !== 'POST' || $geste === '' || $geste === 'email') { throw new HttpError(405, 'méthode non permise'); }
    $r = socHmRow($id);
    $qui = socUser();
    switch ($geste) {
        case 'garder':
            if (!in_array($r['etat'], ['attente', 'erreur'], true)) { throw new HttpError(409, 'seule une publication à retirer (ou en échec) se garde'); }
            $motif = mb_substr(trim((string) (body()['motif'] ?? '')), 0, 300);
            Db::exec("UPDATE mar_sa_hors_module SET etat = 'garde', motif = ?, par = ?, traite_le = ? WHERE id = ?", [$motif !== '' ? $motif : 'Gardée par le réseau', $qui, date('Y-m-d H:i:s'), $id]);
            socLog($qui, 'Hors module', 'Publication de ' . $r['compte_nom'] . ' gardée (exception)' . ($motif !== '' ? ' : ' . $motif : ''));
            break;
        case 'reprendre':
            if (!in_array($r['etat'], ['garde', 'erreur'], true)) { throw new HttpError(409, 'seule une publication gardée ou en échec se reprend'); }
            // Le délai de grâce repart : le franchisé n'est pas pris de court par un retour sur une exception.
            Db::exec("UPDATE mar_sa_hors_module SET etat = 'attente', motif = NULL, par = NULL, traite_le = NULL, essais = 0, retrait_le = ? WHERE id = ?",
                [date('Y-m-d H:i:s', time() + socHmConfig()['delaiH'] * 3600), $id]);
            break;
        case 'retirer':
            return [200, ['publication' => socHmRetirerUne($id, $qui)]];
        case 'prevenir':
            return [200, ['publication' => socHmPrevenir($id)]];
    }
    return [200, ['publication' => socHmLigne(socHmRow($id))]];
}
