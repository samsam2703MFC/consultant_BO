<?php
declare(strict_types=1);

/**
 * Assistant IA du dashboard magasin : le RAPPORT d'un agent (05/12/2026, Sam, devant le tableau « ce que chaque agent a
 * comme fonction et ce qu'il doit faire ») :
 *   « Spécialiste vente : les offres ne figurent nulle part dans l'Assistant, alors que c'est lui qui les suit : rajouter.
 *     Spécialiste marketing : informe sur les promotions en cours et fait un rapport (bundle, promotion, carte de fidélité,
 *     récurrence des clients). Contrôle qualité : suit les notes des contrôles qualité. Formateur : s'il y a des produits
 *     en attente de validation de formation. »
 *
 * Les humeurs et les « à faire » d'assistant_agents.php viennent de Troop (ses jauges). Ici, ce que cinq agents savent
 * en plus PARCE QUE LE DASHBOARD LE SAIT DÉJÀ : chacun lit, sur le serveur, la même réponse que la page qui porte le sujet
 * (aucune table lue ici, aucun chiffre calculé deux fois) :
 *
 *   Spécialiste vente      les offres du magasin (src/offres_client.php) et leur suivi (src/offres_agent.php, sans la boîte :
 *                          des comptes, jamais un texte, un e-mail ni un téléphone) ; puis (05/12/2026, « rajoute dans le
 *                          spécialiste des ventes tout ce qui a trait au développement bureau, livraison… via les API
 *                          TF Buddy ») les bureaux en développement (src/bureaux_dev.php), les bureaux livrés
 *                          (src/livraison.php), les entreprises (src/clients_panel.php), les commandes et les tournées du
 *                          jour, de demain et des 7 derniers jours (src/commandes_tournees.php) : ce que ces pages lisent
 *                          à TF Buddy par son API, jamais une table de TF Buddy ; des comptes, jamais un nom
 *   Spécialiste marketing  les promotions en caisse (marketing/src/promos_magasin.php), les bundles lancés (src/bundles.php),
 *                          les cartes de fidélité (marketing/src/fidelite_cartes.php), les profils des clients reconnus
 *                          (marketing/src/fidelite_profils.php, ce qui est déjà lu : rien ne se relit à TF Buddy ici)
 *   Contrôle qualité       les notes des contrôles photo du mois (consultant/src/controles_qualite.php)
 *   Formateur              les formations continues diffusées au magasin (formation/src/formation_continue.php)
 *   Directeur financier    (09/12/2026, « l'agent financier doit pouvoir s'occuper des rappels de paiement et te faire un
 *                          rapport ») les impayés des entreprises et leurs rappels (src/rappels_agent.php, rpLire sans la
 *                          boîte : rien ne se planifie, rien ne part ; des comptes et des montants, aucun nom)
 *
 * Un rapport : des lignes {libelle, valeur, detail, ton: '' | ok | mal, vue, bouton} — un petit tableau où seule la couleur
 * du chiffre parle — et des « à faire » de la forme d'agtAFaire {faire, raison, vue, bouton}, que l'écran ajoute à ceux de
 * Troop. Une source qui ne répond pas : sa ligne dit « pas lu », rien n'est inventé.
 *
 * Une ligne peut porter un `groupe` (« Offres », « Bureaux et entreprises », « Commandes et livraison ») : l'écran en fait
 * un intertitre quand il change.
 *
 * Lu AU CLIC sur l'agent, pas avec la rangée : la fidélité demande plusieurs secondes à TF Buddy. Le rapport du marketing
 * est gardé AGR_GARDE secondes par magasin (`?frais=1` le relit) ; du Spécialiste vente, seuls les entreprises et les
 * 7 derniers jours le sont (ce qui bouge lentement et se lit lentement), le reste se relit à chaque clic.
 *
 *   GET /assistant/magasin/rapport?shop=&agent=[&frais=1]
 *       → {agent, lignes: [...], aFaire: [...], luLe}          (un agent sans rapport : lignes et aFaire vides)
 */

require_once __DIR__ . '/assistant_agents.php';

const AGR_GARDE = 900;              // le rapport du marketing : un quart d'heure
const AGR_OFFRE_VIEILLE = 3;        // jours : une offre en cours sans suite depuis plus de 3 jours se relance (OA_JOURS_SMS)
const AGR_PROMO_FIN = 14;           // jours : une promotion qui finit dans les 14 jours est nommée
const AGR_BUREAU_JOURS = 30;        // jours : « bureaux créés » se compte sur 30 jours
const AGR_SEMAINE = 7;              // jours : les commandes de bureau se comparent aux 7 jours d'avant

/* ---------------------------------------------------------------------------
 * Les outils
 * ------------------------------------------------------------------------- */
/** Une ligne du rapport. */
function agrLigne(string $libelle, string $valeur, string $detail = '', string $ton = '', string $vue = '', string $bouton = ''): array
{
    return ['libelle' => $libelle, 'valeur' => $valeur, 'detail' => $detail, 'ton' => $ton, 'vue' => $vue, 'bouton' => $bouton];
}

/** « 1 offre », « 3 offres » ; le pluriel se donne quand il n'est pas en « s ». */
function agrCompte(int $n, string $un, ?string $plusieurs = null): string
{
    return $n . "\u{a0}" . ($n > 1 ? ($plusieurs ?? $un . 's') : $un);
}

/** Un nombre à la française, une décimale au plus. */
function agrNombre(float $v, int $dec = 1): string
{
    $s = number_format($v, $dec, ',', "\u{202f}");
    return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
}

/** « 30/12 » d'une date ISO ; vide si elle n'en est pas une. */
function agrJour(string $iso): string
{
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) ? $m[3] . '/' . $m[2] : '';
}

/**
 * La réponse d'une route de lecture, demandée sur le serveur comme la page la demande (le `$_GET` de la page, rendu après ;
 * le code HTTP aussi) ; null si le module n'est pas chargé, s'il lève, ou s'il répond une erreur.
 */
