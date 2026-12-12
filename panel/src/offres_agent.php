<?php
declare(strict_types=1);

/**
 * Dashboard magasin › Vendre › Offres › le Spécialiste vente de Troop (04/12/2026, Sam : « rajouter un agent trooper de
 * commercial dans les offres du dashboard (envoie des SMS, des mails, réponses…) » ; maquette validée le même jour,
 * docs/maquettes/offres-agent-commercial/ : « 1 oui 2 oui 3 oui 4 oui, code-le »).
 *
 * Le poste est celui de Troop : Spécialiste vente et planogramme (MET-27, trooper/src/caractere.php), son nom et son
 * portrait à l'humeur du moment (pack M04, trooper/public/trooper/metiers/). Il suit les offres en cours du magasin, telles
 * que TF Buddy les garde (src/offres_client.php) :
 *
 *   l'offre est créée            il prépare l'envoi : l'e-mail avec le PDF, et un SMS       vous validez
 *   3 jours sans réponse          première relance, par SMS                                  seul en « Relance seul »
 *   7 jours sans réponse          seconde relance, par e-mail (le PDF joint)                 seul en « Relance seul »
 *   le client répond (e-mail)     il prépare votre réponse ; s'il accepte, il propose        vous validez
 *                                 la conversion
 *   2 relances sans réponse       il vous demande d'appeler le client (3 jours après la seconde)
 *
 * Trois modes : Éteint, Prépare (tout attend « Envoyer » ; le mode par défaut depuis le 04/12/2026 : oaAllumerParDefaut),
 * Relance seul (les deux relances partent seules). Jamais seul : un prix, une remise, un produit, une conversion — l'envoi de l'offre et chaque
 * réponse attendent le magasin, et la conversion reste son geste (« Convertir en commande », le jour et l'heure remplis).
 * Ce qui part seul part de 9 h à 19 h, jamais le dimanche, et plus rien à 2 jours de l'événement ; il s'arrête dès que le
 * client répond, ou que l'offre est convertie ou archivée. Ce que le magasin valide part tout de suite : c'est son geste.
 * Un SMS ne se relance pas s'il n'y a pas de téléphone : l'e-mail le remplace (et l'inverse). « Écarter » arrête le suivi
 * de l'offre (le magasin s'en charge).
 *
 * Il remplace le message automatique « Relance d'une offre sans réponse » de la boîte (une seule relance). Les offres déjà
 * en cours à l'allumage ne sont pas renvoyées : il les relance, comptées depuis leur création (30 jours au plus).
 *
 * Les e-mails partent de la boîte du magasin (src/boite_mail.php, bmEnvoyer : copie dans « Envoyés ») ; les SMS par le
 * fournisseur du cockpit (shared/src/sms.php), le nom du magasin en tête. Les réponses des clients se lisent dans la
 * réception, depuis l'allumage : l'expéditeur est le client d'une offre en cours, ou l'e-mail cite le numéro d'une offre en
 * cours. L'IA (shared/src/anthropic.php) les résume, dit si le client accepte et prépare la réponse ; sans clé, la réponse
 * est seulement signalée. Les réponses par SMS ne se lisent pas (il faudrait un numéro « two-way ») : le SMS invite à
 * répondre à l'e-mail ou à appeler. Sans boîte reliée, il ne fait rien.
 *
 * Tables (panel_) : panel_offre_agent (le mode, l'allumage, la réception lue) et panel_offre_suivi (le fil de chaque offre :
 * un pas par clé — l'envoi par canal, les deux relances, l'appel, chaque réponse du client), rangées par magasin : elles
 * suivront le magasin le jour où Trooper deviendra un socle pour plusieurs clients (décision du 04/12/2026).
 *
 * Les routes, derrière le verrou de la boîte (reliée, ouverte sur l'appareil : bmRoute) :
 *   GET  /dashboard/boite/offres-suivi?shop=             le poste, le mode, les chiffres, l'humeur, le suivi de chaque offre
 *                                                        (il planifie d'abord sur les offres lues : une offre créée depuis
 *                                                        le dernier passage de l'horloge est « à envoyer » tout de suite ;
 *                                                        rien ne part à la lecture)
 *   GET  /dashboard/boite/offres-suivi/fil?shop=&id=     le fil d'une offre, et ce qui attend le magasin (les textes ; pour
 *                                                        une réponse, l'e-mail du client dans la boîte : mail.dossier, uid)
 *   POST /dashboard/boite/offres-suivi {shop, mode}                               changer le mode
 *   POST /dashboard/boite/offres-suivi {shop, action: envoyer, ids, textes?}      envoyer ce qui attend (textes : après « Modifier »)
 *   POST /dashboard/boite/offres-suivi {shop, action: ecarter | appele, ids}      ne plus suivre l'offre ; l'appel est fait
 * Il tourne avec l'horloge de la boîte (GET /dashboard/boite/cron, toutes les 10 minutes) : oaCron.
 * Et au siège, sans la boîte et sans rien envoyer : GET /reseau/offres-suivi (oaReseau), le même calcul magasin par
 * magasin, lu par Troop (le poste Spécialiste vente de sa fiche, jeton Trooper) ; ni texte, ni e-mail, ni téléphone.
 */

const OA_MODES = [0 => 'Éteint', 1 => 'Prépare, vous validez', 2 => 'Relance seul'];
const OA_POSTE = ['nom' => 'Spécialiste vente', 'code' => 'MET-27', 'fichier' => 'trooper_M04-direction_MET-27_specialiste-vente_'];
const OA_HUMEURS = [1 => 'H1-tres-content', 2 => 'H2-content', 3 => 'H3-neutre', 4 => 'H4-pas-content', 5 => 'H5-pas-content-du-tout'];
const OA_JOURS_SMS = 3;            // première relance, en jours après l'envoi
const OA_JOURS_MAIL = 7;           // seconde relance (au moins 4 jours après la première)
const OA_JOURS_APPEL = 10;         // l'appel (au moins 3 jours après la seconde)
const OA_HEURE_DEBUT = '09:00';
const OA_HEURE_FIN = '19:00';
const OA_MARGE_EVENEMENT = 2;      // jours : plus rien ne part seul à 2 jours de l'événement
const OA_ADOPTION = 30;            // jours : une offre en cours à l'allumage est relancée si elle a moins de 30 jours
const OA_REPONSE_FENETRE = 60;     // jours : une réponse se rattache à une offre en cours de moins de 60 jours
const OA_LOT = 8;                  // réponses lues par l'IA par passage
const OA_PAR_PASSAGE = 12;         // envois seuls par magasin et par passage
const OA_RETARD_MAX = 3;           // jours : un envoi seul en retard de plus de 3 jours ne part plus
const OA_SMS_MAX = 306;            // deux SMS au plus
/** Les pas qui portent l'offre (son PDF, son prix) : ils attendent l'accord du siège quand la remise dépasse le plafond. */
const OA_ETAPES_OFFRE = ['envoi', 'relance1', 'relance2'];
const OA_DEMANDES = ['accepte', 'modification', 'question', 'refus', 'autre'];
const OA_GARDES = ['prix' => 'parle de prix', 'remise' => 'demande une remise', 'produit' => 'veut changer un produit ou une quantité',
    'reclamation' => 'réclamation', 'allergenes' => 'allergènes ou santé', 'incertain' => 'l’IA n’est pas sûre'];
/** Les cinq moments, tels que les « Réglages » les montrent. */
const OA_MOMENTS = [
    ['quand' => 'L’offre est créée', 'quoi' => 'l’envoie avec son PDF', 'par' => 'e-mail + SMS', 'seul' => 'valider'],
    ['quand' => '3 jours sans réponse', 'quoi' => 'première relance', 'par' => 'SMS', 'seul' => 'relance'],
    ['quand' => '7 jours sans réponse', 'quoi' => 'seconde relance', 'par' => 'e-mail', 'seul' => 'relance'],
    ['quand' => 'Le client répond', 'quoi' => 'prépare votre réponse ; s’il accepte, la conversion', 'par' => 'e-mail', 'seul' => 'valider'],
    ['quand' => '2 relances sans réponse', 'quoi' => 'vous demande d’appeler le client', 'par' => '—', 'seul' => ''],
];
const OA_JOURS_COURTS = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];

/* --- les tables ------------------------------------------------------------------------------------------------- */

