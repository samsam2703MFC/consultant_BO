<?php
// ============================================================================
//  Trooper — la voix ElevenLabs (28/11/2026, Sam : « est-ce qu'on peut avoir de
//  meilleurs modèles vocaux ? » → ElevenLabs).
//
//  Le texte part du serveur (la clé ne va jamais au téléphone), avec le minutage
//  de chaque caractère (« with-timestamps ») : la page cale la bouche du robot
//  dessus et ajoute l'effet robot de dessin animé (Web Audio). Sans clé ou en
//  panne, la page reprend la voix du navigateur.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_EL_URL = 'https://api.elevenlabs.io';
const TR_EL_MODELE_DEFAUT = 'eleven_flash_v2_5';   // 28/11/2026 : Flash, deux fois plus rapide (mesuré : 0,3 s contre 0,6 s)

function tr_el_url(): string { return rtrim((string) (getenv('TROOPER_ELEVENLABS_URL') ?: TR_EL_URL), '/'); }

/** [clé, d'où elle vient] : la roue de Troop, puis erp_cles (`elevenlabs_api_key`), puis ELEVENLABS_API_KEY. */
function tr_cle_elevenlabs(): array {
    $v = trim((string) tr_reglage('voix.elevenlabs_cle', ''));
    if ($v !== '') return [$v, 'réglage de Troop'];
    if (tr_cockpit()) {
        $v = trim(erpCle('elevenlabs_api_key'));
        if ($v !== '') return [$v, 'erp_cles (elevenlabs_api_key)'];
    }
    $v = trim((string) getenv('ELEVENLABS_API_KEY'));
    return $v !== '' ? [$v, 'variable ELEVENLABS_API_KEY'] : ['', ''];
}

/** Un appel à ElevenLabs : [code HTTP, JSON décodé ou null, corps brut]. */
function tr_elevenlabs(string $methode, string $chemin, ?array $corps = null, array $query = []): array {
    [$cle] = tr_cle_elevenlabs();
    if ($cle === '') throw new TrRefusApi('aucune clé ElevenLabs : Réglages de Troop → Voix', 401, 'cle');
    $ch = curl_init(tr_el_url() . $chemin . ($query ? '?' . http_build_query($query) : ''));
    $h = ['xi-api-key: ' . $cle, 'Accept: application/json'];
    if ($corps !== null) $h[] = 'Content-Type: application/json';
    curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 10]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE));
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new TrRefusApi('ElevenLabs injoignable : ' . $err, 0, 'reseau');
    return [$code, json_decode((string) $r, true), (string) $r];
}

/** Le ton de chaque volume : plus il monte, plus la voix est expressive et moins elle est stable. */
const TR_EL_MODES = [
    'chuchote' => ['stability' => 0.65, 'similarity_boost' => 0.8, 'style' => 0.10],
    'parle'    => ['stability' => 0.45, 'similarity_boost' => 0.8, 'style' => 0.35],
    'crie'     => ['stability' => 0.30, 'similarity_boost' => 0.8, 'style' => 0.65],
    'hurle'    => ['stability' => 0.22, 'similarity_boost' => 0.8, 'style' => 0.85],
];

/** Dit un texte : ['audio' => base64 (mp3), 'alignement' => {characters, character_start_times_seconds, …}]. */
function tr_el_dire(string $texte, string $mode = 'parle', ?string $langue = 'fr-FR'): array {
    $texte = trim(mb_substr($texte, 0, 2500));
    if ($texte === '') throw new InvalidArgumentException('rien à dire');
    $voix = tr_el_voix_choisie();
    if ($voix === '') throw new TrRefusApi('aucune voix ElevenLabs choisie : Réglages de Troop → Voix', 400, 'voix');
    $vs = (TR_EL_MODES[$mode] ?? TR_EL_MODES['parle']) + ['use_speaker_boost' => true];
    // La langue (02/01/2027) : le modèle Flash est multilingue, la voix ne change pas — on lui dit juste dans
    // quelle langue lire (sans quoi un texte polonais se lit avec les règles du français). Le drapeau de la page ne
    // vaut QUE pour la page : les agents des magasins (src/boutiques.php) gardent le français, défaut de $langue.
    [$code, $j, $brut] = tr_elevenlabs('POST', '/v1/text-to-speech/' . rawurlencode($voix) . '/with-timestamps',
        ['text' => $texte, 'model_id' => (string) tr_reglage('voix.elevenlabs_modele', TR_EL_MODELE_DEFAUT), 'voice_settings' => $vs,
         'language_code' => substr(tr_langue($langue), 0, 2)],
        ['output_format' => 'mp3_44100_128']);
    if ($code !== 200 || !is_array($j) || empty($j['audio_base64'])) {
        $msg = is_array($j) ? (string) ($j['detail']['message'] ?? $j['detail'] ?? $j['message'] ?? '') : '';
        throw new TrRefusApi('ElevenLabs : HTTP ' . $code . ($msg !== '' ? ' — ' . tr_sans_secret(is_string($msg) ? $msg : json_encode($msg)) : ''), $code, 'voix');
    }
    return ['audio' => (string) $j['audio_base64'], 'alignement' => $j['alignment'] ?? $j['normalized_alignment'] ?? null];
}