function agrLire(string $fonction, array $get): ?array
{
    if (!function_exists($fonction)) { return null; }
    $g = $_GET; $code = http_response_code();
    $_GET = array_map('strval', $get);
    try { $r = $fonction(); }
    catch (Throwable $e) { error_log('rapport d’agent, ' . $fonction . ' : ' . $e->getMessage()); $r = null; }
    finally { $_GET = $g; if (is_int($code)) { http_response_code($code); } }
    return is_array($r) && !isset($r['error']) ? $r : null;
}

/* ---------------------------------------------------------------------------
 * Spécialiste vente : les offres
 * ------------------------------------------------------------------------- */
/**
 * $offres : la liste du magasin (ocNormaliser : etat cours | conv | arch, cree, jour) ; $suivi : oaLire (mode, chiffres)
 * ou null ; $now : l'heure. Éteint, le poste ne relance rien : les offres laissées sans suite sont à relancer par le
 * magasin ; allumé, ce qui attend le magasin est ce qu'il a préparé (à valider) et les clients à appeler : le rapport en
 * donne les comptes, les à-faire sont ceux d'oaAFaire dans la rangée.
 */
function agrVente(?array $offres, ?array $suivi, int $now): array
{
    if ($offres === null) { return ['lignes' => [agrLigne('Offres', 'pas lu', 'les offres ne se lisent pas pour l’instant')], 'aFaire' => []]; }
    $auj = date('Y-m-d', $now);
    $cours = array_values(array_filter($offres, static fn ($o) => is_array($o) && ($o['etat'] ?? '') === 'cours'));
    $passees = 0; $vieilles = 0;
    foreach ($cours as $o) {
        $jour = (string) ($o['jour'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $jour) && $jour < $auj) { $passees++; continue; }
        $cree = strtotime((string) ($o['cree'] ?? ''));
        if ($cree !== false && $cree < $now - AGR_OFFRE_VIEILLE * 86400) { $vieilles++; }
    }
    $depuis = date('Y-m-d H:i:s', $now - 30 * 86400);
    $recentes = array_filter($offres, static fn ($o) => is_array($o) && (string) ($o['cree'] ?? '') >= $depuis);
    $conv = array_filter($recentes, static fn ($o) => ($o['etat'] ?? '') === 'conv');
    $total = array_sum(array_map(static fn ($o) => (float) ($o['total'] ?? 0), $conv));
    $mode = (int) ($suivi['mode'] ?? 0);
    $ch = is_array($suivi['chiffres'] ?? null) ? $suivi['chiffres'] : [];
    $aValider = $mode > 0 ? (int) ($ch['aValider'] ?? 0) : 0;
    $aAppeler = $mode > 0 ? (int) ($ch['aAppeler'] ?? 0) : 0;

    $L = [agrLigne('Offres en cours', (string) count($cours),
        $passees > 0 ? ($passees === count($cours) ? 'leur jour est passé' : 'dont ' . $passees . ' au jour passé') : ($vieilles > 0 ? 'dont ' . $vieilles . ' sans suite depuis plus de ' . AGR_OFFRE_VIEILLE . ' jours' : ''),
        $passees > 0 ? 'mal' : '', 'offres', 'Ouvrir les offres')];
    if ($mode > 0) {
        $L[] = agrLigne('Messages à valider', (string) $aValider, $aValider > 0 ? 'écrits, ils attendent votre accord' : '', $aValider > 0 ? 'mal' : '', 'offres', 'Ouvrir les offres');
        $L[] = agrLigne('Clients à appeler', (string) $aAppeler, $aAppeler > 0 ? '2 relances sans réponse' : '', $aAppeler > 0 ? 'mal' : '', 'offres', 'Ouvrir les offres');
        $L[] = agrLigne('Relances prévues', (string) (int) ($ch['relances'] ?? 0), '', '', 'offres', 'Ouvrir les offres');
    }
    $L[] = agrLigne('Converties en commande, 30 jours', count($conv) . ' sur ' . count($recentes),
        count($conv) > 0 ? agrNombre($total, 0) . "\u{a0}€ de commandes" : '', count($conv) > 0 ? 'ok' : '', 'offres', 'Ouvrir les offres');

    $F = [];
    $f = static fn (string $faire, string $raison) => ['faire' => $faire, 'raison' => $raison, 'vue' => 'offres', 'bouton' => 'Ouvrir les offres'];
    // « Valider les messages préparés » et « Appeler les clients » sont déjà en tête des à-faire de l'agent dans la rangée
    // (oaAFaire, offres_agent.php, le même 05/12/2026) : le rapport ne les répète pas, il en donne les comptes.
    if ($mode === 0 && $vieilles > 0) { $F[] = $f('Relancer les offres en cours', agrCompte($vieilles, 'offre') . ' sans suite depuis plus de ' . AGR_OFFRE_VIEILLE . ' jours'); }
    if ($passees > 0) { $F[] = $f('Convertir ou archiver les offres passées', agrCompte($passees, 'offre') . ' en cours dont le jour est passé'); }
    return ['lignes' => $L, 'aFaire' => $F];
}

/** Les lignes d'un groupe : l'écran en fait un intertitre. */
function agrGroupe(string $groupe, array $lignes): array
{
    return array_map(static fn ($l) => $l + ['groupe' => $groupe], $lignes);
}

/** « 332,80 € » : un montant de factures, au centime. */
function agrMontant(float $v): string
{
    return number_format($v, 2, ',', "\u{a0}") . "\u{a0}€";
}

/** « 1 926 € » ; vide à zéro. */
function agrEuros(float $v): string
{
    return $v > 0 ? agrNombre($v, 0) . "\u{a0}€" : '';
}

/* ---------------------------------------------------------------------------
 * Spécialiste vente : le développement des bureaux, les entreprises, les commandes et la livraison
 * ------------------------------------------------------------------------- */
/**
 * Les entreprises du magasin, réduites à des comptes (aucun nom ne sort d'ici) : {total, actives (null si TF Buddy ne
 * donne pas la récurrence : la liste de base), commandent (au moins une commande en 12 mois), incompletes}.
 */
