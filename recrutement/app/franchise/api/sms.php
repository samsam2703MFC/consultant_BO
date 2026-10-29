<?php
/**
 * SMS (SMSAPI) — règles partagées par le CRM et l'API de la page franchise.
 *
 * DEUX copies identiques (app/crm/api/lib/sms.php, app/franchise/api/sms.php ;
 * tools/check-traduction.sh échoue si elles divergent) : les deux applications
 * sont déployées dans des dossiers séparés, sur la même base et les mêmes
 * réglages (crm_settings). Exige traduction.php (tr_lang, tr_text…).
 *
 * Le SMS « je viens de vous envoyer un e-mail » qui suit le PREMIER e-mail
 * (client, oct. 2026 — maquette C : « quand j'envoie le premier mail,
 * j'aimerais envoyer un SMS disant que je viens d'envoyer un mail, avec mon SMS
 * en copie et le prénom de la personne ») :
 *   · accusé automatique d'un NOUVEAU lead (page franchise, Meta) : tout seul,
 *     de 8 h à 21 h (heure de Bruxelles) — la nuit, rien ;
 *   · envoi groupé du 1er e-mail et e-mail d'étape 1 depuis la fiche : une case
 *     cochée d'office, le SMS de chacun visible avant l'envoi.
 * Texte : Paramètres → Intégrations → SMS (réglage `sms_dossier_body`, vide =
 * SMS_PREMIER_DEFAUT). Dans la langue du candidat ; sans traduction, il ne
 * part PAS (pas de français en silence) et le dit. Copie COMPLÈTE au numéro de
 * supervision (`sms_bcc`).
 */

/** Numéro de supervision recevant une copie de chaque SMS, tant que le réglage n'a jamais été touché. */
const SMS_BCC_DEFAULT = '+48725038049';

/**
 * Le SMS du premier e-mail. Tout en GSM-7 (é, è en font partie ; pas « À »
 * majuscule ni « ç ») et sous 160 caractères avec un prénom long : UN SMS
 * (mesuré chez SMSAPI le 29/10/2026 : 143 caractères, 1 SMS facturé).
 */
const SMS_PREMIER_DEFAUT = "Bonjour {prenom}, je viens de vous envoyer un e-mail pour la suite de votre projet. Introuvable ? Regardez vos indésirables. {moi} - L'Atelier By";
/** Ses versions écrites (pas d'IA) : posées dans le cache des traductions s'il n'en a pas. */
const SMS_PREMIER_DEFAUT_TRAD = [
    'nl' => "Hallo {prenom}, ik heb u net een e-mail gestuurd voor de volgende stap van uw project. Niet gevonden? Kijk in uw spam. {moi} - L'Atelier By",
    'en' => "Hello {prenom}, I have just sent you an e-mail about the next step of your project. Can't find it? Please check your spam folder. {moi} - L'Atelier By",
];
/** L'ancien texte d'usine (« SMS envoyé avec le dossier ») : resté tel quel en base, il vaut le nouveau. */
const SMS_PREMIER_AVANT = "Merci de votre intérêt : nous venons de vous envoyer votre dossier par e-mail. À bientôt !";
/** {moi} de l'accusé automatique (aucun consultant ne l'envoie) : le signataire de l'e-mail de l'étape 1. */
const SMS_PREMIER_MOI_DEFAUT = 'Pierre';
/** Fenêtre de l'accusé automatique, heure de Bruxelles : [8 h, 21 h[. */
const SMS_PREMIER_HEURES = [8, 21];

/** Un réglage du CRM tel qu'il est en base ; null = jamais réglé (≠ vidé). */
function sms_reglage(PDO $pdo, string $k): ?string
{
    try {
        $st = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
        $st->execute([$k]);
        $v = $st->fetchColumn();
        return $v === false || $v === null ? null : (string) $v;
    } catch (Throwable $e) { return null; }
}

/**
 * Numéro belge → E.164 ; SMSAPI le veut ensuite sans le « + ».
 * « 0470 12 34 56 » et « +32 470 12 34 56 » désignent la même personne : on
 * accepte les deux plutôt que de rejeter la moitié des fiches existantes.
 * Renvoie '' si le numéro ne peut pas être interprété — on n'invente pas un
 * destinataire.
 */
function sms_e164(string $raw, string $defaultCc = '32'): string
{
    $t = preg_replace('/[^\d+]/', '', trim($raw)) ?? '';
    if ($t === '') return '';
    if (str_starts_with($t, '+')) return strlen($t) >= 9 ? $t : '';
    if (str_starts_with($t, '00')) { $t = substr($t, 2); return strlen($t) >= 8 ? '+' . $t : ''; }
    // 0470… : le 0 national tombe au profit de l'indicatif pays.
    if (str_starts_with($t, '0')) $t = substr($t, 1);
    if (strlen($t) < 8) return '';
    return '+' . $defaultCc . $t;
}

