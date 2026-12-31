<?php
declare(strict_types=1);

namespace App\Services\Workshop\Execution;

use App\Core\Api\Workshop\ApiContext;
use App\Core\Api\Workshop\ApiException;
use App\Core\Api\Workshop\Jwt;
use App\Core\Api\Workshop\JwtException;
use App\Core\Api\Workshop\Translator;
use App\Core\Api\Workshop\Validator;
use App\Core\Api\Workshop\WorkshopConfig;
use App\Core\TransactionManager;
use App\Repositories\Workshop\ExecutionRepository;
use App\Repositories\Workshop\ParamRepository;
use App\Services\Workshop\Referentiel\AuditTrail;

/**
 * P7 — tablettes : appairage, identification des personnes, contexte des appels.
 *
 * Une tablette est enregistrée par un responsable (code d'appairage à usage unique, kiosk.pairing_ttl_min)
 * et reçoit un jeton d'appareil ; seuls des condensés SHA-256 sont stockés. Une personne s'identifie
 * par badge (NFC / QR) ou en touchant son nom, puis son code PIN (bcrypt) ; après kiosk.pin_max_attempts
 * erreurs elle est bloquée kiosk.lock_minutes. Elle reçoit un jeton court (kiosk.employee_token_ttl_s)
 * lié à la tablette, pour ses actions. Pointage par QR code : la tablette affiche un QR changeant
 * (kiosk.qr_ttl_s) ; la personne le scanne avec son téléphone, enregistré une fois (nom + PIN), puis
 * entre ou sort d'un geste — sans QR frais, pas de pointage. Tablette de bureau : la personne choisit sa section puis
 * son nom ; le QR est personnel (personne + jour) et seul le téléphone enregistré de cette personne le valide. Biométrie : seulement avec consentement
 * écrit enregistré, et jamais seule (le badge + PIN reste toujours possible).
 */
