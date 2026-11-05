<?php
/**
 * L'Atelier By — Espace Candidat : JSON API front controller.
 *
 * Routes (all prefixed by /api when deployed under the document root):
 *   GET  /bootstrap                 full portal payload for the logged-in candidate
 *   GET  /candidate                 candidate + derived state
 *   GET  /journey                   the 8 journey steps
 *   GET  /badges                    badge collection + earned state
 *   GET  /videos                    vidéothèque + progress
 *   GET  /documents                 documents (level-filtered)
 *   GET  /locations                 map pins
 *   GET  /opportunities             opening opportunities carousel
 *   GET  /investors                 anonymised investor partners
 *   GET  /agenda                    bookable slots grouped by day + current booking
 *   POST /application               submit candidature form -> unlock level 2
 *   POST /quiz                       pass the concept quiz -> award "Connaisseur"
 *   POST /appointments  {slot_id}    book an interview slot
 *   POST /interest      {kind,ref}   register interest in a location/opportunity
 *   POST /me/lang       {lang}       langue du candidat (fr|nl|en) → crm_candidates.lang
 */

declare(strict_types=1);

// Production : jamais d'erreur PHP dans la réponse JSON (fuite de chemins /
// corruption du corps) — tout va dans le log serveur.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require_once __DIR__ . '/traduction.php';
require_once __DIR__ . '/formulaires.php';
require_once __DIR__ . '/projets.php';
$config = require __DIR__ . '/config.php';
$GLOBALS['app_config'] = $config;

// Cookie de session durci : HttpOnly (illisible en JS), SameSite=Lax (bloque
// les requêtes cross-site porteuses du cookie → protège les routes mutantes),
// Secure dès que la connexion est en HTTPS (détection proxy incluse). Le
// Secure est conditionnel pour ne pas casser le développement en http://.
$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secureCookie, 'httponly' => true, 'samesite' => 'Lax']);
session_start();

/** Réglage du CRM (table crm_settings, même base) — null si absent. */
function setting(string $key): ?string
{
    static $cache = [];
    if (array_key_exists($key, $cache)) return $cache[$key];
    if (cles_est($key) && ($c = cles_lire(db(), $key)) !== null) return $cache[$key] = $c;   // crm_keys (chiffrée) d'abord
    try {
        $st = db()->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $cache[$key] = ($v === false ? null : (string) $v);
    } catch (Throwable $e) {
        return $cache[$key] = null;
    }
}

/* ---- Langue du candidat ---------------------------------------------------
 * Tout ce que l'espace candidat lui montre ou lui envoie part dans SA langue
 * (fr, nl, en). La source de vérité est crm_candidates.lang : c'est elle que le
 * CRM lit pour ses e-mails d'étape. crm_cd_candidates.lang n'en est qu'une copie,
 * pour le compte portail dont la fiche CRM aurait disparu. */

/** Pose les colonnes `lang` si la migration du CRM n'est pas encore passée. */
function lang_ensure(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    foreach (['crm_candidates', 'crm_cd_candidates'] as $t) {
        try {
            if (!db()->query("SHOW COLUMNS FROM `$t` LIKE 'lang'")->fetch()) {
                db()->exec("ALTER TABLE `$t` ADD COLUMN lang CHAR(2) NOT NULL DEFAULT 'fr'");
            }
        } catch (Throwable $e) { /* colonne posée entre-temps, ou table absente : sans gravité */ }
    }
}

/** Langue d'un candidat, retrouvé par son e-mail : fiche CRM d'abord, compte portail ensuite. */
function lang_for_email(string $email, bool $fresh = false): string
{
    static $memo = [];
    $email = strtolower(trim($email));
    if ($email === '') return 'fr';
    if (!$fresh && isset($memo[$email])) return $memo[$email];
    lang_ensure();
    foreach (['SELECT lang FROM crm_candidates WHERE LOWER(TRIM(email)) = ? ORDER BY id DESC LIMIT 1',
              'SELECT lang FROM crm_cd_candidates WHERE LOWER(TRIM(email)) = ? LIMIT 1'] as $sql) {
        try {
            $st = db()->prepare($sql);
            $st->execute([$email]);
            $v = $st->fetchColumn();
            if ($v !== false && $v !== null) return $memo[$email] = tr_lang($v);
        } catch (Throwable $e) { /* colonne absente : on essaie la suivante */ }
    }
    return $memo[$email] = 'fr';
}

/**
 * Enregistre la langue d'un candidat, partout où le CRM et le portail la lisent.
 *
 * La révision d'état du CRM est incrémentée : sans ça, un onglet CRM resté
 * ouvert sur l'ancien état réécrirait l'ancienne langue à sa prochaine
 * sauvegarde.
 */
function lang_save(string $email, string $lang): void
{
    $email = strtolower(trim($email));
    $lang = tr_lang($lang);
    if ($email === '') return;
    lang_ensure();
    $changed = 0;
    try {
        $st = db()->prepare('UPDATE crm_candidates SET lang = ? WHERE LOWER(TRIM(email)) = ?');
        $st->execute([$lang, $email]);
        $changed = $st->rowCount();
    } catch (Throwable $e) { error_log('lang crm: ' . $e->getMessage()); }
    try { db()->prepare('UPDATE crm_cd_candidates SET lang = ? WHERE LOWER(TRIM(email)) = ?')->execute([$lang, $email]); }
    catch (Throwable $e) { /* compte portail sans colonne : la fiche CRM fait foi */ }
    if ($changed > 0) {
        try { db()->exec("UPDATE crm_settings SET svalue = svalue + 1 WHERE skey = 'state_rev'"); } catch (Throwable $e) { /* sans gravité */ }
    }
    lang_for_email($email, true);   // la suite de la requête lit la nouvelle langue
}

/** Langue de la réponse en cours : celle du candidat connecté (ou du jeton de questionnaire). */
function portal_lang(): string
{
    return tr_lang($GLOBALS['portal_lang'] ?? 'fr');
}

/**
 * Un contenu de la base (écrit en français dans le CRM) dans la langue du
 * candidat, pour l'affichage.
 *
 * Choix de performance : une page ne doit jamais attendre des dizaines
 * d'appels à l'IA. Le cache (crm_translations) sert tout ce qu'il connaît ;
 * pour le reste, une requête n'a droit qu'à un petit budget d'appels IA
 * (TX_IA_MAX appels et TX_IA_SECONDES de cumul) — au-delà, le texte part en
 * français. Chaque traduction obtenue est mise en cache : la page se complète
 * d'elle-même au fil des visites suivantes. Pas de file asynchrone ici (pas de
 * tâche de fond sur cet hébergement), d'où ce plafond par requête.
 */
const TX_IA_MAX = 12;
const TX_IA_SECONDES = 6.0;
function tx($fr): string
{
    $fr = (string) ($fr ?? '');
    $lang = portal_lang();
    if ($lang === 'fr' || trim($fr) === '') return $fr;
    static $memo = [];
    static $appels = 0;
    static $duree = 0.0;
    $k = $lang . '|' . $fr;
    if (array_key_exists($k, $memo)) return $memo[$k];
    $r = tr_lookup(db(), $fr, $lang);
    if ($r) return $memo[$k] = (string) $r['txt'];
    if ($appels >= TX_IA_MAX || $duree >= TX_IA_SECONDES) return $memo[$k] = $fr;
    $appels++;
    $t0 = microtime(true);
    $out = tr_text(db(), $fr, $lang, true);   // repli français si l'IA échoue
    $duree += microtime(true) - $t0;
    return $memo[$k] = $out;
}

/**
 * Prépare d'un coup la traduction d'une LISTE de textes (un questionnaire : nom,
 * introduction, questions, aides, choix, lieux des créneaux).
 *
 * `tx` traduit texte par texte sous un plafond de 12 appels : un questionnaire
 * de quinze questions avec leurs aides et leurs choix dépasse cent textes, et
 * le candidat qui basculait en néerlandais lisait une page à moitié française.
 * Ici, tout ce que le cache ne connaît pas part en lots de 40 dans UN appel IA
 * chacun (`tr_ai_lot`, même cache, une traduction relue l'emporte toujours) ;
 * `tx` relit ensuite le cache. Au plus TX_LOTS_MAX lots par requête ; ce qui
 * reste (lot refusé, IA absente) retombe sur `tx` et son plafond.
 */
const TX_LOTS_MAX = 4;
function tx_lot(array $textes, string $contexte): void
{
    $lang = portal_lang();
    if ($lang === 'fr') return;
    $manque = [];
    foreach ($textes as $t) {
        $t = (string) $t;
        if (trim($t) === '' || isset($manque[$t])) continue;
        if (!tr_lookup(db(), $t, $lang)) $manque[$t] = true;
    }
    if (!$manque) return;
    foreach (array_slice(array_chunk(array_keys($manque), 40), 0, TX_LOTS_MAX) as $lot) {
        tr_ai_lot(db(), $lot, $lang, $contexte);
    }
}

/**
 * Textes FIXES de l'espace candidat (messages d'erreur, libellés d'état,
 * e-mail de mot de passe, réponses automatiques de la messagerie). Relus,
 * jamais traduits par l'IA. Dictionnaire local : traduction.php est partagé à
 * l'identique avec le CRM et la page franchise, on n'y ajoute pas nos phrases.
 */
function pl_t(string $key, array $vars = [], ?string $lang = null): string
{
    static $d = [
        'journey_closed' => ['fr' => 'Votre parcours a été clôturé. Contactez votre interlocuteur.', 'nl' => 'Uw traject werd afgesloten. Neem contact op met uw contactpersoon.', 'en' => 'Your application process has been closed. Please contact your advisor.'],
        'slot_gone'      => ['fr' => "Ce créneau n'existe plus.", 'nl' => 'Dit tijdslot bestaat niet meer.', 'en' => 'This time slot no longer exists.'],
        'slot_taken'     => ['fr' => "Ce créneau vient d'être pris. Choisissez-en un autre.", 'nl' => 'Dit tijdslot is net ingenomen. Kies een ander.', 'en' => 'This time slot has just been taken. Please choose another one.'],
        'answer_one'     => ['fr' => 'Répondez au moins à une question avant de valider.', 'nl' => 'Beantwoord minstens één vraag voordat u bevestigt.', 'en' => 'Please answer at least one question before submitting.'],
        'pick_slot'      => ['fr' => 'Choisissez un créneau avant de valider.', 'nl' => 'Kies een tijdslot voordat u bevestigt.', 'en' => 'Please choose a time slot before submitting.'],
        'q_required'     => ['fr' => 'La question « {q} » est obligatoire.', 'nl' => 'De vraag « {q} » is verplicht.', 'en' => 'The question “{q}” is required.'],
        'pick_slot_for'  => ['fr' => 'Choisissez un créneau pour « {q} ».', 'nl' => 'Kies een tijdslot voor « {q} ».', 'en' => 'Please choose a time slot for “{q}”.'],
        'forgot_done'    => ['fr' => 'Si un compte existe pour cette adresse, un code vient de lui être envoyé.', 'nl' => 'Als er een account bestaat voor dit adres, werd er zonet een code naar verstuurd.', 'en' => 'If an account exists for this address, a code has just been sent to it.'],
        'bad_link'       => ['fr' => "Ce lien n'est plus valable. Demandez-en un nouveau depuis l'écran de connexion.", 'nl' => 'Deze link is niet meer geldig. Vraag een nieuwe aan via het inlogscherm.', 'en' => 'This link is no longer valid. Request a new one from the login screen.'],
        'bad_token'      => ['fr' => "Ce lien n'est plus valable.", 'nl' => 'Deze link is niet meer geldig.', 'en' => 'This link is no longer valid.'],
        'weak_password'  => ['fr' => "Choisissez un mot de passe d'au moins 8 caractères.", 'nl' => 'Kies een wachtwoord van minstens 8 tekens.', 'en' => 'Please choose a password of at least 8 characters.'],
        'pw_exists'      => ['fr' => 'Un mot de passe existe déjà. Utilisez « mot de passe oublié » pour le changer.', 'nl' => 'Er bestaat al een wachtwoord. Gebruik « wachtwoord vergeten » om het te wijzigen.', 'en' => 'A password already exists. Use “forgot password” to change it.'],
        'st_closed'      => ['fr' => 'Parcours clôturé', 'nl' => 'Traject afgesloten', 'en' => 'Process closed'],
        'st_done'        => ['fr' => 'Parcours abouti', 'nl' => 'Traject voltooid', 'en' => 'Process completed'],
        'st_valid'       => ['fr' => 'Candidat validé', 'nl' => 'Kandidaat goedgekeurd', 'en' => 'Application approved'],
        'st_review'      => ['fr' => "Dossier en cours d'analyse", 'nl' => 'Dossier wordt geanalyseerd', 'en' => 'Application under review'],
        'ag_booked'      => ['fr' => 'Entretien réservé · {quand}', 'nl' => 'Gesprek gereserveerd · {quand}', 'en' => 'Interview booked · {quand}'],
        'ag_todo'        => ['fr' => 'Entretien à planifier', 'nl' => 'Gesprek in te plannen', 'en' => 'Interview to be scheduled'],
        'vid_n2'         => ['fr' => 'Niveau 2', 'nl' => 'Niveau 2', 'en' => 'Level 2'],
        'vid_seen'       => ['fr' => 'Vu', 'nl' => 'Bekeken', 'en' => 'Watched'],
        'type_telephone' => ['fr' => 'Téléphone', 'nl' => 'Telefoon', 'en' => 'Phone call'],
        'type_visio'     => ['fr' => 'Visioconférence', 'nl' => 'Videogesprek', 'en' => 'Video call'],
        'type_physique'  => ['fr' => 'Sur place', 'nl' => 'Ter plaatse', 'en' => 'In person'],
        'type_rdv'       => ['fr' => 'Rendez-vous', 'nl' => 'Afspraak', 'en' => 'Appointment'],
        'chat_qui'       => ['fr' => 'votre consultant', 'nl' => 'uw consultant', 'en' => 'your advisor'],
        'chat_dispo'     => ['fr' => "C'est noté ✅ {qui} voit vos disponibilités dans votre dossier et vous joindra sur ces créneaux.", 'nl' => 'Genoteerd ✅ {qui} ziet uw beschikbaarheden in uw dossier en contacteert u op die momenten.', 'en' => 'Noted ✅ {qui} can see your availability in your file and will reach you at those times.'],
        'chat_auto'      => ['fr' => "Merci pour votre message ! Ceci n'est pas un robot : posez toutes vos questions, {qui} vous lit et vous répond dès que possible.", 'nl' => 'Bedankt voor uw bericht! Dit is geen robot: stel gerust al uw vragen, {qui} leest mee en antwoordt u zo snel mogelijk.', 'en' => 'Thank you for your message! This is not a bot: ask all your questions, {qui} reads them and will reply as soon as possible.'],
        // E-mail « mot de passe oublié ».
        'mdp_objet'      => ['fr' => "Votre accès — Espace candidat L'Atelier By", 'nl' => "Uw toegang — Kandidatenruimte L'Atelier By", 'en' => "Your access — L'Atelier By candidate area"],
        'mdp_bonjour'    => ['fr' => 'Bonjour {prenom},', 'nl' => 'Beste {prenom},', 'en' => 'Dear {prenom},'],
        'mdp_bonjour_seul' => ['fr' => 'Bonjour,', 'nl' => 'Beste,', 'en' => 'Hello,'],
        'mdp_intro'      => ['fr' => "Voici votre accès à votre espace candidat L'Atelier By.", 'nl' => "Hier is uw toegang tot uw kandidatenruimte bij L'Atelier By.", 'en' => "Here is your access to your L'Atelier By candidate area."],
        'mdp_btn'        => ['fr' => 'Ouvrir mon espace', 'nl' => 'Mijn ruimte openen', 'en' => 'Open my area'],
        'mdp_lien'       => ['fr' => "Ce lien vous connecte directement. À l'arrivée, vous pourrez choisir votre mot de passe pour vos prochaines visites.\nIl est valable 24 heures.", 'nl' => "Via deze link bent u meteen ingelogd. Daarna kunt u een wachtwoord kiezen voor uw volgende bezoeken.\nDe link is 24 uur geldig.", 'en' => "This link signs you in directly. Once inside, you can choose a password for your next visits.\nIt is valid for 24 hours."],
        'mdp_code_secours' => ['fr' => "Le lien ne fonctionne pas ? Utilisez ce code sur l'écran de connexion : {code} (valable 30 minutes, une seule fois).", 'nl' => 'Werkt de link niet? Gebruik deze code op het inlogscherm: {code} (30 minuten geldig, één keer bruikbaar).', 'en' => "Link not working? Use this code on the login screen: {code} (valid for 30 minutes, single use)."],
        'mdp_code'       => ['fr' => "Votre code : {code}\n\nSaisissez-le sur l'écran de connexion avec le mot de passe de votre choix.\nCe code est valable 30 minutes et ne fonctionne qu'une fois.", 'nl' => "Uw code: {code}\n\nVoer hem in op het inlogscherm, samen met het wachtwoord van uw keuze.\nDeze code is 30 minuten geldig en werkt maar één keer.", 'en' => "Your code: {code}\n\nEnter it on the login screen together with the password of your choice.\nThis code is valid for 30 minutes and works only once."],
        'mdp_ignorer'    => ['fr' => "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message : rien ne change pour votre compte.", 'nl' => 'Hebt u dit niet zelf aangevraagd? Negeer dan dit bericht: er verandert niets aan uw account.', 'en' => 'If you did not make this request, simply ignore this message: nothing changes for your account.'],
        // Confirmation de rendez-vous (modèles par défaut, invitation .ics).
        'rdv_objet'      => ['fr' => "Votre rendez-vous L'Atelier By — {date}", 'nl' => "Uw afspraak bij L'Atelier By — {date}", 'en' => "Your L'Atelier By appointment — {date}"],
        'rdv_corps'      => ['fr' => "Bonjour {prenom},\n\nVotre rendez-vous est confirmé : {date}.\n{lieu}\n\nÀ très bientôt,\nL'équipe L'Atelier By", 'nl' => "Beste {prenom},\n\nUw afspraak is bevestigd: {date}.\n{lieu}\n\nTot binnenkort,\nHet team van L'Atelier By", 'en' => "Dear {prenom},\n\nYour appointment is confirmed: {date}.\n{lieu}\n\nSee you soon,\nThe L'Atelier By team"],
        'rdv_sms'        => ['fr' => "Bonjour {prenom}, votre rendez-vous L'Atelier By est confirmé : {date}. À bientôt !", 'nl' => "Beste {prenom}, uw afspraak bij L'Atelier By is bevestigd: {date}. Tot binnenkort!", 'en' => "Hello {prenom}, your L'Atelier By appointment is confirmed: {date}. See you soon!"],
        'rdv_prenom_defaut' => ['fr' => 'bonjour', 'nl' => 'kandidaat', 'en' => 'candidate'],
        'ics_desc'       => ['fr' => 'Rendez-vous avec {nom}.', 'nl' => 'Afspraak met {nom}.', 'en' => 'Appointment with {nom}.'],
        'ics_vous'       => ['fr' => 'vous', 'nl' => 'u', 'en' => 'you'],
        'ics_fichier'    => ['fr' => 'rendez-vous.ics', 'nl' => 'afspraak.ics', 'en' => 'appointment.ics'],
    ];
    $lang = tr_lang($lang ?? portal_lang());
    $s = $d[$key][$lang] ?? ($d[$key]['fr'] ?? $key);
    foreach ($vars as $k => $v) $s = str_replace('{' . $k . '}', (string) $v, $s);
    return $s;
}