function agrEntreprises(?array $e): ?array
{
    if (!is_array($e['entreprises'] ?? null)) { return null; }
    $L = array_values(array_filter($e['entreprises'], 'is_array'));
    $avec = array_filter($L, static fn ($c) => ($c['recurrence'] ?? null) !== null);
    return ['total' => count($L), 'actives' => $avec ? count(array_filter($L, static fn ($c) => ($c['recurrence'] ?? '') === 'active')) : null,
        'commandent' => count(array_filter($L, static fn ($c) => (int) ($c['n12'] ?? 0) > 0)), 'incompletes' => (int) ($e['incompletes'] ?? 0)];
}

/** Les commandes de bureau d'une période face à celle d'avant (ep_commandes_periode), réduites à {n, ca, avant, bureaux}. */
function agrSemaine(?array $p): ?array
{
    if (!is_array($p['totaux']['bureau'] ?? null)) { return null; }
    return ['n' => (int) ($p['totaux']['bureau']['n'] ?? 0), 'ca' => (float) ($p['totaux']['bureau']['ca'] ?? 0),
        'avant' => is_array($p['avant']['bureau'] ?? null) ? (int) ($p['avant']['bureau']['n'] ?? 0) : null,
        'bureaux' => count(array_filter((array) ($p['bureaux'] ?? []), static fn ($b) => is_array($b) && (int) ($b['total']['n'] ?? 0) > 0))];
}

/**
 * $dev : bdvLecture (les demandes de bureau, le formulaire d'inscription, null s'il n'existe pas) ; $jour : ep_commandes_jour (les commandes du
 * jour par canal, les tournées de TF Buddy, demain) ; $livraison : ep_livraison (les bureaux livrés) ou son refus
 * ({ok: false, refus, texte}) ; $entreprises : agrEntreprises ; $semaine : agrSemaine ; $now : l'heure.
 * TF Buddy n'ouvre les tournées et les bureaux qu'au compte du magasin : sans lui, ces lignes disent « pas lu » et pourquoi.
 */
