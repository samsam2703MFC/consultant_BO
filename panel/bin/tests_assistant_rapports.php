#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() de la route, sans en-têtes déjà partis

/**
 * Tests du rapport propre au magasin de cinq agents de l'Assistant IA (src/assistant_rapports.php, 05/12/2026) — sans
 * base, sans réseau.
 *
 *   php bin/tests_assistant_rapports.php
 *
 * Les calculs reçoivent ce que les pages du dashboard reçoivent (offres, demandes de bureau, commandes, tournées, bureaux,
 * entreprises, promotions, bundles, cartes, profils, contrôles, formations), en petit : on vérifie ce que chaque agent en dit, ce qu'il demande au magasin, la page que chaque ligne
 * ouvre, une source muette (« pas lu », rien d'inventé), et la route.
 */

require __DIR__ . '/../src/assistant_rapports.php';

$n = 0; $ko = 0;
function verifie(string $quoi, bool $ok, string $vu = ''): void
{
    global $n, $ko; $n++;
    if ($ok) { echo "  ok  $quoi\n"; } else { $ko++; echo "  KO  $quoi" . ($vu !== '' ? "\n      vu : $vu" : '') . "\n"; }
}
$j = static fn ($v) => (string) json_encode($v, JSON_UNESCAPED_UNICODE);
$val = static fn (array $r, string $lib) => array_values(array_filter($r['lignes'], static fn ($l) => $l['libelle'] === $lib))[0] ?? null;

// --- Spécialiste vente : les offres -----------------------------------------------------------------
$now = strtotime('2026-12-05 10:00:00');
$offres = [
    ['id' => 9, 'etat' => 'cours', 'jour' => '2026-12-20', 'cree' => '2026-12-04 09:00:00', 'total' => 100],   // récente
    ['id' => 8, 'etat' => 'cours', 'jour' => '2026-12-18', 'cree' => '2026-11-28 09:00:00', 'total' => 200],   // sans suite depuis 7 jours
    ['id' => 7, 'etat' => 'cours', 'jour' => '2026-10-06', 'cree' => '2026-09-08 08:47:44', 'total' => 195],   // le jour est passé
    ['id' => 6, 'etat' => 'conv', 'jour' => '2026-11-27', 'cree' => '2026-11-23 17:59:52', 'total' => 638],
    ['id' => 5, 'etat' => 'conv', 'jour' => '2026-10-01', 'cree' => '2026-09-20 10:00:00', 'total' => 50],      // hors des 30 jours
];
$r = agrVente($offres, null, $now);
verifie('les offres en cours, celles dont le jour est passé dites en rouge', $val($r, 'Offres en cours')['valeur'] === '3' && $val($r, 'Offres en cours')['detail'] === 'dont 1 au jour passé' && $val($r, 'Offres en cours')['ton'] === 'mal', $j($r['lignes'][0]));
verifie('les converties des 30 derniers jours et leur montant', $val($r, 'Converties en commande, 30 jours')['valeur'] === '1 sur 3' && str_contains($val($r, 'Converties en commande, 30 jours')['detail'], '638'), $j($r['lignes']));
verifie('poste éteint : relancer les offres sans suite, convertir ou archiver les passées', array_column($r['aFaire'], 'faire') === ['Relancer les offres en cours', 'Convertir ou archiver les offres passées']
    && $r['aFaire'][0]['raison'] === "1\u{a0}offre sans suite depuis plus de 3 jours" && $r['aFaire'][0]['vue'] === 'offres' && $r['aFaire'][0]['bouton'] === 'Ouvrir les offres', $j($r['aFaire']));
verifie('poste éteint : pas de ligne « à valider » ni « à appeler »', $val($r, 'Messages à valider') === null && $val($r, 'Clients à appeler') === null);
$r = agrVente($offres, ['mode' => 1, 'chiffres' => ['aValider' => 2, 'aAppeler' => 1, 'relances' => 3]], $now);
verifie('poste allumé : les comptes de ce qu’il a préparé ; valider et appeler restent les à-faire de la rangée (oaAFaire), pas répétés', array_column($r['aFaire'], 'faire') === ['Convertir ou archiver les offres passées']
    && $val($r, 'Messages à valider')['valeur'] === '2' && $val($r, 'Messages à valider')['ton'] === 'mal' && $val($r, 'Clients à appeler')['valeur'] === '1' && $val($r, 'Relances prévues')['valeur'] === '3', $j($r));
