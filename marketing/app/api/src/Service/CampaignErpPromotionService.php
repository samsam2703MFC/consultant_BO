<?php

declare(strict_types=1);

namespace Marketing\Service;

use Marketing\Support\AuthContext;
use RuntimeException;

/**
 * Les promotions de TF Buddy qu'une campagne relie (16/12/2026, migration 066 ; maquette
 * docs/maquettes/campagne-promotions-tfbuddy). On relie des promotions qui EXISTENT dans TF Buddy : rien n'y est
 * créé ni modifié d'ici.
 *
 * L'envoi (`erp_promotions`) est une liste de `{family, erpId}`. La fiche de chacune est relue chez TF Buddy
 * (`ErpPromotionService::one`, le périmètre de l'appelant compris) ; son nom et son résumé en mots
 * (`summary`) en sont copiés, pour que la fiche de la campagne, le Social et Trooper les lisent sans rappeler TF
 * Buddy. Une promotion que TF Buddy ne connaît pas (finie, retirée, hors des boutiques de l'appelant) est refusée.
 *
 * TF Buddy muet (aucun compte, ou une famille illisible) : comme pour les catalogues, les choix sont gardés tels
 * quels — avec la copie déjà enregistrée, sinon le nom envoyé — plutôt que perdus ; rien n'est inventé.
 */
final class CampaignErpPromotionService
{
    public function __construct(private readonly ErpPromotionService $promotions = new ErpPromotionService())
    {
    }

    /**
     * @param  mixed $sent    La valeur reçue pour `erp_promotions`.
     * @param  list<array{family:string, erpId:int, name:string, summary:?string}> $current  Les liens déjà enregistrés.
     * @return list<array{family:string, erpId:int, name:string, summary:?string}>
     * @throws RuntimeException  Envoi illisible, ou promotion inconnue de TF Buddy.
     */
    public function resolve(AuthContext $auth, mixed $sent, array $current = []): array
    {
        if ($sent === null) {
            return [];
        }
        if (!is_array($sent) || !array_is_list($sent)) {
            throw new RuntimeException('erp_promotions : une liste de promotions de TF Buddy est attendue ({family, erpId}).');
        }

        $wanted = [];
        foreach ($sent as $index => $item) {
            $family = is_array($item) ? ($item['family'] ?? null) : null;
            $erpId  = is_array($item) ? filter_var($item['erpId'] ?? null, FILTER_VALIDATE_INT) : false;
            if (!is_string($family) || !array_key_exists($family, \Marketing\Repository\ErpPromotionRepository::FAMILIES) || $erpId === false || $erpId <= 0) {
                throw new RuntimeException(sprintf('erp_promotions[%d] : famille et numéro de la promotion dans TF Buddy attendus.', $index));
            }
            $wanted[$family . '-' . $erpId] = ['family' => $family, 'erpId' => $erpId, 'name' => is_array($item) ? trim((string) ($item['name'] ?? '')) : ''];
        }
        if (count($wanted) > \Marketing\Repository\CampaignRepository::ERP_PROMOTIONS_MAX) {
            throw new RuntimeException(sprintf('Une campagne relie %d promotions de TF Buddy au plus.', \Marketing\Repository\CampaignRepository::ERP_PROMOTIONS_MAX));
        }
        if ($wanted === []) {
            return [];
        }

        $before = [];
        foreach ($current as $link) {
            $before[$link['family'] . '-' . $link['erpId']] = $link;
        }

        // La fiche de chaque promotion envoyée, et elle seule : un enregistrement d'étape ne relit pas tout TF Buddy.
        $out = [];
        $unknown = [];
        foreach ($wanted as $key => $want) {
            $read = $this->promotions->one($auth, $want['family'], $want['erpId']);
            if ($read['found'] !== null) {
                $out[] = ['family' => $want['family'], 'erpId' => $want['erpId'], 'name' => (string) $read['found']['name'], 'summary' => self::summary($read['found'])];
            } elseif ($read['error'] !== null && (isset($before[$key]) || $want['name'] !== '')) {
                // TF Buddy muet : la copie d'avant, sinon le nom envoyé, sans résumé.
                $out[] = $before[$key] ?? ['family' => $want['family'], 'erpId' => $want['erpId'], 'name' => mb_substr($want['name'], 0, 190), 'summary' => null];
            } else {
                $unknown[] = sprintf('« %s » n° %d', $want['name'] !== '' ? $want['name'] : $want['family'], $want['erpId']);
            }
        }
        if ($unknown !== []) {
            throw new RuntimeException(sprintf(
                'Promotion%s inconnue%s de TF Buddy (retirée, ou hors de vos boutiques) : %s.',
                count($unknown) > 1 ? 's' : '',
                count($unknown) > 1 ? 's' : '',
                implode(', ', $unknown)
            ));
        }

        return $out;
    }