final class KioskAuthService
{
    public const AUDIENCE = 'tfb-kiosk';
    public const QR_AUDIENCE = 'tfb-clock-qr';
    /** Temps pour finir l'écran de pointage du téléphone après l'expiration du QR (s). */
    private const FINISH_S = 300;
    /** atelier : tablette d'un groupe ; driver : tablette chauffeur ; office : tablette de bureau (section → nom → QR personnel). */
    public const MODES = ['atelier', 'driver', 'office'];
    /** Poste des chauffeurs (n_position.code) : liste de la tablette chauffeur. */
    public const DRIVER_POSITION = 'KIEROWCA';
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private ExecutionRepository $repo,
        private ParamRepository $params,
        private WorkshopConfig $config,
        private TransactionManager $tx,
        private AuditTrail $audit,
    ) {
    }

    /**
     * Contexte d'un appel de tablette. Le groupe : celui de la tablette ; sur une tablette générique (atelier sans groupe,
     * 27/10/2026), celui que la personne a choisi en s'identifiant (jeton, claim grp), sinon le groupe touché à l'accueil
     * (en-tête X-Kiosk-Group, groupe actif) — la production, le stock, les recettes suivent alors ce groupe.
     */
    public function context(string $deviceToken, ?string $employeeToken, string $requestId, Translator $translator, ?int $chosenGroup = null): ApiContext
    {
        if ($deviceToken === '') throw new ApiException('DEVICE_UNAUTHENTICATED', 401);
        $device = $this->repo->deviceByToken(hash('sha256', $deviceToken)) ?? throw new ApiException('DEVICE_UNAUTHENTICATED', 401);
        if (!(int) $device['active']) throw new ApiException('DEVICE_DISABLED', 403);
        $this->repo->touchDevice((int) $device['id']);
        $employeeId = null;
        $tokenGroup = null;
        if ($employeeToken !== null) {
            if ($employeeToken === '') throw new ApiException('EMPLOYEE_UNAUTHENTICATED', 401);
            try {
                $claims = $this->jwt()->decode($employeeToken, self::AUDIENCE);
            } catch (JwtException $e) {
                throw new ApiException($e->getMessage() === 'expired' ? 'EMPLOYEE_SESSION_EXPIRED' : 'EMPLOYEE_UNAUTHENTICATED', 401);
            }
            $employee = $this->repo->employee((int) ($claims['sub'] ?? 0));
            if ((int) ($claims['dev'] ?? 0) !== (int) $device['id'] || $employee === null || !(int) $employee['active']) {
                throw new ApiException('EMPLOYEE_UNAUTHENTICATED', 401);
            }
            $employeeId = (int) $employee['id'];
            $tokenGroup = isset($claims['grp']) && (int) $claims['grp'] > 0 ? (int) $claims['grp'] : null;
        }
        return new ApiContext($requestId, $translator, null, [], ['prod.kiosk' => true], [],
            deviceId: (int) $device['id'], employeeId: $employeeId, deviceGroupId: $this->groupOf($device, $tokenGroup, $chosenGroup));
    }

    /**
     * Le groupe d'un appel : celui du jeton, sinon celui touché à l'accueil, sinon celui de la tablette. Une tablette de
     * production liée à un groupe peut aussi prendre un autre groupe (27/10/2026) ; chauffeur et bureau gardent le leur.
     */
    private function groupOf(array $device, ?int $tokenGroup, ?int $chosenGroup): ?int
    {
        $own = $device['id_group'] !== null ? (int) $device['id_group'] : null;
        if (($device['mode'] ?? 'atelier') !== 'atelier') return $own;
        if ($tokenGroup !== null) return $tokenGroup;
        return $chosenGroup !== null && $chosenGroup !== $own && $this->repo->groupActive($chosenGroup) ? $chosenGroup : $own;
    }

    // --- Responsable : tablettes et identifiants ----------------------------------------------------

    public function devices(): array
    {
        return array_map(fn($d) => [
            'id' => (int) $d['id'], 'name' => $d['name'], 'group_id' => $d['id_group'] !== null ? (int) $d['id_group'] : null,
            'mode' => $d['mode'] ?? 'atelier', 'vehicle_id' => $d['id_carrier_vehicle'] !== null ? (int) $d['id_carrier_vehicle'] : null, 'vehicle_label' => $d['vehicle_label'] ?? null,
            'active' => (bool) $d['active'], 'paired' => (bool) $d['paired'], 'last_seen_at' => $d['last_seen_at'],
            'pairing_pending' => $d['pairing_expires_at'] !== null && $d['pairing_expires_at'] > date('Y-m-d H:i:s'),
        ], $this->repo->devices());
    }

    /** Nouvelle tablette, ou nouvel appairage (l'ancien jeton est révoqué) : le code n'est rendu qu'une fois. */
    public function createDevice(array $body, ApiContext $context, ?int $id = null): array
    {
        $v = (new Validator($body))->only(['name', 'group_id', 'mode', 'vehicle_id', 'active'])
            ->string('name', 100, $id === null)->integer('group_id', false, 1, null, true)->choice('mode', self::MODES, false)
            ->integer('vehicle_id', false, 1, null, true)->boolean('active');
        $this->checkVehicle($v);
        $v->throwIfInvalid();
        $c = $v->clean();
        if ($id !== null && $this->repo->find($id) === null) throw ApiException::notFound('device', $id);
        $code = '';
        for ($i = 0; $i < 8; $i++) $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        $ttl = max(1, (int) $this->params->get('kiosk.pairing_ttl_min', '15'));
        $data = array_intersect_key($c, array_flip(['name', 'active'])) + [
            'pairing_code_hash' => hash('sha256', $code), 'pairing_expires_at' => date('Y-m-d H:i:s', time() + $ttl * 60), 'token_hash' => null,
        ];
        if (array_key_exists('group_id', $c)) $data['id_group'] = $c['group_id'];
        $data = array_merge($data, $this->modeData($c));
        $this->tx->execute(function () use (&$id, $data, $context) {
            if ($id === null) {
                $id = $this->repo->insert($data + ['created_by' => $context->userId, 'active' => 1]);
                $this->audit->record($context, 'create', 'device', $id, null, ['name' => $data['name']]);
            } else {
                $this->repo->update($id, $data);
                $this->audit->record($context, 'pairing', 'device', $id, null, ['token_revoked' => true]);
            }
        });
        return ['id' => $id, 'pairing_code' => $code, 'expires_at' => $data['pairing_expires_at']];
    }

    public function updateDevice(int $id, array $body, ApiContext $context): array
    {
        if (!empty($body['new_pairing_code'])) {
            unset($body['new_pairing_code']);
            return $this->createDevice($body, $context, $id);
        }
        $device = $this->repo->find($id) ?? throw ApiException::notFound('device', $id);
        $v = (new Validator($body))->only(['name', 'group_id', 'mode', 'vehicle_id', 'active'])->string('name', 100, false)->integer('group_id', false, 1, null, true)
            ->choice('mode', self::MODES, false)->integer('vehicle_id', false, 1, null, true)->boolean('active');
        $this->checkVehicle($v);
        $v->throwIfInvalid();
        $c = $v->clean();
        $data = array_intersect_key($c, array_flip(['name', 'active']));
        if (array_key_exists('group_id', $c)) $data['id_group'] = $c['group_id'];
        $data = array_merge($data, $this->modeData($c));
        if (isset($data['active'])) $data['active'] = $data['active'] ? 1 : 0;
        $this->repo->update($id, $data);
        $this->audit->record($context, 'update', 'device', $id, ['active' => (bool) $device['active']], $data);
        return ['id' => $id] + $data;
    }

    /** Badge (le numéro n'est jamais stocké en clair), PIN de 4 à 6 chiffres, consentement biométrique. */
    public function setCredentials(int $employeeId, array $body, ApiContext $context): array
    {
        if ($this->repo->employee($employeeId) === null) throw ApiException::notFound('employee', $employeeId);
        $v = (new Validator($body))->only(['badge', 'pin', 'biometric_consent', 'unlock'])
            ->string('badge', 64, false, true)->string('pin', 6, false, true, '/^\d{4,6}$/', 'INVALID_PIN')->boolean('biometric_consent')->boolean('unlock');
        $v->throwIfInvalid();
        $c = $v->clean();
        $data = ['updated_by' => $context->userId];
        if (array_key_exists('badge', $c)) {
            $hash = $c['badge'] === null || trim($c['badge']) === '' ? null : $this->badgeHash($c['badge']);
            $other = $hash ? $this->repo->credentialByBadge($hash) : null;
            if ($other && (int) $other['id_employee'] !== $employeeId) throw ApiException::validation([['field' => 'badge', 'code' => 'BADGE_TAKEN', 'params' => []]]);
            $data['badge_hash'] = $hash;
        }
        if (array_key_exists('pin', $c)) {
            // [361] Tous les PIN différents (le PIN seul ouvre le profil sur la tablette de bureau) : PIN_TAKEN sinon.
            $data = ($c['pin'] === null ? ['pin_hash' => null, 'pin_lookup' => null, 'pin_conflict' => 0, 'failed_attempts' => 0, 'locked_until' => null]
                : $this->pinCredential($employeeId, $c['pin'])) + $data;
        }
        if (!empty($c['unlock'])) { $data['failed_attempts'] = 0; $data['locked_until'] = null; }
        if (array_key_exists('biometric_consent', $c)) {
            $data['biometric_consent'] = $c['biometric_consent'] ? 1 : 0;
            $data['biometric_consent_at'] = $c['biometric_consent'] ? date('Y-m-d H:i:s') : null;
            $data['biometric_consent_by'] = $c['biometric_consent'] ? $context->userId : null;
        }
        $this->repo->saveCredential($employeeId, $data);
        $this->audit->record($context, 'credentials', 'employee', $employeeId, null,
            ['badge' => array_key_exists('badge_hash', $data) ? ($data['badge_hash'] ? 'set' : 'removed') : 'unchanged', 'pin' => array_key_exists('pin_hash', $data) ? ($data['pin_hash'] ? 'set' : 'removed') : 'unchanged',
             'biometric_consent' => $data['biometric_consent'] ?? null]);
        $cred = $this->repo->credential($employeeId);
        return ['employee_id' => $employeeId, 'has_badge' => $cred['badge_hash'] !== null, 'has_pin' => $cred['pin_hash'] !== null,
            'biometric_consent' => (bool) $cred['biometric_consent'], 'locked' => $cred['locked_until'] !== null && $cred['locked_until'] > date('Y-m-d H:i:s')];
    }

    // --- Tablette -----------------------------------------------------------------------------------

    public function pair(array $body): array
    {
        $code = strtoupper(preg_replace('/[\s-]+/', '', (string) ($body['code'] ?? '')));
        $device = $code === '' ? null : $this->repo->deviceByPairing(hash('sha256', $code));
        if ($device === null || !(int) $device['active']) throw ApiException::validation([['field' => 'code', 'code' => 'PAIRING_CODE_INVALID', 'params' => []]]);
        $token = bin2hex(random_bytes(32));
        $this->repo->update((int) $device['id'], ['token_hash' => hash('sha256', $token), 'pairing_code_hash' => null, 'pairing_expires_at' => null, 'last_seen_at' => date('Y-m-d H:i:s')]);
        return ['device_token' => $token, 'device' => ['id' => (int) $device['id'], 'name' => $device['name'], 'group_id' => $device['id_group'] !== null ? (int) $device['id_group'] : null,
            'mode' => $device['mode'] ?? 'atelier']];
    }

    /**
     * [299] Tablette de bureau ouverte depuis l'ERP par un utilisateur connecté (droit Tablety ou Czas pracy) : appairée
     * d'office, sans code, et réappairée seule si le navigateur perd son jeton. Chaque utilisateur a sa propre tablette
     * de bureau (« Tablet biurowy · login », mode office) : la tablette fixe appairée par code n'est jamais touchée.
     * Rien à faire si le navigateur a déjà un jeton valide ; une tablette bloquée par l'administrateur (active = 0)
     * n'est pas réappairée (écran d'appairage habituel).
     * @return array{device_token:string, device:array{id:int, name:string}}|null
     */
    public function erpOfficePairing(int $userId, string $login, string $currentToken): ?array
    {
        if ($userId <= 0) return null;
        if ($currentToken !== '') {
            $current = $this->repo->deviceByToken(hash('sha256', $currentToken));
            if ($current !== null && (int) $current['active']) return null;
        }
        $name = mb_substr('Tablet biurowy · ' . ($login !== '' ? $login : '#' . $userId), 0, 100);
        $device = $this->repo->erpOfficeDevice($userId, $name);
        if ($device !== null && !(int) $device['active']) return null;
        $token = bin2hex(random_bytes(32));
        $data = ['token_hash' => hash('sha256', $token), 'pairing_code_hash' => null, 'pairing_expires_at' => null, 'last_seen_at' => date('Y-m-d H:i:s')];
        $context = new ApiContext('erp-office-' . bin2hex(random_bytes(4)), new Translator('pl'), $userId);
        $id = $this->tx->execute(function () use ($device, $data, $name, $userId, $context) {
            if ($device === null) {
                $id = $this->repo->insert($data + ['name' => $name, 'mode' => 'office', 'id_group' => null, 'created_by' => $userId, 'active' => 1]);
                $this->audit->record($context, 'create', 'device', $id, null, ['name' => $name, 'mode' => 'office', 'erp_session' => true]);
                return $id;
            }
            $this->repo->update((int) $device['id'], $data);
            $this->audit->record($context, 'pairing', 'device', (int) $device['id'], null, ['erp_session' => true]);
            return (int) $device['id'];
        });
        return ['device_token' => $token, 'device' => ['id' => (int) $id, 'name' => $name]];
    }

    /** Tablette appairée (jeton en en-tête ou en cookie) : nom et groupe — la tablette vérifie au démarrage qu'elle est appairée. */
    public function device(ApiContext $context): array
    {
        $d = $this->repo->find((int) $context->deviceId);
        $mode = $d['mode'] ?? 'atelier';
        // generic : tablette de production sans groupe — groupe → personne → PIN, puis la production du groupe choisi.
        // home_group_id : le groupe de la tablette (group_id peut être un autre groupe touché à l'accueil).
        return ['id' => (int) $context->deviceId, 'name' => $d['name'] ?? null, 'group_id' => $context->deviceGroupId, 'mode' => $mode,
            'home_group_id' => isset($d['id_group']) && $d['id_group'] !== null ? (int) $d['id_group'] : null,
            'generic' => $mode === 'atelier' && ($d['id_group'] ?? null) === null,
            'vehicle_id' => isset($d['id_carrier_vehicle']) ? (int) $d['id_carrier_vehicle'] : null];
    }

    /** Pojazdy do wyboru dla tabletu kierowcy (zarządzanie tabletami). */
    public function vehicles(): array
    {
        return array_map(fn($v) => ['id' => (int) $v['id'], 'label' => trim((string) $v['regis_num']) !== '' ? $v['regis_num'] : (string) $v['carrier'],
            'carrier' => $v['carrier'], 'driver' => $v['driver'] !== '' ? $v['driver'] : null], $this->repo->vehicleChoices());
    }

    private function checkVehicle(Validator $v): void
    {
        if ($v->value('vehicle_id') !== null && !$this->repo->vehicleExists((int) $v->value('vehicle_id'))) {
            $v->add('vehicle_id', 'REFERENCE_NOT_FOUND', ['id' => $v->value('vehicle_id')]);
        }
    }

    /** Tryb tabletu : pracownia (grupa), kierowca (pojazd domyślny ; bez grupy) albo biuro (wszystkie działy ; bez grupy i pojazdu). */
    private function modeData(array $c): array
    {
        $data = [];
        if (array_key_exists('mode', $c)) $data['mode'] = $c['mode'];
        if (array_key_exists('vehicle_id', $c)) $data['id_carrier_vehicle'] = $c['vehicle_id'];
        if (in_array($c['mode'] ?? null, ['driver', 'office'], true)) $data['id_group'] = null;
        if (in_array($c['mode'] ?? null, ['atelier', 'office'], true)) $data['id_carrier_vehicle'] = null;
        return $data;
    }

    /**
     * Personnes proposées sur la tablette, pour s'identifier en touchant son nom : le groupe de la tablette ; tablette
     * chauffeur : les personnes au poste Kierowca-dostawca (toutes les personnes actives si aucun poste n'est encore saisi).
     */
    public function people(ApiContext $context): array
    {
        $device = $this->repo->find((int) $context->deviceId);
        $drivers = [];
        if (($device['mode'] ?? 'atelier') === 'driver') {
            // Tablette chauffeur (27/10/2026) : tout le personnel, les chauffeurs (poste Kierowca) en tête.
            foreach ($this->repo->people(null, self::DRIVER_POSITION) as $p) $drivers[(int) $p['id']] = $p;
            $others = array_filter($this->repo->people(null), fn($p) => !isset($drivers[(int) $p['id']]));
            $rows = array_merge(array_values($drivers), array_values($others));
        } else {
            $rows = $this->repo->people($context->deviceGroupId);
        }
        // since : heure d'entrée du jour (tablette générique : « w pracy od 6:02 »).
        return array_map(fn($p) => ['id' => (int) $p['id'], 'name' => $p['name'], 'has_pin' => (bool) $p['has_pin'], 'clocked_in' => $p['clocked_in_at'] !== null,
            'since' => $p['clocked_in_at'] !== null ? date('G:i', strtotime((string) $p['clocked_in_at'])) : null,
            'driver' => isset($drivers[(int) $p['id']])], $rows);
    }

    /**
     * Groupes de production proposés à l'accueil d'une tablette de production (27/10/2026) : nom dans la langue de la tablette,
     * couleur, personnes et présents ; own = le groupe de la tablette (une tablette de groupe peut en prendre un autre).
     */
    public function groups(ApiContext $context): array
    {
        $device = $this->repo->find((int) $context->deviceId);
        $fixed = isset($device['id_group']) && $device['id_group'] !== null ? (int) $device['id_group'] : null;
        $fr = $context->translator->lang() === 'fr';
        $out = [];
        foreach ($this->repo->kioskGroups() as $g) {
            $out[] = ['id' => (int) $g['id'], 'name' => $fr && trim((string) $g['name_fr']) !== '' ? $g['name_fr'] : $g['name_pl'],
                'color' => $g['color'], 'people' => (int) $g['people'], 'present' => (int) $g['present'], 'own' => (int) $g['id'] === $fixed,
                'bonus' => (bool) ($g['bonus_visible'] ?? false)];
        }
        return $out;
    }

    public function identify(array $body, ApiContext $context): array
    {
        // Tablette de bureau : PIN + signature pour qui n'a pas de téléphone enregistré (kiosk.office_pin_all = 1 : pour tous) ;
        // avec un téléphone, le QR personnel validé sur le téléphone (OFFICE_USE_PHONE, avant le contrôle du PIN).
        $device = $this->repo->find((int) $context->deviceId);
        if (($device['mode'] ?? 'atelier') === 'office' && is_int($body['employee_id'] ?? null) && !$this->officePinAll()
            && $this->repo->activePhones($body['employee_id']) > 0) {
            throw new ApiException('OFFICE_USE_PHONE', 409);
        }
        $tapped = $this->presentByTap($body, $device, $context);
        $employee = $tapped ?? $this->authenticateEmployee($body, (int) $context->deviceId, $context);
        // [361] PIN tapé : son empreinte est posée au passage ; PIN identique à celui d'une autre personne → à changer.
        $change = $tapped === null && isset($body['pin']) && is_string($body['pin']) && $this->settlePin((int) $employee['id'], $body['pin']);
        // Tablette générique : le groupe touché à l'accueil, à défaut le groupe principal de la personne (badge).
        return $this->employeeToken($employee, (int) $context->deviceId, $context->deviceGroupId
            ?? (isset($employee['id_primary_group']) && $employee['id_primary_group'] !== null ? (int) $employee['id_primary_group'] : null))
            + ['pin_change_required' => $change];
    }

    /**
     * [360] Tablette de bureau : la personne sans PIN crée le sien au premier passage (4 à 6 chiffres, pas trop simple) ;
     * la session s'ouvre comme après un PIN (entrée / sortie, questions, signature). PIN déjà posé : PIN_ALREADY_SET
     * (le changer passe par PUT /kiosk/me/pin, avec l'ancien). Créations tracées (audit pin_self_created).
     */
    public function firstPin(int $employeeId, string $pin, ApiContext $context): array
    {
        $employee = $this->repo->employee($employeeId);
        if ($employee === null || !(int) $employee['active']) throw ApiException::notFound('employee', $employeeId);
        $cred = $this->repo->credential($employeeId);
        if ($cred !== null && $cred['pin_hash'] !== null) throw new ApiException('PIN_ALREADY_SET', 409);
        $this->deviceNotLocked((int) $context->deviceId);
        $this->checkPin($pin);
        $this->repo->saveCredential($employeeId, $this->pinCredential($employeeId, $pin, $context));
        $this->audit->record($context, 'pin_self_created', 'employee', $employeeId, null, ['device_id' => (int) $context->deviceId]);
        return $this->employeeToken($employee, (int) $context->deviceId, $context->deviceGroupId);
    }

    /** [360] La personne change son PIN sur la tablette : ancien PIN (mêmes blocages que l'identification) puis nouveau. */
    public function changePin(array $body, ApiContext $context): array
    {
        $v = (new Validator($body))->only(['current_pin', 'pin'])
            ->string('current_pin', 6, true, false, '/^\d{4,6}$/', 'INVALID_PIN')->string('pin', 6, true, false, '/^\d{4,6}$/', 'INVALID_PIN');
        $v->throwIfInvalid();
        $c = $v->clean();
        $employeeId = (int) $context->employeeId;
        $this->authenticateEmployee(['employee_id' => $employeeId, 'pin' => $c['current_pin']], (int) $context->deviceId, $context);
        if ($c['pin'] === $c['current_pin']) throw ApiException::validation([['field' => 'pin', 'code' => 'PIN_SAME', 'params' => []]]);
        $this->checkPin($c['pin']);
        $this->repo->saveCredential($employeeId, $this->pinCredential($employeeId, $c['pin'], $context));
        $this->audit->record($context, 'pin_self_changed', 'employee', $employeeId, null, ['device_id' => (int) $context->deviceId]);
        return ['employee_id' => $employeeId, 'changed' => true];
    }

    /**
     * [361] Tablette de bureau : le PIN seul ouvre le profil. Retrouvé par son empreinte (et, le temps que chacun se
     * reconnecte, parmi les PIN posés avant, en bcrypt). Inconnu : compté sur la tablette (kiosk.office_pin_max_attempts,
     * puis blocage kiosk.lock_minutes — DEVICE_PIN_LOCKED). Deux personnes avec ce PIN : PIN_CHOOSE_NAME (nom puis PIN,
     * puis nouveau PIN). Même réponse et mêmes blocages qu'une identification par nom + PIN.
     */
    public function loginByPin(string $pin, ApiContext $context): array
    {
        if (!preg_match('/^\d{4,6}$/', $pin)) throw ApiException::validation([['field' => 'pin', 'code' => 'INVALID_PIN', 'params' => []]]);
        $deviceId = (int) $context->deviceId;
        $this->deviceNotLocked($deviceId);
        $owners = array_values(array_filter($this->pinOwners($pin), fn($id) => ($e = $this->repo->employee($id)) !== null && (int) $e['active']));
        if (!$owners) $this->devicePinFailure($deviceId, $context);
        $this->repo->update($deviceId, ['pin_failed' => 0, 'pin_locked_until' => null]);
        $cred = count($owners) === 1 ? $this->repo->credential($owners[0]) : null;
        if ($cred === null || (int) $cred['pin_conflict'] === 1) {
            $this->markPinConflict($owners);
            throw new ApiException('PIN_CHOOSE_NAME', 409);
        }
        if ($cred['locked_until'] !== null && $cred['locked_until'] > date('Y-m-d H:i:s')) {
            throw new ApiException('EMPLOYEE_LOCKED', 423, [], ['until' => substr($cred['locked_until'], 11, 5)]);
        }
        if (!$this->officePinAll() && $this->repo->activePhones($owners[0]) > 0) throw new ApiException('OFFICE_USE_PHONE', 409);
        if ($cred['pin_lookup'] === null) $this->repo->saveCredential($owners[0], ['pin_lookup' => $this->pinLookup($pin)]);
        $employee = $this->repo->employee($owners[0]);
        return $this->employeeToken($employee, $deviceId, $context->deviceGroupId) + ['pin_change_required' => false];
    }

    /** [361] Empreinte du PIN (HMAC, clé du serveur) : unique, retrouve la personne sans parcourir tous les bcrypt. */
    public function pinLookup(string $pin): string
    {
        return hash_hmac('sha256', 'pin:' . $pin, $this->config->jwtSecret());
    }

    /**
     * [361] PIN posé (tablette, back-office, création d'employé, chauffeur) : différent de tous les autres, sinon
     * PIN_TAKEN (sur la tablette, compté comme un PIN inconnu : pas de sondage des PIN des autres). @return colonnes
     */
    public function pinCredential(int $employeeId, string $pin, ?ApiContext $context = null): array
    {
        if ($this->pinOwners($pin, $employeeId)) {
            if ($context !== null && $context->deviceId !== null) $this->devicePinFailure((int) $context->deviceId, $context, 'PIN_TAKEN');
            throw ApiException::validation([['field' => 'pin', 'code' => 'PIN_TAKEN', 'params' => []]]);
        }
        return ['pin_hash' => password_hash($pin, PASSWORD_BCRYPT), 'pin_lookup' => $this->pinLookup($pin), 'pin_conflict' => 0,
            'failed_attempts' => 0, 'locked_until' => null];
    }

    /** @return list<int> personnes dont le PIN est $pin : empreinte, puis PIN encore sans empreinte (bcrypt) ; sauf $except. */
    private function pinOwners(string $pin, ?int $except = null): array
    {
        $ids = [];
        $byLookup = $this->repo->credentialByPinLookup($this->pinLookup($pin));
        if ($byLookup !== null) $ids[] = (int) $byLookup['id_employee'];
        foreach ($this->repo->pinsWithoutLookup() as $c) {
            if (password_verify($pin, (string) $c['pin_hash'])) $ids[] = (int) $c['id_employee'];
        }
        return array_values(array_filter(array_unique($ids), fn($id) => $id !== $except));
    }

    /** Identification par nom + PIN : empreinte posée si libre ; PIN partagé avec une autre personne → conflit. @return bool à changer */
    private function settlePin(int $employeeId, string $pin): bool
    {
        $cred = $this->repo->credential($employeeId);
        if ($cred === null) return false;
        if ((int) $cred['pin_conflict'] === 1) return true;
        if ($cred['pin_lookup'] !== null) return false;
        $others = $this->pinOwners($pin, $employeeId);
        if ($others) {
            $this->markPinConflict(array_merge([$employeeId], $others));
            return true;
        }
        $this->repo->saveCredential($employeeId, ['pin_lookup' => $this->pinLookup($pin)]);
        return false;
    }

    /** Même PIN pour plusieurs personnes : plus de connexion par PIN seul pour elles, nouveau PIN à la prochaine connexion. */
    private function markPinConflict(array $ids): void
    {
        foreach (array_unique($ids) as $id) $this->repo->saveCredential((int) $id, ['pin_lookup' => null, 'pin_conflict' => 1]);
    }

    private function deviceNotLocked(int $deviceId): void
    {
        $until = $this->repo->find($deviceId)['pin_locked_until'] ?? null;
        if ($until !== null && $until > date('Y-m-d H:i:s')) throw new ApiException('DEVICE_PIN_LOCKED', 423, [], ['until' => substr((string) $until, 11, 5)]);
    }

    /** PIN inconnu (ou déjà pris) tapé sur la tablette : compté ; au-delà de kiosk.office_pin_max_attempts, tablette bloquée. */
    private function devicePinFailure(int $deviceId, ApiContext $context, string $code = 'PIN_UNKNOWN'): void
    {
        $failed = (int) ($this->repo->find($deviceId)['pin_failed'] ?? 0) + 1;
        $max = max(1, (int) $this->params->get('kiosk.office_pin_max_attempts', '5'));
        $lock = $failed >= $max ? date('Y-m-d H:i:s', time() + max(1, (int) $this->params->get('kiosk.lock_minutes', '15')) * 60) : null;
        $this->repo->update($deviceId, ['pin_failed' => $lock ? 0 : $failed, 'pin_locked_until' => $lock]);
        $this->audit->record($context, 'pin_unknown', 'device', $deviceId, null, ['locked' => $lock !== null, 'code' => $code]);
        if ($lock) throw new ApiException('DEVICE_PIN_LOCKED', 423, [], ['until' => substr($lock, 11, 5)]);
        if ($code === 'PIN_UNKNOWN') throw new ApiException('PIN_UNKNOWN', 401, [], ['left' => $max - $failed]);
    }

    /** PIN choisi par la personne : 4 à 6 chiffres, ni un seul chiffre répété (1111) ni une suite (1234, 9876). */
    private function checkPin(string $pin): void
    {
        if (!preg_match('/^\d{4,6}$/', $pin)) throw ApiException::validation([['field' => 'pin', 'code' => 'INVALID_PIN', 'params' => []]]);
        $steps = array_unique(array_map(fn($i) => (int) $pin[$i + 1] - (int) $pin[$i], range(0, strlen($pin) - 2)));
        if (count($steps) === 1 && in_array($steps[0], [-1, 0, 1], true)) {
            throw ApiException::validation([['field' => 'pin', 'code' => 'PIN_TOO_SIMPLE', 'params' => []]]);
        }
    }

    /**
     * Sprawdzenie PIN-u bez otwierania sesji [232] (« Przeczytane » komunikatu kierownika na tablecie) : te same zasady
     * co przy logowaniu (blokada po kiosk.pin_max_attempts błędach). @return array pracownik (id, …)
     */
    public function verifyPin(array $body, ApiContext $context): array
    {
        return $this->authenticateEmployee(['employee_id' => $body['employee_id'] ?? null, 'pin' => $body['pin'] ?? null], (int) $context->deviceId, $context);
    }

    /**
     * Nowy jeton osoby już zidentyfikowanej (jeton jeszcze ważny) : tablet przedłuża sesję, póki osoba
     * pracuje (wpisywanie partii, zdjęcia) ; bezczynność nadal wylogowuje (kiosk.idle_logout_s).
     */
    public function refresh(ApiContext $context): array
    {
        $employee = $this->repo->employee((int) $context->employeeId);
        if ($employee === null || !(int) $employee['active']) throw new ApiException('EMPLOYEE_UNAUTHENTICATED', 401);
        return $this->employeeToken($employee, (int) $context->deviceId, $context->deviceGroupId);
    }

    private function employeeToken(array $employee, int $deviceId, ?int $groupId = null): array
    {
        $now = time();
        $device = $this->repo->find($deviceId);
        // Groupe touché à l'accueil (tablette générique, ou tablette de groupe sur un autre groupe) : il voyage dans le jeton (claim grp).
        $own = ($device['id_group'] ?? null) !== null ? (int) $device['id_group'] : null;
        $claimGroup = ($device['mode'] ?? 'atelier') === 'atelier' && $groupId !== null && $groupId !== $own ? ['grp' => $groupId] : [];
        // Tablette chauffeur : la session dure la tournée (driver.session_hours) ; atelier : jeton court prolongé en activité.
        $ttl = ($device['mode'] ?? 'atelier') === 'driver'
            ? max(1, min(24, (int) $this->params->get('driver.session_hours', '12'))) * 3600
            : max(30, (int) $this->params->get('kiosk.employee_token_ttl_s', '120'));
        return [
            'employee_token' => $this->jwt()->encode(['iss' => self::AUDIENCE, 'aud' => self::AUDIENCE, 'sub' => (string) $employee['id'], 'dev' => $deviceId,
                'iat' => $now, 'nbf' => $now, 'exp' => $now + $ttl, 'jti' => bin2hex(random_bytes(8))] + $claimGroup),
            'expires_in' => $ttl,
            'employee' => ['id' => (int) $employee['id'], 'name' => $employee['name']],
            'group_id' => $claimGroup['grp'] ?? $own,
        ];
    }

    // --- Pointage par QR code scanné avec son téléphone ---------------------------------------------

    /**
     * QR code affiché par la tablette : jeton signé de la tablette, court (kiosk.qr_ttl_s) ; l'adresse
     * encodée est {base}/kiosk/scan#t=… (le fragment n'est jamais envoyé au serveur ni journalisé).
     */
    public function qr(ApiContext $context, string $base): array
    {
        $ttl = max(20, (int) $this->params->get('kiosk.qr_ttl_s', '90'));
        // Tablette de groupe sur un autre groupe : le téléphone propose les personnes de ce groupe-là (claim grp).
        $own = $this->repo->find((int) $context->deviceId)['id_group'] ?? null;
        $grp = $own !== null && $context->deviceGroupId !== null && $context->deviceGroupId !== (int) $own ? ['grp' => $context->deviceGroupId] : [];
        return $this->qrPayload(['dev' => (int) $context->deviceId] + $grp, $base, $ttl)
            + ['refresh_s' => max(5, min($ttl - 10, (int) $this->params->get('kiosk.qr_refresh_s', '20')))];
    }

    /**
     * Tablette de bureau : QR personnel (personne + jour du serveur), valable kiosk.office_qr_ttl_s ; seul le téléphone
     * enregistré de cette personne peut le valider (QR_OTHER_PERSON sinon), et seulement ce jour-là.
     */
    public function personalQr(ApiContext $context, int $employeeId, string $base): array
    {
        $ttl = max(30, (int) $this->params->get('kiosk.office_qr_ttl_s', '120'));
        return $this->qrPayload(['dev' => (int) $context->deviceId, 'emp' => $employeeId, 'day' => date('Y-m-d')], $base, $ttl)
            + ['refresh_s' => max(10, $ttl - 15)];
    }

    /**
     * [275] QR personnel affiché par l'ERP lui-même (entrée / sortie de la journée) : signé au nom de l'appareil interne de
     * l'ERP (erp.qr_device_id, mode office) ; le téléphone le valide exactement comme celui de la tablette de bureau.
     */
    public function erpQr(int $deviceId, int $employeeId, string $base, int $ttl): array
    {
        $ttl = max(30, min(600, $ttl));
        return $this->qrPayload(['dev' => $deviceId, 'emp' => $employeeId, 'day' => date('Y-m-d')], $base, $ttl) + ['refresh_s' => max(10, $ttl - 15)];
    }

    /** [300] QR de connexion à l'ERP : numéro de la demande (lgn) et, si choisie sur la page, la personne (emp). */
    public function erpLoginQr(int $deviceId, int $requestId, string $base, int $ttl, ?int $employeeId = null): array
    {
        $ttl = max(30, min(600, $ttl));
        // Personne choisie sur la page (emp) : seul son téléphone valide (QR_OTHER_PERSON), premier scan : son PIN seulement.
        $claims = ['dev' => $deviceId, 'lgn' => $requestId] + ($employeeId !== null ? ['emp' => $employeeId] : []) + ['day' => date('Y-m-d')];
        return $this->qrPayload($claims, $base, $ttl) + ['refresh_s' => max(10, $ttl - 20)];
    }

    /** [300] Demande de connexion portée par un QR valide (null : QR d'une tablette ou personnel). */
    public function loginRequestOf(string $qr): ?int
    {
        $this->deviceFromQr($qr);
        $claims = $this->jwt()->decode($this->qrJwt($qr), self::QR_AUDIENCE);
        return isset($claims['lgn']) && (int) $claims['lgn'] > 0 ? (int) $claims['lgn'] : null;
    }

    /**
     * Jeton signé gardé sur le serveur (n_kiosk_qr), adresse courte {base}/kiosk/scan#t=CODE (le fragment n'est jamais
     * envoyé au serveur) et matrice du QR. [355] Le jeton complet dans l'adresse donnait un QR de 73×73 modules, lu
     * lentement ou pas du tout sur l'écran d'une tablette ; le code (11 caractères) donne un QR d'environ 33×33.
     * Première lettre : L connexion ERP, M connexion d'une personne choisie, P personnel, Q tablette (le téléphone choisit son écran sans lire le jeton).
     */
    private function qrPayload(array $claims, string $base, int $ttl): array
    {
        $base = rtrim(trim($base), '/');
        if (!preg_match('#^https?://[^\s"<>]{1,200}$#', $base)) throw ApiException::validation([['field' => 'base', 'code' => 'INVALID_URL', 'params' => []]]);
        $now = time();
        $token = $this->jwt()->encode(['iss' => self::AUDIENCE, 'aud' => self::QR_AUDIENCE] + $claims + ['iat' => $now, 'nbf' => $now - 5, 'exp' => $now + $ttl, 'jti' => bin2hex(random_bytes(6))]);
        $code = isset($claims['lgn']) ? (isset($claims['emp']) ? 'M' : 'L') : (isset($claims['emp']) ? 'P' : 'Q');
        for ($i = 0; $i < 10; $i++) $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        $this->repo->saveQrCode($code, $token, $ttl);
        $url = $base . '/kiosk/scan#t=' . $code;
        $code = new \TCPDF2DBarcode($url, 'QRCODE,M');
        $matrix = $code->getBarcodeArray();
        return [
            'url' => $url, 'expires_in' => $ttl,
            'size' => (int) $matrix['num_cols'], 'rows' => array_map(fn($row) => implode('', array_map(fn($v) => $v ? '1' : '0', $row)), $matrix['bcode']),
        ];
    }

    /** Contexte d'un appel avec un QR frais de la tablette (preuve de présence sur place). */
    public function qrContext(string $qr, string $requestId, Translator $translator, bool $late = false): ApiContext
    {
        [$device, $qrEmployee, $qrGroup] = $this->deviceFromQr($qr, $late);
        // QR personnel (tablette de bureau) : la personne du QR porte le contexte (liste et enregistrement limités à elle).
        return new ApiContext($requestId, $translator, null, [], ['prod.kiosk' => true], [],
            deviceId: (int) $device['id'], employeeId: $qrEmployee, deviceGroupId: $qrGroup ?? ($device['id_group'] !== null ? (int) $device['id_group'] : null));
    }

    /** Appel d'un téléphone enregistré, avec un QR frais de la tablette. */
    /**
     * $finishing : enregistrement d'une entrée / sortie (questions, photo, signature prennent du temps) — un QR expiré depuis
     * moins de FINISH_S passe si ce téléphone a ouvert l'écran quand le QR était encore valable. Tout le reste : QR frais.
     */
    public function phoneContext(string $phoneToken, string $qr, string $requestId, Translator $translator, bool $finishing = false): ApiContext
    {
        if ($phoneToken === '') throw new ApiException('PHONE_UNAUTHENTICATED', 401);
        $phone = $this->repo->phoneByHash(hash('sha256', $phoneToken)) ?? throw new ApiException('PHONE_UNAUTHENTICATED', 401);
        $days = max(1, (int) $this->params->get('kiosk.phone_token_days', '180'));
        if ($phone['revoked_at'] !== null || strtotime($phone['created_at']) < time() - $days * 86400) throw new ApiException('PHONE_REVOKED', 401);
        $employee = $this->repo->employee((int) $phone['id_employee']);
        if ($employee === null || !(int) $employee['active']) throw new ApiException('PHONE_REVOKED', 401);
        $late = $finishing && $this->finishingInTime($qr, $phone['last_used_at']);
        $context = $this->qrContext($qr, $requestId, $translator, $late);
        if ($context->employeeId !== null && $context->employeeId !== (int) $employee['id']) $this->otherPerson($context->employeeId);
        if (!$late) $this->repo->touchPhone((int) $phone['id']); // un passage tardif ne prolonge pas le délai
        return new ApiContext($requestId, $translator, null, [], ['prod.kiosk' => true], [],
            deviceId: $context->deviceId, employeeId: (int) $employee['id'], deviceGroupId: $context->deviceGroupId);
    }

    /** Personnes proposées au premier scan (groupe de la tablette qui affiche le QR). */
    public function phonePeople(ApiContext $context): array
    {
        // QR personnel : seulement la personne du QR (son PIN au premier scan).
        $people = $context->employeeId !== null
            ? array_values(array_filter($this->repo->people(null), fn($p) => (int) $p['id'] === $context->employeeId))
            : $this->repo->people($context->deviceGroupId);
        return array_map(fn($p) => ['id' => (int) $p['id'], 'name' => $p['name'], 'has_pin' => (bool) $p['has_pin']], $people);
    }

    /** Premier scan : la personne choisit son nom (ou badge) et donne son PIN ; le téléphone reçoit son jeton. */
    public function enrollPhone(array $body, ApiContext $context, ?string $userAgent): array
    {
        if ($context->employeeId !== null && isset($body['employee_id']) && (int) $body['employee_id'] !== $context->employeeId) $this->otherPerson($context->employeeId);
        $employee = $this->authenticateEmployee($body, (int) $context->deviceId, $context);
        if ($context->employeeId !== null && (int) $employee['id'] !== $context->employeeId) $this->otherPerson($context->employeeId);
        $token = bin2hex(random_bytes(32));
        $label = $userAgent ? mb_substr(trim(preg_replace('/\s+/', ' ', $userAgent)), 0, 120) : null;
        $id = $this->tx->execute(function () use ($employee, $token, $label, $context) {
            $id = $this->repo->insertPhone((int) $employee['id'], hash('sha256', $token), $label);
            $this->audit->record($context, 'phone_enrolled', 'employee', (int) $employee['id'], null, ['phone_id' => $id, 'device_id' => (int) $context->deviceId]);
            return $id;
        });
        return ['phone_token' => $token, 'employee' => ['id' => (int) $employee['id'], 'name' => $employee['name']],
            'expires_in_days' => max(1, (int) $this->params->get('kiosk.phone_token_days', '180'))];
    }

    public function revokePhones(int $employeeId, ApiContext $context): array
    {
        if ($this->repo->employee($employeeId) === null) throw ApiException::notFound('employee', $employeeId);
        $count = $this->repo->revokePhones($employeeId);
        $this->audit->record($context, 'phones_revoked', 'employee', $employeeId, null, ['count' => $count]);
        return ['employee_id' => $employeeId, 'revoked' => $count];
    }

    /** @return array{0: array, 1: ?int} tablette du QR et personne du QR personnel (null : QR de groupe) */
    private function deviceFromQr(string $qr, bool $late = false): array
    {
        if ($qr === '') throw new ApiException('QR_INVALID', 401);
        $qr = $this->qrJwt($qr);
        try {
            $claims = $this->jwt()->decode($qr, self::QR_AUDIENCE, $late ? self::expiry($qr) : null);
        } catch (JwtException $e) {
            throw new ApiException($e->getMessage() === 'expired' ? 'QR_EXPIRED' : 'QR_INVALID', 401);
        }
        $device = $this->repo->find((int) ($claims['dev'] ?? 0));
        if ($device === null || !(int) $device['active'] || $device['token_hash'] === null) throw new ApiException('QR_INVALID', 401);
        // QR personnel : valable seulement le jour où il a été affiché.
        if (isset($claims['day']) && $claims['day'] !== date('Y-m-d')) throw new ApiException('QR_EXPIRED', 401);
        $group = isset($claims['grp']) && (int) $claims['grp'] > 0 && $this->repo->groupActive((int) $claims['grp']) ? (int) $claims['grp'] : null;
        return [$device, isset($claims['emp']) ? (int) $claims['emp'] : null, $group];
    }

    /** QR expiré depuis peu, et ce téléphone s'en est servi (écran ouvert) pendant qu'il était valable. */
    private function finishingInTime(string $qr, ?string $lastUsedAt): bool
    {
        if ($qr === '' || $lastUsedAt === null) return false;
        $exp = self::expiry($jwt = $this->qrJwt($qr));
        if ($exp === null || time() <= $exp || time() > $exp + self::FINISH_S) return false;
        try {
            $claims = $this->jwt()->decode($jwt, self::QR_AUDIENCE, $exp);
        } catch (JwtException) {
            return false;
        }
        $used = strtotime($lastUsedAt);
        return $used >= (int) ($claims['iat'] ?? $exp) && $used <= $exp;
    }

    /** Fin de validité écrite dans le jeton (la signature est vérifiée par decode). */
    private static function expiry(string $jwt): ?int
    {
        $claims = json_decode((string) base64_decode(strtr(explode('.', $jwt)[1] ?? '', '-_', '+/')), true);
        return is_int($claims['exp'] ?? null) ? $claims['exp'] : null;
    }

    /** [355] Code court du QR → jeton signé gardé sur le serveur ; un jeton complet (QR affiché avant la mise à jour) passe tel quel. */
    private function qrJwt(string $qr): string
    {
        if (!preg_match('/^[LMPQ][A-Z2-9]{10}$/', strtoupper($qr))) return $qr;
        return $this->repo->qrToken(strtoupper($qr)) ?? throw new ApiException('QR_INVALID', 401);
    }

    /** Le QR personnel d'une autre personne : refus avec son nom (le téléphone n'est pas le sien). */
    private function otherPerson(int $employeeId): never
    {
        throw new ApiException('QR_OTHER_PERSON', 403, [], ['name' => $this->repo->employee($employeeId)['name'] ?? '?']);
    }

    /** Badge ou personne + PIN, avec blocage après kiosk.pin_max_attempts erreurs. */
    private function authenticateEmployee(array $body, int $deviceId, ApiContext $context): array
    {
        $v = (new Validator($body))->only(['badge', 'employee_id', 'pin'])
            ->string('badge', 64, false)->integer('employee_id', false, 1)->string('pin', 6, true, false, '/^\d{4,6}$/', 'INVALID_PIN');
        $v->throwIfInvalid();
        $c = $v->clean();
        if (!isset($c['badge']) && !isset($c['employee_id'])) throw ApiException::validation([['field' => 'badge', 'code' => 'REQUIRED', 'params' => []]]);
        $cred = isset($c['badge']) ? $this->repo->credentialByBadge($this->badgeHash($c['badge'])) : $this->repo->credential((int) $c['employee_id']);
        if ($cred === null && isset($c['badge'])) throw new ApiException('BADGE_UNKNOWN', 401);
        $employeeId = $cred !== null ? (int) $cred['id_employee'] : (int) $c['employee_id'];
        $employee = $this->repo->employee($employeeId);
        if ($employee === null || !(int) $employee['active']) throw new ApiException('BADGE_UNKNOWN', 401);
        if ($cred === null || $cred['pin_hash'] === null) throw new ApiException('PIN_NOT_SET', 409);
        if ($cred['locked_until'] !== null && $cred['locked_until'] > date('Y-m-d H:i:s')) {
            throw new ApiException('EMPLOYEE_LOCKED', 423, [], ['until' => substr($cred['locked_until'], 11, 5)]);
        }
        if (!password_verify($c['pin'], $cred['pin_hash'])) {
            $failed = (int) $cred['failed_attempts'] + 1;
            $max = max(1, (int) $this->params->get('kiosk.pin_max_attempts', '5'));
            $lock = $failed >= $max ? date('Y-m-d H:i:s', time() + max(1, (int) $this->params->get('kiosk.lock_minutes', '15')) * 60) : null;
            $this->repo->saveCredential($employeeId, ['failed_attempts' => $lock ? 0 : $failed, 'locked_until' => $lock]);
            $this->audit->record($context, 'pin_failed', 'employee', $employeeId, null, ['device_id' => $deviceId, 'locked' => $lock !== null]);
            throw $lock ? new ApiException('EMPLOYEE_LOCKED', 423, [], ['until' => substr($lock, 11, 5)]) : new ApiException('PIN_INVALID', 401, [], ['left' => $max - $failed]);
        }
        if ((int) $cred['failed_attempts'] > 0) $this->repo->saveCredential($employeeId, ['failed_attempts' => 0, 'locked_until' => null]);
        return $employee;
    }

    /**
     * Tablette de production (27/10/2026) : l'entrée se fait au bureau (QR téléphone ou PIN + signature) ; ici la personne
     * présente du groupe touche son nom, sans PIN (kiosk.production_tap_present = 1). Absente : EMPLOYEE_NOT_PRESENT ;
     * paramètre coupé, badge ou PIN fourni : le chemin habituel (PIN).
     */
    private function presentByTap(array $body, ?array $device, ApiContext $context): ?array
    {
        if (array_key_exists('pin', $body) || isset($body['badge']) || !is_int($body['employee_id'] ?? null)) return null;
        if (($device['mode'] ?? 'atelier') !== 'atelier' || $this->params->get('kiosk.production_tap_present', '1') !== '1') return null;
        $id = $body['employee_id'];
        $employee = $this->repo->employee($id);
        if ($employee === null || !(int) $employee['active']) throw new ApiException('BADGE_UNKNOWN', 401);
        $present = array_filter($this->repo->people($context->deviceGroupId), fn($p) => (int) $p['id'] === $id && $p['clocked_in_at'] !== null);
        if (!$present) throw new ApiException('EMPLOYEE_NOT_PRESENT', 409);
        $this->audit->record($context, 'tap_present', 'employee', $id, null, ['device_id' => (int) $context->deviceId]);
        return $employee;
    }

    /** kiosk.office_pin_all : PIN + signature sur la tablette de bureau aussi pour les personnes avec un téléphone. */
    public function officePinAll(): bool
    {
        return $this->params->get('kiosk.office_pin_all', '0') === '1';
    }

    public function badgeHash(string $badge): string
    {
        $normalized = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $badge));
        return hash_hmac('sha256', $normalized, $this->config->jwtSecret());
    }

    private function jwt(): Jwt
    {
        return new Jwt($this->config->jwtSecret());
    }
}
