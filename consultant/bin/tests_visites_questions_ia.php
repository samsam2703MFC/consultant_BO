#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests des questions écrites d'un type de visite, mises en forme ou proposées par Claude (consultant/src/visites_questions_ia.php,
 * 17/12/2026). Sans base, sans réseau : l'IA est remplacée (Anthropic::$transport), les réglages et le corps de la demande sont
 * des doublures en mémoire.
 *
 *   php consultant/bin/tests_visites_questions_ia.php
 */

// La sortie gardée jusqu’à la fin : http_response_code() reste réglable en ligne de commande.
ob_start();
$REGLAGES = [];
$CORPS = [];
function setting(string $k): mixed { return $GLOBALS['REGLAGES'][$k] ?? null; }
function body(): array { return $GLOBALS['CORPS']; }
function erpCle(string $k): string { return ''; }

require __DIR__ . '/../../shared/src/anthropic.php';
require __DIR__ . '/../src/visites_questions_ia.php';

$ok = 0; $ko = 0;
function verif(bool $c, string $quoi, mixed $vu = null): void
{
    global $ok, $ko;
    if ($c) { $ok++; echo "  ok  $quoi\n"; return; }
    $ko++; echo "  KO  $quoi" . ($vu !== null ? ' — vu : ' . json_encode($vu, JSON_UNESCAPED_UNICODE) : '') . "\n";
}
/** L'appel de la route : [statut, réponse]. */
function appel(array $corps): array
{
    $GLOBALS['CORPS'] = $corps;
    http_response_code(200);
    $r = wr_visites_questions_ia();
    return [http_response_code(), $r];
}
$IA_APPELS = []; $IA_REPONSES = [];
Anthropic::$transport = static function (array $corps, array $entetes): array {
    $GLOBALS['IA_APPELS'][] = $corps;
    return array_shift($GLOBALS['IA_REPONSES']) ?? [500, ['error' => ['message' => 'aucune réponse prévue par le banc']]];
};
function ia(array $json): array
{
    return [200, ['model' => 'claude-essai', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode($json, JSON_UNESCAPED_UNICODE)]],
        'usage' => ['input_tokens' => 100, 'output_tokens' => 50]]];
}
$q = static fn (array $x): array => $x + ['nomNl' => '', 'module' => 'Hygiène', 'reponse' => 'etat', 'photo' => 'aucune', 'choix' => [], 'unite' => '', 'min' => null, 'max' => null];

echo "Le nom au propre (vqNomPropre)\n";
$cas = [
    ['- le comptoir est il propre?', 'Le comptoir est il propre ?'],
    ['3) vitrine froide entre 2 et 4 °C.', 'Vitrine froide entre 2 et 4 °C'],
    ['•   l\'affichage   des prix', 'L’affichage des prix'],
    ['a) sol propre', 'Sol propre'],
    ['1.2 kg de farine pesés', '1.2 kg de farine pesés'],
    ['-18 °C au congélateur', '-18 °C au congélateur'],
    ['ouverture à 11:00 respectée', 'Ouverture à 11:00 respectée'],
    ['Tenue : propre', 'Tenue : propre'],
    ["  \t ", ''],
];
foreach ($cas as [$e, $a]) { verif(vqNomPropre($e) === $a, '« ' . trim($e) . ' » → « ' . $a . ' »', vqNomPropre($e)); }
verif(mb_strlen(vqNomPropre(str_repeat('a', 400))) === 190, '190 caractères au plus (le nom d’une tâche TF Buddy)');

echo "La demande (vqDemande)\n";
verif(vqDemande(['mode' => 'x']) === 'Mode inconnu : forme ou proposer', 'un mode inconnu : refusé');
verif(vqDemande(['mode' => 'forme', 'texte' => "  \n "]) === 'Aucune question à mettre en forme', 'mettre en forme sans texte : refusé');
verif(vqDemande(['mode' => 'proposer']) === 'Le sujet de la visite manque', 'proposer sans sujet ni type : refusé');
verif(is_string(vqDemande(['mode' => 'forme', 'texte' => str_repeat('x', VQ_TEXTE_MAX + 1)])), 'un texte trop long : refusé');
$d = vqDemande(['mode' => 'forme', 'texte' => "a\r\nb", 'modules' => ['Hygiène', 'Hygiène', ' ', 'Vitrine']]);
verif(is_array($d) && $d['texte'] === "a\nb" && $d['modules'] === ['Hygiène', 'Vitrine'], 'le texte sans retour chariot, les modules sans doublon ni vide', $d);

echo "Sans clé : 503, rien n'est demandé à l'IA\n";
[$st, $r] = appel(['mode' => 'forme', 'texte' => 'sol propre']);
verif($st === 503 && !empty($r['sansCle']) && $IA_APPELS === [], 'sans clé Anthropic : 503 sansCle, aucun appel', [$st, $r]);
[$st, $r] = appel(['mode' => 'forme']);
verif($st === 422, 'une demande illisible : 422 avant la clé', [$st, $r]);

$REGLAGES['anthropic'] = ['cle' => 'sk-essai-du-banc'];

