<?php
declare(strict_types=1);

/**
 * Dashboard magasin › Les chiffres › Factures › Émises › Impayés des entreprises › le Directeur financier de Troop
 * (09/12/2026, Sam : « l'agent trooper financier doit pouvoir, en fonction des paramètres — rappel automatique 7 jours =
 * rappel doux, 14 jours rappel, ensuite mail + SMS tous les 7 jours — s'occuper de tout ça et te faire un rapport ;
 * rajouter dans sa liste de fonctions » ; conception et maquette validées le même jour : « ok valide, 1 oui 2 oui 3 oui,
 * code-le » ; docs/superpowers/specs/2026-12-09-rappels-paiement-directeur-financier-design.md,
 * panel/docs/maquettes/rappels-paiement-financier/).
 *
 * Le poste est celui de Troop : Directeur financier (MET-25), son portrait à l'humeur des faits. Il rappelle les factures
 * échues des ENTREPRISES du magasin, telles que TF Buddy les garde (src/factures.php : `/shops/{s}/unpaid-invoices/clients`,
 * puis les impayés de chaque entreprise), en comptant les jours DEPUIS L'ÉCHÉANCE :
 *
 *   J + doux (7)                      rappel doux                              e-mail          seul en « Relance seul »
 *   J + rappel (14)                   rappel                                   e-mail          seul en « Relance seul »
 *   ensuite tous les `puis` (7) jours rappel ferme, le total échu              e-mail + SMS    seul en « Relance seul »
 *   après 3 rappels envoyés           « à appeler » pour le magasin ; les rappels continuent
 *   la facture est payée ou créditée  il s'arrête ; « payé après rappel » dans son rapport
 *
 * Les délais sont ceux du RÉSEAU : réglés dans le back office de Troop (page du poste Directeur financier,
 * trooper/src/rappels_paiement.php), lus de serveur à serveur (op `rappels` de trooper/public/trooper/api/boutique.php),
 * gardés 15 minutes ; Troop muet : 7 · 14 · 7. Le magasin les lit, il ne les règle pas.
 *
 * Un message PAR ENTREPRISE, avec toutes ses factures échues (les suspendues exceptées) ; son pas est celui de sa facture
 * échue la plus ancienne (l'« ancre »). Une série de pas porte l'ancre dans sa clé (« c{client}:f{facture}:{pas}:{canal} ») :
 * jamais deux fois le même pas ; l'ancre payée, la facture suivante ouvre sa propre série, au pas que son retard indique.
 * À l'allumage (et après un arrêt de l'horloge), une entreprise entre au pas que son retard indique, sans rattraper ceux
 * d'avant. Un nouveau pas remplace ce qui attendait encore de l'entreprise (« remplacé par le rappel suivant »).
 * Sans téléphone, l'e-mail seul ; sans e-mail, le SMS seul ; sans aucun des deux, « à appeler » (« compléter la fiche »).
 * Le magasin peut suspendre une entreprise ou une facture (paiement annoncé : 7 jours par défaut ; litige : jusqu'à ce
 * qu'il lève la suspension).
 *
 * Trois modes (comme l'agent des offres) : Éteint, Prépare (tout attend « Envoyer » ; le mode par défaut, la boîte reliée :
 * rpAllumerParDefaut), Relance seul (les rappels partent seuls, de 9 h à 19 h, pas le dimanche ; un envoi en retard de
 * plus de 3 jours ne part plus, le pas suivant prend le relais). JAMAIS SEUL : une remise, un échéancier, une note de
 * crédit — il n'en propose aucun. Rien n'est écrit dans TF Buddy : un rappel de l'agent n'y apparaît pas (la relance de
 * TF Buddy exige le compte du magasin, que l'horloge n'a pas) ; le fil est ici.
 *
 * Les e-mails partent de la boîte du magasin (src/boite_mail.php, bmEnvoyer : copie dans « Envoyés ») ; les SMS par le
 * fournisseur du cockpit (shared/src/sms.php), le nom du magasin en tête. Sans boîte reliée, il ne fait rien.
 *
 * Tables (panel_, créées au premier appel) : panel_rappel_agent (le mode, l'allumage, la dernière lecture de l'horloge),
 * panel_rappel_suivi (un pas par clé) et panel_rappel_pause (les suspensions).
 *
 * Les routes, derrière le verrou de la boîte (reliée, ouverte sur l'appareil : bmRoute) :
 *   GET  /dashboard/boite/rappels-suivi?shop=                le poste, le mode, les délais, les chiffres, le suivi de
 *                                                            chaque entreprise (il planifie d'abord ; rien ne part à la lecture)
 *   GET  /dashboard/boite/rappels-suivi/fil?shop=&client=    le fil d'une entreprise, ses suspensions, ce qui l'attend
 *   POST /dashboard/boite/rappels-suivi {shop, mode}                                   changer le mode
 *   POST … {shop, action: envoyer, ids, textes?}                                       envoyer (textes : après « Modifier »)
 *   POST … {shop, action: ecarter | appele, ids}                                       ne pas envoyer ce rappel ; l'appel est fait
 *   POST … {shop, action: suspendre, client, facture?, raison: paiement|litige, jusquau?}   suspendre
 *   POST … {shop, action: lever, client, facture?}                                     lever la suspension
 * Il tourne avec l'horloge de la boîte (GET /dashboard/boite/cron, toutes les 10 minutes ; une lecture de TF Buddy par
 * heure et par magasin) : rpHorloge. Au siège, sans la boîte et sans rien envoyer : GET /reseau/rappels-paiement (rpReseau),
 * lu par Troop (le poste Directeur financier) ; le nom des entreprises, ni e-mail, ni téléphone, ni texte.
 */

const RP_MODES = [0 => 'Éteint', 1 => 'Prépare, vous validez', 2 => 'Relance seul'];
const RP_MODE_DEFAUT = 1;
const RP_POSTE = ['nom' => 'Directeur financier', 'code' => 'MET-25', 'fichier' => 'trooper_M04-direction_MET-25_directeur-financier_'];
const RP_HUMEURS = [1 => 'H1-tres-content', 2 => 'H2-content', 3 => 'H3-neutre', 4 => 'H4-pas-content', 5 => 'H5-pas-content-du-tout'];
const RP_HUMEUR_NOMS = [1 => 'très content', 2 => 'content', 3 => 'neutre', 4 => 'pas content', 5 => 'pas content du tout'];
const RP_DELAIS_DEFAUT = ['doux' => 7, 'rappel' => 14, 'puis' => 7];
const RP_DELAI_MIN = 1;
const RP_DELAI_MAX = 60;
const RP_GARDE_DELAIS = 900;       // secondes : les délais du réseau, gardés 15 minutes
const RP_LECTURE = 3600;           // secondes : l'horloge lit TF Buddy une fois par heure et par magasin
const RP_PAR_PASSAGE = 12;         // envois seuls par magasin et par passage
const RP_RETARD_MAX = 3;           // jours : un envoi seul en retard de plus de 3 jours ne part plus
const RP_APPEL_APRES = 3;          // rappels envoyés sans paiement avant « à appeler »
const RP_SMS_MAX = 306;            // deux SMS au plus
const RP_ENTREPRISES_MAX = 80;     // entreprises lues par passage (comme Factures)
const RP_PAUSE_JOURS = 7;          // « paiement annoncé » : suspendu 7 jours par défaut
const RP_PAUSES = ['paiement' => 'paiement annoncé', 'litige' => 'litige'];
const RP_ETATS_ATTENTE = ['a_valider', 'prevu', 'echec'];

/* --- les tables ------------------------------------------------------------------------------------------------- */