function oaTables(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    Db::exec('CREATE TABLE IF NOT EXISTS panel_offre_agent (shop_id VARCHAR(16) NOT NULL PRIMARY KEY, mode TINYINT UNSIGNED NOT NULL DEFAULT 0,'
        . ' depuis DATETIME NULL, uidvalidity BIGINT UNSIGNED NOT NULL DEFAULT 0, dernier_uid BIGINT UNSIGNED NOT NULL DEFAULT 0, maj_le DATETIME NOT NULL)'
        . ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS panel_offre_suivi (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, shop_id VARCHAR(16) NOT NULL,'
        . ' offre_id INT UNSIGNED NOT NULL, cle VARCHAR(120) NOT NULL, etape VARCHAR(12) NOT NULL, canal VARCHAR(8) NOT NULL DEFAULT \'\','
        . ' etat VARCHAR(12) NOT NULL, a VARCHAR(190) NOT NULL DEFAULT \'\', objet VARCHAR(255) NOT NULL DEFAULT \'\', texte TEXT NOT NULL, info TEXT NULL,'
        . ' raison VARCHAR(255) NULL, prevu_le DATETIME NULL, fait_le DATETIME NULL, cree_le DATETIME NOT NULL, maj_le DATETIME NOT NULL,'
        . ' UNIQUE KEY u_cle (shop_id, cle), KEY k_offre (shop_id, offre_id), KEY k_etat (shop_id, etat, prevu_le)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/** L'heure de l'agent : time(), ou celle qu'un test lui donne. */
function oaMaintenant(?int $t = null): int
{
    static $fixe = null;
    if ($t !== null) { $fixe = $t > 0 ? $t : null; }
    return $fixe ?? time();
}

function oaSql(int $t): string
{
    return date('Y-m-d H:i:s', $t);
}

/** Le réglage du magasin : le mode, l'allumage, la réception déjà lue. */
function oaReglage(string $shop): array
{
    $r = Db::row('SELECT * FROM panel_offre_agent WHERE shop_id = ?', [$shop]);
    return ['mode' => (int) ($r['mode'] ?? 0), 'depuis' => isset($r['depuis']) && $r['depuis'] !== null ? (string) $r['depuis'] : null,
        'uidvalidity' => (int) ($r['uidvalidity'] ?? 0), 'dernier_uid' => (int) ($r['dernier_uid'] ?? 0)];
}

/* --- le temps : la fenêtre d'envoi, l'événement ------------------------------------------------------------------ */

/** Un envoi seul peut-il partir à $t : de 9 h à 19 h, hors dimanche ? */
function oaFenetre(int $t): bool
{
    $h = date('H:i', $t);
    return (int) date('w', $t) !== 0 && $h >= OA_HEURE_DEBUT && $h < OA_HEURE_FIN;
}

/** Le premier moment, à partir de $t, où un envoi seul peut partir. */
function oaProchaineFenetre(int $t): int
{
    for ($i = 0; $i < 9; $i++) {
        $j = date('Y-m-d', strtotime(date('Y-m-d', $t) . ' +' . $i . ' days'));
        if ((int) date('w', strtotime($j . ' 12:00:00')) === 0) { continue; }
        $deb = strtotime($j . ' ' . OA_HEURE_DEBUT . ':00'); $fin = strtotime($j . ' ' . OA_HEURE_FIN . ':00');
        if ($t >= $fin) { continue; }
        return max($t, $deb);
    }
    return $t;
}

/** L'événement de l'offre est-il à 2 jours ou moins (ou passé) ? Une offre sans jour n'est jamais « proche ». */
function oaProche(array $o, int $t): bool
{
    $j = (string) ($o['jour'] ?? '');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $j) === 1 && $j <= date('Y-m-d', strtotime(date('Y-m-d', $t) . ' +' . OA_MARGE_EVENEMENT . ' days'));
}

function oaPassee(array $o, int $t): bool
{
    $j = (string) ($o['jour'] ?? '');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $j) === 1 && $j < date('Y-m-d', $t);
}

/** « lun. 07/12 » */
function oaJourCourt(int $t): string
{
    return OA_JOURS_COURTS[(int) date('w', $t)] . ' ' . date('d/m', $t);
}

/** « à 08:12 » aujourd'hui, « hier à 08:12 », « le 03/12 » sinon. */
function oaQuand(int $t, int $now): string
{
    if (date('Y-m-d', $t) === date('Y-m-d', $now)) { return 'à ' . date('H:i', $t); }
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime(date('Y-m-d', $now) . ' -1 day'))) { return 'hier à ' . date('H:i', $t); }
    return 'le ' . date('d/m', $t);
}

/* --- l'offre : où joindre le client, ce qu'on lui écrit ----------------------------------------------------------- */

/** [e-mail|null, téléphone international|null] du client de l'offre. */
function oaContacts(array $o): array
{
    $cl = is_array($o['client'] ?? null) ? $o['client'] : [];
    $m = strtolower(trim((string) ($cl['email'] ?? '')));
    $m = filter_var($m, FILTER_VALIDATE_EMAIL) ? $m : null;
    $t = trim((string) ($cl['tel'] ?? ''));
    $t = $t !== '' && function_exists('smsNorme') ? smsNorme($t) : null;
    return [$m, $t];
}

/** TF Buddy rend-il le PDF de l'offre ? Il lui faut un client et un produit. */
function oaPdfOk(array $o): bool
{
    return is_array($o['client'] ?? null) && !empty($o['lignes']);
}

/** Ce qu'on dit de l'offre dans un message : le prénom, le n°, le total, le jour (« jeudi 10 décembre »), le magasin. */
function oaVars(array $o, array $c): array
{
    $cl = is_array($o['client'] ?? null) ? $o['client'] : [];
    $jour = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($o['jour'] ?? '')) ? amJourLong((string) $o['jour']) : '';
    return ['prenom' => bmPrenom((string) ($cl['contact'] ?? '') ?: (string) ($cl['nom'] ?? '')), 'nom' => (string) ($cl['nom'] ?? ''),
        'offre' => (string) (int) ($o['id'] ?? 0), 'total' => number_format((float) ($o['total'] ?? 0), 2, ',', ' ') . ' €', 'jour' => $jour,
        'magasin' => (string) ($c['nom'] ?? '')];
}

/** Le texte d'un pas : [objet, texte] — l'e-mail de l'offre, sa relance, les deux SMS. */
function oaTexte(string $etape, string $canal, array $o, array $c, bool $aUnMail): array
{
    $v = oaVars($o, $c);
    $bonjour = 'Bonjour' . ($v['prenom'] !== '' ? ' ' . $v['prenom'] : '') . ',';
    $pour = $v['jour'] !== '' ? ' pour le ' . $v['jour'] : '';
    $sig = 'L’équipe de ' . $v['magasin'];
    if ($canal === 'email' && $etape === 'envoi') {
        return ['Notre offre n° ' . $v['offre'], $bonjour . "\n\nMerci pour votre demande. Vous trouverez en pièce jointe notre offre n° " . $v['offre'] . ' (' . $v['total'] . ')' . $pour . ".\n\n"
            . "Pour la confirmer, il suffit de répondre à cet e-mail. Nous pouvons aussi l’adapter si besoin.\n\nÀ très bientôt,\n" . $sig];
    }
    if ($canal === 'email') {
        return ['Notre offre n° ' . $v['offre'], $bonjour . "\n\nNous revenons vers vous au sujet de notre offre n° " . $v['offre'] . $pour . ', que vous retrouverez en pièce jointe.'
            . " Avez-vous pu la consulter ? Nous pouvons l’adapter si besoin : il suffit de répondre à cet e-mail.\n\nBien à vous,\n" . $sig];
    }
    $sms = $etape === 'envoi'
        ? $v['magasin'] . ' : votre offre n° ' . $v['offre'] . ' (' . $v['total'] . ($v['jour'] !== '' ? ', pour le ' . $v['jour'] : '') . ')'
            . ($aUnMail ? ' vient de partir par e-mail. Pour la confirmer, répondez à l’e-mail ou appelez-nous.' : ' est prête. Pour la confirmer, appelez-nous.')
        : $v['magasin'] . ' : avez-vous pu consulter notre offre n° ' . $v['offre'] . $pour . ' ?'
            . ($aUnMail ? ' Répondez à notre e-mail ou appelez-nous, nous l’adaptons volontiers.' : ' Appelez-nous, nous l’adaptons volontiers.');
    return ['SMS', mb_substr($sms, 0, OA_SMS_MAX)];
}

/* --- le fil ----------------------------------------------------------------------------------------------------- */

/** Les pas d'un magasin, par offre : [offreId => [cle => ligne]]. */
function oaPas(string $shop, ?int $offre = null): array
{
    $l = $offre === null
        ? Db::rows('SELECT * FROM panel_offre_suivi WHERE shop_id = ? ORDER BY id', [$shop])
        : Db::rows('SELECT * FROM panel_offre_suivi WHERE shop_id = ? AND offre_id = ? ORDER BY id', [$shop, $offre]);
    $out = [];
    foreach ($l as $r) { $out[(int) $r['offre_id']][(string) $r['cle']] = $r; }
    return $out;
}

/** Ajoute un pas, une fois (la clé est unique par magasin). */
function oaAjouter(string $shop, int $offre, string $cle, string $etape, string $canal, string $etat, string $a, string $objet, string $texte,
    ?array $info, ?int $prevu, int $now, ?string $raison = null): void
{
    Db::exec('INSERT IGNORE INTO panel_offre_suivi (shop_id, offre_id, cle, etape, canal, etat, a, objet, texte, info, raison, prevu_le, fait_le, cree_le, maj_le)'
        . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?)',
        [$shop, $offre, $cle, $etape, $canal, $etat, mb_substr($a, 0, 190), mb_substr($objet, 0, 255), $texte,
            $info !== null ? json_encode($info, JSON_UNESCAPED_UNICODE) : null, $raison !== null ? mb_substr($raison, 0, 255) : null,
            $prevu !== null ? oaSql($prevu) : null, oaSql($now), oaSql($now)]);
}

/** Ce qui attend encore (à valider, prévu, en échec) d'une offre passe à « annulé », avec sa raison. Rend le nombre. */
function oaAnnuler(string $shop, int $offre, string $raison, int $now, array $etapes = ['envoi', 'relance1', 'relance2', 'appeler', 'reponse']): int
{
    $ph = implode(',', array_fill(0, count($etapes), '?'));
    return Db::exec('UPDATE panel_offre_suivi SET etat = ?, raison = ?, maj_le = ? WHERE shop_id = ? AND offre_id = ? AND etat IN (?, ?, ?) AND etape IN (' . $ph . ')',
        array_merge(['annule', mb_substr($raison, 0, 255), oaSql($now), $shop, $offre, 'a_valider', 'prevu', 'echec'], $etapes));
}

function oaT(?string $sql): ?int
{
    if ($sql === null || $sql === '') { return null; }
    $t = strtotime($sql);
    return $t === false ? null : $t;
}

/**
 * Où en est la relance d'une offre : la base (l'envoi, ou la création d'une offre adoptée), le pas suivant et sa date,
 * et pourquoi rien ne vient. Rend ['base' => t|null, 'suivant' => relance1|relance2|appeler|null, 'du' => t|null, 'stop' => raison|null].
 */
