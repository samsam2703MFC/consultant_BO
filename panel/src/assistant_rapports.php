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
 * Les humeurs et les « à faire » d'assistant_agents.php viennent de Troop (ses jauges). Ici, ce que quatre agents savent
 * en plus PARCE QUE LE DASHBOARD LE SAIT DÉJÀ : chacun lit, sur le serveur, la même réponse que la page qui porte le sujet
 * (aucune table lue ici, aucun chiffre calculé deux fois) :
 *
 *   Spécialiste vente      les offres du magasin (src/offres_client.php) et leur suivi (src/offres_agent.php, sans la boîte :
 *                          des comptes, jamais un texte, un e-mail ni un téléphone)
 *   Spécialiste marketing  les promotions en caisse (marketing/src/promos_magasin.php), les bundles lancés (src/bundles.php),
 *                          les cartes de fidélité (marketing/src/fidelite_cartes.php), les profils des clients reconnus
 *                          (marketing/src/fidelite_profils.php, ce qui est déjà lu : rien ne se relit à TF Buddy ici)
 *   Contrôle qualité       les notes des contrôles photo du mois (consultant/src/controles_qualite.php)
 *   Formateur              les formations continues diffusées au magasin (formation/src/formation_continue.php)
 *
 * Un rapport : des lignes {libelle, valeur, detail, ton: '' | ok | mal, vue, bouton} — un petit tableau où seule la couleur
 * du chiffre parle — et des « à faire » de la forme d'agtAFaire {faire, raison, vue, bouton}, que l'écran ajoute à ceux de
 * Troop. Une source qui ne répond pas : sa ligne dit « pas lu », rien n'est inventé.
 *
 * Lu AU CLIC sur l'agent, pas avec la rangée : la fidélité demande plusieurs secondes à TF Buddy. Le rapport du marketing
 * est gardé AGR_GARDE secondes par magasin (`?frais=1` le relit).
 *
 *   GET /assistant/magasin/rapport?shop=&agent=[&frais=1]
 *       → {agent, lignes: [...], aFaire: [...], luLe}          (un agent sans rapport : lignes et aFaire vides)
 */

require_once __DIR__ . '/assistant_agents.php';