function rpTables(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    Db::exec('CREATE TABLE IF NOT EXISTS panel_rappel_agent (shop_id VARCHAR(16) NOT NULL PRIMARY KEY, mode TINYINT UNSIGNED NOT NULL DEFAULT 0,'
        . ' depuis DATETIME NULL, lu_le DATETIME NULL, maj_le DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS panel_rappel_suivi (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, shop_id VARCHAR(16) NOT NULL,'
        . ' client_id INT UNSIGNED NOT NULL, ancre INT UNSIGNED NOT NULL DEFAULT 0, cle VARCHAR(120) NOT NULL, etape VARCHAR(16) NOT NULL,'
        . ' canal VARCHAR(8) NOT NULL DEFAULT \'\', etat VARCHAR(12) NOT NULL, a VARCHAR(190) NOT NULL DEFAULT \'\', objet VARCHAR(255) NOT NULL DEFAULT \'\','
        . ' texte TEXT NOT NULL, info TEXT NULL, raison VARCHAR(255) NULL, prevu_le DATETIME NULL, fait_le DATETIME NULL, cree_le DATETIME NOT NULL,'
        . ' maj_le DATETIME NOT NULL, UNIQUE KEY u_cle (shop_id, cle), KEY k_client (shop_id, client_id), KEY k_etat (shop_id, etat, prevu_le))'
        . ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS panel_rappel_pause (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, shop_id VARCHAR(16) NOT NULL,'
        . ' client_id INT UNSIGNED NOT NULL, facture_id INT UNSIGNED NOT NULL DEFAULT 0, raison VARCHAR(16) NOT NULL, jusqu_au DATE NULL,'
        . ' cree_le DATETIME NOT NULL, UNIQUE KEY u_pause (shop_id, client_id, facture_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/** L'heure de l'agent : time(), ou celle qu'un test lui donne. */
function rpMaintenant(?int $t = null): int
{
    static $fixe = null;
    if ($t !== null) { $fixe = $t > 0 ? $t : null; }
    return $fixe ?? time();
}

/** Le réglage du magasin : le mode, l'allumage, la dernière lecture de l'horloge. */
function rpReglage(string $shop): array
{
    $r = Db::row('SELECT * FROM panel_rappel_agent WHERE shop_id = ?', [$shop]);
    return ['mode' => (int) ($r['mode'] ?? 0), 'connu' => $r !== null, 'depuis' => isset($r['depuis']) && $r['depuis'] !== null ? (string) $r['depuis'] : null,
        'lu_le' => isset($r['lu_le']) && $r['lu_le'] !== null ? (string) $r['lu_le'] : null];
}

/* --- les délais du réseau --------------------------------------------------------------------------------------- */

/**
 * Des délais lus (de Troop, ou d'une écriture) : [délais nets, erreur|null]. Des entiers de 1 à 60 jours, `rappel` après
 * `doux`. Fonction pure ; la même règle que Troop (tr_rappels_delais_ecrire).
 */
function rpDelaisValides(mixed $d): array
{
    if (!is_array($d)) { return [null, 'des délais sont attendus']; }
    $o = [];
    foreach (array_keys(RP_DELAIS_DEFAUT) as $k) {
        $v = $d[$k] ?? null;
        if (is_string($v) && preg_match('/^\s*\d{1,3}\s*$/', $v)) { $v = (int) trim($v); }
        if (!is_int($v) || $v < RP_DELAI_MIN || $v > RP_DELAI_MAX) { return [null, $k . ' : un nombre de jours de ' . RP_DELAI_MIN . ' à ' . RP_DELAI_MAX]; }
        $o[$k] = $v;
    }
    if ($o['rappel'] <= $o['doux']) { return [null, 'le rappel vient après le rappel doux']; }
    return [$o, null];
}

/**
 * Les délais du réseau : ['doux', 'rappel', 'puis', 'source' => reseau|defaut]. Lus chez Troop (op `rappels`), gardés
 * 15 minutes ; Troop muet ou une réponse illisible : 7 · 14 · 7, « defaut ». $appel : la demande à Troop
 * (agtTroopAppel ; une doublure dans les tests). $frais : sans la réponse gardée.
 */
function rpDelais(?callable $appel = null, bool $frais = false, ?int $now = null): array
{
    $now = $now ?? rpMaintenant();
    if (!$frais && function_exists('setting')) {
        try { $g = setting('rpDelais', null); } catch (Throwable $e) { $g = null; }
        if (is_array($g) && (int) ($g['ts'] ?? 0) > $now - RP_GARDE_DELAIS && is_array($g['d'] ?? null)) {
            [$d] = rpDelaisValides($g['d']);
            if ($d !== null) { return $d + ['source' => (string) ($g['source'] ?? 'reseau')]; }
        }
    }
    $appel ??= function_exists('agtTroopAppel') ? 'agtTroopAppel' : null;
    $d = null;
    if ($appel !== null) {
        try { [$code, $j] = $appel(['op' => 'rappels', 'client' => defined('AGT_CLIENT') ? AGT_CLIENT : 'atelier-by'], 3); }
        catch (Throwable $e) { [$code, $j] = [0, null]; }
        if ($code === 200 && is_array($j)) { [$d] = rpDelaisValides($j['delais'] ?? null); }
    }
    $source = $d !== null ? 'reseau' : 'defaut';
    $d ??= RP_DELAIS_DEFAUT;
    if (function_exists('settingEcrire')) {
        try { settingEcrire('rpDelais', ['ts' => $now, 'd' => $d, 'source' => $source]); } catch (Throwable $e) { /* relu la prochaine fois */ }
    }
    return $d + ['source' => $source];
}

/* --- le calendrier (pur) ---------------------------------------------------------------------------------------- */

/** Le pas dû à $jours de retard : null (pas encore), doux, rappel, ferme-N (N ≥ 1). Fonction pure. */
function rpEtape(int $jours, array $d): ?string
{
    if ($jours < $d['doux']) { return null; }
    if ($jours < $d['rappel']) { return 'doux'; }
    $n = intdiv($jours - $d['rappel'], $d['puis']);
    return $n === 0 ? 'rappel' : 'ferme-' . $n;
}

/** Le jour de retard où vient le pas suivant celui-ci (null : avant le rappel doux). Fonction pure. */
function rpJourSuivant(?string $etape, array $d): int
{
    if ($etape === null) { return $d['doux']; }
    if ($etape === 'doux') { return $d['rappel']; }
    $n = $etape === 'rappel' ? 0 : (int) substr($etape, 6);
    return $d['rappel'] + ($n + 1) * $d['puis'];
}

/** « rappel doux », « rappel », « rappel ferme » (« 2e rappel ferme »), « appel ». */
function rpEtapeNom(string $etape): string
{
    if ($etape === 'doux') { return 'rappel doux'; }
    if ($etape === 'rappel') { return 'rappel'; }
    if ($etape === 'appeler') { return 'appel'; }
    $n = (int) substr($etape, 6);
    return ($n > 1 ? $n . 'e ' : '') . 'rappel ferme';
}

/** Les jours entre l'échéance (Y-m-d) et aujourd'hui (Y-m-d) ; négatif avant l'échéance. Fonction pure. */
function rpJours(string $echeance, string $aujourdhui): int
{
    return (int) round((strtotime($aujourdhui . ' 12:00:00') - strtotime($echeance . ' 12:00:00')) / 86400);
}

/* --- les entreprises, lues dans TF Buddy ------------------------------------------------------------------------ */

/**
 * Les entreprises aux factures impayées du magasin, et leurs factures : [['id', 'nom', 'email', 'tel', 'factures' =>
 * [facFacture…]]], ou null si TF Buddy ne les rend pas. La fiche (e-mail, téléphone) n'est lue que pour une entreprise
 * qui a de l'échu ($fiches = false : jamais). Des lectures, par le compte du magasin d'abord puis celui du cockpit
 * (achLire, achParallele) : l'horloge n'a que le second.
 */
function rpEntreprises(int $shop, bool $fiches = true): ?array
{
    if (!function_exists('achLire') || !function_exists('facFacture')) { return null; }
    [$d] = achLire('/shops/' . $shop . '/unpaid-invoices/clients', 25);
    if ($d === null) { return null; }
    $C = [];
    foreach (achListe($d) as $c) {
        if (!is_array($c) || (int) ($c['id'] ?? 0) <= 0 || (isset($c['is_b2b']) && !(int) $c['is_b2b'])) { continue; }
        $C[(int) $c['id']] = facClient($c);
    }
    $ch = [];
    foreach (array_slice(array_keys($C), 0, RP_ENTREPRISES_MAX) as $id) { $ch[$id] = '/shops/' . $shop . '/clients/' . $id . '/unpaid-invoices'; }
    $D = $ch ? achParallele($ch, 25) : [];
    $out = []; $aLire = [];
    foreach ($C as $id => $c) {
        // Illisible (ou au-delà des 80) : rien ne se planifie ni ne s'arrête pour elle ce passage-ci ; elle n'est pas « payée ».
        if (($D[$id] ?? null) === null) { $out[$id] = ['id' => $id, 'nom' => $c['nom'], 'email' => null, 'tel' => null, 'fiche' => false, 'factures' => [], 'illisible' => true]; continue; }
        $F = array_values(array_filter(array_map(static fn ($f) => facFacture($f), array_filter(achListe($D[$id]), static fn ($f) => achAMoi($f, $shop))),
            static fn ($f) => !$f['payee'] && !$f['credite'] && $f['id'] > 0));
        if (!$F) { continue; }
        $out[$id] = ['id' => $id, 'nom' => $c['nom'], 'email' => null, 'tel' => null, 'fiche' => false, 'factures' => $F, 'illisible' => false];
        if (array_filter($F, static fn ($f) => !empty($f['retard']))) { $aLire[$id] = '/shops/' . $shop . '/clients/' . $id; }
    }
    if ($fiches && $aLire) {
        $FI = achParallele($aLire, 20);
        foreach ($aLire as $id => $x) {
            $f = $FI[$id] ?? null;
            $c = is_array($f['client'] ?? null) ? $f['client'] : (is_array($f) ? (achObjet($f) ?? $f) : null);
            if (!is_array($c)) { continue; }
            [$out[$id]['email'], $out[$id]['tel']] = rpContacts($c);
            $out[$id]['fiche'] = true;
        }
    }
    return array_values($out);
}

/** [e-mail|null, téléphone international|null] d'une fiche de client de TF Buddy. */
function rpContacts(array $c): array
{
    $m = strtolower(trim(is_scalar($c['email'] ?? null) ? (string) $c['email'] : ''));
    $m = filter_var($m, FILTER_VALIDATE_EMAIL) ? $m : null;
    $t = trim(is_scalar($c['phone'] ?? null) ? (string) $c['phone'] : '');
    $t = $t !== '' && function_exists('smsNorme') ? smsNorme($t) : null;
    return [$m, $t];
}

/* --- les suspensions -------------------------------------------------------------------------------------------- */

/** Les suspensions en cours du magasin : [client => [facture (0 : l'entreprise) => ['raison', 'jusquau']]]. */
function rpPauses(string $shop, int $now): array
{
    $out = [];
    foreach (Db::rows('SELECT * FROM panel_rappel_pause WHERE shop_id = ? AND (jusqu_au IS NULL OR jusqu_au >= ?)', [$shop, date('Y-m-d', $now)]) as $p) {
        $out[(int) $p['client_id']][(int) $p['facture_id']] = ['raison' => (string) $p['raison'], 'jusquau' => $p['jusqu_au'] !== null ? (string) $p['jusqu_au'] : null];
    }
    return $out;
}

/** Les factures échues d'une entreprise à rappeler (suspendues exceptées), de la plus ancienne échéance à la plus récente. */
function rpEchues(array $e, array $pauses, string $aujourdhui): array
{
    $p = $pauses[(int) $e['id']] ?? [];
    $F = [];
    foreach ($e['factures'] as $f) {
        if (empty($f['retard']) || ($f['echeance'] ?? null) === null || isset($p[(int) $f['id']])) { continue; }
        $F[] = $f + ['jours' => rpJours((string) $f['echeance'], $aujourdhui)];
    }
    usort($F, static fn ($a, $b) => [$a['echeance'], $a['id']] <=> [$b['echeance'], $b['id']]);
    return $F;
}

/* --- les textes ------------------------------------------------------------------------------------------------- */

function rpMontant(float $m): string
{
    return number_format($m, 2, ',', "\u{00A0}") . "\u{00A0}€";
}

function rpDate(?string $j): string
{
    return $j !== null && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $j, $m) ? $m[3] . '/' . $m[2] . '/' . $m[1] : '—';
}

/**
 * Le texte d'un pas : [objet, texte]. $F : les factures échues (de rpEchues), $m : la fiche du magasin (dmMagasin : nom,
 * iban, bic), $nomBoite : le nom de la boîte à défaut. Trois gabarits en français : doux, rappel, ferme ; le SMS en
 * 306 caractères au plus. Jamais de remise, d'échéancier ni de note de crédit. Fonction pure.
 */
function rpTexte(string $etape, string $canal, array $F, array $m, string $nomBoite = ''): array
{
    $mag = trim((string) ($m['nom'] ?? '')) ?: ($nomBoite !== '' ? $nomBoite : 'votre magasin');
    $total = array_sum(array_map(static fn ($f) => (float) $f['montant'], $F));
    $n = count($F);
    $nums = implode(', ', array_map(static fn ($f) => (string) $f['numero'], $F));
    $iban = trim((string) ($m['iban'] ?? ''));
    $ferme = str_starts_with($etape, 'ferme');
    if ($canal === 'sms') {
        $quoi = $n > 1 ? $n . ' factures échues (' . rpMontant($total) . ')' : 'la facture ' . $nums . ' (' . rpMontant($total) . ')';
        $sms = $mag . ' : ' . ($ferme ? 'malgré nos rappels, ' . $quoi . ($n > 1 ? ' restent impayées.' : ' reste impayée.') : $quoi . ($n > 1 ? ' sont échues.' : ' est échue.'))
            . ' Merci de régler par virement' . ($iban !== '' ? ' (IBAN ' . $iban . ', communication : ' . $nums . ')' : ' (communication : ' . $nums . ')')
            . ' ou de nous appeler. Déjà payé ? Ne tenez pas compte de ce SMS.';
        if (mb_strlen($sms) > RP_SMS_MAX) {
            $sms = $mag . ' : ' . $quoi . ' à régler. Communication : ' . $nums . '. Déjà payé ? Ne tenez pas compte de ce SMS.';
        }
        return ['SMS', mb_substr($sms, 0, RP_SMS_MAX)];
    }
    $liste = implode("\n", array_map(static fn ($f) => '  • facture n° ' . $f['numero'] . ' du ' . rpDate($f['date']) . ', échue le ' . rpDate($f['echeance'])
        . ' : ' . rpMontant((float) $f['montant']), $F));
    $la = $n > 1 ? 'ces factures' : 'cette facture';
    $virement = 'Vous pouvez ' . ($n > 1 ? 'les' : 'la') . ' régler par virement' . ($iban !== '' ? ' sur notre compte ' . $iban . (trim((string) ($m['bic'] ?? '')) !== '' ? ' (BIC ' . trim((string) $m['bic']) . ')' : '') : '')
        . ', en indiquant en communication ' . ($n > 1 ? 'les numéros des factures' : 'le numéro de la facture') . ' (' . $nums . ').';
    $fin = "\n\nSi vous avez déjà payé, ne tenez pas compte de ce message. Pour toute question, il suffit de répondre à cet e-mail.\n\nBien à vous,\nL’équipe de " . $mag;
    $tete = "Bonjour,\n\n";
    $objetN = $n > 1 ? $n . ' factures échues' : 'facture n° ' . $nums;
    if ($etape === 'doux') {
        return ['Rappel : ' . $objetN, $tete . 'Sauf erreur de notre part, ' . ($n > 1 ? 'les factures ci-dessous ne sont' : 'la facture ci-dessous n’est') . ' pas encore réglée' . ($n > 1 ? 's' : '')
            . ' ; ' . ($n > 1 ? 'elles ont' : 'elle a') . ' peut-être échappé à votre attention.' . "\n\n" . $liste . "\n\nTotal échu : " . rpMontant($total) . "\n\n" . $virement . $fin];
    }
    if ($etape === 'rappel') {
        return ['Rappel de paiement : ' . $objetN, $tete . 'Nous n’avons pas encore reçu le paiement de ' . $la . ', échue' . ($n > 1 ? 's' : '') . ' depuis ' . $F[0]['jours'] . ' jours :'
            . "\n\n" . $liste . "\n\nTotal échu : " . rpMontant($total) . "\n\nNous vous remercions de bien vouloir procéder au paiement dans les meilleurs délais. " . $virement . $fin];
    }
    return ['Dernier rappel : ' . $objetN . ' impayée' . ($n > 1 ? 's' : ''), $tete . 'Malgré nos précédents rappels, ' . $la . ' reste' . ($n > 1 ? 'nt' : '') . ' impayée' . ($n > 1 ? 's' : '') . ' :'
        . "\n\n" . $liste . "\n\nTotal échu : " . rpMontant($total) . "\n\nNous vous demandons de procéder au paiement sans délai. " . $virement
        . ' Si un problème vous en empêche, contactez-nous : nous en parlerons.' . $fin];
}

/* --- le fil ----------------------------------------------------------------------------------------------------- */

/** Les pas d'un magasin, par entreprise : [client => [cle => ligne]]. */
function rpPas(string $shop, ?int $client = null): array
{
    $l = $client === null
        ? Db::rows('SELECT * FROM panel_rappel_suivi WHERE shop_id = ? ORDER BY id', [$shop])
        : Db::rows('SELECT * FROM panel_rappel_suivi WHERE shop_id = ? AND client_id = ? ORDER BY id', [$shop, $client]);
    $out = [];
    foreach ($l as $r) { $out[(int) $r['client_id']][(string) $r['cle']] = $r; }
    return $out;
}

/** Ajoute un pas, une fois (la clé est unique par magasin). Vrai s'il est nouveau. */
function rpAjouter(string $shop, int $client, int $ancre, string $cle, string $etape, string $canal, string $etat, string $a, string $objet, string $texte,
    ?array $info, ?int $prevu, int $now, ?string $raison = null): bool
{
    return Db::exec('INSERT IGNORE INTO panel_rappel_suivi (shop_id, client_id, ancre, cle, etape, canal, etat, a, objet, texte, info, raison, prevu_le, fait_le, cree_le, maj_le)'
        . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?)',
        [$shop, $client, $ancre, $cle, $etape, $canal, $etat, mb_substr($a, 0, 190), mb_substr($objet, 0, 255), $texte,
            $info !== null ? json_encode($info, JSON_UNESCAPED_UNICODE) : null, $raison !== null ? mb_substr($raison, 0, 255) : null,
            $prevu !== null ? oaSql($prevu) : null, oaSql($now), oaSql($now)]) > 0;
}

/** Ce qui attend encore (à valider, prévu, en échec) d'une entreprise passe à « annulé », avec sa raison. Rend le nombre. */
function rpAnnuler(string $shop, int $client, string $raison, int $now, bool $appelsAussi = true): int
{
    return Db::exec('UPDATE panel_rappel_suivi SET etat = ?, raison = ?, maj_le = ? WHERE shop_id = ? AND client_id = ? AND etat IN (?, ?, ?)'
        . ($appelsAussi ? '' : ' AND etape <> \'appeler\''),
        ['annule', mb_substr($raison, 0, 255), oaSql($now), $shop, $client, 'a_valider', 'prevu', 'echec']);
}

/** Les rappels envoyés d'une série (une ancre) : leurs pas distincts, du plus ancien au plus récent. */
function rpEnvoyes(array $pas, int $ancre): array
{
    $e = [];
    foreach ($pas as $p) {
        if ((int) $p['ancre'] === $ancre && $p['etat'] === 'envoye' && $p['etape'] !== 'appeler') { $e[$p['etape']] = $p; }
    }
    return array_values($e);
}

/**
 * Le plan d'un passage : pour chaque entreprise, le pas que le retard de sa plus vieille facture échue indique (s'il n'a
 * pas déjà été fait), l'appel après 3 rappels, et l'arrêt de ce qui n'a plus lieu d'être (payé, suspendu). Rend ce qui a
 * été ajouté et annulé. $E : rpEntreprises ; $m : la fiche du magasin ; $d : les délais.
 */
function rpPlanifier(string $shop, array $c, array $reg, array $E, array $d, array $m, int $now): array
{
    $r = ['rappels' => 0, 'appels' => 0, 'annules' => 0];
    $auj = date('Y-m-d', $now);
    $tous = rpPas($shop);
    $pauses = rpPauses($shop, $now);
    $vus = [];
    foreach ($E as $e) {
        $id = (int) $e['id'];
        $vus[$id] = true;
        if (!empty($e['illisible'])) { continue; }
        $pas = $tous[$id] ?? [];
        if (isset($pauses[$id][0])) {
            $r['annules'] += rpAnnuler($shop, $id, 'suspendu : ' . (RP_PAUSES[$pauses[$id][0]['raison']] ?? 'suspendu'), $now);
            continue;
        }
        $F = rpEchues($e, $pauses, $auj);
        $ancre = $F ? (int) $F[0]['id'] : 0;
        $etape = $F ? rpEtape((int) $F[0]['jours'], $d) : null;
        // Ce qui attend d'une autre série (une ancre payée ou suspendue) n'a plus lieu d'être.
        foreach ($pas as $p) {
            if (in_array($p['etat'], RP_ETATS_ATTENTE, true) && (int) $p['ancre'] !== $ancre) {
                $r['annules'] += Db::exec('UPDATE panel_rappel_suivi SET etat = ?, raison = ?, maj_le = ? WHERE id = ? AND etat IN (?, ?, ?)',
                    ['annule', 'facture payée ou suspendue', oaSql($now), (int) $p['id'], 'a_valider', 'prevu', 'echec']);
            }
        }
        if ($etape === null) { continue; }
        if (!$e['fiche']) { continue; }   // sans la fiche, on ne sait où écrire : au passage suivant
        $serie = 'c' . $id . ':f' . $ancre;
        $info = ['factures' => array_map(static fn ($f) => ['id' => (int) $f['id'], 'numero' => (string) $f['numero'], 'date' => $f['date'], 'echeance' => $f['echeance'],
            'montant' => (float) $f['montant'], 'jours' => (int) $f['jours']], $F),
            'total' => round(array_sum(array_map(static fn ($f) => (float) $f['montant'], $F)), 2), 'jours' => (int) $F[0]['jours'], 'nom' => (string) $e['nom']];
        $fait = array_filter($pas, static fn ($p) => str_starts_with((string) $p['cle'], $serie . ':' . $etape . ':'));
        if (!$fait) {
            $canaux = [];
            if (str_starts_with($etape, 'ferme')) {
                if ($e['email'] !== null) { $canaux['email'] = $e['email']; }
                if ($e['tel'] !== null) { $canaux['sms'] = $e['tel']; }
            } elseif ($e['email'] !== null) { $canaux['email'] = $e['email']; }
            elseif ($e['tel'] !== null) { $canaux['sms'] = $e['tel']; }
            if ($canaux) {
                // Le pas nouveau remplace ce qui attendait encore de l'entreprise (on ne rattrape pas les pas d'avant).
                $r['annules'] += rpAnnuler($shop, $id, 'remplacé par le rappel suivant', $now, false);
                $seul = $reg['mode'] >= 2;
                foreach ($canaux as $canal => $a) {
                    [$ob, $tx] = rpTexte($etape, $canal, $F, $m, (string) ($c['nom'] ?? ''));
                    if (rpAjouter($shop, $id, $ancre, $serie . ':' . $etape . ':' . $canal, $etape, $canal, $seul ? 'prevu' : 'a_valider', $a, $ob, $tx, $info,
                        $seul ? oaProchaineFenetre($now) : null, $now)) { $r['rappels']++; }
                }
            } elseif (!isset($pas[$serie . ':appeler'])) {
                // Ni e-mail ni téléphone : le magasin appelle, et complète la fiche.
                if (rpAjouter($shop, $id, $ancre, $serie . ':appeler', 'appeler', '', 'a_valider', '', 'Appeler ' . $e['nom'],
                    'Appeler ' . $e['nom'] . ' : ' . count($F) . ' facture' . (count($F) > 1 ? 's' : '') . ' échue' . (count($F) > 1 ? 's' : '') . ' (' . rpMontant($info['total']) . '), ni e-mail ni téléphone dans sa fiche.',
                    $info + ['completer' => true], null, $now, 'ni e-mail ni téléphone : compléter la fiche')) { $r['appels']++; }
                continue;
            }
            $pas = rpPas($shop, $id)[$id] ?? [];
        }
        // Après 3 rappels envoyés dans la série, sans paiement : le magasin appelle (les rappels continuent).
        $envoyes = rpEnvoyes($pas, $ancre);
        if (count($envoyes) >= RP_APPEL_APRES && !isset($pas[$serie . ':appeler'])) {
            $tel = $e['tel'] !== null && function_exists('smsLisible') ? smsLisible($e['tel']) : null;
            if (rpAjouter($shop, $id, $ancre, $serie . ':appeler', 'appeler', '', 'a_valider', (string) ($e['tel'] ?? ''), 'Appeler ' . $e['nom'],
                'Appeler ' . $e['nom'] . ($tel !== null ? ' au ' . $tel : '') . ' : ' . count($envoyes) . ' rappels, pas de paiement (' . rpMontant($info['total']) . ' échus).',
                $info, null, $now)) { $r['appels']++; }
        }
    }
    // Une entreprise qui n'est plus dans les impayés : tout est payé (ou crédité) ; ce qui attendait s'arrête.
    foreach ($tous as $id => $pas) {
        if (isset($vus[$id])) { continue; }
        foreach ($pas as $p) {
            if (in_array($p['etat'], RP_ETATS_ATTENTE, true)) { $r['annules'] += rpAnnuler($shop, (int) $id, 'payé : plus rien d’impayé', $now); break; }
        }
    }
    return $r;
}

/* --- envoyer un pas --------------------------------------------------------------------------------------------- */

/** Envoie un pas (déjà passé à « envoi ») : l'e-mail depuis la boîte du magasin, ou le SMS. Rend null, ou l'erreur. */
function rpPartir(string $shop, array $c, array $p, string $objet, string $texte): ?string
{
    $info = json_decode((string) ($p['info'] ?? ''), true) ?: [];
    try {
        if ($p['canal'] === 'sms') {
            $s = smsPartir((string) $p['a'], mb_substr($texte, 0, RP_SMS_MAX));
            return $s['ok'] ? null : (string) $s['erreur'];
        }
        bmEnvoyer($shop, $c, [['nom' => (string) ($info['nom'] ?? ''), 'adresse' => (string) $p['a']]], [], $objet, $texte, []);
        return null;
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

/** Un pas passe à « envoi » (deux horloges, deux clics : un seul envoi), part, puis est noté envoyé ou en échec. */
function rpEnvoyerPas(string $shop, array $c, array $p, int $now, ?string $objet = null, ?string $texte = null, array $depuis = ['prevu']): string
{
    $ph = implode(',', array_fill(0, count($depuis), '?'));
    if (!Db::exec('UPDATE panel_rappel_suivi SET etat = ?, maj_le = ? WHERE id = ? AND shop_id = ? AND etat IN (' . $ph . ')', array_merge(['envoi', oaSql($now), (int) $p['id'], $shop], $depuis))) { return 'déjà'; }
    $objet = $objet ?? (string) $p['objet']; $texte = $texte ?? (string) $p['texte'];
    $err = rpPartir($shop, $c, $p, $objet, $texte);
    Db::exec('UPDATE panel_rappel_suivi SET etat = ?, objet = ?, texte = ?, raison = ?, fait_le = ?, maj_le = ? WHERE id = ?',
        [$err === null ? 'envoye' : 'echec', mb_substr($objet, 0, 255), $texte, $err !== null ? mb_substr($err, 0, 255) : null, $err === null ? oaSql($now) : null, oaSql($now), (int) $p['id']]);
    return $err === null ? 'envoyé' : 'erreur';
}

/**
 * Ce qui part seul (« Relance seul ») : dans la fenêtre, l'heure venue, juste après une lecture de TF Buddy (rpTourner
 * planifie d'abord : un pas dont la facture est payée est déjà annulé). Un envoi en retard de plus de 3 jours ne part plus.
 */
function rpEnvoyerDus(string $shop, array $c, array $reg, int $now): array
{
    $r = [];
    if (!oaFenetre($now)) { return ['hors fenêtre' => date('H:i', $now)]; }
    foreach (Db::rows('SELECT * FROM panel_rappel_suivi WHERE shop_id = ? AND etat = ? AND prevu_le <= ? ORDER BY prevu_le, id LIMIT ' . RP_PAR_PASSAGE, [$shop, 'prevu', oaSql($now)]) as $p) {
        if ($reg['mode'] < 2) {
            Db::exec('UPDATE panel_rappel_suivi SET etat = ?, maj_le = ? WHERE id = ? AND etat = ?', ['a_valider', oaSql($now), (int) $p['id'], 'prevu']);
            $r[$p['cle']] = 'mode « ' . RP_MODES[$reg['mode']] . ' »';
            continue;
        }
        if ((int) oaT($p['prevu_le']) < $now - RP_RETARD_MAX * 86400) {
            Db::exec('UPDATE panel_rappel_suivi SET etat = ?, raison = ?, maj_le = ? WHERE id = ? AND etat = ?', ['annule', 'trop tard : le rappel suivant prendra le relais', oaSql($now), (int) $p['id'], 'prevu']);
            $r[$p['cle']] = 'trop tard';
            continue;
        }
        $r[$p['cle']] = rpEnvoyerPas($shop, $c, $p, $now);
    }
    return $r;
}

/* --- l'horloge -------------------------------------------------------------------------------------------------- */

/**
 * Un passage pour un magasin : une lecture de TF Buddy par heure au plus ; le plan, puis ce qui part seul. $E : les
 * entreprises déjà lues (tests) ; $d : les délais (tests).
 */
function rpTourner(string $shop, array $c, ?int $now = null, ?array $E = null, ?array $d = null, ?array $m = null): array
{
    $now = $now ?? rpMaintenant();
    $reg = rpReglage($shop);
    if ($reg['mode'] <= 0) { return ['éteint' => true]; }
    if ($E === null && $reg['lu_le'] !== null && (int) oaT($reg['lu_le']) > $now - RP_LECTURE) { return ['lu à' => substr($reg['lu_le'], 11, 5)]; }
    $E ??= rpEntreprises((int) $shop);
    if ($E === null) { return ['erreur' => 'les factures impayées ne se lisent pas dans TF Buddy']; }
    Db::exec('UPDATE panel_rappel_agent SET lu_le = ?, maj_le = ? WHERE shop_id = ?', [oaSql($now), oaSql($now), $shop]);
    $d ??= rpDelais();
    $m ??= rpMagasin((int) $shop);
    $r = ['plan' => rpPlanifier($shop, $c, $reg, $E, $d, $m, $now)];
    $r['envois'] = rpEnvoyerDus($shop, $c, rpReglage($shop), $now);
    return $r;
}

/** La fiche du magasin pour les textes (nom, IBAN, BIC), par la liste blanche de doc_magasin.php ; [] sans elle. */
function rpMagasin(int $shop): array
{
    if (!function_exists('dmMagasin')) { return []; }
    try { return dmMagasin($shop); } catch (Throwable $e) { return []; }
}

/** L'horloge de la boîte (bmCron) : l'allumage par défaut, puis chaque magasin dont le Directeur financier est allumé. */
function rpHorloge(): array
{
    rpTables();
    $rapport = [];
    if (function_exists('accesMagasins')) {
        try {
            $a = rpAllumerReseau(array_keys(accesMagasins()), static fn (string $s) => bmCompte($s), rpMaintenant());
            if ($a) { $rapport['allumés par défaut'] = implode(', ', $a); }
        } catch (Throwable $e) { $rapport['allumage par défaut'] = 'erreur : ' . $e->getMessage(); }
    }
    foreach (Db::rows('SELECT shop_id FROM panel_rappel_agent WHERE mode > 0') as $x) {
        $shop = (string) $x['shop_id'];
        $c = bmCompte($shop);
        if ($c === null) { $rapport[$shop] = 'boîte non reliée'; continue; }
        try { $rapport[$shop] = rpTourner($shop, $c); }
        catch (Throwable $e) { $rapport[$shop] = 'erreur : ' . $e->getMessage(); }
    }
    return $rapport;
}

/* --- ce que l'écran lit ----------------------------------------------------------------------------------------- */

/** Le portrait du poste à son humeur, en data URL, ou null. */
function rpPortrait(int $h): ?string
{
    $f = (function_exists('depotRacine') ? depotRacine() : dirname(__DIR__, 2)) . '/trooper/public/trooper/metiers/' . RP_POSTE['fichier'] . RP_HUMEURS[max(1, min(5, $h))] . '.svg';
    return is_file($f) ? 'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents($f)) : null;
}

/**
 * Ce que dit la colonne Suivi d'une entreprise : [texte, sous-texte, ton : ac (à vous) | gr (prévu, rien à faire)].
 * $F : ses factures échues à rappeler ; $pause : sa suspension (ou null).
 */
function rpSuiviEntreprise(array $F, array $pas, ?array $pause, array $reg, array $d, int $now): array
{
    $att = static fn (string $etat, bool $appel = false) => array_values(array_filter($pas, static fn ($p) => $p['etat'] === $etat && ($p['etape'] === 'appeler') === $appel));
    $canaux = static fn (array $L) => implode(' + ', array_map(static fn ($p) => $p['canal'] === 'sms' ? 'SMS' : 'e-mail', $L));
    $fait = array_values(array_filter($pas, static fn ($p) => $p['etat'] === 'envoye' && $p['etape'] !== 'appeler'));
    $dernier = $fait ? $fait[count($fait) - 1] : null;
    $deja = $dernier !== null ? rpEtapeNom($dernier['etape']) . ' envoyé ' . oaQuand((int) oaT($dernier['fait_le']), $now) : '';
    $echu = $F ? 'échue' . (count($F) > 1 ? 's' : '') . ' depuis ' . $F[0]['jours'] . ' jour' . ($F[0]['jours'] > 1 ? 's' : '') : '';
    if ($pause !== null) {
        return ['suspendu', (RP_PAUSES[$pause['raison']] ?? 'suspendu') . ($pause['jusquau'] !== null ? ' · jusqu’au ' . substr(rpDate($pause['jusquau']), 0, 5) : ''), 'gr'];
    }
    if ($e = $att('echec')) { return ['échec : ' . $canaux([$e[0]]), mb_substr((string) $e[0]['raison'], 0, 60), 'ac']; }
    $v = $att('a_valider');
    $ap = $att('a_valider', true);
    // L'appel attendu passe devant : c'est le geste le plus fort ; le rappel qui attend aussi est dit dessous.
    if ($v && $ap) { return ['à appeler', implode(' · ', array_filter([rpEtapeNom($v[0]['etape']) . ' à valider', $echu])), 'ac']; }
    if ($e = $v) {
        return [rpEtapeNom($e[0]['etape']) . ' à valider', implode(' · ', array_filter([$echu, $deja])), 'ac'];
    }
    if ($e = $ap) {
        $i = json_decode((string) ($e[0]['info'] ?? ''), true) ?: [];
        return ['à appeler', !empty($i['completer']) ? 'ni e-mail ni téléphone · compléter la fiche' : count($fait) . ' rappels sans paiement' . ($dernier !== null ? ' · ' . $canaux(array_filter($fait, static fn ($p) => $p['etape'] === $dernier['etape'])) . ' ' . oaQuand((int) oaT($dernier['fait_le']), $now) : ''), 'ac'];
    }
    if ($e = $att('prevu')) { return [rpEtapeNom($e[0]['etape']) . ' ' . oaJourCourt(oaProchaineFenetre(max($now, (int) oaT($e[0]['prevu_le'])))), $deja, 'gr']; }
    if (!$F) { return ['—', 'rien d’échu', 'gr']; }
    if ($reg['mode'] > 0) {
        $prochain = rpJourSuivant(rpEtape((int) $F[0]['jours'], $d), $d);
        $le = strtotime($F[0]['echeance'] . ' 12:00:00') + $prochain * 86400;
        $quoi = rpEtapeNom(rpEtape($prochain, $d) ?? 'doux');
        return [$quoi . ' le ' . date('d/m', $le), $deja !== '' ? $deja : $echu, 'gr'];
    }
    return [$deja !== '' ? $deja : '—', $echu, 'gr'];
}

/**
 * Les chiffres et le suivi : ce que la bande, le rapport de l'agent et le siège lisent. $E : les entreprises lues (null :
 * illisibles). Rien ne se planifie ici.
 */
function rpEtat(string $shop, ?array $E, array $reg, array $d, int $now): array
{
    $tous = rpPas($shop);
    $pauses = rpPauses($shop, $now);
    $auj = date('Y-m-d', $now);
    $suivi = []; $attend = [];
    $ch = ['aValider' => 0, 'prevus' => 0, 'aAppeler' => 0, 'envoyes7' => 0, 'echues' => ['n' => 0, 'montant' => 0.0, 'entreprises' => 0],
        'payes30' => ['n' => 0, 'montant' => 0.0], 'sansRappel' => 0, 'suspendues' => 0];
    $vieux = false;
    $impayees = []; $illisibles = [];
    foreach ($E ?? [] as $e) {
        $id = (int) $e['id'];
        foreach ($e['factures'] as $f) { $impayees[(int) $f['id']] = true; }
        $pas = $tous[$id] ?? [];
        $F = rpEchues($e, $pauses, $auj);
        $pause = $pauses[$id][0] ?? null;
        if ($pause !== null) { $ch['suspendues']++; }
        if (!empty($e['illisible'])) { $illisibles[$id] = true; $suivi[(string) $id] = ['texte' => 'pas lu', 'sous' => 'ses factures ne se lisent pas dans TF Buddy', 'ton' => 'gr']; continue; }
        $s = rpSuiviEntreprise($pause !== null ? [] : $F, $pas, $pause, $reg, $d, $now);
        $suivi[(string) $id] = ['texte' => $s[0], 'sous' => $s[1], 'ton' => $s[2]];
        if ($F && $pause === null) {
            $ch['echues']['entreprises']++;
            $ch['echues']['n'] += count($F);
            $ch['echues']['montant'] += array_sum(array_map(static fn ($f) => (float) $f['montant'], $F));
            // Le point de contrôle du siège : une facture échue depuis le rappel doux ou plus, sans rappel envoyé dans sa série.
            if ($F[0]['jours'] >= $d['doux'] && !rpEnvoyes($pas, (int) $F[0]['id'])) { $ch['sansRappel']++; }
        }
        $at = array_filter($pas, static fn ($p) => in_array($p['etat'], ['a_valider', 'echec'], true));
        if (array_filter($at, static fn ($p) => $p['etape'] !== 'appeler')) { $ch['aValider']++; }
        if (array_filter($at, static fn ($p) => $p['etape'] === 'appeler')) { $ch['aAppeler']++; }
        if (array_filter($pas, static fn ($p) => $p['etat'] === 'prevu')) { $ch['prevus']++; }
        $depuis = null;
        foreach ($at as $p) { $t = (int) oaT($p['cree_le']); $depuis = $depuis === null ? $t : min($depuis, $t); if ($t < $now - 86400) { $vieux = true; } }
        if ($s[2] === 'ac') {
            $attend[] = ['client' => $id, 'nom' => (string) $e['nom'], 'suivi' => $s[0], 'detail' => $s[1], 'depuis' => $depuis !== null ? date('c', $depuis) : null,
                'echu' => round(array_sum(array_map(static fn ($f) => (float) $f['montant'], $F)), 2)];
        }
    }
    // Les rappels envoyés sur 7 jours, et les factures rappelées puis payées (ou créditées) sur 30 jours.
    $payees = [];
    foreach ($tous as $cid => $pas) {
        foreach ($pas as $p) {
            if ($p['etat'] !== 'envoye' || $p['etape'] === 'appeler') { continue; }
            $t = (int) oaT($p['fait_le']);
            if ($t >= $now - 7 * 86400) { $ch['envoyes7']++; }
            if ($E === null || isset($illisibles[$cid]) || $t < $now - 30 * 86400) { continue; }
            foreach ((json_decode((string) ($p['info'] ?? ''), true) ?: [])['factures'] ?? [] as $f) {
                if (!isset($impayees[(int) ($f['id'] ?? 0)])) { $payees[(int) $f['id']] = (float) ($f['montant'] ?? 0); }
            }
        }
    }
    $ch['payes30'] = $E === null ? null : ['n' => count($payees), 'montant' => round(array_sum($payees), 2)];
    $ch['echues']['montant'] = round($ch['echues']['montant'], 2);
    usort($attend, static fn ($a, $b) => strcmp((string) $a['depuis'], (string) $b['depuis']));
    // L'humeur suit les faits : content quand rien n'est échu ou que les rappels rapportent ; moins content quand il faut
    // appeler ; un cran de moins si quelque chose attend le magasin depuis plus d'un jour ; neutre éteint.
    $h = $E === null ? 3 : ($ch['echues']['n'] === 0 ? 2 : (($ch['payes30']['n'] ?? 0) >= 3 && $ch['aAppeler'] === 0 ? 2 : ($ch['aAppeler'] > 0 ? 4 : 3)));
    if ($vieux) { $h = min(5, $h + 1); }
    if ($reg['mode'] === 0) { $h = 3; }
    return ['humeur' => $h, 'chiffres' => $ch, 'suivi' => $suivi, 'attend' => $attend];
}

/**
 * GET /rappels-suivi : le poste et son humeur, le mode, les délais du réseau, les chiffres, le suivi de chaque entreprise.
 * Avec la boîte ($c) et le poste allumé, l'écran planifie d'abord (rien ne part) : un rappel dû est « à valider » sans
 * attendre l'horloge.
 */
function rpLire(string $shop, ?int $now = null, ?array $c = null, ?array $E = null, ?array $d = null, ?array $m = null): array
{
    $now = $now ?? rpMaintenant();
    $reg = rpReglage($shop);
    $E ??= rpEntreprises((int) $shop);
    $d ??= rpDelais();
    if ($c !== null && $reg['mode'] > 0 && $E !== null) { rpPlanifier($shop, $c, $reg, $E, $d, $m ?? rpMagasin((int) $shop), $now); }
    $et = rpEtat($shop, $E, $reg, $d, $now);
    $hor = function_exists('setting') ? setting('boiteHorloge', null) : null;
    return ['poste' => RP_POSTE['nom'], 'code' => RP_POSTE['code'], 'humeur' => $et['humeur'], 'portrait' => rpPortrait($et['humeur']),
        'mode' => $reg['mode'], 'modes' => RP_MODES, 'depuis' => $reg['depuis'] ? date('c', (int) oaT($reg['depuis'])) : null,
        'delais' => ['doux' => $d['doux'], 'rappel' => $d['rappel'], 'puis' => $d['puis'], 'source' => $d['source'] ?? 'defaut'],
        'sms' => function_exists('smsFournisseur') && smsFournisseur() !== null, 'horloge' => is_array($hor) ? ($hor['le'] ?? null) : null,
        'entreprisesLues' => $E !== null, 'chiffres' => $et['chiffres'], 'suivi' => (object) $et['suivi'], 'moments' => rpMoments($d),
        'regles' => ['heures' => [OA_HEURE_DEBUT, OA_HEURE_FIN], 'dimanche' => false, 'retardMax' => RP_RETARD_MAX, 'appelApres' => RP_APPEL_APRES,
            'jamaisSeul' => 'une remise, un échéancier, une note de crédit', 'pauses' => RP_PAUSES]];
}

/** Les moments, tels que la fenêtre Réglages les montre (les délais du réseau). */
function rpMoments(array $d): array
{
    return [
        ['quand' => $d['doux'] . ' jours après l’échéance', 'quoi' => 'rappel doux : la facture a peut-être échappé au client', 'par' => 'e-mail', 'seul' => 'relance'],
        ['quand' => $d['rappel'] . ' jours après l’échéance', 'quoi' => 'rappel : le paiement est attendu, les factures et l’IBAN rappelés', 'par' => 'e-mail', 'seul' => 'relance'],
        ['quand' => 'ensuite, tous les ' . $d['puis'] . ' jours', 'quoi' => 'rappel ferme, le total échu', 'par' => 'e-mail + SMS', 'seul' => 'relance'],
        ['quand' => 'après ' . RP_APPEL_APRES . ' rappels sans paiement', 'quoi' => 'vous demande d’appeler le client (les rappels continuent)', 'par' => '—', 'seul' => ''],
        ['quand' => 'la facture est payée ou créditée', 'quoi' => 'il s’arrête, et le note dans son rapport', 'par' => '—', 'seul' => ''],
    ];
}

/**
 * GET /reseau/rappels-paiement (au siège seulement : « /reseau » n'est pas dans ACCES_FRANCHISE) : ce que Troop, le
 * Directeur financier, lit pour « où en sont les impayés des magasins ? ». Chaque magasin qui a déjà eu le poste : le
 * mode, les chiffres et l'humeur de la bande (le même calcul, sans la boîte : rien ne se planifie, rien ne part), et les
 * entreprises qui attendent le magasin (leur nom, ce qui attend, depuis quand, l'échu). Ni e-mail, ni téléphone, ni texte.
 */
function rpReseau(?int $now = null, ?callable $entreprises = null): array
{
    rpTables();
    $now = $now ?? rpMaintenant();
    $d = rpDelais();
    $entreprises ??= static fn (int $s) => rpEntreprises($s, false);
    $magasins = [];
    $tot = ['allumes' => 0, 'aValider' => 0, 'aAppeler' => 0, 'envoyes7' => 0, 'echues' => 0, 'echuesMontant' => 0.0, 'payes30' => 0, 'payes30Montant' => 0.0,
        'sansRappel' => 0, 'attendentDepuisPlusDUnJour' => 0];
    foreach (Db::rows('SELECT shop_id FROM panel_rappel_agent ORDER BY CAST(shop_id AS UNSIGNED), shop_id') as $x) {
        $shop = (string) $x['shop_id'];
        $reg = rpReglage($shop);
        $E = $entreprises((int) $shop);
        $et = rpEtat($shop, $E, $reg, $d, $now);
        $ch = $et['chiffres'];
        if ($reg['mode'] > 0) { $tot['allumes']++; }
        foreach (['aValider', 'aAppeler', 'envoyes7', 'sansRappel'] as $k) { $tot[$k] += (int) $ch[$k]; }
        $tot['echues'] += $ch['echues']['n']; $tot['echuesMontant'] += $ch['echues']['montant'];
        if ($ch['payes30'] !== null) { $tot['payes30'] += $ch['payes30']['n']; $tot['payes30Montant'] += $ch['payes30']['montant']; }
        foreach ($et['attend'] as $a) { if ($a['depuis'] !== null && strtotime($a['depuis']) < $now - 86400) { $tot['attendentDepuisPlusDUnJour']++; } }
        $magasins[] = ['shop' => $shop, 'magasin' => function_exists('accesNomMagasin') ? accesNomMagasin($shop) : 'Magasin ' . $shop,
            'mode' => $reg['mode'], 'modeNom' => RP_MODES[$reg['mode']] ?? '', 'depuis' => $reg['depuis'] ? date('c', (int) oaT($reg['depuis'])) : null,
            'boiteReliee' => function_exists('bmCompte') && bmCompte($shop) !== null, 'entreprisesLues' => $E !== null,
            'humeur' => $et['humeur'], 'humeurNom' => RP_HUMEUR_NOMS[$et['humeur']] ?? '', 'chiffres' => $ch, 'attendLeMagasin' => $et['attend']];
    }
    $tot['echuesMontant'] = round($tot['echuesMontant'], 2); $tot['payes30Montant'] = round($tot['payes30Montant'], 2);
    $hor = function_exists('setting') ? setting('boiteHorloge', null) : null;
    return ['poste' => RP_POSTE['nom'], 'code' => RP_POSTE['code'], 'le' => date('c', $now), 'horloge' => is_array($hor) ? ($hor['le'] ?? null) : null,
        'delais' => ['doux' => $d['doux'], 'rappel' => $d['rappel'], 'puis' => $d['puis'], 'source' => $d['source']],
        'reseau' => $tot, 'magasins' => $magasins,
        'regles' => ['appelApres' => RP_APPEL_APRES, 'heures' => [OA_HEURE_DEBUT, OA_HEURE_FIN], 'jamaisSeul' => 'une remise, un échéancier, une note de crédit',
            'sansRappel' => 'entreprises dont la plus vieille facture échue a passé le rappel doux sans rappel envoyé']];
}

/* --- dans l'Assistant IA ------------------------------------------------------------------------------------------
 * Le Directeur financier de la rangée des agents (src/assistant_agents.php) est le même poste : ses « à faire » commencent
 * par ce qui attend le magasin dans Factures, et son rapport (src/assistant_rapports.php, agrFinancier) lit rpLire sans
 * la boîte : rien ne se planifie, rien ne part. */

/** Les « à faire » des rappels, en tête de ceux du Directeur financier : rien pour un magasin qui ne l'a jamais allumé ou l'a éteint. */
function rpAFaire(int $shop, ?int $now = null, ?array $E = null, ?array $d = null): array
{
    try {
        rpTables();
        $s = (string) $shop;
        if (Db::row('SELECT shop_id FROM panel_rappel_agent WHERE shop_id = ?', [$s]) === null) { return []; }
        $reg = rpReglage($s);
        if ($reg['mode'] === 0) { return []; }
        $E ??= rpEntreprises($shop, false);
        if ($E === null) { return []; }
        $ch = rpEtat($s, $E, $reg, $d ?? rpDelais(), $now ?? rpMaintenant())['chiffres'];
        $n = static fn (int $k) => $k . ' entreprise' . ($k > 1 ? 's' : '');
        $out = [];
        if ($ch['aValider'] > 0) {
            $out[] = ['faire' => 'Valider les rappels de paiement', 'raison' => $n($ch['aValider']) . ' : le rappel est écrit, il attend votre accord',
                'vue' => 'factures:emises:impayes', 'bouton' => 'Ouvrir les impayés'];
        }
        if ($ch['aAppeler'] > 0) {
            $out[] = ['faire' => $ch['aAppeler'] > 1 ? 'Appeler les entreprises' : 'Appeler l’entreprise', 'raison' => $n($ch['aAppeler']) . ' : rappels sans paiement, ou pas de contact dans la fiche',
                'vue' => 'factures:emises:impayes', 'bouton' => 'Ouvrir les impayés'];
        }
        return $out;
    } catch (Throwable $e) {
        error_log('rappels de paiement, à-faire de l’assistant : ' . $e->getMessage());
        return [];
    }
}

/** L'outil du modèle de l'Assistant IA : les impayés des entreprises et leurs rappels, en lecture (ajouté à la FIN d'amOutils). */
function rpOutils(): array
{
    return [[
        'name' => 'impayes_clients',
        'description' => 'Les factures impayées des entreprises clientes du magasin (B2B) et leurs rappels de paiement par le Directeur financier dans Les chiffres › Factures › Émises : '
            . 'combien d\'entreprises et de factures sont échues, pour quel montant ; ce qui attend le franchisé (un rappel écrit à valider, une entreprise à appeler) ; '
            . 'les rappels envoyés sur 7 jours, les factures payées après un rappel sur 30 jours ; les entreprises une à une (échu, à échoir, où en est le rappel). '
            . 'À appeler pour « où en sont mes impayés ? », « qui me doit de l\'argent ? », « qui dois-je appeler ? ». '
            . 'En lecture : rien ne part ; valider, envoyer, suspendre et appeler se font dans Factures.',
        'input_schema' => ['type' => 'object', 'properties' => new stdClass()],
    ]];
}

/** Exécute `impayes_clients` ; null pour un autre outil. $E et $d : des doublures dans les tests. */
function rpOutil(string $nom, array $in, int $sid, ?int $now = null, ?array $E = null, ?array $d = null): ?array
{
    if ($nom !== 'impayes_clients') { return null; }
    unset($in);
    rpTables();
    $now = $now ?? rpMaintenant();
    $s = (string) $sid;
    $E ??= rpEntreprises($sid, false);
    if ($E === null) { return ['erreur' => 'Les factures impayées ne se lisent pas pour le moment dans TF Buddy.']; }
    $reg = rpReglage($s);
    $d ??= rpDelais();
    $et = rpEtat($s, $E, $reg, $d, $now);
    $auj = date('Y-m-d', $now);
    $ch = $et['chiffres'];
    $lignes = []; $aPayer = 0.0; $nf = 0;
    foreach ($E as $e) {
        if (!empty($e['illisible'])) { $lignes[] = ['entreprise' => (string) $e['nom'], 'suivi' => 'ses factures ne se lisent pas dans TF Buddy']; continue; }
        $tot = array_sum(array_map(static fn ($f) => (float) $f['montant'], $e['factures']));
        $F = rpEchues($e, [], $auj);
        $echu = array_sum(array_map(static fn ($f) => (float) $f['montant'], $F));
        $aPayer += $tot; $nf += count($e['factures']);
        $sv = $et['suivi'][(string) $e['id']] ?? null;
        $lignes[] = ['entreprise' => (string) $e['nom'], 'factures' => count($e['factures']), 'aPayer' => round($tot, 2), 'echu' => round($echu, 2),
            'aEchoir' => round($tot - $echu, 2), 'echueDepuisJours' => $F ? (int) $F[0]['jours'] : null,
            'suivi' => $sv !== null ? trim($sv['texte'] . ($sv['sous'] !== '' ? ' · ' . $sv['sous'] : '')) : null, 'attendLeMagasin' => ($sv['ton'] ?? '') === 'ac'];
    }
    usort($lignes, static fn ($a, $b) => [-($a['echu'] ?? 0), -($a['aPayer'] ?? 0)] <=> [-($b['echu'] ?? 0), -($b['aPayer'] ?? 0)]);
    return ['impayes' => ['entreprises' => count($E), 'factures' => $nf, 'aPayer' => round($aPayer, 2), 'echu' => (float) $ch['echues']['montant'],
            'facturesEchues' => (int) $ch['echues']['n'], 'entreprisesEchues' => (int) $ch['echues']['entreprises'], 'suspendues' => (int) $ch['suspendues']],
        'rappelsParLeDirecteurFinancier' => !$reg['connu'] ? 'jamais allumé dans ce magasin' : (RP_MODES[$reg['mode']] ?? ''),
        'delaisDuReseau' => ['rappelDoux' => $d['doux'] . ' jours après l’échéance', 'rappel' => $d['rappel'] . ' jours', 'ensuite' => 'e-mail + SMS tous les ' . $d['puis'] . ' jours',
            'appelApres' => RP_APPEL_APRES . ' rappels sans paiement'],
        'attendLeMagasin' => ['rappelsAValider' => (int) $ch['aValider'], 'entreprisesAAppeler' => (int) $ch['aAppeler']],
        'rappelsEnvoyes7Jours' => (int) $ch['envoyes7'],
        'payesApresRappel30Jours' => $ch['payes30'],
        'entreprisesUneAUne' => array_slice($lignes, 0, 15),
        'ouAgir' => 'Les chiffres › Factures › Émises › Impayés des entreprises'];
}

/* --- le fil d'une entreprise ------------------------------------------------------------------------------------ */

/** Une ligne du fil, pour l'écran. */
function rpPasEcran(array $p): array
{
    $i = json_decode((string) ($p['info'] ?? ''), true) ?: [];
    $iso = static fn ($v) => $v ? date('c', (int) oaT((string) $v)) : null;
    return ['id' => (int) $p['id'], 'etape' => $p['etape'], 'nom' => rpEtapeNom((string) $p['etape']), 'canal' => $p['canal'], 'etat' => $p['etat'], 'a' => $p['a'],
        'objet' => $p['objet'], 'texte' => $p['texte'], 'raison' => $p['raison'], 'prevu' => $iso($p['prevu_le']), 'fait' => $iso($p['fait_le']), 'cree' => $iso($p['cree_le']),
        'factures' => array_map(static fn ($f) => ['id' => (int) ($f['id'] ?? 0), 'numero' => (string) ($f['numero'] ?? '')], (array) ($i['factures'] ?? [])),
        'total' => isset($i['total']) ? (float) $i['total'] : null, 'completer' => !empty($i['completer'])];
}

/** GET /rappels-suivi/fil?client= : le fil d'une entreprise du magasin, ses suspensions et ce qui l'attend. */
function rpFil(string $shop, int $client, ?int $now = null): array
{
    $now = $now ?? rpMaintenant();
    if ($client <= 0) { return bmErreur(422, 'L’entreprise est attendue.'); }
    $pas = rpPas($shop, $client)[$client] ?? [];
    $L = array_map('rpPasEcran', array_values($pas));
    usort($L, static fn ($a, $b) => strcmp((string) ($b['fait'] ?? $b['cree']), (string) ($a['fait'] ?? $a['cree'])));
    $P = [];
    foreach (rpPauses($shop, $now)[$client] ?? [] as $f => $p) { $P[] = ['facture' => $f ?: null, 'raison' => $p['raison'], 'nom' => RP_PAUSES[$p['raison']] ?? $p['raison'], 'jusquau' => $p['jusquau']]; }
    return ['client' => $client, 'mode' => rpReglage($shop)['mode'], 'fil' => $L, 'pauses' => $P,
        'attend' => array_values(array_filter($L, static fn ($p) => in_array($p['etat'], ['a_valider', 'echec'], true)))];
}

/* --- ce que le magasin fait ------------------------------------------------------------------------------------- */

/** POST /rappels-suivi : le mode ; envoyer, écarter, « appelé », suspendre, lever. */
function rpEcrire(string $shop, array $c, array $b, ?int $now = null): array
{
    $now = $now ?? rpMaintenant();
    $a = (string) ($b['action'] ?? '');
    if ($a === '' && array_key_exists('mode', $b)) {
        $mode = (int) $b['mode'];
        if (!isset(RP_MODES[$mode])) { return bmErreur(422, 'Ce mode n’existe pas.'); }
        rpModePoser($shop, $mode, $now);
        return ['ok' => true] + rpLire($shop, $now, $c);
    }
    if ($a === 'suspendre' || $a === 'lever') { return rpSuspendre($shop, $b, $a === 'suspendre', $now); }
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array) ($b['ids'] ?? [])), static fn ($i) => $i > 0))), 0, 6);
    if (!$ids) { return bmErreur(422, 'Rien de désigné.'); }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $L = Db::rows('SELECT * FROM panel_rappel_suivi WHERE shop_id = ? AND id IN (' . $ph . ') ORDER BY id', array_merge([$shop], $ids));
    if (count($L) !== count($ids)) { return bmErreur(404, 'Ce rappel n’est pas un rappel de ce magasin.'); }
    $client = (int) $L[0]['client_id'];
    foreach ($L as $p) { if ((int) $p['client_id'] !== $client) { return bmErreur(422, 'Une entreprise à la fois.'); } }
    if ($a === 'envoyer') {
        $textes = is_array($b['textes'] ?? null) ? $b['textes'] : [];
        $res = [];
        foreach ($L as $p) {
            if (!in_array($p['etat'], RP_ETATS_ATTENTE, true) || $p['etape'] === 'appeler') { return bmErreur(409, 'Déjà parti, ou plus à envoyer.'); }
        }
        foreach ($L as $p) {
            $t = is_array($textes[(string) $p['id']] ?? null) ? $textes[(string) $p['id']] : [];
            $objet = isset($t['objet']) ? trim(mb_substr((string) $t['objet'], 0, 250)) : null;
            $texte = isset($t['texte']) ? rtrim(mb_substr((string) $t['texte'], 0, 20000)) : null;
            if (($texte ?? (string) $p['texte']) === '') { return bmErreur(422, 'Le message est vide : « Modifier » pour l’écrire.'); }
            if ($p['canal'] === 'sms' && $texte !== null) { $texte = mb_substr($texte, 0, RP_SMS_MAX); }
            $res[] = ['id' => (int) $p['id'], 'resultat' => rpEnvoyerPas($shop, $c, $p, $now, $objet, $texte, RP_ETATS_ATTENTE)];
        }
        $errs = Db::rows('SELECT raison FROM panel_rappel_suivi WHERE shop_id = ? AND etat = ? AND id IN (' . $ph . ')', array_merge([$shop, 'echec'], $ids));
        if ($errs) { return bmErreur(502, 'Pas parti : ' . implode(' ; ', array_map(static fn ($e) => (string) $e['raison'], $errs)) . '.') + ['fil' => rpFil($shop, $client, $now)]; }
        return ['ok' => true, 'envois' => $res, 'fil' => rpFil($shop, $client, $now)];
    }
    if ($a === 'ecarter') {
        // Ce rappel ne part pas ; le suivant viendra à son jour (pour tout arrêter : « Suspendre »).
        foreach ($L as $p) {
            Db::exec('UPDATE panel_rappel_suivi SET etat = ?, raison = ?, maj_le = ? WHERE id = ? AND etat IN (?, ?, ?)', ['annule', 'écarté par le magasin', oaSql($now), (int) $p['id'], 'a_valider', 'prevu', 'echec']);
        }
        return ['ok' => true, 'fil' => rpFil($shop, $client, $now)];
    }
    if ($a === 'appele') {
        foreach ($L as $p) {
            if ($p['etape'] !== 'appeler') { return bmErreur(422, 'Seul un appel se marque « appelé ».'); }
        }
        foreach ($L as $p) {
            Db::exec('UPDATE panel_rappel_suivi SET etat = ?, fait_le = ?, maj_le = ? WHERE id = ? AND etat = ?', ['fait', oaSql($now), oaSql($now), (int) $p['id'], 'a_valider']);
        }
        return ['ok' => true, 'fil' => rpFil($shop, $client, $now)];
    }
    return bmErreur(422, 'action inconnue');
}

