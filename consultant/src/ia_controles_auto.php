<?php
declare(strict_types=1);

/**
 * LE CONTRÔLE IA AUTOMATIQUE (28/11/2026, demande du PDG) — page Contrôles des tâches.
 *
 * Toutes les 30 minutes, aux heures réglées (07:00–22:00 par défaut), le serveur fait ce que l'écran fait en mode
 * « assisté » quand on l'ouvre : chaque photo à contrôler de la journée qui n'a pas encore de proposition passe à
 * l'IA (iaProposerUne, src/ia_assistant.php — la même proposition, gardée dans con_cq_ia, payée une fois). Quand
 * tout est passé, un SMS dit à Sam ce qui l'attend : combien de photos, combien de conformes, d'écarts (par
 * magasin), de photos à revoir. Sans lien (Sam, 20/11/2026 : « ne pas mettre le lien dans le SMS »).
 *
 * La règle de l'assistant ne change pas : l'IA PROPOSE, elle ne note pas. Rien ne part au panel sans le geste du
 * consultant (« Valider » sur une carte, ou « Valider ce que l'IA a proposé »).
 *
 * Un passage dure au plus IACA_BUDGET secondes d'IA ; ce qui reste passe au suivant, et le SMS attend que la file
 * soit vide (« une fois que c'est fait ») — sauf si elle ne se vide pas en IACA_SMS_MAX_ATTENTE : il part alors avec
 * ce qui est fait. Un passage sans photo nouvelle n'envoie rien. Un échec (modèle injoignable, réponse coupée) se
 * retente aux passages suivants, IACA_ESSAIS fois en tout ; « aucune photo » ne se retente pas.
 *
 * La veille : les photos rendues après le dernier passage du soir passent au premier passage du lendemain.
 *
 * Routes : GET /ia/controles/cron?jeton= (bin/ia_controles_cron.sh, toutes les 30 min), GET /ia/controles/auto,
 * PUT /ia/controles/auto, POST /ia/controles/auto/lancer.
 */

const IACA_CLE = 'iaControlesAuto';            // le réglage (ceo_app_setting)
const IACA_ETAT = 'iaControlesAutoEtat';       // l'état : dernier passage, veille faite, essais, cumul du SMS
const IACA_BUDGET = 240;                       // secondes d'IA par passage (le passage suivant prend la suite)
const IACA_ESSAIS = 3;                         // un échec se retente jusqu'à 3 essais en tout
const IACA_SMS_MAX_ATTENTE = 7200;             // la file ne se vide pas en 2 h : le SMS part avec ce qui est fait
const IACA_DEFAUT = ['actif' => true, 'debut' => '07:00', 'fin' => '22:00', 'sms' => true];

/**
 * Les destinataires, nettoyés : {nom, tel}, une ligne sans nom ni numéro tombe, 5 au plus. Fonction pure.
 *
 * @return list<array{nom: string, tel: string}>
 */
function iacaDestinataires(mixed $liste): array
{
    $out = [];
    foreach (is_array($liste) ? $liste : [] as $x) {
        if (!is_array($x)) { continue; }
        $nom = mb_substr(trim((string) ($x['nom'] ?? '')), 0, 80);
        $tel = mb_substr(trim((string) ($x['tel'] ?? '')), 0, 32);
        if ($nom === '' && $tel === '') { continue; }
        $out[] = ['nom' => $nom, 'tel' => $tel];
    }
    return array_slice($out, 0, 5);
}

/** Sans destinataire réglé : Sam, tel qu'il est dans les SMS au bureau du helpdesk (src/helpdesk.php). */
function iacaDestinatairesDefaut(): array
{
    if (!function_exists('hdkSmsReglage')) { return []; }
    try { $dest = hdkSmsReglage()['destinataires']; } catch (Throwable $e) { return []; }
    return iacaDestinataires(array_values(array_filter($dest, static fn ($x) => preg_match('/^sam\b/i', (string) $x['nom']) === 1 && trim((string) $x['tel']) !== '')));
}

/** Une heure HH:MM, ou la valeur par défaut. Fonction pure. */
function iacaHeure(mixed $v, string $defaut): string
{
    return is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : $defaut;
}

