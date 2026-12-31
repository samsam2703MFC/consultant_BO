<?php

namespace App\Services\Ksef;

use App\Repositories\Ksef\KsefSubmissionRepository;
use App\Repositories\Ksef\KsefWdtInvoiceSourceRepository;

/**
 * Wysyłka faktury WDT do KSeF i odczyt odpowiedzi. Zasady (dokumentacja MF, github.com/CIRFMF/ksef-docs) :
 *  - unikalność w KSeF = NIP sprzedawcy + rodzaj + numer faktury, nie treść (faktury/weryfikacja-faktury.md) : odpowiedź 440
 *    « duplikat » nie mówi, że w KSeF jest TA faktura — przyjmujemy ją tylko, gdy to samo potwierdza skrót albo numer, data
 *    i kwota zwrócone przez KSeF ; inaczej « odrzucona : numer już użyty » ;
 *  - połączenie przerwane po wysłaniu : status « uncertain » (do sprawdzenia), odpowiedź czytana z sesji KSeF, nigdy druga
 *    wysyłka w ciemno ;
 *  - środowisko testowe i produkcja są osobne : próba w teście nie blokuje wysyłki do prawdziwego KSeF.
 */
final class KsefSubmissionService
{
    /** Po tylu sekundach wysyłka bez zapisanego wyniku jest przerwana (serwer zatrzymany w trakcie). */
    private const SEND_TIMEOUT = 300;
    /** Faktura wysłana mogła jeszcze nie wejść do sesji : wcześniej brak na liście nic nie znaczy. */
    private const UNCERTAIN_SETTLE = 600;
    /** Tyle odczytów, zanim nierozstrzygnięty duplikat zostanie uznany za obcą fakturę (około godziny). */
    private const DUPLICATE_CHECKS = 12;

    public function __construct(private KsefSubmissionRepository $submissions, private KsefWdtInvoiceSourceRepository $source, private KsefWdtInvoiceXmlMapper $mapper, private KsefInvoiceSender $sender, private KsefEventLogService $events) {}

    /** @return array{submission:array<string,mixed>,created:bool} wiersz gotowy do wysyłki (albo już przyjęty) */
    public function prepareForShipment(int $shipmentId): array
    {
        $invoice = $this->source->getForShipment($shipmentId);
        if ($invoice === []) throw new \InvalidArgumentException('Nie znaleziono WDT dla wybranej wysyłki.');
        $environment = $this->sender->environment();
        $existing = $this->submissions->findByShipmentId($shipmentId);
        $sameEnvironment = $existing !== [] && $existing['environment'] === $environment;
        if ($existing !== []) {
            if ($sameEnvironment && $existing['status'] === 'accepted') return ['submission' => $existing, 'created' => false];
            $existing = $this->assertSendable($existing, $sameEnvironment);
        }

        if (($from = KsefWdtInvoiceXmlMapper::sendableFrom($invoice['invoiced_date'] ?? null)) !== null) {
            throw new KsefTooEarlyException('Fakturę można wysłać do KSeF od dnia ' . date('d.m.Y', strtotime($from)) . ' (data wystawienia na fakturze). Nic nie wysłano.');
        }

        // Always validate current WDT rows before an invoice can be sent.
        $lines = $this->source->getLines((int) $invoice['id']);
        try {
            $changes = $this->freshHeader($invoice, $lines, ($existing['status'] ?? null) === 'rejected');
            $xml = $this->mapper->build($changes + $invoice, $lines);
        } catch (\Throwable $exception) {
            $this->events->error($existing !== [] ? (int) $existing['id'] : null, $shipmentId, 'walidacja faktury', $exception);
            throw $exception;
        }
        if ($changes) {
            $this->source->updateHeader((int) $invoice['id'], $changes);
            $this->events->info($existing !== [] ? (int) $existing['id'] : null, $shipmentId, 'dane faktury z karty klienta', 'Przed ponowną wysyłką odczytano dane z karty klienta i danych firmy : ' . implode(', ', array_keys($changes)) . '.');
        }

        if ($existing === []) {
            $id = $this->submissions->createReady($shipmentId, (int) $invoice['id'], $xml, $environment);
            return ['submission' => $this->submissions->first(['id' => $id]), 'created' => true];
        }
        $done = $existing['status'] === 'ready' && $sameEnvironment
            ? $this->submissions->replacePreparedXml((int) $existing['id'], $xml)
            : $this->submissions->newAttempt($existing, $xml, $environment);
        if (!$done) throw new \RuntimeException('Ta faktura jest właśnie wysyłana do KSeF. Poczekaj chwilę i odśwież listę.');
        return ['submission' => $this->submissions->first(['id' => (int) $existing['id']]), 'created' => false];
    }