/** Une section de l'espace candidat est-elle activée ? (paramètres du CRM, oui par défaut) */
function section_on(string $key): bool
{
    return setting('portal_sec_' . $key) !== '0';
}

/**
 * Une section désactivée dans le CRM ne doit pas seulement disparaître du menu :
 * son contenu ne doit plus sortir de l'API. Sans ça, n'importe qui pouvait lire
 * /investors ou /documents en tapant l'URL alors que la section était coupée.
 */
function require_section(string $key): void
{
    if (!section_on($key)) json_out(['error' => 'section_disabled'], 403);
}

/**
 * Étape du parcours CRM à partir de laquelle l'espace candidat passe au
 * Niveau 2 (emplacements, montage financier, investisseurs). Réglable dans
 * Paramètres → Portail. Auparavant la deuxième étape suffisait : un candidat
 * à peine encodé voyait déjà les données confidentielles.
 */
function portal_n2_stage(): int
{
    $v = setting('portal_n2_stage');
    return $v === null ? 3 : max(1, (int) $v);
}

/** Un arrêt « abouti » (boutique ouverte) n'est pas un abandon : le portail reste ouvert. */
function closure_is_success(?string $reason): bool
{
    return $reason !== null && preg_match('/abouti|ouverte/i', $reason) === 1;
}

/** Niveau effectif du candidat (parcours CRM + clôture pris en compte). */
function candidate_level(int $cid): int
{
    return (int) derived_state(candidate_row($cid))['level'];
}

/** Contenus réservés au Niveau 2 : le refus vient du serveur, pas du navigateur. */
function require_level_2(int $cid): void
{
    if (candidate_level($cid) < 2) json_out(['error' => 'level_required', 'level' => 2], 403);
}

/**
 * Parcours arrêté par le consultant : le candidat garde la lecture de son
 * dossier, mais ne peut plus rien y déclencher (réserver un entretien, déposer
 * une candidature, manifester un intérêt).
 */
function require_active(int $cid): void
{
    if (derived_state(candidate_row($cid))['stopped']) {
        json_out(['error' => 'journey_closed', 'message' => pl_t('journey_closed')], 403);
    }
}


/* ---- Formulaires du parcours : lecture et réponses ------------------------
 * Les questions sont composées dans le CRM (crm_forms / crm_form_fields) et
 * rattachées à une étape par le micro-module « Questionnaire ». Le candidat y
 * répond ici ; ses réponses repartent dans sa fiche. */
function ensure_form_answers_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    db()->exec(
        'CREATE TABLE IF NOT EXISTS crm_form_answers (
           id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
           form_id      INT UNSIGNED NOT NULL,
           field_id     INT UNSIGNED NOT NULL,
           email        VARCHAR(190) NOT NULL,
           value        TEXT         NULL,
           submitted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
           UNIQUE KEY uq_answer (form_id, field_id, email),
           KEY idx_answers_email (email)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}

/** Définition d'un formulaire (questions ordonnées), ou null s'il n'existe pas. */
function form_definition(int $formId): ?array
{
    try {
        $st = db()->prepare('SELECT id, name, intro FROM crm_forms WHERE id = ? AND archived = 0');
        $st->execute([$formId]);
        $f = $st->fetch();
        if (!$f) return null;
        $fields = [];
        $st = db()->prepare('SELECT * FROM crm_form_fields WHERE form_id = ? ORDER BY position, id');
        $st->execute([$formId]);
        foreach ($st->fetchAll() as $r) {
            $opt = ($r['options'] !== null && $r['options'] !== '') ? json_decode((string) $r['options'], true) : null;
            $fields[] = [
                'id' => (int) $r['id'], 'label' => (string) $r['label'], 'ftype' => (string) $r['ftype'],
                'options' => is_array($opt) ? array_values(array_map('strval', $opt)) : [],
                'required' => (int) $r['required'] === 1, 'help' => (string) $r['help'],
            ];
        }
        return ['id' => (int) $f['id'], 'name' => (string) $f['name'], 'intro' => (string) $f['intro'], 'fields' => $fields];
    } catch (Throwable $e) { return null; }
}

/**
 * Le questionnaire tel que le candidat le lit, dans sa langue.
 *
 * Seul l'AFFICHAGE est traduit. Les options gardent leur valeur française
 * (`options`) — c'est elle que le navigateur renvoie, et le score du CRM est
 * indexé dessus ; le libellé traduit voyage à côté (`optionLabels`, même
 * ordre). La définition brute (form_definition) reste celle que lisent la
 * validation et la notification au consultant, en français.
 */
function form_for_display(array $def): array
{
    if (portal_lang() === 'fr') return $def;
    // Tout le questionnaire en un lot : sans ça, au-delà de douze textes non
    // encore traduits, la suite de la page restait en français.
    $textes = [$def['name'], $def['intro']];
    foreach ($def['fields'] as $f) {
        $textes[] = $f['label']; $textes[] = $f['help'];
        foreach ($f['options'] as $o) $textes[] = $o;
    }
    tx_lot($textes, tr_contexte('questionnaire'));
    $def['name'] = tx($def['name']);
    $def['intro'] = tx($def['intro']);
    foreach ($def['fields'] as &$f) {
        $f['label'] = tx($f['label']);
        $f['help'] = tx($f['help']);
        $f['optionLabels'] = array_map('tx', $f['options']);
    }
    unset($f);
    return $def;
}

/** Réponses déjà données par ce candidat : [field_id => valeur]. */
function form_answers(int $formId, string $email): array
{
    if ($email === '') return [];
    try {
        ensure_form_answers_schema();
        $st = db()->prepare('SELECT field_id, value FROM crm_form_answers WHERE form_id = ? AND email = ?');
        $st->execute([$formId, $email]);
        $out = [];
        foreach ($st->fetchAll() as $r) $out[(string) (int) $r['field_id']] = (string) ($r['value'] ?? '');
        return $out;
    } catch (Throwable $e) { return []; }
}

/** Date du dernier envoi de ce formulaire par ce candidat, ou null. */
function form_submitted_at(int $formId, string $email): ?string
{
    if ($email === '') return null;
    try {
        ensure_form_answers_schema();
        $st = db()->prepare('SELECT MAX(submitted_at) FROM crm_form_answers WHERE form_id = ? AND email = ?');
        $st->execute([$formId, $email]);
        $v = $st->fetchColumn();
        return ($v === false || $v === null) ? null : (string) $v;
    } catch (Throwable $e) { return null; }
}

/**
 * Le candidat a-t-il le droit de répondre à ce formulaire ? Oui seulement s'il
 * est posé par un micro-module d'une étape qu'il a atteinte — sinon n'importe
 * qui pourrait répondre à un questionnaire d'une étape encore verrouillée.
 */
function form_is_open_for(int $cid, int $formId): bool
{
    $p = parcours($cid);
    if (empty($p['ready'])) return false;
    foreach ($p['steps'] as $step) {
        if (!$step['accessible']) continue;
        foreach ($step['modules'] as $m) {
            if ($m['moduleKey'] === 'questionnaire' && (int) (($m['config']['formId'] ?? 0)) === $formId) return true;
        }
    }
    return false;
}

/* ---- Rendez-vous choisi dans un questionnaire ---------------------------- */

/** Les créneaux encore libres, à venir — ce que le candidat peut choisir. */
/**
 * Créneaux tels que le candidat les lit : le lieu (« Visioconférence »,
 * « Sur place — bureau de Namur ») dans sa langue. Jour et heure sont recomposés
 * dans sa langue par le navigateur, depuis `startsAt`.
 */
function slots_for_display(array $slots): array
{
    if (portal_lang() === 'fr' || !$slots) return $slots;
    tx_lot(array_column($slots, 'location'), "lieu d'un rendez-vous de recrutement (ne pas traduire les noms de rue ni de ville)");
    foreach ($slots as &$sl) $sl['location'] = tx($sl['location']);
    unset($sl);
    return $slots;
}

function rdv_free_slots(): array
{
    try {
        $rows = db()->query(
            "SELECT id, day_label, time_label, starts_at, duration_min, location
               FROM crm_cd_agenda_slots
              WHERE is_booked = 0 AND active = 1 AND starts_at IS NOT NULL AND starts_at > NOW()
              ORDER BY starts_at LIMIT 60"
        )->fetchAll();
    } catch (Throwable $e) { return []; }
    return array_map(fn ($r) => [
        'id' => (int) $r['id'],
        'startsAt' => (string) $r['starts_at'],
        'dayLabel' => (string) $r['day_label'],
        'timeLabel' => (string) $r['time_label'],
        'durationMin' => (int) $r['duration_min'],
        'location' => (string) $r['location'],
    ], $rows);
}

/** Un formulaire propose-t-il un rendez-vous ? */
function rdv_field_id(array $def): int
{
    foreach ($def['fields'] as $f) if (($f['ftype'] ?? '') === 'rendezvous') return (int) $f['id'];
    return 0;
}

/**
 * Réserve le créneau choisi, et le porte partout où on l'attend.
 *
 * Verrou sur la ligne du créneau : deux candidats qui valident à la même
 * seconde ne peuvent pas repartir avec le même rendez-vous — le second est
 * refusé, et son questionnaire n'est pas enregistré à moitié.
 *
 * Renvoie le créneau réservé, ou null si le champ n'a pas été rempli.
 */
function rdv_book(int $slotId, string $email, string $name): ?array
{
    if ($slotId <= 0) return null;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM crm_cd_agenda_slots WHERE id = ? FOR UPDATE');
        $st->execute([$slotId]);
        $slot = $st->fetch();
        if (!$slot) { $pdo->rollBack(); json_out(['error' => 'slot_not_found', 'message' => pl_t('slot_gone')], 404); }
        if ((int) $slot['is_booked'] === 1) {
            $pdo->rollBack();
            json_out(['error' => 'slot_taken', 'message' => pl_t('slot_taken')], 409);
        }
        $pdo->prepare('UPDATE crm_cd_agenda_slots SET is_booked = 1, booked_by = ? WHERE id = ?')
            ->execute([mb_substr($name !== '' ? $name : $email, 0, 190), $slotId]);
        // Rattachement à l'espace candidat quand il en a un : son agenda doit
        // montrer le même rendez-vous que la fiche du consultant.
        try {
            $q = $pdo->prepare('SELECT id FROM crm_cd_candidates WHERE LOWER(TRIM(email)) = ? LIMIT 1');
            $q->execute([$email]);
            $cid = (int) ($q->fetchColumn() ?: 0);
            if ($cid > 0) {
                $pdo->prepare('DELETE FROM crm_cd_appointments WHERE candidate_id = ?')->execute([$cid]);
                $pdo->prepare('INSERT INTO crm_cd_appointments (candidate_id, slot_id) VALUES (?,?)')->execute([$cid, $slotId]);
            }
        } catch (Throwable $e) { /* pas de compte portail : le créneau reste réservé */ }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return $slot;
}

/**
 * Porte le rendez-vous dans l'agenda du CRM et dans le fil de la fiche.
 *
 * Le consultant travaille dans le CRM : un rendez-vous qui ne vivrait que dans
 * l'espace candidat serait un rendez-vous que personne ne verrait venir.
 */
function rdv_record(array $slot, string $email, string $name, string $formName): void
{
    $starts = (string) $slot['starts_at'];
    $dur = (int) ($slot['duration_min'] ?: 45);
    $when = rdv_when($slot);
    try {
        db()->exec(
            'CREATE TABLE IF NOT EXISTS crm_appointments (
               id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               prospect VARCHAR(190) NOT NULL DEFAULT \'\',
               starts_at DATETIME NULL,
               duration_min SMALLINT UNSIGNED NOT NULL DEFAULT 45,
               location VARCHAR(190) NOT NULL DEFAULT \'\',
               status VARCHAR(20) NOT NULL DEFAULT \'prevu\',
               created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        db()->prepare('INSERT INTO crm_appointments (prospect, starts_at, duration_min, location, status) VALUES (?,?,?,?,\'prevu\')')
            ->execute([mb_substr($name !== '' ? $name : $email, 0, 190), $starts, $dur, (string) $slot['location']]);
    } catch (Throwable $e) { error_log('rdv agenda: ' . $e->getMessage()); }

    // Note dans le fil : datée, attribuée, et lisible sans ouvrir l'agenda.
    try {
        db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, subject, body, status, tags, created_by) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([
                $name !== '' ? $name : null, 'entrant', 'note',
                'Rendez-vous pris : ' . $when,
                'Le candidat a choisi ce créneau en répondant au questionnaire « ' . $formName . ' ».'
                    . ((string) $slot['location'] !== '' ? "\nLieu : " . $slot['location'] : ''),
                'envoye', 'Rendez-vous', 'Questionnaire',
            ]);
    } catch (Throwable $e) { /* messagerie indisponible : le rendez-vous tient */ }

    // Le CRM relit son état : sans ce coup de pouce, le consultant garderait à
    // l'écran une fiche qui ignore le rendez-vous.
    try { db()->exec("UPDATE crm_settings SET svalue = svalue + 1 WHERE skey = 'state_rev'"); } catch (Throwable $e) { /* sans gravité */ }
}

