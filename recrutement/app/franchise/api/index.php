<?php
/**
 * Franchise Landing — API.
 *   GET  /zones : emplacements disponibles publiés par le CRM (liste déroulante).
 *   POST /lead  : contact form. Creates, in ONE transaction:
 *     1. a raw lead      -> crm_fl_leads
 *     2. a portal account -> crm_cd_candidates (Niveau 1, e-mail + mot de passe)
 *     3. a CRM candidate  -> crm_candidates (étape « Dossier reçu »)
 *   All three share the e-mail, so the same person flows landing → CRM → portail.
 *   Sans emplacement choisi, la localisation est notée « En attente » côté CRM.
 *   La langue de la page (fr|nl|en) voyage avec la demande : elle est posée sur
 *   la fiche CRM (crm_candidates.lang) et l'accusé de réception part dans
 *   cette langue. GET /content, /photos, /videos, /zones acceptent ?lang=nl|en
 *   et complètent les textes que le CRM n'a saisis qu'en français.
 */
declare(strict_types=1);

// Production : jamais d'erreur PHP dans la réponse JSON — tout au log serveur.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);


require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require_once __DIR__ . '/traduction.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/meta_graph.php';
require_once __DIR__ . '/formulaires.php';
$config = require __DIR__ . '/config.php';

const PENDING_ZONE = 'En attente';

/* ---- Langue -----------------------------------------------------------------
 * Le français reste la seule source : le CRM ne saisit que le français (et,
 * pour certains contenus de la page, le néerlandais). L'anglais — et le
 * néerlandais manquant — se déduisent du français par tr_text (traduction.php,
 * partagé à l'identique avec le CRM et l'espace candidat). */

/** Langue demandée par la page (?lang=), 'fr' par défaut. */
function fl_req_lang(): string
{
    return tr_lang($_GET['lang'] ?? 'fr');
}

/**
 * Un texte de la base dans la langue de la page.
 *
 * Choix de performance : une page publique ne doit jamais attendre des
 * dizaines d'appels à l'IA. Le cache (crm_translations) sert tout ce qu'il
 * connaît ; le reste n'a droit qu'à un petit budget d'appels par requête
 * (FL_IA_MAX appels, FL_IA_SECONDES de cumul) — au-delà, le texte part en
 * français. Chaque traduction obtenue est gardée : la page se complète d'elle-
 * même au fil des visites. Pas de tâche de fond sur cet hébergement, d'où ce
 * plafond plutôt qu'un préchauffage asynchrone.
 */
const FL_IA_MAX = 12;
const FL_IA_SECONDES = 6.0;
function fl_tx($fr, string $lang): string
{
    $fr = (string) ($fr ?? '');
    $lang = tr_lang($lang);
    if ($lang === 'fr' || trim($fr) === '') return $fr;
    static $memo = [];
    static $appels = 0;
    static $duree = 0.0;
    $k = $lang . '|' . $fr;
    if (array_key_exists($k, $memo)) return $memo[$k];
    $r = tr_lookup(db(), $fr, $lang);
    if ($r) return $memo[$k] = (string) $r['txt'];
    if ($appels >= FL_IA_MAX || $duree >= FL_IA_SECONDES) return $memo[$k] = $fr;
    $appels++;
    $t0 = microtime(true);
    $out = tr_text(db(), $fr, $lang, true);   // repli français si l'IA échoue
    $duree += microtime(true) - $t0;
    return $memo[$k] = $out;
}

/**
 * Complète un contenu éditable du CRM pour la langue demandée.
 *
 * $champs : liste de [champ français, champ néerlandais, champ anglais]. En
 * anglais, le champ anglais reçoit la traduction du français ; en néerlandais,
 * seul un champ néerlandais LAISSÉ VIDE dans le CRM est complété — une
 * traduction saisie à la main l'emporte toujours.
 */
function fl_fill_lang(array $row, array $champs, string $lang): array
{
    if ($lang === 'fr') return $row;
    foreach ($champs as [$frKey, $nlKey, $enKey]) {
        if (!isset($row[$frKey]) || !is_string($row[$frKey]) || trim($row[$frKey]) === '') continue;
        // Sans lettre (« % », « € ») : rien à traduire, pas d'appel à l'IA.
        if (!preg_match('/\p{L}/u', $row[$frKey])) { if ($lang === 'en') $row[$enKey] = $row[$frKey]; continue; }
        if ($lang === 'en') $row[$enKey] = fl_tx($row[$frKey], 'en');
        elseif (trim((string) ($row[$nlKey] ?? '')) === '') $row[$nlKey] = fl_tx($row[$frKey], 'nl');
    }
    return $row;
}

/** Pose les colonnes `lang` (fiche CRM, compte portail, demande brute) si
 *  la migration du CRM n'est pas encore passée. HORS transaction : un ALTER
 *  TABLE valide implicitement la transaction en cours. */
function fl_lang_ensure(PDO $pdo): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    foreach (['crm_candidates', 'crm_cd_candidates', 'crm_fl_leads'] as $t) {
        try {
            if (!$pdo->query("SHOW COLUMNS FROM `$t` LIKE 'lang'")->fetch()) {
                $pdo->exec("ALTER TABLE `$t` ADD COLUMN lang CHAR(2) NOT NULL DEFAULT 'fr'");
            }
        } catch (Throwable $e) { /* posée entre-temps, ou table absente : sans gravité */ }
    }
}

/**
 * Textes FIXES de l'accusé de réception (bloc {acces_portail}). Relus, jamais
 * traduits par l'IA : il porte un identifiant et un mot de passe, rien ne doit
 * y être déformé. Dictionnaire local — traduction.php reste identique dans
 * les trois applications.
 */
function fl_t(string $key, string $lang, array $vars = []): string
{
    static $d = [
        'acces_titre' => ['fr' => 'Votre espace candidat personnel est ouvert :', 'nl' => 'Uw persoonlijke kandidatenruimte is geopend:', 'en' => 'Your personal candidate area is now open:'],
        'acces_adresse' => ['fr' => '· Adresse : {x}', 'nl' => '· Adres: {x}', 'en' => '· Address: {x}'],
        'acces_login' => ['fr' => '· Identifiant : {x}', 'nl' => '· Gebruikersnaam: {x}', 'en' => '· Username: {x}'],
        'acces_mdp' => ['fr' => '· Mot de passe temporaire : {x}', 'nl' => '· Tijdelijk wachtwoord: {x}', 'en' => '· Temporary password: {x}'],
        'acces_garder' => ['fr' => 'Conservez ce message : vous y suivrez chaque étape de votre parcours.', 'nl' => 'Bewaar dit bericht: u volgt er elke stap van uw traject.', 'en' => 'Keep this message: you will follow every step of your journey there.'],
        'acces_existant' => ['fr' => 'Retrouvez votre dossier à tout moment dans votre espace candidat : {portail} (identifiant : {login}).', 'nl' => 'Raadpleeg uw dossier op elk moment in uw kandidatenruimte: {portail} (gebruikersnaam: {login}).', 'en' => 'You can view your file at any time in your candidate area: {portail} (username: {login}).'],
        // Même libellé que le CRM (langue.tsx, « lien.questionnaire »).
        'lien_questionnaire' => ['fr' => "👉 Remplir le questionnaire de l'étape", 'nl' => '👉 De vragenlijst van deze stap invullen', 'en' => '👉 Fill in the questionnaire for this step'],
        'vide' => ['fr' => '—', 'nl' => '—', 'en' => '—'],
        'invalid' => ['fr' => 'Prénom, nom et e-mail valides requis.', 'nl' => 'Geldige voornaam, naam en e-mailadres vereist.', 'en' => 'A valid first name, last name and e-mail address are required.'],
    ];
    $lang = tr_lang($lang);
    $s = $d[$key][$lang] ?? ($d[$key]['fr'] ?? $key);
    foreach ($vars as $k => $v) $s = str_replace('{' . $k . '}', (string) $v, $s);
    return $s;
}

/** Modèle d'e-mail réglé dans le CRM, ou valeur par défaut si rien n'est saisi. */
function lead_tpl(string $key, string $default): string
{
    $v = setting($key);
    return $v !== null && trim($v) !== '' ? $v : $default;
}

/**
 * URL publique de l'espace candidat — la MÊME règle que crm_portal_url() du
 * CRM : réglage `portal_url`, sinon `site_url` + /espace-candidat/, sinon
 * déduite de la requête. Sans le deuxième cas, le lien du questionnaire de
 * l'accusé ({formulaire}) aurait visé la page franchise.
 */
function portal_url(): string
{
    $v = setting('portal_url');
    if ($v !== null && trim($v) !== '') return trim($v);
    $v = setting('site_url');
    if ($v !== null && trim($v) !== '') return rtrim(trim($v), '/') . '/espace-candidat/';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host . '/espace-candidat/';
}

/**
 * Lien vers la fiche dans le CRM (#candidat=<e-mail>), pour l'équipe. Vide tant
 * que le CRM n'a pas retenu son adresse publique (crm_public_url, écrite par le
 * CRM depuis une requête authentifiée en https) : un lien deviné depuis cette
 * API pointerait au mieux vers la page franchise.
 */
function fl_lien_fiche(string $email): string
{
    $base = rtrim(trim((string) setting('crm_public_url')), '/');
    if ($base === '' || !preg_match('#^https://#i', $base) || $email === '') return '';
    return $base . '/#candidat=' . rawurlencode($email);
}

/**
 * Remplace {prenom}, {nom}, {email}, {telephone}, {emplacement}, {message},
 * {portail}, {login}, {acces_portail} (bloc d'accès complet, avec le mot de
 * passe temporaire quand le compte vient d'être créé), {formulaire} (lien du
 * questionnaire de l'étape 1) et {lien_fiche} (lien CRM de la fiche — rempli
 * pour l'équipe seulement, vide pour le candidat).
 */
function lead_fill(string $tpl, array $v): string
{
    // L'espace candidat n'existe plus (client, oct. 2026) : plus de compte, de mot
    // de passe ni d'adresse d'accès. La ligne d'un ancien modèle qui cite
    // {acces_portail} {portail} {login} {mdp} {lien_direct} disparaît ; le modèle
    // n'est pas réécrit (ses traductions restent valables).
    $tpl = (string) preg_replace('/^.*\{(acces_portail|portail|login|mdp|lien_direct)\}.*(\r?\n)?/m', '', $tpl);
    return strtr($tpl, [
        '{prenom}' => $v['first'], '{nom}' => $v['last'], '{email}' => $v['email'],
        '{telephone}' => $v['phone'] !== '' ? $v['phone'] : '—',
        '{emplacement}' => $v['zone'], '{message}' => $v['message'] !== '' ? $v['message'] : '—',
        '{lien_fiche}' => (string) ($v['lienFiche'] ?? ''),
        // Lien nominatif du questionnaire de l'étape 1 (fl_lien_questionnaire).
        '{formulaire}' => (string) ($v['formulaire'] ?? ''),
    ]);
}

/**
 * Le questionnaire de l'étape 1 dans l'accusé, par les MÊMES règles que
 * l'e-mail d'étape du CRM : {formulaire} placé dans le modèle reçoit un lien
 * nominatif (#q=…, sans compte ni mot de passe) ; un modèle qui ne le place
 * pas reçoit le bouton en pied, sauf si la case « Lien vers le questionnaire »
 * de l'étape est décochée. Sans questionnaire relié ou sans lien possible, la
 * ligne qui portait {formulaire} disparaît plutôt que de partir vide.
 * Avant : {formulaire} n'était pas connu ici et partait tel quel.
 */
function fl_lien_questionnaire(PDO $pdo, string $corps, array &$v, string $prospect, string $lang, bool $apercu = false): string
{
    $formId = form_de_etape($pdo, 0);
    $cite = strpos($corps, '{formulaire}') !== false;
    $bouton = true;
    try {
        $fb = $pdo->query('SELECT form_button FROM crm_stages ORDER BY position LIMIT 1')->fetchColumn();
        $bouton = $fb === false || $fb === null || (int) $fb !== 0;
    } catch (Throwable $e) { /* colonne absente : réglage par défaut (coché) */ }
    $lien = ($formId > 0 && ($cite || $bouton))
        // Aperçu : l'adresse telle qu'elle partira, avec un jeton d'exemple —
        // on ne crée pas de lien valable pour un candidat qui n'existe pas.
        ? ($apercu ? rtrim(portal_url(), '/') . '/#q=exemple'
            : form_lien_public($pdo, $formId, (string) $v['email'], $prospect, portal_url(), 'Accusé automatique'))
        : '';
    $v['formulaire'] = $lien;
    if ($cite && $lien === '') return (string) preg_replace('/^.*\{formulaire\}.*\R?/mu', '', $corps);
    if (!$cite && $lien !== '') return rtrim($corps) . "\n\n" . fl_t('lien_questionnaire', $lang) . ' : {formulaire}';
    return $corps;
}

/**
 * L'accusé de réception d'une nouvelle demande, composé : objet, corps et
 * annexes de l'étape 1 « Dossier reçu » dans la langue du candidat. Le
 * modèle (français) est traduit AVANT d'y poser les variables — tr_text garde
 * {prenom}, {acces_portail}… intacts, ou rend le français tel quel si la
 * traduction manque (`traduit` le dit). Les annexes ne partent qu'avec le
 * modèle de l'étape, dont elles font partie.
 *
 * UNE fonction pour l'envoi réel ET l'aperçu du CRM (`$apercu` : lien de
 * questionnaire d'exemple, aucun jeton créé) — sinon l'aperçu finirait par
 * montrer autre chose que ce qui part.
 */
function fl_accuse_composer(PDO $pdo, array &$v, string $prospect, bool $apercu = false): array
{
    $lang = tr_lang($v['lang'] ?? 'fr');
    $stage0 = first_stage_email($pdo);
    $sujetFr = $stage0 ? $stage0['subject'] : lead_tpl('lead_ack_subject', LEAD_ACK_SUBJECT);
    $corpsFr = $stage0 ? $stage0['body'] : lead_tpl('lead_ack_body', LEAD_ACK_BODY);
    $sujet = tr_text($pdo, $sujetFr, $lang);
    $corps = tr_text($pdo, $corpsFr, $lang);
    if ($stage0) $corps = fl_lien_questionnaire($pdo, $corps, $v, $prospect, $lang, $apercu);
    $manque = []; $repli = [];
    $annexes = $stage0 ? first_stage_annexes($pdo, $manque, $lang, $repli) : [];
    return [
        'subject' => lead_fill($sujet, $v), 'body' => lead_fill($corps, $v),
        'annexes' => $annexes, 'manque' => $manque, 'repli' => $repli,
        'etape' => (bool) $stage0, 'lang' => $lang,
        'traduit' => $lang === 'fr' || (tr_available($pdo, $sujetFr, $lang) && tr_available($pdo, $corpsFr, $lang)),
        // Le questionnaire dont l'e-mail porte le lien (0 = aucun lien) : le CRM
        // le montre dans la langue du candidat à côté de l'aperçu.
        'formId' => ($v['formulaire'] ?? '') !== '' ? form_de_etape($pdo, 0) : 0,
    ];
}

/**
 * Le texte journalisé d'un accusé : le mot de passe temporaire masqué, et ce
 * qui est parti — ou n'a pas pu partir — en pièces jointes.
 */
function fl_accuse_journal(array $c, array $v): string
{
    $log = !empty($v['accountPassword']) ? str_replace((string) $v['accountPassword'], '••••••••', $c['body']) : $c['body'];
    if ($c['annexes']) $log .= "\n\n— Pièces jointes : " . implode(', ', array_column($c['annexes'], 'filename'));
    if ($c['repli']) $log .= "\n\n— Version française jointe faute de version en " . tr_lang_label($c['lang']) . ' : ' . implode(', ', $c['repli']);
    if ($c['manque']) $log .= "\n\n— Non jointe" . (count($c['manque']) > 1 ? 's' : '') . ' : ' . implode(', ', $c['manque']);
    return $log;
}

/**
 * Le premier e-mail (« Dossier reçu ») d'un candidat DÉJÀ suivi, envoyé après
 * coup depuis le CRM (client, oct. 2026 : « je ne sais pas qui a reçu le
 * premier et qui ne l'a pas reçu » — envoi groupé aux dossiers qui n'ont
 * jamais rien reçu, leads Facebook importés en silence surtout). Le MÊME
 * e-mail que l'accusé automatique : fl_accuse_composer, dans sa langue, ses
 * annexes, le lien nominatif de son questionnaire.
 *
 * $apercu : composé sans rien créer (lien d'exemple, mot de passe masqué).
 * Sinon : envoyé, journalisé dans son fil au nom de $par. Un compte espace
 * candidat n'est ouvert que si le modèle en porte l'accès ({acces_portail},
 * {mdp}) — son mot de passe ne voyage que là — et retiré si l'envoi échoue.
 *
 * Statuts : envoye · echec · deja (un e-mail est déjà parti à cette adresse —
 * double clic, autre onglet) · non_traduit (pas de français en silence) ·
 * arrete · introuvable · sans_smtp.
 *
 * $renvoi (client, oct. 2026 : « renvoyer l'étape 1 à tous les candidats d'une
 * localisation, e-mail + SMS fonctionne beaucoup mieux ») : le MÊME e-mail, à
 * quelqu'un qui en a déjà reçu un. « deja » ne vaut alors que pour un e-mail
 * parti à cette adresse depuis moins de 24 h (`recent` : double clic, autre
 * onglet, renvoi déjà fait) ; étiquette « Renvoi groupé » au fil.
 */
function fl_premier_mail(PDO $pdo, string $email, string $par, bool $apercu, ?string $smsMoi = null, bool $renvoi = false): array
{
    $email = mb_strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE)) return ['email' => $email, 'statut' => 'adresse_invalide'];
    try {
        $st = $pdo->prepare('SELECT * FROM crm_candidates WHERE email = ? ORDER BY id LIMIT 1');
        $st->execute([$email]);
        $f = $st->fetch();
    } catch (Throwable $e) { $f = false; }
    if (!$f || $email === '') return ['email' => $email, 'statut' => 'introuvable'];
    $nom = trim((string) $f['name']);
    $res = ['email' => $email, 'nom' => $nom];
    if (!empty($f['closed']) || !empty($f['auto_archived'])) return $res + ['statut' => 'arrete'];
    if (!$apercu) {
        try {
            $st = $pdo->prepare("SELECT 1 FROM crm_messages WHERE direction = 'sortant' AND channel = 'email' AND status IN ('envoye', 'sent')
                                    AND (to_addr = ? OR ((to_addr IS NULL OR to_addr = '') AND prospect = ?))"
                                . ($renvoi ? ' AND created_at > (NOW() - INTERVAL 24 HOUR)' : '') . ' LIMIT 1');
            $st->execute([$email, $nom]);
            if ($st->fetchColumn()) return $res + ['statut' => $renvoi ? 'recent' : 'deja'];
        } catch (Throwable $e) { return $res + ['statut' => 'echec', 'erreur' => 'messagerie illisible']; }
        if (!smtp_configured()) return $res + ['statut' => 'sans_smtp'];
    }
    $mots = preg_split('/\s+/', $nom) ?: [];
    $first = trim((string) ($f['first_name'] ?? '')) ?: (string) ($mots[0] ?? '');
    $last = trim((string) ($f['last_name'] ?? '')) ?: trim(implode(' ', array_slice($mots, 1)));
    $lang = tr_lang($f['lang'] ?? 'fr');
    $stage0 = first_stage_email($pdo);
    // Pas de français en silence : sans traduction, il ne part pas — il est nommé.
    if (!$apercu && $stage0 && $lang !== 'fr' && !(tr_available($pdo, $stage0['subject'], $lang) && tr_available($pdo, $stage0['body'], $lang))) {
        return $res + ['statut' => 'non_traduit', 'lang' => $lang];
    }
    $v = ['first' => $first, 'last' => $last, 'email' => $email, 'phone' => trim((string) ($f['phone'] ?? '')),
          'message' => '', 'zone' => (string) ($f['zone'] ?? ''), 'lang' => $lang, 'accountCreated' => false, 'accountPassword' => ''];
    $c = fl_accuse_composer($pdo, $v, $nom, $apercu);
    // Le SMS « je viens de vous envoyer un e-mail » (lib/sms.php) : composé
    // pour l'aperçu, envoyé seulement si la case est cochée ($smsMoi non null)
    // ET que l'e-mail est parti — un SMS qui annonce un e-mail absent serait pire.
    if ($apercu) return $res + ['statut' => 'apercu', 'c' => $c, 'sms' => sms_premier_composer($pdo, $f, (string) $smsMoi) + ['copie' => sms_copie_numero($pdo)]];
    $err = null;
    $ok = smtp_send($email, $c['subject'], $c['body'], $err, $c['annexes'], mail_html_for($c['body'], $lang));
    lead_log($pdo, [
        'prospect' => $nom, 'direction' => 'sortant', 'to' => $email,
        'from' => setting('smtp_from'), 'subject' => $c['subject'], 'body' => fl_accuse_journal($c, $v),
        'status' => $ok ? 'envoye' : 'echec', 'error' => $ok ? null : ($err ?: 'échec SMTP'),
        'tags' => array_filter([$stage0 ? (string) ($pdo->query('SELECT name FROM crm_stages ORDER BY position LIMIT 1')->fetchColumn() ?: '') : '', $renvoi ? 'Renvoi groupé' : 'Envoi groupé']),
        'par' => $par !== '' ? $par : 'CRM',
    ]);
    $sms = $ok && $smsMoi !== null ? sms_premier_envoyer($pdo, $f, $smsMoi, $par !== '' ? $par : 'CRM') : null;
    return $res + ['statut' => $ok ? 'envoye' : 'echec', 'erreur' => $ok ? null : ($err ?: 'échec SMTP'), 'lang' => $lang,
                   'sujet' => $c['subject'], 'annexes' => count($c['annexes'])]
        + ($sms ? ['sms' => ['statut' => $sms['statut'], 'to' => $sms['to'] ?? '', 'erreur' => $sms['erreur'] ?? '']] : []);
}

/** E-mail de la 1re étape du parcours CRM (« Dossier reçu ») — source unique de
 *  l'accusé envoyé au candidat, pour fusionner l'ancien « demande d'information »
 *  et l'étape « Dossier reçu » en une seule et même étape. */
function first_stage_email(PDO $pdo): ?array
{
    try {
        $r = $pdo->query('SELECT email_subject, email_body FROM crm_stages ORDER BY position LIMIT 1')->fetch();
        $sujet = trim((string) ($r['email_subject'] ?? ''));
        $corps = trim((string) ($r['email_body'] ?? ''));
        // Le repli sur l'ancien accusé ne vaut que si l'étape 1 n'a AUCUN
        // modèle. Ne regarder que le sujet faisait basculer en silence sur
        // « Votre demande d'information » dès qu'il était vidé — le candidat
        // recevait alors un autre message que celui réglé dans le parcours.
        if ($r && ($sujet !== '' || $corps !== '')) {
            return ['subject' => $sujet !== '' ? $sujet : LEAD_ACK_SUBJECT, 'body' => $corps];
        }
    } catch (Throwable $e) { /* crm_stages absente : repli sur l'accusé par défaut */ }
    return null;
}

/**
 * Annexes de la 1re étape (Paramètres → Étapes du parcours → « Dossier reçu »
 * → annexes : la présentation de L'Atelier by, par exemple), jointes à
 * l'accusé par la MÊME règle que l'e-mail d'étape envoyé depuis la fiche :
 * interrupteur `attach_stage_files`, fichier en base (colonne `data`) ou dans
 * les uploads du CRM, sur le même serveur. Sans elles, une présentation posée
 * sur l'étape partait depuis la fiche mais jamais avec l'accusé automatique.
 * Ce qui ne peut pas partir (illisible, trop lourd) est rendu dans $manque :
 * l'accusé part quand même, et le journal le dit. Seules les annexes de la
 * langue du candidat partent (`tr_annexes_langue`, la règle du CRM) ; une
 * version française envoyée faute de version dans sa langue est rendue dans
 * $repli, pour le journal.
 */