$r = agrVente([$offres[2]], null, $now);
verifie('toutes les offres en cours sont passées : dit sans « dont »', $val($r, 'Offres en cours')['valeur'] === '1' && $val($r, 'Offres en cours')['detail'] === 'leur jour est passé', $j($r['lignes'][0]));
$r = agrVente([], null, $now);
verifie('aucune offre : zéro partout, rien à faire', $val($r, 'Offres en cours')['valeur'] === '0' && $val($r, 'Offres en cours')['ton'] === '' && $r['aFaire'] === [], $j($r));
$r = agrVente(null, null, $now);
verifie('les offres illisibles : « pas lu », rien d’inventé', $r['lignes'][0]['valeur'] === 'pas lu' && $r['aFaire'] === []);

// --- Spécialiste vente : les bureaux, les entreprises, les commandes, la livraison -------------------
$dev = ['demandes' => [
    ['id' => 3, 'statut' => 'a_valider', 'le' => '2026-12-04 14:03', 'traite' => null],
    ['id' => 2, 'statut' => 'a_valider', 'le' => '2026-12-01 09:00', 'traite' => null],
    ['id' => 1, 'statut' => 'hors_zone', 'le' => '2026-11-27 19:42', 'traite' => null],
    ['id' => 5, 'statut' => 'cree', 'le' => '2026-11-20 10:00', 'traite' => '2026-11-22 11:00'],
    ['id' => 4, 'statut' => 'rejoint', 'le' => '2026-09-01 10:00', 'traite' => '2026-09-02 11:00'],     // hors des 30 jours
], 'questionnaire' => ['actif' => true, 'promo' => 118]];
$somme = static fn (int $n, float $ca) => ['n' => $n, 'ca' => $ca];
$jour = ['tfb' => ['ok' => true, 'refus' => false, 'motif' => null],
    'totaux' => ['total' => $somme(29, 1926.25), 'webshop' => $somme(3, 121.3), 'comptoir' => $somme(22, 1500), 'bureau' => $somme(4, 304.95), 'livrer' => $somme(5, 400), 'retirer' => $somme(24, 1526.25), 'aPreparer' => 16, 'sansTournee' => 2],
    'tournees' => [['id' => 1, 'commandes' => [11, 12], 'sansCommande' => 1], ['id' => 2, 'commandes' => [13], 'sansCommande' => 0]],
    'demain' => ['date' => '2026-12-06', 'coupure' => '16:00', 'ouvert' => true, 'commandes' => $somme(26, 1214),
        'tournees' => [['id' => 1, 'bureaux' => [['client' => 1, 'nom' => 'A', 'commande' => true], ['client' => 2, 'nom' => 'B', 'commande' => false], ['client' => 3, 'nom' => 'C', 'commande' => false]]]]]];
$liv = ['ok' => true, 'bureaux' => [['id' => 1, 'statut' => 'active', 'site' => 4], ['id' => 2, 'statut' => 'active', 'site' => null], ['id' => 3, 'statut' => 'paused', 'site' => 5]]];
$ent = agrEntreprises(['entreprises' => [['id' => 1, 'nom' => 'Société secrète', 'recurrence' => 'active', 'n12' => 12], ['id' => 2, 'nom' => 'Autre', 'recurrence' => 'inactif', 'n12' => 1], ['id' => 3, 'nom' => 'Muette', 'recurrence' => 'inactif', 'n12' => 0]], 'incompletes' => 2]);
verifie('les entreprises réduites à des comptes, sans un nom', $ent === ['total' => 3, 'actives' => 1, 'commandent' => 2, 'incompletes' => 2], $j($ent));
verifie('… la liste de base ne dit pas la récurrence : « actives » inconnu', agrEntreprises(['entreprises' => [['id' => 1, 'recurrence' => null, 'n12' => 2]], 'incompletes' => 0])['actives'] === null && agrEntreprises(['error' => 'x']) === null);
$sem = agrSemaine(['totaux' => ['bureau' => $somme(6, 480.5)], 'avant' => ['du' => '2026-11-22', 'bureau' => $somme(9, 700)], 'bureaux' => [['client' => 1, 'nom' => 'A', 'total' => $somme(4, 300)], ['client' => 2, 'nom' => 'B', 'total' => $somme(2, 180.5)]]]);
verifie('les commandes de bureau de la semaine face à celle d’avant', $sem === ['n' => 6, 'ca' => 480.5, 'avant' => 9, 'bureaux' => 2] && agrSemaine(null) === null, $j($sem));