/**
 * Un SMS peut-il arriver à ce numéro ? Belgique, France, Pays-Bas,
 * Luxembourg : seuls les mobiles (un fixe facture le SMS et ne le remet
 * jamais). Ailleurs, on ne sait pas : on tente. Même règle côté écran
 * (`smsMobile`, PremierMailGroupe.tsx).
 */
function sms_mobile(string $e164): bool
{
    if (str_starts_with($e164, '+32')) return (bool) preg_match('/^\+324\d{8}$/', $e164);
    if (str_starts_with($e164, '+33')) return (bool) preg_match('/^\+33[67]\d{8}$/', $e164);
    if (str_starts_with($e164, '+31')) return (bool) preg_match('/^\+316\d{8}$/', $e164);
    if (str_starts_with($e164, '+352')) return (bool) preg_match('/^\+3526\d{8}$/', $e164);
    return $e164 !== '';
}

/** Jeton et expéditeur enregistrés. */
function sms_api_pret(PDO $pdo): bool
{
    return trim((string) sms_reglage($pdo, 'smsapi_token')) !== '' && trim((string) sms_reglage($pdo, 'smsapi_from')) !== '';
}

/** Réponses activées (numéro 2-way) : tous les SMS partent de ce numéro. */
function sms_api_deux_voies(PDO $pdo): bool
{
    return sms_reglage($pdo, 'sms_reponses') === '1' && trim((string) sms_reglage($pdo, 'sms_reponse_from')) !== '';
}

/**
 * Les adresses SMSAPI à essayer, dans l'ordre : la principale puis celle de
 * secours (api2), comme le recommande la documentation SMSAPI.
 *
 * La région se règle (Paramètres → SMS) parce que .com et .pl sont deux
 * plateformes séparées : un compte créé sur l'une n'existe pas sur l'autre.
 */
function sms_api_hotes(PDO $pdo): array
{
    // Essais locaux : SMSAPI_BASE vers un faux serveur (comme META_GRAPH_BASE).
    $base = getenv('SMSAPI_BASE');
    if (is_string($base) && trim($base) !== '') return [rtrim(trim($base), '/')];
    $r = strtolower(trim((string) (sms_reglage($pdo, 'smsapi_region') ?: 'com')));
    return $r === 'pl'
        ? ['https://api.smsapi.pl', 'https://api2.smsapi.pl']
        : ['https://api.smsapi.com', 'https://api2.smsapi.com'];
}

/**
 * Envoie un SMS. Renvoie ['ok' => bool, 'error' => string, 'sid' => string].
 * Aucune exception ne remonte : l'échec d'un SMS ne doit jamais faire échouer
 * l'envoi de l'e-mail qu'il accompagne.
 */
