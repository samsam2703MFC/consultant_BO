<?php
declare(strict_types=1);

namespace App\Services\Client\Complaint;

/** Immutable decision snapshot. Credentials never belong to its public body. */
final class ComplaintUpdateMessage
{
    public static function fromComplaint(array $complaint, string $shopUid): array
    {
        $payload = [
            'update_contract' => 2,
            'complaint_type' => $complaint['complaint_type'] ?? 'PRODUCT',
            'complaint_key' => $complaint['complaint_key'] ?? null,
            'acceptance_status' => $complaint['acceptance_status'] ?? null,
            'production_response' => $complaint['production_response'] ?? '',
            'closed_on' => $complaint['closed_on'] ?? null,
            'franchisee_uid' => $shopUid,
        ];
        if ($payload['complaint_type'] === 'PRODUCT') {
            $payload['compensation_method'] = $complaint['compensation_method'] ?? null;
            $payload['accepted_qty'] = $payload['acceptance_status'] === 'REJECTED' ? 0 : ($complaint['accepted_quantity'] ?? null);
        }
        $message = self::fromPayload($payload);
        if (isset($message['accepted_qty'], $complaint['product_quantity']) && $message['accepted_qty'] > (float) $complaint['product_quantity']) {
            throw new \DomainException('INVALID_COMPLAINT_ACCEPTED_QUANTITY');
        }
        return $message;
    }

    /** La décision telle que la boutique la reçoit ; $shopQty : quantité acceptée dans l'unité de la boutique, sinon celle de l'ERP. */
    public static function forShop(array $complaint, string $shopUid, ?float $shopQty = null): array
    {
        if (($complaint['complaint_type'] ?? 'PRODUCT') === 'PRODUCT') {
            // Une réclamation « en vérification » n'a pas encore de quantité : 0.
            $complaint['accepted_quantity'] = $shopQty ?? $complaint['accepted_quantity'] ?? 0;
            $complaint['compensation_method'] = ($complaint['compensation_method'] ?? '') !== '' ? $complaint['compensation_method'] : null;
        }
        return self::fromComplaint($complaint, $shopUid);
    }

    /** Décision contenue dans un message en file, avec la quantité de l'ERP : à comparer avec forShop() de la réclamation actuelle. */
    public static function snapshot(array $payload): array
    {
        if (isset($payload['accepted_qty'], $payload['erp_accepted_qty'])) { $payload['accepted_qty'] = $payload['erp_accepted_qty']; }
        $message = self::fromPayload($payload);
        unset($message['delivery_sequence'], $message['delivery_event']);
        $message['update_contract'] = 2;
        return $message;
    }

