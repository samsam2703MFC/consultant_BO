<?php
declare(strict_types=1);

/**
 * Le spécialiste marketing monte une campagne publicitaire (01/01/2027, demande de Sam ; maquettes validées
 * marketing/app/docs/maquettes/assistant-campagnes-pub/ puis
 * marketing/app/docs/maquettes/agent-marketing-campagnes-pub/, spec
 * docs/superpowers/specs/2027-01-01-campagnes-pub-agent-cm-design.md).
 *
 * Ses trois choix du 01/01/2027, en trois mots — « Met 26 / créer en pause / siège » :
 *   - l'agent est le **Spécialiste marketing (MET‑22)** : « Met 26 » visait le poste marketing, et Sam l'a corrigé
 *     le jour même, ce lot codé — « l'agent IA responsable marketing, pas le community manager. Le community
 *     manager rédige les posts et crée les designs suivant le design system. Le marketing décide quoi, quand et
 *     combien. » Le community manager garde le visuel : sans publication à reprendre, c'est lui qui le fait ;
 *   - il ne s'arrête pas au récapitulatif : il passe les contrôles, puis **crée la campagne EN PAUSE** chez Meta ;
 *   - **le siège seul** (pas de création depuis l'espace boutique).
 *
 * Le mécanisme est celui de la publication FB/IG (src/cmpublication.php, validé le 18/12/2026) : UNE question à la
 * fois, déterministe (pas de Claude ici), la conversation gardée (mar_sa_pub_conversation) et reprise à la dernière
 * question, sur ce poste ou un autre. Ce que le point d'entrée sait déjà n'est pas redemandé.
 *
 *   POST /pub/agent/conversations                  {origine: publicites|campagne, campagneId?, pour?, magasins?} → 201
 *   GET  /pub/agent/conversations/en-cours         {conversation: la dernière en cours, ou null}
 *   GET  /pub/agent/conversations/{id}             la conversation
 *   POST /pub/agent/conversations/{id}/reponses    {cle, valeur} → la conversation (409 : pas la question en cours)
 *   POST /pub/agent/conversations/{id}/abandon     la conversation, abandonnée
 *   POST /pub/agent/conversations/{id}/creer       → 201 {adId, spec, statut} — ou {aSuivre: 'etape4', spec} quand
 *                                                    le visuel reste à choisir : l'agent ne crée pas à l'aveugle
 *
 * L'agent n'a AUCUN chemin à lui vers Meta : il remplit le même `spec` que l'assistant, le fait passer par les mêmes
 * contrôles (socPubControles) et le pose dans la même table ; c'est socAdCreate qui crée, et `PAUSED` y est déjà le
 * défaut. Rien de ce qu'il propose n'est inventé : les magasins viennent du réseau, les montants minimums du compte
 * publicitaire chez Meta, les visuels des publications que le module a réellement publiées.
 */

/** L'ordre des questions. Une question sautée (la marque n'a pas de magasins à choisir) est remplie à l'ouverture. */
const SOC_PUBAGENT_ORDRE = ['pour', 'magasins', 'but', 'visuel', 'sujet', 'quand', 'budget'];

const SOC_PUBAGENT_POUR = ['magasin' => 'Un magasin', 'magasins' => 'Plusieurs magasins', 'marque' => 'La marque'];

/**
 * Ce que doit faire la pub, et ce que cela règle chez Meta. Copie fidèle de `BUTS` de l'écran
 * (src/views/social/NouvellePub.tsx) : l'agent doit proposer exactement ce que propose l'assistant, sinon les deux
 * chemins ne donneraient pas la même campagne.
 */
const SOC_PUBAGENT_BUTS = [
    'boutique' => ['titre' => 'Faire venir en boutique', 'objective' => 'OUTCOME_AWARENESS', 'goal' => 'REACH', 'dest' => '', 'cta' => 'GET_DIRECTIONS'],
    'site' => ['titre' => 'Envoyer vers le site, commander', 'objective' => 'OUTCOME_TRAFFIC', 'goal' => 'LINK_CLICKS', 'dest' => 'WEBSITE', 'cta' => 'ORDER_NOW'],
    'contacts' => ['titre' => 'Récolter des contacts', 'objective' => 'OUTCOME_LEADS', 'goal' => 'LEAD_GENERATION', 'dest' => 'ON_AD', 'cta' => 'SIGN_UP'],
    'notoriete' => ['titre' => 'Faire connaître', 'objective' => 'OUTCOME_AWARENESS', 'goal' => 'REACH', 'dest' => '', 'cta' => 'LEARN_MORE'],
    'messages' => ['titre' => 'Recevoir des messages', 'objective' => 'OUTCOME_ENGAGEMENT', 'goal' => 'CONVERSATIONS', 'dest' => 'MESSENGER', 'cta' => 'MESSAGE_PAGE'],
];

