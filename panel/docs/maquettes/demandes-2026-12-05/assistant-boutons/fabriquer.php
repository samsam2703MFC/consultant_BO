<?php
declare(strict_types=1);
ob_start();
/**
 * Les réponses de l'Assistant IA pour les captures (demande de Sam du 05/12/2026 : « le bouton doit aller directement vers
 * la fonction désirée »). Le VRAI code du serveur (panel/src/assistant_agents.php, assistant_rapports.php) calcule les
 * « à faire » et les rapports à partir d'une fausse réponse de Troop et de sources FICTIVES : ce que l'écran recevrait.
 * Lancé sur l'arbre d'aujourd'hui, il donne l'avant ; sur l'arbre du prototype (prototype.diff appliqué), l'après.
 *
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <dossier> [avant|apres]
 *
 * Écrit <dossier>/equipe.json (GET /assistant/magasin/equipe?shop=3) et <dossier>/rapport-<agent>.json
 * (GET /assistant/magasin/rapport). Sans base, sans réseau. `avant|apres` ne change que les deux doublures des à-faire
 * locaux (la réception de l'acheteur, stkAFaire, qui lit TF Buddy ; les offres, oaAFaire, qui lisent la base) : la page
 * qu'elles nomment est recopiée de leur code, d'aujourd'hui ou du prototype.
 */
$sortie = rtrim((string) ($argv[1] ?? ''), '/');
$quand = (string) ($argv[2] ?? 'avant');
if ($sortie === '' || !is_dir($sortie)) { fwrite(STDERR, "usage : php fabriquer.php <dossier> [avant|apres]\n"); exit(2); }

final class Db
{
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int { return 0; }
}
final class PanelApi { public static function configured(): bool { return false; } public static function get(string $p): mixed { return null; } }
final class Anthropic { public static function config(): array { return ['cle' => '', 'espace' => '']; } public static function configured(): bool { return true; } }
function setting(string $k, mixed $d = null): mixed { return $k === 'assistantSel' ? str_repeat('a', 32) : $d; }
function body(): array { return []; }
/** Le magasin du banc : 3, Gosselies (fictif). */
function ep_stores(): array { return [['id' => '3', 'nom' => 'Atelier by - Gosselies', 'status' => 'Ouvert']]; }

$racine = dirname(__DIR__, 5);
require $racine . '/shared/src/erp_cles.php';
require $racine . '/panel/src/assistant_magasin.php';
require_once $racine . '/panel/src/assistant_rapports.php';

/** Une question de Troop tenue sous la normale, comme trooper/src/equipe_boutique.php la rend (valeurs fictives). */
function q(string $cle, string $texte, int $h, array $plus = []): array
{
    return $plus + ['cle' => $cle, 'sorte' => 'chiffre', 'portee' => 'boutique', 'question' => $texte, 'texte' => $texte, 'valeur' => 0, 'unite' => '', 'normale' => null,
        'sens' => 'haut', 'objectif' => false, 'pct' => $h >= 5 ? 40.0 : 80.0, 'humeur' => $h, 'poids' => 1.0, 'source' => 'cockpit', 'chemin' => ''];
}
function oui(string $question, string $texte, string $chemin): array
{
    return q('c:' . substr(md5($question), 0, 4), $texte, 5, ['sorte' => 'ouinon', 'question' => $question, 'chemin' => $chemin]);
}
function ag(string $id, int $h, string $phrase, array $questions): array
{
    $slugs = [1 => 'tres-content', 2 => 'content', 3 => 'neutre', 4 => 'pas-content', 5 => 'pas-content-du-tout'];
    return ['id' => $id, 'nom' => AGT_AGENTS[$id]['nom'], 'code' => AGT_AGENTS[$id]['code'], 'portee' => 'boutique', 'humeur' => $h, 'humeur_nom' => AGT_HUMEURS[$h],
        'ton' => 'Factuel.', 'score' => $h >= 5 ? 55.0 : 85.0, 'le' => '08:40', 'phrase' => $phrase,
        'portrait' => sprintf('metiers/trooper_M04-direction_%s_%s_H%d-%s.svg', AGT_AGENTS[$id]['code'], $id, $h, $slugs[$h]), 'questions' => $questions];
}