    /**
     * Une promotion en mots, pour le suivi, le Social et Trooper : « 1 pour un prix fixe · avec un bon · sans dates ·
     * Corbais, Gosselies, Halle, Sombreffe ». Seulement ce que TF Buddy dit ; ce qu'il ne dit pas n'est pas écrit.
     *
     * @param array<string,mixed> $p  Une promotion à la forme du module (`ErpPromotionService::normalize`).
     */
    public static function summary(array $p): string
    {
        $parts = [];
        $mechanic = is_array($p['mechanic'] ?? null) ? $p['mechanic'] : [];
        $reward = is_array($mechanic['reward'] ?? null) ? $mechanic['reward'] : [];
        $euros = static fn (int $cents): string => ($cents % 100 === 0 ? (string) intdiv($cents, 100) : number_format($cents / 100, 2, ',', '')) . ' €';

        if (($reward['type'] ?? null) === 'amountOff' && ($reward['amountCents'] ?? null) !== null) {
            $remise = '−' . $euros((int) $reward['amountCents']);
        } elseif (($reward['type'] ?? null) === 'percentage' && ($reward['percent'] ?? null) !== null) {
            $remise = '−' . rtrim(rtrim(number_format((float) $reward['percent'], 2, ',', ''), '0'), ',') . ' %';
        } elseif (($reward['type'] ?? null) === 'fixedPrice' && ($reward['amountCents'] ?? null) !== null) {
            $remise = 'à ' . $euros((int) $reward['amountCents']);
        } else {
            $remise = ($reward['type'] ?? null) === 'free' ? 'offert' : null;
        }

        if (($mechanic['buyQuantity'] ?? null) !== null && ($mechanic['getQuantity'] ?? null) !== null) {
            $parts[] = $mechanic['buyQuantity'] . ' achetés, ' . $mechanic['getQuantity'] . ($remise !== null && $remise !== 'offert' ? ' ' . $remise : ' offert');
        } elseif (($mechanic['mechanism'] ?? null) === 'BUY_N_FOR_FIXED_PRICE' && ($mechanic['quantity'] ?? null) !== null) {
            $parts[] = $mechanic['quantity'] . ' pour un prix fixe';
        } elseif (($mechanic['mechanism'] ?? null) === 'BUY_X_GET_Y' && ($mechanic['quantity'] ?? null) !== null && ($mechanic['freeQuantity'] ?? null) !== null) {
            $parts[] = $mechanic['quantity'] . ' pour ' . ($mechanic['quantity'] - $mechanic['freeQuantity']);
        } elseif (($mechanic['priceCents'] ?? null) !== null) {
            $parts[] = 'le lot à ' . $euros((int) $mechanic['priceCents']);
        } elseif ($remise !== null) {
            $parts[] = $remise;
        }

        if (($p['family'] ?? '') === 'voucher') {
            $parts[] = 'campagne de bons';
        } elseif (($p['activationMode'] ?? null) === 'VOUCHER_ONLY') {
            $parts[] = 'avec un bon';
        } elseif (($p['activationMode'] ?? null) === 'AUTOMATIC') {
            $parts[] = 'automatique en caisse';
        }

        $schedule = is_array($p['schedule'] ?? null) ? $p['schedule'] : [];
        if ($schedule !== []) {
            $hour = static fn (string $t): string => (int) substr($t, 0, 2) . ' h' . (substr($t, 3, 2) === '00' ? '' : substr($t, 3, 2));
            $same = count(array_unique(array_map(static fn ($s): string => ($s['from'] ?? '') . '-' . ($s['to'] ?? ''), $schedule))) === 1;
            $first = $schedule[0];
            $slot = is_string($first['from'] ?? null) && is_string($first['to'] ?? null) ? $hour($first['from']) . '–' . $hour($first['to']) : null;
            $parts[] = count($schedule) === 7 && $same && $slot !== null ? 'tous les jours ' . $slot
                : count($schedule) . ' jour' . (count($schedule) > 1 ? 's' : '') . ' par semaine' . ($same && $slot !== null ? ' ' . $slot : '');
        }

        $day = static fn (string $d): string => substr($d, 8, 2) . '/' . substr($d, 5, 2) . '/' . substr($d, 0, 4);
        $from = is_string($p['validFrom'] ?? null) ? $p['validFrom'] : null;
        $to = is_string($p['validTo'] ?? null) ? $p['validTo'] : null;
        $parts[] = $from === null && $to === null ? 'sans dates'
            : trim(($from !== null ? 'du ' . $day($from) : '') . ($to !== null ? ' au ' . $day($to) : ''));

        if (($p['shopScope'] ?? 'all') === 'all') {
            $parts[] = 'tout le réseau';
        } else {
            $names = array_values(array_filter(array_map(static fn ($s): string => is_array($s) ? self::city((string) ($s['name'] ?? '')) : '', (array) ($p['shops'] ?? []))));
            if ($names !== []) {
                $parts[] = implode(', ', $names);
            }
        }

        return mb_substr(implode(' · ', array_filter($parts, static fn ($x): bool => $x !== '')), 0, 400);
    }

    /** « Atelier by Berlo - Corbais » → « Corbais » : la ville, dernière partie du nom de la boutique. */
    private static function city(string $name): string
    {
        return preg_match('/-\s*([^-]+)$/u', $name, $m) === 1 ? trim($m[1]) : trim($name);
    }
}