/** Le réglage tel qu'il s'applique : {actif, debut, fin, sms, destinataires, destinatairesDefaut}. */
function iacaReglage(): array
{
    $s = setting(IACA_CLE, null);
    $s = is_array($s) ? $s : [];
    $defaut = !array_key_exists('destinataires', $s) || !is_array($s['destinataires']);
    return ['actif' => array_key_exists('actif', $s) ? (bool) $s['actif'] : IACA_DEFAUT['actif'],
        'debut' => iacaHeure($s['debut'] ?? null, IACA_DEFAUT['debut']),
        'fin' => iacaHeure($s['fin'] ?? null, IACA_DEFAUT['fin']),
        'sms' => array_key_exists('sms', $s) ? (bool) $s['sms'] : IACA_DEFAUT['sms'],
        'destinataires' => $defaut ? iacaDestinatairesDefaut() : iacaDestinataires($s['destinataires']),
        'destinatairesDefaut' => $defaut];
}

/** L'état gardé entre deux passages : {dernier, veille, essais, cumul, dernierSms}. */
function iacaEtat(): array
{
    $e = setting(IACA_ETAT, null);
    $e = is_array($e) ? $e : [];
    return ['dernier' => is_array($e['dernier'] ?? null) ? $e['dernier'] : null, 'veille' => (string) ($e['veille'] ?? ''),
        'essais' => is_array($e['essais'] ?? null) ? $e['essais'] : [], 'cumul' => is_array($e['cumul'] ?? null) ? $e['cumul'] : null,
        'dernierSms' => is_array($e['dernierSms'] ?? null) ? $e['dernierSms'] : null];
}

/** Le passage tombe-t-il dans les heures réglées ? Une fin avant le début couvre la nuit (22:00–06:00). Fonction pure. */
function iacaDansLesHeures(array $R, string $maintenant): bool
{
    $h = substr($maintenant, 11, 5);
    if ($R['debut'] === $R['fin']) { return true; }
    return $R['debut'] < $R['fin'] ? ($h >= $R['debut'] && $h <= $R['fin']) : ($h >= $R['debut'] || $h <= $R['fin']);
}

/**
 * Les photos d'une journée qui attendent une proposition, d'après /pwa/tasks (ep_pwa_tasks) et ce que con_cq_ia
 * garde déjà. Une photo déjà proposée ou déjà notée passe ; un échec se retente tant qu'il lui reste des essais et
 * qu'il n'était pas « aucune photo ». Fonction pure.
 *
 * @param array $pt     la réponse de ep_pwa_tasks
 * @param array $deja   "shop|task" => ligne de con_cq_ia (niveau, note_finale, motif)
 * @param array $essais "date|shop|task" => essais déjà faits
 * @return list<array{shopId: int, taskId: int, date: string, shop: string, tache: string}>
 */
function iacaAFaire(array $pt, array $deja, array $essais, string $date): array
{
    $out = [];
    foreach ((array) ($pt['shops'] ?? []) as $s) {
        $sid = (int) ($s['shopId'] ?? 0);
        if ($sid <= 0) { continue; }
        foreach ((array) ($s['taches'] ?? []) as $t) {
            $tid = (int) ($t['taskId'] ?? 0);
            if ($tid <= 0 || ($t['note'] ?? null) !== null || !empty($t['valide']) || empty($t['photo'])) { continue; }
            if (!in_array($t['statut'] ?? '', ['aControler', 'aValider'], true)) { continue; }
            $r = $deja[$sid . '|' . $tid] ?? null;
            if ($r !== null) {
                if ($r['note_finale'] !== null || $r['niveau'] !== null) { continue; }
                if (str_starts_with((string) ($r['motif'] ?? ''), 'aucune photo')) { continue; }
                if ((int) ($essais[$date . '|' . $sid . '|' . $tid] ?? 1) >= IACA_ESSAIS) { continue; }
            }
            $out[] = ['shopId' => $sid, 'taskId' => $tid, 'date' => $date,
                'shop' => (string) ($s['shop'] ?? ('Boutique #' . $sid)), 'tache' => (string) ($t['tache'] ?? ('Tâche #' . $tid))];
        }
    }
    return $out;
}