/** Les voix du compte (pour la roue). */
function tr_el_voix(): array {
    [$code, $j] = tr_elevenlabs('GET', '/v1/voices');
    if ($code !== 200 || !is_array($j)) throw new TrRefusApi('ElevenLabs : HTTP ' . $code, $code, 'voix');
    $out = [];
    foreach ((array) ($j['voices'] ?? []) as $v) {
        $l = (array) ($v['labels'] ?? []);
        $out[] = ['id' => (string) $v['voice_id'], 'nom' => (string) $v['name'], 'categorie' => (string) ($v['category'] ?? ''),
            'details' => trim(implode(', ', array_filter([$l['gender'] ?? '', $l['accent'] ?? '', $l['age'] ?? '', $l['description'] ?? $l['descriptive'] ?? '']))) ];
    }
    return $out;
}

/**
 * La voix de Troop, choisie d'office si la clé est là et qu'aucune voix ne l'est encore (28/11/2026, Sam : « mettre
 * ElevenLabs actif ») : une voix d'homme du compte, de préférence une voix « premade » (toujours disponible), sinon
 * la première. Un essai raté (clé refusée, réseau) n'est retenté qu'après 10 minutes. Rend l'id de la voix, ou ''.
 */
/** La voix par défaut de Troop (28/11/2026, Sam : « mets Siba comme voix par défaut ») : Siba, homme, parisien. */
const TR_EL_VOIX_DEFAUT = 'UkISSuKyxzas0T0C1LaL';

function tr_el_voix_choisie(): string {
    // Une seule fois : Siba remplace la voix choisie d'office jusque-là. Un choix fait ensuite dans la roue est gardé.
    if (tr_reglage('voix.defaut_pose', '') !== TR_EL_VOIX_DEFAUT) {
        tr_reglage_ecrire('voix.elevenlabs_voix', TR_EL_VOIX_DEFAUT);
        tr_reglage_ecrire('voix.defaut_pose', TR_EL_VOIX_DEFAUT);
        return TR_EL_VOIX_DEFAUT;
    }
    $v = (string) tr_reglage('voix.elevenlabs_voix', '');
    if ($v !== '') return $v;
    [$cle] = tr_cle_elevenlabs();
    if ($cle === '') return '';
    if (time() - (int) tr_reglage('voix.elevenlabs_essai', '0') < 600) return '';
    tr_reglage_ecrire('voix.elevenlabs_essai', (string) time());
    try { $voix = tr_el_voix(); } catch (Throwable $e) { error_log('trooper elevenlabs : ' . tr_sans_secret($e->getMessage())); return ''; }
    if (!$voix) return '';
    $note = function (array $x): int {
        $d = mb_strtolower($x['details']);
        return ($x['id'] === TR_EL_VOIX_DEFAUT ? 100 : 0) + (preg_match('/french|parisian|fran/', $d) ? 8 : 0)
             + (preg_match('/\bmale\b|homme/', $d) && !preg_match('/female|femme/', $d) ? 4 : 0)
             + ($x['categorie'] === 'premade' ? 2 : 0) + (preg_match('/deep|grave|middle/', $d) ? 1 : 0);
    };
    usort($voix, fn($a, $b) => $note($b) <=> $note($a));
    $id = (string) $voix[0]['id'];
    if (!preg_match('/^[A-Za-z0-9]{8,40}$/', $id)) return '';
    tr_reglage_ecrire('voix.elevenlabs_voix', $id);
    return $id;
}

