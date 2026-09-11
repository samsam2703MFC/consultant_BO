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
 */

declare(strict_types=1);

// Production : jamais d'erreur PHP dans la réponse JSON (fuite de chemins /
// corruption du corps) — tout va dans le log serveur.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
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
    try {
        $st = db()->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $cache[$key] = ($v === false ? null : (string) $v);
    } catch (Throwable $e) {
        return $cache[$key] = null;
    }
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
        json_out(['error' => 'journey_closed',
                  'message' => 'Votre parcours a été clôturé. Contactez votre interlocuteur.'], 403);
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
function rdv_free_slots(): array
{
    try {
        $rows = db()->query(
            "SELECT id, day_label, time_label, starts_at, duration_min, location
               FROM cd_agenda_slots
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
        $st = $pdo->prepare('SELECT * FROM cd_agenda_slots WHERE id = ? FOR UPDATE');
        $st->execute([$slotId]);
        $slot = $st->fetch();
        if (!$slot) { $pdo->rollBack(); json_out(['error' => 'slot_not_found', 'message' => "Ce créneau n'existe plus."], 404); }
        if ((int) $slot['is_booked'] === 1) {
            $pdo->rollBack();
            json_out(['error' => 'slot_taken', 'message' => "Ce créneau vient d'être pris. Choisissez-en un autre."], 409);
        }
        $pdo->prepare('UPDATE cd_agenda_slots SET is_booked = 1, booked_by = ? WHERE id = ?')
            ->execute([mb_substr($name !== '' ? $name : $email, 0, 190), $slotId]);
        // Rattachement à l'espace candidat quand il en a un : son agenda doit
        // montrer le même rendez-vous que la fiche du consultant.
        try {
            $q = $pdo->prepare('SELECT id FROM cd_candidates WHERE LOWER(TRIM(email)) = ? LIMIT 1');
            $q->execute([$email]);
            $cid = (int) ($q->fetchColumn() ?: 0);
            if ($cid > 0) {
                $pdo->prepare('DELETE FROM cd_appointments WHERE candidate_id = ?')->execute([$cid]);
                $pdo->prepare('INSERT INTO cd_appointments (candidate_id, slot_id) VALUES (?,?)')->execute([$cid, $slotId]);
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
 * `cd_candidates` (l'espace candidat) n'en porte pas : sans cette lecture, le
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

/** Le rendez-vous en pièce jointe : un clic et il est dans son agenda. */
function rdv_ics(array $slot, string $name): string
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
        'SUMMARY:' . $esc("Rendez-vous L'Atelier By"),
        'LOCATION:' . $esc((string) $slot['location']),
        'DESCRIPTION:' . $esc('Rendez-vous avec ' . ($name ?: 'vous') . "."),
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
    $when = rdv_when($slot);
    $first = trim(explode(' ', trim($name))[0] ?? '');
    $vars = ['{prenom}' => $first ?: 'bonjour', '{nom}' => $name, '{date}' => $when, '{lieu}' => (string) $slot['location']];
    $fill = fn (string $tpl) => strtr($tpl, $vars);

    if (setting('rdv_confirm_email') !== '0' && $email !== '' && smtp_configured()) {
        $subject = $fill(setting('rdv_confirm_subject') ?: "Votre rendez-vous L'Atelier By — {date}");
        $body = $fill(setting('rdv_confirm_body') ?: "Bonjour {prenom},\n\nVotre rendez-vous est confirmé : {date}.\n{lieu}\n\nÀ très bientôt,\nL'équipe L'Atelier By");
        $err = null;
        try {
            smtp_send($email, $subject, $body, $err, [
                ['filename' => 'rendez-vous.ics', 'data' => rdv_ics($slot, $name), 'mime' => 'text/calendar; charset=utf-8'],
            ], mail_html_for($body));
        } catch (Throwable $e) { error_log('rdv mail: ' . $e->getMessage()); }
    }

    $text = $fill(setting('rdv_confirm_sms_body') ?: "Bonjour {prenom}, votre rendez-vous L'Atelier By est confirmé : {date}. À bientôt !");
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
        $raw = $in[(string) $f['id']] ?? ($in[$f['id']] ?? null);
        $v = is_array($raw) ? implode(' · ', array_map(fn ($x) => trim((string) $x), $raw)) : trim((string) ($raw ?? ''));
        // Parcours professionnel : 3 expériences au maximum (une par ligne),
        // même si le navigateur en envoie davantage.
        if (($f['ftype'] ?? '') === 'experience' && $v !== '') {
            $v = implode("\n", array_slice(preg_split('/\r?\n/', $v) ?: [], 0, 3));
        }
        // Le rendez-vous voyage à part (« slot »), sa présence se vérifie plus bas.
        if ($f['required'] && $v === '' && ($f['ftype'] ?? '') !== 'rendezvous') {
            json_out(['error' => 'incomplete', 'field' => $f['id'], 'label' => $f['label']], 422);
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
                json_out(['error' => 'incomplete', 'field' => $rdvField, 'label' => $f['label']], 422);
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
    return ['ok' => true, 'submittedAt' => form_submitted_at($formId, $email), 'rendezvous' => $slot ? rdv_when($slot) : null];
}

/**
 * Prévient le consultant qu'un candidat vient de valider un micro-module
 * (questionnaire rempli). E-mail interne uniquement — jamais au candidat.
 * Best-effort : un échec d'envoi ne doit pas faire échouer l'enregistrement,
 * la copie tracée dans la Messagerie du CRM garde de toute façon la trace.
 */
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
        if (smtp_configured()) $sent = smtp_send($to, $subject, $body, $err, [], mail_html_for($body));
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
    json_out(['error' => 'incomplete', 'message' => 'Répondez au moins à une question avant de valider.'], 422);
}

function rdv_exiger(int $rdvField, int $wanted, ?array $slot, array $def): void
{
    if ($rdvField <= 0) return;
    $label = 'Rendez-vous';
    foreach (($def['fields'] ?? []) as $f) if ((int) $f['id'] === $rdvField) $label = (string) $f['label'];
    if ($wanted <= 0) {
        json_out(['error' => 'incomplete', 'field' => $rdvField, 'label' => $label,
                  'message' => 'Choisissez un créneau avant de valider.'], 422);
    }
    if (!$slot) {
        json_out(['error' => 'slot_taken', 'field' => $rdvField, 'label' => $label,
                  'message' => "Ce créneau vient d'être pris. Choisissez-en un autre."], 409);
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
        foreach (($def['fields'] ?? []) as $f) {
            $v = trim((string) ($values[(int) $f['id']] ?? ''));
            if ($v === '') continue;
            $lib = trim((string) ($f['label'] ?? ''));
            // Une date ou un créneau proposé : on le remonte en tête, c'est
            // sur lui que porte l'action (poser le rendez-vous).
            if (in_array((string) ($f['ftype'] ?? ''), ['rendezvous', 'datetime', 'date'], true) && $creneau === '') $creneau = $v;
            // « Quand êtes-vous disponible ? : 19h » se lit mal : une étiquette
            // qui pose déjà une question n'a pas besoin des deux-points.
            $sep = $lib === '' ? '' : (preg_match('/[?:]$/u', $lib) ? ' ' : ' : ');
            $lignes[] = '• ' . $lib . $sep . str_replace("\n", ' / ', mb_substr($v, 0, 400));
        }
        if ($lignes) {
            $body .= "\n\nSes réponses :\n" . implode("\n", $lignes);
        }
        if ($creneau !== '') {
            $body .= "\n\n📅 Il propose : " . $creneau
                . "\nLe lien ci-dessous ouvre ses réponses ; le bouton « Mettre à l'agenda » y crée le rendez-vous.";
        }
        // Modèle sans {lien} : le bouton d'accès direct est ajouté en pied d'e-mail.
        if ($link !== '' && strpos($bodyTpl, '{lien}') === false) {
            $body .= "\n\n👉 Ouvrir la fiche & voir les réponses : " . $link;
        }
        $to = setting('lead_mail_to') ?: (setting('recruiter_email') ?: 'franchise@atelierby.be');
        $sent = false; $err = null;
        if (smtp_configured()) $sent = smtp_send($to, $subject, $body, $err, [], mail_html_for($body));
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
        $done = ['ok' => true, 'message' => 'Si un compte existe pour cette adresse, un code vient de lui être envoyé.'];
        usleep(300000);                                   // même temps de réponse dans tous les cas
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) json_out($done);
        $st = db()->prepare('SELECT id, first_name FROM cd_candidates WHERE LOWER(TRIM(email)) = ? LIMIT 1');
        $st->execute([$email]);
        $c = $st->fetch();
        if (!$c) json_out($done);
        $cid2 = (int) $c['id'];
        try {
            $st = db()->prepare('SELECT COUNT(*) FROM cd_password_resets WHERE candidate_id = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
            $st->execute([$cid2]);
            if ((int) $st->fetchColumn() >= 3) json_out($done);
            db()->prepare('UPDATE cd_password_resets SET used_at = NOW() WHERE candidate_id = ? AND used_at IS NULL')->execute([$cid2]);
            $code = cd_reset_code();
            db()->prepare('INSERT INTO cd_password_resets (candidate_id, code_hash, expires_at, request_ip) VALUES (?,?,(NOW() + INTERVAL 30 MINUTE),?)')
                ->execute([$cid2, cd_reset_hash($code), $_SERVER['REMOTE_ADDR'] ?? null]);
        } catch (Throwable $e) { json_out($done); }
        if (smtp_configured()) {
            // Le lien passe devant le code : un clic suffit, et le mot de passe
            // se choisit une fois à l'intérieur. Le code reste en second recours
            // pour les messageries qui neutralisent les liens.
            $link = cd_make_login_link($cid2, 1);
            $subject = "Votre accès — Espace candidat L'Atelier By";
            $mail = 'Bonjour ' . ((string) $c['first_name'] ?: '') . ",\n\n"
                . "Voici votre accès à votre espace candidat L'Atelier By.\n\n"
                . ($link !== '' ? "👉 Ouvrir mon espace : " . $link . "\n\n"
                    . "Ce lien vous connecte directement. À l'arrivée, vous pourrez choisir votre mot de passe pour vos prochaines visites.\n"
                    . "Il est valable 24 heures.\n\n"
                    . "Le lien ne fonctionne pas ? Utilisez ce code sur l'écran de connexion : " . $code . " (valable 30 minutes, une seule fois).\n\n"
                    : 'Votre code : ' . $code . "\n\n"
                    . "Saisissez-le sur l'écran de connexion avec le mot de passe de votre choix.\n"
                    . "Ce code est valable 30 minutes et ne fonctionne qu'une fois.\n\n")
                . "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message : rien ne change pour votre compte.";
            $err = null;
            smtp_send($email, $subject, $mail, $err, [], mail_html_for($mail));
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
        $bad = ['error' => 'bad_link', 'message' => "Ce lien n'est plus valable. Demandez-en un nouveau depuis l'écran de connexion."];
        if ($tok === '') json_out($bad, 400);
        try {
            $st = db()->prepare("SELECT r.id, r.candidate_id FROM cd_password_resets r
                                  WHERE r.code_hash = ? AND r.kind = 'link' AND r.expires_at > NOW()
                                  ORDER BY r.id DESC LIMIT 1");
            $st->execute([cd_link_hash($tok)]);
            $row = $st->fetch();
        } catch (Throwable $e) { json_out($bad, 400); }
        if (!$row) json_out($bad, 400);
        $cid2 = (int) $row['candidate_id'];
        // Le candidat existe-t-il encore, et a-t-il déjà un mot de passe ?
        $st = db()->prepare('SELECT password_hash FROM cd_candidates WHERE id = ? LIMIT 1');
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
        if (strlen($pw) < 8) json_out(['error' => 'weak_password', 'message' => "Choisissez un mot de passe d'au moins 8 caractères."], 422);
        $st = db()->prepare('SELECT password_hash FROM cd_candidates WHERE id = ? LIMIT 1');
        $st->execute([$cidNow]);
        $cur = (string) ($st->fetchColumn() ?: '');
        if (trim($cur) !== '') json_out(['error' => 'already_set', 'message' => 'Un mot de passe existe déjà. Utilisez « mot de passe oublié » pour le changer.'], 409);
        db()->prepare('UPDATE cd_candidates SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($pw, PASSWORD_BCRYPT), $cidNow]);
        json_out(['ok' => true]);
    }

    if ($method === 'POST' && $path === '/password/reset') {
        cd_ensure_password_resets();
        $b = body();
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($b['code'] ?? '')));
        $pw = (string) ($b['password'] ?? '');
        if (strlen($pw) < 8) json_out(['error' => 'weak_password', 'message' => 'Choisissez un mot de passe d\'au moins 8 caractères.'], 422);
        usleep(300000);
        $st = db()->prepare('SELECT id FROM cd_candidates WHERE LOWER(TRIM(email)) = ? LIMIT 1');
        $st->execute([$email]);
        $c = $st->fetch();
        $reject = function () { json_out(['error' => 'bad_code'], 400); };
        if (!$c || $code === '') $reject();
        $cid2 = (int) $c['id'];
        $st = db()->prepare('SELECT id, attempts, code_hash FROM cd_password_resets WHERE candidate_id = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1');
        $st->execute([$cid2]);
        $row = $st->fetch();
        if (!$row) $reject();
        if ((int) $row['attempts'] >= 5) {
            db()->prepare('UPDATE cd_password_resets SET used_at = NOW() WHERE id = ?')->execute([(int) $row['id']]);
            $reject();
        }
        if (!hash_equals((string) $row['code_hash'], cd_reset_hash($code))) {
            db()->prepare('UPDATE cd_password_resets SET attempts = attempts + 1 WHERE id = ?')->execute([(int) $row['id']]);
            $reject();
        }
        db()->prepare('UPDATE cd_candidates SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($pw, PASSWORD_BCRYPT), $cid2]);
        db()->prepare('UPDATE cd_password_resets SET used_at = NOW() WHERE candidate_id = ? AND used_at IS NULL')->execute([$cid2]);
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
        $bad = ['error' => 'bad_token', 'message' => "Ce lien n'est plus valable."];
        $tok = null;
        $t = trim((string) ($method === 'GET' ? ($_GET['t'] ?? '') : (body()['t'] ?? '')));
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

        if ($method === 'GET') {
            // `form_definition` ne renvoie jamais les pondérations : le candidat
            // n'a pas à savoir quelle réponse « rapporte » le plus.
            $first = trim((string) $tok['candidate']);
            $first = $first !== '' ? (preg_split('/\s+/', $first)[0] ?? '') : '';
            json_out([
                'ok' => true, 'name' => $def['name'], 'intro' => $def['intro'], 'fields' => $def['fields'],
                'firstName' => $first, 'done' => $tok['used_at'] !== null,
                // Créneaux à proposer : seulement si une question en demande un.
                'slots' => rdv_field_id($def) ? rdv_free_slots() : [],
            ]);
        }

        $b = body();
        $in = (isset($b['answers']) && is_array($b['answers'])) ? $b['answers'] : [];
        $values = [];
        foreach ($def['fields'] as $f) {
            $raw = $in[(string) $f['id']] ?? ($in[$f['id']] ?? null);
            $list = is_array($raw) ? array_map(fn ($x) => trim((string) $x), $raw) : [trim((string) ($raw ?? ''))];
            $list = array_values(array_filter($list, fn ($x) => $x !== ''));
            $v = implode(' · ', $list);
            // Champs obligatoires : imposés ici aussi, pas seulement à l'écran —
            // un formulaire se contourne toujours depuis un navigateur.
            // Le rendez-vous n'arrive pas dans « answers » mais dans « slot » :
            // sa présence se vérifie plus bas, à la réservation.
            if (!empty($f['required']) && $v === '' && ($f['ftype'] ?? '') !== 'rendezvous') {
                json_out(['error' => 'incomplete', 'field' => (int) $f['id'],
                          'message' => 'La question « ' . $f['label'] . ' » est obligatoire.'], 422);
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
                              'message' => 'Choisissez un créneau pour « ' . $f['label'] . ' ».'], 422);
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
        json_out(['ok' => true, 'rendezvous' => $slot ? rdv_when($slot) : null]);
    }
} catch (Throwable $e) {
    error_log('portal api: ' . $e->getMessage());
    json_out(['error' => 'server_error'], 500);
}

$cid = current_candidate_id($config);

try {
    // Formulaires d'étape — chemin porteur d'un identifiant, donc hors du switch.
    if (preg_match('#^/forms/(\d+)$#', $path, $fm)) {
        $fid = (int) $fm[1];
        if ($method === 'GET') {
            $def = form_definition($fid);
            if (!$def) json_out(['error' => 'form_not_found'], 404);
            if (!form_is_open_for($cid, $fid)) json_out(['error' => 'form_locked'], 403);
            $mail = strtolower(trim((string) (candidate_row($cid)['email'] ?? '')));
            json_out($def + [
                'answers' => form_answers($fid, $mail), 'submittedAt' => form_submitted_at($fid, $mail),
                'slots' => rdv_field_id($def) ? rdv_free_slots() : [],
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
            $qui = trim((string) ($c['interlocutor'] ?? '')) ?: 'votre consultant';
            if ($kind === 'dispo_reply') {
                // Les disponibilités données via les chips : l'agent confirme, et le
                // bandeau « À joindre » de la fiche CRM se met à jour tout seul.
                db()->prepare("INSERT INTO crm_chat_messages (chat_email, sender, sender_name, body, kind, read_by_crm, read_by_candidat) VALUES (?, 'consultant', 'Mr Pierre', ?, 'text', 1, 1)")
                    ->execute([$email, "C'est noté ✅ $qui voit vos disponibilités dans votre dossier et vous joindra sur ces créneaux."]);
            } else {
                // Accusé automatique (demande client) : ce n'est PAS un chatbot —
                // on le dit au candidat et on l'invite à tout poser. Un seul
                // accusé par échange, et jamais au milieu d'un flux de l'agent
                // (questions de l'agent, confirmation de disponibilités).
                $st = db()->prepare("SELECT sender_name FROM crm_chat_messages WHERE chat_email = ? AND sender = 'consultant' ORDER BY id DESC LIMIT 1");
                $st->execute([$email]);
                $lastCons = $st->fetchColumn();
                if ($lastCons === false || !in_array($lastCons, ['Réponse automatique', 'Mr Pierre'], true)) {
                    db()->prepare("INSERT INTO crm_chat_messages (chat_email, sender, sender_name, body, read_by_crm, read_by_candidat) VALUES (?, 'consultant', 'Réponse automatique', ?, 1, 1)")
                        ->execute([$email, "Merci pour votre message ! Ceci n'est pas un robot : posez toutes vos questions, $qui vous lit et vous répond dès que possible."]);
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
            json_out(parcours($cid));

        // Chaque section vérifie côté serveur qu'elle est bien activée : couper
        // une section dans le CRM doit en fermer l'accès, pas seulement la cacher.
        case 'GET /badges':
            require_section('badges');
            json_out(['badges' => badges($cid)]);

        case 'GET /videos':
            require_section('videos');
            json_out(['videos' => videos($cid)]);

        case 'GET /documents':
            require_section('documents');
            json_out(['documents' => documents($cid)]);

        case 'GET /locations':
            require_section('map');
            json_out(['locations' => locations()]);

        case 'GET /opportunities':
            require_section('map');
            json_out(['opportunities' => opportunities()]);

        case 'GET /investors':
            require_section('investors');
            require_level_2($cid);
            json_out(['investors' => investors()]);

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
    $st = db()->prepare('SELECT * FROM cd_candidates WHERE id = ?');
    $st->execute([$cid]);
    $c = $st->fetch();
    if (!$c) {
        json_out(['error' => 'candidate_not_found'], 404);
    }
    return $c;
}

/** Authenticate a candidate by e-mail + password → set the session. */
/** Codes « mot de passe oublié » du portail (cd_password_resets). */
function cd_ensure_password_resets(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec(
            'CREATE TABLE IF NOT EXISTS cd_password_resets (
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
        $has = db()->query("SHOW COLUMNS FROM cd_password_resets LIKE 'kind'")->fetch();
        if (!$has) db()->exec("ALTER TABLE cd_password_resets ADD COLUMN kind VARCHAR(8) NOT NULL DEFAULT 'code'");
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
        db()->prepare('INSERT INTO cd_password_resets (candidate_id, code_hash, expires_at, request_ip, kind)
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
    $st = db()->prepare('SELECT id, password_hash FROM cd_candidates WHERE email = ?');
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
 * cd_candidates values (and never downgrades a form-validated level 2).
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
            // completion de cd_candidates est une valeur d'amorçage jamais mise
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
        'statusLabel'  => $d['stopped'] ? 'Parcours clôturé'
            : ($d['closed'] ? 'Parcours abouti' : ($n2 ? 'Candidat validé' : "Dossier en cours d'analyse")),
        'agendaMeta'   => $d['stopped'] ? 'Parcours clôturé'
            : (($appt = next_appointment_label($cid)) !== null
                ? 'Entretien réservé · ' . $appt : 'Entretien à planifier'),
        // « Profil complété » = le formulaire a été rendu. Il ne dépend plus du
        // Niveau 2, que seul l'avancement du parcours dans le CRM accorde.
        'profilDone'   => application_exists($cid),
    ];
}

function application_exists(int $cid): bool
{
    $st = db()->prepare('SELECT 1 FROM cd_applications WHERE candidate_id = ? LIMIT 1');
    $st->execute([$cid]);
    return (bool) $st->fetchColumn();
}

/** Prochain rendez-vous réservé par ce candidat (« Mardi 8 juillet · 10h00 »). */
function next_appointment_label(int $cid): ?string
{
    $st = db()->prepare(
        'SELECT s.day_label, s.time_label
           FROM cd_appointments a JOIN cd_agenda_slots s ON s.id = a.slot_id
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
              FROM cd_journey_steps s
              LEFT JOIN cd_candidate_steps cs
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

    // Annexes téléversées par étape (documents mis à disposition du candidat).
    $filesByStage = [];
    try {
        foreach (db()->query('SELECT id, stage_idx, name FROM crm_stage_files ORDER BY stage_idx, id')->fetchAll() as $r) {
            $filesByStage[(int) $r['stage_idx']][] = ['id' => (int) $r['id'], 'name' => (string) $r['name']];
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
           FROM cd_badges b
           LEFT JOIN cd_candidate_badges cb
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
           FROM cd_videos v
           LEFT JOIN cd_video_progress vp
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
            'status'   => $locked ? 'Niveau 2' : ($prog >= 100 ? 'Vu' : ($prog > 0 ? $prog . ' %' : $r['duration'])),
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
        // « mardi 12 août · 10h00 » — en français, heure belge.
        $when = (string) $r['starts_at'];
        try {
            $d = new DateTime($when, new DateTimeZone('Europe/Brussels'));
            $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
            $when = $jours[(int) $d->format('w')] . ' ' . (int) $d->format('j') . ' ' . fr_month((int) $d->format('n'))
                  . ' · ' . $d->format('H\hi');
        } catch (Throwable $e) { /* libellé brut à défaut */ }
        $types = ['telephone' => 'Téléphone', 'visio' => 'Visioconférence', 'physique' => 'Sur place'];
        return [
            'title'    => (string) $r['title'],
            'when'     => $when,
            'type'     => $types[(string) ($r['appt_type'] ?? '')] ?? 'Rendez-vous',
            'location' => (string) ($r['location'] ?? ''),
            'host'     => (string) ($r['host_name'] ?? ''),
            'meetUrl'  => (string) ($r['meet_url'] ?? ''),
        ];
    } catch (Throwable $e) {
        return null;                       // tables CRM absentes : pas de rendez-vous
    }
}

function documents(int $cid): array
{
    $level = candidate_level($cid); // niveau effectif (parcours CRM + clôture)
    $rows = db()->query('SELECT * FROM cd_documents ORDER BY position')->fetchAll();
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
    $rows = db()->query('SELECT * FROM cd_locations ORDER BY id')->fetchAll();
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
    try { $assignedCol = (bool) db()->query("SHOW COLUMNS FROM cd_opportunities LIKE 'assigned_candidate_id'")->fetch(); } catch (Throwable $e) {}
    if ($assignedCol && $cid > 0) {
        $st = db()->prepare('SELECT * FROM cd_opportunities WHERE archived = 0 OR assigned_candidate_id = ? ORDER BY position');
        $st->execute([$cid]); $rows = $st->fetchAll();
    } else {
        $rows = db()->query('SELECT * FROM cd_opportunities WHERE archived = 0 ORDER BY position')->fetchAll();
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
    $rows = db()->query('SELECT * FROM cd_investors ORDER BY position')->fetchAll();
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
           FROM cd_appointments a JOIN cd_agenda_slots s ON s.id = a.slot_id
          WHERE a.candidate_id = ? ORDER BY a.id DESC LIMIT 1'
    );
    $st->execute([$cid]);
    $booking = $st->fetch();
    $ownSlot = $booking ? (int) $booking['slot_id'] : 0;

    // Un créneau réservé par quelqu'un d'autre n'est plus proposé : sans ce
    // filtre, deux candidats pouvaient « réserver » la même plage.
    $rs = db()->prepare('SELECT * FROM cd_agenda_slots WHERE is_booked = 0 OR id = ? ORDER BY day_order, time_label');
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
        'videos'        => section_on('videos') ? videos($cid) : [],
        'documents'     => section_on('documents') ? documents($cid) : [],
        'locations'     => section_on('map') ? locations() : [],
        // Emplacements : même source que l'onglet Localisation du CRM
        // (cd_opportunities) et que la page franchise publique — pas de
        // niveau requis, le candidat y choisit son emplacement dès le début.
        'opportunities' => section_on('map') ? opportunities($cid) : [],
        'investors'     => (section_on('investors') && $n2) ? investors() : [],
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
            'INSERT INTO cd_applications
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
        $pdo->prepare('UPDATE cd_candidates SET current_step = 3, completion = 90 WHERE id = ?')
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
        foreach (db()->query("SELECT city, spot FROM cd_opportunities WHERE archived = 0")->fetchAll() as $o) {
            $label = trim((string) $o['city'] . ((string) $o['spot'] !== '' ? ' — ' . (string) $o['spot'] : ''));
            if ($label === $zone || (string) $o['city'] === $zone) { $known = true; $zone = $label; break; }
        }
    } catch (Throwable $e) { /* table absente : on refuse plutôt que d'accepter n'importe quoi */ }
    if (!$known) json_out(['error' => 'zone_unknown'], 422);

    $c = candidate_row($cid);
    db()->prepare('UPDATE cd_candidates SET zone = ? WHERE id = ?')->execute([$zone, $cid]);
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
    $st = db()->prepare('SELECT requires_n2 FROM cd_videos WHERE id = ?');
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
        'INSERT INTO cd_video_progress (candidate_id, video_id, progress)
         VALUES (?,?,?)
         ON DUPLICATE KEY UPDATE progress = GREATEST(progress, VALUES(progress))'
    )->execute([$cid, $vid, $prog]);

    $st = db()->prepare('SELECT COUNT(*) FROM cd_video_progress WHERE candidate_id = ? AND progress >= 100');
    $st->execute([$cid]);
    $seen = (int) $st->fetchColumn();
    if ($seen >= 3) {
        award_badge($cid, 'curieux', 'Débloqué · ' . date('j') . ' ' . fr_month((int) date('n')));
    }
    return ['ok' => true, 'seen' => $seen, 'videos' => videos($cid)];
}

function award_badge(int $cid, string $code, string $label): void
{
    $st = db()->prepare('SELECT id FROM cd_badges WHERE code = ?');
    $st->execute([$code]);
    $bid = $st->fetchColumn();
    if (!$bid) {
        return;
    }
    db()->prepare(
        'INSERT INTO cd_candidate_badges (candidate_id, badge_id, earned_label)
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
        $st = $pdo->prepare('SELECT * FROM cd_agenda_slots WHERE id = ? FOR UPDATE');
        $st->execute([$slotId]);
        $slot = $st->fetch();
        if (!$slot) {
            $pdo->rollBack();
            json_out(['error' => 'slot_not_found'], 404);
        }
        $own = $pdo->prepare('SELECT slot_id FROM cd_appointments WHERE candidate_id = ?');
        $own->execute([$cid]);
        $ownSlots = array_map('intval', $own->fetchAll(PDO::FETCH_COLUMN));
        if ((int) $slot['is_booked'] === 1 && !in_array($slotId, $ownSlots, true)) {
            $pdo->rollBack();
            json_out(['error' => 'slot_taken'], 409);
        }
        foreach ($ownSlots as $s) {
            if ($s !== $slotId) $pdo->prepare('UPDATE cd_agenda_slots SET is_booked = 0 WHERE id = ?')->execute([$s]);
        }
        $pdo->prepare('DELETE FROM cd_appointments WHERE candidate_id = ?')->execute([$cid]);
        $pdo->prepare('INSERT INTO cd_appointments (candidate_id, slot_id) VALUES (?,?)')->execute([$cid, $slotId]);
        $pdo->prepare('UPDATE cd_agenda_slots SET is_booked = 1 WHERE id = ?')->execute([$slotId]);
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