    /** @return array<string,mixed> wiersz ksef_submission po wysyłce (processing, uncertain albo wcześniej przyjęty) */
    public function sendForShipment(int $shipmentId, ?int $userId = null): array
    {
        $row = $this->prepareForShipment($shipmentId)['submission'];
        if (($row['status'] ?? '') === 'accepted') return $row;
        $id = (int) $row['id'];
        $xml = (string) $row['invoice_xml'];
        if (!$this->submissions->claimForSending($id, $xml, $userId)) throw new \RuntimeException('Ta faktura jest właśnie wysyłana do KSeF. Poczekaj chwilę i odśwież listę.');
        $row = $this->submissions->first(['id' => $id]);
        $invoice = $this->source->getForShipment($shipmentId);
        $session = null;
        try {
            // Numer sesji zapisany przed wysłaniem faktury : po przerwaniu połączenia wiadomo, gdzie szukać odpowiedzi.
            $result = $this->sender->send((string) $invoice['consignor_nip'], $xml, function (string $reference) use ($row, &$session): void {
                if (!$this->submissions->transition($row, 'submitted', ['session_reference_number' => $reference])) throw new \RuntimeException('Nie udało się zapisać numeru sesji KSeF. Nic nie wysłano.');
                $session = $reference;
            });
        } catch (KsefUncertainException $e) {
            $this->submissions->transition($row, 'uncertain', ['error_code' => null, 'error_message' => self::uncertainMessage(), 'last_check_at' => date('Y-m-d H:i:s')]);
            $this->events->error($id, $shipmentId, 'wysyłka do KSeF : wynik nieznany', $e->getPrevious() ?? $e, ['session' => $session]);
            return $this->submissions->first(['id' => $id]);
        } catch (\Throwable $e) {
            $this->submissions->transition($row, 'failed', ['error_code' => $e instanceof KsefApiException ? $e->ksefCode() : null, 'error_message' => $e->getMessage()]);
            $this->events->error($id, $shipmentId, 'wysyłka do KSeF', $e);
            throw $e;
        }
        // Zapis numerów poza blokiem try : błąd bazy tutaj nie może oznaczyć jako « błąd » faktury, którą KSeF już ma
        // (wiersz zostaje « submitted » z numerem sesji i rozstrzyga go odświeżanie).
        $this->submissions->transition($row, 'processing', ['session_reference_number' => $result['sessionReference'], 'invoice_reference_number' => $result['invoiceReference'],
            'submitted_at' => date('Y-m-d H:i:s'), 'error_code' => null, 'error_message' => null]);
        if ($result['closeError'] !== null) $this->events->info($id, $shipmentId, 'zamknięcie sesji KSeF', 'Faktura przekazana ; sesja zamknie się sama : ' . $result['closeError']);
        return $this->submissions->first(['id' => $id]);
    }

    /**
     * Cron (Bin/mail_dispatch.php, toutes les 5 min) : statuts KSeF en attente rafraîchis sans ouvrir Wysyłki —
     * seulement si un token est configuré et qu'une facture attend une réponse ; résumé sans le contenu des factures.
     */
    public function refreshPendingStatusesIfConfigured(): array
    {
        if (!$this->sender->isConfigured()) return ['skipped' => 'no_token'];
        if (!$this->submissions->pendingForStatusRefresh($this->sender->environment())) return ['skipped' => 'nothing_pending'];
        $result = $this->refreshPendingStatuses();
        unset($result['updates']);
        return $result;
    }

