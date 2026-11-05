<?php
/**
 * Présentation du point de vente (annexe 0 du DIP) — LECTURE SEULE. Pour chaque emplacement
 * d'Anderlues et celui du dernier DIP : photos rangées par vue (extérieur, situation, intérieur,
 * plan) ; puis ce que l'annexe 0 du dernier DIP contient (photos intégrées). Aucun nom de candidat.
 *   php /dev/stdin
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
$pdo = db();
$cible = getenv('LIEU') ?: 'anderlues';
$opps = [];
$st = $pdo->prepare("SELECT id FROM crm_cd_opportunities WHERE LOWER(CONCAT_WS(' ', city, spot)) LIKE ?");
$st->execute(['%' . strtolower($cible) . '%']);
foreach ($st->fetchAll() as $r) $opps[(int) $r['id']] = 'lieu cherché';
$dip = $pdo->query("SELECT d.id, d.template_id, d.prospect, d.created_at FROM crm_documents d JOIN crm_doc_templates t ON t.id = d.template_id
                    WHERE t.code = 'dip' AND (d.file_path IS NULL OR d.file_path = '') ORDER BY d.id DESC LIMIT 1")->fetch();
if ($dip) {
    $c = $pdo->prepare('SELECT opp_id, zone FROM crm_candidates WHERE name = ? LIMIT 1');
    $c->execute([$dip['prospect']]);
    $cand = $c->fetch();
    if ($cand && (int) $cand['opp_id'] > 0) $opps[(int) $cand['opp_id']] = ($opps[(int) $cand['opp_id']] ?? '') . ' · emplacement du dernier DIP';
    elseif ($cand) echo "Le candidat du dernier DIP n'est rattaché à aucun emplacement (opp_id vide ; lieu saisi : « " . $cand['zone'] . " »).\n";
}
if (!$opps) echo "Aucun emplacement trouvé pour « $cible ».\n";
foreach ($opps as $id => $pourquoi) {
    $o = $pdo->prepare('SELECT id, city, spot, kind, archived, photo FROM crm_cd_opportunities WHERE id = ?');
    $o->execute([$id]);
    $opp = $o->fetch();
    if (!$opp) continue;
    echo "\nEmplacement #$id « " . trim($opp['city'] . ' — ' . $opp['spot'], ' —') . " » (" . trim($pourquoi, ' ·') . ") · type {$opp['kind']}" . ($opp['archived'] ? ' · archivé' : '') . "\n";
    echo '  Photo de présentation de la fiche : ' . (trim((string) $opp['photo']) !== '' ? 'oui' : 'non') . "\n";
    $par = [];
    $tous = proj_liste_ecran($id);
    foreach ($tous as $f) {
        $v = $f['vue'] ?: '';
        if ($v === '') continue;
        $par[$v][] = $f['nom'] . ($f['manquant'] ? ' (FICHIER MANQUANT)' : '');
    }
    foreach (['exterieur' => 'Extérieur', 'situation' => 'Situation', 'interieur' => 'Intérieur', 'plan' => 'Plan', 'preplan' => 'Pré-plan'] as $k => $l)
        echo "  $l : " . (empty($par[$k]) ? '—' : count($par[$k]) . ' · ' . implode(' · ', $par[$k])) . "\n";
    $photos = array_filter($tous, fn($f) => ($f['dossier'] ?? '') === 'photos');
    echo '  Fichiers du dossier Photos (toutes vues) : ' . count($photos) . "\n";
}
if ($dip) {
    echo "\nDernier DIP : document #{$dip['id']} · généré le {$dip['created_at']}\n";
    $a = $pdo->prepare("SELECT d.id, d.body, d.created_at FROM crm_documents d JOIN crm_doc_templates t ON t.id = d.template_id
                        WHERE t.code = 'dip-annexe-0' AND d.prospect = ? AND d.created_at BETWEEN ? AND DATE_ADD(?, INTERVAL 10 MINUTE) ORDER BY d.id DESC LIMIT 1");
    $a->execute([$dip['prospect'], $dip['created_at'], $dip['created_at']]);
    $an = $a->fetch();
    if (!$an) echo "  Annexe 0 : PAS générée avec ce DIP.\n";
    else {
        $b = (string) $an['body'];
        preg_match_all('/<img[^>]+src="data:image/i', $b, $m);
        echo "  Annexe 0 : document #{$an['id']} · " . count($m[0]) . ' photo(s) intégrée(s) · ' . (strlen($b) >> 10) . " Ko\n";
        foreach (['Visualisation extérieure', 'Situation', 'Visualisation intérieure', "Plan d'implantation", 'Le point de vente en bref', 'Buitenaanzicht', 'Binnenaanzicht'] as $t)
            if (stripos($b, $t) !== false) echo "    · contient « $t »\n";
    }
}