/**
 * Suspendre une entreprise (facture 0) ou une facture : paiement annoncé (7 jours par défaut, ou jusqu'au jour dit, 60 au
 * plus) ou litige (jusqu'à la levée). Ce qui attendait s'arrête ; lever la suspension remet le pas en cours (ce qui a été
 * annulé pour la suspension, jamais parti, s'efface : le plan le refait au passage suivant).
 */
function rpSuspendre(string $shop, array $b, bool $suspendre, int $now): array
{
    $client = (int) ($b['client'] ?? 0);
    $facture = max(0, (int) ($b['facture'] ?? 0));
    if ($client <= 0) { return bmErreur(422, 'L’entreprise est attendue.'); }
    if (!$suspendre) {
        Db::exec('DELETE FROM panel_rappel_pause WHERE shop_id = ? AND client_id = ? AND facture_id = ?', [$shop, $client, $facture]);
        Db::exec('DELETE FROM panel_rappel_suivi WHERE shop_id = ? AND client_id = ? AND etat = ? AND fait_le IS NULL AND (raison LIKE ? OR raison = ?)',
            [$shop, $client, 'annule', 'suspendu%', 'facture payée ou suspendue']);
        return ['ok' => true, 'fil' => rpFil($shop, $client, $now)];
    }
    $raison = (string) ($b['raison'] ?? '');
    if (!isset(RP_PAUSES[$raison])) { return bmErreur(422, 'La raison : paiement annoncé ou litige.'); }
    $jusqu = null;
    if ($raison === 'paiement') {
        $j = (string) ($b['jusquau'] ?? '');
        $max = date('Y-m-d', $now + RP_DELAI_MAX * 86400);
        if ($j === '') { $j = date('Y-m-d', $now + RP_PAUSE_JOURS * 86400); }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $j) || $j < date('Y-m-d', $now) || $j > $max) { return bmErreur(422, 'Le jour : d’aujourd’hui à ' . RP_DELAI_MAX . ' jours.'); }
        $jusqu = $j;
    }
    Db::exec('INSERT INTO panel_rappel_pause (shop_id, client_id, facture_id, raison, jusqu_au, cree_le) VALUES (?, ?, ?, ?, ?, ?)'
        . ' ON DUPLICATE KEY UPDATE raison = VALUES(raison), jusqu_au = VALUES(jusqu_au), cree_le = VALUES(cree_le)', [$shop, $client, $facture, $raison, $jusqu, oaSql($now)]);
    if ($facture === 0) {
        rpAnnuler($shop, $client, 'suspendu : ' . RP_PAUSES[$raison], $now);
    } else {
        // Les rappels qui citaient cette facture s'effacent (jamais partis) : le plan les refait sans elle.
        foreach (Db::rows('SELECT id, info FROM panel_rappel_suivi WHERE shop_id = ? AND client_id = ? AND etat IN (?, ?, ?)', [$shop, $client, 'a_valider', 'prevu', 'echec']) as $p) {
            $ids = array_map(static fn ($f) => (int) ($f['id'] ?? 0), (array) ((json_decode((string) ($p['info'] ?? ''), true) ?: [])['factures'] ?? []));
            if (in_array($facture, $ids, true)) { Db::exec('DELETE FROM panel_rappel_suivi WHERE id = ?', [(int) $p['id']]); }
        }
    }
    if (function_exists('journalAdd')) { journalAdd('Magasin ' . $shop, 'Factures', null, RP_POSTE['nom'] . ' : ' . ($facture ? 'facture ' . $facture : 'entreprise ' . $client) . ' suspendue (' . RP_PAUSES[$raison] . ')'); }
    return ['ok' => true, 'fil' => rpFil($shop, $client, $now)];
}