function first_stage_annexes(PDO $pdo, array &$manque, string $lang = 'fr', array &$repli = []): array
{
    $out = [];
    $manque = [];
    try {
        $r = $pdo->query('SELECT * FROM crm_stages ORDER BY position LIMIT 1')->fetch();
        if (!$r || (int) ($r['attach_stage_files'] ?? 1) !== 1) return [];
        $st = $pdo->prepare('SELECT * FROM crm_stage_files WHERE stage_idx = ? ORDER BY id');
        $st->execute([(int) $r['position']]);
        $rows = tr_annexes_langue($st->fetchAll(), $lang);
    } catch (Throwable $e) { return []; }       // table absente : aucune annexe
    $repli = [];
    // Uploads du CRM : production (/var/www/franchise-landing/public/api →
    // /var/www/crm/public/uploads), puis l'arborescence du dépôt (app/crm/uploads).
    $bases = array_values(array_filter([
        getenv('CRM_UPLOADS_DIR') ?: null,
        dirname(__DIR__, 3) . '/crm/public/uploads',
        dirname(__DIR__, 2) . '/crm/uploads',
    ]));
    $total = 0;
    foreach ($rows as $f) {
        $name = trim((string) ($f['name'] ?? '')) ?: 'annexe';
        $data = (string) ($f['data'] ?? '');
        if ($data === '' && ($fp = (string) ($f['file_path'] ?? '')) !== '') {
            foreach ($bases as $b) {
                $p = $b . '/stage-files/' . basename($fp);
                if (is_file($p)) { $data = (string) @file_get_contents($p); break; }
            }
        }
        if ($data === '') { $manque[] = $name . ' (fichier introuvable)'; continue; }
        // Même plafond que l'aperçu du CRM : au-delà, la plupart des serveurs refusent.
        if ($total + strlen($data) > 18 * 1024 * 1024) { $manque[] = $name . ' (trop lourd pour un e-mail)'; continue; }
        $total += strlen($data);
        $ext = pathinfo((string) (($f['file_path'] ?? '') ?: $name), PATHINFO_EXTENSION);
        if ($ext && !preg_match('/\.' . preg_quote($ext, '/') . '$/i', $name)) $name .= '.' . $ext;
        if (!empty($f['repli'])) $repli[] = $name;
        $out[] = ['filename' => $name, 'mime' => (string) (($f['mime'] ?? '') ?: 'application/octet-stream'), 'data' => $data,
                  // Pour l'aperçu du CRM : la clé ouvre la pièce (`/pieces/voir`).
                  'key' => 'sf:' . (int) ($f['id'] ?? 0), 'lang' => (string) ($f['lang'] ?? ''), 'repli' => (string) ($f['repli'] ?? '')];
    }
    return $out;
}

/**
 * Trace un échange dans la messagerie du CRM (table crm_messages, liée au
 * prospect par son nom). Best-effort : table absente = aucun effet.
 */
function lead_log(PDO $pdo, array $r): void
{
    try {
        // `par` : un envoi demandé depuis le CRM (envoi groupé du premier
        // e-mail) porte le nom du consultant, pas « Formulaire site ».
        $pdo->prepare(
            'INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, error, tags, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            mb_substr((string) $r['prospect'], 0, 200), $r['direction'], 'email',
            $r['to'] ?? null, $r['from'] ?? null,
            mb_substr((string) $r['subject'], 0, 255), $r['body'],
            $r['status'], $r['error'] ?? null,
            !empty($r['tags']) ? mb_substr(implode(',', (array) $r['tags']), 0, 255) : null,
            mb_substr((string) ($r['par'] ?? 'Formulaire site'), 0, 160),
        ]);
    } catch (Throwable $e) {
        // messagerie non installée sur cette base : la demande reste prioritaire
    }
}

/**
 * Le SMS qui suit l'accusé automatique d'un nouveau lead (lib/sms.php),
 * signé {moi} = le signataire réglé (aucun consultant n'envoie). Pas de mobile
 * ou SMS non connecté : rien, sans bruit. Non traduit ou refusé par SMSAPI :
 * une note dans le fil, pour que l'équipe le sache.
 */
function fl_sms_accuse(PDO $pdo, string $email, string $tel = ''): string
{
    try {
        $st = $pdo->prepare('SELECT * FROM crm_candidates WHERE email = ? ORDER BY id LIMIT 1');
        $st->execute([mb_strtolower(trim($email))]);
        $f = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { $f = false; }
    if (!$f) return 'introuvable';
    // Fiche sans numéro : celui que la demande vient de donner.
    if (trim((string) ($f['phone'] ?? '')) === '') $f['phone'] = $tel;
    $r = sms_premier_envoyer($pdo, $f, '', 'Accusé automatique');
    $raison = ['non_traduit' => 'pas de traduction du SMS en ' . tr_lang_label($r['lang'] ?? 'fr'),
               'trous' => 'variable inconnue dans le modèle',
               'echec' => (string) ($r['erreur'] ?? 'refusé par SMSAPI')][$r['statut']] ?? '';
    if ($raison !== '') {
        try {
            $pdo->prepare("INSERT INTO crm_messages (prospect, direction, channel, subject, body, status, tags, created_by)
                           VALUES (?, 'sortant', 'note', ?, ?, 'envoye', '1er e-mail', 'Accusé automatique')")
                ->execute([mb_substr((string) $f['name'], 0, 200), 'SMS non parti',
                    "⚠ Le SMS « je viens de vous envoyer un e-mail » n'est pas parti avec l'accusé automatique : $raison."]);
        } catch (Throwable $e) { error_log('sms accusé, note : ' . $e->getMessage()); }
    }
    return (string) $r['statut'];
}

/**
 * Accusé de réception au candidat + notification à l'équipe, chacun tracé dans
 * la messagerie du CRM (le mot de passe temporaire n'y est jamais écrit).
 * Best-effort : une erreur d'envoi ne doit jamais faire échouer la demande,
 * qui est déjà enregistrée. Sans SMTP configuré dans le CRM, rien ne part mais
 * l'échec est visible dans la messagerie.
 *
 * $v : first, last, email, phone, message, zone, accountCreated,
 *      accountPassword, lang ; facultatifs : origine (d'où vient la demande —
 *      formulaire Facebook…), existing (true = l'e-mail était DÉJÀ suivi dans
 *      le CRM) et suivi (où en est ce dossier, voir fl_dossier_suivi).
 *      Sans `existing`, comportement d'origine : POST /lead n'a rien à changer.
 */
function lead_mails(PDO $pdo, array $v): array
{
    $sent = ['candidate' => false, 'team' => false];
    if (setting('lead_mail_enabled') === '0') return $sent;

    // Nom de fiche CRM réel pour ce candidat (la fiche peut préexister sous un
    // autre libellé) — c'est la clé qui relie le fil de la messagerie.
    $prospect = trim($v['first'] . ' ' . $v['last']);
    try {
        $st = $pdo->prepare('SELECT name FROM crm_candidates WHERE email = ? LIMIT 1');
        $st->execute([$v['email']]);
        $n = $st->fetchColumn();
        if (is_string($n) && trim($n) !== '') $prospect = trim($n);
    } catch (Throwable $e) {
    }
    $team = setting('lead_mail_to') ?: 'franchise@atelierby.be';
    $origine = trim((string) ($v['origine'] ?? ''));
    $existant = !empty($v['existing']);

    // Le message laissé dans le formulaire de la page entre dans le fil comme
    // « reçu ». PAS les réponses d'un formulaire Meta (origine posée) : elles
    // sont déjà dans la note de la fiche, et cet « entrant » faisait croire que
    // le lead avait répondu — la relance « leads sans réponse » ne partait
    // jamais — tout en gonflant le compteur des non-lus. Elles restent dans la
    // notification à l'équipe ({message}).
    if ($v['message'] !== '' && $origine === '') {
        lead_log($pdo, [
            'prospect' => $prospect, 'direction' => 'entrant', 'to' => $team,
            'from' => $v['email'], 'subject' => 'Message du formulaire franchise',
            'body' => $v['message'], 'status' => 'recu',
        ]);
    }

    // Un dossier déjà suivi ne reçoit pas une seconde fois l'accusé de l'étape
    // 1 : il est peut-être à l'étape 7, ou arrêté, et « nous avons bien reçu
    // votre demande, on vous rappelle sous 48 h » serait faux. Seule exception :
    // un compte espace candidat vient d'être ouvert — son mot de passe ne
    // voyage QUE dans cet e-mail.
    // Client, 11 nov. 2026 : « retire l'envoi par mail automatique des candidats ». L'accusé (et son SMS) ne part
    // plus tout seul : le lead attend dans ✦ Nouveaux et son premier e-mail part de l'envoi groupé, aperçu d'abord
    // (fl_premier_mail, qui n'appelle pas cette fonction). Réglage CRM « Arrivée d'un lead » (lead_accuse_auto,
    // éteint d'office) pour le rallumer. L'alerte à l'équipe, elle, part toujours.
    $accuse = (!$existant || !empty($v['accountCreated'])) && setting('lead_accuse_auto') === '1';
    $lang = tr_lang($v['lang'] ?? 'fr');
    if ($accuse) {
        // Accusé unique = e-mail de la 1re étape « Dossier reçu » (fin du doublon
        // avec « demande d'information »). Le bloc d'accès à l'espace candidat n'y
        // est plus accroché d'office : le modèle de l'étape décide seul de ce qu'il
        // contient, en posant {acces_portail} ou {portail} s'il le veut. C'était le
        // dernier endroit où l'accès partait sans qu'aucun réglage ne le demande.
        // Composé par fl_accuse_composer — la MÊME fonction que l'aperçu du CRM
        // (« 👁 Voir l'e-mail automatique ») : ce qu'on y voit est ce qui part.
        $c = fl_accuse_composer($pdo, $v, $prospect);
        $subject = $c['subject'];
        $body    = $c['body'];
        $annexes = $c['annexes'];
        $logBody = fl_accuse_journal($c, $v);

        if (!smtp_configured()) {
            lead_log($pdo, [
                'prospect' => $prospect, 'direction' => 'sortant', 'to' => $v['email'],
                'from' => null, 'subject' => $subject, 'body' => $logBody,
                'status' => 'echec', 'error' => 'SMTP non configuré (CRM → Paramètres → E-mail)',
            ]);
            return $sent;
        }

        $err = null;
        $sent['candidate'] = smtp_send($v['email'], $subject, $body, $err, $annexes, mail_html_for($body, $lang));
        lead_log($pdo, [
            'prospect' => $prospect, 'direction' => 'sortant', 'to' => $v['email'],
            'from' => setting('smtp_from'), 'subject' => $subject, 'body' => $logBody,
            'status' => $sent['candidate'] ? 'envoye' : 'echec',
            'error' => $sent['candidate'] ? null : ($err ?: 'échec SMTP'),
        ]);
        // Le SMS « je viens de vous envoyer un e-mail » (client, oct. 2026 —
        // maquette C) : un NOUVEAU lead, accusé parti, de 8 h à 21 h. La nuit,
        // rien : le lead attend dans « ✦ Nouveaux ». Un échec est dit dans son
        // fil (une note), jamais en silence.
        if ($sent['candidate'] && !$existant && sms_premier_auto_ouvert($pdo)) $sent['sms'] = fl_sms_accuse($pdo, $v['email'], (string) ($v['phone'] ?? ''));
    } elseif (!smtp_configured()) {
        return $sent;
    }

    // Notification interne : en français (l'équipe), avec la langue du candidat
    // quand ce n'est pas le français — c'est celle de tous ses e-mails à venir.
    // Le bloc d'accès éventuel y reste en français.
    $err = null;
    $lien = fl_lien_fiche((string) $v['email']);
    $team_v = ['lang' => 'fr', 'lienFiche' => $lien] + $v;
    if ($existant) {
        // Pas le modèle « nouvelle demande » : il annonce une fiche créée « à
        // l'étape Dossier reçu », ce qui est faux pour un dossier en cours ou
        // arrêté. Ce message-ci dit où en est le dossier.
        $subject = lead_fill('Lead déjà suivi — {prenom} {nom}', $team_v);
        // Le RÉSULTAT de l'envoi, pas l'intention : un accusé refusé par le
        // serveur SMTP fait retirer le compte juste après (fl_enregistrer_lead),
        // et l'équipe ne doit pas croire que le candidat a reçu son accès.
        $body    = fl_corps_deja_suivi($team_v, $accuse ? ($sent['candidate'] ? 'envoye' : 'echec') : 'non');
    } else {
        $subject = lead_fill(lead_tpl('lead_notify_subject', LEAD_NOTIFY_SUBJECT), $team_v);
        $body    = lead_fill(lead_tpl('lead_notify_body', LEAD_NOTIFY_BODY), $team_v);
    }
    if ($lang !== 'fr') $body .= "\n\nLangue du candidat : " . tr_lang_label($lang) . '.';
    // Le modèle parle de « la page franchise » : une demande venue d'ailleurs
    // (formulaire Facebook) le dit en tête, sans toucher au modèle réglé.
    if ($origine !== '') $body = "Origine : $origine.\n\n" . $body;
    // Le lien vers la fiche, toujours — sauf si le modèle l'a déjà placé
    // lui-même par {lien_fiche} : deux fois le même lien ne dit rien de plus.
    if ($lien !== '' && strpos($body, $lien) === false) $body .= "\n\n👉 Ouvrir la fiche : " . $lien;
    foreach (array_filter(array_map('trim', explode(',', $team))) as $addr) {
        if (smtp_send($addr, $subject, $body, $err, [], mail_html_for($body))) $sent['team'] = true;
    }
    return $sent;
}

/**
 * Où en est un dossier déjà suivi : étape actuelle (nommée d'après
 * crm_stages), arrêt ou archivage automatique et sa date. null = fiche
 * introuvable. Lecture tolérante : une colonne absente donne une case vide.
 */
function fl_dossier_suivi(PDO $pdo, string $email): ?array
{
    try {
        $st = $pdo->prepare('SELECT * FROM crm_candidates WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        $c = $st->fetch();
        if (!$c) return null;
    } catch (Throwable $e) { return null; }
    $etapes = [];
    try { $etapes = $pdo->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN); }
    catch (Throwable $e) { /* parcours illisible : l'étape reste un numéro */ }
    $idx = (int) ($c['stage_idx'] ?? 0);
    // closed_date est un libellé libre : « 12/09/2026 » (archivage) ou
    // « 2026-09-12 » (CURDATE) selon le chemin qui a clôturé.
    $date = trim((string) ($c['closed_date'] ?? ''));
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m)) $date = "$m[3]/$m[2]/$m[1]";
    return [
        'nom' => trim((string) ($c['name'] ?? '')),
        'zone' => trim((string) ($c['zone'] ?? '')),
        'idx' => $idx,
        'total' => count($etapes),
        // Index hors de la liste (parcours raccourci depuis) : pas de nom
        // plutôt que celui d'une autre étape.
        'etape' => ($idx >= 0 && isset($etapes[$idx])) ? trim((string) $etapes[$idx]) : '',
        'clos' => (int) ($c['closed'] ?? 0) === 1,
        'auto' => (int) ($c['auto_archived'] ?? 0) === 1,
        'closDate' => $date,
        'motif' => trim((string) ($c['closure_reason'] ?? '')),
        'lang' => tr_lang($c['lang'] ?? 'fr'),
    ];
}

/**
 * Corps de la notification « Lead déjà suivi » (équipe, en français).
 * $accuse : 'envoye' (compte ouvert, accusé parti) · 'echec' (compte ouvert,
 * accusé refusé — le compte est retiré) · 'non' (dossier suivi, pas d'accusé).
 */
function fl_corps_deja_suivi(array $v, string $accuse): string
{
    $s = is_array($v['suivi'] ?? null) ? $v['suivi'] : [];
    $qui = trim($v['first'] . ' ' . $v['last']);
    $meta = trim((string) ($v['origine'] ?? '')) !== '';
    $l = [$qui . ($meta ? ' vient de remplir à nouveau un formulaire.' : ' vient de refaire une demande par la page franchise.'),
        "Ce contact est DÉJÀ suivi dans le CRM : aucune nouvelle fiche n'a été créée"
            . ($meta ? ', ses réponses sont ajoutées en note sur sa fiche.' : '.'), ''];
    if (!empty($s['nom']) && $s['nom'] !== $qui) $l[] = '· Fiche : ' . $s['nom'];
    if ($s) {
        $no = (int) $s['idx'] + 1;
        $l[] = '· Étape ' . (!empty($s['clos']) ? 'atteinte' : 'actuelle') . ' : '
            . ($s['total'] > 0 ? "$no/{$s['total']}" : (string) $no)
            . ($s['etape'] !== '' ? ' — ' . $s['etape'] : ($s['total'] > 0 ? " (étape qui n'existe plus dans le parcours)" : ''));
        if (!empty($s['clos'])) {
            $l[] = '· Dossier ' . (!empty($s['auto']) ? 'archivé automatiquement' : 'arrêté')
                . ($s['closDate'] !== '' ? ' le ' . $s['closDate'] : '')
                . ($s['motif'] !== '' ? ' — motif : ' . $s['motif'] : '')
                . '. Il reste arrêté : « Rouvrir le parcours » depuis la fiche si la demande est sérieuse.';
        }
    }
    $l[] = '· E-mail : ' . $v['email'];
    $l[] = '· Téléphone : ' . ($v['phone'] !== '' ? $v['phone'] : '—');
    // L'emplacement de la fiche n'est pas changé par la nouvelle demande :
    // l'équipe voit les deux et tranche.
    if (!empty($s['zone'])) $l[] = '· Emplacement de la fiche : ' . $s['zone'];
    if ($v['zone'] !== PENDING_ZONE && $v['zone'] !== ($s['zone'] ?? '')) $l[] = '· Emplacement demandé cette fois : ' . $v['zone'];
    $l[] = '';
    $l[] = ($meta ? 'Réponses au formulaire :' : 'Message :');
    $l[] = $v['message'] !== '' ? $v['message'] : '—';
    $l[] = '';
    if ($accuse === 'envoye') {
        $l[] = "Un compte espace candidat vient d'être ouvert pour cet e-mail : l'accusé de l'étape 1 lui a donc été envoyé — c'est le seul e-mail où voyage son mot de passe.";
    } elseif ($accuse === 'echec') {
        // Sans cet e-mail, personne ne connaît le mot de passe : le compte est
        // retiré juste après (fl_enregistrer_lead). Le dire, sinon l'équipe
        // croit le candidat servi alors qu'il n'a ni accès ni message.
        $l[] = "⚠ L'accusé de l'étape 1 n'a PAS pu lui être envoyé (échec d'envoi, détail dans la Messagerie). "
            . "Le compte espace candidat qui venait d'être ouvert a donc été retiré : son mot de passe n'a voyagé nulle part. "
            . "Il sera recréé au prochain envoi réussi.";
    } else {
        $l[] = "L'accusé de réception de l'étape 1 ne lui a PAS été renvoyé (dossier déjà suivi).";
    }
    return implode("\n", $l);
}

/** Formules proposées sur la page franchise (champ `formule` de POST /lead). */
const FL_FORMULES = [
    'franchise' => 'Franchise (apport et crédit d\'investissement)',
    'location' => 'Location-gérance (parcours tremplin, 15.000 € d\'apport, sans crédit d\'investissement)',
    'indecis' => 'Ne sait pas encore (franchise ou location-gérance)',
];

const LEAD_ACK_SUBJECT = "Votre demande d'information — L'Atelier By";
const LEAD_ACK_BODY = "Bonjour {prenom},\n\n"
    . "Nous avons bien reçu votre demande concernant la franchise L'Atelier By, et nous vous en remercions.\n\n"
    . "Un membre de notre équipe vous contactera dans les 48 heures pour en discuter avec vous.\n\n"
    . "Récapitulatif de votre demande :\n"
    . "· Emplacement souhaité : {emplacement}\n"
    . "· Téléphone : {telephone}\n\n"
    . "{acces_portail}\n\n"
    . "À très bientôt,\nL'équipe L'Atelier By\nfranchise@atelierby.be — 0486.13.25.77";
const LEAD_NOTIFY_SUBJECT = 'Nouvelle demande franchise — {prenom} {nom}';
const LEAD_NOTIFY_BODY = "Une nouvelle demande vient d'arriver par la page franchise.\n\n"
    . "· Nom : {prenom} {nom}\n· E-mail : {email}\n· Téléphone : {telephone}\n"
    . "· Emplacement souhaité : {emplacement}\n\nMessage :\n{message}\n\n"
    . "La fiche est déjà créée dans le CRM, à l'étape « Dossier reçu ».";

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = array_map('trim', explode(',', (string) ($config['cors_origins'] ?? '')));
if ($origin && in_array($origin, $allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
}
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }

function out($d, int $c = 200): void { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

/**
 * Opportunités disponibles cochées « proposé sur la page franchise » dans le CRM.
 * Source : crm_cd_opportunities, la table qui liste déjà les emplacements et leur statut.
 * Retourne [] si la colonne n'existe pas encore — la landing garde sa liste de secours.
 */
/**
 * Cache de géocodage de la landing (adresse → coordonnées).
 *
 * Nominatim (OpenStreetMap) impose une requête par seconde et n'aime pas qu'on
 * lui redemande sans cesse la même adresse. On garde donc chaque réponse, y
 * compris les échecs (ok = 0) : une adresse introuvable ne doit pas relancer un
 * appel réseau à chaque visite de la page.
 */
function fl_geo_ensure(PDO $pdo): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS crm_fl_geo_cache (
            id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            query      VARCHAR(190) NOT NULL,
            lat        DECIMAL(9,6) NULL,
            lng        DECIMAL(9,6) NULL,
            ok         TINYINT(1)   NOT NULL DEFAULT 0,
            created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_fl_geo_query (query)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { /* sans cache, la carte se limitera au budget réseau */ }
}

/**
 * Adresse → ['lat','lng'], le cache d'abord. $budget est décrémenté à chaque
 * appel réseau réellement lancé : une page qui découvre trente magasins d'un
 * coup n'attendra pas trente secondes, elle en résoudra quelques-uns et les
 * suivants viendront aux visites d'après, une fois le cache rempli.
 */
/**
 * GET tout simple, par cURL d'abord.
 *
 * Beaucoup d'hébergements mutualisés désactivent `allow_url_fopen` : sur ces
 * serveurs, `file_get_contents('https://…')` échoue toujours, sans un mot, et
 * le géocodage n'aurait jamais pu aboutir. cURL est presque toujours là ;
 * `file_get_contents` reste le filet de sécurité. Rend null en cas d'échec.
 */
function fl_http_get(string $url, int $timeout = 6): ?string
{
    $ua = 'AtelierBy-Landing/1.0 (recrutement@atelierby.be)';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => $ua,
        ]);
        $out = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (is_string($out) && $code >= 200 && $code < 300) return $out;
        return null;
    }
    if (!ini_get('allow_url_fopen')) return null;
    $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'header' => 'User-Agent: ' . $ua . "\r\n"]]);
    $raw = @file_get_contents($url, false, $ctx);
    return is_string($raw) && $raw !== '' ? $raw : null;
}