// Chaque règle d'AGT_ACTIONS qui propose quelque chose au magasin apparaît au moins une fois (trois au plus par agent).
$troop = static function (array $corps): array {
    if (($corps['op'] ?? '') !== 'equipe') { return [200, ['agent' => 'assistant-direction']]; }
    $A = [
        ag('community-manager', 5, 'Posts de la semaine : 1 sur 3.', [
            q('j:posts-quota', 'Posts de la semaine : 1 sur 3', 5, ['source' => 'social', 'unite' => 'posts', 'normale' => 3]),
            q('j:en-retard', '4 réponses en retard de plus de 24 h', 5, ['source' => 'social', 'normale' => 0]),
            q('j:a-traiter', '9 commentaires et messages à traiter', 4, ['source' => 'social', 'normale' => 2])]),
        ag('controle-qualite', 5, '6 tâches obligatoires d’hier pas faites.', [
            oui("Les tâches obligatoires d'hier sont-elles toutes faites ?", '6 tâches obligatoires d’hier pas faites', '/taches/classement?date={hier}'),
            oui("Les photos des tâches d'hier ont-elles toutes été rendues ?", '4 photos de tâche d’hier jamais rendues', '/controles/qualite'),
            q('j:reclamations-7j', '2 réclamations ouvertes depuis plus de 7 jours', 5, ['unite' => 'réclamations', 'normale' => 0, 'sens' => 'bas'])]),
        ag('acheteur', 5, '12 références sous le stock minimum.', [
            q('j:sous-minimum', '12 références sous le stock minimum', 5, ['normale' => 3, 'sens' => 'bas'])]),
        ag('assistant-direction', 5, 'Tâches d’hier : 62 %.', [
            q('j:taches-hier', 'Tâches d’hier : 62 %', 5, ['unite' => '%', 'normale' => 90]),
            q('j:objectif', 'On finirait à 84 % de l’objectif du jour', 4, ['objectif' => true, 'source' => 'objectif'])]),
        ag('directeur-financier', 4, 'Food cost du mois : 36 %.', [
            q('j:food-cost', 'Food cost du mois : 36 %', 4, ['unite' => '%', 'normale' => 31, 'sens' => 'bas']),
            q('j:ca-n1', 'CA de la semaine : −8 % face à l’an passé', 4, ['unite' => '%', 'normale' => 0])]),
        ag('recruteur', 4, 'Main-d’œuvre dans le CA du mois : 27 %.', [
            oui('Chaque magasin ouvert hier avait-il un planning ?', 'Ouvert hier sans planning', '/exploitation/jour?date={hier}'),
            q('j:labour', 'Main-d’œuvre dans le CA du mois : 27 %', 4, ['unite' => '%', 'normale' => 22, 'sens' => 'bas']),
            q('j:ca-heure', 'CA par heure planifiée hier : 48 €', 4, ['unite' => '€', 'normale' => 65])]),
        ag('assistant-technique', 4, 'Photos du mois conformes : 72 %.', [
            q('j:photos-conformes', 'Photos du mois conformes : 72 %', 4, ['unite' => '%', 'normale' => 90])]),
        ag('specialiste-marketing', 4, 'Note Google : 4,1.', [
            q('j:note-google', 'Note Google : 4,1', 4, ['unite' => 'sur 5', 'normale' => 4.5])]),
        ag('specialiste-vente', 4, 'Panier moyen de la semaine : 9,8 €.', [
            q('j:panier-semaine', 'Panier moyen de la semaine : 9,8 €', 4, ['unite' => '€', 'normale' => 11]),
            q('j:articles-ticket', 'Articles par ticket : 1,6', 4, ['normale' => 1.9])]),
        ag('responsable-production', 4, 'Invendus d’hier : 14 %.', [
            q('j:invendus-hier', 'Invendus d’hier : 14 %', 4, ['unite' => '%', 'normale' => 8, 'sens' => 'bas'])]),
        ag('animateur-reseau', 4, '3 points du plan d’action ouverts.', [
            q('j:signaux-alerte', '3 signaux d’alerte ouverts', 5, ['normale' => 0, 'sens' => 'bas']),
            q('j:ca-objectif-semaine', 'CA des 7 derniers jours : 91 % de l’objectif', 4, ['unite' => '%', 'normale' => 100])]),
        ag('formateur', 4, '1 formation de produit à terminer.', []),
    ];
    return [200, ['agents' => $A, 'humeurs' => AGT_HUMEURS, 'le' => '2026-12-05 08:40:00']];
};
$apres = $quand === 'apres';
$receptions = static fn (int $s): array => [['faire' => 'Réceptionner les 2 commandes arrivées', 'raison' => 'Moulins Fictifs, attendue hier · Laiterie Exemple, attendue aujourd’hui',
    'vue' => $apres ? 'cmdfour:cours' : 'cmdfour', 'bouton' => $apres ? 'Réceptionner les commandes' : 'Ouvrir les commandes']];