/** Le nom court d'un magasin pour le SMS : « L'Atelier by - Ixelles » → « Ixelles ». Fonction pure. */
function iacaNomCourt(string $nom): string
{
    $n = trim((string) preg_replace('/^.* - /u', '', trim($nom)));
    return $n !== '' ? $n : trim($nom);
}

/** Un bilan vide : {photos, conformes, ecarts, revoir, echecs, parMagasin{nom => écarts}, depuis}. */
function iacaBilanVide(string $depuis): array
{
    return ['photos' => 0, 'conformes' => 0, 'ecarts' => 0, 'revoir' => 0, 'echecs' => 0, 'parMagasin' => [], 'depuis' => $depuis];
}

/**
 * Une proposition rejoint le bilan, comptée comme la bande de l'écran la compte : confiance faible = à revoir ;
 * sinon conforme au seuil du barème, écart en dessous ; sans niveau = échec. Fonction pure.
 */
function iacaCompter(array $b, ?array $pr, string $shop, int $seuil): array
{
    $b['photos']++;
    $n = is_array($pr) && $pr['niveau'] !== null ? (int) $pr['niveau'] : null;
    if ($n === null) { $b['echecs']++; return $b; }
    if (($pr['confiance'] ?? '') === 'faible') { $b['revoir']++; return $b; }
    if ($n >= $seuil) { $b['conformes']++; return $b; }
    $b['ecarts']++;
    $k = iacaNomCourt($shop);
    $b['parMagasin'][$k] = (int) ($b['parMagasin'][$k] ?? 0) + 1;
    return $b;
}

/** Deux bilans en un (le cumul des passages en attendant que la file se vide). Fonction pure. */
function iacaCumuler(?array $a, array $b): array
{
    if ($a === null) { return $b; }
    foreach (['photos', 'conformes', 'ecarts', 'revoir', 'echecs'] as $k) { $a[$k] = (int) ($a[$k] ?? 0) + (int) $b[$k]; }
    foreach ($b['parMagasin'] as $m => $n) { $a['parMagasin'][$m] = (int) ($a['parMagasin'][$m] ?? 0) + $n; }
    return $a;
}

/**
 * Le SMS de fin : l'heure, les photos analysées, conformes, écarts par magasin (les plus nombreux d'abord), à revoir,
 * sans proposition (à égalité, par ordre alphabétique). Ramené à l'alphabet des SMS (hdkGsm) pour tenir en 160 caractères par SMS. Fonction pure.
 */
function iacaSmsTexte(array $b, string $heure): string
{
    $pl = static fn (int $n, string $un, string $plusieurs): string => $n . ' ' . ($n > 1 ? $plusieurs : $un);
    $l = 'Controle IA ' . $heure . ' : ' . $pl($b['photos'], 'photo analysée', 'photos analysées') . '.';
    $det = [];
    if ($b['conformes'] > 0) { $det[] = $pl($b['conformes'], 'conforme', 'conformes'); }
    if ($b['ecarts'] > 0) {
        $m = $b['parMagasin']; uksort($m, static fn ($x, $y) => ($m[$y] <=> $m[$x]) ?: strcmp((string) $x, (string) $y));
        $noms = array_map(static fn ($k, $n) => $k . ($n > 1 ? ' ' . $n : ''), array_keys($m), array_values($m));
        $det[] = $pl($b['ecarts'], 'écart', 'écarts') . ($noms !== [] ? ' (' . implode(', ', array_slice($noms, 0, 4)) . (count($noms) > 4 ? '...' : '') . ')' : '');
    }
    if ($b['revoir'] > 0) { $det[] = $b['revoir'] . ' à revoir'; }
    if ($b['echecs'] > 0) { $det[] = $b['echecs'] . ' sans proposition'; }
    if ($det !== []) { $l .= ' ' . implode(', ', $det) . '.'; }
    if (!empty($b['reste'])) { $l .= ' Encore ' . $b['reste'] . ' en file.'; }
    $l .= ' A valider dans le cockpit (Contrôle des tâches).';
    return function_exists('hdkGsm') ? hdkGsm($l) : $l;
}