/** Les mots que Scribe doit reconnaître : ceux de la maison, puis ceux de la roue (ecoute.mots, virgules ou lignes). */
const TR_ECOUTE_MOTS = ['Troop', 'Trooper', "L'Atelier by", 'franchisé', 'franchisés', 'franchiseur', 'SMSAPI', 'ElevenLabs', 'cockpit', 'back office', 'WSB'];
/** Le budget de Scribe : 5 000 jetons pour tous les mots (mesuré : 1 000 mots refusés, 300 acceptés sans ralentir).
 *  ~2,5 caractères par jeton : 10 000 caractères laissent de la marge. */
const TR_ECOUTE_BUDGET = 10000;

/**
 * Les mots que Scribe doit reconnaître, par priorité : ceux de la maison, ceux de la roue (ecoute.mots), puis ceux du
 * cockpit relus chaque jour (ecoute.mots_auto : magasins, franchisés, consultants, catégories, fournisseurs,
 * produits), jusqu'au budget. $budget : pour réessayer avec moins quand Scribe refuse.
 */
function tr_ecoute_mots(int $budget = TR_ECOUTE_BUDGET): array {
    $plus = preg_split('/[,;\n]+/u', (string) tr_reglage('ecoute.mots', '')) ?: [];
    $auto = json_decode((string) tr_reglage('ecoute.mots_auto', '[]'), true) ?: [];
    $out = []; $vus = []; $taille = 0;
    foreach (array_merge(TR_ECOUTE_MOTS, $plus, $auto) as $m) {
        $m = trim((string) preg_replace('/\s+/u', ' ', (string) $m));
        $k = mb_strtolower($m);
        if ($m === '' || mb_strlen($m) > 50 || mb_strlen($m) < 2 || isset($vus[$k])) continue;
        if ($taille + mb_strlen($m) + 1 > $budget) break;
        $vus[$k] = true; $out[] = $m; $taille += mb_strlen($m) + 1;
    }
    return $out;
}

/** Les sources du cockpit pour les mots de Scribe (28/11/2026, Sam : « rajoute tous les termes : noms de magasins,
 *  produits, catégories, franchisés, consultants, fournisseurs »). [famille, chemin, liste où chercher, champs]. */
const TR_ECOUTE_SOURCES = [
    ['magasins', '/stores', '', ['nom', 'zone']],
    ['franchisés', '/stores', '', ['fr']],
    ['consultants', '/consultants', '', ['nom']],
    ['catégories', '/produits/parametrage/liste', 'produits', ['cat'], ['rafraichir' => '1']],
    ['fournisseurs', '/fournisseurs', '', ['nom']],
    ['produits', '/produits/parametrage/liste', 'produits', ['nom'], ['rafraichir' => '1']],
];

/** Les valeurs des champs $champs dans une réponse JSON (en profondeur ; un élément « actif: false » est sauté). */
function tr_mots_extraire($j, array $champs): array {
    $out = [];
    $marcher = function ($n) use (&$marcher, &$out, $champs) {
        if (!is_array($n)) return;
        if (array_key_exists('actif', $n) && $n['actif'] === false) return;
        foreach ($n as $k => $v) {
            if (is_string($k) && in_array($k, $champs, true) && is_string($v) && trim($v) !== '') $out[] = trim($v);
            elseif (is_array($v)) $marcher($v);
        }
    };
    $marcher($j);
    return $out;
}

/**
 * Relit les mots du cockpit (worker « mots », une fois par jour, ou « Relire » dans la roue). Rend les comptes par
 * famille. Une source en panne n'empêche pas les autres ; les mots déjà connus restent si tout tombe.
 */
