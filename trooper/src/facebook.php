<?php
// ============================================================================
//  Trooper — les posts Facebook (29/11/2026, Sam : « tu dois pouvoir me créer des posts Facebook, me montrer ce que ça
//  donne, et quand je te demande de les poster, tu me les postes »).
//
//  Par le module Social du Marketing (dépôt marketing, api/social/src/troop.php), au jeton de service d'erp_cles
//  (`erp_jeton_service`, en-tête X-Service-Token) — jamais par Meta en direct : les posts vivent dans le calendrier
//  Social comme les autres. Troop prépare un BROUILLON (rien ne part) et le montre à l'écran comme Facebook le
//  montrera ; il ne part que si le PDG touche « Publier » ou le demande en toutes lettres (« poste-le »).
//  Pages : la marque par défaut, un magasin quand le PDG le nomme. Images : une photo existante (catalogue,
//  médiathèque du Marketing), par son adresse https.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

function tr_social_url(): string {
    return rtrim((string) (getenv('TROOPER_SOCIAL_URL') ?: 'http://127.0.0.1/marketing/social/api/v1/social'), '/');
}

/** Le jeton de service des portails (erp_cles), jamais montré ni à Claude ni à la page. */
function tr_social_jeton(): string {
    if (tr_cockpit()) { try { return trim((string) erpCle('erp_jeton_service')); } catch (Throwable $e) { return ''; } }
    return trim((string) getenv('TROOPER_SOCIAL_JETON'));
}

function tr_facebook_actif(): bool { return tr_social_jeton() !== ''; }

/** Un appel au module Social : [code HTTP, corps décodé]. */
function tr_social(string $methode, string $chemin, ?array $corps = null): array {
    $j = tr_social_jeton();
    if ($j === '') throw new RuntimeException('jeton de service introuvable (erp_cles « erp_jeton_service »)');
    $ch = curl_init(tr_social_url() . $chemin);
    curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120,
        CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'User-Agent: trooper', 'X-Service-Token: ' . $j]]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new RuntimeException('module Social injoignable : ' . $err);
    $d = json_decode((string) $r, true);
    return [$code, is_array($d) ? $d : ['error' => mb_substr(str_replace($j, '[jeton]', (string) $r), 0, 300)]];
}

/** Les noms dits par le PDG → les ids des Pages (la marque si rien). Rend [ids, erreur]. */
function tr_fb_pages(array $noms): array {
    [$code, $d] = tr_social('GET', '/integration/pages');
    if ($code !== 200) return [[], 'module Social : HTTP ' . $code . ' ' . ($d['error'] ?? '')];
    $pages = (array) ($d['pages'] ?? []);
    $plat = fn(string $s): string => strtolower(trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s)))));
    $ids = [];
    foreach (array_filter(array_map('strval', $noms), fn($n) => trim($n) !== '') ?: ['marque'] as $n) {
        $q = $plat($n); $trouve = null;
        foreach ($pages as $p) {
            if ($n === $p['id'] || $q === $plat((string) $p['nom']) || (in_array($q, ['marque', 'l atelier by', 'atelier by'], true) && $p['id'] === 'marque')) { $trouve = $p; break; }
        }
        if (!$trouve) foreach ($pages as $p) if ($q !== '' && str_contains($plat((string) $p['nom']), $q)) { $trouve = $p; break; }
        if (!$trouve) return [[], "Page inconnue : « $n ». Les Pages : " . implode(', ', array_map(fn($p) => $p['nom'] . ($p['facebook'] ? '' : ' (sans Page Facebook)'), $pages))];
        if (!$trouve['facebook']) return [[], "« {$trouve['nom']} » n'a pas de Page Facebook reliée dans le module Social."];
        $ids[] = (string) $trouve['id'];
    }
    return [array_values(array_unique($ids)), null];
}