$r = agrVenteBureaux($dev, $jour, $liv, $ent, $sem, $now);
verifie('les demandes de bureau à valider, la plus ancienne datée, en rouge', $val($r, 'Demandes de bureau à valider')['valeur'] === '2' && $val($r, 'Demandes de bureau à valider')['detail'] === 'la plus ancienne reçue le 01/12' && $val($r, 'Demandes de bureau à valider')['ton'] === 'mal', $j($r['lignes'][0]));
verifie('les bureaux créés sur les demandes des 30 jours, le formulaire', $val($r, 'Bureaux créés, 30 jours')['valeur'] === "1 sur 4\u{a0}demandes" && $val($r, 'Demandes hors zone')['valeur'] === '1'
    && $val($r, 'Formulaire d’inscription des bureaux')['valeur'] === 'en ligne' && $val($r, 'Formulaire d’inscription des bureaux')['detail'] === 'avec son bon de bienvenue', $j($r['lignes']));
verifie('les bureaux livrés : les actifs, celui sans site de livraison', $val($r, 'Bureaux livrés')['valeur'] === '2' && str_contains($val($r, 'Bureaux livrés')['detail'], '1 sans site de livraison') && $val($r, 'Bureaux livrés')['ton'] === 'mal', $j($val($r, 'Bureaux livrés')));
verifie('les entreprises actives sur le total, vers Clients', $val($r, 'Entreprises actives')['valeur'] === '1 sur 3' && $val($r, 'Entreprises actives')['vue'] === 'clients' && str_contains($val($r, 'Entreprises actives')['detail'], 'fiches incomplètes'), $j($val($r, 'Entreprises actives')));
verifie('les commandes du jour par canal', $val($r, 'Commandes du jour')['valeur'] === '29' && str_contains($val($r, 'Commandes du jour')['detail'], '3 du webshop') && str_contains($val($r, 'Commandes du jour')['detail'], '4 de bureau'), $j($val($r, 'Commandes du jour')));
verifie('à livrer aujourd’hui, celles sans tournée en rouge', $val($r, 'À livrer aujourd’hui')['valeur'] === '5' && $val($r, 'À livrer aujourd’hui')['detail'] === 'dont 2 sans tournée' && $val($r, 'À livrer aujourd’hui')['ton'] === 'mal');
verifie('les tournées du jour, leurs commandes, les bureaux sans commande', $val($r, 'Tournées du jour')['valeur'] === '2' && $val($r, 'Tournées du jour')['detail'] === "3\u{a0}commandes · 1\u{a0}bureau sans commande" && $val($r, 'Tournées du jour')['vue'] === 'tournees', $j($val($r, 'Tournées du jour')));
verifie('demain : les commandes, les bureaux qui n’ont pas commandé', $val($r, 'Commandes pour demain')['valeur'] === '26' && str_contains($val($r, 'Commandes pour demain')['detail'], "2 sur 3\u{a0}bureaux sans commande"), $j($val($r, 'Commandes pour demain')));
verifie('les commandes de bureau de 7 jours, en rouge quand elles baissent', $val($r, 'Commandes de bureau, 7 jours')['valeur'] === '6' && str_contains($val($r, 'Commandes de bureau, 7 jours')['detail'], '9 les 7 jours d’avant') && $val($r, 'Commandes de bureau, 7 jours')['ton'] === 'mal', $j($val($r, 'Commandes de bureau, 7 jours')));
verifie('deux groupes, dans l’ordre', array_values(array_unique(array_column($r['lignes'], 'groupe'))) === ['Bureaux et entreprises', 'Commandes et livraison']);
verifie('à faire : placer dans une tournée d’abord (urgent), puis valider, relier, relancer pour demain', array_column($r['urgent'], 'faire') === ["Placer 2\u{a0}commandes dans une tournée"]
    && array_column($r['aFaire'], 'faire') === ["Valider 2\u{a0}demandes de bureau", "Relier 1\u{a0}bureau à un site de livraison", "Relancer 2\u{a0}bureaux pour demain"]
    && $r['aFaire'][2]['raison'] === "pas encore de commande, à passer avant 16\u{a0}h" && $r['aFaire'][0]['vue'] === 'bureaux' && $r['urgent'][0]['vue'] === 'commandes::livrer' && $r['urgent'][0]['bouton'] === 'Voir les commandes à livrer', $j([$r['urgent'], $r['aFaire']]));
