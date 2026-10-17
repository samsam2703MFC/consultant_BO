<?php
/**
 * Questionnaires — règles partagées par le CRM, l'espace candidat et la page
 * franchise. TROIS copies identiques (app/crm/api/lib, app/api,
 * app/franchise/api) : tools/check-traduction.sh échoue si elles divergent.
 * Trois applications déployées séparément lisent et écrivent les mêmes
 * réponses : une règle écrite trois fois finirait par dire trois choses.
 *
 * Deux types de champ y vivent :
 *  - « section » : un titre de section. Ce n'est pas une question — ni
 *    réponse, ni obligation, ni point ;
 *  - « dispo » (Disponibilités) : le candidat choisit jusqu'à trois jours
 *    dans un calendrier, et pour chacun un ou plusieurs moments (les options
 *    de la question : « Matin (9 h – 12 h) »…). Valeur écrite en français,
 *    une ligne par jour : « Mardi 21/10/2026 : Matin (9 h – 12 h) · Soir (17 h – 20 h) ».
 *    Lisible telle quelle dans la fiche et l'e-mail à l'équipe, relue par le
 *    navigateur pour pré-remplir, et par le CRM pour poser le rappel.
 */

const FORM_DISPO_MAX_JOURS = 3;
const FORM_JOURS_FR = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
const FORM_JOURS_FR_COURTS = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];

/** Un titre de section n'est pas une question. */
function form_est_section(array $f): bool
{
    return ($f['ftype'] ?? '') === 'section';
}

/** Jours lus dans une réponse « Disponibilités » : [['date' => 'AAAA-MM-JJ', 'moments' => [...]], ...]. */
function form_dispo_lire(string $v): array
{
    $out = [];
    foreach (preg_split('/\r?\n/', $v) ?: [] as $ligne) {
        if (!preg_match('#(\d{1,2})/(\d{1,2})/(\d{4})\s*(?::\s*(.*))?$#u', trim($ligne), $m)) continue;
        if (!checkdate((int) $m[2], (int) $m[1], (int) $m[3])) continue;
        $moments = array_values(array_filter(array_map('trim', explode(' · ', (string) ($m[4] ?? ''))), fn ($x) => $x !== ''));
        $out[] = ['date' => sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]), 'moments' => $moments];
    }
    return $out;
}

/** Inverse de form_dispo_lire : le jour de la semaine est recalculé, jamais repris du texte reçu. */
function form_dispo_ecrire(array $jours): string
{
    $lignes = [];
    foreach ($jours as $j) {
        $t = strtotime($j['date'] . ' 12:00:00');
        if ($t === false) continue;
        $lignes[] = FORM_JOURS_FR[(int) date('w', $t)] . ' ' . date('d/m/Y', $t)
            . ($j['moments'] ? ' : ' . implode(' · ', $j['moments']) : '');
    }
    return implode("\n", $lignes);
}

/**
 * Réponse « Disponibilités » remise d'aplomb avant d'être enregistrée : jours
 * valides, à partir d'aujourd'hui, triés, sans doublon, trois au plus ;
 * moments pris parmi ceux proposés et dans leur ordre. Quand la question
 * propose des moments, un jour sans moment est retiré — « mardi » seul ne dit
 * pas quand appeler.
 */
function form_dispo_normaliser(string $v, array $options, ?string $aujourdhui = null): string
{
    $aujourdhui = $aujourdhui ?? date('Y-m-d');
    $parDate = [];
    foreach (form_dispo_lire($v) as $j) {
        if ($j['date'] < $aujourdhui) continue;
        $moments = $options ? array_values(array_filter($options, fn ($o) => in_array($o, $j['moments'], true))) : [];
        if ($options && !$moments) continue;
        $parDate[$j['date']] = ['date' => $j['date'], 'moments' => $moments];
    }
    ksort($parDate);
    return form_dispo_ecrire(array_slice(array_values($parDate), 0, FORM_DISPO_MAX_JOURS));
}

/**
 * Heure de début d'un moment : « Matin (9 h – 12 h) » → 09:00, « Soir 17h30 »
 * → 17:30. Un moment sans heure écrite se lit à son nom (après-midi → 14:00,
 * soir → 17:00, midi → 12:00), et 09:00 à défaut.
 */