function oaProchain(array $o, array $pas, ?string $depuis, int $now): array
{
    $id = (int) $o['id'];
    $stop = static fn (string $r) => ['base' => null, 'suivant' => null, 'du' => null, 'stop' => $r];
    if (isset($pas[$id . ':arret'])) { return $stop('écartée'); }
    foreach ($pas as $p) { if ($p['etape'] === 'reponse') { return $stop('le client a répondu'); } }
    $envois = array_values(array_filter($pas, static fn ($p) => $p['etape'] === 'envoi'));
    $base = null;
    if ($envois) {
        foreach ($envois as $p) { if ($p['etat'] === 'envoye') { $t = oaT($p['fait_le']); $base = $base === null ? $t : min($base, (int) $t); } }
        if ($base === null) { return $stop('pas encore envoyée'); }
    } else {
        $cree = oaT((string) ($o['cree'] ?? ''));
        $d = oaT($depuis);
        if ($cree === null || ($d !== null && $cree >= $d)) { return $stop('pas encore envoyée'); }
        if ($cree < $now - OA_ADOPTION * 86400) { return $stop('trop ancienne'); }
        $base = $cree;
    }
    $r1 = $pas[$id . ':relance1'] ?? null; $r2 = $pas[$id . ':relance2'] ?? null;
    if ($r1 === null) { return ['base' => $base, 'suivant' => 'relance1', 'du' => $base + OA_JOURS_SMS * 86400, 'stop' => null]; }
    if ($r1['etat'] !== 'envoye') { return ['base' => $base, 'suivant' => null, 'du' => null, 'stop' => 'première relance : ' . $r1['etat']]; }
    if ($r2 === null) { return ['base' => $base, 'suivant' => 'relance2', 'du' => max($base + OA_JOURS_MAIL * 86400, (int) oaT($r1['fait_le']) + (OA_JOURS_MAIL - OA_JOURS_SMS) * 86400), 'stop' => null]; }
    if ($r2['etat'] !== 'envoye') { return ['base' => $base, 'suivant' => null, 'du' => null, 'stop' => 'seconde relance : ' . $r2['etat']]; }
    if (!isset($pas[$id . ':appeler'])) { return ['base' => $base, 'suivant' => 'appeler', 'du' => max($base + OA_JOURS_APPEL * 86400, (int) oaT($r2['fait_le']) + (OA_JOURS_APPEL - OA_JOURS_MAIL) * 86400), 'stop' => null]; }
    return ['base' => $base, 'suivant' => null, 'du' => null, 'stop' => 'relances faites'];
}

/**
 * Le plan d'un passage : pour chaque offre, ce qui est dû — l'envoi d'une offre nouvelle (à valider), la relance (prévue
 * en « Relance seul », à valider sinon), l'appel ; ce qui n'a plus lieu d'être est annulé (offre convertie, archivée,
 * événement proche, client qui a répondu). Rend ce qui a été ajouté et annulé.
 */
function oaPlanifier(string $shop, array $c, array $reg, array $offres, int $now): array
{
    $r = ['envois' => 0, 'relances' => 0, 'appels' => 0, 'annules' => 0];
    $tous = oaPas($shop);
    // Les offres qui attendent l'accord du siège (12/12/2026, src/offres_plafond.php) : leur envoi n'est pas préparé.
    $bloquees = function_exists('oplBloquees') ? oplBloquees((int) $shop, $offres) : [];
    foreach ($offres as $o) {
        $id = (int) ($o['id'] ?? 0);
        if ($id <= 0) { continue; }
        $pas = $tous[$id] ?? [];
        if (($o['etat'] ?? '') !== 'cours') {
            // Convertie : la réponse préparée reste (le magasin peut encore confirmer au client) ; archivée : tout s'arrête.
            if ($pas) { $r['annules'] += ($o['etat'] ?? '') === 'conv' ? oaAnnuler($shop, $id, 'offre convertie en commande', $now, ['envoi', 'relance1', 'relance2', 'appeler'])
                : oaAnnuler($shop, $id, 'offre archivée', $now); }
            continue;
        }
        [$mail, $tel] = oaContacts($o);
        if ($mail === null && $tel === null) { continue; }
        // L'envoi : une offre née après l'allumage, une fois (un pas par canal), à valider par le magasin.
        $cree = oaT((string) ($o['cree'] ?? ''));
        $d = oaT($reg['depuis']);
        $nouvelle = $cree !== null && $d !== null && $cree >= $d;
        if ($nouvelle && !isset($bloquees[$id]) && !array_filter($pas, static fn ($p) => $p['etape'] === 'envoi') && !isset($pas[$id . ':arret']) && !oaPassee($o, $now)) {
            $mailOk = $mail !== null && oaPdfOk($o);
            if ($mailOk) { [$ob, $tx] = oaTexte('envoi', 'email', $o, $c, true); oaAjouter($shop, $id, $id . ':envoi:email', 'envoi', 'email', 'a_valider', $mail, $ob, $tx, null, null, $now); $r['envois']++; }
            if ($tel !== null && ($mailOk || $mail === null)) { [$ob, $tx] = oaTexte('envoi', 'sms', $o, $c, $mailOk); oaAjouter($shop, $id, $id . ':envoi:sms', 'envoi', 'sms', 'a_valider', $tel, $ob, $tx, null, null, $now); $r['envois']++; }
            $pas = oaPas($shop, $id)[$id] ?? [];
        }
        $p = oaProchain($o, $pas, $reg['depuis'], $now);
        if ($p['stop'] === 'le client a répondu') { $r['annules'] += oaAnnuler($shop, $id, 'le client a répondu', $now, ['relance1', 'relance2', 'appeler']); continue; }
        if (oaPassee($o, $now)) { $r['annules'] += oaAnnuler($shop, $id, 'événement passé', $now, ['relance1', 'relance2', 'appeler']); continue; }
        if (oaProche($o, $now)) { $r['annules'] += oaAnnuler($shop, $id, 'événement dans 2 jours ou moins', $now, ['relance1', 'relance2']); }
        if ($p['suivant'] === null || $p['du'] > $now) { continue; }
        if ($p['suivant'] === 'appeler') {
            $qui = trim((string) ($o['client']['contact'] ?? '') ?: (string) ($o['client']['nom'] ?? ''));
            oaAjouter($shop, $id, $id . ':appeler', 'appeler', '', 'a_valider', $tel ?? '', 'Appeler ' . $qui,
                'Appeler ' . $qui . ($tel !== null ? ' au ' . (trim((string) ($o['client']['tel'] ?? '')) ?: smsLisible($tel)) : '') . ' : deux relances, pas de réponse.', null, null, $now);
            $r['appels']++;
            continue;
        }
        if (oaProche($o, $now)) { continue; }
        // La première relance par SMS, la seconde par e-mail ; sans ce canal, l'autre.
        $canal = $p['suivant'] === 'relance1' ? ($tel !== null ? 'sms' : 'email') : ($mail !== null && oaPdfOk($o) ? 'email' : ($tel !== null ? 'sms' : 'email'));
        if ($canal === 'email' && ($mail === null || !oaPdfOk($o))) { continue; }
        [$ob, $tx] = oaTexte('relance', $canal, $o, $c, $mail !== null);
        $seul = $reg['mode'] >= 2;
        oaAjouter($shop, $id, $id . ':' . $p['suivant'], $p['suivant'], $canal, $seul ? 'prevu' : 'a_valider', $canal === 'sms' ? (string) $tel : (string) $mail, $ob, $tx, null,
            $seul ? oaProchaineFenetre($now) : null, $now);
        $r['relances']++;
    }
    return $r;
}

/* --- envoyer un pas --------------------------------------------------------------------------------------------- */

/**
 * Envoie un pas (déjà passé à « envoi » par l'appelant) : l'e-mail depuis la boîte du magasin (le PDF de l'offre joint à
 * l'envoi et aux relances ; une réponse dans le fil de l'e-mail du client), ou le SMS. Rend null, ou l'erreur.
 */
