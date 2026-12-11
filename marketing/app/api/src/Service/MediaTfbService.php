<?php

declare(strict_types=1);

namespace Marketing\Service;

use Marketing\Repository\MediaRepository;
use Marketing\Repository\MediaTfbRepository;
use Marketing\Support\ErpClient;
use Marketing\Support\ImageStore;
use RuntimeException;
use Throwable;

/**
 * La médiathèque du Marketing versée dans celle de TF Buddy (10/12/2026, étape 1).
 *
 * Demande de Sam : « fais un export de la médiathèque de consultant vers celle-ci et ensuite
 * n'utilise que celle-ci ». Le contrat de TF Buddy (tag « Mediateka ») n'est écrit que dans sa
 * spécification de test (`test.tfbuddy.com/docs/openapi.json`) ; la route existe en production :
 *
 *   POST /api/v1/admin/media-library        multipart, sans `id` : `file`, `title` (≤ 100), `description`
 *                                           (≤ 300), `category` (≤ 48), `tag_ids[n]`, `profile` (JSON :
 *                                           category, subcategory, season, shop_id, product_id, valid_until,
 *                                           moments, usages, cutout, source), rendus `thumbnail`, `web`,
 *                                           `poster` (≤ 4 Mio) ; fichier ≤ 40 Mio. Rend `{data: {id, duplicate}}`.
 *   GET  /api/v1/admin/media-library        la liste, ses étiquettes (`tags {id, name}`) et ses catégories.
 *   POST /api/v1/admin/media-library/tags   `{name ≤ 48}` → `{data: {id}}`.
 *   GET  /api/v1/media-library/{id}/preview `?variant=thumbnail|web|poster|crop` → `{data: {url}}`, signé 15 min.
 *
 * Toutes demandent un jeton ; les routes `admin` demandent la portée réseau. Le compte est celui
 * du module (MAR_ERP_API_*) s'il est configuré, sinon le compte admin TFBuddy de Social (`ErpClient::network()` :
 * en production, au 10/12/2026, seul celui-ci l'est).
 *
 * Correspondance des champs (ce que TF Buddy ne sait pas recevoir est dit dans le compte rendu,
 * jamais perdu en silence) :
 *   nom → `title` ; catégorie et sous-catégorie → leur LIBELLÉ (le contrat dit « category label ») ;
 *   boutique → son identifiant dans l'ERP ; produit → celui de l'article du catalogue (`sku_ref`
 *   « erp-N »), sinon la première étiquette produit ; étiquettes libres → étiquettes de TF Buddy
 *   (créées si elles manquent) ; détourée → `cutout`.
 *   Saison, moments, usages et source → les CODES de TF Buddy (`TFB_SEASONS`, `TFB_MOMENTS`, `TFB_USAGES`,
 *   `TFB_SOURCE`), pas ceux du Marketing. Son contrat n'en donne aucune liste ; ces codes sont ceux des
 *   références de son studio (`GET …/studio/references`, lues à l'essai du 10/12/2026 : saisons `spring,
 *   summer, autumn, winter, christmas, easter`, moments `morning, midday, afternoon`, usages `screens, social,
 *   catalogue, webshop, print`) et la source `upload` que portent ses médias. Une valeur du Marketing sans
 *   code chez TF Buddy (Épiphanie, Saint-Valentin, Fête des mères, Saint-Nicolas) n'est pas inventée : elle
 *   part en étiquette libre, sous son libellé, et le compte rendu le dit. « Toute l'année » = pas de saison.
 */
final class MediaTfbService
{
    /** La taille de fichier que TF Buddy accepte (413 au-delà, d'après son contrat). */
    public const TFB_FILE_MAX_BYTES = 40 * 1024 * 1024;

    /** Un rendu (vignette, version web, couverture) : 4 Mio au plus. */
    public const TFB_RENDITION_MAX_BYTES = 4 * 1024 * 1024;