function fl_geo_lookup(PDO $pdo, string $q, int &$budget): ?array
{
    static $dernier = 0.0;
    $q = mb_substr(trim(preg_replace('/\s+/', ' ', $q)), 0, 190);
    if ($q === '') return null;
    fl_geo_ensure($pdo);
    $aRetenter = false;
    try {
        $st = $pdo->prepare('SELECT lat, lng, ok, created_at FROM crm_fl_geo_cache WHERE query = ?');
        $st->execute([$q]);
        if ($r = $st->fetch()) {
            if ((int) $r['ok'] === 1 && $r['lat'] !== null) return ['lat' => (float) $r['lat'], 'lng' => (float) $r['lng']];
            // Un échec n'est pas définitif : coupure réseau, service momentanément
            // indisponible, adresse corrigée depuis. On retente au bout d'une
            // semaine plutôt que de condamner l'adresse pour toujours.
            if (strtotime((string) $r['created_at']) > time() - 7 * 86400) return null;
            $aRetenter = true;
        }
    } catch (Throwable $e) { return null; }
    if ($budget <= 0) return null;
    $budget--;
    // Politesse Nominatim : au plus une requête réseau par seconde.
    $attente = 1.05 - (microtime(true) - $dernier);
    if ($attente > 0) usleep((int) ($attente * 1000000));
    $dernier = microtime(true);
    $url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=be&q=' . rawurlencode($q);
    $lat = null; $lng = null; $ok = 0;
    try {
        $raw = fl_http_get($url);
        $d = $raw !== null ? json_decode($raw, true) : null;
        if (is_array($d) && isset($d[0]['lat'], $d[0]['lon'])) { $lat = (float) $d[0]['lat']; $lng = (float) $d[0]['lon']; $ok = 1; }
    } catch (Throwable $e) { /* réseau : on mémorise l'échec */ }
    try {
        if ($aRetenter) {
            $pdo->prepare('UPDATE crm_fl_geo_cache SET lat = ?, lng = ?, ok = ?, created_at = NOW() WHERE query = ?')
                ->execute([$lat, $lng, $ok, $q]);
        } else {
            $pdo->prepare('INSERT IGNORE INTO crm_fl_geo_cache (query, lat, lng, ok) VALUES (?,?,?,?)')->execute([$q, $lat, $lng, $ok]);
        }
    } catch (Throwable $e) { /* cache best-effort */ }
    return $ok ? ['lat' => $lat, 'lng' => $lng] : null;
}

/**
 * Magasins ouverts du réseau, lus dans la table maison `shops`.
 *
 * Elle n'appartient pas à ce projet : ses colonnes peuvent porter d'autres
 * noms que les nôtres. On cherche donc les candidats habituels pour chaque
 * information, et on se tait si la table manque — une carte incomplète vaut
 * mieux qu'une carte fausse ou qu'une page en erreur.
 *
 * Cette table ne porte PAS de coordonnées : elle a une ligne d'adresse. On
 * géocode donc l'adresse (résultat mis en cache définitivement), tout en
 * acceptant des colonnes lat/lng si elles apparaissent un jour.
 */
function landing_shops(PDO $pdo, int &$budget): array
{
    // La table peut vivre dans une autre base sur le même serveur.
    $tables = ['shops', 'atelier_db.shops'];
    foreach ($tables as $table) {
        try {
            $cols = [];
            foreach ($pdo->query('SHOW COLUMNS FROM ' . $table) as $c) $cols[strtolower((string) $c['Field'])] = (string) $c['Field'];
            if (!$cols) continue;
            $trouve = function (array $noms) use ($cols) {
                foreach ($noms as $n) if (isset($cols[$n])) return $cols[$n];
                return null;
            };
            /** Repêchage par motif : `address_line`, `adresse_ligne_1`, `zip_code`… */
            $contient = function (array $motifs) use ($cols) {
                foreach ($cols as $bas => $vrai) {
                    foreach ($motifs as $m) if (strpos($bas, $m) !== false) return $vrai;
                }
                return null;
            };
            $lat = $trouve(['lat', 'latitude']);
            $lng = $trouve(['lng', 'lon', 'longitude']);
            $nom = $trouve(['name', 'nom', 'shop', 'magasin', 'title', 'libelle']);
            $ville = $trouve(['city', 'ville', 'commune', 'town']) ?? $contient(['city', 'ville', 'commune']);
            $cp = $trouve(['zip', 'postal_code', 'postcode', 'cp', 'code_postal']) ?? $contient(['zip', 'postal', 'postcode']);
            $adresse = $trouve(['address_line', 'address_line_1', 'addressline', 'adresse_ligne', 'address', 'adresse', 'street', 'rue'])
                ?? $contient(['address', 'adresse', 'street', 'rue']);
            $actif = $trouve(['active', 'actif', 'is_active', 'is_open', 'opened', 'published', 'visible', 'en_ligne']);
            if (!$adresse && !$ville && !$lat) return [];   // rien qui permette de situer un magasin

            $sel = [];
            $sel[] = ($lat ? $lat : 'NULL') . ' AS la';
            $sel[] = ($lng ? $lng : 'NULL') . ' AS lo';
            $sel[] = ($nom ? $nom : "''") . ' AS nom';
            $sel[] = ($ville ? $ville : "''") . ' AS ville';
            $sel[] = ($cp ? $cp : "''") . ' AS cp';
            $sel[] = ($adresse ? $adresse : "''") . ' AS adresse';
            $sql = 'SELECT ' . implode(', ', $sel) . ' FROM ' . $table
                 . ($actif ? ' WHERE ' . $actif . ' = 1' : '');
            $lignes = $pdo->query($sql)->fetchAll();
            $out = [];
            foreach ($lignes as $r) {
                $ville = trim((string) $r['ville']);
                $nomMag = trim((string) $r['nom']);
                $adr = trim((string) $r['adresse']);
                $cpv = trim((string) $r['cp']);
                $la = $r['la']; $lo = $r['lo'];
                if ($la === null || $lo === null) {
                    // « rue, 1000 Ville, Belgique » — sans rue, la ville suffit à
                    // poser le magasin au bon endroit sur une carte du pays.
                    $q = trim(implode(', ', array_filter([$adr, trim($cpv . ' ' . $ville), 'Belgique'])), ' ,');
                    $pt = $q === '' ? null : fl_geo_lookup($pdo, $q, $budget);
                    if (!$pt) continue;                 // pas encore résolue : elle viendra
                    $la = $pt['lat']; $lo = $pt['lng'];
                }
                $out[] = [
                    'ville' => $ville !== '' ? $ville : $nomMag,
                    'lieu' => ($ville !== '' && $nomMag !== '' && $nomMag !== $ville) ? $nomMag : '',
                    'meta' => trim($adr),
                    'famille' => 'ouvert',
                    'lat' => (float) $la, 'lng' => (float) $lo,
                ];
            }
            return $out;
        } catch (Throwable $e) { continue; }        // table absente ici : on essaie la suivante
    }
    return [];
}

/**
 * Implantations du CRM (`crm_loc`) : les points de vente autres qu'ouverts.
 *
 * C'est cette table qui porte le statut du dossier, donc la couleur de la
 * punaise. Elle est repérée par son code postal (`crm_loc_code_postal`) —
 * une implantation en négociation n'a pas toujours d'adresse arrêtée, mais
 * elle a toujours sa commune.
 *
 * `ferme` n'apparaît pas : un magasin fermé n'est pas le réseau qu'on montre.
 */
function landing_implantations(PDO $pdo, int &$budget): array
{
    // Statut du dossier → famille de la carte (couleur + libellé de la légende).
    $FAMILLES = [
        'ouvert' => 'ouvert',
        'signe' => 'bientot', 'signé' => 'bientot', 'en_travaux' => 'bientot', 'travaux' => 'bientot',
        'prospect' => 'recherche',
    ];
    try {
        $rows = $pdo->query(
            'SELECT crm_loc_statut, crm_loc_code_postal, crm_loc_ville, crm_loc_nom,
                    crm_loc_adresse, crm_loc_latitude, crm_loc_longitude, crm_loc_opp_id
               FROM crm_loc ORDER BY crm_loc_ville, crm_loc_code'
        )->fetchAll();
    } catch (Throwable $e) { return []; }   // table absente : la carte se passe d'elle
    $out = [];
    foreach ($rows as $r) {
        $statut = strtolower(trim((string) ($r['crm_loc_statut'] ?? '')));
        $famille = $FAMILLES[$statut] ?? null;
        if ($famille === null) continue;
        $cp = trim((string) ($r['crm_loc_code_postal'] ?? ''));
        $ville = trim((string) ($r['crm_loc_ville'] ?? ''));
        $nom = trim((string) ($r['crm_loc_nom'] ?? ''));
        $la = $r['crm_loc_latitude']; $lo = $r['crm_loc_longitude'];
        if ($la === null || $lo === null) {
            $q = trim($cp . ' ' . $ville);
            if ($q === '') continue;                    // ni code postal ni commune
            $pt = fl_geo_lookup($pdo, $q . ', Belgique', $budget);
            if (!$pt) continue;                         // pas encore résolue : elle viendra
            $la = $pt['lat']; $lo = $pt['lng'];
        }
        $out[] = [
            'ville' => $ville !== '' ? $ville : ($cp !== '' ? $cp : $nom),
            'lieu' => ($nom !== '' && $nom !== $ville) ? $nom : '',
            'meta' => trim((string) ($r['crm_loc_adresse'] ?? '')),
            'famille' => $famille,
            'lat' => (float) $la, 'lng' => (float) $lo,
            // sert au dédoublonnage : un emplacement déjà publié côté CRM
            'oppId' => $r['crm_loc_opp_id'] !== null ? (int) $r['crm_loc_opp_id'] : null,
            'cle' => mb_strtolower($cp . '|' . $ville),
        ];
    }
    return $out;
}

/**
 * Libellé « Ville — lieu » d'un emplacement (crm_cd_opportunities) : celui de la
 * liste publiée ET celui que reçoit la fiche (crm_candidates.zone). Une seule
 * fabrique — un lead de campagne et un lead de la page doivent porter le
 * même libellé pour le même endroit.
 */
function fl_opp_nom(array $o): string
{
    return trim(trim((string) ($o['city'] ?? '')) . ' — ' . trim((string) ($o['spot'] ?? '')), ' —');
}

/**
 * Emplacements qu'un candidat peut choisir : la liste de la landing ET la
 * liste déroulante du formulaire.
 *
 * Deux sources, comme la carte : les opportunités publiées depuis l'écran
 * « Emplacements » (crm_cd_opportunities) et les implantations en prospection
 * (crm_loc, statut `prospect`). La liste ne lisait que la première — la carte
 * montrait donc des punaises bordeaux qu'on ne retrouvait ni dans la liste ni
 * dans le menu déroulant, et le visiteur ne pouvait pas les demander.
 *
 * $avecOpp : ajoute `oppId` (crm_cd_opportunities.id de l'emplacement, null s'il
 * n'y en a pas) — usage interne, pour rattacher une fiche par identifiant
 * (crm_candidates.opp_id). GET /zones, public, ne l'expose pas.
 */
// (Défini ici, avant les routes : /zones s'en sert.)
const FL_PROVINCES = [
    'anvers' => ['anvers', 'antwerpen', 'province d anvers', 'provincie antwerpen'],
    'limbourg' => ['limbourg', 'limburg'],
    'flandre-orientale' => ['flandre orientale', 'oost vlaanderen', 'oostvlaanderen'],
    'flandre-occidentale' => ['flandre occidentale', 'west vlaanderen', 'westvlaanderen'],
    'brabant-flamand' => ['brabant flamand', 'vlaams brabant'],
    'brabant-wallon' => ['brabant wallon', 'waals brabant'],
    'hainaut' => ['hainaut', 'henegouwen'],
    'liege' => ['liege', 'luik'],
    'luxembourg' => ['luxembourg', 'luxemburg'],
    'namur' => ['namur', 'namen'],
    'bruxelles' => ['bruxelles capitale', 'region de bruxelles capitale', 'brussels hoofdstedelijk gewest', 'brussel hoofdstad', 'bruxelles', 'brussel', 'brussels'],
];
/**
 * Province d'un emplacement de la page franchise (Sam, 16/12/2026 : « organiser par province, ensuite les zones ») :
 * le code postal, sinon un nom de province dans le libellé. `toute` = l'entrée couvre toute la province
 * (« Province de Hainaut », « Oost-Vlaanderen », « Région de Bruxelles-Capitale ») ; « Namur », « Liège », « Bruxelles »
 * seuls restent des villes.
 */
function fl_lieu_province(string $cp, string $nom): array
{
    $n = (int) preg_replace('/\D/', '', $cp);
    $t = fl_norm_lieu($nom);
    $toute = (bool) preg_match('/^(province|provincie|region|regio)\b/', $t);
    $cle = null;
    foreach (FL_PROVINCES as $k => $vs) {
        foreach ($vs as $v) {
            if (($t === $v && !in_array($v, ['anvers', 'antwerpen', 'liege', 'luik', 'namur', 'namen', 'luxembourg', 'luxemburg', 'bruxelles', 'brussel', 'brussels'], true)) || preg_match('/^(province|provincie|region|regio)( de| d| du| van)? ' . preg_quote($v, '/') . '$/', $t)) { $cle = $k; $toute = true; break 2; }
        }
    }
    if (!$cle && $n >= 1000 && $n <= 9999) $cle = fl_province_du_cp($n);
    return ['prov' => $cle ?? '', 'toute' => $toute && $cle !== null];
}

function landing_zones(PDO $pdo, bool $avecOpp = false): array
{
    $out = [];
    $vusOpp = [];
    $vusNom = [];
    try {
        $rows = $pdo->query(
            "SELECT * FROM crm_cd_opportunities
              WHERE kind = 'avail' AND on_landing = 1 AND archived = 0 ORDER BY position"
        )->fetchAll();
        foreach ($rows as $o) {
            $nom = fl_opp_nom($o);
            if ($nom === '') continue;
            $vusOpp[(int) $o['id']] = true;
            $vusNom[mb_strtolower($nom)] = true;
            $cpO = trim((string) ($o['postal_code'] ?? ''));
            if ($cpO === '') {
                try {
                    $q = $pdo->prepare('SELECT crm_loc_code_postal FROM crm_loc WHERE crm_loc_opp_id = ? AND crm_loc_code_postal <> "" LIMIT 1');
                    $q->execute([(int) $o['id']]);
                    $cpO = (string) ($q->fetchColumn() ?: '');
                } catch (Throwable $e) { /* sans dossier d'implantation */ }
            }
            $out[] = fl_lieu_province($cpO, $nom) + [
                'name' => $nom,
                // Le nom reste tel quel (c'est la valeur renvoyée par le
                // formulaire) ; seule l'échéance, du texte libre, se traduit.
                'meta' => trim(trim((string) ($o['surface'] ?? '')) . ' · ' . fl_tx(trim((string) ($o['completion'] ?? '')), fl_req_lang()), ' ·'),
                // coordonnées pour la carte (null tant qu'elles ne sont pas renseignées)
                'lat' => isset($o['lat']) && $o['lat'] !== null ? (float) $o['lat'] : null,
                'lng' => isset($o['lng']) && $o['lng'] !== null ? (float) $o['lng'] : null,
            ] + ($avecOpp ? ['oppId' => (int) $o['id']] : []);
        }
    } catch (Throwable $e) { /* table absente : on continue avec les implantations */ }

    try {
        $rows = $pdo->query(
            "SELECT crm_loc_nom, crm_loc_ville, crm_loc_code_postal, crm_loc_adresse,
                    crm_loc_latitude, crm_loc_longitude, crm_loc_opp_id
               FROM crm_loc
              WHERE LOWER(crm_loc_statut) = 'prospect'
              ORDER BY crm_loc_ville, crm_loc_code"
        )->fetchAll();
        foreach ($rows as $r) {
            // Déjà publiée depuis l'écran « Emplacements » : une seule entrée.
            if ($r['crm_loc_opp_id'] !== null && isset($vusOpp[(int) $r['crm_loc_opp_id']])) continue;
            $ville = trim((string) ($r['crm_loc_ville'] ?? ''));
            $lieu = trim((string) ($r['crm_loc_nom'] ?? ''));
            $cp = trim((string) ($r['crm_loc_code_postal'] ?? ''));
            $nom = $ville !== '' && $lieu !== '' && $lieu !== $ville ? $ville . ' — ' . $lieu : ($ville !== '' ? $ville : $lieu);
            if ($nom === '' || isset($vusNom[mb_strtolower($nom)])) continue;
            $vusNom[mb_strtolower($nom)] = true;
            $out[] = fl_lieu_province($cp, $nom) + [
                'name' => $nom,
                'meta' => trim((string) ($r['crm_loc_adresse'] ?? '')) ?: $cp,
                'lat' => $r['crm_loc_latitude'] !== null ? (float) $r['crm_loc_latitude'] : null,
                'lng' => $r['crm_loc_longitude'] !== null ? (float) $r['crm_loc_longitude'] : null,
            ] + ($avecOpp ? ['oppId' => $r['crm_loc_opp_id'] !== null ? (int) $r['crm_loc_opp_id'] : null] : []);
        }
    } catch (Throwable $e) { /* table absente : la liste garde les opportunités */ }
    return $out;
}

/**
 * Diapositives du carrousel « En images » (crm_fl_photos, gérées depuis le CRM).
 * Retourne [] si la table n'existe pas encore — la landing garde sa liste de secours.
 */
