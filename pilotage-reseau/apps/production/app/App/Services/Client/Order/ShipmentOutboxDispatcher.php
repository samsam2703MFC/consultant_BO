<?php
declare(strict_types=1);

namespace App\Services\Client\Order;

use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\ShipmentOutboxRepository;

/**
 * File « Wysyłka → sklep » (webhook_outbox_shipments) : messages « shipment.sent » aux boutiques des franchisés, mis en
 * file par Wyślij dzień, « Powiadom sklep » et « Wyślij ponownie dane z WDT » (InTransitPusher). Envoi et lecture de la
 * réponse repris de ProductionApp (ShipmentRetryService) :
 *  - chaque ligne est louée (ShipmentOutboxRepository::claim, verrou de connexion) : Bin/shipments_retry.php et
 *    Bin/mail_dispatch.php peuvent tourner en même temps sans double envoi ;
 *  - le JSON enregistré part tel quel (jamais relu dans le WDT), signé HMAC-SHA256 avec la clé de la boutique ;
 *  - envoyé = accusé applicatif ({"status":"acknowledged"} ou doublon {"ok":true,"dup":true}), pas un simple 2xx ;
 *  - 409 ORDER_ALREADY_DELIVERED / DELIVERY_LOCKED, réception déjà verrouillée ici, adresse ou JSON invalide : erreur
 *    définitive (« failed », Stan wysyłek), plus aucune tentative ; la réception est verrouillée localement ;
 *  - sans clé de boutique valable (copie de test : identifiants effacés), rien ne part : la ligne est reportée.
 * Dans last_error, seulement des codes (ShipmentOutboxRepository::ERROR_CODES), jamais la réponse ni la signature.
 */
class ShipmentOutboxDispatcher
{
    /** Reports après échec : 1 min, 5 min, 15 min, 1 h, 6 h, 24 h ; ensuite « failed » (Stan wysyłek › Ponów). */
    public const BACKOFF = [60, 300, 900, 3600, 21600, 86400];
    /** Réponses de la boutique qui arrêtent les tentatives (réception commencée ou terminée). */
    public const TERMINAL = ['ORDER_ALREADY_DELIVERED', 'DELIVERY_LOCKED'];

    public function __construct(private ShipmentOutboxRepository $outbox, private ClientRepository $clients)
    {
    }

    /** Accusé de la boutique : réponse 2xx avec traitement confirmé (ou doublon d'un message déjà appliqué). */
    public static function acknowledged(int $status, string $body): bool
    {
        $data = json_decode($body, true);
        return $status >= 200 && $status < 300 && is_array($data)
            && (($data['status'] ?? null) === 'acknowledged' || (($data['ok'] ?? null) === true && ($data['dup'] ?? null) === true));
    }

    /** @return array{sent:int, postponed:int, failed:int, busy:int, errors:int} busy = louée par un autre worker */
    public function dispatchDue(int $limit = 50): array
    {
        $result = ['sent' => 0, 'postponed' => 0, 'failed' => 0, 'busy' => 0, 'errors' => 0];
        foreach ($this->outbox->fetchDue($limit) ?: [] as $candidate) {
            $id = (int) $candidate['id'];
            if (!$this->outbox->claim($id)) { $result['busy']++; continue; }
            $row = $candidate;
            try {
                $row = $this->outbox->claimed($id);
                $client = $this->clients->first(['franchisee_uid' => $row['shop_uid']]);
                $credentials = json_decode((string) ($client['credentials'] ?? ''), true);
                $secret = is_array($credentials) ? ($credentials['secret'] ?? null) : null;
                if (!is_string($secret) || !preg_match('/^[a-f0-9]{64}$/iD', $secret)) {
                    throw new \RuntimeException('SHIPMENT_INVALID_CREDENTIALS');   // reportée : la clé peut revenir
                }
                $data = json_decode((string) $row['payload_json'], true);
                $url = (string) $row['url'];
                if (!is_array($data) || !is_string($row['shop_uid']) || preg_match('/[\r\n]/', $row['shop_uid'])
                    || !preg_match('/^[a-f0-9]{64}$/iD', (string) $row['event_id']) || !filter_var($url, FILTER_VALIDATE_URL)
                    || !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
                    || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
                    throw new \DomainException('SHIPMENT_INVALID_PAYLOAD');
                }
                if (isset($row['id_order']) && $this->outbox->receiptLocked((int) $row['id_order'])) {
                    throw new \DomainException('ORDER_ALREADY_DELIVERED');
                }
                [$status, $body, $error] = $this->send($row, $secret);
                if ($error !== 0) { throw new \RuntimeException('SHIPMENT_TRANSPORT_FAILED'); }
                $reply = json_decode($body, true);
                if ($status === 409 && is_array($reply) && in_array($reply['description'] ?? null, self::TERMINAL, true)) {
                    $this->outbox->recordRemoteLock($row, $data);
                    throw new \DomainException($reply['description']);
                }
                if (!self::acknowledged($status, $body)) { throw new \RuntimeException('SHIPMENT_HTTP_FAILED'); }
                $this->outbox->markSent($id);
                $result['sent']++;
            } catch (\Throwable $e) {
                $code = in_array($e->getMessage(), ShipmentOutboxRepository::ERROR_CODES, true) ? $e->getMessage() : 'SHIPMENT_WORKER_FAILED';
                try {
                    $attempts = (int) $row['attempts'];
                    if ($e instanceof \DomainException || $attempts >= ShipmentOutboxRepository::MAX_ATTEMPTS) {
                        $this->outbox->failPermanently($id, $code);
                        $result['failed']++;
                    } else {
                        $this->outbox->postpone($id, $attempts, $code, self::BACKOFF[max(0, min(count(self::BACKOFF) - 1, $attempts - 1))]);
                        $result['postponed']++;
                    }
                } catch (\Throwable $ownershipOrStorage) {
                    $result['errors']++;   // location perdue : la ligne revient après l'expiration du bail
                }
            } finally {
                $this->outbox->abandon($id);
            }
        }
        return $result;
    }

    /** Envoi HTTP (seul point réseau, remplacé dans les tests). @return array{0:int, 1:string, 2:int} code HTTP, corps, erreur cURL */
    protected function send(array $row, string $secret): array
    {
        $raw = (string) $row['payload_json'];
        $ch = curl_init((string) $row['url']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-Event-ID: ' . $row['event_id'],
                'X-Event-Type: shipment.sent',
                'X-Shop-Uid: ' . $row['shop_uid'],
                'X-Signature: ' . hash_hmac('sha256', $raw, hex2bin($secret)),
            ],
            CURLOPT_POSTFIELDS => $raw,
        ]);
        $body = curl_exec($ch);
        $error = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$status, is_string($body) ? $body : '', $error];
    }
}