    /**
     * Saison du Marketing → code de TF Buddy. Ses références (`GET …/studio/references`, lues le 10/12/2026) donnent
     * `spring, summer, autumn, winter, christmas, easter`. « toute-annee » n'en a pas : aucune saison n'est envoyée ;
     * Épiphanie, Saint-Valentin, Fête des mères et Saint-Nicolas non plus : elles partent en étiquette.
     */
    public const TFB_SEASONS = ['printemps' => 'spring', 'ete' => 'summer', 'automne' => 'autumn', 'hiver' => 'winter',
        'noel' => 'christmas', 'paques' => 'easter'];

    /** Moment du Marketing → code de TF Buddy (ses créneaux `midday`, `afternoon`). */
    public const TFB_MOMENTS = ['matin' => 'morning', 'midi' => 'midday', 'apres-midi' => 'afternoon'];

    /** Usage du Marketing → code de TF Buddy (ses références : `screens, social, catalogue, webshop, print`). */
    public const TFB_USAGES = ['ecrans' => 'screens', 'reseaux' => 'social', 'catalogue' => 'catalogue', 'webshop' => 'webshop', 'affiche' => 'print'];

    /** La source d'un fichier déposé par quelqu'un (Marketing ou Social) ; `webshop` et `illustration` sont les autres chez TF Buddy. */
    public const TFB_SOURCE = 'upload';

    /** Les variantes du lien stable. */
    public const VARIANTS = ['original', 'web', 'thumbnail'];

    /** Un lien signé de TF Buddy vaut 15 minutes : gardé 14, rendu tant qu'il lui en reste 2. */
    private const LINK_TTL = 840;
    private const LINK_MARGIN = 120;

    /** Le client de l'ERP : celui du module, sinon le compte admin TFBuddy de Social (`ErpClient::network()`). */
    private readonly ErpClient $erp;

    public function __construct(
        private readonly MediaTfbRepository $repository = new MediaTfbRepository(),
        private readonly MediaRepository $media = new MediaRepository(),
        ?ErpClient $erp = null,
    ) {
        $this->erp = $erp ?? ErpClient::network() ?? new ErpClient();
    }

    /** Le compte dont l'envoi se sert, en mots. */
    public function accountLabel(): string
    {
        return $this->erp->accountLabel();
    }

    /**
     * Ce que TF Buddy porte déjà : ses étiquettes, ses catégories, son total, et le vocabulaire
     * (saisons, moments, usages, sources) de ses médias de la première page. Lève si le compte
     * n'a pas la portée réseau (403) : rien ne peut alors être versé.
     *
     * @return array{total:int, tags:array<string,int>, categories:list<string>, vocabulary:array<string,list<string>>, samples:list<array<string,mixed>>}
     */
    public function remoteState(): array
    {
        $payload = $this->erp->get('/api/v1/admin/media-library');
        $data    = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $tags    = [];
        foreach (is_array($data['tags'] ?? null) ? $data['tags'] : [] as $tag) {
            if (is_array($tag) && isset($tag['id'], $tag['name']) && is_string($tag['name'])) {
                $tags[self::tagKey($tag['name'])] = (int) $tag['id'];
            }
        }
        $vocabulary = ['season' => [], 'moments' => [], 'usages' => [], 'source' => [], 'subcategory' => []];
        $samples = [];
        foreach (is_array($data['items'] ?? null) ? $data['items'] : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            // La forme d'un média que TF Buddy a accepté (sans son titre) : à comparer avec ce qu'on envoie.
            $samples[] = [
                'mime'     => is_string($item['mime_type'] ?? null) ? $item['mime_type'] : '?',
                'bytes'    => is_int($item['size_bytes'] ?? null) ? $item['size_bytes'] : null,
                'width'    => is_int($item['width'] ?? null) ? $item['width'] : null,
                'height'   => is_int($item['height'] ?? null) ? $item['height'] : null,
                'variants' => array_values(array_filter(is_array($item['variant_kinds'] ?? null) ? $item['variant_kinds'] : [], 'is_string')),
                'category' => is_string($item['category'] ?? null) && $item['category'] !== '',
                'original' => is_string($item['original_name'] ?? null) ? pathinfo($item['original_name'], PATHINFO_EXTENSION) : '',
            ];
            foreach (['season', 'source', 'subcategory'] as $field) {
                if (is_string($item[$field] ?? null) && $item[$field] !== '') {
                    $vocabulary[$field][$item[$field]] = true;
                }
            }
            foreach (['moments', 'usages'] as $field) {
                foreach (is_array($item[$field] ?? null) ? $item[$field] : [] as $value) {
                    if (is_scalar($value) && (string) $value !== '') {
                        $vocabulary[$field][(string) $value] = true;
                    }
                }
            }
        }

        return [
            'total'      => (int) ($data['total'] ?? 0),
            'tags'       => $tags,
            'categories' => array_values(array_filter(is_array($data['categories'] ?? null) ? $data['categories'] : [], 'is_string')),
            'vocabulary' => array_map(static fn (array $values): array => array_keys($values), $vocabulary),
            'samples'    => $samples,
        ];
    }