/** Le SMS à chaque destinataire (un numéro en double ne reçoit qu'un SMS). Rend [{nom, ok, motif}]. */
function iacaSmsEnvoyer(array $dest, string $texte): array
{
    $out = []; $vus = [];
    foreach ($dest as $x) {
        $nom = $x['nom'] !== '' ? $x['nom'] : $x['tel'];
        $num = function_exists('smsNorme') ? smsNorme($x['tel']) : null;
        if ($num === null) { $out[] = ['nom' => $nom, 'ok' => false, 'motif' => $x['tel'] === '' ? 'pas de numéro' : 'numéro illisible']; continue; }
        if (isset($vus[$num])) { continue; }
        $vus[$num] = true;
        $r = smsPartir($num, $texte);
        $out[] = ['nom' => $nom, 'ok' => (bool) $r['ok'], 'motif' => $r['erreur'] ?? null];
    }
    return $out;
}

function iacaJournal(string $quoi): void
{
    if (function_exists('journalAdd')) { journalAdd('CEO', 'IA', null, $quoi); }
}

/** Les lignes de con_cq_ia d'une journée, par "shop|task". */
function iacaDeja(string $date): array
{
    $out = [];
    foreach (Db::rows('SELECT shop_id, task_id, niveau, note_finale, motif FROM con_cq_ia WHERE jour = ?', [$date]) as $r) {
        $out[(int) $r['shop_id'] . '|' . (int) $r['task_id']] = $r;
    }
    return $out;
}

/** Les tâches d'une journée par /pwa/tasks, sans toucher au $_GET de l'appel. */
function iacaTaches(string $date): array
{
    $get = $_GET;
    try { $_GET = ['date' => $date]; return ep_pwa_tasks(); }
    finally { $_GET = $get; }
}

/**
 * UN PASSAGE. Hors des heures réglées ou coupé, il ne lit rien (sauf `forcer`, le bouton « Lancer maintenant »).
 * Rend {ok, rien?} ou {ok, photos, reste, bilan, sms?}. Jamais deux passages en même temps (verrou MySQL).
 *
 * @param ?string $maintenant AAAA-MM-JJ HH:MM (les tests)
 * @param int     $budget     secondes d'IA au plus
 */
