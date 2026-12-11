<?php
declare(strict_types=1);

/**
 * « Mes modèles » de brief d'un magasin (10/12/2026, Sam : « on devrait aussi pouvoir avoir quelques templates » ;
 * maquette docs/maquettes/assistant-cm-brief, « Code avec les recos ») : les réponses d'un brief des posts (le but, les
 * produits, le prix, la promotion, le rythme, le style) gardées sous un nom, pour repartir d'elles. Les modèles du réseau
 * se lisent au Marketing (le calendrier, `agpCalendrier`) ; un magasin ne les écrit jamais. Ce fichier garde les siens,
 * et rien d'autre : le brief est relu par `agpBrief` (src/assistant_posts.php) à l'écriture comme à la lecture.
 *
 *   GET  /assistant/magasin/posts/briefs?shop=          {briefs: [{id, nom, brief, le}]}, le plus récent d'abord
 *   POST /assistant/magasin/posts/briefs                {shop, action: enregistrer, nom, brief} | {shop, action: supprimer, id}
 *
 * Table `panel_aia_brief` (créée au premier appel) : douze modèles au plus par magasin (AGP_BRIEFS_MAX).
 */

/** La table de « Mes modèles », créée au premier appel. */
function agpBriefsTable(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS panel_aia_brief (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, shop_id INT UNSIGNED NOT NULL, nom VARCHAR(60) NOT NULL DEFAULT \'\',
        brief TEXT NOT NULL, cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_shop (shop_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/** « Mes modèles » d'un magasin, le plus récent d'abord. */
function agpBriefsDuMagasin(int $sid): array
{
    agpBriefsTable();
    $out = [];
    foreach (Db::rows('SELECT id, nom, brief, cree_le FROM panel_aia_brief WHERE shop_id = ? ORDER BY id DESC LIMIT ' . AGP_BRIEFS_MAX, [$sid]) as $r) {
        $b = agpBrief(json_decode((string) $r['brief'], true));
        if ($b !== null) { $out[] = ['id' => (int) $r['id'], 'nom' => (string) $r['nom'], 'brief' => $b, 'le' => substr((string) $r['cree_le'], 0, 10)]; }
    }
    return $out;
}

/** Enregistrer ou supprimer un modèle du magasin : [statut, corps]. Le magasin ne touche que les siens. */
function agpBriefsEcrire(int $sid, array $b): array
{
    agpBriefsTable();
    $action = (string) ($b['action'] ?? '');
    if ($action === 'supprimer') {
        $id = is_int($b['id'] ?? null) || (is_string($b['id'] ?? null) && ctype_digit($b['id'])) ? (int) $b['id'] : 0;
        $n = $id > 0 ? Db::exec('DELETE FROM panel_aia_brief WHERE id = ? AND shop_id = ?', [$id, $sid]) : 0;
        if (!$n) { return [404, ['error' => 'Ce modèle n’est pas (ou plus) dans vos modèles.']]; }
        return [200, ['briefs' => agpBriefsDuMagasin($sid)]];
    }
    if ($action !== 'enregistrer') { return [422, ['error' => 'action : enregistrer ou supprimer']]; }
    $brief = agpBrief($b['brief'] ?? null);
    if ($brief === null) { return [422, ['error' => 'Le brief n’est pas complet : il lui faut au moins un but.']]; }
    $nom = mb_substr(trim((string) preg_replace('/\s+/u', ' ', is_string($b['nom'] ?? null) ? $b['nom'] : '')), 0, 60);
    if ($nom === '') { return [422, ['error' => 'Donnez un nom à ce modèle.']]; }
    $n = (int) (Db::row('SELECT COUNT(*) n FROM panel_aia_brief WHERE shop_id = ?', [$sid])['n'] ?? 0);
    if ($n >= AGP_BRIEFS_MAX) { return [409, ['error' => AGP_BRIEFS_MAX . ' modèles au plus : supprimez-en un d’abord.']]; }
    Db::exec('INSERT INTO panel_aia_brief (shop_id, nom, brief) VALUES (?, ?, ?)', [$sid, $nom, json_encode($brief, JSON_UNESCAPED_UNICODE)]);
    return [200, ['briefs' => agpBriefsDuMagasin($sid)]];
}

/** GET /assistant/magasin/posts/briefs?shop= → {briefs} (« Mes modèles »). */
function ep_assistant_posts_briefs(): array
{
    $sid = agpMagasin($_GET['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    return ['briefs' => agpBriefsDuMagasin($sid)];
}

/** POST /assistant/magasin/posts/briefs {shop, action, nom, brief, id} → {briefs}. */
function wr_assistant_posts_briefs(): array
{
    $b = body();
    $sid = agpMagasin($b['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    [$code, $corps] = agpBriefsEcrire($sid, $b);
    http_response_code($code);
    return $corps;
}
