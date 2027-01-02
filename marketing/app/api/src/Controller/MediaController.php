<?php

declare(strict_types=1);

namespace Marketing\Controller;

use Marketing\Repository\MediaRepository;
use Marketing\Service\MediaTfbService;
use Marketing\Service\MediaService;
use Marketing\Support\AuthContext;
use Marketing\Support\Envelope;
use Marketing\Support\ImageStore;
use Marketing\Support\MediaStore;
use Marketing\Support\Request;
use RuntimeException;

/**
 * La médiathèque commune du marketing (`…/media-assets`, `…/media-library`).
 *
 * Écrite au standard autant que le permet la cohabitation (docs/API_REGISTRY.md,
 * « Médiathèque commune ») : enveloppe `{success, data, meta}`, camelCase,
 * pagination, filtres en liste blanche, codes d'erreur du catalogue §7.2.
 * Contrôleur HTTP seul : lecture et validation des paramètres, enveloppe ; les
 * règles sont dans `MediaService`, le SQL dans `MediaRepository`.
 *
 * Réservée au réseau : la médiathèque appartient au pilotage de la marque. Le
 * module Social y accède par son jeton de service (identité réseau).
 */
final class MediaController
{
    private const PER_PAGE_DEFAULT = 25;
    private const PER_PAGE_MAX     = 100;

    /** Filtres acceptés : champ → opérateurs. */
    private const FILTERS = [
        'kind'        => ['eq'],
        'category'    => ['eq', 'isNull'],
        'subcategory' => ['eq'],
        'season'      => ['eq'],
        'offerItem'   => ['eq'],
        'shop'        => ['eq'],
        'source'      => ['eq'],
        'archived'    => ['eq'],
        'name'        => ['contains'],
        // Les étiquettes (17/11/2026) : ce que la régie d'affichage demande.
        'moment'      => ['eq'],
        'usage'       => ['eq'],
        // Ce qu'une vidéo est (01/01/2027) : mini-film, illustration animée, morceau.
        'movement'    => ['eq', 'in'],
        'product'     => ['eq'],
        'tag'         => ['eq'],
        'format'      => ['eq'],
        'valid'       => ['eq'],
    ];

    private const FORMATS = ['carre', 'portrait', 'paysage'];

    private const KINDS   = ['image', 'video'];
    private const SOURCES = ['marketing', 'social'];

    /** Le filtre `source` connaît aussi les médias recopiés de la médiathèque de TF Buddy (11/12/2026). */
    private const FILTER_SOURCES = ['marketing', 'social', 'tfbuddy'];

    /** Champs d'une fiche que l'appelant peut poser (dépôt et modification). */
    private const FIELDS = ['name', 'category', 'subcategory', 'season', 'offerItemId', 'shopId', 'cutout',
        // D'où sort un morceau, ou l'image d'un instant (01/01/2027, lot 3 des films au trait).
        'originMediaId', 'clipFromMs', 'clipToMs'];

    public function __construct(private readonly MediaService $service = new MediaService())
    {
    }

    /** `GET …/media-library` : catégories, saisons et limites de dépôt. */
    public function library(Request $request): array
    {
        if (($denied = self::deny()) !== null) {
            return $denied;
        }

        // La médiathèque de TF Buddy, relue si sa dernière lecture a plus de dix minutes.
        $this->service->refreshFromTfbuddy();

        return Envelope::ok($this->service->references());
    }