const SOC_PUBAGENT_ORIGINES = ['publicites', 'campagne'];
const SOC_PUBAGENT_DUREES = ['14' => '2 semaines', '30' => '1 mois', 'autre' => 'Autres dates'];
const SOC_PUBAGENT_SUJET_MAX = 80;
/** Sans minimum connu chez Meta, le plancher du module : en dessous, un ensemble ne sort pas de la file. */
const SOC_PUBAGENT_MIN_JOUR = 1.0;

function socPubAgentRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/pub/agent')) { return null; }
    if ($method === 'POST' && $path === '/pub/agent/conversations') { return [201, socPubAgentOuvrir(body())]; }
    if ($method === 'GET' && $path === '/pub/agent/conversations/en-cours') { return [200, ['conversation' => socPubAgentEnCours()]]; }
    if (preg_match('#^/pub/agent/conversations/([0-9a-f]{24})(?:/(reponses|abandon|creer))?$#', $path, $m)) {
        $action = $m[2] ?? '';
        if ($method === 'GET' && $action === '') { return [200, socPubAgentVue(socPubAgentLire($m[1]))]; }
        if ($method === 'POST' && $action === 'reponses') { $b = body(); return [200, socPubAgentRepondre($m[1], (string) ($b['cle'] ?? ''), $b['valeur'] ?? null)]; }
        if ($method === 'POST' && $action === 'abandon') { return [200, socPubAgentAbandonner($m[1])]; }
        if ($method === 'POST' && $action === 'creer') { return [201, socPubAgentCreer($m[1])]; }
    }
    throw new HttpError(404, 'route inconnue : ' . $method . ' ' . $path);
}

/* --- la conversation, gardée --------------------------------------------------------------------- */

function socPubAgentLire(string $id, bool $verrou = false): array
{
    $r = Db::row('SELECT * FROM mar_sa_pub_conversation WHERE id = ?' . ($verrou ? ' FOR UPDATE' : ''), [$id]);
    if ($r === null || (string) $r['auteur'] !== socCmPubAuteur()) { throw new HttpError(404, 'Conversation introuvable.'); }
    return socPubAgentLigne($r);
}

function socPubAgentLigne(array $r): array
{
    $ctx = json_decode((string) $r['contexte'], true);
    $rep = json_decode((string) $r['reponses'], true);
    return ['id' => (string) $r['id'], 'auteur' => (string) $r['auteur'], 'origine' => (string) $r['origine'],
        'contexte' => is_array($ctx) ? $ctx : [], 'reponses' => is_array($rep) ? $rep : [], 'statut' => (string) $r['statut'],
        'ad_id' => $r['ad_id'] !== null ? (string) $r['ad_id'] : null, 'cree_le' => (string) $r['cree_le'], 'maj_le' => (string) $r['maj_le']];
}