/**
 * Le téléphone du candidat, lu sur sa fiche CRM.
 *
 * `crm_cd_candidates` (l'espace candidat) n'en porte pas : sans cette lecture, le
 * SMS de confirmation ne partirait jamais depuis l'espace candidat.
 */
function rdv_phone(string $email): string
{
    if ($email === '') return '';
    try {
        $q = db()->prepare('SELECT phone FROM crm_candidates WHERE email = ? AND phone <> \'\' ORDER BY id DESC LIMIT 1');
        $q->execute([$email]);
        return (string) ($q->fetchColumn() ?: '');
    } catch (Throwable $e) { return ''; }
}

/** « mardi 8 juillet à 10h00 » — la phrase qu'on met dans un message. */
function rdv_when(array $slot): string
{
    $ts = strtotime((string) $slot['starts_at']);
    if ($ts === false) return trim((string) $slot['day_label'] . ' · ' . (string) $slot['time_label']);
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $mois  = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return $jours[(int) date('w', $ts)] . ' ' . (int) date('j', $ts) . ' ' . $mois[(int) date('n', $ts)]
        . ' à ' . date('H\hi', $ts);
}

/**
 * La même phrase dans la langue du candidat. Le français garde la forme
 * historique (rdv_when) ; les autres langues passent par tr_date, relue.
 * rdv_when reste la forme enregistrée dans les réponses et le fil du CRM :
 * l'équipe lit en français.
 */
function rdv_when_lang(array $slot, string $lang): string
{
    $lang = tr_lang($lang);
    $ts = strtotime((string) $slot['starts_at']);
    if ($lang === 'fr' || $ts === false) return rdv_when($slot);
    return tr_date($ts, $lang);
}

/** Le rendez-vous en pièce jointe : un clic et il est dans son agenda. */
function rdv_ics(array $slot, string $name, string $lang = 'fr'): string
{
    $ts = strtotime((string) $slot['starts_at']) ?: time();
    $end = $ts + max(15, (int) ($slot['duration_min'] ?: 45)) * 60;
    $esc = fn (string $v) => str_replace(["\\", ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $v);
    return implode("\r\n", [
        'BEGIN:VCALENDAR', 'VERSION:2.0', "PRODID:-//L'Atelier By//RDV//FR", 'BEGIN:VEVENT',
        'UID:rdv-' . (int) $slot['id'] . "@atelierby",
        'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART:' . gmdate('Ymd\THis\Z', $ts),
        'DTEND:' . gmdate('Ymd\THis\Z', $end),
        // Titre et description dans la langue du candidat : c'est son agenda.
        'SUMMARY:' . $esc(tr_ui('rdv.titre_ics', $lang)),
        'LOCATION:' . $esc((string) $slot['location']),
        'DESCRIPTION:' . $esc(pl_t('ics_desc', ['nom' => $name ?: pl_t('ics_vous', [], $lang)], $lang)),
        'END:VEVENT', 'END:VCALENDAR',
    ]) . "\r\n";
}

/**
 * Confirme le rendez-vous au candidat, sur les canaux cochés dans les
 * Paramètres. Chaque envoi est indépendant : un SMS refusé ne doit pas
 * empêcher l'e-mail de partir, et aucun échec ne remet le rendez-vous en cause.
 */
function rdv_confirm(array $slot, string $email, string $name, string $phone): void
{
    // Langue du candidat (fiche CRM) : modèle, date, invitation et pied de page.
    $lang = lang_for_email($email);
    $when = rdv_when_lang($slot, $lang);
    $first = trim(explode(' ', trim($name))[0] ?? '');
    $vars = ['{prenom}' => $first ?: pl_t('rdv_prenom_defaut', [], $lang), '{nom}' => $name, '{date}' => $when, '{lieu}' => (string) $slot['location']];
    // Le modèle réglé dans le CRM est écrit en français : on le traduit AVANT
    // d'y poser les variables (tr_text les garde intactes, ou rend le
    // français). Sans modèle réglé, le texte par défaut vient du dictionnaire.
    $tpl = function (string $key, string $defKey) use ($lang): string {
        $v = setting($key);
        return ($v !== null && trim($v) !== '') ? tr_text(db(), $v, $lang) : pl_t($defKey, [], $lang);
    };
    $fill = fn (string $t) => strtr($t, $vars);

    if (setting('rdv_confirm_email') !== '0' && $email !== '' && smtp_configured()) {
        $subject = $fill($tpl('rdv_confirm_subject', 'rdv_objet'));
        $body = $fill($tpl('rdv_confirm_body', 'rdv_corps'));
        $err = null;
        try {
            smtp_send($email, $subject, $body, $err, [
                ['filename' => pl_t('ics_fichier', [], $lang), 'data' => rdv_ics($slot, $name, $lang), 'mime' => 'text/calendar; charset=utf-8'],
            ], mail_html_for($body, $lang));
        } catch (Throwable $e) { error_log('rdv mail: ' . $e->getMessage()); }
    }

    $text = $fill($tpl('rdv_confirm_sms_body', 'rdv_sms'));
    if (setting('rdv_confirm_sms') === '1') rdv_twilio($phone, $text, false);
    if (setting('rdv_confirm_whatsapp') === '1') rdv_twilio($phone, $text, true);
}

/**
 * Envoi Twilio depuis le portail.
 *
 * Le CRM a le sien (sms_api_send), mais les deux applications sont déployées sur
 * des racines différentes : aucun fichier ne peut être partagé. On duplique
 * donc l'appel HTTP — une quinzaine de lignes — mais PAS les réglages : les
 * identifiants et les textes vivent dans crm_settings, à un seul endroit.
 */
function rdv_twilio(string $phone, string $text, bool $whatsapp): void
{
    // WhatsApp n'existe pas chez SMSAPI : on ne bascule PAS en SMS à la place.
    // Envoyer par un autre tuyau que celui demandé serait pire qu'un silence.
    if ($whatsapp) return;
    $tok = trim((string) (setting('smsapi_token') ?? ''));
    $from = trim((string) (setting('smsapi_from') ?? ''));
    $to = preg_replace('/[^\d+]/', '', $phone);
    if ($tok === '' || $from === '' || $to === '' || $to[0] !== '+') return;
    try {
        $ch = curl_init('https://api.smsapi.com/sms.do');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok],
            CURLOPT_POSTFIELDS => http_build_query([
                'to' => ltrim($to, '+'), 'from' => $from, 'message' => $text,
                'format' => 'json', 'encoding' => 'utf-8',
            ]),
        ]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        // SMSAPI répond 200 même pour un refus : c'est « error » qui fait foi.
        $d = json_decode((string) $res, true);
        if ($code >= 300 || (is_array($d) && isset($d['error']))) {
            error_log('rdv sms ' . $code . ' : ' . substr((string) $res, 0, 300));
        }
    } catch (Throwable $e) { error_log('rdv sms: ' . $e->getMessage()); }
}

/**
 * Empreinte d'un jeton de questionnaire public.
 *
 * DOIT rester identique à `form_token_hash()` du CRM (app/crm/api/index.php) :
 * le CRM émet le jeton, le portail le reconnaît. Le préfixe « form: » l'isole
 * des autres jetons, et seule l'empreinte est stockée — jamais le jeton.
 */
function public_form_token_hash(string $t): string
{
    return hash('sha256', 'form:' . trim($t));
}

/**
 * Signale au CRM qu'un questionnaire vient d'être rempli, pour qu'il le note.
 *
 * Le calcul du score et le classement du candidat vivent dans le CRM, avec les
 * seuils, les relances et le calendrier. Les redupliquer ici ferait exister deux
 * moteurs de classement qui finiraient par diverger : le portail se contente de
 * poser un jeton dans la file, le CRM la vide à sa prochaine lecture d'état.
 *
 * Best-effort : un questionnaire enregistré ne doit jamais échouer parce que la
 * file est indisponible — la réponse du candidat compte plus que son score.
 */
function form_score_enqueue(int $formId, string $email, string $source = 'Espace candidat'): void
{
    try {
        db()->exec(
            'CREATE TABLE IF NOT EXISTS crm_form_score_queue (
               id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               form_id   INT UNSIGNED NOT NULL,
               email     VARCHAR(190) NOT NULL,
               source    VARCHAR(80)  NOT NULL DEFAULT \'Espace candidat\',
               queued_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
               UNIQUE KEY uq_score_queue (form_id, email)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        // Une correction remplace la demande précédente : c'est le dernier jeu
        // de réponses qui doit être noté, pas le premier.
        db()->prepare(
            'INSERT INTO crm_form_score_queue (form_id, email, source) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE queued_at = NOW(), source = VALUES(source)'
        )->execute([$formId, $email, mb_substr($source, 0, 80)]);
    } catch (Throwable $e) { /* file indisponible : les réponses restent enregistrées */ }
}

/** Enregistre les réponses du candidat (remplace les précédentes). */
function form_submit(int $cid, int $formId, array $b): array
{
    $def = form_definition($formId);
    if (!$def) json_out(['error' => 'form_not_found'], 404);
    if (!form_is_open_for($cid, $formId)) json_out(['error' => 'form_locked'], 403);
    $email = strtolower(trim((string) (candidate_row($cid)['email'] ?? '')));
    if ($email === '') json_out(['error' => 'no_email'], 422);

    $in = (isset($b['answers']) && is_array($b['answers'])) ? $b['answers'] : [];
    // Les réponses arrivent indexées par identifiant de question ; les cases à
    // cocher multiples sous forme de tableau, recomposées en une seule ligne.
    $values = [];
    foreach ($def['fields'] as $f) {
        if (form_est_section($f)) continue;                 // un titre n'attend pas de réponse
        $raw = $in[(string) $f['id']] ?? ($in[$f['id']] ?? null);
        $v = is_array($raw) ? implode(' · ', array_map(fn ($x) => trim((string) $x), $raw)) : trim((string) ($raw ?? ''));
        // Parcours professionnel : 3 expériences au maximum (une par ligne),
        // même si le navigateur en envoie davantage.
        if (($f['ftype'] ?? '') === 'experience' && $v !== '') {
            $v = implode("\n", array_slice(preg_split('/\r?\n/', $v) ?: [], 0, 3));
        }
        // Disponibilités : jours à venir, trois au plus, moments proposés.
        if (($f['ftype'] ?? '') === 'dispo') $v = form_dispo_normaliser($v, $f['options'] ?? []);
        // Photo : rangée sur la fiche du CRM, la réponse dit « Photo jointe ».
        if (($f['ftype'] ?? '') === 'photo') {
            $c0 = candidate_row($cid);
            $v = form_photo_reponse(db(), $v, $email, 'questionnaire', trim((string) ($c0['first_name'] ?? '') . ' ' . (string) ($c0['last_name'] ?? '')));
        }
        // Le rendez-vous voyage à part (« slot »), sa présence se vérifie plus bas.
        if ($f['required'] && $v === '' && ($f['ftype'] ?? '') !== 'rendezvous') {
            json_out(['error' => 'incomplete', 'field' => $f['id'], 'label' => tx($f['label']),
                      'message' => pl_t('q_required', ['q' => tx($f['label'])])], 422);
        }
        $values[(int) $f['id']] = mb_substr($v, 0, 4000);
    }

    $rdvField = rdv_field_id($def);
    $slot = null;
    $c = candidate_row($cid);
    $candName = trim((string) ($c['first_name'] ?? '') . ' ' . (string) ($c['last_name'] ?? ''));
    if ($rdvField > 0) {
        $wanted = (int) ($b['slot'] ?? 0);
        foreach ($def['fields'] as $f) {
            if ((int) $f['id'] === $rdvField && $f['required'] && $wanted <= 0) {
                json_out(['error' => 'incomplete', 'field' => $rdvField, 'label' => tx($f['label']),
                          'message' => pl_t('pick_slot_for', ['q' => tx($f['label'])])], 422);
            }
        }
        $slot = rdv_book($wanted, $email, $candName);
        rdv_exiger($rdvField, $wanted, $slot, $def);
        $values[$rdvField] = rdv_when($slot) . ((string) $slot['location'] !== '' ? ' · ' . $slot['location'] : '');
    }

    form_exiger_non_vide($values);

    // Premier envoi ou correction ? Les deux préviennent le consultant — une
    // correction silencieuse lui ferait lire des réponses périmées. L'objet
    // distingue simplement les deux cas.
    $firstSubmit = form_submitted_at($formId, $email) === null;

    ensure_form_answers_schema();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            'INSERT INTO crm_form_answers (form_id, field_id, email, value, submitted_at) VALUES (?,?,?,?,NOW())
             ON DUPLICATE KEY UPDATE value = VALUES(value), submitted_at = VALUES(submitted_at)'
        );
        foreach ($values as $fieldId => $v) $st->execute([$formId, $fieldId, $email, $v]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_out(['error' => 'save_failed'], 500);
    }
    form_score_enqueue($formId, $email);
    if ($slot) {
        rdv_record($slot, $email, $candName, (string) $def['name']);
        rdv_confirm($slot, $email, $candName, rdv_phone($email));
    }
    form_notify_consultant($cid, $def, $email, $firstSubmit, $values);
    return ['ok' => true, 'submittedAt' => form_submitted_at($formId, $email), 'rendezvous' => $slot ? rdv_when_lang($slot, portal_lang()) : null];
}

/**
 * Prévient le consultant qu'un candidat vient de valider un micro-module
 * (questionnaire rempli). E-mail interne uniquement — jamais au candidat.
 * Best-effort : un échec d'envoi ne doit pas faire échouer l'enregistrement,
 * la copie tracée dans la Messagerie du CRM garde de toute façon la trace.
 */
/**
 * Envoi aux destinataires de l'équipe (`lead_mail_to`) : une adresse ou
 * plusieurs, séparées par des virgules — le CRM permet d'en saisir plusieurs
 * (Paramètres → Intégrations), et la page franchise les découpe déjà ainsi.
 * Passée telle quelle, la liste était refusée par smtp_send (« destinataire
 * invalide ») et plus aucune alerte ne partait. Vrai si au moins un envoi a
 * réussi ; $err garde la dernière erreur.
 */
function smtp_send_equipe(string $to, string $subject, string $body, ?string &$err): bool
{
    $ok = false;
    foreach (array_filter(array_map('trim', preg_split('/[,;]/', $to) ?: [])) as $addr) {
        $e = null;
        if (smtp_send($addr, $subject, $body, $e, [], mail_html_for($body))) $ok = true;
        else $err = $e;
    }
    return $ok;
}

/** Chatbox : prévenir l'équipe qu'un candidat a écrit (1er non-lu d'une salve
 *  seulement — pas un e-mail par message). Même canal que les micro-modules :
 *  adresse des leads + trace dans la Messagerie du CRM + deeplink de la fiche. */
function chat_notify_consultant(array $c, string $email, string $preview): void
{
    try {
        $name = trim((string) ($c['first_name'] ?? '') . ' ' . (string) ($c['last_name'] ?? '')) ?: $email;
        $zone = trim((string) ($c['zone'] ?? '')) ?: 'localisation non renseignée';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $link = $host !== '' ? ('https://' . $host . '/crm/#candidat=' . rawurlencode($email)) : '';
        $subject = "💬 $name vous a écrit dans la chatbox";
        $body = "Le candidat $name ($zone) vient d'écrire dans la chatbox de son espace :\n\n« "
            . mb_substr($preview, 0, 300) . " »\n\nSes messages suivants n'enverront pas d'autre e-mail tant que le fil n'est pas ouvert."
            . ($link !== '' ? "\n\n👉 Ouvrir sa fiche & répondre : $link" : '');
        $to = setting('lead_mail_to') ?: (setting('recruiter_email') ?: 'franchise@atelierby.be');
        $sent = false; $err = null;
        if (smtp_configured()) $sent = smtp_send_equipe($to, $subject, $body, $err);
        try {
            db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, error, tags, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $name, 'sortant', 'email', $to, setting('smtp_from'), $subject, $body,
                    $sent ? 'envoye' : 'echec',
                    $sent ? null : ($err ?: 'SMTP non configuré (CRM → Paramètres → E-mail)'),
                    'Chatbox', 'Espace candidat',
                ]);
        } catch (Throwable $e) { /* messagerie indisponible : l'e-mail reste tenté */ }
    } catch (Throwable $e) { /* la notification ne bloque jamais le fil */ }
}