    /** `GET …/media-assets` : une page de la médiathèque. */
    public function index(Request $request): array
    {
        if (($denied = self::deny()) !== null) {
            return $denied;
        }

        $errors = [];
        foreach (array_keys($request->query) as $key) {
            if (!in_array($key, ['page', 'perPage', 'sort', 'filter'], true)) {
                $errors[] = ['field' => (string) $key, 'message' => 'Paramètre inconnu.'];
            }
        }

        $page    = self::positiveInt($request->query['page'] ?? '1');
        $perPage = self::positiveInt($request->query['perPage'] ?? (string) self::PER_PAGE_DEFAULT);
        if ($page === null) {
            $errors[] = ['field' => 'page', 'message' => 'Entier positif attendu.'];
        }
        if ($perPage === null) {
            $errors[] = ['field' => 'perPage', 'message' => 'Entier positif attendu.'];
        }
        $perPage = min(self::PER_PAGE_MAX, $perPage ?? self::PER_PAGE_DEFAULT);

        $sort       = (string) ($request->query['sort'] ?? '-createdAt');
        $descending = str_starts_with($sort, '-');
        $sortField  = ltrim($sort, '-');
        if (!isset(MediaRepository::SORTS[$sortField])) {
            $errors[] = ['field' => 'sort', 'message' => 'Tri accepté : ' . implode(', ', array_keys(MediaRepository::SORTS)) . ' (préfixe « - » : décroissant).'];
        }

        [$filters, $filterErrors] = self::filters($request->query['filter'] ?? []);
        $errors = array_merge($errors, $filterErrors);

        if ($errors !== []) {
            return Envelope::error('VALIDATION_FAILED', 'Paramètres de la liste invalides.', 422, $errors);
        }

        $result = $this->service->page($filters, $sortField, $descending, (int) $page, $perPage);

        return Envelope::ok($result['items'], ['pagination' => Envelope::pagination((int) $page, $perPage, $result['total'])]);
    }

    /** `GET …/media-assets/{id}`. */
    public function show(Request $request): array
    {
        if (($denied = self::deny()) !== null) {
            return $denied;
        }
        $row = $this->found($request);

        return is_array($row) && isset($row['id']) ? Envelope::ok($this->service->serialize($row)) : $row;
    }

    /**
     * `POST …/media-assets` : dépose un fichier.
     *
     * Deux formes : le fichier en corps brut (`Content-Type` image/…, video/…), les
     * classements en query ; ou du JSON `{content, poster?, name?, category?, …}` avec
     * le fichier en base64. `201` à la création ; `200` et `duplicate: true` quand le
     * même fichier était déjà là (dépôt idempotent).
     */
    public function store(Request $request): array
    {
        if (($denied = self::deny()) !== null) {
            return $denied;
        }

        $input = $request->raw !== '' ? $request->query : $request->body;
        // Les étiquettes au dépôt (01/01/2027) : un mouvement déposé par le Social sait
        // déjà ce qu'il est ; il n'a pas à revenir les poser en deux temps.
        $champs  = array_merge(self::FIELDS, MediaService::TAG_FIELDS);
        $allowed = array_merge($champs, ['source'], $request->raw !== '' ? [] : ['content', 'poster']);
        $errors = [];
        foreach (array_keys($input) as $key) {
            if (!in_array($key, $allowed, true)) {
                $errors[] = ['field' => (string) $key, 'message' => 'Champ inconnu.'];
            }
        }

        $source = (string) ($input['source'] ?? 'marketing');
        if (!in_array($source, self::SOURCES, true)) {
            $errors[] = ['field' => 'source', 'message' => 'Valeur acceptée : ' . implode(', ', self::SOURCES) . '.'];
        }

        $checked = $this->service->validateFields(array_intersect_key($input, array_flip($champs)));
        $errors  = array_merge($errors, $checked['errors']);

        try {
            $binary = $request->raw !== '' ? $request->raw : ImageStore::decode((string) ($input['content'] ?? ''));
            $poster = isset($input['poster']) && $input['poster'] !== '' ? ImageStore::decode((string) $input['poster']) : null;
        } catch (RuntimeException $failure) {
            $errors[] = ['field' => 'content', 'message' => $failure->getMessage()];
            $binary = '';
            $poster = null;
        }
        if ($binary === '' && $errors === []) {
            // Un corps vide arrive aussi quand le serveur a coupé un envoi trop gros.
            $errors[] = ['field' => 'content', 'message' => 'Aucun fichier reçu. Si le fichier est volumineux, le serveur a pu refuser l\'envoi.'];
        }
        if ($poster !== null && !self::isImage($poster)) {
            $errors[] = ['field' => 'poster', 'message' => 'La couverture doit être une image (PNG, JPEG, WebP).'];
        }

        if ($errors !== []) {
            return Envelope::error('VALIDATION_FAILED', 'Dépôt refusé.', 422, $errors);
        }

        try {
            $result = $this->service->create($binary, $checked['fields'] + ['source' => $source], $poster, AuthContext::current()?->userId ?? 0);
        } catch (RuntimeException $failure) {
            return Envelope::error('VALIDATION_FAILED', $failure->getMessage(), 422, [['field' => 'content', 'message' => $failure->getMessage()]]);
        }

        // Les étiquettes données au dépôt se posent tout de suite ; un fichier déjà là
        // (même empreinte) garde les siennes : on ne réécrit pas le classement d'autrui.
        if ($checked['tags'] !== [] && !$result['duplicate']) {
            $result['media'] = $this->service->update((int) $result['media']['id'], [], $checked['tags'], AuthContext::current()?->userId ?? 0);
        }

        return Envelope::ok($result['media'], ['duplicate' => $result['duplicate']], $result['duplicate'] ? 200 : 201);
    }