/** La table du carrousel existe-t-elle (migration importée) ? */
function landing_table_ready(string $table): bool
{
    try {
        db()->query('SELECT 1 FROM `' . $table . '` LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function landing_photos(PDO $pdo): array
{
    try {
        $rows = $pdo->query(
            'SELECT src, tint, img_w, title_fr, sub_fr, title_nl, sub_nl
               FROM crm_fl_photos WHERE active = 1 ORDER BY position, id'
        )->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    return array_map(fn($r) => [
        'src' => (string) $r['src'], 'tint' => (string) ($r['tint'] ?? ''), 'w' => (string) ($r['img_w'] ?? ''),
        'fr' => (string) $r['title_fr'], 'sfr' => (string) ($r['sub_fr'] ?? ''),
        'nl' => (string) ($r['title_nl'] ?? ''), 'snl' => (string) ($r['sub_nl'] ?? ''),
    ], $rows);
}

/**
 * Vidéos du carrousel « En vidéo » (crm_fl_videos, gérées depuis le CRM, 5 max).
 * Retourne [] si la table n'existe pas encore — la landing garde sa liste de secours.
 */
function landing_videos(PDO $pdo): array
{
    try {
        // SELECT * : la colonne « portrait » peut manquer tant que la
        // migration landing-videos-portrait.sql n'est pas importée.
        $rows = $pdo->query(
            'SELECT * FROM crm_fl_videos WHERE active = 1 ORDER BY position, id LIMIT 5'
        )->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    return array_map(fn($r) => [
        'url' => (string) ($r['url'] ?? ''),
        'fr' => (string) $r['title_fr'], 'sfr' => (string) ($r['sub_fr'] ?? ''),
        'nl' => (string) ($r['title_nl'] ?? ''), 'snl' => (string) ($r['sub_nl'] ?? ''),
        'portrait' => (bool) ($r['portrait'] ?? 0),
    ], $rows);
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^.*/api#', '', $path);
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET' && $path === '/zones') {
    fl_retenir_url_api(db());
    out(['zones' => landing_zones(db())]);
}
/**
 * Carte du réseau : les magasins ouverts et les emplacements en recherche.
 *
 * Deux familles, une seule requête, et seulement ce que le CRM a choisi de
 * publier (« Sur le site ») et su géolocaliser — un point sans coordonnées ne
 * se place nulle part, l'omettre vaut mieux que le poser au hasard.
 */
/**
 * Auto-diagnostic de la carte (`/map?diag=1`).
 *
 * Une carte vide peut l'être pour cinq raisons — table absente, aucune ligne,
 * statut hors périmètre, adresse jamais géocodée, appels réseau interdits par
 * l'hébergeur. De l'extérieur elles se ressemblent toutes. Cette réponse les
 * distingue en un coup d'œil : uniquement des compteurs, aucune adresse ni
 * nom de client.
 */
function landing_map_diag(PDO $pdo): array
{
    $d = ['reseau' => [
        'curl' => function_exists('curl_init'),
        'allow_url_fopen' => (bool) ini_get('allow_url_fopen'),
    ]];
    // Un appel réel : c'est la seule preuve qui vaille.
    $t = microtime(true);
    $essai = fl_http_get('https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=be&q=' . rawurlencode('1000 Bruxelles, Belgique'));
    $d['reseau']['appel_test'] = $essai !== null ? 'ok' : 'échec';
    $d['reseau']['ms'] = (int) ((microtime(true) - $t) * 1000);

    foreach (['shops', 'atelier_db.shops'] as $t2) {
        try {
            $n = (int) $pdo->query('SELECT COUNT(*) FROM ' . $t2)->fetchColumn();
            $cols = [];
            foreach ($pdo->query('SHOW COLUMNS FROM ' . $t2) as $c) $cols[] = strtolower((string) $c['Field']);
            $d['shops'] = ['table' => $t2, 'lignes' => $n, 'colonnes' => $cols];
            break;
        } catch (Throwable $e) { /* table absente ici */ }
    }
    if (!isset($d['shops'])) $d['shops'] = ['table' => null];

    try {
        $st = $pdo->query('SELECT crm_loc_statut s, COUNT(*) n,
                                  SUM(crm_loc_code_postal IS NULL OR crm_loc_code_postal = "") sans_cp
                             FROM crm_loc GROUP BY crm_loc_statut');
        $d['crm_loc'] = [];
        foreach ($st as $r) $d['crm_loc'][(string) $r['s']] = ['lignes' => (int) $r['n'], 'sans_code_postal' => (int) $r['sans_cp']];
    } catch (Throwable $e) { $d['crm_loc'] = 'table absente'; }

    try {
        $d['cache_geo'] = [
            'total' => (int) $pdo->query('SELECT COUNT(*) FROM crm_fl_geo_cache')->fetchColumn(),
            'resolus' => (int) $pdo->query('SELECT COUNT(*) FROM crm_fl_geo_cache WHERE ok = 1')->fetchColumn(),
        ];
    } catch (Throwable $e) { $d['cache_geo'] = 'cache absent'; }

    try {
        $d['emplacements_publies'] = (int) $pdo->query('SELECT COUNT(*) FROM crm_cd_opportunities WHERE on_landing = 1 AND archived = 0')->fetchColumn();
    } catch (Throwable $e) { $d['emplacements_publies'] = 'colonne absente'; }
    return $d;
}

if ($method === 'GET' && $path === '/map') {
    // Les deux sources sont indépendantes : un CRM sans colonnes de coordonnées
    // ne doit pas effacer les magasins ouverts de la carte, et l'inverse non
    // plus. Chacune échoue pour son compte, en rendant une liste vide.
    try {
        $rows = db()->query(
            "SELECT id, city, spot, surface, completion, kind, lat, lng
               FROM crm_cd_opportunities
              WHERE on_landing = 1 AND archived = 0
                AND lat IS NOT NULL AND lng IS NOT NULL
              ORDER BY city, position"
        )->fetchAll();
    } catch (Throwable $e) { $rows = []; }

    // Budget d'appels de géocodage pour CETTE visite, partagé par les sources :
    // une page qui découvre trente adresses d'un coup n'attendra pas trente
    // secondes, elle en résoudra quelques-unes et le cache fera le reste.
    $budget = 4;
    $points = [];
    // Le réseau ouvert vit dans sa propre table (atelier_db.shops), tenue hors
    // du CRM : c'est elle qui fait foi pour « nos magasins ». On la lit telle
    // qu'elle est — noms de colonnes détectés, table absente tolérée — plutôt
    // que d'exiger qu'elle ressemble à ce que le CRM attendrait.
    $magasins = landing_shops(db(), $budget);
    foreach ($magasins as $s) $points[] = $s;
    // Villes déjà tenues par `shops` : une implantation « ouvert » qui y
    // correspond ferait doublon avec le magasin réellement en activité.
    $villesOuvertes = [];
    foreach ($magasins as $s) $villesOuvertes[mb_strtolower(trim((string) $s['ville']))] = true;

    // Les autres punaises viennent des implantations du CRM : c'est leur statut
    // (crm_loc_statut) qui donne la couleur — prospect, bail signé, travaux.
    $vusOpp = [];
    foreach (landing_implantations(db(), $budget) as $i) {
        if ($i['famille'] === 'ouvert' && isset($villesOuvertes[mb_strtolower(trim((string) $i['ville']))])) continue;
        if ($i['oppId'] !== null) $vusOpp[$i['oppId']] = true;
        unset($i['oppId'], $i['cle']);
        $points[] = $i;
    }

    foreach ($rows as $r) {
        // Emplacement publié depuis l'écran « Emplacements » et sans fiche
        // d'implantation : sinon la même ville porterait deux punaises.
        if (isset($vusOpp[(int) $r['id']])) continue;
        $kind = (string) ($r['kind'] ?? '');
        // « Bail signé » et « travaux » sont des magasins à venir : ils ont leur
        // place sur la carte du réseau, mais pas la même couleur qu'un magasin
        // qui ouvre ses portes aujourd'hui.
        // Les magasins OUVERTS ne viennent pas d'ici : ils vivent dans `shops`.
        // Un emplacement du CRM est soit une ouverture engagée, soit une
        // recherche en cours.
        // Un magasin en activité a déjà sa punaise par `shops` (le Cockpit) : pas une seconde.
        if ($kind === 'open') continue;
        $famille = ($kind === 'signed' || $kind === 'works') ? 'bientot' : 'recherche';
        $points[] = [
            'ville' => trim((string) $r['city']),
            'lieu' => trim((string) ($r['spot'] ?? '')),
            'meta' => trim(trim((string) ($r['surface'] ?? '')) . ' · ' . fl_tx(trim((string) ($r['completion'] ?? '')), fl_req_lang()), ' ·'),
            'famille' => $famille,
            'lat' => (float) $r['lat'], 'lng' => (float) $r['lng'],
        ];
    }
    if (!empty($_GET['diag'])) out(['points' => count($points), 'diag' => landing_map_diag(db())]);
    out(['points' => $points, 'ready' => true]);
}
if ($method === 'GET' && $path === '/photos') {
    // ready=false tant que la migration landing-photos.sql n'est pas importée :
    // le site garde alors ses visuels de secours au lieu d'une section vide.
    $lg = fl_req_lang();
    $photos = array_map(fn ($ph) => fl_fill_lang($ph, [['fr', 'nl', 'en'], ['sfr', 'snl', 'sen']], $lg), landing_photos(db()));
    out(['photos' => $photos, 'ready' => landing_table_ready('crm_fl_photos')]);
}
if ($method === 'GET' && $path === '/videos') {
    $lg = fl_req_lang();
    $videos = array_map(fn ($v) => fl_fill_lang($v, [['fr', 'nl', 'en'], ['sfr', 'snl', 'sen']], $lg), landing_videos(db()));
    out(['videos' => $videos, 'ready' => landing_table_ready('crm_fl_videos')]);
}
if ($method === 'GET' && $path === '/content') {
    // offre / chiffres clés / équipe édités dans le CRM (crm_settings, JSON) ;
    // null = rien d'enregistré, le site garde ses contenus par défaut.
    $dec = function (string $key) {
        $v = setting($key);
        $d = $v !== null ? json_decode($v, true) : null;
        return is_array($d) ? $d : null;
    };
    $offer = $dec('landing_offer');
    $numbers = $dec('landing_numbers');
    $team = $dec('landing_team');
    // Anglais (et néerlandais laissé vide) : déduits du français saisi dans le CRM.
    $lg = fl_req_lang();
    if ($lg !== 'fr') {
        if (is_array($offer)) {
            $offer = array_map(fn ($c) => is_array($c) ? fl_fill_lang($c, [['t', 'tNl', 'tEn'], ['b', 'bNl', 'bEn'], ['label', 'labelNl', 'labelEn']], $lg) : $c, $offer);
        }
        if (is_array($numbers)) {
            $numbers = fl_fill_lang($numbers, [['note', 'noteNl', 'noteEn']], $lg);
            if (isset($numbers['items']) && is_array($numbers['items'])) {
                $numbers['items'] = array_map(fn ($n) => is_array($n) ? fl_fill_lang($n, [['suffix', 'suffixNl', 'suffixEn'], ['label', 'labelNl', 'labelEn']], $lg) : $n, $numbers['items']);
            }
        }
        if (is_array($team)) {
            $team = array_map(function ($g) use ($lg) {
                if (!is_array($g)) return $g;
                $g = fl_fill_lang($g, [['label', 'labelNl', 'labelEn']], $lg);
                if (isset($g['members']) && is_array($g['members'])) {
                    $g['members'] = array_map(fn ($m) => is_array($m) ? fl_fill_lang($m, [['role', 'roleNl', 'roleEn']], $lg) : $m, $g['members']);
                }
                return $g;
            }, $team);
        }
    }
    out(['offer' => $offer, 'numbers' => $numbers, 'team' => $team]);
}

/* =========================================================================
 * Formulaires Facebook / Instagram (Meta Lead Ads) → candidats du CRM.
 *
 * Meta prévient par WEBHOOK (POST /meta/leads) qu'un formulaire vient d'être
 * rempli ; le webhook ne porte qu'un identifiant. On lit alors le lead par la
 * Graph API (jeton de la Page, réglé dans le CRM → Intégrations) et il suit
 * EXACTEMENT le chemin d'une demande de la page franchise
 * (fl_enregistrer_lead) : fiche CRM, compte espace candidat, langue du
 * formulaire, accusé de réception, notification à l'équipe.
 *
 * Garde-fous :
 *  · signature X-Hub-Signature-256 vérifiée avec le secret de l'application
 *    — un POST qui ne vient pas de Meta est refusé ;
 *  · un lead n'est créé qu'UNE fois (crm_fl_meta_leads, clé = id du lead), même
 *    si Meta renvoie le webhook ou si le rattrapage le revoit ;
 *  · rattrapage (POST /meta/sync, jeton du cron du CRM) : relit les leads des
 *    derniers jours, au cas où un webhook se serait perdu ;
 *  · tout est journalisé (reçu, créé, déjà suivi, erreur et sa raison) :
 *    le CRM l'affiche dans Paramètres → Intégrations.
 * ========================================================================= */

/**
 * L'adresse publique de cette API, retenue pour le CRM (il en propose l'URL de
 * rappel à donner à Meta). Seulement d'une requête en https adressée à un NOM
 * de domaine : la sonde de production interroge https://185.180.206.46/… et
 * écrasait l'adresse par une IP que Meta refuse ; un appel local (localhost,
 * http) faisait de même. Le CRM fige de toute façon l'adresse au « Connecter
 * et tester » réussi — ceci n'est qu'une proposition.
 */
function fl_retenir_url_api(PDO $pdo): void
{
    $chemin = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    if (!preg_match('#^(.*?/api)(/|$)#', $chemin, $m)) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    if (!$https) return;
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
    // Nom d'hôte sans le port : « [2001:db8::1]:8443 » → « 2001:db8::1 »,
    // « franchise.atelierby.be:443 » → « franchise.atelierby.be ».
    $nu = preg_match('/^\[([^\]]*)\](:\d+)?$/', $host, $h) ? $h[1] : (string) preg_replace('/:\d+$/', '', $host);
    if ($nu === '' || filter_var($nu, FILTER_VALIDATE_IP) !== false
        || $nu === 'localhost' || str_ends_with($nu, '.localhost')
        // Un vrai nom DNS : au moins deux étiquettes (« intranet » seul ne
        // se résout pas depuis chez Meta), rien d'autre que lettres, chiffres, tirets.
        || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $nu)) return;
    $url = 'https://' . $host . $m[1];
    if (setting('franchise_api_url') === $url) return;
    try {
        $pdo->prepare('INSERT INTO crm_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')
            ->execute(['franchise_api_url', $url]);
    } catch (Throwable $e) { /* sans gravité */ }
}

function fl_setting_put(PDO $pdo, string $k, string $v): void
{
    try {
        $pdo->prepare('INSERT INTO crm_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')->execute([$k, $v]);
    } catch (Throwable $e) { error_log("setting $k: " . $e->getMessage()); }
}

/* ---- Connexion Meta partagée avec Social (Marketing) ----
 * La table commune erp_cles est le point de rencontre : Social y inscrit l'adresse de son webhook
 * (meta_relais_social), l'API franchise y note le résultat du dernier relais (meta_relais_dernier, affiché
 * dans le CRM). Indépendance (7 nov. 2026) : l'API franchise ne lit plus la table des formulaires de Social —
 * elle lui relaie tout lead d'un formulaire que le CRM n'a PAS validé (crm_settings.meta_forms), et Social
 * répond quels formulaires sont les siens (`formulaires`), retenus dans crm_settings.meta_forms_social. */
function fl_meta_connexion(PDO $pdo, string $cle): string
{
    return trim((string) (cles_lire($pdo, 'meta_' . $cle) ?? ''));
}
/** Les formulaires validés par le CRM (réglage meta_forms) : id → réglage. */
function fl_forms_valides(): array
{
    $r = json_decode((string) setting('meta_forms'), true);
    return is_array($r) ? $r : [];
}
/** Les formulaires que Social a dits siens (appris de ses réponses au relais). */
function fl_forms_social(): array
{
    $l = json_decode((string) setting('meta_forms_social'), true);
    return is_array($l) ? array_values(array_filter(array_map('strval', $l), static fn ($x) => $x !== '')) : [];
}
/** Un formulaire de prospects de Social ? Jamais s'il est validé par le CRM. */
function fl_form_social(PDO $pdo, string $formId): bool
{
    if ($formId === '' || isset(fl_forms_valides()[$formId])) return false;
    return in_array($formId, fl_forms_social(), true);
}
/**
 * Demande à Social la liste de ses formulaires de prospects (GET …/integration/formulaires, jeton de service
 * de erp_cles), au plus une fois par heure ; retenue dans meta_forms_social. Social muet : la dernière liste.
 */
function fl_forms_social_sync(PDO $pdo): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    if ((int) setting('meta_forms_social_le') > time() - 3600) return;
    $url = fl_meta_connexion($pdo, 'relais_social');
    if (!preg_match('#^(https?://.+)/webhook$#i', $url, $m)) return;
    fl_setting_put($pdo, 'meta_forms_social_le', (string) time());
    $ch = curl_init($m[1] . '/integration/formulaires');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-Service-Token: ' . cles_jeton_service($pdo)]]);
    $rep = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $d = is_string($rep) ? json_decode($rep, true) : null;
    if ($code === 200 && is_array($d) && is_array($d['formulaires'] ?? null)) fl_forms_social_retenir($pdo, $d['formulaires']);
    elseif ($code !== 200) error_log("meta formulaires de Social : HTTP $code");
}
/** Retient les formulaires que Social a dits siens (500 au plus, les derniers appris en tête). */
function fl_forms_social_retenir(PDO $pdo, array $ids): void
{
    $ids = array_values(array_filter(array_map(static fn ($x) => preg_replace('/\D/', '', (string) $x), $ids), static fn ($x) => $x !== ''));
    if (!$ids) return;
    $l = array_values(array_unique(array_merge($ids, fl_forms_social())));
    fl_setting_put($pdo, 'meta_forms_social', (string) json_encode(array_slice($l, 0, 500)));
}
/**
 * Relaie un webhook Meta à Social & Ads : le corps TEL QUEL avec la signature
 * de Meta — Social & Ads la vérifie avec la même clé secrète (la connexion
 * partagée). Ses formulaires et les autres champs ne sont plus traités ici.
 * Le serveur s'appelle lui-même (même machine) : si l'adresse publique ne
 * répond pas (NAT en épingle, comme pour le Cockpit), on repasse par
 * 127.0.0.1 — en-tête Host d'origine en http, résolution forcée en https
 * (certificat toujours vérifié).
 */
function fl_meta_relayer(PDO $pdo, string $brut, string $sig): ?array
{
    $url = fl_meta_connexion($pdo, 'relais_social');
    if ($url === '' || !preg_match('#^https?://#i', $url)) return null;
    $essai = function (string $u, array $entetes = [], array $opts = []) use ($brut, $sig): array {
        $ch = curl_init($u);
        curl_setopt_array($ch, $opts + [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $brut, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'X-Hub-Signature-256: ' . $sig], $entetes)]);
        $rep = curl_exec($ch);
        $r = [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), curl_error($ch), is_string($rep) ? mb_substr($rep, 0, 20000) : ''];
        curl_close($ch);
        return $r;
    };
    [$code, $err, $rep] = $essai($url);
    $p = parse_url($url);
    $hote = strtolower((string) ($p['host'] ?? ''));
    if ($code === 0 && $hote !== '' && !in_array($hote, ['127.0.0.1', 'localhost'], true)) {
        $https = strtolower((string) ($p['scheme'] ?? '')) === 'https';
        $port = (int) ($p['port'] ?? ($https ? 443 : 80));
        [$code, $err, $rep] = $https
            ? $essai($url, [], [CURLOPT_RESOLVE => ["$hote:$port:127.0.0.1"]])
            : $essai((string) preg_replace('#^http://[^/]+#i', 'http://127.0.0.1:' . $port, $url), ['Host: ' . $hote . (isset($p['port']) ? ':' . $port : '')]);
    }
    $ok = $code >= 200 && $code < 300;
    $erreur = $ok ? '' : ($code === 0 ? ($err !== '' ? $err : 'injoignable')
        : ($code === 401 || $code === 403 ? 'signature refusée — la clé secrète gardée par Social & Ads diffère de celle du CRM' : "HTTP $code " . mb_substr(trim($rep), 0, 160)));
    if (!$ok) error_log("meta relais social ($url): $erreur");
    try {
        cles_ecrire($pdo, 'meta_relais_dernier', (string) json_encode(['at' => date('Y-m-d H:i:s'), 'ok' => $ok, 'code' => $code, 'erreur' => mb_substr($erreur, 0, 200)], JSON_UNESCAPED_UNICODE), 'API franchise');
    } catch (Throwable $e) { /* le journal du serveur garde la trace */ }
    if (!$ok) return null;
    $d = json_decode($rep, true);
    $siens = is_array($d) && is_array($d['formulaires'] ?? null) ? array_map('strval', $d['formulaires']) : [];
    fl_forms_social_retenir($pdo, $siens);
    return $siens;
}

/**
 * Incrémente un compteur de crm_settings (state_rev, state_seen), créé à 1
 * s'il n'existe pas encore — même écriture que crm_bump_state_rev côté CRM.
 * Best-effort : la candidature est déjà enregistrée.
 */
function fl_bump(PDO $pdo, string $cle): void
{
    try {
        $pdo->prepare("INSERT INTO crm_settings (skey, svalue) VALUES (?, '1')
                       ON DUPLICATE KEY UPDATE svalue = CAST(svalue AS UNSIGNED) + 1")->execute([$cle]);
    } catch (Throwable $e) { error_log("bump $cle: " . $e->getMessage()); }
}

function fl_meta_ensure(PDO $pdo): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS crm_fl_meta_leads (
            leadgen_id    VARCHAR(40)  NOT NULL PRIMARY KEY,
            status        VARCHAR(20)  NOT NULL DEFAULT \'recu\',
            via           VARCHAR(10)  NOT NULL DEFAULT \'webhook\',
            form_id       VARCHAR(40)  NULL,
            form_name     VARCHAR(255) NULL,
            campaign_name VARCHAR(255) NULL,
            ad_name       VARCHAR(255) NULL,
            platform      VARCHAR(20)  NULL,
            name          VARCHAR(200) NULL,
            email         VARCHAR(190) NULL,
            phone         VARCHAR(40)  NULL,
            error         TEXT         NULL,
            created_time  DATETIME     NULL,
            received_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            locked_at     DATETIME     NULL,
            processed_at  DATETIME     NULL,
            INDEX idx_fl_meta_received (received_at),
            INDEX idx_fl_meta_statut (status, form_id),
            INDEX idx_fl_meta_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { error_log('crm_fl_meta_leads: ' . $e->getMessage()); }
    // Colonnes venues après la première mise en service :
    //  · phone : un lead SANS e-mail ne devient pas une fiche ; son téléphone
    //    est alors la seule façon de le rappeler — il doit se lire au journal ;
    //  · locked_at : heure de la prise du verrou. Sans elle, le délai de reprise
    //    d'un traitement interrompu se comptait depuis la RÉCEPTION : un lead
    //    reçu il y a trois jours et repris par le rattrapage était aussitôt
    //    « périmé », donc repris une seconde fois en parallèle ;
    //  · reponses : TOUTES les réponses du lead (JSON [{label, valeur}],
    //    meta_lead_reponses) — l'écran Leads les montre pour chaque lead, même
    //    sans fiche, et les exporte. NULL = pas encore lues (lead d'avant) ;
    //  · lecteur_v : version de meta_lead_coord qui a lu le lead — un « sans
    //    e-mail » lu par une version plus ancienne est relu (META_LECTEUR_V) ;
    //  · brut : le lead tel que Meta (ou le fichier) l'a rendu, gardé le temps
    //    que son formulaire soit validé (statut « attente ») — il devient une
    //    fiche sans relire Meta (plus de 90 jours, application bloquée…).
    //    Vidé dès qu'il est traité.
    foreach (['phone' => 'VARCHAR(40) NULL', 'locked_at' => 'DATETIME NULL', 'reponses' => 'MEDIUMTEXT NULL', 'lecteur_v' => 'TINYINT UNSIGNED NULL', 'brut' => 'MEDIUMTEXT NULL'] as $col => $def) {
        try {
            if (!$pdo->query("SHOW COLUMNS FROM crm_fl_meta_leads LIKE '$col'")->fetch()) {
                $pdo->exec("ALTER TABLE crm_fl_meta_leads ADD COLUMN $col $def");
            }
        } catch (Throwable $e) { error_log("crm_fl_meta_leads.$col: " . $e->getMessage()); }
    }
    // Reprise unique : la source d'une fiche Meta valait « Facebook — <nom du
    // formulaire> ». L'Analyse groupe la provenance par libellé EXACT : chaque
    // formulaire y faisait une provenance de plus. Le formulaire est déjà dans
    // la note et dans le journal ; la source redevient « Facebook » ou
    // « Instagram ». Fiches existantes modifiées ⇒ state_rev avance, sinon un
    // onglet CRM ouvert réécrirait l'ancien libellé à sa prochaine sauvegarde.
    if (setting('meta_source_cleaned') === null) {
        try {
            $n = 0;
            foreach (['Facebook', 'Instagram'] as $pf) {
                $st = $pdo->prepare('UPDATE crm_candidates SET source = ? WHERE source LIKE ?');
                $st->execute([$pf, $pf . ' — %']);
                $n += $st->rowCount();
            }
            fl_setting_put($pdo, 'meta_source_cleaned', '1');
            if ($n > 0) fl_bump($pdo, 'state_rev');
        } catch (Throwable $e) { error_log('meta source: ' . $e->getMessage()); }
    }
    // La campagne Meta d'une campagne du CRM : c'est par elle qu'un lead se
    // rattache sans dépendre d'un nom qu'on renommerait d'un côté seulement.
    try {
        if (!$pdo->query("SHOW COLUMNS FROM crm_campaigns LIKE 'meta_campaign_id'")->fetch()) {
            $pdo->exec('ALTER TABLE crm_campaigns ADD COLUMN meta_campaign_id VARCHAR(40) NULL');
        }
    } catch (Throwable $e) { /* table des campagnes absente : rattachement ignoré */ }
}

/**
 * La campagne du CRM d'un lead : par l'id Meta, sinon par le nom (et l'id
 * Meta est alors retenu), sinon créée — coût à 0, à compléter dans
 * Paramètres → Campagnes : le coût par lead de l'Analyse en dépend.
 */
function fl_meta_campagne(PDO $pdo, string $metaId, string $nom, string $plateforme): ?int
{
    if ($metaId === '' && $nom === '') return null;
    try {
        if ($metaId !== '') {
            $st = $pdo->prepare('SELECT id FROM crm_campaigns WHERE archived = 0 AND meta_campaign_id = ? LIMIT 1');
            $st->execute([$metaId]);
            $id = $st->fetchColumn();
            if ($id) return (int) $id;
        }
        if ($nom !== '') {
            $st = $pdo->prepare('SELECT id FROM crm_campaigns WHERE archived = 0 AND LOWER(TRIM(name)) = ? LIMIT 1');
            $st->execute([mb_strtolower(trim($nom))]);
            $id = $st->fetchColumn();
            if ($id) {
                if ($metaId !== '') $pdo->prepare('UPDATE crm_campaigns SET meta_campaign_id = ? WHERE id = ? AND meta_campaign_id IS NULL')->execute([$metaId, (int) $id]);
                return (int) $id;
            }
            $pos = (int) $pdo->query('SELECT COALESCE(MAX(position),0)+1 FROM crm_campaigns')->fetchColumn();
            $pdo->prepare('INSERT INTO crm_campaigns (position,name,ctype,platform,spend,created_by,meta_campaign_id) VALUES (?,?,?,?,0,?,?)')
                ->execute([$pos, mb_substr($nom, 0, 160), 'Acquisition', $plateforme, 'Facebook Lead Ads', $metaId !== '' ? $metaId : null]);
            return (int) $pdo->lastInsertId();
        }
    } catch (Throwable $e) { error_log('meta campagne: ' . $e->getMessage()); }
    return null;
}

/**
 * Les magasins d'une campagne du CRM (Paramètres → Campagnes,
 * crm_campaign_emplacements), au format de landing_zones($pdo, true) pour
 * passer par fl_meta_zone(). Publiés sur la page ou non : c'est la campagne
 * qui les désigne. Un emplacement archivé n'accueille plus personne ; son nom
 * est gardé à part pour le dire en note : « pris » s'il a été attribué à un
 * candidat retenu (assigned_candidate_id), « archives » sinon — archivé à la
 * main, projet abandonné : la note ne doit pas inventer un retenu.
 * Table absente (elle appartient au CRM) : aucun magasin.
 *
 * @return array{libres: list<array{name: string, oppId: int}>, pris: list<string>, archives: list<string>}
 */
function fl_meta_campagne_lieux(PDO $pdo, ?int $campId): array
{
    $out = ['libres' => [], 'pris' => [], 'archives' => []];
    if (!$campId) return $out;
    // assigned_candidate_id est posé par le CRM (« Retenir ») : sans elle, la
    // même lecture sans attribution — tout archivé est alors « archivé ».
    foreach ([', o.assigned_candidate_id', ''] as $attrib) {
        try {
            $st = $pdo->prepare("SELECT o.id, o.city, o.spot, o.archived$attrib
                                   FROM crm_campaign_emplacements ce
                                   JOIN crm_cd_opportunities o ON o.id = ce.emplacement_id
                                  WHERE ce.campaign_id = ?
                                  ORDER BY o.position, o.id");
            $st->execute([$campId]);
            $rows = $st->fetchAll();
        } catch (Throwable $e) { continue; /* colonne, ou magasins des campagnes, pas encore créés par le CRM */ }
        foreach ($rows as $o) {
            $nom = fl_opp_nom($o);
            if ($nom === '') continue;
            if ((int) $o['archived'] !== 1) $out['libres'][] = ['name' => $nom, 'oppId' => (int) $o['id']];
            elseif (!empty($o['assigned_candidate_id'])) $out['pris'][] = $nom;
            else $out['archives'][] = $nom;
        }
        break;
    }
    return $out;
}

/**
 * L'emplacement publié que désigne une réponse libre, ou null. Une réponse
 * n'est retenue que si elle désigne UN SEUL emplacement : « Namur » face à
 * « Namur — Centre » et « Namur — Jambes » reste à trancher par l'équipe (la
 * réponse est dans la note). Trois règles, de la plus sûre à la plus large —
 * nom complet, ville (la partie avant « — »), début du nom — et la première
 * qui trouve quelque chose décide : un ex aequo n'est pas repêché par la
 * suivante, plus large encore.
 *
 * @param list<array{name: string, oppId?: int|null}> $zones landing_zones()
 */
function fl_meta_zone(array $zones, string $reponse): ?array
{
    // Casse, espaces, tirets et « _ » (Meta rend parfois une option de liste
    // sous sa clé : « namur_—_centre ») ne départagent rien.
    $norm = fn (string $s): string => trim((string) preg_replace(['/\s*[—–-]\s*/u', '/\s+/u'], [' - ', ' '], str_replace('_', ' ', mb_strtolower($s))));
    $r = $norm($reponse);
    if ($r === '') return null;
    $regles = [
        fn (array $z): bool => $norm((string) $z['name']) === $r,
        fn (array $z): bool => $norm(explode(' — ', (string) $z['name'], 2)[0]) === $r,
        // Trois lettres au moins (« N » n'est pas une réponse), et un MOT
        // entier : « Ath » ne désigne pas « Athus — Centre », ce sont deux
        // villes — et l'opp_id posé ferait du lead un candidat d'Athus.
        fn (array $z): bool => mb_strlen($r) >= 3 && preg_match('/^' . preg_quote($r, '/') . '(?=$|[ -])/u', $norm((string) $z['name'])) === 1,
    ];
    foreach ($regles as $regle) {
        $t = array_values(array_filter($zones, $regle));
        if ($t) return count($t) === 1 ? $t[0] : null;
    }
    return null;
}

/**
 * Lead SANS e-mail valide : pas de fiche (l'e-mail est la clé de tout le CRM),
 * mais pas de lead perdu non plus — l'équipe reçoit de quoi le rappeler. Une
 * seule fois : le statut « sans_email » est terminal (jamais repris par le
 * verrou), et ce message n'est envoyé qu'au passage à ce statut.
 *
 * @return string adresses effectivement prévenues ('' = personne)
 */
function fl_meta_alerte_sans_email(array $d): string
{
    if (setting('lead_mail_enabled') === '0' || !smtp_configured()) return '';
    $qui = $d['nom'] !== '' ? $d['nom'] : ($d['phone'] !== '' ? $d['phone'] : 'contact');
    $sujet = "Lead {$d['plateforme']} sans e-mail — $qui à rappeler";
    $corps = "Un formulaire {$d['plateforme']} vient d'arriver SANS adresse e-mail valide : aucune fiche n'a été créée dans le CRM et aucun accusé de réception n'est parti.\n\n"
        . '· Nom : ' . ($d['nom'] !== '' ? $d['nom'] : '—') . "\n"
        . '· Téléphone : ' . ($d['phone'] !== '' ? $d['phone'] : '— (aucun : voir le gestionnaire de prospects de Meta)') . "\n"
        . '· Formulaire : ' . ($d['form'] !== '' ? $d['form'] : '—') . "\n"
        . '· Campagne : ' . ($d['campagne'] !== '' ? $d['campagne'] : '—') . "\n"
        . ($d['annonce'] !== '' ? '· Publicité : ' . $d['annonce'] . "\n" : '')
        . "\nRéponses au formulaire :\n" . ($d['reponses'] ? implode("\n", $d['reponses']) : '—') . "\n\n"
        . "À rappeler, puis à encoder à la main dans le CRM si la demande est sérieuse.\n"
        . "Pour éviter ces cas : rendez la question « E-mail » obligatoire dans le formulaire Meta.";
    $ok = [];
    foreach (array_filter(array_map('trim', explode(',', setting('lead_mail_to') ?: 'franchise@atelierby.be'))) as $addr) {
        $err = null;
        if (smtp_send($addr, $sujet, $corps, $err, [], mail_html_for($corps))) $ok[] = $addr;
        else error_log("meta sans e-mail → $addr : " . ($err ?: 'échec SMTP'));
    }
    return implode(', ', $ok);
}

/**
 * Premier lead d'un formulaire NON VALIDÉ dans le CRM : l'équipe le sait une
 * fois par formulaire (pas une alerte par lead — un formulaire qui ne recrute
 * pas de franchisés, laissé exprès sans validation, ne doit pas inonder la
 * boîte). Rien n'est parti au candidat.
 *
 * @return string adresses effectivement prévenues ('' = personne)
 */
/** Nouvelle candidature à un poste de commercial : l'équipe (« Prévenir à chaque nouveau lead ») reçoit le lien. */
function fl_rc_alerte(PDO $pdo, string $poste, string $nom, int $id, string $plateforme, string $email, string $tel): void
{
    if (setting('lead_mail_enabled') === '0' || !smtp_configured()) return;
    $base = rtrim((string) setting('crm_public_url'), '/');
    $sujet = "[CRM] Candidature commercial — $poste : " . ($nom !== '' ? $nom : 'sans nom');
    $corps = "Une candidature vient d'arriver pour le poste « $poste » (formulaire $plateforme).\n\n"
        . '· Nom : ' . ($nom !== '' ? $nom : '—') . "\n· E-mail : " . ($email !== '' ? $email : '—') . "\n· Téléphone : " . ($tel !== '' ? $tel : '—') . "\n"
        . ($base !== '' ? "\n👉 Ouvrir la candidature : $base/#/commerciaux/$id\n" : "\nCRM → Commerciaux.\n");
    foreach (array_filter(array_map('trim', explode(',', setting('lead_mail_to') ?: 'franchise@atelierby.be'))) as $addr) {
        $err = null;
        if (!smtp_send($addr, $sujet, $corps, $err, [], mail_html_for($corps))) error_log("candidature commercial → $addr : " . ($err ?: 'échec SMTP'));
    }
}

function fl_meta_alerte_formulaire(array $d): string
{
    if (setting('lead_mail_enabled') === '0' || !smtp_configured()) return '';
    $nomForm = $d['form'] !== '' ? "« {$d['form']} »" : "n° {$d['formId']}";
    $sujet = "Formulaire {$d['plateforme']} $nomForm à valider — ses leads attendent";
    $corps = "Un lead vient d'arriver par le formulaire {$d['plateforme']} $nomForm, qui n'est pas validé dans le CRM : "
        . "aucune fiche n'a été créée et aucun e-mail n'est parti au candidat.\n\n"
        . '· Nom : ' . ($d['nom'] !== '' ? $d['nom'] : '—') . "\n"
        . ($d['campagne'] !== '' ? '· Campagne : ' . $d['campagne'] . "\n" : '')
        . "\nS'il recrute des candidats franchisés : CRM → Leads → « Formulaires à valider » → choisissez sa langue et son emplacement, puis « Valider ». "
        . "Ses leads en attente deviennent alors des fiches.\n"
        . "Sinon, laissez-le : ses leads restent au journal de l'écran Leads, sans fiche (vous ne recevrez pas d'autre message pour ce formulaire).";
    $ok = [];
    foreach (array_filter(array_map('trim', explode(',', setting('lead_mail_to') ?: 'franchise@atelierby.be'))) as $addr) {
        $err = null;
        if (smtp_send($addr, $sujet, $corps, $err, [], mail_html_for($corps))) $ok[] = $addr;
        else error_log("meta formulaire non validé → $addr : " . ($err ?: 'échec SMTP'));
    }
    return implode(', ', $ok);
}

/**
 * Lit un lead chez Meta et en fait une candidature. Idempotent : un lead déjà
 * traité (« ok », « existant », « sans_email ») n'est jamais repris ; un lead
 * en erreur est retenté au passage suivant.
 *
 * $silencieux (import de l'historique, « Récupérer les leads des N derniers
 * jours ») : la fiche est créée ou complétée comme d'habitude, mais AUCUN
 * e-mail ne part — ni accusé au candidat, ni notification ou alerte « sans
 * e-mail » à l'équipe — et la note le dit. Un lead d'il y a deux mois qui
 * recevrait aujourd'hui « nous vous rappelons sous 48 h » serait pire que pas
 * de message du tout. Un lead en erreur repris par un import silencieux est
 * traité en silence, lui aussi : c'est l'appel qui décide, pas le lead.
 *
 * Formulaire NON VALIDÉ dans le CRM (écran Leads → « Formulaires à valider »,
 * réglage meta_forms) : pas de fiche — le lead attend au journal (statut
 * « attente », réponses et lead brut gardés) ; fl_meta_attente() le traite
 * une fois le formulaire validé.
 *
 * @return string ok | existant | sans_email | attente | deja | erreur
 */
function fl_meta_traiter(PDO $pdo, string $leadId, string $via, bool $silencieux = false, ?array $fourni = null): string
{
    fl_meta_ensure($pdo);
    $leadId = preg_replace('/[^0-9]/', '', $leadId);
    if ($leadId === '') return 'erreur';
    try {
        $pdo->prepare('INSERT IGNORE INTO crm_fl_meta_leads (leadgen_id, status, via) VALUES (?, \'recu\', ?)')->execute([$leadId, $via]);
        // Verrou : seul l'appel qui fait passer le lead à « en cours » le traite
        // (Meta peut envoyer deux fois le même webhook, à quelques ms d'écart).
        // locked_at = NOW() change TOUJOURS la ligne, donc rowCount dit vrai
        // (un « encours » repris avec le même `via` ne modifiait rien et
        // passait pour « déjà pris ») ; et le délai de reprise d'un traitement
        // interrompu se compte depuis la prise du verrou, pas depuis la
        // réception — sinon un lead reçu il y a trois jours était « périmé »
        // dès sa prise par le rattrapage. « sans_email » n'est jamais repris.
        $st = $pdo->prepare('UPDATE crm_fl_meta_leads SET status = \'encours\', via = ?, locked_at = NOW()
                              WHERE leadgen_id = ?
                                AND (status IN (\'recu\', \'erreur\')
                                     OR (status = \'encours\' AND COALESCE(locked_at, received_at) < NOW() - INTERVAL 10 MINUTE))');
        $st->execute([$via, $leadId]);
        if ($st->rowCount() === 0) return 'deja';
    } catch (Throwable $e) { error_log('meta verrou: ' . $e->getMessage()); return 'erreur'; }

    $fin = function (string $status, array $f = []) use ($pdo, $leadId): string {
        $cols = ['status' => $status, 'processed_at' => date('Y-m-d H:i:s')] + $f;
        $ecrire = function (array $cols) use ($pdo, $leadId): void {
            $set = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($cols)));
            $pdo->prepare("UPDATE crm_fl_meta_leads SET $set WHERE leadgen_id = ?")->execute([...array_values($cols), $leadId]);
        };
        try { $ecrire($cols); }
        catch (Throwable $e) {
            // Colonne « reponses » refusée (droits) : le statut passe quand
            // même — un lead resté « encours » serait repris en double.
            error_log('meta journal: ' . $e->getMessage());
            unset($cols['reponses'], $cols['lecteur_v'], $cols['brut']);
            try { $ecrire($cols); } catch (Throwable $e2) { error_log('meta journal: ' . $e2->getMessage()); }
        }
        return $status;
    };

    $jeton = (string) setting('meta_page_token');
    // `$fourni` : le lead lu dans un FICHIER exporté de Meta (fl_meta_fichier) —
    // plus de 90 jours, l'API ne le rend plus. Même forme que la Graph API
    // (created_time, field_data, form_id, platform, campaign_*, ad_name) : la
    // suite ne fait aucune différence. Champs publicitaires réputés lus.
    if ($fourni !== null) {
        $lead = (array) ($fourni['lead'] ?? []);
        // Lead gardé en attente de validation : ce qu'avait rendu sa lecture
        // chez Meta (champs publicitaires lus ou non). Fichier : réputés lus.
        $pub = (string) ($fourni['pub'] ?? ',fichier');
    } else {
    if ($jeton === '') return $fin('erreur', ['error' => "Jeton de la Page absent (CRM → Paramètres → Intégrations → Facebook)."]);

    // Les champs de la publicité (campagne, annonce) demandent une permission
    // de plus (ads_management, selon la doc Meta) : sans elle, on lit le lead
    // sans eux plutôt que de le perdre. Trois lectures, de la plus riche à la
    // plus sûre — tout · les ID sans les noms · le lead seul : l'ID de la
    // campagne suffit à trouver ses magasins (Paramètres → Campagnes), il
    // n'est sacrifié qu'en dernier, et la note le dit ($pub === '').
    $champs = 'created_time,field_data,custom_disclaimer_responses,form_id,platform,is_organic';
    foreach ([',ad_id,ad_name,campaign_id,campaign_name', ',ad_id,campaign_id', ''] as $pub) {
        $r = meta_graph('GET', $leadId, ['fields' => $champs . $pub], $jeton);
        if ($r['ok']) break;
    }
    if (!$r['ok']) return $fin('erreur', ['error' => mb_substr((string) $r['error'], 0, 2000)]);
    $lead = $r['data'];
    }

    $formId = preg_replace('/[^0-9]/', '', (string) ($lead['form_id'] ?? ''));
    $form = $formId !== '' && $jeton !== '' ? meta_graph('GET', $formId, ['fields' => 'name,locale'], $jeton) : ['ok' => false, 'data' => []];
    $formName = $form['ok'] ? trim((string) ($form['data']['name'] ?? '')) : '';
    // Formulaire supprimé chez Meta (lead de fichier) : son nom tel que le fichier le donne.
    if ($formName === '' && $fourni !== null) $formName = mb_substr(trim((string) ($fourni['form_name'] ?? '')), 0, 255);
    $nomForm = $formName !== '' ? "« $formName »" : "n° $formId";
    // Réglage du formulaire (CRM → Paramètres → Intégrations → Facebook,
    // crm_settings.meta_forms) : les formulaires du client portent le nom de
    // leur ville (« FRANCHISE ANDERLUES ») ; chacun y reçoit un emplacement et
    // une langue. {"<id>": {"lang": "fr"|"nl"|"en"|"", "oppId": int|null}} ;
    // réglage absent, illisible ou formulaire non réglé : rien d'imposé.
    $reglages = json_decode((string) setting('meta_forms'), true);
    $reglage = $formId !== '' && is_array($reglages) && is_array($reglages[$formId] ?? null) ? $reglages[$formId] : [];
    // La langue réglée l'emporte sur la « locale » déclarée chez Meta :
    // plusieurs formulaires en français y sont en en_US, et leurs candidats
    // recevaient leurs e-mails en anglais. '' = suivre Meta.
    $langForm = (string) ($reglage['lang'] ?? '');
    $localeForm = $form['ok'] ? (string) ($form['data']['locale'] ?? '') : (string) ($fourni['form_locale'] ?? '');
    $lang = in_array($langForm, ['fr', 'nl', 'en'], true) ? $langForm : meta_lang($localeForm);
    // L'emplacement du formulaire, relu en base : il doit encore exister et
    // accueillir (non archivé — un emplacement attribué l'est aussi). Libellé
    // de la même fabrique que la liste publiée (fl_opp_nom). Sinon il est
    // ignoré, et la note le dit : le réglage est à revoir.
    $formLieu = null;
    $avisFormulaire = '';
    if (is_numeric($reglage['oppId'] ?? null) && (int) $reglage['oppId'] > 0) {
        try {
            $st = $pdo->prepare('SELECT id, city, spot, archived FROM crm_cd_opportunities WHERE id = ?');
            $st->execute([(int) $reglage['oppId']]);
            $o = $st->fetch();
            $nomLieu = $o ? fl_opp_nom($o) : '';
            if ($o && (int) $o['archived'] === 0 && $nomLieu !== '') $formLieu = ['name' => $nomLieu, 'oppId' => (int) $o['id']];
            else $avisFormulaire = "Formulaire $nomForm relié à un emplacement archivé ou supprimé — emplacement non déduit du formulaire.";
        } catch (Throwable $e) {
            error_log('meta formulaire emplacement: ' . $e->getMessage());
            $avisFormulaire = "Formulaire $nomForm : emplacement illisible (base de données) — emplacement non déduit du formulaire.";
        }
    }
    $plateforme = strtolower((string) ($lead['platform'] ?? '')) === 'ig' ? 'Instagram' : 'Facebook';
    // Date RÉELLE de la demande (« created_time ») : celle de la fiche, de son
    // arrivée et du journal — un lead lu deux mois après coup ne doit pas
    // passer pour « arrivé il y a 3 min ». Convertie par la base
    // (FROM_UNIXTIME) : même fuseau que NOW(), qui date tout le reste ; jamais
    // dans le futur. Absente ou illisible : NOW(), comme avant.
    $tsForm = !empty($lead['created_time']) ? strtotime((string) $lead['created_time']) : false;
    $arrivee = null;
    if ($tsForm !== false && $tsForm > 0) {
        try {
            $st = $pdo->prepare("SELECT DATE_FORMAT(LEAST(FROM_UNIXTIME(CAST(? AS UNSIGNED)), NOW()), '%Y-%m-%d %H:%i:%s')");
            $st->execute([$tsForm]);
            $arrivee = ((string) $st->fetchColumn()) ?: null;
        } catch (Throwable $e) { error_log('meta created_time: ' . $e->getMessage()); }
    }
    $campagne = trim((string) ($lead['campaign_name'] ?? ''));
    $annonce = trim((string) ($lead['ad_name'] ?? ''));

    [$flat, $qa] = meta_lead_fields((array) ($lead['field_data'] ?? []));
    // Champs standard, puis questions personnalisées (« Votre e-mail ») :
    // même lecture que le formulaire de l'écran Leads du CRM (meta_graph.php).
    ['email' => $email, 'emailBrut' => $emailBrut, 'first' => $first, 'last' => $last, 'phone' => $phone, 'ville' => $ville, 'cp' => $cp] = meta_lead_coord($flat);
    $standard = ['email', 'e-mail', 'e_mail', 'work_email', 'adresse_e-mail', 'first_name', 'prénom', 'prenom', 'voornaam', 'last_name', 'nom', 'nom_de_famille', 'achternaam',
        'full_name', 'nom_complet', 'volledige_naam', 'name', 'phone_number', 'phone', 'téléphone', 'telephone', 'work_phone_number', 'gsm'];
    // L'emplacement visé : une question qui en parle, sinon la ville du profil.
    // Le « où » doit OUVRIR une question d'implantation (« où souhaitez-vous… »,
    // « ou voudriez-vous… ») : l'ancien motif `o[uù]_` prenait toute question
    // contenant « ou » (« apport personnel ou financement ? »). « location »
    // doit être un mot : « allocations de chômage ? » n'est pas un lieu.
    $zoneWish = '';
    $zoneExplicite = false;
    $reponses = [];
    foreach ($qa as [$k, $v]) {
        if (in_array($k, $standard, true) || $v === '') continue;
        if (!$zoneExplicite && preg_match('/emplacement|localisation|locatie|(?<![[:alpha:]])location|commune|gemeente|r[ée]gion|ville_souhait|(?:^|_)o[uù]_(?:souhait|voudr|voul|aimer|ouvr|vous_install)/u', $k)) {
            $zoneWish = $v;
            $zoneExplicite = true;
        }
        $reponses[] = meta_question_label($k) . ' : ' . $v;
    }
    if (!$zoneExplicite) $zoneWish = trim($cp . ' ' . $ville);
    // Cases facultatives (consentements) : hors de field_data selon Meta —
    // gardées sur la fiche, c'est la trace de ce que la personne a accepté.
    foreach ((array) ($lead['custom_disclaimer_responses'] ?? []) as $cb) {
        if (!is_array($cb) || empty($cb['checkbox_key'])) continue;
        $reponses[] = 'Case « ' . meta_question_label((string) $cb['checkbox_key']) . ' » : ' . (!empty($cb['is_checked']) ? 'cochée' : 'non cochée');
    }
    $nom = trim($first . ' ' . $last);
    $journal = ['form_id' => $formId ?: null, 'form_name' => $formName !== '' ? mb_substr($formName, 0, 255) : null,
        'campaign_name' => $campagne !== '' ? mb_substr($campagne, 0, 255) : null, 'ad_name' => $annonce !== '' ? mb_substr($annonce, 0, 255) : null,
        'platform' => $plateforme, 'name' => $nom !== '' ? mb_substr($nom, 0, 200) : null, 'email' => $email !== '' ? mb_substr($email, 0, 190) : null,
        // Le téléphone de CHAQUE lead : c'est par lui qu'on rappelle celui qui
        // n'a pas laissé d'e-mail, et il se lit au journal du CRM.
        'phone' => $phone !== '' ? mb_substr($phone, 0, 40) : null,
        // Même fuseau que received_at (CURRENT_TIMESTAMP de la base).
        'created_time' => $arrivee,
        // Toutes ses réponses, pour l'écran Leads (avec ou sans fiche).
        'reponses' => json_encode(meta_lead_reponses($lead), JSON_UNESCAPED_UNICODE), 'lecteur_v' => META_LECTEUR_V];
    // Personne effacée à sa demande (RGPD) : un import silencieux (historique,
    // fichier) ne la recrée pas — la ligne devient une pierre tombale.
    if ($silencieux && $email !== '' && fl_efface($pdo, $email)) {
        return $fin('efface', ['name' => null, 'email' => null, 'phone' => null, 'error' => null]);
    }
    // Formulaire NON VALIDÉ dans le CRM (client, oct. 2026 : « si le
    // formulaire de Meta n'est pas coché, ne pas l'introduire en tant que
    // candidat ») : pas de fiche, pas d'accusé, pas d'alerte « sans e-mail ».
    // Le lead attend au journal avec ses réponses et le lead tel que lu
    // (`brut`) : valider le formulaire le fait passer par ici à nouveau
    // (fl_meta_attente), sans relire Meta. Lead sans n° de formulaire (fichier
    // incomplet) : il ne pourra jamais être validé — traité comme avant.
    $valide = $formId === '' || (is_array($reglages) && is_array($reglages[$formId] ?? null));
    if (!$valide) {
        $premier = true;
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM crm_fl_meta_leads WHERE form_id = ? AND status = 'attente' AND leadgen_id <> ?");
            $st->execute([$formId, $leadId]);
            $premier = (int) $st->fetchColumn() === 0;
        } catch (Throwable $e) { /* compté comme premier : au pire une alerte de plus */ }
        $brut = json_encode(['lead' => $lead, 'form_name' => $formName, 'form_locale' => $localeForm, 'pub' => $pub], JSON_UNESCAPED_UNICODE);
        $texte = "Formulaire $nomForm non validé dans le CRM (Leads → Formulaires à valider) : pas de fiche, aucun e-mail parti. "
            . "Validez-le s'il recrute des candidats franchisés : ce lead deviendra alors une fiche.";
        $fin('attente', $journal + ['error' => $texte, 'brut' => $brut !== false ? $brut : null]);
        // Une alerte par FORMULAIRE, au premier lead qui l'attend — jamais
        // pendant un import silencieux.
        if (!$silencieux && $premier) {
            $prevenus = fl_meta_alerte_formulaire(['plateforme' => $plateforme, 'form' => $formName, 'formId' => $formId, 'nom' => $nom, 'campagne' => $campagne]);
            if ($prevenus !== '') $fin('attente', ['error' => $texte . " Équipe prévenue ($prevenus)."]);
        }
        return 'attente';
    }
    // Formulaire relié à un POSTE (recrutement des commerciaux, client 18 nov. 2026) : le lead devient une
    // candidature à ce poste (CRM → Commerciaux), jamais un candidat franchisé — pas de fiche, pas d'accusé
    // « Dossier reçu ». Un lead sans e-mail y entre aussi (le téléphone suffit pour le rappeler).
    $posteId = (int) ($reglage['poste'] ?? 0);
    if ($posteId > 0) {
        require_once __DIR__ . '/commerciaux_leads.php';
        try {
            $rc = rc_lead_enregistrer($pdo, $posteId, ['nom' => $nom, 'email' => $email, 'telephone' => $phone, 'lang' => $lang,
                'source' => $plateforme, 'formName' => $formName, 'leadgenId' => $leadId, 'reponses' => $reponses, 'arrivee' => $arrivee,
                'par' => 'Formulaire ' . $plateforme]);
        } catch (Throwable $e) {
            error_log('meta poste: ' . $e->getMessage());
            return $fin('erreur', ['error' => 'Candidature au poste non enregistrée (base de données) — retentée au prochain rattrapage.']);
        }
        if ($rc['statut'] === 'poste_absent') {
            $brut = json_encode(['lead' => $lead, 'form_name' => $formName, 'form_locale' => $localeForm, 'pub' => $pub], JSON_UNESCAPED_UNICODE);
            $fin('attente', $journal + ['error' => "Formulaire $nomForm relié à un poste supprimé : choisissez-en un autre (Leads → Formulaires à valider).", 'brut' => $brut !== false ? $brut : null]);
            return 'attente';
        }
        if ($rc['statut'] === 'nouveau' && !$silencieux) fl_rc_alerte($pdo, $rc['poste'], $nom, (int) $rc['id'], $plateforme, $email, $phone);
        $fin('poste', $journal + ['error' => "Candidature au poste « {$rc['poste']} » — CRM → Commerciaux."]);
        return 'ok';
    }
    if ($email === '') {
        // Statut TERMINAL, pas « erreur » : le relire ne fera pas apparaître
        // d'e-mail. En « erreur », il était retenté à chaque rattrapage et
        // mangeait le budget du passage sans jamais aboutir. (Une lecture
        // améliorée le reprend : META_LECTEUR_V, fl_meta_relire.)
        $texte = ($emailBrut !== ''
            ? "Adresse donnée mais illisible : « $emailBrut » — pas de fiche créée. Corrigez-la avec « Créer le candidat » (écran Leads)."
            : "Lead sans e-mail : aucune réponse du formulaire n'est une adresse — pas de fiche créée (l'e-mail est la clé du CRM).")
            . ($phone !== '' ? " À rappeler au $phone." : " Pas de téléphone non plus : le retrouver dans le gestionnaire de prospects de Meta.")
            . " Rendez la question « E-mail » obligatoire dans le formulaire Meta.";
        $fin('sans_email', $journal + ['error' => $texte]);
        // Import de l'historique : pas d'alerte non plus — des dizaines
        // d'anciens leads arriveraient d'un coup dans la boîte de l'équipe.
        // Le journal du CRM les liste, téléphone compris.
        if ($silencieux) return $fin('sans_email', ['error' => $texte . " Importé sans e-mail : équipe non prévenue, à rappeler depuis ce journal."]);
        $prevenus = fl_meta_alerte_sans_email(['plateforme' => $plateforme, 'nom' => $nom, 'phone' => $phone, 'form' => $formName,
            'campagne' => $campagne, 'annonce' => $annonce, 'reponses' => $reponses]);
        return $fin('sans_email', ['error' => $texte . ($prevenus !== '' ? " Équipe prévenue par e-mail ($prevenus)." : " Équipe NON prévenue (e-mails de demande désactivés ou SMTP absent).")]);
    }
    if ($first === '') $first = $nom !== '' ? $nom : strstr($email, '@', true);

    $metaCamp = (string) preg_replace('/[^0-9]/', '', (string) ($lead['campaign_id'] ?? ''));
    $campId = fl_meta_campagne($pdo, $metaCamp, $campagne, $plateforme);
    // Lu sans les noms : celui de la campagne du CRM, retrouvée par son ID.
    if ($campagne === '' && $campId) {
        try {
            $st = $pdo->prepare('SELECT name FROM crm_campaigns WHERE id = ?');
            $st->execute([$campId]);
            $campagne = trim((string) $st->fetchColumn());
            if ($campagne !== '') $journal['campaign_name'] = mb_substr($campagne, 0, 255);
        } catch (Throwable $e) { /* le nom n'est qu'un libellé */ }
    }

    // L'emplacement du lead. Le premier qui désigne UN emplacement décide :
    //  a. la réponse à une question sur l'emplacement — d'abord l'emplacement
    //     du formulaire, puis les magasins de la campagne, et seulement si
    //     elle n'en nomme aucun, les emplacements publiés. Le choix de la
    //     personne l'emporte TOUJOURS : « Namur » répondu par quelqu'un qui
    //     habite Bruxelles visait Namur ;
    //  b. le formulaire est relié à un emplacement (réglage meta_forms) :
    //     c'est lui — un formulaire « FRANCHISE ANDERLUES » ne parle que
    //     d'Anderlues, plus précis qu'une campagne qui en couvre plusieurs.
    //     Aussi quand la réponse ne désigne aucun lieu proposé ; jamais
    //     contre une réponse qui en désigne un autre (la note le dit) ;
    //  c. la campagne ne vise qu'UN magasin (Paramètres → Campagnes) : c'est
    //     lui, l'annonce ne parlait que de lui. Aussi quand la réponse ne
    //     désigne aucun lieu proposé (« Charleroi », « peu importe ») : la
    //     note le dit, au consultant de le vérifier ;
    //  d. elle en vise plusieurs : la ville du profil départage, parmi eux
    //     seulement — faute de question, ou quand la réponse en nomme
    //     plusieurs. Jamais contre une réponse : « Charleroi » répondu depuis
    //     Nivelles ne fait pas un candidat de Nivelles, il reste à trancher ;
    //  e. campagne sans magasin libre, pas de question : la ville du profil
    //     parmi les emplacements publiés (règle d'avant les campagnes). Un
    //     magasin de la campagne n'est jamais remplacé par un lieu voisin du
    //     domicile : la personne a répondu à l'annonce de CE magasin ;
    //  f. sinon « En attente », et la note dit ce qui reste à trancher.
    // Une réponse qui désigne plusieurs lieux (« Namur » face à deux Namur)
    // borne b, c et d à ceux-là : le formulaire, la campagne et la ville
    // départagent ce que la personne a laissé ouvert, jamais contre ce
    // qu'elle a dit. On n'écrit que les certaines.
    $zones = landing_zones($pdo, true);
    $lieux = fl_meta_campagne_lieux($pdo, $campId);
    $magasins = $lieux['libres'];
    $designes = fn (array $zs): array => array_values(array_filter($zs, fn (array $x): bool => fl_meta_zone([$x], $zoneWish) !== null));
    $z = null;
    $villeDepartage = !$zoneExplicite; // d : la ville peut-elle départager ?
    $sansLieu = false;                 // réponse qui ne désigne aucun lieu proposé
    // La réponse désigne l'emplacement du formulaire (seul, ou parmi
    // d'autres) : c'est lui, publié sur la page ou non.
    $formVise = $formLieu !== null && $zoneExplicite && $designes([$formLieu]) !== [];
    if ($formVise) {
        $z = $formLieu;
    } elseif ($zoneExplicite && ($vises = $designes($magasins))) {
        $z = fl_meta_zone($magasins, $zoneWish);
        $magasins = $vises;
        $villeDepartage = true;
    } elseif ($zoneExplicite) {
        $z = fl_meta_zone($zones, $zoneWish);
        // Elle vise un lieu hors campagne, sans le départager : à trancher.
        if ($designes($zones)) $magasins = [];
        else $sansLieu = true;
    }
    // b : la réponse en désigne un AUTRE (même sans le départager) — elle
    // l'emporte, le formulaire ne tranche pas contre elle.
    $formContredit = $formLieu !== null && $zoneExplicite && !$formVise && !$sansLieu;
    if ($z === null && $formLieu !== null && !$formContredit) $z = $formLieu;
    elseif ($z === null && count($magasins) === 1) $z = $magasins[0];
    elseif ($z === null && count($magasins) > 1 && $villeDepartage && $ville !== '') $z = fl_meta_zone($magasins, $ville);
    elseif ($z === null && !$lieux['libres'] && !$zoneExplicite && $ville !== '') $z = fl_meta_zone($zones, $ville);
    $zoneChoisie = $z ? (string) $z['name'] : '';
    $oppId = $z && !empty($z['oppId']) ? (int) $z['oppId'] : null;
    // Un magasin de la campagne, ou l'emplacement du formulaire, peut ne pas
    // être publié sur la page : il est alors imposé à fl_enregistrer_lead(),
    // qui ne connaît sinon que la liste publiée.
    $nomsCampagne = array_column($lieux['libres'], 'name');
    $deCampagne = $oppId !== null && in_array($oppId, array_column($lieux['libres'], 'oppId'), true);
    $deFormulaire = $oppId !== null && $formLieu !== null && $oppId === $formLieu['oppId'];
    $etat = fn (array $noms, string $un, string $plusieurs): string => $noms ? implode(', ', $noms) . ' (' . (count($noms) > 1 ? $plusieurs : $un) . ')' : '';
    $lienFormulaire = match (true) {
        $avisFormulaire !== '' => $avisFormulaire,
        $formContredit => "Formulaire $nomForm relié à : " . $formLieu['name'] . ' — la réponse au formulaire désigne un autre emplacement.',
        $deFormulaire && $sansLieu => 'La réponse au formulaire (« ' . mb_substr($zoneWish, 0, 80) . ' ») ne désigne aucun emplacement proposé : rattaché à l\'emplacement du formulaire.',
        default => '',
    };
    $lienCampagne = match (true) {
        // Le formulaire a tranché : la campagne n'a plus rien à expliquer,
        // sauf qu'elle visait ailleurs.
        $deFormulaire => !$deCampagne && $nomsCampagne !== [] ? 'Campagne liée à : ' . implode(', ', $nomsCampagne) . ' — rattaché à l\'emplacement du formulaire.' : '',
        $z === null && $nomsCampagne !== [] => 'Campagne liée à : ' . implode(', ', $nomsCampagne) . ' — emplacement à trancher.',
        $z !== null && !$deCampagne && $nomsCampagne !== [] => 'Campagne liée à : ' . implode(', ', $nomsCampagne) . ' — la réponse au formulaire désigne un autre emplacement.',
        $deCampagne && $sansLieu => 'La réponse au formulaire (« ' . mb_substr($zoneWish, 0, 80) . ' ») ne désigne aucun emplacement proposé : rattaché au magasin de la campagne.',
        $nomsCampagne === [] && ($lieux['pris'] || $lieux['archives']) => 'Campagne liée à '
            . implode(' ; ', array_filter([$etat($lieux['pris'], 'déjà attribué', 'déjà attribués'), $etat($lieux['archives'], 'archivé', 'archivés')])) . '.',
        default => '',
    };
    // La campagne n'a pas pu servir : dit sur la fiche — sinon le lead d'une
    // campagne « Namur » arrive « En attente » ou sur une autre ville, sans
    // que rien n'explique pourquoi. Quand le formulaire a tranché, seul le
    // lieu n'est plus en cause : le lead reste hors campagne, donc hors coût
    // par lead dans l'Analyse — dit aussi, sinon plus aucune campagne ne
    // recevrait son ID Facebook une fois tous les formulaires reliés.
    $perdu = $deFormulaire ? 'lead non rattaché à une campagne (coût par lead)' : 'emplacement non déduit de la campagne';
    $avisCampagne = match (true) {
        $pub === '' && empty($lead['is_organic']) => "Campagne non lue : Meta refuse les champs publicitaires à ce jeton (permission ads_management ?) — $perdu.",
        $campId === null && $metaCamp !== '' && $campagne === '' => "Campagne Meta n° $metaCamp absente de Paramètres → Campagnes (son nom ne se lit pas sans la permission ads_management) : "
            . "renseignez cet ID sur la campagne (« ID campagne Facebook ») — $perdu.",
        default => '',
    };
    // Ces lignes parlent du ROUTAGE : seule une fiche nouvelle est routée
    // (fl_enregistrer_lead ne réoriente jamais un dossier suivi). Sur une
    // fiche déjà suivie, « emplacement à trancher » demanderait de décider ce
    // qui l'est déjà : elle ne reçoit que « Campagne : … ».
    $routage = implode("\n", array_filter([$lienFormulaire, $avisCampagne, $lienCampagne]));

    // Import de l'historique : la note dit d'où vient la fiche, et qu'aucun
    // e-mail n'est parti — l'équipe ne doit pas croire le candidat servi.
    // Heures lues à Bruxelles, comme partout ailleurs à l'écran.
    $tzBe = new DateTimeZone('Europe/Brussels');
    $rempli = $tsForm !== false && $tsForm > 0 ? (new DateTime('@' . $tsForm))->setTimezone($tzBe) : null;
    $import = !$silencieux ? '' : "Importé depuis $plateforme le " . (new DateTime('now', $tzBe))->format('d/m/Y')
        . ($rempli ? ' — formulaire rempli le ' . $rempli->format('d/m/Y') . ' à ' . $rempli->format('H:i') : ' — date du formulaire non fournie par Meta')
        . ". Aucun e-mail n'est parti.\n";
    $origine = "formulaire $plateforme" . ($formName !== '' ? " « $formName »" : '') . ($campagne !== '' ? ", campagne « $campagne »" : '');
    $tete = $import . "Lead $plateforme" . ($formName !== '' ? " — formulaire « $formName »" : '') . ($campagne !== '' ? "\nCampagne : $campagne" : '');
    $suite = ($annonce !== '' ? "\nPublicité : $annonce" : '')
        . (!empty($lead['is_organic']) ? "\n(lead organique, sans publicité)" : '')
        . ($reponses ? "\n\n" . implode("\n", $reponses) : '');
    $note = $tete . $suite;
    $noteNouvelle = $tete . ($routage !== '' ? "\n$routage" : '') . $suite;

    $res = fl_enregistrer_lead($pdo, [
        'first' => $first, 'last' => $last, 'email' => $email, 'phone' => $phone,
        'message' => implode("\n", $reponses), 'zone' => $zoneChoisie, 'zoneWish' => mb_substr($zoneWish, 0, 160),
        'zoneForcee' => $deCampagne || $deFormulaire ? ['name' => $zoneChoisie, 'oppId' => $oppId] : null,
        'arriveeLe' => $arrivee, 'silencieux' => $silencieux,
        // La langue du formulaire (réglée dans le CRM, sinon déclarée chez
        // Meta) est celle de l'annonce, pas un choix de la
        // personne : elle donne sa langue à une fiche NOUVELLE (et à un compte
        // espace candidat tout juste ouvert), jamais à un dossier déjà suivi —
        // une campagne en néerlandais ne doit pas basculer en NL un candidat
        // que l'équipe suit en français.
        'lang' => $lang, 'langExplicit' => false,
        'source' => 'facebook', 'auteur' => 'Formulaire ' . $plateforme, 'note' => $note, 'noteNouvelle' => $noteNouvelle, 'origine' => $origine,
        // Source = la plateforme seule : l'Analyse groupe la provenance par
        // libellé exact, et le formulaire est déjà dans la note et le journal.
        // opp_id d'un magasin de campagne ou de l'emplacement du formulaire :
        // posé par fl_enregistrer_lead() s'il est encore libre, jamais d'ici
        // (il a pu être attribué entre-temps).
        'crm' => ['phone' => $phone, 'first_name' => $first, 'last_name' => $last, 'source' => $plateforme, 'campaign_id' => $campId,
            'opp_id' => $deCampagne || $deFormulaire ? null : $oppId, 'postal_code' => $cp !== '' ? mb_substr($cp, 0, 12) : null,
            // Ville du profil Meta → localité de la fiche (le CRM en déduit la province).
            'localite' => $ville !== '' ? mb_substr($ville, 0, 80) : null],
    ]);
    if ($res === null) return $fin('erreur', $journal + ['error' => "Enregistrement impossible (base de données) — sera retenté au prochain rattrapage."]);
    return $fin($res['crmExisting'] ? 'existant' : 'ok', $journal + ['error' => null]);
}

/**
 * Rattrapage : relit les leads des `$jours` derniers jours de tous les
 * formulaires de la Page. $silencieux = import de l'historique (bouton du
 * CRM) : fiches créées sans aucun e-mail (voir fl_meta_traiter). Le
 * rattrapage horaire du cron reste NON silencieux : il repêche des webhooks
 * manqués, des demandes d'aujourd'hui qui attendent leur accusé.
 */
function fl_meta_rattrapage(PDO $pdo, int $jours, bool $silencieux = false): array
{
    fl_meta_ensure($pdo);
    $jeton = (string) setting('meta_page_token');
    $page = preg_replace('/[^0-9]/', '', (string) setting('meta_page_id'));
    if ($jeton === '' || $page === '') return ['ok' => false, 'error' => "ID de la Page ou jeton absent (CRM → Paramètres → Intégrations → Facebook)."];
    $depuis = time() - max(1, min(90, $jours)) * 86400;
    $bilan = ['ok' => true, 'silencieux' => $silencieux, 'formulaires' => 0, 'vus' => 0, 'crees' => 0, 'existants' => 0, 'sansEmail' => 0, 'enAttente' => 0, 'deja' => 0, 'erreurs' => 0, 'error' => null];
    $forms = [];
    fl_forms_social_sync($pdo);
    $r = meta_graph('GET', "$page/leadgen_forms", ['fields' => 'id,name', 'limit' => 100], $jeton);
    for ($n = 0; $r['ok'] && $n < 5; $n++) {
        // Un formulaire que Social a dit sien (même application Meta) n'est
        // pas une candidature : ses leads sont les siens.
        foreach ((array) ($r['data']['data'] ?? []) as $f) if (!empty($f['id']) && !fl_form_social($pdo, (string) $f['id'])) $forms[] = (string) $f['id'];
        $next = (string) ($r['data']['paging']['next'] ?? '');
        if ($next === '') break;
        $r = meta_graph('GET', $next);
    }
    if (!$r['ok']) return ['ok' => false, 'error' => $r['error']] + $bilan;
    $bilan['formulaires'] = count($forms);
    $faits = 0;
    foreach ($forms as $fid) {
        $q = meta_graph('GET', "$fid/leads", ['fields' => 'id,created_time', 'limit' => 100,
            'filtering' => json_encode([['field' => 'time_created', 'operator' => 'GREATER_THAN', 'value' => $depuis]])], $jeton);
        for ($n = 0; $q['ok'] && $n < 10; $n++) {
            foreach ((array) ($q['data']['data'] ?? []) as $l) {
                $id = (string) ($l['id'] ?? '');
                if ($id === '') continue;
                $bilan['vus']++;
                // Plafond par passage : le reste attend le suivant (une page
                // Meta hors d'usage ne doit pas tenir le serveur des minutes).
                if ($faits >= 150) continue;
                // Un lead déjà traité par le webhook (« ok », « existant »,
                // « sans_email ») n'est jamais repris : le verrou le rend « deja ».
                $res = fl_meta_traiter($pdo, $id, 'rattrapage', $silencieux);
                // Seul ce qui crée, complète ou retente une fiche compte dans
                // le plafond : un lead sans e-mail (terminal, traité une fois)
                // ne doit pas priver de leur tour les leads qui suivent.
                if (in_array($res, ['ok', 'existant', 'erreur'], true)) $faits++;
                $bilan[['ok' => 'crees', 'existant' => 'existants', 'sans_email' => 'sansEmail', 'attente' => 'enAttente', 'deja' => 'deja', 'efface' => 'deja', 'erreur' => 'erreurs'][$res] ?? 'erreurs']++;
            }
            $next = (string) ($q['data']['paging']['next'] ?? '');
            if ($next === '') break;
            $q = meta_graph('GET', $next);
        }
        if (!$q['ok'] && $bilan['error'] === null) $bilan['error'] = $q['error'];
    }
    fl_setting_put($pdo, 'meta_sync_last', date('Y-m-d H:i:s'));
    return $bilan;
}

/**
 * « Récupérer e-mails et réponses » (écran Leads) : les leads du journal dont
 * les réponses n'ont jamais été gardées (arrivés avant la colonne `reponses`)
 * sont relus chez Meta.
 *  · Lead « sans e-mail » : relu avec la lecture d'aujourd'hui
 *    (meta_lead_coord : « Votre adresse mail » est reconnue). Une adresse
 *    trouvée → il repasse par fl_meta_traiter (fiche créée, ou note sur la
 *    fiche suivie), silencieux par défaut comme un import d'historique. Sinon
 *    il reste « sans e-mail », ses réponses et son téléphone gardés.
 *  · Lead qui a déjà sa fiche : seules ses réponses sont gardées — rien n'est
 *    retraité, aucune fiche ne bouge.
 * On relit d'abord, on ne retraite qu'ensuite : un lead illisible chez Meta
 * (plus de 90 jours, supprimé) garde son statut au lieu de passer en
 * « erreur », que le rattrapage reprendrait avec accusé. `$max` leads par
 * passage ; `restants` dit ce qui attend le suivant.
 */
/**
 * Les leads à relire chez Meta : réponses jamais gardées, ou « sans e-mail »
 * lu par une lecture plus ancienne que META_LECTEUR_V. Base sans la colonne
 * `lecteur_v` (droits) : seulement les premiers.
 */
function fl_meta_a_relire(PDO $pdo): string
{
    $base = "(reponses IS NULL AND status IN ('sans_email', 'ok', 'existant'))";
    try {
        if ($pdo->query("SHOW COLUMNS FROM crm_fl_meta_leads LIKE 'lecteur_v'")->fetch()) {
            return "($base OR (status = 'sans_email' AND COALESCE(lecteur_v, 0) < " . (int) META_LECTEUR_V . '))';
        }
    } catch (Throwable $e) { /* colonne absente */ }
    return $base;
}

function fl_meta_relire(PDO $pdo, bool $silencieux = true, int $max = 40): array
{
    fl_meta_ensure($pdo);
    $jeton = (string) setting('meta_page_token');
    $bilan = ['ok' => true, 'relus' => 0, 'reponses' => 0, 'crees' => 0, 'existants' => 0, 'sansEmail' => 0, 'enAttente' => 0, 'illisibles' => 0, 'restants' => 0, 'error' => null];
    if ($jeton === '') return ['ok' => false, 'error' => 'Jeton de la Page absent (CRM → Paramètres → Intégrations → Facebook).'] + $bilan;
    $ou = fl_meta_a_relire($pdo);
    try {
        $ids = $pdo->query("SELECT leadgen_id, status FROM crm_fl_meta_leads WHERE $ou ORDER BY COALESCE(created_time, received_at) DESC LIMIT " . max(1, min(100, $max)))->fetchAll();
    } catch (Throwable $e) { return ['ok' => false, 'error' => 'Journal illisible : ' . $e->getMessage()] + $bilan; }
    foreach ($ids as $row) {
        $id = (string) $row['leadgen_id'];
        $r = meta_graph('GET', $id, ['fields' => 'created_time,field_data,custom_disclaimer_responses'], $jeton);
        $bilan['relus']++;
        if (!$r['ok']) {
            // Gardé tel quel, et compté : « [] » le sort de la file (sinon
            // chaque passage le relirait sans fin) ; l'erreur est dite.
            $bilan['illisibles']++;
            if ($bilan['error'] === null) $bilan['error'] = mb_substr((string) $r['error'], 0, 300);
            try { $pdo->prepare("UPDATE crm_fl_meta_leads SET reponses = COALESCE(reponses, '[]'), lecteur_v = ? WHERE leadgen_id = ?")->execute([META_LECTEUR_V, $id]); }
            catch (Throwable $e) {
                try { $pdo->prepare("UPDATE crm_fl_meta_leads SET reponses = COALESCE(reponses, '[]') WHERE leadgen_id = ?")->execute([$id]); } catch (Throwable $e2) { /* compté */ }
            }
            continue;
        }
        $reponses = json_encode(meta_lead_reponses((array) $r['data']), JSON_UNESCAPED_UNICODE);
        [$flat] = meta_lead_fields((array) ($r['data']['field_data'] ?? []));
        $co = meta_lead_coord($flat);
        if ($row['status'] === 'sans_email' && $co['email'] !== '') {
            // L'adresse était là, sous une question à lui : le lead repasse
            // par le chemin commun (le verrou ne prend que « recu »/« erreur »).
            try { $pdo->prepare("UPDATE crm_fl_meta_leads SET status = 'recu', error = NULL WHERE leadgen_id = ? AND status = 'sans_email'")->execute([$id]); }
            catch (Throwable $e) { $bilan['illisibles']++; continue; }
            $res = fl_meta_traiter($pdo, $id, 'relecture', $silencieux);
            $bilan[['ok' => 'crees', 'existant' => 'existants', 'sans_email' => 'sansEmail', 'attente' => 'enAttente'][$res] ?? 'illisibles']++;
            continue;
        }
        // Toujours sans adresse : la raison est redite avec ce que la personne
        // a tapé, s'il y a quelque chose à corriger à la main.
        $raison = $row['status'] === 'sans_email'
            ? ($co['emailBrut'] !== '' ? "Adresse donnée mais illisible : « {$co['emailBrut']} » — corrigez-la avec « Créer le candidat »."
                : "Lead sans e-mail : aucune réponse du formulaire n'est une adresse — à rappeler au téléphone.")
            : null;
        try {
            $tel = $co['phone'] !== '' ? mb_substr($co['phone'], 0, 40) : null;
            try {
                $pdo->prepare('UPDATE crm_fl_meta_leads SET reponses = ?, phone = COALESCE(NULLIF(phone, \'\'), ?), lecteur_v = ?, error = COALESCE(?, error) WHERE leadgen_id = ?')
                    ->execute([$reponses, $tel, META_LECTEUR_V, $raison, $id]);
            } catch (Throwable $e) {
                $pdo->prepare('UPDATE crm_fl_meta_leads SET reponses = ?, phone = COALESCE(NULLIF(phone, \'\'), ?) WHERE leadgen_id = ?')->execute([$reponses, $tel, $id]);
            }
            $bilan['reponses']++;
            if ($row['status'] === 'sans_email') $bilan['sansEmail']++;
        } catch (Throwable $e) { $bilan['illisibles']++; }
    }
    try { $bilan['restants'] = (int) $pdo->query("SELECT COUNT(*) FROM crm_fl_meta_leads WHERE $ou")->fetchColumn(); } catch (Throwable $e) { /* 0 */ }
    return $bilan;
}

/**
 * Adresse effacée à la demande de la personne (RGPD, table crm_erased tenue
 * par le CRM : empreinte sha256, jamais l'adresse) : un import SILENCIEUX
 * (historique, fichier Meta) ne la recrée pas — un lead qu'elle envoie
 * elle-même en direct est une nouvelle demande, lui.
 */
function fl_efface(PDO $pdo, string $email): bool
{
    try {
        $st = $pdo->prepare('SELECT 1 FROM crm_erased WHERE email_sha = ?');
        $st->execute([hash('sha256', strtolower(trim($email)))]);
        return (bool) $st->fetchColumn();
    } catch (Throwable $e) { return false; }
}

/**
 * Leads d'un FICHIER exporté de Meta (Gestionnaire de publicités ou Espace
 * Prospects → Télécharger, CSV) : ceux de plus de 90 jours, que l'API ne rend
 * plus. Le CRM lit le fichier et envoie ses lignes (en-tête → valeur) ; chacune
 * passe par fl_meta_traiter comme si Meta l'avait rendue — même lecture des
 * coordonnées, même emplacement, même fiche, même journal. Un lead déjà reçu
 * (même n°) n'est jamais recréé. Préfixes de Meta retirés : « l:123 » (n°),
 * « p:+32… » (téléphone, pour qu'Excel ne le mange pas).
 */
function fl_meta_fichier(PDO $pdo, array $lignes, bool $silencieux = true): array
{
    $bilan = ['ok' => true, 'lus' => 0, 'crees' => 0, 'existants' => 0, 'sansEmail' => 0, 'enAttente' => 0, 'deja' => 0, 'erreurs' => 0, 'sansId' => 0];
    // Colonnes qui décrivent le lead (pas des réponses de la personne).
    $techniques = ['id', 'created_time', 'ad_id', 'ad_name', 'adset_id', 'adset_name', 'campaign_id', 'campaign_name', 'form_id', 'form_name',
        'is_organic', 'platform', 'lead_status', 'retailer_item_id', 'inbox_url', 'vehicle', 'home_listing'];
    $num = fn (string $v): string => (string) preg_replace('/\D/', '', (string) preg_replace('/^[a-z]{1,3}:/i', '', $v));
    foreach ($lignes as $ln) {
        if (!is_array($ln)) continue;
        $bilan['lus']++;
        $c = [];
        foreach ($ln as $k => $v) $c[mb_strtolower(trim((string) $k))] = trim((string) $v);
        $id = $num($c['id'] ?? '');
        if ($id === '') { $bilan['sansId']++; continue; }
        $champs = [];
        foreach ($c as $k => $v) {
            if ($k === '' || $v === '' || in_array($k, $techniques, true)) continue;
            // « p:+32470… » : préfixe de Meta devant les numéros.
            if (preg_match('/^p:(\+?[\d\s().\/-]{6,})$/', $v, $m)) $v = $m[1];
            $champs[] = ['name' => str_replace(' ', '_', $k), 'values' => [$v]];
        }
        $pf = strtolower($c['platform'] ?? '');
        $lead = [
            'created_time' => $c['created_time'] ?? '', 'field_data' => $champs, 'form_id' => $num($c['form_id'] ?? ''),
            'platform' => $pf === 'ig' || str_contains($pf, 'insta') ? 'ig' : 'fb',
            'campaign_id' => $num($c['campaign_id'] ?? ''), 'campaign_name' => $c['campaign_name'] ?? '', 'ad_name' => $c['ad_name'] ?? '',
            'is_organic' => in_array(strtolower($c['is_organic'] ?? ''), ['true', '1', 'yes', 'oui'], true),
        ];
        $res = fl_meta_traiter($pdo, $id, 'fichier', $silencieux, ['lead' => $lead, 'form_name' => $c['form_name'] ?? '']);
        $bilan[['ok' => 'crees', 'existant' => 'existants', 'sans_email' => 'sansEmail', 'attente' => 'enAttente', 'deja' => 'deja', 'efface' => 'deja'][$res] ?? 'erreurs']++;
    }
    return $bilan;
}

/**
 * Leads EN ATTENTE d'un formulaire désormais validé (écran Leads → « Valider »,
 * ou le cron) : chacun repasse par fl_meta_traiter avec le lead gardé à son
 * arrivée (`brut`) — même lecture, même emplacement, même fiche, même journal
 * (via « validation ») ; sans `brut`, il est relu chez Meta. Accusé et alerte
 * à l'équipe seulement pour un lead rempli il y a moins de `$joursAccuse`
 * jours (la fenêtre du rattrapage horaire) ; plus ancien, ou 0 : silencieux,
 * comme l'import de l'historique. `$max` par passage ; `restants` dit ce qui
 * attend le suivant.
 */
function fl_meta_attente(PDO $pdo, int $joursAccuse = 0, int $max = 40): array
{
    fl_meta_ensure($pdo);
    $bilan = ['ok' => true, 'traites' => 0, 'crees' => 0, 'existants' => 0, 'sansEmail' => 0, 'erreurs' => 0, 'restants' => 0, 'error' => null];
    $reglages = json_decode((string) setting('meta_forms'), true);
    $valides = array_values(array_filter(array_map('strval', array_keys(is_array($reglages) ? $reglages : [])), fn ($id) => preg_match('/^\d{1,40}$/', $id) === 1));
    if (!$valides) return $bilan;
    $in = implode(',', array_fill(0, count($valides), '?'));
    try {
        $st = $pdo->prepare("SELECT leadgen_id, brut, COALESCE(created_time, received_at) AS quand FROM crm_fl_meta_leads
                              WHERE status = 'attente' AND form_id IN ($in) ORDER BY COALESCE(created_time, received_at) ASC LIMIT " . max(1, min(100, $max)));
        $st->execute($valides);
        $rows = $st->fetchAll();
    } catch (Throwable $e) { return ['ok' => false, 'error' => 'Journal illisible : ' . $e->getMessage()] + $bilan; }
    $limite = $joursAccuse > 0 ? time() - $joursAccuse * 86400 : PHP_INT_MAX;
    foreach ($rows as $row) {
        $id = (string) $row['leadgen_id'];
        // Repris une seule fois : le verrou de fl_meta_traiter ne prend que « recu »/« erreur ».
        try {
            $up = $pdo->prepare("UPDATE crm_fl_meta_leads SET status = 'recu', error = NULL WHERE leadgen_id = ? AND status = 'attente'");
            $up->execute([$id]);
            if ($up->rowCount() === 0) continue;
        } catch (Throwable $e) { $bilan['erreurs']++; continue; }
        $brut = json_decode((string) ($row['brut'] ?? ''), true);
        $fourni = is_array($brut) && is_array($brut['lead'] ?? null) ? $brut : null;
        $quand = strtotime((string) ($row['quand'] ?? '')) ?: 0;
        $res = fl_meta_traiter($pdo, $id, 'validation', !($quand >= $limite && $joursAccuse > 0), $fourni);
        $bilan['traites']++;
        $bilan[['ok' => 'crees', 'existant' => 'existants', 'sans_email' => 'sansEmail'][$res] ?? 'erreurs']++;
        if ($res === 'erreur' && $bilan['error'] === null) {
            try {
                $e = $pdo->prepare('SELECT error FROM crm_fl_meta_leads WHERE leadgen_id = ?');
                $e->execute([$id]);
                $bilan['error'] = mb_substr((string) $e->fetchColumn(), 0, 300);
            } catch (Throwable $e2) { /* compté */ }
        }
        // Traité : le lead brut n'a plus de raison d'être gardé.
        if ($res !== 'attente') {
            try { $pdo->prepare("UPDATE crm_fl_meta_leads SET brut = NULL WHERE leadgen_id = ? AND status <> 'attente'")->execute([$id]); } catch (Throwable $e) { /* colonne absente */ }
        }
    }
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM crm_fl_meta_leads WHERE status = 'attente' AND form_id IN ($in)");
        $st->execute($valides);
        $bilan['restants'] = (int) $st->fetchColumn();
    } catch (Throwable $e) { /* 0 */ }
    return $bilan;
}

// Meta vérifie l'adresse de rappel par un GET (hub.challenge, rendu tel quel
// si le jeton de vérification est le bon). PHP lit « hub.mode » en hub_mode.
if ($method === 'GET' && $path === '/meta/leads') {
    fl_retenir_url_api(db());
    $attendu = (string) setting('meta_verify_token');
    if (($_GET['hub_mode'] ?? '') === 'subscribe' && $attendu !== '' && hash_equals($attendu, (string) ($_GET['hub_verify_token'] ?? ''))) {
        header('Content-Type: text/plain; charset=utf-8');
        echo preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($_GET['hub_challenge'] ?? ''));
        exit;
    }
    out(['error' => 'forbidden'], 403);
}
if ($method === 'POST' && $path === '/meta/leads') {
    $brut = (string) file_get_contents('php://input');
    if (!meta_signature_ok($brut, (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? ''), (string) setting('meta_app_secret'))) {
        error_log('meta webhook: signature invalide ou secret absent');
        out(['error' => 'bad_signature'], 403);
    }
    $ev = json_decode($brut, true);
    $ids = [];
    // Même application Meta que Social (Marketing), donc une seule adresse de
    // rappel (la nôtre). Les leads d'un formulaire VALIDÉ par le CRM sont
    // traités ici ; ceux d'un autre formulaire et tout autre champ que leadgen
    // sont relayés à Social (fl_meta_relayer), qui répond quels formulaires sont
    // les siens — ceux-là ne sont pas traités ici, les autres attendent leur
    // validation (statut « attente », comme avant).
    $pourSocial = false;
    $douteux = [];   // [form_id, leadgen_id] d'un formulaire non validé
    $valides = fl_forms_valides();
    foreach ((array) ($ev['entry'] ?? []) as $entry) {
        foreach ((array) ($entry['changes'] ?? []) as $ch) {
            if (($ch['field'] ?? '') !== 'leadgen') { $pourSocial = true; continue; }
            $fid = (string) ($ch['value']['form_id'] ?? '');
            $lid = (string) ($ch['value']['leadgen_id'] ?? '');
            if ($lid === '') continue;
            if ($fid !== '' && isset($valides[$fid])) { $ids[] = $lid; continue; }
            if (fl_form_social(db(), $fid)) { $pourSocial = true; continue; }
            $pourSocial = true; $douteux[] = [$fid, $lid];
        }
    }
    // Meta attend sa réponse vite (sinon il renvoie) : on répond d'abord, on
    // traite ensuite. Le journal garde la trace de chaque lead reçu.
    // La production tourne sous Apache mod_php : fastcgi_finish_request n'y
    // existe pas, et avec output_buffering=4096 le petit JSON restait dans le
    // tampon jusqu'à la FIN du traitement (lecture Graph, e-mails…) — Meta
    // attendait, puis renvoyait. On ferme donc la réponse à la main : taille
    // annoncée, connexion close, sans compression (elle fausserait la taille),
    // tous les tampons vidés jusqu'au client.
    ignore_user_abort(true);
    @set_time_limit(120);
    $json = (string) json_encode(['ok' => true, 'leads' => count($ids)]);
    while (ob_get_level() > 0) ob_end_clean();
    @ini_set('zlib.output_compression', '0');
    http_response_code(200);
    ob_start();
    echo $json;
    header('Content-Type: application/json');
    header('Content-Length: ' . ob_get_length());
    header('Connection: close');
    if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
    while (ob_get_level() > 0) ob_end_flush();
    flush();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    if ($pourSocial) {
        try { fl_meta_relayer(db(), $brut, (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '')); } catch (Throwable $e) { error_log('meta relais social: ' . $e->getMessage()); }
    }
    foreach ($douteux as [$fid, $lid]) if (!fl_form_social(db(), $fid)) $ids[] = $lid;
    foreach ($ids as $id) {
        try { fl_meta_traiter(db(), $id, 'webhook'); } catch (Throwable $e) { error_log('meta lead ' . $id . ': ' . $e->getMessage()); }
    }
    exit;
}
// Rattrapage, appelé par le CRM (bouton, ou son cron) avec le jeton du cron.
if ($method === 'POST' && $path === '/meta/sync') {
    $jeton = (string) ($_SERVER['HTTP_X_SYNC_TOKEN'] ?? '');
    $attendu = (string) setting('cron_token');
    if ($attendu === '' || !hash_equals($attendu, $jeton)) out(['error' => 'forbidden'], 403);
    @set_time_limit(240);
    $b = json_decode(file_get_contents('php://input') ?: '[]', true);
    if (!is_array($b)) $b = [];
    // `silencieux` absent = comme avant (accusé au candidat, équipe prévenue) :
    // c'est ce qu'envoie le cron du CRM.
    out(fl_meta_rattrapage(db(), (int) ($b['jours'] ?? 3), filter_var($b['silencieux'] ?? false, FILTER_VALIDATE_BOOLEAN)));
}

// « Récupérer e-mails et réponses » de l'écran Leads (CRM), même garde que
// le rattrapage : le jeton du cron.
/* Aperçu de l'accusé automatique (CRM → Paramètres → Étapes du parcours →
 * Dossier reçu → « 👁 Voir l'e-mail automatique ») : EXACTEMENT ce que reçoit
 * un nouveau candidat — même composition que l'envoi (fl_accuse_composer), sur
 * un candidat d'exemple. Rien n'est écrit : ni jeton de questionnaire, ni
 * compte, ni message. Même garde que le rattrapage (jeton du cron). */
if ($method === 'POST' && $path === '/accuse/apercu') {
    $jeton = (string) ($_SERVER['HTTP_X_SYNC_TOKEN'] ?? '');
    $attendu = (string) setting('cron_token');
    if ($attendu === '' || !hash_equals($attendu, $jeton)) out(['error' => 'forbidden'], 403);
    $b = json_decode(file_get_contents('php://input') ?: '[]', true);
    $lang = tr_lang(is_array($b) ? ($b['lang'] ?? 'fr') : 'fr');
    // Un candidat RÉEL (envoi groupé du premier e-mail) : son e-mail à lui,
    // dans sa langue — rien n'est créé (lien d'exemple, mot de passe masqué).
    $email = is_array($b) ? mb_strtolower(trim((string) ($b['email'] ?? ''))) : '';
    if ($email !== '') {
        $r = fl_premier_mail(db(), $email, '', true, mb_substr(trim((string) ($b['moi'] ?? '')), 0, 40));
        if (($r['statut'] ?? '') !== 'apercu') out(['ok' => false, 'error' => ['arrete' => 'Dossier arrêté.', 'adresse_invalide' => 'Adresse e-mail invalide.'][$r['statut'] ?? ''] ?? 'Fiche introuvable.']);
        $c = $r['c'];
        $exemple = ['nom' => (string) $r['nom'], 'email' => $email, 'reel' => true];
    } else {
        $v = ['first' => 'Marie', 'last' => 'Dupont', 'email' => 'marie.dupont@exemple.be', 'phone' => '0470 12 34 56',
              'message' => '', 'zone' => 'Tubize', 'lang' => $lang,
              'accountCreated' => false, 'accountPassword' => ''];
        $c = fl_accuse_composer(db(), $v, 'Marie Dupont', true);
        $exemple = ['nom' => 'Marie Dupont', 'email' => 'marie.dupont@exemple.be'];
    }
    out([
        'ok' => true, 'lang' => $c['lang'], 'subject' => $c['subject'], 'text' => $c['body'],
        'html' => mail_html_for($c['body'], $c['lang']),
        'annexes' => array_map(fn ($a) => ['name' => (string) $a['filename'], 'size' => strlen((string) $a['data']),
            'key' => (string) ($a['key'] ?? ''), 'lang' => (string) ($a['lang'] ?? ''), 'repli' => (string) ($a['repli'] ?? '')], $c['annexes']),
        'manque' => $c['manque'], 'traduit' => $c['traduit'], 'etape' => $c['etape'], 'smtp' => smtp_configured(),
        'formId' => (int) ($c['formId'] ?? 0),
        'exemple' => $exemple,
        // Le SMS qui suivrait (envoi groupé, case cochée) : composé pour lui.
        'sms' => $email !== '' ? ($r['sms'] ?? null) : null,
    ]);
}

// Envoi groupé du premier e-mail depuis le CRM (Parcours → « Envoyer le 1er
// e-mail »), par lots : au plus 10 adresses par appel.
if ($method === 'POST' && $path === '/accuse/envoyer') {
    $jeton = (string) ($_SERVER['HTTP_X_SYNC_TOKEN'] ?? '');
    $attendu = (string) setting('cron_token');
    if ($attendu === '' || !hash_equals($attendu, $jeton)) out(['error' => 'forbidden'], 403);
    @set_time_limit(240);
    $b = json_decode(file_get_contents('php://input') ?: '[]', true);
    if (!is_array($b)) $b = [];
    $par = mb_substr(trim((string) ($b['par'] ?? '')), 0, 120);
    // Case « + SMS » de l'envoi groupé : {moi} = le prénom du consultant.
    $smsMoi = !empty($b['sms']) ? mb_substr(trim((string) ($b['moi'] ?? '')), 0, 40) : null;
    // « Renvoyer l'étape 1 » : à ceux qui l'ont déjà reçue (garde de 24 h).
    $renvoi = !empty($b['renvoi']);
    $res = [];
    foreach (array_slice(array_values(array_unique(array_map(fn ($e) => mb_strtolower(trim((string) $e)), (array) ($b['emails'] ?? [])))), 0, 10) as $e) {
        $r = fl_premier_mail(db(), $e, $par, false, $smsMoi, $renvoi);
        $res[] = $r;
        if ($r['statut'] === 'sans_smtp') break;
    }
    // Leur colonne « 1er e-mail » change : les onglets CRM ouverts relisent.
    if (array_filter($res, fn ($r) => in_array($r['statut'], ['envoye', 'echec'], true))) fl_bump(db(), 'state_seen');
    out(['ok' => true, 'resultats' => $res]);
}

if ($method === 'POST' && $path === '/meta/relire') {
    $jeton = (string) ($_SERVER['HTTP_X_SYNC_TOKEN'] ?? '');
    $attendu = (string) setting('cron_token');
    if ($attendu === '' || !hash_equals($attendu, $jeton)) out(['error' => 'forbidden'], 403);
    @set_time_limit(240);
    $b = json_decode(file_get_contents('php://input') ?: '[]', true);
    if (!is_array($b)) $b = [];
    // Silencieux par défaut : ces leads ont attendu, un accusé ne part que
    // si l'équipe le demande (case de l'écran Leads).
    out(fl_meta_relire(db(), !array_key_exists('silencieux', $b) || filter_var($b['silencieux'], FILTER_VALIDATE_BOOLEAN)));
}

// Leads en attente d'un formulaire tout juste validé (écran Leads, cron du
// CRM) : même garde que le rattrapage, le jeton du cron.
if ($method === 'POST' && $path === '/meta/attente') {
    $jeton = (string) ($_SERVER['HTTP_X_SYNC_TOKEN'] ?? '');
    $attendu = (string) setting('cron_token');
    if ($attendu === '' || !hash_equals($attendu, $jeton)) out(['error' => 'forbidden'], 403);
    @set_time_limit(240);
    $b = json_decode(file_get_contents('php://input') ?: '[]', true);
    if (!is_array($b)) $b = [];
    out(fl_meta_attente(db(), max(0, min(90, (int) ($b['jours'] ?? 0)))));
}

// Lignes d'un fichier de leads exporté de Meta, lues par le CRM : même garde
// que le rattrapage, le jeton du cron.
if ($method === 'POST' && $path === '/meta/fichier') {
    $jeton = (string) ($_SERVER['HTTP_X_SYNC_TOKEN'] ?? '');
    $attendu = (string) setting('cron_token');
    if ($attendu === '' || !hash_equals($attendu, $jeton)) out(['error' => 'forbidden'], 403);
    @set_time_limit(240);
    $b = json_decode(file_get_contents('php://input') ?: '[]', true);
    if (!is_array($b)) $b = [];
    out(fl_meta_fichier(db(), array_slice((array) ($b['lignes'] ?? []), 0, 100), !array_key_exists('silencieux', $b) || filter_var($b['silencieux'], FILTER_VALIDATE_BOOLEAN)));
}

if (!($method === 'POST' && $path === '/lead')) {
    out(['error' => 'not_found', 'path' => $path], 404);
}

$b = json_decode(file_get_contents('php://input') ?: '[]', true);
if (!is_array($b)) $b = $_POST;
$first = trim((string) ($b['first'] ?? ''));
$last  = trim((string) ($b['last'] ?? ''));
$email = strtolower(trim((string) ($b['email'] ?? '')));
// Langue dans laquelle le visiteur a lu la page : celle de tous ses e-mails à
// venir. `langExplicit` = choisie d'un clic (ou mémorisée d'une visite
// précédente), et non déduite du navigateur.
$lang = tr_lang($b['lang'] ?? 'fr');

if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    out(['error' => 'invalid', 'message' => fl_t('invalid', $lang)], 422);
}

// Formule choisie sur la page (16/12/2026) : franchise avec apport, location-gérance
// (parcours tremplin, sans apport) ou pas encore décidé. Une valeur inconnue est ignorée.
// Elle n'est PAS posée comme « formule » 1·2·3 de la fiche (choix de l'équipe) : elle
// arrive en tête du message et en note sur la fiche, pour l'appel.
$formule = FL_FORMULES[(string) ($b['formule'] ?? '')] ?? '';
$messageLead = trim((string) ($b['message'] ?? ''));
if ($formule !== '') $messageLead = 'Formule souhaitée : ' . $formule . ($messageLead !== '' ? "\n\n" . $messageLead : '');

$r = fl_enregistrer_lead(db(), [
    'first' => $first, 'last' => $last, 'email' => $email,
    'phone' => trim((string) ($b['phone'] ?? '')),
    'message' => $messageLead,
    'note' => $formule !== '' ? 'Formule souhaitée (page franchise) : ' . $formule : '',
    'zone' => trim((string) ($b['zone'] ?? '')),
    'zoneWish' => mb_substr(trim((string) ($b['zoneWish'] ?? '')), 0, 160),
    'lang' => $lang, 'langExplicit' => !empty($b['langExplicit']),
    'source' => 'franchise-landing',
]);
if ($r === null) out(['error' => 'server_error'], 500);

// Le mot de passe temporaire ne quitte JAMAIS le serveur par la réponse HTTP :
// il ne part que dans l'e-mail adressé au candidat. Sinon, n'importe qui
// pouvait soumettre le formulaire avec l'adresse d'un tiers, recevoir le mot de
// passe de l'espace ainsi créé et s'y connecter à sa place.
out([
    'ok' => true,
    'zone' => $r['zone'],
    'mails' => $r['mails'],
    // Plus de compte espace candidat (oct. 2026) : ni 'account' ni 'portalUrl'.
]);

/**
 * Enregistre une candidature — LE chemin de toute arrivée de lead : la page
 * franchise (POST /lead) comme les formulaires Facebook / Instagram
 * (POST /meta/leads). Crée, dans UNE transaction :
 *   1. le lead brut          -> crm_fl_leads
 *   2. le compte portail     -> crm_cd_candidates (idempotent sur l'e-mail)
 *   3. la fiche CRM          -> crm_candidates, étape 0 (sauf si déjà suivie),
 *      complète : colonnes de la source, note, langue
 * puis, pour un dossier déjà suivi, pose la note et la date d'activité, et
 * envoie l'accusé de réception et la notification à l'équipe — hors
 * transaction : un incident d'envoi ne fait jamais perdre une candidature.
 *
 * $l : first, last, email, phone, message, zone (choix), zoneWish, lang,
 *      langExplicit, source (crm_fl_leads.source) ; facultatifs : note (posée sur
 *      la fiche, nouvelle ou non), noteNouvelle (remplace `note` sur une fiche
 *      NOUVELLE : elle seule dit comment le lead a été routé), auteur (de la
 *      note), crm (colonnes de la
 *      fiche à poser à la création : phone, first_name, last_name, source,
 *      campaign_id, opp_id, postal_code), origine (dit aux e-mails d'où vient
 *      la demande), zoneForcee ({name, oppId} : emplacement imposé par la
 *      campagne ou le formulaire Meta, publié ou non ; une fiche déjà suivie
 *      n'est jamais réorientée), arriveeLe ('Y-m-d H:i:s', fuseau de NOW() :
 *      date réelle de la demande — formulaire Meta rempli il y a des jours ;
 *      absente = NOW()), silencieux (import de l'historique : fiche créée ou
 *      complétée, mais ni compte espace candidat ni AUCUN e-mail).
 *
 * @return array{zone: string, mails: array, status: string, crmExisting: bool}|null  null = échec base
 */
/**
 * Zone de la province (client, 5 nov. 2026 : « si le formulaire ne désigne pas d'emplacement ciblé, on prend la zone
 * de la province ») : la localisation « Province de … » / « Région de Bruxelles-Capitale » (posées par le CRM,
 * crm_opp_provinces_2026_11) de la province du code postal ; sans code postal, un code postal écrit dans la réponse,
 * puis le nom d'une province (« Oost-Vlaanderen », « Hainaut »). Null : rien de sûr.
 */
function fl_province_du_cp(int $n): ?string
{
    if ($n === 2070) return 'flandre-orientale';
    return match (true) {
        $n >= 1000 && $n <= 1299 => 'bruxelles',
        $n >= 1300 && $n <= 1499 => 'brabant-wallon',
        ($n >= 1500 && $n <= 1999) || ($n >= 3000 && $n <= 3499) => 'brabant-flamand',
        $n >= 2000 && $n <= 2999 => 'anvers',
        $n >= 3500 && $n <= 3999 => 'limbourg',
        $n >= 4000 && $n <= 4999 => 'liege',
        $n >= 5000 && $n <= 5999 => 'namur',
        ($n >= 6000 && $n <= 6599) || ($n >= 7000 && $n <= 7999) => 'hainaut',
        $n >= 6600 && $n <= 6999 => 'luxembourg',
        $n >= 8000 && $n <= 8999 => 'flandre-occidentale',
        $n >= 9000 && $n <= 9999 => 'flandre-orientale',
        default => null,
    };
}
function fl_norm_lieu(string $s): string
{
    $s = mb_strtolower(trim($s), 'UTF-8');
    $s = strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'ô' => 'o', 'î' => 'i', 'ï' => 'i', 'û' => 'u', 'ü' => 'u', 'ç' => 'c']);
    return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z]+/', ' ', $s)));
}
function fl_zone_province(PDO $pdo, string $cp, string $texte): ?array
{
    $cle = null; $via = '';
    $n = (int) preg_replace('/\D/', '', $cp);
    if ($n >= 1000 && $n <= 9999 && ($cle = fl_province_du_cp($n))) $via = 'code postal ' . $n;
    if (!$cle && preg_match('/\b([1-9]\d{3})\b/', $texte, $m) && ($cle = fl_province_du_cp((int) $m[1]))) $via = 'code postal ' . $m[1];
    if (!$cle) {
        $t = ' ' . fl_norm_lieu($texte) . ' ';
        foreach (FL_PROVINCES as $k => $vs) {
            foreach ($vs as $v) if (str_contains($t, ' ' . $v . ' ')) { $cle = $k; $via = 'réponse « ' . mb_substr(trim($texte), 0, 60) . ' »'; break 2; }
        }
    }
    if (!$cle) return null;
    try {
        $villes = ['anvers', 'antwerpen', 'liege', 'luik', 'namur', 'namen', 'luxembourg', 'luxemburg', 'bruxelles', 'brussel', 'brussels'];
        foreach ($pdo->query('SELECT id, city, spot FROM crm_cd_opportunities WHERE archived = 0 ORDER BY id')->fetchAll() as $o) {
            $c = trim((string) $o['city']);
            $estRegion = (bool) preg_match('/^\s*(province|provincie|r[ée]gion|gewest)\b/iu', $c);
            $nom = trim((string) preg_replace('/^(province|provincie|prov|region|gewest)\s+(de la|du|de|d|van)?\s*/', '', fl_norm_lieu($c)));
            if ($nom === '' || (!$estRegion && in_array($nom, $villes, true))) continue;
            if (in_array($nom, FL_PROVINCES[$cle], true)) {
                $lib = fl_opp_nom($o) ?: $c;
                return ['name' => $lib, 'oppId' => (int) $o['id'], 'via' => $via];
            }
        }
    } catch (Throwable $e) { error_log('zone province: ' . $e->getMessage()); }
    return null;
}