function agrVenteBureaux(?array $dev, ?array $jour, ?array $livraison, ?array $entreprises, ?array $semaine, int $now): array
{
    $B = []; $C = []; $F = []; $U = [];
    $f = static fn (string $faire, string $raison, string $vue, string $bouton) => ['faire' => $faire, 'raison' => $raison, 'vue' => $vue, 'bouton' => $bouton];
    $bur = ['bureaux', 'Ouvrir les bureaux']; $cmd = ['commandes', 'Ouvrir les commandes']; $tou = ['tournees', 'Ouvrir les tournées'];
    $compte = 'connectez le compte TF Buddy du magasin';

    /* Les bureaux en développement */
    if ($dev === null) { $B[] = agrLigne('Demandes de bureau', 'pas lu', 'les demandes ne se lisent pas pour l’instant', '', ...$bur); }
    else {
        $D = array_values(array_filter((array) ($dev['demandes'] ?? []), 'is_array'));
        $aValider = array_values(array_filter($D, static fn ($d) => ($d['statut'] ?? '') === 'a_valider'));
        $recues = array_map(static fn ($d) => (string) ($d['le'] ?? ''), $aValider);
        sort($recues);
        $B[] = agrLigne('Demandes de bureau à valider', (string) count($aValider),
            $aValider && agrJour($recues[0]) !== '' ? (count($aValider) > 1 ? 'la plus ancienne reçue le ' : 'reçue le ') . agrJour($recues[0]) : '', $aValider ? 'mal' : '', ...$bur);
        $horsZone = count(array_filter($D, static fn ($d) => ($d['statut'] ?? '') === 'hors_zone'));
        if ($horsZone > 0) { $B[] = agrLigne('Demandes hors zone', (string) $horsZone, '', '', ...$bur); }
        $depuis = date('Y-m-d H:i', $now - AGR_BUREAU_JOURS * 86400);
        $recentes = array_filter($D, static fn ($d) => (string) ($d['le'] ?? '') >= $depuis);
        $crees = count(array_filter($D, static fn ($d) => in_array($d['statut'] ?? '', ['cree', 'rejoint'], true) && (string) ($d['traite'] ?? $d['le'] ?? '') >= $depuis));
        $B[] = agrLigne('Bureaux créés, ' . AGR_BUREAU_JOURS . ' jours', $crees . ' sur ' . agrCompte(count($recentes), 'demande'), '', $crees > 0 ? 'ok' : '', ...$bur);
        if (is_array($dev['questionnaire'] ?? null)) {
            $actif = !empty($dev['questionnaire']['actif']);
            $B[] = agrLigne('Formulaire d’inscription des bureaux', $actif ? 'en ligne' : 'éteint',
                $actif ? (($dev['questionnaire']['promo'] ?? null) !== null ? 'avec son bon de bienvenue' : '') : 'aucun bureau ne peut s’inscrire', $actif ? '' : 'mal', ...$bur);
        }
        if ($aValider) { $F[] = $f('Valider ' . agrCompte(count($aValider), 'demande') . ' de bureau', (count($aValider) > 1 ? 'la plus ancienne attend' : 'elle attend') . (agrJour($recues[0]) !== '' ? ' depuis le ' . agrJour($recues[0]) : ''), ...$bur); }
    }

    /* Les bureaux livrés (TF Buddy, le compte du magasin) */
    if (is_array($livraison['bureaux'] ?? null)) {
        $L = array_values(array_filter($livraison['bureaux'], 'is_array'));
        $actifs = count(array_filter($L, static fn ($b) => ($b['statut'] ?? 'active') === 'active'));
        $sansSite = count(array_filter($L, static fn ($b) => ($b['statut'] ?? 'active') === 'active' && empty($b['site'])));
        $B[] = agrLigne('Bureaux livrés', (string) $actifs, implode(' · ', array_filter([count($L) > $actifs ? agrCompte(count($L) - $actifs, 'autre') . ' à l’arrêt ou en attente' : '',
            $sansSite > 0 ? $sansSite . ' sans site de livraison' : ''])), $sansSite > 0 ? 'mal' : '', ...$bur);
        if ($sansSite > 0) { $F[] = $f('Relier ' . agrCompte($sansSite, 'bureau', 'bureaux') . ' à un site de livraison', 'sans site, ' . ($sansSite > 1 ? 'ils ne sont' : 'il n’est') . ' sur aucune tournée', ...$bur); }
    } else {
        $B[] = agrLigne('Bureaux livrés', 'pas lu', $livraison !== null && !empty($livraison['refus']) ? $compte : 'TF Buddy ne les donne pas pour l’instant', '', ...$bur);
    }

    /* Les entreprises */
    if ($entreprises === null) { $B[] = agrLigne('Entreprises', 'pas lu', 'les entreprises ne se lisent pas pour l’instant', '', 'clients', 'Voir mes clients'); }
    else {
        $inc = (int) $entreprises['incompletes'] > 0 ? agrCompte((int) $entreprises['incompletes'], 'fiche incomplète', 'fiches incomplètes') : '';
        $B[] = $entreprises['actives'] !== null
            ? agrLigne('Entreprises actives', $entreprises['actives'] . ' sur ' . agrNombre((float) $entreprises['total'], 0), $inc, '', 'clients', 'Voir mes clients')
            : agrLigne('Entreprises qui commandent, 12 mois', $entreprises['commandent'] . ' sur ' . agrNombre((float) $entreprises['total'], 0), $inc, '', 'clients', 'Voir mes clients');
    }

    /* Les commandes du jour, la livraison, demain */
    $t = is_array($jour['totaux'] ?? null) ? $jour['totaux'] : null;
    if ($t === null) { $C[] = agrLigne('Commandes du jour', 'pas lu', 'les commandes ne se lisent pas pour l’instant', '', ...$cmd); }
    else {
        $n = static fn (string $k) => (int) ($t[$k]['n'] ?? 0);
        $ca = static fn (string $k) => (float) ($t[$k]['ca'] ?? 0);
        $sans = (int) ($t['sansTournee'] ?? 0);
        $C[] = agrLigne('Commandes du jour', (string) $n('total'), implode(' · ', array_filter([agrEuros($ca('total')), $n('total') > 0 ? $n('webshop') . ' du webshop' : '', $n('total') > 0 ? $n('bureau') . ' de bureau' : ''])), '', ...$cmd);
        $C[] = agrLigne('À livrer aujourd’hui', (string) $n('livrer'), $sans > 0 ? ($sans === $n('livrer') ? 'sans tournée' : 'dont ' . $sans . ' sans tournée') : agrEuros($ca('livrer')), $sans > 0 ? 'mal' : '', ...$cmd);
        if ($sans > 0) { $U[] = $f('Placer ' . agrCompte($sans, 'commande') . ' dans une tournée', 'à livrer aujourd’hui, sans tournée', 'commandes::livrer', 'Voir les commandes à livrer'); }

        $tfb = is_array($jour['tfb'] ?? null) ? $jour['tfb'] : ['ok' => false];
        if (!empty($tfb['ok'])) {
            $T = array_values(array_filter((array) ($jour['tournees'] ?? []), 'is_array'));
            $portees = array_sum(array_map(static fn ($x) => count((array) ($x['commandes'] ?? [])), $T));
            $vides = array_sum(array_map(static fn ($x) => (int) ($x['sansCommande'] ?? 0), $T));
            $C[] = agrLigne('Tournées du jour', (string) count($T), $T ? implode(' · ', array_filter([agrCompte($portees, 'commande'), $vides > 0 ? agrCompte($vides, 'bureau', 'bureaux') . ' sans commande' : ''])) : '', '', ...$tou);
        } else {
            $C[] = agrLigne('Tournées du jour', 'pas lu', !empty($tfb['refus']) ? $compte : 'TF Buddy ne les donne pas pour l’instant', '', ...$tou);
        }

        if (is_array($jour['demain'] ?? null)) {
            $dem = $jour['demain'];
            $arrets = array_merge(...array_values(array_map(static fn ($x) => array_values(array_filter((array) ($x['bureaux'] ?? []), 'is_array')), array_filter((array) ($dem['tournees'] ?? []), 'is_array'))) ?: [[]]);
            $muets = count(array_filter($arrets, static fn ($b) => empty($b['commande'])));
            $C[] = agrLigne('Commandes pour demain', (string) (int) ($dem['commandes']['n'] ?? 0),
                implode(' · ', array_filter([agrEuros((float) ($dem['commandes']['ca'] ?? 0)), $muets > 0 ? $muets . ' sur ' . agrCompte(count($arrets), 'bureau', 'bureaux') . ' sans commande' : ''])), '', ...$cmd);
            if ($muets > 0 && !empty($dem['ouvert'])) {
                $F[] = $f('Relancer ' . agrCompte($muets, 'bureau', 'bureaux') . ' pour demain', 'pas encore de commande, à passer avant ' . str_replace(':00', "\u{a0}h", (string) ($dem['coupure'] ?? '16:00')), ...$cmd);
            }
        }
    }

    /* Les commandes de bureau, 7 jours face aux 7 d'avant */
    if ($semaine === null) { $C[] = agrLigne('Commandes de bureau, ' . AGR_SEMAINE . ' jours', 'pas lu', '', '', ...$cmd); }
    else {
        $av = $semaine['avant'];
        $C[] = agrLigne('Commandes de bureau, ' . AGR_SEMAINE . ' jours', (string) $semaine['n'],
            implode(' · ', array_filter([agrEuros($semaine['ca']), $semaine['bureaux'] > 0 ? agrCompte($semaine['bureaux'], 'bureau', 'bureaux') : '', $av !== null ? $av . ' les ' . AGR_SEMAINE . ' jours d’avant' : ''])),
            $av !== null && $semaine['n'] !== $av ? ($semaine['n'] > $av ? 'ok' : 'mal') : '', ...$cmd);
    }
    // `urgent` : ce qui part aujourd'hui, à faire avant les offres ; `aFaire` : le reste, après elles.
    return ['lignes' => array_merge(agrGroupe('Bureaux et entreprises', $B), agrGroupe('Commandes et livraison', $C)), 'aFaire' => $F, 'urgent' => $U];
}

/* ---------------------------------------------------------------------------
 * Spécialiste marketing : promotions, bundles, carte de fidélité, récurrence des clients
 * ------------------------------------------------------------------------- */