    /** `PATCH …/media-assets/{id}` : nom, classements, `archived` (retirer ou remettre). */
    public function update(Request $request): array
    {
        if (($denied = self::deny()) !== null) {
            return $denied;
        }
        $row = $this->found($request);
        if (!isset($row['id'])) {
            return $row;
        }
        if (($row['source'] ?? '') === 'tfbuddy') {
            return self::keptByTfbuddy();
        }

        $errors = [];
        $editable = array_merge(self::FIELDS, MediaService::TAG_FIELDS);
        foreach (array_keys($request->body) as $key) {
            if (!in_array($key, array_merge($editable, ['archived']), true)) {
                $errors[] = ['field' => (string) $key, 'message' => 'Champ inconnu ou non modifiable.'];
            }
        }
        $archived = null;
        if (array_key_exists('archived', $request->body)) {
            $archived = is_bool($request->body['archived']) ? $request->body['archived'] : null;
            if ($archived === null) {
                $errors[] = ['field' => 'archived', 'message' => 'Valeur attendue : true ou false.'];
            }
        }
        $checked = $this->service->validateFields(array_intersect_key($request->body, array_flip($editable)), $row);
        $errors  = array_merge($errors, $checked['errors']);
        if ($errors !== []) {
            return Envelope::error('VALIDATION_FAILED', 'Modification refusée.', 422, $errors);
        }

        $media = $this->service->update((int) $row['id'], $checked['fields'], $checked['tags'], AuthContext::current()?->userId ?? 0);
        if ($archived !== null) {
            $media = $this->service->setArchived((int) $row['id'], $archived);
        }

        return Envelope::ok($media);
    }

    /** `PUT …/media-assets/{id}/thumbnail` : la couverture d'une vidéo (image en corps brut ou `{content}`). */
    public function thumbnail(Request $request): array
    {
        if (($denied = self::deny()) !== null) {
            return $denied;
        }
        $row = $this->found($request);
        if (!isset($row['id'])) {
            return $row;
        }
        if (($row['source'] ?? '') === 'tfbuddy') {
            return self::keptByTfbuddy();
        }

        try {
            $binary = $request->raw !== '' ? $request->raw : ImageStore::decode((string) ($request->body['content'] ?? ''));
        } catch (RuntimeException $failure) {
            return Envelope::error('VALIDATION_FAILED', $failure->getMessage(), 422, [['field' => 'content', 'message' => $failure->getMessage()]]);
        }
        if (!self::isImage($binary)) {
            return Envelope::error('VALIDATION_FAILED', 'La couverture doit être une image (PNG, JPEG, WebP).', 422, [['field' => 'content', 'message' => 'Image attendue.']]);
        }

        try {
            $media = $this->service->replaceThumbnail((int) $row['id'], $binary);
        } catch (RuntimeException $failure) {
            return Envelope::error('VALIDATION_FAILED', $failure->getMessage(), 422, [['field' => 'content', 'message' => $failure->getMessage()]]);
        }

        return Envelope::ok($media);
    }