function tr_ecoute_mots_relire(): array {
    if (!tr_cockpit()) return [];
    tr_reglage_ecrire('ecoute.mots_auto_le', tr_maintenant());   // même en cas d'échec : pas de relance en boucle
    $cache = []; $mots = []; $comptes = []; $erreurs = []; $fiches = null;
    foreach (TR_ECOUTE_SOURCES as $src) {
        [$famille, $chemin, $liste, $champs] = $src;
        if (!array_key_exists($chemin, $cache)) {
            try {
                [$code, $corps] = tr_cockpit_api('GET', $chemin, $src[4] ?? [], null, 'cockpit', 300);   // la liste fraîche des produits : jusqu'à 2 min
                $cache[$chemin] = $code === 200 ? json_decode($corps, true) : null;
                if ($code !== 200) $erreurs[] = "$chemin : HTTP $code";
            } catch (Throwable $e) { $cache[$chemin] = null; $erreurs[] = "$chemin : " . $e->getMessage(); }
        }
        $j = $cache[$chemin];
        if (!is_array($j)) continue;
        if (isset($j['data']) && is_array($j['data'])) $j = $j['data'];
        if ($liste !== '') $j = $j[$liste] ?? [];
        // Le détail des produits (28/11/2026, « combien de produits il trouve ? ») : fiches lues, actives, noms distincts.
        if ($famille === 'produits' && is_array($j)) {
            $l = array_filter($j, 'is_array');
            $fiches = ['fiches' => count($l), 'actives' => count(array_filter($l, fn($x) => ($x['actif'] ?? true) !== false))];
        }
        $v = array_values(array_unique(tr_mots_extraire($j, $champs)));
        $comptes[$famille] = count($v);
        array_push($mots, ...$v);
    }
    if ($mots) tr_reglage_ecrire('ecoute.mots_auto', json_encode(array_values(array_unique($mots)), JSON_UNESCAPED_UNICODE));
    tr_reglage_ecrire('ecoute.mots_auto_compte', json_encode(['familles' => $comptes, 'erreurs' => $erreurs, 'gardes' => count(tr_ecoute_mots()), 'produits' => $fiches], JSON_UNESCAPED_UNICODE));
    return $comptes;
}

/** Relance la relecture en tâche de fond si elle a plus d'un jour (ou jamais faite). */
function tr_ecoute_mots_a_jour(bool $forcer = false): void {
    if (!tr_cockpit()) return;
    $le = (string) tr_reglage('ecoute.mots_auto_le', '');
    if (!$forcer && (getenv('TROOPER_SANS_SYNCHRO_AUTO') === '1' || ($le !== '' && strtotime($le) > time() - 86400))) return;
    tr_reglage_ecrire('ecoute.mots_auto_le', tr_maintenant());
    tr_lancer_tache('mots');
}

/**
 * La dictée par ElevenLabs Scribe (28/11/2026, Sam : « comment améliorer le speech to text ? ») : l'enregistrement du
 * téléphone part ici, Scribe v2 le transcrit avec la liste de mots de la maison (testé : « Troop » au lieu de
 * « troupe »). Rend ['texte' => …]. Corps multipart écrit à la main (PHP 8.1, mots répétés).
 * La LANGUE vient du drapeau de l'en-tête (02/01/2027, `TR_LANGUES`), plus `fra` en dur.
 */