verifie('aucun nom d’entreprise ni de bureau ne sort', !str_contains($j($r), 'secrète') && !preg_match('/"nom"/', $j($r)));
$refus = ['ok' => false, 'refus' => true, 'texte' => 'Les comptes du cockpit n’ont pas accès…'];
$r = agrVenteBureaux(['demandes' => [], 'questionnaire' => null], ['tfb' => $refus, 'totaux' => ['total' => $somme(0, 0), 'sansTournee' => 0], 'tournees' => [], 'demain' => ['ouvert' => false, 'commandes' => $somme(0, 0), 'tournees' => []]], $refus, null, null, $now);
verifie('TF Buddy refuse les tournées et les bureaux : « pas lu », et pourquoi', $val($r, 'Tournées du jour')['valeur'] === 'pas lu' && $val($r, 'Tournées du jour')['detail'] === 'connectez le compte TF Buddy du magasin'
    && $val($r, 'Bureaux livrés')['valeur'] === 'pas lu' && $val($r, 'Bureaux livrés')['detail'] === 'connectez le compte TF Buddy du magasin', $j($r['lignes']));
verifie('… rien à valider, pas de formulaire : zéro, rien à faire, rien d’inventé', $val($r, 'Demandes de bureau à valider')['valeur'] === '0' && $val($r, 'Demandes de bureau à valider')['ton'] === '' && $val($r, 'Formulaire d’inscription des bureaux') === null
    && $val($r, 'Entreprises')['valeur'] === 'pas lu' && $val($r, 'Commandes de bureau, 7 jours')['valeur'] === 'pas lu' && $val($r, 'Commandes du jour')['valeur'] === '0' && $r['aFaire'] === [] && $r['urgent'] === [], $j($r));
$r = agrVenteBureaux(['demandes' => [], 'questionnaire' => ['actif' => false, 'promo' => null]], null, null, $ent, $sem, $now);
verifie('le formulaire éteint en rouge ; les commandes illisibles : « pas lu »', $val($r, 'Formulaire d’inscription des bureaux')['valeur'] === 'éteint' && $val($r, 'Formulaire d’inscription des bureaux')['ton'] === 'mal' && $val($r, 'Commandes du jour')['valeur'] === 'pas lu' && $val($r, 'Tournées du jour') === null);
$tard = $jour; $tard['demain']['ouvert'] = false;
verifie('après 16 h, plus de relance pour demain', !in_array("Relancer 2\u{a0}bureaux pour demain", array_column(agrVenteBureaux($dev, $tard, $liv, $ent, $sem, $now)['aFaire'], 'faire'), true));

// --- Spécialiste marketing ---------------------------------------------------------------------------
$promos = ['demandes' => [
        ['nom' => 'Cougnous & Peperkoek', 'statut' => 'en_caisse', 'du' => '2026-10-31 00:00', 'au' => '2026-12-15 23:59'],
        ['nom' => 'Sandwiches 10+5', 'statut' => 'en_caisse', 'du' => '2026-10-21 00:00', 'au' => '2027-10-20 23:59'],
        ['nom' => 'Pas encore', 'statut' => 'en_caisse', 'du' => '2026-12-20 00:00', 'au' => '2026-12-31 23:59'],
        ['nom' => 'Brouillon', 'statut' => 'brouillon', 'du' => '2026-12-01 00:00', 'au' => '2026-12-31 23:59'],
        ['nom' => 'Finie', 'statut' => 'en_caisse', 'du' => '2026-11-01 00:00', 'au' => '2026-11-30 23:59']],
    'panel' => [['nom' => '4+1', 'etat' => 'active', 'du' => null, 'au' => null], ['nom' => 'Arrêtée', 'etat' => 'inactive', 'du' => null, 'au' => null]]];
$bundles = ['lances' => [['nom' => 'Café + croissant', 'statut' => 'en_caisse'], ['nom' => 'Vieux', 'statut' => 'terminee'], ['nom' => 'Demain', 'statut' => 'a_venir']], 'couples' => [[], []]];
$cartes = ['participants' => ['unique_customers' => 101, 'active_in_period' => 5], 'cartes' => [['pretes' => 51], ['pretes' => 1]]];
$profils = ['scannes' => 681, 'memoire' => 90, 'profils' => [['seuil' => 12, 'clients' => 0], ['seuil' => 4, 'clients' => 1], ['seuil' => 2, 'clients' => 13], ['seuil' => 1, 'clients' => 218], ['seuil' => 0, 'clients' => 449]]];
$r = agrMarketing($promos, $bundles, $cartes, $profils, '2026-12-05');
verifie('les promotions en caisse aujourd’hui (ni brouillon, ni à venir, ni finie), du magasin et du réseau, et celle qui finit bientôt',
    $val($r, 'Promotions en cours')['valeur'] === '3' && $val($r, 'Promotions en cours')['detail'] === '2 du magasin, 1 du réseau · « Cougnous & Peperkoek » finit le 15/12' && $val($r, 'Promotions en cours')['vue'] === 'promos', $j($val($r, 'Promotions en cours')));