function oaPartir(string $shop, array $c, array $p, string $objet, string $texte): ?string
{
    $info = json_decode((string) ($p['info'] ?? ''), true) ?: [];
    try {
        if ($p['canal'] === 'sms') {
            $s = smsPartir((string) $p['a'], mb_substr($texte, 0, OA_SMS_MAX));
            return $s['ok'] ? null : (string) $s['erreur'];
        }
        $a = [['nom' => (string) ($info['nom'] ?? ''), 'adresse' => (string) $p['a']]];
        $opts = [];
        if ($p['etape'] === 'reponse') {
            // La réponse dans le fil de l'e-mail du client, s'il est toujours dans la réception (même UIDVALIDITY).
            $s = bmImap($c);
            $s->ouvrirDossier('INBOX');
            if ((int) ($s->infos['uidvalidity'] ?? 0) === (int) ($info['val'] ?? -1) && (int) ($info['uid'] ?? 0) > 0) { $opts['reponse'] = ['dossier' => 'INBOX', 'uid' => (int) $info['uid']]; }
        } else {
            $opts['offre'] = (int) $p['offre_id'];
        }
        bmEnvoyer($shop, $c, $a, [], $objet, $texte, $opts);
        return null;
    } catch (OplOffreBloquee $e) {
        throw $e;   // l'offre attend l'accord du siège : pas un échec (oaEnvoyerPas)
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

/** Un pas passe à « envoi » (deux horloges, deux clics : un seul envoi), part, puis est noté envoyé ou en échec. */
function oaEnvoyerPas(string $shop, array $c, array $p, int $now, ?string $objet = null, ?string $texte = null, array $depuis = ['prevu']): string
{
    $ph = implode(',', array_fill(0, count($depuis), '?'));
    if (!Db::exec('UPDATE panel_offre_suivi SET etat = ?, maj_le = ? WHERE id = ? AND shop_id = ? AND etat IN (' . $ph . ')', array_merge(['envoi', oaSql($now), (int) $p['id'], $shop], $depuis))) { return 'déjà'; }
    $objet = $objet ?? (string) $p['objet']; $texte = $texte ?? (string) $p['texte'];
    try {
        $err = oaPartir($shop, $c, $p, $objet, $texte);
    } catch (OplOffreBloquee $e) {
        // L'offre attend l'accord du siège (bmEnvoyer l'a vu, src/offres_plafond.php) : le pas reprend son état d'avant,
        // ni annulé ni en échec ; il partira après l'accord.
        Db::exec('UPDATE panel_offre_suivi SET etat = ?, maj_le = ? WHERE id = ? AND etat = ?', [(string) $p['etat'], oaSql($now), (int) $p['id'], 'envoi']);
        throw $e;
    }
    Db::exec('UPDATE panel_offre_suivi SET etat = ?, objet = ?, texte = ?, raison = ?, fait_le = ?, maj_le = ? WHERE id = ?',
        [$err === null ? 'envoye' : 'echec', mb_substr($objet, 0, 255), $texte, $err !== null ? mb_substr($err, 0, 255) : null, $err === null ? oaSql($now) : null, oaSql($now), (int) $p['id']]);
    return $err === null ? 'envoyé' : 'erreur';
}

/**
 * Ce qui part seul (les relances prévues, en « Relance seul ») : dans la fenêtre, l'heure venue, l'offre toujours en
 * cours, sans réponse du client, l'événement à plus de 2 jours. Un envoi en retard de plus de 3 jours ne part plus.
 */
function oaEnvoyerDus(string $shop, array $c, array $reg, array $offres, int $now): array
{
    $r = [];
    if (!oaFenetre($now)) { return ['hors fenêtre' => date('H:i', $now)]; }
    $parId = [];
    foreach ($offres as $o) { $parId[(int) ($o['id'] ?? 0)] = $o; }
    // Les offres qui attendent l'accord du siège (12/12/2026, src/offres_plafond.php) : leurs relances attendent aussi.
    $bloquees = function_exists('oplBloquees') ? oplBloquees((int) $shop, $offres) : [];
    $dus = 'SELECT * FROM panel_offre_suivi WHERE shop_id = ? AND etat = ? AND prevu_le <= ?';
    $args = [$shop, 'prevu', oaSql($now)];
    if (!$bloquees) {
        $pas = Db::rows($dus . ' ORDER BY prevu_le, id LIMIT ' . OA_PAR_PASSAGE, $args);
    } else {
        // Les pas des offres bloquées sont lus à part, tous (ils n'envoient rien) : sous la limite du passage, douze d'entre
        // eux prenaient la place des envois libres, qui vieillissaient jusqu'à « trop tard » (revue finale du 12/12/2026).
        $ids = array_keys($bloquees);
        $bl = 'offre_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ') AND etape IN (' . implode(', ', array_fill(0, count(OA_ETAPES_OFFRE), '?')) . ')';
        $argsBl = array_merge($args, $ids, OA_ETAPES_OFFRE);
        $pas = array_merge(Db::rows($dus . ' AND NOT (' . $bl . ') ORDER BY prevu_le, id LIMIT ' . OA_PAR_PASSAGE, $argsBl),
            Db::rows($dus . ' AND ' . $bl . ' ORDER BY prevu_le, id LIMIT 500', $argsBl));
    }
    foreach ($pas as $p) {
        $id = (int) $p['offre_id']; $o = $parId[$id] ?? null;
        $pourquoi = $reg['mode'] < 2 ? 'mode « ' . OA_MODES[$reg['mode']] . ' »' : ($o === null ? 'offre introuvable dans TF Buddy' : (($o['etat'] ?? '') !== 'cours' ? 'offre plus en cours'
            : (oaProche($o, $now) ? 'événement dans 2 jours ou moins' : null)));
        if ($pourquoi === null && Db::row('SELECT id FROM panel_offre_suivi WHERE shop_id = ? AND offre_id = ? AND etape = ? LIMIT 1', [$shop, $id, 'reponse']) !== null) { $pourquoi = 'le client a répondu'; }
        // Bloquée : la relance reste prévue, sans être annulée ; son heure suit le passage, pour qu'elle ne devienne pas
        // « trop tard » pendant l'attente ; elle part au premier passage après l'accord. Lue à part (plus haut), elle ne prend
        // pas la place des envois libres du passage.
        if ($pourquoi === null && isset($bloquees[$id]) && in_array($p['etape'], OA_ETAPES_OFFRE, true)) {
            Db::exec('UPDATE panel_offre_suivi SET prevu_le = ?, maj_le = ? WHERE id = ? AND etat = ?', [oaSql($now), oaSql($now), (int) $p['id'], 'prevu']);
            $r[$p['cle']] = 'attend l’accord du siège';
            continue;
        }
        if ($pourquoi === null && (int) oaT($p['prevu_le']) < $now - OA_RETARD_MAX * 86400) { $pourquoi = 'trop tard'; }
        if ($pourquoi !== null) {
            if ($reg['mode'] < 2) { Db::exec('UPDATE panel_offre_suivi SET etat = ?, maj_le = ? WHERE id = ? AND etat = ?', ['a_valider', oaSql($now), (int) $p['id'], 'prevu']); }
            else { Db::exec('UPDATE panel_offre_suivi SET etat = ?, raison = ?, maj_le = ? WHERE id = ? AND etat = ?', ['annule', $pourquoi, oaSql($now), (int) $p['id'], 'prevu']); }
            $r[$p['cle']] = $pourquoi;
            continue;
        }
        try { $r[$p['cle']] = oaEnvoyerPas($shop, $c, $p, $now); }
        catch (OplOffreBloquee $e) { $r[$p['cle']] = 'attend l’accord du siège'; }
    }
    return $r;
}

/* --- les réponses des clients ----------------------------------------------------------------------------------- */

function oaReponseConsigne(array $c, int $now): string
{
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    return "Tu es le Spécialiste vente de « " . $c['nom'] . " », un magasin de L'Atelier By, réseau belge de boulangeries-pâtisseries en franchise."
        . " Nous sommes le " . $jours[(int) date('w', $now)] . ' ' . date('d/m/Y', $now) . ".\n"
        . "Un client répond à une offre de prix du magasin. Lis sa réponse et rends :\n"
        . "- resume : une ligne (120 caractères au plus), ce qu'il dit, concret.\n"
        . "- demande : accepte (il confirme l'offre telle quelle), modification (il veut changer un produit, une quantité, le jour, le prix…),"
        . " question, refus, autre.\n"
        . "- accepte : vrai seulement s'il confirme l'offre sans rien y changer.\n"
        . "- reponse : le brouillon de la réponse du magasin, dans la langue du client (français ou néerlandais), courte, chaleureuse, au vouvoiement,"
        . " signée « L'équipe de " . $c['nom'] . " ». S'il accepte : remercie, redis le jour et ce qui est commandé, et rappelle les conditions de"
        . " l'offre si elle en a (un acompte, par exemple, calculé sur le total). S'il veut un changement : dis que le magasin revient vers lui avec une"
        . " offre adaptée, sans promettre de prix, de remise ni de produit. S'il refuse : remercie, sans insister.\n"
        . "  Tu ne connais ni les stocks, ni les horaires, ni les délais du magasin : n'en invente aucun ; là où il en faut un, écris « [à compléter : …] ».\n"
        . "- garde : prix, remise, produit, reclamation, allergenes, incertain — ce qui demande l'œil du magasin ; vide sinon.\n"
        . "Ne lis que ce qui est écrit.";
}

function oaReponseSchema(): array
{
    $ch = ['type' => 'string'];
    return ['type' => 'object', 'additionalProperties' => false, 'required' => ['resume', 'demande', 'accepte', 'reponse', 'garde'], 'properties' => [
        'resume' => $ch, 'demande' => ['type' => 'string', 'enum' => OA_DEMANDES], 'accepte' => ['type' => 'boolean'], 'reponse' => $ch,
        'garde' => ['type' => 'string', 'enum' => array_merge([''], array_keys(OA_GARDES))]]];
}

/** L'offre, telle que l'IA la lit pour répondre : le jour, le lieu, les produits, le total, les conditions. */
function oaOffreTexte(array $o): string
{
    $lignes = array_map(static fn ($l) => rtrim(rtrim(number_format((float) $l['qte'], 2, ',', ''), '0'), ',') . ' × ' . $l['nom'], (array) ($o['lignes'] ?? []));
    $j = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($o['jour'] ?? '')) ? amJourLong((string) $o['jour']) . ' ' . substr((string) $o['jour'], 0, 4) . ((string) ($o['heure'] ?? '') !== '' ? ' à ' . $o['heure'] : '') : 'non précisé';
    $lieu = !empty($o['retrait']) ? 'retrait au magasin' : 'livraison' . trim(' ' . implode(' ', array_filter([(string) ($o['livraison']['rue'] ?? ''), (string) ($o['livraison']['cp'] ?? ''), (string) ($o['livraison']['ville'] ?? '')])));
    return "L'offre n° " . (int) $o['id'] . ' « ' . (string) ($o['nom'] ?? '') . " » — client : " . (string) ($o['client']['nom'] ?? '') . (!empty($o['client']['b2b']) ? ' (entreprise)' : '')
        . "\n  jour : " . $j . ' · ' . $lieu . "\n  produits : " . ($lignes ? implode(', ', $lignes) : 'aucun')
        . "\n  total TTC : " . number_format((float) ($o['total'] ?? 0), 2, ',', ' ') . ' €' . ((float) ($o['livraison']['frais'] ?? 0) > 0 ? ' (livraison comprise)' : '')
        . "\n  conditions : " . ((string) ($o['conditions'] ?? '') !== '' ? (string) $o['conditions'] : 'aucune');
}