function iacaPassage(?string $maintenant = null, bool $forcer = false, int $budget = IACA_BUDGET): array
{
    $maintenant = $maintenant ?? date('Y-m-d H:i');
    $auj = substr($maintenant, 0, 10);
    $R = iacaReglage();
    if (!$forcer && !$R['actif']) { return ['ok' => true, 'rien' => 'contrôle automatique coupé']; }
    if (!$forcer && !iacaDansLesHeures($R, $maintenant)) { return ['ok' => true, 'rien' => 'hors des heures réglées (' . $R['debut'] . '–' . $R['fin'] . ')']; }
    if (class_exists('Anthropic') && !Anthropic::configured()) { return ['ok' => true, 'rien' => 'aucune clé Anthropic au serveur (Paramètres › Assistance IA)']; }
    $verrou = true;
    try { $l = Db::row('SELECT GET_LOCK(\'ia_controles_auto\', 0) AS l'); $verrou = $l === null || (int) $l['l'] === 1; } catch (Throwable $e) { /* sans verrou (SQLite) */ }
    if (!$verrou) { return ['ok' => true, 'rien' => 'un passage tourne déjà']; }
    @set_time_limit($budget + 160);
    ignore_user_abort(true);
    try {
        ensureIaAssistant();
        $E = iacaEtat();
        $sig = setting('signalement', []);
        $seuil = is_array($sig) && isset($sig['seuil']) ? (int) $sig['seuil'] : 4;
        $veille = date('Y-m-d', strtotime($auj . ' -1 day'));
        // La veille d'abord (ses photos du soir), tant qu'elle n'a pas été vidée ; puis la journée.
        $jours = $E['veille'] === $veille ? [$auj] : [$veille, $auj];
        // Les essais ne gardent que la veille et la journée.
        $E['essais'] = array_filter($E['essais'], static fn ($k) => str_starts_with((string) $k, $auj) || str_starts_with((string) $k, $veille), ARRAY_FILTER_USE_KEY);
        $file = []; $illisible = [];
        foreach ($jours as $j) {
            $pt = iacaTaches($j);
            if (!empty($pt['indispo']) && empty($pt['shops'])) { $illisible[] = $j; continue; }
            $file = array_merge($file, iacaAFaire($pt, iacaDeja($j), $E['essais'], $j));
        }
        $bilan = iacaBilanVide($maintenant);
        $t0 = microtime(true); $faites = 0; $cle503 = null;
        // Au moins une photo par passage, puis tant que le budget le permet.
        foreach ($file as $q) {
            $k = $q['date'] . '|' . $q['shopId'] . '|' . $q['taskId'];
            $r = iaProposerUne($q['shopId'], $q['taskId'], $q['date']);
            if (isset($r['_code']) && (int) $r['_code'] === 503) { $cle503 = (string) ($r['error'] ?? 'clé Anthropic absente'); break; }
            $faites++;
            $E['essais'][$k] = (int) ($E['essais'][$k] ?? 0) + 1;
            $bilan = iacaCompter($bilan, is_array($r['proposition'] ?? null) ? $r['proposition'] : null, $q['shop'], $seuil);
            if (microtime(true) - $t0 > $budget) { break; }
        }
        $reste = count($file) - $faites;
        // La veille vidée (et lue) : elle ne se relit plus.
        if (in_array($veille, $jours, true) && !in_array($veille, $illisible, true)
            && !array_filter(array_slice($file, $faites), static fn ($q) => $q['date'] === $veille)) { $E['veille'] = $veille; }

        $out = ['ok' => true, 'photos' => $faites, 'reste' => $reste, 'bilan' => $bilan, 'jours' => $jours];
        if ($illisible !== []) { $out['illisible'] = $illisible; }
        if ($cle503 !== null) { $out['erreur'] = $cle503; }

        // Le SMS : quand la file est vide et qu'il y a du nouveau depuis le dernier SMS ; ou quand la file traîne.
        $cumul = $faites > 0 ? iacaCumuler($E['cumul'], $bilan) : $E['cumul'];
        $vieux = $cumul !== null && strtotime($maintenant) - strtotime((string) $cumul['depuis']) >= IACA_SMS_MAX_ATTENTE;
        if ($cumul !== null && $cumul['photos'] > 0 && ($reste === 0 || $vieux) && $cle503 === null) {
            if ($R['sms'] && $R['destinataires'] !== [] && function_exists('smsPartir') && function_exists('smsFournisseur') && smsFournisseur() !== null) {
                $texte = iacaSmsTexte($cumul + ['reste' => $reste], substr($maintenant, 11, 5));
                $env = iacaSmsEnvoyer($R['destinataires'], $texte);
                $out['sms'] = ['texte' => $texte, 'destinataires' => $env];
                $E['dernierSms'] = ['le' => $maintenant, 'texte' => $texte, 'destinataires' => $env];
            } else {
                $out['sms'] = ['texte' => null, 'motif' => !$R['sms'] ? 'SMS coupé' : ($R['destinataires'] === [] ? 'aucun destinataire' : 'aucun fournisseur SMS réglé')];
            }
            $cumul = null;
        }
        $E['cumul'] = $cumul;
        $E['dernier'] = ['le' => $maintenant, 'photos' => $faites, 'reste' => $reste, 'conformes' => $bilan['conformes'], 'ecarts' => $bilan['ecarts'],
            'revoir' => $bilan['revoir'], 'echecs' => $bilan['echecs'], 'force' => $forcer] + ($cle503 !== null ? ['erreur' => $cle503] : [])
            + ($illisible !== [] ? ['illisible' => $illisible] : []);
        settingEcrire(IACA_ETAT, $E);
        if ($faites > 0 || $cle503 !== null) {
            iacaJournal('Contrôle IA automatique : ' . $faites . ' photo' . ($faites > 1 ? 's' : '') . ' analysée' . ($faites > 1 ? 's' : '')
                . ($reste ? ', ' . $reste . ' en file' : '') . ($cle503 !== null ? ' ; arrêté : ' . $cle503 : '')
                . (isset($out['sms']['destinataires']) ? ' ; SMS à ' . (implode(', ', array_column(array_filter($out['sms']['destinataires'], static fn ($x) => $x['ok']), 'nom')) ?: 'personne') : ''));
        }
        return $out;
    } finally {
        try { Db::row('SELECT RELEASE_LOCK(\'ia_controles_auto\') AS l'); } catch (Throwable $e) { /* pas de verrou */ }
    }
}