/** Les promotions en caisse aujourd'hui : [celles du magasin, celles du réseau, le nom et la fin de celle qui finit la première dans les 14 jours]. */
function agrPromos(array $p, string $auj): array
{
    $ici = 0; $reseau = 0; $fin = null;
    $voir = static function (string $nom, string $au) use (&$fin, $auj): void {
        $j = substr($au, 0, 10);
        if ($j === '' || $j < $auj || $j > date('Y-m-d', strtotime($auj . ' +' . AGR_PROMO_FIN . ' days'))) { return; }
        if ($fin === null || $j < $fin[1]) { $fin = [$nom, $j]; }
    };
    foreach ((array) ($p['demandes'] ?? []) as $d) {
        if (!is_array($d) || ($d['statut'] ?? '') !== 'en_caisse') { continue; }
        $du = substr((string) ($d['du'] ?? ''), 0, 10); $au = substr((string) ($d['au'] ?? ''), 0, 10);
        if (($du !== '' && $du > $auj) || ($au !== '' && $au < $auj)) { continue; }
        $ici++; $voir((string) ($d['nom'] ?? ''), $au);
    }
    foreach ((array) ($p['panel'] ?? []) as $d) {
        if (!is_array($d) || ($d['etat'] ?? '') !== 'active') { continue; }
        $du = substr((string) ($d['du'] ?? ''), 0, 10); $au = substr((string) ($d['au'] ?? ''), 0, 10);
        if (($du !== '' && $du > $auj) || ($au !== '' && $au < $auj)) { continue; }
        $reseau++; $voir((string) ($d['nom'] ?? ''), $au);
    }
    return [$ici, $reseau, $fin];
}

/**
 * $promos : /exploitation/promos-magasin ; $bundles : /assistant/magasin/bundles ; $cartes : /fidelite/cartes ;
 * $profils : fpMagasin (les profils des clients reconnus en caisse sur la mémoire). null : la source n'a pas répondu.
 */
function agrMarketing(?array $promos, ?array $bundles, ?array $cartes, ?array $profils, string $auj): array
{
    $L = [];
    if ($promos === null) { $L[] = agrLigne('Promotions en cours', 'pas lu', '', '', 'promos', 'Voir mes promotions'); }
    else {
        [$ici, $reseau, $fin] = agrPromos($promos, $auj);
        $d = [];
        if ($ici + $reseau > 0) { $d[] = $ici . ' du magasin, ' . $reseau . ' du réseau'; }
        if ($fin !== null) { $d[] = '« ' . mb_substr($fin[0], 0, 40) . ' » finit le ' . agrJour($fin[1]); }
        $L[] = agrLigne('Promotions en cours', (string) ($ici + $reseau), implode(' · ', $d), '', 'promos', 'Voir mes promotions');
    }
    if ($bundles === null) { $L[] = agrLigne('Bundles en caisse', 'pas lu', '', '', 'promos', 'Voir mes promotions'); }
    else {
        $B = array_filter((array) ($bundles['lances'] ?? []), 'is_array');
        $enCaisse = array_values(array_filter($B, static fn ($b) => ($b['statut'] ?? '') === 'en_caisse'));
        $aVenir = count(array_filter($B, static fn ($b) => ($b['statut'] ?? '') === 'a_venir'));
        $prets = count((array) ($bundles['couples'] ?? []));
        $d = [];
        if ($enCaisse) { $d[] = implode(', ', array_map(static fn ($b) => mb_substr((string) ($b['nom'] ?? ''), 0, 30), array_slice($enCaisse, 0, 2))); }
        if ($aVenir > 0) { $d[] = $aVenir . ' à venir'; }
        if (!$enCaisse && $prets > 0) { $d[] = agrCompte($prets, 'bundle') . ' à lancer ' . ($prets > 1 ? 'proposés' : 'proposé'); }
        $L[] = agrLigne('Bundles en caisse', (string) count($enCaisse), implode(' · ', $d), '', 'promos', 'Voir mes promotions');
    }
    if ($cartes === null) { $L[] = agrLigne('Carte de fidélité', 'pas lu', '', '', 'fidelite:c', 'Voir les cartes'); }
    else {
        $inscrits = (int) ($cartes['participants']['unique_customers'] ?? 0);
        $actifs = (int) ($cartes['participants']['active_in_period'] ?? 0);
        $pretes = array_sum(array_map(static fn ($c) => is_array($c) ? (int) ($c['pretes'] ?? 0) : 0, (array) ($cartes['cartes'] ?? [])));
        $d = [agrCompte($actifs, 'actif') . ' ce mois'];
        if ($pretes > 0) { $d[] = agrCompte($pretes, 'récompense') . ($pretes > 1 ? ' prêtes' : ' prête') . ' à remettre'; }
        $L[] = agrLigne('Carte de fidélité', agrCompte($inscrits, 'inscrit'), implode(' · ', $d), '', 'fidelite:c', 'Voir les cartes');
    }
    if ($profils === null) { $L[] = agrLigne('Récurrence des clients', 'pas lu', '', '', 'fidelite:p', 'Voir mes clients'); }
    else {
        // Qui revient : les clients reconnus en caisse dont le profil demande au moins un passage par mois (le seuil du
        // profil, en passages par mois) ; souvent : au moins deux.
        $N = (int) ($profils['scannes'] ?? 0); $mois = 0; $souvent = 0;
        foreach ((array) ($profils['profils'] ?? []) as $p) {
            if (!is_array($p)) { continue; }
            if ((int) ($p['seuil'] ?? 0) >= 1) { $mois += (int) ($p['clients'] ?? 0); }
            if ((int) ($p['seuil'] ?? 0) >= 2) { $souvent += (int) ($p['clients'] ?? 0); }
        }
        $jours = (int) ($profils['memoire'] ?? 90);
        $L[] = $N > 0
            ? agrLigne('Récurrence des clients', agrNombre(100 * $mois / $N, 0) . "\u{a0}% reviennent chaque mois",
                $mois . ' des ' . agrCompte($N, 'client') . ' reconnus en ' . $jours . ' jours · ' . $souvent . ($souvent > 1 ? ' viennent' : ' vient') . ' 2 fois par mois ou plus', '', 'fidelite:p', 'Voir mes clients')
            : agrLigne('Récurrence des clients', 'aucun client reconnu', 'en ' . $jours . ' jours : la carte se scanne en caisse', '', 'fidelite:p', 'Voir mes clients');
    }
    return ['lignes' => $L, 'aFaire' => []];
}

