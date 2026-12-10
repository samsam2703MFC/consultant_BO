<?php
declare(strict_types=1);

/**
 * ElevenLabs Scribe — la transcription d'un enregistrement (10/12/2026, lot 3 des visites, rapport automatique ;
 * conception docs/superpowers/specs/2026-12-09-visites-types-controles-rapport-design.md §5.3).
 *
 * Écrit d'après `tr_el_transcrire` (trooper/src/voix.php), sans rien lier à trooper/ : Troop est un socle séparé.
 *
 *   - `POST {elevenlabsUrl}/v1/speech-to-text`, en-tête `xi-api-key` (la clé : erpCle('elevenlabs_api_key'), rien
 *     d'autre) ; `model_id` scribe_v2, `diarize` (les locuteurs), `tag_audio_events` false, **pas de `language_code`** :
 *     Scribe détecte la langue (une visite à Halle peut se tenir en néerlandais, ou mêler les deux).
 *   - Les mots-clés (`keyterms`, répétés) : 2 à 50 caractères chacun, 10 000 caractères au plus en tout ; un 400 qui parle
 *     de mots-clés fait un second essai avec la moitié.
 *   - Le corps multipart est écrit à la main (un champ répété ne passe pas par un tableau PHP), dans un fichier
 *     temporaire lu par morceaux : l'enregistrement d'une visite pèse des dizaines de Mo.
 *
 * Le banc remplace l'appel par `ElevenLabs::$transport`. Une erreur lève `ElevenLabsErreur`, dont le message ne porte
 * jamais la clé.
 */

final class ElevenLabsErreur extends RuntimeException {}

final class ElevenLabs
{
    /** Le modèle de Scribe. */
    public const MODELE = 'scribe_v2';
    /** L'adresse de l'API sans le réglage `elevenlabsUrl`. */
    public const URL = 'https://api.elevenlabs.io';

    /**
     * L'envoi, remplaçable par le banc : fn(string $url, array $champs, string $fichier, string $mime): array{0:int,1:array}
     * — le code HTTP et la réponse lue (JSON). `$champs` : nom => valeur, ou nom => liste de valeurs (champ répété).
     */
    public static ?Closure $transport = null;

    /** L'adresse de l'API : le réglage `elevenlabsUrl`, sinon celle d'ElevenLabs. */
    public static function url(): string
    {
        $u = function_exists('setting') ? setting('elevenlabsUrl', null) : null;
        return is_string($u) && trim($u) !== '' ? rtrim(trim($u), '/') : self::URL;
    }

    /** Les mots-clés acceptés par Scribe : 2 à 50 caractères chacun, sans doublon, 10 000 caractères au plus en tout. */
    public static function mots(array $mots): array
    {
        $out = []; $total = 0;
        foreach ($mots as $m) {
            if (!is_string($m)) { continue; }
            $m = trim((string) preg_replace('/\s+/u', ' ', $m));
            $n = mb_strlen($m);
            if ($n < 2 || $n > 50 || isset($out[$m])) { continue; }
            if ($total + $n > 10000) { break; }
            $out[$m] = true; $total += $n;
        }
        return array_keys($out);
    }