/**
 * Prévient le consultant qu'un questionnaire vient d'être rempli.
 *
 * Prend le nom et la zone en clair plutôt qu'un identifiant de portail : le
 * questionnaire se remplit aussi depuis la page PUBLIQUE, où le candidat n'a
 * pas de compte — et c'est devenu le chemin normal. La notification n'y
 * partait pas du tout : personne n'était prévenu.
 */
/**
 * Un rendez-vous demandé DOIT être réservé — sinon on refuse le dépôt.
 *
 * Le créneau ne voyage pas dans « answers » mais dans « slot » : la première
 * boucle écrivait donc une valeur VIDE pour ce champ, et l'absence de créneau
 * ne déclenchait aucune erreur tant que le champ n'était pas coché
 * « obligatoire ». Résultat observé le 3 septembre : deux candidats ont validé
 * « Quand pouvons-nous vous contacter ? » sans rien choisir, la réponse
 * enregistrée était vide, et le consultant n'avait aucune heure à récupérer.
 *
 * Un questionnaire qui pose la question ne peut pas être validé sans réponse :
 * la case « obligatoire » n'a plus voix au chapitre ici. Et le créneau pris
 * entre-temps par quelqu'un d'autre se dit, plutôt que de s'enregistrer vide.
 */
/** Un questionnaire renvoyé entièrement vide n'est jamais voulu : on refuse.
 *  Filet indépendant des cases « obligatoire », qu'un champ ajouté demain
 *  pourrait tout aussi bien ne pas porter. */
function form_exiger_non_vide(array $values): void
{
    foreach ($values as $v) if (trim((string) $v) !== '') return;
    json_out(['error' => 'incomplete', 'message' => pl_t('answer_one')], 422);
}

function rdv_exiger(int $rdvField, int $wanted, ?array $slot, array $def): void
{
    if ($rdvField <= 0) return;
    $label = 'Rendez-vous';
    foreach (($def['fields'] ?? []) as $f) if ((int) $f['id'] === $rdvField) $label = (string) $f['label'];
    if ($wanted <= 0) {
        json_out(['error' => 'incomplete', 'field' => $rdvField, 'label' => tx($label),
                  'message' => pl_t('pick_slot')], 422);
    }
    if (!$slot) {
        json_out(['error' => 'slot_taken', 'field' => $rdvField, 'label' => tx($label),
                  'message' => pl_t('slot_taken')], 409);
    }
}

function form_notify(string $name, string $zone, array $def, string $email, bool $first = true, array $values = []): void
{
    try {
        $zone = trim($zone) !== '' ? trim($zone) : 'localisation non renseignée';
        // Modèle surchargeable depuis la base (crm_settings) sans redéploiement.
        $subjTpl = setting('form_notify_subject') ?: 'Micro-module validé — {nom}';
        $bodyTpl = setting('form_notify_body')
            ?: "Le candidat {nom} pour la localisation de {zone} a rempli le formulaire « {formulaire} ».";
        // Deeplink CRM : ouvre la fiche du candidat + la modale des réponses en un
        // clic (le consultant doit être connecté au CRM — rien ne s'ouvre sinon).
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $link = $host !== '' ? ('https://' . $host . '/crm/#candidat=' . rawurlencode($email) . '&form=' . (int) ($def['id'] ?? 0)) : '';
        $vars = ['{nom}' => $name, '{zone}' => $zone, '{formulaire}' => (string) $def['name'], '{email}' => $email, '{lien}' => $link];
        $subject = strtr($subjTpl, $vars) . ($first ? '' : ' (réponses mises à jour)');
        $body = strtr($bodyTpl, $vars) . ($first ? '' : "\n\nIl s'agit d'une mise à jour de réponses déjà envoyées.");

        /* LES RÉPONSES, dans l'e-mail. Elles n'y étaient pas : le consultant
         * apprenait qu'un questionnaire était rempli sans pouvoir en lire un
         * mot, et devait ouvrir le CRM pour la moindre vérification — un
         * aller-retour pour, la plupart du temps, trois lignes. */
        $lignes = [];
        $creneau = '';
        $creneauDate = false;
        $dispo = false;
        foreach (($def['fields'] ?? []) as $f) {
            $v = trim((string) ($values[(int) $f['id']] ?? ''));
            if ($v === '') continue;
            $lib = trim((string) ($f['label'] ?? ''));
            // Une date ou un créneau proposé : on le remonte en tête, c'est
            // sur lui que porte l'action (poser le rendez-vous).
            // Une date de naissance n'est pas un créneau ; une simple date ne
            // l'emporte jamais sur une question faite pour ça.
            $ft = (string) ($f['ftype'] ?? '');
            if ((in_array($ft, ['rendezvous', 'datetime', 'dispo'], true) && ($creneau === '' || $creneauDate))
                || ($ft === 'date' && $creneau === '' && !form_est_naissance($f))) {
                $creneau = $v;
                $creneauDate = $ft === 'date';
                $dispo = $ft === 'dispo';
            }
            // « Quand êtes-vous disponible ? : 19h » se lit mal : une étiquette
            // qui pose déjà une question n'a pas besoin des deux-points.
            $sep = $lib === '' ? '' : (preg_match('/[?:]$/u', $lib) ? ' ' : ' : ');
            if (form_est_naissance($f) && ($age = form_age($v)) !== null) $v .= " ($age ans)";
            $lignes[] = '• ' . $lib . $sep . str_replace("\n", ' / ', mb_substr($v, 0, 400));
        }
        if ($lignes) {
            $body .= "\n\nSes réponses :\n" . implode("\n", $lignes);
        }
        if ($creneau !== '' && !empty($dispo)) {
            // Disponibilités : le CRM pose lui-même le rappel « 📞 Appeler »
            // au premier moment choisi (form_rappel_dispo).
            $body .= "\n\n📞 Joignable : " . str_replace("\n", ' / ', $creneau)
                . "\nUn rappel est posé au premier moment choisi ; il remontera dans Parcours → « À traiter » le jour venu.";
        } elseif ($creneau !== '') {
            $body .= "\n\n📅 Il propose : " . $creneau
                . "\nLe lien ci-dessous ouvre ses réponses ; le bouton « Mettre à l'agenda » y crée le rendez-vous.";
        }
        // Modèle sans {lien} : le bouton d'accès direct est ajouté en pied d'e-mail.
        if ($link !== '' && strpos($bodyTpl, '{lien}') === false) {
            $body .= "\n\n👉 Ouvrir la fiche & voir les réponses : " . $link;
        }
        $to = setting('lead_mail_to') ?: (setting('recruiter_email') ?: 'franchise@atelierby.be');
        $sent = false; $err = null;
        if (smtp_configured()) $sent = smtp_send_equipe($to, $subject, $body, $err);
        // Trace dans la Messagerie du CRM, reliée à la fiche du candidat.
        try {
            db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, error, tags, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $name !== '' ? $name : null, 'sortant', 'email', $to, setting('smtp_from'),
                    $subject, $body,
                    $sent ? 'envoye' : 'echec',
                    $sent ? null : ($err ?: ($to === '' ? 'destinataire manquant' : 'SMTP non configuré (CRM → Paramètres → E-mail)')),
                    'Micro-module', 'Espace candidat',
                ]);
        } catch (Throwable $e) { /* messagerie indisponible : l'e-mail reste tenté */ }
    } catch (Throwable $e) { /* la notification ne bloque jamais la réponse */ }
}

/** Même notification, depuis l'espace candidat : le nom et la zone viennent
 *  de sa fiche portail. */
function form_notify_consultant(int $cid, array $def, string $email, bool $first = true, array $values = []): void
{
    try {
        $c = candidate_row($cid);
        form_notify(
            trim((string) ($c['first_name'] ?? '') . ' ' . (string) ($c['last_name'] ?? '')),
            (string) ($c['zone'] ?? ''),
            $def, $email, $first, $values
        );
    } catch (Throwable $e) { /* la notification ne bloque jamais la réponse */ }
}