    /** `DELETE …/media-assets/{id}` : retire le fichier de la médiathèque (idempotent ; le fichier reste servi). */
    public function destroy(Request $request): array
    {
        if (($denied = self::deny()) !== null) {
            return $denied;
        }
        $row = $this->found($request);
        if (!isset($row['id'])) {
            return $row;
        }
        if (($row['source'] ?? '') === 'tfbuddy') {
            return self::keptByTfbuddy();
        }

        return Envelope::ok($this->service->setArchived((int) $row['id'], true));
    }

    /**
     * `POST …/media-assets/{id}/tfbuddy` : envoie CE média dans la médiathèque de TF Buddy
     * (01/01/2027, §10 de la spec des films : « l'envoyer vers la médiathèque » depuis l'écran
     * « Déposer un film », au lieu du workflow GitHub ou d'un plan JSON écrit à la main).
     *
     * Le chemin est celui qui marche depuis le 12/12/2026 et rien d'autre : multipart par cURL,
     * le fichier seul au premier POST, le classement au second — **jamais le champ `cutout`**.
     *
     * 200 `{ok, tfbId, duplicate, message}` : envoyé, ou déjà là. 200 `{ok: false, …}` : TF Buddy
     * l'a refusé, et `message` dit sa raison — ce n'est pas une panne de ce serveur, l'écran la
     * montre. 409 : aucun compte TF Buddy ici. 404 : média inconnu.
     */
    public function tfbuddy(Request $request): array
    {
        if (($denied = self::deny()) !== null) {
            return $denied;
        }
        $row = $this->found($request);
        if (!isset($row['id'])) {
            return $row;
        }
        if (($row['source'] ?? '') === 'tfbuddy') {
            // Il EST la médiathèque de TF Buddy : l'y renvoyer n'aurait aucun sens.
            return Envelope::ok(['ok' => true, 'tfbId' => $row['tfb_id'] ?? null, 'duplicate' => true,
                'message' => 'ce fichier vient de la médiathèque de TF Buddy']);
        }

        try {
            $r = (new MediaTfbService())->pushOne((int) $row['id']);
        } catch (RuntimeException $e) {
            return Envelope::error('TFBUDDY_UNAVAILABLE', $e->getMessage(), 409);
        }

        return Envelope::ok(['ok' => $r['ok'], 'tfbId' => $r['tfbId'], 'duplicate' => $r['duplicate'],
            'message' => $r['message']]);
    }

    // --- Étiquettes proposées, à valider ---------------------------------------------

    /**
     * `GET …/media-tag-proposals?page=&perPage=&filter[media][eq]=` : les fichiers qui ont des propositions en attente,
     * chacun avec les siennes. `meta.proposals` : le nombre de propositions en attente.
     */
    public function proposals(Request $request): array
    {
        if (($denied = self::deny()) !== null) {
            return $denied;
        }
        $errors = [];
        foreach (array_keys($request->query) as $key) {
            if (!in_array($key, ['page', 'perPage', 'filter'], true)) {
                $errors[] = ['field' => (string) $key, 'message' => 'Paramètre inconnu.'];
            }
        }
        // Un seul filtre : `filter[media][eq]`, les propositions d'une fiche.
        $mediaId = null;
        $filter  = $request->query['filter'] ?? [];
        if (!is_array($filter) || array_diff(array_keys($filter), ['media']) !== []) {
            $errors[] = ['field' => 'filter', 'message' => 'Filtre accepté : filter[media][eq].'];
        } elseif (isset($filter['media'])) {
            $spec    = is_array($filter['media']) ? $filter['media'] : ['eq' => $filter['media']];
            $mediaId = array_keys($spec) === ['eq'] ? self::positiveInt($spec['eq']) : null;
            if ($mediaId === null) {
                $errors[] = ['field' => 'filter[media][eq]', 'message' => 'Identifiant de fichier attendu.'];
            }
        }
        $page    = self::positiveInt($request->query['page'] ?? '1');
        $perPage = self::positiveInt($request->query['perPage'] ?? (string) self::PER_PAGE_DEFAULT);
        if ($page === null) {
            $errors[] = ['field' => 'page', 'message' => 'Entier positif attendu.'];
        }
        if ($perPage === null) {
            $errors[] = ['field' => 'perPage', 'message' => 'Entier positif attendu.'];
        }
        if ($errors !== []) {
            return Envelope::error('VALIDATION_FAILED', 'Paramètres de la liste invalides.', 422, $errors);
        }
        $perPage = min(self::PER_PAGE_MAX, (int) $perPage);
        $result  = $this->service->proposalPage((int) $page, $perPage, $mediaId);

        return Envelope::ok($result['items'], [
            'pagination' => Envelope::pagination((int) $page, $perPage, $result['total']),
            'proposals'  => $result['proposals'],
        ]);
    }

