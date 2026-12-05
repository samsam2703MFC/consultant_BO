#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() de la route, sans en-têtes déjà partis

/**
 * Tests du rapport propre au magasin de quatre agents de l'Assistant IA (src/assistant_rapports.php, 05/12/2026) — sans
 * base, sans réseau.
 *
 *   php bin/tests_assistant_rapports.php
 *
 * Les calculs reçoivent ce que les pages du dashboard reçoivent (offres, promotions, bundles, cartes, profils, contrôles,
 * formations), en petit : on vérifie ce que chaque agent en dit, ce qu'il demande au magasin, la page que chaque ligne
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
verifie('poste éteint : pas de ligne « à valider » ni « à appeler »', $val($r, 'Envois à valider') === null && $val($r, 'Clients à appeler') === null);
$r = agrVente($offres, ['mode' => 1, 'chiffres' => ['aValider' => 2, 'aAppeler' => 1, 'relances' => 3]], $now);
verifie('poste allumé : ce qu’il a préparé attend le magasin, les relances sont les siennes', array_column($r['aFaire'], 'faire') === ['Valider les envois préparés', "Appeler 1\u{a0}client", 'Convertir ou archiver les offres passées']
    && $val($r, 'Envois à valider')['valeur'] === '2' && $val($r, 'Envois à valider')['ton'] === 'mal' && $val($r, 'Relances prévues')['valeur'] === '3', $j($r));
$r = agrVente([$offres[2]], null, $now);
verifie('toutes les offres en cours sont passées : dit sans « dont »', $val($r, 'Offres en cours')['valeur'] === '1' && $val($r, 'Offres en cours')['detail'] === 'leur jour est passé', $j($r['lignes'][0]));
$r = agrVente([], null, $now);
verifie('aucune offre : zéro partout, rien à faire', $val($r, 'Offres en cours')['valeur'] === '0' && $val($r, 'Offres en cours')['ton'] === '' && $r['aFaire'] === [], $j($r));
$r = agrVente(null, null, $now);
verifie('les offres illisibles : « pas lu », rien d’inventé', $r['lignes'][0]['valeur'] === 'pas lu' && $r['aFaire'] === []);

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
    && $val($r, 'Carte de fidélité')['vue'] === 'fidelite', $j($val($r, 'Carte de fidélité')));
verifie('la récurrence : qui revient chaque mois, qui vient deux fois ou plus', $val($r, 'Récurrence des clients')['valeur'] === "34\u{a0}% reviennent chaque mois"
    && $val($r, 'Récurrence des clients')['detail'] === "232 des 681\u{a0}clients reconnus en 90 jours · 14 viennent 2 fois par mois ou plus", $j($val($r, 'Récurrence des clients')));
verifie('il informe, il ne demande rien', $r['aFaire'] === []);
$r = agrMarketing($promos, ['lances' => [], 'couples' => [[], [], []]], null, ['scannes' => 0, 'memoire' => 90, 'profils' => []], '2026-12-05');
verifie('aucun bundle en caisse : ceux que le Coach propose', $val($r, 'Bundles en caisse')['valeur'] === '0' && $val($r, 'Bundles en caisse')['detail'] === "3\u{a0}bundles à lancer proposés", $j($val($r, 'Bundles en caisse')));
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
verifie('… et ce qu’il demande : les reprendre, dans les contrôles', $r['aFaire'] === [['faire' => 'Reprendre les contrôles notés non conformes', 'raison' => "2\u{a0}contrôles sous la note 4 de décembre", 'vue' => 'taches', 'bouton' => 'Ouvrir les contrôles']], $j($r['aFaire']));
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
$D[0]['retard'] = true;
$r = agrFormation($D);
verifie('en retard : dit en rouge, et dans la raison', $r['lignes'][0]['ton'] === 'mal' && str_contains($r['lignes'][0]['detail'], '1 en retard') && $r['aFaire'][0]['raison'] === "1\u{a0}formation en retard", $j($r));
$r = agrFormation([]);
verifie('aucune formation diffusée : zéro, rien à faire', $r['lignes'][0]['valeur'] === '0' && $r['lignes'][1]['valeur'] === '0' && count($r['lignes']) === 2 && $r['aFaire'] === []);
verifie('les formations illisibles : « pas lu »', agrFormation(null)['lignes'][0]['valeur'] === 'pas lu');

// --- les pages, la route --------------------------------------------------------------------------------------
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
verifie('chaque page ouverte par une ligne ou un à-faire est une page du dashboard', (static function () use ($js, $offres, $promos, $bundles, $cartes, $profils, $q, $D, $now): bool {
    $tout = [agrVente($offres, ['mode' => 1, 'chiffres' => ['aValider' => 1, 'aAppeler' => 1]], $now), agrMarketing($promos, $bundles, $cartes, $profils, '2026-12-05'), agrMarketing(null, null, null, null, '2026-12-05'), agrQualite($q), agrFormation($D)];
    foreach ($tout as $r) {
        foreach (array_merge($r['lignes'], $r['aFaire']) as $l) {
            if ($l['vue'] === '' || $l['bouton'] === '') { echo "      sans page : " . json_encode($l, JSON_UNESCAPED_UNICODE) . "\n"; return false; }
            if (!preg_match("/\\['" . preg_quote($l['vue'], '/') . "', '/", $js)) { echo "      page inconnue : {$l['vue']}\n"; return false; }
        }
    }
    return true;
})());
verifie('les quatre agents qui ont un rapport sont des agents de l’équipe', AGT_RAPPORTS === ['specialiste-vente', 'specialiste-marketing', 'controle-qualite', 'formateur'] && !array_diff(AGT_RAPPORTS, array_keys(AGT_AGENTS)));
verifie('le dashboard le lit au clic et ne redessine que l’à-faire et le rapport', str_contains($js, "'/assistant/magasin/rapport?shop='") && str_contains($js, 'k.innerHTML = iaAgentQuoi(b)') && str_contains($js, 'class="ag-d-k"'));

$_GET = ['shop' => '2', 'agent' => 'acheteur'];
$r = ep_assistant_rapport();
verifie('la route : un agent sans rapport répond vide', $r['agent'] === 'acheteur' && $r['lignes'] === [] && $r['aFaire'] === [] && isset($r['luLe']), $j($r));
$_GET = ['shop' => '2', 'agent' => 'specialiste-vente'];
$r = ep_assistant_rapport();
verifie('… un agent dont la source n’est pas chargée : « pas lu », sans erreur', $r['lignes'][0]['valeur'] === 'pas lu' && $_GET === ['shop' => '2', 'agent' => 'specialiste-vente'], $j($r));
$_GET = ['shop' => '2', 'agent' => 'formateur'];
verifie('… le formateur sans le module Formation : « pas lu »', ep_assistant_rapport()['lignes'][0]['valeur'] === 'pas lu');
$_GET = ['shop' => '2', 'agent' => 'inconnu'];
$r = ep_assistant_rapport();
verifie('… un agent inconnu : 422', http_response_code() === 422 && isset($r['error']));
http_response_code(200);
$_GET = ['agent' => 'formateur'];
$r = ep_assistant_rapport();
verifie('… sans magasin : 422', http_response_code() === 422 && isset($r['error']));

echo $ko === 0 ? "\nTout est vert : $n vérifications.\n" : "\n$ko échec(s) sur $n.\n";
exit($ko === 0 ? 0 : 1);