/** La réponse d'un client, lue par l'IA : [lecture nette, erreur|null]. Sans IA : le résumé est l'objet, rien n'est préparé. */
function oaLireReponse(array $c, array $o, array $e, int $now): array
{
    $vide = ['resume' => mb_substr($e['objet'] !== '' ? $e['objet'] : '(sans objet)', 0, 160), 'demande' => 'autre', 'accepte' => false, 'reponse' => '', 'garde' => ''];
    if (!class_exists('Anthropic') || !Anthropic::configured()) { return [$vide, 'l’IA n’est pas branchée']; }
    $txt = oaOffreTexte($o) . "\n\nLa réponse du client — de : " . trim(($e['de']['nom'] ?? '') . ' <' . ($e['de']['adresse'] ?? '') . '>') . ' · objet : ' . ($e['objet'] !== '' ? $e['objet'] : '(sans objet)')
        . ($e['date'] ? ' · reçue le ' . date('d/m/Y H:i', (int) strtotime($e['date'])) : '') . "\n« " . ($e['debut'] !== '' ? $e['debut'] : '(vide)') . ' »';
    $r = Anthropic::json(oaReponseConsigne($c, $now), $txt, oaReponseSchema(), 3000, null, 90);
    if ($r['erreur'] !== null || !is_array($r['json'] ?? null)) { return [$vide, (string) ($r['erreur'] ?? 'réponse illisible')]; }
    $x = $r['json'];
    $demande = in_array($x['demande'] ?? '', OA_DEMANDES, true) ? (string) $x['demande'] : 'autre';
    $garde = array_key_exists((string) ($x['garde'] ?? ''), OA_GARDES) ? (string) $x['garde'] : '';
    return [['resume' => trim(mb_substr((string) ($x['resume'] ?? ''), 0, 160)) ?: $vide['resume'], 'demande' => $demande,
        'accepte' => !empty($x['accepte']) && $demande === 'accepte', 'reponse' => trim(mb_substr((string) ($x['reponse'] ?? ''), 0, 4000)), 'garde' => $garde], null];
}

/** L'offre en cours à laquelle un e-mail répond : celle qu'il cite, sinon la plus récente de cet expéditeur. */
function oaOffreDe(array $offres, string $de, string $objet, int $now): ?array
{
    $cours = array_values(array_filter($offres, static fn ($o) => ($o['etat'] ?? '') === 'cours' && (oaT((string) ($o['cree'] ?? '')) ?? $now) >= $now - OA_REPONSE_FENETRE * 86400));
    foreach (bmOffresCitees($objet) as $n) { foreach ($cours as $o) { if ((int) $o['id'] === $n) { return $o; } } }
    $du = array_values(array_filter($cours, static fn ($o) => oaContacts($o)[0] === $de));
    usort($du, static fn ($a, $b) => (int) $b['id'] <=> (int) $a['id']);
    return $du[0] ?? null;
}

/**
 * Les e-mails arrivés dans la réception depuis le dernier passage : ceux d'un client d'une offre en cours (ou qui citent
 * son numéro) deviennent une réponse à valider, lue par l'IA ; les relances de l'offre s'arrêtent. Au premier passage
 * après l'allumage, il part du dernier e-mail présent (jamais l'arriéré).
 */
function oaLireReponses(string $shop, array $c, array $reg, array $offres, int $now): array
{
    $s = bmImap($c);
    $s->ouvrirDossier('INBOX');
    $val = (int) ($s->infos['uidvalidity'] ?? 0); $suivant = (int) ($s->infos['uidnext'] ?? 0);
    if ($reg['uidvalidity'] !== $val || $suivant === 0) {
        $dernier = max(0, $suivant - 1);
        if ($suivant === 0) { $t = $s->chercher(['ALL']); $dernier = $t ? max($t) : 0; }
        Db::exec('UPDATE panel_offre_agent SET uidvalidity = ?, dernier_uid = ?, maj_le = ? WHERE shop_id = ?', [$val, $dernier, oaSql($now), $shop]);
        return ['départ' => $dernier];
    }
    $dernier = $reg['dernier_uid'];
    $nouveaux = array_slice(array_values(array_filter($s->chercher(['UID ' . ($dernier + 1) . ':*']), static fn ($u) => $u > $dernier)), 0, 40);
    $out = ['reponses' => 0];
    if (!$nouveaux) { return $out; }
    $tetes = $s->lire($nouveaux, 'UID BODY.PEEK[HEADER.FIELDS (' . BM_ENTETES_ROBOT . ')]');
    $lus = 0;
    foreach ($nouveaux as $uid) {
        [$e] = bmMimeCouper((string) ($tetes[$uid]['BODY[HEADER]'] ?? ''));
        $de = bmAdresses($e['reply-to'] ?? '')[0] ?? (bmAdresses($e['from'] ?? '')[0] ?? null);
        $objet = bmEntete($e['subject'] ?? '');
        $o = $de !== null && !bmRobot($e, $de, $c) ? oaOffreDe($offres, strtolower($de['adresse']), $objet, $now) : null;
        if ($o !== null) {
            if ($lus >= OA_LOT) { break; }   // la suite au passage suivant : dernier_uid n'avance pas au-delà
            $lus++;
            $ap = bmApercus($s, [$uid], 1500)[$uid] ?? ['de' => $de, 'objet' => $objet, 'date' => null, 'debut' => ''];
            $ap['de'] = $de;
            [$l, $err] = oaLireReponse($c, $o, $ap, $now);
            $recu = $ap['date'] ? (int) strtotime((string) $ap['date']) : $now;
            oaAjouter($shop, (int) $o['id'], (int) $o['id'] . ':reponse:' . $val . ':' . $uid, 'reponse', 'email', 'a_valider', strtolower($de['adresse']),
                'Re: ' . preg_replace('/^\s*(re|tr|fw|fwd|aw)\s*:\s*/i', '', $objet !== '' ? $objet : 'Notre offre n° ' . (int) $o['id']), $l['reponse'],
                ['uid' => $uid, 'val' => $val, 'nom' => (string) ($de['nom'] ?? ''), 'recu' => date('c', $recu), 'resume' => $l['resume'], 'demande' => $l['demande'],
                    'accepte' => $l['accepte'], 'garde' => $l['garde'], 'ia' => $err], null, $now, $err !== null ? 'réponse non préparée : ' . $err : null);
            oaAnnuler($shop, (int) $o['id'], 'le client a répondu', $now, ['relance1', 'relance2', 'appeler']);
            $out['reponses']++;
            $s->ouvrirDossier('INBOX');
        }
        Db::exec('UPDATE panel_offre_agent SET dernier_uid = ?, maj_le = ? WHERE shop_id = ?', [$uid, oaSql($now), $shop]);
    }
    return $out;
}

/* --- l'horloge -------------------------------------------------------------------------------------------------- */

/** Un passage pour un magasin : les réponses d'abord (elles arrêtent les relances), le plan, puis ce qui part seul. */
function oaTourner(string $shop, array $c, ?int $now = null): array
{
    $now = $now ?? oaMaintenant();
    $reg = oaReglage($shop);
    if ($reg['mode'] <= 0) { return ['éteint' => true]; }
    $offres = bmOffres((int) $shop);
    if ($offres === null) { return ['erreur' => 'les offres ne se lisent pas dans TF Buddy']; }
    $r = [];
    try { $r['reponses'] = oaLireReponses($shop, $c, $reg, $offres, $now); }
    catch (Throwable $e) { $r['reponses'] = 'erreur : ' . $e->getMessage(); }
    $r['plan'] = oaPlanifier($shop, $c, oaReglage($shop), $offres, $now);
    $r['envois'] = oaEnvoyerDus($shop, $c, oaReglage($shop), $offres, $now);
    return $r;
}

/** L'horloge de la boîte (bmCron) : l'allumage par défaut (oaAllumerReseau), puis chaque magasin dont le Spécialiste vente est allumé. */
function oaCron(): array
{
    oaTables();
    $rapport = [];
    if (function_exists('accesMagasins')) {
        try {
            $a = oaAllumerReseau(array_keys(accesMagasins()), static fn (string $s) => bmCompte($s), oaMaintenant());
            if ($a) { $rapport['allumés par défaut'] = implode(', ', $a); }
        } catch (Throwable $e) { $rapport['allumage par défaut'] = 'erreur : ' . $e->getMessage(); }
    }
    foreach (Db::rows('SELECT shop_id FROM panel_offre_agent WHERE mode > 0') as $x) {
        $shop = (string) $x['shop_id'];
        $c = bmCompte($shop);
        if ($c === null) { $rapport[$shop] = 'boîte non reliée'; continue; }
        try { $rapport[$shop] = oaTourner($shop, $c); }
        catch (Throwable $e) { $rapport[$shop] = 'erreur : ' . $e->getMessage(); }
    }
    return $rapport;
}

/* --- ce que l'écran lit ----------------------------------------------------------------------------------------- */

/** Le portrait du poste à son humeur (1 très content … 5 pas content du tout), en data URL, ou null. */
function oaPortrait(int $h): ?string
{
    $f = (function_exists('depotRacine') ? depotRacine() : dirname(__DIR__, 2)) . '/trooper/public/trooper/metiers/' . OA_POSTE['fichier'] . OA_HUMEURS[max(1, min(5, $h))] . '.svg';
    return is_file($f) ? 'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents($f)) : null;
}