verifie('les bundles en caisse, ceux à venir', $val($r, 'Bundles en caisse')['valeur'] === '1' && $val($r, 'Bundles en caisse')['detail'] === 'Café + croissant · 1 à venir', $j($val($r, 'Bundles en caisse')));
verifie('la carte de fidélité : inscrits, actifs du mois, récompenses prêtes', $val($r, 'Carte de fidélité')['valeur'] === "101\u{a0}inscrits" && $val($r, 'Carte de fidélité')['detail'] === "5\u{a0}actifs ce mois · 52\u{a0}récompenses prêtes à remettre"
    && $val($r, 'Carte de fidélité')['vue'] === 'fidelite:c' && $val($r, 'Récurrence des clients')['vue'] === 'fidelite:p', $j($val($r, 'Carte de fidélité')));
verifie('la récurrence : qui revient chaque mois, qui vient deux fois ou plus', $val($r, 'Récurrence des clients')['valeur'] === "34\u{a0}% reviennent chaque mois"
    && $val($r, 'Récurrence des clients')['detail'] === "232 des 681\u{a0}clients reconnus en 90 jours · 14 viennent 2 fois par mois ou plus", $j($val($r, 'Récurrence des clients')));
verifie('il informe, il ne demande rien', $r['aFaire'] === []);
$r = agrMarketing($promos, ['lances' => [], 'couples' => [[], [], []]], null, ['scannes' => 0, 'memoire' => 90, 'profils' => []], '2026-12-05');
verifie('aucun bundle en caisse : ceux que le Spécialiste vente propose', $val($r, 'Bundles en caisse')['valeur'] === '0' && $val($r, 'Bundles en caisse')['detail'] === "3\u{a0}bundles à lancer proposés", $j($val($r, 'Bundles en caisse')));
verifie('une source muette : sa ligne dit « pas lu », les autres restent', $val($r, 'Carte de fidélité')['valeur'] === 'pas lu' && $val($r, 'Promotions en cours')['valeur'] === '3');
verifie('aucun client reconnu : dit tel quel, sans pourcentage', $val($r, 'Récurrence des clients')['valeur'] === 'aucun client reconnu', $j($val($r, 'Récurrence des clients')));

// --- Contrôle qualité -----------------------------------------------------------------------------------
$q = ['seuil' => 4, 'niveaux' => [['n' => 5, 'nom' => 'Exemplaire'], ['n' => 4, 'nom' => 'Conforme'], ['n' => 1, 'nom' => 'Non conforme — critique']], 'api' => ['erreur' => null], 'lignes' => [
    ['tache' => 'Photo du comptoir - Pains', 'note' => 1, 'etat' => 1], ['tache' => 'étiquetage des prix et allergènes', 'note' => 3, 'etat' => 3], ['tache' => 'Cuisson', 'note' => 5, 'etat' => 5],
    ['tache' => 'Vitrine', 'note' => 4, 'etat' => 4], ['tache' => 'Sol', 'note' => null, 'etat' => 'a_noter'], ['tache' => 'Frigo', 'note' => null, 'etat' => 'non_rendue']]];
$r = agrQualite($q, 'de décembre');
verifie('la note moyenne des contrôles notés, en rouge sous le seuil', $r['lignes'][0]['libelle'] === 'Note des contrôles de décembre' && $r['lignes'][0]['valeur'] === '3,3 sur 5' && $r['lignes'][0]['ton'] === 'mal'
    && $r['lignes'][0]['detail'] === "4\u{a0}contrôles notés · 1 en attente d’avis", $j($r['lignes'][0]));