/** Le mode en base, les rappels qui attendent suivent le mode, le jeton de l'horloge et le journal. */
function rpModePoser(string $shop, int $mode, int $now, string $pourquoi = ''): void
{
    $avant = rpReglage($shop)['mode'];
    Db::exec('INSERT INTO panel_rappel_agent (shop_id, mode, depuis, lu_le, maj_le) VALUES (?, ?, ?, NULL, ?)'
        . ' ON DUPLICATE KEY UPDATE depuis = IF(VALUES(mode) > 0 AND mode = 0, VALUES(depuis), depuis), mode = VALUES(mode), lu_le = NULL, maj_le = VALUES(maj_le)',
        [$shop, $mode, $mode > 0 ? oaSql($now) : null, oaSql($now)]);
    if ($mode === 2) {
        Db::exec('UPDATE panel_rappel_suivi SET etat = ?, prevu_le = ?, maj_le = ? WHERE shop_id = ? AND etat = ? AND etape <> ?',
            ['prevu', oaSql(oaProchaineFenetre($now)), oaSql($now), $shop, 'a_valider', 'appeler']);
    } elseif ($mode === 1) {
        Db::exec('UPDATE panel_rappel_suivi SET etat = ?, maj_le = ? WHERE shop_id = ? AND etat = ?', ['a_valider', oaSql($now), $shop, 'prevu']);
    }
    if ($mode > 0 && function_exists('bmJeton')) { bmJeton(); }
    if ($avant !== $mode && function_exists('journalAdd')) { journalAdd('Magasin ' . $shop, 'Factures', null, RP_POSTE['nom'] . ' : ' . RP_MODES[$avant] . ' → ' . RP_MODES[$mode] . $pourquoi); }
}