function tr_el_transcrire(string $audio, string $mime, int $budget = TR_ECOUTE_BUDGET, ?string $langue = null): array {
    if (strlen($audio) < 1000) throw new TrRefusApi('enregistrement vide ou trop court', 400, 'ecoute');
    [$cle] = tr_cle_elevenlabs();
    if ($cle === '') throw new TrRefusApi('aucune clé ElevenLabs : Réglages de Troop → Clé API', 401, 'cle');
    $mime = strtolower(trim((string) preg_replace('/;.*/', '', $mime))) ?: 'audio/webm';
    if (!preg_match('#^(audio|video)/[a-z0-9.+-]+$#', $mime)) $mime = 'audio/webm';
    $ext = str_contains($mime, 'mp4') || str_contains($mime, 'm4a') || str_contains($mime, 'aac') ? 'm4a' : (str_contains($mime, 'ogg') ? 'ogg' : (str_contains($mime, 'mpeg') ? 'mp3' : (str_contains($mime, 'wav') ? 'wav' : 'webm')));
    $b = '----troop' . bin2hex(random_bytes(12));
    $champ = fn(string $n, string $v) => "--$b\r\nContent-Disposition: form-data; name=\"$n\"\r\n\r\n$v\r\n";
    $corps = $champ('model_id', (string) tr_reglage('ecoute.modele', 'scribe_v2')) . $champ('language_code', tr_langue_champ('scribe', $langue)) . $champ('tag_audio_events', 'false');
    foreach (tr_ecoute_mots($budget) as $m) $corps .= $champ('keyterms', $m);
    $corps .= "--$b\r\nContent-Disposition: form-data; name=\"file\"; filename=\"dictee.$ext\"\r\nContent-Type: $mime\r\n\r\n" . $audio . "\r\n--$b--\r\n";
    $ch = curl_init(tr_el_url() . '/v1/speech-to-text');
    curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corps, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['xi-api-key: ' . $cle, 'Accept: application/json', 'Content-Type: multipart/form-data; boundary=' . $b]]);
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new TrRefusApi('ElevenLabs injoignable : ' . $err, 0, 'reseau');
    $j = json_decode((string) $r, true);
    if ($code === 400 && $budget > 1000 && is_array($j) && str_contains(json_encode($j), 'keyword')) return tr_el_transcrire($audio, $mime, intdiv($budget, 2), $langue);
    if ($code !== 200 || !is_array($j) || !isset($j['text'])) {
        $msg = is_array($j) ? (string) (is_array($j['detail'] ?? null) ? ($j['detail']['message'] ?? '') : ($j['detail'] ?? $j['message'] ?? '')) : '';
        throw new TrRefusApi('Scribe : HTTP ' . $code . ($msg !== '' ? ' — ' . tr_sans_secret($msg) : ''), $code ?: 502, 'ecoute');
    }
    // La durée écoutée (payée à la minute, src/boutiques.php) : la fin du dernier mot de Scribe, sinon ≈ 32 kbit/s.
    $mots = is_array($j['words'] ?? null) ? $j['words'] : [];
    $fin = $mots ? (float) (end($mots)['end'] ?? 0) : 0.0;
    return ['texte' => trim((string) $j['text']), 'secondes' => round($fin > 0 ? $fin : strlen($audio) / 4000, 2)];
}

/* ------------------------------------------------------------------ La dictée relue par Claude */
/*
 * 02/01/2027, Sam : « la nouvelle version de claude transcrit bcp mieux que celle que j'ai sur trooper », puis
 * « rend le le plus fluide possible », « même fluidité que lorsque je dicte à Claude Code ».
 * L'API de Claude ne prend pas l'audio : ce qui vaut la dictée de l'appli, c'est Scribe qui ENTEND puis Claude qui
 * RELIT — ponctuation, hésitations retirées, nombres et montants en chiffres, noms de la maison. Jamais le sens,
 * jamais une réponse à la place du texte. Un seul appel court (Haiku, effort bas, sans réflexion) ; au moindre
 * doute (refus, dérive, panne, plafond du jour atteint) le texte brut part tel quel : la dictée ne s'arrête jamais
 * pour ça.
 */
const TR_DICTEE_MODELE = 'claude-haiku-5-5';
const TR_DICTEE_DELAI = 6;                // secondes, garde-fou : au-delà, le texte brut part
const TR_DICTEE_MOTS_MAX = 60;            // les mots de la maison envoyés à la relecture (les plus prioritaires)
/** Les tics de la parole : leur présence (ou un texte sans ponctuation finale) décide qu'il y a à relire. */
const TR_DICTEE_TICS = ['/\beuh+\b/iu', '/\bheu+\b/iu', '/\bbah\b/iu', '/\bben\b/iu', '/\bhein\b/iu', '/\bvoilà quoi\b/iu',
    '/\bdu coup\b/iu', '/\ben fait en fait\b/iu', '/\byyy\b/iu', '/\bno wait\b/iu', '/\bum+\b/iu', '/\ber+m?\b/iu'];

/** Vaut-il la peine d'appeler Claude ? Un « oui », un « fais-le » déjà propres partent sans attendre (fluidité). */
function tr_dictee_a_relire(string $t): bool {
    $t = trim($t);
    if (mb_strlen($t) < 18 || count(preg_split('/\s+/u', $t) ?: []) < 4) return false;   // trop court : rien à gagner
    foreach (TR_DICTEE_TICS as $re) if (preg_match($re, $t)) return true;
    if (!preg_match('/[.!?…]$/u', $t)) return true;                                      // pas de ponctuation finale
    if (preg_match('/\b(zéro|un|deux|trois|quatre|cinq|six|sept|huit|neuf|dix|onze|douze|quinze|vingt|trente|quarante|cinquante|soixante|cent|mille|nonante|septante|quatre-vingt)\b[\s-]+(euros?|cents?|pour ?cent|heures?|minutes?|jours?|kilos?|pièces?|cartons?)/iu', $t)) return true;
    if (mb_strlen($t) > 140 && substr_count($t, ',') + substr_count($t, '.') < 2) return true;   // un seul souffle
    return false;
}