    /** @return array{checked:int,accepted:int,rejected:int,pending:int,uncertain:int,errors:int,updates:list<array<string,mixed>>} */
    public function refreshPendingStatuses(): array
    {
        $result = ['checked' => 0, 'accepted' => 0, 'rejected' => 0, 'pending' => 0, 'uncertain' => 0, 'errors' => 0, 'updates' => []];
        $tokens = [];
        foreach ($this->submissions->pendingForStatusRefresh($this->sender->environment()) as $row) {
            $result['checked']++;
            $shipmentId = (int) $row['id_shipment_log'];
            if ($row['status'] === 'submitted' && $row['invoice_reference_number'] === null) {
                if (!$this->isStale($row)) { $result['pending']++; continue; }
                if ($row['session_reference_number'] === null) { $this->failInterrupted($row); $this->report($result, $row); continue; }
            }
            $nip = (string) $row['consignor_nip'];
            if (!array_key_exists($nip, $tokens)) {
                try {
                    $tokens[$nip] = $this->sender->authenticate($nip);
                } catch (\Throwable $exception) {
                    // Jedna linia w dzienniku na odświeżenie, nie jedna na fakturę.
                    $tokens[$nip] = null;
                    $this->events->error((int) $row['id'], $shipmentId, 'logowanie do KSeF (odświeżanie statusów)', $exception);
                    $result['loginError'] = $exception->getMessage();
                }
            }
            if ($tokens[$nip] === null) { $result['errors']++; continue; }
            try {
                $this->refreshOne($row, $tokens[$nip]);
                $this->report($result, $row);
            } catch (\Throwable $exception) {
                $this->events->error((int) $row['id'], $shipmentId, 'odświeżanie statusu KSeF', $exception);
                $result['errors']++;
            }
        }
        return $result;
    }

    /** Dane wiersza dla ekranu (bez XML). @param array<string,mixed> $row @return array<string,mixed> */
    public static function publicRow(array $row): array
    {
        return ['status' => $row['status'] ?? null, 'environment' => $row['environment'] ?? null, 'ksef_number' => $row['ksef_number'] ?? null,
            'message' => ($row['error_message'] ?? '') ?: null, 'upo_available' => !empty($row['upo_xml']), 'upo_given_up' => self::upoGivenUp($row)];
    }

    /** Przyjęta, ale UPO nie dało się pobrać mimo prób. @param array<string,mixed> $row */
    public static function upoGivenUp(array $row): bool
    {
        return ($row['status'] ?? null) === 'accepted' && empty($row['upo_xml']) && (int) ($row['check_count'] ?? 0) >= KsefSubmissionRepository::UPO_CHECKS;
    }

    public static function uncertainMessage(): string
    {
        return 'Połączenie z KSeF przerwane po wysłaniu : nie wiadomo jeszcze, czy KSeF ma tę fakturę. ERP sprawdza to sam co kilka minut — nie wystawiaj jej drugi raz.';
    }

