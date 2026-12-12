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
    $b0 = (string) $pdo->query('SELECT body FROM crm_documents WHERE id = ' . (int) $dip['id'])->fetchColumn();
    if (strpos($b0, 'dip-couv') === false) echo "  Page de garde : AUCUNE (DIP généré avant la v40)\n";
    elseif (strpos($b0, 'dip-couv-infos') === false) echo "  Page de garde : ancienne version (sans photo, v40)\n";
    else {
        $photo = preg_match('/<div class="dip-couv-photo"><img src="data:image\/(\w+);base64,([A-Za-z0-9+\/=]+)"/', $b0, $mm);
        $taille = $photo ? @getimagesizefromstring(base64_decode($mm[2])) : false;
        echo '  Page de garde v41 : ' . ($photo ? 'photo posée (' . ($taille ? $taille[0] . ' × ' . $taille[1] . ' px' : '?') . ', ' . (strlen($mm[2]) * 3 >> 12) . ' Ko)' . (strpos($b0, 'dip-couv-tag') !== false ? ' · étiquette « extérieure »' : ' · sans étiquette (pas une vue extérieure)') : (strpos($b0, 'dip-couv-sans') !== false ? 'sans photo (espace)' : 'cadre vide ?')) . "\n";
        if (preg_match('/section data-couv/', $b0)) echo "  ⚠ la section data-couv est restée brute\n";
    }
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

// Ce qui a bougé ces dernières 24 h (sans nom de candidat) : dépôts de fichiers de projet et documents générés.
echo "\nHeure du serveur : " . $pdo->query('SELECT NOW()')->fetchColumn() . "\n";
echo "Fichiers de projet déposés en 24 h :\n";
$vues = proj_vues();
foreach ($pdo->query("SELECT f.id, f.opp_id, f.dossier, f.nom, f.cree_le, o.city FROM crm_proj_files f LEFT JOIN crm_cd_opportunities o ON o.id = f.opp_id
                      WHERE f.cree_le > NOW() - INTERVAL 1 DAY ORDER BY f.id DESC LIMIT 30")->fetchAll() as $f)
    echo "  · {$f['cree_le']} · emplacement #{$f['opp_id']} " . ($f['city'] ?: 'Réseau') . " · {$f['dossier']} · {$f['nom']} · vue " . ($vues['pf:' . $f['id']] ?? '—') . "\n";
echo "Documents générés en 24 h :\n";
foreach ($pdo->query("SELECT d.id, d.created_at, t.code FROM crm_documents d LEFT JOIN crm_doc_templates t ON t.id = d.template_id
                      WHERE d.created_at > NOW() - INTERVAL 1 DAY ORDER BY d.id DESC LIMIT 40")->fetchAll() as $d)
    echo "  · #{$d['id']} · {$d['created_at']} · " . ($d['code'] ?: '(sans modèle)') . "\n";

// Le DIP peut-il encore se régénérer ? (DIP signé ou remise scannée = verrouillé)
if ($dip && function_exists('dip_verrou')) {
    $v = dip_verrou((string) $dip['prospect']);
    echo "\nVerrou du DIP : " . ($v ? 'OUI — pièce « ' . $v['libelle'] . ' » déposée le ' . $v['le'] : 'non, le DIP peut être régénéré') . "\n";
}
echo "Fichiers du projet #15 et leur vue :\n";
foreach (proj_liste_ecran(15) as $f) echo "  · {$f['ref']} · {$f['dossier']} · {$f['nom']} · vue " . ($f['vue'] ?: '—') . "\n";

// Le modèle du DIP en base a-t-il la page de garde v41 (photo) ?
$tb = (string) $pdo->query("SELECT body FROM crm_doc_templates WHERE code = 'dip' ORDER BY id LIMIT 1")->fetchColumn();
$v = $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'dip_lib_version'")->fetchColumn();
echo "\nModèle DIP en base : lib v" . ($v ?: '?') . ' · page de garde ' . (strpos($tb, 'data-couv="photo"') !== false ? 'AVEC photo (v41)' : (strpos($tb, 'dip-couv') !== false ? 'sans photo (v40)' : 'absente')) . "\n";
