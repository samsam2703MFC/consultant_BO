<?php

declare(strict_types=1);

namespace Marketing\Controller;

use Marketing\Service\MediaTfbService;
use Marketing\Support\Envelope;
use Marketing\Support\Request;

/**
 * Le lien stable d'un fichier de la médiathèque (10/12/2026, étape 1 du versement dans TF Buddy).
 *
 * `GET /api/v1/public/marketing/media-files/{sha256}?variant=original|web|thumbnail` répond `302`
 * vers le fichier : un lien signé de TF Buddy quand le fichier y a été versé (ses liens ne valent
 * que 15 minutes : un catalogue, une affiche ou un écran ne peuvent pas les garder), sinon le
 * fichier du serveur. Ce lien-ci ne change jamais : c'est lui que les écrans garderont à l'étape 2.
 * Un média recopié de TF Buddy (étape 2, 11/12/2026) n'a pas de fichier ici : le lien sert alors son
 * fichier lui-même (200), lu chez TF Buddy, ou 503 si TF Buddy ne le donne pas.
 *
 * @public Sans authentification, comme les fichiers qu'il remplace (servis tels quels sous
 *         `/uploads/media/`) : une image d'un post publié, d'un catalogue imprimé ou d'un écran
 *         de magasin est lue sans session. L'empreinte SHA-256 du fichier sert de clé : on ne la
 *         devine pas, et elle ne dit rien d'autre que le fichier lui-même.
 */
final class MediaFileController
{
    public function __construct(private readonly MediaTfbService $service = new MediaTfbService())
    {
    }

    public function show(Request $request): array
    {
        $sha = strtolower((string) $request->param('hash'));
        $variant = $request->queryString('variant') ?? 'original';
        if (!in_array($variant, MediaTfbService::VARIANTS, true)) {
            return Envelope::error('VALIDATION_FAILED', 'Variante inconnue.', 422, [
                ['field' => 'variant', 'message' => 'Attendu : ' . implode(', ', MediaTfbService::VARIANTS) . '.'],
            ]);
        }
        $served = preg_match('/^[0-9a-f]{64}$/', $sha) === 1 ? $this->service->serve($sha, $variant) : ['kind' => 'missing'];

        return match ($served['kind']) {
            'missing'     => Envelope::error('RESOURCE_NOT_FOUND', 'Fichier inconnu.', 404),
            'unavailable' => Envelope::error('DEPENDENCY_UNAVAILABLE', 'La médiathèque de TF Buddy ne répond pas pour ce fichier.', 503),
            'redirect'    => [
                'status'  => 302,
                'headers' => [
                    'Location: ' . $served['location'],
                    // Le lien signé change : une minute de cache au plus, et jamais partagé.
                    'Cache-Control: private, max-age=60',
                    'Referrer-Policy: no-referrer',
                ],
                'body'    => null,
            ],
            // Un média recopié de TF Buddy : son fichier, servi d'ici (une heure de cache dans le navigateur).
            default       => [
                'status'  => 200,
                'headers' => [
                    'Content-Type: ' . $served['type'],
                    'Content-Length: ' . strlen($served['bytes']),
                    'Cache-Control: private, max-age=3600',
                    'X-Content-Type-Options: nosniff',
                ],
                'body'    => null,
                'raw'     => $served['bytes'],
            ],
        };
    }
}
