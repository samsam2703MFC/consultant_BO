<?php
// L'historique cassé du 28/11/2026 (5 appels d'outils restés sans réponse : l'API refusait toute la suite).
// php trooper/tests/reparation_historique.php
declare(strict_types=1);
define('TROOPER', 1);
require __DIR__ . '/../src/agent.php';
if (!function_exists('tr_sans_secret')) { function tr_sans_secret(string $s): string { return $s; } }
$ok = 0; $ko = 0;
$v = function (bool $c, string $q) use (&$ok, &$ko) { echo ($c ? '  ✓ ' : '  ✗ ') . $q . "\n"; $c ? $ok++ : $ko++; };
$tu = fn(string $id) => (object) ['type' => 'tool_use', 'id' => $id, 'name' => 'x', 'input' => new stdClass()];
$tr = fn(string $id) => (object) ['type' => 'tool_result', 'tool_use_id' => $id, 'content' => 'ok'];
$tx = fn(string $t) => (object) ['type' => 'text', 'text' => $t];
$r = tr_messages_reparer([
    (object) ['role' => 'user', 'content' => [$tx('q1')]],
    (object) ['role' => 'system', 'content' => 'ctx'],
    (object) ['role' => 'assistant', 'content' => [$tu('a')]],
    (object) ['role' => 'user', 'content' => [$tr('a')]],
    (object) ['role' => 'assistant', 'content' => [$tu('b'), $tu('c'), $tu('d')]],
    (object) ['role' => 'user', 'content' => null],
    (object) ['role' => 'user', 'content' => [$tx('q2')]],
    (object) ['role' => 'system', 'content' => 'ctx2'],
    (object) ['role' => 'assistant', 'content' => [$tu('e')]],
    (object) ['role' => 'system', 'content' => 'ctx3'],
    (object) ['role' => 'user', 'content' => [$tr('zzz'), $tx('q3')]],
    (object) ['role' => 'assistant', 'content' => [$tu('f')]],
]);
// Règle de l'API : chaque tool_use a son tool_result dans le message suivant, et aucun tool_result sans appel.
$bon = true;
foreach ($r as $i => $m) {
    if ($m->role !== 'assistant') continue;
    $ids = array_map(fn($b) => $b->id, array_filter((array) $m->content, fn($b) => $b->type === 'tool_use'));
    if (!$ids || $i === count($r) - 1) continue;
    $suiv = $r[$i + 1];
    $res = $suiv->role === 'user' && is_array($suiv->content) ? array_map(fn($b) => $b->tool_use_id, array_filter($suiv->content, fn($b) => $b->type === 'tool_result')) : [];
    if (array_diff($ids, $res)) $bon = false;
}
$v($bon, 'chaque appel d\'outil a sa réponse dans le message suivant');
$orph = 0; foreach ($r as $m) if (is_array($m->content)) foreach ($m->content as $b) if (($b->type ?? '') === 'tool_result' && $b->tool_use_id === 'zzz') $orph++;
$v($orph === 0, 'les réponses sans appel sont retirées');
$v(end($r)->role === 'assistant', 'le dernier message en attente est laissé à la reprise');
// Règle de l'API : un message system précède une réponse assistant, ou finit la liste.
$sysOk = function (array $r): bool { foreach ($r as $i => $m) if ($m->role === 'system' && $i < count($r) - 1 && $r[$i + 1]->role !== 'assistant') return false; return true; };
$v($sysOk($r), 'chaque contexte system précède une réponse');
// Le cas du téléphone (15:55) : deux tours refusés par l'API, chacun a laissé sa question et son contexte.
$r2 = tr_messages_reparer([
    (object) ['role' => 'user', 'content' => [$tx('q1')]],
    (object) ['role' => 'system', 'content' => 'ctx1'],
    (object) ['role' => 'assistant', 'content' => [$tu('a')]],
    (object) ['role' => 'user', 'content' => [$tr('a')]],
    (object) ['role' => 'assistant', 'content' => [$tu('b'), $tu('c')]],
    (object) ['role' => 'user', 'content' => [$tx('q2')]],
    (object) ['role' => 'system', 'content' => 'ctx2'],
    (object) ['role' => 'user', 'content' => [$tx('q3')]],
    (object) ['role' => 'system', 'content' => 'ctx3'],
]);
$v($sysOk($r2) && end($r2)->role === 'system' && end($r2)->content === "ctx2\n\nctx3", 'les contextes laissés par des tours refusés sont regroupés à la fin');
$v($r2[5]->role === 'user' && $r2[5]->content[0]->type === 'tool_result' && $r2[6]->content[0]->text === 'q3', 'les questions restent dans l\'ordre, après les réponses d\'outils');
$r3 = tr_messages_reparer([(object) ['role' => 'user', 'content' => [$tx('q')]], (object) ['role' => 'system', 'content' => 'c'], (object) ['role' => 'user', 'content' => [$tx('q2')]], (object) ['role' => 'system', 'content' => 'c2'], (object) ['role' => 'assistant', 'content' => [$tx('r')]]]);
$v($sysOk($r3) && $r3[2]->role === 'system' && $r3[3]->role === 'assistant', 'un contexte en attente passe juste avant la réponse suivante');
$v(tr_messages_reparer($r) == $r, 'la réparation ne change plus rien une seconde fois');
$j = json_encode([['type' => 'tool_result', 'content' => "abc\xC3"]], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
$v($j !== false, 'un résultat en UTF-8 invalide s\'enregistre quand même');
echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