echo "Mettre en forme\n";
$IA_REPONSES[] = ia(['remarque' => 'La ligne 2 contenait deux contrôles : coupée.', 'questions' => [
    $q(['nom' => 'le comptoir est-il propre?', 'nomNl' => 'is de toonbank proper?', 'reponse' => 'ouinon', 'photo' => 'obligatoire']),
    $q(['nom' => 'Température vitrine froide', 'module' => 'Vitrine', 'reponse' => 'nombre', 'unite' => '°C', 'min' => 2, 'max' => 4]),
    $q(['nom' => 'Le comptoir est-il propre ?']),
    $q(['nom' => 'État des gants', 'reponse' => 'choix', 'choix' => [['fr' => 'Neufs', 'nl' => 'Nieuw', 'ko' => false], ['fr' => 'Usés', 'nl' => 'Versleten', 'ko' => true]]]),
    $q(['nom' => 'Choix sans réponses', 'reponse' => 'multi', 'choix' => [['fr' => 'Seul', 'nl' => '', 'ko' => false]]]),
    $q(['nom' => 'Mesure ignorée', 'reponse' => 'inconnue', 'photo' => 'parfois', 'unite' => 'kg', 'min' => 3]),
    $q(['nom' => '   ']),
]]);
[$st, $r] = appel(['mode' => 'forme', 'texte' => "- comptoir propre?\n- vitrine froide + gants", 'typeNom' => 'Hygiène renforcée', 'modules' => ['Hygiène']]);
$noms = array_column($r['questions'] ?? [], 'nom');
verif($st === 200 && ($r['ok'] ?? false) && $noms === ['Le comptoir est-il propre ?', 'Température vitrine froide', 'État des gants', 'Choix sans réponses', 'Mesure ignorée'],
    'les noms au propre, le doublon et la ligne vide écartés, l’ordre gardé', [$st, $noms]);
$Q = $r['questions'];
verif($Q[0]['nomNl'] === 'Is de toonbank proper ?' && $Q[0]['reponse'] === 'ouinon' && $Q[0]['photo'] === 'obligatoire', 'oui / non, photo obligatoire, le néerlandais au propre', $Q[0]);
verif($Q[1]['reponse'] === 'nombre' && $Q[1]['unite'] === '°C' && $Q[1]['min'] === 2.0 && $Q[1]['max'] === 4.0 && $Q[1]['module'] === 'Vitrine', 'un nombre : unité et bornes, son module', $Q[1]);
verif($Q[2]['choix'] === [['fr' => 'Neufs', 'nl' => 'Nieuw'], ['fr' => 'Usés', 'nl' => 'Versleten', 'ko' => true]], 'un choix : ses réponses, l’écart marqué', $Q[2]);
verif($Q[3]['reponse'] === 'etat' && $Q[3]['choix'] === [], 'un choix à une seule réponse redevient OK / écart / N/A', $Q[3]);
verif($Q[4]['reponse'] === 'etat' && $Q[4]['photo'] === 'aucune' && $Q[4]['unite'] === '' && $Q[4]['min'] === null, 'réponse et photo hors liste : par défaut, sans bornes ni unité', $Q[4]);
verif($r['remarque'] === 'La ligne 2 contenait deux contrôles : coupée.' && $r['modele'] === 'claude-essai', 'la remarque et le modèle rendus');
$A = $IA_APPELS[0] ?? [];
$txt = $A['messages'][0]['content'][0]['text'] ?? '';
verif(str_contains($txt, "<lignes>\n- comptoir propre?\n- vitrine froide + gants\n</lignes>") && str_contains($txt, 'Modules existants du type : Hygiène') && str_contains($txt, 'Type de visite : Hygiène renforcée'),
    'Claude reçoit les lignes telles quelles, le type et ses modules', $txt);
verif(($A['output_config']['format']['type'] ?? '') === 'json_schema' && ($A['output_config']['format']['schema']['properties']['questions']['items']['properties']['reponse']['enum'] ?? []) === VQ_REPONSES,
    'la réponse est contrainte au schéma (les types de réponse du cockpit)');

echo "Proposer\n";
$IA_APPELS = [];
$IA_REPONSES[] = ia(['remarque' => '', 'questions' => [$q(['nom' => 'Plan de nettoyage affiché']), $q(['nom' => 'Poubelles fermées'])]]);
[$st, $r] = appel(['mode' => 'proposer', 'sujet' => 'chambre froide', 'texte' => 'Sol propre', 'typeNom' => 'Hygiène renforcée']);
$txt = $IA_APPELS[0]['messages'][0]['content'][0]['text'] ?? '';
verif($st === 200 && count($r['questions']) === 2 && str_contains($txt, 'Propose ' . VQ_PROPOSER . ' contrôles') && str_contains($txt, 'Sujet de la visite : chambre froide') && str_contains($txt, "Déjà écrits (à ne pas reprendre) :\n<lignes>\nSol propre"),
    'proposer : le sujet et ce qui est déjà écrit partent à Claude', [$st, $txt]);

echo "Refus de l'IA\n";
$IA_REPONSES[] = [529, ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]];
[$st, $r] = appel(['mode' => 'forme', 'texte' => 'sol']);
verif($st === 502 && str_starts_with($r['error'] ?? '', 'Claude ne répond pas'), 'une erreur de l’API : 502 et son message', [$st, $r]);
$IA_REPONSES[] = ia(['remarque' => '', 'questions' => [$q(['nom' => ' '])]]);
[$st, $r] = appel(['mode' => 'forme', 'texte' => 'sol']);
verif($st === 502 && ($r['error'] ?? '') === 'Claude n’a rendu aucune question.', 'aucune question utilisable : 502', [$st, $r]);

echo "\n$ok ok, $ko ko\n";
exit($ko ? 1 : 0);