    /** Numer KSeF oryginału z odpowiedzi 440 : pole extensions, a w starszych odpowiedziach tekst komunikatu. @param array<string,mixed> $status @return array{?string,?string} [numer KSeF, sesja] */
    public static function duplicateOriginal(array $status): array
    {
        $text = implode(' ', array_filter([$status['description'] ?? '', ...(array) ($status['details'] ?? [])], 'is_string'));
        $number = $status['extensions']['originalKsefNumber'] ?? (preg_match('/numerze KSeF:\s*([0-9]{10}-[0-9]{8}-[0-9A-F]{6,}-[0-9A-F]{2})/i', $text, $m) ? $m[1] : null);
        $session = $status['extensions']['originalSessionReferenceNumber'] ?? (preg_match('/w sesji:\s*([0-9A-Z-]{20,64})/i', $text, $m) ? $m[1] : null);
        return [is_string($number) && $number !== '' ? strtoupper($number) : null, is_string($session) && $session !== '' ? $session : null];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> wiersz, który wolno wysłać jeszcze raz */
    private function assertSendable(array $row, bool $sameEnvironment): array
    {
        if (!in_array($row['status'], KsefSubmissionRepository::IN_KSEF, true)) return $row;
        if (!$sameEnvironment) {
            if ($row['environment'] !== 'production') return $row; // próba w środowisku testowym : bez znaczenia dla prawdziwego KSeF
            throw new \RuntimeException('Ta faktura jest już w prawdziwym KSeF, a w Ustawienia › KSeF wybrane jest środowisko testowe. Nic nie wysłano.');
        }
        if ($row['status'] === 'submitted' && $row['session_reference_number'] === null && $this->isStale($row)) return $this->failInterrupted($row);
        if ($row['status'] === 'uncertain') throw new \RuntimeException(self::uncertainMessage());
        throw new \RuntimeException('Ta faktura jest już w KSeF i czeka na odpowiedź : nie wysyłamy jej drugi raz. Status odświeży się sam w ciągu kilku minut.');
    }

    /** @param array<string,mixed> $row */
    private function isStale(array $row): bool
    {
        return strtotime((string) ($row['submitted_at'] ?? $row['updated_at'])) < time() - self::SEND_TIMEOUT;
    }

    /** Przerwana przed otwarciem sesji : KSeF nic nie dostał. @param array<string,mixed> $row @return array<string,mixed> */
    private function failInterrupted(array $row): array
    {
        $this->submissions->transition($row, 'failed', ['error_code' => null, 'error_message' => 'Wysyłka przerwana przed przekazaniem faktury : KSeF nic nie dostał. Wyślij ponownie.']);
        return $this->submissions->first(['id' => (int) $row['id']]);
    }

    /**
     * Dane nagłówka odczytane na nowo z karty klienta : zawsze po odrzuceniu przez KSeF, a dla faktury jeszcze niewysłanej tylko
     * wtedy, gdy z zapisanymi danymi nie przejdzie (np. VAT bez prefiksu poprawiony na karcie po wystawieniu).
     * @param array<string,mixed> $invoice @param list<array<string,mixed>> $lines @return array<string,string>
     */
    private function freshHeader(array $invoice, array $lines, bool $rejected): array
    {
        if (!$rejected) {
            try {
                $this->mapper->validate($invoice, $lines);
                return [];
            } catch (\InvalidArgumentException $e) {
                $changes = $this->source->headerChanges($invoice);
                if (!$changes) throw $e;
                $this->mapper->validate($changes + $invoice, $lines);
                return $changes;
            }
        }
        return $this->source->headerChanges($invoice);
    }

    /** @param array<string,mixed> $row */
    private function refreshOne(array $row, string $token): void
    {
        $checked = ['check_count' => (int) $row['check_count'] + 1, 'last_check_at' => date('Y-m-d H:i:s')];
        if ($row['status'] === 'accepted') {
            // Tylko UPO : data przyjęcia (resolved_at) bez zmian — od niej zależy e-mail do klienta.
            $this->submissions->transition($row, 'accepted', $this->fetchUpo($row, $token) + $checked);
            return;
        }
        if ($row['invoice_reference_number'] === null) {
            // Najpierw stan sesji, potem lista : w sesji zamkniętej przed odczytem listy nic już nie przybędzie.
            $session = (string) $row['session_reference_number'];
            $closed = !in_array($this->sender->sessionCode($token, $session), [0, 100], true);
            $remote = $this->sender->findInSession($token, $session, (string) $row['invoice_xml']);
            if ($remote === null) {
                $settled = strtotime((string) ($row['submitted_at'] ?? $row['updated_at'])) < time() - self::UNCERTAIN_SETTLE;
                if ($settled && $closed) {
                    $this->submissions->transition($row, 'failed', ['error_code' => null, 'resolved_at' => date('Y-m-d H:i:s'),
                        'error_message' => 'Sprawdzono w KSeF : faktura tam nie dotarła (połączenie przerwane). Wyślij ponownie.'] + $checked);
                    return;
                }
                $this->submissions->transition($row, 'uncertain', ['error_message' => self::uncertainMessage()] + $checked);
                if ($settled) {
                    try { $this->sender->closeSession($token, $session); } catch (\Throwable $e) { $this->events->error((int) $row['id'], (int) $row['id_shipment_log'], 'zamknięcie sesji KSeF', $e); }
                }
                return;
            }
            $reference = (string) $remote['referenceNumber'];
            if (!$this->submissions->transition($row, 'processing', ['invoice_reference_number' => $reference, 'error_code' => null, 'error_message' => null, 'check_count' => 0])) return;
            $row = ['status' => 'processing', 'invoice_reference_number' => $reference, 'check_count' => 0] + $row;
            $checked['check_count'] = 1;
        } else {
            $remote = $this->sender->invoiceStatus($token, (string) $row['session_reference_number'], (string) $row['invoice_reference_number']);
        }

        $status = is_array($remote['status'] ?? null) ? $remote['status'] : [];
        $code = (int) ($status['code'] ?? 0);
        if ($code === 200) {
            $number = (string) ($remote['ksefNumber'] ?? '');
            if ($number === '') { $this->submissions->transition($row, 'processing', $checked); return; }
            $this->accept($row, $token, ['ksef_number' => $number, 'error_message' => null]);
        } elseif (in_array($code, [0, 100, 150], true)) {
            $this->submissions->transition($row, 'processing', $checked);
        } elseif ($code === 440) {
            $this->resolveDuplicate($row, $token, $status, $checked);
        } else {
            $message = trim(($status['description'] ?? 'KSeF odrzucił fakturę.') . ' ' . implode(' ', array_filter((array) ($status['details'] ?? []), 'is_string')));
            $this->reject($row, (string) $code, $message, $status);
        }
    }

    /**
     * 440 : KSeF ma już fakturę o tym numerze. To ta sama faktura tylko wtedy, gdy zgadza się skrót SHA-256 albo — inny XML,
     * np. wysłany z poprzedniego ERP — numer, data wystawienia, kwota, waluta i nabywca. Nigdy na podstawie samego numeru.
     * @param array<string,mixed> $row @param array<string,mixed> $status @param array<string,mixed> $checked
     */
    private function resolveDuplicate(array $row, string $token, array $status, array $checked): void
    {
        [$number, $session] = self::duplicateOriginal($status);
        if ($number === null) { $this->reject($row, '440', self::usedNumberMessage($row, null) . ' KSeF nie podał, której.', $status); return; }
        $xml = (string) $row['invoice_xml'];
        $ours = base64_encode(hash('sha256', $xml, true));
        // Ten numer KSeF ma już inna wysyłka w ERP : to jej faktura, choćby data i kwota były takie same.
        if (($other = $this->submissions->holderOfKsefNumber($number, (string) $row['environment'], (int) $row['id'])) !== null) {
            $this->reject($row, '440', self::usedNumberMessage($row, $number) . ' Powód : to faktura innej wysyłki (' . $other . ').', $status);
            return;
        }
        $same = null;
        $remoteHash = null;
        $reason = null;
        if ($session !== null) {
            try {
                if ($this->sender->findInSession($token, $session, $xml) !== null) $same = true;
            } catch (KsefApiException) {
                // sesja innego podmiotu albo bez prawa odczytu : decydują metadane poniżej
            }
        }
        if ($same === null) {
            try {
                $original = $this->sender->issuedInvoice($token, $number);
                if ($original !== null) {
                    $remoteHash = (string) ($original['invoiceHash'] ?? '');
                    $same = $remoteHash === $ours || self::sameInvoice($xml, $original);
                    if (!$same) $reason = 'inna faktura z ' . date('d.m.Y', (int) strtotime((string) ($original['issueDate'] ?? ''))) . ' na ' . number_format((float) ($original['grossAmount'] ?? 0), 2, ',', ' ') . ' ' . ($original['currency'] ?? '');
                }
            } catch (KsefApiException $e) {
                if ($e->httpStatus() === 403) $reason = 'token nie ma prawa odczytu faktur (InvoiceRead), więc nie można sprawdzić, czy to ta sama';
            }
        }
        if ($same) {
            $this->accept($row, $token, ['ksef_number' => $number, 'original_session_reference' => $session, 'remote_invoice_hash' => $remoteHash !== null && $remoteHash !== $ours ? $remoteHash : null,
                'error_message' => 'Ta sama faktura była już w KSeF (numer ' . $number . ') : bez drugiej wysyłki.']);
            return;
        }
        if ($same === null && $reason === null && $checked['check_count'] < self::DUPLICATE_CHECKS) {
            $this->submissions->transition($row, 'processing', ['error_message' => 'KSeF ma już fakturę o tym numerze (' . $number . ') : sprawdzamy, czy to ta sama.'] + $checked);
            return;
        }
        $this->reject($row, '440', self::usedNumberMessage($row, $number) . ($reason !== null ? ' Powód : ' . $reason . '.' : ' Nie udało się potwierdzić, że to ta sama faktura.'), $status);
    }

    /** @param array<string,mixed> $row */
    private static function usedNumberMessage(array $row, ?string $ksefNumber): string
    {
        return 'Numer ' . ($row['doc_num'] ?? 'faktury') . ' już użyty w KSeF' . ($ksefNumber !== null ? ' (' . $ksefNumber . ')' : '') . ' : tej faktury nie ma w KSeF, potrzebny jest inny numer — zgłoś księgowości.';
    }

    /** Numer, data wystawienia, kwota brutto, waluta i nabywca naszego XML = metadane zwrócone przez KSeF. @param array<string,mixed> $original */
    private static function sameInvoice(string $xml, array $original): bool
    {
        $doc = @simplexml_load_string($xml);
        if ($doc === false || !isset($original['grossAmount'], $original['issueDate'], $original['invoiceNumber'])) return false;
        $buyer = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($original['buyer']['identifier']['value'] ?? '')) ?? '');
        return (string) $doc->Fa->P_2 === (string) $original['invoiceNumber']
            && (string) $doc->Fa->P_1 === substr((string) $original['issueDate'], 0, 10)
            && abs((float) $doc->Fa->P_15 - (float) $original['grossAmount']) < 0.005
            && strcasecmp((string) $doc->Fa->KodWaluty, (string) ($original['currency'] ?? $doc->Fa->KodWaluty)) === 0
            && ($buyer === '' || str_ends_with($buyer, (string) $doc->Podmiot2->DaneIdentyfikacyjne->NrVatUE));
    }

    /** @param array<string,mixed> $row @param array<string,mixed> $details */
    private function accept(array $row, string $token, array $details): void
    {
        $upo = $this->fetchUpo($details + $row, $token);
        $this->submissions->transition($row, 'accepted', $details + $upo + ['error_code' => null, 'resolved_at' => date('Y-m-d H:i:s'), 'check_count' => 0, 'last_check_at' => date('Y-m-d H:i:s')]);
    }

    /** @param array<string,mixed> $row @param array<string,mixed> $status */
    private function reject(array $row, string $code, string $message, array $status): void
    {
        $this->submissions->transition($row, 'rejected', ['error_code' => $code, 'error_message' => $message, 'resolved_at' => date('Y-m-d H:i:s')]);
        $this->events->error((int) $row['id'], (int) $row['id_shipment_log'], 'końcowy status KSeF', new KsefApiException($message, 200, $code, '/sessions/.../invoices/...', ['status' => $status]));
    }

    /** UPO : z naszej sesji, a dla faktury przyjętej wcześniej — z jej sesji, po numerze KSeF. @param array<string,mixed> $row @return array<string,string> */
    private function fetchUpo(array $row, string $token): array
    {
        try {
            $xml = ($row['original_session_reference'] ?? null) !== null
                ? $this->sender->invoiceUpoByKsefNumber($token, (string) $row['original_session_reference'], (string) $row['ksef_number'])
                : ($row['invoice_reference_number'] !== null ? $this->sender->invoiceUpo($token, (string) $row['session_reference_number'], (string) $row['invoice_reference_number']) : '');
            return $xml !== '' ? ['upo_xml' => $xml] : [];
        } catch (\Throwable $exception) {
            // UPO powstaje chwilę po przyjęciu : tylko ostatnia nieudana próba trafia do dziennika.
            if ((int) $row['check_count'] + 1 >= KsefSubmissionRepository::UPO_CHECKS) $this->events->error((int) $row['id'], (int) $row['id_shipment_log'], 'pobieranie UPO KSeF', $exception);
            return [];
        }
    }

    /** Wynik jednego wiersza w podsumowaniu. @param array<string,mixed> $result @param array<string,mixed> $before */
    private function report(array &$result, array $before): void
    {
        $row = $this->submissions->first(['id' => (int) $before['id']]);
        $key = match ($row['status'] ?? null) { 'accepted' => 'accepted', 'rejected', 'failed' => 'rejected', 'uncertain' => 'uncertain', default => 'pending' };
        if ($before['status'] !== 'accepted') $result[$key]++;
        if ($row['status'] !== $before['status'] || (!empty($row['upo_xml']) && empty($before['upo_xml'])) || ($row['error_message'] ?? null) !== ($before['error_message'] ?? null)) {
            $result['updates'][] = ['shipmentId' => (int) $row['id_shipment_log'], 'submission' => self::publicRow($row)];
        }
    }
}