/* ---------------------------------------------------------------------------
 * Contrôle qualité : les notes des contrôles
 * ------------------------------------------------------------------------- */
/** $q : /controles/qualite?shop=&m= (lignes : note 1 à 5 ou null, etat ; seuil ; niveaux). $mois : « de décembre ». */
function agrQualite(?array $q, string $mois = 'du mois'): array
{
    if ($q === null || !empty($q['api']['erreur']) && empty($q['lignes'])) {
        return ['lignes' => [agrLigne('Note des contrôles ' . $mois, 'pas lu', 'les contrôles ne se lisent pas pour l’instant', '', 'taches::retours', 'Voir les notes')], 'aFaire' => []];
    }
    $seuil = (int) ($q['seuil'] ?? 4);
    $nomSeuil = '';
    foreach ((array) ($q['niveaux'] ?? []) as $n) { if (is_array($n) && (int) ($n['n'] ?? 0) === $seuil) { $nomSeuil = (string) ($n['nom'] ?? ''); } }
    $notes = []; $sous = []; $aNoter = 0;
    foreach ((array) ($q['lignes'] ?? []) as $l) {
        if (!is_array($l)) { continue; }
        if (is_numeric($l['note'] ?? null)) {
            $notes[] = (int) $l['note'];
            if ((int) $l['note'] < $seuil) { $sous[] = trim((string) ($l['tache'] ?? '')); }
        } elseif (($l['etat'] ?? '') === 'a_noter') { $aNoter++; }
    }
    $n = count($notes);
    $moy = $n ? array_sum($notes) / $n : null;
    $L = [];
    $L[] = $moy === null
        ? agrLigne('Note des contrôles ' . $mois, 'aucune note', $aNoter > 0 ? agrCompte($aNoter, 'photo') . ' attend' . ($aNoter > 1 ? 'ent' : '') . ' l’avis du consultant' : '', '', 'taches::retours', 'Voir les notes')
        : agrLigne('Note des contrôles ' . $mois, agrNombre($moy) . ' sur 5', agrCompte($n, 'contrôle noté', 'contrôles notés') . ($aNoter > 0 ? ' · ' . $aNoter . ' en attente d’avis' : ''),
            $moy < $seuil ? 'mal' : 'ok', 'taches::retours', 'Voir les notes');
    if ($n > 0) {
        $noms = array_values(array_unique(array_filter($sous)));
        $L[] = agrLigne('Sous la note ' . $seuil . ($nomSeuil !== '' ? ' (' . mb_strtolower($nomSeuil) . ')' : ''), (string) count($sous),
            implode(', ', array_map(static fn ($t) => mb_substr($t, 0, 36), array_slice($noms, 0, 2))) . (count($noms) > 2 ? '…' : ''), $sous ? 'mal' : 'ok', 'taches::retours', 'Voir les notes');
    }
    $F = $sous ? [['faire' => 'Reprendre les contrôles notés non conformes', 'raison' => agrCompte(count($sous), 'contrôle') . ' sous la note ' . $seuil . ' ' . $mois,
        'vue' => 'taches::retours', 'bouton' => 'Voir les non-conformités']] : [];
    return ['lignes' => $L, 'aFaire' => $F];
}

/* ---------------------------------------------------------------------------
 * Formateur : les formations de produit en attente
 * ------------------------------------------------------------------------- */
/**
 * $dossiers : fcDossiersMagasin (une formation continue diffusée au magasin : statut en_cours | a_valider | validee, retard,
 * categorie, produit, photos). Une formation « de produit » : celle d'un nouveau produit, ou reliée à un produit.
 * En cours : le magasin la termine (équipe, mise en place, photo qualité du jour) ; à valider : le consultant valide.
 */
function agrFormation(?array $dossiers): array
{
    $vue = ['formation', 'Ouvrir les formations'];
    if ($dossiers === null) { return ['lignes' => [agrLigne('Formations de produit', 'pas lu', 'les formations ne se lisent pas pour l’instant', '', ...$vue)], 'aFaire' => []]; }
    $D = array_values(array_filter($dossiers, 'is_array'));
    $produit = static fn ($d) => ($d['categorie'] ?? '') === 'nouveau_produit' || trim((string) ($d['produit'] ?? '')) !== '';
    $P = array_values(array_filter($D, $produit));
    $A = array_values(array_filter($D, static fn ($d) => !$produit($d)));
    $enCours = array_values(array_filter($P, static fn ($d) => ($d['statut'] ?? '') === 'en_cours'));
    $retard = count(array_filter($enCours, static fn ($d) => !empty($d['retard'])));
    $aValider = array_values(array_filter($P, static fn ($d) => ($d['statut'] ?? '') === 'a_valider'));
    $photo = count(array_filter($enCours, static fn ($d) => in_array('a_faire', array_column((array) ($d['photos']['grille'] ?? []), 'etat'), true)));
    $titres = static fn (array $l) => implode(', ', array_map(static fn ($d) => '« ' . mb_substr((string) ($d['titre'] ?? ''), 0, 34) . ' »', array_slice($l, 0, 2))) . (count($l) > 2 ? '…' : '');
    $autres = count(array_filter($A, static fn ($d) => ($d['statut'] ?? '') === 'en_cours'));

    $L = [
        agrLigne('Formations de produit à terminer', (string) count($enCours), $enCours ? $titres($enCours) . ($retard > 0 ? ' · ' . $retard . ' en retard' : '') : '', $retard > 0 ? 'mal' : '', ...$vue),
        agrLigne('En attente de validation', (string) count($aValider), $aValider ? $titres($aValider) . ' · votre consultant valide' : '', '', ...$vue),
    ];
    if ($autres > 0) { $L[] = agrLigne('Autres formations en cours', (string) $autres, '', '', ...$vue); }

    $F = [];
    // Une seule formation à terminer : le bouton l'ouvre (`formation::<id>`, 05/12/2026) ; plusieurs : la page.
    $une = count($enCours) === 1 && (int) ($enCours[0]['id'] ?? 0) > 0 ? ['formation::' . (int) $enCours[0]['id'], 'Ouvrir la formation'] : $vue;
    $f = static fn (string $faire, string $raison) => ['faire' => $faire, 'raison' => $raison, 'vue' => $une[0], 'bouton' => $une[1]];
    if ($enCours) {
        $ech = array_values(array_filter(array_map(static fn ($d) => (string) ($d['echeance'] ?? ''), $enCours)));
        sort($ech);
        $F[] = $f(count($enCours) === 1 ? 'Terminer la formation ' . $titres($enCours) : 'Terminer ' . count($enCours) . ' formations de produit',
            $retard > 0 ? agrCompte($retard, 'formation') . ' en retard' : ($ech && agrJour($ech[0]) !== '' ? 'échéance le ' . agrJour($ech[0]) : 'le produit attend sa validation'));
    }
    if ($photo > 0) { $F[] = $f('Déposer la photo qualité du jour', agrCompte($photo, 'formation') . ($photo > 1 ? ' attendent' : ' attend') . ' sa photo'); }
    return ['lignes' => $L, 'aFaire' => $F];
}

