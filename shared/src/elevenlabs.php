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
 *   - Le corps multipart est écrit à la main (un champ répété ne passe pas par un tableau PHP) et envoyé en flux : le
 *     son est lu à sa place, par morceaux, jamais copié ailleurs (l'enregistrement d'une visite pèse des dizaines de Mo,
 *     et l'audio ne reste pas sur le serveur après usage) ; `Content-Length` seul, jamais avec `Transfer-Encoding`.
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

    /**
     * Le corps multipart autour du son : [ce qui le précède, ce qui le suit]. Les champs d'abord (un champ répété par
     * valeur), puis `file`. Le son lui-même n'est jamais copié : il est lu à sa place (ElevenLabs::lecteur).
     */
    public static function enveloppe(array $champs, string $fichier, string $mime, string $b): array
    {
        $avant = '';
        foreach ($champs as $nom => $valeurs) {
            foreach (is_array($valeurs) ? $valeurs : [$valeurs] as $v) {
                $avant .= "--$b\r\nContent-Disposition: form-data; name=\"$nom\"\r\n\r\n" . str_replace(["\r", "\n"], ' ', (string) $v) . "\r\n";
            }
        }
        $ext = (string) (pathinfo($fichier, PATHINFO_EXTENSION) ?: 'webm');
        $avant .= "--$b\r\nContent-Disposition: form-data; name=\"file\"; filename=\"visite.$ext\"\r\nContent-Type: $mime\r\n\r\n";
        return [$avant, "\r\n--$b--\r\n"];
    }

    /**
     * Ce que curl lit, morceau par morceau : `$avant`, puis le son lu dans `$src` à sa place, puis `$apres` ; '' à la fin.
     * Rien n'est écrit nulle part (10/12/2026 : le corps entier n'est plus copié dans /tmp, d'où un PHP tué ne l'effaçait pas).
     */
    public static function lecteur(string $avant, $src, string $apres): Closure
    {
        $etape = 0; $pos = 0;
        return static function (int $n) use (&$etape, &$pos, $avant, $src, $apres): string {
            while ($etape < 3) {
                if ($etape === 1) {
                    $m = feof($src) ? '' : (string) fread($src, $n);
                    if ($m !== '') { return $m; }
                    $etape = 2; $pos = 0; continue;
                }
                $t = $etape === 0 ? $avant : $apres;
                if ($pos < strlen($t)) { $m = substr($t, $pos, $n); $pos += strlen($m); return $m; }
                $etape++; $pos = 0;
            }
            return '';
        };
    }

    /**
     * L'envoi réel, en flux : le son est lu à sa place par morceaux, sans copie. Une longueur connue (CURLOPT_INFILESIZE,
     * la requête en POST) : curl envoie `Content-Length` seul, jamais `Transfer-Encoding: chunked` avec (RFC 9112).
     */
    private static function envoyer(string $url, array $champs, string $fichier, string $mime, int $delai): array
    {
        $cle = function_exists('erpCle') ? trim(erpCle('elevenlabs_api_key')) : '';
        if ($cle === '') { throw new ElevenLabsErreur('aucune clé ElevenLabs (erp_cles : elevenlabs_api_key)'); }
        $b = '----cockpit' . bin2hex(random_bytes(12));
        [$avant, $apres] = self::enveloppe($champs, $fichier, $mime, $b);
        $src = @fopen($fichier, 'rb');
        if ($src === false) { throw new ElevenLabsErreur('enregistrement illisible'); }
        try {
            $lire = self::lecteur($avant, $src, $apres);
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_UPLOAD => true, CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_INFILESIZE => strlen($avant) + (int) filesize($fichier) + strlen($apres),
                CURLOPT_READFUNCTION => static fn ($ch, $fd, int $n): string => $lire($n),
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $delai, CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_HTTPHEADER => ['xi-api-key: ' . $cle, 'Accept: application/json', 'Content-Type: multipart/form-data; boundary=' . $b, 'Expect:']]);
            $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
        } finally {
            fclose($src);
        }
        if ($r === false) { throw new ElevenLabsErreur('ElevenLabs injoignable : ' . str_replace($cle, '…', $err)); }
        $j = json_decode((string) $r, true);
        if (is_array($j)) { $j = json_decode(str_replace($cle, '…', (string) json_encode($j)), true); }
        return [$code, is_array($j) ? $j : ['detail' => mb_substr(str_replace($cle, '…', (string) $r), 0, 300)]];
    }
}