function sms_api_envoyer(PDO $pdo, string $to, string $text): array
{
    if (!sms_api_pret($pdo)) return ['ok' => false, 'error' => 'not_configured'];
    $num = sms_e164($to);
    if ($num === '') return ['ok' => false, 'error' => 'bad_number'];
    if (trim($text) === '') return ['ok' => false, 'error' => 'empty_text'];

    // SMSAPI attend le numéro international SANS le « + ».
    $payload = [
        'to' => ltrim($num, '+'),
        // Réponses activées : le numéro 2-way, sans quoi le candidat ne peut pas répondre.
        'from' => sms_api_deux_voies($pdo) ? trim((string) sms_reglage($pdo, 'sms_reponse_from')) : trim((string) sms_reglage($pdo, 'smsapi_from')),
        'message' => $text,
        'format' => 'json',
        // Sans ce paramètre, SMSAPI encode en windows-1250 : les accents
        // français ressortent en caractères de remplacement chez le candidat.
        'encoding' => 'utf-8',
    ];
    // Deux plateformes SMSAPI coexistent, .com (international) et .pl
    // (Pologne), et un jeton n'est valable que sur la sienne. Un jeton .pl
    // envoyé à .com répond « authorization failed » : la configuration paraît
    // bonne et rien ne part jamais. D'où le réglage plutôt qu'une adresse en
    // dur.
    $hotes = sms_api_hotes($pdo);
    $res = false; $code = 0; $cerr = ''; $hote = '';
    foreach ($hotes as $i => $hote) {
        $ch = curl_init($hote . '/sms.do');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($payload),
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . trim((string) sms_reglage($pdo, 'smsapi_token'))],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        // Le repli sur l'adresse de secours est celui que documente SMSAPI :
        // on ne réessaie QUE sur une panne de transport ou un 5xx. Un refus
        // métier (crédit épuisé, expéditeur non validé) répond 200 et serait
        // refusé pareil sur l'autre adresse — le rejouer ferait deux SMS.
        $panne = $res === false || $code >= 500;
        if (!$panne || $i === count($hotes) - 1) break;
    }
    if ($res === false) return ['ok' => false, 'error' => 'curl: ' . $cerr];
    $d = json_decode((string) $res, true);
    // SMSAPI répond 200 même pour un refus : c'est la présence de « error »
    // qui fait foi, pas le code HTTP. Se fier au 200 ferait passer un crédit
    // épuisé ou un expéditeur non validé pour un envoi réussi.
    if (is_array($d) && isset($d['error'])) {
        $msg = trim((string) ($d['message'] ?? ''));
        $err = $msg !== '' ? $msg . ' (code ' . $d['error'] . ')' : 'erreur SMSAPI ' . $d['error'];
        // Nommer l'adresse appelée : « Authorization failed » ne dit pas si
        // le jeton est mauvais ou s'il a été présenté à la mauvaise
        // plateforme. Avec l'hôte, la question se tranche d'un coup d'œil.
        $err .= ' — appel à ' . preg_replace('#^https?://#', '', $hote);
        // 112 : le compte SMSAPI interdit ce pays. Rien à corriger dans le
        // CRM — c'est un réglage du panneau SMSAPI, et sans cette précision
        // on cherche l'erreur ici pendant une heure.
        if ((int) $d['error'] === 112) {
            $err .= ". Le pays du destinataire est bloqué sur votre compte SMSAPI :"
                . " ouvrez le panneau SMSAPI → Paramètres → « Limitation des pays d'envoi »"
                . " et autorisez la Belgique (+32). Rien à changer dans le CRM.";
        }
        if ((int) $d['error'] === 101) {
            $err .= ". Vérifiez que le jeton est un jeton OAuth (et non le mot de passe API),"
                . " qu'il porte la permission « sms », et que la plateforme choisie est celle où le compte a été créé.";
        }
        return ['ok' => false, 'error' => $err];
    }
    if ($code < 200 || $code >= 300) return ['ok' => false, 'error' => 'HTTP ' . $code];
    $id = (string) ($d['list'][0]['id'] ?? '');
    return ['ok' => true, 'sid' => $id, 'error' => ''];
}

/** Numéro en copie de chaque SMS, ou '' si le réglage a été vidé volontairement. */
function sms_copie_numero(PDO $pdo): string
{
    $v = sms_reglage($pdo, 'sms_bcc');
    // Réglage jamais renseigné => valeur d'usine. Renseigné à vide => pas de copie.
    if ($v === null) return SMS_BCC_DEFAULT;
    return sms_e164(trim($v));
}

/**
 * La copie de supervision : qui, à quel numéro, puis le SMS tel qu'il est parti.
 * Sans « · » ni crochets (hors GSM-7 / table d'extension) : un seul de ces
 * caractères fait passer tout le message à 70 caractères par SMS.
 */
function sms_copie_texte(string $nom, string $num, string $texte): string
{
    return 'Copie - ' . trim($nom) . ' ' . $num . ' : ' . $texte;
}

/** Le modèle français du SMS du premier e-mail (réglage, sinon le texte d'usine). */
function sms_premier_modele(PDO $pdo): string
{
    $t = trim((string) sms_reglage($pdo, 'sms_dossier_body'));
    // L'ancien texte d'usine, enregistré tel quel en même temps que le jeton :
    // personne ne l'a écrit, il vaut le nouveau.
    return $t === '' || $t === SMS_PREMIER_AVANT ? SMS_PREMIER_DEFAUT : $t;
}

/** {moi} quand aucun consultant n'envoie (accusé automatique). */
function sms_premier_moi(PDO $pdo): string
{
    $m = trim((string) sms_reglage($pdo, 'sms_premier_moi'));
    return $m !== '' ? $m : SMS_PREMIER_MOI_DEFAUT;
}

/** L'accusé automatique est-il suivi du SMS à cette heure-ci ? (réglage + 8 h – 21 h, Bruxelles) */
function sms_premier_auto_ouvert(PDO $pdo, ?int $ts = null): bool
{
    if (sms_reglage($pdo, 'sms_premier_auto') === '0') return false;
    $h = (int) (new DateTimeImmutable('@' . ($ts ?? time())))->setTimezone(new DateTimeZone('Europe/Brussels'))->format('G');
    return $h >= SMS_PREMIER_HEURES[0] && $h < SMS_PREMIER_HEURES[1];
}

/** Prénom d'une fiche : la colonne si elle existe, sinon le premier mot du nom. */
function sms_prenom(array $fiche): string
{
    $p = trim((string) ($fiche['first_name'] ?? ''));
    if ($p !== '') return $p;
    $mots = preg_split('/\s+/', trim((string) ($fiche['name'] ?? ''))) ?: [];
    return (string) ($mots[0] ?? '');
}