/** Ce que dit la colonne Suivi d'une offre : [texte, sous-texte, ton : ac (à vous) | ok (le client accepte) | gr (prévu)], ou null. */
function oaSuiviOffre(array $o, array $pas, array $reg, int $now): ?array
{
    $id = (int) $o['id'];
    $att = static fn (string $etape, string $etat = 'a_valider') => array_values(array_filter($pas, static fn ($p) => $p['etape'] === $etape && $p['etat'] === $etat));
    $canaux = static fn (array $L) => implode(' et ', array_map(static fn ($p) => $p['canal'] === 'sms' ? 'SMS' : 'e-mail', $L));
    $info = static fn ($p) => json_decode((string) ($p['info'] ?? ''), true) ?: [];
    if ($r = $att('reponse')) {
        // Plusieurs réponses attendent : celle où le client accepte d'abord, sinon la dernière.
        $acc = array_values(array_filter($r, static fn ($p) => !empty($info($p)['accepte'])));
        $p = $acc ? $acc[count($acc) - 1] : $r[count($r) - 1];
        $i = $info($p);
        return [!empty($i['accepte']) ? 'accepte · réponse prête' : ($p['texte'] !== '' ? 'réponse prête' : 'le client a répondu'),
            'e-mail reçu ' . oaQuand((int) (oaT((string) ($i['recu'] ?? '')) ?? $now), $now), !empty($i['accepte']) ? 'ok' : 'ac'];
    }
    $echecs = array_values(array_filter($pas, static fn ($p) => $p['etat'] === 'echec'));
    if ($echecs) { return ['échec : ' . $canaux([$echecs[0]]), mb_substr((string) $echecs[0]['raison'], 0, 60), 'ac']; }
    if ($e = $att('envoi')) { return ['à envoyer', ucfirst($canaux($e)) . (count($e) > 1 ? ' prêts' : ' prêt'), 'ac']; }
    foreach (['relance1' => 'première', 'relance2' => 'seconde'] as $k => $n) { if ($e = $att($k)) { return ['relance à valider', $n . ' · ' . $canaux($e), 'ac']; } }
    if ($att('appeler')) { return ['à appeler', '2 relances sans réponse', 'ac']; }
    if (($o['etat'] ?? '') !== 'cours') { return null; }
    $fait = array_values(array_filter($pas, static fn ($p) => $p['etat'] === 'envoye'));
    $dernier = $fait ? $fait[count($fait) - 1] : null;
    $deja = $dernier === null ? '' : ($dernier['etape'] === 'envoi' ? 'envoyée ' : ($dernier['etape'] === 'reponse' ? 'répondu ' : 'relancée ')) . oaQuand((int) oaT($dernier['fait_le']), $now);
    foreach (['relance1', 'relance2'] as $k) { if ($e = $att($k, 'prevu')) { return ['relance ' . oaJourCourt(oaProchaineFenetre(max($now, (int) oaT($e[0]['prevu_le'])))), $deja, 'gr']; } }
    if ($reg['mode'] > 0) {
        $p = oaProchain($o, $pas, $reg['depuis'], $now);
        if ($p['suivant'] !== null && !oaPassee($o, $now)) {
            if ($p['suivant'] === 'appeler') { return ['appel ' . oaJourCourt(max($now, (int) $p['du'])), $deja, 'gr']; }
            if (!oaProche($o, $now)) { return ['relance ' . oaJourCourt(oaProchaineFenetre(max($now, (int) $p['du']))), $deja !== '' ? $deja : 'créée ' . oaQuand((int) $p['base'], $now), 'gr']; }
        }
        if ($p['stop'] === 'écartée') { return ['suivi arrêté', 'écartée par le magasin', 'gr']; }
    }
    return $dernier !== null ? [$deja, '', 'gr'] : null;
}

/**
 * GET /offres-suivi : le poste et son humeur, le mode, les chiffres, le suivi de chaque offre. Avec la boîte ($c) et le poste
 * allumé, l'écran planifie d'abord (oaPlanifier : rien ne part, rien ne se lit dans la réception) : une offre qu'on vient de
 * créer est « à envoyer » sans attendre l'horloge.
 */
function oaLire(string $shop, ?int $now = null, ?array $c = null, ?array $lues = null): array
{
    $now = $now ?? oaMaintenant();
    $reg = oaReglage($shop);
    $offres = $lues ?? bmOffres((int) $shop);
    if ($c !== null && $reg['mode'] > 0 && $offres !== null) { oaPlanifier($shop, $c, $reg, $offres, $now); }
    $tous = oaPas($shop);
    $suivi = []; $aValider = 0; $relances = 0; $appels = 0; $vieux = false;
    $suivies = 0; $conv = 0; $convTotal = 0.0;
    foreach ($offres ?? [] as $o) {
        $id = (int) $o['id']; $pas = $tous[$id] ?? [];
        $s = oaSuiviOffre($o, $pas, $reg, $now);
        if ($s !== null) { $suivi[(string) $id] = ['texte' => $s[0], 'sous' => $s[1], 'ton' => $s[2]]; }
        $attend = array_filter($pas, static fn ($p) => in_array($p['etat'], ['a_valider', 'echec'], true));
        if (array_filter($attend, static fn ($p) => $p['etape'] !== 'appeler')) { $aValider++; }
        if (array_filter($attend, static fn ($p) => $p['etape'] === 'appeler')) { $appels++; }
        foreach ($attend as $p) { if ((int) oaT($p['cree_le']) < $now - 86400) { $vieux = true; } }
        if ($s !== null && $s[2] === 'gr' && str_starts_with($s[0], 'relance ')) { $relances++; }
        // Les 30 derniers jours : les offres à qui il a écrit, et celles d'entre elles qui sont devenues des commandes.
        if (array_filter($pas, static fn ($p) => $p['etat'] === 'envoye' && (int) oaT($p['fait_le']) >= $now - 30 * 86400)) {
            $suivies++;
            if (($o['etat'] ?? '') === 'conv') { $conv++; $convTotal += (float) ($o['total'] ?? 0); }
        }
    }
    // L'humeur suit les faits (comme Troop) : la conversion des offres suivies sur 30 jours ; neutre sous 3 offres ; un cran
    // de moins si quelque chose attend le magasin depuis plus d'un jour.
    $taux = $suivies ? $conv / $suivies : null;
    $h = $suivies < 3 ? 3 : ($taux >= 0.5 ? 1 : ($taux >= 0.35 ? 2 : ($taux >= 0.2 ? 3 : ($taux >= 0.1 ? 4 : 5))));
    if ($vieux) { $h = min(5, $h + 1); }
    if ($reg['mode'] === 0) { $h = 3; }
    $hor = setting('boiteHorloge', null);
    return ['poste' => OA_POSTE['nom'], 'code' => OA_POSTE['code'], 'humeur' => $h, 'portrait' => oaPortrait($h),
        'mode' => $reg['mode'], 'modes' => OA_MODES, 'depuis' => $reg['depuis'] ? date('c', (int) oaT($reg['depuis'])) : null,
        'ia' => class_exists('Anthropic') && Anthropic::configured(), 'sms' => function_exists('smsFournisseur') && smsFournisseur() !== null,
        'horloge' => is_array($hor) ? ($hor['le'] ?? null) : null, 'offresLues' => $offres !== null,
        'chiffres' => ['aValider' => $aValider, 'relances' => $relances, 'aAppeler' => $appels, 'converties' => $conv, 'suivies' => $suivies, 'convertiesTotal' => round($convTotal, 2)],
        'suivi' => (object) $suivi, 'moments' => OA_MOMENTS,
        'regles' => ['heures' => [OA_HEURE_DEBUT, OA_HEURE_FIN], 'dimanche' => false, 'margeEvenement' => OA_MARGE_EVENEMENT,
            'jours' => ['sms' => OA_JOURS_SMS, 'email' => OA_JOURS_MAIL, 'appel' => OA_JOURS_APPEL]]];
}

const OA_HUMEUR_NOMS = [1 => 'très content', 2 => 'content', 3 => 'neutre', 4 => 'pas content', 5 => 'pas content du tout'];

/**
 * GET /reseau/offres-suivi (au siège seulement : « /reseau » n'est pas dans ACCES_FRANCHISE ; 04/12/2026, Sam : « ajoute le
 * suivi des offres dans la fiche du poste Troop ») : ce que Troop, le Spécialiste vente, lit pour « où en sont les offres des
 * magasins ? ». Chaque magasin qui a déjà eu le poste : le mode, les chiffres et l'humeur de la bande du dashboard (le même
 * calcul, oaLire, sans la boîte : rien ne se planifie, rien ne part, la réception n'est pas lue), et les offres qui attendent
 * le magasin (n°, nom, jour de l'événement, ce qui attend comme le dit la colonne Suivi, depuis quand). Ni e-mail, ni
 * téléphone, ni texte des messages. En lecture : envoyer, relancer, répondre et convertir restent au magasin.
 */
function oaReseau(?int $now = null): array
{
    oaTables();
    $now = $now ?? oaMaintenant();
    $magasins = [];
    $tot = ['allumes' => 0, 'aValider' => 0, 'aAppeler' => 0, 'relances' => 0, 'suivies' => 0, 'converties' => 0, 'attendentDepuisPlusDUnJour' => 0];
    foreach (Db::rows('SELECT shop_id FROM panel_offre_agent ORDER BY CAST(shop_id AS UNSIGNED), shop_id') as $x) {
        $shop = (string) $x['shop_id'];
        $offres = bmOffres((int) $shop);
        $l = oaLire($shop, $now, null, $offres);
        $tous = oaPas($shop);
        $attend = [];
        foreach ($offres ?? [] as $o) {
            $id = (int) $o['id'];
            $s = ((array) $l['suivi'])[(string) $id] ?? null;
            if (!$s || $s['ton'] === 'gr') { continue; }
            $dates = array_map(static fn ($p) => (int) oaT($p['cree_le']), array_filter($tous[$id] ?? [], static fn ($p) => in_array($p['etat'], ['a_valider', 'echec'], true)));
            $depuis = $dates ? min($dates) : null;
            if ($depuis !== null && $depuis < $now - 86400) { $tot['attendentDepuisPlusDUnJour']++; }
            $attend[] = ['offre' => $id, 'nom' => (string) ($o['nom'] ?? ''), 'evenement' => ($o['jour'] ?? '') !== '' ? $o['jour'] : null, 'suivi' => $s['texte'],
                'detail' => $s['sous'], 'clientAccepte' => $s['ton'] === 'ok', 'depuis' => $depuis !== null ? date('c', $depuis) : null];
        }
        usort($attend, static fn ($a, $b) => strcmp((string) $a['depuis'], (string) $b['depuis']));
        $ch = $l['chiffres'];
        if ($l['mode'] > 0) { $tot['allumes']++; }
        foreach (['aValider', 'aAppeler', 'relances', 'suivies', 'converties'] as $k) { $tot[$k] += (int) $ch[$k]; }
        $magasins[] = ['shop' => $shop, 'magasin' => function_exists('accesNomMagasin') ? accesNomMagasin($shop) : 'Magasin ' . $shop,
            'mode' => $l['mode'], 'modeNom' => OA_MODES[$l['mode']] ?? '', 'depuis' => $l['depuis'], 'boiteReliee' => bmCompte($shop) !== null,
            'offresLues' => $l['offresLues'], 'humeur' => $l['humeur'], 'humeurNom' => OA_HUMEUR_NOMS[$l['humeur']] ?? '',
            'chiffres' => $ch, 'attendLeMagasin' => $attend];
    }
    $hor = setting('boiteHorloge', null);
    return ['poste' => OA_POSTE['nom'], 'code' => OA_POSTE['code'], 'le' => date('c', $now),
        'horloge' => is_array($hor) ? ($hor['le'] ?? null) : null, 'reseau' => $tot, 'magasins' => $magasins,
        'regles' => ['relanceSms' => OA_JOURS_SMS, 'relanceEmail' => OA_JOURS_MAIL, 'appel' => OA_JOURS_APPEL,
            'heures' => [OA_HEURE_DEBUT, OA_HEURE_FIN], 'jamaisSeul' => 'l’envoi de l’offre, une réponse, un prix, une remise, un produit, une conversion']];
}