    /**
     * `POST …/media-tag-proposals` `{items: [{mediaId, family, value, label?, reason}]}` : des
     * propositions tirées du webshop et du fichier. Tout ou rien à la lecture ; ce qui est déjà
     * appliqué ou déjà proposé est passé (`skipped`). `201` si au moins une est nouvelle, `200` sinon.
     */
    public function propose(Request $request): array
    {
        if (($denied = self::deny()) !== null) {
            return $denied;
        }
        $errors = [];
        foreach (array_keys($request->body) as $key) {
            if ($key !== 'items') {
                $errors[] = ['field' => (string) $key, 'message' => 'Champ inconnu.'];
            }
        }
        $checked = $this->service->validateProposals($request->body['items'] ?? null);
        $errors  = array_merge($errors, $checked['errors']);
        if ($errors !== []) {
            return Envelope::error('VALIDATION_FAILED', 'Propositions refusées.', 422, $errors);
        }
        $result = $this->service->propose($checked['rows'], AuthContext::current()?->userId ?? 0);

        return Envelope::ok($result, [], $result['created'] > 0 ? 201 : 200);
    }

    /**
     * `PATCH …/media-tag-proposals/{id}` `{status: accepted | refused}` : ✓ applique la proposition à
     * la fiche, ✕ la garde refusée. La même décision redonnée : `200` sans effet ; une décision
     * contraire sur une proposition déjà tranchée : `409`.
     */
    public function decide(Request $request): array
    {
        if (($denied = self::deny()) !== null) {
            return $denied;
        }
        $id  = $request->intParam('id');
        $row = $id !== null ? $this->service->findProposal($id) : null;
        if ($row === null) {
            return Envelope::error('RESOURCE_NOT_FOUND', 'Proposition introuvable.', 404);
        }
        $status = self::decision($request->body, $errors);
        if ($errors !== []) {
            return Envelope::error('VALIDATION_FAILED', 'Décision refusée.', 422, $errors);
        }
        if ((string) $row['status'] !== 'proposed' && (string) $row['status'] !== $status) {
            return Envelope::error('RESOURCE_STATE_INVALID', 'Cette proposition est déjà tranchée (' . $row['status'] . ').', 409);
        }
        $this->service->decide($row, (string) $status, AuthContext::current()?->userId ?? 0);
        $after = (array) $this->service->findProposal((int) $id);
        $media = $this->service->find((int) $after['media_id']);

        return Envelope::ok([
            'proposal' => $this->service->serializeProposal($after),
            'media'    => $media !== null ? $this->service->serialize($media) : null,
        ]);
    }