function fl_enregistrer_lead(PDO $pdo, array $l): ?array
{
    $first = (string) $l['first'];
    $last = (string) ($l['last'] ?? '');
    $email = strtolower((string) $l['email']);
    $phone = (string) ($l['phone'] ?? '');
    $message = (string) ($l['message'] ?? '');
    $zoneChoice = (string) ($l['zone'] ?? '');
    $zoneWish = (string) ($l['zoneWish'] ?? '');
    $lang = tr_lang($l['lang'] ?? 'fr');
    $langExplicit = !empty($l['langExplicit']);
    $auteur = (string) ($l['auteur'] ?? 'Formulaire site');
    $silencieux = !empty($l['silencieux']);
    // Date de la demande quand elle n'est pas « maintenant » (lead Meta lu
    // après coup). Format vérifié : elle part telle quelle dans les requêtes.
    $arrivee = is_string($l['arriveeLe'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $l['arriveeLe']) ? $l['arriveeLe'] : null;

    // Colonnes `lang` posées AVANT la transaction (un ALTER TABLE la validerait).
    fl_lang_ensure($pdo);

    // Seul un emplacement publié est accepté ; « emplacement de mon choix », vide ou
    // valeur inconnue ⇒ localisation « En attente » (le CRM l'attribuera plus tard).
    // L'emplacement choisi donne aussi son identifiant à la fiche (opp_id) :
    // `zone` n'est qu'un libellé, « qui travaille sur Namur ? » passe par lui.
    $zone = PENDING_ZONE;
    $oppZone = null;
    // zoneForcee (chemin Meta seulement, jamais le corps de POST /lead) : le
    // magasin de la campagne du lead, retenu même s'il n'est pas publié sur
    // la page — pourvu qu'il existe et ne soit pas archivé (attribué ou
    // retiré entre-temps). Libellé relu en base, même fabrique que la liste publiée.
    // Refusé : retour à la règle commune.
    $impose = false;
    $forcee = is_array($l['zoneForcee'] ?? null) ? $l['zoneForcee'] : [];
    if ((int) ($forcee['oppId'] ?? 0) > 0) {
        try {
            $st = $pdo->prepare('SELECT id, city, spot FROM crm_cd_opportunities WHERE id = ? AND archived = 0');
            $st->execute([(int) $forcee['oppId']]);
            $o = $st->fetch();
            $nom = $o ? (fl_opp_nom($o) ?: trim((string) ($forcee['name'] ?? ''))) : '';
            if ($nom !== '') { $zone = $nom; $oppZone = (int) $o['id']; $impose = true; }
        } catch (Throwable $e) { error_log('lead emplacement imposé: ' . $e->getMessage()); }
    }
    if (!$impose) foreach (landing_zones($pdo, true) as $zz) {
        if ($zz['name'] === $zoneChoice) { $zone = $zoneChoice; $oppZone = $zz['oppId'] ?? null; break; }
    }
    if ($zone !== PENDING_ZONE) $zoneWish = '';
    $colonnes = !empty($l['crm']) && is_array($l['crm']) ? $l['crm'] : [];
    // Aucun emplacement désigné : la zone de sa province (code postal, sinon ce qu'il a écrit). La demande reste
    // notée (« Emplacement souhaité ») : la province n'est qu'un premier rangement.
    $noteProvince = '';
    if ($zone === PENDING_ZONE && !$impose) {
        $pz = fl_zone_province($pdo, (string) ($colonnes['postal_code'] ?? ''), trim($zoneWish . ' ' . (string) ($colonnes['localite'] ?? '')));
        if ($pz) {
            $zone = $pz['name']; $oppZone = $pz['oppId'];
            $noteProvince = 'Aucun emplacement ciblé : rattaché à la zone « ' . $pz['name'] . ' » (' . $pz['via'] . ').';
        }
    }
    // Le téléphone de la demande (page franchise) : sans lui, la fiche nouvelle
    // n'avait pas de numéro — ni « 📞 Appeler », ni SMS du premier e-mail.
    if (trim((string) ($colonnes['phone'] ?? '')) === '' && trim((string) ($l['phone'] ?? '')) !== '') $colonnes['phone'] = mb_substr(trim((string) $l['phone']), 0, 40);
    if ($impose || (($colonnes['opp_id'] ?? null) === null && $oppZone !== null)) $colonnes['opp_id'] = $oppZone;

    $pdo->beginTransaction();
    try {
        // 1. raw lead
        $pdo->prepare('INSERT INTO crm_fl_leads (first_name,last_name,email,phone,message,zone,zone_wish,source,created_at) VALUES (?,?,?,?,?,?,?,?,COALESCE(?, NOW()))')
            ->execute([$first, $last, $email, $phone, $message, $zone, $zoneWish !== '' ? $zoneWish : null, (string) ($l['source'] ?? 'franchise-landing'), $arrivee]);

        // 2. (plus de compte espace candidat : il n'existe plus, oct. 2026)
        $existing = false;
        $account = ['email' => $email, 'created' => false, 'password' => null];

        // 3. CRM candidate at stage 0 (skip if this e-mail is already tracked)
        $st = $pdo->prepare('SELECT 1 FROM crm_candidates WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        $crmExisting = (bool) $st->fetchColumn();
        if (!$crmExisting) {
            $pos = (int) $pdo->query('SELECT COALESCE(MAX(position),-1)+1 FROM crm_candidates')->fetchColumn();
            $pdo->prepare(
                'INSERT INTO crm_candidates (position,name,email,zone,stage_idx,waiting,updated_label)
                 VALUES (?,?,?,?,0,0,?)'
            )->execute([$pos, trim($first . ' ' . $last), $email, $zone, "aujourd'hui"]);
            $cid = (int) $pdo->lastInsertId();

            if ($noteProvince !== '') {
                $pdo->prepare('INSERT INTO crm_notes (candidate_id,position,body,is_private,author,date_label) VALUES (?,0,?,0,?,?)')
                    ->execute([$cid, $noteProvince, $auteur, "aujourd'hui"]);
            }
            // la commune souhaitée est reprise en annotation pour l'équipe
            if ($zoneWish !== '') {
                $pdo->prepare('INSERT INTO crm_notes (candidate_id,position,body,is_private,author,date_label) VALUES (?,0,?,0,?,?)')
                    ->execute([$cid, 'Emplacement souhaité : ' . $zoneWish, $auteur, "aujourd'hui"]);
            }

            // La fiche nouvelle est écrite COMPLÈTE avant le commit : colonnes
            // de la source, note, langue. Elle ne fait plus avancer state_rev
            // (voir plus bas) : un onglet CRM qui la lirait entre le commit et
            // des écritures faites après la verrait à moitié, et pourrait la
            // réécrire ainsi à sa prochaine sauvegarde sans que rien ne l'arrête.
            // Colonnes de la source sur une fiche NOUVELLE seulement — une fiche
            // suivie par l'équipe garde ses réglages. Chaque colonne pour son
            // compte : une colonne absente (refusée dès la préparation) ne fait
            // rien perdre et n'annule pas la transaction.
            foreach (['phone', 'first_name', 'last_name', 'source', 'campaign_id', 'opp_id', 'postal_code', 'localite'] as $col) {
                if (!array_key_exists($col, $colonnes) || $colonnes[$col] === null || $colonnes[$col] === '') continue;
                try { $pdo->prepare("UPDATE crm_candidates SET $col = ? WHERE id = ?")->execute([$colonnes[$col], $cid]); }
                catch (Throwable $e) { error_log("lead crm $col: " . $e->getMessage()); }
            }
            // Note de la source (réponses d'un formulaire Facebook…) — avec,
            // sur une fiche nouvelle, ce qui a décidé de son emplacement.
            $noteFiche = (string) ($l['noteNouvelle'] ?? $l['note'] ?? '');
            if ($noteFiche !== '') {
                try {
                    $pdo->prepare('INSERT INTO crm_notes (candidate_id,position,body,is_private,author,date_label) VALUES (?,0,?,0,?,?)')
                        ->execute([$cid, $noteFiche, $auteur, "aujourd'hui"]);
                } catch (Throwable $e) { error_log('lead note: ' . $e->getMessage()); }
            }
            // Une fiche nouvelle prend la langue de la demande.
            try { $pdo->prepare('UPDATE crm_candidates SET lang = ? WHERE id = ?')->execute([$lang, $cid]); }
            catch (Throwable $e) { error_log('franchise lang: ' . $e->getMessage()); }
            // Heure d'arrivée du lead : « Nouveau lead à appeler » (Parcours →
            // À traiter) se compte à partir d'elle. Colonne posée par le CRM.
            try { $pdo->prepare('UPDATE crm_candidates SET lead_at = COALESCE(?, NOW()) WHERE id = ?')->execute([$arrivee, $cid]); }
            catch (Throwable $e) { /* colonne pas encore créée par le CRM */ }
            // Fiche datée du jour de la demande, pas de sa lecture : un lead
            // importé deux mois après coup n'est pas « encodé aujourd'hui »
            // (badge de fraîcheur, ancienneté du dossier).
            if ($arrivee !== null) {
                try { $pdo->prepare('UPDATE crm_candidates SET created_at = ? WHERE id = ?')->execute([$arrivee, $cid]); }
                catch (Throwable $e) { error_log('lead created_at: ' . $e->getMessage()); }
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('franchise api: ' . $e->getMessage());
        return null;
    }

    // Langue posée APRÈS l'enregistrement, chaque écriture pour son compte : une
    // colonne absente (droits insuffisants pour la créer) ne doit jamais faire
    // perdre une candidature. Une fiche qui existait déjà ne change de langue que
    // sur un choix explicite — sinon une simple détection du navigateur, ou la
    // langue d'une campagne Meta, écraserait un réglage fait par l'équipe.
    try { $pdo->prepare('UPDATE crm_fl_leads SET lang = ? WHERE email = ? ORDER BY id DESC LIMIT 1')->execute([$lang, $email]); }
    catch (Throwable $e) { /* colonne absente : la demande reste enregistrée */ }

    $suivi = null;
    if ($crmExisting) {
        // Dossier DÉJÀ suivi : la fiche existante reçoit ce qui est nouveau,
        // et seulement cela. Chaque écriture fait avancer state_rev : un onglet
        // CRM ouvert sur l'ancien état réécrirait sinon, à sa prochaine
        // sauvegarde, la fiche d'avant (sans la note, l'ancienne langue,
        // l'ancienne date d'activité).
        $bump = false;
        // Note de la source (réponses d'un formulaire Facebook…) — une seconde
        // demande se lit dans le fil.
        if (!empty($l['note'])) {
            try {
                $st = $pdo->prepare('SELECT id FROM crm_candidates WHERE email = ? LIMIT 1');
                $st->execute([$email]);
                $cid = (int) $st->fetchColumn();
                if ($cid > 0) {
                    $pdo->prepare('INSERT INTO crm_notes (candidate_id,position,body,is_private,author,date_label) VALUES (?,0,?,0,?,?)')
                        ->execute([$cid, (string) $l['note'], $auteur, "aujourd'hui"]);
                    $bump = true;
                }
            } catch (Throwable $e) { error_log('lead note: ' . $e->getMessage()); }
        }
        // Il a refait une demande : c'est un signe de vie. Le dossier quitte
        // « Dormants » et remonte dans le tri par immobilité (last_activity_at)…
        // … et c'est une nouvelle ARRIVÉE (lead_at) : resté à l'étape 1 sans
        // que personne l'ait appelé, il revient dans « Nouveau lead à
        // appeler ». Sans elle, la date d'activité le faisait passer pour déjà
        // traité.
        // Demande datée (lead Meta lu après coup) : ces dates n'avancent que
        // si elle est plus récente — une demande vieille de deux mois ne fait
        // pas passer un dossier pour « arrivé tout à l'heure », ni ne recule
        // une arrivée plus récente.
        foreach (['last_activity_at', 'lead_at'] as $col) {
            try {
                if ($arrivee === null) {
                    $st = $pdo->prepare("UPDATE crm_candidates SET $col = NOW() WHERE email = ?");
                    $st->execute([$email]);
                } else {
                    $st = $pdo->prepare("UPDATE crm_candidates SET $col = ? WHERE email = ? AND ($col IS NULL OR $col < ?)");
                    $st->execute([$arrivee, $email, $arrivee]);
                }
                if ($st->rowCount() > 0) $bump = true;
            } catch (Throwable $e) { /* colonne pas encore créée par le CRM : la demande reste enregistrée */ }
        }
        if ($langExplicit) {
            try {
                $st = $pdo->prepare('UPDATE crm_candidates SET lang = ? WHERE email = ?');
                $st->execute([$lang, $email]);
                if ($st->rowCount() > 0) $bump = true;
            } catch (Throwable $e) { error_log('franchise lang: ' . $e->getMessage()); }
        }
        if ($bump) fl_bump($pdo, 'state_rev');
        // Où en est ce dossier, pour la notification à l'équipe — et sa
        // langue, celle de tous ses e-mails (l'accusé éventuel compris).
        $suivi = fl_dossier_suivi($pdo, $email);
    } else {
        // Fiche NOUVELLE : state_seen, PAS state_rev. Un onglet CRM ouvert ne
        // peut plus l'effacer (write_state ne supprime plus les fiches absentes
        // de ce qu'il reçoit) ; il doit seulement la VOIR, et GET /state le lui
        // signale par `seen`. Faire avancer state_rev ne servait qu'à refuser
        // la sauvegarde suivante : chaque lead d'une campagne valait un faux
        // « un autre consultant a enregistré » au consultant en pleine fiche.
        fl_bump($pdo, 'state_seen');
    }
    // Compte portail : la langue de la fiche quand elle existait déjà (un
    // compte ouvert pour un dossier suivi suit ce dossier), sinon celle de la
    // demande.
    if ($account['created'] || $langExplicit) {
        try { $pdo->prepare('UPDATE crm_cd_candidates SET lang = ? WHERE email = ?')->execute([$suivi['lang'] ?? $lang, $email]); }
        catch (Throwable $e) { /* compte portail sans colonne : la fiche CRM fait foi */ }
    }

    // Import silencieux : rien ne part, rien n'est journalisé comme envoyé —
    // ni accusé, ni notification à l'équipe. La note de la fiche le dit.
    // 'silent' = aucun compte espace candidat ouvert (voir plus haut).
    if ($silencieux) {
        return ['zone' => $zone, 'mails' => ['candidate' => false, 'team' => false],
            'status' => $existing ? 'existing' : 'silent', 'crmExisting' => $crmExisting];
    }

    // La demande est enregistrée : les e-mails partent ensuite, hors transaction,
    // pour qu'un incident d'envoi ne fasse jamais perdre une candidature.
    $mails = lead_mails($pdo, [
        'first' => $first, 'last' => $last, 'email' => $email,
        'phone' => $phone, 'message' => $message, 'zone' => $zone,
        'accountCreated' => $account['created'], 'accountPassword' => $account['password'],
        // Dossier suivi : SA langue (celle de la fiche), pas celle de la page
        // ou du formulaire — elles ne coïncident que sur un choix explicite.
        'lang' => $suivi['lang'] ?? $lang, 'origine' => $l['origine'] ?? null,
        'existing' => $crmExisting, 'suivi' => $suivi,
    ]);

    // Le mot de passe n'existant nulle part ailleurs que dans cet e-mail, un envoi
    // qui échoue laisserait un espace candidat auquel personne ne peut se connecter.
    // Dans ce cas on retire le compte tout juste créé : la candidature reste
    // enregistrée (crm_fl_leads + fiche CRM) et l'équipe voit l'échec dans la
    // Messagerie. Le compte sera recréé au prochain envoi réussi.
    return ['zone' => $zone, 'mails' => $mails, 'status' => $crmExisting ? 'existing' : 'created', 'crmExisting' => $crmExisting];
}