/* --- dans l'Assistant IA (05/12/2026, maquette docs/maquettes/assistant-offres ; Sam : « décide au mieux ») ----------
 * Le Spécialiste vente de la rangée des agents (src/assistant_agents.php) est le même poste : ses « à faire » commencent
 * par ce qui attend le magasin dans Vendre › Offres, et son moteur lit les offres avec l'outil `offres_clients`. Le même
 * calcul que la bande (oaLire), sans la boîte : rien ne se planifie, rien ne part ; ni e-mail, ni téléphone, ni texte des
 * messages. Envoyer, relancer, répondre et convertir restent dans Vendre › Offres. */

/** Les « à faire » des offres, en tête de ceux du Spécialiste vente : rien pour un magasin qui ne l'a jamais allumé ou l'a éteint. */
function oaAFaire(int $shop, ?int $now = null, ?array $offres = null): array
{
    try {
        oaTables();
        $s = (string) $shop;
        if (Db::row('SELECT shop_id FROM panel_offre_agent WHERE shop_id = ?', [$s]) === null) { return []; }
        $l = oaLire($s, $now, null, $offres ?? bmOffres($shop));
        if ($l['mode'] === 0) { return []; }
        $ch = $l['chiffres'];
        $n = static fn (int $k) => $k . ' offre' . ($k > 1 ? 's' : '');
        $out = [];
        if ((int) $ch['aValider'] > 0) {
            $out[] = ['faire' => 'Valider les messages préparés', 'raison' => $n((int) $ch['aValider']) . ' : le message est écrit, il attend votre accord',
                'vue' => 'offres', 'bouton' => 'Ouvrir les offres'];
        }
        if ((int) $ch['aAppeler'] > 0) {
            $out[] = ['faire' => (int) $ch['aAppeler'] > 1 ? 'Appeler les clients' : 'Appeler le client', 'raison' => $n((int) $ch['aAppeler']) . ' sans réponse après deux relances',
                'vue' => 'offres', 'bouton' => 'Ouvrir les offres'];
        }
        return $out;
    } catch (Throwable $e) {
        error_log('offres, à-faire de l’assistant : ' . $e->getMessage());
        return [];
    }
}

/** L'outil du moteur du Spécialiste vente (ajouté à la FIN d'amOutils : l'ordre fait partie du préfixe gardé). */
function oaOutils(): array
{
    return [[
        'name' => 'offres_clients',
        'description' => 'Les offres (devis) du magasin à ses clients et leur suivi par le Spécialiste vente dans Vendre › Offres : combien sont en cours, devenues des commandes, archivées ; '
            . 'les offres en cours une à une (n°, événement, montant, où en est le suivi) ; ce qui attend le franchisé (un message préparé à valider, un client à appeler) ; '
            . 'la conversion des offres suivies sur 30 jours. À appeler pour « où en sont mes offres ? », « qui dois-je relancer ? », « mes devis deviennent-ils des commandes ? ». '
            . 'En lecture : rien ne part ; envoyer, relancer, répondre et convertir se font dans Vendre › Offres.',
        'input_schema' => ['type' => 'object', 'properties' => new stdClass()],
    ]];
}

/** Exécute `offres_clients` ; null pour un autre outil. */
function oaOutil(string $nom, array $in, int $sid, ?int $now = null, ?array $offres = null): ?array
{
    if ($nom !== 'offres_clients') { return null; }
    unset($in);
    oaTables();
    $now = $now ?? oaMaintenant();
    $offres = $offres ?? (function_exists('bmOffres') ? bmOffres($sid) : null);
    if ($offres === null) { return ['erreur' => 'Les offres ne se lisent pas pour le moment.']; }
    $s = (string) $sid;
    $l = oaLire($s, $now, null, $offres);
    $jamais = Db::row('SELECT shop_id FROM panel_offre_agent WHERE shop_id = ?', [$s]) === null;
    $tous = oaPas($s);
    $par = ['cours' => 0, 'conv' => 0, 'arch' => 0];
    $montant = 0.0;
    $enCours = []; $commandes = [];
    foreach ($offres as $o) {
        $e = (string) ($o['etat'] ?? '');
        if (isset($par[$e])) { $par[$e]++; }
        $ligne = ['offre' => (int) $o['id'], 'nom' => (string) ($o['nom'] ?? ''), 'evenement' => ($o['jour'] ?? '') !== '' ? $o['jour'] : null,
            'montant' => round((float) ($o['total'] ?? 0), 2)];
        if ($e === 'conv') { $montant += $ligne['montant']; $commandes[] = $ligne; continue; }
        if ($e !== 'cours') { continue; }
        $sv = ((array) $l['suivi'])[(string) $o['id']] ?? null;
        $att = array_map(static fn ($p) => (int) oaT($p['cree_le']), array_filter($tous[(int) $o['id']] ?? [], static fn ($p) => in_array($p['etat'], ['a_valider', 'echec'], true)));
        $enCours[] = $ligne + ['suivi' => $sv['texte'] ?? null, 'detail' => $sv['sous'] ?? null, 'clientAccepte' => ($sv['ton'] ?? '') === 'ok',
            'attendLeMagasinDepuis' => $att ? date('c', min($att)) : null];
    }
    usort($enCours, static fn ($a, $b) => strcmp((string) $a['evenement'], (string) $b['evenement']));
    usort($commandes, static fn ($a, $b) => strcmp((string) $b['evenement'], (string) $a['evenement']));
    $ch = $l['chiffres'];
    return ['offres' => ['enCours' => $par['cours'], 'devenuesCommandes' => $par['conv'], 'archivees' => $par['arch'], 'montantDesCommandes' => round($montant, 2)],
        'suiviParLeSpecialisteVente' => $jamais ? 'jamais allumé dans ce magasin' : (OA_MODES[$l['mode']] ?? ''),
        'attendLeMagasin' => ['messagesAValider' => (int) $ch['aValider'], 'clientsAAppeler' => (int) $ch['aAppeler']],
        'trenteDerniersJours' => ['offresSuivies' => (int) $ch['suivies'], 'devenuesCommandes' => (int) $ch['converties'], 'montant' => (float) $ch['convertiesTotal']],
        'offresEnCours' => array_slice($enCours, 0, 15), 'dernieresCommandes' => array_slice($commandes, 0, 3),
        'ouAgir' => 'Vendre › Offres'];
}

/** Une ligne du fil, pour l'écran. */
function oaPasEcran(array $p): array
{
    $i = json_decode((string) ($p['info'] ?? ''), true) ?: [];
    $iso = static fn ($v) => $v ? date('c', (int) oaT((string) $v)) : null;
    return ['id' => (int) $p['id'], 'etape' => $p['etape'], 'canal' => $p['canal'], 'etat' => $p['etat'], 'a' => $p['a'], 'objet' => $p['objet'], 'texte' => $p['texte'],
        'raison' => $p['raison'], 'prevu' => $iso($p['prevu_le']), 'fait' => $iso($p['fait_le']), 'cree' => $iso($p['cree_le']),
        'recu' => $i['recu'] ?? null, 'resume' => $i['resume'] ?? null, 'demande' => $i['demande'] ?? null, 'accepte' => !empty($i['accepte']),
        'garde' => isset($i['garde']) && $i['garde'] !== '' ? (OA_GARDES[$i['garde']] ?? null) : null, 'nom' => $i['nom'] ?? null,
        // L'e-mail du client dans la réception, pour y répondre soi-même (la boîte : intention « repondre »).
        'mail' => $p['etape'] === 'reponse' && (int) ($i['uid'] ?? 0) > 0 ? ['dossier' => 'INBOX', 'uid' => (int) $i['uid']] : null];
}

/** GET /offres-suivi/fil?id= : le fil d'une offre du magasin, et ce qui l'attend. */
function oaFil(string $shop, int $id, ?int $now = null): array
{
    $now = $now ?? oaMaintenant();
    if ($id <= 0) { return bmErreur(422, 'L’offre est attendue.'); }
    $reg = oaReglage($shop);
    $pas = oaPas($shop, $id)[$id] ?? [];
    $o = null;
    foreach (bmOffres((int) $shop) ?? [] as $x) { if ((int) $x['id'] === $id) { $o = $x; } }
    $prochain = null;
    if ($o !== null && $reg['mode'] > 0 && ($o['etat'] ?? '') === 'cours') {
        $p = oaProchain($o, $pas, $reg['depuis'], $now);
        if ($p['suivant'] !== null && !oaPassee($o, $now) && ($p['suivant'] === 'appeler' || !oaProche($o, $now))) {
            $prochain = ['etape' => $p['suivant'], 'le' => date('c', $p['suivant'] === 'appeler' ? max($now, (int) $p['du']) : oaProchaineFenetre(max($now, (int) $p['du'])))];
        }
    }
    $L = array_map('oaPasEcran', array_values(array_filter($pas, static fn ($p) => $p['etape'] !== 'arret')));
    return ['id' => $id, 'mode' => $reg['mode'], 'fil' => $L, 'prochain' => $prochain, 'ecartee' => isset($pas[$id . ':arret']),
        'attend' => array_values(array_filter($L, static fn ($p) => in_array($p['etat'], ['a_valider', 'echec'], true)))];
}

/* --- ce que le magasin fait --------------------------------------------------------------------------------------- */

