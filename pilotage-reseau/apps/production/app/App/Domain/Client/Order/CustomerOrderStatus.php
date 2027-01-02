<?php

namespace App\Domain\Client\Order;

/**
 * Canonical status dictionary for customer_order.status.
 * Status 4 exists in legacy data but its business meaning has not been defined.
 */
final class CustomerOrderStatus
{
    public const PENDING = 1;
    public const COMPLETED = 2;
    public const IN_TRANSIT = 3;
    public const UNDEFINED_LEGACY = 4;
    public const ARCHIVED = 5;
    /** Livraison reçue par la boutique du franchisé (migration 280, même code que l'ERP d'origine). */
    public const DELIVERED = 6;

    /**
     * Étapes d'une commande encore « Oczekujące » (customer_order.shipment_stage), envoyées à la boutique par
     * /webhooks/material-orders/progress (ShipmentStatusPullService::progress) ; même dictionnaire que ProductionApp.
     */
    public const STAGES = [
        'NEW' => 'Oczekujące',
        'PREPARING' => 'W przygotowaniu',
        'READY' => 'Gotowe do wysyłki',
    ];

    /** Statuts renvoyés par la boutique (customer_order.franchise_status, /webhooks/material-orders/status). */
    public const FRANCHISE = self::STAGES + [
        'IN_TRANSIT' => 'W transporcie',
        'DELIVERED' => 'Przyjęte przez sklep',
        'CANCELLED' => 'Anulowane',
        'ARCHIVED' => 'Zarchiwizowane',
    ];

    /** Statuts de boutique après lesquels plus rien ne change chez elle : plus de lecture (sauf palette manquante ouverte). */
    public const FRANCHISE_FINAL = ['DELIVERED', 'CANCELLED', 'ARCHIVED'];

    public static function labels(): array
    {
        return [
            self::PENDING => 'Oczekujące',
            self::COMPLETED => 'Zrealizowane',
            self::IN_TRANSIT => 'W transporcie',
            self::UNDEFINED_LEGACY => 'Nieokreślony status historyczny',
            self::ARCHIVED => 'Zarchiwizowane',
            self::DELIVERED => 'Przyjęte przez sklep',
        ];
    }

    public static function archivalValues(): array
    {
        return [self::COMPLETED, self::IN_TRANSIT, self::ARCHIVED, self::DELIVERED];
    }

    /**
     * Commande livrée : confirmée par le chauffeur (« Zrealizowane », 2) ou reçue par la boutique du franchisé
     * (« Przyjęte przez sklep », 6). Les deux ferment la commande ; l'une ne remplace jamais l'autre.
     */
    public static function deliveredValues(): array
    {
        return [self::COMPLETED, self::DELIVERED];
    }

    /** Commandes comptées (prévisions, plan logistique, OTIF) : tous les statuts sauf le statut historique 4. */
    public static function countedValues(): array
    {
        return [self::PENDING, self::COMPLETED, self::IN_TRANSIT, self::ARCHIVED, self::DELIVERED];
    }
}