/** La zone d'un candidat, cherchée dans le CRM par son e-mail (best-effort). */
function crm_zone_for(string $email): string
{
    try {
        $st = db()->prepare('SELECT zone FROM crm_candidates WHERE email = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$email]);
        return (string) ($st->fetchColumn() ?: '');
    } catch (Throwable $e) { return ''; }
}

/** Visibilité des sections + contact affiché sur le tableau de bord. */
function portal_prefs(): array
{
    return [
        'sections' => [
            'videos'    => section_on('videos'),
            'badges'    => section_on('badges'),
            'documents' => section_on('documents'),
            'map'       => section_on('map'),
            'investors' => section_on('investors'),
            'agenda'    => section_on('agenda'),
        ],
        'contact' => [
            'email'    => setting('portal_contact_email') ?: (setting('recruiter_email') ?: 'franchise@atelierby.be'),
            'whatsapp' => preg_replace('/\D/', '', (string) (setting('portal_whatsapp') ?? '')),
        ],
        // Visage de l'interlocuteur : la photo réglée dans l'équipe du CRM
        // (landing_team), retrouvée par nom — même portrait sur la landing et ici.
        'teamPhotos' => (function () {
            $v = setting('landing_team');
            $d = $v ? json_decode($v, true) : null;
            $out = [];
            if (is_array($d)) {
                foreach ($d as $g) {
                    foreach ((array) ($g['members'] ?? []) as $m) {
                        $n = mb_strtolower(trim((string) ($m['name'] ?? '')));
                        $ph = trim((string) ($m['photo'] ?? ''));
                        if ($n !== '' && $ph !== '') $out[$n] = $ph;
                    }
                }
            }
            return $out;
        })(),
    ];
}

/* ---------------------------------------------------------------- CORS --- */
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = array_map('trim', explode(',', (string) $config['cors_origins']));
if ($origin && in_array($origin, $allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
}
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/* ------------------------------------------------------------ helpers --- */
function json_out($data, int $code = 200): void
{
    http_response_code($code);
    // Données candidat toujours fraîches : jamais de JSON resservi du cache
    // navigateur (le badge « Mon dossier », le parcours… doivent suivre le CRM).
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

/** Resolve the logged-in candidate id from the session, or 401. */
function current_candidate_id(array $config): int
{
    if (!empty($_SESSION['candidate_id'])) {
        return (int) $_SESSION['candidate_id'];
    }
    json_out(['error' => 'unauthenticated'], 401);
}

/* ------------------------------------------------------------ routing --- */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// Strip an optional /api prefix and the script directory so the router works
// whether the API is mounted at /api or served directly.
$path = preg_replace('#^.*/api#', '', $path);
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* --- auth endpoints (no session required) --- */
try {
    if ($method === 'POST' && $path === '/login') {
        json_out(login_candidate(body()));
    }
    if ($method === 'POST' && $path === '/logout') {
        $_SESSION = [];
        session_destroy();
        json_out(['ok' => true]);
    }
    /* Mot de passe oublié — mêmes garde-fous que le CRM : code à usage unique
     * envoyé par e-mail (30 min, 5 essais, 3 demandes/heure), réponse uniforme
     * qui ne révèle jamais si l'adresse existe. */
    if ($method === 'POST' && $path === '/password/forgot') {
        cd_ensure_password_resets();
        $b = body();
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        // Avant connexion, la réponse suit la langue de l'écran (champ « lang ») ;
        // l'e-mail, lui, part dans la langue enregistrée du candidat.
        $done = ['ok' => true, 'message' => pl_t('forgot_done', [], (string) ($b['lang'] ?? 'fr'))];
        usleep(300000);                                   // même temps de réponse dans tous les cas
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) json_out($done);
        $st = db()->prepare('SELECT id, first_name FROM crm_cd_candidates WHERE LOWER(TRIM(email)) = ? LIMIT 1');
        $st->execute([$email]);
        $c = $st->fetch();
        if (!$c) json_out($done);
        $cid2 = (int) $c['id'];
        try {
            $st = db()->prepare('SELECT COUNT(*) FROM crm_cd_password_resets WHERE candidate_id = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
            $st->execute([$cid2]);
            if ((int) $st->fetchColumn() >= 3) json_out($done);
            db()->prepare('UPDATE crm_cd_password_resets SET used_at = NOW() WHERE candidate_id = ? AND used_at IS NULL')->execute([$cid2]);
            $code = cd_reset_code();
            db()->prepare('INSERT INTO crm_cd_password_resets (candidate_id, code_hash, expires_at, request_ip) VALUES (?,?,(NOW() + INTERVAL 30 MINUTE),?)')
                ->execute([$cid2, cd_reset_hash($code), $_SERVER['REMOTE_ADDR'] ?? null]);
        } catch (Throwable $e) { json_out($done); }
        if (smtp_configured()) {
            // Le lien passe devant le code : un clic suffit, et le mot de passe
            // se choisit une fois à l'intérieur. Le code reste en second recours
            // pour les messageries qui neutralisent les liens.
            $link = cd_make_login_link($cid2, 1);
            // Dans la langue du candidat : texte fixe, relu (dictionnaire pl_t).
            $ml = lang_for_email($email);
            $prenom = trim((string) $c['first_name']);
            $subject = pl_t('mdp_objet', [], $ml);
            $mail = ($prenom !== '' ? pl_t('mdp_bonjour', ['prenom' => $prenom], $ml) : pl_t('mdp_bonjour_seul', [], $ml)) . "\n\n"
                . pl_t('mdp_intro', [], $ml) . "\n\n"
                . ($link !== '' ? '👉 ' . pl_t('mdp_btn', [], $ml) . ' : ' . $link . "\n\n"
                    . pl_t('mdp_lien', [], $ml) . "\n\n"
                    . pl_t('mdp_code_secours', ['code' => $code], $ml) . "\n\n"
                    : pl_t('mdp_code', ['code' => $code], $ml) . "\n\n")
                . pl_t('mdp_ignorer', [], $ml);
            $err = null;
            smtp_send($email, $subject, $mail, $err, [], mail_html_for($mail, $ml));
        }
        json_out($done);
    }
    /* Connexion par lien direct. Le jeton vaut preuve de possession de la
     * boîte e-mail : il ouvre la session, comme un code saisi à la main.
     * Réutilisable jusqu'à expiration — recliquer son e-mail est un geste
     * normal, et « lien déjà utilisé » serait une impasse pour le candidat. */
    if ($method === 'POST' && $path === '/password/link') {
        cd_ensure_password_resets();
        $b = body();
        $tok = trim((string) ($b['token'] ?? ''));
        usleep(200000);
        $bad = ['error' => 'bad_link', 'message' => pl_t('bad_link', [], (string) ($b['lang'] ?? 'fr'))];
        if ($tok === '') json_out($bad, 400);
        try {
            $st = db()->prepare("SELECT r.id, r.candidate_id FROM crm_cd_password_resets r
                                  WHERE r.code_hash = ? AND r.kind = 'link' AND r.expires_at > NOW()
                                  ORDER BY r.id DESC LIMIT 1");
            $st->execute([cd_link_hash($tok)]);
            $row = $st->fetch();
        } catch (Throwable $e) { json_out($bad, 400); }
        if (!$row) json_out($bad, 400);
        $cid2 = (int) $row['candidate_id'];
        // Le candidat existe-t-il encore, et a-t-il déjà un mot de passe ?
        $st = db()->prepare('SELECT password_hash FROM crm_cd_candidates WHERE id = ? LIMIT 1');
        $st->execute([$cid2]);
        $cc = $st->fetch();
        if (!$cc) json_out($bad, 400);
        session_regenerate_id(true);
        $_SESSION['candidate_id'] = $cid2;
        // On propose de CHOISIR un mot de passe à qui n'en a pas encore ; on ne
        // propose pas d'en CHANGER un existant : un lien qui traîne dans une
        // boîte transférée ne doit pas permettre de verrouiller le compte.
        $fresh = trim((string) ($cc['password_hash'] ?? '')) === '';
        json_out(['ok' => true, 'candidate' => candidate_payload($cid2), 'needsPassword' => $fresh]);
    }

    /* Choix du mot de passe après une connexion par lien — réservé aux comptes
     * qui n'en ont pas. Changer un mot de passe existant passe par le code. */
    if ($method === 'POST' && $path === '/password/choose') {
        $b = body();
        $pw = (string) ($b['password'] ?? '');
        $cidNow = (int) ($_SESSION['candidate_id'] ?? 0);
        if ($cidNow <= 0) json_out(['error' => 'not_authenticated'], 401);
        try {
            $stL = db()->prepare('SELECT email FROM crm_cd_candidates WHERE id = ? LIMIT 1');
            $stL->execute([$cidNow]);
            $GLOBALS['portal_lang'] = lang_for_email((string) ($stL->fetchColumn() ?: ''));
        } catch (Throwable $e) { /* message en français */ }
        if (strlen($pw) < 8) json_out(['error' => 'weak_password', 'message' => pl_t('weak_password')], 422);
        $st = db()->prepare('SELECT password_hash FROM crm_cd_candidates WHERE id = ? LIMIT 1');
        $st->execute([$cidNow]);
        $cur = (string) ($st->fetchColumn() ?: '');
        if (trim($cur) !== '') json_out(['error' => 'already_set', 'message' => pl_t('pw_exists')], 409);
        db()->prepare('UPDATE crm_cd_candidates SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($pw, PASSWORD_BCRYPT), $cidNow]);
        json_out(['ok' => true]);
    }

    if ($method === 'POST' && $path === '/password/reset') {
        cd_ensure_password_resets();
        $b = body();
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($b['code'] ?? '')));
        $pw = (string) ($b['password'] ?? '');
        if (strlen($pw) < 8) json_out(['error' => 'weak_password', 'message' => pl_t('weak_password', [], (string) ($b['lang'] ?? 'fr'))], 422);
        usleep(300000);
        $st = db()->prepare('SELECT id FROM crm_cd_candidates WHERE LOWER(TRIM(email)) = ? LIMIT 1');
        $st->execute([$email]);
        $c = $st->fetch();
        $reject = function () { json_out(['error' => 'bad_code'], 400); };
        if (!$c || $code === '') $reject();
        $cid2 = (int) $c['id'];
        $st = db()->prepare('SELECT id, attempts, code_hash FROM crm_cd_password_resets WHERE candidate_id = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1');
        $st->execute([$cid2]);
        $row = $st->fetch();
        if (!$row) $reject();
        if ((int) $row['attempts'] >= 5) {
            db()->prepare('UPDATE crm_cd_password_resets SET used_at = NOW() WHERE id = ?')->execute([(int) $row['id']]);
            $reject();
        }
        if (!hash_equals((string) $row['code_hash'], cd_reset_hash($code))) {
            db()->prepare('UPDATE crm_cd_password_resets SET attempts = attempts + 1 WHERE id = ?')->execute([(int) $row['id']]);
            $reject();
        }
        db()->prepare('UPDATE crm_cd_candidates SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($pw, PASSWORD_BCRYPT), $cid2]);
        db()->prepare('UPDATE crm_cd_password_resets SET used_at = NOW() WHERE candidate_id = ? AND used_at IS NULL')->execute([$cid2]);
        session_regenerate_id(true);
        $_SESSION['candidate_id'] = $cid2;
        json_out(['ok' => true, 'candidate' => candidate_payload($cid2)]);
    }

    /* --- Questionnaire public : page à part, sans compte ni mot de passe. -----
     * Servie par le portail (le lien envoyé au candidat pointe ici), ces deux
     * routes doivent donc vivre ici — et avant toute exigence de session.
     * Le jeton est nominatif : un formulaire, un candidat, et rien d'autre ; il
     * n'ouvre jamais l'espace candidat.
     */
    if ($path === '/public/form' && in_array($method, ['GET', 'POST'], true)) {
        $in0 = $method === 'GET' ? $_GET : body();
        $bad = ['error' => 'bad_token', 'message' => pl_t('bad_token', [], (string) ($in0['lang'] ?? 'fr'))];
        $tok = null;
        $t = trim((string) ($in0['t'] ?? ''));
        if ($t !== '') {
            try {
                $st = db()->prepare('SELECT * FROM crm_form_tokens WHERE token_hash = ? AND expires_at > NOW() LIMIT 1');
                $st->execute([public_form_token_hash($t)]);
                $tok = $st->fetch() ?: null;
            } catch (Throwable $e) { /* table absente : jeton refusé, pas d'erreur 500 */ }
        }
        if (!$tok) json_out($bad, 400);
        $fid = (int) $tok['form_id'];
        $email = strtolower(trim((string) $tok['email']));
        $def = form_definition($fid);
        if (!$def) json_out($bad, 400);

        // Langue : celle que la page demande (choix explicite du candidat dans
        // le bandeau), sinon celle de sa fiche — l'e-mail qui porte ce lien est
        // déjà parti dans cette langue.
        $asked = trim((string) ($in0['lang'] ?? ''));
        // Un choix fait d'un clic sur le bandeau devient SA langue : le jeton
        // est nominatif, et les e-mails suivants doivent suivre.
        if ($method === 'POST' && $asked !== '' && !empty($in0['langChosen'])) lang_save($email, $asked);
        $GLOBALS['portal_lang'] = $asked !== '' ? tr_lang($asked) : lang_for_email($email);

        if ($method === 'GET') {
            // Lien ouvert : preuve, pour le CRM, que l'e-mail qui le porte est
            // arrivé (seul le destinataire a ce lien). Colonne créée par le CRM.
            try { db()->prepare('UPDATE crm_form_tokens SET opened_at = NOW() WHERE id = ? AND opened_at IS NULL')->execute([(int) $tok['id']]); }
            catch (Throwable $e) { /* colonne pas encore créée : sans gravité */ }
            // `form_definition` ne renvoie jamais les pondérations : le candidat
            // n'a pas à savoir quelle réponse « rapporte » le plus.
            $first = trim((string) $tok['candidate']);
            $first = $first !== '' ? (preg_split('/\s+/', $first)[0] ?? '') : '';
            $shown = form_for_display($def);
            json_out([
                'ok' => true, 'name' => $shown['name'], 'intro' => $shown['intro'], 'fields' => $shown['fields'],
                'firstName' => $first, 'done' => $tok['used_at'] !== null,
                'lang' => portal_lang(),
                // Créneaux à proposer : seulement si une question en demande un.
                'slots' => rdv_field_id($def) ? slots_for_display(rdv_free_slots()) : [],
            ]);
        }

        $b = $in0;
        $in = (isset($b['answers']) && is_array($b['answers'])) ? $b['answers'] : [];
        $values = [];
        foreach ($def['fields'] as $f) {
            if (form_est_section($f)) continue;             // un titre n'attend pas de réponse
            $raw = $in[(string) $f['id']] ?? ($in[$f['id']] ?? null);
            $list = is_array($raw) ? array_map(fn ($x) => trim((string) $x), $raw) : [trim((string) ($raw ?? ''))];
            $list = array_values(array_filter($list, fn ($x) => $x !== ''));
            $v = implode(' · ', $list);
            if (($f['ftype'] ?? '') === 'experience' && $v !== '') {
                $v = implode("\n", array_slice(preg_split('/\r?\n/', $v) ?: [], 0, 3));
            }
            // Disponibilités : jours à venir, trois au plus, moments proposés.
            if (($f['ftype'] ?? '') === 'dispo') $v = form_dispo_normaliser($v, $f['options'] ?? []);
            // Photo : rangée sur la fiche du CRM, la réponse dit « Photo jointe ».
            if (($f['ftype'] ?? '') === 'photo') $v = form_photo_reponse(db(), $v, $email, 'questionnaire', (string) $tok['candidate']);
            // Champs obligatoires : imposés ici aussi, pas seulement à l'écran —
            // un formulaire se contourne toujours depuis un navigateur.
            // Le rendez-vous n'arrive pas dans « answers » mais dans « slot » :
            // sa présence se vérifie plus bas, à la réservation.
            if (!empty($f['required']) && $v === '' && ($f['ftype'] ?? '') !== 'rendezvous') {
                json_out(['error' => 'incomplete', 'field' => (int) $f['id'],
                          'message' => pl_t('q_required', ['q' => tx($f['label'])])], 422);
            }
            $values[(int) $f['id']] = mb_substr($v, 0, 4000);
        }

        // Rendez-vous : on réserve d'abord. Si le créneau vient d'être pris,
        // l'envoi échoue en le disant, plutôt que d'enregistrer un
        // questionnaire dont le rendez-vous n'existe pas.
        $rdvField = rdv_field_id($def);
        $slot = null;
        $candName = trim((string) $tok['candidate']);
        if ($rdvField > 0) {
            $wanted = (int) ($b['slot'] ?? 0);
            foreach ($def['fields'] as $f) {
                if ((int) $f['id'] === $rdvField && !empty($f['required']) && $wanted <= 0) {
                    json_out(['error' => 'incomplete', 'field' => $rdvField,
                              'message' => pl_t('pick_slot_for', ['q' => tx($f['label'])])], 422);
                }
            }
            $slot = rdv_book($wanted, $email, $candName);
            rdv_exiger($rdvField, $wanted, $slot, $def);
            $values[$rdvField] = rdv_when($slot) . ((string) $slot['location'] !== '' ? ' · ' . $slot['location'] : '');
        }

        form_exiger_non_vide($values);

        ensure_form_answers_schema();
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare(
                'INSERT INTO crm_form_answers (form_id, field_id, email, value, submitted_at) VALUES (?,?,?,?,NOW())
                 ON DUPLICATE KEY UPDATE value = VALUES(value), submitted_at = VALUES(submitted_at)'
            );
            foreach ($values as $fieldId => $v) $ins->execute([$fid, $fieldId, $email, $v]);
            $pdo->prepare('UPDATE crm_form_tokens SET used_at = NOW() WHERE id = ?')->execute([(int) $tok['id']]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('public form: ' . $e->getMessage());
            json_out(['error' => 'save_failed'], 500);
        }
        // Le score reste calculé par le CRM, qui seul détient les seuils, les
        // relances et le calendrier : on lui signale simplement le dépôt.
        form_score_enqueue($fid, $email, 'Questionnaire public');
        // Le consultant est prévenu — le chemin public ne le faisait pas, alors
        // que c'est par lui que passent désormais la plupart des réponses.
        form_notify($candName, crm_zone_for($email), $def, $email, $tok['used_at'] === null, $values);
        if ($slot) {
            rdv_record($slot, $email, $candName, (string) $def['name']);
            rdv_confirm($slot, $email, $candName, rdv_phone($email));
        }
        json_out(['ok' => true, 'rendezvous' => $slot ? rdv_when_lang($slot, portal_lang()) : null]);
    }
} catch (Throwable $e) {
    error_log('portal api: ' . $e->getMessage());
    json_out(['error' => 'server_error'], 500);
}

$cid = current_candidate_id($config);
// Langue du candidat connecté : tout ce qui suit (contenus, messages, e-mails)
// lui parle dans cette langue.
$GLOBALS['portal_lang'] = lang_for_email((string) (candidate_row($cid)['email'] ?? ''));

try {
    /* Le candidat choisit sa langue (sélecteur FR · NL · EN du bandeau).
     * Enregistrée sur sa fiche CRM : les e-mails d'étape, rappels et SMS du
     * CRM partiront désormais dans cette langue. */
    if ($method === 'POST' && $path === '/me/lang') {
        $raw = strtolower(trim((string) (body()['lang'] ?? '')));
        if (!in_array($raw, ['fr', 'nl', 'en'], true)) json_out(['error' => 'bad_lang'], 422);
        lang_save((string) (candidate_row($cid)['email'] ?? ''), $raw);
        $GLOBALS['portal_lang'] = $raw;
        json_out(['ok' => true, 'lang' => $raw]);
    }

    // Formulaires d'étape — chemin porteur d'un identifiant, donc hors du switch.
    if (preg_match('#^/forms/(\d+)$#', $path, $fm)) {
        $fid = (int) $fm[1];
        if ($method === 'GET') {
            $def = form_definition($fid);
            if (!$def) json_out(['error' => 'form_not_found'], 404);
            if (!form_is_open_for($cid, $fid)) json_out(['error' => 'form_locked'], 403);
            $mail = strtolower(trim((string) (candidate_row($cid)['email'] ?? '')));
            json_out(form_for_display($def) + [
                'answers' => form_answers($fid, $mail), 'submittedAt' => form_submitted_at($fid, $mail),
                'slots' => rdv_field_id($def) ? slots_for_display(rdv_free_slots()) : [],
            ]);
        }
        if ($method === 'POST') {
            require_active($cid);
            json_out(form_submit($cid, $fid, body()));
        }
    }

    // Étape 3 — CRM → espace candidat : le scénario d'investissement PUBLIÉ de
    // l'implantation du candidat (rapprochée par sa zone / ville, table crm_loc
    // gérée par le back-office Implantations du CRM). Rien de publié = indisponible.
    if ($method === 'GET' && $path === '/ma-implantation') {
        $zone = trim((string) (candidate_row($cid)['zone'] ?? ''));
        $outv = ['available' => false];
        if ($zone !== '') {
            try {
                $st = db()->prepare("SELECT * FROM crm_loc
                    WHERE crm_loc_ville IS NOT NULL AND crm_loc_ville <> ''
                      AND ? LIKE CONCAT(crm_loc_ville, '%')
                      AND crm_loc_scenario_publie_at IS NOT NULL
                    ORDER BY LENGTH(crm_loc_ville) DESC LIMIT 1");
                $st->execute([$zone]);
                $r = $st->fetch();
                if ($r) {
                    $outv = [
                        'available' => true,
                        'nom' => (string) $r['crm_loc_nom'],
                        'ville' => (string) $r['crm_loc_ville'],
                        'publieLe' => (string) $r['crm_loc_scenario_publie_at'],
                        'investissementTotal' => (float) $r['crm_loc_investissement_total'],
                        'apportExige' => (float) $r['crm_loc_apport_exige'],
                        'pretMarque' => (float) $r['crm_loc_pret_marque'],
                        'creditMontant' => (float) $r['crm_loc_credit_montant'],
                        'leasingMontant' => (float) $r['crm_loc_leasing_montant'],
                        'chargeMensuelle' => (float) $r['crm_loc_charge_mensuelle'],
                        'tauxEndettement' => (float) $r['crm_loc_taux_endettement'],
                        'caAnnuelPlan' => (float) ($r['crm_loc_ca_annuel_plan'] ?? 0),
                    ];
                }
            } catch (Throwable $e) { /* table absente tant que le CRM n'a pas ouvert l'écran */ }
        }
        json_out($outv);
    }

    /* Documents de SON projet (l'emplacement de sa fiche CRM) : ce que l'équipe
     * a rendu visible, en tête le business plan le plus récent ; les plans
     * restent verrouillés jusqu'à la validation de l'étape « Signature ». */
    if ($method === 'GET' && $path === '/mes-fichiers') {
        $fiche = portail_fiche_crm($cid);
        $opp = (int) ($fiche['opp_id'] ?? 0);
        $stopped = $fiche && (int) $fiche['closed'] === 1 && preg_match('/abouti|ouverte/i', (string) ($fiche['closure_reason'] ?? '')) !== 1;
        if ($opp <= 0 || $stopped) json_out(['projet' => null, 'fichiers' => [], 'verrous' => (object) []]);
        $nomProjet = '';
        try {
            $st = db()->prepare('SELECT city, spot FROM crm_cd_opportunities WHERE id = ?'); $st->execute([$opp]);
            $o = $st->fetch();
            if ($o) $nomProjet = trim((string) $o['city'] . ((string) ($o['spot'] ?? '') !== '' ? ' — ' . $o['spot'] : ''));
        } catch (Throwable $e) {}
        $r = proj_pour_candidat(db(), $opp, $fiche, portail_crm_uploads());
        $fich = array_map(fn($e) => [
            'ref' => $e['ref'], 'dossier' => $e['dossier'], 'nom' => $e['nom'], 'mime' => $e['mime'], 'taille' => (int) $e['taille'],
            'at' => (string) $e['at'], 'nouveau' => $e['at'] !== '' && strtotime((string) $e['at']) > time() - 14 * 86400,
        ], $r['fichiers']);
        json_out(['projet' => ['id' => $opp, 'nom' => $nomProjet], 'fichiers' => $fich, 'verrous' => (object) $r['verrous'], 'signe' => $r['signe']]);
    }
    if ($method === 'GET' && $path === '/mes-fichiers/voir') {
        $fiche = portail_fiche_crm($cid);
        $opp = (int) ($fiche['opp_id'] ?? 0);
        $ref = trim((string) ($_GET['ref'] ?? ''));
        $stopped = $fiche && (int) $fiche['closed'] === 1 && preg_match('/abouti|ouverte/i', (string) ($fiche['closure_reason'] ?? '')) !== 1;
        if ($opp <= 0 || $stopped) json_out(['error' => 'not_found'], 404);
        foreach (proj_pour_candidat(db(), $opp, $fiche, portail_crm_uploads())['fichiers'] as $e) {
            if ($e['ref'] === $ref) proj_servir($e, !empty($_GET['dl']));
        }
        json_out(['error' => 'not_found'], 404);
    }

    // Chatbox candidat ↔ consultant : le fil vit dans crm_chat_messages (clé =
    // e-mail du candidat) et ressort dans la fiche candidat du CRM. Même DDL
    // des deux côtés (IF NOT EXISTS) — le premier arrivé pose la table.
    if ($path === '/chat' || $path === '/chat-unread') {
        $c = candidate_row($cid);
        $email = strtolower(trim((string) ($c['email'] ?? '')));
        if ($email === '') json_out(['messages' => [], 'unread' => 0, 'available' => false]);
        db()->exec('CREATE TABLE IF NOT EXISTS crm_chat_messages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            chat_email VARCHAR(190) NOT NULL,
            sender ENUM(\'consultant\', \'candidat\') NOT NULL,
            sender_name VARCHAR(120) NOT NULL DEFAULT \'\',
            body TEXT NOT NULL,
            kind VARCHAR(24) NOT NULL DEFAULT \'text\',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            read_by_crm TINYINT(1) NOT NULL DEFAULT 0,
            read_by_candidat TINYINT(1) NOT NULL DEFAULT 0,
            KEY idx_chat_email (chat_email, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        try { db()->exec("ALTER TABLE crm_chat_messages ADD COLUMN kind VARCHAR(24) NOT NULL DEFAULT 'text' AFTER body"); } catch (Throwable $e) { /* déjà là */ }
        // Compteur léger pour le badge de la bulle : ne marque RIEN comme lu.
        if ($method === 'GET' && $path === '/chat-unread') {
            $st = db()->prepare("SELECT COUNT(*) FROM crm_chat_messages WHERE chat_email = ? AND sender = 'consultant' AND read_by_candidat = 0");
            $st->execute([$email]);
            json_out(['unread' => (int) $st->fetchColumn(), 'available' => true]);
        }
        if ($method === 'POST' && $path === '/chat') {
            $in = body();
            $body = trim((string) ($in['body'] ?? ''));
            if ($body === '') json_out(['error' => 'empty_body'], 422);
            $name = trim(((string) ($c['first_name'] ?? '')) . ' ' . ((string) ($c['last_name'] ?? '')));
            $kind = ($in['kind'] ?? '') === 'dispo_reply' ? 'dispo_reply' : 'text';
            // Premier non-lu d'une salve → un (seul) e-mail au consultant.
            $stU = db()->prepare("SELECT COUNT(*) FROM crm_chat_messages WHERE chat_email = ? AND sender = 'candidat' AND read_by_crm = 0");
            $stU->execute([$email]);
            $hadUnread = (int) $stU->fetchColumn();
            db()->prepare("INSERT INTO crm_chat_messages (chat_email, sender, sender_name, body, kind, read_by_candidat) VALUES (?, 'candidat', ?, ?, ?, 1)")
                ->execute([$email, mb_substr($name !== '' ? $name : $email, 0, 120), mb_substr($body, 0, 4000), $kind]);
            if ($hadUnread === 0) chat_notify_consultant($c, $email, $body);
            $qui = trim((string) ($c['interlocutor'] ?? '')) ?: pl_t('chat_qui');
            if ($kind === 'dispo_reply') {
                // Les disponibilités données via les chips : l'agent confirme, et le
                // bandeau « À joindre » de la fiche CRM se met à jour tout seul.
                db()->prepare("INSERT INTO crm_chat_messages (chat_email, sender, sender_name, body, kind, read_by_crm, read_by_candidat) VALUES (?, 'consultant', 'Mr Pierre', ?, 'text', 1, 1)")
                    ->execute([$email, pl_t('chat_dispo', ['qui' => $qui])]);
            } else {
                // Accusé automatique (demande client) : ce n'est PAS un chatbot —
                // on le dit au candidat et on l'invite à tout poser. Un seul
                // accusé par échange, et jamais au milieu d'un flux de l'agent
                // (questions de l'agent, confirmation de disponibilités).
                $st = db()->prepare("SELECT sender_name FROM crm_chat_messages WHERE chat_email = ? AND sender = 'consultant' ORDER BY id DESC LIMIT 1");
                $st->execute([$email]);
                $lastCons = $st->fetchColumn();
                if ($lastCons === false || !in_array($lastCons, ['Réponse automatique', 'Mr Pierre'], true)) {
                    // sender_name reste « Réponse automatique » : c'est une clé
                    // (le CRM l'exclut de ses statistiques), pas un texte affiché.
                    db()->prepare("INSERT INTO crm_chat_messages (chat_email, sender, sender_name, body, read_by_crm, read_by_candidat) VALUES (?, 'consultant', 'Réponse automatique', ?, 1, 1)")
                        ->execute([$email, pl_t('chat_auto', ['qui' => $qui])]);
                }
            }
        }
        // GET /chat comme POST /chat rendent le fil complet ; ouvrir le panneau
        // acquitte les messages du consultant.
        db()->prepare("UPDATE crm_chat_messages SET read_by_candidat = 1 WHERE chat_email = ? AND sender = 'consultant' AND read_by_candidat = 0")->execute([$email]);
        $st = db()->prepare('SELECT id, sender, sender_name, body, kind, created_at FROM crm_chat_messages WHERE chat_email = ? ORDER BY id');
        $st->execute([$email]);
        json_out(['available' => true, 'messages' => array_map(fn ($r) => [
            'id' => (int) $r['id'], 'sender' => (string) $r['sender'],
            'senderName' => (string) $r['sender_name'], 'body' => (string) $r['body'],
            'kind' => (string) ($r['kind'] ?? 'text'),
            'createdAt' => (string) $r['created_at'],
        ], $st->fetchAll())]);
    }

    switch ("$method $path") {
        case 'GET /':
        case 'GET /bootstrap':
            json_out(bootstrap($cid));

        case 'GET /candidate':
            json_out(candidate_payload($cid));

        case 'GET /journey':
            json_out(['steps' => journey($cid)]);

        // Parcours piloté par les étapes du back office (#4) + micro-modules (#5).
        case 'GET /parcours':
            json_out(parcours_display(parcours($cid)));

        // Chaque section vérifie côté serveur qu'elle est bien activée : couper
        // une section dans le CRM doit en fermer l'accès, pas seulement la cacher.
        case 'GET /badges':
            require_section('badges');
            json_out(['badges' => badges($cid)]);

        case 'GET /videos':
            require_section('videos');
            json_out(['videos' => videos_display(videos($cid))]);

        case 'GET /documents':
            require_section('documents');
            json_out(['documents' => documents_display(documents($cid))]);

        case 'GET /locations':
            require_section('map');
            json_out(['locations' => locations()]);

        case 'GET /opportunities':
            require_section('map');
            json_out(['opportunities' => opportunities_display(opportunities())]);

        case 'GET /investors':
            require_section('investors');
            require_level_2($cid);
            json_out(['investors' => investors_display(investors())]);

        case 'GET /agenda':
            require_section('agenda');
            json_out(agenda($cid));

        // Toute action du candidat suppose un parcours toujours ouvert.
        case 'POST /application':
            require_active($cid);
            json_out(submit_application($cid, body()));

        case 'POST /quiz':
            require_section('videos');
            require_active($cid);
            json_out(pass_quiz($cid, body()));

        case 'POST /videos/progress':
            require_section('videos');
            require_active($cid);
            json_out(video_progress($cid, body()));

        case 'POST /appointments':
            require_section('agenda');
            require_active($cid);
            json_out(book_appointment($cid, body()));

        case 'POST /interest':
            require_active($cid);
            json_out(register_interest($cid, body()));

        // Le candidat choisit son emplacement dans le carrousel : la zone est
        // reprise sur son compte ET sur sa fiche CRM (liaison par e-mail).
        case 'POST /location-choice':
            require_active($cid);
            json_out(choose_location($cid, body()));

        default:
            json_out(['error' => 'not_found', 'path' => $path], 404);
    }
} catch (Throwable $e) {
    error_log('portal api: ' . $e->getMessage());
    json_out(['error' => 'server_error'], 500);
}

/* =====================================================================
 *  Data builders
 * ===================================================================== */

function candidate_row(int $cid): array
{
    $st = db()->prepare('SELECT * FROM crm_cd_candidates WHERE id = ?');
    $st->execute([$cid]);
    $c = $st->fetch();
    if (!$c) {
        json_out(['error' => 'candidate_not_found'], 404);
    }
    return $c;
}

/** Authenticate a candidate by e-mail + password → set the session. */
/** Codes « mot de passe oublié » du portail (crm_cd_password_resets). */
function cd_ensure_password_resets(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec(
            'CREATE TABLE IF NOT EXISTS crm_cd_password_resets (
               id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               candidate_id INT UNSIGNED NOT NULL,
               code_hash    CHAR(64)     NOT NULL,
               expires_at   DATETIME     NOT NULL,
               used_at      DATETIME     NULL,
               attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
               request_ip   VARCHAR(45)  NULL,
               created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
               KEY idx_cand (candidate_id),
               KEY idx_code (code_hash)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    } catch (Throwable $e) { /* droits manquants : la route répondra uniforme */ }
    // Deux natures de jeton dans la même table, avec les mêmes garde-fous
    // (expiration, usage, essais) :
    //   'code'  — les 6 caractères saisis à la main. 30 min, usage unique.
    //   'link'  — le jeton long d'un lien direct. Réutilisable jusqu'à son
    //             expiration : un candidat qui reclique son e-mail ne doit pas
    //             tomber sur « lien déjà utilisé ».
    try {
        $has = db()->query("SHOW COLUMNS FROM crm_cd_password_resets LIKE 'kind'")->fetch();
        if (!$has) db()->exec("ALTER TABLE crm_cd_password_resets ADD COLUMN kind VARCHAR(8) NOT NULL DEFAULT 'code'");
    } catch (Throwable $e) { /* colonne déjà là / droits : sans gravité */ }
}

/**
 * Adresse publique de l'espace candidat. Même cascade que côté CRM : réglage
 * dédié, puis site + /espace-candidat/, puis déduction depuis la requête — un
 * chemin relatif ne veut rien dire dans un e-mail.
 */
function cd_portal_url(): string
{
    $v = setting('portal_url');
    if ($v !== null && trim($v) !== '') return trim($v);
    $v = setting('site_url');
    if ($v !== null && trim($v) !== '') return rtrim(trim($v), '/') . '/espace-candidat/';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $https . '://' . $host . '/espace-candidat/';
}

/** Jeton d'un lien direct : 32 octets, donc non devinable par force brute. */
function cd_link_token(): string
{
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

/**
 * Empreinte d'un jeton de lien. Distincte de cd_reset_hash(), qui met en
 * MAJUSCULES : anodin pour un code à six caractères saisi à la main, fatal
 * pour un jeton base64url dont la casse porte de l'information.
 */
function cd_link_hash(string $token): string
{
    return hash('sha256', 'link:' . trim($token));
}

/**
 * Crée un lien de connexion directe et renvoie son URL complète.
 *
 * Le jeton n'est stocké que HACHÉ : une fuite de la table ne donne accès à
 * aucun compte. `$days` borne la validité — court pour un mot de passe oublié,
 * plus long pour un e-mail d'étape qu'on peut ouvrir quelques jours plus tard.
 * Renvoie '' si la table est indisponible : l'e-mail partira sans lien plutôt
 * qu'avec un lien mort.
 */
function cd_make_login_link(int $candidateId, int $days = 14): string
{
    cd_ensure_password_resets();
    $tok = cd_link_token();
    try {
        db()->prepare('INSERT INTO crm_cd_password_resets (candidate_id, code_hash, expires_at, request_ip, kind)
                       VALUES (?,?,(NOW() + INTERVAL ? DAY),?,\'link\')')
            ->execute([$candidateId, cd_link_hash($tok), max(1, $days), $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) { return ''; }
    return rtrim(cd_portal_url(), '/') . '/#acces=' . $tok;
}

function cd_reset_code(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // 32 signes → 40 bits
    $out = '';
    for ($i = 0; $i < 8; $i++) $out .= $alphabet[random_int(0, 31)];
    return $out;
}

function cd_reset_hash(string $code): string
{
    return hash('sha256', strtoupper(trim($code)));
}

function login_candidate(array $b): array
{
    $email = strtolower(trim((string) ($b['email'] ?? '')));
    $pw = (string) ($b['password'] ?? '');
    $st = db()->prepare('SELECT id, password_hash FROM crm_cd_candidates WHERE email = ?');
    $st->execute([$email]);
    $r = $st->fetch();
    if (!$r || !password_verify($pw, (string) $r['password_hash'])) {
        json_out(['error' => 'bad_credentials'], 401);
    }
    // Anti-fixation : nouvel identifiant de session au moment où l'on devient
    // authentifié — un id de session pré-connu d'un tiers devient inutilisable.
    session_regenerate_id(true);
    $_SESSION['candidate_id'] = (int) $r['id'];
    return ['ok' => true, 'candidate' => candidate_payload((int) $r['id'])];
}

/**
 * Effective portal state — a candidate created from the landing starts at
 * Niveau 1; once staff advance the linked CRM candidate (same e-mail) past
 * "Dossier reçu", the portal opens to Niveau 2. Falls back to the stored
 * crm_cd_candidates values (and never downgrades a form-validated level 2).
 */
function derived_state(array $c): array
{
    $level = (int) $c['level'];
    $step = (int) $c['current_step'];
    $comp = (int) $c['completion'];
    $closed = false; $reason = '';
    if (!empty($c['email'])) {
        try {
            // Une même requête interroge le parcours plusieurs fois (bootstrap
            // appelle documents, vidéos, emplacements…) : on ne relit le CRM
            // qu'une fois. Aucune route du portail n'écrit dans crm_candidates.
            static $crmCache = [];
            // Correspondance insensible à la casse et aux espaces : la fiche
            // CRM a pu être encodée « Jean@… » quand le portail a « jean@… ».
            $key = strtolower(trim((string) $c['email']));
            if (!array_key_exists($key, $crmCache)) {
                $st = db()->prepare('SELECT stage_idx, closed, closure_reason FROM crm_candidates WHERE LOWER(TRIM(email)) = ? ORDER BY id DESC LIMIT 1');
                $st->execute([$key]);
                $crmCache[$key] = $st->fetch() ?: null;
            }
            $r = $crmCache[$key];
            if ($r) {
                $closed = (int) ($r['closed'] ?? 0) === 1;
                $reason = (string) ($r['closure_reason'] ?? '');
                if ($level < 2 && (int) $r['stage_idx'] >= portal_n2_stage()) {
                    $level = 2; $step = max($step, 3);
                }
            }
            // Progression RÉELLE du dossier : étapes terminées / total du
            // parcours CRM — la même jauge que « x/14 terminées ». Le champ
            // completion de crm_cd_candidates est une valeur d'amorçage jamais mise
            // à jour (« 65 % » alors que le parcours affiche 0/14) : dès que le
            // parcours existe, il fait foi — fiche CRM introuvable = 0 étape
            // terminée, exactement comme l'affichage du parcours.
            static $stageCount = null;
            if ($stageCount === null) {
                $stageCount = (int) db()->query('SELECT COUNT(*) FROM crm_stages')->fetchColumn();
            }
            if ($stageCount > 0) {
                $doneStages = $r ? max(0, min((int) $r['stage_idx'], $stageCount)) : 0;
                $comp = (int) round($doneStages / $stageCount * 100);
                if ($closed && closure_is_success($reason)) $comp = 100;
            }
        } catch (Throwable $e) { /* crm table/column may be absent — ignore */ }
    }
    // Parcours arrêté par le consultant : l'espace se referme. Le candidat garde
    // l'accès à son dossier mais plus aux contenus confidentiels du Niveau 2.
    // Exception : un arrêt « abouti » (boutique ouverte) n'est pas un abandon.
    $stopped = $closed && !closure_is_success($reason);
    if ($stopped) $level = 1;
    return ['level' => $level, 'step' => $step, 'completion' => $comp,
            'closed' => $closed, 'stopped' => $stopped, 'closureReason' => $reason];
}

function candidate_payload(int $cid): array
{
    $c = candidate_row($cid);
    $d = derived_state($c);
    $level = $d['level'];
    $n2 = $level === 2;
    return [
        'id'           => (int) $c['id'],
        'firstName'    => $c['first_name'],
        'lastName'     => $c['last_name'],
        'initials'     => mb_strtoupper(mb_substr($c['first_name'], 0, 1) . mb_substr($c['last_name'], 0, 1)),
        'age'          => $c['age'] !== null ? (int) $c['age'] : null,
        'zone'         => $c['zone'],
        'level'        => $level,
        'currentStep'  => $d['step'],
        'completion'   => $d['completion'],
        'appliedOn'    => $c['applied_on'],
        'interlocutor' => $c['interlocutor'],
        'closed'       => (bool) $d['closed'],
        'stopped'      => (bool) $d['stopped'],
        'closureReason' => (string) $d['closureReason'],
        'statusLabel'  => $d['stopped'] ? pl_t('st_closed')
            : ($d['closed'] ? pl_t('st_done') : ($n2 ? pl_t('st_valid') : pl_t('st_review'))),
        'agendaMeta'   => $d['stopped'] ? pl_t('st_closed')
            : (($appt = next_appointment_label($cid)) !== null
                ? pl_t('ag_booked', ['quand' => $appt]) : pl_t('ag_todo')),
        // Langue du candidat (fiche CRM) : l'espace s'affiche dans celle-ci.
        'lang'         => lang_for_email((string) ($c['email'] ?? '')),
        // « Profil complété » = le formulaire a été rendu. Il ne dépend plus du
        // Niveau 2, que seul l'avancement du parcours dans le CRM accorde.
        'profilDone'   => application_exists($cid),
    ];
}

function application_exists(int $cid): bool
{
    $st = db()->prepare('SELECT 1 FROM crm_cd_applications WHERE candidate_id = ? LIMIT 1');
    $st->execute([$cid]);
    return (bool) $st->fetchColumn();
}

/** Prochain rendez-vous réservé par ce candidat (« Mardi 8 juillet · 10h00 »). */
function next_appointment_label(int $cid): ?string
{
    $st = db()->prepare(
        'SELECT s.day_label, s.time_label
           FROM crm_cd_appointments a JOIN crm_cd_agenda_slots s ON s.id = a.slot_id
          WHERE a.candidate_id = ? ORDER BY a.id DESC LIMIT 1'
    );
    $st->execute([$cid]);
    $r = $st->fetch();
    return $r ? $r['day_label'] . ' · ' . $r['time_label'] : null;
}

function journey(int $cid): array
{
    $c = candidate_row($cid);
    $d = derived_state($c);
    $c['level'] = $d['level']; // reflect CRM-synced level in the subtitle overrides
    $active = $d['step']; // 1-indexed active step
    $sql = 'SELECT s.id, s.position, s.name, s.subtitle, s.is_final,
                   cs.subtitle AS override_subtitle
              FROM crm_cd_journey_steps s
              LEFT JOIN crm_cd_candidate_steps cs
                     ON cs.step_id = s.id AND cs.candidate_id = ?
             ORDER BY s.position';
    $st = db()->prepare($sql);
    $st->execute([$cid]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $pos = (int) $r['position'];
        $state = $pos < $active ? 'done' : ($pos === $active ? 'active' : 'future');
        // level-2 overrides only apply once the candidate reached level 2
        $sub = $r['subtitle'];
        if ($c['level'] == 2 && $r['override_subtitle'] !== null) {
            $sub = $r['override_subtitle'];
        }
        $out[] = [
            'position' => $pos,
            'name'     => $r['name'],
            'subtitle' => $sub,
            'isFinal'  => (bool) $r['is_final'],
            'state'    => $state,
        ];
    }
    return $out;
}

/**
 * Parcours candidat piloté par le back office (#4/#5).
 *
 * Les étapes proviennent de `crm_stages` (configurées dans le CRM) et l'étape
 * atteinte du candidat de `crm_candidates.stage_idx` (liaison par e-mail).
 * Chaque étape expose ses documents requis (avec l'état « fourni »), ses
 * annexes et ses micro-modules attachés (crm_stage_modules).
 *
 * Règles d'accès :
 *   - position < étape atteinte   → 'done'   : étape terminée
 *   - position = étape atteinte   → 'active' : étape disponible
 *   - position > étape atteinte   → 'locked' : affichée en gris, inaccessible
 * Un micro-module n'est « disponible » que sur une étape active ou terminée.
 */
function parcours(int $cid): array
{
    $c = candidate_row($cid);
    $email = strtolower(trim((string) ($c['email'] ?? '')));

    // Étapes du back office. Sans table crm_stages, le parcours reste vide et le
    // portail retombe sur son affichage historique.
    try {
        $stages = db()->query('SELECT * FROM crm_stages ORDER BY position')->fetchAll();
    } catch (Throwable $e) { return ['ready' => false, 'steps' => []]; }
    if (!$stages) return ['ready' => false, 'steps' => []];

    // Dossier CRM du candidat (étape atteinte + clôture éventuelle).
    $crmId = null; $active = 0; $closed = false;
    if ($email !== '') {
        try {
            // Insensible à la casse/espaces : même normalisation que le badge
            // « Mon dossier » — les deux doivent trouver la même fiche.
            $st = db()->prepare('SELECT id, stage_idx, closed FROM crm_candidates WHERE LOWER(TRIM(email)) = ? ORDER BY id DESC LIMIT 1');
            $st->execute([$email]);
            if ($r = $st->fetch()) {
                $crmId = (int) $r['id'];
                $active = max(0, (int) $r['stage_idx']);
                $closed = (int) $r['closed'] === 1;
            }
        } catch (Throwable $e) { /* CRM indisponible : parcours au départ */ }
    }

    // Documents requis par étape + ceux déjà fournis par ce candidat.
    $docsByStage = [];
    try {
        $rows = db()->query('SELECT sd.stage_id, sd.name, sd.required, s.position
                               FROM crm_stage_docs sd JOIN crm_stages s ON s.id = sd.stage_id
                              ORDER BY s.position, sd.position')->fetchAll();
        foreach ($rows as $r) $docsByStage[(int) $r['position']][] = ['name' => (string) $r['name'], 'required' => (int) $r['required'] === 1];
    } catch (Throwable $e) { /* sans documents */ }
    $received = [];
    if ($crmId !== null) {
        try {
            $st = db()->prepare('SELECT stage_idx, doc_name FROM crm_candidate_docs WHERE candidate_id = ? AND received = 1');
            $st->execute([$crmId]);
            foreach ($st->fetchAll() as $r) $received[(int) $r['stage_idx'] . '|' . (string) $r['doc_name']] = true;
        } catch (Throwable $e) { /* sans état de dépôt */ }
    }

    // Annexes téléversées par étape (documents mis à disposition du candidat),
    // dans SA langue : même règle que les e-mails du CRM (`tr_annexes_langue`).
    $filesByStage = [];
    try {
        $parEtape = [];
        // Pas de SELECT * : la colonne `data` peut porter des Mo par fichier.
        $lg = db()->query("SHOW COLUMNS FROM crm_stage_files LIKE 'lang'")->fetch() ? 'lang' : 'NULL AS lang';
        foreach (db()->query("SELECT id, stage_idx, name, $lg FROM crm_stage_files ORDER BY stage_idx, id")->fetchAll() as $r) {
            $parEtape[(int) $r['stage_idx']][] = $r;
        }
        foreach ($parEtape as $idx => $rows) {
            foreach (tr_annexes_langue($rows, portal_lang()) as $r) {
                $filesByStage[$idx][] = ['id' => (int) $r['id'], 'name' => (string) $r['name']];
            }
        }
    } catch (Throwable $e) { /* sans annexes */ }

    // Micro-modules attachés (socle #5 — chaque module a son développement propre).
    $modsByStage = [];
    try {
        foreach (db()->query('SELECT * FROM crm_stage_modules WHERE enabled = 1 ORDER BY stage_idx, position, id')->fetchAll() as $r) {
            $cfg = null;
            if (!empty($r['config'])) { $d = json_decode((string) $r['config'], true); $cfg = is_array($d) ? $d : null; }
            $modsByStage[(int) $r['stage_idx']][] = [
                'id' => (int) $r['id'], 'moduleKey' => (string) $r['module_key'],
                'title' => (string) $r['title'], 'subtitle' => (string) ($r['subtitle'] ?? ''),
                'required' => (int) $r['required'] === 1, 'config' => $cfg,
            ];
        }
    } catch (Throwable $e) { /* table absente : aucun micro-module */ }

    $steps = [];
    foreach ($stages as $s) {
        $pos = (int) $s['position'];
        $state = $pos < $active ? 'done' : ($pos === $active ? 'active' : 'locked');
        $docs = array_map(function (array $d) use ($pos, $received) {
            return ['name' => $d['name'], 'required' => $d['required'], 'received' => isset($received[$pos . '|' . $d['name']])];
        }, $docsByStage[$pos] ?? []);
        $missing = 0;
        foreach ($docs as $d) if ($d['required'] && !$d['received']) $missing++;
        // Un micro-module n'est ouvert que si l'étape est déclenchée (active/terminée).
        $unlocked = $state !== 'locked';
        // Un questionnaire déjà rempli le dit sur sa carte, avec sa date.
        $mods = array_map(function (array $m) use ($unlocked, $email) {
            $answeredAt = null;
            if ($unlocked && $m['moduleKey'] === 'questionnaire') {
                $fid = (int) ($m['config']['formId'] ?? 0);
                if ($fid > 0) $answeredAt = form_submitted_at($fid, $email);
            }
            return $m + ['available' => $unlocked, 'answeredAt' => $answeredAt];
        }, $modsByStage[$pos] ?? []);
        $steps[] = [
            'position'  => $pos,
            'name'      => (string) $s['name'],
            'blocking'  => (int) $s['blocking'] === 1,
            // Rétro-agenda : durée indicative réglée dans le CRM (jours), ou null.
            'durationDays' => isset($s['duration_days']) && $s['duration_days'] !== null ? (int) $s['duration_days'] : null,
            'state'     => $state,
            'accessible' => $unlocked,
            'documents' => $docs,
            'missingRequired' => $missing,
            'annexes'   => $unlocked ? ($filesByStage[$pos] ?? []) : [],
            'modules'   => $mods,
        ];
    }
    return ['ready' => true, 'closed' => $closed, 'activeStep' => $active, 'steps' => $steps];
}

function badges(int $cid): array
{
    $level = candidate_level($cid); // niveau effectif (parcours CRM + clôture)
    $st = db()->prepare(
        'SELECT b.*, cb.earned_label
           FROM crm_cd_badges b
           LEFT JOIN crm_cd_candidate_badges cb
                  ON cb.badge_id = b.id AND cb.candidate_id = ?
          ORDER BY b.position'
    );
    $st->execute([$cid]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $earned = $r['earned_label'] !== null;
        $out[] = [
            'code'        => $r['code'],
            'name'        => $r['name'],
            'icon'        => $r['icon'],
            'position'    => (int) $r['position'],
            'earned'      => $earned,
            'label'       => $earned ? $r['earned_label'] : $r['locked_hint'],
            'requiresN2'  => (bool) $r['requires_n2'],
        ];
    }
    return $out;
}

function videos(int $cid): array
{
    $level = candidate_level($cid); // niveau effectif (parcours CRM + clôture)
    $st = db()->prepare(
        'SELECT v.*, COALESCE(vp.progress, 0) AS progress
           FROM crm_cd_videos v
           LEFT JOIN crm_cd_video_progress vp
                  ON vp.video_id = v.id AND vp.candidate_id = ?
          ORDER BY v.position'
    );
    $st->execute([$cid]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $locked = ((int) $r['requires_n2'] === 1) && $level < 2;
        $prog = (int) $r['progress'];
        $out[] = [
            'id'       => (int) $r['id'],
            'title'    => $r['title'],
            'duration' => $r['duration'],
            'thumb'    => $r['thumb'],
            'url'      => (string) ($r['video_url'] ?? ''),
            'progress' => $prog,
            'locked'   => $locked,
            'status'   => $locked ? pl_t('vid_n2') : ($prog >= 100 ? pl_t('vid_seen') : ($prog > 0 ? $prog . ' %' : $r['duration'])),
        ];
    }
    return $out;
}

/**
 * Prochain rendez-vous du candidat, planifié par son consultant dans le CRM
 * (crm_appointments, rattaché par le nom de la fiche CRM — même e-mail).
 * La prise de rendez-vous en ligne a été retirée : le rendez-vous s'affiche
 * dans le parcours et le dossier dès que le consultant l'a fixé.
 */
function next_rdv(int $cid): ?array
{
    try {
        $c = candidate_row($cid);
        $email = strtolower(trim((string) ($c['email'] ?? '')));
        if ($email === '') return null;
        $st = db()->prepare('SELECT name FROM crm_candidates WHERE LOWER(email) = ? LIMIT 1');
        $st->execute([$email]);
        $name = (string) ($st->fetchColumn() ?: '');
        if ($name === '') return null;
        $st = db()->prepare(
            "SELECT * FROM crm_appointments
              WHERE prospect = ? AND status IN ('prevu','confirme') AND starts_at >= NOW()
              ORDER BY starts_at ASC LIMIT 1"
        );
        $st->execute([$name]);
        $r = $st->fetch();
        if (!$r) return null;
        // « mardi 12 août · 10h00 » — heure belge, dans la langue du candidat
        // (le français garde sa forme historique).
        $when = (string) $r['starts_at'];
        try {
            $d = new DateTime($when, new DateTimeZone('Europe/Brussels'));
            if (portal_lang() === 'fr') {
                $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
                $when = $jours[(int) $d->format('w')] . ' ' . (int) $d->format('j') . ' ' . fr_month((int) $d->format('n'))
                      . ' · ' . $d->format('H\hi');
            } else {
                $when = tr_date($d->getTimestamp(), portal_lang(), false) . ' · ' . $d->format('H:i');
            }
        } catch (Throwable $e) { /* libellé brut à défaut */ }
        $types = ['telephone' => pl_t('type_telephone'), 'visio' => pl_t('type_visio'), 'physique' => pl_t('type_physique')];
        return [
            'title'    => tx((string) $r['title']),
            'when'     => $when,
            'type'     => $types[(string) ($r['appt_type'] ?? '')] ?? pl_t('type_rdv'),
            'location' => (string) ($r['location'] ?? ''),
            'host'     => (string) ($r['host_name'] ?? ''),
            'meetUrl'  => (string) ($r['meet_url'] ?? ''),
        ];
    } catch (Throwable $e) {
        return null;                       // tables CRM absentes : pas de rendez-vous
    }
}

/* ---- Documents du projet (« 📁 Fichiers » du CRM, règles : projets.php) ---- */

/** Le dossier uploads du CRM vu d'ici : production, puis l'arborescence du dépôt. */
function portail_crm_uploads(): string
{
    foreach (array_filter([getenv('CRM_UPLOADS_DIR') ?: null, dirname(__DIR__, 3) . '/crm/public/uploads', dirname(__DIR__) . '/crm/uploads']) as $b) {
        if (is_dir($b)) return $b;
    }
    return dirname(__DIR__, 3) . '/crm/public/uploads';
}

/** La fiche CRM du candidat connecté (même correspondance que derived_state) : opp_id, étape, clôture. */
function portail_fiche_crm(int $cid): ?array
{
    $mail = strtolower(trim((string) (candidate_row($cid)['email'] ?? '')));
    if ($mail === '') return null;
    try {
        $st = db()->prepare('SELECT id, opp_id, stage_idx, closed, closure_reason FROM crm_candidates WHERE LOWER(TRIM(email)) = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$mail]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) { return null; }
}

function documents(int $cid): array
{
    $level = candidate_level($cid); // niveau effectif (parcours CRM + clôture)
    $rows = db()->query('SELECT * FROM crm_cd_documents ORDER BY position')->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'title'      => $r['title'],
            'meta'       => $r['meta'],
            'status'     => $r['status'],
            'icon'       => $r['icon'],
            'requiresN2' => (bool) $r['requires_n2'],
            'locked'     => ((int) $r['requires_n2'] === 1) && $level < 2,
            'legalNote'  => $r['legal_note'],
        ];
    }
    return $out;
}

function locations(): array
{
    $rows = db()->query('SELECT * FROM crm_cd_locations ORDER BY id')->fetchAll();
    return array_map(function ($r) {
        return [
            'name'      => $r['name'],
            'type'      => $r['type'],
            'x'         => (float) $r['pos_x'],
            'y'         => (float) $r['pos_y'],
            'year'      => $r['open_year'],
            'note'      => $r['note'],
            'surf'      => $r['surface'],
            'dispo'     => $r['dispo'],
            'loyer'     => $r['rent'],
            'bail'      => $r['lease'],
            'chal'      => $r['catchment'],
        ];
    }, $rows);
}

function opportunities(int $cid = 0): array
{
    /* Un emplacement attribué est archivé (plus proposé à personne) — sauf pour
       le candidat retenu, qui doit continuer à voir SA boutique. */
    $assignedCol = false;
    try { $assignedCol = (bool) db()->query("SHOW COLUMNS FROM crm_cd_opportunities LIKE 'assigned_candidate_id'")->fetch(); } catch (Throwable $e) {}
    if ($assignedCol && $cid > 0) {
        $st = db()->prepare('SELECT * FROM crm_cd_opportunities WHERE archived = 0 OR assigned_candidate_id = ? ORDER BY position');
        $st->execute([$cid]); $rows = $st->fetchAll();
    } else {
        $rows = db()->query('SELECT * FROM crm_cd_opportunities WHERE archived = 0 ORDER BY position')->fetchAll();
    }
    return array_map(function ($r) use ($cid) {
        return [
            'retained'   => $cid > 0 && isset($r['assigned_candidate_id']) && (int) $r['assigned_candidate_id'] === $cid,
            'city'       => $r['city'],
            'spot'       => $r['spot'],
            'zip'        => (string) ($r['postal_code'] ?? ''),
            'surf'       => $r['surface'],
            'ca'         => $r['revenue'],
            'inv'        => $r['investment'],
            'fin'        => $r['completion'],
            'status'     => $r['status'],
            'kind'       => $r['kind'],
            'photo'      => $r['photo'] ?? null,
        ];
    }, $rows);
}

function investors(): array
{
    $rows = db()->query('SELECT * FROM crm_cd_investors ORDER BY position')->fetchAll();
    return array_map(function ($r) {
        return [
            'letter' => $r['letter'],
            'kind'   => $r['kind'],
            'amount' => $r['amount'],
            'zones'  => $r['zones'],
        ];
    }, $rows);
}

function agenda(int $cid): array
{
    // Réservation actuelle du candidat (affichage + pour garder SON créneau
    // visible dans la liste quand il veut en changer).
    $st = db()->prepare(
        'SELECT a.slot_id, s.day_label, s.time_label
           FROM crm_cd_appointments a JOIN crm_cd_agenda_slots s ON s.id = a.slot_id
          WHERE a.candidate_id = ? ORDER BY a.id DESC LIMIT 1'
    );
    $st->execute([$cid]);
    $booking = $st->fetch();
    $ownSlot = $booking ? (int) $booking['slot_id'] : 0;

    // Un créneau réservé par quelqu'un d'autre n'est plus proposé : sans ce
    // filtre, deux candidats pouvaient « réserver » la même plage.
    $rs = db()->prepare('SELECT * FROM crm_cd_agenda_slots WHERE is_booked = 0 OR id = ? ORDER BY day_order, time_label');
    $rs->execute([$ownSlot]);
    $days = [];
    foreach ($rs->fetchAll() as $r) {
        $days[$r['day_label']][] = [
            'id'    => (int) $r['id'],
            'label' => $r['time_label'],
        ];
    }
    $out = [];
    foreach ($days as $day => $times) {
        $out[] = ['day' => $day, 'times' => $times];
    }
    return [
        'days'    => $out,
        'booked'  => $booking ? ($booking['day_label'] . ' · ' . $booking['time_label']) : null,
    ];
}

/* ---- Contenus de la base, traduits pour l'affichage ---------------------
 * Séparés des fonctions de lecture : celles-ci servent aussi aux contrôles
 * (accès à un questionnaire, rapprochement d'un emplacement…), qui doivent
 * travailler sur le français d'origine — et ne pas dépenser le budget IA. */

/** Parcours : nom d'étape, documents demandés, titre et sous-titre des modules. */
function parcours_display(array $p): array
{
    if (portal_lang() === 'fr' || empty($p['steps'])) return $p;
    foreach ($p['steps'] as &$st) {
        $st['name'] = tx($st['name']);
        foreach ($st['documents'] as &$d) $d['name'] = tx($d['name']);
        unset($d);
        foreach ($st['modules'] as &$m) { $m['title'] = tx($m['title']); $m['subtitle'] = tx($m['subtitle']); }
        unset($m);
    }
    unset($st);
    return $p;
}

function videos_display(array $rows): array
{
    if (portal_lang() === 'fr') return $rows;
    return array_map(fn ($v) => ['title' => tx($v['title'])] + $v, $rows);
}

function documents_display(array $rows): array
{
    if (portal_lang() === 'fr') return $rows;
    return array_map(fn ($d) => ['title' => tx($d['title']), 'meta' => tx($d['meta']),
        'legalNote' => $d['legalNote'] !== null ? tx($d['legalNote']) : null] + $d, $rows);
}

/** Emplacements : seul le statut se traduit. Ville et lieu sont des noms
 *  propres — et le libellé « ville — lieu » sert de clé au choix du candidat. */
function opportunities_display(array $rows): array
{
    if (portal_lang() === 'fr') return $rows;
    return array_map(fn ($o) => ['status' => tx($o['status'])] + $o, $rows);
}

function investors_display(array $rows): array
{
    if (portal_lang() === 'fr') return $rows;
    return array_map(fn ($i) => ['kind' => tx($i['kind'])] + $i, $rows);
}

function bootstrap(int $cid): array
{
    // Le chargement initial n'envoie que ce à quoi ce candidat a droit : une
    // section coupée dans le CRM, ou un contenu réservé au Niveau 2, ne part
    // pas « caché côté navigateur » — il ne part pas du tout.
    $n2 = candidate_level($cid) >= 2;
    return [
        'candidate'     => candidate_payload($cid),
        'journey'       => journey($cid),
        'badges'        => section_on('badges') ? badges($cid) : [],
        'videos'        => section_on('videos') ? videos_display(videos($cid)) : [],
        'documents'     => section_on('documents') ? documents_display(documents($cid)) : [],
        'locations'     => section_on('map') ? locations() : [],
        // Emplacements : même source que l'onglet Localisation du CRM
        // (crm_cd_opportunities) et que la page franchise publique — pas de
        // niveau requis, le candidat y choisit son emplacement dès le début.
        'opportunities' => section_on('map') ? opportunities_display(opportunities($cid)) : [],
        'investors'     => (section_on('investors') && $n2) ? investors_display(investors()) : [],
        'agenda'        => section_on('agenda') ? agenda($cid) : ['days' => [], 'booked' => null],
        // Prochain rendez-vous fixé par le consultant (CRM) : affiché dans le
        // parcours et le dossier — la prise de rendez-vous en ligne est retirée.
        'rdv'           => next_rdv($cid),
    ] + portal_prefs();
}

/* =====================================================================
 *  Mutations
 * ===================================================================== */

function submit_application(int $cid, array $b): array
{
    $required = ['parcours', 'expBoul', 'dispo', 'zone', 'apport', 'needBank', 'needSubord', 'motivation'];
    foreach ($required as $k) {
        if (!isset($b[$k]) || trim((string) $b[$k]) === '') {
            json_out(['error' => 'incomplete', 'missing' => $k], 422);
        }
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            'INSERT INTO crm_cd_applications
               (candidate_id, parcours, exp_boul, dispo, zone, apport, need_bank, need_subord, motivation)
             VALUES (?,?,?,?,?,?,?,?,?)'
        );
        $st->execute([
            $cid,
            (string) $b['parcours'],
            (string) $b['expBoul'],
            (string) $b['dispo'],
            (string) $b['zone'],
            (int) preg_replace('/\D/', '', (string) $b['apport']),
            $b['needBank'] === 'Oui' ? 'Oui' : 'Non',
            $b['needSubord'] === 'Oui' ? 'Oui' : 'Non',
            (string) $b['motivation'],
        ]);

        // Le dossier est complet, la barre de progression avance — mais le
        // Niveau 2 ne s'ouvre PAS ici : remplir soi-même un formulaire ne peut
        // pas donner accès aux emplacements et aux investisseurs. C'est
        // l'avancement du parcours dans le CRM qui l'ouvre (voir derived_state).
        $pdo->prepare('UPDATE crm_cd_candidates SET current_step = 3, completion = 90 WHERE id = ?')
            ->execute([$cid]);

        award_badge($cid, 'valide', 'Débloqué · ' . date('j') . ' ' . fr_month((int) date('n')));

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return [
        'ok'        => true,
        'candidate' => candidate_payload($cid),
        'badge'     => ['code' => 'valide', 'name' => 'Candidat Validé'],
    ];
}

/** Enregistre l'emplacement choisi par le candidat (carrousel de l'espace). */
function choose_location(int $cid, array $b): array
{
    $zone = mb_substr(trim((string) ($b['zone'] ?? '')), 0, 120);
    if ($zone === '') json_out(['error' => 'zone_required'], 422);
    // Seuls les emplacements réellement proposés sont acceptés : pas de zone
    // arbitraire injectée depuis le navigateur.
    $known = false;
    try {
        foreach (db()->query("SELECT city, spot FROM crm_cd_opportunities WHERE archived = 0")->fetchAll() as $o) {
            $label = trim((string) $o['city'] . ((string) $o['spot'] !== '' ? ' — ' . (string) $o['spot'] : ''));
            if ($label === $zone || (string) $o['city'] === $zone) { $known = true; $zone = $label; break; }
        }
    } catch (Throwable $e) { /* table absente : on refuse plutôt que d'accepter n'importe quoi */ }
    if (!$known) json_out(['error' => 'zone_unknown'], 422);

    $c = candidate_row($cid);
    db()->prepare('UPDATE crm_cd_candidates SET zone = ? WHERE id = ?')->execute([$zone, $cid]);
    // Répercussion sur la fiche CRM + annotation pour l'équipe.
    try {
        $email = strtolower(trim((string) ($c['email'] ?? '')));
        if ($email !== '') {
            $st = db()->prepare('SELECT id FROM crm_candidates WHERE email = ? ORDER BY id DESC LIMIT 1');
            $st->execute([$email]);
            if ($crmId = $st->fetchColumn()) {
                db()->prepare('UPDATE crm_candidates SET zone = ? WHERE id = ?')->execute([$zone, (int) $crmId]);
                $pos = (int) db()->query('SELECT COALESCE(MAX(position),-1)+1 FROM crm_notes WHERE candidate_id = ' . (int) $crmId)->fetchColumn();
                db()->prepare('INSERT INTO crm_notes (candidate_id,position,body,is_private,author,date_label) VALUES (?,?,?,0,?,?)')
                    ->execute([(int) $crmId, $pos, 'Emplacement choisi depuis son espace : ' . $zone, 'Espace candidat', "aujourd'hui"]);
            }
        }
    } catch (Throwable $e) { /* la zone du portail est déjà à jour */ }
    return ['ok' => true, 'zone' => $zone, 'candidate' => candidate_payload($cid)];
}

function pass_quiz(int $cid, array $b = []): array
{
    // score réel envoyé par le quiz ; le badge exige 2 bonnes réponses sur 3
    $score = max(0, min(100, (int) ($b['score'] ?? 0)));
    $earned = $score >= 67;
    if ($earned) {
        award_badge($cid, 'connaisseur', 'Quiz réussi · ' . $score . ' %');
    }
    return [
        'ok'     => true,
        'earned' => $earned,
        'score'  => $score,
        'badge'  => $earned ? ['code' => 'connaisseur', 'name' => 'Connaisseur'] : null,
    ];
}

/** Progression de visionnage d'une vidéo ; « Curieux » à 3 vidéos vues. */
function video_progress(int $cid, array $b): array
{
    $vid = (int) ($b['id'] ?? 0);
    $prog = max(0, min(100, (int) ($b['progress'] ?? 0)));
    $st = db()->prepare('SELECT requires_n2 FROM crm_cd_videos WHERE id = ?');
    $st->execute([$vid]);
    $row = $st->fetch();
    if (!$row) {
        json_out(['error' => 'video_not_found'], 404);
    }
    $level = candidate_level($cid); // niveau effectif (parcours CRM + clôture)
    if ((int) $row['requires_n2'] === 1 && $level < 2) {
        json_out(['error' => 'locked'], 403);
    }
    db()->prepare(
        'INSERT INTO crm_cd_video_progress (candidate_id, video_id, progress)
         VALUES (?,?,?)
         ON DUPLICATE KEY UPDATE progress = GREATEST(progress, VALUES(progress))'
    )->execute([$cid, $vid, $prog]);

    $st = db()->prepare('SELECT COUNT(*) FROM crm_cd_video_progress WHERE candidate_id = ? AND progress >= 100');
    $st->execute([$cid]);
    $seen = (int) $st->fetchColumn();
    if ($seen >= 3) {
        award_badge($cid, 'curieux', 'Débloqué · ' . date('j') . ' ' . fr_month((int) date('n')));
    }
    return ['ok' => true, 'seen' => $seen, 'videos' => videos_display(videos($cid))];
}

function award_badge(int $cid, string $code, string $label): void
{
    $st = db()->prepare('SELECT id FROM crm_cd_badges WHERE code = ?');
    $st->execute([$code]);
    $bid = $st->fetchColumn();
    if (!$bid) {
        return;
    }
    db()->prepare(
        'INSERT INTO crm_cd_candidate_badges (candidate_id, badge_id, earned_label)
         VALUES (?,?,?)
         ON DUPLICATE KEY UPDATE earned_label = VALUES(earned_label)'
    )->execute([$cid, $bid, $label]);
}

function book_appointment(int $cid, array $b): array
{
    $slotId = (int) ($b['slot_id'] ?? 0);
    if ($slotId <= 0) {
        json_out(['error' => 'missing_slot'], 422);
    }
    // Transaction + verrou : deux candidats qui cliquent le même créneau à la
    // même seconde ne peuvent pas le réserver tous les deux — le second reçoit
    // un 409 clair. « Changer de créneau » REMPLACE le rendez-vous précédent et
    // libère l'ancien créneau (avant : les rendez-vous s'empilaient et chaque
    // créneau touché restait bloqué pour toujours).
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM crm_cd_agenda_slots WHERE id = ? FOR UPDATE');
        $st->execute([$slotId]);
        $slot = $st->fetch();
        if (!$slot) {
            $pdo->rollBack();
            json_out(['error' => 'slot_not_found'], 404);
        }
        $own = $pdo->prepare('SELECT slot_id FROM crm_cd_appointments WHERE candidate_id = ?');
        $own->execute([$cid]);
        $ownSlots = array_map('intval', $own->fetchAll(PDO::FETCH_COLUMN));
        if ((int) $slot['is_booked'] === 1 && !in_array($slotId, $ownSlots, true)) {
            $pdo->rollBack();
            json_out(['error' => 'slot_taken'], 409);
        }
        foreach ($ownSlots as $s) {
            if ($s !== $slotId) $pdo->prepare('UPDATE crm_cd_agenda_slots SET is_booked = 0 WHERE id = ?')->execute([$s]);
        }
        $pdo->prepare('DELETE FROM crm_cd_appointments WHERE candidate_id = ?')->execute([$cid]);
        $pdo->prepare('INSERT INTO crm_cd_appointments (candidate_id, slot_id) VALUES (?,?)')->execute([$cid, $slotId]);
        $pdo->prepare('UPDATE crm_cd_agenda_slots SET is_booked = 1 WHERE id = ?')->execute([$slotId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return [
        'ok'     => true,
        'booked' => $slot['day_label'] . ' · ' . $slot['time_label'],
    ];
}

function register_interest(int $cid, array $b): array
{
    // Lightweight lead capture — in this demo we simply acknowledge.
    return ['ok' => true, 'kind' => $b['kind'] ?? null, 'ref' => $b['ref'] ?? null];
}


/* ------------------------------------------------------------- utils --- */
function fr_month(int $m): string
{
    $names = [1 => 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin',
        'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    return $names[$m] ?? '';
}