/** Prépare le brouillon et l'action à confirmer. Rend [texte pour Claude, erreur ?]. */
function tr_fb_preparer(array $in, array $ctx): array {
    $txt = fn(string $k): string => trim((string) ($in[$k] ?? ''));
    if ($txt('texte') === '') return ['texte du post vide', true];
    [$ids, $err] = tr_fb_pages((array) ($in['pages'] ?? []));
    if ($err !== null) return [$err, true];
    $image = $txt('image');
    $logoDit = '';
    if ($txt('visuel') !== '') {   // le visuel composé au design system, vérifié puis rendu en PNG ici
        // Le logo : celui du franchisé sur la Page d'UN magasin qui en a un ; sinon le logo officiel de la marque.
        $logo = null;
        if (count($ids) === 1 && $ids[0] !== 'marque') { try { $logo = tr_logo_franchise($ids[0]); } catch (Throwable $e) { $logo = null; } }
        $logoDit = $logo !== null ? ' Logo : celui du franchisé.' : ' Logo : l\'officiel de la marque.';
        try { [$png] = tr_visuel_rendre($txt('visuel'), $logo); $image = 'data:image/png;base64,' . base64_encode($png); }
        catch (InvalidArgumentException $e) { return [$e->getMessage(), true]; }
        catch (Throwable $e) { return ['visuel : ' . tr_sans_secret($e->getMessage()), true]; }
    }
    [$code, $d] = tr_social('POST', '/integration/posts', array_filter(['texte' => $txt('texte'), 'texteNl' => $txt('texte_nl'),
        'image' => $image, 'lien' => $txt('lien'), 'pages' => $ids, 'titre' => $txt('titre')], fn($v) => $v !== '' && $v !== []));
    if ($code !== 201) return ['module Social : HTTP ' . $code . ' — ' . (string) ($d['error'] ?? ''), true];
    $noms = implode(', ', array_map(fn($p) => $p['nom'], (array) ($d['apercu']['pages'] ?? [])));
    $id = tr_inserer('ai_tro_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'facebook',
        'titre' => mb_substr('Post Facebook sur ' . $noms, 0, 255),
        'params' => json_encode(['post' => (string) $d['post']['id'], 'titre' => (string) $d['post']['titre'], 'pages' => $d['apercu']['pages'] ?? [],
            'images' => $d['apercu']['images'] ?? []], JSON_UNESCAPED_UNICODE),
        'statut' => 'attente', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    return ["Post Facebook #$id prêt (brouillon dans le calendrier Social, sur $noms) : le PDG voit l'aperçu à l'écran. RIEN n'est publié.$logoDit "
        . "Il le publie en touchant « Publier », ou en te le demandant en toutes lettres (« poste-le ») : alors seulement, publier_post_facebook.", false];
}

/** Publie le brouillon d'une action Facebook en attente. Rend le résultat (lève en cas d'échec). */
function tr_fb_publier(int $action): string {
    $a = tr_un("SELECT * FROM ai_tro_actions WHERE id = ? AND genre = 'facebook'", [$action]);
    if (!$a) throw new InvalidArgumentException("pas de post Facebook #$action");
    if ($a['statut'] === 'fait') return 'déjà publié : ' . (string) $a['resultat'];
    if ($a['statut'] !== 'attente') throw new InvalidArgumentException("le post #$action n'est plus à publier ({$a['statut']})");
    tr_maj('ai_tro_actions', $action, ['statut' => 'en_cours', 'maj' => tr_maintenant()]);
    $p = json_decode((string) $a['params'], true) ?: [];
    try {
        [$code, $d] = tr_social('POST', '/integration/posts/' . rawurlencode((string) $p['post']) . '/publier');
        if ($code !== 200) throw new RuntimeException('module Social : HTTP ' . $code . ' — ' . (string) ($d['error'] ?? ''));
        $noms = [];
        foreach ((array) ($p['pages'] ?? []) as $pg) if (in_array((string) $pg['id'], (array) ($d['publiees'] ?? []), true)) $noms[] = $pg['nom'];
        $ko = array_map(fn($e) => ($e['shop'] ?? '?') . ' : ' . ($e['reason'] ?? 'échec'), (array) ($d['post']['echecs'] ?? []));
        if (!$noms) throw new RuntimeException('Facebook n\'a rien publié' . ($ko ? ' — ' . implode(' ; ', $ko) : ((string) ($d['post']['erreur'] ?? '') !== '' ? ' — ' . $d['post']['erreur'] : '')));
        $res = 'Publié sur Facebook : ' . implode(', ', $noms) . ($ko ? ' ; échecs : ' . implode(' ; ', $ko) : '');
        tr_maj('ai_tro_actions', $action, ['statut' => 'fait', 'resultat' => $res, 'signale' => 0, 'maj' => tr_maintenant()]);
        return $res;
    } catch (Throwable $e) {
        tr_maj('ai_tro_actions', $action, ['statut' => 'erreur', 'resultat' => tr_sans_secret($e->getMessage()), 'signale' => 0, 'maj' => tr_maintenant()]);
        throw $e;
    }
}

/** Le PDG a-t-il demandé de publier, en toutes lettres, dans sa dernière question ? (garde serveur de publier_post_facebook) */
function tr_fb_demande_explicite(?int $question): bool {
    $t = $question ? mb_strtolower((string) tr_val('SELECT texte FROM ai_tro_questions WHERE id = ?', [$question])) : '';
    return (bool) preg_match('/\b(poste|postes|postez|poster|publie|publies|publiez|publier|mets?[- ]le en ligne|balance|envoie[- ]le|go)\b/u', $t);
}