$offres = static fn (int $s): array => [['faire' => 'Valider les messages préparés', 'raison' => '2 offres : le message est écrit, il attend votre accord', 'vue' => 'offres', 'bouton' => 'Ouvrir les offres']];
$E = agtPublic(agtEquipe(3, $troop, $receptions, $offres)) + ['luLe' => '08:40', 'actif' => true];
file_put_contents("$sortie/equipe.json", json_encode($E, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

// Les rapports, par les vraies fonctions, sur des sources fictives (celles de bin/tests_assistant_rapports.php).
$now = strtotime('2026-12-05 08:40:00');
$somme = static fn (int $n, float $ca) => ['n' => $n, 'ca' => $ca];
$dev = ['demandes' => [['id' => 3, 'statut' => 'a_valider', 'le' => '2026-12-04 14:03', 'traite' => null], ['id' => 2, 'statut' => 'a_valider', 'le' => '2026-12-01 09:00', 'traite' => null]],
    'questionnaire' => ['actif' => true, 'promo' => 118]];
$jour = ['tfb' => ['ok' => true, 'refus' => false, 'motif' => null],
    'totaux' => ['total' => $somme(29, 1926.25), 'webshop' => $somme(3, 121.3), 'comptoir' => $somme(22, 1500), 'bureau' => $somme(4, 304.95), 'livrer' => $somme(5, 400), 'retirer' => $somme(24, 1526.25), 'aPreparer' => 16, 'sansTournee' => 2],
    'tournees' => [['id' => 1, 'commandes' => [11, 12], 'sansCommande' => 1]], 'demain' => null];
$liv = ['ok' => true, 'bureaux' => [['id' => 1, 'statut' => 'active', 'site' => 4], ['id' => 2, 'statut' => 'active', 'site' => null]]];
$b = agrVenteBureaux($dev, $jour, $liv, null, null, $now);
$v = agrVente([['id' => 7, 'etat' => 'cours', 'jour' => '2026-12-02', 'cree' => '2026-11-25 10:00:00', 'total' => 240.0]], null, $now);
$rap = [
    'specialiste-vente' => ['lignes' => array_merge(agrGroupe('Offres', $v['lignes']), $b['lignes']), 'aFaire' => array_merge($b['urgent'], $v['aFaire'], $b['aFaire'])],
    'controle-qualite' => agrQualite(['seuil' => 4, 'niveaux' => [['n' => 4, 'nom' => 'Conforme']], 'lignes' => [
        ['note' => 2, 'tache' => 'Vitrine du matin'], ['note' => 3, 'tache' => 'Comptoir · pâtisserie'], ['note' => 5, 'tache' => 'Four · cuisson'], ['etat' => 'a_noter', 'tache' => 'Étiquettes']]], 'de décembre'),
    'formateur' => agrFormation([['id' => 41, 'statut' => 'en_cours', 'categorie' => 'nouveau_produit', 'produit' => 'Bûche praliné', 'titre' => 'Bûche praliné', 'retard' => false,
        'echeance' => '2026-12-12', 'photos' => ['grille' => [['etat' => 'a_faire']]]]]),
    'specialiste-marketing' => agrMarketing(null, null, null, null, '2026-12-05'),
];
foreach ($rap as $id => $r) { file_put_contents("$sortie/rapport-$id.json", json_encode(['agent' => $id] + $r + ['luLe' => '08:40'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); }
fwrite(STDERR, "écrit : $sortie/equipe.json et " . count($rap) . " rapports ($quand)\n");
foreach ($E['agents'] as $a) { foreach ($a['aFaire'] as $f) { fwrite(STDERR, sprintf("  %-24s %-50s %-22s %s\n", $a['id'], $f['faire'], $f['vue'], $f['bouton'])); } }
foreach ($rap as $id => $r) { foreach ($r['aFaire'] as $f) { fwrite(STDERR, sprintf("  %-24s %-50s %-22s %s   (rapport)\n", $id, $f['faire'], $f['vue'], $f['bouton'])); } }