function socPubAgentEcrire(array $c): void
{
    $json = static fn ($v) => json_encode($v === [] ? new stdClass() : $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    Db::exec('INSERT INTO mar_sa_pub_conversation (id, auteur, origine, contexte, reponses, statut, ad_id, cree_le, maj_le) VALUES (?,?,?,?,?,?,?,?,?)
              ON DUPLICATE KEY UPDATE contexte = VALUES(contexte), reponses = VALUES(reponses), statut = VALUES(statut), ad_id = VALUES(ad_id), maj_le = VALUES(maj_le)',
        [$c['id'], $c['auteur'], $c['origine'], $json($c['contexte']), $json($c['reponses']), $c['statut'], $c['ad_id'], $c['cree_le'], socCmPubMaintenant()]);
}

/* --- ce qu'on peut viser ------------------------------------------------------------------------- */

/**
 * Les magasins qu'on peut viser.
 *
 * Pour UN ou PLUSIEURS magasins, chacun porte son propre jeu de campagne : il lui faut son compte publicitaire, et
 * sans lui il n'est pas proposé. Pour LA MARQUE, c'est le compte réseau qui paie et les magasins ne sont que des
 * ensembles de la même campagne (socAdCreate, `account: 'reseau'`) : leur compte à eux n'entre pas en jeu, donc ils
 * sont tous là.
 */
function socPubAgentMagasins(bool $marque = false): array
{
    $out = [];
    foreach (socShops() as $s) {
        $act = socActId((string) ($s['ids']['ad_account_id'] ?? ''));
        if (!$marque && $act === '') { continue; }
        $out[] = ['id' => (string) $s['id'], 'nom' => (string) $s['name'], 'act' => $act];
    }
    return $out;
}

/** Le compte publicitaire visé, sa devise et le minimum quotidien que Meta impose (lus, jamais devinés). */
function socPubAgentCompte(array $conv): array
{
    $r = (array) $conv['reponses'];
    $act = '';
    if (($r['pour'] ?? '') === 'marque') {
        $act = socActId((string) (socBrand()['ids']['ad_account_id'] ?? ''));
    } else {
        foreach (socPubAgentMagasins() as $m) { if (in_array($m['id'], (array) ($r['magasins'] ?? []), true)) { $act = $m['act']; break; } }
    }
    $c = $act !== '' ? (array) (socComptesConnus()[$act] ?? []) : [];
    return ['act' => $act, 'devise' => (string) ($c['devise'] ?? ''), 'minJour' => $c['minDaily'] ?? null];
}

/** Un montant écrit avec la devise du compte, quand on la connaît (aucune conversion : choix du 01/01/2027). */
function socPubAgentMontant(float $v, string $devise): string
{
    $n = rtrim(rtrim(number_format($v, 2, ',', ' '), '0'), ',');
    return $devise !== '' ? $n . ' ' . $devise : $n;
}

/**
 * Les publications du module qui peuvent porter la pub : parues sur la Page de CHAQUE magasin visé. Meta fait une
 * pub d'une publication existante Page par Page ; une publication qui manque à l'une d'elles ferait échouer la
 * création. La valeur est l'identifiant du post DANS LE MODULE (ads.php le retrouve par socPostMetaIds), pas celui
 * de Facebook.
 */
function socPubAgentPublications(array $shopIds, int $max = 8): array
{
    if (!$shopIds) { return []; }
    $in = implode(',', array_fill(0, count($shopIds), '?'));
    $lignes = Db::rows("SELECT content_id, shop_id, MAX(prevue_le) AS le FROM mar_sa_publication
                        WHERE canal = 'fb' AND meta_id IS NOT NULL AND shop_id IN ($in)
                        GROUP BY content_id, shop_id ORDER BY le DESC", $shopIds);
    $par = [];
    foreach ($lignes as $l) {
        $cid = (string) $l['content_id'];
        $par[$cid]['shops'][(string) $l['shop_id']] = true;
        $par[$cid]['le'] = max($par[$cid]['le'] ?? '', (string) $l['le']);
    }
    $out = [];
    foreach ($par as $cid => $p) {
        if (count(array_intersect(array_keys($p['shops']), $shopIds)) < count($shopIds)) { continue; }  // il en manque une
        $post = socItem('posts', $cid);
        $titre = trim((string) ($post['title'] ?? $post['text'] ?? ''));
        if ($titre === '') { $titre = 'Publication du ' . substr($p['le'], 0, 10); }
        $out[] = ['valeur' => $cid, 'libelle' => mb_substr($titre, 0, 70) . ' · ' . substr($p['le'], 0, 10)];
        if (count($out) >= $max) { break; }
    }
    return $out;
}

/* --- les questions, une à la fois ---------------------------------------------------------------- */

function socPubAgentQuestion(array $conv): ?array
{
    if (($conv['statut'] ?? '') !== 'en_cours') { return null; }
    $r = (array) ($conv['reponses'] ?? []);
    $cle = null;
    foreach (SOC_PUBAGENT_ORDRE as $k) { if (!array_key_exists($k, $r)) { $cle = $k; break; } }
    if ($cle === null) { return null; }
    $choix = static fn (array $l) => array_map(static fn ($v, $t) => ['valeur' => (string) $v, 'libelle' => $t], array_keys($l), $l);
    switch ($cle) {
        case 'pour':
            return ['cle' => 'pour', 'texte' => 'Pour qui ?', 'choix' => $choix(SOC_PUBAGENT_POUR), 'libre' => false,
                'note' => 'Un magasin ou plusieurs : un jeu par compte de boutique. La marque : une campagne sur le compte réseau, un ensemble par magasin.'];
        case 'magasins':
            $mags = socPubAgentMagasins();
            return ['cle' => 'magasins', 'texte' => ($r['pour'] ?? '') === 'magasin' ? 'Lequel ?' : 'Lesquels ?',
                'choix' => array_map(static fn ($m) => ['valeur' => $m['id'], 'libelle' => $m['nom']], $mags),
                'multiple' => ($r['pour'] ?? '') !== 'magasin', 'libre' => false,
                'note' => $mags ? 'Seuls les magasins dont le compte publicitaire est renseigné sont proposés.'
                    : 'Aucun magasin n’a de compte publicitaire : à renseigner dans Adresses et réglages.'];
        case 'but':
            return ['cle' => 'but', 'texte' => 'Elle doit faire quoi ?',
                'choix' => array_map(static fn ($k, $b) => ['valeur' => $k, 'libelle' => $b['titre']], array_keys(SOC_PUBAGENT_BUTS), SOC_PUBAGENT_BUTS),
                'libre' => false];
        case 'visuel':
            $posts = socPubAgentPublications((array) ($r['magasins'] ?? []));
            return ['cle' => 'visuel', 'texte' => 'On met en avant quoi ?',
                'choix' => array_merge($posts, [['valeur' => 'etape4', 'libelle' => 'Le community manager fait le visuel (étape 4)']]), 'libre' => false,
                'note' => $posts ? 'Vos publications parues sur toutes les Pages visées. Une pub faite d’une publication existante garde ses mentions et ses partages.'
                    : 'Aucune publication parue sur toutes les Pages visées : le visuel revient au community manager, à l’étape 4 ; je ne le devine pas.'];
        case 'sujet':
            return ['cle' => 'sujet', 'texte' => 'On l’appelle comment ?', 'choix' => [], 'libre' => true,
                'note' => 'Le nom de la campagne chez Meta, pour la retrouver. Par exemple « Galette des rois · janvier ».'];
        case 'quand':
            return ['cle' => 'quand', 'texte' => 'Elle tourne combien de temps ?', 'choix' => $choix(SOC_PUBAGENT_DUREES), 'libre' => true,
                'note' => 'Elle démarre demain. « Autres dates » : AAAA-MM-JJ → AAAA-MM-JJ.'] + socPubAgentNotePeriode($conv);
        case 'budget':
            $cpt = socPubAgentCompte($conv);
            $min = max((float) ($cpt['minJour'] ?? 0), SOC_PUBAGENT_MIN_JOUR);
            $jours = (int) ($r['quand']['jours'] ?? 14);
            $props = [];
            foreach ([150, 300, 500] as $t) { $props[] = ['valeur' => (string) $t, 'libelle' => socPubAgentMontant((float) $t, $cpt['devise'])]; }
            $props[] = ['valeur' => 'autre', 'libelle' => 'Je dis un montant'];
            $nSets = ($r['pour'] ?? '') === 'marque' ? max(1, count((array) ($r['magasins'] ?? []))) : 1;
            return ['cle' => 'budget', 'texte' => 'Combien voulez-vous y mettre ?', 'choix' => $props, 'libre' => true,
                'note' => 'Total sur ' . $jours . ' jours, réparti au prorata des ventes de chaque caisse. Minimum chez Meta : '
                    . socPubAgentMontant($min, $cpt['devise']) . ' par jour et par ensemble, donc '
                    . socPubAgentMontant($min * $jours * $nSets, $cpt['devise']) . ' au moins ici.'];
    }
    return null;
}

/** La période de la campagne marketing d'où l'on part, quand il y en a une. */
function socPubAgentNotePeriode(array $conv): array
{
    $camp = $conv['contexte']['campagne'] ?? null;
    if (!is_array($camp) || (!($camp['debut'] ?? null) && !($camp['fin'] ?? null))) { return []; }
    return ['periode' => ['debut' => $camp['debut'] ?? null, 'fin' => $camp['fin'] ?? null]];
}

/** La valeur d'une réponse, vérifiée pour la question posée (422 sinon). Rien n'est accepté hors des choix. */
function socPubAgentValeur(array $conv, array $q, mixed $v): mixed
{
    $permises = array_column($q['choix'], 'valeur');
    $texte = is_scalar($v) ? trim((string) $v) : '';
    $r = (array) $conv['reponses'];
    switch ($q['cle']) {
        case 'pour': case 'but': case 'visuel':
            if (!in_array($texte, $permises, true)) { throw new HttpError(422, 'Choisissez une des réponses proposées.'); }
            return $texte;
        case 'magasins':
            $ids = is_array($v) ? array_values(array_unique(array_map('strval', $v))) : ($texte !== '' ? [$texte] : []);
            if (!$ids) { throw new HttpError(422, 'Choisissez au moins un magasin.'); }
            foreach ($ids as $id) { if (!in_array($id, $permises, true)) { throw new HttpError(422, 'Ce magasin n’a pas de compte publicitaire.'); } }
            if (($r['pour'] ?? '') === 'magasin' && count($ids) > 1) { throw new HttpError(422, 'Un seul magasin : vous avez dit « Un magasin ».'); }
            return $ids;
        case 'sujet':
            if (mb_strlen($texte) < 3) { throw new HttpError(422, 'Donnez-lui un nom (trois lettres au moins).'); }
            return mb_substr($texte, 0, SOC_PUBAGENT_SUJET_MAX);
        case 'quand':
            $demain = date('Y-m-d', strtotime('+1 day'));
            if (in_array($texte, ['14', '30'], true)) {
                $n = (int) $texte;
                return ['debut' => $demain, 'fin' => date('Y-m-d', strtotime($demain . ' +' . ($n - 1) . ' day')), 'jours' => $n];
            }
            if (!preg_match('/^(\d{4}-\d{2}-\d{2})\s*(?:→|->|\s)\s*(\d{4}-\d{2}-\d{2})$/u', $texte, $m)) {
                throw new HttpError(422, 'Deux dates : AAAA-MM-JJ → AAAA-MM-JJ.');
            }
            [, $debut, $fin] = $m;
            if ($debut < date('Y-m-d')) { throw new HttpError(422, 'Le début est passé : demain au plus tôt.'); }
            if ($fin < $debut) { throw new HttpError(422, 'La fin est avant le début.'); }
            $jours = (int) ((strtotime($fin) - strtotime($debut)) / 86400) + 1;
            $camp = $conv['contexte']['campagne'] ?? null;
            if (is_array($camp)) {
                if (($camp['debut'] ?? null) && $debut < $camp['debut'] || ($camp['fin'] ?? null) && $fin > $camp['fin']) {
                    throw new HttpError(422, 'Hors de la période de la campagne (' . (string) ($camp['debut'] ?? '?') . ' → ' . (string) ($camp['fin'] ?? '?') . ').');
                }
            }
            return ['debut' => $debut, 'fin' => $fin, 'jours' => $jours];
        case 'budget':
            if (!preg_match('/^\d{1,7}([.,]\d{1,2})?$/', $texte)) { throw new HttpError(422, 'Un montant, en chiffres.'); }
            $n = (float) str_replace(',', '.', $texte);
            $cpt = socPubAgentCompte($conv);
            $min = max((float) ($cpt['minJour'] ?? 0), SOC_PUBAGENT_MIN_JOUR);
            $jours = (int) ($r['quand']['jours'] ?? 14);
            $nSets = ($r['pour'] ?? '') === 'marque' ? max(1, count((array) ($r['magasins'] ?? []))) : 1;
            $plancher = $min * $jours * $nSets;
            if ($n < $plancher) {
                throw new HttpError(422, 'Trop peu : Meta demande ' . socPubAgentMontant($min, $cpt['devise'])
                    . ' par jour et par ensemble, donc ' . socPubAgentMontant($plancher, $cpt['devise']) . ' au moins sur cette période.');
            }
            return round($n, 2);
    }
    throw new HttpError(422, 'Question inconnue.');
}

/* --- ouvrir, répondre, reprendre ----------------------------------------------------------------- */

function socPubAgentOuvrir(array $b): array
{
    $origine = (string) ($b['origine'] ?? 'publicites');
    if (!in_array($origine, SOC_PUBAGENT_ORIGINES, true)) { throw new HttpError(422, 'D’où part la campagne ? publicites ou campagne.'); }
    $ctx = []; $rep = [];
    if ($origine === 'campagne') {
        $cid = trim((string) ($b['campagneId'] ?? ''));
        if (!preg_match('/^[\w.-]{1,64}$/', $cid)) { throw new HttpError(422, 'Quelle campagne ?'); }
        $op = socOperationParId($cid);
        if ($op === null) { throw new HttpError(404, 'Campagne introuvable.'); }
        $ctx['campagneId'] = $cid;
        $ctx['campagne'] = ['nom' => (string) $op['name'], 'magasins' => array_values(array_map('strval', (array) ($op['shops'] ?? []))),
            'debut' => $op['start'] ?? null, 'fin' => $op['end'] ?? null];
    }
    // Ce que l'écran sait déjà n'est pas redemandé.
    $pour = trim((string) ($b['pour'] ?? ''));
    if ($pour !== '') {
        if (!isset(SOC_PUBAGENT_POUR[$pour])) { throw new HttpError(422, 'Pour qui ? un magasin, plusieurs, ou la marque.'); }
        $rep['pour'] = $pour;
    }
    $mags = array_values(array_unique(array_map('strval', (array) ($b['magasins'] ?? []))));
    if ($mags) {
        $connus = array_column(socPubAgentMagasins(($b['pour'] ?? '') === 'marque'), 'id');
        foreach ($mags as $id) { if (!in_array($id, $connus, true)) { throw new HttpError(422, 'Magasin sans compte publicitaire : ' . $id); } }
        $rep['magasins'] = $mags;
    }
    if (($rep['pour'] ?? '') === 'marque') { $rep['magasins'] = array_column(socPubAgentMagasins(true), 'id'); }

    $c = ['id' => bin2hex(random_bytes(12)), 'auteur' => socCmPubAuteur(), 'origine' => $origine, 'contexte' => $ctx, 'reponses' => $rep,
        'statut' => 'en_cours', 'ad_id' => null, 'cree_le' => socCmPubMaintenant(), 'maj_le' => socCmPubMaintenant()];
    socPubAgentEcrire($c);
    socLog(socUser(), 'Spécialiste marketing', 'Nouvelle campagne publicitaire (' . $origine . ')');
    return socPubAgentVue($c);
}

function socPubAgentRepondre(string $id, string $cle, mixed $valeur): array
{
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $c = socPubAgentLire($id, true);
        if ($c['statut'] !== 'en_cours') { throw new HttpError(409, 'Cette conversation est close.'); }
        $q = socPubAgentQuestion($c);
        if ($q === null) { throw new HttpError(409, 'Tout est déjà répondu.'); }
        if ($cle !== $q['cle']) { throw new HttpError(409, 'Cette question est déjà passée. La question en cours : « ' . $q['texte'] . ' »'); }
        $c['reponses'][$cle] = socPubAgentValeur($c, $q, $valeur);
        // « La marque » : tous les magasins, un ensemble chacun ; la question des magasins ne se pose pas.
        if ($cle === 'pour' && $c['reponses']['pour'] === 'marque') { $c['reponses']['magasins'] = array_column(socPubAgentMagasins(true), 'id'); }
        socPubAgentEcrire($c);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    return socPubAgentVue($c);
}

function socPubAgentAbandonner(string $id): array
{
    $c = socPubAgentLire($id);
    if ($c['statut'] !== 'en_cours') { throw new HttpError(409, 'Cette conversation est close.'); }
    $c['statut'] = 'abandonnee';
    socPubAgentEcrire($c);
    return socPubAgentVue($c);
}

function socPubAgentEnCours(): ?array
{
    $r = Db::row("SELECT * FROM mar_sa_pub_conversation WHERE auteur = ? AND statut = 'en_cours' ORDER BY maj_le DESC, cree_le DESC LIMIT 1", [socCmPubAuteur()]);
    return $r === null ? null : socPubAgentVue(socPubAgentLigne($r), true);
}

/** Ce qui est déjà répondu, en clair, pour la liste « Déjà répondu » de l'écran. */
function socPubAgentConnu(array $c): array
{
    $r = (array) $c['reponses'];
    $noms = array_column(socPubAgentMagasins(true), 'nom', 'id');
    $out = [];
    if (isset($r['pour'])) { $out[] = ['quoi' => 'Pour qui', 'dit' => SOC_PUBAGENT_POUR[$r['pour']] ?? (string) $r['pour']]; }
    if (!empty($r['magasins']) && ($r['pour'] ?? '') !== 'marque') {
        $out[] = ['quoi' => 'Magasins', 'dit' => implode(', ', array_map(static fn ($id) => $noms[$id] ?? $id, (array) $r['magasins']))];
    }
    if (isset($r['but'])) { $out[] = ['quoi' => 'Elle doit', 'dit' => SOC_PUBAGENT_BUTS[$r['but']]['titre'] ?? (string) $r['but']]; }
    if (isset($r['visuel'])) { $out[] = ['quoi' => 'Visuel', 'dit' => $r['visuel'] === 'etape4' ? 'Par le community manager (étape 4)' : 'Une publication déjà parue']; }
    if (isset($r['sujet'])) { $out[] = ['quoi' => 'Nom', 'dit' => (string) $r['sujet']]; }
    if (isset($r['quand'])) { $out[] = ['quoi' => 'Période', 'dit' => $r['quand']['debut'] . ' → ' . $r['quand']['fin'] . ' (' . $r['quand']['jours'] . ' jours)']; }
    if (isset($r['budget'])) { $out[] = ['quoi' => 'Budget', 'dit' => socPubAgentMontant((float) $r['budget'], socPubAgentCompte($c)['devise'])]; }
    return $out;
}

function socPubAgentVue(array $c, bool $reprise = false): array
{
    $q = socPubAgentQuestion($c);
    if ($q !== null && $reprise) { $q['texte'] = 'On reprend où on s’était arrêtés. ' . $q['texte']; }
    return ['id' => $c['id'], 'origine' => $c['origine'], 'statut' => $c['statut'], 'question' => $q, 'connu' => socPubAgentConnu($c),
        'reponses' => (object) $c['reponses'], 'adId' => $c['ad_id'], 'compte' => socPubAgentCompte($c),
        'contexte' => (object) array_filter(['campagneId' => $c['contexte']['campagneId'] ?? null], static fn ($x) => $x !== null),
        'creeLe' => substr($c['cree_le'], 0, 19), 'majLe' => substr($c['maj_le'], 0, 19)];
}

/* --- la campagne qui se dessine, puis créée en pause ---------------------------------------------- */

/** Le `spec` d'assistant que les réponses dessinent. Même forme que celui de l'écran : même chemin ensuite. */
function socPubAgentSpec(array $c): array
{
    $r = (array) $c['reponses'];
    $but = SOC_PUBAGENT_BUTS[$r['but'] ?? 'site'] ?? SOC_PUBAGENT_BUTS['site'];
    $marque = ($r['pour'] ?? '') === 'marque';
    $shops = array_values(array_map('strval', (array) ($r['magasins'] ?? [])));
    $nom = (string) ($r['sujet'] ?? 'Campagne');
    $quand = (array) ($r['quand'] ?? []);
    $post = ($r['visuel'] ?? '') !== '' && $r['visuel'] !== 'etape4' ? (string) $r['visuel'] : null;
    return [
        'name' => $nom, 'adName' => $nom, 'campaign' => (string) ($c['contexte']['campagneId'] ?? ''),
        'account' => $marque ? 'reseau' : 'boutique',
        'objective' => $but['objective'], 'but' => (string) ($r['but'] ?? 'site'), 'goal' => $but['goal'], 'dest' => $but['dest'], 'cta' => $but['cta'],
        'special' => [], 'budgetLevel' => 'adset', 'bid' => '', 'bidAmount' => 0, 'spendCap' => 0,
        // Choix de Sam du 01/01/2027 : l'agent crée EN PAUSE. Le siège réveille.
        'status' => 'PAUSED', 'adStatus' => 'PAUSED',
        'budgetType' => 'lifetime', 'amount' => (float) ($r['budget'] ?? 0),
        'start' => (string) ($quand['debut'] ?? date('Y-m-d', strtotime('+1 day'))), 'end' => (string) ($quand['fin'] ?? ''),
        'shops' => $shops, 'radius' => array_fill_keys($shops, 8),
        'ageMin' => 18, 'ageMax' => 65, 'gender' => 'all', 'interests' => [], 'platforms' => [], 'advantage' => false,
        // Bénéficiaire et payeur (DSA) : obligatoires pour diffuser dans l'UE. L'agent ne les invente pas — il reprend
        // ceux enregistrés dans Paramètres, comme le boost des posts (src/pubposts.php). Vides, les contrôles bloquent
        // la création et le disent.
        'dsaB' => (string) (socSetting('meta_dsa')['beneficiary'] ?? ''), 'dsaP' => (string) (socSetting('meta_dsa')['payor'] ?? ''),
        'crea' => $post !== null ? 'existing' : 'new', 'post' => $post,
        'message' => '', 'headline' => '', 'messageNl' => '', 'headlineNl' => '', 'description' => '',
        'lang' => 'shop', 'link' => '', 'urlTags' => '', 'leadForm' => '', 'pixel' => false, 'variants' => [],
        'lienMode' => $but['dest'] === 'WEBSITE' ? 'webshop' : '', 'utmAuto' => $but['dest'] === 'WEBSITE',
        'repartition' => 'ventes', 'parAgent' => 'MET-22',
    ];
}

/**
 * Crée la campagne, EN PAUSE. Elle passe d'abord les contrôles de l'assistant : si l'un d'eux bloque, rien n'est
 * créé et l'agent dit lequel. Sans visuel choisi, l'agent ne crée pas : il rend le `spec` pour l'étape 4, où le
 * community manager fait le visuel — le marketing ne décide pas à sa place de ce qui est montré.
 */
function socPubAgentCreer(string $id): array
{
    $c = socPubAgentLire($id);
    if ($c['statut'] !== 'en_cours') { throw new HttpError(409, 'Cette conversation est close.'); }
    if (socPubAgentQuestion($c) !== null) { throw new HttpError(409, 'Une question reste à répondre.'); }
    $spec = socPubAgentSpec($c);

    if ($spec['crea'] === 'new') {
        return ['aSuivre' => 'etape4', 'spec' => $spec, 'conversation' => socPubAgentVue($c),
            'message' => 'Le visuel, c’est le community manager : je vous ouvre l’étape 4 avec tout le reste déjà rempli.'];
    }

    $ctrl = socPubControles($spec);
    if (($ctrl['erreurs'] ?? 0) > 0) {
        $quoi = array_values(array_map(static fn ($x) => (string) ($x['texte'] ?? $x['titre'] ?? ''),
            array_filter((array) $ctrl['controles'], static fn ($x) => ($x['niveau'] ?? '') === 'erreur')));
        return ['aSuivre' => 'controles', 'spec' => $spec, 'controles' => $ctrl, 'conversation' => socPubAgentVue($c),
            'message' => 'Je ne crée pas : ' . implode(' · ', $quoi)];
    }

    $adId = 'a' . (int) round(microtime(true) * 1000);
    $ad = ['id' => $adId, 'name' => $spec['adName'], 'campaign' => $spec['campaign'] !== '' ? $spec['campaign'] : null,
        'objective' => SOC_PUBAGENT_BUTS[$spec['but']]['titre'], 'metaObjective' => $spec['objective'],
        'shops' => $spec['shops'], 'scope' => $spec['account'] === 'reseau' ? 'reseau' : 'boutique',
        'budgetType' => 'total', 'budget' => $spec['amount'], 'cap' => 0, 'spent' => 0,
        'start' => $spec['start'], 'end' => $spec['end'], 'status' => 'En pause', 'radius' => 8,
        'post' => $spec['post'], 'leadForm' => null, 'dark' => false, 'variants' => 1,
        'devise' => socPubAgentCompte($c)['devise'], 'origin' => 'agent', 'spec' => $spec];
    // socAdCreate (src/ads.php) fait les quatre objets chez Meta ; `PAUSED` y est déjà le défaut.
    socStateSave(['changes' => ['ads' => ['upsert' => [$ad]]]]);

    $c['ad_id'] = $adId;
    $c['statut'] = 'creee';
    socPubAgentEcrire($c);
    socLog(socUser(), 'Spécialiste marketing', 'Campagne « ' . $spec['adName'] . ' » créée en pause (' . $adId . ')');
    $cree = socItem('ads', $adId);
    return ['adId' => $adId, 'statut' => 'PAUSED', 'spec' => $spec, 'conversation' => socPubAgentVue($c),
        'pub' => $cree, 'message' => 'C’est créé, en pause. Rien ne diffuse tant que vous ne la réveillez pas.'];
}