/** GET /ia/controles/cron?jeton= — l'horloge (le jeton des visites, comme les autres horloges). */
function ep_ia_controles_cron(): array
{
    $jeton = (string) ($_GET['jeton'] ?? '');
    if ($jeton === '' || !hash_equals((string) setting('visitesJeton', ''), $jeton)) { http_response_code(403); return ['error' => 'jeton invalide']; }
    return iacaPassage();
}

/** GET /ia/controles/auto — le réglage, l'état du dernier passage, le dernier SMS, le fournisseur SMS en place. */
function ep_ia_controles_auto(): array
{
    $R = iacaReglage();
    $R['destinataires'] = array_map(static fn ($x) => $x + ['lisible' => function_exists('smsNorme') && ($n = smsNorme($x['tel'])) !== null ? smsLisible($n) : null], $R['destinataires']);
    $E = iacaEtat();
    return $R + ['frequence' => 30, 'dernier' => $E['dernier'], 'dernierSms' => $E['dernierSms'],
        'enFile' => $E['cumul'] !== null ? (int) $E['cumul']['photos'] : 0,
        'fournisseur' => function_exists('smsFournisseur') ? smsFournisseur() : null,
        'cle' => class_exists('Anthropic') ? Anthropic::configured() : false];
}

/** PUT /ia/controles/auto {actif, debut, fin, sms, destinataires[{nom, tel}]} — un numéro illisible est refusé. */
function wr_ia_controles_auto(): array
{
    $b = body();
    $avant = iacaReglage();
    foreach (['debut', 'fin'] as $k) {
        if (isset($b[$k]) && iacaHeure($b[$k], '') === '') { http_response_code(422); return ['ok' => false, 'error' => 'Heure illisible : ' . $b[$k] . ' (par exemple 07:00).']; }
    }
    $dest = array_key_exists('destinataires', $b) ? iacaDestinataires($b['destinataires']) : null;
    foreach ($dest ?? [] as $x) {
        if ($x['tel'] !== '' && smsNorme($x['tel']) === null) { http_response_code(422); return ['ok' => false, 'error' => 'Numéro illisible : ' . $x['tel'] . ' (format international, par exemple +32 470 12 34 56).']; }
    }
    $s = ['actif' => array_key_exists('actif', $b) ? (bool) $b['actif'] : $avant['actif'],
        'debut' => iacaHeure($b['debut'] ?? null, $avant['debut']), 'fin' => iacaHeure($b['fin'] ?? null, $avant['fin']),
        'sms' => array_key_exists('sms', $b) ? (bool) $b['sms'] : $avant['sms']];
    if ($dest !== null) { $s['destinataires'] = $dest; }
    elseif (!$avant['destinatairesDefaut']) { $s['destinataires'] = $avant['destinataires']; }
    settingEcrire(IACA_CLE, $s);
    $apres = iacaReglage();
    iacaJournal('Contrôle IA automatique : ' . ($apres['actif'] ? 'toutes les 30 min de ' . $apres['debut'] . ' à ' . $apres['fin'] : 'coupé')
        . ' ; SMS ' . ($apres['sms'] ? 'à ' . (implode(', ', array_map(static fn ($x) => $x['nom'] !== '' ? $x['nom'] : $x['tel'], $apres['destinataires'])) ?: 'personne') : 'coupé'));
    return ['ok' => true] + ep_ia_controles_auto();
}

/**
 * POST /ia/controles/auto/lancer — un passage tout de suite, même hors des heures. La réponse part d'abord ; le
 * passage continue sans le navigateur (il dure jusqu'à quatre minutes) et l'écran relit l'état.
 */
function wr_ia_controles_auto_lancer(): array
{
    if (class_exists('Anthropic') && !Anthropic::configured()) { return ['ok' => false, 'error' => 'Aucune clé Anthropic au serveur (Paramètres › Assistance IA).']; }
    if (function_exists('fastcgi_finish_request')) {
        register_shutdown_function(static function (): void {
            try { fastcgi_finish_request(); iacaPassage(null, true); } catch (Throwable $e) { iacaJournal('Contrôle IA automatique : passage lancé à la main arrêté — ' . $e->getMessage()); }
        });
        return ['ok' => true, 'lance' => true];
    }
    return iacaPassage(null, true) + ['lance' => false];
}