/* ---------------------------------------------------------------------------
 * Directeur financier : les impayés des entreprises et leurs rappels
 * ------------------------------------------------------------------------- */
/**
 * $lu : rpLire du magasin sans la boîte (mode, delais, chiffres) et `connu` (le poste déjà choisi une fois), ou null si
 * les factures ne se lisent pas. Les à-faire du poste allumé (valider, appeler) sont ceux de rpAFaire dans la rangée : le
 * rapport en donne les comptes. Éteint ou jamais allumé avec de l'échu : relancer est au magasin.
 */
function agrFinancier(?array $lu): array
{
    $vue = ['factures:emises:impayes', 'Ouvrir les impayés'];
    if ($lu === null || !is_array($lu['chiffres'] ?? null)) {
        return ['lignes' => [agrLigne('Impayés des entreprises', 'pas lu', 'les factures ne se lisent pas pour l’instant dans TF Buddy', '', ...$vue)], 'aFaire' => []];
    }
    $ch = $lu['chiffres'];
    $mode = (int) ($lu['mode'] ?? 0);
    $d = (array) ($lu['delais'] ?? []);
    $ech = (array) ($ch['echues'] ?? []);
    $n = (int) ($ech['n'] ?? 0); $ne = (int) ($ech['entreprises'] ?? 0); $m = (float) ($ech['montant'] ?? 0);
    $L = [];
    $L[] = $n > 0
        ? agrLigne('Factures échues', agrMontant($m), agrCompte($n, 'facture') . ' · ' . agrCompte($ne, 'entreprise'), 'mal', ...$vue)
        : agrLigne('Factures échues', 'aucune', 'les entreprises sont à jour', 'ok', ...$vue);
    $L[] = agrLigne('Rappels de paiement', !empty($lu['connu']) ? mb_strtolower((string) (((array) ($lu['modes'] ?? []))[$mode] ?? '')) : 'jamais allumés',
        isset($d['doux'], $d['rappel'], $d['puis']) ? 'doux à ' . (int) $d['doux'] . ' jours, rappel à ' . (int) $d['rappel'] . ', puis tous les ' . (int) $d['puis'] . ' jours'
            . (($d['source'] ?? '') === 'reseau' ? '' : ' (délais d’origine)') : '', $mode === 0 && $n > 0 ? 'mal' : '', ...$vue);
    if ($mode > 0) {
        $av = (int) ($ch['aValider'] ?? 0); $ap = (int) ($ch['aAppeler'] ?? 0);
        $L[] = agrLigne('À valider', (string) $av, $av > 0 ? 'rappels écrits, ils attendent votre accord' : '', $av > 0 ? 'mal' : '', ...$vue);
        $L[] = agrLigne('À appeler', (string) $ap, $ap > 0 ? 'rappels sans paiement, ou pas de contact dans la fiche' : '', $ap > 0 ? 'mal' : '', ...$vue);
        $L[] = agrLigne('Rappels envoyés · 7 jours', (string) (int) ($ch['envoyes7'] ?? 0), '', '', ...$vue);
    }
    $p = $ch['payes30'] ?? null;
    if (is_array($p) && (!empty($lu['connu']) || (int) ($p['n'] ?? 0) > 0)) {
        $pn = (int) ($p['n'] ?? 0);
        $L[] = agrLigne('Payées après un rappel · 30 jours', (string) $pn, $pn > 0 ? agrMontant((float) ($p['montant'] ?? 0)) : '', $pn > 0 ? 'ok' : '', ...$vue);
    }
    if ((int) ($ch['suspendues'] ?? 0) > 0) { $L[] = agrLigne('Rappels suspendus', (string) (int) $ch['suspendues'], 'paiement annoncé ou litige', '', ...$vue); }
    $F = [];
    if ($mode === 0 && $n > 0) {
        $F[] = ['faire' => 'Relancer les factures échues', 'raison' => agrCompte($ne, 'entreprise') . ', ' . agrMontant($m) . ' échus : le Directeur financier ne relance pas (éteint)',
            'vue' => $vue[0], 'bouton' => $vue[1]];
    }
    return ['lignes' => $L, 'aFaire' => $F];
}

/* ---------------------------------------------------------------------------
 * La lecture et la route
 * ------------------------------------------------------------------------- */
/** Ce qui est gardé sous une clé depuis moins d'AGR_GARDE secondes (ceo_app_setting) ; null sinon, ou si on le veut frais. */
function agrGarde(string $cle, int $now, bool $frais): ?array
{
    if ($frais || !function_exists('setting')) { return null; }
    try { $g = setting($cle); } catch (Throwable $e) { return null; }
    return is_array($g) && (int) ($g['ts'] ?? 0) > $now - AGR_GARDE ? $g : null;
}

function agrGarder(string $cle, array $quoi, int $now): void
{
    if (!function_exists('settingEcrire')) { return; }
    try { settingEcrire($cle, ['ts' => $now] + $quoi); } catch (Throwable $e) { /* le rapport part quand même */ }
}