    /**
     * `PATCH …/media-tag-proposals` `{ids: [...], status}` : « Tout accepter », ou le ✓ / ✕ d'une
     * ligne. Les propositions déjà tranchées sont passées ; `updated` dit combien l'ont été ici.
     */
    public function decideMany(Request $request): array
    {
        if (($denied = self::deny()) !== null) {
            return $denied;
        }
        $status = self::decision($request->body, $errors, ['ids']);
        $ids    = $request->body['ids'] ?? null;
        $list   = [];
        if (!is_array($ids) || !array_is_list($ids) || $ids === [] || count($ids) > MediaService::PROPOSALS_MAX) {
            $errors[] = ['field' => 'ids', 'message' => sprintf('Liste de 1 à %d identifiants attendue.', MediaService::PROPOSALS_MAX)];
        } else {
            foreach ($ids as $i => $value) {
                $number = self::positiveInt($value);
                if ($number === null) {
                    $errors[] = ['field' => 'ids[' . $i . ']', 'message' => 'Entier positif attendu.'];
                } else {
                    $list[$number] = true;
                }
            }
        }
        if ($errors !== []) {
            return Envelope::error('VALIDATION_FAILED', 'Décision refusée.', 422, $errors);
        }
        $updated = 0;
        $userId  = AuthContext::current()?->userId ?? 0;
        foreach (array_keys($list) as $id) {
            $row = $this->service->findProposal($id);
            if ($row !== null && (string) $row['status'] === 'proposed' && $this->service->decide($row, (string) $status, $userId)) {
                $updated++;
            }
        }

        return Envelope::ok(['updated' => $updated, 'proposals' => $this->service->proposalCount()]);
    }

    /**
     * @param array<string,mixed>                          $body
     * @param list<array{field:string, message:string}>|null $errors
     * @param list<string>                                  $extra Autres champs admis.
     */
    private static function decision(array $body, ?array &$errors, array $extra = []): ?string
    {
        $errors = [];
        foreach (array_keys($body) as $key) {
            if (!in_array($key, array_merge(['status'], $extra), true)) {
                $errors[] = ['field' => (string) $key, 'message' => 'Champ inconnu.'];
            }
        }
        $status = $body['status'] ?? null;
        if (!in_array($status, ['accepted', 'refused'], true)) {
            $errors[] = ['field' => 'status', 'message' => 'Valeur acceptée : accepted, refused.'];

            return null;
        }

        return $status;
    }

    /** @return array<string,mixed> La ligne, ou la réponse 404. */
    private function found(Request $request): array
    {
        $id  = $request->intParam('id');
        $row = $id !== null ? $this->service->find($id) : null;

        return $row ?? Envelope::error('RESOURCE_NOT_FOUND', 'Fichier introuvable dans la médiathèque.', 404);
    }

    /** Un média recopié de TF Buddy se modifie, se retire et se classe chez TF Buddy : la recopie réécrirait ce qu'on changerait ici. */
    private static function keptByTfbuddy(): array
    {
        return Envelope::error('RESOURCE_CONFLICT', 'Ce fichier est rangé dans la médiathèque de TF Buddy : il se modifie là-bas.', 409);
    }

    /** La médiathèque est réservée au réseau ; une identité de boutique reçoit 403. */
    private static function deny(): ?array
    {
        $auth = AuthContext::current();

        return $auth !== null && $auth->isBrandAdmin()
            ? null
            : Envelope::error('PERM_ROLE_REQUIRED', 'La médiathèque est réservée au pilotage réseau.', 403);
    }