    /**
     * Transcrit un fichier son. Rend {texte, langue, duree (s, la fin du dernier mot), mots: [{texte, debut, fin,
     * locuteur}]} — les seuls mots (ni espaces ni événements sonores). Lève ElevenLabsErreur.
     */
    public static function transcrire(string $fichier, string $mime, array $mots, int $delai = 900): array
    {
        if (!is_file($fichier) || (int) filesize($fichier) === 0) { throw new ElevenLabsErreur('enregistrement vide ou introuvable'); }
        $mots = self::mots($mots);
        $champs = ['model_id' => self::MODELE, 'diarize' => 'true', 'tag_audio_events' => 'false', 'keyterms' => $mots];
        $envoi = self::$transport ?? static fn (string $u, array $c, string $f, string $m): array => self::envoyer($u, $c, $f, $m, $delai);
        [$code, $j] = $envoi(self::url() . '/v1/speech-to-text', $champs, $fichier, $mime);
        // Trop de mots-clés, ou un mot refusé : un second essai avec la moitié.
        if ($code === 400 && count($mots) > 1 && preg_match('/key\s*(word|term)/i', (string) json_encode($j)) === 1) {
            $champs['keyterms'] = array_slice($mots, 0, intdiv(count($mots), 2));
            [$code, $j] = $envoi(self::url() . '/v1/speech-to-text', $champs, $fichier, $mime);
        }
        if ($code !== 200 || !is_array($j) || !isset($j['text'])) {
            $msg = '';
            if (is_array($j)) {
                $d = $j['detail'] ?? $j['message'] ?? '';
                $msg = is_array($d) ? (string) ($d['message'] ?? '') : (string) $d;
            }
            throw new ElevenLabsErreur('Scribe : HTTP ' . $code . ($msg !== '' ? ' — ' . mb_substr($msg, 0, 300) : ''), $code);
        }
        $out = []; $fin = 0.0;
        foreach (is_array($j['words'] ?? null) ? $j['words'] : [] as $w) {
            if (!is_array($w) || ($w['type'] ?? 'word') !== 'word') { continue; }
            $t = trim((string) ($w['text'] ?? ''));
            if ($t === '') { continue; }
            $mot = ['texte' => $t, 'debut' => (float) ($w['start'] ?? 0), 'fin' => (float) ($w['end'] ?? 0), 'locuteur' => (string) ($w['speaker_id'] ?? 'speaker_0')];
            $fin = max($fin, $mot['fin']);
            $out[] = $mot;
        }
        return ['texte' => trim((string) $j['text']), 'langue' => (string) ($j['language_code'] ?? ''), 'duree' => $fin, 'mots' => $out];
    }

    /** L'envoi réel : le corps multipart écrit dans un fichier temporaire, lu par curl par morceaux. */
    private static function envoyer(string $url, array $champs, string $fichier, string $mime, int $delai): array
    {
        $cle = function_exists('erpCle') ? trim(erpCle('elevenlabs_api_key')) : '';
        if ($cle === '') { throw new ElevenLabsErreur('aucune clé ElevenLabs (erp_cles : elevenlabs_api_key)'); }
        $b = '----cockpit' . bin2hex(random_bytes(12));
        $corps = tmpfile();
        $src = @fopen($fichier, 'rb');
        if ($corps === false || $src === false) { throw new ElevenLabsErreur('enregistrement illisible'); }
        try {
            foreach ($champs as $nom => $valeurs) {
                foreach (is_array($valeurs) ? $valeurs : [$valeurs] as $v) {
                    fwrite($corps, "--$b\r\nContent-Disposition: form-data; name=\"$nom\"\r\n\r\n" . str_replace(["\r", "\n"], ' ', (string) $v) . "\r\n");
                }
            }
            $ext = (string) (pathinfo($fichier, PATHINFO_EXTENSION) ?: 'webm');
            fwrite($corps, "--$b\r\nContent-Disposition: form-data; name=\"file\"; filename=\"visite.$ext\"\r\nContent-Type: $mime\r\n\r\n");
            stream_copy_to_stream($src, $corps);
            fwrite($corps, "\r\n--$b--\r\n");
            $taille = (int) ftell($corps);
            rewind($corps);
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $delai, CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_READFUNCTION => static fn ($ch, $fd, int $n): string => (string) fread($corps, $n),
                CURLOPT_HTTPHEADER => ['xi-api-key: ' . $cle, 'Accept: application/json', 'Content-Type: multipart/form-data; boundary=' . $b,
                    'Content-Length: ' . $taille, 'Expect:']]);
            $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
        } finally {
            fclose($src); fclose($corps);
        }
        if ($r === false) { throw new ElevenLabsErreur('ElevenLabs injoignable : ' . str_replace($cle, '…', $err)); }
        $j = json_decode((string) $r, true);
        if (is_array($j)) { $j = json_decode(str_replace($cle, '…', (string) json_encode($j)), true); }
        return [$code, is_array($j) ? $j : ['detail' => mb_substr(str_replace($cle, '…', (string) $r), 0, 300)]];
    }
}
