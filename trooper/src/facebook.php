<?php
// ============================================================================
//  Trooper — les posts Facebook (29/11/2026, Sam : « tu dois pouvoir me créer des posts Facebook, me montrer ce que ça
//  donne, et quand je te demande de les poster, tu me les postes »).
//
//  Par le module Social du Marketing (consultant_BO, marketing/app/api/social/src/troop.php), au jeton de service d'erp_cles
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
    // tr_config() charge erp_cles.php : l'entrée de serveur à serveur (api/boutique.php, TR_SANS_GARDE) lit le jeton
    // avant tout accès à la base, donc avant que rien d'autre ne l'ait chargé (04/12/2026).
    if (tr_cockpit()) { try { tr_config(); return trim((string) erpCle('erp_jeton_service')); } catch (Throwable $e) { return ''; } }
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

/** Les noms dits par le PDG → les ids des Pages (la marque si rien). Rend [ids, erreur, Pages trouvées (avec leurs langues)]. */
function tr_fb_pages(array $noms): array {
    [$code, $d] = tr_social('GET', '/integration/pages');
    if ($code !== 200) return [[], 'module Social : HTTP ' . $code . ' ' . ($d['error'] ?? ''), []];
    $pages = (array) ($d['pages'] ?? []);
    $plat = fn(string $s): string => strtolower(trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s)))));
    $ids = [];
    foreach (array_filter(array_map('strval', $noms), fn($n) => trim($n) !== '') ?: ['marque'] as $n) {
        $q = $plat($n); $trouve = null;
        foreach ($pages as $p) {
            if ($n === $p['id'] || $q === $plat((string) $p['nom']) || (in_array($q, ['marque', 'l atelier by', 'atelier by'], true) && $p['id'] === 'marque')) { $trouve = $p; break; }
        }
        if (!$trouve) foreach ($pages as $p) if ($q !== '' && str_contains($plat((string) $p['nom']), $q)) { $trouve = $p; break; }
        if (!$trouve) return [[], "Page inconnue : « $n ». Les Pages : " . implode(', ', array_map(fn($p) => $p['nom'] . ($p['facebook'] ? '' : ' (sans Page Facebook)'), $pages)), []];
        if (!$trouve['facebook']) return [[], "« {$trouve['nom']} » n'a pas de Page Facebook reliée dans le module Social.", []];
        $ids[] = (string) $trouve['id'];
        $vues[(string) $trouve['id']] = $trouve;
    }
    return [array_values(array_unique($ids)), null, array_values($vues ?? [])];
}

/** Prépare le brouillon et l'action à confirmer. Rend [texte pour Claude, erreur ?]. */
function tr_fb_preparer(array $in, array $ctx): array {
    $txt = fn(string $k): string => trim((string) (is_scalar($in[$k] ?? null) ? $in[$k] : ''));
    if ($txt('modele') !== '') return tr_fb_preparer_modele($in, $ctx);
    if ($txt('texte') === '' && $txt('texte_nl') === '') return ['texte du post vide', true];
    [$ids, $err, $vues] = tr_fb_pages((array) ($in['pages'] ?? []));
    if ($err !== null) return [$err, true];
    // La langue de chaque Page (03/12/2026, Halle en néerlandais) : une Page qui ne publie pas en français veut texte_nl.
    $langues = [];
    foreach ($vues as $v) {
        $L = array_values(array_map('strval', (array) ($v['langues'] ?? ['fr']))) ?: ['fr'];
        $langues[$v['nom']] = $L;
        if (!in_array('fr', $L, true) && in_array('nl', $L, true) && $txt('texte_nl') === '')
            return ["« {$v['nom']} » publie en néerlandais : donne le texte en néerlandais (texte_nl), relu, et garde le français dans texte si une autre Page le veut.", true];
        if (!in_array('nl', $L, true) && $txt('texte') === '') return ["« {$v['nom']} » publie en français : le texte en français (texte) est obligatoire.", true];
    }
    [$prog, $err] = tr_fb_programmation($txt('date'), $txt('heure'));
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
    $dits = implode(' ; ', array_map(fn($n, $L) => "$n : " . implode(' puis ', $L), array_keys($langues), $langues));
    return [tr_fb_action($d, $prog, $ctx, $dits !== '' ? " — langues de la Page : $dits" : '', $logoDit), false];
}