/** Le rapport d'un agent pour un magasin ; un agent sans rapport : vide. */
function agrRapport(string $agent, int $shop, bool $frais = false): array
{
    $now = time();
    $auj = date('Y-m-d', $now);
    switch ($agent) {
        case 'specialiste-vente':
            $o = agrLire('ep_offres_client', ['shop' => $shop]);
            $offres = is_array($o['offres'] ?? null) ? $o['offres'] : null;
            $suivi = null;
            if ($offres !== null && function_exists('oaLire')) {
                try { if (function_exists('oaTables')) { oaTables(); } $suivi = oaLire((string) $shop, null, null, $offres); }
                catch (Throwable $e) { error_log('rapport d’agent, suivi des offres : ' . $e->getMessage()); }
            }
            $v = agrVente($offres, $suivi, $now);
            // Les bureaux, les entreprises, les commandes et la livraison : ce que leurs pages lisent à TF Buddy.
            $jour = agrLire('ep_commandes_jour', ['shop' => $shop, 'date' => $auj]);
            // Les mêmes comptes de TF Buddy ouvrent les tournées et les bureaux : refusés aux commandes, ils le sont ici.
            $liv = is_array($jour) && !empty($jour['tfb']['refus']) ? ['ok' => false, 'refus' => true] : agrLire('ep_livraison', ['shop' => $shop, 'date' => $auj]);
            $cle = 'agrRapport:b2b:' . $shop;
            $g = agrGarde($cle, $now, $frais);
            if (is_array($g['e'] ?? null) && is_array($g['s'] ?? null)) { $ent = $g['e']; $sem = $g['s']; }
            else {
                $ent = agrEntreprises(agrLire('ep_clients_entreprises', ['shop' => $shop]));
                $sem = agrSemaine(agrLire('ep_commandes_periode', ['shop' => $shop, 'du' => date('Y-m-d', $now - (AGR_SEMAINE - 1) * 86400), 'au' => $auj]));
                // Gardés seulement s'ils sont lus tous les deux : des comptes, aucun nom.
                if ($ent !== null && $sem !== null) { agrGarder($cle, ['e' => $ent, 's' => $sem], $now); }
            }
            // Les demandes de bureau : lues sans rien créer (ep_bureaux_dev ouvrirait le formulaire d'un magasin qui n'en a pas).
            $dev = null;
            if (function_exists('bdvLecture')) {
                try { $dev = bdvLecture((string) $shop); } catch (Throwable $e) { error_log('rapport d’agent, demandes de bureau : ' . $e->getMessage()); }
            }
            $b = agrVenteBureaux($dev, $jour, $liv, $ent, $sem, $now);
            // Dans l'ordre de l'urgence : ce qui part aujourd'hui, puis les offres, puis le reste des bureaux.
            return ['lignes' => array_merge(agrGroupe('Offres', $v['lignes']), $b['lignes']), 'aFaire' => array_merge($b['urgent'], $v['aFaire'], $b['aFaire'])];
        case 'specialiste-marketing':
            $cle = 'agrRapport:mkt:' . $shop;
            $g = agrGarde($cle, $now, $frais);
            if (is_array($g['r'] ?? null)) { return $g['r'] + ['gardeLe' => date('H:i', (int) $g['ts'])]; }
            $profils = null;
            if (function_exists('fpMagasin')) {
                // Ce qui est déjà lu des tickets : rien ne se relit à TF Buddy pour un rapport (la page Clients le fait).
                try { $profils = fpMagasin($shop, false, false); } catch (Throwable $e) { error_log('rapport d’agent, profils : ' . $e->getMessage()); }
            }
            $r = agrMarketing(agrLire('ep_promos_magasin_demandes', ['shop' => $shop]), agrLire('ep_bnd', ['shop' => $shop]),
                agrLire('ep_fidelite_cartes', ['shop' => $shop, 'periode' => 'mois']), is_array($profils) ? $profils : null, $auj);
            // Gardé seulement s'il est entier : une source muette se redemande au clic suivant.
            if (!array_filter($r['lignes'], static fn ($l) => $l['valeur'] === 'pas lu')) { agrGarder($cle, ['r' => $r], $now); }
            return $r;
        case 'controle-qualite':
            $q = agrLire('ep_controles_qualite', ['shop' => $shop, 'm' => substr($auj, 0, 7)]);
            $mois = 'de ' . ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'][(int) substr($auj, 5, 2) - 1];
            return agrQualite($q, preg_replace('/^de ([aeiouéèêh])/iu', 'd’$1', $mois));
        case 'formateur':
            $d = null;
            if (function_exists('fcDossiersMagasin')) {
                try { if (function_exists('ensureFormationContinue')) { ensureFormationContinue(); } $d = fcDossiersMagasin($shop, $auj); }
                catch (Throwable $e) { error_log('rapport d’agent, formations : ' . $e->getMessage()); }
            }
            return agrFormation($d);
        case 'directeur-financier':
            if (!function_exists('rpLire')) { return agrFinancier(null); }
            try {
                rpTables();
                $E = rpEntreprises($shop, false);
                // Sans la boîte : rpLire ne planifie rien et rien ne part.
                $lu = $E === null ? null : rpLire((string) $shop, null, null, $E) + ['connu' => rpReglage((string) $shop)['connu']];
            } catch (Throwable $e) { error_log('rapport d’agent, impayés : ' . $e->getMessage()); $lu = null; }
            return agrFinancier($lu);
    }
    return ['lignes' => [], 'aFaire' => []];
}

/** GET /assistant/magasin/rapport?shop=&agent=[&frais=1] */
function ep_assistant_rapport(): array
{
    $sid = ctype_digit((string) ($_GET['shop'] ?? '')) ? (int) $_GET['shop'] : 0;
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    $agent = (string) ($_GET['agent'] ?? '');
    if (!isset(AGT_AGENTS[$agent])) { http_response_code(422); return ['error' => 'agent inconnu']; }
    return ['agent' => $agent] + agrRapport($agent, $sid, !empty($_GET['frais'])) + ['luLe' => date('H:i')];
}