    /**
     * Les références du studio de TF Buddy (`GET …/studio/references` : options de produits et de boutiques, réglages
     * par défaut du réseau), lues pour l'essai : on y cherche les codes de saisons, moments et usages qu'il attend.
     *
     * @return array<mixed>
     */
    public function studioReferences(): array
    {
        $payload = $this->erp->get('/api/v1/admin/media-library/studio/references');

        return is_array($payload['data'] ?? null) ? $payload['data'] : [];
    }

    /**
     * Le vocabulaire connu de TF Buddy : celui que portent ses médias, plus les codes de ses références
     * (`seasons`, `moments`, `usages`) — un code qu'il propose n'est pas « pas encore porté ».
     *
     * @param array<string,list<string>> $vocabulary `remoteState()['vocabulary']`
     * @param array<mixed>               $references `studioReferences()`
     * @return array<string,list<string>>
     */
    public static function knownVocabulary(array $vocabulary, array $references): array
    {
        foreach (['season' => 'seasons', 'moments' => 'moments', 'usages' => 'usages'] as $field => $key) {
            $codes = array_values(array_filter(is_array($references[$key] ?? null) ? $references[$key] : [], 'is_string'));
            $vocabulary[$field] = array_values(array_unique(array_merge($vocabulary[$field] ?? [], $codes)));
        }

        return $vocabulary;
    }

    /** @return list<array<string,mixed>> */
    public function pending(?int $only, int $limit): array
    {
        return $this->repository->pending($only, $limit);
    }

    /** @return array{total:int, archived:int, sent:int, failed:int, waiting:int} */
    public function counts(): array
    {
        return $this->repository->counts();
    }

