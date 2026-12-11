<?php

declare(strict_types=1);

namespace Marketing\Support;

/**
 * Enveloppes de réponse.
 *
 * Les formes reprennent exactement celles du swagger TFBuddy, pour que les
 * clients existants n'aient pas à distinguer ce module du reste de l'ERP :
 *   • erreur    → { status: "error",   description, errors? }
 *   • création  → { status: "success", message, inserted_id }
 *   • mutation  → { status: "success", message }
 *   • lecture   → la donnée brute
 */
final class Response
{
    /** @param mixed $data */
    public static function data($data, int $status = 200): array
    {
        return ['status' => $status, 'body' => $data];
    }

    public static function created(string $message, int|string $insertedId): array
    {
        return self::data([
            'status'      => 'success',
            'message'     => $message,
            'inserted_id' => $insertedId,
        ], 201);
    }

    public static function mutated(string $message): array
    {
        return self::data(['status' => 'success', 'message' => $message]);
    }

    /** @param mixed $errors */
    public static function error(string $description, int $status = 400, $errors = null): array
    {
        $body = ['status' => 'error', 'description' => $description];
        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return self::data($body, $status);
    }

    public static function notFound(string $description = 'Ressource introuvable.'): array
    {
        return self::error($description, 404);
    }

    public static function forbidden(string $description = 'Périmètre non autorisé.'): array
    {
        return self::error($description, 403);
    }

    public static function unauthorized(string $description = 'Authentification requise.'): array
    {
        return self::error($description, 401);
    }

    /**
     * Écrit la réponse. Un corps `null` produit un 204 réellement vide —
     * le swagger signale que plusieurs routes de l'ERP émettent un corps sur un
     * 204 et que les clients ne doivent pas s'y fier ; ce module ne le fait pas.
     */
    public static function emit(array $response): void
    {
        // Ce que PHP a écrit avant la réponse (un avertissement affiché, public/index.php ouvre le tampon) : retiré de la
        // réponse, dit au journal. Devant le JSON, il le rendait illisible avec un 200 (10/12/2026).
        $avant = '';
        while (ob_get_level() > 0) {
            $avant = (string) ob_get_clean() . $avant;
        }
        if (trim($avant) !== '') {
            error_log('marketing : sortie inattendue avant la réponse, retirée : ' . mb_substr(trim($avant), 0, 300));
        }

        http_response_code($response['status']);

        // En-têtes posés par un contrôleur (le cookie de session, à la connexion).
        foreach ($response['headers'] ?? [] as $header) {
            header($header, false);
        }

        // Un fichier servi tel quel (le lien stable d'un média recopié de TF Buddy) : ses en-têtes sont déjà posés.
        if (isset($response['raw']) && is_string($response['raw'])) {
            echo $response['raw'];

            return;
        }

        if ($response['body'] === null) {
            return;
        }

        header('Content-Type: application/json; charset=utf-8');
        echo self::json($response['body']);
    }

    /**
     * Le corps en JSON. Un texte qui n'est pas de l'UTF-8 valable y entre avec le caractère de remplacement. Un corps
     * que le JSON ne sait pas écrire (un nombre infini ou NaN, une imbrication trop profonde) : json_encode rendait
     * false, et la réponse partait VIDE avec son 200 (« Réponse illisible du Marketing (HTTP 200) », 10/12/2026) ; il
     * devient une erreur 500 qui dit pourquoi, dans la forme de la route (l'enveloppe du standard ou l'ancienne).
     *
     * @param mixed $body
     */
    public static function json($body): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;
        $json = json_encode($body, $flags);
        if ($json !== false) {
            return $json;
        }
        $raison = json_last_error_msg();
        error_log('marketing : réponse impossible à écrire en JSON (' . $raison . ')');
        $message = 'La réponse du Marketing n\'a pas pu être écrite en JSON (' . $raison . ').';
        if (!headers_sent()) {
            http_response_code(500);
        }
        $erreur = is_array($body) && array_key_exists('success', $body)
            ? ['success' => false, 'error' => ['code' => 'INTERNAL_ERROR', 'message' => $message, 'details' => []], 'meta' => ['requestId' => Envelope::requestId()]]
            : ['status' => 'error', 'description' => $message];

        return (string) json_encode($erreur, $flags);
    }
}
