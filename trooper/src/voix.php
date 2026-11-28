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
    if ($cle === '') throw new TrRefusApi('aucune clé ElevenLabs : roue → Voix', 401, 'cle');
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
function tr_el_dire(string $texte, string $mode = 'parle'): array {
    $texte = trim(mb_substr($texte, 0, 2500));
    if ($texte === '') throw new InvalidArgumentException('rien à dire');
    $voix = tr_el_voix_choisie();
    if ($voix === '') throw new TrRefusApi('aucune voix ElevenLabs choisie : roue → Voix', 400, 'voix');
    $vs = (TR_EL_MODES[$mode] ?? TR_EL_MODES['parle']) + ['use_speaker_boost' => true];
    [$code, $j, $brut] = tr_elevenlabs('POST', '/v1/text-to-speech/' . rawurlencode($voix) . '/with-timestamps',
        ['text' => $texte, 'model_id' => (string) tr_reglage('voix.elevenlabs_modele', TR_EL_MODELE_DEFAUT), 'voice_settings' => $vs],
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
function tr_ecoute_mots(): array {
    $plus = preg_split('/[,;\n]+/u', (string) tr_reglage('ecoute.mots', '')) ?: [];
    $out = [];
    foreach (array_merge(TR_ECOUTE_MOTS, $plus) as $m) {
        $m = trim($m);
        if ($m !== '' && mb_strlen($m) <= 50 && !in_array($m, $out, true)) $out[] = $m;
    }
    return array_slice($out, 0, 100);
}

/**
 * La dictée par ElevenLabs Scribe (28/11/2026, Sam : « comment améliorer le speech to text ? ») : l'enregistrement du
 * téléphone part ici, Scribe v2 le transcrit en français avec la liste de mots de la maison (testé : « Troop » au
 * lieu de « troupe »). Rend ['texte' => …]. Corps multipart écrit à la main (PHP 8.1, mots répétés).
 */
function tr_el_transcrire(string $audio, string $mime): array {
    if (strlen($audio) < 1000) throw new TrRefusApi('enregistrement vide ou trop court', 400, 'ecoute');
    [$cle] = tr_cle_elevenlabs();
    if ($cle === '') throw new TrRefusApi('aucune clé ElevenLabs : roue → Clé API', 401, 'cle');
    $mime = strtolower(trim((string) preg_replace('/;.*/', '', $mime))) ?: 'audio/webm';
    if (!preg_match('#^(audio|video)/[a-z0-9.+-]+$#', $mime)) $mime = 'audio/webm';
    $ext = str_contains($mime, 'mp4') || str_contains($mime, 'm4a') || str_contains($mime, 'aac') ? 'm4a' : (str_contains($mime, 'ogg') ? 'ogg' : (str_contains($mime, 'mpeg') ? 'mp3' : (str_contains($mime, 'wav') ? 'wav' : 'webm')));
    $b = '----troop' . bin2hex(random_bytes(12));
    $champ = fn(string $n, string $v) => "--$b\r\nContent-Disposition: form-data; name=\"$n\"\r\n\r\n$v\r\n";
    $corps = $champ('model_id', (string) tr_reglage('ecoute.modele', 'scribe_v2')) . $champ('language_code', 'fra') . $champ('tag_audio_events', 'false');
    foreach (tr_ecoute_mots() as $m) $corps .= $champ('keyterms', $m);
    $corps .= "--$b\r\nContent-Disposition: form-data; name=\"file\"; filename=\"dictee.$ext\"\r\nContent-Type: $mime\r\n\r\n" . $audio . "\r\n--$b--\r\n";
    $ch = curl_init(tr_el_url() . '/v1/speech-to-text');
    curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corps, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['xi-api-key: ' . $cle, 'Accept: application/json', 'Content-Type: multipart/form-data; boundary=' . $b]]);
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new TrRefusApi('ElevenLabs injoignable : ' . $err, 0, 'reseau');
    $j = json_decode((string) $r, true);
    if ($code !== 200 || !is_array($j) || !isset($j['text'])) {
        $msg = is_array($j) ? (string) (is_array($j['detail'] ?? null) ? ($j['detail']['message'] ?? '') : ($j['detail'] ?? $j['message'] ?? '')) : '';
        throw new TrRefusApi('Scribe : HTTP ' . $code . ($msg !== '' ? ' — ' . tr_sans_secret($msg) : ''), $code ?: 502, 'ecoute');
    }
    return ['texte' => trim((string) $j['text'])];
}