    /**
     * Ce qui partirait pour un fichier : les champs, les fichiers (chemins et tailles, sans les lire),
     * les étiquettes libres, et ce que TF Buddy ne recevra pas. Sans écriture ni appel.
     *
     * @param array<string,mixed>         $row    Une ligne de `MediaTfbRepository::pending()`.
     * @param array<string,list<string>>  $remote Le vocabulaire que TF Buddy porte déjà (`remoteState()['vocabulary']`) :
     *                                            une valeur qu'il ne porte pas encore est signalée, pas retenue.
     * @return array{title:string, description:string, category:string, profile:array<string,mixed>, freeTags:list<string>,
     *               files:array<string, array{path:string, mime:string, bytes:?int}>, notes:list<string>, blocking:?string}
     */
    public function plan(array $row, array $remote = []): array
    {
        $id    = (int) $row['id'];
        $tags  = $this->media->tagsFor([$id])[$id] ?? [];
        $of    = static fn (string $family): array => array_values(array_map(
            static fn (array $t): array => ['value' => (string) $t['value'], 'label' => $t['label']],
            array_filter($tags, static fn (array $t): bool => $t['family'] === $family)
        ));
        $notes = [];

        // Le produit : celui de l'article du catalogue (« erp-N »), sinon la première étiquette produit.
        $productId = null;
        $sku = (string) ($row['offer_item_sku'] ?? '');
        if (preg_match('/^erp-([1-9][0-9]{0,18})$/', $sku, $m) === 1) {
            $productId = (int) $m[1];
        } elseif ($row['offer_item_id'] !== null) {
            $notes[] = sprintf('article du catalogue « %s » sans produit de l\'ERP : non transmis', (string) ($row['offer_item_name'] ?? $row['offer_item_id']));
        }
        $products = $of('produit');
        foreach ($products as $product) {
            if ($productId === null) {
                $productId = (int) $product['value'];
            } elseif ((int) $product['value'] !== $productId) {
                $notes[] = sprintf('produit en plus %s (%s) : TF Buddy ne reçoit qu\'un produit par média', $product['value'], (string) ($product['label'] ?? ''));
            }
        }

        $shopId = null;
        if ($row['shop_id'] !== null) {
            if ($row['shop_erp_id'] !== null) {
                $shopId = (int) $row['shop_erp_id'];
            } else {
                $notes[] = sprintf('boutique « %s » sans identifiant dans l\'ERP : non transmise', (string) ($row['shop_name'] ?? $row['shop_id']));
            }
        }

        // Saison, moments, usages : les codes de TF Buddy ; sans code connu, le libellé part en étiquette libre.
        $asTags = [];
        $season = null;
        $seasonCode = (string) ($row['season_code'] ?? '');
        if ($seasonCode !== '' && $seasonCode !== 'toute-annee') {
            $season = self::TFB_SEASONS[$seasonCode] ?? null;
            if ($season === null) {
                $label = self::text($row['season_label'] ?? null, 48) ?? self::text($seasonCode, 48);
                if ($label !== null) {
                    $asTags[] = $label;
                    $notes[] = sprintf('saison « %s » : TF Buddy n\'en a pas le code, envoyée en étiquette', $label);
                }
            }
        }
        $moments = [];
        foreach (array_column($of('moment'), 'value') as $code) {
            if (isset(self::TFB_MOMENTS[$code])) {
                $moments[] = self::TFB_MOMENTS[$code];
            } else {
                $notes[] = sprintf('moment « %s » : TF Buddy n\'en a pas le code, non transmis', $code);
            }
        }
        $usages = [];
        foreach (array_column($of('usage'), 'value') as $code) {
            if (isset(self::TFB_USAGES[$code])) {
                $usages[] = self::TFB_USAGES[$code];
                continue;
            }
            $label = self::text(MediaService::USAGES[$code] ?? $code, 48);
            if ($label !== null) {
                $asTags[] = $label;
                $notes[] = sprintf('usage « %s » : TF Buddy n\'en a pas le code, envoyé en étiquette', $label);
            }
        }

        $profile = array_filter([
            'category'    => self::text($row['category_label'] ?? null, 48),
            'subcategory' => self::text($row['subcategory_label'] ?? null, 48),
            'season'      => $season,
            'shop_id'     => $shopId,
            'product_id'  => $productId,
            'valid_until' => $row['valid_until'] !== null ? substr((string) $row['valid_until'], 0, 10) : null,
            'moments'     => array_values(array_unique($moments)),
            'usages'      => array_values(array_unique($usages)),
            'cutout'      => (int) $row['cutout'] === 1 ? 1 : 0,
            'source'      => self::TFB_SOURCE,
        ], static fn ($v): bool => $v !== null && $v !== '' && $v !== []);

        // Un code que les médias de TF Buddy ne portent pas encore : dit, pour le vérifier chez lui après le premier envoi.
        foreach (['season' => [$season], 'moments' => $profile['moments'] ?? [], 'usages' => $profile['usages'] ?? [], 'source' => [self::TFB_SOURCE]] as $field => $values) {
            $seen = $remote[$field] ?? [];
            foreach ($seen === [] ? [] : $values as $value) {
                if ($value !== null && !in_array($value, $seen, true)) {
                    $notes[] = sprintf('%s « %s » : pas encore porté par les médias de TF Buddy (ils portent : %s)', $field, $value, implode(', ', $seen));
                }
            }
        }

        $freeTags = [];
        foreach (array_merge(array_column($of('libre'), 'value'), $asTags) as $value) {
            $name = self::text((string) $value, 48);
            if ($name !== null && !isset($freeTags[self::tagKey($name)])) {
                $freeTags[self::tagKey($name)] = $name;
            }
        }
        $freeTags = array_values($freeTags);

        // Les fichiers : l'original, et les rendus déjà tirés par le Marketing (vignette 480 px, web 2 048 px).
        $files = ['file' => self::file((string) $row['file_path'], (string) $row['mime'])];
        if ($row['thumb_path'] !== null) {
            $thumb = self::file((string) $row['thumb_path'], null);
            $files['thumbnail'] = $thumb;
            if ($row['kind'] === 'video') {
                $files['poster'] = $thumb;
            }
        }
        if ($row['web_path'] !== null) {
            $files['web'] = self::file((string) $row['web_path'], null);
        }
        foreach (['thumbnail', 'web', 'poster'] as $rendition) {
            if (isset($files[$rendition]) && ($files[$rendition]['bytes'] === null || $files[$rendition]['bytes'] > self::TFB_RENDITION_MAX_BYTES)) {
                $notes[] = sprintf('rendu « %s » absent du serveur ou trop lourd (4 Mio) : TF Buddy le tirera lui-même', $rendition);
                unset($files[$rendition]);
            }
        }

        $blocking = null;
        if ($files['file']['bytes'] === null) {
            $blocking = 'fichier original introuvable sur le serveur (' . $files['file']['path'] . ')';
        } elseif ($files['file']['bytes'] > self::TFB_FILE_MAX_BYTES) {
            $blocking = sprintf('fichier de %s : TF Buddy n\'accepte que 40 Mio', ImageStore::humanBytes($files['file']['bytes']));
        }

        $title = self::text((string) $row['name'], 100) ?? ('Média ' . $id);

        return [
            'title'       => $title,
            // La trace de l'origine : retrouver dans TF Buddy le fichier du Marketing, et l'inverse.
            'description' => sprintf('Versé depuis la médiathèque du Marketing (n° %d).', $id),
            'category'    => (string) ($profile['category'] ?? ''),
            'profile'     => $profile,
            'freeTags'    => $freeTags,
            'files'       => $files,
            'notes'       => $notes,
            'blocking'    => $blocking,
        ];
    }