function form_dispo_heure(string $moment): string
{
    if (preg_match('/(\d{1,2})\s*[h:]\s*(\d{2})?/u', $moment, $m) && (int) $m[1] <= 23) {
        return sprintf('%02d:%02d', (int) $m[1], min(59, (int) ($m[2] ?? 0)));
    }
    $n = mb_strtolower($moment);
    if (strpos($n, 'après') !== false || strpos($n, 'apres') !== false) return '14:00';
    if (strpos($n, 'soir') !== false) return '17:00';
    if (strpos($n, 'midi') !== false) return '12:00';
    return '09:00';
}

/**
 * Le premier moment proposé et un résumé court, pour le rappel du CRM :
 * ['debut' => 'AAAA-MM-JJ HH:MM:00', 'resume' => 'mar. 21/10 matin, après-midi · jeu. 23/10 soir'].
 * Null si la réponse ne porte aucun jour.
 */
function form_dispo_resume(string $v): ?array
{
    $jours = form_dispo_lire($v);
    if (!$jours) return null;
    usort($jours, fn ($a, $b) => strcmp($a['date'], $b['date']));
    $parts = [];
    foreach ($jours as $j) {
        $t = strtotime($j['date'] . ' 12:00:00');
        $noms = array_map(fn ($m) => mb_strtolower(trim((string) preg_replace('/\s*\(.*$/u', '', $m))), $j['moments']);
        $parts[] = FORM_JOURS_FR_COURTS[(int) date('w', $t)] . ' ' . date('d/m', $t) . ($noms ? ' ' . implode(', ', $noms) : '');
    }
    $h = $jours[0]['moments'] ? form_dispo_heure($jours[0]['moments'][0]) : '09:00';
    return ['debut' => $jours[0]['date'] . ' ' . $h . ':00', 'resume' => implode(' · ', $parts)];
}

/**
 * Âge à partir d'une date de naissance « AAAA-MM-JJ » (format écrit par le
 * champ Date), null si illisible ou invraisemblable. Le questionnaire demande
 * la date, jamais l'âge : il se calcule, et reste juste l'an prochain.
 */
function form_age(string $naissance, ?string $aujourdhui = null): ?int
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($naissance), $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return null;
    [$y, $mo, $d] = array_map('intval', explode('-', $aujourdhui ?? date('Y-m-d')));
    $age = $y - (int) $m[1] - (($mo < (int) $m[2] || ($mo === (int) $m[2] && $d < (int) $m[3])) ? 1 : 0);
    return $age >= 0 && $age < 120 ? $age : null;
}

/** Une question « Date » qui demande une date de naissance. */
function form_est_naissance(array $f): bool
{
    return ($f['ftype'] ?? '') === 'date' && (bool) preg_match('/naissance|geboorte|birth/iu', (string) ($f['label'] ?? ''));
}

/** Questionnaire relié à une étape (micro-module « questionnaire » actif, par POSITION d'étape), 0 sinon. */
function form_de_etape(PDO $pdo, int $sidx): int
{
    try {
        $st = $pdo->prepare("SELECT config FROM crm_stage_modules
                              WHERE stage_idx = ? AND module_key = 'questionnaire' AND enabled = 1
                              ORDER BY position, id LIMIT 1");
        $st->execute([$sidx]);
        $c = json_decode((string) ($st->fetchColumn() ?: ''), true);
        return (int) (is_array($c) ? ($c['formId'] ?? 0) : 0);
    } catch (Throwable $e) { return 0; }
}

/**
 * Lien nominatif vers la page publique d'un questionnaire (« …/#q=<jeton> »),
 * '' si impossible. Même jeton que le CRM : seule l'empreinte « form: » est
 * stockée (form_token_hash / public_form_token_hash), il n'ouvre que ce
 * questionnaire, jamais l'espace candidat.
 */
function form_lien_public(PDO $pdo, int $formId, string $email, string $candidat, string $portail, string $par, int $jours = 60): string
{
    $email = strtolower(trim($email));
    if ($formId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL) || trim($portail) === '') return '';
    try {
        $tok = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $pdo->prepare('INSERT INTO crm_form_tokens (form_id, email, candidate, token_hash, expires_at, created_by)
                       VALUES (?,?,?,?,(NOW() + INTERVAL ? DAY),?)')
            ->execute([$formId, $email, mb_substr(trim($candidat), 0, 190), hash('sha256', 'form:' . $tok),
                       max(1, min(365, $jours)), mb_substr($par, 0, 160)]);
        return rtrim(trim($portail), '/') . '/#q=' . $tok;
    } catch (Throwable $e) {
        error_log('form_lien_public: ' . $e->getMessage());
        return '';
    }
}