/**
 * Relit le texte de Scribe. Rend ['texte' => …, 'relu' => bool, 'raison' => …] ; `texte` vaut TOUJOURS quelque chose
 * (le brut quand la relecture n'a pas eu lieu ou n'a pas convaincu).
 */
function tr_dictee_relire(string $brut, ?string $langue = null): array {
    $brut = trim($brut);
    $non = fn(string $r) => ['texte' => $brut, 'relu' => false, 'raison' => $r];
    if ($brut === '') return $non('vide');
    if ((string) tr_reglage('ecoute.relecture', '1') !== '1') return $non('coupée');
    if (!tr_dictee_a_relire($brut)) return $non('déjà propre');
    [$cle] = tr_cle_anthropic();
    if ($cle === '') return $non('aucune clé');
    if (tr_budget_niveau() >= 2) return $non('plafond du jour');

    $lg = tr_langue($langue);
    $mots = array_slice(tr_ecoute_mots(4000), 0, TR_DICTEE_MOTS_MAX);
    $sys = "Tu relis une DICTÉE. On t'a donné le texte brut d'un moteur de reconnaissance vocale : tu le rends propre, "
        . "rien de plus.\n"
        . "- Langue du texte : " . TR_LANGUES[$lg]['en_fr'] . ". Tu écris dans CETTE langue, jamais dans une autre.\n"
        . "- Tu remets la ponctuation, les majuscules et les accents ; tu retires les hésitations (euh, heu, bah, um) et "
        . "les mots répétés par accident.\n"
        . "- Les nombres, les montants, les heures et les pourcentages s'écrivent en chiffres (« sept euros nonante » → "
        . "« 7,90 € », « trente deux cartons » → « 32 cartons »).\n"
        . "- Tu corriges les noms propres de la maison quand ce qui est écrit leur ressemble à l'oreille"
        . ($mots ? " : " . implode(', ', $mots) . ".\n" : ".\n")
        . "- Tu ne changes RIEN d'autre : ni le sens, ni l'ordre, ni le ton, ni le tutoiement ; tu n'ajoutes aucun mot "
        . "qui n'a pas été dit, tu n'enlèves aucune demande, tu ne réponds pas, tu ne commentes pas, tu ne traduis pas.\n"
        . "- Tu rends UNIQUEMENT le texte relu, sans guillemets, sans préambule. Si tu ne comprends pas, tu rends le "
        . "texte tel qu'on te l'a donné.";
    $corps = ['model' => (string) tr_reglage('ecoute.relecture_modele', TR_DICTEE_MODELE),
        'max_tokens' => min(2000, (int) (mb_strlen($brut) / 2) + 200),
        'system' => $sys, 'thinking' => ['type' => 'disabled'], 'output_config' => ['effort' => 'low'],
        'messages' => [['role' => 'user', 'content' => $brut]]];
    try {
        [$code, $rep] = tr_http('POST', tr_api_url() . '/v1/messages',
            json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), tr_entetes($cle), TR_DICTEE_DELAI);
    } catch (Throwable $e) { error_log('trooper dictée : relecture injoignable — ' . tr_sans_secret($e->getMessage())); return $non('réseau'); }
    if ($code !== 200) { error_log('trooper dictée : relecture HTTP ' . $code); return $non('HTTP ' . $code); }
    $j = json_decode($rep, true);
    if (!is_array($j) || ($j['stop_reason'] ?? '') === 'refusal') return $non('refus');
    $t = '';
    foreach ((array) ($j['content'] ?? []) as $b) if (($b['type'] ?? '') === 'text') $t .= (string) ($b['text'] ?? '');
    $t = trim(preg_replace('/\s+/u', ' ', $t) ?? '');
    $t = trim($t, " \t\n\"«»");
    // Le garde-fou : une relecture qui s'allonge, se vide ou répond à la place du PDG n'est pas une relecture.
    if ($t === '' || mb_strlen($t) < mb_strlen($brut) * 0.5 || mb_strlen($t) > mb_strlen($brut) * 1.4 + 20) return $non('dérive');
    return ['texte' => $t, 'relu' => $t !== $brut, 'raison' => ''];
}