verifie('les contrôles sous le seuil, nommés', $r['lignes'][1]['libelle'] === 'Sous la note 4 (conforme)' && $r['lignes'][1]['valeur'] === '2' && str_contains($r['lignes'][1]['detail'], 'Photo du comptoir - Pains'), $j($r['lignes'][1]));
verifie('… et ce qu’il demande : les reprendre, dans les contrôles', $r['aFaire'] === [['faire' => 'Reprendre les contrôles notés non conformes', 'raison' => "2\u{a0}contrôles sous la note 4 de décembre", 'vue' => 'taches::retours', 'bouton' => 'Voir les non-conformités']], $j($r['aFaire']));
$r = agrQualite(['seuil' => 4, 'niveaux' => [], 'lignes' => [['tache' => 'A', 'note' => 5, 'etat' => 5], ['tache' => 'B', 'note' => 4, 'etat' => 4]]]);
verifie('tout est conforme : en vert, rien à faire', $r['lignes'][0]['valeur'] === '4,5 sur 5' && $r['lignes'][0]['ton'] === 'ok' && $r['lignes'][1]['valeur'] === '0' && $r['aFaire'] === [], $j($r));
$r = agrQualite(['seuil' => 4, 'lignes' => [['tache' => 'A', 'note' => null, 'etat' => 'a_noter']]]);
verifie('aucune note ce mois : dit tel quel, pas de moyenne', $r['lignes'][0]['valeur'] === 'aucune note' && count($r['lignes']) === 1 && $r['aFaire'] === [], $j($r));
verifie('les contrôles illisibles : « pas lu »', agrQualite(null)['lignes'][0]['valeur'] === 'pas lu');

// --- Formateur ---------------------------------------------------------------------------------------------
$D = [
    ['titre' => 'La bûche praliné', 'categorie' => 'nouveau_produit', 'produit' => 'Bûche', 'statut' => 'en_cours', 'retard' => false, 'echeance' => '2026-12-12', 'photos' => ['grille' => [['etat' => 'conforme'], ['etat' => 'a_faire']]]],
    ['titre' => 'Le cougnou', 'categorie' => 'technique', 'produit' => 'Cougnou', 'statut' => 'a_valider', 'retard' => false, 'echeance' => null, 'photos' => ['grille' => []]],
    ['titre' => 'Hygiène', 'categorie' => 'connaissance', 'produit' => null, 'statut' => 'en_cours', 'retard' => false, 'echeance' => null, 'photos' => ['grille' => []]],
    ['titre' => 'La galette', 'categorie' => 'nouveau_produit', 'produit' => null, 'statut' => 'validee', 'retard' => false, 'echeance' => null, 'photos' => ['grille' => []]],
];
$r = agrFormation($D);
verifie('les formations de produit à terminer (un nouveau produit, ou reliée à un produit), celles qui attendent le consultant, les autres',
    $r['lignes'][0]['valeur'] === '1' && $r['lignes'][0]['detail'] === '« La bûche praliné »' && $r['lignes'][1]['libelle'] === 'En attente de validation' && $r['lignes'][1]['valeur'] === '1'
    && $r['lignes'][1]['detail'] === '« Le cougnou » · votre consultant valide' && $r['lignes'][2] === agrLigne('Autres formations en cours', '1', '', '', 'formation', 'Ouvrir les formations'), $j($r['lignes']));
verifie('ce qu’il demande : terminer la formation (son échéance), déposer la photo du jour', $r['aFaire'] === [
    ['faire' => 'Terminer la formation « La bûche praliné »', 'raison' => 'échéance le 12/12', 'vue' => 'formation', 'bouton' => 'Ouvrir les formations'],
    ['faire' => 'Déposer la photo qualité du jour', 'raison' => "1\u{a0}formation attend sa photo", 'vue' => 'formation', 'bouton' => 'Ouvrir les formations']], $j($r['aFaire']));
$D1 = $D; $D1[0]['id'] = 41;
$r = agrFormation($D1);
verifie('une seule formation à terminer, et son numéro : le bouton l’ouvre (05/12/2026)', $r['aFaire'][0]['vue'] === 'formation::41' && $r['aFaire'][0]['bouton'] === 'Ouvrir la formation' && $r['aFaire'][1]['vue'] === 'formation::41'
    && $r['lignes'][0]['vue'] === 'formation', $j($r['aFaire']));
$D[0]['retard'] = true;
$r = agrFormation($D);
verifie('en retard : dit en rouge, et dans la raison', $r['lignes'][0]['ton'] === 'mal' && str_contains($r['lignes'][0]['detail'], '1 en retard') && $r['aFaire'][0]['raison'] === "1\u{a0}formation en retard", $j($r));
$r = agrFormation([]);
verifie('aucune formation diffusée : zéro, rien à faire', $r['lignes'][0]['valeur'] === '0' && $r['lignes'][1]['valeur'] === '0' && count($r['lignes']) === 2 && $r['aFaire'] === []);
verifie('les formations illisibles : « pas lu »', agrFormation(null)['lignes'][0]['valeur'] === 'pas lu');

