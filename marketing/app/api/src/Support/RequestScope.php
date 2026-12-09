<?php

declare(strict_types=1);

namespace Marketing\Support;

/**
 * Le numéro de la requête HTTP en cours, avancé par le routeur à chaque requête.
 *
 * Il borne les mémos « le temps de la requête » (une même lecture de l'ERP n'est pas faite deux fois pour composer un
 * même document) : en production un processus sert une requête, et le numéro ne change pas ; les tests font passer
 * plusieurs requêtes par le même routeur et les mêmes objets, et le numéro qui avance vide le mémo entre elles.
 */
final class RequestScope
{
    private static int $id = 0;

    /** Une nouvelle requête commence (le routeur, avant d'appeler la route). */
    public static function begin(): void
    {
        self::$id++;
    }

    public static function id(): int
    {
        return self::$id;
    }
}
