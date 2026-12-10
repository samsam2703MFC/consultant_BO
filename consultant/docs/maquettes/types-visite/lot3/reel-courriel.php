<?php
declare(strict_types=1);
/* Lot 3, Task 6 : ce que le code rend pour l'ordre du jour de la visio de la maquette (Régulière, mercredi 16 décembre, Magasin A),
 * cette fois d'un type à rapport automatique (`rapport_auto` figé dans la visite) : le courriel « annonce » (suRendre) avec
 * {enregistrement}. Sans base ni réseau : les doublures de ../lot2/reel-franchise.php, la checklist que le code livre pour la
 * Régulière, les deux photos déjà reçues. Sortie JSON, lue par reel-courriel.js.   php reel-courriel.php */
final class Db
{
    public static function rows(string $q, array $a = []): array { return str_contains($q, 'con_visite_photo') ? [['point_ref' => 'pain'], ['point_ref' => 'viennoiserie']] : []; }
    public static function row(string $q, array $a = []): ?array { return null; }
    public static function exec(string $q, array $a = []): int { return 0; }
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return []; }
function ep_stores(): array { return []; }
function ep_consultants(): array { return []; }
function journalAdd(string $actor, string $kind, ?string $project, string $message): void {}
$racine = __DIR__ . '/../../../../src/';
require $racine . 'visites.php';
require $racine . 'visites_questions.php';
require $racine . 'visites_cadre.php';
require $racine . 'suivi.php';
$v = ['id' => 31, 'shop_id' => '1', 'statut' => 'planifiee', 'prevu_le' => '2026-12-16', 'debut_h' => '09:30', 'duree_min' => 90, 'type_code' => 'reguliere',
    'consultant_nom' => 'Consultant A', 'mode' => 'visio', 'visio_lien' => 'https://meet.google.com/abc-defg-hij', 'rapport_auto' => 1, 'checklist' => json_encode(viChecklist())];
$vars = suVarsVisite($v, 'fr', ['points' => array_map(static fn ($n) => ['libelle' => $n, 'odj' => true], ['Produit', 'Hygiène', 'Visuel', 'Planogramme', 'Assortiment', 'Mystery shopper'])])
    + ['magasin' => 'Magasin A', 'lien' => 'https://…/suivi/?shop=…'];
$r = suRendre(suModele('annonce', 'fr'), $vars, 'fr');
echo json_encode(['html' => $r['html'], 'sujet' => $r['sujet'], 'texte' => $r['texte']], JSON_UNESCAPED_UNICODE);