// --- Directeur financier : les impayés et leurs rappels (09/12/2026) ------------------------------------------
$modes = [0 => 'Éteint', 1 => 'Prépare, vous validez', 2 => 'Relance seul'];
$ch = ['aValider' => 2, 'prevus' => 1, 'aAppeler' => 1, 'envoyes7' => 3, 'echues' => ['n' => 4, 'montant' => 332.8, 'entreprises' => 3],
    'payes30' => ['n' => 1, 'montant' => 76.8], 'sansRappel' => 0, 'suspendues' => 1];
$lu = ['mode' => 1, 'modes' => $modes, 'connu' => true, 'delais' => ['doux' => 7, 'rappel' => 14, 'puis' => 7, 'source' => 'reseau'], 'chiffres' => $ch];
$r = agrFinancier($lu);
verifie('l’échu en rouge, au centime, avec ses factures et ses entreprises', $val($r, 'Factures échues')['valeur'] === "332,80\u{a0}€" && $val($r, 'Factures échues')['ton'] === 'mal'
    && $val($r, 'Factures échues')['detail'] === "4\u{a0}factures · 3\u{a0}entreprises", $j($r['lignes'][0]));
verifie('le mode et les délais du réseau', $val($r, 'Rappels de paiement')['valeur'] === 'prépare, vous validez' && $val($r, 'Rappels de paiement')['detail'] === 'doux à 7 jours, rappel à 14, puis tous les 7 jours', $j($r['lignes']));
verifie('à valider, à appeler, envoyés, payés après un rappel, suspendus', $val($r, 'À valider')['valeur'] === '2' && $val($r, 'À valider')['ton'] === 'mal' && $val($r, 'À appeler')['valeur'] === '1'
    && $val($r, 'Rappels envoyés · 7 jours')['valeur'] === '3' && $val($r, 'Payées après un rappel · 30 jours')['valeur'] === '1' && $val($r, 'Payées après un rappel · 30 jours')['ton'] === 'ok'
    && str_contains($val($r, 'Payées après un rappel · 30 jours')['detail'], '76,80') && $val($r, 'Rappels suspendus')['valeur'] === '1', $j($r['lignes']));
verifie('allumé : ses à-faire sont ceux de la rangée (rpAFaire), le rapport ne les répète pas', $r['aFaire'] === []);
verifie('chaque ligne ouvre les impayés des entreprises', !array_filter($r['lignes'], static fn ($l) => $l['vue'] !== 'factures:emises:impayes'));
verifie('aucun nom d’entreprise, aucun contact', !preg_match('/@|\+32|Cabinet/u', $j($r)));
$r = agrFinancier(['mode' => 0, 'connu' => false, 'modes' => $modes, 'delais' => ['doux' => 7, 'rappel' => 14, 'puis' => 7, 'source' => 'defaut'], 'chiffres' => ['payes30' => ['n' => 0, 'montant' => 0]] + $ch]);
verifie('jamais allumé avec de l’échu : « jamais allumés » en rouge, délais d’origine, relancer est au magasin',
    $val($r, 'Rappels de paiement')['valeur'] === 'jamais allumés' && $val($r, 'Rappels de paiement')['ton'] === 'mal' && str_contains($val($r, 'Rappels de paiement')['detail'], 'délais d’origine')
    && $val($r, 'À valider') === null && $val($r, 'Payées après un rappel · 30 jours') === null && array_column($r['aFaire'], 'faire') === ['Relancer les factures échues'], $j($r));
$r = agrFinancier(['chiffres' => ['echues' => ['n' => 0, 'montant' => 0, 'entreprises' => 0], 'payes30' => null] + $ch] + $lu);
verifie('rien d’échu : « aucune » en vert ; des factures illisibles : pas de « payées après rappel »', $val($r, 'Factures échues')['valeur'] === 'aucune' && $val($r, 'Factures échues')['ton'] === 'ok'
    && $val($r, 'Payées après un rappel · 30 jours') === null, $j($r['lignes']));
verifie('les impayés illisibles : « pas lu », rien à faire', agrFinancier(null)['lignes'][0]['valeur'] === 'pas lu' && agrFinancier(null)['aFaire'] === []);