    /**
     * @param mixed $raw `filter[champ][op]=valeur` (ou `filter[champ]=valeur`, lu comme `eq`).
     * @return array{0:array<string,mixed>, 1:list<array{field:string, message:string}>}
     */
    private static function filters(mixed $raw): array
    {
        $filters = [];
        $errors  = [];
        if (!is_array($raw)) {
            return [[], [['field' => 'filter', 'message' => 'Forme attendue : filter[champ][opérateur]=valeur.']]];
        }

        foreach ($raw as $field => $spec) {
            $field = (string) $field;
            if (!isset(self::FILTERS[$field])) {
                $errors[] = ['field' => 'filter[' . $field . ']', 'message' => 'Filtre inconnu. Filtres : ' . implode(', ', array_keys(self::FILTERS)) . '.'];
                continue;
            }
            $spec = is_array($spec) ? $spec : [self::FILTERS[$field][0] => $spec];
            foreach ($spec as $op => $value) {
                $op = (string) $op;
                $label = 'filter[' . $field . '][' . $op . ']';
                if (!in_array($op, self::FILTERS[$field], true) || !is_string($value)) {
                    $errors[] = ['field' => $label, 'message' => 'Opérateur accepté : ' . implode(', ', self::FILTERS[$field]) . '.'];
                    continue;
                }
                $ok = true;
                switch ($field . ':' . $op) {
                    case 'kind:eq':
                        $ok = in_array($value, self::KINDS, true);
                        $filters['kind'] = $value;
                        break;
                    case 'source:eq':
                        $ok = in_array($value, self::FILTER_SOURCES, true);
                        $filters['source'] = $value;
                        break;
                    case 'category:eq':
                    case 'subcategory:eq':
                    case 'season:eq':
                        $ok = preg_match('/^[a-z0-9-]{1,40}$/', $value) === 1;
                        $filters[$field] = $value;
                        break;
                    case 'category:isNull':
                    case 'archived:eq':
                        $flag = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                        $ok = $flag !== null;
                        $filters[$field === 'category' ? 'categoryIsNull' : 'archived'] = (bool) $flag;
                        break;
                    case 'offerItem:eq':
                    case 'shop:eq':
                        $number = self::positiveInt($value);
                        $ok = $number !== null;
                        $filters[$field] = (int) $number;
                        break;
                    case 'name:contains':
                        $ok = mb_strlen($value) <= 100;
                        $filters['name'] = $value;
                        break;
                    case 'moment:eq':
                        $ok = isset(MediaService::MOMENTS[$value]);
                        $filters['moment'] = $value;
                        break;
                    case 'usage:eq':
                        $ok = isset(MediaService::USAGES[$value]);
                        $filters['usage'] = $value;
                        break;
                    // Ce qu'une vidéo est (01/01/2027) : mini-film, illustration animée, morceau.
                    case 'movement:eq':
                        $ok = isset(MediaService::MOVEMENTS[$value]);
                        $filters['movement'] = $value;
                        break;
                    // Plusieurs mouvements d'un coup : « mini-film,illustration-animee,morceau »,
                    // ce que le tiroir de la régie demande pour sa source « Mini-films ».
                    case 'movement:in':
                        $liste = array_values(array_unique(array_filter(array_map('trim', explode(',', $value)), static fn ($x) => $x !== '')));
                        $ok = $liste !== [] && count($liste) <= count(MediaService::MOVEMENTS)
                            && array_filter($liste, static fn ($x) => !isset(MediaService::MOVEMENTS[$x])) === [];
                        $filters['movement'] = $liste;
                        break;
                    case 'product:eq':
                        $ok = preg_match('/^[1-9][0-9]{0,18}$/', $value) === 1;
                        $filters['product'] = $value;
                        break;
                    case 'tag:eq':
                        $ok = $value !== '' && mb_strlen($value) <= 40;
                        $filters['tag'] = mb_strtolower(ltrim(trim($value), '#'));
                        break;
                    case 'format:eq':
                        $ok = in_array($value, self::FORMATS, true);
                        $filters['format'] = $value;
                        break;
                    case 'valid:eq':
                        $flag = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                        $ok = $flag !== null;
                        $filters['valid'] = (bool) $flag;
                        break;
                }
                if (!$ok) {
                    $errors[] = ['field' => $label, 'message' => 'Valeur invalide.'];
                }
            }
        }

        return [$filters, $errors];
    }

    private static function positiveInt(mixed $value): ?int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $number === false ? null : (int) $number;
    }

    private static function isImage(string $binary): bool
    {
        try {
            return in_array(MediaStore::sniff($binary), ['png', 'jpg', 'webp'], true);
        } catch (RuntimeException) {
            return false;
        }
    }
}