/** La programmation (03/12/2026) : date ET heure, à venir ; rien n'est programmé avant la confirmation du PDG. Rend [programme ?, erreur ?]. */
function tr_fb_programmation(string $date, string $heure): array {
    if ($date === '' && $heure === '') return [null, null];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure)) return [null, 'programmation : date (AAAA-MM-JJ) ET heure (HH:MM) attendues'];
    $t = strtotime("$date $heure");
    if ($t === false || date('Y-m-d H:i', $t) !== "$date $heure") return [null, "programmation : date inconnue ($date $heure)"];
    if ($t < time() + 600) return [null, "programmation : $date $heure est passé ou trop proche (10 minutes au moins) ; sans date, il part quand le PDG touche « Publier »."];
    if ($t > time() + 90 * 86400) return [null, 'programmation : 90 jours à l\'avance au plus'];
    return [['date' => $date, 'heure' => $heure], null];
}

/** Le brouillon créé par le module Social devient une action à confirmer par le PDG. Rend le texte pour Claude. */
function tr_fb_action(array $d, ?array $prog, array $ctx, string $dits, string $logoDit): string {
    $noms = implode(', ', array_map(fn($p) => $p['nom'], (array) ($d['apercu']['pages'] ?? [])));
    $quand = $prog ? tr_fb_quand($prog) : '';
    $id = tr_inserer('ai_tro_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'facebook',
        'titre' => mb_substr('Post Facebook sur ' . $noms . ($prog ? ", programmé $quand" : ''), 0, 255),
        'params' => json_encode(['post' => (string) $d['post']['id'], 'titre' => (string) $d['post']['titre'], 'pages' => $d['apercu']['pages'] ?? [],
            'images' => $d['apercu']['images'] ?? [], 'programme' => $prog], JSON_UNESCAPED_UNICODE),
        'statut' => 'attente', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    return "Post Facebook #$id prêt (brouillon dans le calendrier Social, sur $noms$dits) : le PDG voit l'aperçu à l'écran. RIEN n'est "
        . ($prog ? "programmé ni publié.$logoDit Il le PROGRAMME ($quand) en touchant « Programmer »" : "publié.$logoDit Il le publie en touchant « Publier »")
        . ", ou en te le demandant en toutes lettres (« poste-le », « programme-le ») : alors seulement, publier_post_facebook.";
}

/**
 * Les modèles de « Créer un post » (04/12/2026, Sam : Troop publie avec les modèles des franchisés), et le catalogue d'un
 * magasin pour y choisir le produit. Rend [texte pour Claude, erreur ?].
 */
function tr_fb_modeles(string $magasin, string $recherche): array {
    [$code, $d] = tr_social('GET', '/integration/modeles');
    if ($code !== 200) return ['module Social : HTTP ' . $code . ' — ' . (string) ($d['error'] ?? ''), true];
    $modeles = array_values(array_filter((array) ($d['modeles'] ?? []), fn($m) => !empty($m['facebook'])));
    $txt = "Les modèles de « Créer un post » (preparer_post_facebook avec modele = l'id, et SES champs seulement ; Pages de magasins) :\n"
        . json_encode($modeles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($magasin === '') return [tr_couper($txt, TR_SORTIE_MAX), false];
    [$ids, $err] = tr_fb_pages([$magasin]);
    if ($err !== null) return [$txt . "\n\nCatalogue : $err", true];
    if ($ids[0] === 'marque') return [$txt . "\n\nCatalogue : les modèles sont pour les Pages des magasins, pas pour la marque.", true];
    [$code, $c] = tr_social('GET', '/integration/catalogue?' . http_build_query(['page' => $ids[0], 'q' => $recherche]));
    if ($code !== 200) return [$txt . "\n\nCatalogue : module Social : HTTP $code — " . (string) ($c['error'] ?? ''), true];
    $l = array_map(fn($p) => '- ' . $p['id'] . ' ' . $p['nom'] . ($p['nomNl'] !== '' && $p['nomNl'] !== $p['nom'] ? ' (NL : ' . $p['nomNl'] . ')' : '') . ' — '
        . $p['prix'] . ' €' . ($p['gamme'] !== '' ? ' — ' . $p['gamme'] : '') . ($p['photoWebshop'] ? '' : ' — sans photo du webshop'), (array) ($c['produits'] ?? []));
    return [tr_couper($txt . "\n\nLe catalogue de " . (string) ($c['page']['nom'] ?? $magasin) . ($recherche !== '' ? " (« $recherche »)" : '') . ', ' . count($l) . " produit(s), prix du magasin :\n"
        . ($l ? implode("\n", $l) : '(aucun)'), TR_SORTIE_MAX), false];
}

/**
 * Un post fait d'un modèle de « Créer un post » (04/12/2026) : le module Social écrit le texte du modèle et dessine son
 * visuel, un par magasin (son prix, sa langue), et applique ses règles. Troop ne donne que le modèle et ses champs.
 * Avec essai : les textes et les visuels reviennent à Claude, rien n'est créé.
 */
function tr_fb_preparer_modele(array $in, array $ctx): array {
    $txt = fn(string $k): string => trim((string) (is_scalar($in[$k] ?? null) ? $in[$k] : ''));
    $en_trop = array_values(array_filter(['texte', 'texte_nl', 'visuel', 'image'], fn($k) => $txt($k) !== ''));
    if ($en_trop) return ['avec modele, le serveur écrit le texte et dessine le visuel du modèle : retire ' . implode(', ', $en_trop) . ' (ou prépare le post sans modèle).', true];
    if (!array_filter(array_map('strval', (array) ($in['pages'] ?? [])), fn($n) => trim($n) !== '')) return ['avec modele : le ou les magasins (pages) — les modèles sont faits pour leurs Pages.', true];
    [$ids, $err] = tr_fb_pages((array) $in['pages']);
    if ($err !== null) return [$err, true];
    if (in_array('marque', $ids, true)) return ['les modèles de « Créer un post » sont pour les Pages des magasins, pas pour celle de la marque.', true];
    $essai = !empty($in['essai']);
    $prog = null;
    if (!$essai) {
        [$prog, $err] = tr_fb_programmation($txt('date'), $txt('heure'));
        if ($err !== null) return [$err, true];
        if ($prog !== null && $txt('au') !== '' && $prog['date'] > $txt('au')) return ['programmation : le ' . $prog['date'] . ' est après la fin de la promotion (' . $txt('au') . ').', true];
    }
    $nombre = fn(string $k) => isset($in[$k]) && is_numeric($in[$k]) ? $in[$k] + 0 : null;
    $corps = array_filter(['modele' => $txt('modele'), 'pages' => $ids, 'produit' => $txt('produit'), 'remise' => $nombre('remise'), 'offre' => $txt('offre'),
        'prixPromo' => $nombre('prix_promo'), 'du' => $txt('du'), 'au' => $txt('au'), 'phrase' => $txt('phrase'), 'photo' => $txt('photo'),
        'format' => $txt('format'), 'lien' => $txt('lien'), 'titre' => $txt('titre'), 'essai' => $essai ?: null], fn($v) => $v !== '' && $v !== null && $v !== []);
    [$code, $d] = tr_social('POST', '/integration/posts', $corps);
    if ($code === 422) return ['le modèle refuse : ' . (string) ($d['error'] ?? 'HTTP 422'), true];
    if ($essai) {
        if ($code !== 200) return ['module Social : HTTP ' . $code . ' — ' . (string) ($d['error'] ?? ''), true];
        $blocs = [['type' => 'text', 'text' => "ESSAI du modèle « " . (string) ($d['modele'] ?? '') . " » (rien n'est créé) — " . (int) ($d['visuels'] ?? 0)
            . " visuel(s). Regarde chaque Page : le texte qu'elle publiera et son visuel (réduit). Si tout va, prépare-le sans essai ; sinon change les champs."]];
        foreach ((array) ($d['pages'] ?? []) as $p) {
            $blocs[] = ['type' => 'text', 'text' => '— ' . $p['nom'] . ' (' . implode(', ', (array) ($p['langues'] ?? [])) . ") :\n" . (string) ($p['message'] ?? '')];
            $img = tr_fb_image_reduite((string) ($p['image'] ?? ''));
            if ($img !== null) $blocs[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $img[0], 'data' => $img[1]]];
        }
        return [$blocs, false];
    }
    if ($code !== 201) return ['module Social : HTTP ' . $code . ' — ' . (string) ($d['error'] ?? ''), true];
    return [tr_fb_action($d, $prog, $ctx, ', modèle « ' . (string) ($d['modele'] ?? $txt('modele')) . ' »', ''), false];
}

/** Une image data: du module Social, réduite à 540 px de large pour Claude : [type, base64] ou null. */
function tr_fb_image_reduite(string $src): ?array {
    if (!preg_match('#^data:(image/(?:jpeg|png));base64,(.+)$#s', $src, $m)) return null;
    $octets = base64_decode($m[2], true);
    if ($octets === false) return null;
    $im = function_exists('imagecreatefromstring') ? @imagecreatefromstring($octets) : false;
    if (!$im) return [$m[1], $m[2]];
    $l = imagesx($im); $h = imagesy($im);
    $r = imagescale($im, 540, (int) round($h * 540 / max(1, $l)));
    ob_start(); imagejpeg($r ?: $im, null, 84); $jpg = (string) ob_get_clean();
    return ['image/jpeg', base64_encode($jpg)];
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
        if (!empty($p['programme'])) {   // programmé : le module Social le met en file, il part à l'heure dite
            [$code, $d] = tr_social('POST', '/integration/posts/' . rawurlencode((string) $p['post']) . '/programmer', ['date' => $p['programme']['date'], 'heure' => $p['programme']['heure']]);
            if ($code !== 200 || ($d['post']['statut'] ?? '') !== 'Programmé') throw new RuntimeException('module Social : HTTP ' . $code . ' — ' . (string) ($d['error'] ?? ($d['post']['statut'] ?? '')));
            $res = 'Programmé sur Facebook : ' . implode(', ', array_map(fn($pg) => $pg['nom'], (array) ($p['pages'] ?? []))) . ', ' . tr_fb_quand($p['programme'])
                . ' (la file du module Social le publie à l\'heure dite ; il se déplace ou se retire dans son calendrier)';
            tr_maj('ai_tro_actions', $action, ['statut' => 'fait', 'resultat' => $res, 'signale' => 0, 'maj' => tr_maintenant()]);
            return $res;
        }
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

/** « le lundi 30/11 à 19:00 » */
function tr_fb_quand(array $prog): string {
    $t = (int) strtotime($prog['date'] . ' ' . $prog['heure']);
    return 'le ' . ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'][(int) date('w', $t)] . ' ' . date('d/m', $t) . ' à ' . date('H:i', $t);
}

// ----------------------------------------------------------------------------
//  Les liens Instagram et Facebook qu'on partage à Troop (04/12/2026, Sam : « rajouter dans les attributs du community
//  manager agent : Faudrait mettre une option de pouvoir lui partager des liens Instagram ou fb »). Un post à imiter, une
//  idée, un concurrent : le module Social lit le lien (GET /integration/liens, oEmbed ou balises og) et l'analyse (sujet,
//  ton, mise en page, idée). Troop s'en INSPIRE pour proposer un post à la manière de L'Atelier By, au design system :
//  jamais une copie du texte, jamais la photo de l'autre compte (son adresse n'est pas rendue à Claude).
// ----------------------------------------------------------------------------

/** Les seuls hôtes admis, vérifiés ici avant tout appel au module Social. */
const TR_LIENS_SOCIAUX_HOTES = ['instagram.com', 'www.instagram.com', 'facebook.com', 'www.facebook.com', 'm.facebook.com', 'fb.watch', 'fb.com'];

/** Un lien Instagram ou Facebook admis (adresse complète, https ajouté s'il manque), ou null. */
function tr_lien_social_valide(string $url): ?string {
    $u = trim($url);
    if ($u === '' || mb_strlen($u) > 2000 || preg_match('/[\s\\\\]/u', $u)) return null;
    if (!preg_match('~^[a-z][a-z0-9+.\-]*://~i', $u)) $u = 'https://' . ltrim($u, '/');   // « instagram.com/p/… » collé sans https
    $p = parse_url($u);
    if (!is_array($p) || !in_array(strtolower((string) ($p['scheme'] ?? '')), ['http', 'https'], true)) return null;
    if (isset($p['user']) || isset($p['pass']) || isset($p['port'])) return null;
    return in_array(strtolower((string) ($p['host'] ?? '')), TR_LIENS_SOCIAUX_HOTES, true) ? $u : null;
}

/** Lit un lien partagé par le module Social. Rend [texte pour Claude, erreur ?]. */
function tr_lien_social_lire(string $url): array {
    $u = tr_lien_social_valide($url);
    if ($u === null) return ["Ce lien n'est ni Instagram ni Facebook. Je ne lis que ces adresses : " . implode(', ', TR_LIENS_SOCIAUX_HOTES)
        . ". Demande le lien du post, du reel ou de la Page.", true];
    [$code, $d] = tr_social('GET', '/integration/liens?url=' . rawurlencode($u));
    $err = $d['error'] ?? ($d['erreur'] ?? '');
    $err = trim((string) (is_array($err) ? ($err['message'] ?? '') : $err));   // un message, ou l'enveloppe { code, message } du standard d'API
    if ($code === 422) return ['Le module Social refuse ce lien : ' . ($err !== '' ? $err : "ce n'est pas un lien Instagram ou Facebook"), true];
    if ($code !== 200 || !is_array($d['lien'] ?? null))
        return ['Lien illisible (module Social : HTTP ' . $code . ($err !== '' ? ', ' . tr_sans_secret($err) : '') . '). Demande au PDG le texte du post ou une capture.', true];
    $l = $d['lien'];
    $v = static fn(array $t, string $k, int $max = 300): string => mb_substr(trim((string) ($t[$k] ?? '')), 0, $max);
    $reseau = ['instagram' => 'Instagram', 'facebook' => 'Facebook'][$v($l, 'reseau')] ?? 'Instagram ou Facebook';
    $genre = ['post' => 'un post', 'reel' => 'un reel', 'page' => 'une Page', 'autre' => 'un contenu'][$v($l, 'genre')] ?? 'un contenu';
    $out = ["Lien $reseau : $genre" . ($v($l, 'auteur') !== '' ? ' de ' . $v($l, 'auteur') : '') . ' (' . $u . ').'];
    if ($v($l, 'lu') === 'rien') $out[] = "Le module Social n'a rien pu en lire (compte privé, contenu retiré ou connexion exigée) : demande au PDG le texte du post ou une capture.";
    if ($v($l, 'titre') !== '') $out[] = 'Titre : ' . $v($l, 'titre');
    if ($v($l, 'texte', 3000) !== '') $out[] = "Son texte (pour le comprendre, JAMAIS à recopier) :\n" . $v($l, 'texte', 3000);
    if (trim((string) ($l['image'] ?? '')) !== '') $out[] = "Image : une photo de ce compte. Elle n'est pas à nous : jamais reprise ni retouchée, ni dans un visuel ni en image d'un post.";
    $a = is_array($d['analyse'] ?? null) ? $d['analyse'] : null;
    if ($a) {
        $out[] = "Analyse du module Social :\n- Sujet : " . ($v($a, 'sujet', 600) ?: '?') . "\n- Ton : " . ($v($a, 'ton', 600) ?: '?')
            . "\n- Mise en page : " . ($v($a, 'miseEnPage', 600) ?: '?') . "\n- Idée à reprendre : " . ($v($a, 'idee', 600) ?: '?');
    } else {
        $out[] = 'Pas d\'analyse du module Social' . (trim((string) ($d['erreur'] ?? '')) !== '' ? ' (' . tr_sans_secret(mb_substr(trim((string) $d['erreur']), 0, 300)) . ')' : '')
            . ' : dégage toi-même le sujet, le ton et la mise en page de ce qui est lu.';
    }
    $out[] = "À faire : dis en une phrase le sujet, le ton et la mise en page ; puis, si on te le demande, propose un post à la manière de L'Atelier By, au design system "
        . "(modele_visuel, essayer_visuel, preparer_post_facebook), avec nos produits et nos photos. Inspiration seulement : ni son texte, ni sa photo.";
    return [tr_couper(tr_sans_secret(implode("\n", $out)), TR_SORTIE_MAX), false];
}

/** Le PDG a-t-il demandé de publier, en toutes lettres, dans sa dernière question ? (garde serveur de publier_post_facebook) */
function tr_fb_demande_explicite(?int $question): bool {
    $t = $question ? mb_strtolower((string) tr_val('SELECT texte FROM ai_tro_questions WHERE id = ?', [$question])) : '';
    return (bool) preg_match('/\b(poste|postes|postez|poster|publie|publies|publiez|publier|programme|programmes|programmez|programmer|mets?[- ]le en ligne|balance|envoie[- ]le|go)\b/u', $t);
}
