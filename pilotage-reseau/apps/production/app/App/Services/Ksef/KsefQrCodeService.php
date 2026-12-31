<?php

namespace App\Services\Ksef;

use DateTimeImmutable;
use InvalidArgumentException;

final class KsefQrCodeService
{
    /** $remoteHash (base64) : skrót faktury, którą ma KSeF, gdy nie jest to nasz XML (ta sama faktura wysłana wcześniej z innego programu). */
    public function invoiceVerificationUrl(string $environment, string $sellerNip, string $issueDate, string $invoiceXml, ?string $remoteHash = null): string
    {
        $host = match ($environment) {
            'test' => 'https://qr-test.ksef.mf.gov.pl',
            'production' => 'https://qr.ksef.mf.gov.pl',
            default => throw new InvalidArgumentException('Nieznane środowisko QR KSeF.'),
        };
        $nip = preg_replace('/\D/', '', $sellerNip) ?? '';
        if (!preg_match('/^\d{10}$/', $nip)) throw new InvalidArgumentException('Nieprawidłowy NIP sprzedawcy dla kodu QR KSeF.');
        try { $date = new DateTimeImmutable($issueDate); } catch (\Throwable) { throw new InvalidArgumentException('Nieprawidłowa data wystawienia dla kodu QR KSeF.'); }
        $hash = rtrim(strtr($remoteHash ?: base64_encode(hash('sha256', $invoiceXml, true)), '+/', '-_'), '=');
        return $host . '/invoice/' . $nip . '/' . $date->format('d-m-Y') . '/' . $hash;
    }
}