const AGR_GARDE = 900;              // le rapport du marketing : un quart d'heure
const AGR_OFFRE_VIEILLE = 3;        // jours : une offre en cours sans suite depuis plus de 3 jours se relance (OA_JOURS_SMS)
const AGR_PROMO_FIN = 14;           // jours : une promotion qui finit dans les 14 jours est nommée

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
 * magasin ; allumé, ce qui attend le magasin est ce qu'il a préparé (à valider) et les clients à appeler.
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
        $L[] = agrLigne('Envois à valider', (string) $aValider, $aValider > 0 ? 'préparés, ils attendent votre « Envoyer »' : '', $aValider > 0 ? 'mal' : '', 'offres', 'Ouvrir les offres');
        $L[] = agrLigne('Clients à appeler', (string) $aAppeler, $aAppeler > 0 ? '2 relances sans réponse' : '', $aAppeler > 0 ? 'mal' : '', 'offres', 'Ouvrir les offres');
        $L[] = agrLigne('Relances prévues', (string) (int) ($ch['relances'] ?? 0), '', '', 'offres', 'Ouvrir les offres');
    }
    $L[] = agrLigne('Converties en commande, 30 jours', count($conv) . ' sur ' . count($recentes),
        count($conv) > 0 ? agrNombre($total, 0) . "\u{a0}€ de commandes" : '', count($conv) > 0 ? 'ok' : '', 'offres', 'Ouvrir les offres');

    $F = [];
    $f = static fn (string $faire, string $raison) => ['faire' => $faire, 'raison' => $raison, 'vue' => 'offres', 'bouton' => 'Ouvrir les offres'];
    if ($aValider > 0) { $F[] = $f('Valider les envois préparés', agrCompte($aValider, 'offre') . ($aValider > 1 ? ' attendent' : ' attend') . ' votre « Envoyer »'); }
    if ($aAppeler > 0) { $F[] = $f('Appeler ' . agrCompte($aAppeler, 'client'), '2 relances sans réponse'); }
    if ($mode === 0 && $vieilles > 0) { $F[] = $f('Relancer les offres en cours', agrCompte($vieilles, 'offre') . ' sans suite depuis plus de ' . AGR_OFFRE_VIEILLE . ' jours'); }
    if ($passees > 0) { $F[] = $f('Convertir ou archiver les offres passées', agrCompte($passees, 'offre') . ' en cours dont le jour est passé'); }
    return ['lignes' => $L, 'aFaire' => $F];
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
    if ($cartes === null) { $L[] = agrLigne('Carte de fidélité', 'pas lu', '', '', 'fidelite', 'Voir mes clients'); }
    else {
        $inscrits = (int) ($cartes['participants']['unique_customers'] ?? 0);
        $actifs = (int) ($cartes['participants']['active_in_period'] ?? 0);
        $pretes = array_sum(array_map(static fn ($c) => is_array($c) ? (int) ($c['pretes'] ?? 0) : 0, (array) ($cartes['cartes'] ?? [])));
        $d = [agrCompte($actifs, 'actif') . ' ce mois'];
        if ($pretes > 0) { $d[] = agrCompte($pretes, 'récompense') . ($pretes > 1 ? ' prêtes' : ' prête') . ' à remettre'; }
        $L[] = agrLigne('Carte de fidélité', agrCompte($inscrits, 'inscrit'), implode(' · ', $d), '', 'fidelite', 'Voir mes clients');
    }
    if ($profils === null) { $L[] = agrLigne('Récurrence des clients', 'pas lu', '', '', 'fidelite', 'Voir mes clients'); }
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
                $mois . ' des ' . agrCompte($N, 'client') . ' reconnus en ' . $jours . ' jours · ' . $souvent . ($souvent > 1 ? ' viennent' : ' vient') . ' 2 fois par mois ou plus', '', 'fidelite', 'Voir mes clients')
            : agrLigne('Récurrence des clients', 'aucun client reconnu', 'en ' . $jours . ' jours : la carte se scanne en caisse', '', 'fidelite', 'Voir mes clients');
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
        return ['lignes' => [agrLigne('Note des contrôles ' . $mois, 'pas lu', 'les contrôles ne se lisent pas pour l’instant', '', 'taches', 'Ouvrir les contrôles')], 'aFaire' => []];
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
        ? agrLigne('Note des contrôles ' . $mois, 'aucune note', $aNoter > 0 ? agrCompte($aNoter, 'photo') . ' attend' . ($aNoter > 1 ? 'ent' : '') . ' l’avis du consultant' : '', '', 'taches', 'Ouvrir les contrôles')
        : agrLigne('Note des contrôles ' . $mois, agrNombre($moy) . ' sur 5', agrCompte($n, 'contrôle noté', 'contrôles notés') . ($aNoter > 0 ? ' · ' . $aNoter . ' en attente d’avis' : ''),
            $moy < $seuil ? 'mal' : 'ok', 'taches', 'Ouvrir les contrôles');
    if ($n > 0) {
        $noms = array_values(array_unique(array_filter($sous)));
        $L[] = agrLigne('Sous la note ' . $seuil . ($nomSeuil !== '' ? ' (' . mb_strtolower($nomSeuil) . ')' : ''), (string) count($sous),
            implode(', ', array_map(static fn ($t) => mb_substr($t, 0, 36), array_slice($noms, 0, 2))) . (count($noms) > 2 ? '…' : ''), $sous ? 'mal' : 'ok', 'taches', 'Ouvrir les contrôles');
    }
    $F = $sous ? [['faire' => 'Reprendre les contrôles notés non conformes', 'raison' => agrCompte(count($sous), 'contrôle') . ' sous la note ' . $seuil . ' ' . $mois,
        'vue' => 'taches', 'bouton' => 'Ouvrir les contrôles']] : [];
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
    $f = static fn (string $faire, string $raison) => ['faire' => $faire, 'raison' => $raison, 'vue' => $vue[0], 'bouton' => $vue[1]];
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
 * La lecture et la route
 * ------------------------------------------------------------------------- */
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
            return agrVente($offres, $suivi, $now);
        case 'specialiste-marketing':
            $cle = 'agrRapport:mkt:' . $shop;
            $g = $frais ? null : setting($cle);
            if (is_array($g) && is_array($g['r'] ?? null) && (int) ($g['ts'] ?? 0) > $now - AGR_GARDE) { return $g['r'] + ['gardeLe' => date('H:i', (int) $g['ts'])]; }
            $profils = null;
            if (function_exists('fpMagasin')) {
                // Ce qui est déjà lu des tickets : rien ne se relit à TF Buddy pour un rapport (la page Clients le fait).
                try { $profils = fpMagasin($shop, false, false); } catch (Throwable $e) { error_log('rapport d’agent, profils : ' . $e->getMessage()); }
            }
            $r = agrMarketing(agrLire('ep_promos_magasin_demandes', ['shop' => $shop]), agrLire('ep_bnd', ['shop' => $shop]),
                agrLire('ep_fidelite_cartes', ['shop' => $shop, 'periode' => 'mois']), is_array($profils) ? $profils : null, $auj);
            // Gardé seulement s'il est entier : une source muette se redemande au clic suivant.
            if (!array_filter($r['lignes'], static fn ($l) => $l['valeur'] === 'pas lu') && function_exists('settingEcrire')) {
                try { settingEcrire($cle, ['ts' => $now, 'r' => $r]); } catch (Throwable $e) { /* le rapport part quand même */ }
            }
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