/**
 * Allumé par défaut (Sam, 09/12/2026 : « Prépare par défaut ») : un magasin qui n'a jamais choisi passe en « Prépare,
 * vous validez » dès que sa boîte est reliée. Rien ne part sans son « Envoyer ». « Éteint » choisi le reste. Vrai s'il l'a allumé.
 */
function rpAllumerParDefaut(string $shop, int $now, ?array $c): bool
{
    if ($c === null || Db::row('SELECT shop_id FROM panel_rappel_agent WHERE shop_id = ?', [$shop]) !== null) { return false; }
    rpModePoser($shop, RP_MODE_DEFAUT, $now, ' (allumé par défaut)');
    return true;
}

/** L'allumage par défaut, magasin par magasin ($compte : la boîte reliée d'un magasin, ou null). Rend les magasins allumés. */
function rpAllumerReseau(array $shops, callable $compte, int $now): array
{
    $deja = array_flip(array_map(static fn ($r) => (string) $r['shop_id'], Db::rows('SELECT shop_id FROM panel_rappel_agent')));
    $allumes = [];
    foreach ($shops as $shop) {
        $shop = (string) $shop;
        if ($shop === '' || isset($deja[$shop])) { continue; }
        if (rpAllumerParDefaut($shop, $now, $compte($shop))) { $allumes[] = $shop; }
    }
    return $allumes;
}

/** Les routes /dashboard/boite/rappels-suivi… (appelées par bmRoute, la boîte reliée et ouverte). */
function rpRoute(string $method, string $sous, string $shop, array $c, array $b): ?array
{
    rpTables();
    if ($sous === '/rappels-suivi' && $method === 'POST') { return rpEcrire($shop, $c, $b); }
    if ($sous === '/rappels-suivi') { rpAllumerParDefaut($shop, rpMaintenant(), $c); return rpLire($shop, null, $c); }
    if ($method === 'GET' && $sous === '/rappels-suivi/fil') { return rpFil($shop, (int) ($_GET['client'] ?? 0)); }
    return null;
}
