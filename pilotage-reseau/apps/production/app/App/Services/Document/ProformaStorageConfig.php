<?php
declare(strict_types=1);

namespace App\Services\Document;

/**
 * [446] Stockage S3 des proformas envoyées aux boutiques (Bin/worker_outbox.php : proforma.upload, puis proforma.notify
 * vers la boutique avec le bucket et la clé). Clés : .env (AWS_*) s'il les porte, sinon la table commune des clés de l'ERP
 * (erp_cles, portail « commun » ou « pil » : aws_access_key_id, aws_secret_access_key, aws_s3_bucket, aws_region).
 * Rien n'est écrit dans le code ni dans le dépôt ; aucune valeur n'est journalisée.
 */
final class ProformaStorageConfig
{
    public const KEYS = ['key' => 'aws_access_key_id', 'secret' => 'aws_secret_access_key', 'bucket' => 'aws_s3_bucket', 'region' => 'aws_region'];
    private const ENV = ['key' => 'AWS_ACCESS_KEY_ID', 'secret' => 'AWS_SECRET_ACCESS_KEY', 'bucket' => 'AWS_S3_BUCKET', 'region' => 'AWS_REGION'];

    /**
     * @return array{key: string, secret: string, bucket: string, region: string, source: string}|null null = clés absentes
     *         (les proformas attendent dans la file, sans erreur ni tentative perdue)
     */
    public static function resolve(?\PDO $pdo, array $env = []): ?array
    {
        $env = $env ?: $_ENV;
        $fromEnv = [];
        foreach (self::ENV as $k => $name) $fromEnv[$k] = trim((string) ($env[$name] ?? getenv($name) ?: ''));
        if ($fromEnv['key'] !== '' && $fromEnv['secret'] !== '' && $fromEnv['bucket'] !== '') {
            return array_merge($fromEnv, ['source' => 'env', 'region' => $fromEnv['region'] ?: 'eu-north-1']);
        }
        if ($pdo === null) return null;
        try {
            $st = $pdo->prepare("SELECT cle, valeur FROM erp_cles WHERE cle IN ('" . implode("','", self::KEYS) . "') AND portail IN ('commun', 'pil')
                ORDER BY portail = 'pil' DESC");
            $st->execute();
            $rows = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) $rows[$r['cle']] ??= trim((string) $r['valeur']);
        } catch (\Throwable) {
            return null; // pas de table erp_cles dans cette base
        }
        $c = [];
        foreach (self::KEYS as $k => $cle) $c[$k] = $rows[$cle] ?? '';
        if ($c['key'] === '' || $c['secret'] === '' || $c['bucket'] === '') return null;
        return array_merge($c, ['source' => 'erp_cles', 'region' => $c['region'] ?: ($fromEnv['region'] ?: 'eu-north-1')]);
    }
}