// --- les pages, la route --------------------------------------------------------------------------------------
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
verifie('chaque page ouverte par une ligne ou un à-faire est une page du dashboard', (static function () use ($js, $offres, $promos, $bundles, $cartes, $profils, $q, $D, $now, $dev, $jour, $liv, $ent, $sem): bool {
    $b = agrVenteBureaux($dev, $jour, $liv, $ent, $sem, $now);
    $tout = [agrVente($offres, ['mode' => 1, 'chiffres' => ['aValider' => 1, 'aAppeler' => 1]], $now), $b, ['lignes' => [], 'aFaire' => $b['urgent']], agrVenteBureaux(null, null, null, null, null, $now), agrMarketing($promos, $bundles, $cartes, $profils, '2026-12-05'), agrMarketing(null, null, null, null, '2026-12-05'), agrQualite($q), agrFormation($D)];
    foreach ($tout as $r) {
        foreach (array_merge($r['lignes'], $r['aFaire']) as $l) {
            if ($l['vue'] === '' || $l['bouton'] === '') { echo "      sans page : " . json_encode($l, JSON_UNESCAPED_UNICODE) . "\n"; return false; }
            if (!preg_match("/\\['" . preg_quote(explode(':', $l['vue'])[0], '/') . "', '/", $js)) { echo "      page inconnue : {$l['vue']}\n"; return false; }
            if (!agtDestinationConnue($l['vue'])) { echo "      onglet ou filtre inconnu : {$l['vue']}\n"; return false; }
        }
    }
    return true;
})());
verifie('les cinq agents qui ont un rapport sont des agents de l’équipe', AGT_RAPPORTS === ['specialiste-vente', 'specialiste-marketing', 'controle-qualite', 'formateur', 'directeur-financier'] && !array_diff(AGT_RAPPORTS, array_keys(AGT_AGENTS)));
verifie('le dashboard le lit au clic et ne redessine que l’à-faire et le rapport', str_contains($js, "'/assistant/magasin/rapport?shop='") && str_contains($js, 'k.innerHTML = iaAgentQuoi(b, k.dataset.part') && str_contains($js, 'class="ag-d-k"'));
verifie('… avec le compte TF Buddy du magasin (les tournées et les bureaux ne s’ouvrent qu’à lui), un intertitre par groupe', str_contains($js, "lireTfb('/assistant/magasin/rapport?shop='") && str_contains($js, "window.DashTfb.entetes(S.shop, API)") && str_contains($js, '<tr class="g"><td colspan="4">'));

$_GET = ['shop' => '2', 'agent' => 'acheteur'];
$r = ep_assistant_rapport();
verifie('la route : un agent sans rapport répond vide', $r['agent'] === 'acheteur' && $r['lignes'] === [] && $r['aFaire'] === [] && isset($r['luLe']), $j($r));
$_GET = ['shop' => '2', 'agent' => 'specialiste-vente'];
$r = ep_assistant_rapport();
verifie('… un agent dont la source n’est pas chargée : « pas lu », sans erreur', $r['lignes'][0]['valeur'] === 'pas lu' && $_GET === ['shop' => '2', 'agent' => 'specialiste-vente'], $j($r));
verifie('… ses trois groupes, chaque source muette dite « pas lu »', array_values(array_unique(array_column($r['lignes'], 'groupe'))) === ['Offres', 'Bureaux et entreprises', 'Commandes et livraison']
    && count(array_filter($r['lignes'], static fn ($l) => $l['valeur'] === 'pas lu')) === count($r['lignes']) && $r['aFaire'] === [], $j($r));
$_GET = ['shop' => '2', 'agent' => 'formateur'];
verifie('… le formateur sans le module Formation : « pas lu »', ep_assistant_rapport()['lignes'][0]['valeur'] === 'pas lu');
$_GET = ['shop' => '2', 'agent' => 'directeur-financier'];
verifie('… le directeur financier sans les rappels chargés : « pas lu »', ep_assistant_rapport()['lignes'][0]['valeur'] === 'pas lu');
$_GET = ['shop' => '2', 'agent' => 'inconnu'];
$r = ep_assistant_rapport();
verifie('… un agent inconnu : 422', http_response_code() === 422 && isset($r['error']));
http_response_code(200);
$_GET = ['agent' => 'formateur'];
$r = ep_assistant_rapport();
verifie('… sans magasin : 422', http_response_code() === 422 && isset($r['error']));

echo $ko === 0 ? "\nTout est vert : $n vérifications.\n" : "\n$ko échec(s) sur $n.\n";
exit($ko === 0 ? 0 : 1);