/**
 * Le SMS du premier e-mail composé pour une fiche (name, phone, lang,
 * first_name), RIEN n'est envoyé. Statuts : pret · sans_sms (SMSAPI non
 * connecté) · sans_mobile · fixe · non_traduit · trous (variable inconnue).
 * Rend aussi `to` (E.164), `texte`, `lang`.
 */
function sms_premier_composer(PDO $pdo, array $fiche, string $moi = ''): array
{
    $lang = tr_lang($fiche['lang'] ?? 'fr');
    $num = sms_e164((string) ($fiche['phone'] ?? ''));
    $res = ['to' => $num, 'lang' => $lang, 'texte' => ''];
    if (!sms_api_pret($pdo)) return $res + ['statut' => 'sans_sms'];
    if ($num === '') return $res + ['statut' => 'sans_mobile'];
    if (!sms_mobile($num)) return $res + ['statut' => 'fixe'];
    $modele = sms_premier_modele($pdo);
    if ($lang !== 'fr') {
        // Le texte d'usine a ses versions écrites : posées une fois dans le
        // cache, à relire (« 🌐 Traductions »), jamais par-dessus une autre.
        if ($modele === SMS_PREMIER_DEFAUT && isset(SMS_PREMIER_DEFAUT_TRAD[$lang]) && !tr_lookup($pdo, $modele, $lang)) {
            try { tr_store($pdo, $modele, $lang, SMS_PREMIER_DEFAUT_TRAD[$lang], 'ia', 'SMS du premier e-mail (fourni)'); }
            catch (Throwable $e) { /* cache illisible : l'IA ou le refus prennent le relais */ }
        }
        $t = tr_text($pdo, $modele, $lang, true, 'sms');
        // Pas de français en silence : sans traduction, il ne part pas.
        if (!tr_available($pdo, $modele, $lang)) return $res + ['statut' => 'non_traduit'];
        $modele = $t;
    }
    $moi = trim($moi) !== '' ? trim($moi) : sms_premier_moi($pdo);
    $texte = str_replace(['{prenom}', '{nom}', '{moi}'], [sms_prenom($fiche), trim((string) ($fiche['name'] ?? '')), $moi], $modele);
    // Un SMS n'a pas d'aperçu chez le candidat : une variable restée entre
    // accolades partirait telle quelle.
    if (preg_match('/\{[a-z_]+\}/', $texte)) return ['statut' => 'trous', 'texte' => $texte] + $res;
    return ['statut' => 'pret', 'texte' => $texte] + $res;
}

/**
 * Compose ET envoie le SMS du premier e-mail, puis sa copie complète au numéro
 * de supervision, et le range dans le fil du candidat (au nom de $par).
 * Rend le statut de sms_premier_composer, ou envoye · echec (+ erreur), avec
 * `copie` (le numéro, '' sans copie) et `copieOk`.
 */
function sms_premier_envoyer(PDO $pdo, array $fiche, string $moi, string $par): array
{
    $c = sms_premier_composer($pdo, $fiche, $moi);
    if ($c['statut'] !== 'pret') return $c;
    $nom = trim((string) ($fiche['name'] ?? ''));
    $r = sms_api_envoyer($pdo, $c['to'], $c['texte']);
    if (!$r['ok']) return ['statut' => 'echec', 'erreur' => (string) $r['error']] + $c;
    // Copie APRÈS le SMS au candidat : son sort n'influence pas le résultat.
    $bcc = sms_copie_numero($pdo);
    $copieOk = null;
    if ($bcc !== '' && $bcc !== $c['to']) $copieOk = (bool) sms_api_envoyer($pdo, $bcc, sms_copie_texte($nom, $c['to'], $c['texte']))['ok'];
    try {
        // Rangé comme un SMS du CRM (POST /sms) : bulle dans le fil, étiquette SMS.
        $pdo->prepare("INSERT INTO crm_messages (prospect, direction, channel, subject, body, status, tags, created_by)
                       VALUES (?, 'sortant', 'note', ?, ?, 'envoye', ?, ?)")
            ->execute([mb_substr($nom, 0, 200),
                mb_substr('SMS envoyé au ' . $c['to'] . ($copieOk === true ? ' (copie ' . $bcc . ')' : ''), 0, 255),
                $c['texte'], 'SMS,1er e-mail', mb_substr($par !== '' ? $par : 'CRM', 0, 160)]);
    } catch (Throwable $e) { error_log('sms premier mail, journal : ' . $e->getMessage()); }
    return ['statut' => 'envoye', 'copie' => $copieOk === null ? '' : $bcc, 'copieOk' => $copieOk] + $c;
}