/** POST /offres-suivi : le mode ; envoyer, écarter, « appelé ». */
function oaEcrire(string $shop, array $c, array $b, ?int $now = null): array
{
    $now = $now ?? oaMaintenant();
    $a = (string) ($b['action'] ?? '');
    if ($a === '' && array_key_exists('mode', $b)) { return oaModeEcrire($shop, (int) $b['mode'], $now, $c); }
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array) ($b['ids'] ?? [])), static fn ($i) => $i > 0))), 0, 6);
    if (!$ids) { return bmErreur(422, 'Rien de désigné.'); }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $L = Db::rows('SELECT * FROM panel_offre_suivi WHERE shop_id = ? AND id IN (' . $ph . ') ORDER BY id', array_merge([$shop], $ids));
    if (count($L) !== count($ids)) { return bmErreur(404, 'Ce pas n’est pas un pas de ce magasin.'); }
    $offre = (int) $L[0]['offre_id'];
    foreach ($L as $p) { if ((int) $p['offre_id'] !== $offre) { return bmErreur(422, 'Une offre à la fois.'); } }
    if ($a === 'envoyer') {
        // L'envoi et les relances d'une offre qui attend l'accord du siège ne partent pas (12/12/2026, src/offres_plafond.php) :
        // l'offre relue dans TF Buddy. La réponse préparée au client et l'appel restent libres. Illisible, l'envoi n'est pas
        // retenu (l'e-mail joint le PDF de TF Buddy, il échouera de lui-même).
        if (function_exists('oplGarde') && function_exists('ocMienne') && array_filter($L, static fn ($p) => in_array($p['etape'], OA_ETAPES_OFFRE, true))) {
            [$o] = ocMienne((int) $shop, $offre);
            if ($o === null) { error_log('[offres plafond] offre n° ' . $offre . ' du magasin ' . $shop . ' illisible : envoi sans contrôle du plafond'); }
            elseif (($g = oplGarde((int) $shop, $o)) !== null) { return bmErreur($g[0], $g[1]); }
        }
        $res = []; $textes = is_array($b['textes'] ?? null) ? $b['textes'] : [];
        foreach ($L as $p) {
            if (!in_array($p['etat'], ['a_valider', 'echec', 'prevu'], true) || $p['etape'] === 'appeler') { return bmErreur(409, 'Déjà parti, ou plus à envoyer.'); }
            $t = is_array($textes[(string) $p['id']] ?? null) ? $textes[(string) $p['id']] : [];
            $objet = isset($t['objet']) ? trim(mb_substr((string) $t['objet'], 0, 250)) : null;
            $texte = isset($t['texte']) ? rtrim(mb_substr((string) $t['texte'], 0, 20000)) : null;
            if (($texte ?? (string) $p['texte']) === '') { return bmErreur(422, 'Le message est vide : « Modifier » pour l’écrire.'); }
            if ($p['canal'] === 'sms' && $texte !== null) { $texte = mb_substr($texte, 0, OA_SMS_MAX); }
            try { $res[] = ['id' => (int) $p['id'], 'resultat' => oaEnvoyerPas($shop, $c, $p, $now, $objet, $texte, ['a_valider', 'echec', 'prevu'])]; }
            catch (OplOffreBloquee $e) { return bmErreur(409, $e->getMessage()) + ['fil' => oaFil($shop, $offre, $now)]; }
        }
        $errs = Db::rows('SELECT raison FROM panel_offre_suivi WHERE shop_id = ? AND etat = ? AND id IN (' . $ph . ')', array_merge([$shop, 'echec'], $ids));
        if ($errs) { return bmErreur(502, 'Pas parti : ' . implode(' ; ', array_map(static fn ($e) => (string) $e['raison'], $errs)) . '.') + ['fil' => oaFil($shop, $offre, $now)]; }
        return ['ok' => true, 'envois' => $res, 'fil' => oaFil($shop, $offre, $now)];
    }
    if ($a === 'ecarter') {
        foreach ($L as $p) {
            Db::exec('UPDATE panel_offre_suivi SET etat = ?, raison = ?, maj_le = ? WHERE id = ? AND etat IN (?, ?, ?)', ['annule', 'écarté par le magasin', oaSql($now), (int) $p['id'], 'a_valider', 'prevu', 'echec']);
        }
        // Écarter l'envoi ou une relance arrête le suivi de l'offre ; écarter une réponse laisse le magasin y répondre lui-même.
        if (array_filter($L, static fn ($p) => $p['etape'] !== 'reponse')) {
            oaAjouter($shop, $offre, $offre . ':arret', 'arret', '', 'fait', '', '', '', null, null, $now, 'écartée par le magasin');
            oaAnnuler($shop, $offre, 'suivi arrêté par le magasin', $now);
        }
        return ['ok' => true, 'fil' => oaFil($shop, $offre, $now)];
    }
    if ($a === 'appele') {
        foreach ($L as $p) {
            if ($p['etape'] !== 'appeler') { return bmErreur(422, 'Seul un appel se marque « appelé ».'); }
            Db::exec('UPDATE panel_offre_suivi SET etat = ?, fait_le = ?, maj_le = ? WHERE id = ? AND etat = ?', ['fait', oaSql($now), oaSql($now), (int) $p['id'], 'a_valider']);
        }
        return ['ok' => true, 'fil' => oaFil($shop, $offre, $now)];
    }
    return bmErreur(422, 'action inconnue');
}

/**
 * Le mode. Allumé (depuis « Éteint ») : il part de maintenant — les offres créées avant ne sont pas renvoyées, la réception
 * se lit à partir du prochain e-mail. « Relance seul » ↔ « Prépare » : les relances qui attendent suivent le mode.
 */
function oaModeEcrire(string $shop, int $mode, int $now, ?array $c = null): array
{
    if (!isset(OA_MODES[$mode])) { return bmErreur(422, 'Ce mode n’existe pas.'); }
    oaModePoser($shop, $mode, $now);
    return ['ok' => true] + oaLire($shop, $now, $c);
}

/** Le mode en base, ses relances qui attendent, le jeton de l'horloge et le journal ($pourquoi : ajouté au journal). */
function oaModePoser(string $shop, int $mode, int $now, string $pourquoi = ''): void
{
    $avant = oaReglage($shop)['mode'];
    Db::exec('INSERT INTO panel_offre_agent (shop_id, mode, depuis, uidvalidity, dernier_uid, maj_le) VALUES (?, ?, ?, 0, 0, ?)'
        . ' ON DUPLICATE KEY UPDATE depuis = IF(VALUES(mode) > 0 AND mode = 0, VALUES(depuis), depuis), uidvalidity = IF(VALUES(mode) > 0 AND mode = 0, 0, uidvalidity),'
        . ' mode = VALUES(mode), maj_le = VALUES(maj_le)', [$shop, $mode, $mode > 0 ? oaSql($now) : null, oaSql($now)]);
    if ($mode === 2) {
        Db::exec('UPDATE panel_offre_suivi SET etat = ?, prevu_le = ?, maj_le = ? WHERE shop_id = ? AND etat = ? AND etape IN (?, ?)',
            ['prevu', oaSql(oaProchaineFenetre($now)), oaSql($now), $shop, 'a_valider', 'relance1', 'relance2']);
    } elseif ($mode === 1) {
        Db::exec('UPDATE panel_offre_suivi SET etat = ?, maj_le = ? WHERE shop_id = ? AND etat = ? AND etape IN (?, ?)', ['a_valider', oaSql($now), $shop, 'prevu', 'relance1', 'relance2']);
    }
    if ($mode > 0) { bmJeton(); }   // l'horloge a besoin de son jeton
    if ($avant !== $mode) { journalAdd('Magasin ' . $shop, 'Offres', null, OA_POSTE['nom'] . ' : ' . OA_MODES[$avant] . ' → ' . OA_MODES[$mode] . $pourquoi); }
}

/**
 * Allumé par défaut (04/12/2026, Sam : « allume le Spécialiste vente dans les dashboards franchisés section offre » ; il
 * était éteint par défaut) : un magasin qui n'a jamais choisi de mode — aucune ligne dans panel_offre_agent — passe en
 * « Prépare, vous validez » dès que sa boîte est reliée. Rien ne part sans son « Envoyer » ; comme un allumage à la main, il
 * part de maintenant (les offres créées avant ne sont pas envoyées, celles en cours ont leurs relances à valider). Un
 * magasin qui a choisi « Éteint » le reste ; sans boîte, il ne peut rien et attend qu'elle soit reliée. Vrai s'il l'a allumé.
 */
const OA_MODE_DEFAUT = 1;

function oaAllumerParDefaut(string $shop, int $now, ?array $c): bool
{
    if ($c === null || Db::row('SELECT shop_id FROM panel_offre_agent WHERE shop_id = ?', [$shop]) !== null) { return false; }
    oaModePoser($shop, OA_MODE_DEFAUT, $now, ' (allumé par défaut)');
    return true;
}

/** L'allumage par défaut, magasin par magasin ($compte : la boîte reliée d'un magasin, ou null). Rend les magasins allumés. */
function oaAllumerReseau(array $shops, callable $compte, int $now): array
{
    $deja = array_flip(array_map(static fn ($r) => (string) $r['shop_id'], Db::rows('SELECT shop_id FROM panel_offre_agent')));
    $allumes = [];
    foreach ($shops as $shop) {
        $shop = (string) $shop;
        if ($shop === '' || isset($deja[$shop])) { continue; }
        if (oaAllumerParDefaut($shop, $now, $compte($shop))) { $allumes[] = $shop; }
    }
    return $allumes;
}

/** Les routes /dashboard/boite/offres-suivi… (appelées par bmRoute, la boîte reliée et ouverte). */
function oaRoute(string $method, string $sous, string $shop, array $c, array $b): ?array
{
    oaTables();
    if ($sous === '/offres-suivi' && $method === 'POST') { return oaEcrire($shop, $c, $b); }
    if ($sous === '/offres-suivi') { oaAllumerParDefaut($shop, oaMaintenant(), $c); return oaLire($shop, null, $c); }
    if ($method === 'GET' && $sous === '/offres-suivi/fil') { return oaFil($shop, (int) ($_GET['id'] ?? 0)); }
    return null;
}