    /**
     * Les étiquettes libres manquantes chez TF Buddy, créées ; rend la table nom → identifiant à jour.
     *
     * @param list<string>       $names
     * @param array<string,int>  $known clé de nom → identifiant
     * @return array<string,int>
     */
    public function ensureTags(array $names, array $known): array
    {
        foreach ($names as $name) {
            $key = self::tagKey($name);
            if (isset($known[$key])) {
                continue;
            }
            $res = $this->erp->upload('/api/v1/admin/media-library/tags', [['name', $name]], [], 30);
            $id  = (int) ($res['body']['data']['id'] ?? 0);
            if ($res['status'] >= 300 || $id < 1) {
                throw new RuntimeException(sprintf('étiquette « %s » refusée par TF Buddy (HTTP %d) : %s', $name, $res['status'], self::reason($res['body'])));
            }
            $known[$key] = $id;
        }

        return $known;
    }

    /**
     * Envoie un fichier à TF Buddy et garde sa réponse. Rend ce qui s'est passé.
     *
     * @param array<string,mixed> $row
     * @param array<string,int>   $tagIds clé de nom → identifiant (étiquettes déjà créées)
     * @return array{ok:bool, tfbId:?int, duplicate:bool, status:?int, message:string}
     */
    public function send(array $row, array $plan, array $tagIds): array
    {
        $id = (int) $row['id'];
        if ($plan['blocking'] !== null) {
            $this->repository->markFailed($id, null, $plan['blocking']);

            return ['ok' => false, 'tfbId' => null, 'duplicate' => false, 'status' => null, 'message' => $plan['blocking']];
        }

        $fields = [['title', $plan['title']], ['description', $plan['description']]];
        if ($plan['category'] !== '') {
            $fields[] = ['category', $plan['category']];
        }
        $i = 0;
        foreach ($plan['freeTags'] as $name) {
            $tagId = $tagIds[self::tagKey($name)] ?? null;
            if ($tagId !== null) {
                $fields[] = ['tag_ids[' . $i++ . ']', (string) $tagId];
            }
        }
        $fields[] = ['profile', (string) json_encode($plan['profile'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];

        $files = [];
        foreach ($plan['files'] as $field => $file) {
            $content = @file_get_contents($file['path']);
            if ($content === false) {
                $message = 'lecture impossible de ' . $file['path'];
                $this->repository->markFailed($id, null, $message);

                return ['ok' => false, 'tfbId' => null, 'duplicate' => false, 'status' => null, 'message' => $message];
            }
            $mime = $file['mime'] ?? self::mimeOf($content);
            $files[$field] = ['content' => $content, 'mime' => $mime, 'filename' => basename($file['path'])];
        }

        try {
            $res = $this->erp->upload('/api/v1/admin/media-library', $fields, $files);
        } catch (Throwable $e) {
            // 401 / 403 : le compte n'a pas la portée réseau ; inutile d'essayer les fichiers suivants.
            $this->repository->markFailed($id, null, $e->getMessage());
            throw $e;
        }

        $tfbId = (int) ($res['body']['data']['id'] ?? 0);
        if ($res['status'] >= 200 && $res['status'] < 300 && $tfbId > 0) {
            $duplicate = ($res['body']['data']['duplicate'] ?? false) === true;
            $this->repository->markSent($id, $tfbId, $duplicate, $res['status']);

            return ['ok' => true, 'tfbId' => $tfbId, 'duplicate' => $duplicate, 'status' => $res['status'],
                'message' => $duplicate ? 'TF Buddy avait déjà ce fichier : ses classements chez TF Buddy sont gardés tels quels' : 'versé'];
        }

        $message = sprintf('refusé (HTTP %d) : %s', $res['status'], self::reason($res['body']));
        $this->repository->markFailed($id, $res['status'], $message);

        return ['ok' => false, 'tfbId' => null, 'duplicate' => false, 'status' => $res['status'], 'message' => $message];
    }

    /**
     * Le lien stable d'un fichier : l'adresse où rediriger. Un lien signé de TF Buddy quand le fichier
     * y a été versé (gardé tant qu'il vaut), sinon — ou si TF Buddy ne répond pas — le fichier du
     * serveur, qui reste le repli. Null : empreinte inconnue.
     */
    public function link(string $sha256, string $variant): ?string
    {
        $row = $this->repository->findForLink($sha256);
        if ($row === null) {
            return null;
        }

        if ($row['tfb_id'] !== null) {
            try {
                $cached = $this->repository->cachedLink($row['id'], $variant, self::LINK_MARGIN);
                if ($cached !== null) {
                    return $cached;
                }
                $remote = $this->signed($row['tfb_id'], $variant, $row['kind']);
                if ($remote !== null) {
                    $this->repository->storeLink($row['id'], $variant, $remote, self::LINK_TTL);

                    return $remote;
                }
            } catch (Throwable) {
                // TF Buddy muet ou refusant : le fichier du serveur répond à sa place.
            }
        }

        $path = match ($variant) {
            'web'       => $row['web_path'] ?? $row['file_path'],
            'thumbnail' => $row['thumb_path'] ?? $row['web_path'] ?? $row['file_path'],
            default     => $row['file_path'],
        };

        return MediaService::publicUrl($path);
    }

    /** Un lien signé de TF Buddy pour une variante (la couverture d'une vidéo en repli de sa vignette). */
    private function signed(int $tfbId, string $variant, string $kind): ?string
    {
        $tries = match ($variant) {
            'web'       => ['web', null],
            'thumbnail' => $kind === 'video' ? ['thumbnail', 'poster'] : ['thumbnail', 'web', null],
            default     => [null],
        };
        foreach ($tries as $tfbVariant) {
            try {
                $res = $this->erp->get('/api/v1/media-library/' . $tfbId . '/preview', ['variant' => $tfbVariant]);
            } catch (RuntimeException $e) {
                if (str_starts_with($e->getMessage(), 'Chemin inconnu')) {
                    continue;   // 404 : variante absente (ou média retiré chez TF Buddy).
                }
                throw $e;
            }
            $url = $res['data']['url'] ?? null;
            if (is_string($url) && preg_match('#^https://#', $url) === 1) {
                return $url;
            }
        }

        return null;
    }

    /** L'adresse du lien stable d'un fichier, par son empreinte. */
    public static function stableUrl(string $sha256, string $variant = 'original'): string
    {
        $url = MediaService::publicUrl('api/v1/public/marketing/media-files/' . $sha256);

        return $variant === 'original' ? $url : $url . '?variant=' . $variant;
    }

    /** @return array{path:string, mime:?string, bytes:?int} */
    private static function file(string $publicPath, ?string $mime): array
    {
        $folder = ImageStore::folder();
        $relative = str_starts_with($publicPath, $folder . '/') ? substr($publicPath, strlen($folder)) : '/' . ltrim($publicPath, '/');
        $path = ImageStore::directory() . $relative;
        $bytes = is_file($path) ? filesize($path) : false;

        return ['path' => $path, 'mime' => $mime, 'bytes' => $bytes === false ? null : (int) $bytes];
    }

    private static function mimeOf(string $content): string
    {
        return match (true) {
            str_starts_with($content, "\x89PNG") => 'image/png',
            str_starts_with($content, "\xFF\xD8") => 'image/jpeg',
            str_starts_with($content, 'RIFF') && substr($content, 8, 4) === 'WEBP' => 'image/webp',
            str_starts_with($content, 'GIF8') => 'image/gif',
            default => 'application/octet-stream',
        };
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    private static function tagKey(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /** @param array<mixed> $body */
    /** La réponse de refus, entière (un code seul, « MEDIA_INVALID », ne dit pas quel champ). */
    private static function reason(array $body): string
    {
        if ($body === []) {
            return 'sans explication';
        }
        if (count($body) === 1 && is_string($body['error'] ?? null)) {
            return mb_substr($body['error'], 0, 200);
        }

        return mb_substr((string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 600);
    }

    /**
     * Ce qu'est un fichier envoyé, lu sur le disque : type réel, dimensions, poids. Pour le compte rendu.
     *
     * @param array{path:string, mime:?string, bytes:?int} $file
     */
    public static function describeFile(array $file): string
    {
        if ($file['bytes'] === null) {
            return 'absent';
        }
        $real = self::mimeOf((string) @file_get_contents($file['path'], false, null, 0, 16));
        $size = @getimagesize($file['path']);

        return implode(', ', [
            $real . ($file['mime'] !== null && $file['mime'] !== $real ? ' (fiche : ' . $file['mime'] . ')' : ''),
            is_array($size) ? $size[0] . '×' . $size[1] . ' px' : 'dimensions illisibles',
            ImageStore::humanBytes($file['bytes']),
            '.' . strtolower(pathinfo($file['path'], PATHINFO_EXTENSION)),
        ]);
    }
}
