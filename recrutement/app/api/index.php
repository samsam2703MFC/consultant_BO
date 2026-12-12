<?php
/**
 * L'Atelier By — questionnaire public des candidats (page #q=).
 *
 * L'espace candidat n'existe plus (oct. 2026, audit du 7 nov. 2026 lot 2) : cette
 * API ne sert que le questionnaire nominatif envoyé par le CRM.
 *   GET  /public/form?t=<jeton>[&lang=]   questions, créneaux, prénom (lien ouvert noté)
 *   POST /public/form {t, answers, slot}   réponses, rendez-vous, prévenir l'équipe
 * Toute autre adresse répond 410.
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
$config = require __DIR__ . '/config.php';
$GLOBALS['app_config'] = $config;


/** Réglage du CRM (table crm_settings, même base) — null si absent. */
function setting(string $key): ?string
{
    static $cache = [];
    if (array_key_exists($key, $cache)) return $cache[$key];
    if (cles_est($key) && ($c = cles_lire(db(), $key)) !== null) return $cache[$key] = $c;   // erp_cles d’abord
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
    foreach (['SELECT lang FROM crm_candidates WHERE email = ? ORDER BY id DESC LIMIT 1',
              'SELECT lang FROM crm_cd_candidates WHERE email = ? LIMIT 1',
              // Un candidat commercial (Recrutement → Commerciaux) n'a pas de fiche franchise.
              'SELECT lang FROM crm_rc_candidats WHERE email = ? ORDER BY id DESC LIMIT 1'] as $sql) {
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
        $st = db()->prepare('UPDATE crm_candidates SET lang = ? WHERE email = ?');
        $st->execute([$lang, $email]);
        $changed = $st->rowCount();
    } catch (Throwable $e) { error_log('lang crm: ' . $e->getMessage()); }
    try { db()->prepare('UPDATE crm_cd_candidates SET lang = ? WHERE email = ?')->execute([$lang, $email]); }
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
            $q = $pdo->prepare('SELECT id FROM crm_cd_candidates WHERE email = ? LIMIT 1');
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
    // La table appartient au CRM (titre obligatoire, fin calculée) : l'ancienne
    // insertion visait des colonnes qu'elle n'a pas (duration_min) et oubliait le
    // titre — aucun rendez-vous pris par questionnaire n'arrivait dans l'agenda.
    try {
        $qui = mb_substr($name !== '' ? $name : $email, 0, 160);
        $ends = date('Y-m-d H:i:s', strtotime($starts) + $dur * 60);
        db()->prepare('INSERT INTO crm_appointments (prospect, title, starts_at, ends_at, location, status, created_by) VALUES (?,?,?,?,?,\'prevu\',?)')
            ->execute([$qui, mb_substr('Rendez-vous — ' . $qui, 0, 200), $starts, $ends, mb_substr((string) $slot['location'], 0, 200), 'Questionnaire']);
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

/**
 * Un questionnaire « commercial » (Recrutement → Commerciaux, client 19 nov. 2026) : le questionnaire de départ
 * (réglage rc_questionnaire_id) ou celui d'un poste (crm_rc_postes.form_id), et la candidature de cette adresse.
 * Null sinon — c'est alors un questionnaire de la franchise.
 */
function rc_quest_candidature(int $fid, string $email): ?array
{
    try {
        $commercial = $fid === (int) (setting('rc_questionnaire_id') ?? 0);
        if (!$commercial) {
            $st = db()->prepare('SELECT COUNT(*) FROM crm_rc_postes WHERE form_id = ?');
            $st->execute([$fid]);
            $commercial = (int) $st->fetchColumn() > 0;
        }
        if (!$commercial) return null;
        $st = db()->prepare("SELECT c.id, c.nom, c.etape, p.titre FROM crm_rc_candidats c LEFT JOIN crm_rc_postes p ON p.id = c.poste_id
                              WHERE c.email = ? ORDER BY c.etape = 'ecarte', c.id DESC LIMIT 1");
        $st->execute([$email]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) { return null; }
}

/**
 * Questionnaire commercial rempli : une ligne au fil de la candidature et un e-mail à l'équipe (« Prévenir à chaque
 * nouveau lead ») avec ses réponses et le lien vers la candidature dans le CRM. Rien sur les fiches de la franchise.
 */
function rc_quest_rempli(array $cand, array $def, array $values, bool $first): void
{
    try {
        $id = (int) $cand['id'];
        $nom = trim((string) $cand['nom']);
        $poste = trim((string) ($cand['titre'] ?? ''));
        db()->prepare('INSERT INTO crm_rc_fil (cand_id, type, texte, par) VALUES (?, ?, ?, ?)')
            ->execute([$id, 'quest', '📝 Questionnaire « ' . $def['name'] . ' » ' . ($first ? 'rempli.' : 'mis à jour.'), 'Questionnaire']);
        db()->prepare('UPDATE crm_rc_candidats SET maj_le = NOW() WHERE id = ?')->execute([$id]);
        $lignes = []; $joignable = '';
        foreach (($def['fields'] ?? []) as $f) {
            $v = trim((string) ($values[(int) $f['id']] ?? ''));
            if ($v === '' || form_est_section($f)) continue;
            if (($f['ftype'] ?? '') === 'dispo') $joignable = $v;
            $age = form_est_naissance($f) ? form_age($v) : null;
            if (($f['ftype'] ?? '') === 'date' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $d)) $v = "$d[3]/$d[2]/$d[1]";
            if ($age !== null) $v .= " ($age ans)";
            $lib = trim((string) ($f['label'] ?? ''));
            $lignes[] = '• ' . $lib . (preg_match('/[?:]$/u', $lib) ? ' ' : ' : ') . str_replace("\n", ' / ', mb_substr($v, 0, 600));
        }
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $lien = $host !== '' ? 'https://' . $host . '/crm/#/commerciaux/' . $id : '';
        $sujet = '[CRM] 📝 Questionnaire commercial — ' . ($nom !== '' ? $nom : 'candidature') . ($poste !== '' ? " ($poste)" : '') . ($first ? '' : ' (mis à jour)');
        $corps = ($nom !== '' ? $nom : 'Un candidat') . ' a ' . ($first ? 'rempli' : 'mis à jour') . ' le questionnaire « ' . $def['name'] . ' »'
            . ($poste !== '' ? " pour le poste « $poste »" : '') . '.'
            . ($joignable !== '' ? "\n\n📞 Joignable : " . str_replace("\n", ' / ', $joignable) : '')
            . ($lignes ? "\n\nSes réponses :\n" . implode("\n", $lignes) : '')
            . ($lien !== '' ? "\n\n👉 Ouvrir la candidature : " . $lien : '');
        $to = setting('lead_mail_to') ?: (setting('recruiter_email') ?: '');
        if ($to !== '' && smtp_configured()) { $err = null; smtp_send_equipe($to, $sujet, $corps, $err); }
    } catch (Throwable $e) { error_log('rc_quest_rempli: ' . $e->getMessage()); }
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

/* ------------------------------------------------------------ routing --- */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// Strip an optional /api prefix and the script directory so the router works
// whether the API is mounted at /api or served directly.
$path = preg_replace('#^.*/api#', '', $path);
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* --- Questionnaire public (#q=) : la seule route qui reste ---------------
 * L'espace candidat n'existe plus (oct. 2026) : son application ne sert que la
 * page du questionnaire nominatif. Le reste répond 410.
 */
try {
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
        if ($rc = rc_quest_candidature($fid, $email)) {
            // Questionnaire d'un candidat commercial : sa candidature et l'équipe, jamais une fiche de la franchise.
            rc_quest_rempli($rc, $def, $values, $tok['used_at'] === null);
        } else {
            // Le score reste calculé par le CRM, qui seul détient les seuils, les
            // relances et le calendrier : on lui signale simplement le dépôt.
            form_score_enqueue($fid, $email, 'Questionnaire public');
            // Le consultant est prévenu — le chemin public ne le faisait pas, alors
            // que c'est par lui que passent désormais la plupart des réponses.
            form_notify($candName, crm_zone_for($email), $def, $email, $tok['used_at'] === null, $values);
        }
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

json_out(['error' => 'gone', 'message' => "L'espace candidat n'existe plus."], 410);