    public static function fromPayload(array $payload): array
    {
        if (isset($payload['update_contract']) && !in_array($payload['update_contract'], [2,3], true)) {
            throw new \DomainException('UNSUPPORTED_COMPLAINT_UPDATE_CONTRACT');
        }
        if (in_array($payload['update_contract'] ?? null, [2,3], true)) {
            foreach (['complaint_type', 'complaint_key', 'franchisee_uid', 'acceptance_status', 'production_response', 'closed_on'] as $required) {
                if (!array_key_exists($required, $payload)) { throw new \DomainException('INVALID_COMPLAINT_UPDATE'); }
            }
        }
        // A missing quantity in an old snapshot cannot safely be reconstructed from today's decision.
        if (!isset($payload['complaint_type']) && !array_key_exists('accepted_qty', $payload)) {
            throw new \DomainException('LEGACY_COMPLAINT_UPDATE_REQUIRES_REPAIR');
        }
        $type = $payload['complaint_type'] ?? 'PRODUCT';
        if (!in_array($type, ['PRODUCT', 'NON_PRODUCT'], true)
            || !self::identifier($payload['complaint_key'] ?? null)
            || !self::identifier($payload['franchisee_uid'] ?? null)
            || !in_array($payload['acceptance_status'] ?? null, ['NEW', 'IN_REVIEW', 'ACCEPTED', 'REJECTED'], true)
            || (isset($payload['production_response']) && !is_string($payload['production_response']))
            || !self::validDate($payload['closed_on'] ?? null)) {
            throw new \DomainException('INVALID_COMPLAINT_UPDATE');
        }
        $body = [
            'update_contract' => $payload['update_contract'] ?? 2, 'complaint_type' => $type,
            'shop_uid' => $payload['franchisee_uid'], 'complaint_key' => $payload['complaint_key'],
            'acceptance_status' => $payload['acceptance_status'],
            'production_response' => $payload['production_response'] ?? '',
            // The API currently treats this ERP-only field as informational, not persisted.
            'closed_on' => $payload['closed_on'] ?? null, 'franchisee_uid' => $payload['franchisee_uid'],
        ];
        if ($type === 'PRODUCT') {
            if (!array_key_exists('accepted_qty', $payload) || !self::quantity($payload['accepted_qty'])) {
                throw new \DomainException(isset($payload['update_contract']) ? 'INVALID_COMPLAINT_ACCEPTED_QUANTITY' : 'LEGACY_COMPLAINT_UPDATE_REQUIRES_REPAIR');
            }
            $method = $payload['compensation_method'] ?? null;
            if ($method === 'CREDIT') { $method = 'CREDIT_NOTE'; }
            if ($method !== null && !in_array($method, ['REPLACEMENT', 'CREDIT_NOTE', 'REFUND', 'OTHER'], true)) {
                throw new \DomainException('INVALID_COMPLAINT_COMPENSATION');
            }
            $body['compensation_method'] = $method;
            $qty = 0 + $payload['accepted_qty'];
            $body['accepted_qty'] = floor((float) $qty) == $qty ? (int) $qty : (float) $qty;
            if ($body['acceptance_status'] === 'REJECTED' && $body['accepted_qty'] != 0) {
                throw new \DomainException('INVALID_COMPLAINT_ACCEPTED_QUANTITY');
            }
        }
        if (($payload['update_contract']??null)===3) {
            if (!is_int($payload['delivery_sequence']??null)||$payload['delivery_sequence']<=0
                ||!is_string($payload['delivery_event']??null)||!preg_match('/^[a-f0-9]{64}$/D',$payload['delivery_event'])) {
                throw new \DomainException('INVALID_COMPLAINT_DELIVERY');
            }
            $body['delivery_sequence']=$payload['delivery_sequence']; $body['delivery_event']=$payload['delivery_event'];
        }
        return $body;
    }

    public static function validateCredentials(mixed $secret, mixed $url): void
    {
        if (!is_string($secret) || !preg_match('/^[a-f0-9]{64}$/iD', $secret)
            || !is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)
            || !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null
            || preg_match('/[\r\n]/', $url)) {
            throw new \DomainException('INVALID_COMPLAINT_CALLBACK_CREDENTIALS');
        }
    }

    public static function acknowledged(int $status, string $response): bool
    {
        $body = json_decode($response, true);
        return $status >= 200 && $status < 300 && is_array($body) && ($body['ok'] ?? null) === true
            && (($body['updated'] ?? null) === true || (is_int($body['updated'] ?? null) && $body['updated'] >= 0));
    }

    public static function acknowledgedDelivery(int $status,string $response,array $expected): bool
    {
        if (!self::acknowledged($status,$response)) { return false; }
        $body=json_decode($response,true);
        return ($body['update_contract']??null)===3 && ($body['delivery_sequence']??null)===$expected['delivery_sequence']
            && ($body['delivery_event']??null)===$expected['delivery_event'] && ($body['superseded']??null)===false;
    }

    private static function identifier(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && strlen($value) <= 255 && !preg_match('/[\x00-\x20\x7f]/', $value);
    }

    private static function quantity(mixed $value): bool
    {
        return (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^\d+(?:\.\d+)?$/D', $value)))
            && is_finite((float) $value) && $value >= 0 && $value <= 2147483647;
    }

    public static function validDate(mixed $value): bool
    {
        if ($value === null) { return true; }
        if (!is_string($value) || !preg_match('/^[1-9]\d{3}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value)) { return false; }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
        return $date !== false && $date->format('Y-m-d H:i:s') === $value;
    }
}
